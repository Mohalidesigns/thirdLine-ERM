<?php

namespace App\Services\Pra;

use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectType;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraSignature;
use App\Models\Pra\PraStageEvent;
use App\Models\Risk;
use App\Models\RiskAuditTrail;
use App\Models\RiskCategory;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\ReferenceCodeService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PraAnalyticsService
{
    public function __construct(
        private readonly PraStateMachine $machine,
        private readonly PraGraph $graph,
        private readonly PraConditionService $conditions,
    ) {}

    private const RATING_RANK = [
        'Low' => 1,
        'Medium' => 2,
        'High' => 3,
        'Critical' => 4,
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function dashboard(User $user, array $filters = []): array
    {
        $isEnterprise = $user->can('pra.analytics.enterprise')
            || $user->hasAnyRole(['risk-manager', 'chief-risk-officer', 'risk-analyst', 'super-admin']);

        $query = $this->scopedQuery($user, $isEnterprise, $filters);
        $requests = $query->with(['businessUnit:id,name'])->get();

        $completedStatuses = ['approved', 'approved_with_conditions', 'published', 'post_launch_review', 'closed'];
        /** @var \Illuminate\Database\Eloquent\Collection<int, PraRequest> $requests */
        $completed = $requests->whereIn('status', $completedStatuses);

        $turnaroundHours = $completed
            ->filter(fn (PraRequest $r): bool => $r->submitted_at !== null && $r->published_at !== null)
            ->map(fn (PraRequest $r): float => round($r->submitted_at->diffInMinutes($r->published_at) / 60, 2));

        $ratingDistribution = [
            'Low' => $requests->where('overall_rating', 'Low')->count(),
            'Medium' => $requests->where('overall_rating', 'Medium')->count(),
            'High' => $requests->where('overall_rating', 'High')->count(),
            'Critical' => $requests->where('overall_rating', 'Critical')->count(),
        ];

        $requestIds = $requests->pluck('id')->all();

        return [
            'scope' => $isEnterprise ? 'enterprise' : 'department',
            'departmentId' => $isEnterprise ? null : $user->business_unit_id,
            'metrics' => [
                'submitted_count' => $requests->count(),
                'in_progress_count' => $requests->whereIn('status', [...PraSlaService::ACTIVE_SLA_STATUSES, 'pending_requester_input'])->count(),
                'completed_count' => $completed->count(),
                'avg_turnaround_hours' => $turnaroundHours->isNotEmpty() ? round($turnaroundHours->avg(), 2) : null,
                'sla_breaches' => $requests->whereNotNull('sla_breached_at')->count(),
            ],
            'ratingDistribution' => $ratingDistribution,
            'trends' => $this->trends($requests),
            'sla' => $this->slaPerformance($requests),
            'ageing' => $this->ageing($requests),
            'returns' => $this->returnsAndReasons($requestIds),
            'analysts' => $user->can('pra.analytics.analyst') ? $this->analystPerformance($requestIds) : null,
            'period' => ! empty($filters['period']) ? (int) $filters['period'] : null,
            'aiOverrides' => $this->aiOverrideStats($requestIds),
            'bottlenecks' => $this->bottleneckReport($requestIds),
            'pipeline' => $requests->map(fn (PraRequest $r): array => [
                'uuid' => $r->uuid,
                'reference_code' => $r->reference_code,
                'title' => $r->title,
                'department' => $r->businessUnit->name ?? $r->department_name ?? '—',
                'status' => $r->status,
                'overall_rating' => $r->overall_rating ?? 'Unrated',
                'sla_breached' => $r->sla_breached_at !== null,
            ])->values()->all(),
        ];
    }

    /**
     * Monthly submitted and completed counts, oldest first. Months with no
     * requests are absent rather than zero-filled: there is nothing to say
     * about them.
     *
     * @param  \Illuminate\Support\Collection<int, PraRequest>  $requests
     * @return list<array{month: string, submitted: int, completed: int}>
     */
    private function trends($requests): array
    {
        $out = [];
        foreach ($requests->filter(fn (PraRequest $r) => $r->submitted_at !== null)->groupBy(fn (PraRequest $r) => $r->submitted_at->format('Y-m'))->sortKeys() as $month => $group) {
            $out[] = [
                'month' => (string) $month,
                'submitted' => $group->count(),
                'completed' => $group->whereNotNull('published_at')->count(),
            ];
        }

        return $out;
    }

    /**
     * SLA performance. A rate over nothing is undefined, so with no requests
     * in scope the rate is null, not 0.
     *
     * @param  \Illuminate\Support\Collection<int, PraRequest>  $requests
     * @return array{in_scope: int, breached: int, breach_rate_pct: ?float}
     */
    private function slaPerformance($requests): array
    {
        $breached = $requests->whereNotNull('sla_breached_at')->count();

        return [
            'in_scope' => $requests->count(),
            'breached' => $breached,
            'breach_rate_pct' => $requests->isEmpty() ? null : round($breached / $requests->count() * 100, 1),
        ];
    }

    /**
     * Age of every request still open, in days since submission.
     *
     * @param  \Illuminate\Support\Collection<int, PraRequest>  $requests
     * @return array<string, int>
     */
    private function ageing($requests): array
    {
        $closed = ['approved', 'approved_with_conditions', 'published', 'post_launch_review', 'closed', 'withdrawn', 'rejected', 'draft'];
        $buckets = ['0-7 days' => 0, '8-14 days' => 0, '15-30 days' => 0, '31+ days' => 0];

        foreach ($requests->filter(fn (PraRequest $r) => $r->submitted_at !== null && ! in_array($r->status, $closed, true)) as $r) {
            $days = (int) $r->submitted_at->diffInDays(now());
            $key = $days <= 7 ? '0-7 days' : ($days <= 14 ? '8-14 days' : ($days <= 30 ? '15-30 days' : '31+ days'));
            $buckets[$key]++;
        }

        return $buckets;
    }

    /**
     * Returns, clarification requests and withdrawals, by their configured
     * reason code.
     *
     * @param  list<int>  $requestIds
     * @return list<array{stage: string, reason_code: string, count: int}>
     */
    private function returnsAndReasons(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        return PraStageEvent::query()
            ->whereIn('pra_request_id', $requestIds)
            ->whereNotNull('reason_code')
            ->selectRaw('stage, reason_code, COUNT(*) as total')
            ->groupBy('stage', 'reason_code')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row): array => ['stage' => (string) $row->stage, 'reason_code' => (string) $row->reason_code, 'count' => (int) $row->getAttribute('total')])
            ->all();
    }

    /**
     * Per-analyst throughput. Only built for a holder of pra.analytics.analyst.
     *
     * @param  list<int>  $requestIds
     * @return list<array{analyst: string, assigned: int, completed: int}>
     */
    private function analystPerformance(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        return \App\Models\Pra\PraRequestAnalyst::query()
            ->whereIn('pra_request_id', $requestIds)
            ->with(['analyst:id,name', 'request:id,published_at'])
            ->get()
            ->groupBy('analyst_id')
            ->map(fn ($rows): array => [
                'analyst' => (string) ($rows->first()->analyst->name ?? '—'),
                'assigned' => $rows->count(),
                'completed' => $rows->filter(fn ($r) => $r->request?->published_at !== null)->count(),
            ])->values()->sortByDesc('assigned')->values()->all();
    }

    /**
     * ERM-13.55: AI usage and override tracking across version diffs.
     *
     * @param  list<int>  $requestIds
     * @return array{total_ai_drafts: int, overridden: int, upgraded: int, downgraded: int, unchanged: int}
     */
    public function aiOverrideStats(array $requestIds): array
    {
        if ($requestIds === []) {
            return ['total_ai_drafts' => 0, 'overridden' => 0, 'upgraded' => 0, 'downgraded' => 0, 'unchanged' => 0];
        }

        $aiDrafts = PraAssessment::query()
            ->whereIn('pra_request_id', $requestIds)
            ->where('version_type', 'ai_draft')
            ->get();

        $upgraded = 0;
        $downgraded = 0;
        $unchanged = 0;

        foreach ($aiDrafts as $draft) {
            $later = PraAssessment::query()
                ->where('pra_request_id', $draft->pra_request_id)
                ->whereIn('version_type', ['analyst_edit', 'final'])
                ->where('version_number', '>', $draft->version_number)
                ->latest('version_number')
                ->first();

            if (! $later || ! $draft->overall_rating || ! $later->overall_rating) {
                $unchanged++;

                continue;
            }

            $fromRank = self::RATING_RANK[$draft->overall_rating] ?? 0;
            $toRank = self::RATING_RANK[$later->overall_rating] ?? 0;

            if ($toRank > $fromRank) {
                $upgraded++;
            } elseif ($toRank < $fromRank) {
                $downgraded++;
            } else {
                $unchanged++;
            }
        }

        return [
            'total_ai_drafts' => $aiDrafts->count(),
            'overridden' => $upgraded + $downgraded,
            'upgraded' => $upgraded,
            'downgraded' => $downgraded,
            'unchanged' => $unchanged,
        ];
    }

    /**
     * ERM-13.58: Bottleneck / exception reporting by stage.
     *
     * @param  list<int>  $requestIds
     * @return list<array{stage: string, avg_elapsed_seconds: int, transitions: int}>
     */
    public function bottleneckReport(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }

        return PraStageEvent::query()
            ->whereIn('pra_request_id', $requestIds)
            ->whereNotNull('elapsed_seconds')
            ->selectRaw('stage, COUNT(*) as transitions, AVG(elapsed_seconds) as avg_elapsed')
            ->groupBy('stage')
            ->orderByDesc('avg_elapsed')
            ->get()
            ->map(fn ($row): array => [
                'stage' => (string) $row->stage,
                'avg_elapsed_seconds' => (int) round((float) $row->getAttribute('avg_elapsed')),
                'transitions' => (int) $row->getAttribute('transitions'),
            ])->all();
    }

    /**
     * ERM-13.57: Full lifecycle audit trail export for a single PRA request.
     * Reads the columns the trail actually has: `changed_at`, `changed_by`
     * (joined to the user's name) and `change_reason` (defect 22).
     *
     * @return list<array<string, mixed>>
     */
    public function auditExport(PraRequest $request): array
    {
        $rows = RiskAuditTrail::query()
            ->where('organization_id', $request->organization_id)
            ->where('entity_type', 'pra_request')
            ->where('entity_id', $request->id)
            ->orderBy('id')
            ->get();

        $names = User::query()
            ->whereIn('id', $rows->pluck('changed_by')->filter()->unique()->all())
            ->pluck('name', 'id');

        return $rows->map(fn (RiskAuditTrail $row): array => [
            'timestamp' => $row->changed_at?->toIso8601String(),
            'action_type' => $row->action_type,
            'field_changed' => $row->field_changed,
            'old_value' => $row->old_value,
            'new_value' => $row->new_value,
            'reason' => $row->change_reason,
            'user_id' => $row->changed_by,
            'user_name' => $row->changed_by !== null ? ($names[$row->changed_by] ?? null) : null,
        ])->all();
    }

    /**
     * The in-app attestations for the request (ADR 0032 D3), for the 13.57 export.
     *
     * @return list<array<string, mixed>>
     */
    public function attestationExport(PraRequest $request): array
    {
        return PraSignature::query()
            ->where('pra_request_id', $request->id)
            ->orderBy('signed_at')
            ->orderBy('id')
            ->get()
            ->map(fn (PraSignature $sig): array => [
                'level' => $sig->approval_level,
                'level_name' => $sig->approval_level_name,
                'decision' => $sig->decision,
                'signer_id' => $sig->signer_id,
                'signer' => $sig->signer_name_snapshot,
                'role' => $sig->signer_role_snapshot,
                'assessment_version' => $sig->assessment_version_number,
                'statement' => $sig->statement,
                'signed_at' => $sig->signed_at->toIso8601String(),
                'time_source' => 'system clock',
            ])->all();
    }

    /**
     * ERM-13.56: Prompt-and-link High/Critical assessment to a Draft Enterprise Risk.
     * NEVER writes risks.residual_score, risks.residual_likelihood, or risks.residual_impact.
     *
     * Refused unless the rating is High or Critical and the request is approved
     * (defect 8), and idempotent: a second call returns the risk the first made.
     */
    public function linkToEnterpriseRisk(PraRequest $request, User $actor, ?string $title = null, ?string $description = null): Risk
    {
        return DB::transaction(function () use ($request, $actor, $title, $description): Risk {
            // Serialise double-submits on the request row.
            $locked = PraRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->overall_rating, ['High', 'Critical'], true)) {
                throw ValidationException::withMessages([
                    'overall_rating' => ['Only a High or Critical PRA assessment is linked to the risk register (ERM-13.56).'],
                ]);
            }

            if (! in_array($locked->status, ['approved', 'approved_with_conditions', 'published', 'post_launch_review', 'closed'], true)) {
                throw ValidationException::withMessages([
                    'status' => ['The assessment must be approved before it is linked to the risk register.'],
                ]);
            }

            $existing = $this->existingRiskLink($locked);
            if ($existing !== null) {
                return $existing;
            }

            $categoryId = $locked->risk_category_id
                ?? RiskCategory::query()->where('organization_id', $locked->organization_id)->value('id');

            $risk = Risk::create([
                'organization_id' => $locked->organization_id,
                'risk_code' => ReferenceCodeService::generate('risks', 'risk_code', 'RK', 4, (int) $locked->organization_id),
                'title' => $title ?: "PRA Escalation: {$locked->title}",
                'description' => $description ?: ($locked->proposed_process ?? $locked->justification ?? $locked->title),
                'category_id' => $categoryId,
                'owner_id' => $actor->id,
                'status' => 'draft',
            ]);

            $riskType = ObjectType::firstOrCreate(
                ['organization_id' => $locked->organization_id, 'code' => 'risk'],
                ['name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance', 'is_system' => true, 'is_node_type' => true]
            );
            $relType = $this->graph->relationshipType((int) $locked->organization_id);
            $praObj = $this->graph->ensureNode($locked);

            $riskObj = GraphObject::firstOrCreate(
                ['organization_id' => $locked->organization_id, 'object_type_id' => $riskType->id, 'code' => $risk->risk_code],
                ['name' => $risk->title, 'owner_id' => $risk->risk_owner_id, 'status' => 'draft', 'source_model_type' => 'risk', 'source_model_id' => $risk->id]
            );

            ObjectRelationship::firstOrCreate([
                'organization_id' => $locked->organization_id,
                'relationship_type_id' => $relType->id,
                'from_object_id' => $praObj->id,
                'to_object_id' => $riskObj->id,
            ], [
                'created_by' => $actor->id,
            ]);

            AuditTrailService::record(
                $locked,
                'pra_linked_to_enterprise_risk',
                'risk_id',
                null,
                $risk->risk_code,
                'High/Critical PRA linked to draft Enterprise Risk'
            );

            return $risk;
        });
    }

    /** The register risk this request was already linked to, found from its PRA graph node. */
    private function existingRiskLink(PraRequest $request): ?Risk
    {
        $node = $this->graph->node($request);
        if ($node === null) {
            return null;
        }

        $codes = ObjectRelationship::query()
            ->where('organization_id', $request->organization_id)
            ->where('from_object_id', $node->id)
            ->orderBy('id')
            ->pluck('to_object_id');

        if ($codes->isEmpty()) {
            return null;
        }

        $riskCodes = GraphObject::query()
            ->whereIn('id', $codes)
            ->whereHas('objectType', fn ($q) => $q->where('code', 'risk'))
            ->pluck('code');

        if ($riskCodes->isEmpty()) {
            return null;
        }

        return Risk::query()
            ->where('organization_id', $request->organization_id)
            ->whereIn('risk_code', $riskCodes)
            ->orderBy('id')
            ->first();
    }

    /**
     * ADR 0031 §3b: Post-launch review stage (published -> post_launch_review -> closed).
     * Refused while any approval condition is still open (ADR 0032 D6.26).
     */
    public function recordPostLaunchReview(PraRequest $request, User $actor, string $outcome, ?string $notes = null): PraRequest
    {
        if (! in_array($request->status, ['published', 'post_launch_review'], true)) {
            throw ValidationException::withMessages([
                'status' => ['Post-launch review can only be recorded after the report is published.'],
            ]);
        }

        $this->conditions->assertNoneOpen($request);

        return DB::transaction(function () use ($request, $actor, $outcome, $notes): PraRequest {
            if ($request->status === 'published') {
                $this->machine->transition($request, 'post_launch_review', $actor, "Outcome: {$outcome}");
            }

            $now = now();
            $this->machine->transition($request, 'closed', $actor, "Post-launch review outcome: {$outcome}", null, [
                'post_launch_reviewed_at' => $now,
                'post_launch_review_outcome' => $outcome,
                'post_launch_review_notes' => $notes,
                'closed_at' => $now,
            ]);

            return $request->fresh();
        });
    }

    /** @param array<string, mixed> $filters */
    private function scopedQuery(User $user, bool $isEnterprise, array $filters): Builder
    {
        $query = PraRequest::query()->where('status', '!=', 'draft');

        if (! $isEnterprise) {
            if ($user->business_unit_id) {
                $query->where('business_unit_id', $user->business_unit_id);
            } else {
                $query->where('requester_id', $user->id);
            }
        } elseif (! empty($filters['business_unit_id'])) {
            $query->where('business_unit_id', (int) $filters['business_unit_id']);
        }

        if (! empty($filters['risk_category_id'])) {
            $query->where('risk_category_id', (int) $filters['risk_category_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', (string) $filters['status']);
        }
        if (! empty($filters['period']) && (int) $filters['period'] > 0) {
            $query->where('submitted_at', '>=', now()->subDays((int) $filters['period']));
        }

        return $query;
    }
}
