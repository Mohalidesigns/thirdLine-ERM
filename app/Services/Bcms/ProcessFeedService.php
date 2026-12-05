<?php

namespace App\Services\Bcms;

use App\Enums\Bcms\IsoClauseRef;
use App\Models\Bcms\Process;
use App\Models\BusinessProcess;
use App\Services\AuditTrailService;
use App\Services\ProcessService;
use Illuminate\Database\Eloquent\Builder;
use ThirdLine\Platform\Tenancy\OrganizationScope;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * The BCMS process catalogue is FED FROM the Processes module.
 *
 * `business_processes` (Processes — groups, processes, sub-processes) is the
 * one place a process is created, named, owned and grouped. Every BCMS process
 * is an overlay row on one of them (`bcms_processes.business_process_id`,
 * ADR 0001): BCMS owns only what the BCM discipline adds — tier, critical
 * service, regulatory flags, category, RACI — and everything else is mirrored.
 *
 * THE OVERLAY ROW STAYS. The BIA, strategies, plans, RACI and exercises all
 * bind to `bcms_processes.id`, so a process retired in Processes is RETIRED
 * here, never deleted: deleting it would cascade through every assessment that
 * names it.
 *
 * Every query in this class names its organisation explicitly and drops only
 * the tenant scope (never SoftDeletes), because the observer runs inside any
 * request that writes a process and the backfill runs from the console.
 */
class ProcessFeedService
{
    public const STATUS_RETIRED = 'retired';

    public function __construct(private ProcessService $processes) {}

    /**
     * Mirror one Processes record into its BCMS overlay, creating the overlay
     * the first time. Returns null when there is nothing to mirror into: the
     * source is retired and never had an overlay, or BCMS deleted its overlay.
     *
     * @param  array<int, true>  $visiting  cycle guard for the parent walk
     */
    public function sync(BusinessProcess $source, array $visiting = []): ?Process
    {
        $sourceId = (int) $source->getKey();

        if (isset($visiting[$sourceId])) {
            return null; // a cyclic parent_id — never walk it for ever
        }

        $visiting[$sourceId] = true;
        $orgId = (int) $source->organization_id;

        $overlay = $this->overlays($orgId)->where('business_process_id', $sourceId)->first()
            // A BCMS row that predates the feed and carries the same code is
            // the same process: adopt it rather than list it twice.
            // A deleted row is never adopted (it would swallow the process).
            ?? $this->overlays($orgId)->whereNull('deleted_at')->whereNull('business_process_id')
                ->where('code', $source->code)->first();

        if ($overlay?->trashed()) {
            return null;
        }

        $retired = ! $source->is_active || $source->trashed();

        if ($overlay === null && $retired) {
            return null;
        }

        $parentOverlayId = null;

        if ($source->parent_id !== null) {
            $parent = $this->sources($orgId)->withTrashed()->find($source->parent_id);
            $parentOverlayId = $parent === null ? null : $this->sync($parent, $visiting)?->getKey();
        }

        $overlay ??= new Process([
            'organization_id' => $orgId,
            'is_critical_service' => false,
            'iso_clause_ref' => IsoClauseRef::Iso22301_8_2_2->value,
        ]);

        $overlay->fill($this->mirrored($source, $overlay, $parentOverlayId));

        if (! $overlay->exists || $overlay->isDirty()) {
            $overlay->save();
        }

        return $overlay;
    }

    /**
     * Mirror every Processes record of one organisation.
     *
     * @return array{synced: int}
     */
    public function syncOrganization(int $orgId): array
    {
        $synced = 0;

        $this->sources($orgId)->withTrashed()->orderBy('parent_id')->orderBy('id')
            ->each(function (BusinessProcess $source) use (&$synced): void {
                if ($this->sync($source) !== null) {
                    $synced++;
                }
            });

        return ['synced' => $synced];
    }

    /**
     * What a sync would change on rows ALREADY linked, without writing.
     *
     * Before the feed, a BCMS row could be linked to a Processes record with a
     * different code, unit or owner. The first sync overwrites those with the
     * Processes values — and `business_unit_id` decides who can see the row —
     * so the dry run has to show it, not only the unlinked rows.
     *
     * @return array{changes: list<array{process: Process, fields: array<string, array{0: mixed, 1: mixed}>}>, duplicates: list<array{source: BusinessProcess, overlays: list<string>}>}
     */
    public function preview(int $orgId): array
    {
        $changes = [];
        $duplicates = [];

        $linked = $this->overlays($orgId)->whereNull('deleted_at')->whereNotNull('business_process_id')
            ->orderBy('code')->get()->groupBy('business_process_id');
        $overlayBySource = $linked->map(fn ($group) => $group->first()->getKey());

        foreach ($linked as $sourceId => $group) {
            $source = $this->sources($orgId)->withTrashed()->find($sourceId);

            if ($source === null) {
                continue;
            }

            if ($group->count() > 1) {
                $duplicates[] = ['source' => $source, 'overlays' => $group->pluck('code')->values()->all()];
            }

            $process = $group->first();
            $parentOverlayId = $source->parent_id === null ? null : ($overlayBySource[$source->parent_id] ?? null);
            $fields = [];

            foreach ($this->mirrored($source, $process, $parentOverlayId) as $key => $value) {
                if ($key === 'parent_process_id' && $source->parent_id !== null && $parentOverlayId === null) {
                    continue; // the parent gains its overlay in the same run
                }

                if ((string) $process->getAttribute($key) !== (string) $value) {
                    $fields[$key] = [$process->getAttribute($key), $value];
                }
            }

            if ($fields !== []) {
                $changes[] = ['process' => $process, 'fields' => $fields];
            }
        }

        return ['changes' => $changes, 'duplicates' => $duplicates];
    }

    /**
     * The columns the feed owns, as they should read for this source.
     *
     * @return array<string, mixed>
     */
    private function mirrored(BusinessProcess $source, Process $overlay, ?int $parentOverlayId): array
    {
        $status = $overlay->status ?? 'active';

        if (! $source->is_active || $source->trashed()) {
            $status = self::STATUS_RETIRED;
        } elseif ($status === self::STATUS_RETIRED) {
            $status = 'active';
        }

        return [
            'business_process_id' => (int) $source->getKey(),
            'code' => $this->codeFor($source, $overlay),
            'name' => $source->name,
            'description' => $source->description,
            'business_unit_id' => $source->business_unit_id,
            'owner_id' => $source->owner_id,
            'parent_process_id' => $parentOverlayId,
            'status' => $status,
        ];
    }

    /**
     * BCMS processes that are not yet linked to Processes, each with what the
     * backfill will do with it: link to a same-code process, or create one.
     *
     * `link_inactive` is a link onto a retired Processes record: the BCMS row
     * becomes retired with it, which the dry run must call out.
     *
     * @return list<array{process: Process, action: 'link'|'link_inactive'|'create', target: ?BusinessProcess}>
     */
    public function orphans(int $orgId): array
    {
        return $this->overlays($orgId)->whereNull('deleted_at')->whereNull('business_process_id')->orderBy('code')->get()
            ->map(function (Process $process) use ($orgId): array {
                $target = $this->sources($orgId)->where('code', $process->code)->first();

                $action = $target === null ? 'create' : ($target->is_active ? 'link' : 'link_inactive');

                return ['process' => $process, 'action' => $action, 'target' => $target];
            })->all();
    }

    /**
     * Give every BCMS-only process a home in Processes, then mirror the whole
     * organisation. Idempotent: a second run finds nothing to adopt.
     *
     * @return array{linked: int, created: int, unlinked: int, synced: int}
     */
    public function backfill(int $orgId): array
    {
        return TenantContext::actingAs($orgId, function () use ($orgId): array {
            $linked = 0;
            $created = 0;
            $unlinked = 0;

            foreach ($this->orphans($orgId) as $orphan) {
                // A parent handled earlier in this loop may already have linked
                // this row through the observer; re-read before acting on it.
                $process = $orphan['process']->fresh();

                if ($process === null || $process->business_process_id !== null) {
                    continue;
                }

                match ($this->ensureSource($process, [])) {
                    'created' => $created++,
                    'linked' => $linked++,
                    default => $unlinked++,
                };
            }

            return ['linked' => $linked, 'created' => $created, 'unlinked' => $unlinked]
                + $this->syncOrganization($orgId);
        });
    }

    /* ------------------------------------------------------------------ */

    /**
     * Link a BCMS-only process to Processes, creating the Processes record when
     * no process carries its code. The parent goes first, so the hierarchy is
     * kept (flattened to the two levels Processes allows).
     *
     * @param  array<int, true>  $visiting
     *                                      'unlinked' is a same-code Processes record that already has an overlay
     *                                      of its own: the row is left as it is and reported, never miscounted.
     * @return 'linked'|'created'|'unlinked'
     */
    private function ensureSource(Process $process, array $visiting): string
    {
        $orgId = (int) $process->organization_id;
        $existing = $this->sources($orgId)->where('code', $process->code)->first();

        if ($existing !== null) {
            $this->sync($existing); // adopts the row by code

            return $process->refresh()->business_process_id === null ? 'unlinked' : 'linked';
        }

        $visiting[(int) $process->getKey()] = true;
        $parentSource = null;

        if ($process->parent_process_id !== null && ! isset($visiting[$process->parent_process_id])) {
            $parent = $this->overlays($orgId)->whereNull('deleted_at')->find($process->parent_process_id);

            if ($parent !== null) {
                if ($parent->business_process_id === null) {
                    $this->ensureSource($parent, $visiting);
                    $parent->refresh();
                }

                $parentSource = $parent->business_process_id === null
                    ? null
                    : $this->sources($orgId)->find($parent->business_process_id);
            }
        }

        // Processes is two levels deep: a BCMS grandchild hangs off the
        // top-level ancestor rather than being refused.
        if ($parentSource !== null && $parentSource->parent_id !== null) {
            $parentSource = $this->sources($orgId)->find($parentSource->parent_id);
        }

        $code = $this->sourceCodeFor($process, $parentSource);

        if ($code !== $process->code) {
            // The observer adopts an unlinked row BY CODE, so the row takes the
            // code its Processes record will carry before that record exists.
            $process->update(['code' => $code]);
        }

        $source = BusinessProcess::query()->create([
            'organization_id' => $orgId,
            'business_unit_id' => $process->business_unit_id ?? $parentSource?->business_unit_id,
            'process_group_id' => $parentSource?->process_group_id,
            'parent_id' => $parentSource?->getKey(),
            'code' => $code,
            'name' => $process->name,
            'description' => $process->description,
            'owner_id' => $process->owner_id,
            'is_active' => $process->status !== self::STATUS_RETIRED,
        ]);

        AuditTrailService::record(
            $source,
            'process_created',
            'all',
            null,
            ['code' => $source->code, 'name' => $source->name, 'parent_id' => $source->parent_id, 'bcms_process_id' => $process->getKey()],
            sprintf('Created %s %s — %s from the BCMS process catalogue, which is now fed from Processes.',
                $source->parent_id ? 'sub-process' : 'business process', $source->code, $source->name),
        );

        return 'created';
    }

    /** The BCMS code is the Processes code, unless another BCMS row holds it. */
    private function codeFor(BusinessProcess $source, Process $overlay): string
    {
        $code = (string) $source->code;

        $taken = $this->overlays((int) $source->organization_id)
            ->where('code', $code)
            ->when($overlay->exists, fn (Builder $q) => $q->whereKeyNot($overlay->getKey()))
            ->exists();

        return $taken ? substr($code, 0, 28).'-BP'.$source->getKey() : $code;
    }

    /**
     * The code a new Processes record gets for a BCMS-only process: its own, if
     * it fits the column (20) and no live process holds it; otherwise the next
     * generated one.
     */
    private function sourceCodeFor(Process $process, ?BusinessProcess $parent): string
    {
        $code = (string) $process->code;
        $orgId = (int) $process->organization_id;

        if (mb_strlen($code) <= 20 && ! $this->sources($orgId)->withTrashed()->where('code', $code)->exists()) {
            return $code;
        }

        // The row is renamed to this code, so it must also be free among the
        // catalogue's own rows (unique per organisation, deleted rows included)
        // — not only in Processes, which is all `generateNextCode()` checks.
        $prefix = $parent !== null ? 'SUB' : 'PRC';
        $candidate = $this->processes->generateNextCode($orgId, $prefix);
        $next = (int) substr($candidate, strlen($prefix) + 1);

        while ($this->overlays($orgId)->where('code', $candidate)->whereKeyNot($process->getKey())->exists()
            || $this->sources($orgId)->withTrashed()->where('code', $candidate)->exists()) {
            $candidate = sprintf('%s-%04d', $prefix, ++$next);
        }

        return $candidate;
    }

    /** @return Builder<Process> */
    private function overlays(int $orgId): Builder
    {
        return Process::query()->withTrashed()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $orgId);
    }

    /** @return Builder<BusinessProcess> */
    private function sources(int $orgId): Builder
    {
        return BusinessProcess::query()
            ->withoutGlobalScope(OrganizationScope::class)
            ->where('organization_id', $orgId);
    }
}
