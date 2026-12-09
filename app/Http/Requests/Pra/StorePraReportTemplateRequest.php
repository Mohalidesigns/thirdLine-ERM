<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;

class StorePraReportTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administer', \App\Models\Pra\PraRequest::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'sections' => ['required', 'array', 'min:1'],
            'sections.*' => ['required', 'string', 'max:120'],
            'is_default' => ['boolean'],
        ];
    }
}
