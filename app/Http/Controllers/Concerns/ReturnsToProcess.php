<?php

namespace App\Http\Controllers\Concerns;

use App\Models\BusinessProcess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Risk and control writes started from a process page go back to that page.
 *
 * The caller sends an ID, never a URL, so the redirect target cannot be steered
 * off-site; an ID that is foreign, deleted or not viewable falls through to the
 * endpoint's ordinary redirect.
 */
trait ReturnsToProcess
{
    protected function originProcess(Request $request): ?BusinessProcess
    {
        $id = $request->integer('return_to_process');

        if ($id <= 0) {
            return null;
        }

        $process = BusinessProcess::query()->find($id);

        return $process !== null && $request->user()?->can('view', $process) ? $process : null;
    }

    protected function processRedirect(Request $request, string $tab = 'risks'): ?RedirectResponse
    {
        $process = $this->originProcess($request);

        return $process === null
            ? null
            : redirect()->route('risk.processes.show', ['process' => $process, 'tab' => $tab]);
    }

    /** @return array{id: int, name: string, business_unit_id: ?int, owner_id: ?int, url: string}|null */
    protected function originProcessProps(Request $request): ?array
    {
        $process = $this->originProcess($request);

        return $process === null ? null : [
            'id' => $process->id,
            'name' => $process->name,
            'business_unit_id' => $process->business_unit_id,
            'owner_id' => $process->owner_id,
            'url' => route('risk.processes.show', ['process' => $process, 'tab' => 'risks']),
        ];
    }
}
