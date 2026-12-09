<?php

namespace App\Services\Governance;

use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\LossEvent;
use App\Models\Risk;
use App\Models\RiskAssessment;
use App\Services\Processes\ProcessCoverageAnalyticsService;
use Illuminate\Support\Facades\DB;

/**
 * Phase I — Intelligent ERM Analytics & Governed Narrative Service.
 *
 * Implements Items 75 (Risk Trend Intelligence / recurring patterns),
 * 76 (Emerging Risk Detection / exposure-shift anomalies), and
 * 78 (Governed Management Risk Narrative with human review).
 *
 * Governance invariants:
 *  - Every figure is derived strictly from live tenant database records.
 *  - All outputs are explainable and labelled as requiring human review.
 *  - Never auto-mutates risk scores, control effectiveness, emerging risks,
 *    issue closures, or KRI thresholds.
 *  - All SQL stays strictly within MariaDB 10.4 ∩ MySQL 8.0.46.
 */
class RiskIntelligenceService
{
    public function __construct(
        private readonly ProcessCoverageAnalyticsService $processCoverage,
    ) {}

    /**
     * Phase I (Item 75) — Identify recurring risk patterns across processes,
     * categories, KRIs, issues, and loss events.
     *
     * @return array{
     *     patterns: list<array<string, mixed>>,
     *     summary: array{total_patterns: int, high_attention: int},
     *     governance_notice: string
     * }
     */
    public function recurringPatterns(int $orgId): array
    {
        $patterns = [];
        $coverage = $this->processCoverage->coverageMatrix($orgId);

        // 1. Processes with recurring KRI breaches or recurring loss events / open issues
        foreach ($coverage['matrix'] ?? [] as $proc) {
            $breachedKris = (int) ($proc['breaching_kris_count'] ?? 0);
            $lossEvents = (int) ($proc['events_count'] ?? 0);
            $overdueActions = (int) ($proc['overdue_actions_count'] ?? 0);
            $openIssues = (int) ($proc['open_issues_count'] ?? 0);

            if ($breachedKris >= 2) {
                $patterns[] = [
                    'pattern_key' => 'proc_kri_breach_'.$proc['id'],
                    'pattern_type' => 'recurring_kri_breaches',
                    'severity' => 'high',
                    'subject_type' => 'business_process',
                    'subject_id' => $proc['id'],
                    'subject_code' => $proc['code'] ?? null,
                    'subject_name' => $proc['name'],
                    'title' => "Recurring KRI breaches on {$proc['name']}",
                    'explainability' => "{$breachedKris} KRIs linked to this process are currently in breach (red/amber).",
                    'evidence_counts' => [
                        'kris_breached' => $breachedKris,
                        'risks' => (int) ($proc['risks_count'] ?? 0),
                    ],
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                ];
            }

            if ($lossEvents >= 2) {
                $patterns[] = [
                    'pattern_key' => 'proc_loss_cluster_'.$proc['id'],
                    'pattern_type' => 'recurring_loss_events',
                    'severity' => 'high',
                    'subject_type' => 'business_process',
                    'subject_id' => $proc['id'],
                    'subject_code' => $proc['code'] ?? null,
                    'subject_name' => $proc['name'],
                    'title' => "Recurring loss events on {$proc['name']}",
                    'explainability' => "{$lossEvents} loss events are linked to this process, indicating a recurring operational breakdown.",
                    'evidence_counts' => [
                        'loss_events' => $lossEvents,
                        'open_issues' => $openIssues,
                    ],
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                ];
            }

            if ($overdueActions >= 2) {
                $patterns[] = [
                    'pattern_key' => 'proc_overdue_actions_'.$proc['id'],
                    'pattern_type' => 'chronic_remediation_delay',
                    'severity' => 'medium',
                    'subject_type' => 'business_process',
                    'subject_id' => $proc['id'],
                    'subject_code' => $proc['code'] ?? null,
                    'subject_name' => $proc['name'],
                    'title' => "Chronic overdue remediation on {$proc['name']}",
                    'explainability' => "{$overdueActions} overdue action plans across {$openIssues} open issues linked to this process.",
                    'evidence_counts' => [
                        'overdue_actions' => $overdueActions,
                        'open_issues' => $openIssues,
                    ],
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                ];
            }
        }

        // 2. Risk categories with recurring high/critical residual concentration
        $categoryClusters = DB::table('risks as r')
            ->join('risk_categories as rc', 'rc.id', '=', 'r.category_id')
            ->where('r.organization_id', $orgId)
            ->whereNull('r.deleted_at')
            ->whereIn('r.residual_rating', ['High', 'Critical'])
            ->groupBy('rc.id', 'rc.name')
            ->select('rc.id', 'rc.name', DB::raw('COUNT(r.id) as high_count'), DB::raw('AVG(r.residual_score) as avg_score'))
            ->havingRaw('COUNT(r.id) >= 3')
            ->orderByDesc('high_count')
            ->limit(5)
            ->get();

        foreach ($categoryClusters as $cluster) {
            $count = (int) $cluster->high_count;
            $avgScore = round((float) $cluster->avg_score, 1);
            $patterns[] = [
                'pattern_key' => 'cat_high_conc_'.$cluster->id,
                'pattern_type' => 'category_exposure_concentration',
                'severity' => $count >= 5 ? 'high' : 'medium',
                'subject_type' => 'risk_category',
                'subject_id' => (int) $cluster->id,
                'subject_code' => null,
                'subject_name' => $cluster->name,
                'title' => "High/Critical residual concentration in {$cluster->name}",
                'explainability' => "{$count} active risks in {$cluster->name} are rated High or Critical (average residual score {$avgScore}).",
                'evidence_counts' => [
                    'high_critical_risks' => $count,
                    'avg_residual_score' => $avgScore,
                ],
                'is_suggestion' => true,
                'requires_human_review' => true,
            ];
        }

        usort($patterns, function (array $a, array $b): int {
            $order = ['high' => 0, 'medium' => 1, 'low' => 2];

            return ($order[$a['severity']] ?? 2) <=> ($order[$b['severity']] ?? 2);
        });

        $highAttention = count(array_filter($patterns, fn ($p) => $p['severity'] === 'high'));

        return [
            'patterns' => array_values($patterns),
            'summary' => [
                'total_patterns' => count($patterns),
                'high_attention' => $highAttention,
            ],
            'governance_notice' => 'Patterns are derived from tenant records and require Risk Management review before initiating formal action.',
        ];
    }

    /**
     * Phase I (Item 76) — Emerging Risk Detection.
     *
     * Identifies unusual changes in exposure (sharp residual score jumps,
     * multi-KRI red breach spikes, and recent loss event surges) and surfaces
     * them as reviewable signals without auto-creating emerging risk records.
     *
     * @return array{
     *     anomalies: list<array<string, mixed>>,
     *     summary: array{total_anomalies: int, critical: int, elevated: int},
     *     governance_notice: string
     * }
     */
    public function exposureAnomalies(int $orgId): array
    {
        $anomalies = [];

        // 1. Sharp residual score jumps between the two latest dated assessments per risk
        $assessments = RiskAssessment::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereNotNull('residual_score')
            ->whereNotNull('assessment_date')
            ->orderByDesc('assessment_date')
            ->orderByDesc('id')
            ->get(['id', 'risk_id', 'residual_score', 'assessment_date']);

        $byRisk = [];
        foreach ($assessments as $a) {
            if (! isset($byRisk[$a->risk_id])) {
                $byRisk[$a->risk_id] = [];
            }
            if (count($byRisk[$a->risk_id]) < 2) {
                $byRisk[$a->risk_id][] = $a;
            }
        }

        $jumpingRiskIds = [];
        $jumps = [];
        foreach ($byRisk as $riskId => $pair) {
            if (count($pair) < 2) {
                continue;
            }
            $latest = (float) $pair[0]->residual_score;
            $prior = (float) $pair[1]->residual_score;
            $delta = round($latest - $prior, 2);
            if ($delta >= 4.0) {
                $jumpingRiskIds[] = (int) $riskId;
                $jumps[$riskId] = [
                    'latest' => $latest,
                    'prior' => $prior,
                    'delta' => $delta,
                    'latest_date' => $pair[0]->assessment_date?->toDateString(),
                ];
            }
        }

        if (! empty($jumpingRiskIds)) {
            $risks = Risk::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->whereIn('id', $jumpingRiskIds)
                ->get(['id', 'risk_code', 'title', 'residual_rating'])
                ->keyBy('id');

            foreach ($jumps as $riskId => $info) {
                $risk = $risks->get($riskId);
                if (! $risk) {
                    continue;
                }
                $anomalies[] = [
                    'anomaly_key' => 'score_jump_'.$riskId,
                    'signal_type' => 'residual_score_spike',
                    'severity' => $info['delta'] >= 8.0 || $risk->residual_rating === 'Critical' ? 'critical' : 'elevated',
                    'subject_type' => 'risk',
                    'subject_id' => $risk->id,
                    'subject_code' => $risk->risk_code,
                    'title' => "Sharp residual exposure jump on {$risk->risk_code}: {$risk->title}",
                    'explainability' => "Residual score rose by +{$info['delta']} (from {$info['prior']} to {$info['latest']}) as of {$info['latest_date']}.",
                    'metrics' => $info,
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_created' => false,
                ];
            }
        }

        // 2. KRI red-breach spike on a single risk (2+ KRIs currently red)
        $redKriClusters = KeyRiskIndicator::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('current_status', 'red')
            ->whereNotNull('risk_id')
            ->groupBy('risk_id')
            ->select('risk_id', DB::raw('COUNT(id) as red_count'))
            ->havingRaw('COUNT(id) >= 2')
            ->get();

        if ($redKriClusters->isNotEmpty()) {
            $clusterRiskIds = $redKriClusters->pluck('risk_id')->map(fn ($id) => (int) $id)->all();
            $clusterRisks = Risk::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->whereIn('id', $clusterRiskIds)
                ->get(['id', 'risk_code', 'title'])
                ->keyBy('id');

            foreach ($redKriClusters as $row) {
                $risk = $clusterRisks->get((int) $row->risk_id);
                if (! $risk) {
                    continue;
                }
                $redCount = (int) $row->red_count;
                $anomalies[] = [
                    'anomaly_key' => 'kri_red_spike_'.$risk->id,
                    'signal_type' => 'kri_breach_spike',
                    'severity' => 'critical',
                    'subject_type' => 'risk',
                    'subject_id' => $risk->id,
                    'subject_code' => $risk->risk_code,
                    'title' => "Multiple KRI red breaches on {$risk->risk_code}: {$risk->title}",
                    'explainability' => "{$redCount} KRIs monitoring this risk are simultaneously in red breach.",
                    'metrics' => ['red_kri_count' => $redCount],
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_created' => false,
                ];
            }
        }

        // 3. Recent loss event velocity surge (last 90 days vs prior 90 days)
        $recentCutoff = now()->subDays(90)->toDateString();
        $priorCutoff = now()->subDays(180)->toDateString();

        $recentLosses = LossEvent::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('date_of_loss', '>=', $recentCutoff)
            ->count();

        $priorLosses = LossEvent::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('date_of_loss', '>=', $priorCutoff)
            ->where('date_of_loss', '<', $recentCutoff)
            ->count();

        if ($recentLosses >= 3 && $recentLosses > max(1, $priorLosses) * 1.5) {
            $anomalies[] = [
                'anomaly_key' => 'loss_velocity_surge_90d',
                'signal_type' => 'loss_event_velocity_surge',
                'severity' => $recentLosses >= 5 ? 'critical' : 'elevated',
                'subject_type' => 'organization',
                'subject_id' => $orgId,
                'subject_code' => null,
                'title' => 'Elevated 90-day operational loss event velocity',
                'explainability' => "{$recentLosses} loss events recorded in the last 90 days versus {$priorLosses} in the preceding 90-day window.",
                'metrics' => [
                    'recent_90d_count' => $recentLosses,
                    'prior_90d_count' => $priorLosses,
                ],
                'is_suggestion' => true,
                'requires_human_review' => true,
                'auto_created' => false,
            ];
        }

        $critical = count(array_filter($anomalies, fn ($a) => $a['severity'] === 'critical'));
        $elevated = count(array_filter($anomalies, fn ($a) => $a['severity'] === 'elevated'));

        return [
            'anomalies' => array_values($anomalies),
            'summary' => [
                'total_anomalies' => count($anomalies),
                'critical' => $critical,
                'elevated' => $elevated,
            ],
            'governance_notice' => 'Detected exposure shifts are advisory signals only — authorised users must review before escalating to the Emerging Risk Register.',
        ];
    }

    /**
     * Phase I (Item 78) — Deterministic, data-grounded Management Risk Narrative
     * draft with explicit human-review governance metadata.
     *
     * Used as a governed fallback when the local LLM is offline or unavailable,
     * ensuring management summaries always reconcile with live tenant records.
     *
     * @return array<string, mixed>
     */
    public function buildDeterministicNarrative(int $orgId): array
    {
        $year = now()->year;

        $totalActive = Risk::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->where('status', 'active')->count();
        $critical = Risk::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->where('residual_rating', 'Critical')->count();
        $high = Risk::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->where('residual_rating', 'High')->count();
        $redKris = KeyRiskIndicator::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->where('current_status', 'red')->count();
        $amberKris = KeyRiskIndicator::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->where('current_status', 'amber')->count();
        $lossCount = LossEvent::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->whereYear('date_of_loss', $year)->count();
        $netLoss = (float) LossEvent::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)->whereYear('date_of_loss', $year)
            ->sum(LossEvent::netLossNairaSql());
        $openIssues = Issue::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereNotIn('issue_status', ['CLOSED', 'CANCELLED'])->count();

        $coverage = $this->processCoverage->coverageMatrix($orgId);
        $coverageSummary = $coverage['summary'] ?? [];
        $blindSpots = (int) ($coverageSummary['unassessed_processes_count'] ?? 0);
        $overdueAssessments = (int) ($coverageSummary['overdue_assessments_count'] ?? 0);

        $posture = ($critical > 0 || $redKris >= 3)
            ? 'red'
            : (($high > 0 || $redKris > 0 || $amberKris > 0 || $blindSpots > 0) ? 'amber' : 'green');

        $headline = match ($posture) {
            'red' => "Elevated enterprise risk posture: {$critical} critical residual risk(s) and {$redKris} red KRI breach(es) require Board attention.",
            'amber' => "Watchful enterprise risk posture: {$high} high residual risk(s), {$openIssues} open issue(s), and {$blindSpots} unassessed process(es).",
            default => "Stable enterprise risk posture across {$totalActive} active risks with no critical exposures or red KRI breaches.",
        };

        $summary = sprintf(
            'Across %d active risks, %d are rated Critical and %d High on a residual basis. '
            .'KRI monitoring reports %d red breach(es) and %d amber watch indicator(s), alongside %d open issue(s) and %d loss event(s) year-to-date. '
            .'Process risk coverage currently tracks %d unassessed process(es) and %d overdue RCSA review(s).',
            $totalActive,
            $critical,
            $high,
            $redKris,
            $amberKris,
            $openIssues,
            $lossCount,
            $blindSpots,
            $overdueAssessments
        );

        $topRisks = Risk::query()->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereIn('residual_rating', ['Critical', 'High'])
            ->orderByDesc('residual_score')
            ->limit(3)
            ->get(['risk_code', 'title', 'residual_rating']);

        $watchlist = $topRisks
            ->map(fn ($r) => "{$r->risk_code} [{$r->residual_rating}]: {$r->title}")
            ->values()
            ->all();

        if (empty($watchlist)) {
            $watchlist[] = 'No Critical or High residual risks currently on the watchlist.';
        }

        $actionItems = [];
        if ($redKris > 0) {
            $actionItems[] = "Review and dispose {$redKris} red KRI breach(es) and verify linked remediation plans.";
        }
        if ($blindSpots > 0 || $overdueAssessments > 0) {
            $actionItems[] = "Initiate or complete RCSA cycles for {$blindSpots} unassessed process(es) and {$overdueAssessments} overdue review(s).";
        }
        if ($openIssues > 0) {
            $actionItems[] = "Validate remediation progress and overdue milestones across {$openIssues} open issue(s).";
        }
        if (empty($actionItems)) {
            $actionItems[] = 'Maintain scheduled RCSA and KRI monitoring cadence across all active processes.';
        }

        return [
            'headline' => $headline,
            'posture' => $posture,
            'summary' => $summary,
            'watchlist' => array_slice($watchlist, 0, 5),
            'action_items' => array_slice($actionItems, 0, 5),
            'is_draft' => true,
            'requires_human_review' => true,
            'source' => 'deterministic_draft',
            'governance_notice' => 'Draft narrative generated from live ERM records — CRO / Risk Management review and approval required before Board distribution.',
            'grounded_on' => [
                'active_risks' => $totalActive,
                'critical' => $critical,
                'high' => $high,
                'red_kris' => $redKris,
                'amber_kris' => $amberKris,
                'loss_count' => $lossCount,
                'net_loss_ngn' => $netLoss,
                'open_issues' => $openIssues,
                'unassessed_processes' => $blindSpots,
                'overdue_assessments' => $overdueAssessments,
            ],
        ];
    }
}
