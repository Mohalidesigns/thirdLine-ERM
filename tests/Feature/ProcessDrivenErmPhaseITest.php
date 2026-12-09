<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\ErmRecommendationDecision;
use App\Models\KeyRiskIndicator;
use App\Models\LossEvent;
use App\Models\Risk;
use App\Models\RiskAssessment;
use App\Models\RiskCategory;
use App\Models\RiskLibraryItem;
use App\Services\Governance\RecommendationEngineService;
use App\Services\Governance\RiskIntelligenceService;
use App\Services\LlmService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseITest extends ProcessTestCase
{
    use DatabaseTransactions;

    public function test_process_risk_identification_suggests_from_library_and_register_with_human_review_audit(): void
    {
        $category = RiskCategory::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Cyber & Payment Fraud',
            'code' => 'CAT-CYB-I',
            'is_active' => true,
        ]);

        $process = BusinessProcess::query()->create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-I-PAY',
            'name' => 'Electronic Payment Settlement',
            'description' => 'Handles wire transfer settlement and phishing fraud screening.',
            'objectives' => 'Ensure accurate electronic payment settlement without unauthorized transfers.',
            'owner_id' => $this->actor->id,
            'is_active' => true,
        ]);

        $libraryItem = RiskLibraryItem::query()->create([
            'organization_id' => $this->organization->id,
            'code' => 'RLIB-I-01',
            'title' => 'Unauthorized Electronic Payment Settlement Fraud',
            'description' => 'Phishing or compromised credentials leading to unauthorized wire transfer settlement.',
            'category_id' => $category->id,
            'risk_source' => 'external',
            'status' => RiskLibraryItem::STATUS_ACTIVE,
        ]);

        $existingRisk = Risk::query()->create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-I-PAY-1',
            'title' => 'Wire Transfer Phishing Compromise',
            'description' => 'Fraudulent electronic payment settlement triggered by phishing.',
            'category_id' => $category->id,
            'business_unit_id' => $this->unit->id,
            'risk_owner_id' => $this->actor->id,
            'status' => 'active',
            'residual_score' => 15,
            'residual_rating' => 'High',
        ]);

        /** @var RecommendationEngineService $engine */
        $engine = app(RecommendationEngineService::class);
        $result = $engine->suggestionsForProcess($process);

        $this->assertGreaterThanOrEqual(2, $result['summary']['total']);
        $this->assertStringContainsString('review and accept', $result['governance_notice']);

        $keys = array_column($result['suggestions'], 'suggestion_key');
        $this->assertContains('proc_lib_risk_'.$libraryItem->id, $keys);
        $this->assertContains('proc_reg_risk_'.$existingRisk->id, $keys);

        // Governance invariant: suggestions are never auto-linked before human acceptance
        foreach ($result['suggestions'] as $s) {
            $this->assertTrue($s['is_suggestion']);
            $this->assertTrue($s['requires_human_review']);
            $this->assertFalse($s['auto_activated']);
            $this->assertSame('pending', $s['status']);
        }
        $this->assertDatabaseMissing('risk_process_mappings', [
            'organization_id' => $this->organization->id,
            'risk_id' => $existingRisk->id,
            'business_process_id' => $process->id,
        ]);

        // Accept existing risk suggestion via endpoint -> links via risk_process_mappings & records audit decision
        $regSuggestion = collect($result['suggestions'])->firstWhere('suggestion_key', 'proc_reg_risk_'.$existingRisk->id);

        $response = $this->actingAs($this->actor)
            ->postJson(route('risk.processes.recommendations.decide', $process), [
                'decision' => 'accepted',
                'source' => $regSuggestion['source'],
                'suggestion_key' => $regSuggestion['suggestion_key'],
                'title' => $regSuggestion['title'],
                'target_id' => $regSuggestion['target_id'],
                'decision_notes' => 'Confirmed relevant during process scoping.',
            ]);

        $response->assertOk()->assertJsonPath('ok', true);

        $this->assertDatabaseHas('risk_process_mappings', [
            'organization_id' => $this->organization->id,
            'risk_id' => $existingRisk->id,
            'business_process_id' => $process->id,
        ]);

        $this->assertDatabaseHas('erm_recommendation_decisions', [
            'organization_id' => $this->organization->id,
            'subject_type' => $process->getMorphClass(),
            'subject_id' => $process->id,
            'recommendation_type' => ErmRecommendationDecision::TYPE_RISK,
            'suggestion_key' => 'proc_reg_risk_'.$existingRisk->id,
            'decision' => ErmRecommendationDecision::DECISION_ACCEPTED,
            'decided_by' => $this->actor->id,
        ]);
    }

    public function test_control_library_and_kri_catalog_recommendations_surface_for_risk(): void
    {
        $category = RiskCategory::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Treasury Liquidity',
            'code' => 'CAT-TR-I',
            'is_active' => true,
        ]);

        $risk = Risk::query()->create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-I-LIQ',
            'title' => 'Liquidity Shortfall in Treasury Nostro Accounts',
            'description' => 'Insufficient liquidity buffer in nostro accounts causing settlement failures.',
            'category_id' => $category->id,
            'business_unit_id' => $this->unit->id,
            'risk_owner_id' => $this->actor->id,
            'status' => 'active',
            'residual_score' => 16,
            'residual_rating' => 'High',
        ]);

        $control = Control::query()->create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-I-LIQ',
            'name' => 'Daily Treasury Nostro Liquidity Reconciliation',
            'description' => 'Verifies liquidity buffer across all nostro accounts every morning.',
            'control_type' => 'detective',
            'owner_id' => $this->actor->id,
        ]);

        $kri = KeyRiskIndicator::query()->create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-I-LIQ',
            'name' => 'Nostro Liquidity Buffer Coverage Ratio',
            'description' => 'Measures daily treasury nostro liquidity headroom.',
            'measurement_unit' => '%',
            'measurement_frequency' => 'daily',
            'current_status' => 'green',
            'owner_id' => $this->actor->id,
        ]);

        /** @var RecommendationEngineService $engine */
        $engine = app(RecommendationEngineService::class);
        $result = $engine->suggestionsForRisk($risk);

        $keys = array_column($result['suggestions'], 'suggestion_key');
        $this->assertContains('ctrl_lib_'.$control->id, $keys);
        $this->assertContains('kri_cat_'.$kri->id, $keys);

        $ctrlSuggestion = collect($result['suggestions'])->firstWhere('suggestion_key', 'ctrl_lib_'.$control->id);
        $this->assertSame(ErmRecommendationDecision::SOURCE_CONTROL_LIBRARY, $ctrlSuggestion['source']);
        $this->assertTrue($ctrlSuggestion['is_suggestion']);
        $this->assertTrue($ctrlSuggestion['requires_human_review']);
        $this->assertFalse($ctrlSuggestion['auto_activated']);
    }

    public function test_recurring_patterns_exposure_anomalies_and_governed_narrative_fallback(): void
    {
        $category = RiskCategory::query()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Channel Operations',
            'code' => 'CAT-CH-I',
            'is_active' => true,
        ]);

        $process = BusinessProcess::query()->create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-I-ATM',
            'name' => 'ATM Cash Replenishment',
            'owner_id' => $this->actor->id,
            'is_active' => true,
        ]);

        $risk = Risk::query()->create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-I-ATM',
            'title' => 'ATM Cash Outage & Reconciliation Variance',
            'description' => 'Cash replenishment delays and ATM reconciliation variances.',
            'category_id' => $category->id,
            'business_unit_id' => $this->unit->id,
            'process_id' => $process->id,
            'risk_owner_id' => $this->actor->id,
            'status' => 'active',
            'residual_score' => 20,
            'residual_rating' => 'Critical',
        ]);

        DB::table('risk_process_mappings')->insertOrIgnore([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'business_process_id' => $process->id,
            'is_primary' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Two dated assessments showing a sharp +10 residual jump
        RiskAssessment::query()->create([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'assessment_type' => 'periodic',
            'assessment_date' => now()->subDays(40)->toDateString(),
            'likelihood_score' => 2,
            'impact_score' => 5,
            'overall_score' => 10,
            'residual_score' => 10,
            'assessor_id' => $this->actor->id,
        ]);
        RiskAssessment::query()->create([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'assessment_type' => 'periodic',
            'assessment_date' => now()->subDays(2)->toDateString(),
            'likelihood_score' => 4,
            'impact_score' => 5,
            'overall_score' => 20,
            'residual_score' => 20,
            'assessor_id' => $this->actor->id,
        ]);

        // Two red KRIs linked to risk & process -> triggers both recurring pattern and anomaly spike
        foreach ([1, 2] as $idx) {
            $kri = KeyRiskIndicator::query()->create([
                'organization_id' => $this->organization->id,
                'risk_id' => $risk->id,
                'kri_code' => "KRI-I-ATM-{$idx}",
                'name' => "ATM Downtime Metric {$idx}",
                'measurement_unit' => '%',
                'measurement_frequency' => 'daily',
                'current_status' => 'red',
                'owner_id' => $this->actor->id,
            ]);
            DB::table('kri_process_mappings')->insert([
                'organization_id' => $this->organization->id,
                'kri_id' => $kri->id,
                'business_process_id' => $process->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Loss events linked to process
        foreach ([1, 2] as $idx) {
            LossEvent::query()->create([
                'organization_id' => $this->organization->id,
                'event_reference' => "LE-I-{$idx}",
                'title' => "ATM Cash Shortage Incident {$idx}",
                'description' => 'Cash replenishment discrepancy during reconciliation.',
                'date_of_loss' => now()->subDays(5 + $idx)->toDateString(),
                'date_discovered' => now()->subDays(4 + $idx)->toDateString(),
                'date_reported' => now()->toDateString(),
                'business_unit_id' => $this->unit->id,
                'process_id' => $process->id,
                'basel_l1_category' => 'EXECUTION_DELIVERY',
                'basel_l2_category' => 'EXECUTION_DELIVERY',
                'cbn_risk_category' => 'OTHER',
                'loss_category' => 'actual_loss',
                'gross_loss_amount_kobo' => 15000000,
                'insurance_recovery_kobo' => 0,
                'other_recovery_kobo' => 0,
                'currency' => 'NGN',
                'event_severity' => 'MAJOR',
                'is_near_miss' => false,
                'current_status' => 'REPORTED',
                'reported_by' => $this->actor->id,
                'responsible_officer_id' => $this->actor->id,
                'created_by' => $this->actor->id,
            ]);
        }

        /** @var RiskIntelligenceService $intelligence */
        $intelligence = app(RiskIntelligenceService::class);

        // Item 75: Recurring Patterns
        $patterns = $intelligence->recurringPatterns($this->organization->id);
        $patternTypes = array_column($patterns['patterns'], 'pattern_type');
        $this->assertContains('recurring_kri_breaches', $patternTypes);
        $this->assertContains('recurring_loss_events', $patternTypes);

        // Item 76: Exposure Anomalies
        $anomalies = $intelligence->exposureAnomalies($this->organization->id);
        $signalTypes = array_column($anomalies['anomalies'], 'signal_type');
        $this->assertContains('residual_score_spike', $signalTypes);
        $this->assertContains('kri_breach_spike', $signalTypes);
        foreach ($anomalies['anomalies'] as $a) {
            $this->assertTrue($a['requires_human_review']);
            $this->assertFalse($a['auto_created']);
        }

        // Item 78: Governed Executive Narrative deterministic fallback when LLM is offline
        Permission::firstOrCreate(['name' => 'ai.use', 'guard_name' => 'web']);
        $this->actor->givePermissionTo('ai.use');

        $llmMock = $this->mock(LlmService::class);
        $llmMock->shouldReceive('available')->andReturn(false);
        $llmMock->shouldReceive('lastError')->andReturn('Local LLM offline');

        $narrativeResp = $this->actingAs($this->actor)
            ->postJson(route('risk.ai.tools.executive-narrative'));

        $narrativeResp->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('fallback', true)
            ->assertJsonPath('source', 'deterministic_draft')
            ->assertJsonPath('is_draft', true)
            ->assertJsonPath('requires_human_review', true);

        $data = $narrativeResp->json('data');
        $this->assertSame('red', $data['posture']);
        $this->assertGreaterThanOrEqual(1, $data['grounded_on']['critical']);
        $this->assertGreaterThanOrEqual(2, $data['grounded_on']['red_kris']);
        $this->assertArrayHasKey('unassessed_processes', $data['grounded_on']);
    }
}
