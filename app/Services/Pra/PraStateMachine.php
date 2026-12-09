<?php

namespace App\Services\Pra;

use App\Models\Pra\PraRequest;
use App\Models\Pra\PraStageEvent;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of `pra_requests.status` (ADR 0032 D6.1 / D6.4).
 *
 * A transition row-locks the request, checks TRANSITIONS, closes the open stage
 * event, opens the next one and writes the audit row, all in one transaction. A
 * move outside the table is refused with a ValidationException, so a status can
 * never be reached by a side door (publish while approval is pending, an AI draft
 * resetting a published request, finalise reopening a published one).
 */
class PraStateMachine
{
    public const TRANSITIONS = [
        'draft' => ['submitted'],
        'submitted' => ['in_review', 'withdrawn'],
        'in_review' => ['pending_requester_input', 'ai_drafting', 'analyst_drafting'],
        'pending_requester_input' => ['in_review'],
        'ai_drafting' => ['analyst_drafting'],
        'analyst_drafting' => ['ai_drafting', 'pending_requester_input', 'finalised'],
        'finalised' => ['pending_approval'],
        'pending_approval' => ['approved', 'approved_with_conditions', 'analyst_drafting'],
        'approved' => ['published'],
        'approved_with_conditions' => ['published'],
        'published' => ['post_launch_review'],
        'post_launch_review' => ['closed'],
    ];

    /** Statuses a failed AI job may return the request to (the recorded `from:`). */
    public const AI_REVERT_TARGETS = ['in_review', 'analyst_drafting'];

    /** Terminal stages: the stage event is closed as it is opened. */
    private const TERMINAL = ['withdrawn', 'closed'];

    /** audit action names kept stable for the 13.57 export and the existing tests. */
    private const AUDIT_ACTIONS = [
        'submitted' => 'pra_request_submitted',
        'withdrawn' => 'pra_request_withdrawn',
        'pending_approval' => 'pra_submitted_for_approval',
        'finalised' => 'pra_assessment_finalised',
        'approved' => 'pra_approval_completed',
        'approved_with_conditions' => 'pra_approval_completed',
        'published' => 'pra_report_published',
        'closed' => 'pra_post_launch_review_closed',
    ];

    /**
     * @param  array<string, mixed>  $attributes  columns written in the same save as the status
     */
    public function transition(
        PraRequest $request,
        string $to,
        ?User $actor = null,
        ?string $notes = null,
        ?string $reasonCode = null,
        array $attributes = [],
    ): PraRequest {
        return DB::transaction(function () use ($request, $to, $actor, $notes, $reasonCode, $attributes): PraRequest {
            $locked = $this->lock($request);
            $from = (string) $locked->status;

            if (! in_array($to, self::TRANSITIONS[$from] ?? [], true)) {
                throw $this->refusal($from, $to);
            }

            return $this->apply($request, $locked, $from, $to, $actor, $notes, $reasonCode, $attributes);
        });
    }

    /**
     * Return a request to the status it left when an AI draft started. The one
     * move outside TRANSITIONS, and only from `ai_drafting` to a recorded `from:`.
     */
    public function revertFromAi(PraRequest $request, ?User $actor = null, string $reason = 'AI draft did not complete.'): PraRequest
    {
        return DB::transaction(function () use ($request, $actor, $reason): PraRequest {
            $locked = $this->lock($request);

            if ($locked->status !== 'ai_drafting') {
                return $request->refresh();
            }

            $note = PraStageEvent::query()
                ->where('pra_request_id', $locked->id)
                ->where('stage', 'ai_drafting')
                ->orderByDesc('id')
                ->value('notes');

            $to = is_string($note) && str_starts_with($note, 'from:') ? substr($note, 5) : 'in_review';
            if (! in_array($to, self::AI_REVERT_TARGETS, true)) {
                $to = 'in_review';
            }

            return $this->apply($request, $locked, 'ai_drafting', $to, $actor, $reason, null, [], 'pra_ai_draft_reverted');
        });
    }

    public function can(PraRequest $request, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[(string) $request->status] ?? [], true);
    }

    private function lock(PraRequest $request): PraRequest
    {
        return PraRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
    }

    private function refusal(string $from, string $to): ValidationException
    {
        return ValidationException::withMessages([
            'status' => ["A PRA request cannot move from \"{$from}\" to \"{$to}\"."],
        ]);
    }

    /** @param array<string, mixed> $attributes */
    private function apply(
        PraRequest $request,
        PraRequest $locked,
        string $from,
        string $to,
        ?User $actor,
        ?string $notes,
        ?string $reasonCode,
        array $attributes,
        ?string $auditAction = null,
    ): PraRequest {
        $now = now();

        $open = PraStageEvent::query()
            ->where('pra_request_id', $locked->id)
            ->whereNull('left_at')
            ->orderByDesc('id')
            ->first();

        if ($open !== null) {
            $open->update([
                'left_at' => $now,
                'elapsed_seconds' => max(0, (int) $open->entered_at->diffInSeconds($now, false)),
            ]);
        }

        $locked->forceFill(array_merge($attributes, ['status' => $to]))->save();

        $terminal = in_array($to, self::TERMINAL, true);

        PraStageEvent::create([
            'organization_id' => $locked->organization_id,
            'pra_request_id' => $locked->id,
            'stage' => $to,
            'entered_at' => $now,
            'left_at' => $terminal ? $now : null,
            'elapsed_seconds' => $terminal ? 0 : null,
            'actor_id' => $actor?->id,
            'reason_code' => $reasonCode,
            'notes' => $to === 'ai_drafting' ? "from:{$from}" : $notes,
        ]);

        AuditTrailService::record(
            $locked,
            $auditAction ?? $this->auditAction($from, $to),
            'status',
            $from,
            $to,
            $notes,
        );

        $request->setRawAttributes($locked->getAttributes(), true);

        return $request;
    }

    private function auditAction(string $from, string $to): string
    {
        if ($from === 'pending_approval' && $to === 'analyst_drafting') {
            return 'pra_approval_rejected';
        }

        return self::AUDIT_ACTIONS[$to] ?? "pra_status_{$to}";
    }
}
