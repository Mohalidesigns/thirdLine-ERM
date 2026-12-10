<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\LinkPraRiskRegisterRequest;
use App\Models\BusinessUnit;
use App\Models\Period;
use App\Models\Pra\PraRequest;
use App\Models\RiskCategory;
use App\Services\Pra\PraAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use ThirdLine\Reporting\DocumentRenderer;

class PraAnalyticsController extends PraController
{
    public function __construct(
        private readonly PraAnalyticsService $analytics,
        private readonly DocumentRenderer $renderer,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAnalytics', PraRequest::class);
        $filters = $request->only(['business_unit_id', 'risk_category_id', 'status', 'period']);
        $orgId = (int) $request->user()->organization_id;

        return Inertia::render('Pra/Analytics/Index', [
            'dashboard' => $this->analytics->dashboard($request->user(), $filters),
            'filters' => $filters,
            'departments' => BusinessUnit::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'riskCategories' => RiskCategory::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'periods' => Period::query()->where('organization_id', $orgId)->orderByDesc('start_date')->get(['id', 'name']),
        ]);
    }

    public function exportBoardPack(Request $request): HttpResponse
    {
        $this->authorize('viewAnalytics', PraRequest::class);
        $filters = $request->only(['business_unit_id', 'risk_category_id', 'status', 'period']);
        $dashboard = $this->analytics->dashboard($request->user(), $filters);

        $rendered = $this->renderer->render(
            'reports.pdf.pra-pipeline-board',
            ['dashboard' => $dashboard, 'title' => 'PRA Management Pipeline Report'],
            DocumentRenderer::FORMAT_PDF
        );

        return response($rendered['content'], 200, [
            'Content-Type' => $rendered['mime'],
            'Content-Disposition' => 'attachment; filename="pra-pipeline-board-pack.pdf"',
        ]);
    }

    public function auditExport(PraRequest $praRequest): JsonResponse
    {
        $this->authorize('exportAudit', $praRequest);

        return response()->json([
            'reference_code' => $praRequest->reference_code,
            'events' => $this->analytics->auditExport($praRequest),
            'attestations' => $this->analytics->attestationExport($praRequest),
        ]);
    }

    public function linkRegister(LinkPraRiskRegisterRequest $request, PraRequest $praRequest): RedirectResponse
    {
        $data = $request->validated();
        $risk = $this->analytics->linkToEnterpriseRisk(
            $praRequest,
            $request->user(),
            $data['title'] ?? null,
            $data['description'] ?? null,
        );

        return redirect()->route('pra.review.show', $praRequest)->with('success', "Linked to Enterprise Risk {$risk->risk_code} (Draft).");
    }
}
