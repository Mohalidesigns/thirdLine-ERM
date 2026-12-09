<?php

namespace App\Services\Pra;

use App\Models\Pra\PraRequest;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraSlaService
{
    public const ACTIVE_SLA_STATUSES = [
        'submitted',
        'in_review',
        'ai_drafting',
        'analyst_drafting',
        'finalised',
        'pending_approval',
        'returned',
    ];

    public function pause(PraRequest $request, ?CarbonInterface $at = null): void
    {
        $now = $at ?? now();
        if ($request->sla_paused_at !== null) {
            return;
        }

        $request->update(['sla_paused_at' => $now]);
    }

    public function resume(PraRequest $request, ?CarbonInterface $at = null): void
    {
        $now = $at ?? now();
        if ($request->sla_paused_at === null) {
            return;
        }

        $pausedSeconds = max(0, (int) $request->sla_paused_at->diffInSeconds($now, false));
        $newDue = $request->sla_due_at?->copy()->addSeconds($pausedSeconds);

        $request->update([
            'sla_paused_at' => null,
            'sla_paused_seconds' => (int) $request->sla_paused_seconds + $pausedSeconds,
            'sla_due_at' => $newDue,
        ]);
    }

    /**
     * Idempotently flag overdue active PRA requests (ERM-13.20).
     * Never overwrites an existing sla_breached_at timestamp.
     */
    public function sweepOverdue(?CarbonInterface $at = null): int
    {
        $now = $at ?? now();

        return TenantContext::bypass(function () use ($now): int {
            return DB::table('pra_requests')
                ->whereNull('deleted_at')
                ->whereNull('sla_breached_at')
                ->whereNull('sla_paused_at')
                ->whereNotNull('sla_due_at')
                ->whereIn('status', self::ACTIVE_SLA_STATUSES)
                ->where('sla_due_at', '<', $now)
                ->update([
                    'sla_breached_at' => $now,
                    'updated_at' => $now,
                ]);
        }, 'pra:sweep-slas scheduled overdue check');
    }
}
