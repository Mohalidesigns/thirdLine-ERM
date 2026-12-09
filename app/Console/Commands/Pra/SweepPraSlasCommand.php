<?php

namespace App\Console\Commands\Pra;

use App\Services\Pra\PraSlaService;
use Illuminate\Console\Command;

class SweepPraSlasCommand extends Command
{
    protected $signature = 'pra:sweep-slas';

    protected $description = 'Flag overdue PRA requests where the active SLA due timestamp has passed.';

    public function handle(PraSlaService $slaService): int
    {
        if (! config('features.pra')) {
            $this->info('PRA is switched off; nothing to sweep.');

            return self::SUCCESS;
        }

        $flagged = $slaService->sweepOverdue();
        $this->info("Flagged {$flagged} overdue PRA request(s).");

        return self::SUCCESS;
    }
}
