<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraAssessment extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_assessments';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'version_number',
        'version_type',
        'parent_version_id',
        'created_by',
        'pra_ai_run_id',
        'overall_rating',
        'recommendation',
        'recommendation_rationale',
        'confidence_level',
        'confidence_reason',
        'assumptions',
        'report_sections',
        'option_comparisons',
        'is_locked',
        'finalised_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'assumptions' => 'array',
        'report_sections' => 'array',
        'option_comparisons' => 'array',
        'is_locked' => 'boolean',
        'finalised_at' => 'datetime',
    ];

    /**
     * A locked final is immutable (ADR 0032 D3.4 / A2): a later download is
     * re-rendered, and it is faithful to what was attested only if its source
     * cannot change.
     */
    protected static function booted(): void
    {
        static::updating(function (self $model): void {
            if ($model->getOriginal('is_locked')) {
                throw new AssessmentIsLocked("PRA assessment {$model->getKey()} is a locked final and cannot be changed.");
            }
        });

        static::deleting(function (self $model): void {
            if ($model->getOriginal('is_locked')) {
                throw new AssessmentIsLocked("PRA assessment {$model->getKey()} is a locked final and cannot be deleted.");
            }
        });
    }

    /** @return BelongsTo<PraRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    /** @return BelongsTo<self, $this> */
    public function parentVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_version_id');
    }

    /** @return BelongsTo<PraAiRun, $this> */
    public function aiRun(): BelongsTo
    {
        return $this->belongsTo(PraAiRun::class, 'pra_ai_run_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<PraFinding, $this> */
    public function findings(): HasMany
    {
        return $this->hasMany(PraFinding::class, 'pra_assessment_id')->orderBy('sort_order');
    }
}
