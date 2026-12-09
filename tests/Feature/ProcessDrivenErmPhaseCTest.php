<?php

namespace Tests\Feature;

use App\Models\Control;
use App\Models\ProcessGroup;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaCycle;
use App\Models\Rcsa\RcsaMethodology;
use App\Models\Risk;
use App\Models\User;
use App\Services\Rcsa\RcsaAssessmentService;
use App\Services\Rcsa\RcsaHistoryService;
use App\Services\Rcsa\RcsaProcessInitiationService;
use App\Services\Rcsa\RcsaSubmissionService;
use App\Services\Rcsa\RcsaWorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Tests\Feature\Rcsa\CycleTestCase;

class ProcessDrivenErmPhaseCTest extends CycleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->grant([
            'process.view',
            'rcsa_universe.view',
            'rcsa_universe.create',
            'rcsa_assessment.view',
            'rcsa_assessment.complete',
            'rcsa_assessment.submit',
            'rcsa_assessment.approve',
            'rcsa_assessment.review',
            'rcsa_assessment.validate',
        ]);
    }

    public function test_workspace_exposes_inherited_process_profile_and_supports_risk_identification(): void
    {
        $group = ProcessGroup::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->retail->id,
            'code' => 'PG-C1',
            'name' => 'Retail Onboarding Operations',
            'status' => 'active',
        ]);

        $this->onboarding->update([
            'process_group_id' => $group->id,
            'owner_id' => $this->actor->id,
            'risk_owner_id' => $this->actor->id,
            'criticality' => 'high',
            'key_systems' => ['Core Banking', 'KYC Engine'],
        ]);

        $seedRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-C-SEED',
            'title' => 'Seed Onboarding Risk',
            'description' => 'Initial seed risk linked to the onboarding process for RCSA.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 4,
            'inherent_impact' => 4,
            'inherent_score' => 16,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        $assessment = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor);

        // 1. Workspace exposes inherited Process Profile (Item 15)
        $this->actingAs($this->actor)
            ->get(route('rcsa.assessments.show', $assessment))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('RcsaAssessments/Workspace')
                ->where('processProfile.code', $this->onboarding->code)
                ->where('processProfile.process_group', 'Retail Onboarding Operations')
                ->where('processProfile.owner', $this->actor->name)
                ->where('processProfile.key_systems.0', 'Core Banking')
            );

        // 2. Identify an existing Central Risk into the open RCSA (Item 16a)
        $existingControl = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTRL-C-EXIST',
            'name' => 'Sanctions Screening Check',
            'description' => 'Automated OFAC/UN sanctions list screening before account activation.',
            'control_type' => 'preventive',
            'control_nature' => 'automated',
            'frequency' => 'continuous',
            'status' => 'active',
            'owner_id' => $this->actor->id,
        ]);

        $existingRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-C-EXIST',
            'title' => 'Sanctions screening bypass',
            'description' => 'Customer onboarded without completing mandatory sanctions list check.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'inherent_likelihood' => 3,
            'inherent_impact' => 5,
            'inherent_score' => 15,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        DB::table('risk_control_mapping')->insert([
            'organization_id' => $this->organization->id,
            'risk_id' => $existingRisk->id,
            'control_id' => $existingControl->id,
            'mapping_rationale' => 'Blocks sanctioned entities.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $addExisting = $this->actingAs($this->actor)
            ->postJson(route('rcsa.assessments.lines.store', $assessment), [
                'mode' => 'existing',
                'risk_id' => $existingRisk->id,
            ]);

        $this->assertSame(201, $addExisting->status(), $addExisting->getContent());
        $addExisting->assertJsonPath('line.risk_id', $existingRisk->id);

        $this->assertDatabaseHas('risk_process_mappings', [
            'organization_id' => $this->organization->id,
            'risk_id' => $existingRisk->id,
            'business_process_id' => $this->onboarding->id,
        ]);

        // 3. Create a brand-new Risk directly inside the open RCSA (Item 16b)
        $this->actingAs($this->actor)
            ->postJson(route('rcsa.assessments.lines.store', $assessment), [
                'mode' => 'new',
                'title' => 'Unverified beneficial ownership disclosure',
                'description' => 'Ultimate beneficial owner details are not independently corroborated.',
                'category_id' => $this->category->id,
                'inherent_likelihood' => 4,
                'inherent_impact' => 5,
                'existing_control' => 'Manual UBO registry check by compliance.',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('risks', [
            'organization_id' => $this->organization->id,
            'title' => 'Unverified beneficial ownership disclosure',
            'process_id' => $this->onboarding->id,
        ]);

        // Total lines = 1 seed + 1 existing + 1 new = 3
        $this->assertSame(3, $assessment->lines()->count());
        $this->assertNotNull($seedRisk->id);
    }

    public function test_rcsa_workflow_enforces_segregation_of_duties_at_service_layer(): void
    {
        $centralRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-C-SOD',
            'title' => 'SoD Verification Risk',
            'description' => 'Risk used to test RCSA Maker-Checker segregation of duties.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'inherent_likelihood' => 3,
            'inherent_impact' => 3,
            'inherent_score' => 9,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        $assessment = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor);

        $line = $assessment->lines()->firstOrFail();

        app(RcsaAssessmentService::class)->apply(
            line: $line,
            input: [
                'inherent_likelihood' => 2,
                'inherent_impact' => 2,
                'control_effectiveness' => 'Fully Achieved',
                'design_effectiveness' => 'effective',
                'operating_effectiveness' => 'effective',
            ],
            actor: $this->actor,
            expectedVersion: $line->version,
        );

        app(RcsaSubmissionService::class)->submit($assessment->fresh(), $this->actor);
        $submitted = $assessment->fresh();

        $workflow = app(RcsaWorkflowService::class);

        // Submitter cannot claim their own assessment
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Segregation of duties');
        $workflow->claim($submitted, $this->actor);

        $this->assertNotNull($centralRisk->id);
    }

    public function test_process_initiated_rcsa_links_prior_cycle_lines_and_computes_risk_movements(): void
    {
        $centralRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-C-HIST',
            'title' => 'Historical Movement Risk',
            'description' => 'Risk tracked across two RCSA cycles to verify movement history.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'inherent_likelihood' => 5,
            'inherent_impact' => 5,
            'inherent_score' => 25,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        $reviewer = User::create([
            'organization_id' => $this->organization->id,
            'name' => 'Independent ORM Validator',
            'email' => 'orm-validator-c@example.com',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);

        $methodology = RcsaMethodology::active($this->organization->id);
        $this->assertNotNull($methodology);

        // Cycle 1: Open, score HIGH, submit, and validate
        $cycle1 = RcsaCycle::create([
            'organization_id' => $this->organization->id,
            'name' => 'Q1 2026 Onboarding RCSA',
            'period_start' => '2026-01-01',
            'period_end' => '2026-03-31',
            'due_date' => '2026-03-20',
            'methodology_id' => $methodology->id,
            'status' => RcsaCycle::OPEN,
            'opened_by' => $this->actor->id,
            'opened_at' => now()->subMonths(3),
        ]);

        $assessment1 = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor, $cycle1->id);

        $line1 = $assessment1->lines()->firstOrFail();

        app(RcsaAssessmentService::class)->apply(
            line: $line1,
            input: [
                'inherent_likelihood' => 5,
                'inherent_impact' => 4,
                'control_effectiveness' => 'Not Achieved',
            ],
            actor: $this->actor,
            expectedVersion: $line1->version,
        );

        // Add required action plan if above appetite before submitting
        $line1->actionPlans()->create([
            'organization_id' => $this->organization->id,
            'control_to_implement' => 'Implement automated verification control',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(30)->toDateString(),
            'status' => 'open',
        ]);

        app(RcsaSubmissionService::class)->submit($assessment1->fresh(), $this->actor);
        app(RcsaWorkflowService::class)->validate($assessment1->fresh(), $reviewer, 'Cycle 1 validated');

        // Cycle 2: Initiate new process RCSA — should auto-link prior_cycle_line_id!
        $cycle2 = RcsaCycle::create([
            'organization_id' => $this->organization->id,
            'name' => 'Q2 2026 Onboarding RCSA',
            'period_start' => '2026-04-01',
            'period_end' => '2026-06-30',
            'due_date' => '2026-06-20',
            'methodology_id' => $methodology->id,
            'status' => RcsaCycle::OPEN,
            'opened_by' => $this->actor->id,
            'opened_at' => now(),
        ]);

        $assessment2 = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor, $cycle2->id);

        $line2 = $assessment2->lines()->firstOrFail();

        $this->assertSame($line1->id, $line2->prior_cycle_line_id);

        // Score Cycle 2 lower (controls improved)
        app(RcsaAssessmentService::class)->apply(
            line: $line2,
            input: [
                'inherent_likelihood' => 2,
                'inherent_impact' => 2,
                'control_effectiveness' => 'Fully Achieved',
                'assessment_rationale' => 'Automated control reduced residual exposure materially.',
            ],
            actor: $this->actor,
            expectedVersion: $line2->version,
        );

        $history = app(RcsaHistoryService::class);
        $line2->refresh()->load('priorLine');

        $this->assertSame(RcsaHistoryService::MOVEMENT_IMPROVED, $history->classifyLineMovement($line2));

        $summary = $history->movementSummary($assessment2->fresh());
        $this->assertSame(1, $summary['improved']);
        $this->assertSame(0, $summary['worsened']);
        $this->assertLessThan(0, $summary['residual_delta']);

        $processHistory = $history->processHistory($this->onboarding);
        $this->assertCount(2, $processHistory);
        $this->assertSame('Q2 2026 Onboarding RCSA', $processHistory[0]['cycle_name']);
        $this->assertSame('Q1 2026 Onboarding RCSA', $processHistory[1]['cycle_name']);
        $this->assertNotNull($centralRisk->id);
    }
}
