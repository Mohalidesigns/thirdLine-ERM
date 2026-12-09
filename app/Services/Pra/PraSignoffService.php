<?php

namespace App\Services\Pra;

use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraSignature;
use App\Models\RiskAuditTrail;
use App\Models\User;
use App\Models\WorkflowTask;

/**
 * Writes the in-app attestation behind an approving decision (ADR 0032 D3).
 *
 * One immutable row per decided workflow task. The row holds the statement the
 * approver ticked, the level, the decision and the version it applied to, and
 * `signed_at` is the server clock: it is never read from the request. This is a
 * checkbox attestation, not a digital signature, and nothing here re-authenticates
 * the signer, hashes a document or stores a PDF.
 *
 * It imports only PRA models and has one consumer; ERM-07.20 and ERM-08.25 adopt
 * the row shape by their own ADR, and that is when it is extracted.
 */
class PraSignoffService
{
    public const DECISIONS = ['approve' => 'Approve', 'approve_with_conditions' => 'Approve with conditions'];

    /** The exact text shown beside the checkbox, rendered for this request and decision. */
    public function statementFor(PraRequest $request, PraAssessment $final, string $decision): string
    {
        return strtr((string) config('pra.signoff.statement'), [
            '{reference}' => (string) $request->reference_code,
            '{version}' => (string) $final->version_number,
            '{decision}' => self::DECISIONS[$decision] ?? $decision,
        ]);
    }

    public function attest(
        PraRequest $request,
        PraAssessment $final,
        WorkflowTask $task,
        User $signer,
        string $decision,
    ): PraSignature {
        $signature = PraSignature::create([
            'organization_id' => $request->organization_id,
            'pra_request_id' => $request->id,
            'pra_assessment_id' => $final->id,
            'assessment_version_number' => $final->version_number,
            'workflow_task_id' => $task->id,
            'approval_level' => (string) $task->node_code,
            'approval_level_name' => (string) ($task->node_name ?: $task->node_code),
            'decision' => $decision,
            'signer_id' => $signer->id,
            'signer_name_snapshot' => (string) $signer->name,
            'signer_role_snapshot' => $this->roleSnapshot($task, $signer),
            'statement' => $this->statementFor($request, $final, $decision),
            'signed_at' => now(),
        ]);

        // The signer is the actor even when no HTTP session is authenticated
        // (a queued or console path), so this row is written directly rather
        // than through AuditTrailService, which reads auth()->id().
        RiskAuditTrail::create([
            'organization_id' => $request->organization_id,
            'entity_type' => $request->getMorphClass(),
            'entity_id' => $request->id,
            'action_type' => 'pra_signed',
            'field_changed' => 'approval_level',
            'old_value' => '',
            'new_value' => "{$signature->approval_level_name} ({$decision}) by {$signer->name}",
            'changed_by' => $signer->id,
            'changed_at' => now(),
            'ip_address' => request()->ip(),
            'change_reason' => "In-app attestation, version {$final->version_number}",
        ]);

        return $signature;
    }

    /**
     * The role that made the signer a candidate for the task. For a task offered
     * to a user, or when no offered role matches, their roles joined.
     */
    private function roleSnapshot(WorkflowTask $task, User $signer): string
    {
        $held = $signer->getRoleNames()->all();
        $offered = array_values(array_unique(array_filter(array_merge(
            (array) $task->candidate_roles,
            $task->assignee_role ? [(string) $task->assignee_role] : [],
        ))));

        $match = array_values(array_intersect($offered, $held));
        if ($match !== []) {
            return $match[0];
        }

        return $held !== [] ? implode(', ', $held) : 'approver';
    }
}
