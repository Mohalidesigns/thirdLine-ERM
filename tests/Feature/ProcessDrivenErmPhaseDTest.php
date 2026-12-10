<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Control;
use App\Models\ControlTest;
use App\Models\ControlTestEvidence;
use App\Models\Risk;
use App\Models\RiskCategory;
use App\Models\TreatmentPlan;
use App\Models\User;
use App\Services\Controls\ControlService;
use App\Services\Register\RiskAggregationService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseDTest extends ProcessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['risk.view', 'risk.edit', 'control.view', 'control.create', 'control.edit'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->actor->givePermissionTo(['risk.view', 'risk.edit', 'control.view', 'control.create', 'control.edit']);
    }

    #[Test]
    public function risk_can_be_mapped_to_and_unlinked_from_multiple_processes(): void
    {
        $bu = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'name' => 'Operations',
            'code' => 'OPS-D1',
        ]);

        $procA = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $bu->id,
            'code' => 'PROC-D-01',
            'name' => 'Payment Initiation',
            'criticality' => 'high',
            'status' => 'active',
        ]);

        $procB = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $bu->id,
            'code' => 'PROC-D-02',
            'name' => 'Payment Settlement',
            'criticality' => 'critical',
            'status' => 'active',
        ]);

        $category = RiskCategory::where('organization_id', $this->organization->id)->firstOrFail();

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-D-001',
            'title' => 'Duplicate Payment Disbursement',
            'description' => 'Risk of duplicate payment processing across initiation and settlement.',
            'category_id' => $category->id,
            'business_unit_id' => $bu->id,
            'process_id' => $procA->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 4,
            'inherent_impact' => 4,
            'inherent_score' => 16,
            'inherent_rating' => 'High',
            'residual_score' => 12,
            'residual_rating' => 'High',
            'status' => 'active',
        ]);

        // Map a second process to the same canonical risk
        $this->actingAs($this->actor)
            ->post(route('risk.register.map-process', $risk), [
                'business_process_id' => $procB->id,
            ])
            ->assertRedirect(route('risk.register.show', $risk))
            ->assertSessionHas('success');

        $this->assertSame(2, $risk->fresh()->processes()->count());

        // Duplicate mapping is idempotent
        $this->actingAs($this->actor)
            ->post(route('risk.register.map-process', $risk), [
                'business_process_id' => $procB->id,
            ])
            ->assertRedirect(route('risk.register.show', $risk))
            ->assertSessionHas('error');

        $this->assertSame(2, $risk->fresh()->processes()->count());

        // Unlink procA; primary process_id falls back to procB
        $this->actingAs($this->actor)
            ->delete(route('risk.register.unlink-process', [$risk, $procA]))
            ->assertRedirect(route('risk.register.show', $risk))
            ->assertSessionHas('success');

        $risk->refresh();
        $this->assertSame(1, $risk->processes()->count());
        $this->assertSame($procB->id, $risk->process_id);
    }

    #[Test]
    public function control_supports_owner_performer_reviewer_and_multi_process_reuse(): void
    {
        $performer = User::factory()->create(['organization_id' => $this->organization->id]);
        $reviewer = User::factory()->create(['organization_id' => $this->organization->id]);

        $bu = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'name' => 'Treasury',
            'code' => 'TR-D1',
        ]);

        $proc1 = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $bu->id,
            'code' => 'PROC-CTL-01',
            'name' => 'FX Dealing',
            'criticality' => 'high',
            'status' => 'active',
        ]);

        $proc2 = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $bu->id,
            'code' => 'PROC-CTL-02',
            'name' => 'Treasury Reconciliation',
            'criticality' => 'high',
            'status' => 'active',
        ]);

        $this->actingAs($this->actor)
            ->post(route('risk.controls.store'), [
                'name' => 'Dual Authorisation Control',
                'description' => 'Four-eyes sign-off on all high-value instructions.',
                'control_type' => 'preventive',
                'control_nature' => 'semi_automated',
                'frequency' => 'daily',
                'owner_id' => $this->actor->id,
                'performer_id' => $performer->id,
                'reviewer_id' => $reviewer->id,
                'business_unit_id' => $bu->id,
                'effectiveness_rating' => 'effective',
                'status' => 'active',
                'process_ids' => [$proc1->id],
            ])
            ->assertRedirect();

        $control = Control::where('organization_id', $this->organization->id)
            ->where('name', 'Dual Authorisation Control')
            ->firstOrFail();

        $this->assertSame($this->actor->id, $control->owner_id);
        $this->assertSame($performer->id, $control->performer_id);
        $this->assertSame($reviewer->id, $control->reviewer_id);
        $this->assertSame(1, $control->processes()->count());

        // Link a second process to the same reusable control
        $this->actingAs($this->actor)
            ->post(route('risk.controls.link-process', $control), [
                'business_process_id' => $proc2->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(2, $control->fresh()->processes()->count());

        // Record a control test + evidence and verify ControlService::detail() surfaces all Phase D fields
        $test = ControlTest::create([
            'organization_id' => $this->organization->id,
            'control_id' => $control->id,
            'test_code' => 'TST-D-001',
            'title' => 'Q4 Walkthrough',
            'test_type' => 'operating_effectiveness',
            'tester_id' => $reviewer->id,
            'scheduled_date' => now()->toDateString(),
            'status' => 'completed',
            'result' => 'effective',
            'created_by' => $this->actor->id,
        ]);

        ControlTestEvidence::create([
            'control_test_id' => $test->id,
            'file_name' => 'signoff_log.pdf',
            'file_path' => 'evidence/signoff_log.pdf',
            'file_size' => 1024,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $reviewer->id,
        ]);

        $detail = app(ControlService::class)->detail($control->fresh());

        $this->assertSame($performer->name, $detail['control']['performer']);
        $this->assertSame($reviewer->name, $detail['control']['reviewer']);
        $this->assertCount(2, $detail['linkedProcesses']);
        $this->assertSame(1, $detail['tests'][0]['evidence_count']);

        // Unlink proc1
        $this->actingAs($this->actor)
            ->delete(route('risk.controls.unlink-process', [$control, $proc1]))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(1, $control->fresh()->processes()->count());
    }

    #[Test]
    public function treatment_plan_approval_enforces_maker_checker_segregation_of_duties(): void
    {
        $croRole = Role::firstOrCreate(['name' => 'chief-risk-officer', 'guard_name' => 'web']);

        $makerCro = User::factory()->create(['organization_id' => $this->organization->id]);
        $makerCro->assignRole($croRole);

        $independentCro = User::factory()->create(['organization_id' => $this->organization->id]);
        $independentCro->assignRole($croRole);

        $category = RiskCategory::where('organization_id', $this->organization->id)->firstOrFail();

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-D-TRT',
            'title' => 'Vendor Outage Risk',
            'description' => 'Third-party hosting outage risk.',
            'category_id' => $category->id,
            'risk_owner_id' => $makerCro->id,
            'status' => 'active',
        ]);

        $plan = TreatmentPlan::create([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'treatment_code' => 'TP-D-001',
            'strategy' => 'transfer',
            'action_title' => 'Purchase Cyber Outage Insurance',
            'action_description' => 'Transfer catastrophic outage loss via specialist policy.',
            'owner_id' => $makerCro->id,
            'created_by' => $makerCro->id,
            'status' => 'pending_review',
        ]);

        // Creator/owner cannot approve or reject their own treatment plan even with CRO role
        $this->assertFalse($makerCro->can('approve', $plan));
        $this->assertFalse($makerCro->can('reject', $plan));

        // An independent CRO can approve and reject
        $this->assertTrue($independentCro->can('approve', $plan));
        $this->assertTrue($independentCro->can('reject', $plan));
    }

    #[Test]
    public function risk_aggregation_deduplicates_enterprise_exposure_while_preserving_process_traceability(): void
    {
        $buA = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'name' => 'Retail Banking',
            'code' => 'RET-D2',
        ]);
        $buB = BusinessUnit::create([
            'organization_id' => $this->organization->id,
            'name' => 'Corporate Banking',
            'code' => 'CORP-D2',
        ]);

        $procA = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $buA->id,
            'code' => 'PROC-AGG-A',
            'name' => 'Retail Onboarding',
            'criticality' => 'high',
            'status' => 'active',
        ]);
        $procB = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $buB->id,
            'code' => 'PROC-AGG-B',
            'name' => 'Corporate Onboarding',
            'criticality' => 'critical',
            'status' => 'active',
        ]);

        $category = RiskCategory::where('organization_id', $this->organization->id)->firstOrFail();

        // One shared canonical risk affecting BOTH processes (worth 10,000,000 NGN)
        $sharedRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-AGG-001',
            'title' => 'KYC Identity Fraud',
            'description' => 'Shared onboarding KYC risk across retail and corporate.',
            'category_id' => $category->id,
            'business_unit_id' => $buA->id,
            'process_id' => $procA->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 5,
            'inherent_impact' => 5,
            'inherent_score' => 25,
            'inherent_rating' => 'Critical',
            'residual_score' => 15,
            'residual_rating' => 'High',
            'financial_exposure_ngn' => 10000000.00,
            'status' => 'active',
        ]);

        DB::table('risk_process_mappings')->insertOrIgnore([
            'organization_id' => $this->organization->id,
            'risk_id' => $sharedRisk->id,
            'business_process_id' => $procB->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->actor)
            ->getJson(route('risk.register.aggregation'))
            ->assertOk();

        $payload = $response->json();

        // Enterprise rollup counts the canonical risk ONCE (no double counting!)
        $this->assertSame(1, $payload['enterprise']['risk_count']);
        $this->assertSame(10000000, (int) $payload['enterprise']['total_financial_exposure_ngn']);
        $this->assertSame(1, $payload['enterprise']['mapped_to_process_count']);

        // Process rollup preserves traceability to RSK-AGG-001 on BOTH processes
        $byProc = collect($payload['by_process'])->keyBy('process_code');
        $this->assertSame(['RSK-AGG-001'], $byProc['PROC-AGG-A']['risk_codes']);
        $this->assertSame(['RSK-AGG-001'], $byProc['PROC-AGG-B']['risk_codes']);
        $this->assertSame(1, $byProc['PROC-AGG-A']['risk_count']);
        $this->assertSame(1, $byProc['PROC-AGG-B']['risk_count']);

        // Direct service call matches
        $direct = app(RiskAggregationService::class)->aggregate($this->organization->id);
        $this->assertSame(1, $direct['enterprise']['risk_count']);
    }
}
