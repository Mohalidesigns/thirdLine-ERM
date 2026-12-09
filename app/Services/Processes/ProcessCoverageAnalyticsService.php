<?php

namespace App\Services\Processes;

use App\Models\BusinessProcess;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5: Process Risk Coverage & Concentration Analytics (Spec §17.6).
 *
 * Computes per-process coverage scores, blind-spot flags (unassessed,
 * uncontrolled high/critical risks, unmonitored critical processes), and
 * Process Group / Business Unit enterprise rollups using MariaDB 10.4 ∩ MySQL 8.0.46
 * compatible SQL (no CTEs, no window functions, no N+1 queries).
 */
class ProcessCoverageAnalyticsService
{
    public function __construct(
        private readonly ProcessRiskAggregationService $aggregation,
    ) {}

    /**
     * @param  array{business_unit_id?: ?int, process_group_id?: ?int, owner_id?: ?int, criticality?: ?string, status?: ?string}  $filters
     * @return array{
     *     summary: array<string, mixed>,
     *     matrix: list<array<string, mixed>>,
     *     by_business_unit: list<array<string, mixed>>
     * }
     */
    public function coverageMatrix(int $orgId, array $filters = []): array
    {
        $processQuery = BusinessProcess::query()
            ->with(['processGroup:id,name', 'businessUnit:id,name', 'owner:id,name'])
            ->where('organization_id', $orgId)
            ->whereNull('parent_id');

        if (! empty($filters['status'])) {
            $processQuery->where('status', $filters['status']);
        } else {
            $processQuery->where('is_active', true);
        }

        if (! empty($filters['business_unit_id'])) {
            $processQuery->where('business_unit_id', (int) $filters['business_unit_id']);
        }
        if (! empty($filters['process_group_id'])) {
            $processQuery->where('process_group_id', (int) $filters['process_group_id']);
        }
        if (! empty($filters['owner_id'])) {
            $processQuery->where('owner_id', (int) $filters['owner_id']);
        }
        if (! empty($filters['criticality'])) {
            $processQuery->where('criticality', $filters['criticality']);
        }

        $processes = $processQuery
            ->orderByRaw("CASE criticality WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 WHEN 'low' THEN 4 ELSE 5 END")
            ->orderBy('name')
            ->get([
                'id', 'code', 'name', 'process_group_id', 'business_unit_id',
                'owner_id', 'criticality', 'status', 'is_active',
                'last_review_date', 'next_review_date',
            ]);

        if ($processes->isEmpty()) {
            return [
                'summary' => [
                    'total_processes' => 0,
                    'unassessed_processes_count' => 0,
                    'uncontrolled_high_risk_processes_count' => 0,
                    'unmonitored_critical_processes_count' => 0,
                    'overdue_assessments_count' => 0,
                    'avg_coverage_score' => null,
                    'total_events_count' => 0,
                    'total_net_loss_minor' => 0,
                ],
                'matrix' => [],
                'by_business_unit' => [],
            ];
        }

        $processIds = $processes->pluck('id')->all();

        // Shared Phase A aggregation engine: includes both direct process links and
        // risk-inherited links, deduplicated by unique record ID per process.
        $aggregated = $this->aggregation->forProcesses($orgId, $processIds);

        // Latest RCSA assessment per process (plain grouped max id, MariaDB 10.4 safe).
        $latestRcsaIds = DB::table('rcsa_assessments')
            ->where('organization_id', $orgId)
            ->whereIn('business_process_id', $processIds)
            ->selectRaw('business_process_id as pid, MAX(id) as max_id')
            ->groupBy('business_process_id')
            ->pluck('max_id', 'pid');

        $latestRcsaByProcess = [];
        if ($latestRcsaIds->isNotEmpty()) {
            $rcsaRows = DB::table('rcsa_assessments')
                ->whereIn('id', $latestRcsaIds->values()->all())
                ->get(['id', 'business_process_id', 'status', 'submitted_at', 'updated_at']);
            foreach ($rcsaRows as $row) {
                $latestRcsaByProcess[(int) $row->business_process_id] = $row;
            }
        }

        // Next scheduled RCSA assessment due date per process (from open/in-progress assessments).
        $nextRcsaDueByProcess = DB::table('rcsa_assessments as a')
            ->join('rcsa_cycles as c', 'c.id', '=', 'a.cycle_id')
            ->where('a.organization_id', $orgId)
            ->whereIn('a.business_process_id', $processIds)
            ->whereNotIn('a.status', ['approved', 'closed'])
            ->whereNotNull('c.due_date')
            ->selectRaw('a.business_process_id as pid, MIN(c.due_date) as next_due')
            ->groupBy('a.business_process_id')
            ->pluck('next_due', 'pid');

        // Assemble matrix and deduplicated Business Unit rollups.
        $matrix = [];
        $buRollup = [];
        $unassessedCount = 0;
        $uncontrolledHighCount = 0;
        $unmonitoredCriticalCount = 0;
        $overdueAssessmentsCount = 0;
        $totalScore = 0;
        $totalEventsCount = 0;
        $totalNetLossMinor = 0;
        $today = now()->toDateString();

        foreach ($processes as $process) {
            $pid = (int) $process->id;
            $agg = $aggregated[$pid] ?? null;
            $counts = $agg['counts'] ?? [];

            $risksCount = (int) ($counts['risks'] ?? 0);
            $highCriticalCount = (int) ($counts['high_critical_risks'] ?? 0);
            $uncontrolledHighRisks = (int) ($counts['uncontrolled_high_risks'] ?? 0);
            $maxResidualLabel = $agg['max_residual_rating'] ?? null;
            $avgResidualScore = $agg['avg_residual_score'] ?? null;

            $controlsCount = (int) ($counts['controls'] ?? 0);
            $directControlsCount = (int) ($counts['direct_controls'] ?? 0);
            $inheritedControlsCount = (int) ($counts['inherited_controls'] ?? 0);
            $krisCount = (int) ($counts['kris'] ?? 0);
            $directKrisCount = (int) ($counts['direct_kris'] ?? 0);
            $inheritedKrisCount = (int) ($counts['inherited_kris'] ?? 0);
            $breachingKrisCount = (int) ($counts['breaching_kris'] ?? 0);
            $issuesCount = (int) ($counts['issues'] ?? 0);
            $openIssuesCount = (int) ($counts['open_issues'] ?? 0);
            $overdueActionsCount = (int) ($counts['overdue_actions'] ?? 0);

            $latestRcsa = $latestRcsaByProcess[$pid] ?? null;

            $lastReviewDate = $process->last_review_date?->toDateString();
            $nextReviewDate = $process->next_review_date?->toDateString();
            $rcsaDueDate = isset($nextRcsaDueByProcess[$pid])
                ? substr((string) $nextRcsaDueByProcess[$pid], 0, 10)
                : null;
            $nextAssessmentDue = $rcsaDueDate ?? $nextReviewDate;
            $nextAssessmentOverdue = $nextAssessmentDue !== null && $nextAssessmentDue < $today;
            if ($nextAssessmentOverdue) {
                $overdueAssessmentsCount++;
            }

            $eventsCount = (int) ($counts['events'] ?? 0);
            $netLossMinor = (int) ($agg['net_loss_minor'] ?? 0);

            $blindSpots = [];
            if ($risksCount === 0 && $latestRcsa === null) {
                $blindSpots[] = 'unassessed';
                $unassessedCount++;
            }
            if ($uncontrolledHighRisks > 0) {
                $blindSpots[] = 'uncontrolled_high_risk';
                $uncontrolledHighCount++;
            }
            if (in_array((string) $process->criticality, ['critical', 'high'], true) && $krisCount === 0) {
                $blindSpots[] = 'unmonitored_critical';
                $unmonitoredCriticalCount++;
            }

            // Coverage score (0–100): 4 equal pillars (25 each):
            // 1. Has linked risks
            // 2. Has controls (or zero high/critical uncontrolled risks when risks exist)
            // 3. Has KRI monitoring
            // 4. Has at least one RCSA assessment
            $score = 0;
            if ($risksCount > 0) {
                $score += 25;
            }
            if ($controlsCount > 0 || ($risksCount > 0 && $uncontrolledHighRisks === 0)) {
                $score += 25;
            }
            if ($krisCount > 0) {
                $score += 25;
            }
            if ($latestRcsa !== null) {
                $score += 25;
            }

            $totalScore += $score;
            $totalEventsCount += $eventsCount;
            $totalNetLossMinor += $netLossMinor;

            $buName = $process->businessUnit?->name ?? 'Enterprise / Cross-Departmental';
            $buKey = (string) ($process->business_unit_id ?? 'enterprise');
            if (! isset($buRollup[$buKey])) {
                $buRollup[$buKey] = [
                    'business_unit_id' => $process->business_unit_id,
                    'business_unit_name' => $buName,
                    'processes_count' => 0,
                    'risk_ids' => [],
                    'control_ids' => [],
                    'kri_ids' => [],
                    'open_issue_ids' => [],
                    'loss_event_ids' => [],
                    'incident_ids' => [],
                    'total_net_loss_minor' => 0,
                    'score_sum' => 0,
                ];
            }
            $buRollup[$buKey]['processes_count']++;
            foreach ($agg['risk_ids'] ?? [] as $id) {
                $buRollup[$buKey]['risk_ids'][$id] = true;
            }
            foreach ($agg['control_ids'] ?? [] as $id) {
                $buRollup[$buKey]['control_ids'][$id] = true;
            }
            foreach ($agg['kri_ids'] ?? [] as $id) {
                $buRollup[$buKey]['kri_ids'][$id] = true;
            }
            foreach ($agg['open_issue_ids'] ?? [] as $id) {
                $buRollup[$buKey]['open_issue_ids'][$id] = true;
            }
            foreach ($agg['loss_event_ids'] ?? [] as $id) {
                $buRollup[$buKey]['loss_event_ids'][$id] = true;
            }
            foreach ($agg['incident_ids'] ?? [] as $id) {
                $buRollup[$buKey]['incident_ids'][$id] = true;
            }
            $buRollup[$buKey]['total_net_loss_minor'] += $netLossMinor;
            $buRollup[$buKey]['score_sum'] += $score;

            $matrix[] = [
                'id' => $pid,
                'code' => $process->code,
                'name' => $process->name,
                'group_name' => $process->processGroup?->name ?? 'Ungrouped',
                'business_unit_name' => $buName,
                'owner_id' => $process->owner_id,
                'owner_name' => $process->owner?->name ?? '—',
                'has_owner' => $process->owner_id !== null,
                'criticality' => $process->criticality,
                'status' => $process->status,
                'is_active' => (bool) $process->is_active,
                'is_reviewed' => $lastReviewDate !== null,
                'last_review_date' => $lastReviewDate,
                'next_review_date' => $nextReviewDate,
                'assessed_via_rcsa' => $latestRcsa !== null,
                'risks_count' => $risksCount,
                'high_critical_risks_count' => $highCriticalCount,
                'uncontrolled_high_risks_count' => $uncontrolledHighRisks,
                'max_residual_rating' => $maxResidualLabel,
                'avg_residual_score' => $avgResidualScore,
                'controls_count' => $controlsCount,
                'direct_controls_count' => $directControlsCount,
                'inherited_controls_count' => $inheritedControlsCount,
                'kris_count' => $krisCount,
                'direct_kris_count' => $directKrisCount,
                'inherited_kris_count' => $inheritedKrisCount,
                'breaching_kris_count' => $breachingKrisCount,
                'issues_count' => $issuesCount,
                'open_issues_count' => $openIssuesCount,
                'overdue_actions_count' => $overdueActionsCount,
                'events_count' => $eventsCount,
                'total_net_loss_minor' => $netLossMinor,
                'latest_rcsa_status' => $latestRcsa?->status,
                'latest_rcsa_at' => $latestRcsa?->submitted_at ?? $latestRcsa?->updated_at,
                'next_assessment_due' => $nextAssessmentDue,
                'next_assessment_overdue' => $nextAssessmentOverdue,
                'coverage_score' => $score,
                'blind_spots' => $blindSpots,
                'url' => route('risk.processes.show', $process),
            ];
        }

        $totalProcesses = $processes->count();
        $byBusinessUnit = array_values(array_map(static function (array $row): array {
            $avg = $row['processes_count'] > 0
                ? round($row['score_sum'] / $row['processes_count'], 1)
                : null;

            return [
                'business_unit_id' => $row['business_unit_id'],
                'business_unit_name' => $row['business_unit_name'],
                'processes_count' => $row['processes_count'],
                'risks_count' => count($row['risk_ids']),
                'controls_count' => count($row['control_ids']),
                'kris_count' => count($row['kri_ids']),
                'open_issues_count' => count($row['open_issue_ids']),
                'events_count' => count($row['loss_event_ids']) + count($row['incident_ids']),
                'total_net_loss_minor' => $row['total_net_loss_minor'],
                'avg_coverage_score' => $avg,
            ];
        }, $buRollup));

        return [
            'summary' => [
                'total_processes' => $totalProcesses,
                'unassessed_processes_count' => $unassessedCount,
                'uncontrolled_high_risk_processes_count' => $uncontrolledHighCount,
                'unmonitored_critical_processes_count' => $unmonitoredCriticalCount,
                'overdue_assessments_count' => $overdueAssessmentsCount,
                'avg_coverage_score' => $totalProcesses > 0 ? round($totalScore / $totalProcesses, 1) : null,
                'total_events_count' => $totalEventsCount,
                'total_net_loss_minor' => $totalNetLossMinor,
            ],
            'matrix' => $matrix,
            'by_business_unit' => $byBusinessUnit,
        ];
    }
}
