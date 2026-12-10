<?php

namespace App\Services\Governance;

use App\Models\BusinessProcess;
use App\Models\Control;
use App\Models\ErmRecommendationDecision;
use App\Models\KeyRiskIndicator;
use App\Models\Risk;
use App\Models\RiskLibraryItem;
use App\Models\User;
use App\Services\AuditTrailService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Phase 6 — Governed Mapping & Recommendation Engine.
 *
 * Surfaces Risk -> Control -> KRI suggestions from the Risk Library and
 * canonical process graph. Suggestions are explicitly labelled as requiring
 * human review and are never auto-activated. Every accept/reject decision is
 * persisted in erm_recommendation_decisions and audited on the parent Risk.
 */
class RecommendationEngineService
{
    /**
     * Build governed control & KRI suggestions for a Risk, annotated with
     * prior human decisions.
     *
     * @return array{
     *     suggestions: list<array<string, mixed>>,
     *     decisions: list<array<string, mixed>>,
     *     summary: array{total: int, pending: int, accepted: int, rejected: int}
     * }
     */
    public function suggestionsForRisk(Risk $risk): array
    {
        $risk->loadMissing(['libraryItem', 'controls']);

        $orgId = (int) $risk->organization_id;
        $subjectType = $risk->getMorphClass();

        $decisions = ErmRecommendationDecision::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $risk->id)
            ->with('decider:id,name')
            ->orderByDesc('decided_at')
            ->get();

        $latestByKey = [];
        foreach ($decisions as $decision) {
            if (! isset($latestByKey[$decision->suggestion_key])) {
                $latestByKey[$decision->suggestion_key] = $decision;
            }
        }

        $linkedControlIds = DB::table('risk_control_mapping')
            ->where('risk_id', $risk->id)
            ->pluck('control_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $linkedKriIds = KeyRiskIndicator::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('risk_id', $risk->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $suggestions = [];
        $seenKeys = [];

        // 1. Risk Library suggested controls & KRIs
        $libraryItem = $risk->libraryItem;
        if ($libraryItem) {
            foreach ((array) ($libraryItem->suggested_controls ?? []) as $index => $item) {
                $title = is_array($item)
                    ? (string) ($item['title'] ?? $item['name'] ?? $item['control'] ?? '')
                    : trim((string) $item);

                if ($title === '') {
                    continue;
                }

                $key = 'lib_ctrl_'.substr(sha1(strtolower($title)), 0, 12);
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_CONTROL,
                    'source' => ErmRecommendationDecision::SOURCE_RISK_LIBRARY,
                    'source_label' => 'Risk Library ('.$libraryItem->code.')',
                    'title' => $title,
                    'description' => is_array($item) ? ($item['description'] ?? null) : null,
                    'control_type' => is_array($item) ? ($item['type'] ?? $item['control_type'] ?? null) : null,
                    'target_id' => null,
                    'target_code' => null,
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => is_array($item) ? $item : ['title' => $title, 'index' => $index],
                ];
            }

            foreach ((array) ($libraryItem->suggested_kris ?? []) as $index => $item) {
                $title = is_array($item)
                    ? (string) ($item['title'] ?? $item['name'] ?? $item['kri'] ?? '')
                    : trim((string) $item);

                if ($title === '') {
                    continue;
                }

                $key = 'lib_kri_'.substr(sha1(strtolower($title)), 0, 12);
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_KRI,
                    'source' => ErmRecommendationDecision::SOURCE_RISK_LIBRARY,
                    'source_label' => 'Risk Library ('.$libraryItem->code.')',
                    'title' => $title,
                    'description' => is_array($item) ? ($item['description'] ?? null) : null,
                    'control_type' => null,
                    'target_id' => null,
                    'target_code' => null,
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => is_array($item) ? $item : ['title' => $title, 'index' => $index],
                ];
            }
        }

        // 2. Process-graph candidate controls & KRIs linked to the same BusinessProcess(es)
        $processIds = DB::table('risk_process_mappings')
            ->where('organization_id', $orgId)
            ->where('risk_id', $risk->id)
            ->pluck('business_process_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (! empty($processIds)) {
            $candidateControls = DB::table('control_process_mappings as cpm')
                ->join('controls as c', 'c.id', '=', 'cpm.control_id')
                ->where('cpm.organization_id', $orgId)
                ->whereIn('cpm.business_process_id', $processIds)
                ->where('c.organization_id', $orgId)
                ->whereNull('c.deleted_at')
                ->select('c.id', 'c.control_code', 'c.name', 'c.control_type')
                ->distinct()
                ->get();

            foreach ($candidateControls as $ctrl) {
                if (in_array((int) $ctrl->id, $linkedControlIds, true)) {
                    continue;
                }

                $key = 'proc_ctrl_'.$ctrl->id;
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_CONTROL,
                    'source' => ErmRecommendationDecision::SOURCE_PROCESS_GRAPH,
                    'source_label' => 'Shared Business Process',
                    'title' => $ctrl->name,
                    'description' => 'Control '.$ctrl->control_code.' is mapped to a shared process.',
                    'control_type' => $ctrl->control_type,
                    'target_id' => (int) $ctrl->id,
                    'target_code' => $ctrl->control_code,
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => ['control_id' => (int) $ctrl->id, 'control_code' => $ctrl->control_code],
                ];
            }

            $candidateKris = DB::table('kri_process_mappings as kpm')
                ->join('key_risk_indicators as k', 'k.id', '=', 'kpm.kri_id')
                ->where('kpm.organization_id', $orgId)
                ->whereIn('kpm.business_process_id', $processIds)
                ->where('k.organization_id', $orgId)
                ->whereNull('k.deleted_at')
                ->select('k.id', 'k.kri_code', 'k.name')
                ->distinct()
                ->get();

            foreach ($candidateKris as $kri) {
                if (in_array((int) $kri->id, $linkedKriIds, true)) {
                    continue;
                }

                $key = 'proc_kri_'.$kri->id;
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_KRI,
                    'source' => ErmRecommendationDecision::SOURCE_PROCESS_GRAPH,
                    'source_label' => 'Shared Business Process',
                    'title' => $kri->name,
                    'description' => 'KRI '.$kri->kri_code.' monitors a shared process.',
                    'control_type' => null,
                    'target_id' => (int) $kri->id,
                    'target_code' => $kri->kri_code,
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => ['kri_id' => (int) $kri->id, 'kri_code' => $kri->kri_code],
                ];
            }
        }

        // 3. Phase I (Item 73): Control Library recommendations by keyword overlap
        $riskTokens = $this->tokenize(implode(' ', array_filter([
            $risk->title,
            $risk->description,
            $risk->category?->name,
        ])));

        if (! empty($riskTokens)) {
            $libraryControls = Control::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->when(! empty($linkedControlIds), fn ($q) => $q->whereNotIn('id', $linkedControlIds))
                ->select(['id', 'control_code', 'name', 'description', 'control_type'])
                ->limit(150)
                ->get();

            $scoredControls = [];
            foreach ($libraryControls as $ctrl) {
                $key = 'proc_ctrl_'.$ctrl->id;
                $libKey = 'ctrl_lib_'.$ctrl->id;
                if (isset($seenKeys[$key]) || isset($seenKeys[$libKey])) {
                    continue;
                }
                $ctrlTokens = $this->tokenize(($ctrl->name ?? '').' '.($ctrl->description ?? ''));
                $matched = array_values(array_intersect($riskTokens, $ctrlTokens));
                if (count($matched) === 0) {
                    continue;
                }
                $scoredControls[] = ['ctrl' => $ctrl, 'matched' => $matched, 'score' => count($matched)];
            }

            usort($scoredControls, fn ($a, $b) => $b['score'] <=> $a['score']);
            foreach (array_slice($scoredControls, 0, 5) as $entry) {
                $ctrl = $entry['ctrl'];
                $matched = $entry['matched'];
                $key = 'ctrl_lib_'.$ctrl->id;
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_CONTROL,
                    'source' => ErmRecommendationDecision::SOURCE_CONTROL_LIBRARY,
                    'source_label' => 'Control Library ('.implode(', ', array_slice($matched, 0, 3)).')',
                    'title' => $ctrl->name,
                    'description' => 'Control '.$ctrl->control_code.' matched on: '.implode(', ', array_slice($matched, 0, 4)).'.',
                    'control_type' => $ctrl->control_type,
                    'target_id' => (int) $ctrl->id,
                    'target_code' => $ctrl->control_code,
                    'matched_terms' => array_slice($matched, 0, 5),
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => ['control_id' => (int) $ctrl->id, 'control_code' => $ctrl->control_code, 'matched_terms' => array_slice($matched, 0, 5)],
                ];
            }

            // 4. Phase I (Item 74): KRI Catalog recommendations by category/keyword overlap
            $catalogKris = KeyRiskIndicator::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->when(! empty($linkedKriIds), fn ($q) => $q->whereNotIn('id', $linkedKriIds))
                ->select(['id', 'kri_code', 'name', 'description', 'measurement_unit', 'measurement_frequency'])
                ->limit(150)
                ->get();

            $scoredKris = [];
            foreach ($catalogKris as $kri) {
                $procKey = 'proc_kri_'.$kri->id;
                $catKey = 'kri_cat_'.$kri->id;
                if (isset($seenKeys[$procKey]) || isset($seenKeys[$catKey])) {
                    continue;
                }
                $kriTokens = $this->tokenize(($kri->name ?? '').' '.($kri->description ?? ''));
                $matched = array_values(array_intersect($riskTokens, $kriTokens));
                if (count($matched) === 0) {
                    continue;
                }
                $scoredKris[] = ['kri' => $kri, 'matched' => $matched, 'score' => count($matched)];
            }

            usort($scoredKris, fn ($a, $b) => $b['score'] <=> $a['score']);
            foreach (array_slice($scoredKris, 0, 5) as $entry) {
                $kri = $entry['kri'];
                $matched = $entry['matched'];
                $key = 'kri_cat_'.$kri->id;
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_KRI,
                    'source' => ErmRecommendationDecision::SOURCE_KRI_CATALOG,
                    'source_label' => 'KRI Catalog ('.implode(', ', array_slice($matched, 0, 3)).')',
                    'title' => $kri->name,
                    'description' => 'KRI '.$kri->kri_code.' ('.($kri->measurement_frequency ?? 'periodic').') matched on: '.implode(', ', array_slice($matched, 0, 4)).'.',
                    'control_type' => null,
                    'target_id' => (int) $kri->id,
                    'target_code' => $kri->kri_code,
                    'matched_terms' => array_slice($matched, 0, 5),
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => ['kri_id' => (int) $kri->id, 'kri_code' => $kri->kri_code, 'matched_terms' => array_slice($matched, 0, 5)],
                ];
            }
        }

        $pending = count(array_filter($suggestions, fn ($s) => $s['status'] === 'pending'));
        $accepted = count(array_filter($suggestions, fn ($s) => $s['status'] === ErmRecommendationDecision::DECISION_ACCEPTED));
        $rejected = count(array_filter($suggestions, fn ($s) => $s['status'] === ErmRecommendationDecision::DECISION_REJECTED));

        return [
            'suggestions' => $suggestions,
            'decisions' => $decisions->map(fn (ErmRecommendationDecision $d) => [
                'id' => $d->id,
                'suggestion_key' => $d->suggestion_key,
                'recommendation_type' => $d->recommendation_type,
                'source' => $d->source,
                'title' => $d->title,
                'decision' => $d->decision,
                'decision_notes' => $d->decision_notes,
                'decided_by' => $d->decider?->name,
                'decided_at' => $d->decided_at?->toIso8601String(),
                'linked_entity_type' => $d->linked_entity_type,
                'linked_entity_id' => $d->linked_entity_id,
            ])->values()->all(),
            'summary' => [
                'total' => count($suggestions),
                'pending' => $pending,
                'accepted' => $accepted,
                'rejected' => $rejected,
            ],
        ];
    }

    /**
     * Record an explicit human accept/reject decision on a recommendation.
     *
     * Never auto-activates unreviewed controls or KRIs; if an existing tenant
     * Control or KRI is accepted via target_id, it links it cleanly to the Risk.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordDecision(Risk $risk, array $data, User $actor): ErmRecommendationDecision
    {
        $decision = (string) ($data['decision'] ?? '');
        if (! in_array($decision, [ErmRecommendationDecision::DECISION_ACCEPTED, ErmRecommendationDecision::DECISION_REJECTED], true)) {
            throw new InvalidArgumentException('Decision must be accepted or rejected.');
        }

        $recType = (string) ($data['recommendation_type'] ?? ErmRecommendationDecision::TYPE_CONTROL);
        if (! in_array($recType, [ErmRecommendationDecision::TYPE_CONTROL, ErmRecommendationDecision::TYPE_KRI, ErmRecommendationDecision::TYPE_RISK], true)) {
            throw new InvalidArgumentException('Invalid recommendation_type.');
        }

        $source = (string) ($data['source'] ?? ErmRecommendationDecision::SOURCE_RISK_LIBRARY);
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('Recommendation title is required.');
        }

        $suggestionKey = trim((string) ($data['suggestion_key'] ?? ''));
        if ($suggestionKey === '') {
            $suggestionKey = $source.'_'.$recType.'_'.substr(sha1(strtolower($title)), 0, 12);
        }

        $orgId = (int) $risk->organization_id;
        $linkedEntityType = null;
        $linkedEntityId = null;

        return DB::transaction(function () use (
            $risk,
            $orgId,
            $decision,
            $recType,
            $source,
            $title,
            $suggestionKey,
            $data,
            $actor,
            &$linkedEntityType,
            &$linkedEntityId
        ) {
            $targetId = isset($data['target_id']) && $data['target_id'] !== '' ? (int) $data['target_id'] : null;

            if ($decision === ErmRecommendationDecision::DECISION_ACCEPTED && $targetId !== null) {
                if ($recType === ErmRecommendationDecision::TYPE_CONTROL) {
                    $control = Control::query()
                        ->withoutGlobalScopes()
                        ->where('organization_id', $orgId)
                        ->find($targetId);

                    if ($control) {
                        $exists = DB::table('risk_control_mapping')
                            ->where('risk_id', $risk->id)
                            ->where('control_id', $control->id)
                            ->exists();

                        if (! $exists) {
                            DB::table('risk_control_mapping')->insert([
                                'risk_id' => $risk->id,
                                'control_id' => $control->id,
                                'is_key_control' => false,
                                'mapping_rationale' => Str::limit(
                                    'Accepted governed recommendation: '.($data['decision_notes'] ?: $title),
                                    250
                                ),
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }

                        $linkedEntityType = $control->getMorphClass();
                        $linkedEntityId = $control->id;
                    }
                } elseif ($recType === ErmRecommendationDecision::TYPE_KRI) {
                    $kri = KeyRiskIndicator::query()
                        ->withoutGlobalScopes()
                        ->where('organization_id', $orgId)
                        ->find($targetId);

                    if ($kri) {
                        if ($kri->risk_id === null) {
                            $kri->risk_id = $risk->id;
                            $kri->save();
                        }

                        $linkedEntityType = $kri->getMorphClass();
                        $linkedEntityId = $kri->id;
                    }
                }
            }

            $record = ErmRecommendationDecision::query()->create([
                'organization_id' => $orgId,
                'subject_type' => $risk->getMorphClass(),
                'subject_id' => $risk->id,
                'recommendation_type' => $recType,
                'source' => $source,
                'suggestion_key' => $suggestionKey,
                'title' => $title,
                'payload' => is_array($data['payload'] ?? null) ? $data['payload'] : null,
                'decision' => $decision,
                'decision_notes' => $data['decision_notes'] ?? null,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'linked_entity_type' => $linkedEntityType,
                'linked_entity_id' => $linkedEntityId,
            ]);

            AuditTrailService::record(
                $risk,
                'recommendation_'.$decision,
                'recommendation_'.$recType,
                null,
                [
                    'suggestion_key' => $suggestionKey,
                    'source' => $source,
                    'title' => $title,
                    'linked_entity_type' => $linkedEntityType,
                    'linked_entity_id' => $linkedEntityId,
                ],
                $data['decision_notes'] ?? "Human review {$decision} recommendation: {$title}"
            );

            return $record;
        });
    }

    /**
     * Phase I (Item 72) — Governed Process Risk Identification.
     *
     * Suggests candidate risks for a BusinessProcess from the tenant's active
     * Risk Library and existing Central Risk Register (excluding risks already
     * linked to the process) based on process description, objectives, and
     * activities. All suggestions are labelled as requiring human review and
     * are never auto-created or auto-linked.
     *
     * @return array{
     *     suggestions: list<array<string, mixed>>,
     *     decisions: list<array<string, mixed>>,
     *     summary: array{total: int, pending: int, accepted: int, rejected: int},
     *     governance_notice: string
     * }
     */
    public function suggestionsForProcess(BusinessProcess $process): array
    {
        $process->loadMissing(['activities']);

        $orgId = (int) $process->organization_id;
        $subjectType = $process->getMorphClass();

        $decisions = ErmRecommendationDecision::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $orgId)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $process->id)
            ->with('decider:id,name')
            ->orderByDesc('decided_at')
            ->get();

        $latestByKey = [];
        foreach ($decisions as $decision) {
            if (! isset($latestByKey[$decision->suggestion_key])) {
                $latestByKey[$decision->suggestion_key] = $decision;
            }
        }

        $linkedRiskIds = array_unique(array_merge(
            DB::table('risk_process_mappings')
                ->where('organization_id', $orgId)
                ->where('business_process_id', $process->id)
                ->pluck('risk_id')
                ->map(fn ($id) => (int) $id)
                ->all(),
            Risk::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('process_id', $process->id)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all()
        ));

        $linkedLibraryIds = ! empty($linkedRiskIds)
            ? Risk::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->whereIn('id', $linkedRiskIds)
                ->whereNotNull('library_item_id')
                ->pluck('library_item_id')
                ->map(fn ($id) => (int) $id)
                ->all()
            : [];

        $activityText = $process->activities
            ->map(fn ($a) => ($a->name ?? '').' '.($a->description ?? ''))
            ->implode(' ');

        $processTokens = $this->tokenize(implode(' ', array_filter([
            $process->name,
            $process->description,
            $process->objectives,
            $process->processGroup->name ?? null,
            $activityText,
        ])));

        $suggestions = [];
        $seenKeys = [];

        if (! empty($processTokens)) {
            // 1. Active Risk Library items matching process context & taxonomy
            $libraryItems = RiskLibraryItem::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->where('status', RiskLibraryItem::STATUS_ACTIVE)
                ->when(! empty($linkedLibraryIds), fn ($q) => $q->whereNotIn('id', $linkedLibraryIds))
                ->with('category:id,name')
                ->limit(150)
                ->get(['id', 'code', 'title', 'description', 'category_id', 'risk_source']);

            $scoredLibrary = [];
            foreach ($libraryItems as $item) {
                $itemTokens = $this->tokenize(implode(' ', array_filter([
                    $item->title,
                    $item->description,
                    $item->category?->name,
                    $item->risk_source,
                ])));
                $matched = array_values(array_intersect($processTokens, $itemTokens));
                if (count($matched) === 0) {
                    continue;
                }
                $scoredLibrary[] = ['item' => $item, 'matched' => $matched, 'score' => count($matched)];
            }

            usort($scoredLibrary, fn ($a, $b) => $b['score'] <=> $a['score']);
            foreach (array_slice($scoredLibrary, 0, 6) as $entry) {
                $item = $entry['item'];
                $matched = $entry['matched'];
                $key = 'proc_lib_risk_'.$item->id;
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_RISK,
                    'source' => ErmRecommendationDecision::SOURCE_RISK_LIBRARY,
                    'source_label' => 'Risk Library ('.$item->code.')',
                    'title' => $item->title,
                    'description' => $item->description
                        ? Str::limit($item->description, 180)
                        : 'Matched process context on: '.implode(', ', array_slice($matched, 0, 4)).'.',
                    'category_name' => $item->category?->name,
                    'target_id' => null,
                    'target_code' => $item->code,
                    'library_item_id' => (int) $item->id,
                    'matched_terms' => array_slice($matched, 0, 5),
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => ['library_item_id' => (int) $item->id, 'code' => $item->code, 'matched_terms' => array_slice($matched, 0, 5)],
                ];
            }

            // 2. Existing Central Risk Register risks matching process taxonomy/context
            $candidateRisks = Risk::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $orgId)
                ->when(! empty($linkedRiskIds), fn ($q) => $q->whereNotIn('id', $linkedRiskIds))
                ->with('category:id,name')
                ->limit(150)
                ->get(['id', 'risk_code', 'title', 'description', 'category_id', 'residual_rating']);

            $scoredRisks = [];
            foreach ($candidateRisks as $risk) {
                $rTokens = $this->tokenize(implode(' ', array_filter([
                    $risk->title,
                    $risk->description,
                    $risk->category?->name,
                ])));
                $matched = array_values(array_intersect($processTokens, $rTokens));
                if (count($matched) === 0) {
                    continue;
                }
                $scoredRisks[] = ['risk' => $risk, 'matched' => $matched, 'score' => count($matched)];
            }

            usort($scoredRisks, fn ($a, $b) => $b['score'] <=> $a['score']);
            foreach (array_slice($scoredRisks, 0, 6) as $entry) {
                $risk = $entry['risk'];
                $matched = $entry['matched'];
                $key = 'proc_reg_risk_'.$risk->id;
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                $latest = $latestByKey[$key] ?? null;
                $suggestions[] = [
                    'suggestion_key' => $key,
                    'recommendation_type' => ErmRecommendationDecision::TYPE_RISK,
                    'source' => ErmRecommendationDecision::SOURCE_TAXONOMY,
                    'source_label' => 'Central Risk Register ('.$risk->risk_code.')',
                    'title' => $risk->title,
                    'description' => 'Existing risk '.$risk->risk_code.' matched on: '.implode(', ', array_slice($matched, 0, 4)).'.',
                    'category_name' => $risk->category?->name,
                    'target_id' => (int) $risk->id,
                    'target_code' => $risk->risk_code,
                    'library_item_id' => null,
                    'matched_terms' => array_slice($matched, 0, 5),
                    'is_suggestion' => true,
                    'requires_human_review' => true,
                    'auto_activated' => false,
                    'status' => $latest->decision ?? 'pending',
                    'decided_by' => $latest?->decider?->name,
                    'decided_at' => $latest?->decided_at?->toIso8601String(),
                    'decision_notes' => $latest?->decision_notes,
                    'payload' => ['risk_id' => (int) $risk->id, 'risk_code' => $risk->risk_code, 'matched_terms' => array_slice($matched, 0, 5)],
                ];
            }
        }

        $pending = count(array_filter($suggestions, fn ($s) => $s['status'] === 'pending'));
        $accepted = count(array_filter($suggestions, fn ($s) => $s['status'] === ErmRecommendationDecision::DECISION_ACCEPTED));
        $rejected = count(array_filter($suggestions, fn ($s) => $s['status'] === ErmRecommendationDecision::DECISION_REJECTED));

        return [
            'suggestions' => $suggestions,
            'decisions' => $decisions->map(fn (ErmRecommendationDecision $d) => [
                'id' => $d->id,
                'suggestion_key' => $d->suggestion_key,
                'recommendation_type' => $d->recommendation_type,
                'source' => $d->source,
                'title' => $d->title,
                'decision' => $d->decision,
                'decision_notes' => $d->decision_notes,
                'decided_by' => $d->decider?->name,
                'decided_at' => $d->decided_at?->toIso8601String(),
                'linked_entity_type' => $d->linked_entity_type,
                'linked_entity_id' => $d->linked_entity_id,
            ])->values()->all(),
            'summary' => [
                'total' => count($suggestions),
                'pending' => $pending,
                'accepted' => $accepted,
                'rejected' => $rejected,
            ],
            'governance_notice' => 'Suggestions only — authorised users must review and accept before linking to this process.',
        ];
    }

    /**
     * Record an explicit human accept/reject decision on a Process risk suggestion.
     *
     * When accepted with a valid existing tenant Risk target_id, links the Risk
     * to the BusinessProcess via canonical risk_process_mappings. Never alters
     * risk scores, control effectiveness, or approval states.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordProcessDecision(BusinessProcess $process, array $data, User $actor): ErmRecommendationDecision
    {
        $decision = (string) ($data['decision'] ?? '');
        if (! in_array($decision, [ErmRecommendationDecision::DECISION_ACCEPTED, ErmRecommendationDecision::DECISION_REJECTED], true)) {
            throw new InvalidArgumentException('Decision must be accepted or rejected.');
        }

        $source = (string) ($data['source'] ?? ErmRecommendationDecision::SOURCE_RISK_LIBRARY);
        $title = trim((string) ($data['title'] ?? ''));
        if ($title === '') {
            throw new InvalidArgumentException('Recommendation title is required.');
        }

        $suggestionKey = trim((string) ($data['suggestion_key'] ?? ''));
        if ($suggestionKey === '') {
            $suggestionKey = $source.'_risk_'.substr(sha1(strtolower($title)), 0, 12);
        }

        $orgId = (int) $process->organization_id;
        $linkedEntityType = null;
        $linkedEntityId = null;

        return DB::transaction(function () use (
            $process,
            $orgId,
            $decision,
            $source,
            $title,
            $suggestionKey,
            $data,
            $actor,
            &$linkedEntityType,
            &$linkedEntityId
        ) {
            $targetId = isset($data['target_id']) && $data['target_id'] !== '' ? (int) $data['target_id'] : null;

            if ($decision === ErmRecommendationDecision::DECISION_ACCEPTED && $targetId !== null) {
                $risk = Risk::query()
                    ->withoutGlobalScopes()
                    ->where('organization_id', $orgId)
                    ->find($targetId);

                if ($risk) {
                    $exists = DB::table('risk_process_mappings')
                        ->where('organization_id', $orgId)
                        ->where('risk_id', $risk->id)
                        ->where('business_process_id', $process->id)
                        ->exists();

                    if (! $exists) {
                        DB::table('risk_process_mappings')->insert([
                            'organization_id' => $orgId,
                            'risk_id' => $risk->id,
                            'business_process_id' => $process->id,
                            'is_primary' => false,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    $linkedEntityType = $risk->getMorphClass();
                    $linkedEntityId = $risk->id;
                }
            }

            $record = ErmRecommendationDecision::query()->create([
                'organization_id' => $orgId,
                'subject_type' => $process->getMorphClass(),
                'subject_id' => $process->id,
                'recommendation_type' => ErmRecommendationDecision::TYPE_RISK,
                'source' => $source,
                'suggestion_key' => $suggestionKey,
                'title' => $title,
                'payload' => is_array($data['payload'] ?? null) ? $data['payload'] : null,
                'decision' => $decision,
                'decision_notes' => $data['decision_notes'] ?? null,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'linked_entity_type' => $linkedEntityType,
                'linked_entity_id' => $linkedEntityId,
            ]);

            AuditTrailService::record(
                $process,
                'recommendation_'.$decision,
                'recommendation_risk',
                null,
                [
                    'suggestion_key' => $suggestionKey,
                    'source' => $source,
                    'title' => $title,
                    'linked_entity_type' => $linkedEntityType,
                    'linked_entity_id' => $linkedEntityId,
                ],
                $data['decision_notes'] ?? "Human review {$decision} process risk suggestion: {$title}"
            );

            return $record;
        });
    }

    /**
     * Extract meaningful lowercase keywords for deterministic explainable matching.
     *
     * @return list<string>
     */
    private function tokenize(string $text): array
    {
        static $stopWords = [
            'with', 'from', 'that', 'this', 'have', 'will', 'your', 'their', 'about',
            'into', 'over', 'such', 'when', 'where', 'which', 'while', 'under', 'after',
            'before', 'between', 'through', 'during', 'without', 'within', 'process',
            'risk', 'risks', 'control', 'controls', 'bank', 'banking', 'ensure', 'ensures',
            'management', 'system', 'systems', 'business', 'operations', 'operational',
        ];

        $words = preg_split('/[^a-z0-9]+/i', strtolower($text)) ?: [];
        $tokens = [];
        foreach ($words as $word) {
            if (strlen($word) < 4 || in_array($word, $stopWords, true)) {
                continue;
            }
            $tokens[$word] = true;
        }

        return array_keys($tokens);
    }
}
