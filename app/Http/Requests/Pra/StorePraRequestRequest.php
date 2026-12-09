<?php

namespace App\Http\Requests\Pra;

use App\Models\ObjectAttribute;
use App\Models\ObjectType;
use App\Models\Pra\PraRequest;
use App\Services\FileUploadService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePraRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', PraRequest::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $orgId = (int) $this->user()->organization_id;
        $isSubmit = $this->input('intent') === 'submit';

        $rules = [
            'intent' => ['nullable', Rule::in(['draft', 'submit'])],
            'title' => ['required', 'string', 'max:255'],
            'request_type' => ['required', Rule::in(array_keys(config('pra.request_types', [])))],
            'business_unit_id' => ['nullable', 'integer', Rule::exists('business_units', 'id')->where('organization_id', $orgId)],
            'department_name' => ['nullable', 'string', 'max:150'],
            'urgency' => ['required', Rule::in(array_keys(config('pra.urgencies', [])))],
            'current_process' => [$isSubmit ? 'required' : 'nullable', 'string'],
            'proposed_process' => [$isSubmit ? 'required' : 'nullable', 'string'],
            'justification' => [$isSubmit ? 'required' : 'nullable', 'string'],
            'impact_summary' => ['nullable', 'array'],
            'comments' => ['nullable', 'string'],
            'custom_attributes' => ['nullable', 'array'],
            'affected_application_ids' => ['nullable', 'array'],
            'affected_application_ids.*' => ['integer'],
            'linked_object_ids' => ['nullable', 'array'],
            'linked_object_ids.*' => ['integer', Rule::exists('objects', 'id')->where('organization_id', $orgId)],
            'options' => ['nullable', 'array'],
            'options.*.option_code' => ['nullable', 'string', 'max:20'],
            'options.*.title' => ['required_with:options.*', 'string', 'max:255'],
            'options.*.description' => ['nullable', 'string'],
            'documents' => ['nullable', 'array'],
            'documents.*' => app(FileUploadService::class)->rules(FileUploadService::PROFILE_PRA_DOCUMENT, false),
        ];

        if ($isSubmit) {
            $objectType = ObjectType::query()
                ->where('organization_id', $orgId)
                ->where('code', config('pra.object_type_code', 'pra_request'))
                ->first();

            if ($objectType) {
                $requiredAttrs = ObjectAttribute::query()
                    ->where('object_type_id', $objectType->id)
                    ->where('is_required', true)
                    ->pluck('code');

                foreach ($requiredAttrs as $code) {
                    $rules["custom_attributes.{$code}"] = ['required'];
                }
            }
        }

        return $rules;
    }
}
