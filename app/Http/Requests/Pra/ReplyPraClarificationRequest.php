<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;

/** The requester answers a clarification (ERM-13.16). Only the requester, only while it waits on them. */
class ReplyPraClarificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('replyClarification', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'message' => ['required', 'string', 'max:5000'],
        ];
    }
}
