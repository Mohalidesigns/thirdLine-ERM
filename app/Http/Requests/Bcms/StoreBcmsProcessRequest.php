<?php

namespace App\Http\Requests\Bcms;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The BCMS fields of a catalogue process.
 *
 * ONLY WHAT BCMS OWNS. Code, name, description, business unit, owner and
 * hierarchy are mirrored from Processes (`ProcessFeedService`) and changed
 * there; accepting them here would be overwritten on the next save in
 * Processes, which reads to a user as an edit that did not stick.
 *
 * EVERY FOREIGN KEY IS TENANT-BOUND. A bare `exists:` across a tenant boundary
 * is an existence oracle — validation passing for another organisation's id and
 * failing for one that exists nowhere answers a question the caller is not
 * entitled to ask (development standard §4).
 *
 * A CRITICAL SERVICE NEEDS A JUSTIFICATION. It is the BOFIA/NDIC
 * resolution-planning designation, and a bare boolean is not something anybody
 * can defend at an examination.
 */
class StoreBcmsProcessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('bcms.process.manage') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:80'],
            'criticality_tier' => ['nullable', 'integer', 'min:1', 'max:4'],
            'is_critical_service' => ['required', 'boolean'],
            'critical_service_justification' => [
                'nullable', 'string', 'max:2000',
                'required_if:is_critical_service,true',
            ],
            'regulatory_flags' => ['nullable', 'array'],
            'regulatory_flags.*' => ['string', 'max:60'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'critical_service_justification.required_if' => 'A critical service needs a justification — this is the '
                .'BOFIA/NDIC resolution-planning register, not a convenience flag.',
        ];
    }
}
