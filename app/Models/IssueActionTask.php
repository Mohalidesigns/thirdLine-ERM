<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Phase E (#36): Structured milestone/task under an IssueRemediationAction.
 */
class IssueActionTask extends Model
{
    use HasFactory;

    public const STATUSES = ['pending', 'in_progress', 'completed'];

    protected $fillable = [
        'issue_remediation_action_id',
        'title',
        'milestone_label',
        'responsible_user_id',
        'due_date',
        'status',
        'completed_at',
        'completed_by',
        'completion_notes',
    ];

    protected $casts = [
        'due_date' => 'date',
        'completed_at' => 'datetime',
    ];

    public function remediationAction()
    {
        return $this->belongsTo(IssueRemediationAction::class, 'issue_remediation_action_id');
    }

    public function responsibleUser()
    {
        return $this->belongsTo(User::class, 'responsible_user_id');
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'completed_by');
    }
}
