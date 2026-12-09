<?php

namespace Tests\Feature\Pra;

use App\Models\BusinessUnit;
use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectRelationshipType;
use App\Models\ObjectType;
use App\Models\Organization;
use App\Models\Pra\PraRequest;
use App\Models\RiskCategory;
use App\Models\ScoringProfile;
use App\Models\User;
use App\Support\Scoring\ScoringProfileTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\CreatesDomainFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class PraReviewTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    private Organization $org;

    private BusinessUnit $bu;

    private User $requester;

    private User $primaryAnalyst;

    private User $specialistAnalyst;

    private PraRequest $praRequest;

    protected function setUp(): void
    {
        parent::setUp();

        config(['features.pra' => true]);
        $this->bootDomainFixtures('NIBSS Test');
        $this->org = $this->organization;

        foreach ([
            'pra.request.view', 'pra.request.create', 'pra.request.update',
            'pra.queue.view', 'pra.review.manage', 'pra.workload.view',
        ] as $perm) {
            Permission::findOrCreate($perm);
        }
        Role::findOrCreate('risk-owner');
        Role::findOrCreate('risk-analyst');

        $this->bu = BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'IT Product', 'code' => 'ITP']);

        $this->requester = User::factory()->create([
            'organization_id' => $this->org->id,
            'business_unit_id' => $this->bu->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->requester->assignRole('risk-owner');
        $this->requester->givePermissionTo(['pra.request.view', 'pra.request.create', 'pra.request.update']);

        $this->primaryAnalyst = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->primaryAnalyst->assignRole('risk-analyst');
        $this->primaryAnalyst->givePermissionTo(['pra.request.view', 'pra.queue.view', 'pra.review.manage', 'pra.workload.view']);

        $this->specialistAnalyst = User::factory()->create([
            'organization_id' => $this->org->id,
            'is_active' => true,
            'email_verified_at' => now(),
            'must_change_password' => false,
            'password_changed_at' => now(),
        ]);
        $this->specialistAnalyst->assignRole('risk-analyst');
        $this->specialistAnalyst->givePermissionTo(['pra.request.view', 'pra.queue.view', 'pra.review.manage', 'pra.workload.view']);

        $this->praRequest = PraRequest::create([
            'organization_id' => $this->org->id,
            'reference_code' => 'PRA-2026-0001',
            'title' => 'Instant Clearing Upgrade',
            'request_type' => 'system_enhancement',
            'business_unit_id' => $this->bu->id,
            'requester_id' => $this->requester->id,
            'status' => 'submitted',
            'urgency' => 'high',
            'submitted_at' => now(),
            'sla_started_at' => now(),
            'sla_due_at' => now()->addHours(120),
        ]);

        TenantContext::set($this->org->id);
    }

    protected function tearDown(): void
    {
        TenantContext::clear();
        parent::tearDown();
    }

    #[Test]
    public function test_erm_13_13_analyst_queue_filters_and_assignment(): void
    {
        $this->actingAs($this->primaryAnalyst)
            ->get(route('pra.queue.index', ['urgency' => 'high']))
            ->assertOk()
            ->assertSee('PRA-2026-0001');

        $this->actingAs($this->primaryAnalyst)
            ->post(route('pra.queue.claim', $this->praRequest))
            ->assertRedirect();

        $this->assertSame('in_review', $this->praRequest->fresh()->status);
        $this->assertDatabaseHas('pra_request_analysts', [
            'pra_request_id' => $this->praRequest->id,
            'analyst_id' => $this->primaryAnalyst->id,
            'role' => 'primary',
        ]);
    }

    #[Test]
    public function test_erm_13_14_analyst_considerations_attributed_separately(): void
    {
        $this->actingAs($this->primaryAnalyst)
            ->post(route('pra.review.considerations.store', $this->praRequest), [
                'consideration_type' => 'regulatory',
                'title' => 'CBN Open Banking Compliance',
                'notes' => 'Requires API gateway mutual TLS.',
                'visible_to_requester' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('pra_considerations', [
            'pra_request_id' => $this->praRequest->id,
            'analyst_id' => $this->primaryAnalyst->id,
            'title' => 'CBN Open Banking Compliance',
            'visible_to_requester' => false,
        ]);
    }

    #[Test]
    public function test_erm_13_15_analyst_documents_tagged_separately_from_requester(): void
    {
        Storage::fake('local');

        $this->actingAs($this->primaryAnalyst)
            ->post(route('pra.review.documents.store', $this->praRequest), [
                'document' => UploadedFile::fake()->create('cbn-circular.pdf', 50, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('pra_documents', [
            'pra_request_id' => $this->praRequest->id,
            'uploaded_by' => $this->primaryAnalyst->id,
            'source' => 'analyst',
            'original_filename' => 'cbn-circular.pdf',
        ]);
    }

    #[Test]
    public function test_erm_13_16_clarification_pauses_sla_and_notifies_requester(): void
    {
        $this->praRequest->update(['status' => 'in_review']);
        $originalDue = $this->praRequest->sla_due_at->copy();

        $this->actingAs($this->primaryAnalyst)
            ->post(route('pra.review.clarification.request', $this->praRequest), [
                'message' => 'Please attach the data flow diagram.',
                'reason_code' => 'missing_information',
            ])
            ->assertRedirect();

        $this->praRequest->refresh();
        $this->assertSame('pending_requester_input', $this->praRequest->status);
        $this->assertNotNull($this->praRequest->sla_paused_at);
        $this->assertDatabaseHas('notifications_log', [
            'user_id' => $this->requester->id,
            'type' => 'pra_clarification_requested',
        ]);

        // Travel 6 hours while waiting for requester, then reply -> SLA resumes & extends by 6h
        $this->travel(6)->hours();

        $this->actingAs($this->requester)
            ->post(route('pra.requests.clarification.reply', $this->praRequest), [
                'message' => 'Attached and clarified.',
            ])
            ->assertRedirect();

        $this->praRequest->refresh();
        $this->assertSame('in_review', $this->praRequest->status);
        $this->assertNull($this->praRequest->sla_paused_at);
        $this->assertGreaterThanOrEqual(21600, $this->praRequest->sla_paused_seconds);
        $this->assertTrue($this->praRequest->sla_due_at->greaterThan($originalDue));
    }

    #[Test]
    public function test_erm_13_17_analyst_selects_category_and_scoring_profile(): void
    {
        $cat = RiskCategory::create(['organization_id' => $this->org->id, 'code' => 'TECH', 'name' => 'Technology Risk']);
        $profile = ScoringProfile::create(ScoringProfileTemplates::default('NGN', [
            'organization_id' => $this->org->id,
            'code' => 'ENT_5X5',
            'name' => '5x5 Enterprise Matrix',
            'is_default' => true,
        ]));

        $this->actingAs($this->primaryAnalyst)
            ->post(route('pra.review.categorisation.update', $this->praRequest), [
                'risk_category_id' => $cat->id,
                'scoring_profile_id' => $profile->id,
            ])
            ->assertRedirect();

        $this->praRequest->refresh();
        $this->assertSame($cat->id, $this->praRequest->risk_category_id);
        $this->assertSame($profile->id, $this->praRequest->scoring_profile_id);
    }

    #[Test]
    public function test_erm_13_18_analyst_links_library_risks_and_controls(): void
    {
        $controlType = ObjectType::create([
            'organization_id' => $this->org->id,
            'code' => 'control',
            'name' => 'Control',
            'plural_name' => 'Controls',
            'category' => 'governance',
        ]);

        ObjectRelationshipType::create([
            'organization_id' => $this->org->id,
            'code' => 'relates_to',
            'name' => 'Relates To',
            'from_type_id' => $controlType->id,
            'to_type_id' => $controlType->id,
        ]);

        $ctrlObj = GraphObject::create([
            'organization_id' => $this->org->id,
            'object_type_id' => $controlType->id,
            'code' => 'CTL-001',
            'name' => 'Dual Control Approval',
        ]);

        $this->actingAs($this->primaryAnalyst)
            ->post(route('pra.review.library.link', $this->praRequest), [
                'object_ids' => [$ctrlObj->id],
            ])
            ->assertRedirect();

        $this->assertTrue(
            ObjectRelationship::query()
                ->where('organization_id', $this->org->id)
                ->where('to_object_id', $ctrlObj->id)
                ->exists()
        );
    }

    #[Test]
    public function test_erm_13_19_two_analysts_collaborate_without_overwrite(): void
    {
        $this->actingAs($this->primaryAnalyst)->post(route('pra.review.assign', $this->praRequest), [
            'analyst_id' => $this->primaryAnalyst->id,
            'role' => 'primary',
        ]);

        $this->actingAs($this->primaryAnalyst)->post(route('pra.review.assign', $this->praRequest), [
            'analyst_id' => $this->specialistAnalyst->id,
            'role' => 'specialist',
        ]);

        $this->actingAs($this->primaryAnalyst)->post(route('pra.review.considerations.store', $this->praRequest), [
            'consideration_type' => 'operational',
            'title' => 'Primary Operational Note',
            'notes' => 'Ops readiness check.',
        ]);

        $this->actingAs($this->specialistAnalyst)->post(route('pra.review.considerations.store', $this->praRequest), [
            'consideration_type' => 'technical',
            'title' => 'Cyber Specialist Note',
            'notes' => 'Penetration test required.',
        ]);

        $this->assertCount(2, $this->praRequest->analysts()->get());
        $this->assertCount(2, $this->praRequest->considerations()->get());
    }

    #[Test]
    public function test_erm_13_20_workload_dashboard_and_overdue_sla_flagging(): void
    {
        $this->travel(121)->hours();

        // First sweep flags it
        $this->artisan('pra:sweep-slas')->assertSuccessful();
        $firstBreach = $this->praRequest->fresh()->sla_breached_at;
        $this->assertNotNull($firstBreach);

        // Second sweep is idempotent (does not overwrite sla_breached_at)
        $this->travel(2)->hours();
        $this->artisan('pra:sweep-slas')->assertSuccessful();
        $this->assertSame($firstBreach->toIso8601String(), $this->praRequest->fresh()->sla_breached_at->toIso8601String());

        $this->actingAs($this->primaryAnalyst)
            ->get(route('pra.workload.index'))
            ->assertOk()
            ->assertSee('PRA-2026-0001');
    }
}
