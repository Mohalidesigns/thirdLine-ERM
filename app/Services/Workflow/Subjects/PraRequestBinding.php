<?php

namespace App\Services\Workflow\Subjects;

use App\Models\Pra\PraRequest;
use App\Models\User;
use App\Models\WorkflowInstance;
use App\Services\Pra\PraStateMachine;
use Illuminate\Database\Eloquent\Model;

/**
 * The PRA request as a workflow subject (ADR 0032 D1.4).
 *
 * Who may decide is the engine's answer: `gate()` returns `decideApproval`, so
 * `WorkflowEngine::canAct()` enforces assignment, `required_permission` and the
 * segregation-of-duties rule together, and the controller does not re-implement
 * any of it. Every status write goes through the PRA state machine.
 */
class PraRequestBinding extends BaseSubjectBinding
{
    public function gate(): ?string
    {
        return 'decideApproval';
    }

    public function ownerId(Model $subject): ?int
    {
        /** @var PraRequest $subject */
        $primary = $subject->analysts()->where('role', 'primary')->value('analyst_id');

        return $primary ? (int) $primary : (int) $subject->requester_id;
    }

    public function delegateId(Model $subject): ?int
    {
        return $this->ownerId($subject);
    }

    public function nodeId(Model $subject): ?int
    {
        return null;
    }

    public function label(Model $subject): string
    {
        /** @var PraRequest $subject */
        return trim("{$subject->reference_code} — {$subject->title}");
    }

    /**
     * Facts the approval graph routes on. Passed as stored: a missing rating is
     * not Medium, and `submitForApproval` refuses to start without one (D1.7).
     */
    public function context(Model $subject): array
    {
        /** @var PraRequest $subject */
        return [
            'id' => $subject->id,
            'reference_code' => $subject->reference_code,
            'overall_rating' => $subject->overall_rating,
            'recommendation' => $subject->recommendation,
            'requester_id' => $subject->requester_id,
        ];
    }

    public function onApproved(Model $subject, ?WorkflowInstance $instance, ?User $actor, ?string $comments): void
    {
        /** @var PraRequest $subject */
        $hasOpenConditions = $subject->conditions()->where('status', 'open')->exists();

        app(PraStateMachine::class)->transition(
            $subject,
            $hasOpenConditions ? 'approved_with_conditions' : 'approved',
            $actor,
            'Workflow approval completed with in-app attestation.',
        );
    }

    public function onRejected(Model $subject, ?WorkflowInstance $instance, ?User $actor, ?string $comments): void
    {
        /** @var PraRequest $subject */
        $code = null;
        if ($instance !== null) {
            $task = $instance->tasks()
                ->where('outcome', 'reject')
                ->orderByDesc('id')
                ->first();
            $form = is_array($task?->form_data) ? $task->form_data : [];
            $code = isset($form['reason_code']) ? (string) $form['reason_code'] : null;
        }

        app(PraStateMachine::class)->transition(
            $subject,
            'analyst_drafting',
            $actor,
            $comments !== null && $comments !== '' ? "Returned for rework: {$comments}" : 'Returned for rework.',
            $code,
        );
    }
}
