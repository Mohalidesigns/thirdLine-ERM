<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LinkPraLibraryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $orgId = (int) $this->user()->organization_id;

        return [
            'object_ids' => ['required', 'array', 'min:1'],
            'object_ids.*' => ['integer', Rule::exists('objects', 'id')->where('organization_id', $orgId)],
        ];
    }
}
