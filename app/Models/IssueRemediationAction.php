<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class IssueRemediationAction extends Model
{
    use HasFactory;

    protected $fillable = [
        'issue_id',
        'action_number',
        'description',
        'owner_id',
        'department',
        'priority',
        'target_date',
        'actual_close_date',
        'completed_by',
        'status',
        'approval_status',
        'proposed_by',
        'approved_by',
        'approved_at',
        'approval_notes',
        'completion_notes',
        'evidence_refs',
        'verified_by',
        'verified_at',
        'verification_notes',
    ];

    protected $casts = [
        'evidence_refs' => 'array',
        'target_date' => 'date',
        'actual_close_date' => 'date',
        'approved_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    /* ------------------------------------------------------------------ */
    /*  Relationships */
    /* ------------------------------------------------------------------ */

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Issue, $this> */
    public function issue(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Issue::class);
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function owner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function assignee(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->owner();
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function completedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function verifiedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function proposedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'proposed_by');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<User, $this> */
    public function approvedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<IssueActionTask, $this> */
    public function tasks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(IssueActionTask::class, 'issue_remediation_action_id');
    }

    public function isApproved(): bool
    {
        return $this->approval_status === 'approved' && $this->approved_at !== null;
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null && $this->verified_by !== null;
    }
}
