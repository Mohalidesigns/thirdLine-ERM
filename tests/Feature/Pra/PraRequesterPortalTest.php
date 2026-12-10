<?php

namespace Tests\Feature\Pra;

use App\Models\Organization;
use App\Models\Pra\PraAiRun;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraComment;
use App\Models\Pra\PraConsideration;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRequestAnalyst;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;
use ThirdLine\Reporting\DocumentRenderer;

class PraRequesterPortalTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    private Organization $org;

    private User $requesterA;

    private User $requesterB;

    private User $analyst;

    private User $approver;

    private PraRequest $praRequest;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pra' => true]);
        $this->bootDomainFixtures('NIBSS Portal Test');
        $this->org = $this->organization;

        foreach (['pra.request.view', 'pra.request.create', 'pra.approval.act'] as $perm) {
            Permission::findOrCreate($perm);
        }
        foreach (['risk-owner', 'risk-analyst', 'risk-manager'] as $r) {
            Role::findOrCreate($r);
        }

        $this->requesterA = $this->makeUser('risk-owner', ['pra.request.view', 'pra.request.create']);
        $this->requesterB = $this->makeUser('risk-owner', ['pra.request.view', 'pra.request.create']);
        $this->analyst = $this->makeUser('risk-analyst', ['pra.request.view']);
        $this->approver = $this->makeUser('risk-manager', ['pra.request.view', 'pra.approval.act']);

        $this->praRequest = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0300',
            'title' => 'Open Banking Gateway',
            'request_type' => 'new_product',
            'requester_id' => $this->requesterA->id,
            'status' => 'approved',
            'urgency' => 'high',
            'overall_rating' => 'Medium',
            'recommendation' => 'proceed_with_conditions',
            'created_at' => now()->subMonths(7),
        ]);

        PraRequestAnalyst::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'analyst_id' => $this->analyst->id,
            'role' => 'primary',
            'assigned_at' => now(),
        ]);

        $final = PraAssessment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'version_number' => 1,
            'version_type' => 'final',
            'created_by' => $this->analyst->id,
            'overall_rating' => 'Medium',
            'recommendation' => 'proceed_with_conditions',
            'recommendation_rationale' => 'Approved subject to mTLS.',
            'is_locked' => true,
            'finalised_at' => now(),
        ]);

        PraFinding::create([
            'organization_id' => $this->org->id,
            'pra_assessment_id' => $final->id,
            'title' => 'API Gateway Auth',
            'description' => 'Mutual TLS required.',
            'computed_score' => 9,
            'computed_rating' => 'Medium',
            'ai_generated' => false,
        ]);

        TenantContext::set($this->org->id);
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
    public function test_erm_13_45_publish_notifies_requester_with_deep_link(): void
    {
        app(\App\Services\Workflow\WorkflowPublisher::class)->provision($this->org->id);
        $this->praRequest->update(['status' => 'finalised']);
        $instance = app(\App\Services\Pra\PraApprovalService::class)->submitForApproval($this->praRequest->fresh(), $this->analyst);
        $task = $instance->tasks()->open()->firstOrFail();
        app(\App\Services\Pra\PraApprovalService::class)->decide($this->praRequest->fresh(), $task, $this->approver, 'approve', ['attested' => true]);

        $this->actingAs($this->approver)
            ->post(route('pra.approval.publish', $this->praRequest))
            ->assertRedirect();

        $this->assertSame('published', $this->praRequest->fresh()->status);
        $this->assertDatabaseHas('notifications_log', [
            'user_id' => $this->requesterA->id,
            'type' => 'pra_report_published',
        ]);
    }

    #[Test]
    public function test_erm_13_46_requester_payload_excludes_internal_notes(): void
    {
        PraConsideration::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'analyst_id' => $this->analyst->id,
            'consideration_type' => 'regulatory',
            'title' => 'INTERNAL SECRET NOTE',
            'notes' => 'Must not leak to requester.',
            'visible_to_requester' => false,
        ]);

        PraComment::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'author_id' => $this->analyst->id,
            'thread_type' => 'internal',
            'body' => 'INTERNAL ANALYST CHATTER',
            'visible_to_requester' => false,
        ]);

        PraAiRun::create([
            'organization_id' => $this->org->id,
            'pra_request_id' => $this->praRequest->id,
            'prompt_key' => 'draft_assessment',
            'prompt_version' => 'pra.draft.v1',
            'model' => 'granite4:micro',
            'duration_ms' => 1200,
            'input_digest' => str_repeat('a', 64),
            'outcome' => 'succeeded',
        ]);

        $this->actingAs($this->requesterA)
            ->get(route('pra.requests.show', $this->praRequest))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('finalAssessment')
                ->where('visibleConsiderations', [])
                ->where('visibleComments', [])
                ->missing('praRequest.ai_runs')
            );
    }

    #[Test]
    public function test_erm_13_47_report_downloads_in_pdf_and_docx(): void
    {
        $this->praRequest->update(['status' => 'published', 'published_at' => now()]);

        $pdfRes = $this->actingAs($this->requesterA)
            ->get(route('pra.requests.report.download', [$this->praRequest, 'pdf']))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdfRes->getContent());

        $docxRes = $this->actingAs($this->requesterA)
            ->get(route('pra.requests.report.download', [$this->praRequest, 'docx']))
            ->assertOk();
        $this->assertStringContainsString('wordprocessingml.document', (string) $docxRes->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $docxRes->getContent());

        // Also verify DocumentRenderer directly supports FORMAT_DOCX
        $rendered = app(DocumentRenderer::class)->render('reports.pdf.pra-assessment', [
            'praRequest' => $this->praRequest,
            'assessment' => $this->praRequest->assessments()->first(),
        ], DocumentRenderer::FORMAT_DOCX);
        $this->assertSame('docx', $rendered['extension']);
    }

    #[Test]
    public function test_erm_13_48_requester_sees_accurate_workflow_status(): void
    {
        $this->actingAs($this->requesterA)
            ->get(route('pra.requests.show', $this->praRequest))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('praRequest.status', 'approved'));
    }

    #[Test]
    public function test_erm_13_49_cross_requester_isolation_on_list_detail_download(): void
    {
        $this->actingAs($this->requesterB)
            ->get(route('pra.requests.index'))
            ->assertOk()
            ->assertDontSee('Open Banking Gateway');

        $this->actingAs($this->requesterB)
            ->get(route('pra.requests.show', $this->praRequest))
            ->assertForbidden();

        $this->actingAs($this->requesterB)
            ->get(route('pra.requests.report.download', [$this->praRequest, 'pdf']))
            ->assertForbidden();
    }

    #[Test]
    public function test_erm_13_50_requester_post_publish_comment_routes_to_analyst(): void
    {
        $this->actingAs($this->requesterA)
            ->post(route('pra.requests.comments.store', $this->praRequest), [
                'message' => 'Can we use TLS 1.3 instead of 1.2?',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('pra_comments', [
            'pra_request_id' => $this->praRequest->id,
            'thread_type' => 'post_publish',
            'body' => 'Can we use TLS 1.3 instead of 1.2?',
        ]);
        $this->assertDatabaseHas('notifications_log', [
            'user_id' => $this->analyst->id,
            'type' => 'pra_post_publish_query',
        ]);
    }

    #[Test]
    public function test_erm_13_51_requester_searches_historical_requests(): void
    {
        $this->actingAs($this->requesterA)
            ->get(route('pra.requests.index', ['search' => 'Open Banking']))
            ->assertOk()
            ->assertSee('PRA-2026-0300');
    }

    #[Test]
    public function test_erm_13_52_resubmission_links_to_original_request_history(): void
    {
        $this->actingAs($this->requesterA)
            ->post(route('pra.requests.resubmit', $this->praRequest))
            ->assertRedirect();

        $this->assertDatabaseHas('pra_requests', [
            'parent_request_id' => $this->praRequest->id,
            'requester_id' => $this->requesterA->id,
            'status' => 'draft',
        ]);
    }
}
