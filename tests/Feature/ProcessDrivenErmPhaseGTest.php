<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Issue;
use App\Models\LossEvent;
use App\Models\LossEventRca;
use App\Models\Organization;
use App\Models\Risk;
use App\Models\User;
use App\Services\Events\RiskEventUnificationService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseGTest extends ProcessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $perms = [
            'process.view', 'process.create', 'process.update',
            'loss_event.view', 'loss_event.create', 'loss_event.edit', 'loss_event.approve',
            'issue.view', 'issue.create', 'issue.edit',
            'risk.view', 'rcsa.view', 'rcsa.create', 'rcsa.edit', 'rcsa.complete',
        ];

        foreach ($perms as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->actor->givePermissionTo($perms);
    }

    private function createPhaseGLossEvent(array $overrides = []): LossEvent
    {
        return LossEvent::create(array_merge([
            'organization_id' => $this->organization->id,
            'event_reference' => 'LE-PG-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'title' => 'Duplicate Wire Settlement Payout',
            'description' => 'Operational payment error caused duplicate settlement.',
            'date_of_loss' => now()->subDays(2)->toDateString(),
            'date_discovered' => now()->subDay()->toDateString(),
            'date_reported' => now()->toDateString(),
            'business_unit_id' => $this->unit->id,
            'basel_l1_category' => 'EXECUTION_DELIVERY',
            'basel_l2_category' => 'EXECUTION_DELIVERY',
            'cbn_risk_category' => 'OTHER',
            'loss_category' => 'actual_loss',
            'gross_loss_amount_kobo' => 5000000,
            'insurance_recovery_kobo' => 1000000,
            'other_recovery_kobo' => 500000,
            'currency' => 'NGN',
            'event_severity' => 'MAJOR',
            'is_near_miss' => false,
            'current_status' => 'REPORTED',
            'reported_by' => $this->actor->id,
            'responsible_officer_id' => $this->actor->id,
            'created_by' => $this->actor->id,
        ], $overrides));
    }

    private function createPhaseGRisk(string $code, ?BusinessProcess $process = null, ?User $owner = null): Risk
    {
        return Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => $code,
            'title' => "Risk {$code}",
            'description' => 'Operational risk description.',
            'business_unit_id' => $this->unit->id,
            'process_id' => $process?->id,
            'category_id' => $this->category->id,
            'risk_owner_id' => ($owner ?? $this->actor)->id,
            'inherent_rating' => 'High',
            'residual_rating' => 'Medium',
            'status' => 'Active',
        ]);
    }

    public function test_event_to_risk_and_process_mapping_links_existing_risks_without_creating_new_ones(): void
    {
        $this->actingAs($this->actor);

        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-PG-01',
            'name' => 'RTGS Settlement',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $this->actor->id,
            'criticality' => 'high',
            'status' => 'active',
            'is_active' => true,
        ]);

        $risk1 = $this->createPhaseGRisk('RSK-PG-01', $process);
        $risk2 = $this->createPhaseGRisk('RSK-PG-02', $process);
        $lossEvent = $this->createPhaseGLossEvent();

        $riskCountBefore = Risk::where('organization_id', $this->organization->id)->count();

        $response = $this->put(route('risk.loss-events.mappings.sync', $lossEvent), [
            'process_id' => $process->id,
            'risk_register_id' => $risk1->id,
            'mapped_risk_ids' => [$risk1->id, $risk2->id],
        ]);

        $response->assertRedirect();

        $lossEvent->refresh();
        $this->assertSame($process->id, $lossEvent->process_id);
        $this->assertSame($risk1->id, $lossEvent->risk_register_id);
        $this->assertEqualsCanonicalizing([$risk1->id, $risk2->id], $lossEvent->mappedRisks()->pluck('risks.id')->all());
        $this->assertSame($riskCountBefore, Risk::where('organization_id', $this->organization->id)->count());

        // Cross-tenant risk must be rejected
        $otherOrg = Organization::create(['name' => 'Other Org PG', 'slug' => 'other-org-pg-'.uniqid()]);
        $otherRisk = Risk::create([
            'organization_id' => $otherOrg->id,
            'risk_code' => 'RSK-OTHER-PG',
            'title' => 'Other Tenant Risk',
            'description' => 'Other org risk.',
            'category_id' => $this->category->id,
            'inherent_rating' => 'Medium',
            'residual_rating' => 'Low',
            'status' => 'Active',
        ]);

        $badResp = $this->put(route('risk.loss-events.mappings.sync', $lossEvent), [
            'mapped_risk_ids' => [$otherRisk->id],
        ]);
        $badResp->assertSessionHasErrors('mapped_risk_ids');
    }

    public function test_loss_event_can_link_to_existing_issue_without_creating_duplicate(): void
    {
        $this->actingAs($this->actor);

        $lossEvent = $this->createPhaseGLossEvent();
        $existingIssue = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-PG-001',
            'title' => 'Existing Payment Control Remediation',
            'description' => 'Existing open issue.',
            'issue_source' => 'manual',
            'issue_category' => 'Operational',
            'priority' => 'HIGH',
            'issue_status' => 'OPEN',
            'business_unit_id' => $this->unit->id,
            'responsible_owner_id' => $this->actor->id,
            'remediation_due_date' => now()->addDays(20)->toDateString(),
            'created_by' => $this->actor->id,
        ]);

        $issueCountBefore = Issue::where('organization_id', $this->organization->id)->count();

        $response = $this->post(route('risk.loss-events.link-issue', $lossEvent), [
            'issue_id' => $existingIssue->id,
        ]);

        $response->assertRedirect();
        $lossEvent->refresh();

        $this->assertSame($existingIssue->id, $lossEvent->linked_issue_id);
        $this->assertSame($issueCountBefore, Issue::where('organization_id', $this->organization->id)->count());
    }

    public function test_event_driven_reassessment_flags_risks_initiates_rcsa_and_surfaces_live_signals(): void
    {
        $this->actingAs($this->actor);

        $riskOwner = User::factory()->create(['organization_id' => $this->organization->id]);

        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-PG-02',
            'name' => 'Card Clearing Operations',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $riskOwner->id,
            'criticality' => 'critical',
            'status' => 'active',
            'is_active' => true,
        ]);

        $risk1 = $this->createPhaseGRisk('RSK-PG-10', $process, $riskOwner);
        $risk2 = $this->createPhaseGRisk('RSK-PG-11', $process, $riskOwner);

        $lossEvent = $this->createPhaseGLossEvent([
            'process_id' => $process->id,
            'risk_register_id' => $risk1->id,
        ]);
        $lossEvent->mappedRisks()->sync([
            $risk1->id => ['organization_id' => $this->organization->id],
            $risk2->id => ['organization_id' => $this->organization->id],
        ]);

        // Also add a near-miss on the same process to verify mixed signal aggregation
        $this->createPhaseGLossEvent([
            'title' => 'Near-Miss Duplicate File',
            'process_id' => $process->id,
            'risk_register_id' => $risk1->id,
            'is_near_miss' => true,
            'loss_category' => 'near_miss',
            'gross_loss_amount_kobo' => 0,
            'insurance_recovery_kobo' => 0,
            'other_recovery_kobo' => 0,
        ]);

        $response = $this->post(route('risk.loss-events.trigger-reassessment', $lossEvent), [
            'notes' => 'Major settlement loss materially increases residual exposure.',
        ]);

        $response->assertRedirect();

        $lossEvent->refresh();
        $risk1->refresh();
        $risk2->refresh();

        $this->assertNotNull($lossEvent->reassessment_triggered_at);
        $this->assertSame($this->actor->id, $lossEvent->reassessment_triggered_by);
        $this->assertNotNull($lossEvent->triggered_rcsa_assessment_id);
        $this->assertSame('Major settlement loss materially increases residual exposure.', $lossEvent->reassessment_notes);
        $this->assertTrue((bool) $risk1->review_required);
        $this->assertTrue((bool) $risk2->review_required);

        // Notification logged for risk/process owner
        $this->assertTrue(
            DB::table('notifications_log')
                ->where('user_id', $riskOwner->id)
                ->where('type', 'loss_event_reassessment_triggered')
                ->exists()
        );

        // Live eventSignals surfaced for the triggered RCSA assessment
        $assessment = $lossEvent->triggeredRcsaAssessment;
        $signals = app(RiskEventUnificationService::class)->signalsForRcsaAssessment($assessment);

        $this->assertSame(2, $signals['total']);
        $this->assertSame(1, $signals['loss_events']);
        $this->assertSame(1, $signals['near_misses']);
        $this->assertSame(1, $signals['reassessment_triggers']);
        $this->assertEquals(35000.0, $signals['total_net_loss_naira']);
    }

    public function test_rca_approval_enforces_maker_checker_segregation_of_duties(): void
    {
        $lossEvent = $this->createPhaseGLossEvent();

        LossEventRca::create([
            'loss_event_id' => $lossEvent->id,
            'organization_id' => $this->organization->id,
            'methodology' => 'five_whys',
            'root_cause_category' => 'process',
            'root_cause_statement' => 'Missing maker-checker dual sign-off on batch payout.',
            'rca_status' => 'COMPLETED',
            'completed_by' => $this->actor->id,
            'completed_at' => now(),
        ]);

        // Maker (completed_by) cannot approve their own RCA
        $this->actingAs($this->actor)
            ->post(route('risk.loss-events.approve-rca', $lossEvent))
            ->assertForbidden();

        // Independent checker with loss_event.approve succeeds
        $checker = User::factory()->create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'is_active' => true,
            'must_change_password' => false,
            'email_verified_at' => now(),
        ]);
        $checker->givePermissionTo(['loss_event.view', 'loss_event.approve']);

        $this->actingAs($checker)
            ->post(route('risk.loss-events.approve-rca', $lossEvent))
            ->assertRedirect();

        $this->assertSame('APPROVED', $lossEvent->fresh()->rca->rca_status);
        $this->assertSame($checker->id, $lossEvent->fresh()->rca->approved_by);
    }
}
