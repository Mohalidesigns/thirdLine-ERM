<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\ClosePraConditionRequest;
use App\Http\Requests\Pra\DecidePraApprovalRequest;
use App\Models\Pra\PraCondition;
use App\Models\Pra\PraRequest;
use App\Models\WorkflowTask;
use App\Presenters\Pra\PraApprovalPresenter;
use App\Services\Pra\PraApprovalService;
use App\Services\Pra\PraConditionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraApprovalController extends PraController
{
    public function __construct(
        private readonly PraApprovalService $approvalService,
        private readonly PraApprovalPresenter $presenter,
        private readonly PraConditionService $conditions,
    ) {}

    public function show(Request $request, PraRequest $praRequest): Response
    {
        $this->authorize('viewApproval', $praRequest);

        return Inertia::render('Pra/Approval/Show', $this->presenter->show($praRequest, $request->user()));
    }

    public function submit(Request $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('submitForApproval', $praRequest);

        $this->approvalService->submitForApproval($praRequest, $request->user());

        return redirect()->route('pra.approval.show', $praRequest)->with('success', 'Submitted to approval workflow.');
    }

    public function decide(DecidePraApprovalRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $data = $request->validated();

        // ADR 0032 D6.2: the task must be open and belong to THIS request. A task
        // id from another request is a 404, not a decision on that other request.
        $task = WorkflowTask::query()
            ->whereKey($data['task_id'])
            ->open()
            ->whereHas('instance', fn ($q) => $q
                ->where('entity_type', $praRequest->getMorphClass())
                ->where('entity_id', $praRequest->id))
            ->firstOrFail();

        // The checkbox arrives as "1"/"on"; the service demands a real true.
        $data['attested'] = $request->boolean('attested');

        $this->approvalService->decide($praRequest, $task, $request->user(), $data['decision'], $data);

        return redirect()->route('pra.approval.show', $praRequest)->with('success', 'Approval decision recorded.');
    }

    /** ERM-13.44: close an approval condition as satisfied or waived, with a note. */
    public function closeCondition(ClosePraConditionRequest $request, PraRequest $praRequest, PraCondition $praCondition): RedirectResponse
    {
        abort_unless((int) $praCondition->pra_request_id === (int) $praRequest->id, 404);

        $this->conditions->close(
            $praRequest,
            $praCondition,
            $request->user(),
            $request->validated('status'),
            $request->validated('closure_note'),
        );

        return redirect()->route('pra.approval.show', $praRequest)->with('success', 'Condition closed.');
    }
}
