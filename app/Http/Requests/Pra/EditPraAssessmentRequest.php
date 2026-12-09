<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EditPraAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('editAssessment', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'overall_rating' => ['nullable', 'string', 'max:30'],
            'recommendation' => ['nullable', Rule::in(['proceed', 'proceed_with_conditions', 'escalate'])],
            'recommendation_rationale' => ['nullable', 'string'],
            'report_sections' => ['nullable', 'array'],
            'findings' => ['nullable', 'array'],
            'findings.*.title' => ['required_with:findings.*', 'string', 'max:255'],
            'findings.*.description' => ['nullable', 'string'],
            'findings.*.risk_category' => ['nullable', 'string', 'max:100'],
            'findings.*.proposed_likelihood' => ['nullable', 'integer', 'min:1', 'max:10'],
            'findings.*.proposed_impact' => ['nullable', 'integer', 'min:1', 'max:10'],
        ];
    }
}
