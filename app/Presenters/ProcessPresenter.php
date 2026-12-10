<?php

namespace App\Presenters;

use App\Grids\GridRegistry;
use App\Models\BusinessProcess;
use App\Models\BusinessProcessVersion;
use App\Models\BusinessUnit;
use App\Models\Control;
use App\Models\Entity;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\Organization;
use App\Models\ProcessActivity;
use App\Models\ProcessGroup;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaRegisterRisk;
use App\Models\Risk;
use App\Models\RiskAuditTrail;
use App\Models\User;
use App\Policies\EntityPolicy;
use App\Services\Events\RiskEventUnificationService;
use App\Services\Processes\ProcessCoverageAnalyticsService;
use App\Services\Processes\ProcessRiskAggregationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * Presenter for Process Dashboard, Process Catalogue, Process Detail,
 * Process Create/Edit, and Process Groups Admin (Standard §1, ADR 0028 Phase 2).
 */
class ProcessPresenter
{
    /** Linked-risk rows shipped to the process Show page; the rest are counted, not listed. */
    private const LINKED_ROW_LIMIT = 200;

    public function __construct(
        private readonly GridPresenter $grids,
        private readonly ProcessCoverageAnalyticsService $coverageAnalytics,
        private readonly ProcessRiskAggregationService $aggregation,
        private readonly RiskEventUnificationService $eventUnification,
    ) {}

    /**
     * Props for Processes/Dashboard.
     *
     * Standard §5: `kpis.risk_coverage_pct` is `null` when `total_processes === 0`.
     *
     * @return array<string, mixed>
     */
    public function dashboard(Organization $org, User $user, ?Request $request = null): array
    {
        $orgId = (int) $org->id;

        $filterBuId = $request?->filled('business_unit_id') ? (int) $request->query('business_unit_id') : null;
        $filterGroupId = $request?->filled('process_group_id') ? (int) $request->query('process_group_id') : null;
        $filterOwnerId = $request?->filled('owner_id') ? (int) $request->query('owner_id') : null;
        $filterCriticality = $request?->filled('criticality') && in_array((string) $request->query('criticality'), BusinessProcess::CRITICALITIES, true)
            ? (string) $request->query('criticality')
            : null;
        $filterStatus = $request?->filled('status') && in_array((string) $request->query('status'), BusinessProcess::STATUSES, true)
            ? (string) $request->query('status')
            : null;

        $applyProcessFilters = static function ($query, string $prefix = '') use ($filterBuId, $filterGroupId, $filterOwnerId, $filterCriticality, $filterStatus): void {
            $col = static fn (string $c) => $prefix !== '' ? "{$prefix}.{$c}" : $c;
            if ($filterStatus !== null) {
                $query->where($col('status'), $filterStatus);
            } else {
                $query->where($col('is_active'), true);
            }
            if ($filterBuId !== null) {
                $query->where($col('business_unit_id'), $filterBuId);
            }
            if ($filterGroupId !== null) {
                $query->where($col('process_group_id'), $filterGroupId);
            }
            if ($filterOwnerId !== null) {
                $query->where($col('owner_id'), $filterOwnerId);
            }
            if ($filterCriticality !== null) {
                $query->where($col('criticality'), $filterCriticality);
            }
        };

        $topBase = BusinessProcess::query()->where('organization_id', $orgId)->whereNull('parent_id');
        $applyProcessFilters($topBase);
        $totalProcesses = (clone $topBase)->count();

        $subBase = BusinessProcess::query()->where('organization_id', $orgId)->whereNotNull('parent_id');
        $applyProcessFilters($subBase);
        $totalSubProcesses = (clone $subBase)->count();

        $totalGroups = ProcessGroup::query()
            ->where('organization_id', $orgId)
            ->where('status', ProcessGroup::STATUS_ACTIVE)
            ->when($filterBuId !== null, fn ($q) => $q->where('business_unit_id', $filterBuId))
            ->when($filterGroupId !== null, fn ($q) => $q->where('id', $filterGroupId))
            ->count();

        $criticalProcesses = (clone $topBase)->where('criticality', 'critical')->count();

        // Active top-level processes with at least one non-deleted risk (direct FK or M:N mapping).
        $withRisksQuery = DB::table('business_processes as bp')
            ->where('bp.organization_id', $orgId)
            ->whereNull('bp.deleted_at')
            ->whereNull('bp.parent_id');
        $applyProcessFilters($withRisksQuery, 'bp');
        $processesWithRisks = (int) $withRisksQuery
            ->where(function ($outer) use ($orgId): void {
                $outer->whereExists(function ($sub) use ($orgId): void {
                    $sub->select(DB::raw(1))
                        ->from('risks as r')
                        ->whereColumn('r.process_id', 'bp.id')
                        ->where('r.organization_id', $orgId)
                        ->whereNull('r.deleted_at');
                })->orWhereExists(function ($sub) use ($orgId): void {
                    $sub->select(DB::raw(1))
                        ->from('risk_process_mappings as rpm')
                        ->join('risks as r', 'r.id', '=', 'rpm.risk_id')
                        ->whereColumn('rpm.business_process_id', 'bp.id')
                        ->where('rpm.organization_id', $orgId)
                        ->where('r.organization_id', $orgId)
                        ->whereNull('r.deleted_at');
                });
            })
            ->count();

        $unmappedProcessesCount = max(0, $totalProcesses - $processesWithRisks);

        $riskCoveragePct = $totalProcesses > 0
            ? round(($processesWithRisks / $totalProcesses) * 100, 1)
            : null;

        // Pre-aggregate counts per process_group_id in plain SQL (MariaDB 10.4 ∩ MySQL 8.0.46, zero N+1).
        $topByGroupQuery = DB::table('business_processes')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereNull('parent_id');
        $applyProcessFilters($topByGroupQuery);
        $topByGroup = $topByGroupQuery
            ->selectRaw('process_group_id, COUNT(*) as cnt')
            ->groupBy('process_group_id')
            ->get()
            ->keyBy(static fn ($row) => $row->process_group_id === null ? 'ungrouped' : (string) $row->process_group_id);

        $subByGroupQuery = DB::table('business_processes')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereNotNull('parent_id');
        $applyProcessFilters($subByGroupQuery);
        $subByGroup = $subByGroupQuery
            ->selectRaw('process_group_id, COUNT(*) as cnt')
            ->groupBy('process_group_id')
            ->get()
            ->keyBy(static fn ($row) => $row->process_group_id === null ? 'ungrouped' : (string) $row->process_group_id);

        // Unique linked risks per process_group_id (both direct risks.process_id and M:N risk_process_mappings).
        $groupProcessRowsQuery = DB::table('business_processes as bp')
            ->where('bp.organization_id', $orgId)
            ->whereNull('bp.deleted_at');
        $applyProcessFilters($groupProcessRowsQuery, 'bp');
        $groupProcessRows = $groupProcessRowsQuery->get(['bp.id', 'bp.process_group_id']);
        $groupProcessIds = $groupProcessRows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $groupAgg = $this->aggregation->forProcesses($orgId, $groupProcessIds);
        $riskSetsByGroup = [];
        foreach ($groupProcessRows as $gp) {
            $gKey = $gp->process_group_id === null ? 'ungrouped' : (string) $gp->process_group_id;
            foreach ($groupAgg[(int) $gp->id]['risk_ids'] ?? [] as $rid) {
                $riskSetsByGroup[$gKey][$rid] = true;
            }
        }
        $risksByGroup = collect($riskSetsByGroup)->map(static fn (array $set) => (object) ['cnt' => count($set)]);

        $mappedByGroupQuery = DB::table('business_processes as bp')
            ->where('bp.organization_id', $orgId)
            ->whereNull('bp.deleted_at')
            ->whereNull('bp.parent_id');
        $applyProcessFilters($mappedByGroupQuery, 'bp');
        $mappedByGroup = $mappedByGroupQuery
            ->where(function ($outer) use ($orgId): void {
                $outer->whereExists(function ($sub) use ($orgId): void {
                    $sub->select(DB::raw(1))
                        ->from('risks as r')
                        ->whereColumn('r.process_id', 'bp.id')
                        ->where('r.organization_id', $orgId)
                        ->whereNull('r.deleted_at');
                })->orWhereExists(function ($sub) use ($orgId): void {
                    $sub->select(DB::raw(1))
                        ->from('risk_process_mappings as rpm')
                        ->join('risks as r', 'r.id', '=', 'rpm.risk_id')
                        ->whereColumn('rpm.business_process_id', 'bp.id')
                        ->where('rpm.organization_id', $orgId)
                        ->where('r.organization_id', $orgId)
                        ->whereNull('r.deleted_at');
                });
            })
            ->selectRaw('bp.process_group_id, COUNT(*) as cnt')
            ->groupBy('bp.process_group_id')
            ->get()
            ->keyBy(static fn ($row) => $row->process_group_id === null ? 'ungrouped' : (string) $row->process_group_id);

        $groups = ProcessGroup::query()
            ->with('businessUnit:id,name')
            ->where('organization_id', $orgId)
            ->active()
            ->when($filterGroupId !== null, fn ($q) => $q->where('id', $filterGroupId))
            ->ordered()
            ->get(['id', 'code', 'name', 'business_unit_id', 'sort_order']);

        $byGroup = $groups->map(static function (ProcessGroup $group) use ($topByGroup, $subByGroup, $risksByGroup, $mappedByGroup): array {
            $key = (string) $group->id;
            $procCount = (int) ($topByGroup->get($key)->cnt ?? 0);
            $mappedCount = (int) ($mappedByGroup->get($key)->cnt ?? 0);

            return [
                'group_id' => $group->id,
                'group_code' => $group->code,
                'group_name' => $group->name,
                'business_unit_name' => $group->businessUnit?->name,
                'processes_count' => $procCount,
                'sub_processes_count' => (int) ($subByGroup->get($key)->cnt ?? 0),
                'linked_risks_count' => (int) ($risksByGroup->get($key)->cnt ?? 0),
                'unmapped_count' => max(0, $procCount - $mappedCount),
            ];
        })->values()->all();

        $ungroupedTop = (int) ($topByGroup->get('ungrouped')->cnt ?? 0);
        if ($ungroupedTop > 0 && $filterGroupId === null) {
            $ungroupedMapped = (int) ($mappedByGroup->get('ungrouped')->cnt ?? 0);
            $byGroup[] = [
                'group_id' => null,
                'group_code' => null,
                'group_name' => 'Ungrouped',
                'business_unit_name' => null,
                'processes_count' => $ungroupedTop,
                'sub_processes_count' => (int) ($subByGroup->get('ungrouped')->cnt ?? 0),
                'linked_risks_count' => (int) ($risksByGroup->get('ungrouped')->cnt ?? 0),
                'unmapped_count' => max(0, $ungroupedTop - $ungroupedMapped),
            ];
        }

        // Breakdown by ERM criticality (never bcms_processes.criticality_tier).
        $criticalityCounts = (clone $topBase)
            ->whereNotNull('criticality')
            ->selectRaw('criticality, COUNT(*) as cnt')
            ->groupBy('criticality')
            ->pluck('cnt', 'criticality');

        $byCriticality = array_map(static fn (string $level) => [
            'criticality' => $level,
            'count' => (int) ($criticalityCounts[$level] ?? 0),
        ], BusinessProcess::CRITICALITIES);

        // Attention table: Critical / High active top-level processes with zero linked risks.
        $unmappedCriticalQuery = BusinessProcess::query()
            ->with([
                'processGroup:id,name',
                'businessUnit:id,name',
                'owner:id,name',
            ])
            ->where('organization_id', $orgId)
            ->whereNull('parent_id')
            ->whereIn('criticality', ['critical', 'high'])
            ->doesntHave('risks')
            ->doesntHave('mappedRisks');
        $applyProcessFilters($unmappedCriticalQuery);

        $unmappedCritical = $unmappedCriticalQuery
            ->orderByRaw("CASE criticality WHEN 'critical' THEN 1 WHEN 'high' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'code', 'name', 'process_group_id', 'business_unit_id', 'owner_id', 'criticality'])
            ->map(static fn (BusinessProcess $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'group_name' => $p->processGroup->name ?? 'Ungrouped',
                'department_name' => $p->businessUnit->name ?? 'Enterprise / Cross-Departmental',
                'owner_name' => $p->owner->name ?? '—',
                'criticality' => $p->criticality,
                'url' => route('risk.processes.show', $p),
            ])
            ->values()
            ->all();

        $filterOptions = [
            'businessUnits' => BusinessUnit::query()
                ->where('organization_id', $orgId)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (BusinessUnit $bu) => ['id' => $bu->id, 'name' => $bu->name])
                ->values()
                ->all(),
            'processGroups' => ProcessGroup::query()
                ->where('organization_id', $orgId)
                ->active()
                ->ordered()
                ->get(['id', 'name'])
                ->map(static fn (ProcessGroup $g) => ['id' => $g->id, 'name' => $g->name])
                ->values()
                ->all(),
            'owners' => User::query()
                ->where('organization_id', $orgId)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->map(static fn (User $u) => ['id' => $u->id, 'name' => $u->name])
                ->values()
                ->all(),
            'criticalities' => BusinessProcess::CRITICALITIES,
            'statuses' => BusinessProcess::STATUSES,
        ];

        $coverageAnalytics = $this->coverageAnalytics->coverageMatrix($orgId, [
            'business_unit_id' => $filterBuId,
            'process_group_id' => $filterGroupId,
            'owner_id' => $filterOwnerId,
            'criticality' => $filterCriticality,
            'status' => $filterStatus,
        ]);

        return [
            'kpis' => [
                'total_processes' => $totalProcesses,
                'total_sub_processes' => $totalSubProcesses,
                'total_groups' => $totalGroups,
                'critical_processes' => $criticalProcesses,
                'processes_with_risks' => $processesWithRisks,
                'unmapped_processes_count' => $unmappedProcessesCount,
                'risk_coverage_pct' => $riskCoveragePct,
            ],
            'byGroup' => $byGroup,
            'byCriticality' => $byCriticality,
            'unmappedCritical' => $unmappedCritical,
            'coverageAnalytics' => $coverageAnalytics,
            'filters' => [
                'business_unit_id' => $filterBuId,
                'process_group_id' => $filterGroupId,
                'owner_id' => $filterOwnerId,
                'criticality' => $filterCriticality,
                'status' => $filterStatus,
            ],
            'filterOptions' => $filterOptions,
            'can' => [
                'create' => $user->can('create', BusinessProcess::class),
                'manageGroups' => $user->can('create', ProcessGroup::class),
            ],
        ];
    }

    /**
     * Props for Processes/Index (Process Catalogue).
     *
     * @return array<string, mixed>
     */
    public function catalogue(Request $request, User $user): array
    {
        $orgId = (int) TenantContext::organizationId();

        $processesCount = BusinessProcess::query()
            ->where('organization_id', $orgId)
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->count();

        $subProcessesCount = BusinessProcess::query()
            ->where('organization_id', $orgId)
            ->whereNotNull('parent_id')
            ->where('is_active', true)
            ->count();

        $unmappedCount = BusinessProcess::query()
            ->where('organization_id', $orgId)
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->doesntHave('risks')
            ->count();

        return [
            'counts' => [
                'processes' => $processesCount,
                'sub_processes' => $subProcessesCount,
                'unmapped' => $unmappedCount,
            ],
            'grid' => fn () => $this->grids->present(GridRegistry::resolve('processes'), $request, $user),
            'can' => [
                'create' => $user->can('create', BusinessProcess::class),
                'update' => $user->can('process.update'),
                'manageGroups' => $user->can('create', ProcessGroup::class),
            ],
        ];
    }

    /**
     * Props for Processes/Show (zero N+1).
     *
     * @return array<string, mixed>
     */
    public function show(BusinessProcess $process, User $user): array
    {
        $orgId = (int) $process->organization_id;

        $process->load([
            'processGroup:id,code,name,apqc_code',
            'businessUnit:id,code,name',
            'owner:id,name,email',
            'riskOwner:id,name,email',
            'parent:id,code,name',
            'supportingBusinessUnits:id,code,name',
            'upstreamProcesses:id,code,name',
            'downstreamProcesses:id,code,name',
            'activities' => fn ($q) => $q->with('owner:id,name')->orderBy('sequence')->orderBy('code'),
            'subProcesses' => fn ($q) => $q
                ->with('owner:id,name')
                ->withCount('risks')
                ->orderBy('name'),
            'entities' => fn ($q) => $q
                ->with('entityType:id,code,name')
                ->orderBy('name'),
            'auditTrail' => fn ($q) => $q
                ->with('changedByUser:id,name')
                ->orderByDesc('changed_at')
                ->limit(50),
            'versions' => fn ($q) => $q
                ->with('author:id,name')
                ->orderByDesc('version_number')
                ->limit(50),
        ]);

        // Phase A: use shared ProcessRiskAggregationService so Process Detail and Process Dashboard
        // always agree on unique Risk, Control, KRI, Issue, and Event IDs.
        $agg = $this->aggregation->forProcess($orgId, (int) $process->id);
        $allProcessRiskIds = $agg['risk_ids'];
        $riskTotal = count($allProcessRiskIds);

        $canViewRisks = $user->can('risk.view');
        $visibleRisks = ($canViewRisks && $allProcessRiskIds !== [])
            ? Risk::query()
                ->where('organization_id', $orgId)
                ->whereIn('id', $allProcessRiskIds)
                ->visibleTo($user)
                ->with([
                    'entity:id,entity_code,name',
                    'riskOwner:id,name',
                    'category:id,name',
                    'libraryItem:id,code,status',
                ])
                ->orderBy('risk_code')
                ->limit(self::LINKED_ROW_LIMIT)
                ->get()
            : collect();

        $allControlIds = $agg['control_ids'];
        $canViewControls = $user->can('control.view');
        $controlTotal = count($allControlIds);
        $visibleControls = ($canViewControls && $allControlIds !== [])
            ? Control::query()
                ->where('organization_id', $orgId)
                ->whereIn('id', $allControlIds)
                ->visibleTo($user)
                ->with('owner:id,name')
                ->orderBy('control_code')
                ->limit(self::LINKED_ROW_LIMIT)
                ->get()
            : collect();

        $allKriIds = $agg['kri_ids'];
        $canViewKris = $user->can('kri.view');
        $kriTotal = count($allKriIds);
        $visibleKris = ($canViewKris && $allKriIds !== [])
            ? KeyRiskIndicator::query()
                ->where('organization_id', $orgId)
                ->whereIn('id', $allKriIds)
                ->visibleTo($user)
                ->with('owner:id,name')
                ->orderBy('kri_code')
                ->limit(self::LINKED_ROW_LIMIT)
                ->get()
            : collect();

        // Linked RCSA Universe Risks.
        $canViewRcsa = $user->can('rcsa.view') || $user->can('rcsa_universe.view');
        $rcsaBaseQuery = RcsaRegisterRisk::query()
            ->where('organization_id', $orgId)
            ->where(function ($q) use ($process): void {
                $q->where('process_id', $process->id)
                    ->orWhere('sub_process_id', $process->id);
            });
        $rcsaTotal = (clone $rcsaBaseQuery)->count();
        $visibleRcsaRisks = $canViewRcsa
            ? (clone $rcsaBaseQuery)
                ->orderBy('risk_no')
                ->limit(self::LINKED_ROW_LIMIT)
                ->get(['id', 'risk_no', 'potential_risk', 'risk_category', 'status', 'updated_at'])
            : collect();

        $allIssueIds = $agg['issue_ids'];
        $canViewIssues = $user->can('issue.view');
        $issueTotal = count($allIssueIds);
        $visibleIssues = ($canViewIssues && $allIssueIds !== [])
            ? Issue::query()
                ->where('organization_id', $orgId)
                ->whereIn('id', $allIssueIds)
                ->visibleTo($user)
                ->with('owner:id,name')
                ->orderByDesc('created_at')
                ->limit(self::LINKED_ROW_LIMIT)
                ->get()
            : collect();

        $entityTotal = $process->entities->count();
        $rootPath = EntityPolicy::subtreePathFor($user);
        $visibleEntities = $user->can('entity.view')
            ? $process->entities->filter(static fn (Entity $entity) => EntityPolicy::withinResolvedReach($user, $rootPath, $entity))->values()
            : collect();

        $owners = User::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $u) => ['id' => $u->id, 'name' => $u->name])
            ->values()
            ->all();

        return [
            'process' => [
                'id' => $process->id,
                'code' => $process->code,
                'apqc_code' => $process->apqc_code,
                'name' => $process->name,
                'description' => $process->description,
                'objectives' => $process->objectives,
                'regulatory_relevance' => $process->regulatory_relevance,
                'key_systems' => array_values((array) ($process->key_systems ?? [])),
                'third_party_dependencies' => array_values((array) ($process->third_party_dependencies ?? [])),
                'current_version' => (int) ($process->current_version ?? 1),
                'is_sub_process' => $process->parent_id !== null,
                'parent' => $process->parent ? [
                    'id' => $process->parent->id,
                    'code' => $process->parent->code,
                    'name' => $process->parent->name,
                    'url' => route('risk.processes.show', $process->parent),
                ] : null,
                'process_group' => $process->processGroup ? [
                    'id' => $process->processGroup->id,
                    'code' => $process->processGroup->code,
                    'name' => $process->processGroup->name,
                    'apqc_code' => $process->processGroup->apqc_code,
                ] : null,
                'business_unit' => $process->businessUnit ? [
                    'id' => $process->businessUnit->id,
                    'code' => $process->businessUnit->code,
                    'name' => $process->businessUnit->name,
                ] : null,
                'supporting_business_units' => $process->supportingBusinessUnits->map(static fn (BusinessUnit $bu) => [
                    'id' => $bu->id,
                    'code' => $bu->code,
                    'name' => $bu->name,
                ])->values()->all(),
                'upstream_processes' => $process->upstreamProcesses->map(static fn (BusinessProcess $p) => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                    'url' => route('risk.processes.show', $p),
                ])->values()->all(),
                'downstream_processes' => $process->downstreamProcesses->map(static fn (BusinessProcess $p) => [
                    'id' => $p->id,
                    'code' => $p->code,
                    'name' => $p->name,
                    'url' => route('risk.processes.show', $p),
                ])->values()->all(),
                'owner' => $process->owner ? [
                    'id' => $process->owner->id,
                    'name' => $process->owner->name,
                    'email' => $process->owner->email,
                ] : null,
                'risk_owner' => $process->riskOwner ? [
                    'id' => $process->riskOwner->id,
                    'name' => $process->riskOwner->name,
                    'email' => $process->riskOwner->email,
                ] : null,
                'criticality' => $process->criticality,
                'frequency' => $process->frequency,
                'status' => $process->status ?? ($process->is_active ? 'active' : 'inactive'),
                'effective_date' => optional($process->effective_date)->toDateString(),
                'last_review_date' => optional($process->last_review_date)->toDateString(),
                'next_review_date' => optional($process->next_review_date)->toDateString(),
                'is_active' => (bool) $process->is_active,
                'updated_at' => optional($process->updated_at)->toIso8601String(),
            ],
            'activities' => $process->activities->map(static fn (ProcessActivity $a) => [
                'id' => $a->id,
                'code' => $a->code,
                'name' => $a->name,
                'description' => $a->description,
                'owner_id' => $a->owner_id,
                'owner_name' => $a->owner?->name,
                'sequence' => $a->sequence,
                'inputs' => $a->inputs,
                'outputs' => $a->outputs,
                'systems_used' => $a->systems_used,
                'status' => $a->status,
            ])->values()->all(),
            'subProcesses' => $process->subProcesses->map(static fn (BusinessProcess $sub) => [
                'id' => $sub->id,
                'code' => $sub->code,
                'apqc_code' => $sub->apqc_code,
                'name' => $sub->name,
                'owner_name' => $sub->owner?->name,
                'criticality' => $sub->criticality,
                'linked_risks_count' => (int) ($sub->risks_count ?? 0),
                'is_active' => (bool) $sub->is_active,
                'url' => route('risk.processes.show', $sub),
            ])->values()->all(),
            'entities' => $visibleEntities->map(static fn (Entity $entity) => [
                'id' => $entity->id,
                'entity_code' => $entity->entity_code,
                'name' => $entity->name,
                'entity_type' => $entity->entityType?->name,
                'is_primary' => (bool) ($entity->pivot->is_primary ?? false),
                'url' => route('risk.scoping.show', $entity),
            ])->values()->all(),
            'risks' => $visibleRisks->map(static fn (Risk $risk) => [
                'id' => $risk->id,
                'risk_code' => $risk->risk_code,
                'title' => $risk->title,
                'category_name' => $risk->category?->name,
                'entity_name' => $risk->entity?->name,
                'owner_name' => $risk->riskOwner?->name,
                'residual_rating' => $risk->residual_rating,
                'status' => $risk->status,
                'library_code' => $risk->libraryItem?->code,
                'url' => route('risk.register.show', $risk),
            ])->values()->all(),
            'controls' => $visibleControls->map(static fn (Control $c) => [
                'id' => $c->id,
                'control_code' => $c->control_code,
                'name' => $c->name,
                'control_type' => $c->control_type,
                'control_nature' => $c->control_nature,
                'effectiveness_rating' => $c->effectiveness_rating,
                'owner_name' => $c->owner?->name,
                'status' => $c->status,
                'url' => route('risk.controls.show', $c),
            ])->values()->all(),
            'kris' => $visibleKris->map(static fn (KeyRiskIndicator $k) => [
                'id' => $k->id,
                'kri_code' => $k->kri_code,
                'name' => $k->name ?? $k->kri_name,
                'current_value' => $k->current_value,
                'current_status' => $k->current_status,
                'measurement_frequency' => $k->measurement_frequency,
                'owner_name' => $k->owner?->name,
                'url' => route('risk.kri.show', $k),
            ])->values()->all(),
            'rcsaRisks' => $visibleRcsaRisks->map(static fn (RcsaRegisterRisk $r) => [
                'id' => $r->id,
                'risk_id' => $r->risk_id,
                'risk_no' => $r->risk_no,
                'potential_risk' => $r->potential_risk,
                'risk_category' => $r->risk_category,
                'status' => $r->status,
                'updated_at' => optional($r->updated_at)->toIso8601String(),
            ])->values()->all(),
            'rcsaAssessments' => $canViewRcsa
                ? RcsaAssessment::query()
                    ->where('organization_id', $orgId)
                    ->where('business_process_id', $process->id)
                    ->with(['cycle:id,name,status,due_date', 'assignee:id,name'])
                    ->withCount('lines')
                    ->latest('id')
                    ->limit(20)
                    ->get()
                    ->map(static fn (RcsaAssessment $a) => [
                        'id' => $a->id,
                        'cycle_name' => $a->getRelationValue('cycle')?->name,
                        'status' => $a->status,
                        'completion_pct' => $a->completion_pct,
                        'lines_count' => $a->lines_count,
                        'assignee_name' => $a->getRelationValue('assignee')?->name,
                        'submitted_at' => optional($a->submitted_at)->toDateString(),
                        'url' => route('rcsa.assessments.show', $a),
                    ])
                    ->values()
                    ->all()
                : [],
            'issues' => $visibleIssues->map(static fn (Issue $i): array => [
                'id' => $i->id,
                'issue_reference' => $i->issue_reference,
                'title' => $i->title,
                'priority' => $i->priority,
                'status' => $i->issue_status,
                'owner_name' => $i->owner?->name,
                'due_date' => optional($i->target_resolution_date ?? $i->remediation_due_date)->toDateString(),
                'url' => route('risk.issues.show', $i),
            ])->values()->all(),
            'riskEvents' => ($eventsFeed = $this->eventUnification->eventsForProcess($process))['events'],
            'riskEventsSummary' => $eventsFeed['summary'],
            'linkedCounts' => [
                'risks' => $riskTotal,
                'risks_hidden' => max(0, $riskTotal - $visibleRisks->count()),
                'can_view_risks' => $canViewRisks,
                'entities' => $entityTotal,
                'entities_hidden' => max(0, $entityTotal - $visibleEntities->count()),
                'activities' => $process->activities->count(),
                'controls' => $controlTotal,
                'can_view_controls' => $canViewControls,
                'kris' => $kriTotal,
                'can_view_kris' => $canViewKris,
                'rcsa_risks' => $rcsaTotal,
                'can_view_rcsa' => $canViewRcsa,
                'issues' => $issueTotal,
                'can_view_issues' => $canViewIssues,
                'events' => $eventsFeed['summary']['total'],
            ],
            'owners' => $owners,
            'versions' => $process->versions->map(static fn (BusinessProcessVersion $v): array => [
                'id' => $v->id,
                'version_number' => $v->version_number,
                'change_summary' => $v->change_summary,
                'changed_fields' => $v->changed_fields ?? [],
                'author_name' => $v->author->name ?? 'System',
                'effective_from' => optional($v->effective_from)->toIso8601String(),
                'snapshot' => $v->snapshot ?? [],
            ])->values()->all(),
            'auditTrail' => $process->auditTrail->map(static fn (RiskAuditTrail $trail) => [
                'id' => $trail->id,
                'action_type' => $trail->action_type,
                'actor_name' => $trail->changedByUser->name ?? 'System',
                'created_at' => optional($trail->changed_at)->toIso8601String(),
                'summary' => $trail->change_reason ?? $trail->field_changed ?? '',
            ])->values()->all(),
            'can' => [
                'update' => $user->can('update', $process),
                'createSubProcess' => $process->parent_id === null && $user->can('create', BusinessProcess::class),
                'startRcsa' => (bool) config('features.rcsa_v2', false)
                    && ($user->can('rcsa_assessment.complete') || $user->can('rcsa_cycle.open')),
            ],
        ];
    }

    /**
     * Props for Processes/Create and Processes/Edit.
     *
     * @param  array{default_level?: string, default_parent_id?: ?int, default_entity_id?: ?int}  $context
     * @return array<string, mixed>
     */
    public function formOptions(Organization $org, ?BusinessProcess $process = null, array $context = []): array
    {
        $orgId = (int) $org->id;

        $processGroups = ProcessGroup::query()
            ->where('organization_id', $orgId)
            ->active()
            ->ordered()
            ->get(['id', 'code', 'name', 'business_unit_id'])
            ->map(static fn (ProcessGroup $g) => [
                'id' => $g->id,
                'code' => $g->code,
                'name' => $g->name,
                'business_unit_id' => $g->business_unit_id,
            ])
            ->values()
            ->all();

        $businessUnits = BusinessUnit::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(static fn (BusinessUnit $bu) => [
                'id' => $bu->id,
                'code' => $bu->code,
                'name' => $bu->name,
            ])
            ->values()
            ->all();

        $parentQuery = BusinessProcess::query()
            ->where('organization_id', $orgId)
            ->whereNull('parent_id')
            ->where('is_active', true)
            ->orderBy('name');

        if ($process !== null) {
            $parentQuery->where('id', '!=', $process->id);
        }

        $parentProcesses = $parentQuery
            ->get(['id', 'code', 'name', 'business_unit_id', 'process_group_id'])
            ->map(static fn (BusinessProcess $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
                'business_unit_id' => $p->business_unit_id,
                'process_group_id' => $p->process_group_id,
            ])
            ->values()
            ->all();

        $owners = User::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
            ])
            ->values()
            ->all();

        $subProcessesCount = $process !== null ? $process->subProcesses()->count() : 0;

        $allProcesses = BusinessProcess::query()
            ->where('organization_id', $orgId)
            ->where('is_active', true)
            ->when($process !== null, fn ($q) => $q->where('id', '!=', $process->id))
            ->orderBy('code')
            ->get(['id', 'code', 'name'])
            ->map(static fn (BusinessProcess $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'name' => $p->name,
            ])
            ->values()
            ->all();

        return [
            'mode' => $process === null ? 'create' : 'edit',
            'process' => $process === null ? null : [
                'id' => $process->id,
                'level' => $process->parent_id !== null ? 'sub_process' : 'process',
                'parent_id' => $process->parent_id,
                'process_group_id' => $process->process_group_id,
                'business_unit_id' => $process->business_unit_id,
                'code' => $process->code,
                'apqc_code' => $process->apqc_code,
                'name' => $process->name,
                'description' => $process->description,
                'objectives' => $process->objectives,
                'regulatory_relevance' => $process->regulatory_relevance,
                'owner_id' => $process->owner_id,
                'risk_owner_id' => $process->risk_owner_id,
                'criticality' => $process->criticality,
                'frequency' => $process->frequency,
                'status' => $process->status ?? ($process->is_active ? 'active' : 'inactive'),
                'effective_date' => optional($process->effective_date)->toDateString(),
                'last_review_date' => optional($process->last_review_date)->toDateString(),
                'next_review_date' => optional($process->next_review_date)->toDateString(),
                'is_active' => (bool) $process->is_active,
                'sub_processes_count' => $subProcessesCount,
                'supporting_business_unit_ids' => $process->supportingBusinessUnits()->pluck('business_units.id')->all(),
                'upstream_process_ids' => $process->upstreamProcesses()->pluck('business_processes.id')->all(),
                'downstream_process_ids' => $process->downstreamProcesses()->pluck('business_processes.id')->all(),
            ],
            'context' => [
                'default_level' => $context['default_level'] ?? ($process?->parent_id !== null ? 'sub_process' : 'process'),
                'default_parent_id' => $context['default_parent_id'] ?? $process?->parent_id,
                'default_entity_id' => $context['default_entity_id'] ?? null,
            ],
            'options' => [
                'processGroups' => $processGroups,
                'businessUnits' => $businessUnits,
                'parentProcesses' => $parentProcesses,
                'allProcesses' => $allProcesses,
                'owners' => $owners,
                'criticalities' => [
                    ['value' => 'critical', 'label' => 'Critical'],
                    ['value' => 'high', 'label' => 'High'],
                    ['value' => 'medium', 'label' => 'Medium'],
                    ['value' => 'low', 'label' => 'Low'],
                ],
                'frequencies' => array_map(
                    static fn (string $f) => ['value' => $f, 'label' => ucwords(str_replace('_', ' ', $f))],
                    BusinessProcess::FREQUENCIES
                ),
                'statuses' => array_map(
                    static fn (string $s) => ['value' => $s, 'label' => ucwords(str_replace('_', ' ', $s))],
                    BusinessProcess::STATUSES
                ),
            ],
        ];
    }

    /**
     * Props for ProcessGroups/Index.
     *
     * @return array<string, mixed>
     */
    public function groupsIndex(Request $request, User $user): array
    {
        $orgId = (int) TenantContext::organizationId();

        $statusCounts = ProcessGroup::query()
            ->where('organization_id', $orgId)
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $active = (int) ($statusCounts[ProcessGroup::STATUS_ACTIVE] ?? 0);
        $inactive = (int) ($statusCounts[ProcessGroup::STATUS_INACTIVE] ?? 0);

        $businessUnits = BusinessUnit::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'code', 'name'])
            ->map(static fn (BusinessUnit $bu) => [
                'id' => $bu->id,
                'code' => $bu->code,
                'name' => $bu->name,
            ])
            ->values()
            ->all();

        $owners = User::query()
            ->where('organization_id', $orgId)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
            ])
            ->values()
            ->all();

        // Compact editable rows for the inline Create/Edit slide-over (zero extra HTTP requests).
        $groups = ProcessGroup::query()
            ->with(['businessUnit:id,name', 'owner:id,name'])
            ->withCount(['topLevelProcesses as processes_count'])
            ->where('organization_id', $orgId)
            ->ordered()
            ->get([
                'id',
                'code',
                'apqc_code',
                'name',
                'description',
                'business_unit_id',
                'owner_id',
                'sort_order',
                'status',
            ])
            ->map(static fn (ProcessGroup $g) => [
                'id' => $g->id,
                'code' => $g->code,
                'apqc_code' => $g->apqc_code,
                'name' => $g->name,
                'description' => $g->description,
                'business_unit_id' => $g->business_unit_id,
                'business_unit_name' => $g->businessUnit?->name,
                'owner_id' => $g->owner_id,
                'owner_name' => $g->owner?->name,
                'processes_count' => (int) ($g->processes_count ?? 0),
                'sort_order' => (int) $g->sort_order,
                'status' => $g->status,
            ])
            ->values()
            ->all();

        return [
            'counts' => [
                'active' => $active,
                'inactive' => $inactive,
                'total' => $active + $inactive,
            ],
            'grid' => fn () => $this->grids->present(GridRegistry::resolve('process_groups'), $request, $user),
            'groups' => $groups,
            'options' => [
                'businessUnits' => $businessUnits,
                'owners' => $owners,
            ],
            'can' => [
                'manage' => $user->can('create', ProcessGroup::class),
            ],
        ];
    }

    /**
     * Build examiner-ready Process Catalogue export headers & rows respecting active filters.
     *
     * @return array{headers: list<string>, rows: list<list<mixed>>}
     */
    public function exportRows(Request $request): array
    {
        $orgId = (int) TenantContext::organizationId();
        $filters = (array) $request->query('filters', []);

        $query = BusinessProcess::query()
            ->with([
                'processGroup:id,code,name',
                'businessUnit:id,name',
                'owner:id,name',
                'parent:id,code',
            ])
            ->withCount(['subProcesses', 'risks'])
            ->where('organization_id', $orgId)
            ->orderBy('code');

        $level = $filters['level'] ?? $request->query('level');
        if ($level === 'process') {
            $query->whereNull('parent_id');
        } elseif ($level === 'sub_process') {
            $query->whereNotNull('parent_id');
        }

        $groupId = $filters['process_group_id'] ?? $request->query('process_group_id');
        if ($groupId === 'ungrouped') {
            $query->whereNull('process_group_id');
        } elseif ($groupId !== null && $groupId !== '') {
            $query->where('process_group_id', (int) $groupId);
        }

        $buId = $filters['business_unit_id'] ?? $request->query('business_unit_id');
        if ($buId === 'enterprise') {
            $query->whereNull('business_unit_id');
        } elseif ($buId !== null && $buId !== '') {
            $query->where('business_unit_id', (int) $buId);
        }

        $ownerId = $filters['owner_id'] ?? $request->query('owner_id');
        if ($ownerId !== null && $ownerId !== '') {
            $query->where('owner_id', (int) $ownerId);
        }

        $criticality = $filters['criticality'] ?? $request->query('criticality');
        if (is_string($criticality) && in_array($criticality, BusinessProcess::CRITICALITIES, true)) {
            $query->where('criticality', $criticality);
        }

        $hasRisks = $filters['has_risks'] ?? $request->query('has_risks');
        if ($hasRisks === 'none') {
            $query->doesntHave('risks');
        } elseif ($hasRisks === 'has') {
            $query->has('risks');
        }

        $isActive = $filters['is_active'] ?? $request->query('is_active');
        if ($isActive === '1' || $isActive === 1 || $isActive === true) {
            $query->where('is_active', true);
        } elseif ($isActive === '0' || $isActive === 0 || $isActive === false) {
            $query->where('is_active', false);
        }

        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped): void {
                $q->where('code', 'LIKE', '%'.$escaped.'%')
                    ->orWhere('apqc_code', 'LIKE', '%'.$escaped.'%')
                    ->orWhere('name', 'LIKE', '%'.$escaped.'%');
            });
        }

        $headers = [
            'Group Code',
            'Group Name',
            'Process Code',
            'APQC Code',
            'Process Name',
            'Parent Code',
            'Department',
            'Owner',
            'Criticality',
            'Sub-Processes Count',
            'Linked Risks Count',
            'Status',
        ];

        $rows = $query->get()->map(static fn (BusinessProcess $p) => [
            $p->processGroup->code ?? '',
            $p->processGroup->name ?? 'Ungrouped',
            $p->code,
            $p->apqc_code ?? '',
            $p->name,
            $p->parent->code ?? '',
            $p->businessUnit->name ?? 'Enterprise / Cross-Departmental',
            $p->owner->name ?? '',
            $p->criticality ? ucfirst($p->criticality) : '',
            $p->parent_id !== null ? '' : (int) ($p->sub_processes_count ?? 0),
            (int) ($p->risks_count ?? 0),
            $p->is_active ? 'Active' : 'Inactive',
        ])->values()->all();

        return [
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * Active org business processes not yet attached to the given entity,
     * for the lazy-loaded Attach Existing Process slide-over (entity-processes-tab.md §2).
     *
     * @return array<string, mixed>
     */
    public function attachableForEntity(Entity $entity, Request $request): array
    {
        $orgId = (int) $entity->organization_id;
        $search = trim((string) $request->query('search', ''));
        $groupId = $request->filled('process_group_id') ? (int) $request->query('process_group_id') : null;

        $attachedIds = DB::table('entity_business_process')
            ->where('organization_id', $orgId)
            ->where('entity_id', $entity->id)
            ->pluck('business_process_id')
            ->all();

        $query = BusinessProcess::query()
            ->with(['processGroup:id,code,name', 'parent:id,code,name'])
            ->where('organization_id', $orgId)
            ->where('is_active', true)
            ->when($attachedIds !== [], fn ($q) => $q->whereNotIn('id', $attachedIds))
            ->orderBy('name');

        if ($groupId !== null) {
            $query->where('process_group_id', $groupId);
        }

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $query->where(function ($q) use ($escaped): void {
                $q->where('code', 'LIKE', '%'.$escaped.'%')
                    ->orWhere('apqc_code', 'LIKE', '%'.$escaped.'%')
                    ->orWhere('name', 'LIKE', '%'.$escaped.'%');
            });
        }

        $items = $query->limit(50)->get([
            'id',
            'code',
            'apqc_code',
            'name',
            'parent_id',
            'process_group_id',
            'criticality',
        ]);

        return [
            'processes' => $items->map(static fn (BusinessProcess $p) => [
                'id' => $p->id,
                'code' => $p->code,
                'apqc_code' => $p->apqc_code,
                'name' => $p->name,
                'is_sub_process' => $p->parent_id !== null,
                'parent_name' => $p->parent?->name,
                'process_group_name' => $p->processGroup?->name,
                'criticality' => $p->criticality,
            ])->values()->all(),
        ];
    }
}
