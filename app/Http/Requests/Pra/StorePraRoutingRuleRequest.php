<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePraRoutingRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administer', \App\Models\Pra\PraRequest::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $orgId = (int) $this->user()->organization_id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'request_type' => ['nullable', Rule::in(array_keys(config('pra.request_types', [])))],
            'business_unit_id' => ['nullable', 'integer', Rule::exists('business_units', 'id')->where('organization_id', $orgId)],
            'assignee_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('organization_id', $orgId)],
            'assignee_role' => ['nullable', 'string', 'max:100'],
            'priority' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'is_active' => ['boolean'],
        ];
    }
}
