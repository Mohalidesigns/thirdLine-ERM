<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraFeedback extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_feedback';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'pra_assessment_id',
        'pra_ai_run_id',
        'user_id',
        'rating',
        'thumbs',
        'comment',
    ];

    protected $casts = [
        'rating' => 'integer',
    ];

    public function assessment(): BelongsTo
    {
        return $this->belongsTo(PraAssessment::class, 'pra_assessment_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
