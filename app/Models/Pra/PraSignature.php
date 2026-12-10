<?php

namespace App\Models\Pra;

use App\Models\AuditTrailIsAppendOnly;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * One in-app checkbox attestation per approving decision (ADR 0032 D3).
 *
 * Immutable at the model level: there is no `updated_at`, and an update or a
 * delete through Eloquent throws. Known, accepted limit: a raw query-builder
 * write bypasses the guard, exactly as it does for the BCMS audit trail.
 */
class PraSignature extends Model
{
    use BelongsToOrganization;

    public const UPDATED_AT = null;

    protected $table = 'pra_signatures';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'pra_assessment_id',
        'assessment_version_number',
        'workflow_task_id',
        'approval_level',
        'approval_level_name',
        'decision',
        'signer_id',
        'signer_name_snapshot',
        'signer_role_snapshot',
        'statement',
        'signed_at',
    ];

    protected $casts = [
        'assessment_version_number' => 'integer',
        'signed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $row): void {
            throw new AuditTrailIsAppendOnly("pra_signatures row {$row->getKey()} cannot be updated: attestations are append-only.");
        });

        static::deleting(function (self $row): void {
            throw new AuditTrailIsAppendOnly("pra_signatures row {$row->getKey()} cannot be deleted: attestations are append-only.");
        });
    }

    /** @return BelongsTo<PraRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    /** @return BelongsTo<PraAssessment, $this> */
    public function assessment(): BelongsTo
    {
        return $this->belongsTo(PraAssessment::class, 'pra_assessment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_id');
    }
}
