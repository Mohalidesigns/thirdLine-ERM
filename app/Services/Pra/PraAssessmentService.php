<?php

namespace App\Services\Pra;

use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraFeedback;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraRequest;
use App\Models\ScoringProfile;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PraAssessmentService
{
    public function __construct(
        private readonly PraStateMachine $machine,
        private readonly PraApprovalService $approvals,
    ) {}

    /**
     * Edit an assessment by creating a new `analyst_edit` version so the original
     * `ai_draft` remains immutable for audit/comparison (ERM-13.30).
     *
     * @param  array<string, mixed>  $payload
     */
    public function saveAnalystEdit(PraAssessment $source, User $analyst, array $payload): PraAssessment
    {
        if ($source->is_locked) {
            throw ValidationException::withMessages(['assessment' => ['Finalised assessments cannot be edited directly.']]);
        }

        return DB::transaction(function () use ($source, $analyst, $payload): PraAssessment {
            // An analyst starting to edit is what moves a request into drafting.
            if ($source->request->status === 'in_review') {
                $this->machine->transition($source->request, 'analyst_drafting', $analyst, 'Analyst began drafting.');
            }

            $nextVersion = ((int) PraAssessment::query()->where('pra_request_id', $source->pra_request_id)->max('version_number')) + 1;

            $edit = PraAssessment::create([
                'organization_id' => $source->organization_id,
                'pra_request_id' => $source->pra_request_id,
                'version_number' => $nextVersion,
                'version_type' => 'analyst_edit',
                'parent_version_id' => $source->id,
                'created_by' => $analyst->id,
                'pra_ai_run_id' => $source->pra_ai_run_id,
                'overall_rating' => $payload['overall_rating'] ?? $source->overall_rating,
                'recommendation' => $payload['recommendation'] ?? $source->recommendation,
                'recommendation_rationale' => $payload['recommendation_rationale'] ?? $source->recommendation_rationale,
                'confidence_level' => $source->confidence_level,
                'confidence_reason' => $source->confidence_reason,
                'assumptions' => $source->assumptions,
                'report_sections' => $payload['report_sections'] ?? $source->report_sections,
                'option_comparisons' => $source->option_comparisons,
                'is_locked' => false,
            ]);

            $profile = $source->request->scoringProfile
                ?? ScoringProfile::resolveFor((int) $source->organization_id)
                ?? ScoringProfile::fallback();

            $maxLikelihood = max(1, count($profile->likelihood_scale ?? []) ?: 5);
            $maxImpact = max(1, count($profile->impact_scale ?? []) ?: 5);

            $findingsInput = $payload['findings'] ?? $source->findings->toArray();
            foreach (array_values($findingsInput) as $idx => $f) {
                $l = max(1, min($maxLikelihood, (int) ($f['proposed_likelihood'] ?? 1)));
                $i = max(1, min($maxImpact, (int) ($f['proposed_impact'] ?? 1)));
                $score = (float) ($l * $i);
                $band = $profile->bandFor($score);

                PraFinding::create([
                    'organization_id' => $source->organization_id,
                    'pra_assessment_id' => $edit->id,
                    'pra_request_option_id' => $f['pra_request_option_id'] ?? null,
                    'title' => (string) ($f['title'] ?? 'Finding'),
                    'description' => (string) ($f['description'] ?? ''),
                    'risk_category' => $f['risk_category'] ?? null,
                    'proposed_likelihood' => $l,
                    'proposed_impact' => $i,
                    'scoring_profile_id' => $profile->id,
                    'computed_score' => $score,
                    'computed_rating' => (string) ($band['label'] ?? 'Medium'),
                    'affected_control_ids' => $f['affected_control_ids'] ?? [],
                    'mitigations' => $f['mitigations'] ?? [],
                    'source_ids' => $f['source_ids'] ?? [],
                    'citation_status' => $f['citation_status'] ?? 'analyst_authored',
                    'confidence_level' => $f['confidence_level'] ?? null,
                    'confidence_reason' => $f['confidence_reason'] ?? null,
                    'ai_generated' => (bool) ($f['ai_generated'] ?? false),
                    'sort_order' => $idx,
                ]);
            }

            AuditTrailService::record(
                $source->request,
                'pra_assessment_edited',
                'assessment_version',
                "v{$source->version_number}",
                "v{$nextVersion} (analyst_edit)",
                "Edited by {$analyst->name}"
            );

            return $edit->fresh(['findings']);
        });
    }

    /**
     * ERM-13.29 & ERM-13.37: Distinct auditable action that locks the report as `final`.
     */
    public function finalise(PraAssessment $assessment, User $analyst): PraAssessment
    {
        if ($assessment->is_locked) {
            throw ValidationException::withMessages(['assessment' => ['A locked final cannot be finalised again.']]);
        }

        // ADR 0032 D6.7: nothing defaults to Medium. An assessment with no
        // rating (an AI draft with no findings) must be rated by the analyst
        // before it can be routed for approval.
        if ($assessment->overall_rating === null || trim((string) $assessment->overall_rating) === '') {
            throw ValidationException::withMessages([
                'overall_rating' => ['Set an overall rating before finalising: an unrated assessment cannot be routed for approval.'],
            ]);
        }

        return DB::transaction(function () use ($assessment, $analyst): PraAssessment {
            $nextVersion = ((int) PraAssessment::query()->where('pra_request_id', $assessment->pra_request_id)->max('version_number')) + 1;

            // Created unlocked, filled, then locked: a locked final is immutable
            // (ADR 0032 D3.4), so its findings must be in place before the lock.
            $final = PraAssessment::create([
                'organization_id' => $assessment->organization_id,
                'pra_request_id' => $assessment->pra_request_id,
                'version_number' => $nextVersion,
                'version_type' => 'final',
                'parent_version_id' => $assessment->id,
                'created_by' => $analyst->id,
                'pra_ai_run_id' => $assessment->pra_ai_run_id,
                'overall_rating' => $assessment->overall_rating,
                'recommendation' => $assessment->recommendation,
                'recommendation_rationale' => $assessment->recommendation_rationale,
                'confidence_level' => $assessment->confidence_level,
                'confidence_reason' => $assessment->confidence_reason,
                'assumptions' => $assessment->assumptions,
                'report_sections' => $assessment->report_sections,
                'option_comparisons' => $assessment->option_comparisons,
                'is_locked' => false,
            ]);

            foreach ($assessment->findings as $f) {
                $copy = $f->replicate();
                $copy->pra_assessment_id = $final->id;
                $copy->save();
            }

            $now = now();
            $final->forceFill(['is_locked' => true, 'finalised_at' => $now])->save();

            $this->machine->transition($assessment->request, 'finalised', $analyst, "Finalised by {$analyst->name}", null, [
                'finalised_at' => $now,
                'overall_rating' => $final->overall_rating,
                'recommendation' => $final->recommendation,
            ]);

            return $final->fresh(['findings']);
        });
    }

    /**
     * ERM-13.29: Service-layer guard — impossible to publish an unfinalised AI draft.
     */
    public function publish(PraRequest $request, User $actor): PraRequest
    {
        $final = PraAssessment::query()
            ->where('pra_request_id', $request->id)
            ->where('version_type', 'final')
            ->where('is_locked', true)
            ->latest('version_number')
            ->first();

        if ($final === null) {
            throw ValidationException::withMessages([
                'status' => ['Cannot publish an assessment without a human-finalised report version (ERM-13.29).'],
            ]);
        }

        // ADR 0032 D6.1: publication follows approval, it does not stand in for it.
        $this->approvals->assertPublishable($request, $final);

        $this->machine->transition($request, 'published', $actor, "Published by {$actor->name}", null, [
            'published_at' => now(),
            'post_launch_review_due_at' => now()->addDays(90)->toDateString(),
        ]);

        NotificationService::send(
            (int) $request->organization_id,
            (int) $request->requester_id,
            'pra_report_published',
            "PRA Report Published: {$request->reference_code}",
            "The final risk assessment report for \"{$request->title}\" has been approved and published.",
            ['pra_request_id' => $request->id, 'reference_code' => $request->reference_code],
            route('pra.requests.show', $request, false),
        );

        return $request->fresh();
    }

    /** @param array<string, mixed> $data */
    public function submitFeedback(PraAssessment $assessment, User $user, array $data): PraFeedback
    {
        return PraFeedback::create([
            'organization_id' => $assessment->organization_id,
            'pra_request_id' => $assessment->pra_request_id,
            'pra_assessment_id' => $assessment->id,
            'pra_ai_run_id' => $assessment->pra_ai_run_id,
            'user_id' => $user->id,
            'rating' => $data['rating'] ?? null,
            'thumbs' => $data['thumbs'] ?? null,
            'comment' => $data['comment'] ?? null,
        ]);
    }
}
