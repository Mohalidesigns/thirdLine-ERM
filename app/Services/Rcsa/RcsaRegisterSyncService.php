<?php

namespace App\Services\Rcsa;

use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaAssessmentLine;
use App\Models\Risk;
use App\Models\RiskAuditTrail;
use App\Models\RiskCategory;
use App\Models\User;
use App\Services\RiskLibraryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phase 2 — Bridges RCSA v2 and the Central Risk Register.
 *
 * Responsibilities:
 *  1. Idempotently sync ORM-validated RCSA assessment lines back to linked
 *     Central Risk Register records (`risks`) and `risk_process_mappings`.
 *  2. Promote an unlinked RCSA assessment line into the Central Risk Register
 *     when explicitly requested.
 *  3. Surface potential duplicate risks across both the Risk Library and the
 *     Central Risk Register before adding new RCSA Universe rows.
 */
class RcsaRegisterSyncService
{
    public function __construct(
        private readonly RcsaAssessmentService $assessments,
        private readonly RiskLibraryService $riskLibrary,
    ) {}

    /**
     * Sync all linked lines of a validated RCSA assessment to the Central Risk Register.
     *
     * Idempotent: safe to call on validation and safe to re-run; updates linked
     * Central Risks with latest inherent/residual scores, control effectiveness,
     * appetite alignment, and ensures canonical `risk_process_mappings` links exist.
     *
     * @return array{synced: int, skipped: int}
     */
    public function syncValidatedAssessment(RcsaAssessment $assessment, User $actor): array
    {
        $lines = $assessment->lines()
            ->with(['registerRisk:id,risk_id'])
            ->get();

        $synced = 0;
        $skipped = 0;

        foreach ($lines as $line) {
            $riskId = $line->risk_id ?? $line->getRelationValue('registerRisk')?->risk_id;

            if ($riskId === null || $line->residual_score === null) {
                $skipped++;

                continue;
            }

            $risk = Risk::withoutGlobalScopes()
                ->where('organization_id', $assessment->organization_id)
                ->find($riskId);

            if ($risk === null) {
                $skipped++;

                continue;
            }

            DB::transaction(function () use ($assessment, $line, $risk, $actor) {
                $previousResidual = $risk->residual_rating;
                $previousScore = $risk->residual_score;

                $updates = [
                    'residual_score' => (int) round((float) $line->residual_score),
                    'residual_rating' => $this->normalizeRating($line->residual_level),
                    'appetite_aligned' => ! $this->assessments->isAboveAppetite($line),
                    'last_assessment_date' => now()->toDateString(),
                ];

                if ($line->inherent_likelihood !== null) {
                    $updates['inherent_likelihood'] = (int) $line->inherent_likelihood;
                }
                if ($line->inherent_impact !== null) {
                    $updates['inherent_impact'] = (int) $line->inherent_impact;
                }
                if ($line->inherent_score !== null) {
                    $updates['inherent_score'] = (int) $line->inherent_score;
                    $updates['inherent_rating'] = $this->normalizeRating($line->inherent_level);
                }
                if ($line->residual_likelihood !== null) {
                    $updates['residual_likelihood'] = (int) $line->residual_likelihood;
                }
                if ($line->residual_impact !== null) {
                    $updates['residual_impact'] = (int) $line->residual_impact;
                }
                if ($line->ce_modifier !== null) {
                    $updates['control_effectiveness_pct'] = (float) $line->ce_modifier;
                }

                $risk->fill($updates)->save();

                $this->ensureProcessMappings($risk, $line);

                $line->forceFill([
                    'risk_id' => $risk->id,
                    'synced_to_register_at' => now(),
                ])->save();

                RiskAuditTrail::create([
                    'organization_id' => $assessment->organization_id,
                    'entity_type' => $risk->getMorphClass(),
                    'entity_id' => $risk->id,
                    'action_type' => 'updated',
                    'field_changed' => 'rcsa_sync',
                    'old_value' => sprintf('%s (%s)', $previousResidual ?? 'none', $previousScore ?? 'n/a'),
                    'new_value' => sprintf('%s (%s)', $risk->residual_rating ?? 'none', $risk->residual_score ?? 'n/a'),
                    'changed_by' => $actor->id,
                    'changed_at' => now(),
                    'change_reason' => sprintf(
                        'Synced from validated RCSA assessment #%d (line %s)',
                        $assessment->id,
                        $line->risk_no ?? $line->id,
                    ),
                ]);
            });

            $synced++;
        }

        return ['synced' => $synced, 'skipped' => $skipped];
    }

    /**
     * Promote an unlinked RCSA assessment line into the Central Risk Register.
     *
     * Idempotent: if the line is already linked to a Central Risk, returns it.
     */
    public function promoteLineToRegister(RcsaAssessmentLine $line, User $actor, ?int $categoryId = null): Risk
    {
        $existingId = $line->risk_id ?? $line->registerRisk?->risk_id;

        if ($existingId !== null) {
            $existing = Risk::withoutGlobalScopes()
                ->where('organization_id', $line->organization_id)
                ->find($existingId);

            if ($existing !== null) {
                if ($line->risk_id !== $existing->id) {
                    $line->forceFill(['risk_id' => $existing->id])->save();
                }

                return $existing;
            }
        }

        return DB::transaction(function () use ($line, $actor, $categoryId) {
            $resolvedCategoryId = $categoryId
                ?? RiskCategory::withoutGlobalScopes()
                    ->where('organization_id', $line->organization_id)
                    ->where('name', $line->risk_category)
                    ->value('id')
                ?? RiskCategory::withoutGlobalScopes()
                    ->where('organization_id', $line->organization_id)
                    ->value('id');

            $risk = Risk::create([
                'organization_id' => $line->organization_id,
                'risk_code' => $this->nextRiskCode((int) $line->organization_id),
                'title' => Str::limit((string) $line->potential_risk, 180, ''),
                'description' => (string) $line->potential_risk,
                'category_id' => $resolvedCategoryId,
                'business_unit_id' => $line->business_unit_id,
                'process_id' => $line->process_id,
                'risk_owner_id' => $line->registerRisk?->owner_id ?? $actor->id,
                'risk_source' => 'rcsa',
                'inherent_likelihood' => $line->inherent_likelihood ?? 3,
                'inherent_impact' => $line->inherent_impact ?? 3,
                'inherent_score' => $line->inherent_score,
                'inherent_rating' => $line->inherent_level !== null ? $this->normalizeRating($line->inherent_level) : null,
                'residual_score' => $line->residual_score !== null ? (int) round((float) $line->residual_score) : null,
                'residual_rating' => $line->residual_level !== null ? $this->normalizeRating($line->residual_level) : null,
                'control_effectiveness_pct' => $line->ce_modifier !== null ? (float) $line->ce_modifier : null,
                'date_identified' => now()->toDateString(),
                'identified_by' => $actor->id,
                'last_assessment_date' => $line->assessed_at?->toDateString() ?? now()->toDateString(),
                'status' => 'active',
                'created_by' => $actor->id,
            ]);

            $this->ensureProcessMappings($risk, $line);

            $line->forceFill(['risk_id' => $risk->id])->save();

            if ($line->register_risk_id !== null) {
                $line->registerRisk()?->update(['risk_id' => $risk->id]);
            }

            return $risk;
        });
    }

    /**
     * Check both the Risk Library and Central Risk Register for potential duplicates
     * of a proposed RCSA risk statement.
     *
     * @return list<array{source: string, id: int, code: string|null, title: string, category: string|null}>
     */
    public function findPotentialDuplicates(string $statement, int $orgId): array
    {
        $matches = [];

        foreach ($this->riskLibrary->findPotentialDuplicates($statement) as $item) {
            $matches[] = [
                'source' => 'risk_library',
                'id' => (int) ($item['id'] ?? 0),
                'code' => $item['code'] ?? $item['risk_code'] ?? null,
                'title' => (string) ($item['title'] ?? ''),
                'category' => $item['category'] ?? null,
            ];
        }

        $tokens = array_values(array_unique(array_filter(
            preg_split('/\s+/', Str::lower(trim($statement))) ?: [],
            static fn (string $token) => mb_strlen($token) >= 4
        )));

        if ($tokens !== []) {
            $searchTokens = array_slice($tokens, 0, 5);

            $centralMatches = Risk::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->where(function ($q) use ($searchTokens) {
                    foreach ($searchTokens as $token) {
                        $q->orWhere('title', 'like', '%'.$token.'%');
                    }
                })
                ->with('category:id,name')
                ->limit(8)
                ->get(['id', 'risk_code', 'title', 'category_id']);

            foreach ($centralMatches as $risk) {
                $matches[] = [
                    'source' => 'risk_register',
                    'id' => (int) $risk->id,
                    'code' => $risk->risk_code,
                    'title' => (string) $risk->title,
                    'category' => $risk->getRelationValue('category')?->name,
                ];
            }
        }

        return array_slice($matches, 0, 10);
    }

    private function ensureProcessMappings(Risk $risk, RcsaAssessmentLine $line): void
    {
        $now = now()->utc();
        $processIds = array_values(array_unique(array_filter([
            $line->process_id,
            $line->sub_process_id,
        ])));

        foreach ($processIds as $processId) {
            DB::table('risk_process_mappings')->updateOrInsert(
                [
                    'organization_id' => $risk->organization_id,
                    'risk_id' => $risk->id,
                    'business_process_id' => (int) $processId,
                ],
                [
                    'is_primary' => $risk->process_id === (int) $processId,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }

    private function normalizeRating(?string $rcsaLevel): string
    {
        $level = Str::lower(trim((string) $rcsaLevel));

        return match (true) {
            in_array($level, ['critical', 'very_high', 'very high', 'extreme'], true) => 'critical',
            in_array($level, ['high'], true) => 'high',
            in_array($level, ['medium', 'moderate'], true) => 'medium',
            default => 'low',
        };
    }

    private function nextRiskCode(int $orgId): string
    {
        $count = Risk::withoutGlobalScopes()
            ->withTrashed()
            ->where('organization_id', $orgId)
            ->count();

        return sprintf('RCSA-R%04d-%s', $count + 1, Str::upper(Str::random(3)));
    }
}
