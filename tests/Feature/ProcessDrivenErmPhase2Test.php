<?php

namespace Tests\Feature;

use App\Models\Control;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaAssessmentLine;
use App\Models\Rcsa\RcsaRegisterRisk;
use App\Models\Risk;
use App\Models\RiskAuditTrail;
use App\Models\User;
use App\Services\Rcsa\RcsaAssessmentService;
use App\Services\Rcsa\RcsaSubmissionService;
use App\Services\Rcsa\RcsaWorkflowService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Rcsa\CycleTestCase;

class ProcessDrivenErmPhase2Test extends CycleTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->grant([
            'process.view',
            'rcsa_universe.view',
            'rcsa_universe.create',
            'rcsa_assessment.submit',
            'rcsa_assessment.review',
            'rcsa_assessment.validate',
        ]);
    }

    public function test_process_initiated_rcsa_auto_populates_central_risks_and_controls_idempotently(): void
    {
        $control = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTRL-P2-01',
            'name' => 'Dual KYC Verification',
            'description' => 'Independent second-officer verification of customer identity documents.',
            'control_type' => 'preventive',
            'control_nature' => 'manual',
            'frequency' => 'daily',
            'status' => 'active',
            'owner_id' => $this->actor->id,
        ]);

        $centralRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RISK-P2-001',
            'title' => 'Fraudulent onboarding via forged identity documents',
            'description' => 'Risk of onboarding sanctioned or fraudulent customers using forged KYC identity documents.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 4,
            'inherent_impact' => 5,
            'inherent_score' => 20,
            'inherent_rating' => 'critical',
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        DB::table('risk_control_mapping')->insert([
            'organization_id' => $this->organization->id,
            'risk_id' => $centralRisk->id,
            'control_id' => $control->id,
            'mapping_rationale' => 'Mitigates forged identity document onboarding risk.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->actor)
            ->post(route('risk.processes.rcsa.start', $this->onboarding));

        $assessment = RcsaAssessment::query()
            ->where('business_process_id', $this->onboarding->id)
            ->first();

        $this->assertNotNull($assessment);
        $response->assertRedirect(route('rcsa.assessments.show', $assessment));

        $this->assertSame($this->retail->id, $assessment->business_unit_id);
        $this->assertSame(1, $assessment->lines()->count());

        $line = $assessment->lines()->firstOrFail();
        $this->assertSame($centralRisk->id, $line->risk_id);
        $this->assertSame($this->onboarding->id, $line->process_id);
        $this->assertStringContainsString('Independent second-officer verification', (string) $line->existing_control);

        // Idempotent second call returns the same open assessment without duplicating rows.
        $secondResponse = $this->actingAs($this->actor)
            ->post(route('risk.processes.rcsa.start', $this->onboarding));

        $secondResponse->assertRedirect(route('rcsa.assessments.show', $assessment));
        $this->assertSame(1, RcsaAssessment::query()->where('business_process_id', $this->onboarding->id)->count());
    }

    public function test_rcsa_line_saves_design_and_operating_effectiveness_with_revision_trail(): void
    {
        $centralRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RISK-P2-002',
            'title' => 'Unauthorized wire transfer initiation',
            'description' => 'Risk of unauthorized high-value wire transfer initiation bypassing dual authorization.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 3,
            'inherent_impact' => 4,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        $this->actingAs($this->actor)
            ->post(route('risk.processes.rcsa.start', $this->onboarding))
            ->assertRedirect();

        $assessment = RcsaAssessment::query()->where('business_process_id', $this->onboarding->id)->firstOrFail();
        $line = $assessment->lines()->firstOrFail();

        $response = $this->actingAs($this->actor)
            ->patchJson(route('rcsa.assessments.lines.update', [$assessment, $line]), [
                'inherent_likelihood' => 4,
                'inherent_impact' => 4,
                'control_effectiveness' => 'Partially Achieved',
                'design_effectiveness' => 'effective',
                'operating_effectiveness' => 'partially_effective',
                'version' => $line->version,
            ]);

        $response->assertOk()
            ->assertJsonPath('line.design_effectiveness', 'effective')
            ->assertJsonPath('line.operating_effectiveness', 'partially_effective')
            ->assertJsonPath('line.risk_id', $centralRisk->id);

        $line->refresh();
        $this->assertSame('effective', $line->design_effectiveness);
        $this->assertSame('partially_effective', $line->operating_effectiveness);
        $this->assertTrue($line->revisions()->where('field', 'design_effectiveness')->exists());
        $this->assertTrue($line->revisions()->where('field', 'operating_effectiveness')->exists());
    }

    public function test_validated_rcsa_syncs_scores_and_process_mapping_back_to_central_risk_register(): void
    {
        $centralRisk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RISK-P2-003',
            'title' => 'Settlement reconciliation breakdown',
            'description' => 'Risk of uninvestigated daily settlement breaks causing financial loss.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_likelihood' => 2,
            'inherent_impact' => 2,
            'inherent_score' => 4,
            'inherent_rating' => 'low',
            'residual_score' => 4,
            'residual_rating' => 'low',
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        $this->actingAs($this->actor)
            ->post(route('risk.processes.rcsa.start', $this->onboarding))
            ->assertRedirect();

        $assessment = RcsaAssessment::query()->where('business_process_id', $this->onboarding->id)->firstOrFail();
        $line = $assessment->lines()->firstOrFail();

        // Score the line so it is within appetite (low residual, no action plan required).
        app(RcsaAssessmentService::class)->apply($line, [
            'inherent_likelihood' => 2,
            'inherent_impact' => 3,
            'control_effectiveness' => 'Fully Achieved',
            'design_effectiveness' => 'effective',
            'operating_effectiveness' => 'effective',
        ], $this->actor);

        app(RcsaSubmissionService::class)->submit($assessment->fresh(), $this->actor);

        $ormReviewer = User::create([
            'name' => 'ORM Validator',
            'email' => 'orm-validator-p2@example.test',
            'password' => Hash::make('password'),
            'organization_id' => $this->organization->id,
            'is_active' => true,
        ]);

        app(RcsaWorkflowService::class)->validate($assessment->fresh(), $ormReviewer, 'Validated by ORM');

        $centralRisk->refresh();
        $line->refresh();

        $this->assertNotNull($line->synced_to_register_at);
        $this->assertSame(6, $centralRisk->inherent_score);
        $this->assertSame((int) round((float) $line->residual_score), $centralRisk->residual_score);
        $this->assertNotNull($centralRisk->last_assessment_date);
        $this->assertSame(
            1,
            DB::table('risk_process_mappings')
                ->where('organization_id', $this->organization->id)
                ->where('risk_id', $centralRisk->id)
                ->where('business_process_id', $this->onboarding->id)
                ->count()
        );
        $this->assertTrue(
            RiskAuditTrail::query()
                ->where('entity_id', $centralRisk->id)
                ->where('field_changed', 'rcsa_sync')
                ->exists()
        );
    }

    public function test_unlinked_rcsa_line_can_be_promoted_to_register_and_duplicates_detected(): void
    {
        $universeRisk = $this->publishedRisk([
            'process_id' => $this->onboarding->id,
            'potential_risk' => 'Unauthorised privilege escalation on core banking database servers',
        ]);

        $this->actingAs($this->actor)
            ->post(route('risk.processes.rcsa.start', $this->onboarding))
            ->assertRedirect();

        $assessment = RcsaAssessment::query()->where('business_process_id', $this->onboarding->id)->firstOrFail();
        $line = RcsaAssessmentLine::query()
            ->where('assessment_id', $assessment->id)
            ->where('register_risk_id', $universeRisk->id)
            ->firstOrFail();

        $this->assertNull($line->risk_id);

        $promote = $this->actingAs($this->actor)
            ->postJson(route('rcsa.assessments.lines.promote', [$assessment, $line]));

        $promote->assertOk();
        $createdRiskId = $promote->json('risk_id');
        $this->assertNotNull($createdRiskId);

        $this->assertSame($createdRiskId, $line->fresh()->risk_id);
        $this->assertSame($createdRiskId, $universeRisk->fresh()->risk_id);

        // Live duplicate check now surfaces the newly created Central Risk.
        $dupResponse = $this->actingAs($this->actor)
            ->getJson(route('rcsa.universe.check-duplicates', [
                'statement' => 'Unauthorised privilege escalation on core banking database',
            ]));

        $dupResponse->assertOk();
        $duplicates = $dupResponse->json('duplicates');
        $this->assertNotEmpty($duplicates);
        $this->assertContains($createdRiskId, array_column($duplicates, 'id'));
    }
}
