<?php

namespace App\Services\Pra;

use App\Enums\WorkflowInstanceStatus;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraComment;
use App\Models\Pra\PraCondition;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraSignature;
use App\Models\Pra\PraStageEvent;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Models\WorkflowInstance;
use App\Models\WorkflowTask;
use App\Services\AuditTrailService;
use App\Services\Workflow\WorkflowEngine;
use App\Support\Pra\PraReasonCodes;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Submission to, and decisions inside, the PRA approval workflow.
 *
 * The graph is the library blueprint `pra_assessment_approval`, installed by
 * `WorkflowPublisher::provision()` and edited only in the designer (ADR 0032
 * D1.1). This service never creates a definition. Who may decide a task is the
 * engine's answer (`canAct`), not something re-implemented here.
 */
class PraApprovalService
{
    public const DEFINITION_CODE = 'pra_assessment_approval';

    public function __construct(
        private readonly WorkflowEngine $engine,
        private readonly PraSignoffService $signoff,
        private readonly PraStateMachine $machine,
        private readonly PraApprovalDefinitionGuard $guard,
    ) {}

    public function submitForApproval(PraRequest $request, User $actor): WorkflowInstance
    {
        if ($request->status !== 'finalised') {
            throw ValidationException::withMessages([
                'status' => ['Only finalised PRA assessments can be submitted for approval (ERM-13.37).'],
            ]);
        }

        // D1.7: routing reads the rating as stored. Nothing defaults to Medium.
        if ($request->overall_rating === null || trim((string) $request->overall_rating) === '') {
            throw ValidationException::withMessages([
                'overall_rating' => ['The finalised assessment has no overall rating, so it cannot be routed for approval.'],
            ]);
        }

        $definition = WorkflowDefinition::withoutGlobalScopes()
            ->where('organization_id', $request->organization_id)
            ->where('code', self::DEFINITION_CODE)
            ->whereNull('deleted_at')
            ->published()
            ->orderByDesc('version')
            ->first();

        if ($definition === null) {
            throw ValidationException::withMessages([
                'workflow' => ['No published PRA approval workflow; ask an administrator.'],
            ]);
        }

        $this->guard->assertUsable($definition);

        return DB::transaction(function () use ($request, $actor): WorkflowInstance {
            $instance = $this->engine->startFor(self::DEFINITION_CODE, $request, [], $actor);

            if ($instance === null) {
                throw ValidationException::withMessages([
                    'workflow' => ['No published PRA approval workflow; ask an administrator.'],
                ]);
            }

            $this->machine->transition($request, 'pending_approval', $actor, 'Submitted for workflow approval.');

            return $instance;
        });
    }

    /**
     * Decide an open approval task: approve, approve with conditions, or reject.
     *
     * Approving needs the checkbox attestation (`attested === true`), enforced
     * here so it holds when the service is called from anywhere. A refusal rolls
     * the whole transaction back: no condition, comment, attestation, audit row
     * or advance survives (ADR 0032 D3.2).
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws AuthorizationException when the engine says this user may not act on this task
     */
    public function decide(
        PraRequest $request,
        WorkflowTask $task,
        User $actor,
        string $decision,
        array $payload,
    ): WorkflowInstance {
        if (! in_array($decision, ['approve', 'approve_with_conditions', 'reject'], true)) {
            throw ValidationException::withMessages(['decision' => ['Unknown decision.']]);
        }

        $this->assertTaskBelongsTo($request, $task);

        if (! $this->engine->canAct($task, $actor)) {
            throw new AuthorizationException('You cannot decide this approval task.');
        }

        if ($decision === 'reject') {
            return $this->reject($request, $task, $actor, $payload);
        }

        if (($payload['attested'] ?? false) !== true) {
            throw ValidationException::withMessages([
                'attested' => ['Tick the attestation to record an approval.'],
            ]);
        }

        $final = PraAssessment::query()
            ->where('pra_request_id', $request->id)
            ->where('version_type', 'final')
            ->where('is_locked', true)
            ->latest('version_number')
            ->first();

        if ($final === null) {
            throw ValidationException::withMessages(['status' => ['There is no locked final assessment to approve.']]);
        }

        return DB::transaction(function () use ($request, $task, $actor, $decision, $payload, $final): WorkflowInstance {
            if (! empty($payload['comments'])) {
                PraComment::create([
                    'organization_id' => $request->organization_id,
                    'pra_request_id' => $request->id,
                    'author_id' => $actor->id,
                    'thread_type' => 'internal',
                    'body' => (string) $payload['comments'],
                    'visible_to_requester' => false,
                ]);
            }

            foreach ($payload['conditions'] ?? [] as $cond) {
                if (empty($cond['title'])) {
                    continue;
                }
                PraCondition::create([
                    'organization_id' => $request->organization_id,
                    'pra_request_id' => $request->id,
                    'title' => (string) $cond['title'],
                    'description' => $cond['description'] ?? null,
                    'owner_id' => $cond['owner_id'] ?? null,
                    'due_date' => $cond['due_date'] ?? null,
                    'status' => PraCondition::STATUS_OPEN,
                    'raised_by' => $actor->id,
                ]);
            }

            $this->signoff->attest($request, $final, $task, $actor, $decision);

            AuditTrailService::record(
                $request,
                'pra_approved_level',
                'approval_level',
                null,
                (string) ($task->node_name ?: $task->node_code),
                "Approved at {$task->node_name} by {$actor->name}",
            );

            return $this->engine->advance($task, 'approve', [
                'comments' => $payload['comments'] ?? null,
                'decision' => $decision,
            ], $actor);
        });
    }

    /**
     * ERM-13.43: Cycle-time breakdown per workflow stage.
     *
     * @return list<array{stage: string, entered_at: string, left_at: ?string, elapsed_seconds: ?int, reason_code: ?string}>
     */
    public function stageReport(PraRequest $request): array
    {
        return PraStageEvent::query()
            ->where('pra_request_id', $request->id)
            ->orderBy('entered_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PraStageEvent $ev): array => [
                'stage' => $ev->stage,
                'entered_at' => $ev->entered_at->toIso8601String(),
                'left_at' => $ev->left_at?->toIso8601String(),
                'elapsed_seconds' => $ev->elapsed_seconds,
                'reason_code' => $ev->reason_code,
            ])->all();
    }

    /**
     * The levels of the latest approval round, for the approval screen and the
     * report: who decided, how, and the attestation that goes with it.
     *
     * @return list<array<string, mixed>>
     */
    public function levels(PraRequest $request): array
    {
        $instance = $this->latestInstance($request);
        if ($instance === null) {
            return [];
        }

        $signatures = PraSignature::query()
            ->where('pra_request_id', $request->id)
            ->whereIn('workflow_task_id', $instance->tasks()->pluck('id'))
            ->get()
            ->keyBy('workflow_task_id');

        return $instance->tasks()->get()->map(function (WorkflowTask $task) use ($signatures): array {
            $sig = $signatures->get($task->id);

            return [
                'task_id' => $task->id,
                'level' => $task->node_code,
                'name' => $task->node_name,
                'status' => $task->status->value,
                'outcome' => $task->outcome,
                'decided_by' => $sig?->signer_name_snapshot ?? $task->assignee?->name,
                'decided_at' => $task->completed_at?->toIso8601String(),
                'attestation' => $sig === null ? null : [
                    'signer' => $sig->signer_name_snapshot,
                    'role' => $sig->signer_role_snapshot,
                    'decision' => $sig->decision,
                    'statement' => $sig->statement,
                    'signed_at' => $sig->signed_at->toIso8601String(),
                    'assessment_version' => $sig->assessment_version_number,
                ],
            ];
        })->all();
    }

    /**
     * D6.1: publication follows approval. The request is approved, the latest
     * PRA workflow instance completed with outcome `approved`, and every approval
     * task that instance completed carries an attestation for this locked final.
     */
    public function assertPublishable(PraRequest $request, PraAssessment $final): void
    {
        if (! in_array($request->status, ['approved', 'approved_with_conditions'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Only an approved assessment can be published; it is "'.$request->status.'".'],
            ]);
        }

        $instance = $this->latestInstance($request);

        if ($instance === null
            || $instance->status !== WorkflowInstanceStatus::Completed
            || $instance->outcome !== 'approved') {
            throw ValidationException::withMessages([
                'status' => ['The approval workflow has not completed with an approval, so the report cannot be published.'],
            ]);
        }

        $decided = $instance->tasks()
            ->where('status', 'completed')
            ->where('outcome', 'approve')
            ->pluck('id');

        $attested = PraSignature::query()
            ->where('pra_request_id', $request->id)
            ->where('pra_assessment_id', $final->id)
            ->whereIn('workflow_task_id', $decided)
            ->pluck('workflow_task_id');

        if ($decided->isEmpty() || $decided->diff($attested)->isNotEmpty()) {
            throw ValidationException::withMessages([
                'status' => ['Every approval level needs an attestation on the final version before the report can be published.'],
            ]);
        }
    }

    public function latestInstance(PraRequest $request): ?WorkflowInstance
    {
        return WorkflowInstance::withoutGlobalScopes()
            ->forEntity($request)
            ->whereIn('definition_id', WorkflowDefinition::withoutGlobalScopes()
                ->where('organization_id', $request->organization_id)
                ->where('code', self::DEFINITION_CODE)
                ->select('id'))
            ->orderByDesc('id')
            ->first();
    }

    private function assertTaskBelongsTo(PraRequest $request, WorkflowTask $task): void
    {
        $instance = $task->instance;

        if ($instance === null
            || $instance->entity_type !== $request->getMorphClass()
            || (int) $instance->entity_id !== (int) $request->id
            || ! $task->isOpen()) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException)->setModel(WorkflowTask::class, [$task->id]);
        }
    }

    /** @param array<string, mixed> $payload */
    private function reject(PraRequest $request, WorkflowTask $task, User $actor, array $payload): WorkflowInstance
    {
        $reason = trim((string) ($payload['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => ['A rejection reason is required.']]);
        }

        $code = PraReasonCodes::require('return', $payload['reason_code'] ?? null);

        return DB::transaction(function () use ($request, $task, $actor, $reason, $code): WorkflowInstance {
            PraComment::create([
                'organization_id' => $request->organization_id,
                'pra_request_id' => $request->id,
                'author_id' => $actor->id,
                'thread_type' => 'internal',
                'body' => "Returned for rework: {$reason}",
                'visible_to_requester' => false,
            ]);

            // The engine ends the instance as rejected and tells PraRequestBinding,
            // which moves the request back to the analyst through the state machine.
            return $this->engine->advance($task, 'reject', ['comments' => $reason, 'reason_code' => $code], $actor);
        });
    }
}
