<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\ErmEvidenceItem;
use App\Models\ErmRecommendationDecision;
use App\Models\KeyRiskIndicator;
use App\Models\Organization;
use App\Models\Risk;
use App\Models\RiskAuditTrail;
use App\Models\RiskCategory;
use App\Models\RiskLibraryItem;
use App\Services\AuditTrailService;
use App\Services\Governance\RecommendationEngineService;
use App\Services\Platform\AuditExportService;
use App\Services\Platform\EvidenceService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhase6Test extends ProcessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
    }

    public function test_recommendations_surface_library_and_process_graph_suggestions_without_auto_activation_and_audit_human_decisions(): void
    {
        $category = RiskCategory::firstOrCreate(
            ['organization_id' => $this->organization->id, 'code' => 'OPS'],
            ['name' => 'Operational']
        );

        $libraryItem = RiskLibraryItem::create([
            'organization_id' => $this->organization->id,
            'code' => 'RL-PAY-001',
            'title' => 'Unauthorized Wire Transfer',
            'description' => 'Risk of unauthorized wire payment execution.',
            'category_id' => $category->id,
            'suggested_controls' => [
                ['title' => 'Dual Authorization on High-Value Transfers', 'type' => 'preventive'],
            ],
            'suggested_kris' => [
                'Failed Payment Authentication Rate',
            ],
        ]);

        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-PAY-01',
            'name' => 'Wire Settlement',
            'owner_id' => $this->actor->id,
        ]);

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-P6-001',
            'title' => 'Wire Fraud Risk',
            'description' => 'Wire transfer fraud exposure.',
            'category_id' => $category->id,
            'library_item_id' => $libraryItem->id,
            'library_version' => 1,
            'risk_owner_id' => $this->actor->id,
        ]);

        $sharedControl = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-P6-001',
            'name' => 'Daily SWIFT Reconciliation',
            'description' => 'Reconcile all outgoing SWIFT messages daily.',
            'control_type' => 'detective',
            'owner_id' => $this->actor->id,
        ]);

        $sharedKri = KeyRiskIndicator::create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-P6-001',
            'name' => 'Unreconciled Wire Breaks',
            'description' => 'Count of unreconciled daily wire breaks.',
            'measurement_unit' => 'count',
            'measurement_frequency' => 'monthly',
            'owner_id' => $this->actor->id,
        ]);

        DB::table('risk_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'business_process_id' => $process->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('control_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'control_id' => $sharedControl->id,
            'business_process_id' => $process->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('kri_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'kri_id' => $sharedKri->id,
            'business_process_id' => $process->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $engine = app(RecommendationEngineService::class);
        $result = $engine->suggestionsForRisk($risk);

        // 2 from Risk Library (1 control, 1 KRI) + 2 from shared Process Graph (1 control, 1 KRI)
        $this->assertSame(4, $result['summary']['total']);
        $this->assertSame(4, $result['summary']['pending']);

        foreach ($result['suggestions'] as $suggestion) {
            $this->assertTrue($suggestion['is_suggestion']);
            $this->assertTrue($suggestion['requires_human_review']);
            $this->assertFalse($suggestion['auto_activated']);
            $this->assertSame('pending', $suggestion['status']);
        }

        // Verify zero auto-activation before human decision
        $this->assertDatabaseMissing('risk_control_mapping', [
            'risk_id' => $risk->id,
            'control_id' => $sharedControl->id,
        ]);

        // Human accepts the process-graph control suggestion -> links control & records audit trail
        $procCtrlSuggestion = collect($result['suggestions'])->firstWhere('target_id', $sharedControl->id);
        $this->assertNotNull($procCtrlSuggestion);

        $this->actingAs($this->actor);
        $accepted = $engine->recordDecision($risk, [
            'decision' => ErmRecommendationDecision::DECISION_ACCEPTED,
            'recommendation_type' => $procCtrlSuggestion['recommendation_type'],
            'source' => $procCtrlSuggestion['source'],
            'suggestion_key' => $procCtrlSuggestion['suggestion_key'],
            'title' => $procCtrlSuggestion['title'],
            'target_id' => $procCtrlSuggestion['target_id'],
            'decision_notes' => 'Control directly mitigates wire fraud.',
        ], $this->actor);

        $this->assertSame('accepted', $accepted->decision);
        $this->assertSame($sharedControl->id, $accepted->linked_entity_id);
        $this->assertDatabaseHas('risk_control_mapping', [
            'risk_id' => $risk->id,
            'control_id' => $sharedControl->id,
        ]);

        // Human rejects a Risk Library KRI suggestion -> persisted & audited, nothing created
        $libKriSuggestion = collect($result['suggestions'])->firstWhere('title', 'Failed Payment Authentication Rate');
        $this->assertNotNull($libKriSuggestion);

        $rejected = $engine->recordDecision($risk, [
            'decision' => ErmRecommendationDecision::DECISION_REJECTED,
            'recommendation_type' => $libKriSuggestion['recommendation_type'],
            'source' => $libKriSuggestion['source'],
            'suggestion_key' => $libKriSuggestion['suggestion_key'],
            'title' => $libKriSuggestion['title'],
            'decision_notes' => 'Covered by existing authentication telemetry.',
        ], $this->actor);

        $this->assertSame('rejected', $rejected->decision);

        // Verify RiskAuditTrail entries exist on the morph-mapped Risk
        $this->assertDatabaseHas('risk_audit_trail', [
            'organization_id' => $this->organization->id,
            'entity_type' => $risk->getMorphClass(),
            'entity_id' => $risk->id,
            'action_type' => 'recommendation_accepted',
        ]);
        $this->assertDatabaseHas('risk_audit_trail', [
            'organization_id' => $this->organization->id,
            'entity_type' => $risk->getMorphClass(),
            'entity_id' => $risk->id,
            'action_type' => 'recommendation_rejected',
        ]);

        // Exercise the HTTP recommendations listing endpoint for route parity
        $this->getJson(route('risk.register.recommendations.index', $risk))
            ->assertOk()
            ->assertJsonStructure(['suggestions', 'decisions', 'summary']);
    }

    public function test_shared_polymorphic_evidence_service_hashes_files_enforces_tenancy_and_logs_audit_trail(): void
    {
        Storage::fake('local');
        $this->actingAs($this->actor);

        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-EV-01',
            'name' => 'KYC Onboarding',
            'owner_id' => $this->actor->id,
        ]);

        $evidenceService = app(EvidenceService::class);
        $file = UploadedFile::fake()->createWithContent('kyc-policy.txt', 'KYC verification standard v2.1');

        $item = $evidenceService->attach($process, $file, [
            'title' => 'KYC Policy v2.1',
            'category' => 'Policy',
        ], $this->actor, 'local');

        $this->assertInstanceOf(ErmEvidenceItem::class, $item);
        $this->assertSame($process->getMorphClass(), $item->evidenceable_type);
        $this->assertSame($process->id, $item->evidenceable_id);
        $this->assertSame(hash('sha256', 'KYC verification standard v2.1'), $item->checksum_sha256);
        Storage::disk('local')->assertExists($item->file_path);

        // Listed for the owning process
        $listed = $evidenceService->listFor($process);
        $this->assertCount(1, $listed);
        $this->assertSame('KYC Policy v2.1', $listed->first()->title);

        // Audit trail recorded on the morph-mapped BusinessProcess
        $this->assertDatabaseHas('risk_audit_trail', [
            'organization_id' => $this->organization->id,
            'entity_type' => $process->getMorphClass(),
            'entity_id' => $process->id,
            'action_type' => 'evidence_attached',
        ]);

        // Exercise the HTTP evidence download endpoint for route parity
        $this->get(route('risk.evidence.download', $item))->assertOk();

        // Cross-tenant download must be rejected (403)
        $otherOrg = Organization::create([
            'name' => 'Other Bank Ltd',
            'slug' => 'other-bank-p6',
            'country' => 'NG',
            'is_active' => true,
        ]);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $evidenceService->download($item, $otherOrg->id);
    }

    public function test_audit_export_service_scopes_by_tenant_filters_and_neutralizes_csv_formula_injection(): void
    {
        $this->actingAs($this->actor);

        $category = RiskCategory::firstOrCreate(
            ['organization_id' => $this->organization->id, 'code' => 'CMP-P6'],
            ['name' => 'Compliance']
        );

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-EXP-001',
            'title' => 'Regulatory Filing Delay',
            'description' => 'Potential late filing.',
            'category_id' => $category->id,
            'risk_owner_id' => $this->actor->id,
        ]);

        // Formula-injection payload in change_reason
        AuditTrailService::record(
            $risk,
            'manual_review',
            'status',
            'open',
            'reviewed',
            '=CMD|"/C calc"!A0'
        );

        // Other tenant audit row that must NEVER leak into this tenant's export
        $otherOrg = Organization::create([
            'name' => 'Foreign Tenant',
            'slug' => 'foreign-tenant-p6',
            'country' => 'NG',
            'is_active' => true,
        ]);
        RiskAuditTrail::create([
            'organization_id' => $otherOrg->id,
            'entity_type' => 'risk',
            'entity_id' => 999999,
            'action_type' => 'manual_review',
            'field_changed' => 'status',
            'old_value' => 'secret_old',
            'new_value' => 'secret_new',
            'changed_at' => now(),
            'change_reason' => 'SECRET_OTHER_TENANT_ROW',
        ]);

        $exporter = app(AuditExportService::class);
        $response = $exporter->exportRiskAuditTrailCsv($this->organization->id, [
            'entity_type' => 'risk',
            'action_type' => 'manual_review',
        ]);

        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();

        $this->assertStringContainsString('Entity Type', $csv);
        $this->assertStringContainsString('manual_review', $csv);
        // Formula injection must be neutralized with leading single quote
        $this->assertStringContainsString("'=CMD|", $csv);
        $this->assertStringNotContainsString('SECRET_OTHER_TENANT_ROW', $csv);

        // ActivityLog CSV export also tenant-scoped + formula-neutralized
        ActivityLog::create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->actor->id,
            'user_name' => $this->actor->name,
            'user_email' => $this->actor->email,
            'event' => 'updated',
            'description' => '+SUM(A1:A2) updated risk',
            'occurred_at' => now(),
        ]);

        $actResponse = $exporter->exportActivityLogCsv($this->organization->id, ['event' => 'updated']);
        ob_start();
        $actResponse->sendContent();
        $actCsv = ob_get_clean();

        $this->assertStringContainsString("'+SUM(A1:A2) updated risk", $actCsv);
    }
}
