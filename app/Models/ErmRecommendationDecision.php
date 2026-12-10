<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

/**
 * Audit-backed human decision on an ERM recommendation (control, KRI, or risk).
 *
 * Recommendations are never auto-activated; every accept/reject requires an
 * explicit human actor and is persisted here alongside a RiskAuditTrail entry
 * on the parent morph-mapped subject.
 */
class ErmRecommendationDecision extends Model
{
    use BelongsToOrganization;

    public const TYPE_CONTROL = 'control';

    public const TYPE_KRI = 'kri';

    public const TYPE_RISK = 'risk';

    public const SOURCE_RISK_LIBRARY = 'risk_library';

    public const SOURCE_PROCESS_GRAPH = 'process_graph';

    public const SOURCE_CONTROL_LIBRARY = 'control_library';

    public const SOURCE_KRI_CATALOG = 'kri_catalog';

    public const SOURCE_TAXONOMY = 'taxonomy';

    public const SOURCE_AI = 'ai';

    public const DECISION_ACCEPTED = 'accepted';

    public const DECISION_REJECTED = 'rejected';

    protected $table = 'erm_recommendation_decisions';

    protected $fillable = [
        'organization_id',
        'subject_type',
        'subject_id',
        'recommendation_type',
        'source',
        'suggestion_key',
        'title',
        'payload',
        'decision',
        'decision_notes',
        'decided_by',
        'decided_at',
        'linked_entity_type',
        'linked_entity_id',
    ];

    protected $casts = [
        'payload' => 'array',
        'decided_at' => 'datetime',
    ];

    /** @return MorphTo<\Illuminate\Database\Eloquent\Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
