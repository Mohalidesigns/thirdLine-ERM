<?php

namespace App\Http\Requests\Pra;

use App\Support\Pra\PraReasonCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A requester withdraws a submitted request (ERM-13.10). A reason code is required (ADR 0032 D5). */
class WithdrawPraRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('withdraw', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason_code' => ['required', 'string', Rule::in(PraReasonCodes::codes('withdrawal'))],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
