<?php

namespace App\Services\Register;

use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Risk;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Phase D (#32) — Multi-level Risk Aggregation with Process-Level Traceability.
 *
 * Aggregates enterprise risk exposure at three levels:
 *   1. Enterprise — every canonical Risk counted once (zero double counting
 *      even when a risk is mapped to multiple business processes).
 *   2. Business Unit — deduplicated exposure per business unit, including risks
 *      owned directly by the BU or affecting processes owned by the BU.
 *   3. Process — per-process exposure preserving full traceability back to
 *      canonical `risk_code` identifiers.
 *
 * Uses MariaDB 10.4 ∩ MySQL 8.0.46 compatible SQL only (no CTEs or window functions).
 */
class RiskAggregationService
{
    /**
     * @return array{
     *     enterprise: array<string, mixed>,
     *     by_business_unit: list<array<string, mixed>>,
     *     by_process: list<array<string, mixed>>
     * }
     */
    public function aggregate(int $organizationId, ?int $businessUnitId = null): array
    {
        $riskQuery = Risk::query()
            ->where('organization_id', $organizationId)
            ->visibleTo()
            ->select([
                'id',
                'risk_code',
                'title',
                'business_unit_id',
                'process_id',
                'inherent_score',
                'inherent_rating',
                'residual_score',
                'residual_rating',
                'financial_exposure_ngn',
                'treatment_strategy',
                'status',
            ]);

        if ($businessUnitId !== null) {
            $riskQuery->where('business_unit_id', $businessUnitId);
        }

        /** @var Collection<int, Risk> $risks */
        $risks = $riskQuery->get()->keyBy('id');
        $riskIds = $risks->keys()->all();

        // Collect all canonical Risk <-> Process links (M:N pivot + legacy process_id)
        /** @var array<int, list<int>> $processToRiskIds */
        $processToRiskIds = [];
        /** @var array<int, list<int>> $riskToProcessIds */
        $riskToProcessIds = [];

        if (! empty($riskIds)) {
            $pivotRows = DB::table('risk_process_mappings')
                ->where('organization_id', $organizationId)
                ->whereIn('risk_id', $riskIds)
                ->get(['risk_id', 'business_process_id']);

            foreach ($pivotRows as $row) {
                $rId = (int) $row->risk_id;
                $pId = (int) $row->business_process_id;
                $processToRiskIds[$pId][$rId] = $rId;
                $riskToProcessIds[$rId][$pId] = $pId;
            }

            foreach ($risks as $risk) {
                if ($risk->process_id !== null) {
                    $rId = (int) $risk->id;
                    $pId = (int) $risk->process_id;
                    $processToRiskIds[$pId][$rId] = $rId;
                    $riskToProcessIds[$rId][$pId] = $pId;
                }
            }
        }

        $processesQuery = BusinessProcess::query()
            ->where('organization_id', $organizationId)
            ->with('businessUnit:id,name')
            ->orderBy('code');

        if ($businessUnitId !== null) {
            $processesQuery->where('business_unit_id', $businessUnitId);
        }

        $processes = $processesQuery->get(['id', 'code', 'name', 'business_unit_id', 'criticality', 'status']);

        $businessUnitsQuery = BusinessUnit::query()
            ->where('organization_id', $organizationId)
            ->orderBy('name');

        if ($businessUnitId !== null) {
            $businessUnitsQuery->where('id', $businessUnitId);
        }

        $businessUnits = $businessUnitsQuery->get(['id', 'name']);

        // 1. Enterprise rollup (each canonical risk counted exactly once)
        $mappedRiskCount = count($riskToProcessIds);
        $enterprise = $this->summarizeRisks($risks->values()) + [
            'mapped_to_process_count' => $mappedRiskCount,
            'unmapped_to_process_count' => max(0, $risks->count() - $mappedRiskCount),
            'process_count' => $processes->count(),
            'business_unit_count' => $businessUnits->count(),
        ];

        // 2. Process-level rollup (with traceability to canonical risk_codes)
        $byProcess = [];
        foreach ($processes as $process) {
            $linkedIds = array_values($processToRiskIds[$process->id] ?? []);
            $procRisks = collect($linkedIds)
                ->map(fn (int $id) => $risks->get($id))
                ->filter()
                ->values();

            $summary = $this->summarizeRisks($procRisks);

            $byProcess[] = array_merge([
                'process_id' => $process->id,
                'process_code' => $process->code,
                'process_name' => $process->name,
                'business_unit_id' => $process->business_unit_id,
                'business_unit_name' => $process->businessUnit?->name,
                'criticality' => $process->criticality,
            ], $summary, [
                'risk_codes' => $procRisks->pluck('risk_code')->filter()->values()->all(),
            ]);
        }

        // 3. Business-unit rollup (deduplicated risks owned by BU OR linked via BU's processes)
        $byBusinessUnit = [];
        $processesByBu = $processes->groupBy('business_unit_id');

        foreach ($businessUnits as $bu) {
            $buProcessIds = ($processesByBu->get($bu->id) ?? collect())->pluck('id')->all();
            $buRiskIdSet = [];

            foreach ($risks as $risk) {
                if ((int) $risk->business_unit_id === (int) $bu->id) {
                    $buRiskIdSet[$risk->id] = $risk->id;
                }
            }

            foreach ($buProcessIds as $pId) {
                foreach (($processToRiskIds[$pId] ?? []) as $rId) {
                    $buRiskIdSet[$rId] = $rId;
                }
            }

            $buRisks = collect(array_values($buRiskIdSet))
                ->map(fn (int $id) => $risks->get($id))
                ->filter()
                ->values();

            $byBusinessUnit[] = array_merge([
                'business_unit_id' => $bu->id,
                'business_unit_name' => $bu->name,
                'process_count' => count($buProcessIds),
            ], $this->summarizeRisks($buRisks));
        }

        return [
            'enterprise' => $enterprise,
            'by_business_unit' => $byBusinessUnit,
            'by_process' => $byProcess,
        ];
    }

    /**
     * @param  Collection<int, Risk>  $risks
     * @return array<string, mixed>
     */
    private function summarizeRisks(Collection $risks): array
    {
        $ratings = ['Critical' => 0, 'High' => 0, 'Medium' => 0, 'Low' => 0];
        $inherentScores = [];
        $residualScores = [];
        $totalExposure = 0.0;

        foreach ($risks as $risk) {
            $rating = $risk->residual_rating ?? $risk->inherent_rating;
            if (is_string($rating) && array_key_exists($rating, $ratings)) {
                $ratings[$rating]++;
            }

            if ($risk->getRawOriginal('inherent_score') !== null) {
                $inherentScores[] = (float) $risk->getRawOriginal('inherent_score');
            }

            if ($risk->residual_score !== null) {
                $residualScores[] = (float) $risk->residual_score;
            }

            if ($risk->financial_exposure_ngn !== null) {
                $totalExposure += (float) $risk->financial_exposure_ngn;
            }
        }

        return [
            'risk_count' => $risks->count(),
            'critical_high_count' => $ratings['Critical'] + $ratings['High'],
            'rating_breakdown' => $ratings,
            'avg_inherent_score' => empty($inherentScores) ? null : round(array_sum($inherentScores) / count($inherentScores), 2),
            'avg_residual_score' => empty($residualScores) ? null : round(array_sum($residualScores) / count($residualScores), 2),
            'max_residual_score' => empty($residualScores) ? null : max($residualScores),
            'total_financial_exposure_ngn' => round($totalExposure, 2),
        ];
    }
}
