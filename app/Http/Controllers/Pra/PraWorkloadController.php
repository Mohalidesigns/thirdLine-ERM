<?php

namespace App\Http\Controllers\Pra;

use App\Models\Pra\PraRequest;
use App\Presenters\Pra\PraReviewPresenter;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraWorkloadController extends PraController
{
    public function __construct(
        private readonly PraReviewPresenter $presenter,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewWorkload', PraRequest::class);

        return Inertia::render('Pra/Workload/Index', $this->presenter->workload($request->user()));
    }
}
