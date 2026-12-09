<?php

namespace App\Models\Pra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraStageEvent extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_stage_events';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'stage',
        'entered_at',
        'left_at',
        'elapsed_seconds',
        'actor_id',
        'reason_code',
        'notes',
    ];

    protected $casts = [
        'entered_at' => 'datetime',
        'left_at' => 'datetime',
        'elapsed_seconds' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }
}
