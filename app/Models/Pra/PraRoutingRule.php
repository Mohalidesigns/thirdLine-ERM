<?php

namespace App\Models\Pra;

use App\Models\BusinessUnit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraRoutingRule extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_routing_rules';

    protected $fillable = [
        'organization_id',
        'name',
        'request_type',
        'business_unit_id',
        'assignee_user_id',
        'assignee_role',
        'priority',
        'is_active',
    ];

    protected $casts = [
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'business_unit_id');
    }

    public function assigneeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_user_id');
    }
}
