<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraCondition extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_conditions';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'title',
        'description',
        'owner_id',
        'due_date',
        'status',
        'raised_by',
        'closed_at',
        'closed_by',
        'closure_note',
    ];

    protected $casts = [
        'due_date' => 'date',
        'closed_at' => 'datetime',
    ];

    public const STATUS_OPEN = 'open';

    public const STATUS_SATISFIED = 'satisfied';

    public const STATUS_WAIVED = 'waived';

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
