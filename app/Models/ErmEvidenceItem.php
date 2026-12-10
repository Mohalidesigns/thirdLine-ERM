<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * Unified polymorphic evidence record for ERM entities (Risk, Control, KRI,
 * BusinessProcess, Issue, LossEvent, Incident).
 */
class ErmEvidenceItem extends Model
{
    use BelongsToOrganization, SoftDeletes;

    protected $table = 'erm_evidence_items';

    protected $fillable = [
        'organization_id',
        'evidenceable_type',
        'evidenceable_id',
        'title',
        'category',
        'file_name',
        'file_path',
        'disk',
        'mime_type',
        'file_size',
        'checksum_sha256',
        'notes',
        'uploaded_by',
        'verified_by',
        'verified_at',
    ];

    protected $casts = [
        'file_size' => 'integer',
        'verified_at' => 'datetime',
    ];

    /** @return MorphTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function evidenceable(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
