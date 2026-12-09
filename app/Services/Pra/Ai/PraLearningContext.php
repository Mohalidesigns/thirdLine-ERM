<?php

namespace App\Services\Pra\Ai;

use App\Models\Organization;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraFeedback;
use App\Models\Pra\PraRequest;

/**
 * Retrieves tenant-scoped calibration exemplars and analyst feedback (ADR 0032 D4).
 *
 * Output is strictly for calibration (never citable as evidence and never carries
 * person names or cross-tenant data).
 */
class PraLearningContext
{
    /** @var list<string> */
    private const ELIGIBLE_STATUSES = [
        'approved',
        'approved_with_conditions',
        'published',
        'closed',
    ];

    /**
     * @return array{
     *   enabled: bool,
     *   assessments: array<string, array<string, mixed>>,
     *   feedback: array<string, array<string, mixed>>
     * }
     */
    public function forRequest(PraRequest $request): array
    {
        if (! $this->isEnabled((int) $request->organization_id)) {
            return ['enabled' => false, 'assessments' => [], 'feedback' => []];
        }

        $orgId = (int) $request->organization_id;
        $lookbackMonths = max(1, (int) config('pra.ai.learning.lookback_months', 18));
        $cutoff = now()->subMonths($lookbackMonths);
        $maxAssessments = max(0, (int) config('pra.ai.learning.max_assessments', 3));
        $maxFeedback = max(0, (int) config('pra.ai.learning.max_feedback', 5));

        $assessments = [];
        if ($maxAssessments > 0) {
            $rows = PraAssessment::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('pra_request_id', '!=', $request->id)
                ->where('version_type', 'final')
                ->where(function ($q) use ($cutoff): void {
                    $q->where('finalised_at', '>=', $cutoff)
                        ->orWhere(function ($q2) use ($cutoff): void {
                            $q2->whereNull('finalised_at')->where('created_at', '>=', $cutoff);
                        });
                })
                ->whereHas('request', function ($q) use ($orgId): void {
                    $q->withoutGlobalScopes()
                        ->where('organization_id', $orgId)
                        ->whereIn('status', self::ELIGIBLE_STATUSES);
                })
                ->with([
                    'request' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'organization_id', 'reference_code', 'request_type', 'title', 'status']),
                    'findings' => fn ($q) => $q->withoutGlobalScopes()->select(['id', 'pra_assessment_id', 'title', 'computed_rating'])->orderBy('sort_order')->orderBy('id')->limit(5),
                ])
                ->orderByDesc('finalised_at')
                ->orderByDesc('id')
                ->limit($maxAssessments * 3)
                ->get();

            // Deterministic ranking: matching request_type first, then recency & id.
            $sorted = $rows->sort(function (PraAssessment $a, PraAssessment $b) use ($request): int {
                $aMatch = ($a->request?->request_type === $request->request_type) ? 0 : 1;
                $bMatch = ($b->request?->request_type === $request->request_type) ? 0 : 1;
                if ($aMatch !== $bMatch) {
                    return $aMatch <=> $bMatch;
                }

                $aTime = $a->finalised_at?->getTimestamp() ?? $a->created_at?->getTimestamp() ?? 0;
                $bTime = $b->finalised_at?->getTimestamp() ?? $b->created_at?->getTimestamp() ?? 0;
                if ($aTime !== $bTime) {
                    return $bTime <=> $aTime;
                }

                return $b->id <=> $a->id;
            })->take($maxAssessments);

            foreach ($sorted as $assessment) {
                $assessments["PRIOR:{$assessment->id}"] = [
                    'reference_code' => $assessment->request?->reference_code,
                    'request_type' => $assessment->request?->request_type,
                    'title' => $assessment->request?->title,
                    'overall_rating' => $assessment->overall_rating,
                    'recommendation' => $assessment->recommendation,
                    'recommendation_rationale' => mb_substr((string) ($assessment->recommendation_rationale ?? ''), 0, 240),
                    'findings' => $assessment->findings->map(fn ($f): array => [
                        'title' => $f->title,
                        'rating' => $f->computed_rating,
                    ])->values()->all(),
                ];
            }
        }

        $feedback = [];
        if ($maxFeedback > 0) {
            $fbRows = PraFeedback::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('pra_request_id', '!=', $request->id)
                ->where('created_at', '>=', $cutoff)
                ->where(function ($q): void {
                    $q->whereNotNull('comment')->where('comment', '!=', '');
                })
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($maxFeedback)
                ->get(['id', 'rating', 'thumbs', 'comment']);

            foreach ($fbRows as $fb) {
                $feedback["FB:{$fb->id}"] = [
                    'rating' => $fb->rating,
                    'thumbs' => $fb->thumbs,
                    'comment' => mb_substr((string) $fb->comment, 0, 240),
                ];
            }
        }

        return [
            'enabled' => true,
            'assessments' => $assessments,
            'feedback' => $feedback,
        ];
    }

    public function isEnabled(int $organizationId): bool
    {
        if (! (bool) config('pra.ai.learning.enabled', true)) {
            return false;
        }

        $settings = Organization::query()->whereKey($organizationId)->value('settings');
        if (is_array($settings) && array_key_exists('pra_ai_learning_enabled', $settings)) {
            return (bool) $settings['pra_ai_learning_enabled'];
        }

        return true;
    }
}
