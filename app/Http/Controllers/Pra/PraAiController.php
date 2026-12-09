<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\EditPraAssessmentRequest;
use App\Http\Requests\Pra\StorePraFeedbackRequest;
use App\Jobs\Pra\GeneratePraDraftJob;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Services\Pra\Ai\PraAiDrafter;
use App\Services\Pra\PraAssessmentService;
use App\Services\Pra\PraStateMachine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PraAiController extends PraController
{
    public function __construct(
        private readonly PraAiDrafter $drafter,
        private readonly PraAssessmentService $assessmentService,
        private readonly PraStateMachine $machine,
    ) {}

    public function generate(Request $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('generateAi', $praRequest);

        if (! $this->drafter->available($praRequest)) {
            return redirect()
                ->route('pra.review.show', $praRequest)
                ->withErrors(['ai' => $this->drafter->unavailableReason($praRequest) ?? 'AI generation is unavailable.']);
        }

        // The state machine refuses a request that is not being drafted (a
        // published one, a draft, one already drafting) with a ValidationException.
        $this->machine->transition($praRequest, 'ai_drafting', $request->user(), null);

        GeneratePraDraftJob::dispatch(
            (int) $praRequest->organization_id,
            (int) $praRequest->id,
            $request->user()->id
        );

        return redirect()
            ->route('pra.review.show', $praRequest)
            ->with('success', 'AI risk assessment draft queued (expected 30–140s on local model).');
    }

    public function edit(EditPraAssessmentRequest $request, PraRequest $praRequest, PraAssessment $assessment): RedirectResponse
    {
        $this->authorize('editAssessment', $praRequest);
        abort_unless((int) $assessment->pra_request_id === (int) $praRequest->id, 404);
        $this->assessmentService->saveAnalystEdit($assessment, $request->user(), $request->validated());

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'New analyst edit version saved.');
    }

    public function finalise(Request $request, PraRequest $praRequest, PraAssessment $assessment): RedirectResponse
    {
        $this->authorize('finalise', $praRequest);
        abort_unless((int) $assessment->pra_request_id === (int) $praRequest->id, 404);
        $this->assessmentService->finalise($assessment, $request->user());

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Assessment finalised for approval.');
    }

    public function feedback(StorePraFeedbackRequest $request, PraRequest $praRequest, PraAssessment $assessment): RedirectResponse
    {
        $this->authorize('giveFeedback', $praRequest);
        abort_unless((int) $assessment->pra_request_id === (int) $praRequest->id, 404);
        $this->assessmentService->submitFeedback($assessment, $request->user(), $request->validated());

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'AI feedback recorded.');
    }

    public function publish(Request $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('publish', $praRequest);
        $this->assessmentService->publish($praRequest, $request->user());

        return redirect()->route('pra.requests.show', $praRequest)->with('success', 'Report published to requester.');
    }
}
