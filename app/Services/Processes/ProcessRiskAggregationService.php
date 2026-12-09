<?php

namespace App\Services\Processes;

use Illuminate\Support\Facades\DB;

/**
 * Phase A — Shared Process Risk Relationship & Aggregation Service.
 *
 * Single source of truth for resolving all Risks, Controls, KRIs, Issues,
 * Overdue Actions, Loss Events, and Incidents associated with one or more
 * BusinessProcesses.
 *
 * Rules:
 * - Includes records linked directly to a process AND records linked indirectly
 *   through risks associated with that process.
 * - Deduplicates every entity set by unique record ID per process so records
 *   linked both directly and through multiple risks are counted exactly once.
 * - Preserves direct vs. risk-inherited ID sets without creating artificial
 *   direct process mappings.
 * - Uses plain MariaDB 10.4 ∩ MySQL 8.0.46 compatible SQL (no CTEs, no window
 *   functions, no N+1 queries).
 */
class ProcessRiskAggregationService
{
    /**
     * Aggregate relationships for a single process.
     *
     * @return array<string, mixed>
     */
    public function forProcess(int $orgId, int $processId): array
    {
        $batch = $this->forProcesses($orgId, [$processId]);

        return $batch[$processId] ?? $this->emptyBucket();
    }

    /**
     * Batch-aggregate relationships for a list of process IDs.
     *
     * @param  list<int>  $processIds
     * @return array<int, array<string, mixed>>
     */
    public function forProcesses(int $orgId, array $processIds): array
    {
        $processIds = array_values(array_unique(array_map('intval', $processIds)));
        if ($processIds === []) {
            return [];
        }

        // Initialize per-process sets (keyed by entity ID for O(1) deduplication).
        $buckets = [];
        foreach ($processIds as $pid) {
            $buckets[$pid] = [
                'direct_risk_ids' => [],
                'mapped_risk_ids' => [],
                'risk_ids' => [],
                'direct_control_ids' => [],
                'inherited_control_ids' => [],
                'control_ids' => [],
                'direct_kri_ids' => [],
                'inherited_kri_ids' => [],
                'kri_ids' => [],
                'breaching_kri_ids' => [],
                'direct_issue_ids' => [],
                'inherited_issue_ids' => [],
                'issue_ids' => [],
                'open_issue_ids' => [],
                'overdue_action_ids' => [],
                'direct_loss_event_ids' => [],
                'inherited_loss_event_ids' => [],
                'loss_event_ids' => [],
                'incident_ids' => [],
            ];
        }

        // 1. Risks: direct FK (risks.process_id) + canonical M:N (risk_process_mappings).
        $riskToProcesses = [];
        $riskMeta = [];

        $directRisks = DB::table('risks')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereIn('process_id', $processIds)
            ->get(['id', 'process_id', 'inherent_rating', 'residual_rating', 'residual_score']);

        foreach ($directRisks as $r) {
            $pid = (int) $r->process_id;
            $rid = (int) $r->id;
            $buckets[$pid]['direct_risk_ids'][$rid] = true;
            $buckets[$pid]['risk_ids'][$rid] = true;
            $riskToProcesses[$rid][$pid] = true;
            $riskMeta[$rid] = [
                'inherent_rating' => strtolower((string) ($r->inherent_rating ?? '')),
                'residual_rating' => strtolower((string) ($r->residual_rating ?? '')),
                'residual_score' => $r->residual_score !== null ? (float) $r->residual_score : null,
            ];
        }

        $mappedRisks = DB::table('risk_process_mappings as rpm')
            ->join('risks as r', 'r.id', '=', 'rpm.risk_id')
            ->where('rpm.organization_id', $orgId)
            ->where('r.organization_id', $orgId)
            ->whereNull('r.deleted_at')
            ->whereIn('rpm.business_process_id', $processIds)
            ->get(['rpm.business_process_id', 'r.id', 'r.inherent_rating', 'r.residual_rating', 'r.residual_score']);

        foreach ($mappedRisks as $r) {
            $pid = (int) $r->business_process_id;
            $rid = (int) $r->id;
            $buckets[$pid]['mapped_risk_ids'][$rid] = true;
            $buckets[$pid]['risk_ids'][$rid] = true;
            $riskToProcesses[$rid][$pid] = true;
            $riskMeta[$rid] = [
                'inherent_rating' => strtolower((string) ($r->inherent_rating ?? '')),
                'residual_rating' => strtolower((string) ($r->residual_rating ?? '')),
                'residual_score' => $r->residual_score !== null ? (float) $r->residual_score : null,
            ];
        }

        $allRiskIds = array_keys($riskToProcesses);

        // 2. Controls: direct (control_process_mappings) + risk-inherited (risk_control_mapping).
        $directControls = DB::table('control_process_mappings as cpm')
            ->join('controls as c', 'c.id', '=', 'cpm.control_id')
            ->where('cpm.organization_id', $orgId)
            ->where('c.organization_id', $orgId)
            ->whereNull('c.deleted_at')
            ->whereIn('cpm.business_process_id', $processIds)
            ->get(['cpm.business_process_id as pid', 'c.id as cid']);

        foreach ($directControls as $row) {
            $pid = (int) $row->pid;
            $cid = (int) $row->cid;
            $buckets[$pid]['direct_control_ids'][$cid] = true;
            $buckets[$pid]['control_ids'][$cid] = true;
        }

        $controlledRiskSet = [];
        if ($allRiskIds !== []) {
            $riskControls = DB::table('risk_control_mapping as rcm')
                ->join('controls as c', 'c.id', '=', 'rcm.control_id')
                ->where('c.organization_id', $orgId)
                ->whereNull('c.deleted_at')
                ->whereIn('rcm.risk_id', $allRiskIds)
                ->get(['rcm.risk_id', 'c.id as cid']);

            foreach ($riskControls as $row) {
                $rid = (int) $row->risk_id;
                $cid = (int) $row->cid;
                $controlledRiskSet[$rid] = true;
                foreach (array_keys($riskToProcesses[$rid] ?? []) as $pid) {
                    $buckets[$pid]['inherited_control_ids'][$cid] = true;
                    $buckets[$pid]['control_ids'][$cid] = true;
                }
            }
        }

        // 3. KRIs: direct (kri_process_mappings) + risk-inherited (risk_kri_mapping & key_risk_indicators.risk_id).
        $kriStatusMap = [];

        $directKris = DB::table('kri_process_mappings as kpm')
            ->join('key_risk_indicators as k', 'k.id', '=', 'kpm.kri_id')
            ->where('kpm.organization_id', $orgId)
            ->where('k.organization_id', $orgId)
            ->whereNull('k.deleted_at')
            ->whereIn('kpm.business_process_id', $processIds)
            ->get(['kpm.business_process_id as pid', 'k.id as kid', 'k.current_status']);

        foreach ($directKris as $row) {
            $pid = (int) $row->pid;
            $kid = (int) $row->kid;
            $buckets[$pid]['direct_kri_ids'][$kid] = true;
            $buckets[$pid]['kri_ids'][$kid] = true;
            $kriStatusMap[$kid] = strtolower((string) ($row->current_status ?? ''));
        }

        if ($allRiskIds !== []) {
            $riskMappedKris = DB::table('risk_kri_mapping as rkm')
                ->join('key_risk_indicators as k', 'k.id', '=', 'rkm.kri_id')
                ->where('k.organization_id', $orgId)
                ->whereNull('k.deleted_at')
                ->whereIn('rkm.risk_id', $allRiskIds)
                ->get(['rkm.risk_id', 'k.id as kid', 'k.current_status']);

            foreach ($riskMappedKris as $row) {
                $rid = (int) $row->risk_id;
                $kid = (int) $row->kid;
                $kriStatusMap[$kid] = strtolower((string) ($row->current_status ?? ''));
                foreach (array_keys($riskToProcesses[$rid] ?? []) as $pid) {
                    $buckets[$pid]['inherited_kri_ids'][$kid] = true;
                    $buckets[$pid]['kri_ids'][$kid] = true;
                }
            }

            $riskDirectKris = DB::table('key_risk_indicators as k')
                ->where('k.organization_id', $orgId)
                ->whereNull('k.deleted_at')
                ->whereIn('k.risk_id', $allRiskIds)
                ->get(['k.risk_id', 'k.id as kid', 'k.current_status']);

            foreach ($riskDirectKris as $row) {
                $rid = (int) $row->risk_id;
                $kid = (int) $row->kid;
                $kriStatusMap[$kid] = strtolower((string) ($row->current_status ?? ''));
                foreach (array_keys($riskToProcesses[$rid] ?? []) as $pid) {
                    $buckets[$pid]['inherited_kri_ids'][$kid] = true;
                    $buckets[$pid]['kri_ids'][$kid] = true;
                }
            }
        }

        foreach ($processIds as $pid) {
            foreach (array_keys($buckets[$pid]['kri_ids']) as $kid) {
                if (($kriStatusMap[$kid] ?? '') === 'red') {
                    $buckets[$pid]['breaching_kri_ids'][$kid] = true;
                }
            }
        }

        // 4. Issues: direct (issues.process_id) + risk-inherited (issues.risk_register_id).
        $issueToProcesses = [];
        $closedIssueStatuses = ['closed', 'resolved', 'cancelled'];

        $directIssues = DB::table('issues')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereIn('process_id', $processIds)
            ->get(['id', 'process_id', 'issue_status']);

        foreach ($directIssues as $row) {
            $pid = (int) $row->process_id;
            $iid = (int) $row->id;
            $buckets[$pid]['direct_issue_ids'][$iid] = true;
            $buckets[$pid]['issue_ids'][$iid] = true;
            $issueToProcesses[$iid][$pid] = true;
            if (! in_array(strtolower((string) ($row->issue_status ?? 'open')), $closedIssueStatuses, true)) {
                $buckets[$pid]['open_issue_ids'][$iid] = true;
            }
        }

        if ($allRiskIds !== []) {
            $riskIssues = DB::table('issues')
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->whereIn('risk_register_id', $allRiskIds)
                ->get(['id', 'risk_register_id', 'issue_status']);

            foreach ($riskIssues as $row) {
                $rid = (int) $row->risk_register_id;
                $iid = (int) $row->id;
                $isOpen = ! in_array(strtolower((string) ($row->issue_status ?? 'open')), $closedIssueStatuses, true);
                foreach (array_keys($riskToProcesses[$rid] ?? []) as $pid) {
                    $buckets[$pid]['inherited_issue_ids'][$iid] = true;
                    $buckets[$pid]['issue_ids'][$iid] = true;
                    $issueToProcesses[$iid][$pid] = true;
                    if ($isOpen) {
                        $buckets[$pid]['open_issue_ids'][$iid] = true;
                    }
                }
            }
        }

        // Overdue remediation actions across all deduplicated issues for these processes.
        $allIssueIds = array_keys($issueToProcesses);
        if ($allIssueIds !== []) {
            $overdueActions = DB::table('issue_remediation_actions')
                ->whereIn('issue_id', $allIssueIds)
                ->whereNotNull('target_date')
                ->where('target_date', '<', now()->toDateString())
                ->whereNotIn(DB::raw("LOWER(COALESCE(status, 'pending'))"), ['completed', 'verified', 'closed', 'cancelled'])
                ->get(['id', 'issue_id']);

            foreach ($overdueActions as $act) {
                $aid = (int) $act->id;
                $iid = (int) $act->issue_id;
                foreach (array_keys($issueToProcesses[$iid] ?? []) as $pid) {
                    $buckets[$pid]['overdue_action_ids'][$aid] = true;
                }
            }
        }

        // 5. Risk Events: Loss Events (direct process_id + risk_register_id + loss_event_risk_mappings) & Incidents (direct process_id).
        $lossEventNetLoss = [];

        $computeLossNet = static function (object $le): int {
            if ((int) ($le->is_near_miss ?? 0) !== 0) {
                return 0;
            }
            $net = (int) ($le->gross_loss_amount_kobo ?? 0)
                - (int) ($le->insurance_recovery_kobo ?? 0)
                - (int) ($le->other_recovery_kobo ?? 0);

            return max(0, $net);
        };

        $directLosses = DB::table('loss_events')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereIn('process_id', $processIds)
            ->get(['id', 'process_id', 'is_near_miss', 'gross_loss_amount_kobo', 'insurance_recovery_kobo', 'other_recovery_kobo']);

        foreach ($directLosses as $le) {
            $pid = (int) $le->process_id;
            $lid = (int) $le->id;
            $buckets[$pid]['direct_loss_event_ids'][$lid] = true;
            $buckets[$pid]['loss_event_ids'][$lid] = true;
            $lossEventNetLoss[$lid] = $computeLossNet($le);
        }

        if ($allRiskIds !== []) {
            $riskDirectLosses = DB::table('loss_events')
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->whereIn('risk_register_id', $allRiskIds)
                ->get(['id', 'risk_register_id', 'is_near_miss', 'gross_loss_amount_kobo', 'insurance_recovery_kobo', 'other_recovery_kobo']);

            foreach ($riskDirectLosses as $le) {
                $rid = (int) $le->risk_register_id;
                $lid = (int) $le->id;
                $lossEventNetLoss[$lid] = $computeLossNet($le);
                foreach (array_keys($riskToProcesses[$rid] ?? []) as $pid) {
                    $buckets[$pid]['inherited_loss_event_ids'][$lid] = true;
                    $buckets[$pid]['loss_event_ids'][$lid] = true;
                }
            }

            $riskMappedLosses = DB::table('loss_event_risk_mappings as lerm')
                ->join('loss_events as le', 'le.id', '=', 'lerm.loss_event_id')
                ->where('lerm.organization_id', $orgId)
                ->where('le.organization_id', $orgId)
                ->whereNull('le.deleted_at')
                ->whereIn('lerm.risk_id', $allRiskIds)
                ->get(['lerm.risk_id', 'le.id', 'le.is_near_miss', 'le.gross_loss_amount_kobo', 'le.insurance_recovery_kobo', 'le.other_recovery_kobo']);

            foreach ($riskMappedLosses as $le) {
                $rid = (int) $le->risk_id;
                $lid = (int) $le->id;
                $lossEventNetLoss[$lid] = $computeLossNet($le);
                foreach (array_keys($riskToProcesses[$rid] ?? []) as $pid) {
                    $buckets[$pid]['inherited_loss_event_ids'][$lid] = true;
                    $buckets[$pid]['loss_event_ids'][$lid] = true;
                }
            }
        }

        $incidentNetLoss = [];
        $directIncidents = DB::table('incidents')
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->whereIn('process_id', $processIds)
            ->get(['id', 'process_id', 'linked_loss_event_id', 'net_loss_minor']);

        foreach ($directIncidents as $inc) {
            $pid = (int) $inc->process_id;
            $incId = (int) $inc->id;
            $buckets[$pid]['incident_ids'][$incId] = true;
            $incidentNetLoss[$incId] = $inc->linked_loss_event_id === null
                ? max(0, (int) ($inc->net_loss_minor ?? 0))
                : 0;
        }

        // Finalize normalized arrays, deduplicated counts, and net loss totals per process.
        $result = [];
        foreach ($processIds as $pid) {
            $b = $buckets[$pid];
            $riskIds = array_keys($b['risk_ids']);
            $lossIds = array_keys($b['loss_event_ids']);
            $incidentIds = array_keys($b['incident_ids']);

            $netLossMinor = 0;
            foreach ($lossIds as $lid) {
                $netLossMinor += $lossEventNetLoss[$lid] ?? 0;
            }
            foreach ($incidentIds as $incId) {
                $netLossMinor += $incidentNetLoss[$incId] ?? 0;
            }

            $highCriticalCount = 0;
            $uncontrolledHighRisks = 0;
            $maxResidualRank = 0;
            $maxResidualLabel = null;
            $residualScoreSum = 0.0;
            $residualScoreCount = 0;

            foreach ($riskIds as $rid) {
                $meta = $riskMeta[$rid] ?? ['inherent_rating' => '', 'residual_rating' => '', 'residual_score' => null];
                $isHigh = in_array($meta['inherent_rating'], ['high', 'critical'], true)
                    || in_array($meta['residual_rating'], ['high', 'critical'], true);

                if ($isHigh) {
                    $highCriticalCount++;
                    if (! isset($controlledRiskSet[$rid])) {
                        $uncontrolledHighRisks++;
                    }
                }

                if ($meta['residual_score'] !== null) {
                    $residualScoreSum += $meta['residual_score'];
                    $residualScoreCount++;
                }

                $rank = match ($meta['residual_rating']) {
                    'critical' => 4,
                    'high' => 3,
                    'medium' => 2,
                    'low' => 1,
                    default => 0,
                };
                if ($rank > $maxResidualRank) {
                    $maxResidualRank = $rank;
                    $maxResidualLabel = ucfirst($meta['residual_rating']);
                }
            }

            $avgResidualScore = $residualScoreCount > 0
                ? round($residualScoreSum / $residualScoreCount, 1)
                : null;

            $result[$pid] = [
                'direct_risk_ids' => array_keys($b['direct_risk_ids']),
                'mapped_risk_ids' => array_keys($b['mapped_risk_ids']),
                'risk_ids' => $riskIds,
                'direct_control_ids' => array_keys($b['direct_control_ids']),
                'inherited_control_ids' => array_keys($b['inherited_control_ids']),
                'control_ids' => array_keys($b['control_ids']),
                'direct_kri_ids' => array_keys($b['direct_kri_ids']),
                'inherited_kri_ids' => array_keys($b['inherited_kri_ids']),
                'kri_ids' => array_keys($b['kri_ids']),
                'breaching_kri_ids' => array_keys($b['breaching_kri_ids']),
                'direct_issue_ids' => array_keys($b['direct_issue_ids']),
                'inherited_issue_ids' => array_keys($b['inherited_issue_ids']),
                'issue_ids' => array_keys($b['issue_ids']),
                'open_issue_ids' => array_keys($b['open_issue_ids']),
                'overdue_action_ids' => array_keys($b['overdue_action_ids']),
                'direct_loss_event_ids' => array_keys($b['direct_loss_event_ids']),
                'inherited_loss_event_ids' => array_keys($b['inherited_loss_event_ids']),
                'loss_event_ids' => $lossIds,
                'incident_ids' => $incidentIds,
                'counts' => [
                    'risks' => count($riskIds),
                    'high_critical_risks' => $highCriticalCount,
                    'uncontrolled_high_risks' => $uncontrolledHighRisks,
                    'controls' => count($b['control_ids']),
                    'direct_controls' => count($b['direct_control_ids']),
                    'inherited_controls' => count($b['inherited_control_ids']),
                    'kris' => count($b['kri_ids']),
                    'direct_kris' => count($b['direct_kri_ids']),
                    'inherited_kris' => count($b['inherited_kri_ids']),
                    'breaching_kris' => count($b['breaching_kri_ids']),
                    'issues' => count($b['issue_ids']),
                    'open_issues' => count($b['open_issue_ids']),
                    'overdue_actions' => count($b['overdue_action_ids']),
                    'loss_events' => count($lossIds),
                    'incidents' => count($incidentIds),
                    'events' => count($lossIds) + count($incidentIds),
                ],
                'max_residual_rating' => $maxResidualLabel,
                'avg_residual_score' => $avgResidualScore,
                'net_loss_minor' => $netLossMinor,
            ];
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyBucket(): array
    {
        return [
            'direct_risk_ids' => [],
            'mapped_risk_ids' => [],
            'risk_ids' => [],
            'direct_control_ids' => [],
            'inherited_control_ids' => [],
            'control_ids' => [],
            'direct_kri_ids' => [],
            'inherited_kri_ids' => [],
            'kri_ids' => [],
            'breaching_kri_ids' => [],
            'direct_issue_ids' => [],
            'inherited_issue_ids' => [],
            'issue_ids' => [],
            'open_issue_ids' => [],
            'overdue_action_ids' => [],
            'direct_loss_event_ids' => [],
            'inherited_loss_event_ids' => [],
            'loss_event_ids' => [],
            'incident_ids' => [],
            'counts' => [
                'risks' => 0,
                'high_critical_risks' => 0,
                'uncontrolled_high_risks' => 0,
                'controls' => 0,
                'direct_controls' => 0,
                'inherited_controls' => 0,
                'kris' => 0,
                'direct_kris' => 0,
                'inherited_kris' => 0,
                'breaching_kris' => 0,
                'issues' => 0,
                'open_issues' => 0,
                'overdue_actions' => 0,
                'loss_events' => 0,
                'incidents' => 0,
                'events' => 0,
            ],
            'max_residual_rating' => null,
            'avg_residual_score' => null,
            'net_loss_minor' => 0,
        ];
    }
}
