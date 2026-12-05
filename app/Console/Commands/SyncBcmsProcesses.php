<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Bcms\ProcessFeedService;
use Illuminate\Console\Command;
use ThirdLine\Platform\Tenancy\TenantContext;
use Throwable;

/**
 * Feeds the BCMS process catalogue from Processes, once, for data that
 * predates the feed — and reconciles anything the observer missed.
 *
 * DRY RUN BY DEFAULT. With `--apply` it (1) links each BCMS-only process to
 * the Processes record carrying its code, (2) creates a Processes record for
 * every BCMS process that has none, so nothing the BIA, plans or RACI bind to
 * is lost, and (3) mirrors every Processes record into the catalogue. Every
 * write is audited (`bcms_audit_logs` for the catalogue, `risk_audit_trails`
 * for Processes). Safe to re-run: a second run adopts and creates nothing.
 *
 * THE DRY RUN SHOWS EVERY CHANGE, not only the unlinked rows: a row linked
 * before the feed takes the code, name, unit and owner of its Processes record
 * on the first `--apply`, and its unit decides who can see it. Read the dry
 * run against production before the first deploy that carries this command.
 */
class SyncBcmsProcesses extends Command
{
    protected $signature = 'bcms:sync-processes
        {--organization= : Restrict to one organisation id}
        {--apply : Write the changes (the default is a dry run)}';

    protected $description = 'Feed the BCMS process catalogue from Processes (links or creates a Processes record for every BCMS-only process).';

    public function handle(ProcessFeedService $feed): int
    {
        // Every bcms: command no-ops while the module is off (house rule,
        // BcmsCommandsRespectFeatureFlagTest). The observer still feeds the
        // catalogue regardless; this backfill waits for the module.
        if (! config('features.bcms')) {
            $this->line('The BCMS module is switched off; nothing to sync.');

            return self::SUCCESS;
        }

        $apply = (bool) $this->option('apply');
        $failed = [];

        $organizations = Organization::query()
            ->when($this->option('organization'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get();

        foreach ($organizations as $organization) {
            // One organisation's failure is reported and the rest still run:
            // this command runs unattended on every deploy.
            try {
                $apply ? $this->apply($feed, $organization) : $this->dryRun($feed, $organization);
            } catch (Throwable $e) {
                report($e);
                $failed[] = $organization->name;
                $this->error(sprintf('%s: FAILED — %s', $organization->name, $e->getMessage()));
            }
        }

        if (! $apply) {
            $this->warn('Dry run — nothing written. Re-run with --apply.');
        }

        if ($failed !== []) {
            $this->error(sprintf('%d organisation(s) failed: %s.', count($failed), implode(', ', $failed)));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function apply(ProcessFeedService $feed, Organization $organization): void
    {
        $result = $feed->backfill((int) $organization->getKey());

        $this->line(sprintf(
            '%s: %d linked, %d created in Processes, %d catalogue row(s) in step.',
            $organization->name, $result['linked'], $result['created'], $result['synced'],
        ));

        if ($result['unlinked'] > 0) {
            $this->warn(sprintf(
                '  %d BCMS process(es) share a code with a Processes record that already has a catalogue row; left unlinked.',
                $result['unlinked'],
            ));
        }
    }

    private function dryRun(ProcessFeedService $feed, Organization $organization): void
    {
        $orgId = (int) $organization->getKey();

        [$orphans, $preview] = TenantContext::actingAs($orgId, fn () => [$feed->orphans($orgId), $feed->preview($orgId)]);

        $counts = array_count_values(array_column($orphans, 'action'));

        $this->line(sprintf(
            '%s: %d to link to Processes (%d onto a retired one), %d to create in Processes, %d linked row(s) to change.',
            $organization->name,
            ($counts['link'] ?? 0) + ($counts['link_inactive'] ?? 0), $counts['link_inactive'] ?? 0,
            $counts['create'] ?? 0, count($preview['changes']),
        ));

        foreach ($orphans as $orphan) {
            $label = $orphan['action'] === 'link_inactive' ? 'link (becomes RETIRED)' : $orphan['action'];
            $this->line(sprintf('  %s  %s — %s', $label, $orphan['process']->code, $orphan['process']->name));
        }

        foreach ($preview['changes'] as $change) {
            $this->line(sprintf('  change  %s — %s', $change['process']->code, $change['process']->name));

            foreach ($change['fields'] as $field => [$from, $to]) {
                $note = $field === 'business_unit_id' ? '   <- changes who can see it' : '';
                $this->line(sprintf('      %s: %s -> %s%s', $field, $this->show($from), $this->show($to), $note));
            }
        }

        foreach ($preview['duplicates'] as $duplicate) {
            $this->warn(sprintf(
                '  duplicate  Processes %s is linked from %d catalogue rows (%s); only the first is kept in step.',
                $duplicate['source']->code, count($duplicate['overlays']), implode(', ', $duplicate['overlays']),
            ));
        }
    }

    private function show(mixed $value): string
    {
        return $value === null || $value === '' ? '(none)' : (string) $value;
    }
}
