<?php

namespace App\Services\Pra;

use App\Models\ObjectRelationship;
use App\Models\Pra\PraComment;
use App\Models\Pra\PraConsideration;
use App\Models\Pra\PraDocument;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRequestAnalyst;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\NotificationService;
use App\Support\Pra\PraReasonCodes;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PraReviewService
{
    public function __construct(
        private readonly PraIntakeService $intakeService,
        private readonly PraSlaService $slaService,
        private readonly PraStateMachine $machine,
        private readonly PraGraph $graph,
    ) {}

    public function assignAnalyst(PraRequest $request, User $analyst, User $actor, string $role = 'primary'): PraRequestAnalyst
    {
        if ((int) $analyst->organization_id !== (int) $request->organization_id) {
            throw ValidationException::withMessages(['analyst_id' => ['Analyst does not belong to this organisation.']]);
        }

        return DB::transaction(function () use ($request, $analyst, $actor, $role): PraRequestAnalyst {
            $assignment = PraRequestAnalyst::updateOrCreate(
                [
                    'pra_request_id' => $request->id,
                    'analyst_id' => $analyst->id,
                ],
                [
                    'organization_id' => $request->organization_id,
                    'role' => $role,
                    'assigned_by' => $actor->id,
                    'assigned_at' => now(),
                ]
            );

            if ($request->status === 'submitted') {
                $this->machine->transition($request, 'in_review', $actor, 'Analyst assigned; review started.');
            }

            AuditTrailService::record(
                $request,
                'pra_analyst_assigned',
                'analyst_id',
                null,
                "{$analyst->name} ({$role})",
                'Analyst assigned to PRA request'
            );

            return $assignment;
        });
    }

    /** @param array<string, mixed> $data */
    public function addConsideration(PraRequest $request, User $analyst, array $data): PraConsideration
    {
        $consideration = PraConsideration::create([
            'organization_id' => $request->organization_id,
            'pra_request_id' => $request->id,
            'analyst_id' => $analyst->id,
            'consideration_type' => $data['consideration_type'],
            'title' => $data['title'],
            'notes' => $data['notes'],
            'visible_to_requester' => (bool) ($data['visible_to_requester'] ?? false),
        ]);

        AuditTrailService::record(
            $request,
            'pra_consideration_added',
            'considerations',
            null,
            $consideration->title,
            "Consideration added by {$analyst->name}"
        );

        return $consideration;
    }

    public function uploadAnalystDocument(PraRequest $request, User $analyst, UploadedFile $file): PraDocument
    {
        return $this->intakeService->storeDocument($request, $analyst, $file, 'analyst');
    }

    public function requestClarification(PraRequest $request, User $analyst, string $message, ?string $reasonCode = null): PraComment
    {
        $code = PraReasonCodes::require('clarification', $reasonCode);

        return DB::transaction(function () use ($request, $analyst, $message, $code): PraComment {
            $comment = PraComment::create([
                'organization_id' => $request->organization_id,
                'pra_request_id' => $request->id,
                'author_id' => $analyst->id,
                'thread_type' => 'clarification',
                'body' => $message,
                'visible_to_requester' => true,
            ]);

            $this->machine->transition($request, 'pending_requester_input', $analyst, 'Clarification requested from requester.', $code);
            $this->slaService->pause($request);

            NotificationService::send(
                (int) $request->organization_id,
                (int) $request->requester_id,
                'pra_clarification_requested',
                "Clarification Needed: {$request->reference_code}",
                "The risk team requested clarification on \"{$request->title}\": {$message}",
                ['pra_request_id' => $request->id],
                route('pra.requests.show', $request, false),
            );

            return $comment;
        });
    }

    public function replyToClarification(PraRequest $request, User $requester, string $message): PraComment
    {
        // ERM-13.16 / ADR 0032 D6.6: only the requester answers, so only the
        // requester can resume the SLA clock. The policy says so first; this
        // holds when the service is called from anywhere else.
        if ((int) $request->requester_id !== (int) $requester->id) {
            throw ValidationException::withMessages(['message' => ['Only the requester can answer a clarification.']]);
        }

        return DB::transaction(function () use ($request, $requester, $message): PraComment {
            $comment = PraComment::create([
                'organization_id' => $request->organization_id,
                'pra_request_id' => $request->id,
                'author_id' => $requester->id,
                'thread_type' => 'clarification',
                'body' => $message,
                'visible_to_requester' => true,
            ]);

            if ($request->status === 'pending_requester_input') {
                $this->slaService->resume($request);
                $this->machine->transition($request, 'in_review', $requester, 'Requester provided clarification.');
            }

            return $comment;
        });
    }

    public function updateCategorisation(PraRequest $request, User $analyst, ?int $riskCategoryId, ?int $scoringProfileId): PraRequest
    {
        $old = [
            'risk_category_id' => $request->risk_category_id,
            'scoring_profile_id' => $request->scoring_profile_id,
        ];

        $request->update([
            'risk_category_id' => $riskCategoryId,
            'scoring_profile_id' => $scoringProfileId,
        ]);

        AuditTrailService::record(
            $request,
            'pra_categorisation_updated',
            'risk_category_id / scoring_profile_id',
            $old,
            ['risk_category_id' => $riskCategoryId, 'scoring_profile_id' => $scoringProfileId],
            "Updated by {$analyst->name}"
        );

        return $request->fresh();
    }

    /** @param list<int> $objectIds */
    public function linkLibraryObjects(PraRequest $request, User $analyst, array $objectIds): void
    {
        $sourceObject = $this->graph->ensureNode($request);
        $relType = $this->graph->relationshipType((int) $request->organization_id);

        foreach (array_unique(array_map('intval', $objectIds)) as $targetId) {
            if ($targetId <= 0) {
                continue;
            }
            ObjectRelationship::firstOrCreate([
                'organization_id' => $request->organization_id,
                'relationship_type_id' => $relType->id,
                'from_object_id' => $sourceObject->id,
                'to_object_id' => $targetId,
            ], [
                'created_by' => $analyst->id,
            ]);
        }
    }
}
