<?php

namespace App\Services\Rcsa;

use App\Models\BusinessProcess;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaAssessmentLine;
use Illuminate\Support\Collection;

/**
 * Phase C — RCSA Process Profile, Cycle History & Risk Movements (Items 15 & 24).
 *
 * Uses plain Eloquent / QueryBuilder queries (no CTEs or window functions) so
 * it remains 100% compatible with MariaDB 10.4 ∩ MySQL 8.0.46.
 */
class RcsaHistoryService
{
    public const MOVEMENT_IMPROVED = 'improved';

    public const MOVEMENT_WORSENED = 'worsened';

    public const MOVEMENT_STABLE = 'stable';

    public const MOVEMENT_NEW = 'new';

    /**
     * Build the inherited Process Profile payload for a process-scoped RCSA assessment.
     *
     * @return array<string, mixed>|null
     */
    public function processProfile(?BusinessProcess $process): ?array
    {
        if ($process === null) {
            return null;
        }

        $process->loadMissing([
            'businessUnit:id,name,code',
            'processGroup:id,name,code',
            'owner:id,name',
            'riskOwner:id,name',
        ]);

        return [
            'id' => $process->id,
            'code' => $process->code,
            'name' => $process->name,
            'objective' => $process->objectives,
            'criticality' => $process->criticality,
            'current_version' => (int) ($process->current_version ?? 1),
            'business_unit' => $process->getRelationValue('businessUnit')?->name,
            'process_group' => $process->getRelationValue('processGroup')?->name,
            'process_group_code' => $process->getRelationValue('processGroup')?->code,
            'owner' => $process->getRelationValue('owner')?->name,
            'risk_owner' => $process->getRelationValue('riskOwner')?->name,
            'key_systems' => array_values((array) ($process->key_systems ?? [])),
            'third_party_dependencies' => array_values((array) ($process->third_party_dependencies ?? [])),
            'url' => route('risk.processes.show', $process->id),
        ];
    }

    /**
     * Classify a single line's residual risk movement relative to its prior cycle line.
     */
    public function classifyLineMovement(RcsaAssessmentLine $line): string
    {
        $prior = $line->relationLoaded('priorLine')
            ? $line->getRelationValue('priorLine')
            : $line->priorLine()->first(['id', 'inherent_score', 'residual_score', 'residual_level', 'control_effectiveness']);

        if ($prior === null || $prior->residual_score === null) {
            return self::MOVEMENT_NEW;
        }

        if ($line->residual_score === null) {
            return self::MOVEMENT_STABLE;
        }

        $delta = round((float) $line->residual_score - (float) $prior->residual_score, 4);

        if ($delta < 0) {
            return self::MOVEMENT_IMPROVED;
        }

        if ($delta > 0) {
            return self::MOVEMENT_WORSENED;
        }

        return self::MOVEMENT_STABLE;
    }

    /**
     * Compute aggregate risk movement counts for an assessment's lines.
     *
     * @param  Collection<int, RcsaAssessmentLine>|null  $lines
     * @return array{
     *     total: int,
     *     scored: int,
     *     improved: int,
     *     worsened: int,
     *     stable: int,
     *     new: int,
     *     avg_inherent_score: float|null,
     *     avg_residual_score: float|null,
     *     prior_avg_residual_score: float|null,
     *     residual_delta: float|null
     * }
     */
    public function movementSummary(RcsaAssessment $assessment, ?Collection $lines = null): array
    {
        $lines ??= $assessment->lines()
            ->with('priorLine:id,inherent_score,residual_score,residual_level,control_effectiveness')
            ->get();

        $counts = [
            self::MOVEMENT_IMPROVED => 0,
            self::MOVEMENT_WORSENED => 0,
            self::MOVEMENT_STABLE => 0,
            self::MOVEMENT_NEW => 0,
        ];

        $inherentScores = [];
        $residualScores = [];
        $priorResidualScores = [];

        foreach ($lines as $line) {
            $direction = $this->classifyLineMovement($line);
            $counts[$direction]++;

            if ($line->inherent_score !== null) {
                $inherentScores[] = (float) $line->inherent_score;
            }
            if ($line->residual_score !== null) {
                $residualScores[] = (float) $line->residual_score;
            }
            $prior = $line->getRelationValue('priorLine');
            if ($prior !== null && $prior->residual_score !== null) {
                $priorResidualScores[] = (float) $prior->residual_score;
            }
        }

        $avgInherent = $inherentScores !== [] ? round(array_sum($inherentScores) / count($inherentScores), 2) : null;
        $avgResidual = $residualScores !== [] ? round(array_sum($residualScores) / count($residualScores), 2) : null;
        $priorAvgResidual = $priorResidualScores !== [] ? round(array_sum($priorResidualScores) / count($priorResidualScores), 2) : null;

        return [
            'total' => $lines->count(),
            'scored' => count($residualScores),
            'improved' => $counts[self::MOVEMENT_IMPROVED],
            'worsened' => $counts[self::MOVEMENT_WORSENED],
            'stable' => $counts[self::MOVEMENT_STABLE],
            'new' => $counts[self::MOVEMENT_NEW],
            'avg_inherent_score' => $avgInherent,
            'avg_residual_score' => $avgResidual,
            'prior_avg_residual_score' => $priorAvgResidual,
            'residual_delta' => ($avgResidual !== null && $priorAvgResidual !== null)
                ? round($avgResidual - $priorAvgResidual, 2)
                : null,
        ];
    }

    /**
     * Chronological RCSA assessment history for a BusinessProcess across cycles.
     *
     * @return list<array<string, mixed>>
     */
    public function processHistory(BusinessProcess $process, int $limit = 10): array
    {
        $assessments = RcsaAssessment::withoutGlobalScopes()
            ->where('organization_id', $process->organization_id)
            ->where('business_process_id', $process->id)
            ->with([
                'cycle:id,name,status,period_start,period_end',
                'lines.priorLine:id,inherent_score,residual_score,residual_level,control_effectiveness',
            ])
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return $assessments->map(function (RcsaAssessment $assessment) {
            $summary = $this->movementSummary($assessment, $assessment->lines);
            $cycle = $assessment->getRelationValue('cycle');

            return [
                'assessment_id' => $assessment->id,
                'cycle_id' => $assessment->cycle_id,
                'cycle_name' => $cycle?->name,
                'period_start' => $cycle?->period_start?->toDateString(),
                'period_end' => $cycle?->period_end?->toDateString(),
                'status' => $assessment->status,
                'completion_pct' => $assessment->completion_pct,
                'submitted_at' => $assessment->submitted_at?->toDateString(),
                'reviewed_at' => $assessment->reviewed_at?->toDateString(),
                'lines_count' => $summary['total'],
                'avg_inherent_score' => $summary['avg_inherent_score'],
                'avg_residual_score' => $summary['avg_residual_score'],
                'residual_delta' => $summary['residual_delta'],
                'improved' => $summary['improved'],
                'worsened' => $summary['worsened'],
                'stable' => $summary['stable'],
                'new' => $summary['new'],
                'url' => route('rcsa.assessments.show', $assessment->id),
            ];
        })->values()->all();
    }

    /**
     * Resolve the latest prior-cycle RcsaAssessmentLine ID for each register_risk_id
     * (with fallback to central risk_id) in an organization, excluding a given assessment.
     *
     * @param  list<int>  $registerRiskIds
     * @param  list<int>  $centralRiskIds
     * @return array{by_register_risk: array<int, int>, by_central_risk: array<int, int>}
     */
    public function resolvePriorLines(
        int $organizationId,
        array $registerRiskIds,
        array $centralRiskIds = [],
        ?int $excludeAssessmentId = null,
    ): array {
        $byRegister = [];
        $byCentral = [];

        if ($registerRiskIds === [] && $centralRiskIds === []) {
            return ['by_register_risk' => [], 'by_central_risk' => []];
        }

        $query = RcsaAssessmentLine::withoutGlobalScopes()
            ->join('rcsa_assessments', 'rcsa_assessments.id', '=', 'rcsa_assessment_lines.assessment_id')
            ->where('rcsa_assessment_lines.organization_id', $organizationId)
            ->whereNull('rcsa_assessment_lines.deleted_at')
            ->whereNull('rcsa_assessments.deleted_at')
            ->whereIn('rcsa_assessments.status', [
                RcsaAssessment::VALIDATED,
                RcsaAssessment::CLOSED,
                RcsaAssessment::SUBMITTED,
                RcsaAssessment::UNDER_REVIEW,
            ])
            ->whereNotNull('rcsa_assessment_lines.residual_score')
            ->when($excludeAssessmentId !== null, fn ($q) => $q->where('rcsa_assessment_lines.assessment_id', '!=', $excludeAssessmentId))
            ->where(function ($q) use ($registerRiskIds, $centralRiskIds) {
                if ($registerRiskIds !== []) {
                    $q->whereIn('rcsa_assessment_lines.register_risk_id', $registerRiskIds);
                }
                if ($centralRiskIds !== []) {
                    $method = $registerRiskIds !== [] ? 'orWhereIn' : 'whereIn';
                    $q->{$method}('rcsa_assessment_lines.risk_id', $centralRiskIds);
                }
            })
            ->orderByDesc('rcsa_assessment_lines.id')
            ->get([
                'rcsa_assessment_lines.id',
                'rcsa_assessment_lines.register_risk_id',
                'rcsa_assessment_lines.risk_id',
            ]);

        foreach ($query as $row) {
            if ($row->register_risk_id !== null && ! isset($byRegister[(int) $row->register_risk_id])) {
                $byRegister[(int) $row->register_risk_id] = (int) $row->id;
            }
            if ($row->risk_id !== null && ! isset($byCentral[(int) $row->risk_id])) {
                $byCentral[(int) $row->risk_id] = (int) $row->id;
            }
        }

        return [
            'by_register_risk' => $byRegister,
            'by_central_risk' => $byCentral,
        ];
    }
}
