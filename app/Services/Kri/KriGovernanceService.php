<?php

namespace App\Services\Kri;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\GraphObject;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\KriReadingRevision;
use App\Models\KriThresholdChangeRequest;
use App\Models\MeasureBreach;
use App\Models\MeasureThreshold;
use App\Models\MeasureValue;
use App\Models\Period;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Risk;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\KriMeasureBridge;
use App\Services\MeasureService;
use App\Services\Rcsa\RcsaProcessInitiationService;
use App\Support\Kri\KriBandRule;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Phase 4 — KRI Governance & Immutable Readings.
 *
 * Provides:
 *  1. Append-only immutable reading ledger with supersession (correctReading / recordRevision).
 *  2. Governed threshold change requests with Maker-Checker SoD (requestThresholdChange / decideThresholdChange).
 *  3. Canonical Process & Control mapping synchronization (syncMappings).
 */
class KriGovernanceService
{
    public function __construct(
        private readonly KriMeasureBridge $bridge,
        private readonly MeasureService $measures,
    ) {}

    /**
     * Append a revision entry to the immutable ledger for a newly recorded reading.
     * If an active revision already exists for the same (kri, period), it is marked
     * superseded and linked via supersedes_revision_id.
     */
    public function recordRevision(
        KeyRiskIndicator $kri,
        MeasureValue $measureValue,
        Period $period,
        ?int $actorId = null,
        ?string $correctionReason = null,
        ?string $notes = null,
    ): KriReadingRevision {
        return DB::transaction(function () use ($kri, $measureValue, $period, $actorId, $correctionReason, $notes): KriReadingRevision {
            $previous = KriReadingRevision::withoutGlobalScopes()
                ->where('kri_id', $kri->id)
                ->where('period_id', $period->id)
                ->where('is_superseded', false)
                ->orderByDesc('revision_number')
                ->lockForUpdate()
                ->first();

            $revisionNumber = 1;
            $supersedesId = null;

            if ($previous !== null) {
                $previous->forceFill(['is_superseded' => true])->save();
                $revisionNumber = $previous->revision_number + 1;
                $supersedesId = $previous->id;
            }

            return KriReadingRevision::withoutGlobalScopes()->create([
                'organization_id' => $kri->organization_id,
                'kri_id' => $kri->id,
                'measure_value_id' => $measureValue->id,
                'period_id' => $period->id,
                'revision_number' => $revisionNumber,
                'supersedes_revision_id' => $supersedesId,
                'is_superseded' => false,
                'value' => $measureValue->value,
                'rag_band' => $measureValue->rag_band,
                'data_source' => $measureValue->source ?? 'manual',
                'evidence_ref' => $measureValue->evidence_ref,
                'notes' => $notes ?? $measureValue->note,
                'correction_reason' => $correctionReason,
                'entered_by' => $actorId ?? $measureValue->entered_by,
                'entered_at' => $measureValue->entered_at ?? now(),
            ]);
        });
    }

    /**
     * Correct an existing reading via append-only supersession.
     *
     * The prior historical value is preserved verbatim in kri_reading_revisions
     * (backfilled as revision #1 if it pre-dated the ledger), marked is_superseded = true,
     * and a new immutable revision is appended referencing supersedes_revision_id.
     *
     * @return array{value: MeasureValue, revision: KriReadingRevision, superseded: KriReadingRevision, band: ?string}
     */
    public function correctReading(
        KeyRiskIndicator $kri,
        MeasureValue $originalReading,
        float $newValue,
        string $correctionReason,
        User $actor,
        ?string $notes = null,
    ): array {
        $measure = $this->bridge->measureFor($kri);
        $objectId = $this->measures->objectIdFor($kri);

        if ($measure === null || $objectId === null
            || (int) $originalReading->measure_id !== (int) $measure->id
            || (int) $originalReading->object_id !== (int) $objectId) {
            throw new DomainException('The specified reading does not belong to this KRI.');
        }

        $period = $originalReading->period ?? Period::withoutGlobalScopes()->findOrFail($originalReading->period_id);

        return DB::transaction(function () use ($kri, $measure, $originalReading, $period, $newValue, $correctionReason, $actor, $notes): array {
            $previous = KriReadingRevision::withoutGlobalScopes()
                ->where('kri_id', $kri->id)
                ->where('period_id', $period->id)
                ->where('is_superseded', false)
                ->orderByDesc('revision_number')
                ->lockForUpdate()
                ->first();

            // Snapshot pre-existing reading as immutable revision #1 before superseding.
            if ($previous === null) {
                $previous = KriReadingRevision::withoutGlobalScopes()->create([
                    'organization_id' => $kri->organization_id,
                    'kri_id' => $kri->id,
                    'measure_value_id' => $originalReading->id,
                    'period_id' => $period->id,
                    'revision_number' => 1,
                    'supersedes_revision_id' => null,
                    'is_superseded' => true,
                    'value' => $originalReading->value,
                    'rag_band' => $originalReading->rag_band,
                    'data_source' => $originalReading->source ?? 'manual',
                    'evidence_ref' => $originalReading->evidence_ref,
                    'notes' => $originalReading->note,
                    'correction_reason' => null,
                    'entered_by' => $originalReading->entered_by,
                    'entered_at' => $originalReading->entered_at ?? $originalReading->created_at,
                ]);
            } else {
                $previous->forceFill(['is_superseded' => true])->save();
            }

            // Update active fact row in measure_values and reconcile breach.
            $updatedValue = $this->measures->record($measure, $kri, $period, $newValue, [
                'organization_id' => (int) $kri->organization_id,
                'scenario' => $originalReading->scenario ?? 'actual',
                'entered_by' => $actor->id,
                'entered_at' => now()->toDateTimeString(),
                'source' => 'correction',
                'evidence_ref' => $originalReading->evidence_ref,
                'note' => $notes ?? $correctionReason,
                'detect_breach' => true,
            ]);

            // Keep KRI current_value / current_status in step when correcting the latest period.
            $periodDate = $period->end_date ? CarbonImmutable::parse($period->end_date) : CarbonImmutable::now();
            $lastMeasured = $kri->last_measurement_date ?? $kri->last_measurement_at;

            if ($lastMeasured === null || $periodDate->gte(CarbonImmutable::parse($lastMeasured)->startOfMonth())) {
                $kri->forceFill([
                    'current_value' => $newValue,
                    'current_status' => $updatedValue->rag_band ?? $kri->current_status,
                ])->save();
            }

            $newRevision = KriReadingRevision::withoutGlobalScopes()->create([
                'organization_id' => $kri->organization_id,
                'kri_id' => $kri->id,
                'measure_value_id' => $updatedValue->id,
                'period_id' => $period->id,
                'revision_number' => $previous->revision_number + 1,
                'supersedes_revision_id' => $previous->id,
                'is_superseded' => false,
                'value' => $updatedValue->value,
                'rag_band' => $updatedValue->rag_band,
                'data_source' => 'correction',
                'evidence_ref' => $updatedValue->evidence_ref,
                'notes' => $notes,
                'correction_reason' => $correctionReason,
                'entered_by' => $actor->id,
                'entered_at' => now(),
            ]);

            AuditTrailService::record(
                $kri,
                'reading_corrected',
                "period:{$period->name}",
                (string) $previous->value,
                (string) $newRevision->value,
                $correctionReason,
            );

            return [
                'value' => $updatedValue,
                'revision' => $newRevision,
                'superseded' => $previous,
                'band' => $updatedValue->rag_band,
            ];
        });
    }

    /**
     * Submit a governed threshold change request (Maker step).
     */
    public function requestThresholdChange(
        KeyRiskIndicator $kri,
        ?float $newGreenThreshold,
        ?float $newRedThreshold,
        string $changeReason,
        User $actor,
        ?string $direction = null,
    ): KriThresholdChangeRequest {
        $resolvedDirection = $direction
            ?: ($kri->threshold_direction === 'lower_worse' ? 'lower_is_worse' : 'higher_is_worse');

        $changeRequest = KriThresholdChangeRequest::withoutGlobalScopes()->create([
            'organization_id' => $kri->organization_id,
            'kri_id' => $kri->id,
            'direction' => $resolvedDirection,
            'old_green_threshold' => $kri->green_threshold,
            'old_red_threshold' => $kri->red_threshold,
            'new_green_threshold' => $newGreenThreshold,
            'new_red_threshold' => $newRedThreshold,
            'change_reason' => $changeReason,
            'status' => KriThresholdChangeRequest::STATUS_PENDING,
            'requested_by' => $actor->id,
            'requested_at' => now(),
        ]);

        AuditTrailService::record(
            $kri,
            'threshold_change_requested',
            'thresholds',
            json_encode(['green' => $kri->green_threshold, 'red' => $kri->red_threshold]) ?: null,
            json_encode(['green' => $newGreenThreshold, 'red' => $newRedThreshold]) ?: null,
            $changeReason,
        );

        return $changeRequest;
    }

    /**
     * Approve or reject a pending threshold change request (Checker step).
     * Enforces Maker-Checker SoD: the requester cannot decide their own request.
     *
     * @throws AuthorizationException
     * @throws DomainException
     */
    public function decideThresholdChange(
        KriThresholdChangeRequest $changeRequest,
        string $decision,
        ?string $decisionNotes,
        User $actor,
    ): KriThresholdChangeRequest {
        if (! $changeRequest->isPending()) {
            throw new DomainException('This threshold change request has already been decided.');
        }

        if (! in_array($decision, [KriThresholdChangeRequest::STATUS_APPROVED, KriThresholdChangeRequest::STATUS_REJECTED], true)) {
            throw new DomainException("Invalid threshold change decision '{$decision}'.");
        }

        if ((int) $changeRequest->requested_by === (int) $actor->id) {
            throw new AuthorizationException(
                'Maker-checker separation of duties: you cannot approve or reject your own threshold change request.'
            );
        }

        return DB::transaction(function () use ($changeRequest, $decision, $decisionNotes, $actor): KriThresholdChangeRequest {
            $originalRequest = $changeRequest->getAttributes();
            $kri = $changeRequest->kri()->lockForUpdate()->firstOrFail();

            if ($decision === KriThresholdChangeRequest::STATUS_APPROVED) {
                $originalKri = $kri->getAttributes();

                $columns = KriBandRule::bandColumns(
                    $changeRequest->direction,
                    $changeRequest->new_green_threshold,
                    $changeRequest->new_red_threshold,
                );

                $kri->fill(array_merge($columns, [
                    'direction' => $changeRequest->direction,
                    'threshold_direction' => $changeRequest->direction === 'lower_is_worse' ? 'lower_worse' : 'higher_worse',
                ]));
                $kri->save();

                $measure = $this->bridge->syncDefinition($kri);
                $objectId = $this->measures->objectIdFor($kri);

                // Stamp the checker as approver on the newly created effective-dated threshold row.
                if ($objectId !== null) {
                    MeasureThreshold::withoutGlobalScopes()
                        ->where('measure_id', $measure->id)
                        ->where('object_id', $objectId)
                        ->whereNull('effective_to')
                        ->update([
                            'approved_by' => $actor->id,
                            'approved_at' => now(),
                        ]);
                }

                AuditTrailService::recordChanges($kri, $originalKri, $changeRequest->change_reason);
            }

            $changeRequest->fill([
                'status' => $decision,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'decision_notes' => $decisionNotes,
            ]);
            $changeRequest->save();

            AuditTrailService::record(
                $kri,
                "threshold_change_{$decision}",
                'threshold_change_request_id',
                (string) $changeRequest->id,
                $decision,
                $decisionNotes ?? $changeRequest->change_reason,
            );

            return $changeRequest->fresh(['requester', 'decider', 'kri']);
        });
    }

    /**
     * Sync canonical KRI <-> Process, KRI <-> Control, and (optionally) KRI <-> Risk M:N mappings.
     *
     * @param  list<int>  $processIds
     * @param  list<int>  $controlIds
     * @param  list<int>|null  $riskIds
     * @return array{process_ids: list<int>, control_ids: list<int>, risk_ids?: list<int>}
     */
    public function syncMappings(
        KeyRiskIndicator $kri,
        array $processIds,
        array $controlIds,
        User $actor,
        ?array $riskIds = null,
    ): array {
        $orgId = (int) $kri->organization_id;

        $validProcessIds = BusinessProcess::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereIn('id', array_map('intval', $processIds))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $validControlIds = Control::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereIn('id', array_map('intval', $controlIds))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $validRiskIds = null;
        if ($riskIds !== null) {
            $validRiskIds = Risk::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->whereIn('id', array_map('intval', $riskIds))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
        }

        $processSync = [];
        foreach ($validProcessIds as $id) {
            $processSync[$id] = ['organization_id' => $orgId];
        }

        $controlSync = [];
        foreach ($validControlIds as $id) {
            $controlSync[$id] = ['organization_id' => $orgId];
        }

        DB::transaction(function () use ($kri, $processSync, $controlSync, $validProcessIds, $validControlIds, $validRiskIds): void {
            $kri->processes()->sync($processSync);
            $kri->controls()->sync($controlSync);

            $payload = [
                'process_ids' => $validProcessIds,
                'control_ids' => $validControlIds,
            ];

            if ($validRiskIds !== null) {
                $kri->risks()->sync($validRiskIds);
                $payload['risk_ids'] = $validRiskIds;
            }

            AuditTrailService::record(
                $kri,
                'mappings_updated',
                'kri_mappings',
                null,
                json_encode($payload) ?: null,
            );
        });

        $result = [
            'process_ids' => $validProcessIds,
            'control_ids' => $validControlIds,
        ];

        if ($validRiskIds !== null) {
            $result['risk_ids'] = $validRiskIds;
        }

        return $result;
    }

    /**
     * Phase F (#49): Maker-Checker approval/rejection of a KRI definition.
     *
     * @throws AuthorizationException
     * @throws DomainException
     */
    public function decideKriApproval(
        KeyRiskIndicator $kri,
        string $decision,
        ?string $notes,
        User $actor,
    ): KeyRiskIndicator {
        if (! in_array($decision, [KeyRiskIndicator::APPROVAL_APPROVED, KeyRiskIndicator::APPROVAL_REJECTED], true)) {
            throw new DomainException("Invalid KRI approval decision '{$decision}'.");
        }

        if ($kri->created_by !== null && (int) $kri->created_by === (int) $actor->id) {
            throw new AuthorizationException(
                'Maker-checker separation of duties: you cannot approve or reject a KRI definition you created.'
            );
        }

        $previous = $kri->approval_status ?? KeyRiskIndicator::APPROVAL_PENDING;

        $kri->forceFill([
            'approval_status' => $decision,
            'approved_by' => $actor->id,
            'approved_at' => now(),
            'approval_notes' => $notes,
        ])->save();

        AuditTrailService::record(
            $kri,
            "kri_definition_{$decision}",
            'approval_status',
            $previous,
            $decision,
            $notes,
        );

        return $kri->fresh(['approver', 'owner', 'dataProvider']);
    }

    /**
     * Phase F (#49): Maker-Checker validation/rejection of a KRI reading revision.
     * Preserves immutable value/band fields while stamping validation metadata.
     *
     * @throws AuthorizationException
     * @throws DomainException
     */
    public function validateReadingRevision(
        KriReadingRevision $revision,
        string $decision,
        ?string $notes,
        User $actor,
    ): KriReadingRevision {
        if (! in_array($decision, [KriReadingRevision::VALIDATION_VALIDATED, KriReadingRevision::VALIDATION_REJECTED], true)) {
            throw new DomainException("Invalid reading validation decision '{$decision}'.");
        }

        if ($revision->entered_by !== null && (int) $revision->entered_by === (int) $actor->id) {
            throw new AuthorizationException(
                'Maker-checker separation of duties: you cannot validate a KRI reading you entered.'
            );
        }

        $previous = $revision->validation_status ?? KriReadingRevision::VALIDATION_PENDING;

        $revision->forceFill([
            'validation_status' => $decision,
            'validated_by' => $actor->id,
            'validated_at' => now(),
            'validation_notes' => $notes,
        ])->save();

        $kri = $revision->kri;
        if ($kri !== null) {
            AuditTrailService::record(
                $kri,
                "reading_{$decision}",
                "revision:{$revision->revision_number}",
                $previous,
                $decision,
                $notes,
            );
        }

        return $revision->fresh(['validatedBy', 'enteredBy', 'period']);
    }

    /**
     * Phase F (#50): Document investigation disposition for a KRI breach.
     * A breach does not automatically prove control failure and never deactivates the KRI.
     *
     * @throws DomainException
     */
    public function recordBreachDisposition(
        MeasureBreach $breach,
        string $disposition,
        ?string $notes,
        User $actor,
    ): MeasureBreach {
        if (! in_array($disposition, MeasureBreach::DISPOSITIONS, true)) {
            throw new DomainException("Invalid breach disposition '{$disposition}'.");
        }

        $previous = $breach->disposition;

        $breach->forceFill([
            'disposition' => $disposition,
            'disposition_notes' => $notes ?? $breach->disposition_notes,
            'disposition_by' => $actor->id,
            'disposition_at' => now(),
            'status' => $breach->status === 'open' ? 'acknowledged' : $breach->status,
            'acknowledged_by' => $breach->acknowledged_by ?? $actor->id,
            'acknowledged_at' => $breach->acknowledged_at ?? now(),
        ])->save();

        AuditTrailService::record(
            $breach,
            'breach_disposition_recorded',
            'disposition',
            $previous,
            $disposition,
            $notes,
        );

        return $breach->fresh(['dispositionBy', 'linkedIssue', 'triggeredRcsaAssessment']);
    }

    /**
     * Phase F (#52): Link a KRI breach to an EXISTING Issue rather than creating a duplicate.
     *
     * @throws DomainException
     */
    public function linkBreachToExistingIssue(
        MeasureBreach $breach,
        Issue $issue,
        User $actor,
        ?string $notes = null,
    ): MeasureBreach {
        if ((int) $issue->organization_id !== (int) $breach->organization_id) {
            throw new DomainException('The selected issue does not belong to this organization.');
        }

        return DB::transaction(function () use ($breach, $issue, $actor, $notes): MeasureBreach {
            $previousIssueId = $breach->linked_issue_id;

            $breach->forceFill([
                'linked_issue_id' => $issue->id,
                'disposition' => 'issue_linked',
                'disposition_notes' => $notes ?? $breach->disposition_notes,
                'disposition_by' => $actor->id,
                'disposition_at' => now(),
                'status' => $breach->status === 'open' ? 'acknowledged' : $breach->status,
                'acknowledged_by' => $breach->acknowledged_by ?? $actor->id,
                'acknowledged_at' => $breach->acknowledged_at ?? now(),
            ])->save();

            $kri = $this->resolveKriForBreach($breach);
            if ($kri !== null) {
                try {
                    $issue->relate('derives_from', $kri, ['relationship_type' => 'kri_breach']);
                } catch (Throwable) {
                    // Edge may already exist; link on measure_breaches is canonical.
                }
            }

            AuditTrailService::record(
                $breach,
                'breach_linked_to_issue',
                'linked_issue_id',
                $previousIssueId !== null ? (string) $previousIssueId : null,
                (string) $issue->id,
                $notes ?? "Linked to existing issue {$issue->issue_reference}",
            );

            return $breach->fresh(['linkedIssue', 'dispositionBy']);
        });
    }

    /**
     * Phase F (#53): Allow a material KRI breach to trigger RCSA reassessment.
     *
     * Flags all risks linked to the KRI for review (`review_required = true`) and,
     * when the KRI is mapped to a Business Process, initiates (or resumes) a
     * process-scoped RCSA assessment via RcsaProcessInitiationService.
     *
     * @return array{breach: MeasureBreach, flagged_risk_ids: list<int>, assessment: ?RcsaAssessment}
     */
    public function triggerRcsaReassessment(
        MeasureBreach $breach,
        User $actor,
        ?string $reason = null,
        ?int $rcsaCycleId = null,
    ): array {
        $kri = $this->resolveKriForBreach($breach);

        if ($kri === null) {
            throw new DomainException('Could not resolve the Key Risk Indicator associated with this breach.');
        }

        $kri->loadMissing(['risk', 'risks', 'processes']);

        return DB::transaction(function () use ($breach, $kri, $actor, $reason, $rcsaCycleId): array {
            $risksToFlag = collect();
            if ($kri->risk !== null) {
                $risksToFlag->push($kri->risk);
            }
            foreach ($kri->risks as $mappedRisk) {
                $risksToFlag->push($mappedRisk);
            }
            $risksToFlag = $risksToFlag->unique('id')->values();

            $flaggedRiskIds = [];
            foreach ($risksToFlag as $risk) {
                $risk->forceFill([
                    'review_required' => true,
                    'next_review_date' => now()->addDays(7),
                ])->save();

                $flaggedRiskIds[] = (int) $risk->id;

                AuditTrailService::record(
                    $risk,
                    'reassessment_triggered_by_kri_breach',
                    'review_required',
                    '0',
                    '1',
                    $reason ?? "Triggered by KRI {$kri->kri_code} breach #{$breach->id}",
                );
            }

            $assessment = null;
            $primaryProcess = $kri->processes->first();
            if ($primaryProcess !== null) {
                try {
                    $assessment = app(RcsaProcessInitiationService::class)
                        ->initiateForProcess($primaryProcess, $actor, $rcsaCycleId);
                } catch (Throwable) {
                    // Process may lack a BU or methodology; risk review flags still apply.
                    $assessment = null;
                }
            }

            $breach->forceFill([
                'disposition' => 'reassessment_triggered',
                'disposition_notes' => $reason ?? $breach->disposition_notes,
                'disposition_by' => $actor->id,
                'disposition_at' => now(),
                'reassessment_triggered_at' => now(),
                'reassessment_triggered_by' => $actor->id,
                'triggered_rcsa_assessment_id' => $assessment?->id ?? $breach->triggered_rcsa_assessment_id,
                'status' => $breach->status === 'open' ? 'acknowledged' : $breach->status,
                'acknowledged_by' => $breach->acknowledged_by ?? $actor->id,
                'acknowledged_at' => $breach->acknowledged_at ?? now(),
            ])->save();

            AuditTrailService::record(
                $breach,
                'rcsa_reassessment_triggered',
                'triggered_rcsa_assessment_id',
                null,
                $assessment !== null ? (string) $assessment->id : 'risk_review_flagged',
                $reason ?? "Triggered reassessment from KRI {$kri->kri_code}",
            );

            return [
                'breach' => $breach->fresh(['reassessmentTriggeredBy', 'triggeredRcsaAssessment']),
                'flagged_risk_ids' => $flaggedRiskIds,
                'assessment' => $assessment,
            ];
        });
    }

    /**
     * Phase F (#53): Resolve live KRI monitoring signals for an RCSA Assessment
     * (covering KRIs linked to its Business Process and/or any Risk in its lines).
     *
     * @return array{total: int, red: int, amber: int, green: int, open_breaches: int, items: list<array<string, mixed>>}
     */
    public function signalsForRcsaAssessment(RcsaAssessment $assessment): array
    {
        $orgId = (int) $assessment->organization_id;
        $processId = $assessment->business_process_id;
        $riskIds = $assessment->lines()
            ->whereNotNull('risk_id')
            ->pluck('risk_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $kriIds = collect();

        if ($processId !== null) {
            $kriIds = $kriIds->merge(
                DB::table('kri_process_mappings')
                    ->where('organization_id', $orgId)
                    ->where('business_process_id', $processId)
                    ->pluck('kri_id')
            );
        }

        if ($riskIds !== []) {
            $kriIds = $kriIds->merge(
                KeyRiskIndicator::withoutGlobalScopes()
                    ->where('organization_id', $orgId)
                    ->whereIn('risk_id', $riskIds)
                    ->pluck('id')
            );

            $kriIds = $kriIds->merge(
                DB::table('risk_kri_mapping')
                    ->whereIn('risk_id', $riskIds)
                    ->pluck('kri_id')
            );
        }

        $uniqueKriIds = $kriIds->map(fn ($id) => (int) $id)->unique()->values()->all();

        if ($uniqueKriIds === []) {
            return [
                'total' => 0,
                'red' => 0,
                'amber' => 0,
                'green' => 0,
                'open_breaches' => 0,
                'items' => [],
            ];
        }

        $kris = KeyRiskIndicator::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereIn('id', $uniqueKriIds)
            ->where('is_active', true)
            ->orderByRaw("CASE current_status WHEN 'red' THEN 0 WHEN 'amber' THEN 1 WHEN 'yellow' THEN 2 WHEN 'green' THEN 3 ELSE 4 END")
            ->orderBy('kri_code')
            ->get();

        $objectIdsByKri = GraphObject::query()
            ->where('organization_id', $orgId)
            ->where('source_model_type', 'key_risk_indicator')
            ->whereIn('source_model_id', $kris->pluck('id')->all())
            ->pluck('id', 'source_model_id');

        $breachCountsByObject = $objectIdsByKri->isEmpty()
            ? collect()
            : MeasureBreach::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->whereIn('object_id', $objectIdsByKri->values()->all())
                ->whereIn('status', ['open', 'acknowledged'])
                ->selectRaw('object_id, COUNT(*) as cnt')
                ->groupBy('object_id')
                ->pluck('cnt', 'object_id');

        $items = $kris->map(function (KeyRiskIndicator $kri) use ($objectIdsByKri, $breachCountsByObject): array {
            $objId = $objectIdsByKri[$kri->id] ?? null;
            $openBreaches = $objId !== null ? (int) ($breachCountsByObject[$objId] ?? 0) : 0;

            return [
                'id' => (int) $kri->id,
                'code' => $kri->kri_code,
                'name' => $kri->name,
                'status' => $kri->current_status,
                'current_value' => $kri->current_value === null ? null : (float) $kri->current_value,
                'unit' => $kri->unit_of_measure,
                'frequency' => $kri->measurement_frequency,
                'open_breaches' => $openBreaches,
                'url' => route('risk.kri.show', $kri),
            ];
        })->values()->all();

        return [
            'total' => count($items),
            'red' => $kris->where('current_status', 'red')->count(),
            'amber' => $kris->whereIn('current_status', ['amber', 'yellow'])->count(),
            'green' => $kris->where('current_status', 'green')->count(),
            'open_breaches' => array_sum(array_column($items, 'open_breaches')),
            'items' => $items,
        ];
    }

    private function resolveKriForBreach(MeasureBreach $breach): ?KeyRiskIndicator
    {
        $sourceId = GraphObject::query()
            ->where('id', $breach->object_id)
            ->where('source_model_type', 'key_risk_indicator')
            ->value('source_model_id');

        if ($sourceId === null) {
            return null;
        }

        return KeyRiskIndicator::withoutGlobalScopes()
            ->where('organization_id', $breach->organization_id)
            ->find((int) $sourceId);
    }
}
