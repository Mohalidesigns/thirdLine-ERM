<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\IssueRemediationAction;
use App\Models\Rcsa\RcsaActionPlan;
use App\Models\Rcsa\RcsaAssessmentLine;
use App\Models\Risk;
use App\Models\User;
use App\Services\Issues\IssueDashboardService;
use App\Services\Rcsa\RcsaProcessInitiationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Rcsa\CycleTestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

class ProcessDrivenErmPhase3Test extends CycleTestCase
{
    public function test_can_create_and_link_issue_directly_from_rcsa_assessment_line(): void
    {
        $this->grant([
            'rcsa_assessment.view',
            'rcsa_assessment.complete',
            'issue.view',
            'issue.create',
            'issue.edit',
        ]);

        $risk = Risk::create([
            'organization_id' => $this->organization->id,
            'risk_code' => 'RSK-P3-001',
            'title' => 'Account takeover via weak KYC',
            'description' => 'Weak KYC checks during customer onboarding.',
            'category_id' => $this->category->id,
            'business_unit_id' => $this->retail->id,
            'process_id' => $this->onboarding->id,
            'inherent_likelihood' => 4,
            'inherent_impact' => 4,
            'residual_likelihood' => 3,
            'residual_impact' => 4,
            'status' => 'active',
            'created_by' => $this->actor->id,
        ]);

        $cycle = $this->makeCycle();
        $assessment = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor, $cycle->id);

        /** @var RcsaAssessmentLine $line */
        $line = $assessment->lines()->where('risk_id', $risk->id)->firstOrFail();
        $line->forceFill(['residual_level' => 'high'])->save();

        $plan = RcsaActionPlan::create([
            'organization_id' => $this->organization->id,
            'line_id' => $line->id,
            'control_to_implement' => 'Enforce dual-document KYC verification',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(20)->toDateString(),
            'status' => RcsaActionPlan::OPEN,
        ]);

        $response = $this->actingAs($this->actor)->postJson(
            route('rcsa.assessments.lines.issues.store', [$assessment, $line]),
            ['issue_category' => 'Control Weakness']
        );

        $response->assertCreated();
        $issueId = $response->json('issue_id');

        $issue = Issue::findOrFail($issueId);
        $this->assertSame('rcsa', $issue->source_module);
        $this->assertSame($line->id, $issue->source_record_id);
        $this->assertSame($assessment->id, $issue->rcsa_assessment_id);
        $this->assertSame($line->id, $issue->rcsa_assessment_line_id);
        $this->assertSame($this->onboarding->id, $issue->process_id);
        $this->assertSame($risk->id, $issue->risk_register_id);
        $this->assertSame('high', $issue->priority);

        // Existing unlinked RCSA action plan on the line is automatically linked to the Issue
        $this->assertSame($issue->id, $plan->fresh()->issue_id);

        // Linking an existing Issue also populates traceability fields
        $existingIssue = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-P3-EXIST-1',
            'title' => 'Existing audit finding',
            'description' => 'Related audit observation.',
            'issue_source' => 'audit',
            'issue_category' => 'Control Weakness',
            'priority' => 'medium',
            'issue_status' => 'OPEN',
            'business_unit_id' => $this->retail->id,
            'created_by' => $this->actor->id,
        ]);

        $linkResponse = $this->actingAs($this->actor)->postJson(
            route('rcsa.assessments.lines.issues.link', [$assessment, $line]),
            ['issue_id' => $existingIssue->id]
        );

        $linkResponse->assertOk();
        $existingIssue->refresh();
        $this->assertSame($assessment->id, $existingIssue->rcsa_assessment_id);
        $this->assertSame($line->id, $existingIssue->rcsa_assessment_line_id);
        $this->assertSame($this->onboarding->id, $existingIssue->process_id);
    }

    public function test_issue_remediation_action_verification_enforces_maker_checker_sod(): void
    {
        $this->grant(['issue.view', 'issue.edit', 'issue.close']);

        $checker = User::factory()->create([
            'organization_id' => $this->organization->id,
            'is_active' => true,
        ]);
        Permission::findOrCreate('issue.close', 'web');
        $checker->givePermissionTo('issue.close');

        $issue = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-P3-SOD-1',
            'title' => 'Maker-checker test issue',
            'description' => 'Testing remediation action verification SoD.',
            'issue_source' => 'self_identified',
            'issue_category' => 'Process Deficiency',
            'priority' => 'high',
            'issue_status' => 'IN_PROGRESS',
            'business_unit_id' => $this->retail->id,
            'created_by' => $this->actor->id,
        ]);

        $action = IssueRemediationAction::create([
            'issue_id' => $issue->id,
            'action_number' => 1,
            'description' => 'Implement automated reconciliation check',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(10)->toDateString(),
            'status' => 'pending',
        ]);

        // Maker completes the action
        $this->actingAs($this->actor)
            ->patch(route('risk.issues.complete-action', [$issue, $action]), [
                'completion_notes' => 'Deployed reconciliation job to production.',
            ])
            ->assertRedirect();

        $action->refresh();
        $this->assertSame('completed', $action->status);
        $this->assertSame($this->actor->id, $action->completed_by);

        // Maker attempting to self-verify is blocked (403 Forbidden by IssuePolicy::verifyAction)
        $this->actingAs($this->actor)
            ->post(route('risk.issues.verify-action', [$issue, $action]), [
                'verification_notes' => 'Self-verifying my own work',
            ])
            ->assertForbidden();

        $this->assertNull($action->fresh()->verified_at);

        // Independent checker with issue.close succeeds
        $this->actingAs($checker)
            ->post(route('risk.issues.verify-action', [$issue, $action]), [
                'verification_notes' => 'Reviewed production logs and reconciliation output.',
            ])
            ->assertRedirect();

        $action->refresh();
        $this->assertSame($checker->id, $action->verified_by);
        $this->assertNotNull($action->verified_at);
        $this->assertSame('Reviewed production logs and reconciliation output.', $action->verification_notes);
    }

    public function test_rcsa_action_plan_supports_evidence_file_upload_and_download(): void
    {
        Storage::fake('local');

        $this->grant(['rcsa_actionplan.view', 'rcsa_actionplan.update']);

        $this->publishedRisk(['business_unit_id' => $this->retail->id, 'process_id' => $this->onboarding->id]);
        $cycle = $this->makeCycle();
        $assessment = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor, $cycle->id);
        $line = $assessment->lines()->firstOrFail();

        $plan = RcsaActionPlan::create([
            'organization_id' => $this->organization->id,
            'line_id' => $line->id,
            'control_to_implement' => 'Upload signed SOP approval memo',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(14)->toDateString(),
            'status' => RcsaActionPlan::IN_PROGRESS,
        ]);

        $file = UploadedFile::fake()->create('sop-approval.pdf', 120, 'application/pdf');

        $upload = $this->actingAs($this->actor)->postJson(
            route('rcsa.action-plans.evidence.store', $plan),
            ['file' => $file]
        );

        $upload->assertCreated();
        $evidenceId = $upload->json('evidence.id');
        $storagePath = $upload->json('evidence.storage_path');

        Storage::disk('local')->assertExists($storagePath);

        $plan->refresh();
        $this->assertCount(1, $plan->evidence_attachments);
        $this->assertSame('sop-approval.pdf', $plan->evidence_attachments[0]['file_name']);

        $download = $this->actingAs($this->actor)->get(
            route('rcsa.action-plans.evidence.download', [$plan, $evidenceId])
        );

        $download->assertOk();
    }

    public function test_unified_dashboard_aggregates_issue_remediation_actions_and_rcsa_action_plans(): void
    {
        $this->grant(['issue.view']);
        TenantContext::set($this->organization->id);

        $issue = Issue::create([
            'organization_id' => $this->organization->id,
            'issue_reference' => 'ISS-P3-UNI-1',
            'title' => 'Unified dashboard test issue',
            'description' => 'Aggregation check.',
            'issue_source' => 'audit',
            'issue_category' => 'Control Weakness',
            'priority' => 'high',
            'issue_status' => 'IN_PROGRESS',
            'business_unit_id' => $this->retail->id,
            'created_by' => $this->actor->id,
        ]);

        // 1 overdue open IssueRemediationAction + 1 completed unverified IssueRemediationAction
        IssueRemediationAction::create([
            'issue_id' => $issue->id,
            'action_number' => 1,
            'description' => 'Overdue issue action',
            'owner_id' => $this->actor->id,
            'target_date' => now()->subDays(5)->toDateString(),
            'status' => 'pending',
        ]);
        IssueRemediationAction::create([
            'issue_id' => $issue->id,
            'action_number' => 2,
            'description' => 'Completed unverified issue action',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(5)->toDateString(),
            'status' => 'completed',
            'actual_close_date' => now()->toDateString(),
            'completed_by' => $this->actor->id,
        ]);

        // 1 open RCSA action plan + 1 verified closed RCSA action plan
        $this->publishedRisk(['business_unit_id' => $this->retail->id, 'process_id' => $this->onboarding->id]);
        $cycle = $this->makeCycle();
        $line = app(RcsaProcessInitiationService::class)
            ->initiateForProcess($this->onboarding, $this->actor, $cycle->id)
            ->lines()
            ->firstOrFail();

        RcsaActionPlan::create([
            'organization_id' => $this->organization->id,
            'line_id' => $line->id,
            'control_to_implement' => 'Open RCSA plan',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(10)->toDateString(),
            'status' => RcsaActionPlan::OPEN,
        ]);
        RcsaActionPlan::create([
            'organization_id' => $this->organization->id,
            'line_id' => $line->id,
            'control_to_implement' => 'Verified RCSA plan',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(15)->toDateString(),
            'status' => RcsaActionPlan::CLOSED,
            'verified_by' => $this->actor->id,
            'verified_at' => now(),
        ]);

        $summary = app(IssueDashboardService::class)->unifiedActionPlanSummary();

        $this->assertSame(4, $summary['total']);
        $this->assertSame(2, $summary['open']);
        $this->assertSame(1, $summary['overdue']);
        $this->assertSame(2, $summary['completed']);
        $this->assertSame(1, $summary['verified']);
        $this->assertSame(1, $summary['pending_verification']);
        $this->assertSame(2, $summary['breakdown']['issue_actions']['total']);
        $this->assertSame(2, $summary['breakdown']['rcsa_plans']['total']);

        // Dashboard Inertia response includes actionPlansSummary
        $this->actingAs($this->actor)
            ->get(route('risk.issues.dashboard'))
            ->assertOk();
    }
}
