<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\StorePraRoutingRuleRequest;
use App\Models\BusinessUnit;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRoutingRule;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraRoutingRuleController extends PraController
{
    public function index(Request $request): Response
    {
        $this->authorize('administer', PraRequest::class);
        $orgId = (int) $request->user()->organization_id;

        return Inertia::render('Pra/Admin/RoutingRules', [
            'rules' => PraRoutingRule::query()
                ->with(['businessUnit:id,name', 'assigneeUser:id,name'])
                ->orderBy('priority')
                ->get(),
            'departments' => BusinessUnit::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'analysts' => User::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'requestTypes' => config('pra.request_types'),
        ]);
    }

    public function store(StorePraRoutingRuleRequest $request): RedirectResponse
    {
        PraRoutingRule::create([
            ...$request->validated(),
            'organization_id' => (int) $request->user()->organization_id,
        ]);

        return redirect()->route('pra.admin.routing-rules.index')->with('success', 'Routing rule created.');
    }

    public function update(StorePraRoutingRuleRequest $request, PraRoutingRule $rule): RedirectResponse
    {
        abort_unless((int) $rule->organization_id === (int) $request->user()->organization_id, 404);
        $rule->update($request->validated());

        return redirect()->route('pra.admin.routing-rules.index')->with('success', 'Routing rule updated.');
    }

    public function destroy(Request $request, PraRoutingRule $rule): RedirectResponse
    {
        $this->authorize('administer', PraRequest::class);
        abort_unless((int) $rule->organization_id === (int) $request->user()->organization_id, 404);
        $rule->delete();

        return redirect()->route('pra.admin.routing-rules.index')->with('success', 'Routing rule deleted.');
    }
}
