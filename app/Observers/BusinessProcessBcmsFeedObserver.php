<?php

namespace App\Observers;

use App\Models\BusinessProcess;
use App\Services\Bcms\ProcessFeedService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Throwable;

/**
 * Keeps the BCMS process catalogue in step with Processes.
 *
 * An Eloquent observer rather than a call in `ProcessService`, because
 * Processes is written from more than one place — the Process module, the RCSA
 * universe, Entity Scoping and the legacy-entity migration — and a feed that
 * only hears one of them drifts.
 *
 * A FAILED MIRROR NEVER FAILS THE PROCESS WRITE. Saving a process in Processes
 * must not depend on BCMS; the failure is reported, and `bcms:sync-processes`
 * reconciles whatever it missed.
 *
 * IT RUNS AFTER THE CALLER'S COMMIT. `ProcessService` writes inside a
 * transaction; a database error caught INSIDE it is not harmless — a deadlock
 * rolls the whole transaction back on the server (MariaDB, MySQL) and the
 * caller carries on outside one, and Postgres marks it aborted so the caller's
 * next statement fails. After the commit, the Processes write is already safe.
 */
class BusinessProcessBcmsFeedObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private ProcessFeedService $feed) {}

    public function saved(BusinessProcess $process): void
    {
        $this->mirror($process);
    }

    public function deleted(BusinessProcess $process): void
    {
        $this->mirror($process);
    }

    public function restored(BusinessProcess $process): void
    {
        $this->mirror($process);
    }

    private function mirror(BusinessProcess $process): void
    {
        try {
            $this->feed->sync($process);
        } catch (Throwable $e) {
            report($e);
        }
    }
}
