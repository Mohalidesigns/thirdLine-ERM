<?php

namespace App\Services\Rcsa;

use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Control;
use App\Models\Rcsa\RcsaAssessment;
use App\Models\Rcsa\RcsaAssessmentLine;
use App\Models\Rcsa\RcsaAssessmentTransition;
use App\Models\Rcsa\RcsaCycle;
use App\Models\Rcsa\RcsaMethodology;
use App\Models\Rcsa\RcsaRegisterControl;
use App\Models\Rcsa\RcsaRegisterRisk;
use App\Models\Rcsa\RcsaSystem;
use App\Models\Risk;
use App\Models\User;
use App\Support\Rcsa\RcsaMethodologyTemplate as Template;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Phase 2 — Process-Initiated RCSA (BR-003).
 *
 * Allows initiating a scoped RCSA assessment directly from a BusinessProcess
 * in the Process Catalogue. Auto-populates:
 *  - Business Unit, Process, Sub-Processes, Process Owner / Risk Owner
 *  - Published RCSA Universe risks for this process
 *  - Canonical Central Risk Register risks linked via `risk_process_mappings`
 *    or `risks.process_id` (and their linked Controls)
 */
class RcsaProcessInitiationService
{
    public function __construct(
        private readonly RcsaCalculationService $calculator,
        private readonly RcsaWorkflowService $workflow,
        private readonly RcsaUniverseService $universe,
        private readonly RcsaHistoryService $history,
        private readonly RcsaAssessmentService $assessments,
    ) {}

    /**
     * Initiate (or resume an open) process-scoped RCSA assessment for a BusinessProcess.
     */
    public function initiateForProcess(
        BusinessProcess $process,
        User $actor,
        ?int $cycleId = null,
    ): RcsaAssessment {
        $orgId = (int) $process->organization_id;

        $businessUnitId = $process->business_unit_id
            ?? $process->processGroup?->business_unit_id
            ?? BusinessUnit::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->value('id');

        if ($businessUnitId === null) {
            throw new RuntimeException('Assign a Business Unit to this process (or create one for the organization) before starting an RCSA.');
        }

        $unit = BusinessUnit::withoutGlobalScopes()->findOrFail($businessUnitId);

        return DB::transaction(function () use ($process, $actor, $cycleId, $orgId, $unit) {
            $cycle = $this->resolveOpenCycle($orgId, $process, $actor, $cycleId);
            $methodology = $this->calculator->methodology($cycle->methodology, $orgId);

            if ($methodology === null) {
                throw new RuntimeException('No active RCSA methodology is configured for this organization.');
            }

            // Idempotent: if an editable assessment already exists for this cycle + process, return it.
            $existing = RcsaAssessment::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('cycle_id', $cycle->id)
                ->where('business_process_id', $process->id)
                ->whereIn('status', RcsaAssessment::EDITABLE)
                ->first();

            if ($existing !== null) {
                return $existing->load('lines');
            }

            // Ensure Central Risks linked to this process exist in the RCSA Universe (published & linked via risk_id).
            $this->ensureCentralRisksInUniverse($process, $unit, $actor);

            $subProcessIds = BusinessProcess::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('parent_id', $process->id)
                ->pluck('id')
                ->all();

            $scopeIds = array_values(array_unique(array_merge([$process->id], $subProcessIds)));

            $registerRisks = RcsaRegisterRisk::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->assessable()
                ->where(function ($q) use ($scopeIds) {
                    $q->whereIn('process_id', $scopeIds)
                        ->orWhereIn('sub_process_id', $scopeIds);
                })
                ->with(['businessUnit:id,name', 'process:id,name', 'subProcess:id,name', 'controls'])
                ->orderBy('risk_no')
                ->get();

            if ($registerRisks->isEmpty()) {
                throw new RuntimeException(
                    'No published RCSA Universe risks or linked Central Risks exist for this process yet. '
                    .'Link at least one Risk to this process or publish an RCSA Universe risk first.'
                );
            }

            $assessment = RcsaAssessment::create([
                'organization_id' => $orgId,
                'cycle_id' => $cycle->id,
                'business_unit_id' => $unit->id,
                'business_process_id' => $process->id,
                'assigned_to' => $process->risk_owner_id ?? $process->owner_id ?? $actor->id,
                'status' => RcsaAssessment::DRAFT,
                'completion_pct' => 0,
            ]);

            $this->workflow->recordTransition(
                $assessment,
                from: null,
                to: RcsaAssessment::DRAFT,
                actor: $actor,
                event: RcsaAssessmentTransition::OPEN,
                reason: sprintf('Process-initiated RCSA for %s (%s)', $process->name, $process->code),
            );

            $systems = RcsaSystem::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->pluck('name', 'id')
                ->all();

            $priorLookup = $this->history->resolvePriorLines(
                organizationId: $orgId,
                registerRiskIds: $registerRisks->pluck('id')->map(fn ($id) => (int) $id)->all(),
                centralRiskIds: $registerRisks->pluck('risk_id')->filter()->map(fn ($id) => (int) $id)->values()->all(),
                excludeAssessmentId: (int) $assessment->id,
            );

            $sort = 0;

            foreach ($registerRisks as $risk) {
                $sort += 10;

                $systemNames = array_values(array_filter(array_map(
                    static fn ($id) => $systems[(int) $id] ?? null,
                    $risk->system_ids ?? []
                )));

                $controlText = $risk->controls
                    ->map(static fn (RcsaRegisterControl $c) => trim((string) $c->description))
                    ->filter()
                    ->values()
                    ->implode("\n");

                $priorLineId = $priorLookup['by_register_risk'][(int) $risk->id]
                    ?? ($risk->risk_id !== null ? ($priorLookup['by_central_risk'][(int) $risk->risk_id] ?? null) : null);

                RcsaAssessmentLine::create([
                    'organization_id' => $orgId,
                    'assessment_id' => $assessment->id,
                    'register_risk_id' => $risk->id,
                    'risk_id' => $risk->risk_id,
                    'business_unit_id' => $risk->business_unit_id,
                    'process_id' => $risk->process_id ?? $process->id,
                    'sub_process_id' => $risk->sub_process_id,
                    'risk_no' => $risk->risk_no,
                    'business_unit_name' => (string) ($risk->getRelationValue('businessUnit')?->name ?? $unit->name),
                    'process_name' => $risk->getRelationValue('process')?->name ?? $process->name,
                    'sub_process_name' => $risk->getRelationValue('subProcess')?->name,
                    'system_names' => $systemNames,
                    'potential_risk' => $risk->potential_risk,
                    'risk_driver' => $risk->risk_driver,
                    'risk_category' => $risk->risk_category,
                    'secondary_categories' => $risk->secondary_categories,
                    'existing_control' => $controlText !== '' ? $controlText : null,
                    'inherent_likelihood' => $risk->default_likelihood,
                    'inherent_impact' => $risk->default_impact,
                    'prior_cycle_line_id' => $priorLineId,
                    'methodology_id' => $methodology->id,
                    'row_hash' => $risk->row_hash,
                    'version' => 1,
                    'sort_order' => $sort,
                ]);
            }

            if (! $methodology->is_locked) {
                $methodology->forceFill(['is_locked' => true, 'locked_at' => now()])->save();
            }

            return $assessment->load('lines');
        });
    }

    /**
     * Phase C (Item 16) — Identify a risk directly inside an open RCSA assessment,
     * either by selecting an existing Central Risk (`risk_id`) or creating a new
     * canonical Central Risk (`title` + `description` + `category_id`).
     *
     * Automatically links the risk to the assessment's Business Process (if scoped),
     * ensures a published RCSA Universe entry (with mapped controls), links any
     * prior-cycle line, and recomputes assessment completion progress.
     *
     * @param  array<string, mixed>  $payload
     */
    public function addRiskToAssessment(
        RcsaAssessment $assessment,
        User $actor,
        array $payload,
    ): RcsaAssessmentLine {
        if (! $assessment->acceptsEdits()) {
            throw new RuntimeException('Cannot add risks to an RCSA assessment that is no longer open for editing.');
        }

        $orgId = (int) $assessment->organization_id;
        $unit = BusinessUnit::withoutGlobalScopes()->findOrFail($assessment->business_unit_id);
        $process = $assessment->business_process_id !== null
            ? BusinessProcess::withoutGlobalScopes()->find($assessment->business_process_id)
            : null;
        $methodology = $this->calculator->methodology($assessment->cycle->methodology, $orgId);

        if ($methodology === null) {
            throw new RuntimeException('No active RCSA methodology is configured for this organization.');
        }

        return DB::transaction(function () use ($assessment, $actor, $payload, $orgId, $unit, $process, $methodology) {
            if (! empty($payload['risk_id'])) {
                $centralRisk = Risk::withoutGlobalScopes()
                    ->where('organization_id', $orgId)
                    ->whereNull('deleted_at')
                    ->with(['category:id,name', 'controls'])
                    ->findOrFail((int) $payload['risk_id']);
            } else {
                $categoryId = ! empty($payload['category_id'])
                    ? (int) $payload['category_id']
                    : (int) (\App\Models\RiskCategory::withoutGlobalScopes()
                        ->where('organization_id', $orgId)
                        ->orderBy('id')
                        ->value('id') ?? 0);

                if ($categoryId <= 0) {
                    throw new RuntimeException('Create at least one Risk Category before identifying a new risk.');
                }

                $likelihood = max(1, min(5, (int) ($payload['inherent_likelihood'] ?? 3)));
                $impact = max(1, min(5, (int) ($payload['inherent_impact'] ?? 3)));
                $score = $likelihood * $impact;

                $centralRisk = Risk::create([
                    'organization_id' => $orgId,
                    'risk_code' => sprintf('RSK-%s-%s', now()->format('Ymd'), strtoupper(Str::random(4))),
                    'title' => Str::limit(trim((string) $payload['title']), 255, ''),
                    'description' => trim((string) ($payload['description'] ?? $payload['title'])),
                    'category_id' => $categoryId,
                    'business_unit_id' => $unit->id,
                    'process_id' => $process?->id,
                    'risk_owner_id' => $process?->risk_owner_id ?? $process?->owner_id ?? $actor->id,
                    'inherent_likelihood' => $likelihood,
                    'inherent_impact' => $impact,
                    'inherent_score' => $score,
                    'residual_likelihood' => $likelihood,
                    'residual_impact' => $impact,
                    'residual_score' => $score,
                    'status' => 'active',
                    'created_by' => $actor->id,
                ]);

                $centralRisk->load(['category:id,name', 'controls']);
            }

            // Link central risk to the assessment's process via canonical pivot (idempotent).
            if ($process !== null) {
                DB::table('risk_process_mappings')->insertOrIgnore([
                    'organization_id' => $orgId,
                    'risk_id' => $centralRisk->id,
                    'business_process_id' => $process->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            // Idempotent: if this central risk is already on the assessment, return existing line.
            $existingLine = RcsaAssessmentLine::withoutGlobalScopes()
                ->where('assessment_id', $assessment->id)
                ->where('risk_id', $centralRisk->id)
                ->first();

            if ($existingLine !== null) {
                return $existingLine;
            }

            // Ensure a published RcsaRegisterRisk exists for this central risk + process/unit.
            $registerRisk = RcsaRegisterRisk::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('risk_id', $centralRisk->id)
                ->when($process !== null, fn ($q) => $q->where('process_id', $process->id))
                ->with('controls')
                ->first();

            if ($registerRisk === null) {
                $statement = trim((string) ($centralRisk->description ?: $centralRisk->title));
                if (mb_strlen($statement) < 20) {
                    $statement = trim($centralRisk->title.' — '.$statement);
                }

                $categoryName = (string) ($payload['risk_category'] ?? $centralRisk->getRelationValue('category')?->name ?? '');
                $rcsaCategory = in_array($categoryName, Template::RISK_CATEGORIES, true)
                    ? $categoryName
                    : Template::RISK_CATEGORIES[0];

                $registerRisk = RcsaRegisterRisk::create([
                    'organization_id' => $orgId,
                    'risk_id' => $centralRisk->id,
                    'business_unit_id' => $centralRisk->business_unit_id ?? $unit->id,
                    'process_id' => $process?->id,
                    'risk_no' => $this->universe->nextRiskNo($unit),
                    'potential_risk' => Str::limit($statement, 2000, ''),
                    'risk_driver' => $centralRisk->title,
                    'risk_category' => $rcsaCategory,
                    'default_likelihood' => $centralRisk->inherent_likelihood,
                    'default_impact' => $centralRisk->inherent_impact,
                    'status' => RcsaRegisterRisk::PUBLISHED,
                    'published_at' => now(),
                    'published_by' => $actor->id,
                    'owner_id' => $centralRisk->risk_owner_id ?? $process?->risk_owner_id ?? $process?->owner_id,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                $sortCtrl = 0;
                foreach ($centralRisk->controls as $control) {
                    if (! $control instanceof Control) {
                        continue;
                    }
                    $sortCtrl += 10;
                    $registerRisk->controls()->create([
                        'organization_id' => $orgId,
                        'control_library_id' => $control->id,
                        'description' => Str::limit((string) ($control->description ?: $control->name), 2000, ''),
                        'control_type' => in_array($control->control_type, RcsaRegisterControl::TYPES, true) ? $control->control_type : null,
                        'frequency' => in_array($control->frequency, RcsaRegisterControl::FREQUENCIES, true) ? $control->frequency : null,
                        'control_owner_id' => $control->owner_id,
                        'is_key' => (bool) ($control->is_key_control ?? false),
                        'status' => RcsaRegisterRisk::PUBLISHED,
                        'sort_order' => $sortCtrl,
                    ]);
                }

                $registerRisk->load('controls');
            }

            $controlText = trim((string) ($payload['existing_control'] ?? ''));
            if ($controlText === '') {
                $controlText = $registerRisk->controls
                    ->map(static fn (RcsaRegisterControl $c) => trim((string) $c->description))
                    ->filter()
                    ->values()
                    ->implode("\n");
            }

            $priorLookup = $this->history->resolvePriorLines(
                organizationId: $orgId,
                registerRiskIds: [(int) $registerRisk->id],
                centralRiskIds: [(int) $centralRisk->id],
                excludeAssessmentId: (int) $assessment->id,
            );

            $priorLineId = $priorLookup['by_register_risk'][(int) $registerRisk->id]
                ?? $priorLookup['by_central_risk'][(int) $centralRisk->id]
                ?? null;

            $maxSort = (int) ($assessment->lines()->max('sort_order') ?? 0);

            $line = RcsaAssessmentLine::create([
                'organization_id' => $orgId,
                'assessment_id' => $assessment->id,
                'register_risk_id' => $registerRisk->id,
                'risk_id' => $centralRisk->id,
                'business_unit_id' => $unit->id,
                'process_id' => $process?->id,
                'risk_no' => $registerRisk->risk_no,
                'business_unit_name' => $unit->name,
                'process_name' => $process?->name,
                'potential_risk' => $registerRisk->potential_risk,
                'risk_driver' => $registerRisk->risk_driver,
                'risk_category' => $registerRisk->risk_category,
                'secondary_categories' => $registerRisk->secondary_categories,
                'existing_control' => $controlText !== '' ? $controlText : null,
                'inherent_likelihood' => $payload['inherent_likelihood'] ?? $registerRisk->default_likelihood,
                'inherent_impact' => $payload['inherent_impact'] ?? $registerRisk->default_impact,
                'prior_cycle_line_id' => $priorLineId,
                'methodology_id' => $methodology->id,
                'row_hash' => $registerRisk->row_hash,
                'version' => 1,
                'sort_order' => $maxSort + 10,
            ]);

            $this->assessments->recomputeProgress($assessment);

            return $line;
        });
    }

    private function resolveOpenCycle(int $orgId, BusinessProcess $process, User $actor, ?int $cycleId): RcsaCycle
    {
        if ($cycleId !== null) {
            $specified = RcsaCycle::withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('status', RcsaCycle::OPEN)
                ->find($cycleId);

            if ($specified !== null) {
                return $specified;
            }
        }

        $latestOpen = RcsaCycle::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('status', RcsaCycle::OPEN)
            ->latest('id')
            ->first();

        if ($latestOpen !== null) {
            return $latestOpen;
        }

        $methodology = RcsaMethodology::active($orgId);

        if ($methodology === null) {
            throw new RuntimeException('No active RCSA methodology is configured for this organization.');
        }

        return RcsaCycle::create([
            'organization_id' => $orgId,
            'name' => Str::limit(sprintf('Process RCSA — %s (%s)', $process->name, now()->format('Y-m')), 150, ''),
            'description' => sprintf('Process-initiated RCSA for %s (%s).', $process->name, $process->code),
            'period_start' => now()->startOfQuarter()->toDateString(),
            'period_end' => now()->endOfQuarter()->toDateString(),
            'due_date' => now()->addDays(30)->toDateString(),
            'methodology_id' => $methodology->id,
            'status' => RcsaCycle::OPEN,
            'opened_by' => $actor->id,
            'opened_at' => now(),
        ]);
    }

    /**
     * Ensure Central Risks linked to this process have corresponding published
     * `rcsa_register_risks` rows (and `rcsa_register_controls`) so they flow
     * seamlessly into the process-initiated RCSA assessment.
     */
    private function ensureCentralRisksInUniverse(BusinessProcess $process, BusinessUnit $unit, User $actor): void
    {
        $orgId = (int) $process->organization_id;

        $mappedRiskIds = DB::table('risk_process_mappings')
            ->where('organization_id', $orgId)
            ->where('business_process_id', $process->id)
            ->pluck('risk_id')
            ->all();

        $centralRisks = Risk::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereNull('deleted_at')
            ->where(function ($q) use ($process, $mappedRiskIds) {
                $q->where('process_id', $process->id);
                if ($mappedRiskIds !== []) {
                    $q->orWhereIn('id', $mappedRiskIds);
                }
            })
            ->with(['category:id,name', 'controls'])
            ->get();

        if ($centralRisks->isEmpty()) {
            return;
        }

        $alreadyLinkedRiskIds = RcsaRegisterRisk::withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->whereIn('risk_id', $centralRisks->pluck('id'))
            ->where('process_id', $process->id)
            ->pluck('risk_id')
            ->all();

        $alreadyLinkedMap = array_flip($alreadyLinkedRiskIds);

        foreach ($centralRisks as $centralRisk) {
            if (isset($alreadyLinkedMap[$centralRisk->id])) {
                continue;
            }

            $statement = trim((string) ($centralRisk->description ?: $centralRisk->title));
            if (mb_strlen($statement) < 20) {
                $statement = trim($centralRisk->title.' — '.$statement);
            }

            $categoryName = (string) ($centralRisk->getRelationValue('category')?->name ?? '');
            $rcsaCategory = in_array($categoryName, Template::RISK_CATEGORIES, true)
                ? $categoryName
                : Template::RISK_CATEGORIES[0];

            $registerRisk = RcsaRegisterRisk::create([
                'organization_id' => $orgId,
                'risk_id' => $centralRisk->id,
                'business_unit_id' => $centralRisk->business_unit_id ?? $unit->id,
                'process_id' => $process->id,
                'risk_no' => $this->universe->nextRiskNo($unit),
                'potential_risk' => Str::limit($statement, 2000, ''),
                'risk_driver' => $centralRisk->title,
                'risk_category' => $rcsaCategory,
                'default_likelihood' => $centralRisk->inherent_likelihood,
                'default_impact' => $centralRisk->inherent_impact,
                'status' => RcsaRegisterRisk::PUBLISHED,
                'published_at' => now(),
                'published_by' => $actor->id,
                'owner_id' => $centralRisk->risk_owner_id ?? $process->risk_owner_id ?? $process->owner_id,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $sort = 0;
            foreach ($centralRisk->controls as $control) {
                if (! $control instanceof Control) {
                    continue;
                }
                $sort += 10;
                $registerRisk->controls()->create([
                    'organization_id' => $orgId,
                    'control_library_id' => $control->id,
                    'description' => Str::limit((string) ($control->description ?: $control->name), 2000, ''),
                    'control_type' => in_array($control->control_type, RcsaRegisterControl::TYPES, true) ? $control->control_type : null,
                    'frequency' => in_array($control->frequency, RcsaRegisterControl::FREQUENCIES, true) ? $control->frequency : null,
                    'control_owner_id' => $control->owner_id,
                    'is_key' => (bool) ($control->is_key_control ?? false),
                    'status' => RcsaRegisterRisk::PUBLISHED,
                    'sort_order' => $sort,
                ]);
            }
        }
    }
}
