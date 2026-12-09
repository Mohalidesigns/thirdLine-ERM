<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraAiRun extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_ai_runs';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'triggered_by',
        'prompt_key',
        'prompt_version',
        'model',
        'endpoint_profile',
        'prompt_tokens',
        'completion_tokens',
        'total_tokens',
        'duration_ms',
        'input_digest',
        'context_manifest',
        'outcome',
        'refusal_reason',
        'raw_response_json',
        'created_at',
    ];

    protected $casts = [
        'prompt_tokens' => 'integer',
        'completion_tokens' => 'integer',
        'total_tokens' => 'integer',
        'duration_ms' => 'integer',
        'context_manifest' => 'array',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    public function triggerer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'triggered_by');
    }
}
