<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AssignPraAnalystRequest extends FormRequest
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
            'analyst_id' => ['required', 'integer', Rule::exists('users', 'id')->where('organization_id', $orgId)],
            'role' => ['required', Rule::in(['primary', 'specialist'])],
        ];
    }
}
