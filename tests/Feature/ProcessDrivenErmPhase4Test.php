<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\Issue;
use App\Models\KriReadingRevision;
use App\Models\KriThresholdChangeRequest;
use App\Models\MeasureThreshold;
use App\Models\MeasureValue;
use App\Models\User;
use App\Services\Kri\KriRedBandService;
use App\Services\Kri\KriService;
use App\Services\Kri\RedBandExplanation;
use App\Services\KriMeasureBridge;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Feature\Kri\KriTestCase;

class ProcessDrivenErmPhase4Test extends KriTestCase
{
    public function test_kri_reading_revisions_are_immutable_and_corrections_use_append_only_supersession(): void
    {
        $this->actingAs($this->actor);

        // Record initial reading through KriService (green: 2.5 when green max=5, red min=10)
        $result = app(KriService::class)->recordMeasurement($this->kri, [
            'measurement_date' => now()->toDateString(),
            'value' => 2.5,
            'notes' => 'Initial Q1 entry',
        ], $this->actor->id);

        /** @var MeasureValue $reading */
        $reading = $result['value'];

        $rev1 = KriReadingRevision::query()
            ->where('kri_id', $this->kri->id)
            ->where('revision_number', 1)
            ->firstOrFail();

        $this->assertFalse($rev1->is_superseded);
        $this->assertEquals(2.5, (float) $rev1->value);

        // Guard 1: Cannot mutate historical value in place
        try {
            $rev1->update(['value' => 99.0]);
            $this->fail('Expected RuntimeException when mutating immutable KRI reading revision value.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        // Guard 2: Cannot delete append-only revision
        try {
            $rev1->delete();
            $this->fail('Expected RuntimeException when deleting immutable KRI reading revision.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());
        }

        // Supersede via HTTP correction endpoint
        $response = $this->post(route('risk.kri.readings.correct', [$this->kri, $reading]), [
            'value' => 7.25,
            'correction_reason' => 'Reconciled with core banking settlement ledger',
            'notes' => 'Audited adjustment',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $rev1->refresh();
        $this->assertTrue($rev1->is_superseded);
        $this->assertEquals(2.5, (float) $rev1->value); // Original value preserved verbatim

        $rev2 = KriReadingRevision::query()
            ->where('kri_id', $this->kri->id)
            ->where('revision_number', 2)
            ->firstOrFail();

        $this->assertFalse($rev2->is_superseded);
        $this->assertSame($rev1->id, $rev2->supersedes_revision_id);
        $this->assertEquals(7.25, (float) $rev2->value);
        $this->assertSame('Reconciled with core banking settlement ledger', $rev2->correction_reason);

        // Active measure_values fact and KRI facade reflect corrected value
        $reading->refresh();
        $this->kri->refresh();
        $this->assertEquals(7.25, (float) $reading->value);
        $this->assertEquals(7.25, (float) $this->kri->current_value);
    }

    public function test_threshold_change_governance_enforces_maker_checker_sod(): void
    {
        $checker = User::create([
            'name' => 'Independent Risk Checker',
            'email' => 'kri-checker@example.test',
            'password' => Hash::make('password'),
            'organization_id' => $this->organization->id,
            'is_active' => true,
        ]);
        $checker->givePermissionTo(['kri.view', 'kri.edit']);

        // Maker requests a threshold change
        $this->actingAs($this->actor)
            ->post(route('risk.kri.threshold-changes.store', $this->kri), [
                'green_threshold' => 3.0,
                'red_threshold' => 8.0,
                'change_reason' => 'Tightened per Q2 Risk Committee appetite review',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $changeRequest = KriThresholdChangeRequest::query()
            ->where('kri_id', $this->kri->id)
            ->firstOrFail();

        $this->assertSame(KriThresholdChangeRequest::STATUS_PENDING, $changeRequest->status);
        $this->assertSame($this->actor->id, $changeRequest->requested_by);

        // KRI thresholds must NOT have changed yet
        $this->kri->refresh();
        $this->assertNotEquals(8.0, (float) $this->kri->red_threshold);

        // Maker attempting to self-approve must be blocked (403)
        $this->actingAs($this->actor)
            ->post(route('risk.kri.threshold-changes.decide', [$this->kri, $changeRequest]), [
                'decision' => 'approved',
                'decision_notes' => 'Self-approving',
            ])
            ->assertForbidden();

        // Independent Checker approves
        $this->actingAs($checker)
            ->post(route('risk.kri.threshold-changes.decide', [$this->kri, $changeRequest]), [
                'decision' => 'approved',
                'decision_notes' => 'Verified against Board Risk Appetite Statement',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $changeRequest->refresh();
        $this->kri->refresh();

        $this->assertSame(KriThresholdChangeRequest::STATUS_APPROVED, $changeRequest->status);
        $this->assertSame($checker->id, $changeRequest->decided_by);
        $this->assertEquals(3.0, (float) $this->kri->green_threshold);
        $this->assertEquals(8.0, (float) $this->kri->red_threshold);

        // Active MeasureThreshold row has checker stamped as approved_by
        $measure = app(KriMeasureBridge::class)->measureFor($this->kri);
        $this->assertNotNull($measure);

        $activeThreshold = MeasureThreshold::withoutGlobalScopes()
            ->where('measure_id', $measure->id)
            ->whereNull('effective_to')
            ->first();

        $this->assertNotNull($activeThreshold);
        $this->assertSame($checker->id, (int) $activeThreshold->approved_by);
    }

    public function test_kri_process_control_mappings_and_red_band_issue_provenance(): void
    {
        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-PAY-01',
            'name' => 'Payment Settlement Processing',
            'description' => 'Core payment settlement workflow',
            'status' => 'active',
            'criticality' => 'high',
            'created_by' => $this->actor->id,
        ]);

        $control = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-PAY-01',
            'name' => 'Automated Dual-Auth Settlement Check',
            'description' => 'Validates dual authorization on high-value settlements',
            'control_type' => 'preventive',
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        // Sync canonical Process & Control mappings
        $this->actingAs($this->actor)
            ->put(route('risk.kri.mappings.sync', $this->kri), [
                'process_ids' => [$process->id],
                'control_ids' => [$control->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('kri_process_mappings', [
            'organization_id' => $this->organization->id,
            'kri_id' => $this->kri->id,
            'business_process_id' => $process->id,
        ]);

        $this->assertDatabaseHas('kri_control_mappings', [
            'organization_id' => $this->organization->id,
            'kri_id' => $this->kri->id,
            'control_id' => $control->id,
        ]);

        // Trigger a red-band reading + explanation and verify Issue carries unified provenance & process/control links
        $issue = DB::transaction(function (): Issue {
            $result = app(KriService::class)->recordMeasurement($this->kri, [
                'measurement_date' => now()->toDateString(),
                'value' => 25.0,
                'notes' => 'Breach reading',
            ], $this->actor->id);

            return app(KriRedBandService::class)->applyToReading(
                $this->kri,
                $result['period'],
                $result['value'],
                new RedBandExplanation(
                    rootCause: 'Settlement gateway queue backlog exceeded SLA.',
                    actionPoint: 'Scale worker pool and add dead-letter alerting.',
                    timeline: CarbonImmutable::now()->addDays(14),
                    ownerId: $this->actor->id,
                ),
                $this->actor,
            );
        });

        $this->assertSame('kri', $issue->source_module);
        $this->assertSame($this->kri->id, (int) $issue->source_record_id);
        $this->assertSame($process->id, (int) $issue->process_id);
        $this->assertSame($control->id, (int) $issue->control_id);

        // Verify KRI Show page renders cleanly with governance props
        $this->actingAs($this->actor)
            ->get(route('risk.kri.show', $this->kri))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Kri/Show')
                ->has('readingRevisions')
                ->has('thresholdChanges')
                ->where('linkedProcesses.0.code', 'PROC-PAY-01')
                ->where('linkedControls.0.code', 'CTL-PAY-01')
            );
    }
}
