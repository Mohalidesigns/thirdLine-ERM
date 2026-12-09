<?php

namespace App\Http\Controllers\Pra;

use App\Models\Pra\PraRequest;
use App\Presenters\Pra\PraReviewPresenter;
use App\Services\Pra\PraReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraQueueController extends PraController
{
    public function __construct(
        private readonly PraReviewPresenter $presenter,
        private readonly PraReviewService $reviewService,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewQueue', PraRequest::class);

        return Inertia::render('Pra/Queue/Index', $this->presenter->queue($request, $request->user()));
    }

    public function claim(Request $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('claim', $praRequest);

        $this->reviewService->assignAnalyst($praRequest, $request->user(), $request->user(), 'primary');

        return redirect()->route('pra.review.show', $praRequest)->with('success', 'Assigned to you.');
    }
}
