<?php

namespace App\Services\Issues;

use App\Models\Issue;
use App\Models\IssueActionTask;
use App\Models\IssueProgressUpdate;
use App\Models\IssueRemediationAction;
use App\Models\Rcsa\RcsaActionPlan;
use App\Models\Rcsa\RcsaAssessmentLine;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\ReferenceCodeService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Phase 3: Cross-module integration between RCSA findings, Central Issues,
 * Issue Remediation Actions (with Maker-Checker verification), and RCSA Action Plan evidence.
 */
class IssueIntegrationService
{
    /**
     * Create a new Central Issue directly from an RCSA assessment line,
     * preserving full traceability (source_module, assessment, line, process, risk)
     * and linking any unlinked RCSA action plans on that line to the new Issue.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function createFromRcsaLine(RcsaAssessmentLine $line, User $actor, array $overrides = []): Issue
    {
        $line->loadMissing(['assessment', 'actionPlans']);
        $assessment = $line->assessment;

        return DB::transaction(function () use ($line, $assessment, $actor, $overrides): Issue {
            $issueReference = ReferenceCodeService::generate('issues', 'issue_reference', 'ISS');

            $priority = $overrides['priority'] ?? $this->mapResidualLevelToPriority($line->residual_level);
            $title = $overrides['title']
                ?? sprintf('RCSA Finding (%s): %s', $line->risk_no ?: "Line #{$line->id}", Str::limit((string) $line->potential_risk, 120));

            $description = $overrides['description']
                ?? trim(implode("\n\n", array_filter([
                    $line->potential_risk ? "Potential Risk: {$line->potential_risk}" : null,
                    $line->getAttribute('existing_controls') ? 'Existing Controls: '.$line->getAttribute('existing_controls') : null,
                    $line->residual_level ? "Residual Rating: {$line->residual_level}" : null,
                    $line->appetite_status ? "Appetite Status: {$line->appetite_status}" : null,
                ])));

            $issue = Issue::create([
                'organization_id' => $line->organization_id,
                'issue_reference' => $issueReference,
                'title' => $title,
                'description' => $description !== '' ? $description : 'Issue raised from RCSA assessment finding.',
                'issue_source' => 'risk_assessment',
                'source_module' => 'rcsa',
                'source_record_id' => $line->id,
                'issue_category' => $overrides['issue_category'] ?? 'Control Weakness',
                'priority' => $priority,
                'issue_status' => 'OPEN',
                'business_unit_id' => $overrides['business_unit_id'] ?? $line->business_unit_id ?? $assessment?->business_unit_id,
                'responsible_owner_id' => $overrides['responsible_owner_id'] ?? $line->actionPlans->first()->owner_id ?? $actor->id,
                'remediation_due_date' => $overrides['remediation_due_date'] ?? $line->actionPlans->first()?->target_date?->toDateString(),
                'risk_register_id' => $line->risk_id,
                'rcsa_assessment_id' => $line->assessment_id,
                'rcsa_assessment_line_id' => $line->id,
                'process_id' => $overrides['process_id'] ?? $assessment?->business_process_id,
                'process_activity_id' => $overrides['process_activity_id'] ?? null,
                'control_id' => $overrides['control_id'] ?? null,
                'current_escalation_level' => 0,
                'created_by' => $actor->id,
            ]);

            // Link any unlinked RCSA action plans on this line to the created issue
            RcsaActionPlan::query()
                ->where('line_id', $line->id)
                ->whereNull('issue_id')
                ->update(['issue_id' => $issue->id]);

            AuditTrailService::record($issue, 'create');

            return $issue->refresh();
        });
    }

    /**
     * Link an existing same-tenant Issue to an RCSA assessment line (and its assessment/process).
     */
    public function linkExistingIssueToRcsaLine(Issue $issue, RcsaAssessmentLine $line, User $actor): Issue
    {
        if ((int) $issue->organization_id !== (int) $line->organization_id) {
            throw new RuntimeException('Issue and RCSA assessment line must belong to the same organization.');
        }

        $line->loadMissing('assessment');

        return DB::transaction(function () use ($issue, $line, $actor): Issue {
            $original = $issue->getAttributes();

            $issue->forceFill([
                'source_module' => $issue->source_module ?? 'rcsa',
                'source_record_id' => $issue->source_record_id ?? $line->id,
                'rcsa_assessment_id' => $line->assessment_id,
                'rcsa_assessment_line_id' => $line->id,
                'process_id' => $issue->process_id ?? $line->assessment?->business_process_id,
                'risk_register_id' => $issue->risk_register_id ?? $line->risk_id,
                'updated_by' => $actor->id,
            ])->save();

            RcsaActionPlan::query()
                ->where('line_id', $line->id)
                ->whereNull('issue_id')
                ->update(['issue_id' => $issue->id]);

            AuditTrailService::recordChanges($issue, $original);

            return $issue->refresh();
        });
    }

    /**
     * Verify a completed IssueRemediationAction with Maker-Checker SoD.
     *
     * The verifier cannot be the user who completed the action (or its owner if completed_by is null).
     */
    public function verifyRemediationAction(IssueRemediationAction $action, User $actor, ?string $notes = null): IssueRemediationAction
    {
        if ($action->status !== 'completed') {
            throw new RuntimeException('Only a completed remediation action can be verified.');
        }

        if ($action->isVerified()) {
            throw new RuntimeException('This remediation action has already been verified.');
        }

        $makerId = $action->completed_by ?? $action->owner_id;
        if ($makerId !== null && (int) $makerId === (int) $actor->id) {
            throw new RuntimeException('Segregation of duties: the person who completed or owns this action cannot verify it.');
        }

        return DB::transaction(function () use ($action, $actor, $notes): IssueRemediationAction {
            $original = $action->getAttributes();

            $action->forceFill([
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'verification_notes' => $notes,
            ])->save();

            IssueProgressUpdate::create([
                'issue_id' => $action->issue_id,
                'update_type' => 'milestone',
                'content' => trim("Remediation action #{$action->action_number} verified by {$actor->name}.".($notes ? " Notes: {$notes}" : '')),
                'created_by' => $actor->id,
            ]);

            AuditTrailService::recordChanges($action, $original);

            return $action->refresh();
        });
    }

    /**
     * Phase E (#35): Review and approve a proposed remediation action plan with Maker-Checker SoD.
     */
    public function approveRemediationAction(IssueRemediationAction $action, User $actor, ?string $notes = null): IssueRemediationAction
    {
        if ($action->isApproved()) {
            throw new RuntimeException('This remediation action plan has already been approved.');
        }

        $proposerId = $action->proposed_by ?? $action->owner_id;
        if ($proposerId !== null && (int) $proposerId === (int) $actor->id) {
            throw new RuntimeException('Segregation of duties: the person who proposed or owns this action plan cannot approve it.');
        }

        return DB::transaction(function () use ($action, $actor, $notes): IssueRemediationAction {
            $original = $action->getAttributes();

            $action->forceFill([
                'approval_status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_notes' => $notes,
            ])->save();

            IssueProgressUpdate::create([
                'issue_id' => $action->issue_id,
                'update_type' => 'milestone',
                'content' => trim("Remediation action #{$action->action_number} approved by {$actor->name}.".($notes ? " Notes: {$notes}" : '')),
                'created_by' => $actor->id,
            ]);

            AuditTrailService::recordChanges($action, $original);

            return $action->refresh();
        });
    }

    /**
     * Phase E (#36): Add a structured milestone/task under a remediation action plan.
     *
     * @param  array{title: string, milestone_label?: ?string, responsible_user_id?: ?int, due_date?: ?string}  $data
     */
    public function addActionTask(IssueRemediationAction $action, array $data, User $actor): IssueActionTask
    {
        return DB::transaction(function () use ($action, $data): IssueActionTask {
            $task = IssueActionTask::create([
                'issue_remediation_action_id' => $action->id,
                'title' => $data['title'],
                'milestone_label' => $data['milestone_label'] ?? null,
                'responsible_user_id' => $data['responsible_user_id'] ?? $action->owner_id,
                'due_date' => $data['due_date'] ?? $action->target_date?->toDateString(),
                'status' => 'pending',
            ]);

            AuditTrailService::record($task, 'create');

            return $task->refresh();
        });
    }

    /**
     * Phase E (#36): Mark a remediation action milestone/task as completed.
     */
    public function completeActionTask(IssueActionTask $task, User $actor, ?string $notes = null): IssueActionTask
    {
        if ($task->status === 'completed') {
            throw new RuntimeException('This action plan task is already completed.');
        }

        return DB::transaction(function () use ($task, $actor, $notes): IssueActionTask {
            $original = $task->getAttributes();

            $task->forceFill([
                'status' => 'completed',
                'completed_at' => now(),
                'completed_by' => $actor->id,
                'completion_notes' => $notes,
            ])->save();

            AuditTrailService::recordChanges($task, $original);

            return $task->refresh();
        });
    }

    /**
     * Phase E (#38): Check whether an issue has remediation actions that are not yet
     * completed and independently verified.
     */
    public function hasUnverifiedRemediationActions(Issue $issue): bool
    {
        $totalActions = $issue->remediationActions()->count();
        if ($totalActions === 0) {
            return false;
        }

        return $issue->remediationActions()
            ->where(function ($q) {
                $q->where('status', '!=', 'completed')
                    ->orWhereNull('verified_at')
                    ->orWhereNull('verified_by');
            })
            ->exists();
    }

    /**
     * Phase E (#40): Formally reopen an issue where remediation was ineffective.
     */
    public function reopenIssue(Issue $issue, User $actor, string $reason): Issue
    {
        if (! in_array($issue->issue_status, ['CLOSED', 'PENDING_CLOSURE', 'CANCELLED'], true)) {
            throw new RuntimeException("Only closed, pending-closure, or cancelled issues can be reopened (current status: {$issue->issue_status}).");
        }

        return DB::transaction(function () use ($issue, $actor, $reason): Issue {
            $original = $issue->getAttributes();
            $previousStatus = $issue->issue_status;

            $issue->forceFill([
                'issue_status' => 'REOPENED',
                'reopen_count' => (int) ($issue->reopen_count ?? 0) + 1,
                'reopened_at' => now(),
                'reopened_by' => $actor->id,
                'reopen_reason' => $reason,
                'actual_close_date' => null,
                'closed_at' => null,
                'closed_by' => null,
                'closure_requested_at' => null,
                'closure_requested_by' => null,
                'status_changed_at' => now(),
                'status_changed_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();

            IssueProgressUpdate::create([
                'issue_id' => $issue->id,
                'update_type' => 'status_change',
                'content' => "Issue reopened from {$previousStatus} (reopen #{$issue->reopen_count}): {$reason}",
                'created_by' => $actor->id,
            ]);

            AuditTrailService::recordChanges($issue, $original);

            return $issue->refresh();
        });
    }

    /**
     * Upload an evidence file to an RCSA Action Plan (stored on private local disk).
     *
     * @return array<string, mixed>
     */
    public function attachEvidenceToRcsaActionPlan(RcsaActionPlan $plan, UploadedFile $file, User $actor): array
    {
        $path = $file->store("rcsa-action-plan-evidence/{$plan->id}", 'local');

        $entry = [
            'id' => (string) Str::uuid(),
            'file_name' => $file->getClientOriginalName(),
            'storage_path' => $path,
            'file_size_bytes' => (int) $file->getSize(),
            'mime_type' => (string) ($file->getClientMimeType() ?: $file->getMimeType() ?: 'application/octet-stream'),
            'uploaded_by' => $actor->id,
            'uploaded_by_name' => $actor->name,
            'uploaded_at' => now()->toIso8601String(),
        ];

        $existing = is_array($plan->evidence_attachments) ? $plan->evidence_attachments : [];
        $existing[] = $entry;

        $original = $plan->getAttributes();
        $plan->forceFill(['evidence_attachments' => $existing])->save();
        AuditTrailService::recordChanges($plan, $original);

        return $entry;
    }

    private function mapResidualLevelToPriority(?string $residualLevel): string
    {
        return match (strtolower((string) $residualLevel)) {
            'critical', 'very high', 'very_high', 'extreme' => 'critical',
            'high' => 'high',
            'medium', 'moderate' => 'medium',
            'low', 'very low', 'very_low' => 'low',
            default => 'high',
        };
    }
}
