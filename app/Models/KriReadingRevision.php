<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * Append-only immutable KRI reading revision ledger.
 *
 * Historical values, bands, periods, and lineage cannot be mutated in place;
 * corrections must append a new revision with supersedes_revision_id and
 * correction_reason while marking the prior revision is_superseded = true.
 */
class KriReadingRevision extends Model
{
    use BelongsToOrganization;

    protected $table = 'kri_reading_revisions';

    public const VALIDATION_PENDING = 'pending';

    public const VALIDATION_VALIDATED = 'validated';

    public const VALIDATION_REJECTED = 'rejected';

    private const IMMUTABLE_FIELDS = [
        'organization_id',
        'kri_id',
        'period_id',
        'revision_number',
        'supersedes_revision_id',
        'value',
        'rag_band',
        'entered_by',
        'entered_at',
        'correction_reason',
    ];

    protected $fillable = [
        'organization_id',
        'kri_id',
        'measure_value_id',
        'period_id',
        'revision_number',
        'supersedes_revision_id',
        'is_superseded',
        'validation_status',
        'validated_by',
        'validated_at',
        'validation_notes',
        'value',
        'rag_band',
        'data_source',
        'evidence_ref',
        'notes',
        'correction_reason',
        'entered_by',
        'entered_at',
    ];

    protected $casts = [
        'revision_number' => 'integer',
        'is_superseded' => 'boolean',
        'value' => 'decimal:6',
        'entered_at' => 'datetime',
        'validated_at' => 'datetime',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::updating(function (self $model): void {
            foreach (self::IMMUTABLE_FIELDS as $field) {
                if ($model->isDirty($field)) {
                    throw new RuntimeException(
                        "KRI reading revision #{$model->getKey()} is immutable: field '{$field}' cannot be modified. "
                        .'Record a superseding correction instead.'
                    );
                }
            }
        });

        static::deleting(function (self $model): void {
            throw new RuntimeException(
                "KRI reading revision #{$model->getKey()} is append-only and cannot be deleted."
            );
        });
    }

    /** @return BelongsTo<KeyRiskIndicator, $this> */
    public function kri(): BelongsTo
    {
        return $this->belongsTo(KeyRiskIndicator::class, 'kri_id');
    }

    /** @return BelongsTo<MeasureValue, $this> */
    public function measureValue(): BelongsTo
    {
        return $this->belongsTo(MeasureValue::class, 'measure_value_id');
    }

    /** @return BelongsTo<Period, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(Period::class, 'period_id');
    }

    /** @return BelongsTo<KriReadingRevision, $this> */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_revision_id');
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function validatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validated_by');
    }

    public function isPendingValidation(): bool
    {
        return ($this->validation_status ?? self::VALIDATION_PENDING) === self::VALIDATION_PENDING;
    }
}
