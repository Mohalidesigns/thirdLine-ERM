<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePostLaunchReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('recordPostLaunchReview', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', Rule::in(['conditions_met', 'residual_risk_acceptable', 'follow_up_required'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
