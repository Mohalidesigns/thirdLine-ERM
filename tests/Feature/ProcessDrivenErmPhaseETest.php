<?php

namespace Tests\Feature;

use App\Models\Issue;
use App\Models\IssueActionTask;
use App\Models\IssueEscalationLog;
use App\Models\IssueRemediationAction;
use App\Models\User;
use App\Services\IssueEscalationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Tests\Feature\Process\ProcessTestCase;

class ProcessDrivenErmPhaseETest extends ProcessTestCase
{
    private User $checker;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['issue.view', 'issue.create', 'issue.edit', 'issue.close', 'issue.escalate'] as $perm) {
            Permission::findOrCreate($perm, 'web');
        }

        $this->actor->givePermissionTo(['issue.view', 'issue.create', 'issue.edit', 'issue.close', 'issue.escalate']);

        $this->checker = User::factory()->create([
            'organization_id' => $this->actor->organization_id,
            'is_active' => true,
        ]);
        $this->checker->givePermissionTo(['issue.view', 'issue.edit', 'issue.close', 'issue.escalate']);
    }

    private function createOpenIssue(array $overrides = []): Issue
    {
        return Issue::create(array_merge([
            'organization_id' => $this->actor->organization_id,
            'issue_reference' => 'ISS-PE-'.uniqid(),
            'title' => 'Control gap in wire settlement',
            'description' => 'Maker-checker bypass observed on high-value transfers.',
            'issue_source' => 'risk_assessment',
            'source_module' => 'rcsa',
            'issue_category' => 'Control Weakness',
            'priority' => 'high',
            'issue_status' => 'IN_PROGRESS',
            'responsible_owner_id' => $this->actor->id,
            'remediation_due_date' => now()->addDays(14)->toDateString(),
            'current_escalation_level' => 0,
            'created_by' => $this->actor->id,
        ], $overrides));
    }

    public function test_action_plan_approval_enforces_maker_checker_sod_and_supports_milestones_tasks(): void
    {
        $issue = $this->createOpenIssue();

        // Maker adds two remediation action plans (#35: multiple plans per issue)
        $this->actingAs($this->actor)
            ->post(route('risk.issues.add-action', $issue), [
                'description' => 'Enforce dual-control threshold in core banking',
                'owner_id' => $this->actor->id,
                'target_date' => now()->addDays(10)->toDateString(),
            ])
            ->assertRedirect();

        $this->actingAs($this->actor)
            ->post(route('risk.issues.add-action', $issue), [
                'description' => 'Retrain settlement operations officers',
                'owner_id' => $this->actor->id,
                'target_date' => now()->addDays(12)->toDateString(),
            ])
            ->assertRedirect();

        $actions = IssueRemediationAction::where('issue_id', $issue->id)->orderBy('action_number')->get();
        $this->assertCount(2, $actions);
        $this->assertSame('pending_approval', $actions[0]->approval_status);
        $this->assertSame($this->actor->id, $actions[0]->proposed_by);

        // Maker cannot approve their own action plan (SoD)
        $this->actingAs($this->actor)
            ->post(route('risk.issues.approve-action', [$issue, $actions[0]]), [
                'approval_notes' => 'Self-approved',
            ])
            ->assertForbidden();

        // Independent checker approves the action plan
        $this->actingAs($this->checker)
            ->post(route('risk.issues.approve-action', [$issue, $actions[0]]), [
                'approval_notes' => 'Scope and timeline look solid.',
            ])
            ->assertRedirect();

        $actions[0]->refresh();
        $this->assertTrue($actions[0]->isApproved());
        $this->assertSame($this->checker->id, $actions[0]->approved_by);

        // Add and complete a structured milestone task under action #1 (#36)
        $this->actingAs($this->actor)
            ->post(route('risk.issues.action-tasks.store', [$issue, $actions[0]]), [
                'title' => 'Configure dual-control rule in UAT',
                'milestone_label' => 'M1: Configuration',
                'responsible_user_id' => $this->actor->id,
                'due_date' => now()->addDays(5)->toDateString(),
            ])
            ->assertRedirect();

        $task = IssueActionTask::where('issue_remediation_action_id', $actions[0]->id)->firstOrFail();
        $this->assertSame('pending', $task->status);
        $this->assertSame('M1: Configuration', $task->milestone_label);

        $this->actingAs($this->actor)
            ->patch(route('risk.issues.action-tasks.complete', [$issue, $actions[0], $task]), [
                'completion_notes' => 'UAT rule validated with screenshot.',
            ])
            ->assertRedirect();

        $task->refresh();
        $this->assertSame('completed', $task->status);
        $this->assertSame($this->actor->id, $task->completed_by);
        $this->assertNotNull($task->completed_at);
    }

    public function test_independent_validation_blocks_closure_until_all_actions_are_completed_and_verified(): void
    {
        $issue = $this->createOpenIssue();

        $action = IssueRemediationAction::create([
            'issue_id' => $issue->id,
            'action_number' => 1,
            'description' => 'Deploy dual-control patch',
            'owner_id' => $this->actor->id,
            'target_date' => now()->addDays(7)->toDateString(),
            'status' => 'pending',
            'approval_status' => 'approved',
            'proposed_by' => $this->actor->id,
            'approved_by' => $this->checker->id,
            'approved_at' => now(),
        ]);

        // Request closure while action is still pending
        $this->actingAs($this->actor)
            ->post(route('risk.issues.request-closure', $issue), [
                'closure_justification' => 'Patch deployed.',
            ])
            ->assertRedirect();

        $issue->refresh();
        $this->assertSame('PENDING_CLOSURE', $issue->issue_status);

        // Independent checker tries to approve closure -> blocked because action is unverified (#38)
        $this->actingAs($this->checker)
            ->post(route('risk.issues.approve-closure', $issue))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->assertSame('PENDING_CLOSURE', $issue->refresh()->issue_status);

        // Complete the action as maker, then verify as independent checker
        $this->actingAs($this->actor)
            ->patch(route('risk.issues.complete-action', [$issue, $action]), [
                'completion_notes' => 'Deployed to prod.',
            ])
            ->assertRedirect();

        $this->actingAs($this->checker)
            ->post(route('risk.issues.verify-action', [$issue, $action]), [
                'verification_notes' => 'Independently tested in production.',
            ])
            ->assertRedirect();

        // Now closure approval succeeds
        $this->actingAs($this->checker)
            ->post(route('risk.issues.approve-closure', $issue), [
                'comments' => 'All actions independently verified.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('CLOSED', $issue->refresh()->issue_status);
    }

    public function test_remediation_evidence_upload_and_formal_reopen_mechanism(): void
    {
        Storage::fake('local');

        $issue = $this->createOpenIssue([
            'issue_status' => 'CLOSED',
            'closed_at' => now(),
            'closed_by' => $this->checker->id,
            'actual_close_date' => now()->toDateString(),
        ]);

        // Upload remediation evidence (#37)
        $file = UploadedFile::fake()->create('remediation-proof.pdf', 120, 'application/pdf');
        $this->actingAs($this->actor)
            ->post(route('risk.issues.upload-attachment', $issue), [
                'file' => $file,
                'document_type' => 'remediation_proof',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('issue_attachments', [
            'issue_id' => $issue->id,
            'file_name' => 'remediation-proof.pdf',
        ]);

        // Reopen closed issue when remediation proves ineffective (#40)
        $this->actingAs($this->checker)
            ->post(route('risk.issues.reopen', $issue), [
                'reopen_reason' => 'Follow-up sample test found 2 unapproved transfers.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $issue->refresh();
        $this->assertSame('REOPENED', $issue->issue_status);
        $this->assertSame(1, $issue->reopen_count);
        $this->assertSame($this->checker->id, $issue->reopened_by);
        $this->assertNotNull($issue->reopened_at);
        $this->assertSame('Follow-up sample test found 2 unapproved transfers.', $issue->reopen_reason);
        $this->assertNull($issue->closed_at);
        $this->assertNull($issue->actual_close_date);
    }

    public function test_overdue_and_high_priority_owner_notifications_and_manual_escalation(): void
    {
        $overdueIssue = $this->createOpenIssue([
            'priority' => 'medium',
            'remediation_due_date' => now()->subDays(5)->toDateString(),
        ]);

        $highPriorityIssue = $this->createOpenIssue([
            'priority' => 'critical',
            'remediation_due_date' => now()->addDays(10)->toDateString(),
        ]);

        $service = app(IssueEscalationService::class);
        $notifiedCount = $service->notifyOwnersOfOverdueAndHighPriority($this->actor->organization_id);

        $this->assertGreaterThanOrEqual(2, $notifiedCount);
        $this->assertTrue(
            DB::table('notifications_log')
                ->where('organization_id', $this->actor->organization_id)
                ->where('user_id', $this->actor->id)
                ->where('type', 'issue_owner_reminder')
                ->exists()
        );

        // Manual escalation endpoint (#39)
        $this->actingAs($this->checker)
            ->post(route('risk.issues.escalate', $overdueIssue), [
                'reason' => 'No remediation progress after 5 days overdue.',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $overdueIssue->refresh();
        $this->assertSame(1, (int) $overdueIssue->current_escalation_level);
        $this->assertTrue(
            IssueEscalationLog::where('issue_id', $overdueIssue->id)
                ->where('is_auto', false)
                ->where('escalation_level', 1)
                ->exists()
        );
    }
}
