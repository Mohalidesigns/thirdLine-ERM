<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class ProcessActivity extends Model
{
    use BelongsToOrganization, HasFactory, SoftDeletes;

    /** @var list<string> */
    public const STATUSES = ['active', 'inactive'];

    protected $table = 'process_activities';

    protected $fillable = [
        'organization_id',
        'business_process_id',
        'code',
        'name',
        'description',
        'owner_id',
        'sequence',
        'inputs',
        'outputs',
        'systems_used',
        'status',
    ];

    protected $casts = [
        'sequence' => 'integer',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<BusinessProcess, $this> */
    public function businessProcess(): BelongsTo
    {
        return $this->belongsTo(BusinessProcess::class, 'business_process_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }
}
