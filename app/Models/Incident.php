<?php

namespace App\Models;

use App\Models\Concerns\GeneratesReference;
use App\Models\Concerns\HasObjectIdentity;
use App\Models\Concerns\ScopedToGraph;
use App\Services\AuditTrailService;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class Incident extends Model
{
    use BelongsToOrganization, GeneratesReference, HasFactory, HasObjectIdentity, ScopedToGraph, SoftDeletes;

    public const TYPES = [
        'operational', 'security', 'cyber', 'fraud', 'compliance', 'data_breach',
        'health_safety', 'conduct', 'third_party', 'continuity', 'other',
    ];

    /** Basel II/III operational-risk event taxonomy (level 1). */
    public const BASEL_EVENT_TYPES = [
        'Internal Fraud', 'External Fraud', 'Employment Practices',
        'Clients Products & Business Practices', 'Damage to Physical Assets',
        'Business Disruption & System Failures', 'Execution Delivery & Process Mgmt',
    ];

    public const SEVERITIES = ['Low', 'Medium', 'High', 'Critical'];

    public const STATUSES = [
        'Reported', 'Triaged', 'Under Investigation', 'Contained',
        'Remediated', 'Closed', 'Reopened',
    ];

    public const OPEN_STATUSES = [
        'Reported', 'Triaged', 'Under Investigation', 'Contained', 'Remediated', 'Reopened',
    ];

    /** Guarded lifecycle transitions. Closed reopens rather than resurrecting. */
    public const TRANSITIONS = [
        'Reported' => ['Triaged', 'Closed'],
        'Triaged' => ['Under Investigation', 'Contained', 'Closed'],
        'Under Investigation' => ['Contained', 'Remediated', 'Closed'],
        'Contained' => ['Under Investigation', 'Remediated', 'Closed'],
        'Remediated' => ['Closed', 'Under Investigation'],
        'Closed' => ['Reopened'],
        'Reopened' => ['Under Investigation', 'Contained', 'Remediated', 'Closed'],
    ];

    protected $fillable = [
        'organization_id', 'incident_ref', 'title', 'description', 'description_rich',
        'incident_type', 'basel_event_type', 'severity', 'occurred_at', 'detected_at',
        'detection_method', 'reported_at', 'reported_by', 'business_unit_id', 'process_id',
        'process_activity_id', 'control_id', 'linked_loss_event_id', 'linked_issue_id',
        'status', 'gross_loss_minor', 'recovery_minor', 'net_loss_minor', 'currency',
        'near_miss', 'is_reportable', 'regulator_ids', 'notification_due_at', 'notified_at',
        'notification_reference', 'root_cause', 'root_cause_rich', 'root_cause_category',
        'contributing_factors', 'lessons_learned', 'lessons_learned_rich', 'owner_id',
        'investigator_id', 'closed_by', 'closed_at', 'control_failure_ids', 'risk_ids',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
        'detected_at' => 'datetime',
        'reported_at' => 'datetime',
        'notification_due_at' => 'datetime',
        'notified_at' => 'datetime',
        'closed_at' => 'datetime',
        'gross_loss_minor' => 'integer',
        'recovery_minor' => 'integer',
        'net_loss_minor' => 'integer',
        'near_miss' => 'boolean',
        'is_reportable' => 'boolean',
        'regulator_ids' => 'array',
        'contributing_factors' => 'array',
        'control_failure_ids' => 'array',
        'risk_ids' => 'array',
        'description_rich' => 'array',
        'root_cause_rich' => 'array',
        'lessons_learned_rich' => 'array',
    ];

    protected $appends = ['net_loss'];

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function investigator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'investigator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return BelongsTo<BusinessUnit, $this> */
    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class, 'business_unit_id');
    }

    /**
     * Compatibility alias for entity.
     *
     * @return BelongsTo<BusinessUnit, $this>
     */
    public function entity(): BelongsTo
    {
        return $this->businessUnit();
    }

    /** @return BelongsTo<BusinessProcess, $this> */
    public function process(): BelongsTo
    {
        return $this->belongsTo(BusinessProcess::class, 'process_id');
    }

    /** @return BelongsTo<ProcessActivity, $this> */
    public function processActivity(): BelongsTo
    {
        return $this->belongsTo(ProcessActivity::class, 'process_activity_id');
    }

    /** @return BelongsTo<Control, $this> */
    public function control(): BelongsTo
    {
        return $this->belongsTo(Control::class, 'control_id');
    }

    /** @return BelongsTo<LossEvent, $this> */
    public function linkedLossEvent(): BelongsTo
    {
        return $this->belongsTo(LossEvent::class, 'linked_loss_event_id');
    }

    /** @return BelongsTo<Issue, $this> */
    public function linkedIssue(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'linked_issue_id');
    }

    /** @return HasMany<IncidentAction, $this> */
    public function actions(): HasMany
    {
        return $this->hasMany(IncidentAction::class);
    }

    /** @return HasMany<IncidentTimelineEntry, $this> */
    public function timeline(): HasMany
    {
        return $this->hasMany(IncidentTimelineEntry::class)->orderBy('occurred_at');
    }

    /** @return HasMany<IncidentNotification, $this> */
    public function notifications(): HasMany
    {
        return $this->hasMany(IncidentNotification::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN_STATUSES);
    }

    public function scopeReportable(Builder $query): Builder
    {
        return $query->where('is_reportable', true);
    }

    /** Integer minor units plus an ISO-4217 code, never a float (R7). */
    public function netLossMoney(): ?Money
    {
        if (! $this->currency) {
            return null;
        }

        return Money::of((int) $this->net_loss_minor, $this->currency);
    }

    public function getNetLossAttribute(): ?array
    {
        return $this->netLossMoney()?->jsonSerialize();
    }

    /**
     * Mandatory actions the closure gate cares about.
     *
     * @return HasMany<IncidentAction, $this>
     */
    public function openMandatoryActions(): HasMany
    {
        return $this->actions()
            ->where('is_mandatory', true)
            ->whereNotIn('status', ['Completed', 'Verified', 'Cancelled']);
    }

    /** @return HasMany<IncidentNotification, $this> */
    public function outstandingNotifications(): HasMany
    {
        return $this->notifications()
            ->where('is_required', true)
            ->where('status', 'Pending');
    }

    /** The event key the notification resolver matches obligations on. */
    public function notificationEventAt(): ?CarbonInterface
    {
        return $this->detected_at ?? $this->occurred_at ?? $this->reported_at;
    }

    public function auditAction(string $action, ?array $before = null, ?array $after = null): void
    {
        AuditTrailService::record(
            $this,
            $action,
            null,
            $before ? json_encode($before) : null,
            $after ? json_encode($after) : null,
        );
    }
}
