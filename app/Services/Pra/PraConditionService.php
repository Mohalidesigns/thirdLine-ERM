<?php

namespace App\Services\Pra;

use App\Models\Pra\PraCondition;
use App\Models\Pra\PraRequest;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Closing the pre-go-live conditions an approval raised (ERM-13.44, defect 26).
 * `waived` is not `satisfied`: both close a condition, and both need a note.
 */
class PraConditionService
{
    public function close(PraRequest $request, PraCondition $condition, User $actor, string $status, string $note): PraCondition
    {
        if (! in_array($status, [PraCondition::STATUS_SATISFIED, PraCondition::STATUS_WAIVED], true)) {
            throw ValidationException::withMessages(['status' => ['A condition is closed as satisfied or waived.']]);
        }

        if (trim($note) === '') {
            throw ValidationException::withMessages(['closure_note' => ['A closure note is required.']]);
        }

        return DB::transaction(function () use ($request, $condition, $actor, $status, $note): PraCondition {
            $locked = PraCondition::query()->whereKey($condition->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== PraCondition::STATUS_OPEN) {
                throw ValidationException::withMessages(['status' => ['This condition is already closed.']]);
            }

            $locked->forceFill([
                'status' => $status,
                'closed_at' => now(),
                'closed_by' => $actor->id,
                'closure_note' => trim($note),
            ])->save();

            AuditTrailService::record(
                $request,
                'pra_condition_closed',
                'condition',
                PraCondition::STATUS_OPEN,
                "{$locked->title}: {$status}",
                trim($note),
            );

            return $locked;
        });
    }

    /** The post-launch review cannot close the request while a condition is still open. */
    public function assertNoneOpen(PraRequest $request): void
    {
        $open = PraCondition::query()
            ->where('pra_request_id', $request->id)
            ->where('status', PraCondition::STATUS_OPEN)
            ->count();

        if ($open > 0) {
            throw ValidationException::withMessages([
                'conditions' => ["{$open} approval condition(s) are still open. Close each as satisfied or waived before the post-launch review."],
            ]);
        }
    }
}
