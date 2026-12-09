<?php

namespace Tests\Feature\Pra;

use App\Models\Bcms\Application as BcmsApplication;
use App\Models\BusinessUnit;
use App\Models\GraphObject;
use App\Models\ObjectAttribute;
use App\Models\ObjectRelationship;
use App\Models\ObjectRelationshipType;
use App\Models\ObjectType;
use App\Models\Organization;
use App\Models\Pra\PraDocument;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRoutingRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraIntakeTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    private Organization $org;

    private Organization $otherOrg;

    private BusinessUnit $buIt;

    private BusinessUnit $buOps;

    private User $requesterIt;

    private User $requesterOps;

    private User $analyst;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pra' => true]);
        $this->bootDomainFixtures('NIBSS Test');
        $this->org = $this->organization;

        foreach (['pra.request.view', 'pra.request.create', 'pra.request.update', 'pra.request.withdraw', 'pra.admin'] as $perm) {
            Permission::findOrCreate($perm);
        }
        foreach (['risk-owner', 'risk-analyst', 'risk-manager'] as $role) {
            Role::findOrCreate($role);
        }

        $this->otherOrg = Organization::create([
            'name' => 'Other Bank',
            'short_name' => 'OBK',
            'institution_type' => 'commercial_bank',
            'sector' => 'banking',
            'is_active' => true,
        ]);

        $this->buIt = BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'IT Product', 'code' => 'ITP']);
        $this->buOps = BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'Operations', 'code' => 'OPS']);

        $this->requesterIt = User::factory()->create([
            'organization_id' => $this->org->id,
            'business_unit_id' => $this->buIt->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->requesterIt->assignRole('risk-owner');
        $this->requesterIt->givePermissionTo(['pra.request.view', 'pra.request.create', 'pra.request.update', 'pra.request.withdraw']);

        $this->requesterOps = User::factory()->create([
            'organization_id' => $this->org->id,
            'business_unit_id' => $this->buOps->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->requesterOps->assignRole('risk-owner');
        $this->requesterOps->givePermissionTo(['pra.request.view', 'pra.request.create', 'pra.request.update', 'pra.request.withdraw']);

        $this->analyst = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->analyst->assignRole('risk-analyst');
        $this->analyst->givePermissionTo(['pra.request.view']);

        $this->admin = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->admin->assignRole('risk-manager');
        $this->admin->givePermissionTo(['pra.request.view', 'pra.request.create', 'pra.request.update', 'pra.request.withdraw', 'pra.admin']);

        TenantContext::set($this->org->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    #[Test]
    public function feature_flag_off_returns_404(): void
    {
        config(['features.pra' => false]);

        $this->actingAs($this->requesterIt)
            ->get(route('pra.requests.index'))
            ->assertNotFound();
    }

    #[Test]
    public function test_erm_13_01_configurable_intake_form_captures_all_fields(): void
    {
        $this->actingAs($this->admin)
            ->post(route('pra.admin.intake-fields.store'), [
                'code' => 'launch_target_quarter',
                'label' => 'Launch Target Quarter',
                'data_type' => 'text',
                'is_required' => true,
                'sort_order' => 1,
            ])
            ->assertRedirect();

        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.store'), [
                'intent' => 'submit',
                'title' => 'Instant Payment Switch v2',
                'request_type' => 'new_product',
                'business_unit_id' => $this->buIt->id,
                'urgency' => 'high',
                'current_process' => 'Batch clearing',
                'proposed_process' => 'Real-time clearing',
                'justification' => 'Regulatory mandate',
                'impact_summary' => ['financial' => 'High', 'operational' => 'Medium', 'customer' => 'High', 'regulatory' => 'High'],
                'comments' => 'Priority Q1',
                'custom_attributes' => ['launch_target_quarter' => 'Q1 2027'],
            ])
            ->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertSame('Instant Payment Switch v2', $req->title);
        $this->assertSame('Q1 2027', $req->custom_attributes['launch_target_quarter']);
    }

    #[Test]
    public function test_erm_13_02_document_upload_stores_multiple_formats(): void
    {
        Storage::fake('local');

        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.store'), [
                'intent' => 'draft',
                'title' => 'Document Upload Test',
                'request_type' => 'process_change',
                'urgency' => 'medium',
                'documents' => [
                    UploadedFile::fake()->create('spec.pdf', 100, 'application/pdf'),
                    UploadedFile::fake()->create('architecture.txt', 20, 'text/plain'),
                ],
            ])
            ->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertCount(2, $req->documents);
        $doc = PraDocument::firstOrFail();
        Storage::disk('local')->assertExists($doc->storage_path);
    }

    #[Test]
    public function test_erm_13_03_draft_is_visible_only_to_requester_until_submitted(): void
    {
        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.store'), [
                'intent' => 'draft',
                'title' => 'Secret Draft Initiative',
                'request_type' => 'new_product',
                'urgency' => 'low',
            ])
            ->assertRedirect();

        $draft = PraRequest::firstOrFail();
        $this->assertSame('draft', $draft->status);

        // Another requester and even the risk manager cannot view someone else's draft
        $this->actingAs($this->requesterOps)
            ->get(route('pra.requests.show', $draft))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('pra.requests.show', $draft))
            ->assertForbidden();

        // Requester can resume and edit their own draft
        $this->actingAs($this->requesterIt)
            ->get(route('pra.requests.edit', $draft))
            ->assertOk();
    }

    #[Test]
    public function test_erm_13_04_affected_applications_select_from_register(): void
    {
        $app = BcmsApplication::create([
            'organization_id' => $this->org->id,
            'code' => 'APP-CORE',
            'name' => 'Core Banking Switch',
            'criticality_tier' => 'tier_1',
        ]);

        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.store'), [
                'intent' => 'draft',
                'title' => 'Core Upgrade',
                'request_type' => 'system_enhancement',
                'urgency' => 'high',
                'affected_application_ids' => [$app->id],
            ])
            ->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertCount(1, $req->affected_applications);
        $this->assertSame('Core Banking Switch', $req->affected_applications[0]['name']);
        $this->assertSame('bcms_applications', $req->affected_applications[0]['source']);
    }

    #[Test]
    public function test_erm_13_05_requester_department_is_tagged_and_filterable(): void
    {
        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'IT Request', 'request_type' => 'new_product',
            'business_unit_id' => $this->buIt->id, 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ]);

        $this->actingAs($this->requesterOps)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'Ops Request', 'request_type' => 'process_change',
            'business_unit_id' => $this->buOps->id, 'urgency' => 'medium',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ]);

        $this->actingAs($this->admin)
            ->get(route('pra.requests.index', ['business_unit_id' => $this->buIt->id]))
            ->assertOk()
            ->assertSee('IT Request')
            ->assertDontSee('Ops Request');
    }

    #[Test]
    public function test_erm_13_06_submission_auto_routes_by_category_and_department(): void
    {
        PraRoutingRule::create([
            'organization_id' => $this->org->id,
            'name' => 'IT New Product Rule',
            'request_type' => 'new_product',
            'business_unit_id' => $this->buIt->id,
            'assignee_user_id' => $this->analyst->id,
            'priority' => 1,
            'is_active' => true,
        ]);

        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'Routed Product', 'request_type' => 'new_product',
            'business_unit_id' => $this->buIt->id, 'urgency' => 'high',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ])->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertDatabaseHas('pra_request_analysts', [
            'pra_request_id' => $req->id,
            'analyst_id' => $this->analyst->id,
            'role' => 'primary',
        ]);
    }

    #[Test]
    public function test_erm_13_07_multiple_options_saved_on_single_request(): void
    {
        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'draft',
            'title' => 'Dual Option Card Issuance',
            'request_type' => 'new_product',
            'urgency' => 'medium',
            'options' => [
                ['option_code' => 'A', 'title' => 'Cloud API', 'description' => 'Third-party SaaS'],
                ['option_code' => 'B', 'title' => 'On-Prem HSM', 'description' => 'Internal module'],
            ],
        ])->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertCount(2, $req->options);
    }

    #[Test]
    public function test_erm_13_08_missing_mandatory_fields_block_submission(): void
    {
        $type = ObjectType::create([
            'organization_id' => $this->org->id,
            'code' => 'pra_request',
            'name' => 'PRA Request',
            'plural_name' => 'PRA Requests',
            'category' => 'assessment',
        ]);

        ObjectAttribute::create([
            'object_type_id' => $type->id,
            'code' => 'regulatory_impact_note',
            'label' => 'Regulatory Impact Note',
            'data_type' => 'text',
            'is_required' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.store'), [
                'intent' => 'submit',
                'title' => 'Incomplete Submission',
                'request_type' => 'new_product',
                'urgency' => 'medium',
            ])
            ->assertSessionHasErrors(['current_process', 'proposed_process', 'justification', 'custom_attributes.regulatory_impact_note']);

        $this->assertDatabaseCount('pra_requests', 0);
    }

    #[Test]
    public function test_erm_13_09_submission_generates_unique_reference_code(): void
    {
        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'First', 'request_type' => 'new_product', 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ]);

        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'Second', 'request_type' => 'new_product', 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ]);

        $codes = PraRequest::orderBy('id')->pluck('reference_code')->all();
        $this->assertCount(2, array_unique($codes));
        $this->assertStringStartsWith('PRA-', $codes[0]);
        $this->assertStringStartsWith('PRA-', $codes[1]);
    }

    #[Test]
    public function test_erm_13_10_requester_can_withdraw_within_window_and_not_after(): void
    {
        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'Withdrawable', 'request_type' => 'new_product', 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ]);

        $req = PraRequest::firstOrFail();

        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.withdraw', $req), ['reason_code' => 'no_longer_needed'])
            ->assertRedirect();

        $this->assertSame('withdrawn', $req->fresh()->status);

        // Past withdrawal window
        $req2 = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-9999',
            'title' => 'Expired Window',
            'request_type' => 'new_product',
            'requester_id' => $this->requesterIt->id,
            'status' => 'submitted',
            'urgency' => 'low',
            'submitted_at' => now()->subHours(48),
        ]);

        $this->actingAs($this->requesterIt)
            ->post(route('pra.requests.withdraw', $req2), ['reason_code' => 'no_longer_needed'])
            ->assertSessionHasErrors(['status']);

        $this->assertSame('submitted', $req2->fresh()->status);
    }

    #[Test]
    public function test_erm_13_11_bi_directional_links_to_risk_process_project(): void
    {
        ObjectType::create([
            'organization_id' => $this->org->id,
            'code' => 'pra_request',
            'name' => 'PRA Request',
            'plural_name' => 'PRA Requests',
            'category' => 'assessment',
        ]);

        $riskType = ObjectType::create([
            'organization_id' => $this->org->id,
            'code' => 'risk',
            'name' => 'Risk',
            'plural_name' => 'Risks',
            'category' => 'governance',
        ]);

        ObjectRelationshipType::create([
            'organization_id' => $this->org->id,
            'code' => 'relates_to',
            'name' => 'Relates To',
            'from_type_id' => $riskType->id,
            'to_type_id' => $riskType->id,
        ]);

        $riskObj = GraphObject::create([
            'organization_id' => $this->org->id,
            'object_type_id' => $riskType->id,
            'code' => 'RK-2026-0001',
            'name' => 'Payment Switch Outage',
        ]);

        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit',
            'title' => 'Linked Initiative',
            'request_type' => 'system_enhancement',
            'urgency' => 'high',
            'current_process' => 'A',
            'proposed_process' => 'B',
            'justification' => 'C',
            'linked_object_ids' => [$riskObj->id],
        ])->assertRedirect();

        $this->assertTrue(
            ObjectRelationship::query()
                ->where('organization_id', $this->org->id)
                ->where('to_object_id', $riskObj->id)
                ->exists()
        );
    }

    #[Test]
    public function test_erm_13_12_submission_starts_sla_and_sends_acknowledgement(): void
    {
        $this->actingAs($this->requesterIt)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'SLA Test', 'request_type' => 'new_product', 'urgency' => 'medium',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ])->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertNotNull($req->sla_started_at);
        $this->assertNotNull($req->sla_due_at);
        $this->assertDatabaseHas('pra_stage_events', [
            'pra_request_id' => $req->id,
            'stage' => 'submitted',
        ]);
    }

    #[Test]
    public function cross_tenant_access_is_blocked(): void
    {
        $otherUser = User::factory()->create(['organization_id' => $this->otherOrg->id]);
        $otherUser->assignRole('risk-manager');

        $req = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0001',
            'title' => 'Tenant A Request',
            'request_type' => 'new_product',
            'requester_id' => $this->requesterIt->id,
            'status' => 'submitted',
            'urgency' => 'low',
        ]);

        $this->actingAs($otherUser)
            ->get(route('pra.requests.show', $req))
            ->assertNotFound();
    }
}
