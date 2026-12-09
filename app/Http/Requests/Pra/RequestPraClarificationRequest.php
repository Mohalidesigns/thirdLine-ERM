<?php

namespace App\Http\Requests\Pra;

use App\Support\Pra\PraReasonCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The risk team asks the requester a question (ERM-13.14). A reason code is required (ADR 0032 D5). */
class RequestPraClarificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('review', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:5000'],
            'reason_code' => ['required', 'string', Rule::in(PraReasonCodes::codes('clarification'))],
        ];
    }
}
