<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\Incident;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\LossEvent;
use App\Models\Risk;
use App\Models\RiskCategory;
use App\Presenters\ProcessPresenter;
use App\Services\Processes\ProcessCoverageAnalyticsService;
use App\Services\Processes\ProcessRiskAggregationService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseATest extends ProcessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'process.view', 'risk.view', 'control.view', 'kri.view', 'issue.view', 'rcsa.view',
        ] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }
        $this->actor->givePermissionTo([
            'process.view', 'risk.view', 'control.view', 'kri.view', 'issue.view', 'rcsa.view',
        ]);
    }

    public function test_shared_aggregation_deduplicates_direct_and_risk_inherited_links_and_reconciles_dashboard_with_detail(): void
    {
        $category = RiskCategory::firstOrCreate(
            ['organization_id' => $this->organization->id, 'code' => 'OPS'],
            ['name' => 'Operational']
        );

        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'BP-PA-01',
            'name' => 'Payment Processing Phase A',
            'criticality' => 'critical',
            'is_active' => true,
            'status' => 'active',
            'owner_id' => $this->actor->id,
        ]);

        // Two risks linked to the same process (one via direct FK, one via M:N pivot, and R1 also in pivot)
        $risk1 = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-PA-01',
            'title' => 'Duplicate Payment Execution',
            'description' => 'Risk of duplicate outgoing wires.',
            'category_id' => $category->id,
            'process_id' => $process->id,
            'inherent_rating' => 'high',
            'residual_rating' => 'medium',
            'risk_owner_id' => $this->actor->id,
        ]);

        $risk2 = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-PA-02',
            'title' => 'Settlement Cutoff Breach',
            'description' => 'Risk of missing settlement window.',
            'category_id' => $category->id,
            'inherent_rating' => 'critical',
            'residual_rating' => 'high',
            'risk_owner_id' => $this->actor->id,
        ]);

        DB::table('risk_process_mappings')->insertOrIgnore([
            [
                'organization_id' => $this->organization->id,
                'risk_id' => $risk1->id,
                'business_process_id' => $process->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'organization_id' => $this->organization->id,
                'risk_id' => $risk2->id,
                'business_process_id' => $process->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Control 1: linked BOTH directly to process AND via risk1 AND via risk2 (must count ONCE!)
        $ctrlShared = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-PA-01',
            'name' => 'Dual Control Authorization',
            'description' => 'Dual sign-off.',
            'control_type' => 'preventive',
            'owner_id' => $this->actor->id,
        ]);

        // Control 2: linked ONLY via risk1 (risk-inherited)
        $ctrlInherited = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-PA-02',
            'name' => 'End-of-Day Reconciliation',
            'description' => 'Daily recon.',
            'control_type' => 'detective',
            'owner_id' => $this->actor->id,
        ]);

        DB::table('control_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'control_id' => $ctrlShared->id,
            'business_process_id' => $process->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('risk_control_mapping')->insert([
            [
                'risk_id' => $risk1->id,
                'control_id' => $ctrlShared->id,
                'is_key_control' => true,
                'mapping_rationale' => 'Mitigates duplicate payment.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'risk_id' => $risk2->id,
                'control_id' => $ctrlShared->id,
                'is_key_control' => false,
                'mapping_rationale' => 'Mitigates cutoff breach.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'risk_id' => $risk1->id,
                'control_id' => $ctrlInherited->id,
                'is_key_control' => false,
                'mapping_rationale' => 'Detects discrepancies.',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // KRI 1: linked ONLY via risk1 (key_risk_indicators.risk_id) — red status
        $kriInherited = KeyRiskIndicator::create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-PA-01',
            'name' => 'Failed Payment Rate',
            'description' => 'Failed payments count.',
            'measurement_unit' => 'count',
            'measurement_frequency' => 'monthly',
            'risk_id' => $risk1->id,
            'current_status' => 'red',
            'owner_id' => $this->actor->id,
        ]);

        // Issue 1: linked BOTH directly to process AND to risk1 (must count ONCE!)
        $issueBoth = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-PA-01',
            'title' => 'Recon Backlog',
            'description' => 'Backlog in daily reconciliations.',
            'issue_source' => 'rcsa',
            'issue_category' => 'Control Deficiency',
            'priority' => 'HIGH',
            'issue_status' => 'OPEN',
            'process_id' => $process->id,
            'risk_register_id' => $risk1->id,
            'responsible_owner_id' => $this->actor->id,
            'remediation_due_date' => now()->addDays(15)->toDateString(),
            'created_by' => $this->actor->id,
        ]);

        // Issue 2: linked ONLY via risk2 (risk-inherited)
        Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-PA-02',
            'title' => 'Cutoff SLA Exception',
            'description' => 'Repeated cutoff misses.',
            'issue_source' => 'audit',
            'issue_category' => 'Process Gap',
            'priority' => 'MEDIUM',
            'issue_status' => 'OPEN',
            'risk_register_id' => $risk2->id,
            'responsible_owner_id' => $this->actor->id,
            'remediation_due_date' => now()->addDays(20)->toDateString(),
            'created_by' => $this->actor->id,
        ]);

        // Loss Event linked via risk1 AND mapped to risk2 (net loss 500_000 kobo — must count ONCE!)
        $lossEvent = LossEvent::create([
            'organization_id' => $this->organization->id,
            'event_reference' => 'LE-PA-01',
            'title' => 'Erroneous Double Debit',
            'description' => 'Double debit event.',
            'date_of_loss' => now()->toDateString(),
            'date_discovered' => now()->toDateString(),
            'basel_l1_category' => 'EXECUTION_DELIVERY',
            'basel_l2_category' => 'TRANSACTION_CAPTURE',
            'cbn_risk_category' => 'OPERATIONAL',
            'loss_category' => 'DIRECT',
            'event_severity' => 'MAJOR',
            'current_status' => 'OPEN',
            'is_near_miss' => false,
            'gross_loss_amount_kobo' => 500000,
            'insurance_recovery_kobo' => 0,
            'other_recovery_kobo' => 0,
            'risk_register_id' => $risk1->id,
            'reported_by' => $this->actor->id,
            'created_by' => $this->actor->id,
        ]);

        DB::table('loss_event_risk_mappings')->insert([
            'organization_id' => $this->organization->id,
            'loss_event_id' => $lossEvent->id,
            'risk_id' => $risk2->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Direct incident on process
        Incident::create([
            'organization_id' => $this->organization->id,
            'incident_ref' => 'INC-PA-01',
            'title' => 'Gateway Timeout',
            'description' => 'Payment gateway slowdown.',
            'severity' => 'high',
            'status' => 'reported',
            'occurred_at' => now(),
            'process_id' => $process->id,
            'net_loss_minor' => 100000,
            'owner_id' => $this->actor->id,
        ]);

        // 1. Verify shared aggregation service directly
        $agg = app(ProcessRiskAggregationService::class)->forProcess($this->organization->id, $process->id);
        $this->assertSame(2, $agg['counts']['risks']);
        $this->assertSame(2, $agg['counts']['controls']); // ctrlShared + ctrlInherited (deduplicated!)
        $this->assertSame(1, $agg['counts']['direct_controls']); // only ctrlShared is direct
        $this->assertSame(2, $agg['counts']['inherited_controls']); // both via risks
        $this->assertSame(1, $agg['counts']['kris']); // kriInherited via risk1
        $this->assertSame(0, $agg['counts']['direct_kris']);
        $this->assertSame(1, $agg['counts']['inherited_kris']);
        $this->assertSame(1, $agg['counts']['breaching_kris']);
        $this->assertSame(2, $agg['counts']['issues']); // issueBoth + issue2 (deduplicated!)
        $this->assertSame(2, $agg['counts']['open_issues']);
        $this->assertSame(2, $agg['counts']['events']); // 1 loss event + 1 incident
        $this->assertSame(600000, $agg['net_loss_minor']); // 500k (counted once!) + 100k

        // 2. Verify ProcessCoverageAnalyticsService (Dashboard matrix) matches ProcessPresenter::show()
        $matrixResult = app(ProcessCoverageAnalyticsService::class)->coverageMatrix($this->organization->id);
        $row = collect($matrixResult['matrix'])->firstWhere('id', $process->id);
        $this->assertNotNull($row);

        $detail = app(ProcessPresenter::class)->show($process, $this->actor);
        $linked = $detail['linkedCounts'];

        $this->assertSame($linked['risks'], $row['risks_count']);
        $this->assertSame($linked['controls'], $row['controls_count']);
        $this->assertSame($linked['kris'], $row['kris_count']);
        $this->assertSame($linked['issues'], $row['issues_count']);
        $this->assertSame($linked['events'], $row['events_count']);

        // 3. Blind-spot classification must use corrected aggregated data:
        // Critical process now has a risk-inherited KRI -> NOT unmonitored_critical!
        // Both high/critical risks have controls -> NOT uncontrolled_high_risk!
        $this->assertNotContains('unmonitored_critical', $row['blind_spots']);
        $this->assertNotContains('uncontrolled_high_risk', $row['blind_spots']);
        $this->assertNotContains('unassessed', $row['blind_spots']);
    }

    public function test_unlinked_critical_process_still_flags_unassessed_and_unmonitored_critical(): void
    {
        $orphan = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'BP-PA-ORPHAN',
            'name' => 'Unmonitored Critical Process',
            'criticality' => 'critical',
            'is_active' => true,
            'status' => 'active',
            'owner_id' => $this->actor->id,
        ]);

        $matrixResult = app(ProcessCoverageAnalyticsService::class)->coverageMatrix($this->organization->id);
        $row = collect($matrixResult['matrix'])->firstWhere('id', $orphan->id);
        $this->assertNotNull($row);

        $this->assertSame(0, $row['risks_count']);
        $this->assertSame(0, $row['controls_count']);
        $this->assertSame(0, $row['kris_count']);
        $this->assertContains('unassessed', $row['blind_spots']);
        $this->assertContains('unmonitored_critical', $row['blind_spots']);
    }
}
