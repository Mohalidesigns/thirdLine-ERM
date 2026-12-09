<?php

namespace App\Services\Pra;

use App\Models\Bcms\Application as BcmsApplication;
use App\Models\BusinessUnit;
use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectType;
use App\Models\Pra\PraDocument;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRequestAnalyst;
use App\Models\Pra\PraRequestOption;
use App\Models\Pra\PraRoutingRule;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\NotificationService;
use App\Services\ReferenceCodeService;
use App\Support\Pra\PraReasonCodes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PraIntakeService
{
    public function __construct(
        private readonly FileUploadService $fileUploadService,
        private readonly PraStateMachine $machine,
        private readonly PraGraph $graph,
    ) {}

    /**
     * Save or update a PRA request in draft status (ERM-13.01, 13.02, 13.03, 13.07, 13.11).
     *
     * @param  array<string, mixed>  $data
     * @param  list<UploadedFile>  $files
     */
    public function saveDraft(User $requester, array $data, ?PraRequest $existing = null, array $files = []): PraRequest
    {
        return DB::transaction(function () use ($requester, $data, $existing, $files): PraRequest {
            $organizationId = (int) $requester->organization_id;
            $businessUnitId = $data['business_unit_id'] ?? $requester->business_unit_id ?? null;
            $departmentName = $data['department_name'] ?? null;

            if ($businessUnitId && ! $departmentName) {
                $departmentName = BusinessUnit::query()
                    ->where('organization_id', $organizationId)
                    ->where('id', $businessUnitId)
                    ->value('name');
            }

            $attributes = [
                'organization_id' => $organizationId,
                'title' => $data['title'],
                'request_type' => $data['request_type'] ?? 'new_product',
                'business_unit_id' => $businessUnitId,
                'department_name' => $departmentName,
                'urgency' => $data['urgency'] ?? 'medium',
                'current_process' => $data['current_process'] ?? null,
                'proposed_process' => $data['proposed_process'] ?? null,
                'justification' => $data['justification'] ?? null,
                'impact_summary' => $data['impact_summary'] ?? null,
                'comments' => $data['comments'] ?? null,
                'custom_attributes' => $data['custom_attributes'] ?? null,
                'affected_applications' => $this->hydrateApplications($organizationId, $data['affected_application_ids'] ?? []),
            ];

            if ($existing) {
                $existing->update($attributes);
                $request = $existing->fresh();
            } else {
                $attributes['requester_id'] = $requester->id;
                $attributes['status'] = 'draft';
                $attributes['reference_code'] = ReferenceCodeService::generate(
                    'pra_requests',
                    'reference_code',
                    'PRA-DRAFT',
                    4,
                    $organizationId,
                );
                $request = PraRequest::create($attributes);
            }

            if (array_key_exists('options', $data)) {
                $this->syncOptions($request, $data['options'] ?? []);
            }

            if (array_key_exists('linked_object_ids', $data)) {
                $this->syncGraphLinks($request, $requester, $data['linked_object_ids'] ?? []);
            }

            foreach ($files as $file) {
                $this->storeDocument($request, $requester, $file, 'requester');
            }

            return $request->load(['options', 'documents', 'analysts.analyst', 'stageEvents']);
        });
    }

    /**
     * Submit a PRA request: assign final unique reference code, start SLA,
     * auto-route via pra_routing_rules, and notify requester (ERM-13.06, 13.09, 13.12).
     */
    public function submit(PraRequest $request, User $actor): PraRequest
    {
        if ($request->status !== 'draft') {
            throw ValidationException::withMessages([
                'status' => ['Only draft requests can be submitted.'],
            ]);
        }

        return DB::transaction(function () use ($request, $actor): PraRequest {
            $now = now();
            $slaHours = (int) config('pra.default_sla_hours', 120);

            $attributes = [
                'submitted_at' => $now,
                'sla_started_at' => $now,
                'sla_due_at' => $now->copy()->addHours($slaHours),
            ];

            if (str_starts_with((string) $request->reference_code, 'PRA-DRAFT-')) {
                $attributes['reference_code'] = ReferenceCodeService::generate(
                    'pra_requests',
                    'reference_code',
                    'PRA',
                    4,
                    (int) $request->organization_id,
                );
            }

            $this->machine->transition($request, 'submitted', $actor, 'PRA request submitted', null, $attributes);

            // The graph node mirrors the reference code (ADR 0032 D6.19); it is
            // found by source model, so the code change cannot orphan it.
            if ($this->graph->node($request) !== null) {
                $this->graph->ensureNode($request);
            }

            $this->autoRoute($request, $actor);

            NotificationService::send(
                (int) $request->organization_id,
                (int) $request->requester_id,
                'pra_request_submitted',
                "PRA Request {$request->reference_code} Submitted",
                "Your request \"{$request->title}\" has been received. Expected SLA due: {$request->sla_due_at?->toDateTimeString()} UTC.",
                [
                    'pra_request_id' => $request->id,
                    'reference_code' => $request->reference_code,
                    'sla_due_at' => $request->sla_due_at?->toIso8601String(),
                ],
                route('pra.requests.show', $request, false),
            );

            return $request->fresh(['options', 'documents', 'analysts.analyst', 'stageEvents']);
        });
    }

    /**
     * Withdraw a submitted request within the configurable window (ERM-13.10).
     */
    public function withdraw(PraRequest $request, User $actor, ?string $reason = null, ?string $reasonCode = null): PraRequest
    {
        if ($request->status !== 'submitted') {
            throw ValidationException::withMessages([
                'status' => ['Only submitted requests that have not entered risk review can be withdrawn.'],
            ]);
        }

        $windowHours = (int) config('pra.withdrawal_window_hours', 24);
        if ($request->submitted_at && $request->submitted_at->copy()->addHours($windowHours)->isPast()) {
            throw ValidationException::withMessages([
                'status' => ["The {$windowHours}-hour withdrawal window has expired."],
            ]);
        }

        $code = PraReasonCodes::require('withdrawal', $reasonCode);

        return DB::transaction(function () use ($request, $actor, $reason, $code): PraRequest {
            $this->machine->transition(
                $request,
                'withdrawn',
                $actor,
                $reason ?? 'Withdrawn by requester.',
                $code,
                ['withdrawn_at' => now()],
            );

            $assignedIds = $request->analysts()->pluck('analyst_id')->all();
            if ($assignedIds !== []) {
                NotificationService::sendMany(
                    (int) $request->organization_id,
                    $assignedIds,
                    'pra_request_withdrawn',
                    "PRA Request {$request->reference_code} Withdrawn",
                    "Requester withdrew \"{$request->title}\".",
                    ['pra_request_id' => $request->id],
                    route('pra.requests.show', $request, false),
                );
            }

            return $request->fresh(['options', 'documents', 'analysts.analyst', 'stageEvents']);
        });
    }

    public function storeDocument(PraRequest $request, User $uploader, UploadedFile $file, string $source = 'requester'): PraDocument
    {
        $stored = $this->fileUploadService->store(
            $file,
            "pra/{$request->organization_id}/{$request->id}",
            FileUploadService::PROFILE_PRA_DOCUMENT
        );

        return PraDocument::create([
            'organization_id' => $request->organization_id,
            'pra_request_id' => $request->id,
            'uploaded_by' => $uploader->id,
            'source' => $source,
            'original_filename' => $stored['file_name'],
            'storage_path' => $stored['storage_path'],
            'mime_type' => $file->getMimeType(),
            'file_size_bytes' => $stored['file_size_bytes'],
            'extraction_status' => 'pending',
        ]);
    }

    /**
     * ERM-13.04: Structured application inventory from bcms_applications or metadata GraphObject fallback.
     *
     * @return list<array{id: int, source: string, name: string, code: ?string, owner_name: ?string}>
     */
    public function resolveApplicationInventory(int $organizationId): array
    {
        $bcmsApps = BcmsApplication::query()
            ->where('organization_id', $organizationId)
            ->with('owner:id,name')
            ->orderBy('name')
            ->get();

        if ($bcmsApps->isNotEmpty()) {
            return $bcmsApps->map(fn (BcmsApplication $app): array => [
                'id' => $app->id,
                'source' => 'bcms_applications',
                'name' => $app->name,
                'code' => $app->code ?? null,
                'owner_name' => $app->owner?->name,
            ])->values()->all();
        }

        $appType = ObjectType::query()
            ->where('organization_id', $organizationId)
            ->where('code', 'application')
            ->first();

        if (! $appType) {
            return [];
        }

        return GraphObject::query()
            ->where('organization_id', $organizationId)
            ->where('object_type_id', $appType->id)
            ->with('owner:id,name')
            ->orderBy('name')
            ->get()
            ->map(fn (GraphObject $obj): array => [
                'id' => $obj->id,
                'source' => 'graph_object',
                'name' => $obj->name,
                'code' => $obj->code,
                'owner_name' => $obj->owner?->name,
            ])->values()->all();
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<array<string, mixed>>
     */
    private function hydrateApplications(int $organizationId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $numericIds = array_values(array_unique(array_map('intval', $ids)));
        $inventory = collect($this->resolveApplicationInventory($organizationId))->keyBy('id');

        return collect($numericIds)
            ->map(fn (int $id) => $inventory->get($id))
            ->filter()
            ->values()
            ->all();
    }

    /** @param list<array<string, mixed>> $options */
    private function syncOptions(PraRequest $request, array $options): void
    {
        PraRequestOption::query()->where('pra_request_id', $request->id)->delete();

        foreach (array_values($options) as $index => $option) {
            if (empty($option['title'])) {
                continue;
            }
            $code = $option['option_code'] ?? chr(65 + $index);
            PraRequestOption::create([
                'organization_id' => $request->organization_id,
                'pra_request_id' => $request->id,
                'option_code' => (string) $code,
                'title' => (string) $option['title'],
                'description' => $option['description'] ?? null,
                'sort_order' => $index,
            ]);
        }
    }

    /** @param list<int|string> $targetObjectIds */
    private function syncGraphLinks(PraRequest $request, User $actor, array $targetObjectIds): void
    {
        $sourceObject = $this->graph->ensureNode($request);
        $relType = $this->graph->relationshipType((int) $request->organization_id);

        ObjectRelationship::query()
            ->where('organization_id', $request->organization_id)
            ->where('from_object_id', $sourceObject->id)
            ->delete();

        foreach (array_unique(array_map('intval', $targetObjectIds)) as $targetId) {
            if ($targetId <= 0) {
                continue;
            }
            ObjectRelationship::create([
                'organization_id' => $request->organization_id,
                'relationship_type_id' => $relType->id,
                'from_object_id' => $sourceObject->id,
                'to_object_id' => $targetId,
                'created_by' => $actor->id,
            ]);
        }
    }

    private function autoRoute(PraRequest $request, User $actor): void
    {
        $rule = PraRoutingRule::query()
            ->where('organization_id', $request->organization_id)
            ->where('is_active', true)
            ->where(function ($q) use ($request): void {
                $q->whereNull('request_type')->orWhere('request_type', $request->request_type);
            })
            ->where(function ($q) use ($request): void {
                $q->whereNull('business_unit_id')->orWhere('business_unit_id', $request->business_unit_id);
            })
            ->orderBy('priority')
            ->first();

        if (! $rule) {
            return;
        }

        $assigneeId = $rule->assignee_user_id;
        if (! $assigneeId && $rule->assignee_role) {
            $assigneeId = User::query()
                ->where('organization_id', $request->organization_id)
                ->role($rule->assignee_role)
                ->value('id');
        }

        if ($assigneeId) {
            PraRequestAnalyst::firstOrCreate(
                [
                    'pra_request_id' => $request->id,
                    'analyst_id' => $assigneeId,
                ],
                [
                    'organization_id' => $request->organization_id,
                    'role' => 'primary',
                    'assigned_by' => $actor->id,
                    'assigned_at' => now(),
                ]
            );
        }
    }
}
