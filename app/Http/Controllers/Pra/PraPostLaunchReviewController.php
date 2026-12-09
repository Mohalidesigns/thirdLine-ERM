<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\StorePostLaunchReviewRequest;
use App\Models\Pra\PraRequest;
use App\Services\Pra\PraAnalyticsService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class PraPostLaunchReviewController extends PraController
{
    public function __construct(
        private readonly PraAnalyticsService $analytics,
    ) {}

    public function show(PraRequest $praRequest): Response
    {
        $this->authorize('recordPostLaunchReview', $praRequest);

        $praRequest->load(['conditions.owner:id,name', 'signatures']);

        return Inertia::render('Pra/PostLaunchReview/Show', [
            'praRequest' => $praRequest,
        ]);
    }

    public function store(StorePostLaunchReviewRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $this->authorize('recordPostLaunchReview', $praRequest);

        $data = $request->validated();
        $this->analytics->recordPostLaunchReview($praRequest, $request->user(), $data['outcome'], $data['notes'] ?? null);

        return redirect()->route('pra.requests.show', $praRequest)->with('success', 'Post-launch review recorded and PRA closed.');
    }
}
