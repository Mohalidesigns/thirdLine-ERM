<?php

namespace App\Services\Pra;

use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectRelationshipType;
use App\Models\ObjectType;
use App\Models\Pra\PraRequest;
use Illuminate\Support\Collection;

/**
 * The PRA request's node in the object graph (ADR 0032 D6.19).
 *
 * The node is keyed on `source_model_type = 'pra_request'` + `source_model_id`,
 * not on `reference_code`: a draft is created as PRA-DRAFT-nnnn and the code
 * changes at submit, so a code-keyed node orphaned every link made at intake.
 * `code` mirrors the reference code and is refreshed on submit. The code lookup
 * survives only as a read fallback for nodes written before the key existed.
 */
class PraGraph
{
    public const MORPH = 'pra_request';

    public function type(int $organizationId): ObjectType
    {
        return ObjectType::firstOrCreate(
            ['organization_id' => $organizationId, 'code' => (string) config('pra.object_type_code', 'pra_request')],
            ['name' => 'PRA Request', 'plural_name' => 'PRA Requests', 'category' => 'assessment', 'is_system' => true, 'is_node_type' => true]
        );
    }

    /** The existing node, or null. Never creates one. */
    public function node(PraRequest $request): ?GraphObject
    {
        $node = GraphObject::query()
            ->where('organization_id', $request->organization_id)
            ->where('source_model_type', self::MORPH)
            ->where('source_model_id', $request->id)
            ->first();

        if ($node !== null) {
            return $node;
        }

        $typeId = ObjectType::query()
            ->where('organization_id', $request->organization_id)
            ->where('code', (string) config('pra.object_type_code', 'pra_request'))
            ->value('id');

        if ($typeId === null) {
            return null;
        }

        return GraphObject::query()
            ->where('organization_id', $request->organization_id)
            ->where('object_type_id', $typeId)
            ->where('code', $request->reference_code)
            ->first();
    }

    /** The node, created (and its type provisioned) when absent; code and name kept in step. */
    public function ensureNode(PraRequest $request): GraphObject
    {
        $node = $this->node($request);

        if ($node === null) {
            return GraphObject::create([
                'organization_id' => $request->organization_id,
                'object_type_id' => $this->type((int) $request->organization_id)->id,
                'code' => $request->reference_code,
                'name' => $request->title,
                'owner_id' => $request->requester_id,
                'status' => $request->status,
                'source_model_type' => self::MORPH,
                'source_model_id' => $request->id,
            ]);
        }

        $node->forceFill([
            'code' => $request->reference_code,
            'name' => $request->title,
            'status' => $request->status,
            'source_model_type' => self::MORPH,
            'source_model_id' => $request->id,
        ]);
        if ($node->isDirty()) {
            $node->save();
        }

        return $node;
    }

    /** The configured relationship type, provisioned when this tenant has none. */
    public function relationshipType(int $organizationId): ObjectRelationshipType
    {
        $code = (string) config('pra.graph.relationship_code', 'relates_to');

        return ObjectRelationshipType::resolve($code)
            ?? ObjectRelationshipType::create([
                'organization_id' => $organizationId,
                'code' => $code,
                'name' => 'Relates To',
            ]);
    }

    /** @return Collection<int, int> object ids this request points at */
    public function linkedObjectIds(PraRequest $request): Collection
    {
        $node = $this->node($request);

        if ($node === null) {
            return collect();
        }

        return ObjectRelationship::query()
            ->where('organization_id', $request->organization_id)
            ->where('from_object_id', $node->id)
            ->orderBy('id')
            ->pluck('to_object_id');
    }
}
