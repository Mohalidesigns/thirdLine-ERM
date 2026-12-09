<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Control;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\ProcessActivity;
use App\Models\Risk;
use App\Services\ProcessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;

class ProcessDrivenErmPhase1Test extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootDomainFixtures();

        $perms = [
            'process.view',
            'process.create',
            'process.update',
            'risk.view',
            'control.view',
            'kri.view',
            'issue.view',
            'rcsa.view',
            'entity.view',
        ];
        foreach ($perms as $perm) {
            Permission::findOrCreate($perm, 'web');
        }
        $this->actor->givePermissionTo($perms);
    }

    public function test_enriched_process_profile_fields_status_sync_and_dependencies(): void
    {
        $buPrimary = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'BU-FIN',
            'name' => 'Finance',
        ]);
        $buSupport = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'BU-IT',
            'name' => 'IT Operations',
        ]);

        $service = app(ProcessService::class);
        $upstream = $service->create(['name' => 'Customer Onboarding', 'code' => 'PRC-UP01'], $this->actor);
        $downstream = $service->create(['name' => 'Regulatory Reporting', 'code' => 'PRC-DN01'], $this->actor);

        $process = $service->create([
            'name' => 'Payment Clearing',
            'code' => 'PRC-PAY1',
            'business_unit_id' => $buPrimary->id,
            'owner_id' => $this->actor->id,
            'risk_owner_id' => $this->actor->id,
            'criticality' => 'critical',
            'frequency' => 'daily',
            'status' => 'under_review',
            'objectives' => 'Ensure timely settlement of interbank payments.',
            'regulatory_relevance' => 'CBN Payment System Guidelines',
            'effective_date' => '2026-01-01',
            'last_review_date' => '2026-06-01',
            'next_review_date' => '2027-06-01',
            'supporting_business_unit_ids' => [$buSupport->id],
            'upstream_process_ids' => [$upstream->id],
            'downstream_process_ids' => [$downstream->id],
        ], $this->actor);

        $this->assertTrue($process->is_active);
        $this->assertSame('under_review', $process->status);
        $this->assertSame('daily', $process->frequency);
        $this->assertSame($this->actor->id, $process->risk_owner_id);
        $this->assertSame([$buSupport->id], $process->supportingBusinessUnits()->pluck('business_units.id')->all());
        $this->assertSame([$upstream->id], $process->upstreamProcesses()->pluck('business_processes.id')->all());
        $this->assertSame([$downstream->id], $process->downstreamProcesses()->pluck('business_processes.id')->all());

        // Deactivate syncs status -> inactive; reactivate syncs status -> active
        $deactivated = $service->deactivate($process, $this->actor);
        $this->assertFalse($deactivated->is_active);
        $this->assertSame('inactive', $deactivated->status);

        $reactivated = $service->reactivate($deactivated, $this->actor);
        $this->assertTrue($reactivated->is_active);
        $this->assertSame('active', $reactivated->status);
    }

    public function test_canonical_many_to_many_process_graph_and_risk_primary_sync(): void
    {
        $service = app(ProcessService::class);
        $procA = $service->create(['name' => 'Treasury Settlement', 'code' => 'PRC-TR01'], $this->actor);
        $procB = $service->create(['name' => 'Liquidity Management', 'code' => 'PRC-LQ01'], $this->actor);

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-P1-001',
            'title' => 'Settlement Delay Risk',
            'description' => 'Delays in treasury settlement.',
            'category_id' => $this->category->id,
            'process_id' => $procA->id,
            'status' => 'active',
        ]);

        // Creating a risk with process_id automatically populates risk_process_mappings as primary
        $this->assertDatabaseHas('risk_process_mappings', [
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'business_process_id' => $procA->id,
            'is_primary' => 1,
        ]);

        // Attach secondary process M:N
        $risk->processes()->attach($procB->id, [
            'organization_id' => $this->organization->id,
            'is_primary' => false,
        ]);

        $this->assertCount(2, $risk->processes()->get());
        $this->assertCount(1, $procB->mappedRisks()->get());

        // Control <-> Process and KRI <-> Process and KRI <-> Control
        $control = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-P1-001',
            'name' => 'Dual Authorisation on SWIFT',
            'description' => 'Maker-checker approval on SWIFT releases.',
            'control_type' => 'preventive',
            'control_nature' => 'automated',
            'status' => 'active',
        ]);
        $control->processes()->attach($procA->id, ['organization_id' => $this->organization->id]);

        $kri = KeyRiskIndicator::create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-P1-001',
            'name' => 'Failed Payment Rate',
            'description' => 'Percentage of failed settlement messages.',
            'measurement_frequency' => 'daily',
            'threshold_direction' => 'higher_worse',
            'current_status' => 'green',
            'is_active' => true,
        ]);
        $kri->processes()->attach($procA->id, ['organization_id' => $this->organization->id]);
        $kri->controls()->attach($control->id, ['organization_id' => $this->organization->id]);

        $this->assertSame([$control->id], $procA->controls()->pluck('controls.id')->all());
        $this->assertSame([$kri->id], $procA->kris()->pluck('key_risk_indicators.id')->all());
        $this->assertSame([$control->id], $kri->controls()->pluck('controls.id')->all());
    }

    public function test_process_activity_crud_and_cross_process_guard(): void
    {
        $service = app(ProcessService::class);
        $procA = $service->create(['name' => 'Loan Origination', 'code' => 'PRC-LN01'], $this->actor);
        $procB = $service->create(['name' => 'Loan Servicing', 'code' => 'PRC-LN02'], $this->actor);

        $this->actingAs($this->actor)
            ->post(route('risk.processes.activities.store', $procA), [
                'name' => 'KYC Document Verification',
                'systems_used' => 'Core Banking, AML Screener',
            ])
            ->assertRedirect(route('risk.processes.show', $procA));

        $activity = ProcessActivity::where('business_process_id', $procA->id)->firstOrFail();
        $this->assertSame('ACT-01', $activity->code);
        $this->assertSame('KYC Document Verification', $activity->name);

        // Cross-process guard returns 404
        $this->actingAs($this->actor)
            ->delete(route('risk.processes.activities.destroy', [$procB, $activity]))
            ->assertNotFound();

        $this->actingAs($this->actor)
            ->put(route('risk.processes.activities.update', [$procA, $activity]), [
                'name' => 'Enhanced KYC Verification',
                'status' => 'active',
            ])
            ->assertRedirect(route('risk.processes.show', $procA));

        $this->assertSame('Enhanced KYC Verification', $activity->fresh()->name);

        $this->actingAs($this->actor)
            ->delete(route('risk.processes.activities.destroy', [$procA, $activity]))
            ->assertRedirect(route('risk.processes.show', $procA));

        $this->assertSoftDeleted('process_activities', ['id' => $activity->id]);
    }

    public function test_process_dashboard_filters_and_enriched_show_profile(): void
    {
        $buA = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'BU-OPS',
            'name' => 'Operations',
        ]);
        $buB = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'code' => 'BU-HR',
            'name' => 'Human Resources',
        ]);

        $service = app(ProcessService::class);
        $procOps = $service->create([
            'name' => 'Wire Transfers',
            'code' => 'PRC-OPS1',
            'business_unit_id' => $buA->id,
            'criticality' => 'critical',
        ], $this->actor);
        $service->create([
            'name' => 'Payroll Processing',
            'code' => 'PRC-HR01',
            'business_unit_id' => $buB->id,
            'criticality' => 'low',
        ], $this->actor);

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-OPS-1',
            'title' => 'Wire Fraud Risk',
            'description' => 'Unauthorized outbound wire transfer.',
            'category_id' => $this->category->id,
            'process_id' => $procOps->id,
            'status' => 'active',
        ]);

        $control = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-OPS-1',
            'name' => 'Callback Verification',
            'description' => 'Independent callback before wire release.',
            'control_type' => 'preventive',
            'control_nature' => 'manual',
            'status' => 'active',
        ]);
        $control->processes()->attach($procOps->id, ['organization_id' => $this->organization->id]);

        $kri = KeyRiskIndicator::create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-OPS-1',
            'name' => 'Unverified Wire Count',
            'description' => 'Count of wires released without callback.',
            'measurement_frequency' => 'daily',
            'threshold_direction' => 'higher_worse',
            'current_status' => 'amber',
            'is_active' => true,
        ]);
        $kri->processes()->attach($procOps->id, ['organization_id' => $this->organization->id]);

        Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-OPS-1',
            'title' => 'Missing callback logs',
            'description' => 'Sampled wires lacked callback sign-off.',
            'issue_source' => 'audit',
            'issue_category' => 'control_deficiency',
            'priority' => 'high',
            'status' => 'open',
            'risk_register_id' => $risk->id,
            'created_by' => $this->actor->id,
        ]);

        // Dashboard filtered by BU-OPS should count only 1 process (100% risk coverage)
        $this->actingAs($this->actor)
            ->get(route('risk.processes.dashboard', ['business_unit_id' => $buA->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Processes/Dashboard')
                ->where('kpis.total_processes', 1)
                ->where('kpis.critical_processes', 1)
                ->where('kpis.risk_coverage_pct', 100)
                ->where('filters.business_unit_id', $buA->id)
            );

        // Enriched Process Show page surfaces risks, controls, KRIs, issues
        $this->actingAs($this->actor)
            ->get(route('risk.processes.show', $procOps))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Processes/Show')
                ->where('linkedCounts.risks', 1)
                ->where('linkedCounts.controls', 1)
                ->where('linkedCounts.kris', 1)
                ->where('linkedCounts.issues', 1)
                ->has('risks', 1)
                ->has('controls', 1)
                ->has('kris', 1)
                ->has('issues', 1)
            );
    }
}
