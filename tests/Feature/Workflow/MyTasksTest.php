<?php

namespace Tests\Feature\Workflow;

use App\Enums\WorkflowTaskStatus;
use App\Models\RiskAssessment;
use App\Models\User;
use App\Services\Workflow\TaskQueryService;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CreatesDomainFixtures;
use Tests\Support\CreatesWorkflowFixtures;
use Tests\TestCase;

/**
 * WP-06 TASK 5 acceptance: one indexed query returns every open decision a
 * person owes, whatever module raised it, with overdue counts.
 *
 * Before this the answer was spread across approval_requests, four sets of
 * per-module status columns and a workflow_instances cursor with no assignee —
 * so "what do I owe" meant opening six screens and knowing which six.
 */
class MyTasksTest extends TestCase
{
    use CreatesDomainFixtures, CreatesWorkflowFixtures, RefreshDatabase;

    private WorkflowEngine $engine;

    private TaskQueryService $tasks;

    private User $riskManager;

    private User $cro;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->bootDomainFixtures();

        $this->engine = app(WorkflowEngine::class);
        $this->tasks = app(TaskQueryService::class);

        $this->riskManager = $this->makeUser('rm@example.test', 'risk-manager');
        $this->cro = $this->makeUser('cro@example.test', 'chief-risk-officer');

        $this->linearDefinition();
    }

    #[Test]
    public function a_role_offer_appears_on_every_holders_queue(): void
    {
        $this->startReview();

        $this->assertCount(1, $this->tasks->openFor($this->riskManager));
        $this->assertCount(0, $this->tasks->openFor($this->cro), 'A task offered to risk-manager is not the CRO\'s.');
    }

    #[Test]
    public function the_counters_separate_overdue_from_merely_open(): void
    {
        $onTime = $this->startReview();
        $late = $this->startReview();

        $late->openTasks()->first()->forceFill(['due_at' => now()->subDays(2)])->save();

        $counts = $this->tasks->countsFor($this->riskManager);

        $this->assertSame(2, $counts['open']);
        $this->assertSame(1, $counts['overdue']);
        $this->assertSame(0, $counts['escalated']);
    }

    #[Test]
    public function a_delegated_task_moves_between_queues(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();

        $task->forceFill(['assignee_id' => $this->riskManager->id])->save();

        $this->engine->delegate($task, $this->cro, 'Away this week.', $this->riskManager);

        $this->assertCount(0, $this->tasks->openFor($this->riskManager), 'It is off the delegator\'s list.');
        $this->assertCount(1, $this->tasks->openFor($this->cro), 'It is on the delegate\'s list.');
        $this->assertSame(1, $this->tasks->countsFor($this->cro)['delegated_to_me']);
    }

    #[Test]
    public function the_screen_lists_a_users_tasks(): void
    {
        $this->startReview();

        $this->actingAs($this->riskManager)
            ->get(route('risk.my-tasks.index'))
            ->assertOk()
            // Migration Phase 3.7: the queue is an Inertia prop.
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('tasks.data.0.name', 'Review'));
    }

    #[Test]
    public function a_user_can_decide_from_the_screen(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();

        $this->actingAs($this->riskManager)
            ->post(route('risk.my-tasks.act', $task), [
                'outcome' => 'approve',
                'comments' => 'Looks right.',
            ])
            ->assertRedirect(route('risk.my-tasks.index'));

        $this->assertSame(WorkflowTaskStatus::Completed, $task->fresh()->status);
        $this->assertSame($this->riskManager->id, $task->fresh()->completed_by);
    }

    /**
     * Anything but `reject` used to take the unconditional edge, so posting
     * "x" approved the record.
     */
    #[Test]
    public function an_outcome_that_is_not_a_decision_is_refused_and_decides_nothing(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();

        foreach (['x', 'Reject', 'rejected', 'approved', 'return', 'cancel', 'escalate', '', ['approve'], null] as $outcome) {
            $this->actingAs($this->riskManager)
                ->post(route('risk.my-tasks.act', $task), ['outcome' => $outcome])
                ->assertSessionHasErrors('outcome');

            $this->assertTrue($task->fresh()->isOpen(), 'Decided on: '.json_encode($outcome));
            $this->assertTrue($instance->fresh()->isOpen());
        }
    }

    #[Test]
    public function a_user_can_reject_from_the_screen(): void
    {
        $instance = $this->startReview();

        $this->actingAs($this->riskManager)
            ->post(route('risk.my-tasks.act', $instance->openTasks()->first()), ['outcome' => 'reject', 'comments' => 'No.'])
            ->assertRedirect(route('risk.my-tasks.index'));

        $this->assertSame('rejected', $instance->fresh()->outcome);
    }

    #[Test]
    public function authorization_runs_before_the_outcome_is_validated(): void
    {
        $task = $this->startReview()->openTasks()->first();
        $analyst = $this->makeUser('analyst-first@example.test', 'risk-analyst');

        $this->actingAs($analyst)
            ->post(route('risk.my-tasks.act', $task), ['outcome' => 'x'])
            ->assertForbidden();

        $this->assertTrue($task->fresh()->isOpen());
    }

    #[Test]
    public function the_refusal_reaches_the_screen_as_a_message_on_the_outcome_field(): void
    {
        $task = $this->startReview()->openTasks()->first();

        $this->actingAs($this->riskManager)
            ->from(route('risk.my-tasks.show', $task))
            ->post(route('risk.my-tasks.act', $task), ['outcome' => 'x'])
            ->assertRedirect(route('risk.my-tasks.show', $task))
            ->assertSessionHasErrors(['outcome' => 'The selected outcome is invalid.']);
    }

    #[Test]
    public function the_engine_refuses_an_unknown_outcome_through_the_approvals_facade_too(): void
    {
        $instance = $this->startReview();
        $subject = $instance->entity()->withoutGlobalScopes()->first();

        try {
            app(\App\Services\Workflow\ModuleApprovals::class)->decide($subject, 'x', $this->riskManager);
            $this->fail('An unknown outcome was accepted.');
        } catch (\RuntimeException) {
            // expected
        }

        $this->assertTrue($instance->openTasks()->first()->isOpen());
        $this->assertTrue($instance->fresh()->isOpen());
    }

    #[Test]
    public function the_instance_screens_other_actions_still_work_and_an_unknown_one_is_refused(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();

        $this->actingAs($this->riskManager)
            ->post(route('risk.workflows.act', $instance), ['action' => 'x'])
            ->assertSessionHasErrors('action');
        $this->assertTrue($task->fresh()->isOpen());

        $this->actingAs($this->riskManager)
            ->post(route('risk.workflows.act', $instance), ['action' => 'comment', 'comments' => 'Noted.'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('workflow_actions', ['instance_id' => $instance->id, 'action' => 'comment']);
        $this->assertTrue($instance->fresh()->isOpen());

        $this->actingAs($this->riskManager)
            ->post(route('risk.workflows.act', $instance), ['action' => 'escalate', 'comments' => 'Up.'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('workflow_actions', ['instance_id' => $instance->id, 'action' => 'escalate']);
        $this->assertTrue($instance->fresh()->isOpen());

        $approved = $this->startReview();
        $this->actingAs($this->riskManager)
            ->post(route('risk.workflows.act', $approved), ['action' => 'approve', 'comments' => 'Fine.'])
            ->assertSessionHas('success');
        $this->assertFalse($approved->fresh()->isOpen());
        $this->assertSame('approved', $approved->fresh()->outcome);
    }

    #[Test]
    public function the_instance_screen_reject_still_rejects_and_cancel_still_cancels(): void
    {
        $rejected = $this->startReview();
        $this->actingAs($this->riskManager)
            ->post(route('risk.workflows.act', $rejected), ['action' => 'reject', 'comments' => 'No.'])
            ->assertSessionHas('success');
        $this->assertSame('rejected', $rejected->fresh()->outcome);

        $cancelled = $this->startReview();
        $this->actingAs($this->riskManager)
            ->post(route('risk.workflows.act', $cancelled), ['action' => 'cancel', 'comments' => 'Withdrawn.']);
        $this->assertFalse($cancelled->fresh()->isOpen());
    }

    #[Test]
    public function a_task_closed_with_a_historical_outcome_still_renders(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();
        $task->forceFill(['outcome' => 'x', 'status' => WorkflowTaskStatus::Completed, 'completed_at' => now()])->save();

        $this->actingAs($this->riskManager)->get(route('risk.my-tasks.show', $task))->assertOk();
        $this->actingAs($this->riskManager)->get(route('risk.workflows.show-instance', $instance))->assertOk();
    }

    #[Test]
    public function a_user_the_task_is_not_offered_to_is_refused(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();

        $analyst = $this->makeUser('analyst@example.test', 'risk-analyst');

        $this->actingAs($analyst)
            ->post(route('risk.my-tasks.act', $task), ['outcome' => 'approve'])
            ->assertForbidden();

        $this->assertTrue($task->fresh()->isOpen());
    }

    #[Test]
    public function a_task_from_another_tenant_is_invisible(): void
    {
        $instance = $this->startReview();
        $task = $instance->openTasks()->first();

        $otherOrg = \ThirdLine\Platform\Tenancy\TenantContext::bypass(fn () => \App\Models\Organization::create([
            'name' => 'Other Bank PLC',
            'short_name' => 'OTHR',
            'institution_type' => 'commercial_bank',
            'sector' => 'banking',
            'is_active' => true,
        ]), 'test fixture');

        $stranger = \ThirdLine\Platform\Tenancy\TenantContext::bypass(fn () => User::create([
            'name' => 'Stranger',
            'email' => 'stranger@example.test',
            'password' => Hash::make('password'),
            'organization_id' => $otherOrg->id,
            'is_active' => true,
        ]), 'test fixture');

        $stranger->assignRole('risk-manager');

        // 404, not 403: the tenancy global scope means route model binding
        // never resolves another organization's task in the first place, so the
        // response does not even confirm that the id exists. The controller's
        // explicit 403 is the second line of defence behind it.
        $this->actingAs($stranger)
            ->get(route('risk.my-tasks.show', $task))
            ->assertNotFound();

        $this->assertCount(0, $this->tasks->openFor($stranger));
    }

    #[Test]
    public function the_workload_view_counts_open_and_overdue_per_assignee(): void
    {
        $instance = $this->startReview();
        $instance->openTasks()->first()->forceFill([
            'assignee_id' => $this->riskManager->id,
            'due_at' => now()->subDay(),
        ])->save();

        $workload = $this->tasks->workloadFor($this->organization->id);

        $this->assertCount(1, $workload);
        $this->assertSame(1, (int) $workload->first()->open_count);
        $this->assertSame(1, (int) $workload->first()->overdue_count);
    }

    /* ================================================================== */

    private function startReview(): \App\Models\WorkflowInstance
    {
        $assessment = RiskAssessment::create([
            'organization_id' => $this->organization->id,
            'risk_id' => $this->makeRisk()->id,
            'assessment_date' => now()->toDateString(),
            'assessment_type' => 'periodic',
            'likelihood_score' => 3,
            'impact_financial' => 4,
            'impact_score' => 4,
            'overall_score' => 12,
            'overall_rating' => 'High',
            'status' => 'draft',
            'assessor_id' => $this->actor->id,
        ]);

        return $this->engine->startFor('linear_review', $assessment, [], $this->actor);
    }

    private function makeUser(string $email, string $role): User
    {
        $user = User::create([
            'name' => ucfirst(strtok($email, '@')),
            'email' => $email,
            'password' => Hash::make('password'),
            'organization_id' => $this->organization->id,
            'is_active' => true,
        ]);

        $user->assignRole($role);

        return $user;
    }
}
