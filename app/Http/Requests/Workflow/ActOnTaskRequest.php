<?php

namespace App\Http\Requests\Workflow;

use App\Services\Workflow\WorkflowEngine;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ActOnTaskRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('act', $this->route('task'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'outcome' => ['required', 'string', Rule::in(WorkflowEngine::OUTCOMES)],
            'comments' => ['nullable', 'string', 'max:3000'],
        ];
    }
}
