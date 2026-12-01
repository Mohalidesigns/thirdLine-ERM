<?php

namespace App\Http\Requests\Process;

use App\Http\Requests\RiskLibrary\BulkApplyLibraryItemRequest;
use App\Models\BusinessProcess;
use App\Models\Entity;
use App\Models\Risk;
use App\Models\RiskLibraryItem;
use App\Policies\EntityPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use ThirdLine\Platform\Tenancy\TenantContext;

/** Create register risks on a process from Risk Library items. */
class AttachLibraryRisksToProcessRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $process = $this->route('process');

        return $user !== null
            && $process instanceof BusinessProcess
            && $user->can('view', $process)
            && $user->can('viewAny', RiskLibraryItem::class)
            && $user->can('create', Risk::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $orgId = TenantContext::organizationId();

        return [
            'library_item_ids' => ['required', 'array', 'min:1', 'max:'.BulkApplyLibraryItemRequest::MAX_ITEMS],
            'library_item_ids.*' => [
                'integer',
                Rule::exists('risk_library_items', 'id')
                    ->where('organization_id', $orgId)
                    ->where('status', RiskLibraryItem::STATUS_ACTIVE),
            ],
            'entity_id' => [
                'nullable',
                'integer',
                Rule::exists('entities', 'id')->where('organization_id', $orgId)->whereNull('deleted_at'),
            ],
            'risk_owner_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('organization_id', $orgId)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'library_item_ids.required' => 'Select at least one Risk Library item.',
            'library_item_ids.*.exists' => 'One or more selected Risk Library items are retired or do not belong to your organization.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $user = $this->user();
            /** @var BusinessProcess $process */
            $process = $this->route('process');

            if (! $process->is_active) {
                $validator->errors()->add('library_item_ids', 'This process is inactive. Reactivate it before adding risks.');

                return;
            }

            $entity = $this->filled('entity_id') ? Entity::query()->find((int) $this->input('entity_id')) : null;

            if ($entity === null) {
                // The register's own rule (StoreRiskRequest): a risk sits in a unit or an entity.
                // A branch-pinned user needs the entity regardless, or the risk they
                // create lands outside their own reach.
                if ($process->business_unit_id === null) {
                    $validator->errors()->add('entity_id', 'Choose an entity: this process has no business unit to place the risk in.');
                } elseif (EntityPolicy::subtreePathFor($user) !== null) {
                    $validator->errors()->add('entity_id', 'Choose the entity in your part of the organisation that carries this risk.');
                }

                return;
            }

            if (! EntityPolicy::withinReach($user, $entity)) {
                $validator->errors()->add('entity_id', 'You can only add risks to entities in the part of the organisation you manage.');
            }
        });
    }
}
