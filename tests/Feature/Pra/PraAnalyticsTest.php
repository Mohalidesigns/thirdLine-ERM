<?php

namespace Tests\Feature\Pra;

use App\Models\BusinessUnit;
use App\Models\Organization;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraStageEvent;
use App\Models\Risk;
use App\Models\RiskCategory;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Pra\PraAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraAnalyticsTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    private Organization $org;

    private BusinessUnit $buIt;

    private BusinessUnit $buOps;

    private User $deptHeadIt;

    private User $cro;

    private PraRequest $itRequest;

    private PraRequest $opsRequest;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pra' => true]);
        $this->bootDomainFixtures('NIBSS Analytics Test');
        $this->org = $this->organization;

        foreach ([
            'pra.request.view', 'pra.review.manage', 'pra.analytics.view',
            'pra.analytics.enterprise', 'pra.register.link',
        ] as $perm) {
            Permission::findOrCreate($perm);
        }
        foreach (['risk-owner', 'chief-risk-officer'] as $r) {
            Role::findOrCreate($r);
        }

        $this->buIt = BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'IT Product', 'code' => 'ITP']);
        $this->buOps = BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'Operations', 'code' => 'OPS']);
        RiskCategory::create(['organization_id' => $this->org->id, 'code' => 'TECH', 'name' => 'Technology']);

        $this->deptHeadIt = User::factory()->create([
            'organization_id' => $this->org->id,
            'business_unit_id' => $this->buIt->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->deptHeadIt->assignRole('risk-owner');
        $this->deptHeadIt->givePermissionTo(['pra.request.view', 'pra.analytics.view']);

        $this->cro = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->cro->assignRole('chief-risk-officer');
        $this->cro->givePermissionTo(['pra.request.view', 'pra.review.manage', 'pra.analytics.view', 'pra.analytics.enterprise', 'pra.register.link']);

        $this->itRequest = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0401',
            'title' => 'IT Instant Switch',
            'request_type' => 'new_product',
            'business_unit_id' => $this->buIt->id,
            'requester_id' => $this->deptHeadIt->id,
            'status' => 'published',
            'urgency' => 'high',
            'overall_rating' => 'High',
            'submitted_at' => now()->subHours(24),
            'published_at' => now(),
            'sla_breached_at' => now()->subHours(2),
        ]);

        $this->opsRequest = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0402',
            'title' => 'Ops Settlement Process',
            'request_type' => 'process_change',
            'business_unit_id' => $this->buOps->id,
            'requester_id' => $this->actor->id,
            'status' => 'in_review',
            'urgency' => 'low',
            'overall_rating' => 'Low',
            'submitted_at' => now()->subHours(10),
        ]);

        TenantContext::set($this->org->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    #[Test]
    public function test_erm_13_53_volume_and_turnaround_metrics_computed_from_rows(): void
    {
        $data = app(PraAnalyticsService::class)->dashboard($this->cro);
        $this->assertSame(2, $data['metrics']['submitted_count']);
        $this->assertSame(1, $data['metrics']['completed_count']);
        $this->assertEquals(24.0, $data['metrics']['avg_turnaround_hours']);
    }

    #[Test]
    public function test_erm_13_54_rating_distribution_aggregates_by_quarter(): void
    {
        $data = app(PraAnalyticsService::class)->dashboard($this->cro);
        $this->assertSame(1, $data['ratingDistribution']['High']);
        $this->assertSame(1, $data['ratingDistribution']['Low']);
        $this->assertSame(0, $data['ratingDistribution']['Critical']);
    }

    #[Test]
    public function test_erm_13_55_ai_override_report_tracks_rating_changes(): void
    {
        PraAssessment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->itRequest->id,
            'version_number' => 1,
            'version_type' => 'ai_draft',
            'overall_rating' => 'Medium',
        ]);
        PraAssessment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->itRequest->id,
            'version_number' => 2,
            'version_type' => 'final',
            'overall_rating' => 'High',
        ]);

        $stats = app(PraAnalyticsService::class)->aiOverrideStats([$this->itRequest->id]);
        $this->assertSame(1, $stats['total_ai_drafts']);
        $this->assertSame(1, $stats['overridden']);
        $this->assertSame(1, $stats['upgraded']);
        $this->assertSame(0, $stats['downgraded']);
    }

    #[Test]
    public function test_erm_13_56_high_critical_prompts_register_linkage_without_residual_write(): void
    {
        $this->actingAs($this->cro)
            ->post(route('pra.review.link-register', $this->itRequest), [
                'title' => 'Switch Outage Risk',
            ])
            ->assertRedirect();

        $risk = Risk::firstOrFail();
        $this->assertSame('Switch Outage Risk', $risk->title);
        $this->assertSame('draft', $risk->status);
        $this->assertNull($risk->residual_score);
        $this->assertNull($risk->residual_likelihood);
        $this->assertNull($risk->residual_impact);
    }

    #[Test]
    public function test_erm_13_57_audit_trail_export_covers_full_lifecycle(): void
    {
        AuditTrailService::record($this->itRequest, 'pra_request_submitted', 'status', 'draft', 'submitted', 'Submitted');

        $this->actingAs($this->cro)
            ->get(route('pra.analytics.audit-export', $this->itRequest))
            ->assertOk()
            ->assertJsonFragment(['action_type' => 'pra_request_submitted']);
    }

    #[Test]
    public function test_erm_13_58_sla_breach_bottleneck_report_by_stage(): void
    {
        PraStageEvent::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->itRequest->id,
            'stage' => 'pending_approval',
            'entered_at' => now()->subHours(5),
            'left_at' => now(),
            'elapsed_seconds' => 18000,
        ]);

        $data = app(PraAnalyticsService::class)->dashboard($this->cro);
        $this->assertSame(1, $data['metrics']['sla_breaches']);
        $this->assertSame('pending_approval', $data['bottlenecks'][0]['stage']);
        $this->assertSame(18000, $data['bottlenecks'][0]['avg_elapsed_seconds']);
    }

    #[Test]
    public function test_erm_13_59_pipeline_board_pack_renders_pdf(): void
    {
        $res = $this->actingAs($this->cro)
            ->get(route('pra.analytics.board-pack'))
            ->assertOk();

        $this->assertStringContainsString('application/pdf', (string) $res->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $res->getContent());
    }

    #[Test]
    public function test_erm_13_60_department_head_scoped_to_own_department_analytics(): void
    {
        $this->actingAs($this->deptHeadIt)
            ->get(route('pra.analytics.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('dashboard.scope', 'department')
                ->where('dashboard.metrics.submitted_count', 1)
            );
    }

    #[Test]
    public function test_post_launch_review_closes_published_pra(): void
    {
        $this->actingAs($this->cro)
            ->post(route('pra.post-launch-review.store', $this->itRequest), [
                'outcome' => 'conditions_met',
                'notes' => 'All controls verified in production.',
            ])
            ->assertRedirect();

        $fresh = $this->itRequest->fresh();
        $this->assertSame('closed', $fresh->status);
        $this->assertSame('conditions_met', $fresh->post_launch_review_outcome);
    }
}
