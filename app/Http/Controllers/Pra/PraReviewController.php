<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\AssignPraAnalystRequest;
use App\Http\Requests\Pra\LinkPraLibraryRequest;
use App\Http\Requests\Pra\ReplyPraClarificationRequest;
use App\Http\Requests\Pra\RequestPraClarificationRequest;
use App\Http\Requests\Pra\StorePraAnalystDocumentRequest;
use App\Http\Requests\Pra\StorePraConsiderationRequest;
use App\Http\Requests\Pra\UpdatePraCategorisationRequest;
use App\Models\Pra\PraRequest;
use App\Models\User;
use App\Presenters\Pra\PraReviewPresenter;
use App\Services\Pra\PraReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraReviewController extends PraController
{
    public function __construct(
        private readonly PraReviewPresenter $presenter,
        private readonly PraReviewService $reviewService,
    ) {}

    public function show(Request $request, PraRequest $praRequest): Response
    {
        $this->authorize('review', $praRequest);

        return Inertia::render('Pra/Review/Show', $this->presenter->workspace($praRequest, $request->user()));
    }

    public function assignAnalyst(AssignPraAnalystRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $data = $request->validated();
        $analyst = User::findOrFail($data['analyst_id']);
        $this->reviewService->assignAnalyst($praRequest, $analyst, $request->user(), $data['role']);

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Analyst assigned.');
    }

    public function storeConsideration(StorePraConsiderationRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->reviewService->addConsideration($praRequest, $request->user(), $request->validated());

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Consideration recorded.');
    }

    public function storeDocument(StorePraAnalystDocumentRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->reviewService->uploadAnalystDocument($praRequest, $request->user(), $request->file('document'));

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Analyst document uploaded.');
    }

    public function requestClarification(RequestPraClarificationRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->reviewService->requestClarification(
            $praRequest,
            $request->user(),
            $request->validated('message'),
            $request->validated('reason_code'),
        );

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Clarification requested; SLA paused.');
    }

    public function replyClarification(ReplyPraClarificationRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('replyClarification', $praRequest);
        $this->reviewService->replyToClarification($praRequest, $request->user(), $request->validated('message'));

        return redirect()->route('pra.requests.show', $praRequest)->with('success', 'Clarification reply sent.');
    }

    public function updateCategorisation(UpdatePraCategorisationRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $data = $request->validated();
        $this->reviewService->updateCategorisation(
            $praRequest,
            $request->user(),
            $data['risk_category_id'] ?? null,
            $data['scoring_profile_id'] ?? null,
        );

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Categorisation updated.');
    }

    public function linkLibrary(LinkPraLibraryRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->reviewService->linkLibraryObjects($praRequest, $request->user(), $request->validated('object_ids'));

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Library items linked.');
    }
}
