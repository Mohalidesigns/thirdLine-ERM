<?php

namespace Tests\Feature;

use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Control;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\KriReadingRevision;
use App\Models\MeasureBreach;
use App\Models\Risk;
use App\Models\User;
use App\Services\Kri\KriGovernanceService;
use App\Services\Kri\KriService;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Kri\KriTestCase;

class ProcessDrivenErmPhaseFTest extends KriTestCase
{
    private User $checker;

    protected function setUp(): void
    {
        parent::setUp();

        $perms = [
            'kri.view',
            'kri.create',
            'kri.edit',
            'kri.record_measurement',
            'kri.acknowledge_breach',
            'issue.view',
            'issue.edit',
            'rcsa_assessment.view',
            'rcsa_assessment.complete',
        ];

        foreach ($perms as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->actor->givePermissionTo($perms);

        $this->checker = User::create([
            'organization_id' => $this->actor->organization_id,
            'name' => 'Phase F Checker',
            'email' => 'phasef-checker-'.uniqid().'@example.test',
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $this->checker->givePermissionTo($perms);
    }

    private function createTestRisk(string $code, string $title): Risk
    {
        return Risk::create([
            'organization_id' => $this->actor->organization_id,
            'category_id' => $this->risk->category_id,
            'risk_code' => $code,
            'title' => $title,
            'description' => $title,
            'inherent_likelihood' => 3,
            'inherent_impact' => 4,
            'inherent_score' => 12,
            'residual_likelihood' => 2,
            'residual_impact' => 3,
            'residual_score' => 6,
            'status' => 'active',
            'review_required' => false,
            'created_by' => $this->actor->id,
        ]);
    }

    public function test_mn_risk_process_control_mapping_sync_persists_all_pivots(): void
    {
        $orgId = (int) $this->actor->organization_id;
        $riskA = $this->createTestRisk('RSK-PHF-01', 'Settlement Failure Risk');
        $riskB = $this->createTestRisk('RSK-PHF-02', 'Liquidity Cutoff Risk');

        $process = BusinessProcess::create([
            'organization_id' => $orgId,
            'code' => 'BP-PHF-01',
            'name' => 'Wire Settlement Process',
            'status' => 'active',
        ]);

        $control = Control::create([
            'organization_id' => $orgId,
            'control_code' => 'CTL-PHF-01',
            'name' => 'Dual Wire Authorization',
            'control_type' => 'preventive',
            'status' => 'active',
        ]);

        $this->actingAs($this->actor)
            ->put(route('risk.kri.mappings.sync', $this->kri), [
                'risk_ids' => [$riskA->id, $riskB->id],
                'process_ids' => [$process->id],
                'control_ids' => [$control->id],
            ])
            ->assertRedirect();

        $this->kri->refresh();
        $this->assertEqualsCanonicalizing([$riskA->id, $riskB->id], $this->kri->risks()->pluck('risks.id')->all());
        $this->assertSame([$process->id], $this->kri->processes()->pluck('business_processes.id')->all());
        $this->assertSame([$control->id], $this->kri->controls()->pluck('controls.id')->all());
    }

    public function test_maker_checker_sod_for_kri_definition_approval_and_reading_validation(): void
    {
        $this->kri->forceFill([
            'approval_status' => KeyRiskIndicator::APPROVAL_PENDING,
            'created_by' => $this->actor->id,
        ])->save();

        // Maker cannot approve own KRI definition
        $this->actingAs($this->actor)
            ->post(route('risk.kri.approval.decide', $this->kri), [
                'decision' => 'approved',
                'notes' => 'Self-approving',
            ])
            ->assertForbidden();

        // Independent checker can approve
        $this->actingAs($this->checker)
            ->post(route('risk.kri.approval.decide', $this->kri), [
                'decision' => 'approved',
                'notes' => 'Formula and thresholds verified',
            ])
            ->assertRedirect();

        $this->kri->refresh();
        $this->assertSame(KeyRiskIndicator::APPROVAL_APPROVED, $this->kri->approval_status);
        $this->assertSame($this->checker->id, $this->kri->approved_by);

        // Record a measurement -> creates revision #1 entered_by actor
        app(KriService::class)->recordMeasurement($this->kri, [
            'measurement_date' => now()->toDateString(),
            'value' => 2.5,
            'notes' => 'Monthly batch reading',
        ], $this->actor->id);

        $revision = KriReadingRevision::query()->where('kri_id', $this->kri->id)->orderByDesc('id')->firstOrFail();
        $this->assertSame(KriReadingRevision::VALIDATION_PENDING, $revision->validation_status);

        // Maker cannot validate own reading
        $this->actingAs($this->actor)
            ->post(route('risk.kri.revisions.validate', [$this->kri, $revision]), [
                'decision' => 'validated',
            ])
            ->assertForbidden();

        // Checker validates reading; value remains immutable
        $this->actingAs($this->checker)
            ->post(route('risk.kri.revisions.validate', [$this->kri, $revision]), [
                'decision' => 'validated',
                'notes' => 'Reconciled with settlement report',
            ])
            ->assertRedirect();

        $revision->refresh();
        $this->assertSame(KriReadingRevision::VALIDATION_VALIDATED, $revision->validation_status);
        $this->assertSame($this->checker->id, $revision->validated_by);
        $this->assertEquals(2.5, (float) $revision->value);
    }

    public function test_breach_disposition_and_linking_to_existing_issue_does_not_deactivate_kri(): void
    {
        $orgId = (int) $this->actor->organization_id;

        // Record red reading (green max=10, red min=50 on KriTestCase)
        $result = app(KriService::class)->recordMeasurement($this->kri, [
            'measurement_date' => now()->toDateString(),
            'value' => 75.0,
            'notes' => 'Red breach reading',
        ], $this->actor->id);

        /** @var MeasureBreach $breach */
        $breach = $result['breach'];
        $this->assertNotNull($breach);

        // 1. Document investigation disposition
        $this->actingAs($this->checker)
            ->post(route('risk.kri.breaches.disposition', $breach), [
                'disposition' => 'under_investigation',
                'notes' => 'Investigating upstream payment gateway latency',
            ])
            ->assertRedirect();

        $breach->refresh();
        $this->assertSame('under_investigation', $breach->disposition);
        $this->assertSame('acknowledged', $breach->status);

        // 2. Link breach to an EXISTING Issue (no duplicate issue created)
        $existingIssue = Issue::create([
            'organization_id' => $orgId,
            'issue_reference' => 'ISS-PHF-001',
            'title' => 'Existing Payment Gateway Latency Issue',
            'description' => 'Pre-existing open issue',
            'issue_source' => 'internal_audit',
            'issue_category' => 'Process Gap',
            'severity' => 'high',
            'priority' => 'high',
            'issue_status' => 'OPEN',
            'responsible_owner_id' => $this->actor->id,
            'created_by' => $this->actor->id,
        ]);

        $issueCountBefore = Issue::withoutGlobalScopes()->where('organization_id', $orgId)->count();

        $this->actingAs($this->checker)
            ->post(route('risk.kri.breaches.link-issue', $breach), [
                'issue_id' => $existingIssue->id,
                'notes' => 'Same root cause as existing gateway issue',
            ])
            ->assertRedirect();

        $breach->refresh();
        $this->assertSame($existingIssue->id, $breach->linked_issue_id);
        $this->assertSame('issue_linked', $breach->disposition);
        $this->assertSame($issueCountBefore, Issue::withoutGlobalScopes()->where('organization_id', $orgId)->count());

        // Closing the linked issue must NOT deactivate the KRI
        $existingIssue->forceFill(['issue_status' => 'CLOSED'])->save();
        $this->kri->refresh();
        $this->assertTrue((bool) $this->kri->is_active);
    }

    public function test_breach_triggers_rcsa_reassessment_and_surfaces_kri_signals_in_rcsa(): void
    {
        $orgId = (int) $this->actor->organization_id;

        $unit = BusinessUnit::query()->where('organization_id', $orgId)->first()
            ?? BusinessUnit::create([
                'organization_id' => $orgId,
                'code' => 'BU-PHF-01',
                'name' => 'Treasury Operations',
                'is_active' => true,
            ]);

        $process = BusinessProcess::create([
            'organization_id' => $orgId,
            'business_unit_id' => $unit->id,
            'code' => 'BP-PHF-RCSA',
            'name' => 'Treasury Clearing Process',
            'status' => 'active',
        ]);

        $risk = $this->createTestRisk('RSK-PHF-RCSA', 'Clearing Failure Risk');
        $risk->processes()->sync([$process->id => ['organization_id' => $orgId]]);

        app(KriGovernanceService::class)->syncMappings($this->kri, [$process->id], [], $this->actor, [$risk->id]);

        // Record red reading (>= 50 red_threshold_min) -> raises red breach
        $result = app(KriService::class)->recordMeasurement($this->kri, [
            'measurement_date' => now()->toDateString(),
            'value' => 75.0,
            'notes' => 'Material breach requiring RCSA reassessment',
        ], $this->actor->id);

        /** @var MeasureBreach $breach */
        $breach = $result['breach'];
        $this->assertNotNull($breach);

        $this->actingAs($this->checker)
            ->post(route('risk.kri.breaches.trigger-reassessment', $breach), [
                'reason' => 'Sustained red breach exceeds risk appetite',
            ])
            ->assertRedirect();

        $risk->refresh();
        $breach->refresh();

        $this->assertTrue((bool) $risk->review_required);
        $this->assertSame('reassessment_triggered', $breach->disposition);
        $this->assertNotNull($breach->reassessment_triggered_at);
        $this->assertNotNull($breach->triggered_rcsa_assessment_id);

        // Verify live KRI monitoring signals resolve for the triggered RCSA assessment
        $assessment = $breach->triggeredRcsaAssessment;
        $this->assertNotNull($assessment);

        $signals = app(KriGovernanceService::class)->signalsForRcsaAssessment($assessment);
        $this->assertSame(1, $signals['total']);
        $this->assertSame(1, $signals['red']);
        $this->assertGreaterThanOrEqual(1, $signals['open_breaches']);
        $this->assertSame($this->kri->kri_code, $signals['items'][0]['code']);
    }
}
