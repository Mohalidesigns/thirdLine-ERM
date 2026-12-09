<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePraConsiderationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'consideration_type' => ['required', Rule::in(['regulatory', 'control', 'prior_assessment', 'technical', 'operational', 'other'])],
            'title' => ['required', 'string', 'max:255'],
            'notes' => ['required', 'string'],
            'visible_to_requester' => ['boolean'],
        ];
    }
}
