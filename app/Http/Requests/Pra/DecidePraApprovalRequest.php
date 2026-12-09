<?php

namespace App\Http\Requests\Pra;

use App\Support\Pra\PraReasonCodes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DecidePraApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewApproval', $this->route('praRequest')) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $orgId = (int) $this->user()->organization_id;

        return [
            'task_id' => ['required', 'integer', Rule::exists('workflow_tasks', 'id')->where('organization_id', $orgId)],
            'decision' => ['required', Rule::in(['approve', 'approve_with_conditions', 'reject'])],
            // ADR 0032 D3: approving needs the ticked checkbox. There is no password or TOTP step.
            'attested' => ['exclude_if:decision,reject', 'accepted'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'reason_code' => ['nullable', 'string', Rule::in(PraReasonCodes::codes('return'))],
            'comments' => ['nullable', 'string', 'max:2000'],
            'conditions' => ['nullable', 'array'],
            'conditions.*.title' => ['required_with:conditions.*', 'string', 'max:255'],
            'conditions.*.description' => ['nullable', 'string'],
            'conditions.*.owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('organization_id', $orgId)],
            'conditions.*.due_date' => ['nullable', 'date'],
        ];
    }
}
