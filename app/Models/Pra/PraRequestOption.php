<?php

namespace App\Models\Pra;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraRequestOption extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_request_options';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'option_code',
        'title',
        'description',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }
}
