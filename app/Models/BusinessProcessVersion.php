<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * Phase B — Immutable historical version snapshot of a BusinessProcess.
 *
 * Captures description, objectives, ownership, scope, criticality, status,
 * key systems, third-party dependencies, and process dependency links.
 */
class BusinessProcessVersion extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $table = 'business_process_versions';

    protected $fillable = [
        'organization_id',
        'business_process_id',
        'version_number',
        'change_summary',
        'changed_fields',
        'snapshot',
        'changed_by',
        'effective_from',
        'created_at',
    ];

    protected $casts = [
        'version_number' => 'integer',
        'changed_fields' => 'array',
        'snapshot' => 'array',
        'effective_from' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('BusinessProcessVersion snapshots are immutable and cannot be updated.');
        });
    }

    public function process(): BelongsTo
    {
        return $this->belongsTo(BusinessProcess::class, 'business_process_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
