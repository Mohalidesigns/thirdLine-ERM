<?php

namespace App\Models\Pra;

use App\Models\ScoringProfile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraFinding extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_findings';

    protected $fillable = [
        'organization_id',
        'pra_assessment_id',
        'pra_request_option_id',
        'title',
        'description',
        'risk_category',
        'proposed_likelihood',
        'proposed_impact',
        'scoring_profile_id',
        'computed_score',
        'computed_rating',
        'affected_control_ids',
        'mitigations',
        'source_ids',
        'citation_status',
        'confidence_level',
        'confidence_reason',
        'ai_generated',
        'sort_order',
    ];

    protected $casts = [
        'proposed_likelihood' => 'integer',
        'proposed_impact' => 'integer',
        'computed_score' => 'decimal:2',
        'affected_control_ids' => 'array',
        'mitigations' => 'array',
        'source_ids' => 'array',
        'ai_generated' => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Findings under a locked final are immutable (ADR 0032 D3.4 / A2).
     *
     * One concession on CREATE: the locked row is written before its findings
     * are copied across, so a locked assessment with no findings yet may take
     * its first one. Once it holds a finding, nothing more can be added.
     */
    protected static function booted(): void
    {
        static::creating(function (self $finding): void {
            $assessmentId = (int) $finding->pra_assessment_id;
            $locked = PraAssessment::withoutGlobalScopes()->whereKey($assessmentId)->value('is_locked');
            if ($locked && self::withoutGlobalScopes()->where('pra_assessment_id', $assessmentId)->exists()) {
                throw new AssessmentIsLocked("PRA assessment {$assessmentId} is a locked final; findings cannot be added.");
            }
        });

        $guard = function (self $finding): void {
            $assessmentId = (int) ($finding->getOriginal('pra_assessment_id') ?? $finding->pra_assessment_id);
            $locked = PraAssessment::withoutGlobalScopes()->whereKey($assessmentId)->value('is_locked');
            if ($locked) {
                throw new AssessmentIsLocked("PRA finding {$finding->getKey()} belongs to a locked final assessment.");
            }
        };

        static::updating($guard);
        static::deleting($guard);
    }

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(PraAssessment::class, 'pra_assessment_id');
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(PraRequestOption::class, 'pra_request_option_id');
    }

    public function scoringProfile(): BelongsTo
    {
        return $this->belongsTo(ScoringProfile::class, 'scoring_profile_id');
    }
}
