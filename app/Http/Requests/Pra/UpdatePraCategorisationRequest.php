<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePraCategorisationRequest extends FormRequest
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
            'risk_category_id' => ['nullable', 'integer', Rule::exists('risk_categories', 'id')->where('organization_id', $orgId)],
            'scoring_profile_id' => ['nullable', 'integer', Rule::exists('scoring_profiles', 'id')->where('organization_id', $orgId)],
        ];
    }
}
