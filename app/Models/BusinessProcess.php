<?php

namespace App\Models;

use App\Models\Concerns\HasObjectIdentity;
use App\Models\Rcsa\RcsaRegisterRisk;
use App\Support\MorphTypes;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class BusinessProcess extends Model
{
    use BelongsToOrganization, HasFactory, HasObjectIdentity, SoftDeletes;

    /** @var list<string> */
    public const CRITICALITIES = ['critical', 'high', 'medium', 'low'];

    /** @var list<string> */
    public const FREQUENCIES = ['continuous', 'daily', 'weekly', 'monthly', 'quarterly', 'annual', 'event_driven'];

    /** @var list<string> */
    public const STATUSES = ['draft', 'active', 'under_review', 'inactive'];

    protected $table = 'business_processes';

    protected $fillable = [
        'organization_id',
        'business_unit_id',
        'process_group_id',
        'parent_id',
        'code',
        'apqc_code',
        'name',
        'description',
        'objectives',
        'regulatory_relevance',
        'key_systems',
        'third_party_dependencies',
        'owner_id',
        'risk_owner_id',
        'criticality',
        'frequency',
        'is_active',
        'status',
        'current_version',
        'effective_date',
        'last_review_date',
        'next_review_date',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'current_version' => 'integer',
        'key_systems' => 'array',
        'third_party_dependencies' => 'array',
        'effective_date' => 'date',
        'last_review_date' => 'date',
        'next_review_date' => 'date',
    ];

    protected static function boot(): void
    {
        parent::boot();

        static::creating(function (self $model) {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Relationships */
    /* ------------------------------------------------------------------ */

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<BusinessUnit, $this> */
    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    /** @return BelongsTo<ProcessGroup, $this> */
    public function processGroup(): BelongsTo
    {
        return $this->belongsTo(ProcessGroup::class, 'process_group_id');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function riskOwner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'risk_owner_id');
    }

    /** @return HasMany<ProcessActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(ProcessActivity::class, 'business_process_id')
            ->orderBy('sequence')
            ->orderBy('code');
    }

    /** @return HasMany<BusinessProcessVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(BusinessProcessVersion::class, 'business_process_id')
            ->orderByDesc('version_number');
    }

    /** @return BelongsToMany<BusinessUnit, $this> */
    public function supportingBusinessUnits(): BelongsToMany
    {
        return $this->belongsToMany(BusinessUnit::class, 'process_business_unit', 'business_process_id', 'business_unit_id')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    /** @return BelongsToMany<self, $this> */
    public function upstreamProcesses(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'process_dependencies', 'business_process_id', 'related_process_id')
            ->wherePivot('direction', 'upstream')
            ->withPivot(['organization_id', 'direction'])
            ->withTimestamps();
    }

    /** @return BelongsToMany<self, $this> */
    public function downstreamProcesses(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'process_dependencies', 'business_process_id', 'related_process_id')
            ->wherePivot('direction', 'downstream')
            ->withPivot(['organization_id', 'direction'])
            ->withTimestamps();
    }

    /** @return HasMany<Risk, $this> */
    public function risks(): HasMany
    {
        return $this->hasMany(Risk::class, 'process_id');
    }

    /**
     * Canonical M:N Risk <-> Process mappings (risk_process_mappings).
     *
     * @return BelongsToMany<Risk, $this>
     */
    public function mappedRisks(): BelongsToMany
    {
        return $this->belongsToMany(Risk::class, 'risk_process_mappings', 'business_process_id', 'risk_id')
            ->withPivot(['organization_id', 'process_activity_id', 'is_primary'])
            ->withTimestamps();
    }

    /**
     * Canonical M:N Control <-> Process mappings (control_process_mappings).
     *
     * @return BelongsToMany<Control, $this>
     */
    public function controls(): BelongsToMany
    {
        return $this->belongsToMany(Control::class, 'control_process_mappings', 'business_process_id', 'control_id')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    /**
     * Canonical M:N KRI <-> Process mappings (kri_process_mappings).
     *
     * @return BelongsToMany<KeyRiskIndicator, $this>
     */
    public function kris(): BelongsToMany
    {
        return $this->belongsToMany(KeyRiskIndicator::class, 'kri_process_mappings', 'business_process_id', 'kri_id')
            ->withPivot('organization_id')
            ->withTimestamps();
    }

    /** @return HasMany<RcsaRegisterRisk, $this> */
    public function rcsaRisks(): HasMany
    {
        return $this->hasMany(RcsaRegisterRisk::class, 'process_id');
    }

    /** @return HasMany<LossEvent, $this> */
    public function lossEvents(): HasMany
    {
        return $this->hasMany(LossEvent::class, 'process_id');
    }

    /** @return HasMany<Incident, $this> */
    public function incidents(): HasMany
    {
        return $this->hasMany(Incident::class, 'process_id');
    }

    /** @return BelongsToMany<Entity, $this> */
    public function entities(): BelongsToMany
    {
        return $this->belongsToMany(Entity::class, 'entity_business_process', 'business_process_id', 'entity_id')
            ->withPivot(['organization_id', 'is_primary', 'attached_by', 'attached_at', 'created_at']);
    }

    /**
     * The process this one is a sub-process of.
     *
     * Added by the RCSA rewrite, whose workbook has separate Process and
     * Sub-Process columns (C and D). A NULL parent is a top-level process,
     * which is every row that existed before that migration — nothing about
     * the risk register's use of this table changes.
     *
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    /** @return HasMany<self, $this> */
    public function subProcesses(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('name');
    }

    /** @return HasMany<RiskAuditTrail, $this> */
    public function auditTrail(): HasMany
    {
        return $this->hasMany(RiskAuditTrail::class, 'entity_id')
            ->whereIn('entity_type', MorphTypes::spellingsFor($this->getMorphClass()));
    }

    /**
     * Top-level processes only.
     *
     * @param  Builder<self>  $query
     */
    public function scopeTopLevel($query): void
    {
        $query->whereNull('parent_id');
    }

    /**
     * Active processes only.
     *
     * @param  Builder<self>  $query
     */
    public function scopeActive($query): void
    {
        $query->where('is_active', true);
    }
}
