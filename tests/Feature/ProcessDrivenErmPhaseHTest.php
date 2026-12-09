<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaCycle;
use App\Models\Rcsa\RcsaMethodology;
use App\Models\Risk;
use App\Models\RiskCategory;
use App\Services\Processes\ProcessCoverageAnalyticsService;
use App\Services\Reporting\BoardReportService;
use App\Services\Reporting\ExecutiveReportService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseHTest extends ProcessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['analysis.view', 'report.view', 'process.view', 'risk.view'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }
        $this->actor->givePermissionTo(['analysis.view', 'report.view', 'process.view', 'risk.view']);
    }

    private function createPhaseHRisk(array $overrides = []): Risk
    {
        $category = RiskCategory::firstOrCreate(
            ['organization_id' => $this->organization->id, 'code' => 'OPS-H'],
            ['name' => 'Operational Phase H', 'is_active' => true]
        );

        static $seq = 1;
        $n = $seq++;

        return Risk::create(array_merge([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'category_id' => $category->id,
            'risk_code' => 'RSK-PH-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT),
            'title' => 'Phase H Risk '.$n,
            'description' => 'Phase H test risk',
            'inherent_likelihood' => 4,
            'inherent_impact' => 4,
            'inherent_score' => 16,
            'inherent_rating' => 'High',
            'residual_likelihood' => 3,
            'residual_impact' => 4,
            'residual_score' => 12,
            'residual_rating' => 'High',
            'status' => 'active',
            'risk_owner_id' => $this->actor->id,
        ], $overrides));
    }

    public function test_process_coverage_answers_all_eleven_phase_h_questions(): void
    {
        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'code' => 'PROC-H-01',
            'name' => 'Payment Settlement',
            'criticality' => 'critical',
            'status' => 'active',
            'is_active' => true,
            'owner_id' => $this->actor->id,
            'last_review_date' => now()->subDays(30)->toDateString(),
            'next_review_date' => now()->addDays(60)->toDateString(),
        ]);

        $risk = $this->createPhaseHRisk([
            'process_id' => $process->id,
            'residual_score' => 12,
            'residual_rating' => 'High',
        ]);

        $control = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-H-01',
            'name' => 'Dual Payment Authorization',
            'control_type' => 'preventive',
            'nature' => 'automated',
            'frequency' => 'daily',
            'owner_id' => $this->actor->id,
            'status' => 'active',
        ]);

        DB::table('control_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'control_id' => $control->id,
            'business_process_id' => $process->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $kri = KeyRiskIndicator::create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-H-01',
            'name' => 'Failed Payment Rate',
            'risk_id' => $risk->id,
            'owner_id' => $this->actor->id,
            'measurement_frequency' => 'monthly',
            'unit' => '%',
            'current_status' => 'red',
            'is_active' => true,
        ]);

        $issue = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-H-001',
            'title' => 'Reconciliation delay',
            'description' => 'Phase H test issue.',
            'issue_source' => 'manual',
            'issue_category' => 'Operational',
            'priority' => 'HIGH',
            'issue_status' => 'OPEN',
            'business_unit_id' => $this->unit->id,
            'process_id' => $process->id,
            'risk_id' => $risk->id,
            'responsible_owner_id' => $this->actor->id,
            'remediation_due_date' => now()->subDays(5)->toDateString(),
            'created_by' => $this->actor->id,
        ]);

        $methodology = RcsaMethodology::active($this->organization->id);
        $this->assertNotNull($methodology);

        $cycle = RcsaCycle::create([
            'organization_id' => $this->organization->id,
            'name' => '2026 Q4 Cycle',
            'period_start' => now()->startOfQuarter()->toDateString(),
            'period_end' => now()->endOfQuarter()->toDateString(),
            'due_date' => now()->subDays(2)->toDateString(),
            'methodology_id' => $methodology->id,
            'status' => RcsaCycle::OPEN,
        ]);

        RcsaAssessment::create([
            'organization_id' => $this->organization->id,
            'cycle_id' => $cycle->id,
            'business_unit_id' => $this->unit->id,
            'business_process_id' => $process->id,
            'status' => 'in_progress',
        ]);

        /** @var ProcessCoverageAnalyticsService $service */
        $service = app(ProcessCoverageAnalyticsService::class);
        $result = $service->coverageMatrix($this->organization->id);

        $row = collect($result['matrix'])->firstWhere('id', $process->id);
        $this->assertNotNull($row);

        // Verify all 11 Phase H Process Risk Coverage answers:
        $this->assertTrue($row['has_owner']);
        $this->assertSame($this->actor->name, $row['owner_name']);
        $this->assertTrue($row['is_active']);
        $this->assertTrue($row['is_reviewed']);
        $this->assertTrue($row['assessed_via_rcsa']);
        $this->assertSame(1, $row['risks_count']);
        $this->assertSame(1, $row['controls_count']);
        $this->assertSame('High', $row['max_residual_rating']);
        $this->assertSame(12.0, $row['avg_residual_score']);
        $this->assertSame(1, $row['open_issues_count']);
        $this->assertSame(1, $row['kris_count']);
        $this->assertSame(1, $row['breaching_kris_count']);
        $this->assertSame($cycle->due_date->toDateString(), $row['next_assessment_due']);
        $this->assertTrue($row['next_assessment_overdue']);
        $this->assertSame(1, $result['summary']['overdue_assessments_count']);

        $this->assertNotNull($kri->id);
        $this->assertNotNull($issue->id);
    }

    public function test_heatmap_filters_by_business_process_including_direct_and_mapped_risks(): void
    {
        $processA = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'code' => 'PROC-HM-A',
            'name' => 'Treasury Operations',
            'criticality' => 'high',
            'status' => 'active',
            'is_active' => true,
        ]);

        $processB = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'code' => 'PROC-HM-B',
            'name' => 'Retail Onboarding',
            'criticality' => 'medium',
            'status' => 'active',
            'is_active' => true,
        ]);

        $directRisk = $this->createPhaseHRisk(['process_id' => $processA->id]);
        $mappedRisk = $this->createPhaseHRisk(['process_id' => null]);
        $otherRisk = $this->createPhaseHRisk(['process_id' => $processB->id]);

        DB::table('risk_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'risk_id' => $mappedRisk->id,
            'business_process_id' => $processA->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($this->actor)
            ->get(route('risk.analysis.heatmap', ['business_process_id' => $processA->id]));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('Analysis/Heatmap')
            ->where('total', 2)
            ->where('filters.business_process_id', $processA->id)
            ->has('processes', 2)
        );

        $this->assertNotNull($directRisk->id);
        $this->assertNotNull($otherRisk->id);
    }

    public function test_executive_and_board_reports_include_process_coverage_and_governance_snapshots(): void
    {
        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'business_unit_id' => $this->unit->id,
            'code' => 'PROC-REP-01',
            'name' => 'Core Lending',
            'criticality' => 'critical',
            'status' => 'active',
            'is_active' => true,
            'owner_id' => $this->actor->id,
        ]);

        /** @var ExecutiveReportService $execService */
        $execService = app(ExecutiveReportService::class);
        $execFigures = $execService->figures('quarter', $this->organization->id);

        $this->assertArrayHasKey('processCoverage', $execFigures);
        $this->assertArrayHasKey('rcsaSummary', $execFigures);
        $this->assertArrayHasKey('issuesSummary', $execFigures);
        $this->assertSame(1, $execFigures['processCoverage']['summary']['total_processes']);
        $this->assertSame(1, $execFigures['processCoverage']['summary']['unassessed_processes_count']);

        /** @var BoardReportService $boardService */
        $boardService = app(BoardReportService::class);
        $boardFigures = $boardService->figures($this->organization->id);

        $this->assertArrayHasKey('processCoverage', $boardFigures);
        $this->assertArrayHasKey('appetiteBreaches', $boardFigures);
        $this->assertSame(1, $boardFigures['processCoverage']['summary']['total_processes']);
        $this->assertCount(1, $boardFigures['processCoverage']['blind_spot_processes']);
        $this->assertSame($process->id, $boardFigures['processCoverage']['blind_spot_processes'][0]['id']);
    }
}
