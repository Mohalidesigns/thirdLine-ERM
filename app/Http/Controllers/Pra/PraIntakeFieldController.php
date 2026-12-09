<?php

namespace App\Http\Controllers\Pra;

use App\Http\Requests\Pra\StorePraIntakeFieldRequest;
use App\Models\ObjectAttribute;
use App\Models\ObjectType;
use App\Models\Pra\PraRequest;
use App\Services\Pra\Ai\PraAiPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PraIntakeFieldController extends PraController
{
    /**
     * ADR 0032 D4 E1: the read-only "AI data handling" panel. Where a draft
     * would go, whether that is self-hosted, and how long things are kept.
     *
     * @return array<string, mixed>
     */
    private function aiDataHandling(int $orgId): array
    {
        $policy = app(PraAiPolicy::class);
        $endpoint = $policy->endpoint();

        return [
            'profile' => $endpoint['profile'],
            'host' => $endpoint['host'],
            'classification' => $endpoint['self_hosted'] ? 'self_hosted' : 'refused',
            'model' => $endpoint['model'],
            'num_ctx' => config('llm.context.num_ctx'),
            'raw_response_retention_days' => (int) config('pra.ai.raw_response_retention_days'),
        ];
    }

    public function index(Request $request): Response
    {
        $this->authorize('administer', PraRequest::class);
        $orgId = (int) $request->user()->organization_id;
        $objectType = $this->resolveObjectType($orgId);

        $fields = ObjectAttribute::query()
            ->where('object_type_id', $objectType->id)
            ->orderBy('sort_order')
            ->get(['id', 'code', 'label', 'data_type', 'is_required', 'enum_options', 'sort_order']);

        return Inertia::render('Pra/Admin/IntakeFields', [
            'fields' => $fields,
            'aiDataHandling' => $this->aiDataHandling($orgId),
        ]);
    }

    public function store(StorePraIntakeFieldRequest $request): RedirectResponse
    {
        $orgId = (int) $request->user()->organization_id;
        $objectType = $this->resolveObjectType($orgId);
        $data = $request->validated();

        ObjectAttribute::create([
            'object_type_id' => $objectType->id,
            'code' => $data['code'],
            'label' => $data['label'],
            'data_type' => $data['data_type'],
            'is_required' => (bool) ($data['is_required'] ?? false),
            'enum_options' => $data['enum_options'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return redirect()->route('pra.admin.intake-fields.index')->with('success', 'Intake field added.');
    }

    public function update(StorePraIntakeFieldRequest $request, ObjectAttribute $attribute): RedirectResponse
    {
        $orgId = (int) $request->user()->organization_id;
        $objectType = $this->resolveObjectType($orgId);
        abort_unless((int) $attribute->object_type_id === (int) $objectType->id, 404);

        $data = $request->validated();
        $attribute->update([
            'label' => $data['label'],
            'data_type' => $data['data_type'],
            'is_required' => (bool) ($data['is_required'] ?? false),
            'enum_options' => $data['enum_options'] ?? null,
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ]);

        return redirect()->route('pra.admin.intake-fields.index')->with('success', 'Intake field updated.');
    }

    public function destroy(Request $request, ObjectAttribute $attribute): RedirectResponse
    {
        $this->authorize('administer', PraRequest::class);
        $orgId = (int) $request->user()->organization_id;
        $objectType = $this->resolveObjectType($orgId);
        abort_unless((int) $attribute->object_type_id === (int) $objectType->id, 404);

        $attribute->delete();

        return redirect()->route('pra.admin.intake-fields.index')->with('success', 'Intake field removed.');
    }

    private function resolveObjectType(int $organizationId): ObjectType
    {
        return ObjectType::firstOrCreate(
            [
                'organization_id' => $organizationId,
                'code' => config('pra.object_type_code', 'pra_request'),
            ],
            [
                'name' => 'PRA Request',
                'plural_name' => 'PRA Requests',
                'category' => 'assessment',
                'is_system' => true,
                'is_node_type' => true,
            ]
        );
    }
}
