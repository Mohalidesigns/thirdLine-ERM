<?php

namespace App\Services\Pra\Ai;

use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\Pra\PraAiRun;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraReportTemplate;
use App\Models\Pra\PraRequest;
use App\Models\ScoringProfile;
use App\Models\User;
use App\Services\AuditTrailService;
use App\Services\Llm\LlmCall;
use App\Services\Llm\LlmGateway;
use App\Services\Pra\PraGraph;
use App\Services\Pra\PraStateMachine;
use App\Support\CanonicalJson;
use Illuminate\Support\Facades\DB;

class PraAiDrafter
{
    public const SERVICE_KEY = 'draft_assessment';

    public function __construct(
        private readonly LlmGateway $gateway,
        private readonly PraDocumentExtractor $extractor,
        private readonly PraCitationChecker $citationChecker,
        private readonly PraAiPolicy $policy,
        private readonly PraGraph $graph,
        private readonly PraStateMachine $machine,
        private readonly PraLearningContext $learning,
    ) {}

    public function available(PraRequest $request): bool
    {
        return $this->unavailableReason($request) === null;
    }

    public function unavailableReason(PraRequest $request): ?string
    {
        if (! $this->policy->endpoint()['self_hosted']) {
            return 'AI drafting is switched off: the configured model endpoint is not on this organisation\'s own host (PRA data never leaves it).';
        }

        $availability = $this->gateway->availability((int) $request->organization_id, 'pra', self::SERVICE_KEY);

        return $availability->allowed ? null : ($availability->reason ?? 'AI generation is unavailable.');
    }

    /**
     * Build context bundle, call LlmGateway, record pra_ai_runs (including refusals),
     * map proposed levels onto the tenant ScoringProfile, and persist an immutable ai_draft.
     *
     * @return array{ok: bool, reason: ?string, assessment: ?PraAssessment, ai_run: PraAiRun}
     */
    public function draft(PraRequest $request, ?User $actor = null): array
    {
        $request->loadMissing(['options', 'documents', 'considerations', 'scoringProfile']);

        $promptConfig = config('pra_prompts.draft_assessment');
        $promptVersion = (string) ($promptConfig['version'] ?? 'pra.draft.v2');

        // E5: PRA data goes to the bank's own host or nowhere. Refused before the
        // bundle is built and before any request is made.
        $endpoint = $this->policy->endpoint();
        if (! $endpoint['self_hosted']) {
            $refused = PraAiRun::create([
                'organization_id' => $request->organization_id,
                'pra_request_id' => $request->id,
                'triggered_by' => $actor?->id,
                'prompt_key' => self::SERVICE_KEY,
                'prompt_version' => $promptVersion,
                'model' => $endpoint['model'] ?: 'granite4:micro',
                'endpoint_profile' => $endpoint['profile'],
                'duration_ms' => 0,
                'input_digest' => hash('sha256', 'refused:'.$request->id),
                'outcome' => 'refused',
                'refusal_reason' => PraAiPolicy::REFUSAL_NOT_SELF_HOSTED,
            ]);

            return [
                'ok' => false,
                'reason' => 'The configured model endpoint is not on this organisation\'s own host, so nothing was sent.',
                'assessment' => null,
                'ai_run' => $refused,
            ];
        }

        $bundle = $this->buildContextBundle($request);
        $inputDigest = hash('sha256', CanonicalJson::encode([
            'items' => $bundle['items'],
            'learning' => $bundle['learning'],
        ]));
        $systemPrompt = (string) ($promptConfig['system'] ?? '');

        $profile = $this->scoringProfile($request);
        $template = $this->template($request);

        $prompt = $this->renderPrompt($bundle, $profile, $template?->sections ?? []);

        $outcome = $this->gateway->call(new LlmCall(
            organizationId: (int) $request->organization_id,
            module: 'pra',
            service: self::SERVICE_KEY,
            promptKey: self::SERVICE_KEY,
            promptVersion: $promptVersion,
            prompt: $prompt,
            system: $systemPrompt,
            budget: 'pra',
            subjectType: 'pra_request',
            subjectId: $request->id,
            userId: $actor?->id,
        ));

        $aiRun = PraAiRun::create([
            'organization_id' => $request->organization_id,
            'pra_request_id' => $request->id,
            'triggered_by' => $actor?->id,
            'prompt_key' => self::SERVICE_KEY,
            'prompt_version' => $promptVersion,
            'model' => $outcome->model ?: 'granite4:micro',
            'endpoint_profile' => $outcome->endpointProfile,
            'prompt_tokens' => $outcome->promptTokens,
            'completion_tokens' => $outcome->completionTokens,
            'total_tokens' => $outcome->totalTokens,
            'duration_ms' => $outcome->durationMs,
            'input_digest' => $inputDigest,
            'context_manifest' => $bundle['manifest'],
            'outcome' => $outcome->outcome->value,
            'refusal_reason' => $outcome->reason,
            'raw_response_json' => $outcome->succeeded() ? CanonicalJson::encode($outcome->data) : null,
        ]);

        if (! $outcome->succeeded()) {
            return [
                'ok' => false,
                'reason' => $outcome->reason ?? 'AI generation failed.',
                'assessment' => null,
                'ai_run' => $aiRun,
            ];
        }

        $assessment = $this->applyDraft($request, $aiRun, $outcome->data, $bundle['source_ids'], $profile, $template?->sections ?? [], $actor);

        return [
            'ok' => true,
            'reason' => null,
            'assessment' => $assessment,
            'ai_run' => $aiRun,
        ];
    }

    private function scoringProfile(PraRequest $request): ScoringProfile
    {
        return $request->scoringProfile
            ?? ScoringProfile::resolveFor((int) $request->organization_id)
            ?? ScoringProfile::fallback();
    }

    private function template(PraRequest $request): ?PraReportTemplate
    {
        return PraReportTemplate::query()
            ->where('organization_id', $request->organization_id)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->first();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $bundleSourceIds
     * @param  list<string>  $templateSections
     */
    private function applyDraft(
        PraRequest $request,
        PraAiRun $aiRun,
        array $data,
        array $bundleSourceIds,
        ScoringProfile $profile,
        array $templateSections,
        ?User $actor,
    ): PraAssessment {
        return DB::transaction(function () use ($request, $aiRun, $data, $bundleSourceIds, $profile, $templateSections, $actor): PraAssessment {
            $nextVersion = ((int) PraAssessment::query()->where('pra_request_id', $request->id)->max('version_number')) + 1;
            $priorVersion = PraAssessment::query()->where('pra_request_id', $request->id)->latest('version_number')->first();

            $optionsByCode = $request->options->keyBy('option_code');

            $assessment = PraAssessment::create([
                'organization_id' => $request->organization_id,
                'pra_request_id' => $request->id,
                'version_number' => $nextVersion,
                'version_type' => 'ai_draft',
                'parent_version_id' => $priorVersion?->id,
                'created_by' => $actor?->id,
                'pra_ai_run_id' => $aiRun->id,
                'overall_rating' => null,
                'recommendation' => $this->normaliseRecommendation($data['recommendation'] ?? null),
                'recommendation_rationale' => (string) ($data['recommendation_rationale'] ?? ''),
                'confidence_level' => $this->normaliseConfidence($data['overall_confidence_level'] ?? 'medium'),
                'confidence_reason' => (string) ($data['overall_confidence_reason'] ?? ''),
                'assumptions' => array_values((array) ($data['assumptions'] ?? [])),
                'report_sections' => $this->buildReportSections($data, $templateSections),
                'option_comparisons' => $this->buildOptionComparisons($data, $profile),
                'is_locked' => false,
            ]);

            $highestScore = 0.0;
            $highestRating = null;

            $maxLikelihood = max(1, count($profile->likelihood_scale ?? []) ?: 5);
            $maxImpact = max(1, count($profile->impact_scale ?? []) ?: 5);

            foreach (array_values((array) ($data['findings'] ?? [])) as $index => $findingData) {
                if (! is_array($findingData)) {
                    continue;
                }

                $likelihood = max(1, min($maxLikelihood, (int) ($findingData['proposed_likelihood'] ?? 1)));
                $impact = max(1, min($maxImpact, (int) ($findingData['proposed_impact'] ?? 1)));
                $score = (float) ($likelihood * $impact);
                $band = $profile->bandFor($score);
                $rating = (string) ($band['label'] ?? 'Medium');

                if ($score >= $highestScore) {
                    $highestScore = $score;
                    $highestRating = $rating;
                }

                $citation = $this->citationChecker->verify(
                    $bundleSourceIds,
                    array_values((array) ($findingData['source_ids'] ?? []))
                );

                $optionCode = $findingData['option_code'] ?? null;
                $optionId = $optionCode && $optionsByCode->has($optionCode) ? $optionsByCode->get($optionCode)->id : null;

                PraFinding::create([
                    'organization_id' => $request->organization_id,
                    'pra_assessment_id' => $assessment->id,
                    'pra_request_option_id' => $optionId,
                    'title' => (string) ($findingData['title'] ?? 'Untitled Risk Finding'),
                    'description' => (string) ($findingData['description'] ?? ''),
                    'risk_category' => $findingData['category'] ?? null,
                    'proposed_likelihood' => $likelihood,
                    'proposed_impact' => $impact,
                    'scoring_profile_id' => $profile->id,
                    'computed_score' => $score,
                    'computed_rating' => $rating,
                    'affected_control_ids' => array_values((array) ($findingData['affected_control_ids'] ?? [])),
                    'mitigations' => array_values((array) ($findingData['mitigations'] ?? [])),
                    'source_ids' => $citation['valid_ids'] !== [] ? $citation['valid_ids'] : array_values((array) ($findingData['source_ids'] ?? [])),
                    'citation_status' => $citation['status'],
                    'confidence_level' => $this->normaliseConfidence($findingData['confidence_level'] ?? $assessment->confidence_level),
                    'confidence_reason' => (string) ($findingData['confidence_reason'] ?? ''),
                    'ai_generated' => true,
                    'sort_order' => $index,
                ]);
            }

            if ($highestRating !== null) {
                $assessment->update(['overall_rating' => $highestRating]);
            }

            // ai_drafting (the controller path) and in_review (a direct call) both
            // become analyst_drafting. Any other status is left exactly as it is: an
            // AI draft must never reset a published request.
            if (in_array($request->status, ['ai_drafting', 'in_review'], true)) {
                $this->machine->transition($request, 'analyst_drafting', $actor, 'AI draft generated; analyst to review.');
            }

            AuditTrailService::record(
                $request,
                'pra_ai_draft_generated',
                'assessment_version',
                null,
                "v{$nextVersion} (ai_draft)",
                'AI draft risk assessment generated'
            );

            return $assessment->fresh(['findings']);
        });
    }

    /**
     * The prompt's input budget, derived from the window the gateway declares
     * (ADR 0032 A3), the way TPRM derives its own:
     *
     *   input_chars = floor((num_ctx - max_tokens) * chars_per_token) - overhead
     *
     * `overhead` is the system prompt plus the scaffolding (scoring matrix,
     * required sections, the id list) rendered around an empty bundle. Without
     * this the prompt was never fitted to the window and llama.cpp evicted its
     * earliest tokens, the system rules, without a trace.
     *
     * @param  list<string>  $candidateIds
     * @return array{num_ctx: ?int, max_tokens: int, chars_per_token: float, total_chars: ?int, overhead: int, input_chars: ?int}
     */
    public function inputBudget(PraRequest $request, array $candidateIds = []): array
    {
        $numCtx = config('llm.context.num_ctx');
        $numCtx = $numCtx !== null ? (int) $numCtx : null;
        $maxTokens = (int) config('services.llm.budgets.pra.max_tokens', 2400);
        $cpt = (float) config('pra.chars_per_token', 3.5);

        $system = (string) config('pra_prompts.draft_assessment.system', '');
        $scaffold = $this->renderPrompt(
            ['items' => [], 'source_ids' => $candidateIds, 'learning' => []],
            $this->scoringProfile($request),
            $this->template($request)?->sections ?? [],
        );
        $overhead = strlen($system) + strlen($scaffold);

        if ($numCtx === null) {
            return ['num_ctx' => null, 'max_tokens' => $maxTokens, 'chars_per_token' => $cpt, 'total_chars' => null, 'overhead' => $overhead, 'input_chars' => null];
        }

        $total = (int) floor(max(0, $numCtx - $maxTokens) * $cpt);

        return [
            'num_ctx' => $numCtx,
            'max_tokens' => $maxTokens,
            'chars_per_token' => $cpt,
            'total_chars' => $total,
            'overhead' => $overhead,
            'input_chars' => max(0, $total - $overhead),
        ];
    }

    /**
     * Assemble and FIT the context bundle: REQ, OPT, ANL, LIB, then DOC excerpts
     * take what remains, while tenant-scoped learning exemplars & feedback
     * (PRIOR:*, FB:*) take at most `budget_share` of the input budget.
     * Everything cut or left out is recorded in `manifest`, as ids, never text.
     *
     * @return array{items: array<string, mixed>, source_ids: list<string>, learning: array<string, mixed>, manifest: array<string, mixed>}
     */
    public function buildContextBundle(PraRequest $request): array
    {
        $tiers = [
            'REQ' => $this->requestItems($request),
            'OPT' => $this->optionItems($request),
            'ANL' => $this->considerationItems($request),
            'LIB' => $this->libraryItems($request),
        ];
        $docs = $this->documentItems($request);
        $learningSlice = $this->learning->forRequest($request);

        $candidateIds = array_merge(
            array_keys($tiers['REQ']), array_keys($tiers['OPT']), array_keys($tiers['ANL']),
            array_keys($tiers['LIB']), array_keys($docs),
        );
        $budget = $this->inputBudget($request, $candidateIds);
        $limit = $budget['input_chars'];

        $learningCandidates = $learningSlice['assessments'] + $learningSlice['feedback'];
        $budgetShare = max(0.0, min(0.5, (float) config('pra.ai.learning.budget_share', 0.25)));
        $reserve = ($limit !== null && $learningCandidates !== [])
            ? (int) floor($limit * $budgetShare)
            : 0;

        $included = [];
        $truncated = [];
        $omitted = [];
        $kept = ['REQ' => [], 'OPT' => [], 'ANL' => [], 'LIB' => [], 'DOC' => []];
        $used = 0;

        $fit = function (string $id, mixed $value, ?int $room) use (&$truncated, &$omitted): mixed {
            $cost = $this->cost($id, $value);
            if ($room === null || $cost <= $room) {
                return $value;
            }
            $shrunk = $this->shrink($value, max(0, $room - strlen($id) - 6));
            if ($shrunk === null) {
                $omitted[] = $id;

                return null;
            }
            $truncated[] = ['id' => $id, 'chars_before' => $cost, 'chars_after' => $this->cost($id, $shrunk)];

            return $shrunk;
        };

        foreach (['REQ', 'OPT', 'ANL', 'LIB'] as $tier) {
            foreach ($tiers[$tier] as $id => $value) {
                $room = $limit === null ? null : max(0, $limit - $reserve - $used);
                $value = $fit($id, $value, $room);
                if ($value === null) {
                    continue;
                }
                $kept[$tier][$id] = $value;
                $included[] = $id;
                $used += $this->cost($id, $value);
            }
        }

        // Documents take what remains (excluding the learning reserve), shortest first, each an equal share of it.
        uasort($docs, fn ($a, $b): int => $this->cost('', $a) <=> $this->cost('', $b));
        $left = count($docs);
        foreach ($docs as $id => $value) {
            $room = $limit === null ? null : (int) floor(max(0, $limit - $reserve - $used) / max(1, $left));
            $left--;
            $value = $fit($id, $value, $room);
            if ($value === null) {
                continue;
            }
            $kept['DOC'][$id] = $value;
            $included[] = $id;
            $used += $this->cost($id, $value);
        }

        // Fit learning items into the reserved share (never citable in allowed_source_ids).
        $keptLearning = [];
        $usedAssessments = [];
        $usedFeedback = [];
        $learningUsed = 0;
        $learningLimit = $limit === null ? null : max(0, min($reserve, $limit - $used) - 24);

        foreach ($learningSlice['assessments'] as $id => $value) {
            $room = $learningLimit === null ? null : max(0, $learningLimit - $learningUsed);
            $fitted = $fit($id, $value, $room);
            if ($fitted === null) {
                continue;
            }
            $keptLearning[$id] = $fitted;
            $usedAssessments[] = $id;
            $learningUsed += $this->cost($id, $fitted);
        }
        foreach ($learningSlice['feedback'] as $id => $value) {
            $room = $learningLimit === null ? null : max(0, $learningLimit - $learningUsed);
            $fitted = $fit($id, $value, $room);
            if ($fitted === null) {
                continue;
            }
            $keptLearning[$id] = $fitted;
            $usedFeedback[] = $id;
            $learningUsed += $this->cost($id, $fitted);
        }

        $items = [];
        foreach (['REQ', 'OPT', 'ANL', 'DOC', 'LIB'] as $tier) {
            $items += $kept[$tier];
        }

        return [
            'items' => $items,
            'source_ids' => array_keys($items),
            'learning' => $keptLearning,
            'manifest' => [
                'included' => $included,
                'truncated' => $truncated,
                'omitted' => $omitted,
                'learning' => [
                    'enabled' => $learningSlice['enabled'],
                    'assessments' => $usedAssessments,
                    'feedback' => $usedFeedback,
                ],
                'budget' => [
                    'num_ctx' => $budget['num_ctx'],
                    'max_tokens' => $budget['max_tokens'],
                    'input_chars' => $budget['input_chars'],
                ],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function requestItems(PraRequest $request): array
    {
        $out = [];
        foreach ([
            'REQ:title' => $request->title,
            'REQ:request_type' => $request->request_type,
            'REQ:current_process' => $request->current_process,
            'REQ:proposed_process' => $request->proposed_process,
            'REQ:justification' => $request->justification,
            'REQ:affected_applications' => $request->affected_applications,
        ] as $id => $value) {
            if (! empty($value)) {
                $out[$id] = $value;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function optionItems(PraRequest $request): array
    {
        $out = [];
        foreach ($request->options as $option) {
            $out["OPT:{$option->option_code}"] = ['title' => $option->title, 'description' => $option->description];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function considerationItems(PraRequest $request): array
    {
        $out = [];
        foreach ($request->considerations as $consideration) {
            $out["ANL:{$consideration->id}"] = ['type' => $consideration->consideration_type, 'title' => $consideration->title, 'notes' => $consideration->notes];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function documentItems(PraRequest $request): array
    {
        $out = [];
        foreach ($request->documents as $doc) {
            $text = $this->extractor->extract($doc);
            if ($text !== '') {
                $out["DOC:{$doc->id}#0"] = ['filename' => $doc->original_filename, 'source' => $doc->source, 'excerpt' => $text];
            }
        }

        return $out;
    }

    /**
     * Existing risks and controls (ERM-13.26): what the request was linked to
     * at intake, and what is linked to its affected applications (fixture 4).
     *
     * @return array<string, mixed>
     */
    private function libraryItems(PraRequest $request): array
    {
        $ids = $this->graph->linkedObjectIds($request)->all();

        foreach ($this->applicationNeighbours($request) as $id) {
            $ids[] = $id;
        }

        if ($ids === []) {
            return [];
        }

        $out = [];
        $objects = GraphObject::query()
            ->where('organization_id', $request->organization_id)
            ->whereIn('id', array_values(array_unique($ids)))
            ->with('objectType:id,code,name')
            ->orderBy('id')
            ->get();

        foreach ($objects as $obj) {
            $out['LIB:'.($obj->objectType?->code ?? 'object').':'.$obj->id] = [
                'code' => $obj->code,
                'name' => $obj->name,
                'description' => $obj->description !== null ? mb_substr((string) $obj->description, 0, 200) : null,
            ];
        }

        return $out;
    }

    /**
     * Risks and controls one hop from each affected application, in both
     * directions (ADR 0032 D6.20): up to `traversal_per_application` for each
     * application and `traversal_total` overall, ordered by id.
     *
     * @return list<int>
     */
    private function applicationNeighbours(PraRequest $request): array
    {
        $types = array_values((array) config('pra.ai.traversal_types', ['risk', 'control']));
        $perApp = (int) config('pra.ai.traversal_per_application', 10);
        $total = (int) config('pra.ai.traversal_total', 25);
        $orgId = (int) $request->organization_id;
        $found = [];

        foreach ((array) $request->affected_applications as $app) {
            if (count($found) >= $total) {
                break;
            }

            $appId = (int) ($app['id'] ?? 0);
            if ($appId <= 0) {
                continue;
            }

            $nodeId = ($app['source'] ?? null) === 'graph_object'
                ? GraphObject::query()->where('organization_id', $orgId)->whereKey($appId)->value('id')
                : GraphObject::query()->where('organization_id', $orgId)
                    ->where('source_model_type', 'bcms_application')->where('source_model_id', $appId)->value('id');

            if ($nodeId === null) {
                continue;
            }

            $neighbourIds = ObjectRelationship::query()
                ->where('organization_id', $orgId)
                ->where(fn ($q) => $q->where('from_object_id', $nodeId)->orWhere('to_object_id', $nodeId))
                ->get(['from_object_id', 'to_object_id'])
                ->map(fn ($r): int => (int) ($r->from_object_id === $nodeId ? $r->to_object_id : $r->from_object_id))
                ->unique()
                ->values();

            if ($neighbourIds->isEmpty()) {
                continue;
            }

            $matches = GraphObject::query()
                ->where('organization_id', $orgId)
                ->whereIn('id', $neighbourIds->all())
                ->whereHas('objectType', fn ($q) => $q->whereIn('code', $types))
                ->orderBy('id')
                ->limit($perApp)
                ->pluck('id');

            foreach ($matches as $id) {
                if (count($found) >= $total) {
                    break;
                }
                $found[] = (int) $id;
            }
        }

        return $found;
    }

    /** The characters an item costs in the prompt: its id, its JSON and the punctuation around them. */
    private function cost(string $id, mixed $value): int
    {
        return strlen($id) + strlen(CanonicalJson::encode($value)) + 6;
    }

    /**
     * Cut a value down to at most $limit characters of JSON by shortening its
     * longest strings. Null when there is nothing left worth sending.
     */
    private function shrink(mixed $value, int $limit): mixed
    {
        if ($limit < 40) {
            return null;
        }

        if (is_string($value)) {
            return mb_substr($value, 0, max(0, $limit - 4));
        }

        if (! is_array($value)) {
            return strlen(CanonicalJson::encode($value)) <= $limit ? $value : null;
        }

        for ($i = 0; $i < 60; $i++) {
            if (strlen(CanonicalJson::encode($value)) <= $limit) {
                return $value;
            }

            $longest = null;
            $longestLen = 0;
            array_walk_recursive($value, function (&$leaf) use (&$longest, &$longestLen): void {
                if (is_string($leaf) && mb_strlen($leaf) > $longestLen) {
                    $longestLen = mb_strlen($leaf);
                    $longest = &$leaf;
                }
            });

            if ($longest === null || $longestLen <= 24) {
                return null;
            }

            $longest = mb_substr($longest, 0, max(24, (int) floor($longestLen * 0.7)));
            unset($longest);
        }

        return null;
    }

    /**
     * @param  array{items: array<string, mixed>, source_ids: list<string>, learning?: array<string, mixed>}  $bundle
     * @param  list<string>  $templateSections
     */
    private function renderPrompt(array $bundle, ScoringProfile $profile, array $templateSections): string
    {
        $payload = [
            'scoring_matrix' => [
                'name' => $profile->name,
                'likelihood_scale' => $profile->likelihood_scale,
                'impact_scale' => $profile->impact_scale,
            ],
            'required_report_sections' => $templateSections,
            'allowed_source_ids' => $bundle['source_ids'],
            'context_bundle' => $bundle['items'],
        ];

        if (! empty($bundle['learning'])) {
            $payload['learning_context'] = $bundle['learning'];
        }

        return "Analyse the following PRA context bundle and return valid JSON:\n".CanonicalJson::encode($payload);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $templateSections
     * @return array<string, mixed>
     */
    private function buildReportSections(array $data, array $templateSections): array
    {
        $sections = is_array($data['report_sections'] ?? null) ? $data['report_sections'] : [];

        // ERM-13.33 / ADR 0032 D6.21: a template section the model left out is
        // stored as null and listed, never back-filled with unrelated data. The
        // analyst sees "Not drafted" and writes it.
        $missing = [];
        foreach ($templateSections as $sectionName) {
            if (! array_key_exists($sectionName, $sections) || $sections[$sectionName] === null || $sections[$sectionName] === '') {
                $sections[$sectionName] = null;
                $missing[] = $sectionName;
            }
        }
        if ($missing !== []) {
            $sections['_missing'] = $missing;
        }
        if (! empty($data['unrecognised_references'])) {
            $sections['unrecognised_references'] = array_values((array) $data['unrecognised_references']);
        }

        return $sections;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function buildOptionComparisons(array $data, ScoringProfile $profile): array
    {
        $raw = is_array($data['option_comparisons'] ?? null) ? $data['option_comparisons'] : [];
        $maxLikelihood = max(1, count($profile->likelihood_scale ?? []) ?: 5);
        $maxImpact = max(1, count($profile->impact_scale ?? []) ?: 5);

        $out = [];
        foreach ($raw as $code => $item) {
            if (! is_array($item)) {
                continue;
            }
            $l = max(1, min($maxLikelihood, (int) ($item['proposed_likelihood'] ?? 1)));
            $i = max(1, min($maxImpact, (int) ($item['proposed_impact'] ?? 1)));
            $score = $l * $i;
            $band = $profile->bandFor($score);

            $out[$code] = [
                'computed_score' => $score,
                'computed_rating' => (string) ($band['label'] ?? 'Medium'),
                'recommendation' => $this->normaliseRecommendation($item['recommendation'] ?? null),
                'rationale' => (string) ($item['rationale'] ?? ''),
            ];
        }

        return $out;
    }

    private function normaliseRecommendation(?string $value): string
    {
        return in_array($value, ['proceed', 'proceed_with_conditions', 'escalate'], true)
            ? $value
            : 'proceed_with_conditions';
    }

    private function normaliseConfidence(?string $value): string
    {
        return in_array($value, ['low', 'medium', 'high'], true) ? $value : 'medium';
    }
}
