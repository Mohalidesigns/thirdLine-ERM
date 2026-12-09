<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePraIntakeFieldRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administer', \App\Models\Pra\PraRequest::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/'],
            'label' => ['required', 'string', 'max:120'],
            'data_type' => ['required', Rule::in(['text', 'textarea', 'enum', 'number', 'boolean', 'date'])],
            'is_required' => ['boolean'],
            'enum_options' => ['nullable', 'array'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }
}
