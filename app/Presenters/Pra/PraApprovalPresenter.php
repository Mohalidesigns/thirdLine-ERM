<?php

namespace App\Presenters\Pra;

use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Models\User;
use App\Models\WorkflowTask;
use App\Services\Pra\PraApprovalService;
use App\Services\Pra\PraSignoffService;
use App\Services\Workflow\WorkflowEngine;
use App\Support\Pra\PraReasonCodes;

/**
 * The payload of the approval screen (ADR 0032 D1, D3). The screen computes
 * nothing: levels, the attestation text, who may decide and which downloads are
 * allowed all come from here.
 */
class PraApprovalPresenter
{
    public function __construct(
        private readonly PraApprovalService $approvals,
        private readonly PraSignoffService $signoff,
        private readonly WorkflowEngine $engine,
    ) {}

    /** @return array<string, mixed> */
    public function show(PraRequest $praRequest, User $user): array
    {
        $praRequest->load(['assessments.findings', 'conditions.owner:id,name', 'comments.author:id,name', 'stageEvents']);

        $instance = $this->engine->openInstanceFor($praRequest);
        $openTasks = $instance ? $instance->tasks()->open()->get() : collect();

        $myTask = $openTasks->first(fn (WorkflowTask $t): bool => $this->engine->canAct($t, $user));

        $final = $praRequest->assessments
            ->where('version_type', 'final')
            ->where('is_locked', true)
            ->sortByDesc('version_number')
            ->first();

        $statements = $final instanceof PraAssessment
            ? collect(array_keys(PraSignoffService::DECISIONS))
                ->mapWithKeys(fn (string $d): array => [$d => $this->signoff->statementFor($praRequest, $final, $d)])
                ->all()
            : [];

        $payload = $praRequest->toArray();
        unset($payload['signatures']);

        return [
            'praRequest' => $payload,
            'openTasks' => $openTasks->map(fn (WorkflowTask $t): array => [
                'id' => $t->id,
                'node_code' => $t->node_code,
                'node_name' => $t->node_name,
                'due_at' => $t->due_at?->toIso8601String(),
                'can_act' => $this->engine->canAct($t, $user),
            ])->values()->all(),
            'myTaskId' => $myTask?->id,
            'levels' => $this->approvals->levels($praRequest),
            'attestationStatements' => $statements,
            'reasonCodes' => PraReasonCodes::options('return'),
            'stageReport' => $this->approvals->stageReport($praRequest),
            'users' => User::query()->where('organization_id', $user->organization_id)->orderBy('name')->get(['id', 'name']),
            'can' => [
                'decide' => $myTask !== null,
                'submit' => $user->can('submitForApproval', $praRequest) && $praRequest->status === 'finalised',
                'publish' => $user->can('publish', $praRequest)
                    && in_array($praRequest->status, ['approved', 'approved_with_conditions'], true),
                'manageConditions' => $user->can('manageConditions', $praRequest),
                'downloadReport' => $user->can('downloadReport', $praRequest),
            ],
        ];
    }
}
