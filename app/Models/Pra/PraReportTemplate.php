<?php

namespace App\Models\Pra;

use Illuminate\Database\Eloquent\Model;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraReportTemplate extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_report_templates';

    protected $fillable = [
        'organization_id',
        'name',
        'sections',
        'is_default',
        'is_active',
    ];

    protected $casts = [
        'sections' => 'array',
        'is_default' => 'boolean',
        'is_active' => 'boolean',
    ];
}
