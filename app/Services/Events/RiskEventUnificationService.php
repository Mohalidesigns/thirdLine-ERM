<?php

namespace App\Services\Events;

use App\Models\BusinessProcess;
use App\Models\Incident;
use App\Models\Issue;
use App\Models\LossEvent;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Risk;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\NotificationService;
use App\Services\Rcsa\RcsaProcessInitiationService;
use App\Services\ReferenceCodeService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Phase 5: Risk Events Unification Service.
 *
 * Bridges Operational Incidents, Operational Loss Events (including Near Misses),
 * Central Issues, and Business Processes into a single traceable event lifecycle.
 */
class RiskEventUnificationService
{
    /**
     * Promote an Operational Incident into a linked Loss Event (idempotent).
     *
     * @param  array<string, mixed>  $overrides
     */
    public function promoteIncidentToLossEvent(Incident $incident, User $actor, array $overrides = []): LossEvent
    {
        if ($incident->linked_loss_event_id) {
            $existing = LossEvent::query()
                ->where('organization_id', $incident->organization_id)
                ->find($incident->linked_loss_event_id);

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($incident, $actor, $overrides): LossEvent {
            $riskIds = array_values(array_filter(array_map('intval', (array) ($incident->risk_ids ?? []))));
            $primaryRiskId = $overrides['risk_register_id'] ?? ($riskIds[0] ?? null);

            $occurredDate = $overrides['date_of_loss']
                ?? $incident->occurred_at?->toDateString()
                ?? now()->toDateString();
            $discoveredDate = $overrides['date_discovered']
                ?? $incident->detected_at?->toDateString()
                ?? $occurredDate;

            $grossKobo = isset($overrides['gross_loss_amount_kobo'])
                ? (int) $overrides['gross_loss_amount_kobo']
                : (int) ($incident->gross_loss_minor ?? 0);
            $recoveryKobo = isset($overrides['other_recovery_kobo'])
                ? (int) $overrides['other_recovery_kobo']
                : (int) ($incident->recovery_minor ?? 0);

            $baselCategory = $this->mapIncidentBaselToLossEvent($incident->basel_event_type);
            $isNearMiss = (bool) ($overrides['is_near_miss'] ?? $incident->near_miss);

            $lossEvent = LossEvent::create([
                'organization_id' => $incident->organization_id,
                'event_reference' => ReferenceCodeService::generate('loss_events', 'event_reference', 'LE'),
                'title' => $overrides['title'] ?? $incident->title,
                'description' => $overrides['description'] ?? ($incident->description ?: "Promoted from Incident {$incident->incident_ref}."),
                'initial_root_cause' => $incident->root_cause,
                'root_cause_category' => $overrides['root_cause_category'] ?? $incident->root_cause_category,
                'date_of_loss' => $occurredDate,
                'date_discovered' => $discoveredDate,
                'date_reported' => now()->toDateString(),
                'business_unit_id' => $overrides['business_unit_id'] ?? $incident->business_unit_id,
                'process_id' => $overrides['process_id'] ?? $incident->process_id,
                'process_activity_id' => $overrides['process_activity_id'] ?? $incident->process_activity_id,
                'risk_register_id' => $primaryRiskId,
                'control_id' => $overrides['control_id'] ?? $incident->control_id,
                'incident_id' => $incident->id,
                'basel_l1_category' => $baselCategory,
                'basel_l2_category' => $baselCategory,
                'cbn_risk_category' => 'OTHER',
                'loss_category' => $isNearMiss ? 'near_miss' : 'actual_loss',
                'gross_loss_amount_kobo' => $grossKobo,
                'other_recovery_kobo' => $recoveryKobo,
                'insurance_recovery_kobo' => 0,
                'currency' => $overrides['currency'] ?? ($incident->currency ?: 'NGN'),
                'event_severity' => $this->mapIncidentSeverityToLossEvent($incident->severity),
                'is_near_miss' => $isNearMiss,
                'current_status' => 'REPORTED',
                'reported_by' => $actor->id,
                'responsible_officer_id' => $incident->owner_id ?? $actor->id,
                'created_by' => $actor->id,
            ]);

            if ($riskIds !== []) {
                $syncData = [];
                foreach ($riskIds as $rid) {
                    $syncData[$rid] = ['organization_id' => $incident->organization_id];
                }
                $lossEvent->mappedRisks()->sync($syncData);
            }

            $incident->update(['linked_loss_event_id' => $lossEvent->id]);

            AuditTrailService::record(
                $lossEvent,
                'create',
                null,
                null,
                null,
                "Promoted from Incident {$incident->incident_ref}",
            );

            AuditTrailService::record(
                $incident,
                'update',
                'linked_loss_event_id',
                null,
                (string) $lossEvent->id,
                "Promoted to Loss Event {$lossEvent->event_reference}",
            );

            return $lossEvent;
        });
    }

    /**
     * Raise a unified Central Issue from a Loss Event (idempotent).
     *
     * @param  array<string, mixed>  $overrides
     */
    public function createIssueFromLossEvent(LossEvent $lossEvent, User $actor, array $overrides = []): Issue
    {
        if ($lossEvent->linked_issue_id) {
            $existing = Issue::query()
                ->where('organization_id', $lossEvent->organization_id)
                ->find($lossEvent->linked_issue_id);

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($lossEvent, $actor, $overrides): Issue {
            $title = $overrides['title']
                ?? sprintf('Loss Event (%s): %s', $lossEvent->event_reference, Str::limit((string) $lossEvent->title, 140));

            $description = $overrides['description']
                ?? trim(implode("\n\n", array_filter([
                    $lossEvent->description,
                    $lossEvent->initial_root_cause ? "Root Cause: {$lossEvent->initial_root_cause}" : null,
                    $lossEvent->corrective_action_summary ? "Corrective Actions: {$lossEvent->corrective_action_summary}" : null,
                ])));

            $issue = Issue::create([
                'organization_id' => $lossEvent->organization_id,
                'issue_reference' => ReferenceCodeService::generate('issues', 'issue_reference', 'ISS'),
                'title' => $title,
                'description' => $description !== '' ? $description : "Issue raised from Loss Event {$lossEvent->event_reference}.",
                'issue_source' => 'loss_event',
                'source_module' => 'loss_event',
                'source_record_id' => $lossEvent->id,
                'issue_category' => $overrides['issue_category'] ?? ($lossEvent->is_near_miss ? 'Near Miss Remediation' : 'Operational Loss Remediation'),
                'priority' => $overrides['priority'] ?? $this->mapLossSeverityToIssuePriority($lossEvent->event_severity),
                'issue_status' => 'OPEN',
                'business_unit_id' => $overrides['business_unit_id'] ?? $lossEvent->business_unit_id,
                'responsible_owner_id' => $overrides['responsible_owner_id'] ?? $lossEvent->responsible_officer_id ?? $actor->id,
                'remediation_due_date' => $overrides['remediation_due_date'] ?? now()->addDays(30)->toDateString(),
                'risk_register_id' => $lossEvent->risk_register_id,
                'process_id' => $overrides['process_id'] ?? $lossEvent->process_id,
                'process_activity_id' => $overrides['process_activity_id'] ?? $lossEvent->process_activity_id,
                'control_id' => $overrides['control_id'] ?? $lossEvent->control_id,
                'current_escalation_level' => 0,
                'created_by' => $actor->id,
            ]);

            $lossEvent->update(['linked_issue_id' => $issue->id]);

            AuditTrailService::record(
                $issue,
                'create',
                null,
                null,
                null,
                "Raised from Loss Event {$lossEvent->event_reference}",
            );

            AuditTrailService::record(
                $lossEvent,
                'update',
                'linked_issue_id',
                null,
                (string) $issue->id,
                "Raised Issue {$issue->issue_reference}",
            );

            return $issue;
        });
    }

    /**
     * Raise a unified Central Issue from an Operational Incident (idempotent).
     *
     * @param  array<string, mixed>  $overrides
     */
    public function createIssueFromIncident(Incident $incident, User $actor, array $overrides = []): Issue
    {
        if ($incident->linked_issue_id) {
            $existing = Issue::query()
                ->where('organization_id', $incident->organization_id)
                ->find($incident->linked_issue_id);

            if ($existing) {
                return $existing;
            }
        }

        return DB::transaction(function () use ($incident, $actor, $overrides): Issue {
            $riskIds = array_values(array_filter(array_map('intval', (array) ($incident->risk_ids ?? []))));
            $primaryRiskId = $overrides['risk_register_id'] ?? ($riskIds[0] ?? null);

            $title = $overrides['title']
                ?? sprintf('Incident (%s): %s', $incident->incident_ref, Str::limit((string) $incident->title, 140));

            $description = $overrides['description']
                ?? trim(implode("\n\n", array_filter([
                    $incident->description,
                    $incident->root_cause ? "Root Cause: {$incident->root_cause}" : null,
                    $incident->lessons_learned ? "Lessons Learned: {$incident->lessons_learned}" : null,
                ])));

            $issue = Issue::create([
                'organization_id' => $incident->organization_id,
                'issue_reference' => ReferenceCodeService::generate('issues', 'issue_reference', 'ISS'),
                'title' => $title,
                'description' => $description !== '' ? $description : "Issue raised from Incident {$incident->incident_ref}.",
                'issue_source' => 'incident',
                'source_module' => 'incident',
                'source_record_id' => $incident->id,
                'issue_category' => $overrides['issue_category'] ?? 'Incident Remediation',
                'priority' => $overrides['priority'] ?? $this->mapIncidentSeverityToIssuePriority($incident->severity),
                'issue_status' => 'OPEN',
                'business_unit_id' => $overrides['business_unit_id'] ?? $incident->business_unit_id,
                'responsible_owner_id' => $overrides['responsible_owner_id'] ?? $incident->owner_id ?? $actor->id,
                'remediation_due_date' => $overrides['remediation_due_date'] ?? now()->addDays(30)->toDateString(),
                'risk_register_id' => $primaryRiskId,
                'process_id' => $overrides['process_id'] ?? $incident->process_id,
                'process_activity_id' => $overrides['process_activity_id'] ?? $incident->process_activity_id,
                'control_id' => $overrides['control_id'] ?? $incident->control_id,
                'current_escalation_level' => 0,
                'created_by' => $actor->id,
            ]);

            $incident->update(['linked_issue_id' => $issue->id]);

            AuditTrailService::record(
                $issue,
                'create',
                null,
                null,
                null,
                "Raised from Incident {$incident->incident_ref}",
            );

            AuditTrailService::record(
                $incident,
                'update',
                'linked_issue_id',
                null,
                (string) $issue->id,
                "Raised Issue {$issue->issue_reference}",
            );

            return $issue;
        });
    }

    /**
     * Build a unified timeline of Loss Events (including Near Misses) and Operational Incidents
     * linked to a Business Process directly or indirectly through mapped Risks.
     *
     * @return array{
     *     events: list<array<string, mixed>>,
     *     summary: array{total: int, loss_events: int, near_misses: int, incidents: int, total_net_loss_minor: int}
     * }
     */
    public function eventsForProcess(BusinessProcess $process, int $limit = 50): array
    {
        $orgId = (int) $process->organization_id;

        $directRiskIds = DB::table('risks')
            ->where('organization_id', $orgId)
            ->where('process_id', $process->id)
            ->whereNull('deleted_at')
            ->pluck('id');

        $mappedRiskIds = DB::table('risk_process_mappings')
            ->where('organization_id', $orgId)
            ->where('business_process_id', $process->id)
            ->pluck('risk_id');

        $processRiskIds = $directRiskIds->merge($mappedRiskIds)->unique()->values()->all();

        // Loss events: direct process_id OR risk_register_id in processRiskIds OR mapped via loss_event_risk_mappings
        $lossEventQuery = LossEvent::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($process, $processRiskIds, $orgId): void {
                $q->where('process_id', $process->id);
                if ($processRiskIds !== []) {
                    $q->orWhereIn('risk_register_id', $processRiskIds)
                        ->orWhereExists(function ($sub) use ($processRiskIds, $orgId): void {
                            $sub->select(DB::raw(1))
                                ->from('loss_event_risk_mappings as lerm')
                                ->whereColumn('lerm.loss_event_id', 'loss_events.id')
                                ->where('lerm.organization_id', $orgId)
                                ->whereIn('lerm.risk_id', $processRiskIds);
                        });
                }
            })
            ->orderByDesc('date_of_loss')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        // Incidents: direct process_id
        $incidents = Incident::query()
            ->where('organization_id', $orgId)
            ->where('process_id', $process->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $events = [];
        $lossCount = 0;
        $nearMissCount = 0;
        $incidentCount = 0;
        $totalNetLossMinor = 0;

        foreach ($lossEventQuery as $le) {
            $isNearMiss = (bool) $le->is_near_miss;
            $netMinor = max(
                0,
                (int) ($le->gross_loss_amount_kobo ?? 0)
                - (int) ($le->insurance_recovery_kobo ?? 0)
                - (int) ($le->other_recovery_kobo ?? 0)
            );

            if ($isNearMiss) {
                $nearMissCount++;
            } else {
                $lossCount++;
                $totalNetLossMinor += $netMinor;
            }

            $events[] = [
                'id' => $le->id,
                'kind' => $isNearMiss ? 'near_miss' : 'loss_event',
                'reference' => $le->event_reference,
                'title' => $le->title,
                'severity' => $le->event_severity,
                'status' => $le->current_status,
                'occurred_on' => $le->date_of_loss?->toDateString(),
                'net_loss_minor' => $netMinor,
                'currency' => $le->currency ?: 'NGN',
                'linked_issue_id' => $le->linked_issue_id,
                'url' => route('risk.loss-events.show', $le),
            ];
        }

        foreach ($incidents as $inc) {
            $incidentCount++;
            $netMinor = (int) ($inc->net_loss_minor ?? 0);
            // Avoid double-counting loss if incident is already promoted to a loss event in this feed
            if (! $inc->linked_loss_event_id) {
                $totalNetLossMinor += max(0, $netMinor);
            }

            $events[] = [
                'id' => $inc->id,
                'kind' => 'incident',
                'reference' => $inc->incident_ref,
                'title' => $inc->title,
                'severity' => $inc->severity,
                'status' => $inc->status,
                'occurred_on' => $inc->occurred_at?->toDateString() ?? $inc->detected_at?->toDateString(),
                'net_loss_minor' => $netMinor,
                'currency' => $inc->currency ?: 'NGN',
                'linked_issue_id' => $inc->linked_issue_id,
                'linked_loss_event_id' => $inc->linked_loss_event_id,
                'url' => route('risk.incidents.show', $inc),
            ];
        }

        usort($events, static fn (array $a, array $b): int => strcmp((string) ($b['occurred_on'] ?? ''), (string) ($a['occurred_on'] ?? '')));

        return [
            'events' => array_slice($events, 0, $limit),
            'summary' => [
                'total' => $lossCount + $nearMissCount + $incidentCount,
                'loss_events' => $lossCount,
                'near_misses' => $nearMissCount,
                'incidents' => $incidentCount,
                'total_net_loss_minor' => $totalNetLossMinor,
            ],
        ];
    }

    /**
     * Phase G: Sync a Loss Event's process link and M:N existing Risk Register mappings.
     * Never automatically creates a new risk — links only to existing tenant-scoped risks.
     *
     * @param  array{process_id?: int|null, risk_register_id?: int|null, mapped_risk_ids?: list<int>}  $payload
     */
    public function syncEventMappings(LossEvent $lossEvent, User $actor, array $payload): LossEvent
    {
        $orgId = (int) $lossEvent->organization_id;

        return DB::transaction(function () use ($lossEvent, $actor, $payload, $orgId): LossEvent {
            $updates = [];

            if (array_key_exists('process_id', $payload)) {
                $processId = $payload['process_id'] ? (int) $payload['process_id'] : null;
                if ($processId !== null) {
                    $validProcess = BusinessProcess::query()
                        ->where('organization_id', $orgId)
                        ->whereKey($processId)
                        ->exists();
                    if (! $validProcess) {
                        throw ValidationException::withMessages([
                            'process_id' => 'Selected process does not belong to this organization.',
                        ]);
                    }
                }
                $updates['process_id'] = $processId;
            }

            $mappedRiskIds = null;
            if (array_key_exists('mapped_risk_ids', $payload)) {
                $requested = array_values(array_unique(array_filter(array_map('intval', (array) $payload['mapped_risk_ids']))));
                $validRiskIds = $requested === []
                    ? []
                    : Risk::query()
                        ->where('organization_id', $orgId)
                        ->whereIn('id', $requested)
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();

                if (count($validRiskIds) !== count($requested)) {
                    throw ValidationException::withMessages([
                        'mapped_risk_ids' => 'One or more selected risks do not belong to this organization.',
                    ]);
                }

                $mappedRiskIds = $validRiskIds;
            }

            if (array_key_exists('risk_register_id', $payload)) {
                $primaryRiskId = $payload['risk_register_id'] ? (int) $payload['risk_register_id'] : null;
                if ($primaryRiskId !== null) {
                    $validPrimary = Risk::query()
                        ->where('organization_id', $orgId)
                        ->whereKey($primaryRiskId)
                        ->exists();
                    if (! $validPrimary) {
                        throw ValidationException::withMessages([
                            'risk_register_id' => 'Selected primary risk does not belong to this organization.',
                        ]);
                    }
                }
                $updates['risk_register_id'] = $primaryRiskId;
            } elseif ($mappedRiskIds !== null) {
                // Keep primary risk_register_id aligned if unset or removed from mapped list
                $currentPrimary = $lossEvent->risk_register_id ? (int) $lossEvent->risk_register_id : null;
                if ($currentPrimary === null || ! in_array($currentPrimary, $mappedRiskIds, true)) {
                    $updates['risk_register_id'] = $mappedRiskIds[0] ?? null;
                }
            }

            if ($updates !== []) {
                $updates['updated_by'] = $actor->id;
                $lossEvent->update($updates);
            }

            if ($mappedRiskIds !== null) {
                $finalPrimary = $lossEvent->risk_register_id ? (int) $lossEvent->risk_register_id : null;
                if ($finalPrimary !== null && ! in_array($finalPrimary, $mappedRiskIds, true)) {
                    $mappedRiskIds[] = $finalPrimary;
                }

                $syncData = [];
                foreach ($mappedRiskIds as $rid) {
                    $syncData[$rid] = ['organization_id' => $orgId];
                }
                $lossEvent->mappedRisks()->sync($syncData);
            }

            AuditTrailService::record(
                $lossEvent,
                'update',
                'mappings',
                null,
                json_encode([
                    'process_id' => $lossEvent->process_id,
                    'risk_register_id' => $lossEvent->risk_register_id,
                    'mapped_risk_ids' => $mappedRiskIds,
                ]),
                'Updated event-to-risk and process mappings',
            );

            return $lossEvent->fresh(['process', 'risk', 'mappedRisks']);
        });
    }

    /**
     * Phase G: Link a Loss Event to an existing Central Issue (without creating a duplicate).
     */
    public function linkLossEventToExistingIssue(LossEvent $lossEvent, Issue $issue, User $actor): Issue
    {
        if ((int) $issue->organization_id !== (int) $lossEvent->organization_id) {
            throw ValidationException::withMessages([
                'issue_id' => 'Selected issue does not belong to this organization.',
            ]);
        }

        return DB::transaction(function () use ($lossEvent, $issue, $actor): Issue {
            $oldIssueId = $lossEvent->linked_issue_id;
            $lossEvent->update([
                'linked_issue_id' => $issue->id,
                'updated_by' => $actor->id,
            ]);

            AuditTrailService::record(
                $lossEvent,
                'update',
                'linked_issue_id',
                $oldIssueId ? (string) $oldIssueId : null,
                (string) $issue->id,
                "Linked to existing Issue {$issue->issue_reference}",
            );

            AuditTrailService::record(
                $issue,
                'update',
                'loss_event_link',
                null,
                (string) $lossEvent->id,
                "Linked from Loss Event {$lossEvent->event_reference}",
            );

            return $issue;
        });
    }

    /**
     * Phase G: Trigger event-driven RCSA reassessment when a risk event materially changes exposure.
     *
     * Flags all linked risks with `review_required = true`, initiates or reuses a process RCSA
     * assessment when a Business Process is linked, records reassessment metadata + audit trail,
     * and notifies process & risk owners.
     *
     * @return array{loss_event: LossEvent, assessment: RcsaAssessment|null, flagged_risk_ids: list<int>}
     */
    public function triggerRcsaReassessment(LossEvent $lossEvent, User $actor, ?string $notes = null): array
    {
        $orgId = (int) $lossEvent->organization_id;

        return DB::transaction(function () use ($lossEvent, $actor, $notes, $orgId): array {
            $riskIds = $lossEvent->mappedRisks()->pluck('risks.id')->map(fn ($id) => (int) $id)->all();
            if ($lossEvent->risk_register_id) {
                $riskIds[] = (int) $lossEvent->risk_register_id;
            }
            $riskIds = array_values(array_unique(array_filter($riskIds)));

            if ($riskIds !== []) {
                Risk::query()
                    ->where('organization_id', $orgId)
                    ->whereIn('id', $riskIds)
                    ->update(['review_required' => true]);
            }

            // Resolve BusinessProcess: direct process_id -> primary/mapped risk's process_id -> risk_process_mappings
            $process = null;
            if ($lossEvent->process_id) {
                $process = BusinessProcess::query()
                    ->where('organization_id', $orgId)
                    ->find($lossEvent->process_id);
            }

            if (! $process && $riskIds !== []) {
                $processIdFromRisk = Risk::query()
                    ->where('organization_id', $orgId)
                    ->whereIn('id', $riskIds)
                    ->whereNotNull('process_id')
                    ->value('process_id');

                if (! $processIdFromRisk) {
                    $processIdFromRisk = DB::table('risk_process_mappings')
                        ->where('organization_id', $orgId)
                        ->whereIn('risk_id', $riskIds)
                        ->value('business_process_id');
                }

                if ($processIdFromRisk) {
                    $process = BusinessProcess::query()
                        ->where('organization_id', $orgId)
                        ->find($processIdFromRisk);
                }
            }

            $assessment = null;
            if ($process) {
                $initiation = app(RcsaProcessInitiationService::class);
                $assessment = $initiation->initiateForProcess($process, $actor);
            }

            $lossEvent->update([
                'reassessment_triggered_at' => now(),
                'reassessment_triggered_by' => $actor->id,
                'triggered_rcsa_assessment_id' => $assessment?->id,
                'reassessment_notes' => $notes ?: null,
                'updated_by' => $actor->id,
            ]);

            AuditTrailService::record(
                $lossEvent,
                'update',
                'reassessment_triggered_at',
                null,
                $assessment ? "RCSA #{$assessment->id}" : 'risks_flagged',
                $notes ?: 'Event-driven RCSA reassessment triggered',
            );

            // Notify process owner & risk owners (excluding actor)
            $recipientIds = [];
            if ($process?->owner_id) {
                $recipientIds[] = (int) $process->owner_id;
            }
            if ($process?->risk_owner_id) {
                $recipientIds[] = (int) $process->risk_owner_id;
            }
            if ($riskIds !== []) {
                $riskOwners = Risk::query()
                    ->where('organization_id', $orgId)
                    ->whereIn('id', $riskIds)
                    ->whereNotNull('risk_owner_id')
                    ->pluck('risk_owner_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $recipientIds = array_merge($recipientIds, $riskOwners);
            }

            $recipientIds = array_values(array_unique(array_filter(
                $recipientIds,
                fn (int $id) => $id > 0 && $id !== (int) $actor->id,
            )));

            if ($recipientIds !== []) {
                try {
                    NotificationService::sendMany(
                        $orgId,
                        $recipientIds,
                        'loss_event_reassessment_triggered',
                        "Risk Event Reassessment Triggered: {$lossEvent->event_reference}",
                        trim(sprintf(
                            'Loss event %s (%s) triggered an RCSA reassessment.%s',
                            $lossEvent->event_reference,
                            $lossEvent->title,
                            $notes ? " Notes: {$notes}" : ''
                        )),
                        [
                            'entity_type' => 'loss_event',
                            'entity_id' => $lossEvent->id,
                            'rcsa_assessment_id' => $assessment?->id,
                        ],
                        $assessment
                            ? route('rcsa.assessments.show', $assessment)
                            : route('risk.loss-events.show', $lossEvent),
                        'high',
                        'workflow',
                    );
                } catch (\Throwable) {
                    // Notification failure must not roll back reassessment trigger
                }
            }

            return [
                'loss_event' => $lossEvent->fresh(['reassessmentTriggeredBy', 'triggeredRcsaAssessment']),
                'assessment' => $assessment,
                'flagged_risk_ids' => $riskIds,
            ];
        });
    }

    /**
     * Phase G: Live Risk Event & Near-Miss signals for an RCSA Assessment's process and risks.
     *
     * @return array{
     *     total: int,
     *     loss_events: int,
     *     near_misses: int,
     *     reassessment_triggers: int,
     *     total_net_loss_naira: float,
     *     events: list<array<string, mixed>>
     * }
     */
    public function signalsForRcsaAssessment(RcsaAssessment $assessment, int $limit = 10): array
    {
        $orgId = (int) $assessment->organization_id;

        $lineRiskIds = $assessment->lines()
            ->whereNotNull('risk_id')
            ->pluck('risk_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $processId = $assessment->business_process_id ? (int) $assessment->business_process_id : null;

        if ($processId === null && $lineRiskIds === []) {
            return [
                'total' => 0,
                'loss_events' => 0,
                'near_misses' => 0,
                'reassessment_triggers' => 0,
                'total_net_loss_naira' => 0.0,
                'events' => [],
            ];
        }

        $query = LossEvent::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($processId, $lineRiskIds, $orgId, $assessment): void {
                $applied = false;
                if ($processId !== null) {
                    $q->where('process_id', $processId);
                    $applied = true;
                }
                if ($lineRiskIds !== []) {
                    $method = $applied ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('risk_register_id', $lineRiskIds);
                    $q->orWhereExists(function ($sub) use ($lineRiskIds, $orgId): void {
                        $sub->select(DB::raw(1))
                            ->from('loss_event_risk_mappings as lerm')
                            ->whereColumn('lerm.loss_event_id', 'loss_events.id')
                            ->where('lerm.organization_id', $orgId)
                            ->whereIn('lerm.risk_id', $lineRiskIds);
                    });
                }
                $q->orWhere('triggered_rcsa_assessment_id', $assessment->id);
            })
            ->orderByDesc('date_of_loss')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        $lossCount = 0;
        $nearMissCount = 0;
        $triggerCount = 0;
        $totalNetKobo = 0;
        $rows = [];

        foreach ($query as $le) {
            $isNearMiss = (bool) $le->is_near_miss;
            $netKobo = max(
                0,
                (int) ($le->gross_loss_amount_kobo ?? 0)
                - (int) ($le->insurance_recovery_kobo ?? 0)
                - (int) ($le->other_recovery_kobo ?? 0)
            );

            if ($isNearMiss) {
                $nearMissCount++;
            } else {
                $lossCount++;
                $totalNetKobo += $netKobo;
            }
            if ($le->reassessment_triggered_at) {
                $triggerCount++;
            }

            $rows[] = [
                'id' => $le->id,
                'reference' => $le->event_reference,
                'title' => $le->title,
                'is_near_miss' => $isNearMiss,
                'severity' => $le->event_severity,
                'status' => $le->current_status,
                'date_of_loss' => $le->date_of_loss?->toDateString(),
                'net_loss_naira' => round($netKobo / 100, 2),
                'currency' => $le->currency ?: 'NGN',
                'triggered_reassessment' => $le->reassessment_triggered_at !== null,
                'url' => route('risk.loss-events.show', $le),
            ];
        }

        return [
            'total' => count($rows),
            'loss_events' => $lossCount,
            'near_misses' => $nearMissCount,
            'reassessment_triggers' => $triggerCount,
            'total_net_loss_naira' => round($totalNetKobo / 100, 2),
            'events' => $rows,
        ];
    }

    private function mapIncidentSeverityToLossEvent(?string $severity): string
    {
        return match (strtolower((string) $severity)) {
            'critical' => 'CATASTROPHIC',
            'high' => 'MAJOR',
            'medium' => 'MODERATE',
            'low' => 'MINOR',
            default => 'MODERATE',
        };
    }

    private function mapIncidentBaselToLossEvent(?string $basel): string
    {
        return match (strtolower((string) $basel)) {
            'internal fraud' => 'INTERNAL_FRAUD',
            'external fraud' => 'EXTERNAL_FRAUD',
            'employment practices' => 'EMPLOYMENT_PRACTICES',
            'clients products & business practices' => 'CLIENTS_PRODUCTS',
            'damage to physical assets' => 'DAMAGE_PHYSICAL_ASSETS',
            'business disruption & system failures' => 'BUSINESS_DISRUPTION',
            'execution delivery & process mgmt' => 'EXECUTION_DELIVERY',
            default => 'EXECUTION_DELIVERY',
        };
    }

    private function mapLossSeverityToIssuePriority(?string $severity): string
    {
        return match (strtolower((string) $severity)) {
            'catastrophic' => 'CRITICAL',
            'major' => 'HIGH',
            'moderate' => 'MEDIUM',
            'minor', 'insignificant' => 'LOW',
            default => 'MEDIUM',
        };
    }

    private function mapIncidentSeverityToIssuePriority(?string $severity): string
    {
        return match (strtolower((string) $severity)) {
            'critical' => 'CRITICAL',
            'high' => 'HIGH',
            'medium' => 'MEDIUM',
            'low' => 'LOW',
            default => 'MEDIUM',
        };
    }
}
