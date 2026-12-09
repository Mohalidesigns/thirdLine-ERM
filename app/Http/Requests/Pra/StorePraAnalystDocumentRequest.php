<?php

namespace App\Http\Requests\Pra;

use App\Services\FileUploadService;
use Illuminate\Foundation\Http\FormRequest;

class StorePraAnalystDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'document' => app(FileUploadService::class)->rules(FileUploadService::PROFILE_PRA_DOCUMENT, true),
        ];
    }
}
