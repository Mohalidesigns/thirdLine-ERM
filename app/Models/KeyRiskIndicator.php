<?php

namespace App\Models;

use App\Models\Concerns\HasObjectIdentity;
use App\Models\Concerns\ScopedToGraph;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * The columns 2026_02_22_200038_align_schema_with_controllers adds through its
 * own addColumns() helper. Larastan reads schema from Schema::create/table
 * calls it can see statically, so a column added in a loop is invisible to it
 * and every read of one is reported as an undefined property.
 *
 * @property string|null $kri_name
 * @property string|null $measurement_unit
 * @property string|null $direction
 * @property float|null $target_value
 * @property int|null $kri_owner_id
 * @property int|null $risk_id
 * @property int|null $entity_id
 * @property bool $is_active
 * @property \Illuminate\Support\Carbon|null $last_measurement_date
 * @property int|null $business_unit_id
 */
class KeyRiskIndicator extends Model
{
    use BelongsToOrganization, HasFactory, HasObjectIdentity, ScopedToGraph, SoftDeletes;

    protected $table = 'key_risk_indicators';

    /**
     * How often a reading is expected, from KriController's inline
     * `in:daily,weekly,monthly,quarterly` rule (migration Phase 4.1).
     * `semi_annually` is the bank KRI library's "Bi-annual", spelt the way
     * KriMeasureBridge::periodTypeFor() already maps it onto a half-year period.
     *
     * @var list<string>
     */
    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'quarterly', 'semi_annually'];

    /**
     * Which way is bad. The FORM's spelling, which the service maps onto the
     * `threshold_direction` column's `higher_worse` / `lower_worse`.
     *
     * @var list<string>
     */
    public const DIRECTIONS = ['higher_is_worse', 'lower_is_worse'];

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REJECTED = 'rejected';

    protected $fillable = [
        // Original migration columns
        'organization_id',
        'kri_code',
        'name',
        'description',
        'metric_formula',
        'data_source',
        'measurement_frequency',
        'unit_of_measure',
        'baseline_value',
        'green_threshold_min',
        'green_threshold_max',
        'amber_threshold_min',
        'amber_threshold_max',
        'red_threshold_min',
        'red_threshold_max',
        'threshold_direction',
        'current_value',
        'current_status',
        'trend_direction',
        'owner_id',
        'data_provider_id',
        'is_automated',
        'automation_config',
        'last_measurement_at',
        'created_by',
        // Alignment migration columns
        'risk_id',
        'is_active',
        'approval_status',
        'approved_by',
        'approved_at',
        'approval_notes',
        'lifecycle_status',
        'kri_name',
        'measurement_unit',
        'direction',
        'target_value',
        'kri_owner_id',
        'last_measurement_date',
        // ADR 0026 section 1: the department the KRI is reported by.
        'business_unit_id',
    ];

    protected $casts = [
        'automation_config' => 'array',
        'is_automated' => 'boolean',
        'last_measurement_at' => 'datetime',
        'last_measurement_date' => 'date',
        'is_active' => 'boolean',
        'approved_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Relationships */
    /* ------------------------------------------------------------------ */

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function entity()
    {
        return $this->belongsTo(Entity::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<BusinessUnit, $this> */
    public function businessUnit(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function dataProvider(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'data_provider_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function approver(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function measurements()
    {
        return $this->hasMany(KriMeasurement::class, 'kri_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<KriReadingRevision, $this> */
    public function readingRevisions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KriReadingRevision::class, 'kri_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<KriThresholdChangeRequest, $this> */
    public function thresholdChangeRequests(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(KriThresholdChangeRequest::class, 'kri_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Risk, $this, RiskKriMapping> */
    public function risks(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Risk::class, 'risk_kri_mapping', 'kri_id', 'risk_id')
            ->using(RiskKriMapping::class)
            ->withPivot('correlation_type')
            ->withTimestamps();
    }

    /**
     * Canonical M:N KRI <-> Process mappings (kri_process_mappings).
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<BusinessProcess, $this>
     */
    public function processes(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(BusinessProcess::class, 'kri_process_mappings', 'kri_id', 'business_process_id')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    /**
     * Canonical M:N KRI <-> Control mappings (kri_control_mappings).
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Control, $this>
     */
    public function controls(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Control::class, 'kri_control_mappings', 'kri_id', 'control_id')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    /**
     * Single risk relationship for backward compatibility.
     * The KRI model supports both:
     * - belongsToMany(Risk) via risk_kri_mapping table (correct, many-to-many)
     * - belongsTo(Risk, 'risk_id') for direct single assignment (kept for backward compatibility)
     * Controllers may still use this single relationship; prefer risks() for new code.
     */
    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Risk, $this> */
    public function risk(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Risk::class, 'risk_id');
    }

    public function kriOwner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function latestMeasurement()
    {
        return $this->hasOne(KriMeasurement::class, 'kri_id')->latestOfMany('measurement_date');
    }

    /* ------------------------------------------------------------------ */
    /*  Form-facing accessors */
    /* ------------------------------------------------------------------ */

    /**
     * WP-05 TASK 2 — the single threshold values the form posts.
     *
     * The table stores a min and a max per band; the form collects one number
     * per band and KriController fans it out according to `direction`. These
     * accessors fold it back, so the edit form is prefilled with the number
     * the user originally typed rather than blank.
     *
     * Which end holds it depends on the direction, which is the whole reason
     * the controller has to fan it out in the first place: on a
     * higher-is-worse indicator green is a ceiling, on a lower-is-worse one it
     * is a floor.
     */
    public function getGreenThresholdAttribute(): ?float
    {
        return $this->thresholdEdge('green');
    }

    public function getAmberThresholdAttribute(): ?float
    {
        // Amber's outer edge is the red boundary at both directions; its inner
        // edge is green's. The form's single "amber" number is the red one.
        return $this->thresholdEdge('red');
    }

    public function getRedThresholdAttribute(): ?float
    {
        return $this->thresholdEdge('red');
    }

    private function thresholdEdge(string $band): ?float
    {
        $column = $this->threshold_direction === 'lower_worse'
            ? "{$band}_threshold_min"
            : "{$band}_threshold_max";

        // red_threshold on a higher-is-worse indicator is the point at which
        // red STARTS, which is its minimum, not its maximum.
        if ($band === 'red') {
            $column = $this->threshold_direction === 'lower_worse'
                ? 'red_threshold_max'
                : 'red_threshold_min';
        }

        $value = $this->getAttributes()[$column] ?? null;

        return $value === null ? null : (float) $value;
    }

    /**
     * `formula` is what both the create and edit forms post; metric_formula is
     * the column. KriController maps one onto the other on the way in — this
     * maps it back on the way out.
     */
    public function getFormulaAttribute(): ?string
    {
        return $this->getAttributes()['metric_formula'] ?? null;
    }
}
