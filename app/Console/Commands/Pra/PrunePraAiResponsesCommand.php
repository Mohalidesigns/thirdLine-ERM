<?php

namespace App\Console\Commands\Pra;

use App\Models\Pra\PraAiRun;
use Illuminate\Console\Command;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * ADR 0032 D4 / E3: the raw model response is kept for
 * `pra.ai.raw_response_retention_days` (90) and then cleared. The parsed
 * ai_draft version is the permanent record; nothing else on the run is touched.
 */
class PrunePraAiResponsesCommand extends Command
{
    protected $signature = 'pra:prune-ai-responses';

    protected $description = 'Clear raw PRA model responses older than the retention window.';

    public function handle(): int
    {
        if (! config('features.pra')) {
            $this->info('PRA is switched off; nothing to prune.');

            return self::SUCCESS;
        }

        $days = max(1, (int) config('pra.ai.raw_response_retention_days', 90));
        $cutoff = now()->subDays($days);

        $cleared = TenantContext::bypass(fn (): int => PraAiRun::withoutGlobalScopes()
            ->whereNotNull('raw_response_json')
            ->where('created_at', '<', $cutoff)
            ->update(['raw_response_json' => null]), 'pra:prune-ai-responses retention');

        $this->info("Cleared {$cleared} raw AI response(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
