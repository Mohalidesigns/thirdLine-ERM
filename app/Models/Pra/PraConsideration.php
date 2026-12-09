<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraConsideration extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_considerations';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'analyst_id',
        'consideration_type',
        'title',
        'notes',
        'visible_to_requester',
    ];

    protected $casts = [
        'visible_to_requester' => 'boolean',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    public function analyst(): BelongsTo
    {
        return $this->belongsTo(User::class, 'analyst_id');
    }
}
