<?php

namespace Tests\Feature\Pra;

use App\Authorization\RiskPermissionCatalog;
use App\Jobs\Pra\GeneratePraDraftJob;
use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectRelationshipType;
use App\Models\ObjectType;
use App\Models\Pra\PraAiRun;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraCondition;
use App\Models\Pra\PraFeedback;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraSignature;
use App\Models\Pra\PraStageEvent;
use App\Models\RiskAuditTrail;
use App\Models\User;
use App\Models\WorkflowDefinition;
use App\Services\Pra\Ai\PraAiDrafter;
use App\Services\Pra\PraApprovalService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use ReflectionMethod;
use Spatie\Permission\Models\Permission;
use ThirdLine\Reporting\DocumentRenderer;

/**
 * QA-0 (PRA fix cycle 1): the tests ADR 0032 demands that no earlier suite covered.
 * Every assertion states what the ADR requires. A failure is a production defect
 * unless it is a fixture error, which is reported separately.
 */
class PraQaAdr0032Test extends PraQaTestCase
{
    private const OK = ['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high'];

    private function fakeLlm(array $payload = self::OK): void
    {
        Http::fake([
            '*/api/tags' => Http::response(['models' => []], 200),
            '*/api/generate' => Http::response([
                'response' => json_encode($payload), 'prompt_eval_count' => 10, 'eval_count' => 10,
            ], 200),
        ]);
    }

    /** @return array<string, mixed> */
    private function publishedGraph(): array
    {
        $def = WorkflowDefinition::withoutGlobalScopes()
            ->where('organization_id', $this->org->id)->where('code', 'pra_assessment_approval')
            ->where('is_published', true)->first();
        $this->assertNotNull($def, 'ADR 0032 D1.1: provision() must install pra_assessment_approval.');

        return (array) $def->definition;
    }

    /** Everything the model was sent in one string (system + prompt + any other field). */
    private function sentBody(): string
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0]->body())->implode("\n");
    }

    /** @return array<string, mixed> */
    private function manifest(PraAiRun $run): array
    {
        $m = $run->getRawOriginal('context_manifest');

        return is_string($m) ? (array) json_decode($m, true) : (array) $m;
    }

    /** "PRIOR:12" / 12 / "12" → 12 */
    private function ids(array $items): array
    {
        return array_map(fn ($i) => (int) preg_replace('/\D+/', '', (string) (is_array($i) ? ($i['id'] ?? '') : $i)), $items);
    }

    /** An approved prior assessment of this tenant whose single finding carries $marker. */
    private function exemplar(string $marker, string $status = 'approved', ?\DateTimeInterface $finalisedAt = null, array $reqAttrs = []): PraAssessment
    {
        $req = $this->qaRequest($status, ['requester_id' => $this->requester2->id, 'overall_rating' => 'Medium'] + $reqAttrs);
        $final = $this->qaFinal($req, 'Medium');
        PraFinding::where('pra_assessment_id', $final->id)->update(['title' => $marker]);
        if ($finalisedAt) {
            PraAssessment::where('id', $final->id)->update(['finalised_at' => $finalisedAt]);
        }

        return $final->fresh();
    }

    private function feedback(PraRequest $on, PraAssessment $a, string $comment, ?int $rating = 1): PraFeedback
    {
        return PraFeedback::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $on->id, 'pra_assessment_id' => $a->id,
            'user_id' => $this->analyst->id, 'rating' => $rating, 'thumbs' => 'down', 'comment' => $comment,
        ]);
    }

    /* ================================================================== *
     * A1 / D1 — approvers are configured in the workflow
     * ================================================================== */

    #[Test]
    public function a1_the_library_ships_pra_assessment_approval_as_its_eleventh_blueprint_with_the_canonical_assignee_keys(): void
    {
        $this->assertCount(11, \App\Services\Workflow\WorkflowLibrary::definitions(), 'ADR 0032 D1.1: the library has 11 blueprints.');
        $this->assertArrayHasKey('pra_assessment_approval', \App\Services\Workflow\WorkflowLibrary::byCode());

        $graph = $this->publishedGraph();
        $nodes = collect($graph['nodes'])->keyBy('code');

        $expected = ['risk_manager_approval' => 'risk-manager', 'head_of_erm_approval' => 'head-of-erm', 'cro_approval' => 'chief-risk-officer'];
        foreach ($expected as $code => $role) {
            $node = $nodes[$code] ?? null;
            $this->assertNotNull($node, "node {$code} missing");
            $this->assertArrayNotHasKey('assignee', $node, 'A1: `assignee` is read by nothing; the keys are assignee_rule / assignee_config.');
            $this->assertSame('role', $node['assignee_rule'] ?? null, "{$code} assignee_rule");
            $this->assertContains($role, (array) ($node['assignee_config']['roles'] ?? []), "{$code} must be assigned to {$role}");
            $this->assertSame('pra.approval.act', $node['required_permission'] ?? null);
            $this->assertSame(72, (int) ($node['sla_hours'] ?? 0));
            $this->assertTrue((bool) ($node['allow_return'] ?? false));
        }
        $this->assertStringNotContainsString('board-member', json_encode($graph), 'board-member is removed from the approvers.');
        $this->assertArrayNotHasKey('committee_approval', $nodes->all());
        $this->assertArrayNotHasKey('manager_approval', $nodes->all());
    }

    #[Test]
    public function a1_the_open_task_is_offered_to_the_role_holder_and_to_nobody_else(): void
    {
        $engine = app(\App\Services\Workflow\WorkflowEngine::class);
        [, , $inst] = $this->qaPendingApproval('Low');
        $task = $this->qaOpenTask($inst);

        $this->assertTrue($engine->canAct($task, $this->manager), 'A1: the risk manager must be a candidate; an unread assignee key offers the task to nobody.');
        foreach ([$this->cro, $this->headOfErm, $this->requester, $this->analyst, $this->outsider] as $other) {
            $this->assertFalse($engine->canAct($task, $other), 'Only the level-1 role may act on level 1.');
        }
    }

    #[Test]
    public function d1_5_the_definition_guard_refuses_a_published_definition_pra_cannot_use_and_names_the_node(): void
    {
        $def = WorkflowDefinition::withoutGlobalScopes()->where('organization_id', $this->org->id)
            ->where('code', 'pra_assessment_approval')->where('is_published', true)->firstOrFail();

        // (a) the level-1 approval loses its reject edge
        $graph = (array) $def->definition;
        $graph['edges'] = array_values(array_filter(
            $graph['edges'],
            fn ($e) => ! (($e['from'] ?? null) === 'risk_manager_approval' && str_contains($e['when'] ?? '', "'reject'"))
        ));
        $this->republish($def, $graph);
        $req = $this->qaRequest('finalised', ['overall_rating' => 'Low']);
        $this->qaFinal($req);
        try {
            app(PraApprovalService::class)->submitForApproval($req, $this->analyst);
            $this->fail('A definition with an approval node that cannot reject was accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('risk_manager_approval', json_encode($e->errors()), 'The message must name the node.');
        }
        $this->assertSame('finalised', $req->fresh()->status);

        // (b) a role that does not hold pra.approval.act
        $def2 = WorkflowDefinition::withoutGlobalScopes()->where('code', 'pra_assessment_approval')->where('organization_id', $this->org->id)->where('is_published', true)->firstOrFail();
        $graph = (array) $def2->definition;
        foreach ($graph['nodes'] as &$n) {
            if ($n['code'] === 'head_of_erm_approval') {
                $n['assignee_config'] = ['roles' => ['ghost-role-without-grants']];
            }
        }
        unset($n);
        $graph['edges'] = (array) $def->definition['edges']; // restore the reject edge
        $this->republish($def2, $graph);
        $req2 = $this->qaRequest('finalised', ['overall_rating' => 'High']);
        $this->qaFinal($req2, 'High');
        try {
            app(PraApprovalService::class)->submitForApproval($req2, $this->analyst);
            $this->fail('A definition naming a role without pra.approval.act was accepted.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('head_of_erm_approval', json_encode($e->errors()));
        }
    }

    private function republish(WorkflowDefinition $old, array $graph): void
    {
        $next = $old->replicate();
        $next->forceFill(['definition' => $graph, 'version' => $old->version + 1, 'is_published' => true]);
        $next->save();
        WorkflowDefinition::withoutGlobalScopes()->whereKey($old->id)->update(['is_published' => false]);
    }

    #[Test]
    public function d1_6_head_of_erm_is_a_catalogue_role_with_the_pra_grants_and_board_member_cannot_approve(): void
    {
        $roles = (new RiskPermissionCatalog)->roles();
        $this->assertArrayHasKey('head-of-erm', $roles, 'ADR 0032 D1.6: head-of-erm does not exist in the catalogue.');
        $this->assertContains('pra.approval.act', $roles['head-of-erm']);
        $this->assertContains('pra.analytics.analyst', $roles['head-of-erm']);
        $this->assertContains('pra.analytics.analyst', $roles['risk-manager']);
        $this->assertContains('pra.analytics.analyst', $roles['chief-risk-officer'], 'chief-risk-officer inherits by spreading $riskManager.');
        $this->assertNotContains('pra.analytics.analyst', $roles['risk-analyst'], 'No peer surveillance: the analyst role must not see per-analyst metrics.');
        $this->assertNotContains('pra.approval.act', $roles['board-member']);
        $this->assertContains('head-of-erm', (array) config('authorization.full_org_roles'));
    }

    #[Test]
    public function d1_4_who_may_decide_is_the_engines_answer_a_decide_through_another_requests_url_is_refused(): void
    {
        [$reqA, , $instA] = $this->qaPendingApproval('Low');
        [$reqB, , $instB] = $this->qaPendingApproval('Low');

        $this->actingAs($this->manager)->post(route('pra.approval.decide', $reqA), [
            'task_id' => $this->qaOpenTask($instB)->id, 'decision' => 'approve', 'attested' => 1,
        ])->assertNotFound();

        $this->assertSame(0, PraSignature::count());
        $this->assertSame(1, $instB->fresh()->tasks()->open()->count());
        $this->assertSame(1, $instA->fresh()->tasks()->open()->count());
    }

    #[Test]
    public function d1_4_a_task_that_is_not_open_or_belongs_to_a_non_pra_instance_is_a_404(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('Low');
        $task = $this->qaOpenTask($inst);
        $this->qaApprove($req, $inst, $this->manager);

        $this->actingAs($this->manager)->post(route('pra.approval.decide', $req), [
            'task_id' => $task->id, 'decision' => 'approve', 'attested' => 1,
        ])->assertNotFound();
        $this->assertSame(1, PraSignature::count());
    }

    /* ================================================================== *
     * A3 / E3 — the prompt fits the window and the manifest says what was cut
     * ================================================================== */

    #[Test]
    public function a3_an_oversized_request_is_fitted_to_the_4096_token_window_and_the_system_rules_survive(): void
    {
        $this->fakeLlm();
        $req = $this->qaRequest('in_review', [
            'justification' => str_repeat('Long justification sentence about the product. ', 600),
            'proposed_process' => str_repeat('Proposed process detail. ', 600),
            'current_process' => str_repeat('Current process detail. ', 600),
        ]);
        $this->exemplar('LEARN-FILLER-1');

        $this->assertTrue(app(PraAiDrafter::class)->draft($req, $this->analyst)['ok']);

        $sent = collect(Http::recorded())->first(fn ($p) => str_contains($p[0]->url(), 'generate'))[0]->data();
        $system = (string) config('pra_prompts.draft_assessment.system');
        $total = strlen((string) ($sent['prompt'] ?? '')) + strlen((string) ($sent['system'] ?? ''));
        $window = (int) floor((4096 - 2400) * 3.5);

        $this->assertLessThanOrEqual($window, $total, "A3: prompt+system is {$total} chars; the window holds about {$window}. llama.cpp would evict the system rules.");
        $this->assertStringContainsString($system, (string) ($sent['system'] ?? ''), 'The system rules must be sent intact.');

        $manifest = $this->manifest(PraAiRun::latest('id')->firstOrFail());
        $this->assertSame(4096, (int) ($manifest['budget']['num_ctx'] ?? 0));
        $this->assertSame(2400, (int) ($manifest['budget']['max_tokens'] ?? 0));
        $this->assertGreaterThan(0, (int) ($manifest['budget']['input_chars'] ?? 0));
        $this->assertLessThanOrEqual($window, (int) $manifest['budget']['input_chars']);
        $this->assertNotEmpty(array_merge((array) ($manifest['truncated'] ?? []), (array) ($manifest['omitted'] ?? [])), 'Everything cut or omitted must be recorded.');
        $this->assertStringNotContainsString('Long justification sentence', json_encode($manifest), 'E3: the manifest holds ids, never text.');
    }

    /* ================================================================== *
     * D4 — AI learns by tenant-scoped retrieval
     * ================================================================== */

    #[Test]
    public function d4_the_learning_slice_is_capped_at_three_exemplars_and_five_feedback_notes_and_the_prompt_matches_the_manifest(): void
    {
        $this->fakeLlm();
        $exemplars = [];
        foreach (range(1, 6) as $i) {
            $exemplars[$i] = $this->exemplar("EX-MARK-{$i}");
        }
        $fbReq = $this->qaRequest('closed');
        $fbA = $this->qaFinal($fbReq, 'Low');
        foreach (range(1, 8) as $i) {
            $this->feedback($fbReq, $fbA, "FB-MARK-{$i}");
        }

        $new = $this->qaRequest('in_review');
        $this->assertTrue(app(PraAiDrafter::class)->draft($new, $this->analyst)['ok']);

        $learning = $this->manifest(PraAiRun::latest('id')->firstOrFail())['learning'] ?? null;
        $this->assertIsArray($learning, 'context_manifest.learning is missing.');
        $usedA = $this->ids((array) $learning['assessments']);
        $usedF = $this->ids((array) $learning['feedback']);
        $this->assertGreaterThanOrEqual(1, count($usedA), 'Learning supplied no exemplar although six qualify.');
        $this->assertLessThanOrEqual(3, count($usedA), 'D4: at most 3 exemplars.');
        $this->assertGreaterThanOrEqual(1, count($usedF));
        $this->assertLessThanOrEqual(5, count($usedF), 'D4: at most 5 feedback notes.');

        $body = $this->sentBody();
        foreach ($exemplars as $i => $a) {
            $this->assertSame(in_array($a->id, $usedA, true), str_contains($body, "EX-MARK-{$i}"), "EX-MARK-{$i}: the prompt and the manifest disagree about what was shown.");
        }
        foreach (PraFeedback::orderBy('id')->get() as $i => $f) {
            $this->assertSame(in_array($f->id, $usedF, true), str_contains($body, 'FB-MARK-'.($i + 1)), 'feedback: the prompt and the manifest disagree.');
        }
    }

    #[Test]
    public function d4_only_approved_and_later_finals_within_the_lookback_are_exemplars_and_no_person_is_named(): void
    {
        $this->fakeLlm();
        $this->requester2->update(['name' => 'Zed Hidden Requester']);
        $this->exemplar('EX-GOOD');
        $this->exemplar('EX-INREVIEW', 'in_review');
        $this->exemplar('EX-WITHDRAWN', 'withdrawn');
        $this->exemplar('EX-STALE', 'approved', now()->subMonths(30));

        app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);
        $body = $this->sentBody();

        $this->assertStringContainsString('EX-GOOD', $body);
        foreach (['EX-INREVIEW', 'EX-WITHDRAWN', 'EX-STALE'] as $bad) {
            $this->assertStringNotContainsString($bad, $body, "{$bad} must not be an exemplar (status/lookback rule).");
        }
        $this->assertStringNotContainsString('Zed Hidden Requester', $body, 'D4: an exemplar carries no person name.');
    }

    #[Test]
    public function d4_the_current_request_is_never_its_own_exemplar_and_ranking_is_deterministic(): void
    {
        $this->fakeLlm();
        $self = $this->exemplar('EX-SELF', 'approved');
        $this->exemplar('EX-OTHER');
        $current = PraRequest::findOrFail($self->pra_request_id);

        app(PraAiDrafter::class)->draft($current, $this->analyst);
        app(PraAiDrafter::class)->draft($current->fresh(), $this->analyst);

        $this->assertStringNotContainsString('EX-SELF', $this->sentBody());
        $digests = PraAiRun::orderBy('id')->pluck('input_digest')->all();
        $this->assertCount(2, $digests);
        $this->assertSame($digests[0], $digests[1], 'No embeddings, no randomness: the same inputs must give the same digest.');
    }

    #[Test]
    public function d4_learning_can_be_switched_off_by_config_and_by_the_tenant_setting(): void
    {
        $this->fakeLlm();
        $this->exemplar('EX-SWITCH');

        config(['pra.ai.learning.enabled' => false]);
        app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);
        $this->assertStringNotContainsString('EX-SWITCH', $this->sentBody(), 'pra.ai.learning.enabled=false must stop retrieval.');

        config(['pra.ai.learning.enabled' => true]);
        $this->org->update(['settings' => ['pra_ai_enabled' => true, 'pra_ai_learning_enabled' => false]]);
        Http::fake(['*' => Http::response(['response' => json_encode(self::OK)], 200)]);
        app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);
        $this->assertStringNotContainsString('EX-SWITCH', $this->sentBody(), 'The tenant setting must stop retrieval.');

        $this->org->update(['settings' => ['pra_ai_enabled' => true, 'pra_ai_learning_enabled' => true]]);
        Http::fake(['*' => Http::response(['response' => json_encode(self::OK)], 200)]);
        app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);
        $this->assertStringContainsString('EX-SWITCH', $this->sentBody(), 'With both switches on, retrieval is the default.');
    }

    #[Test]
    public function d4_learning_items_are_calibration_not_evidence_and_are_never_cited(): void
    {
        $this->exemplar('EX-CITE');
        $prior = PraAssessment::where('version_type', 'final')->firstOrFail();
        $fb = $this->feedback(PraRequest::findOrFail($prior->pra_request_id), $prior, 'FB-CITE');
        $this->fakeLlm([
            'findings' => [
                ['title' => 'OnlyPrior', 'proposed_likelihood' => 2, 'proposed_impact' => 2, 'source_ids' => ["PRIOR:{$prior->id}"]],
                ['title' => 'OnlyFeedback', 'proposed_likelihood' => 2, 'proposed_impact' => 2, 'source_ids' => ["FB:{$fb->id}"]],
                ['title' => 'PriorPlusReal', 'proposed_likelihood' => 2, 'proposed_impact' => 2, 'source_ids' => ["PRIOR:{$prior->id}", 'REQ:title']],
            ],
            'recommendation' => 'proceed', 'overall_confidence_level' => 'high',
        ]);
        \App\Models\ScoringProfile::create(\App\Support\Scoring\ScoringProfileTemplates::default('NGN', [
            'organization_id' => $this->org->id, 'code' => 'QA_5X5', 'name' => 'QA 5x5', 'is_default' => true,
        ]));

        $a = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst)['assessment'];
        $by = $a->findings->keyBy('title');

        $this->assertSame('unsupported', $by['OnlyPrior']->citation_status, 'D4: a finding citing only PRIOR:* is unsupported.');
        $this->assertSame('unsupported', $by['OnlyFeedback']->citation_status, 'D4: a finding citing only FB:* is unsupported.');
        $this->assertSame('supported', $by['PriorPlusReal']->citation_status, 'A real source alongside PRIOR:* still supports the finding.');
    }

    #[Test]
    public function d4_learning_is_never_shown_to_a_requester(): void
    {
        $this->fakeLlm();
        $this->exemplar('EX-REQUESTER-HIDDEN');
        $req = $this->qaRequest('in_review');
        app(PraAiDrafter::class)->draft($req, $this->analyst);

        $this->actingAs($this->requester)->get(route('pra.requests.show', $req))->assertOk()
            ->assertDontSee('EX-REQUESTER-HIDDEN')->assertDontSee('context_manifest')->assertDontSee('Learned from');
    }

    #[Test]
    public function e5_a_refused_draft_records_outcome_refused_and_the_reason_and_sends_nothing(): void
    {
        $this->fakeLlm();
        config(['llm.profiles.local-ollama.endpoint' => 'https://api.vendor-ai.example.com']);

        $res = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);

        $this->assertFalse($res['ok']);
        Http::assertNothingSent();
        $run = PraAiRun::latest('id')->first();
        $this->assertNotNull($run, 'A refusal must leave a run row.');
        $this->assertSame('refused', $run->outcome);
        $this->assertSame('endpoint_not_self_hosted', $run->refusal_reason);
    }

    #[Test]
    public function e5_private_ranges_are_self_hosted_nearby_public_ranges_and_hostnames_are_not_and_there_is_no_dns_lookup(): void
    {
        $cases = [
            'http://10.4.5.6:11434' => true, 'http://172.16.0.9:11434' => true, 'http://172.31.255.1:11434' => true,
            'http://192.168.1.5:11434' => true, 'http://127.0.0.1:11434' => true, 'http://[::1]:11434' => true,
            'http://172.32.0.1:11434' => false, 'http://192.169.0.1:11434' => false, 'http://11.0.0.1:11434' => false,
            'http://ollama.internal.example:11434' => false,
        ];
        foreach ($cases as $endpoint => $allowed) {
            Http::fake(['*' => Http::response(['response' => json_encode(self::OK)], 200)]);
            config(['llm.profiles.local-ollama.endpoint' => $endpoint]);
            $res = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);
            $this->assertSame($allowed, $res['ok'], "E5: {$endpoint} should be ".($allowed ? 'allowed' : 'refused'));
        }

        config(['pra.ai.self_hosted_hosts' => ['ollama.internal.example']]);
        Http::fake(['*' => Http::response(['response' => json_encode(self::OK)], 200)]);
        config(['llm.profiles.local-ollama.endpoint' => 'http://ollama.internal.example:11434']);
        $this->assertTrue(app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst)['ok'], 'A host listed in pra.ai.self_hosted_hosts is allowed.');
    }

    #[Test]
    public function e5_a_profile_with_a_per_token_cost_is_treated_as_a_vendor_and_refused(): void
    {
        $this->fakeLlm();
        config(['llm.profiles.local-ollama.unit_cost_per_1k_tokens_minor' => 25]);

        $this->assertFalse(app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst)['ok']);
        Http::assertNothingSent();
    }

    #[Test]
    public function e3_raw_responses_are_pruned_after_ninety_days_by_a_scheduled_command_and_nothing_else_is_touched(): void
    {
        $req = $this->qaRequest('in_review');
        $mk = fn (int $daysOld) => PraAiRun::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'prompt_key' => 'pra.draft', 'prompt_version' => 'v2',
            'model' => 'granite', 'input_digest' => str_repeat('a', 64), 'outcome' => 'ok',
            'raw_response_json' => '{"secret":"RAW"}', 'created_at' => now()->subDays($daysOld), 'updated_at' => now()->subDays($daysOld),
        ]);
        $old = $mk(100);
        $young = $mk(10);

        Artisan::call('pra:prune-ai-responses');

        $this->assertNull($old->fresh()->raw_response_json, 'E3: raw responses older than 90 days must be nulled.');
        $this->assertSame('{"secret":"RAW"}', $young->fresh()->raw_response_json);
        $this->assertSame('ok', $old->fresh()->outcome);
        $this->assertSame(str_repeat('a', 64), $old->fresh()->input_digest, 'The run row itself is permanent.');

        Artisan::call('schedule:list');
        $this->assertStringContainsString('pra:prune-ai-responses', Artisan::output());
    }

    #[Test]
    public function e3_the_prune_command_is_a_no_op_while_the_module_is_off(): void
    {
        $req = $this->qaRequest('in_review');
        $run = PraAiRun::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'prompt_key' => 'pra.draft', 'prompt_version' => 'v2',
            'model' => 'granite', 'input_digest' => str_repeat('b', 64), 'outcome' => 'ok',
            'raw_response_json' => '{"x":1}', 'created_at' => now()->subDays(200), 'updated_at' => now()->subDays(200),
        ]);
        config(['features.pra' => false]);

        Artisan::call('pra:prune-ai-responses');

        $this->assertNotNull($run->fresh()->raw_response_json, 'ADR 0032 D6.24: no-op while features.pra is off.');
    }

    #[Test]
    public function e3_raw_response_json_is_never_in_a_requester_payload(): void
    {
        $req = $this->qaRequest('in_review');
        PraAiRun::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'prompt_key' => 'pra.draft', 'prompt_version' => 'v2',
            'model' => 'granite', 'input_digest' => str_repeat('c', 64), 'outcome' => 'ok', 'raw_response_json' => '{"leak":"RAW-MODEL-OUTPUT"}',
        ]);

        $this->actingAs($this->requester)->get(route('pra.requests.show', $req))->assertOk()->assertDontSee('RAW-MODEL-OUTPUT');
    }

    /* ================================================================== *
     * A4 / D6.19 — graph sync
     * ================================================================== */

    #[Test]
    public function a4_the_graph_sync_uses_the_configured_relationship_code_never_an_arbitrary_first_type(): void
    {
        // The ONLY pre-existing relationship type is an unrelated one; no pra_request ObjectType exists.
        $riskType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'risk', 'name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance']);
        $ctl = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'control', 'name' => 'Control', 'plural_name' => 'Controls', 'category' => 'governance']);
        ObjectRelationshipType::create(['organization_id' => $this->org->id, 'code' => 'mitigates', 'name' => 'Mitigates', 'from_type_id' => $ctl->id, 'to_type_id' => $riskType->id]);
        $risk = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $riskType->id, 'code' => 'RK-A4', 'name' => 'A4 risk']);

        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'A4', 'request_type' => 'new_product', 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C', 'linked_object_ids' => [$risk->id],
        ])->assertRedirect();

        $req = PraRequest::firstOrFail();
        $node = GraphObject::where('source_model_type', 'pra_request')->where('source_model_id', $req->id)->first();
        $this->assertNotNull($node, 'D6.19: the PRA node is keyed on source_model_type + source_model_id, and its ObjectType is provisioned, not skipped.');
        $this->assertSame($req->reference_code, $node->code, 'code mirrors reference_code after submit.');

        $edges = ObjectRelationship::where('from_object_id', $node->id)->orWhere('to_object_id', $node->id)->get();
        $this->assertNotEmpty($edges);
        $wanted = (string) config('pra.graph.relationship_code', 'relates_to');
        foreach ($edges as $edge) {
            $this->assertSame($wanted, ObjectRelationshipType::findOrFail($edge->relationship_type_id)->code, 'A4: the edge used an arbitrary relationship type.');
        }
        $this->assertSame(1, ObjectRelationshipType::where('code', $wanted)->count(), 'The configured type is provisioned once.');
    }

    #[Test]
    public function d6_20_traversal_from_an_affected_application_is_one_hop_both_directions_capped_and_limited_to_risk_and_control_types(): void
    {
        $appType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'application', 'name' => 'App', 'plural_name' => 'Apps', 'category' => 'governance']);
        $riskType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'risk', 'name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance']);
        $vendorType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'vendor', 'name' => 'Vendor', 'plural_name' => 'Vendors', 'category' => 'governance']);
        $rel = ObjectRelationshipType::create(['organization_id' => $this->org->id, 'code' => 'relates_to', 'name' => 'Relates', 'from_type_id' => $appType->id, 'to_type_id' => $riskType->id]);
        $mk = fn ($type, $code) => GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $type->id, 'code' => $code, 'name' => $code]);
        $app = $mk($appType, 'APP-1');
        $vendor = $mk($vendorType, 'VND-1');
        ObjectRelationship::create(['organization_id' => $this->org->id, 'relationship_type_id' => $rel->id, 'from_object_id' => $app->id, 'to_object_id' => $vendor->id]);
        $outbound = [];
        foreach (range(1, 12) as $i) {
            $r = $mk($riskType, "RK-{$i}");
            $outbound[] = $r->id;
            ObjectRelationship::create(['organization_id' => $this->org->id, 'relationship_type_id' => $rel->id, 'from_object_id' => $app->id, 'to_object_id' => $r->id]);
        }
        $inbound = $mk($riskType, 'RK-IN');
        ObjectRelationship::create(['organization_id' => $this->org->id, 'relationship_type_id' => $rel->id, 'from_object_id' => $inbound->id, 'to_object_id' => $app->id]);

        $req = $this->qaRequest('in_review', ['affected_applications' => [['id' => $app->id, 'source' => 'graph_object', 'name' => 'APP-1']]]);
        $ids = app(PraAiDrafter::class)->buildContextBundle($req)['source_ids'];

        $lib = array_values(array_filter($ids, fn ($i) => str_starts_with($i, 'LIB:risk:')));
        $this->assertLessThanOrEqual(10, count($lib), 'D6.20: up to 10 per application.');
        $this->assertNotContains("LIB:vendor:{$vendor->id}", $ids, 'D6.20: only types in pra.ai.traversal_types (risk, control).');
        $allRisks = collect(array_merge($outbound, [$inbound->id]))->sort()->values()->all();
        $this->assertSame(
            array_map(fn ($i) => "LIB:risk:{$i}", array_slice($allRisks, 0, 10)),
            $lib,
            'D6.20: ordered by id, both directions (the inbound edge counts), capped at 10.'
        );
    }

    /* ================================================================== *
     * A5 / D2 — Word surface by surface
     * ================================================================== */

    #[Test]
    public function a5_the_tprm_regulator_registers_refuse_word_with_a_422_not_a_500(): void
    {
        config(['features.tprm' => true]);
        foreach (['tprm.report.view', 'tprm.report.export'] as $perm) {
            Permission::findOrCreate($perm);
        }
        $user = $this->qaUser($this->org, 'risk-manager', ['tprm.report.view', 'tprm.report.export']);
        foreach (['tprm.reports.dora-register.export', 'tprm.reports.cbn-register.export', 'tprm.reports.ndpa-car.export', 'tprm.reports.pci-pack.export'] as $name) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($name), "route {$name} not found");
            $this->actingAs($user)->get(route($name, ['format' => 'docx']))
                ->assertStatus(422);
        }
    }

    #[Test]
    public function d2_1_a_surface_can_narrow_the_formats_it_offers_and_the_renderer_still_produces_docx(): void
    {
        $r = app(DocumentRenderer::class);
        $this->assertContains('docx', DocumentRenderer::SUPPORTED);
        $this->assertSame('docx', $r->normalise('docx'));
        $this->expectException(\InvalidArgumentException::class);
        $r->normalise('docx', ['pdf', 'xlsx', 'csv']);
    }

    #[Test]
    public function d2_2_every_docx_the_renderer_writes_opens_with_the_not_a_controlled_record_line(): void
    {
        $req = $this->qaRequest('approved');
        $this->qaFinal($req);
        $res = $this->actingAs($this->requester->fresh())->get(route('pra.requests.report.download', [$req, 'docx']));
        $res->assertStatus(404); // requester: not published yet (D6.5)

        $res = $this->actingAs($this->manager)->get(route('pra.requests.report.download', [$req, 'docx']))->assertOk();
        $text = $this->qaDocxText($res->getContent());

        $this->assertStringStartsWith('Editable Word copy generated by Atheris ERM on', ltrim($text), 'D2.2: the header line is the first line.');
        $this->assertStringContainsString('It is not a controlled record.', $text);
    }

    #[Test]
    public function d2_5_the_custom_report_page_offers_word_and_the_pra_sections_only_to_those_entitled(): void
    {
        $this->assertContains('docx', \App\Http\Requests\Reports\GenerateCustomReportRequest::FORMATS);
        $this->assertTrue(method_exists(\App\Http\Requests\Reports\GenerateCustomReportRequest::class, 'sectionsFor'), 'D5: the form and validator read one list, sectionsFor(User).');

        $flat = function ($user) {
            $s = \App\Http\Requests\Reports\GenerateCustomReportRequest::sectionsFor($user);

            return array_is_list($s) ? $s : array_keys($s);
        };
        $viewer = $this->cro;
        $this->assertEqualsCanonicalizing(
            ['pra_pipeline', 'pra_trends', 'pra_sla', 'pra_returns', 'pra_analysts'],
            array_values(array_intersect($flat($viewer), ['pra_pipeline', 'pra_trends', 'pra_sla', 'pra_returns', 'pra_analysts']))
        );
        Permission::findOrCreate('pra.analytics.analyst');
        $viewer->givePermissionTo('pra.analytics.analyst');
        $viewer->forgetCachedPermissions();
        $this->assertContains('pra_analysts', $flat($viewer->fresh()));

        $noPra = $this->qaUser($this->org, 'risk-owner', ['report.view']);
        $this->assertSame([], array_values(array_intersect($flat($noPra), ['pra_pipeline', 'pra_trends', 'pra_sla', 'pra_returns', 'pra_analysts'])));

        config(['features.pra' => false]);
        $this->assertSame([], array_values(array_intersect($flat($viewer->fresh()), ['pra_pipeline', 'pra_analysts'])), 'Sections are offered only while features.pra is on.');
    }

    /* ================================================================== *
     * D5 — analytics, reasons, register export
     * ================================================================== */

    #[Test]
    public function d5_a_withdrawal_and_a_clarification_request_both_require_a_reason_code_and_store_it_on_the_stage_event(): void
    {
        $req = $this->qaRequest('submitted');
        $this->actingAs($this->requester)->post(route('pra.requests.withdraw', $req), []);
        $this->assertSame('submitted', $req->fresh()->status, 'Withdrawal without a reason_code must be refused.');
        $code = $this->qaReasonCode('withdrawal');
        $this->actingAs($this->requester)->post(route('pra.requests.withdraw', $req), ['reason_code' => $code]);
        $this->assertSame('withdrawn', $req->fresh()->status);
        $this->assertDatabaseHas('pra_stage_events', ['pra_request_id' => $req->id, 'stage' => 'withdrawn', 'reason_code' => $code]);

        $rev = $this->qaRequest('in_review');
        $this->actingAs($this->analyst)->post(route('pra.review.clarification.request', $rev), ['message' => 'Need the DR plan']);
        $this->assertSame('in_review', $rev->fresh()->status, 'A clarification request without reason_code must be refused.');
        $cc = $this->qaReasonCode('clarification');
        $this->actingAs($this->analyst)->post(route('pra.review.clarification.request', $rev), ['message' => 'Need the DR plan', 'reason_code' => $cc]);
        $this->assertSame('pending_requester_input', $rev->fresh()->status);
        $this->assertDatabaseHas('pra_stage_events', ['pra_request_id' => $rev->id, 'stage' => 'pending_requester_input', 'reason_code' => $cc]);
    }

    #[Test]
    public function d5_reason_codes_are_configured_for_return_clarification_and_withdrawal(): void
    {
        foreach (['return', 'clarification', 'withdrawal'] as $kind) {
            $this->assertNotEmpty((array) config("pra.reason_codes.{$kind}"), "pra.reason_codes.{$kind} is not configured.");
        }
    }

    #[Test]
    public function d5_the_register_export_is_a_grid_definition_with_approver_and_attestation_columns(): void
    {
        $class = 'App\\Grids\\Definitions\\Pra\\PraRequestsGrid';
        $this->assertTrue(class_exists($class), 'ADR 0031 promised App\\Grids\\Definitions\\Pra\\PraRequestsGrid; ADR 0032 D5 requires it.');
        $src = (string) file_get_contents((new ReflectionClass($class))->getFileName());
        foreach (['period', 'status', 'rating', 'request_type', 'business_unit', 'category', 'analyst'] as $filter) {
            $this->assertStringContainsStringIgnoringCase($filter, $src, "grid filter {$filter}");
        }
        $this->assertMatchesRegularExpression('/approv/i', $src);
        $this->assertMatchesRegularExpression('/attest|signed/i', $src);
    }

    /* ================================================================== *
     * D6 — remaining rulings
     * ================================================================== */

    #[Test]
    public function d6_26_a_condition_is_closed_through_a_scoped_patch_with_a_note_and_the_closer_is_recorded(): void
    {
        $req = $this->qaRequest('approved_with_conditions');
        $other = $this->qaRequest('approved_with_conditions');
        $mk = fn (PraRequest $r) => PraCondition::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $r->id, 'title' => 'Pen test', 'status' => 'open', 'raised_by' => $this->manager->id,
        ]);
        $c = $mk($req);
        $foreign = $mk($other);
        $url = fn (PraRequest $r, PraCondition $cond) => rtrim(route('pra.approval.show', $r), '/').'/conditions/'.$cond->id;

        $this->actingAs($this->manager)->patch($url($req, $c), ['status' => 'waived']);
        $this->assertSame('open', $c->fresh()->status, 'closure_note is required.');

        $this->actingAs($this->analyst)->patch($url($req, $c), ['status' => 'satisfied', 'closure_note' => 'x'])->assertForbidden();

        $this->actingAs($this->manager)->patch($url($other, $c), ['status' => 'satisfied', 'closure_note' => 'x'])->assertNotFound();
        $this->assertSame('open', $c->fresh()->status, 'Scoped binding: a condition of another request is a 404.');

        $this->actingAs($this->manager)->patch($url($req, $c), ['status' => 'waived', 'closure_note' => 'Risk accepted by committee']);
        $c = $c->fresh();
        $this->assertSame('waived', $c->status, 'waived is not satisfied.');
        $this->assertSame('Risk accepted by committee', $c->closure_note);
        $this->assertSame($this->manager->id, (int) $c->closed_by);
        $this->assertNotNull($c->closed_at);
        $this->assertSame('open', $foreign->fresh()->status);
    }

    #[Test]
    public function d6_22_every_attestation_writes_a_pra_signed_audit_row_and_the_audit_export_carries_the_attestations(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('Low');
        $this->qaApprove($req, $inst, $this->manager);

        $this->assertTrue(
            RiskAuditTrail::where('entity_id', $req->id)->where('action_type', 'pra_signed')->where('changed_by', $this->manager->id)->exists(),
            'D6.22: each attestation writes a pra_signed audit row with actor.'
        );

        $json = $this->actingAs($this->cro)->get(route('pra.analytics.audit-export', $req))->assertOk()->json();
        $blob = json_encode($json);
        $this->assertStringContainsString($this->manager->name, $blob, 'The audit export must carry the attestation (signer name).');
        $this->assertStringContainsString('risk_manager_approval', $blob, 'The audit export must carry the attestation level.');
    }

    #[Test]
    public function d6_5_report_download_the_requester_gets_it_from_published_the_risk_team_and_approvers_from_approved(): void
    {
        $req = $this->qaRequest('approved');
        $this->qaFinal($req);
        $dl = fn ($user) => $this->actingAs($user)->get(route('pra.requests.report.download', [$req, 'docx']));

        $dl($this->requester)->assertNotFound();
        $dl($this->manager)->assertOk();

        $req->update(['status' => 'published']);
        $dl($this->requester)->assertOk();

        $pending = $this->qaRequest('pending_approval');
        $this->qaFinal($pending);
        $this->actingAs($this->manager)->get(route('pra.requests.report.download', [$pending, 'docx']))->assertNotFound();
    }

    #[Test]
    public function d6_18_a_failed_ai_job_reverts_the_request_to_the_status_it_left_and_writes_a_failed_run(): void
    {
        $req = $this->qaRequest('ai_drafting');
        PraStageEvent::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'stage' => 'ai_drafting',
            'entered_at' => now(), 'actor_id' => $this->analyst->id, 'notes' => 'from:in_review',
        ]);

        (new GeneratePraDraftJob($this->org->id, $req->id, $this->analyst->id))->failed(new \RuntimeException('worker died'));

        $this->assertSame('in_review', $req->fresh()->status, 'D6.18: the request must go back to the status recorded on the ai_drafting event.');
        $this->assertTrue(PraAiRun::where('pra_request_id', $req->id)->where('outcome', 'failed')->exists(), 'A failed run row must exist.');
    }

    #[Test]
    public function d6_3_every_pra_controller_action_authorizes_against_a_policy(): void
    {
        $bad = [];
        foreach (glob(app_path('Http/Controllers/Pra/*.php')) as $file) {
            $class = 'App\\Http\\Controllers\\Pra\\'.basename($file, '.php');
            $rc = new ReflectionClass($class);
            if ($rc->isAbstract()) {
                continue;
            }
            foreach ($rc->getMethods(ReflectionMethod::IS_PUBLIC) as $m) {
                if ($m->class !== $class || $m->isConstructor() || $m->isStatic()) {
                    continue;
                }
                $src = implode('', array_slice(file($file), $m->getStartLine() - 1, $m->getEndLine() - $m->getStartLine() + 1));
                if (str_contains($src, '->authorize(') || str_contains($src, 'Gate::authorize') || str_contains($src, 'Gate::allows')) {
                    continue;
                }
                $viaRequest = false;
                foreach ($m->getParameters() as $p) {
                    $t = $p->getType();
                    if ($t instanceof \ReflectionNamedType && is_subclass_of($t->getName(), \Illuminate\Foundation\Http\FormRequest::class)) {
                        $auth = new ReflectionMethod($t->getName(), 'authorize');
                        $body = implode('', array_slice(file($auth->getFileName()), $auth->getStartLine() - 1, $auth->getEndLine() - $auth->getStartLine() + 1));
                        $viaRequest = ! preg_match('/return\s+true\s*;/', $body);
                    }
                }
                if (! $viaRequest) {
                    $bad[] = "{$class}::{$m->name}";
                }
            }
        }
        $this->assertSame([], $bad, 'ADR 0032 D6.3: these actions rely on a route permission alone, not a policy ability.');
    }

    #[Test]
    public function d6_3_the_risk_team_abilities_refuse_a_draft_and_the_queue_excludes_it(): void
    {
        $draft = $this->qaRequest('draft', ['submitted_at' => null, 'title' => 'DRAFT-ONLY-TITLE']);
        foreach (['review', 'claim', 'generateAi', 'editAssessment', 'finalise', 'submitForApproval', 'viewApproval', 'decideApproval', 'publish', 'manageConditions'] as $ability) {
            $this->assertFalse($this->analyst->can($ability, $draft), "{$ability} must refuse a requester's draft");
            $this->assertFalse($this->manager->can($ability, $draft), "{$ability} must refuse a requester's draft (approver)");
        }
        $this->actingAs($this->analyst)->get(route('pra.queue.index'))->assertDontSee('DRAFT-ONLY-TITLE');
    }

    #[Test]
    public function d6_3_decide_approval_ability_requires_pending_approval_and_sod(): void
    {
        $req = $this->qaRequest('pending_approval', ['overall_rating' => 'Low']);
        $final = $this->qaFinal($req);
        $this->assertTrue($this->manager->can('decideApproval', $req));
        $this->assertFalse($this->requester->can('decideApproval', $req), 'ERM-13.41');
        $this->assertFalse(User::find($final->created_by)->can('decideApproval', $req), 'ERM-13.41: the analyst who finalised cannot decide.');
        $req->update(['status' => 'approved']);
        $this->assertFalse($this->manager->can('decideApproval', $req), 'Only while pending_approval.');
    }

    #[Test]
    public function d6_1_the_state_machine_refuses_an_illegal_transition_and_returned_is_not_a_status(): void
    {
        $class = 'App\\Services\\Pra\\PraStateMachine';
        $this->assertTrue(class_exists($class), 'ADR 0032 D6.1: PraStateMachine owns every status write.');
        $sm = app($class);
        $req = $this->qaRequest('submitted');

        try {
            $sm->transition($req, 'published', $this->analyst, 'skip everything');
            $this->fail('submitted -> published must be refused.');
        } catch (ValidationException) {
        }
        $this->assertSame('submitted', $req->fresh()->status);

        $sm->transition($req, 'in_review', $this->analyst, 'picked up');
        $this->assertSame('in_review', $req->fresh()->status);
        $this->assertDatabaseHas('pra_stage_events', ['pra_request_id' => $req->id, 'stage' => 'in_review']);
        $this->assertTrue(RiskAuditTrail::where('entity_id', $req->id)->exists(), 'Every transition writes an audit row.');
    }

    #[Test]
    public function d6_1_publish_needs_a_completed_approved_workflow_instance_and_an_attestation_at_every_traversed_node(): void
    {
        // Status says approved, but there is no workflow instance and no attestation: publish must refuse.
        $req = $this->qaRequest('approved', ['overall_rating' => 'High']);
        $this->qaFinal($req, 'High');
        $this->actingAs($this->manager)->post(route('pra.approval.publish', $req));
        $this->assertSame('approved', $req->fresh()->status, 'D6.1: a bare status is not an approval.');

        // A real High approval with both levels attested publishes.
        [$real, , $inst] = $this->qaPendingApproval('High');
        $this->qaApprove($real, $inst, $this->manager);
        $this->qaApprove($real, $inst, $this->headOfErm);
        $this->assertSame('approved', $real->fresh()->status);
        $this->actingAs($this->manager)->post(route('pra.approval.publish', $real));
        $this->assertSame('published', $real->fresh()->status);
    }

    #[Test]
    public function d1_7_submission_passes_the_rating_as_stored_and_never_defaults_to_medium(): void
    {
        $src = (string) file_get_contents(app_path('Services/Pra/PraApprovalService.php'))
            .(string) file_get_contents(app_path('Services/Workflow/Subjects/PraRequestBinding.php'));
        $this->assertStringNotContainsString("?? 'Medium'", $src, 'D1.7 / defect 7: overall_rating is passed as stored.');
        $this->assertStringNotContainsString("?? 'proceed_with_conditions'", $src);
    }

    #[Test]
    public function d6_8_register_link_for_a_high_rating_is_idempotent_through_the_graph_node(): void
    {
        $high = $this->qaRequest('approved', ['overall_rating' => 'High']);
        $this->actingAs($this->cro)->post(route('pra.review.link-register', $high), ['title' => 'Once']);
        $this->actingAs($this->cro)->post(route('pra.review.link-register', $high), ['title' => 'Twice']);
        $this->assertSame(1, \App\Models\Risk::count());

        $draftish = $this->qaRequest('in_review', ['overall_rating' => 'Critical']);
        $this->actingAs($this->cro)->post(route('pra.review.link-register', $draftish), ['title' => 'Too early']);
        $this->assertSame(1, \App\Models\Risk::count(), 'D6.8: status must be at least approved.');
    }

    #[Test]
    public function d6_21_an_omitted_template_section_is_stored_as_null_and_listed_in_missing(): void
    {
        \App\Models\Pra\PraReportTemplate::create([
            'organization_id' => $this->org->id, 'name' => 'T', 'sections' => ['Executive Summary', 'Third-Party Impact'],
            'is_default' => true, 'is_active' => true,
        ]);
        $this->fakeLlm(['findings' => [], 'report_sections' => ['Executive Summary' => 'text'], 'recommendation' => 'proceed', 'overall_confidence_level' => 'low']);

        $a = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst)['assessment'];

        $this->assertArrayHasKey('Third-Party Impact', $a->report_sections);
        $this->assertNull($a->report_sections['Third-Party Impact'], 'D6.21: never back-filled.');
        $this->assertContains('Third-Party Impact', (array) ($a->report_sections['_missing'] ?? []));
    }

    #[Test]
    public function d6_32_the_context_bundle_stores_no_application_criticality(): void
    {
        $this->fakeLlm();
        $req = $this->qaRequest('in_review', ['affected_applications' => [['id' => 999999, 'source' => 'bcms_application', 'name' => 'Core']]]);
        $this->assertStringNotContainsStringIgnoringCase('criticality', json_encode(app(PraAiDrafter::class)->buildContextBundle($req)));
    }

    #[Test]
    public function d6_the_pra_signature_and_stage_event_and_condition_columns_match_the_amended_freeze(): void
    {
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('pra_stage_events', 'reason_code'));
        foreach (['closed_at', 'closed_by', 'closure_note'] as $c) {
            $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('pra_conditions', $c), "pra_conditions.{$c}");
        }
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('pra_conditions', 'satisfied_at'));
    }
}
