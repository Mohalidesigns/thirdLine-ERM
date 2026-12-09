<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * Governed threshold change request for a KeyRiskIndicator with Maker-Checker SoD.
 */
class KriThresholdChangeRequest extends Model
{
    use BelongsToOrganization;

    protected $table = 'kri_threshold_change_requests';

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'organization_id',
        'kri_id',
        'direction',
        'old_green_threshold',
        'old_red_threshold',
        'new_green_threshold',
        'new_red_threshold',
        'change_reason',
        'status',
        'requested_by',
        'requested_at',
        'decided_by',
        'decided_at',
        'decision_notes',
    ];

    protected $casts = [
        'old_green_threshold' => 'float',
        'old_red_threshold' => 'float',
        'new_green_threshold' => 'float',
        'new_red_threshold' => 'float',
        'requested_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    /** @return BelongsTo<KeyRiskIndicator, $this> */
    public function kri(): BelongsTo
    {
        return $this->belongsTo(KeyRiskIndicator::class, 'kri_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }
}
