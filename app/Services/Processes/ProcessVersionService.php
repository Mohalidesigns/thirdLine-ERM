<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Phase B — Process Versioning Service.
 *
 * Maintains immutable historical snapshots of BusinessProcess definitions
 * whenever description, objectives, ownership, scope, status, key systems,
 * third-party dependencies, or process dependencies change.
 */
class ProcessVersionService
{
    /**
     * Build a normalized canonical snapshot of the process definition & scope.
     *
     * @return array<string, mixed>
     */
    public function snapshotPayload(BusinessProcess $process): array
    {
        $supportingUnitIds = DB::table('process_business_unit')
            ->where('business_process_id', $process->id)
            ->orderBy('business_unit_id')
            ->pluck('business_unit_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $upstreamIds = DB::table('process_dependencies')
            ->where('business_process_id', $process->id)
            ->where('direction', 'upstream')
            ->orderBy('related_process_id')
            ->pluck('related_process_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $downstreamIds = DB::table('process_dependencies')
            ->where('business_process_id', $process->id)
            ->where('direction', 'downstream')
            ->orderBy('related_process_id')
            ->pluck('related_process_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return [
            'code' => $process->code,
            'name' => $process->name,
            'description' => $process->description,
            'objectives' => $process->objectives,
            'regulatory_relevance' => $process->regulatory_relevance,
            'business_unit_id' => $process->business_unit_id ? (int) $process->business_unit_id : null,
            'process_group_id' => $process->process_group_id ? (int) $process->process_group_id : null,
            'parent_id' => $process->parent_id ? (int) $process->parent_id : null,
            'owner_id' => $process->owner_id ? (int) $process->owner_id : null,
            'risk_owner_id' => $process->risk_owner_id ? (int) $process->risk_owner_id : null,
            'criticality' => $process->criticality,
            'frequency' => $process->frequency,
            'status' => $process->status ?? ($process->is_active ? 'active' : 'inactive'),
            'is_active' => (bool) $process->is_active,
            'key_systems' => array_values(array_filter(array_map('trim', (array) ($process->key_systems ?? [])))),
            'third_party_dependencies' => array_values(array_filter(array_map('trim', (array) ($process->third_party_dependencies ?? [])))),
            'supporting_business_unit_ids' => $supportingUnitIds,
            'upstream_process_ids' => $upstreamIds,
            'downstream_process_ids' => $downstreamIds,
        ];
    }

    /**
     * Record version 1 upon initial process creation.
     */
    public function recordInitialVersion(BusinessProcess $process, ?User $actor = null): BusinessProcessVersion
    {
        $snapshot = $this->snapshotPayload($process);

        if ((int) ($process->current_version ?? 0) < 1) {
            $process->forceFill(['current_version' => 1])->saveQuietly();
        }

        return BusinessProcessVersion::query()->create([
            'organization_id' => $process->organization_id,
            'business_process_id' => $process->id,
            'version_number' => 1,
            'change_summary' => 'Initial process definition created.',
            'changed_fields' => array_keys($snapshot),
            'snapshot' => $snapshot,
            'changed_by' => $actor?->id,
            'effective_from' => now(),
            'created_at' => now(),
        ]);
    }

    /**
     * Compare before/after snapshots and append a new immutable version if anything changed.
     *
     * @param  array<string, mixed>  $beforeSnapshot
     */
    public function recordRevisionIfChanged(
        BusinessProcess $process,
        array $beforeSnapshot,
        ?User $actor = null,
        ?string $changeSummary = null
    ): ?BusinessProcessVersion {
        $afterSnapshot = $this->snapshotPayload($process);

        $changedFields = [];
        foreach ($afterSnapshot as $key => $value) {
            if (($beforeSnapshot[$key] ?? null) !== $value) {
                $changedFields[] = $key;
            }
        }

        if ($changedFields === []) {
            return null;
        }

        $maxVersion = (int) BusinessProcessVersion::query()
            ->withoutGlobalScopes()
            ->where('business_process_id', $process->id)
            ->max('version_number');

        $nextVersion = max($maxVersion, (int) ($process->current_version ?? 1)) + 1;
        $process->forceFill(['current_version' => $nextVersion])->saveQuietly();

        $summary = trim((string) ($changeSummary ?? '')) !== ''
            ? trim((string) $changeSummary)
            : 'Updated: '.implode(', ', $changedFields);

        return BusinessProcessVersion::query()->create([
            'organization_id' => $process->organization_id,
            'business_process_id' => $process->id,
            'version_number' => $nextVersion,
            'change_summary' => $summary,
            'changed_fields' => $changedFields,
            'snapshot' => $afterSnapshot,
            'changed_by' => $actor?->id,
            'effective_from' => now(),
            'created_at' => now(),
        ]);
    }
}
