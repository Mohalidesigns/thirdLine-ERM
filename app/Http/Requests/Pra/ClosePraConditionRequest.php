<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Close an approval condition as satisfied or waived, with a note (defect 26, ERM-13.44). */
class ClosePraConditionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageConditions', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['satisfied', 'waived'])],
            'closure_note' => ['required', 'string', 'max:2000'],
        ];
    }
}
