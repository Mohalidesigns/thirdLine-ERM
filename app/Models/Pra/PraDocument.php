<?php

namespace App\Models\Pra;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use ThirdLine\Platform\Tenancy\BelongsToOrganization;

class PraDocument extends Model
{
    use BelongsToOrganization;

    protected $table = 'pra_documents';

    protected $fillable = [
        'organization_id',
        'pra_request_id',
        'uploaded_by',
        'source',
        'original_filename',
        'storage_path',
        'mime_type',
        'file_size_bytes',
        'extracted_text',
        'extraction_status',
    ];

    protected $casts = [
        'file_size_bytes' => 'integer',
    ];

    public function request(): BelongsTo
    {
        return $this->belongsTo(PraRequest::class, 'pra_request_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
