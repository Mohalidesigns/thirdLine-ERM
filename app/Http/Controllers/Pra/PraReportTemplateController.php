<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\StorePraReportTemplateRequest;
use App\Models\Pra\PraReportTemplate;
use App\Models\Pra\PraRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraReportTemplateController extends PraController
{
    public function index(): Response
    {
        $this->authorize('administer', PraRequest::class);

        return Inertia::render('Pra/Admin/ReportTemplates', [
            'templates' => PraReportTemplate::query()->latest()->get(),
        ]);
    }

    public function store(StorePraReportTemplateRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $orgId = (int) $request->user()->organization_id;

        if (! empty($data['is_default'])) {
            PraReportTemplate::query()->where('organization_id', $orgId)->update(['is_default' => false]);
        }

        PraReportTemplate::create([
            'organization_id' => $orgId,
            'name' => $data['name'],
            'sections' => array_values($data['sections']),
            'is_default' => (bool) ($data['is_default'] ?? false),
            'is_active' => true,
        ]);

        return redirect()->route('pra.admin.report-templates.index')->with('success', 'Report template created.');
    }

    public function destroy(Request $request, PraReportTemplate $template): RedirectResponse
    {
        $this->authorize('administer', PraRequest::class);
        abort_unless((int) $template->organization_id === (int) $request->user()->organization_id, 404);
        $template->delete();

        return redirect()->route('pra.admin.report-templates.index')->with('success', 'Report template removed.');
    }
}
