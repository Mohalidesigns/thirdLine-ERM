<?php

namespace App\Presenters\Pra;

use App\Models\BusinessUnit;
use App\Models\GraphObject;
use App\Models\ObjectAttribute;
use App\Models\ObjectType;
use App\Models\Pra\PraRequest;
use App\Models\User;
use App\Services\Pra\PraGraph;
use App\Services\Pra\PraIntakeService;
use Illuminate\Http\Request;

class PraRequestPresenter
{
    public function __construct(
        private readonly PraIntakeService $intakeService,
        private readonly PraGraph $graph,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function index(Request $httpRequest, User $user): array
    {
        $query = PraRequest::query()
            ->with(['requester:id,name', 'businessUnit:id,name', 'analysts.analyst:id,name'])
            ->where(function ($q) use ($user): void {
                $q->where('requester_id', $user->id);
                if ($user->can('pra.admin') || $user->hasAnyRole(['risk-manager', 'chief-risk-officer', 'risk-analyst', 'super-admin'])) {
                    $q->orWhere('status', '!=', 'draft');
                }
            })
            ->latest('updated_at');

        if ($status = $httpRequest->string('status')->toString()) {
            $query->where('status', $status);
        }
        if ($type = $httpRequest->string('request_type')->toString()) {
            $query->where('request_type', $type);
        }
        if ($buId = $httpRequest->integer('business_unit_id')) {
            $query->where('business_unit_id', $buId);
        }
        if ($urgency = $httpRequest->string('urgency')->toString()) {
            $query->where('urgency', $urgency);
        }
        if ($search = trim($httpRequest->string('search')->toString())) {
            $query->where(function ($q) use ($search): void {
                $q->where('reference_code', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            });
        }
        if ($dateFrom = $httpRequest->string('date_from')->toString()) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo = $httpRequest->string('date_to')->toString()) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        $requests = $query->paginate(15)->withQueryString();

        return [
            'requests' => $requests,
            'filters' => $httpRequest->only(['status', 'request_type', 'business_unit_id', 'urgency', 'search']),
            'departments' => BusinessUnit::query()
                ->where('organization_id', $user->organization_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'requestTypes' => config('pra.request_types'),
            'urgencies' => config('pra.urgencies'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function form(User $user, ?PraRequest $praRequest = null): array
    {
        $organizationId = (int) $user->organization_id;

        $intakeFields = [];
        $objectType = ObjectType::query()
            ->where('organization_id', $organizationId)
            ->where('code', config('pra.object_type_code', 'pra_request'))
            ->first();

        if ($objectType) {
            $intakeFields = ObjectAttribute::query()
                ->where('object_type_id', $objectType->id)
                ->orderBy('sort_order')
                ->get(['id', 'code', 'label', 'data_type', 'is_required', 'enum_options', 'sort_order'])
                ->all();
        }

        $linkableObjects = GraphObject::query()
            ->where('organization_id', $organizationId)
            ->with('objectType:id,code,name')
            ->orderBy('name')
            ->limit(200)
            ->get(['id', 'code', 'name', 'object_type_id'])
            ->map(fn (GraphObject $obj): array => [
                'id' => $obj->id,
                'code' => $obj->code,
                'name' => $obj->name,
                'type' => $obj->objectType?->name ?? 'Object',
            ])->all();

        $linkedObjectIds = $praRequest ? $this->graph->linkedObjectIds($praRequest)->all() : [];

        return [
            'praRequest' => $praRequest?->load(['options', 'documents']),
            'departments' => BusinessUnit::query()
                ->where('organization_id', $organizationId)
                ->orderBy('name')
                ->get(['id', 'name']),
            'applications' => $this->intakeService->resolveApplicationInventory($organizationId),
            'linkableObjects' => $linkableObjects,
            'linkedObjectIds' => $linkedObjectIds,
            'intakeFields' => $intakeFields,
            'requestTypes' => config('pra.request_types'),
            'urgencies' => config('pra.urgencies'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function show(PraRequest $praRequest, User $user): array
    {
        $praRequest->load([
            'requester:id,name,email',
            'businessUnit:id,name',
            'options',
            'documents',
            'analysts.analyst:id,name',
            'stageEvents',
            'parentRequest:id,uuid,reference_code,title,status',
            'resubmissions:id,uuid,parent_request_id,reference_code,title,status,created_at',
            'conditions.owner:id,name',
            'signatures',
        ]);

        // ERM-13.46: Never expose internal analyst notes, internal comments, or pra_ai_runs to requester.
        $visibleConsiderations = $praRequest->considerations()
            ->where('visible_to_requester', true)
            ->with('analyst:id,name')
            ->get();

        $visibleComments = $praRequest->comments()
            ->where(function ($q): void {
                $q->where('visible_to_requester', true)
                    ->orWhereIn('thread_type', ['clarification', 'post_publish']);
            })
            ->with('author:id,name')
            ->get();

        $finalAssessment = null;
        if (in_array($praRequest->status, ['approved', 'approved_with_conditions', 'published', 'post_launch_review', 'closed'], true)) {
            $finalAssessment = $praRequest->assessments()
                ->where('version_type', 'final')
                ->where('is_locked', true)
                ->with('findings')
                ->latest('version_number')
                ->first();
        }

        $windowHours = (int) config('pra.withdrawal_window_hours', 24);
        $canWithdraw = $praRequest->status === 'submitted'
            && (int) $praRequest->requester_id === (int) $user->id
            && $user->can('pra.request.withdraw')
            && (! $praRequest->submitted_at || ! $praRequest->submitted_at->copy()->addHours($windowHours)->isPast());

        $payload = $praRequest->toArray();
        unset($payload['ai_runs'], $payload['considerations'], $payload['comments']);

        return [
            'praRequest' => $payload,
            'finalAssessment' => $finalAssessment,
            'visibleConsiderations' => $visibleConsiderations,
            'visibleComments' => $visibleComments,
            'canEdit' => $praRequest->status === 'draft' && (int) $praRequest->requester_id === (int) $user->id,
            'canWithdraw' => $canWithdraw,
            // ADR 0032 D6.5: the requester downloads from `published`; the screen
            // offers exactly what the controller will serve.
            'canDownloadReport' => $finalAssessment !== null && $user->can('downloadReport', $praRequest),
            'canDownloadWord' => $finalAssessment !== null && $user->can('downloadReport', $praRequest),
            'canResubmit' => in_array($praRequest->status, ['approved', 'approved_with_conditions', 'published', 'post_launch_review', 'closed'], true)
                && (int) $praRequest->requester_id === (int) $user->id,
            'withdrawalWindowHours' => $windowHours,
            'withdrawalReasonCodes' => \App\Support\Pra\PraReasonCodes::options('withdrawal'),
            'canReplyClarification' => $user->can('replyClarification', $praRequest),
        ];
    }

    /**
     * Canonical view model shared by both PDF and DOCX downloads (ERM-13.47).
     *
     * @return array<string, mixed>
     */
    public function reportViewData(PraRequest $praRequest, bool $wordCopy = false): array
    {
        $praRequest->load(['conditions', 'signatures']);
        $assessment = $praRequest->assessments()
            ->where('version_type', 'final')
            ->where('is_locked', true)
            ->with('findings')
            ->latest('version_number')
            ->firstOrFail();

        return [
            'praRequest' => $praRequest,
            'assessment' => $assessment,
            'wordCopy' => $wordCopy,
            'title' => "PRA {$praRequest->reference_code} — {$praRequest->title}",
        ];
    }
}
