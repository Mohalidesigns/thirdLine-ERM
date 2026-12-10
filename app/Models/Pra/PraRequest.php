<?php

namespace App\Models\Pra;

use App\Models\BusinessUnit;
use App\Models\RiskCategory;
use App\Models\ScoringProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraRequest extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $table = 'pra_requests';

    protected $fillable = [
        'uuid',
        'organization_id',
        'reference_code',
        'title',
        'request_type',
        'business_unit_id',
        'department_name',
        'requester_id',
        'status',
        'urgency',
        'risk_category_id',
        'scoring_profile_id',
        'current_process',
        'proposed_process',
        'justification',
        'impact_summary',
        'comments',
        'custom_attributes',
        'affected_applications',
        'parent_request_id',
        'submitted_at',
        'withdrawn_at',
        'sla_started_at',
        'sla_due_at',
        'sla_paused_at',
        'sla_paused_seconds',
        'sla_breached_at',
        'finalised_at',
        'published_at',
        'post_launch_review_due_at',
        'post_launch_reviewed_at',
        'post_launch_review_outcome',
        'post_launch_review_notes',
        'closed_at',
        'overall_rating',
        'recommendation',
    ];

    protected $casts = [
        'impact_summary' => 'array',
        'custom_attributes' => 'array',
        'affected_applications' => 'array',
        'submitted_at' => 'datetime',
        'withdrawn_at' => 'datetime',
        'sla_started_at' => 'datetime',
        'sla_due_at' => 'datetime',
        'sla_paused_at' => 'datetime',
        'sla_paused_seconds' => 'integer',
        'sla_breached_at' => 'datetime',
        'finalised_at' => 'datetime',
        'published_at' => 'datetime',
        'post_launch_review_due_at' => 'date',
        'post_launch_reviewed_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /** @return BelongsTo<BusinessUnit, $this> */
    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'business_unit_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parentRequest(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_request_id');
    }

    /** @return HasMany<self, $this> */
    public function resubmissions(): HasMany
    {
        return $this->hasMany(self::class, 'parent_request_id')->orderBy('created_at');
    }

    /** @return HasMany<PraRequestOption, $this> */
    public function options(): HasMany
    {
        return $this->hasMany(PraRequestOption::class, 'pra_request_id')->orderBy('sort_order');
    }

    /** @return HasMany<PraDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(PraDocument::class, 'pra_request_id');
    }

    /** @return HasMany<PraRequestAnalyst, $this> */
    public function analysts(): HasMany
    {
        return $this->hasMany(PraRequestAnalyst::class, 'pra_request_id');
    }

    /** @return HasMany<PraStageEvent, $this> */
    public function stageEvents(): HasMany
    {
        return $this->hasMany(PraStageEvent::class, 'pra_request_id')->orderBy('entered_at');
    }

    /** @return HasMany<PraConsideration, $this> */
    public function considerations(): HasMany
    {
        return $this->hasMany(PraConsideration::class, 'pra_request_id')->latest();
    }

    /** @return HasMany<PraComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(PraComment::class, 'pra_request_id')->orderBy('created_at');
    }

    /** @return BelongsTo<RiskCategory, $this> */
    public function riskCategory(): BelongsTo
    {
        return $this->belongsTo(RiskCategory::class, 'risk_category_id');
    }

    /** @return BelongsTo<ScoringProfile, $this> */
    public function scoringProfile(): BelongsTo
    {
        return $this->belongsTo(ScoringProfile::class, 'scoring_profile_id');
    }

    /** @return HasMany<PraAssessment, $this> */
    public function assessments(): HasMany
    {
        return $this->hasMany(PraAssessment::class, 'pra_request_id')->orderBy('version_number');
    }

    /** @return HasMany<PraAiRun, $this> */
    public function aiRuns(): HasMany
    {
        return $this->hasMany(PraAiRun::class, 'pra_request_id')->latest();
    }

    /** @return HasMany<PraFeedback, $this> */
    public function feedback(): HasMany
    {
        return $this->hasMany(PraFeedback::class, 'pra_request_id')->latest();
    }

    /** @return HasMany<PraCondition, $this> */
    public function conditions(): HasMany
    {
        return $this->hasMany(PraCondition::class, 'pra_request_id')->latest();
    }

    /** @return HasMany<PraSignature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(PraSignature::class, 'pra_request_id')->orderBy('signed_at');
    }

    /**
     * ERM-13.03 / ERM-13.49: Drafts are visible only to the requester; submitted
     * requests are visible to the requester (and risk team / configured roles).
     */
    public function scopeVisibleToRequester(Builder $query, User $user): Builder
    {
        return $query->where('requester_id', $user->id);
    }
}
