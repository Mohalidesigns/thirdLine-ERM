<?php

namespace Tests\Feature\Workflow;

use App\Enums\WorkflowInstanceStatus;
use App\Enums\WorkflowTaskStatus;
use App\Mail\GenericNotificationMail;
use App\Models\ApprovalRequest;
use App\Models\RiskAssessment;
use App\Models\User;
use App\Models\WorkflowTask;
use App\Services\Workflow\ModuleApprovals;
use App\Services\Workflow\WorkflowEngine;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\CreatesDomainFixtures;
use Tests\Support\CreatesWorkflowFixtures;
use Tests\TestCase;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * WP-06 acceptance.
 *
 * Four of these exist because the ENGINE THEY REPLACE did all four as log
 * lines: delegate, escalate and return wrote a workflow_actions row and changed
 * nothing, and a parallel branch could not be represented at all. Each test
 * asserts the state actually moved, not that an action was recorded.
 */
class WorkflowEngineTest extends TestCase
{
    use CreatesDomainFixtures, CreatesWorkflowFixtures, RefreshDatabase;

    private WorkflowEngine $engine;

    private User $riskManager;

    private User $cro;

    private User $complianceOfficer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $this->bootDomainFixtures();

        $this->engine = app(WorkflowEngine::class);

        $this->riskManager = $this->makeUser('rm@example.test', 'risk-manager');
        $this->cro = $this->makeUser('cro@example.test', 'chief-risk-officer');
        $this->complianceOfficer = $this->makeUser('co@example.test', 'compliance-officer');
    }

    /* ================================================================== */

    #[Test]
    public function it_starts_an_instance_and_raises_a_task_for_the_role(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        $this->assertNotNull($instance);
        $this->assertSame(['review'], $instance->currentNodeCodes());

        $task = $instance->openTasks()->first();

        $this->assertNotNull($task, 'Reaching a human node must create a task somebody owns.');
        $this->assertSame('review', $task->node_code);
        $this->assertNull($task->assignee_id, 'A role offer is unclaimed until somebody acts.');
        $this->assertSame('risk-manager', $task->assignee_role);
        $this->assertNotNull($task->due_at, 'A node with an SLA must produce a due date.');

        // The subject's own status column moves too, so the register keeps
        // reading correctly for one release.
        $this->assertSame('in_review', $assessment->fresh()->status);
    }

    #[Test]
    public function approving_the_last_step_finishes_the_instance_and_updates_the_subject(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment(['overall_score' => 12, 'overall_rating' => 'High']);

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $task = $instance->openTasks()->first();

        $this->engine->advance($task, 'approve', ['comments' => 'Fine.'], $this->riskManager);

        $instance->refresh();

        $this->assertSame(WorkflowInstanceStatus::Completed, $instance->status);
        $this->assertSame('approved', $instance->outcome);
        $this->assertSame([], $instance->currentNodeCodes());

        $assessment->refresh();
        $this->assertSame('approved', $assessment->status);
        $this->assertSame($this->riskManager->id, $assessment->approved_by);

        // The scores reach the parent risk, which is the domain work that used
        // to sit in the controller and now happens however the decision came in.
        $this->assertSame(12, (int) $assessment->risk->fresh()->inherent_score);
    }

    #[Test]
    public function the_submitter_is_emailed_the_decision_and_the_decider_is_not(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        Mail::fake();
        $this->engine->advance($instance->openTasks()->first(), 'reject', ['comments' => 'Add evidence.'], $this->riskManager);

        Mail::assertSent(
            GenericNotificationMail::class,
            fn (GenericNotificationMail $mail) => $mail->hasTo($this->actor->email)
                && str_starts_with($mail->notificationSubject, 'Rejected: ')
                && str_contains($mail->notificationBody, 'Add evidence.')
                && str_contains((string) $mail->actionUrl, '/risk/assessments/'.$assessment->id),
        );
        Mail::assertNotSent(
            GenericNotificationMail::class,
            fn (GenericNotificationMail $mail) => $mail->hasTo($this->riskManager->email),
        );
    }

    #[Test]
    public function deciding_without_owning_the_task_still_tells_the_submitter(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();
        $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        Mail::fake();
        app(ModuleApprovals::class)->decideDirectly($assessment, 'reject', $this->cro, 'Add evidence.');

        Mail::assertSent(GenericNotificationMail::class, fn (GenericNotificationMail $mail) => $mail->hasTo($this->actor->email));
        Mail::assertNotSent(GenericNotificationMail::class, fn (GenericNotificationMail $mail) => $mail->hasTo($this->cro->email));
    }

    #[Test]
    public function a_return_tells_the_submitter_and_not_the_decider(): void
    {
        $this->twoStepDefinition();
        $assessment = $this->makeAssessment();
        $instance = $this->engine->startFor('two_step_review', $assessment, [], $this->actor);
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);

        Mail::fake();
        $this->engine->returnForRework($instance->fresh()->openTasks()->first(), 'first', 'Recalculate.', $this->cro);

        Mail::assertSent(
            GenericNotificationMail::class,
            fn (GenericNotificationMail $mail) => $mail->hasTo($this->actor->email)
                && str_starts_with($mail->notificationSubject, 'Returned for rework: ')
                && str_contains($mail->notificationBody, 'Recalculate.'),
        );
        Mail::assertNotSent(GenericNotificationMail::class, fn (GenericNotificationMail $mail) => $mail->hasTo($this->cro->email));
        $this->assertTrue($instance->fresh()->isOpen());
    }

    #[Test]
    public function an_approval_reaches_both_the_submitter_and_a_different_owner_once_each(): void
    {
        $this->linearDefinition();
        $assessor = $this->makeUser('assessor@example.test', 'risk-manager');
        $assessment = $this->makeAssessment(['assessor_id' => $assessor->id]);
        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        Mail::fake();
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->complianceOfficer);

        foreach ([$this->actor, $assessor] as $who) {
            Mail::assertSent(
                GenericNotificationMail::class,
                fn (GenericNotificationMail $m) => $m->hasTo($who->email) && str_starts_with($m->notificationSubject, 'Approved: '),
            );
        }
        $this->assertSame(2, Mail::sent(GenericNotificationMail::class, fn ($m) => str_starts_with($m->notificationSubject, 'Approved: '))->count());
    }

    #[Test]
    public function an_owner_who_is_also_the_submitter_gets_one_message(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment(); // assessor_id === actor
        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        Mail::fake();
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);

        $this->assertSame(1, Mail::sent(GenericNotificationMail::class, fn ($m) => str_starts_with($m->notificationSubject, 'Approved: '))->count());
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('notifications_log')
            ->where('type', 'workflow_decision')->where('user_id', $this->actor->id)->count());
    }

    #[Test]
    public function somebody_deciding_their_own_submission_is_not_told_their_own_decision(): void
    {
        $this->linearDefinition();
        $assessor = $this->makeUser('assessor@example.test', 'risk-manager');
        $assessment = $this->makeAssessment(['assessor_id' => $assessor->id]);
        $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        Mail::fake();
        app(ModuleApprovals::class)->decideDirectly($assessment, 'reject', $this->actor, 'My own.');

        // The assessor hearing about it proves the announcement ran at all.
        Mail::assertSent(GenericNotificationMail::class, fn (GenericNotificationMail $m) => $m->hasTo($assessor->email));
        Mail::assertNotSent(GenericNotificationMail::class, fn (GenericNotificationMail $m) => $m->hasTo($this->actor->email));
    }

    #[Test]
    public function reaching_a_cancelled_end_step_announces_no_decision(): void
    {
        $this->linearDefinition([
            'code' => 'ends_cancelled',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                    ],
                    ['code' => 'withdrawn', 'type' => 'end', 'name' => 'Withdrawn', 'outcome' => 'cancelled'],
                ],
                'edges' => [['from' => 'start', 'to' => 'review'], ['from' => 'review', 'to' => 'withdrawn']],
            ],
        ]);
        $instance = $this->engine->startFor('ends_cancelled', $this->makeAssessment(), [], $this->actor);

        Mail::fake();
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);

        $this->assertSame(WorkflowInstanceStatus::Cancelled, $instance->fresh()->status);
        Mail::assertNotSent(GenericNotificationMail::class, fn (GenericNotificationMail $m) => str_starts_with($m->notificationSubject, 'Approved: '));
    }

    #[Test]
    public function the_email_never_credits_the_decider_with_somebody_elses_comment(): void
    {
        $this->twoStepDefinition();
        $instance = $this->engine->startFor('two_step_review', $this->makeAssessment(), [], $this->actor);
        $open = fn () => $instance->fresh()->openTasks()->first();

        $this->engine->advance($open(), 'approve', ['comments' => 'Level one words.'], $this->riskManager);
        $this->engine->returnForRework($open(), 'first', 'Recalculate.', $this->cro);
        $this->engine->advance($open(), 'approve', [], $this->riskManager);

        Mail::fake();
        $this->engine->advance($open(), 'approve', [], $this->cro);

        $mail = Mail::sent(GenericNotificationMail::class, fn ($m) => str_starts_with($m->notificationSubject, 'Approved: '));
        $this->assertCount(1, $mail);
        $this->assertStringNotContainsString('Comments:', $mail->first()->notificationBody);
    }

    #[Test]
    public function the_email_carries_the_deciders_reason_when_a_parallel_task_is_cut_short(): void
    {
        $this->linearDefinition([
            'code' => 'cut_short',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    ['code' => 'fork', 'type' => 'parallel_gateway', 'name' => 'Both'],
                    ['code' => 'one', 'type' => 'approval', 'name' => 'One', 'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']]],
                    ['code' => 'two', 'type' => 'approval', 'name' => 'Two', 'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['compliance-officer']]],
                    ['code' => 'rejected', 'type' => 'end', 'name' => 'Rejected', 'outcome' => 'rejected'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'fork'],
                    ['from' => 'fork', 'to' => 'one'],
                    ['from' => 'fork', 'to' => 'two'],
                    ['from' => 'one', 'to' => 'rejected'],
                    ['from' => 'two', 'to' => 'rejected'],
                ],
            ],
        ]);
        $instance = $this->engine->startFor('cut_short', $this->makeAssessment(), [], $this->actor);
        $task = $instance->openTasks()->where('node_code', 'one')->first();

        Mail::fake();
        $this->engine->advance($task, 'reject', ['comments' => 'The real reason.'], $this->riskManager);

        Mail::assertSent(GenericNotificationMail::class, fn (GenericNotificationMail $m) => str_contains($m->notificationBody, 'Comments: The real reason.'));
        Mail::assertNotSent(GenericNotificationMail::class, fn (GenericNotificationMail $m) => str_contains($m->notificationBody, 'The workflow reached'));
    }

    #[Test]
    public function a_process_finished_without_the_reviewer_does_not_borrow_their_comment(): void
    {
        $this->linearDefinition();
        $instance = $this->engine->startFor('linear_review', $this->makeAssessment(), [], $this->actor);
        $this->engine->advance($instance->openTasks()->first(), 'approve', ['comments' => 'Reviewer words.'], $this->riskManager);

        $read = new \ReflectionMethod($this->engine, 'decisionComment');

        $this->assertSame('Reviewer words.', $read->invoke($this->engine, $instance->fresh(), $this->riskManager));
        $this->assertNull($read->invoke($this->engine, $instance->fresh(), $this->cro));
    }

    #[Test]
    public function a_failed_announcement_does_not_undo_or_break_the_decision(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();
        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        Mail::fake();
        Log::spy();
        $failed = false;
        \Illuminate\Support\Facades\DB::beforeExecuting(function (string $sql, array $bindings) use (&$failed) {
            if (str_contains($sql, 'notifications_log') && in_array('workflow_decision', $bindings, true)) {
                $failed = true;

                throw new RuntimeException('insert failed');
            }
        });

        $result = $this->engine->advance($instance->openTasks()->first(), 'reject', ['comments' => 'Secret reason.'], $this->riskManager);

        $this->assertTrue($failed, 'The announcement has to have been attempted.');
        $this->assertSame(WorkflowInstanceStatus::Rejected, $result->status);
        $this->assertSame('rejected', $assessment->fresh()->status);
        Log::shouldHaveReceived('warning')->withArgs(
            fn (string $message, array $context = []) => str_contains($message, 'decision notification failed')
                && ! str_contains($message.json_encode($context), 'Secret reason.')
        )->once();
    }

    #[Test]
    public function an_overlong_label_still_fits_the_notification_subject(): void
    {
        $assessment = $this->makeAssessment();
        $binding = new class extends \App\Services\Workflow\Subjects\BaseSubjectBinding
        {
            public function ownerId(\Illuminate\Database\Eloquent\Model $subject): ?int
            {
                return $subject->assessor_id;
            }

            public function label(\Illuminate\Database\Eloquent\Model $subject): string
            {
                return str_repeat('T', 700);
            }
        };
        $registry = \Mockery::mock(\App\Services\Workflow\SubjectRegistry::class);
        $registry->shouldReceive('for')->andReturn($binding);
        $engine = new WorkflowEngine(
            app(\App\Services\Workflow\AssigneeResolver::class),
            app(\App\Services\Workflow\ConditionEvaluator::class),
            $registry,
        );

        Mail::fake();
        $engine->announceDecision($assessment, 'approve', $this->cro);

        $subject = \Illuminate\Support\Facades\DB::table('notifications_log')->where('type', 'workflow_decision')->value('subject');
        $this->assertNotNull($subject);
        $this->assertLessThanOrEqual(500, mb_strlen($subject));
    }

    #[Test]
    public function cancelling_an_instance_announces_nothing(): void
    {
        $this->linearDefinition();
        $instance = $this->engine->startFor('linear_review', $this->makeAssessment(), [], $this->actor);

        Mail::fake();
        $this->engine->cancel($instance, 'Withdrawn.', $this->actor);

        Mail::assertNothingSent();
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('notifications_log')->where('type', 'workflow_decision')->count());
    }

    #[Test]
    public function nothing_is_sent_when_the_deciding_transaction_rolls_back(): void
    {
        $this->linearDefinition();
        $instance = $this->engine->startFor('linear_review', $this->makeAssessment(), [], $this->actor);
        $task = $instance->openTasks()->first();

        Mail::fake();
        try {
            \Illuminate\Support\Facades\DB::transaction(function () use ($task) {
                $this->engine->advance($task, 'approve', [], $this->riskManager);

                throw new RuntimeException('boom');
            });
        } catch (RuntimeException) {
        }

        Mail::assertNothingSent();
        $this->assertSame(0, \Illuminate\Support\Facades\DB::table('notifications_log')->where('type', 'workflow_decision')->count());
    }

    private function timedOutDefinition(string $code, string $onTimeout): void
    {
        $this->linearDefinition([
            'code' => $code,
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                        'sla_hours' => 1, 'on_timeout' => $onTimeout,
                    ],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                    ['code' => 'rejected', 'type' => 'end', 'name' => 'Rejected', 'outcome' => 'rejected'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'review'],
                    ['from' => 'review', 'to' => 'rejected', 'when' => "outcome == 'reject'"],
                    ['from' => 'review', 'to' => 'approved'],
                ],
            ],
        ]);
    }

    #[Test]
    public function an_auto_reject_by_the_sweeper_says_so_and_names_nobody_as_decider(): void
    {
        $this->timedOutDefinition('auto_rej', 'auto_reject');
        $instance = $this->engine->startFor('auto_rej', $this->makeAssessment(), [], $this->actor);
        $instance->openTasks()->first()->forceFill(['due_at' => now()->subHours(2)])->save();

        auth()->logout();
        Mail::fake();
        $this->engine->sweep();

        $mail = Mail::sent(GenericNotificationMail::class, fn ($m) => str_starts_with($m->notificationSubject, 'Rejected: '));
        $this->assertCount(1, $mail);
        $this->assertStringContainsString('Comments: Decided automatically', $mail->first()->notificationBody);
        $this->assertStringNotContainsString(' by ', $mail->first()->notificationBody);
    }

    #[Test]
    public function a_sweep_under_a_logged_in_user_keeps_the_system_comment_and_spares_that_user(): void
    {
        $this->timedOutDefinition('auto_login', 'auto_approve');
        $instance = $this->engine->startFor('auto_login', $this->makeAssessment(), [], $this->actor);
        $instance->openTasks()->first()->forceFill(['due_at' => now()->subHours(2)])->save();

        // actor is null in autoDecide, so the engine falls back to auth()->id().
        $this->actingAs($this->actor);
        Mail::fake();
        $this->engine->sweep();

        $this->assertSame(WorkflowInstanceStatus::Completed, $instance->fresh()->status);
        // The logged-in user is both submitter and the fallback actor: not told.
        Mail::assertNotSent(GenericNotificationMail::class, fn ($m) => str_starts_with($m->notificationSubject, 'Approved: '));
    }

    #[Test]
    public function a_logged_in_user_with_a_null_actor_gets_their_own_comment_not_a_colleagues(): void
    {
        $this->linearDefinition();
        $assessor = $this->makeUser('assessor2@example.test', 'risk-manager');
        $instance = $this->engine->startFor('linear_review', $this->makeAssessment(['assessor_id' => $assessor->id]), [], $this->actor);

        $this->actingAs($this->riskManager);
        Mail::fake();
        $this->engine->advance($instance->openTasks()->first(), 'approve', ['comments' => 'Session words.'], null);

        Mail::assertSent(GenericNotificationMail::class, fn ($m) => $m->hasTo($this->actor->email) && str_contains($m->notificationBody, 'Comments: Session words.'));
    }

    #[Test]
    public function a_timer_that_finishes_the_process_does_not_borrow_the_last_reviewers_comment(): void
    {
        $this->linearDefinition([
            'code' => 'timer_end',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                    ],
                    ['code' => 'cool', 'type' => 'timer', 'name' => 'Cooling off', 'wait_hours' => 1],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'review'],
                    ['from' => 'review', 'to' => 'cool'],
                    ['from' => 'cool', 'to' => 'approved'],
                ],
            ],
        ]);
        $instance = $this->engine->startFor('timer_end', $this->makeAssessment(), [], $this->actor);
        $this->engine->advance($instance->openTasks()->first(), 'approve', ['comments' => 'Reviewer words.'], $this->riskManager);
        $this->assertTrue($instance->fresh()->isOpen(), 'The timer must be holding the process open.');

        auth()->logout();
        Mail::fake();
        $this->engine->sweep(now()->addHours(2));

        $this->assertSame(WorkflowInstanceStatus::Completed, $instance->fresh()->status);
        $mail = Mail::sent(GenericNotificationMail::class, fn ($m) => str_starts_with($m->notificationSubject, 'Approved: '));
        $this->assertCount(1, $mail);
        $this->assertStringNotContainsString('Reviewer words.', $mail->first()->notificationBody);
    }

    #[Test]
    public function a_delegate_who_decides_is_the_one_credited_with_the_comment(): void
    {
        $this->linearDefinition();
        $instance = $this->engine->startFor('linear_review', $this->makeAssessment(), [], $this->actor);
        $task = $instance->openTasks()->first();
        $this->engine->delegate($task, $this->cro, 'Over to you.', $this->riskManager);

        Mail::fake();
        $this->engine->advance($task->fresh(), 'reject', ['comments' => 'Delegate words.'], $this->cro);

        Mail::assertSent(GenericNotificationMail::class, fn ($m) => $m->hasTo($this->actor->email)
            && str_contains($m->notificationBody, 'Comments: Delegate words.')
            && ! str_contains($m->notificationBody, 'Over to you.'));
    }

    #[Test]
    public function the_logged_actor_id_reads_back_as_an_integer_so_the_strict_comparison_holds(): void
    {
        $this->linearDefinition();
        $instance = $this->engine->startFor('linear_review', $this->makeAssessment(), [], $this->actor);
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);

        $ids = \App\Models\WorkflowAction::query()->where('instance_id', $instance->id)->pluck('actor_id');
        $this->assertNotEmpty($ids);
        foreach ($ids as $id) {
            $this->assertTrue($id === null || is_int($id), 'actor_id came back as '.gettype($id).'; decisionComment() compares with ===.');
        }
    }

    #[Test]
    public function the_sweep_goes_on_to_the_next_task_when_an_announcement_fails(): void
    {
        $this->timedOutDefinition('auto_two', 'auto_approve');
        $first = $this->engine->startFor('auto_two', $this->makeAssessment(), [], $this->actor);
        $second = $this->engine->startFor('auto_two', $this->makeAssessment(), [], $this->actor);
        foreach ([$first, $second] as $i) {
            $i->openTasks()->first()->forceFill(['due_at' => now()->subHours(2)])->save();
        }

        auth()->logout();
        Mail::fake();
        Log::spy();
        $attempts = 0;
        \Illuminate\Support\Facades\DB::beforeExecuting(function (string $sql, array $bindings) use (&$attempts) {
            if (str_contains($sql, 'notifications_log') && in_array('workflow_decision', $bindings, true)) {
                $attempts++;
                if ($attempts === 1) {
                    throw new RuntimeException('insert failed');
                }
            }
        });

        $counts = $this->engine->sweep();

        $this->assertSame(2, $counts['auto_decided']);
        $this->assertSame(WorkflowInstanceStatus::Completed, $first->fresh()->status);
        $this->assertSame(WorkflowInstanceStatus::Completed, $second->fresh()->status);
        $this->assertSame(2, $attempts, 'Both announcements must have been attempted.');
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('notifications_log')->where('type', 'workflow_decision')->count(), 'The second task is still announced.');
    }

    #[Test]
    public function an_sla_auto_decision_with_no_actor_still_tells_the_submitter(): void
    {
        $this->linearDefinition([
            'code' => 'auto_notify',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                        'sla_hours' => 1, 'on_timeout' => 'auto_approve',
                    ],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [['from' => 'start', 'to' => 'review'], ['from' => 'review', 'to' => 'approved']],
            ],
        ]);
        $instance = $this->engine->startFor('auto_notify', $this->makeAssessment(), [], $this->actor);
        $instance->openTasks()->first()->forceFill(['due_at' => now()->subHours(2)])->save();

        auth()->logout();
        Mail::fake();
        $this->engine->sweep();

        Mail::assertSent(
            GenericNotificationMail::class,
            fn (GenericNotificationMail $m) => $m->hasTo($this->actor->email) && str_starts_with($m->notificationSubject, 'Approved: '),
        );
    }

    #[Test]
    public function the_owner_each_binding_names_is_the_person_its_screen_promises(): void
    {
        $b = fn (string $class) => app($class);

        $assessment = (new RiskAssessment)->forceFill(['assessor_id' => 11, 'created_by' => 99]);
        $this->assertSame(11, $b(\App\Services\Workflow\Subjects\RiskAssessmentBinding::class)->ownerId($assessment));

        $plan = (new \App\Models\TreatmentPlan)->forceFill(['owner_id' => 12, 'created_by' => 99]);
        $this->assertSame(12, $b(\App\Services\Workflow\Subjects\TreatmentPlanBinding::class)->ownerId($plan));

        $test = (new \App\Models\ControlTest)->forceFill(['tester_id' => 13, 'created_by' => 99]);
        $this->assertSame(13, $b(\App\Services\Workflow\Subjects\ControlTestBinding::class)->ownerId($test));
    }

    #[Test]
    public function notification_links_resolve_for_every_morph_alias_the_engine_emits(): void
    {
        foreach ([
            'risk_assessment' => '/risk/assessments/7',
            'treatment_plan' => '/risk/treatments/7',
            'control_test' => '/risk/control-tests/7',
            'loss_event' => '/risk/loss-events/7',
            'risk' => '/risk/register/7',
            'issue' => '/risk/issues/7',
        ] as $alias => $path) {
            $this->assertSame($path, \App\Services\NotificationService::resolveActionUrl(['entity_type' => $alias, 'entity_id' => 7]), $alias);
        }
    }

    #[Test]
    public function the_morph_alias_the_engine_stamps_is_a_key_in_the_link_map(): void
    {
        $this->assertSame('risk_assessment', $this->makeAssessment()->getMorphClass());
        $this->assertSame('treatment_plan', (new \App\Models\TreatmentPlan)->getMorphClass());
        $this->assertSame('control_test', (new \App\Models\ControlTest)->getMorphClass());
    }

    #[Test]
    public function the_engine_itself_refuses_an_unknown_outcome(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();
        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $task = $instance->openTasks()->first();

        try {
            $this->engine->advance($task, 'x', ['comments' => 'Nonsense.'], $this->riskManager);
            $this->fail('An unknown outcome was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('approve, reject', $e->getMessage());
        }

        $this->assertTrue($task->fresh()->isOpen());
        $this->assertTrue($instance->fresh()->isOpen());
        $this->assertSame('in_review', $assessment->fresh()->status);
        $this->assertDatabaseMissing('workflow_actions', ['instance_id' => $instance->id, 'action' => 'x']);
    }

    #[Test]
    public function a_rejection_takes_the_rejection_edge(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        $this->engine->advance($instance->openTasks()->first(), 'reject', ['comments' => 'Evidence missing.'], $this->riskManager);

        $this->assertSame(WorkflowInstanceStatus::Rejected, $instance->fresh()->status);
        $this->assertSame('rejected', $assessment->fresh()->status);
    }

    /* ================================================================== */
    /*  Parallel execution */
    /* ================================================================== */

    #[Test]
    public function a_parallel_gateway_forks_into_two_open_tasks(): void
    {
        $this->parallelDefinition();
        $event = $this->makeLossEvent();

        $instance = $this->engine->startFor('parallel_review', $event, [], $this->actor);

        $this->assertEqualsCanonicalizing(
            ['risk_review', 'compliance_review'],
            $instance->currentNodeCodes(),
            'A fork must put the instance in both places at once — the shape current_stage could not express.'
        );

        $this->assertCount(2, $instance->openTasks()->get());
    }

    #[Test]
    public function a_join_waits_for_every_branch_before_continuing(): void
    {
        $this->parallelDefinition();
        $event = $this->makeLossEvent();

        $instance = $this->engine->startFor('parallel_review', $event, [], $this->actor);

        $riskTask = $instance->openTasks()->where('node_code', 'risk_review')->first();
        $this->engine->advance($riskTask, 'approve', [], $this->riskManager);

        $instance->refresh();

        $this->assertTrue($instance->isOpen(), 'One branch in is not both branches in.');
        $this->assertSame(
            ['compliance_review', 'join'],
            $instance->currentNodeCodes(),
            'The arrived branch parks on the join; the other keeps running.'
        );

        $complianceTask = $instance->openTasks()->where('node_code', 'compliance_review')->first();
        $this->engine->advance($complianceTask, 'approve', [], $this->complianceOfficer);

        $instance->refresh();

        $this->assertSame(WorkflowInstanceStatus::Completed, $instance->status);
        $this->assertSame('approved', $instance->outcome);
    }

    #[Test]
    public function a_join_emits_exactly_once(): void
    {
        $this->parallelDefinition();
        $event = $this->makeLossEvent();

        $instance = $this->engine->startFor('parallel_review', $event, [], $this->actor);

        foreach ($instance->openTasks()->get() as $task) {
            $this->engine->advance(
                $task->fresh(),
                'approve',
                [],
                $task->node_code === 'risk_review' ? $this->riskManager : $this->complianceOfficer
            );
        }

        // Two branches arriving at a join must not run everything after it
        // twice — on an approval that would be two decisions for one review.
        $completions = $instance->actions()->where('action', 'complete')->count();

        $this->assertSame(1, $completions);
    }

    /* ================================================================== */
    /*  Delegate — must reassign, not log */
    /* ================================================================== */

    #[Test]
    public function delegate_actually_changes_the_assignee(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $task = $instance->openTasks()->first();

        // Claim it first, so there is a real handover to test.
        $task->forceFill(['assignee_id' => $this->riskManager->id])->save();

        $this->engine->delegate($task, $this->cro, 'On leave until Monday.', $this->riskManager);

        $task->refresh();

        $this->assertSame($this->cro->id, $task->assignee_id, 'Delegation that does not move the assignee is a lie in the log.');
        $this->assertSame($this->riskManager->id, $task->delegated_from);
        $this->assertSame(WorkflowTaskStatus::Delegated, $task->status);
        $this->assertTrue($task->isOpen(), 'A delegated task is still owed by somebody.');

        // The role offer is withdrawn, so two people cannot decide one thing.
        $this->assertSame([], $task->candidate_roles);
        $this->assertNull($task->assignee_role);

        $this->assertTrue(
            $this->engine->canAct($task, $this->cro),
            'The delegate must be able to act on what was handed to them.'
        );
    }

    #[Test]
    public function delegation_cannot_cross_an_organization(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $task = $instance->openTasks()->first();

        $otherBank = TenantContext::bypass(fn () => \App\Models\Organization::create([
            'name' => 'Other Bank PLC',
            'short_name' => 'OTHR',
            'institution_type' => 'commercial_bank',
            'sector' => 'banking',
            'is_active' => true,
        ]), 'test fixture');

        $outsider = TenantContext::bypass(fn () => User::create([
            'name' => 'Other Bank Reviewer',
            'email' => 'outsider@example.test',
            'password' => Hash::make('password'),
            'organization_id' => $otherBank->id,
            'is_active' => true,
        ]), 'test fixture');

        $this->expectException(RuntimeException::class);

        $this->engine->delegate($task, $outsider, 'Nope.', $this->riskManager);
    }

    /* ================================================================== */
    /*  Escalation — must reassign, not log */
    /* ================================================================== */

    #[Test]
    public function an_sla_breach_escalates_and_reassigns(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $task = $instance->openTasks()->first();

        $task->forceFill([
            'assignee_id' => $this->riskManager->id,
            'assignee_role' => null,
            'candidate_roles' => [],
            'due_at' => now()->subHours(3),
        ])->save();

        $counts = $this->engine->sweep();

        $this->assertSame(1, $counts['breached']);
        $this->assertSame(1, $counts['escalated']);

        $task->refresh();

        $this->assertSame(WorkflowTaskStatus::Escalated, $task->status);
        $this->assertNotNull($task->escalated_at);
        $this->assertSame(
            'chief-risk-officer',
            $task->assignee_role,
            'Escalation must move the task to the escalation target, not merely record that it was late.'
        );
        $this->assertNull($task->assignee_id, 'The task is now offered to the CRO role, not still held by the person who missed it.');

        $this->assertSame(WorkflowInstanceStatus::Escalated, $instance->fresh()->status);
        $this->assertNotNull($instance->fresh()->breached_at);
    }

    #[Test]
    public function the_sweeper_does_not_escalate_the_same_task_twice(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $instance->openTasks()->first()->forceFill(['due_at' => now()->subHours(3)])->save();

        $this->engine->sweep();
        $second = $this->engine->sweep();

        $this->assertSame(0, $second['escalated'], 'Escalating hourly turns an escalation into noise people filter.');
    }

    #[Test]
    public function a_node_set_to_auto_approve_is_decided_when_it_times_out(): void
    {
        $this->linearDefinition([
            'code' => 'auto_review',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                        'sla_hours' => 1, 'on_timeout' => 'auto_approve',
                    ],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'review'],
                    ['from' => 'review', 'to' => 'approved'],
                ],
            ],
        ]);

        $assessment = $this->makeAssessment();
        $instance = $this->engine->startFor('auto_review', $assessment, [], $this->actor);

        $instance->openTasks()->first()->forceFill(['due_at' => now()->subHours(2)])->save();

        $counts = $this->engine->sweep();

        $this->assertSame(1, $counts['auto_decided']);
        $this->assertSame(WorkflowInstanceStatus::Completed, $instance->fresh()->status);

        // An approval nobody granted must still say so: the actor is null, not
        // whoever the sweeper happened to run as.
        $task = $instance->tasks()->first();
        $this->assertNull($task->completed_by);
        $this->assertSame('approve', $task->outcome);
    }

    /* ================================================================== */
    /*  Return for rework — must move the instance */
    /* ================================================================== */

    #[Test]
    public function return_for_rework_moves_the_instance_back(): void
    {
        $this->twoStepDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('two_step_review', $assessment, [], $this->actor);

        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);
        $instance->refresh();

        $this->assertSame(['second'], $instance->currentNodeCodes());

        $secondTask = $instance->openTasks()->first();
        $this->engine->returnForRework($secondTask, 'first', 'Recalculate the residual score.', $this->cro);

        $instance->refresh();

        $this->assertSame(['first'], $instance->currentNodeCodes(), 'A return that does not move the instance is a comment.');
        $this->assertTrue($instance->isOpen());

        $reopened = $instance->openTasks()->first();
        $this->assertSame('first', $reopened->node_code);
        $this->assertSame('risk-manager', $reopened->assignee_role);

        // The subject goes back to an editable state.
        $this->assertSame('draft', $assessment->fresh()->status);
    }

    #[Test]
    public function a_return_abandons_a_parallel_branch_still_open(): void
    {
        $this->parallelDefinition([
            'code' => 'parallel_with_return',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Recorded'],
                    ['code' => 'author', 'type' => 'approval', 'name' => 'Author',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']]],
                    ['code' => 'fork', 'type' => 'parallel_gateway', 'name' => 'Both at once'],
                    ['code' => 'risk_review', 'type' => 'approval', 'name' => 'Risk review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                        'allow_return' => true],
                    ['code' => 'compliance_review', 'type' => 'approval', 'name' => 'Compliance review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['compliance-officer']]],
                    ['code' => 'join', 'type' => 'join', 'name' => 'Both complete'],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'author'],
                    ['from' => 'author', 'to' => 'fork'],
                    ['from' => 'fork', 'to' => 'risk_review'],
                    ['from' => 'fork', 'to' => 'compliance_review'],
                    ['from' => 'risk_review', 'to' => 'join'],
                    ['from' => 'compliance_review', 'to' => 'join'],
                    ['from' => 'join', 'to' => 'approved'],
                ],
            ],
        ]);

        $event = $this->makeLossEvent();
        $instance = $this->engine->startFor('parallel_with_return', $event, [], $this->actor);

        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);
        $instance->refresh();

        $riskTask = $instance->openTasks()->where('node_code', 'risk_review')->first();
        $this->engine->returnForRework($riskTask, 'author', 'Amount is wrong.', $this->riskManager);

        $instance->refresh();

        $this->assertSame(['author'], $instance->currentNodeCodes());
        $this->assertSame(
            0,
            $instance->openTasks()->where('node_code', 'compliance_review')->count(),
            'A colleague approving the version being sent back would be approving something that no longer exists.'
        );
    }

    /* ================================================================== */
    /*  Conditions and authorization */
    /* ================================================================== */

    #[Test]
    public function a_condition_routes_on_a_value_frozen_at_start(): void
    {
        $this->publishDefinition([
            'code' => 'value_routed',
            'name' => 'Value routed',
            'entity_type' => 'loss_event',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Recorded'],
                    ['code' => 'gate', 'type' => 'exclusive_gateway', 'name' => 'Material?'],
                    ['code' => 'board', 'type' => 'approval', 'name' => 'Board',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['chief-risk-officer']]],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'gate'],
                    ['from' => 'gate', 'to' => 'board', 'when' => "get(subject, 'gross_loss_kobo') > 100000000"],
                    ['from' => 'gate', 'to' => 'approved'],
                    ['from' => 'board', 'to' => 'approved'],
                ],
            ],
        ]);

        $small = $this->makeLossEvent(['gross_loss_amount_kobo' => 5_000_000]);
        $large = $this->makeLossEvent(['gross_loss_amount_kobo' => 900_000_000]);

        $this->assertSame(
            WorkflowInstanceStatus::Completed,
            $this->engine->startFor('value_routed', $small, [], $this->actor)->status,
            'Below the limit the decision is delegated and the process just finishes.'
        );

        $this->assertSame(
            ['board'],
            $this->engine->startFor('value_routed', $large, [], $this->actor)->currentNodeCodes()
        );
    }

    #[Test]
    public function only_a_user_the_gate_allows_may_decide(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $task = $instance->openTasks()->first();

        $bystander = $this->makeUser('analyst@example.test', 'risk-analyst');

        $this->assertFalse($this->engine->canAct($task, $bystander), 'A risk analyst is not offered this task.');
        $this->assertTrue($this->engine->canAct($task, $this->riskManager));
    }

    #[Test]
    public function a_required_field_blocks_the_decision(): void
    {
        $this->linearDefinition([
            'code' => 'requires_comment',
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                        'required_fields' => ['comments'],
                    ],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'review'],
                    ['from' => 'review', 'to' => 'approved'],
                ],
            ],
        ]);

        $assessment = $this->makeAssessment();
        $instance = $this->engine->startFor('requires_comment', $assessment, [], $this->actor);

        $this->expectException(RuntimeException::class);

        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);
    }

    /* ================================================================== */
    /*  Versioning and the retired mechanism */
    /* ================================================================== */

    #[Test]
    public function a_running_instance_stays_on_the_version_it_started_with(): void
    {
        $published = $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);

        // Publish a second version whose review step demands a comment.
        $next = $this->publishDefinition([
            'code' => 'linear_review',
            'name' => 'Linear review',
            'entity_type' => 'risk_assessment',
            'version' => $published->version + 1,
            'definition' => [
                'nodes' => [
                    ['code' => 'start', 'type' => 'start', 'name' => 'Submitted'],
                    [
                        'code' => 'review', 'type' => 'approval', 'name' => 'Review',
                        'assignee_rule' => 'role', 'assignee_config' => ['roles' => ['risk-manager']],
                        'required_fields' => ['comments'],
                    ],
                    ['code' => 'approved', 'type' => 'end', 'name' => 'Approved', 'outcome' => 'approved'],
                ],
                'edges' => [
                    ['from' => 'start', 'to' => 'review'],
                    ['from' => 'review', 'to' => 'approved'],
                ],
            ],
        ]);

        $this->assertSame($published->version + 1, $next->version);
        $this->assertFalse($published->fresh()->is_published, 'Publishing a version retires its predecessor.');

        // The running instance is pinned, so the new required field does not
        // apply to a decision that was already in progress.
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);

        $this->assertSame(WorkflowInstanceStatus::Completed, $instance->fresh()->status);
    }

    #[Test]
    public function deciding_through_the_engine_writes_no_approval_request(): void
    {
        $this->linearDefinition();
        $assessment = $this->makeAssessment();

        $instance = $this->engine->startFor('linear_review', $assessment, [], $this->actor);
        $this->engine->advance($instance->openTasks()->first(), 'approve', [], $this->riskManager);

        $this->assertSame(
            0,
            ApprovalRequest::withoutGlobalScopes()->count(),
            'approval_requests is the mechanism WP-06 retires; the engine must not keep feeding it.'
        );

        $this->assertGreaterThan(0, WorkflowTask::withoutGlobalScopes()->count());
    }

    /* ================================================================== */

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

    private function makeAssessment(array $attributes = []): RiskAssessment
    {
        $risk = $this->makeRisk();

        return RiskAssessment::create(array_merge([
            'organization_id' => $this->organization->id,
            'risk_id' => $risk->id,
            'assessment_date' => now()->toDateString(),
            'assessment_type' => 'periodic',
            'likelihood_score' => 3,
            // The dimensions matter: AssessmentApproved's listener recomputes
            // the parent risk from them through RiskScoringService, so an
            // assessment with a bare impact_score would push a zero onto the
            // risk. That is pre-existing behaviour the engine must preserve.
            'impact_financial' => 4,
            'impact_operational' => 3,
            'impact_score' => 4,
            'overall_score' => 12,
            'overall_rating' => 'High',
            'status' => 'draft',
            'assessor_id' => $this->actor->id,
            'created_by' => $this->actor->id,
        ], $attributes));
    }
}
