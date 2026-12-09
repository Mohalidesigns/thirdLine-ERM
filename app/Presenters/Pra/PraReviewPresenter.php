<?php

namespace App\Presenters\Pra;

use App\Models\BusinessUnit;
use App\Models\GraphObject;
use App\Models\Pra\PraRequest;
use App\Models\RiskCategory;
use App\Models\ScoringProfile;
use App\Models\User;
use App\Services\Pra\Ai\PraAiDrafter;
use App\Services\Pra\PraSlaService;
use App\Support\Pra\PraReasonCodes;
use Illuminate\Http\Request;

class PraReviewPresenter
{
    public function __construct(
        private readonly PraAiDrafter $drafter,
    ) {}

    /** @return array<string, mixed> */
    public function queue(Request $httpRequest, User $user): array
    {
        $query = PraRequest::query()
            ->where('status', '!=', 'draft')
            ->with(['requester:id,name', 'businessUnit:id,name', 'analysts.analyst:id,name'])
            ->latest('submitted_at');

        if ($status = $httpRequest->string('status')->toString()) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', PraSlaService::ACTIVE_SLA_STATUSES);
        }

        if ($buId = $httpRequest->integer('business_unit_id')) {
            $query->where('business_unit_id', $buId);
        }
        if ($urgency = $httpRequest->string('urgency')->toString()) {
            $query->where('urgency', $urgency);
        }
        if ($httpRequest->boolean('unassigned_only')) {
            $query->whereDoesntHave('analysts');
        }

        return [
            'requests' => $query->paginate(15)->withQueryString(),
            'filters' => $httpRequest->only(['status', 'business_unit_id', 'urgency', 'unassigned_only']),
            'departments' => BusinessUnit::query()->where('organization_id', $user->organization_id)->orderBy('name')->get(['id', 'name']),
            'urgencies' => config('pra.urgencies'),
        ];
    }

    /** @return array<string, mixed> */
    public function workspace(PraRequest $praRequest, User $user): array
    {
        $orgId = (int) $user->organization_id;

        $praRequest->load([
            'requester:id,name,email',
            'businessUnit:id,name',
            'options',
            'documents.uploader:id,name',
            'analysts.analyst:id,name',
            'considerations.analyst:id,name',
            'comments.author:id,name',
            'stageEvents',
            'riskCategory:id,name',
            'scoringProfile:id,name',
            'assessments.findings',
            'aiRuns',
        ]);

        $libraryItems = GraphObject::query()
            ->where('organization_id', $orgId)
            ->with('objectType:id,code,name')
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'code', 'name', 'object_type_id'])
            ->map(fn (GraphObject $obj): array => [
                'id' => $obj->id,
                'code' => $obj->code,
                'name' => $obj->name,
                'type' => $obj->objectType?->name ?? 'Object',
            ])->all();

        return [
            'praRequest' => $praRequest,
            'analysts' => User::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'riskCategories' => RiskCategory::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'scoringProfiles' => ScoringProfile::query()->where('organization_id', $orgId)->orderBy('name')->get(['id', 'name']),
            'libraryItems' => $libraryItems,
            'aiAvailable' => $this->drafter->available($praRequest),
            'aiUnavailableReason' => $this->drafter->unavailableReason($praRequest),
            'clarificationReasonCodes' => PraReasonCodes::options('clarification'),
        ];
    }

    /** @return array<string, mixed> */
    public function workload(User $user): array
    {
        $active = PraRequest::query()
            ->whereIn('status', [...PraSlaService::ACTIVE_SLA_STATUSES, 'pending_requester_input'])
            ->with(['analysts.analyst:id,name', 'businessUnit:id,name'])
            ->get();

        $now = now();
        $overdueCount = $active->filter(
            fn (PraRequest $r): bool => $r->sla_breached_at !== null
                || ($r->sla_paused_at === null && $r->sla_due_at !== null && $r->sla_due_at->lt($now))
        )->count();

        $byUrgency = $active->groupBy('urgency')->map->count()->all();
        $byStatus = $active->groupBy('status')->map->count()->all();

        $byAnalyst = [];
        foreach ($active as $req) {
            if ($req->analysts->isEmpty()) {
                $byAnalyst['Unassigned'] = ($byAnalyst['Unassigned'] ?? 0) + 1;

                continue;
            }
            foreach ($req->analysts as $assignment) {
                $name = $assignment->analyst?->name ?? 'Analyst';
                $byAnalyst[$name] = ($byAnalyst[$name] ?? 0) + 1;
            }
        }

        return [
            'summary' => [
                'total_pending' => $active->count(),
                'overdue' => $overdueCount,
                'paused_for_clarification' => $active->where('status', 'pending_requester_input')->count(),
            ],
            'byUrgency' => $byUrgency,
            'byStatus' => $byStatus,
            'byAnalyst' => $byAnalyst,
            'requests' => $active->map(fn (PraRequest $r): array => [
                'uuid' => $r->uuid,
                'reference_code' => $r->reference_code,
                'title' => $r->title,
                'status' => $r->status,
                'urgency' => $r->urgency,
                'sla_due_at' => $r->sla_due_at?->toIso8601String(),
                'sla_breached_at' => $r->sla_breached_at?->toIso8601String(),
                'is_overdue' => $r->sla_breached_at !== null || ($r->sla_paused_at === null && $r->sla_due_at !== null && $r->sla_due_at->lt($now)),
                'age_days' => $r->submitted_at ? (int) $r->submitted_at->diffInDays($now) : 0,
                'analysts' => $r->analysts->map(fn ($a) => $a->analyst?->name)->filter()->values()->all(),
            ])->values()->all(),
        ];
    }
}
