<?php

namespace App\Http\Requests\Pra;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePraFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('giveFeedback', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'thumbs' => ['nullable', Rule::in(['up', 'down'])],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
