<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\User;
use App\Services\ProcessService;
use LogicException;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseBTest extends ProcessTestCase
{
    public function test_process_versioning_records_initial_and_subsequent_revisions_with_systems_and_third_parties(): void
    {
        $service = app(ProcessService::class);
        $secondOwner = User::factory()->create(['organization_id' => $this->organization->id]);

        $process = $service->create([
            'code' => 'BP-PB-01',
            'name' => 'Cross-Border FX Settlement',
            'description' => 'Initial FX settlement workflow.',
            'objectives' => 'Ensure T+1 settlement.',
            'owner_id' => $this->actor->id,
            'criticality' => 'high',
            'key_systems' => 'Core Banking, SWIFT Alliance',
            'third_party_dependencies' => ['Correspondent Bank A', 'FX Clearing House'],
        ], $this->actor);

        $this->assertSame(1, (int) $process->current_version);
        $this->assertSame(['Core Banking', 'SWIFT Alliance'], $process->key_systems);
        $this->assertSame(['Correspondent Bank A', 'FX Clearing House'], $process->third_party_dependencies);

        $v1 = BusinessProcessVersion::query()
            ->where('business_process_id', $process->id)
            ->where('version_number', 1)
            ->first();
        $this->assertNotNull($v1);
        $this->assertSame('Initial FX settlement workflow.', $v1->snapshot['description']);
        $this->assertSame(['Core Banking', 'SWIFT Alliance'], $v1->snapshot['key_systems']);

        // No-op update must NOT create a redundant version
        $service->update($process, [
            'name' => 'Cross-Border FX Settlement',
        ], $this->actor);
        $this->assertSame(1, (int) $process->fresh()->current_version);
        $this->assertSame(1, BusinessProcessVersion::where('business_process_id', $process->id)->count());

        // Meaningful update (description, owner, criticality, key_systems) -> creates v2
        $service->update($process, [
            'name' => 'Cross-Border FX Settlement',
            'description' => 'Expanded FX settlement with ISO 20022.',
            'owner_id' => $secondOwner->id,
            'criticality' => 'critical',
            'key_systems' => ['Core Banking', 'SWIFT Alliance', 'ISO 20022 Gateway'],
            'version_change_summary' => 'Migrated to ISO 20022 and updated ownership.',
        ], $this->actor);

        $process->refresh();
        $this->assertSame(2, (int) $process->current_version);
        $this->assertSame(2, BusinessProcessVersion::where('business_process_id', $process->id)->count());

        $v2 = BusinessProcessVersion::query()
            ->where('business_process_id', $process->id)
            ->where('version_number', 2)
            ->first();
        $this->assertNotNull($v2);
        $this->assertSame('Migrated to ISO 20022 and updated ownership.', $v2->change_summary);
        $this->assertContains('description', $v2->changed_fields);
        $this->assertContains('owner_id', $v2->changed_fields);
        $this->assertContains('criticality', $v2->changed_fields);
        $this->assertContains('key_systems', $v2->changed_fields);
        $this->assertSame('Expanded FX settlement with ISO 20022.', $v2->snapshot['description']);
        $this->assertSame($secondOwner->id, $v2->snapshot['owner_id']);

        // Version snapshots are immutable
        $this->expectException(LogicException::class);
        $v1->update(['change_summary' => 'Tampered']);
    }
}
