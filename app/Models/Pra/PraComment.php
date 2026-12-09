<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraComment extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_comments';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'author_id',
        'parent_comment_id',
        'thread_type',
        'body',
        'visible_to_requester',
    ];

    protected $casts = [
        'visible_to_requester' => 'boolean',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
