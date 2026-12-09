<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\Incident;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\LossEvent;
use App\Models\ProcessActivity;
use App\Models\Risk;
use App\Services\Events\RiskEventUnificationService;
use App\Services\Processes\ProcessCoverageAnalyticsService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhase5Test extends ProcessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'process.view', 'process.create', 'process.update',
            'incident.view', 'incident.create', 'incident.edit',
            'loss_event.view', 'loss_event.create', 'loss_event.edit',
            'issue.view', 'issue.create', 'issue.edit',
            'risk.view', 'control.view', 'kri.view',
        ] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }
        $this->actor->givePermissionTo([
            'process.view', 'process.create', 'process.update',
            'incident.view', 'incident.create', 'incident.edit',
            'loss_event.view', 'loss_event.create', 'loss_event.edit',
            'issue.view', 'issue.create', 'issue.edit',
            'risk.view', 'control.view', 'kri.view',
        ]);
    }

    public function test_incident_promotes_to_loss_event_and_both_raise_unified_issues(): void
    {
        $this->actingAs($this->actor);

        $process = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-P5-01',
            'name' => 'Wire Settlement Processing',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $this->actor->id,
            'criticality' => 'critical',
            'status' => 'active',
            'is_active' => true,
        ]);

        $activity = ProcessActivity::create([
            'organization_id' => $this->organization->id,
            'business_process_id' => $process->id,
            'code' => 'ACT-01',
            'name' => 'SWIFT Callback Verification',
            'sequence' => 1,
            'status' => 'active',
        ]);

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-P5-01',
            'title' => 'Unauthorized Wire Transfer',
            'description' => 'Risk of unauthorized wire settlement.',
            'business_unit_id' => $this->unit->id,
            'process_id' => $process->id,
            'category_id' => $this->category->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_rating' => 'Critical',
            'residual_rating' => 'High',
            'status' => 'Active',
        ]);

        $control = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-P5-01',
            'name' => 'Dual Authorization Limit Check',
            'control_type' => 'preventive',
            'status' => 'active',
        ]);

        $incident = Incident::create([
            'organization_id' => $this->organization->id,
            'incident_ref' => 'INC-2026-0001',
            'title' => 'Duplicate SWIFT instruction released',
            'description' => 'Dual control check was bypassed during peak cutoff.',
            'incident_type' => 'operational',
            'basel_event_type' => 'Execution Delivery & Process Mgmt',
            'severity' => 'High',
            'occurred_at' => now()->subDay(),
            'detected_at' => now(),
            'reported_at' => now(),
            'reported_by' => $this->actor->id,
            'business_unit_id' => $this->unit->id,
            'process_id' => $process->id,
            'process_activity_id' => $activity->id,
            'control_id' => $control->id,
            'status' => 'Reported',
            'gross_loss_minor' => 500000,
            'recovery_minor' => 100000,
            'net_loss_minor' => 400000,
            'currency' => 'NGN',
            'near_miss' => false,
            'risk_ids' => [$risk->id],
        ]);

        // 1. Promote Incident -> Loss Event via HTTP route
        $promoteRes = $this->post(route('risk.incidents.promote-loss-event', $incident));
        $promoteRes->assertRedirect();

        $incident->refresh();
        $this->assertNotNull($incident->linked_loss_event_id);

        $lossEvent = LossEvent::findOrFail($incident->linked_loss_event_id);
        $this->assertSame($process->id, $lossEvent->process_id);
        $this->assertSame($activity->id, $lossEvent->process_activity_id);
        $this->assertSame($control->id, $lossEvent->control_id);
        $this->assertSame($risk->id, $lossEvent->risk_register_id);
        $this->assertSame($incident->id, $lossEvent->incident_id);
        $this->assertSame(500000, (int) $lossEvent->gross_loss_amount_kobo);
        $this->assertTrue($lossEvent->mappedRisks()->where('risks.id', $risk->id)->exists());

        // Idempotency: promoting again returns the same LossEvent
        $sameLossEvent = app(RiskEventUnificationService::class)->promoteIncidentToLossEvent($incident, $this->actor);
        $this->assertSame($lossEvent->id, $sameLossEvent->id);

        // 2. Raise unified Issue from Incident via HTTP route
        $incIssueRes = $this->post(route('risk.incidents.issues.store', $incident));
        $incIssueRes->assertRedirect();

        $incident->refresh();
        $incIssue = Issue::findOrFail($incident->linked_issue_id);
        $this->assertSame('incident', $incIssue->source_module);
        $this->assertSame($incident->id, (int) $incIssue->source_record_id);
        $this->assertSame($process->id, (int) $incIssue->process_id);
        $this->assertSame($activity->id, (int) $incIssue->process_activity_id);
        $this->assertSame($control->id, (int) $incIssue->control_id);
        $this->assertSame('HIGH', $incIssue->priority);

        // 3. Raise unified Issue from Loss Event via HTTP route
        $leIssueRes = $this->post(route('risk.loss-events.issues.store', $lossEvent));
        $leIssueRes->assertRedirect();

        $lossEvent->refresh();
        $leIssue = Issue::findOrFail($lossEvent->linked_issue_id);
        $this->assertSame('loss_event', $leIssue->source_module);
        $this->assertSame($lossEvent->id, (int) $leIssue->source_record_id);
        $this->assertSame($process->id, (int) $leIssue->process_id);
        $this->assertSame($control->id, (int) $leIssue->control_id);
    }

    public function test_process_coverage_analytics_flags_blind_spots_and_aggregates_unified_events(): void
    {
        $this->actingAs($this->actor);

        // Process A: Critical, has high uncontrolled risk, 0 KRIs -> uncontrolled_high_risk + unmonitored_critical
        $procA = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-P5-A',
            'name' => 'Core Lending Disbursement',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $this->actor->id,
            'criticality' => 'critical',
            'status' => 'active',
            'is_active' => true,
        ]);

        // Process B: Medium, 0 risks, 0 RCSA -> unassessed
        $procB = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-P5-B',
            'name' => 'Archival & Records Storage',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $this->actor->id,
            'criticality' => 'medium',
            'status' => 'active',
            'is_active' => true,
        ]);

        // Process C: Critical, has controlled risk + KRI -> 0 blind spots
        $procC = BusinessProcess::create([
            'organization_id' => $this->organization->id,
            'code' => 'PROC-P5-C',
            'name' => 'Treasury FX Settlement',
            'business_unit_id' => $this->unit->id,
            'owner_id' => $this->actor->id,
            'criticality' => 'critical',
            'status' => 'active',
            'is_active' => true,
        ]);

        // High uncontrolled risk on Process A
        $riskA = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-P5-A',
            'title' => 'Fraudulent Loan Disbursement',
            'description' => 'Risk of fraudulent disbursement.',
            'business_unit_id' => $this->unit->id,
            'process_id' => $procA->id,
            'category_id' => $this->category->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_rating' => 'Critical',
            'residual_rating' => 'High',
            'status' => 'Active',
        ]);

        // Controlled risk + KRI on Process C
        $riskC = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-P5-C',
            'title' => 'FX Settlement Fail',
            'description' => 'Risk of FX settlement failure.',
            'business_unit_id' => $this->unit->id,
            'process_id' => $procC->id,
            'category_id' => $this->category->id,
            'risk_owner_id' => $this->actor->id,
            'inherent_rating' => 'High',
            'residual_rating' => 'Low',
            'status' => 'Active',
        ]);

        $controlC = Control::create([
            'organization_id' => $this->organization->id,
            'control_code' => 'CTL-P5-C',
            'name' => 'Automated CLS Matching',
            'control_type' => 'preventive',
            'status' => 'active',
        ]);

        DB::table('risk_control_mapping')->insert([
            'risk_id' => $riskC->id,
            'control_id' => $controlC->id,
            'mapping_rationale' => 'Primary preventive control for FX settlement fail.',
        ]);

        DB::table('control_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'control_id' => $controlC->id,
            'business_process_id' => $procC->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $kriC = KeyRiskIndicator::create([
            'organization_id' => $this->organization->id,
            'kri_code' => 'KRI-P5-C',
            'name' => 'Unmatched FX Trades > 24h',
            'risk_id' => $riskC->id,
            'business_unit_id' => $this->unit->id,
            'measurement_frequency' => 'daily',
            'current_status' => 'red',
            'status' => 'active',
            'lifecycle_status' => 'active',
        ]);

        DB::table('kri_process_mappings')->insert([
            'organization_id' => $this->organization->id,
            'kri_id' => $kriC->id,
            'business_process_id' => $procC->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Record a Loss Event + Near Miss + Incident on Process A
        LossEvent::create([
            'organization_id' => $this->organization->id,
            'event_reference' => 'LE-2026-0001',
            'title' => 'Disbursement Overpayment',
            'description' => 'Manual entry error caused overpayment.',
            'date_of_loss' => now()->toDateString(),
            'date_discovered' => now()->toDateString(),
            'date_reported' => now()->toDateString(),
            'business_unit_id' => $this->unit->id,
            'process_id' => $procA->id,
            'risk_register_id' => $riskA->id,
            'basel_l1_category' => 'EXECUTION_DELIVERY',
            'basel_l2_category' => 'EXECUTION_DELIVERY',
            'cbn_risk_category' => 'OTHER',
            'loss_category' => 'actual_loss',
            'gross_loss_amount_kobo' => 250000,
            'insurance_recovery_kobo' => 50000,
            'other_recovery_kobo' => 0,
            'event_severity' => 'MAJOR',
            'is_near_miss' => false,
            'current_status' => 'REPORTED',
            'created_by' => $this->actor->id,
        ]);

        LossEvent::create([
            'organization_id' => $this->organization->id,
            'event_reference' => 'LE-2026-0002',
            'title' => 'Caught Duplicate Disbursement',
            'description' => 'Intercepted before release.',
            'date_of_loss' => now()->toDateString(),
            'date_discovered' => now()->toDateString(),
            'date_reported' => now()->toDateString(),
            'business_unit_id' => $this->unit->id,
            'process_id' => $procA->id,
            'basel_l1_category' => 'EXECUTION_DELIVERY',
            'basel_l2_category' => 'EXECUTION_DELIVERY',
            'cbn_risk_category' => 'OTHER',
            'loss_category' => 'near_miss',
            'gross_loss_amount_kobo' => 0,
            'event_severity' => 'MINOR',
            'is_near_miss' => true,
            'current_status' => 'REPORTED',
            'created_by' => $this->actor->id,
        ]);

        Incident::create([
            'organization_id' => $this->organization->id,
            'incident_ref' => 'INC-2026-0009',
            'title' => 'Core Lending API Timeout',
            'incident_type' => 'operational',
            'severity' => 'Medium',
            'occurred_at' => now(),
            'detected_at' => now(),
            'reported_at' => now(),
            'reported_by' => $this->actor->id,
            'business_unit_id' => $this->unit->id,
            'process_id' => $procA->id,
            'status' => 'Reported',
            'net_loss_minor' => 100000,
            'currency' => 'NGN',
        ]);

        $analytics = app(ProcessCoverageAnalyticsService::class)->coverageMatrix($this->organization->id);

        $byCode = collect($analytics['matrix'])->keyBy('code');

        $rowA = $byCode->get('PROC-P5-A');
        $this->assertNotNull($rowA);
        $this->assertContains('uncontrolled_high_risk', $rowA['blind_spots']);
        $this->assertContains('unmonitored_critical', $rowA['blind_spots']);
        $this->assertSame(1, $rowA['uncontrolled_high_risks_count']);
        $this->assertSame(3, $rowA['events_count']);
        $this->assertSame(300000, $rowA['total_net_loss_minor']); // 200k net loss + 100k incident

        $rowB = $byCode->get('PROC-P5-B');
        $this->assertNotNull($rowB);
        $this->assertContains('unassessed', $rowB['blind_spots']);
        $this->assertSame(0, $rowB['coverage_score']);

        $rowC = $byCode->get('PROC-P5-C');
        $this->assertNotNull($rowC);
        $this->assertSame([], $rowC['blind_spots']);
        $this->assertSame(1, $rowC['breaching_kris_count']);
        $this->assertSame(75, $rowC['coverage_score']); // risks + controls + kris (no RCSA yet)

        $this->assertGreaterThanOrEqual(1, $analytics['summary']['unassessed_processes_count']);
        $this->assertGreaterThanOrEqual(1, $analytics['summary']['uncontrolled_high_risk_processes_count']);
        $this->assertGreaterThanOrEqual(1, $analytics['summary']['unmonitored_critical_processes_count']);

        // Verify Processes/Dashboard and Processes/Show render cleanly with Phase 5 props
        $this->get(route('risk.processes.dashboard'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Processes/Dashboard')
                ->has('coverageAnalytics.summary')
                ->has('coverageAnalytics.matrix')
            );

        $this->get(route('risk.processes.show', $procA))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Processes/Show')
                ->where('riskEventsSummary.total', 3)
                ->where('riskEventsSummary.loss_events', 1)
                ->where('riskEventsSummary.near_misses', 1)
                ->where('riskEventsSummary.incidents', 1)
                ->where('linkedCounts.events', 3)
            );
    }
}
