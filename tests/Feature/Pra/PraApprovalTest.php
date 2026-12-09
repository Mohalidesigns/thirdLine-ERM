<?php

namespace Tests\Feature\Pra;

use App\Models\Organization;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraStageEvent;
use App\Models\User;
use App\Services\Pra\PraApprovalService;
use App\Services\Pra\PraAssessmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraApprovalTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    private Organization $org;

    private User $requester;

    private User $analyst;

    private User $manager;

    private User $headOfErm;

    private User $cro;

    private PraRequest $praRequest;

    private PraAssessment $draft;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pra' => true]);
        $this->bootDomainFixtures('NIBSS Approval Test');
        $this->org = $this->organization;

        foreach ([
            'pra.request.view', 'pra.review.manage', 'pra.assessment.finalise',
            'pra.approval.act', 'pra.condition.manage',
        ] as $perm) {
            Permission::findOrCreate($perm);
        }
        foreach (['risk-owner', 'risk-analyst', 'risk-manager', 'head-of-erm', 'chief-risk-officer', 'board-member'] as $r) {
            Role::findOrCreate($r);
        }

        $this->requester = $this->makeUser('risk-owner', ['pra.request.view']);
        $this->analyst = $this->makeUser('risk-analyst', ['pra.request.view', 'pra.review.manage', 'pra.assessment.finalise']);
        $this->manager = $this->makeUser('risk-manager', ['pra.request.view', 'pra.approval.act', 'pra.condition.manage']);
        $this->headOfErm = $this->makeUser('head-of-erm', ['pra.request.view', 'pra.approval.act', 'pra.condition.manage']);
        $this->cro = $this->makeUser('chief-risk-officer', ['pra.request.view', 'pra.approval.act', 'pra.condition.manage']);
        $this->cro->assignRole('board-member');

        $this->praRequest = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0200',
            'title' => 'Core Payment Switch Upgrade',
            'request_type' => 'system_enhancement',
            'requester_id' => $this->requester->id,
            'status' => 'analyst_drafting',
            'urgency' => 'high',
            'overall_rating' => 'Low',
            'recommendation' => 'proceed',
        ]);

        PraStageEvent::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'stage' => 'submitted',
            'entered_at' => now()->subHours(4),
            'left_at' => now()->subHours(2),
            'elapsed_seconds' => 7200,
        ]);

        $this->draft = PraAssessment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'version_number' => 1,
            'version_type' => 'analyst_edit',
            'created_by' => $this->analyst->id,
            'overall_rating' => 'Low',
            'recommendation' => 'proceed',
            'recommendation_rationale' => 'Low operational risk.',
        ]);

        TenantContext::set($this->org->id);
        app(\App\Services\Workflow\WorkflowPublisher::class)->provision($this->org->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    private function makeUser(string $role, array $perms): User
    {
        $u = User::factory()->create([
            'organization_id' => $this->org->id,
            'password' => Hash::make('secret-pass'),
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $u->assignRole($role);
        $u->givePermissionTo($perms);

        return $u;
    }

    #[Test]
    public function test_erm_13_37_analyst_finalisation_is_distinct_auditable_action(): void
    {
        $final = app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $this->assertSame('final', $final->version_type);
        $this->assertTrue($final->is_locked);
        $this->assertSame('finalised', $this->praRequest->fresh()->status);
    }

    #[Test]
    public function test_erm_13_38_workflow_routes_low_vs_high_rating(): void
    {
        app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $lowInstance = app(PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);
        $lowTask = $lowInstance->tasks()->open()->first();
        $this->assertSame('risk_manager_approval', $lowTask->node_code);

        // Low completes after 1 level; High continues to head_of_erm_approval.
        app(PraApprovalService::class)->decide($this->praRequest->fresh(), $lowTask, $this->manager, 'approve', ['attested' => true]);
        $this->assertSame('approved', $this->praRequest->fresh()->status);

        $highReq = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0201',
            'title' => 'High Risk Crypto Bridge',
            'request_type' => 'new_product',
            'requester_id' => $this->requester->id,
            'status' => 'finalised',
            'urgency' => 'critical',
            'overall_rating' => 'High',
        ]);
        PraAssessment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $highReq->id,
            'version_number' => 1,
            'version_type' => 'final',
            'created_by' => $this->analyst->id,
            'overall_rating' => 'High',
            'recommendation' => 'proceed',
            'is_locked' => true,
            'finalised_at' => now(),
        ]);
        $highInstance = app(PraApprovalService::class)->submitForApproval($highReq, $this->analyst);
        $l1 = $highInstance->tasks()->open()->first();
        $this->assertSame('risk_manager_approval', $l1->node_code);
        app(PraApprovalService::class)->decide($highReq->fresh(), $l1, $this->manager, 'approve', ['attested' => true]);
        $this->assertSame('head_of_erm_approval', $highInstance->fresh()->tasks()->open()->first()->node_code);
    }

    #[Test]
    public function test_erm_13_39_multi_level_approval_carries_comments_forward(): void
    {
        $this->draft->update(['overall_rating' => 'High']);
        app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $instance = app(PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);

        $level1Task = $instance->tasks()->open()->first();
        app(PraApprovalService::class)->decide($this->praRequest->fresh(), $level1Task, $this->manager, 'approve', [
            'comments' => 'Risk Manager condition: weekly reconciliation.',
            'attested' => true,
        ]);

        $level2Task = $instance->fresh()->tasks()->open()->first();
        $this->assertSame('head_of_erm_approval', $level2Task->node_code);
        $this->assertDatabaseHas('pra_comments', [
            'pra_request_id' => $this->praRequest->id,
            'body' => 'Risk Manager condition: weekly reconciliation.',
        ]);
    }

    #[Test]
    public function test_erm_13_40_rejection_returns_to_analyst_with_reason(): void
    {
        app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $instance = app(PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);
        $task = $instance->tasks()->open()->first();

        $this->actingAs($this->manager)
            ->post(route('pra.approval.decide', $this->praRequest), [
                'task_id' => $task->id,
                'decision' => 'reject',
                'reason_code' => 'insufficient_evidence',
                'reason' => 'Missing disaster recovery RPO evidence.',
            ])
            ->assertRedirect();

        $this->assertSame('analyst_drafting', $this->praRequest->fresh()->status);
        $this->assertDatabaseHas('pra_comments', [
            'pra_request_id' => $this->praRequest->id,
            'body' => 'Returned for rework: Missing disaster recovery RPO evidence.',
        ]);
    }

    #[Test]
    public function test_erm_13_41_requester_and_drafting_analyst_blocked_from_self_approval(): void
    {
        $this->draft->update(['overall_rating' => 'High']);
        app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $instance = app(PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);
        $task = $instance->tasks()->open()->first();

        // Even if the requester or drafting analyst holds the approver role and permission, SoD blocks them.
        $this->requester->assignRole('risk-manager');
        $this->requester->givePermissionTo('pra.approval.act');
        $this->analyst->assignRole('risk-manager');
        $this->analyst->givePermissionTo('pra.approval.act');
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $requester = $this->requester->fresh();
        $analyst = $this->analyst->fresh();

        // Requester blocked (gate returns false -> AuthorizationException)
        try {
            app(PraApprovalService::class)->decide($this->praRequest->fresh(), $task, $requester, 'approve', ['attested' => true]);
            $this->fail('Expected AuthorizationException for requester.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        // Drafting analyst blocked
        try {
            app(PraApprovalService::class)->decide($this->praRequest->fresh(), $task, $analyst, 'approve', ['attested' => true]);
            $this->fail('Expected AuthorizationException for drafting analyst.');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->addToAssertionCount(1);
        }
        $this->assertDatabaseCount('pra_signatures', 0);
    }

    #[Test]
    public function test_erm_13_42_checkbox_attestation_is_recorded_with_system_time_and_cannot_be_altered(): void
    {
        app(\App\Services\Workflow\WorkflowPublisher::class)->provision($this->org->id);
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(14, 5, 0));
        $stamp = now()->copy();

        app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $instance = app(PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);
        $task = $instance->tasks()->open()->first();

        // No checkbox, no attestation: refused with an error on the checkbox, nothing written.
        foreach ([[], ['attested' => false], ['password' => 'secret-pass']] as $payload) {
            try {
                app(PraApprovalService::class)->decide($this->praRequest->fresh(), $task, $this->manager, 'approve', $payload);
                $this->fail('Expected ValidationException when the attestation is not ticked.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('attested', $e->errors());
            }
        }
        $this->assertDatabaseCount('pra_signatures', 0);

        // Ticked: one row, stamped by the server clock.
        app(PraApprovalService::class)->decide($this->praRequest->fresh(), $task, $this->manager, 'approve', ['attested' => true, 'signed_at' => '1999-01-01 00:00:00']);
        $this->assertDatabaseHas('pra_signatures', [
            'pra_request_id' => $this->praRequest->id,
            'signer_id' => $this->manager->id,
            'workflow_task_id' => $task->id,
            'decision' => 'approve',
        ]);
        $sig = $this->praRequest->signatures()->first();
        $this->assertTrue($sig->signed_at->equalTo($stamp), 'signed_at must be the system clock, not the payload.');

        // Immutable.
        foreach ([fn () => $sig->update(['signer_name_snapshot' => 'Forged']), fn () => $sig->delete()] as $op) {
            try {
                $op();
                $this->fail('An attestation was altered.');
            } catch (\App\Models\AuditTrailIsAppendOnly) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame($this->manager->name, $sig->fresh()->signer_name_snapshot);
    }

    #[Test]
    public function test_erm_13_43_stage_events_report_elapsed_time_per_stage(): void
    {
        $report = app(PraApprovalService::class)->stageReport($this->praRequest);
        $this->assertNotEmpty($report);
        $this->assertSame('submitted', $report[0]['stage']);
        $this->assertSame(7200, $report[0]['elapsed_seconds']);
    }

    #[Test]
    public function test_erm_13_44_conditional_approval_creates_tracked_conditions(): void
    {
        app(PraAssessmentService::class)->finalise($this->draft, $this->analyst);
        $instance = app(PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);
        $task = $instance->tasks()->open()->first();

        app(PraApprovalService::class)->decide($this->praRequest->fresh(), $task, $this->manager, 'approve_with_conditions', [
            'attested' => true,
            'conditions' => [
                ['title' => 'Complete Pen Test', 'owner_id' => $this->analyst->id, 'due_date' => now()->addDays(14)->toDateString()],
                ['title' => 'Update DR Runbook', 'owner_id' => $this->analyst->id, 'due_date' => now()->addDays(30)->toDateString()],
            ],
        ]);

        $this->assertSame('approved_with_conditions', $this->praRequest->fresh()->status);
        $this->assertCount(2, $this->praRequest->conditions()->get());
    }
}
