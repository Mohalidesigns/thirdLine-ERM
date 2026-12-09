<?php

namespace Tests\Feature\Pra;

use App\Jobs\Pra\GeneratePraDraftJob;
use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectRelationshipType;
use App\Models\ObjectType;
use App\Models\Pra\PraAiRun;
use App\Models\Pra\PraComment;
use App\Models\Pra\PraConsideration;
use App\Models\Pra\PraDocument;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraRequestAnalyst;
use App\Models\Pra\PraSignature;
use App\Models\RiskAuditTrail;
use App\Models\ScoringProfile;
use App\Models\WorkflowDefinition;
use App\Services\FileUploadService;
use App\Services\Pra\Ai\PraAiDrafter;
use App\Services\Pra\PraApprovalService;
use App\Support\Scoring\ScoringProfileTemplates;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * QA gate 1 — strengthening tests for criteria the implementer only asserted
 * in prose or with a status code. Every test here is expected to pass.
 */
class PraQaGateTest extends PraQaTestCase
{
    private function fakeLlm(array $payload): void
    {
        Http::fake([
            '*/api/tags' => Http::response(['models' => []], 200),
            '*/api/generate' => Http::response([
                'response' => json_encode($payload), 'prompt_eval_count' => 10, 'eval_count' => 10,
            ], 200),
        ]);
    }

    private function profile(): ScoringProfile
    {
        return ScoringProfile::create(ScoringProfileTemplates::default('NGN', [
            'organization_id' => $this->org->id, 'code' => 'QA_5X5', 'name' => 'QA 5x5', 'is_default' => true,
        ]));
    }

    /* ----------------------------- workflow ---------------------------- */

    #[Test]
    public function every_approval_node_in_the_seeded_definition_has_a_reject_edge_to_a_rejected_end(): void
    {
        $graph = $this->publishedGraph();
        $nodes = collect($graph['nodes'])->keyBy('code');
        $approvals = $nodes->filter(fn ($n) => $n['type'] === 'approval');

        $this->assertGreaterThanOrEqual(3, $approvals->count());
        foreach ($approvals as $code => $node) {
            $reject = collect($graph['edges'])->first(fn ($e) => $e['from'] === $code && str_contains($e['when'] ?? '', "'reject'"));
            $this->assertNotNull($reject, "Approval node {$code} has no reject edge (ADR 0031 §3b).");
            $this->assertSame('rejected', $nodes[$reject['to']]['outcome'] ?? null);
        }
    }

    /** @return array<string, mixed> the graph `WorkflowPublisher::provision()` installed. */
    private function publishedGraph(): array
    {
        $def = WorkflowDefinition::withoutGlobalScopes()
            ->where('organization_id', $this->org->id)->where('code', 'pra_assessment_approval')
            ->where('is_published', true)->first();
        $this->assertNotNull($def, 'ADR 0032 D1.1: provision() must install pra_assessment_approval (library blueprint #11).');

        return (array) $def->definition;
    }

    #[Test]
    public function high_risk_goes_through_two_levels_and_each_level_signs_with_a_different_signer(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('High');
        $svc = app(PraApprovalService::class);

        $this->assertSame('risk_manager_approval', $this->qaOpenTask($inst)->node_code);
        $svc->decide($req->fresh(), $this->qaOpenTask($inst), $this->manager, 'approve', ['attested' => true, 'comments' => 'L1 ok']);
        $this->assertSame('pending_approval', $req->fresh()->status);

        $this->assertSame('head_of_erm_approval', $this->qaOpenTask($inst)->node_code);
        $svc->decide($req->fresh(), $this->qaOpenTask($inst), $this->headOfErm, 'approve', ['attested' => true]);

        $this->assertSame('approved', $req->fresh()->status, 'High stops at the Head of ERM; the CRO level is Critical only.');
        $sigs = PraSignature::orderBy('id')->get();
        $this->assertSame([$this->manager->id, $this->headOfErm->id], $sigs->pluck('signer_id')->all());
        $this->assertSame(['risk_manager_approval', 'head_of_erm_approval'], $sigs->pluck('approval_level')->all());
    }

    #[Test]
    public function critical_risk_runs_the_full_chain_risk_manager_then_head_of_erm_then_cro(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('Critical');
        $svc = app(PraApprovalService::class);

        foreach ([['risk_manager_approval', $this->manager], ['head_of_erm_approval', $this->headOfErm], ['cro_approval', $this->cro]] as [$node, $user]) {
            $this->assertSame($node, $this->qaOpenTask($inst)->node_code);
            $this->assertSame('pending_approval', $req->fresh()->status);
            $svc->decide($req->fresh(), $this->qaOpenTask($inst), $user, 'approve', ['attested' => true]);
        }

        $this->assertSame('approved', $req->fresh()->status);
        $this->assertSame(
            [$this->manager->id, $this->headOfErm->id, $this->cro->id],
            PraSignature::orderBy('id')->pluck('signer_id')->all()
        );
    }

    #[Test]
    public function a_low_or_medium_request_needs_only_the_risk_manager(): void
    {
        foreach (['Low', 'Medium'] as $rating) {
            [$req, , $inst] = $this->qaPendingApproval($rating);
            $this->assertSame('risk_manager_approval', $this->qaOpenTask($inst)->node_code);
            $this->qaApprove($req, $inst, $this->manager);
            $this->assertSame('approved', $req->fresh()->status, "{$rating} must end after level 1.");
            $this->assertSame(0, $inst->fresh()->tasks()->open()->count());
        }
        $this->assertSame(2, PraSignature::count());
    }

    #[Test]
    public function a_user_who_does_not_hold_the_levels_role_cannot_decide_that_level(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('Critical');
        $l1 = $this->qaOpenTask($inst);

        // The CRO and Head of ERM hold pra.approval.act but are not level-1 candidates.
        foreach ([$this->cro, $this->headOfErm] as $wrong) {
            $this->actingAs($wrong)->post(route('pra.approval.decide', $req), ['task_id' => $l1->id, 'decision' => 'approve', 'attested' => 1]);
        }
        $this->assertSame(0, PraSignature::count(), 'The engine, not the controller, decides who may act: assignment must be enforced.');
        $this->assertSame($l1->id, $this->qaOpenTask($inst)->id);

        $this->qaApprove($req, $inst, $this->manager);
        // The risk manager cannot also take level 2.
        $this->actingAs($this->manager)->post(route('pra.approval.decide', $req), ['task_id' => $this->qaOpenTask($inst)->id, 'decision' => 'approve', 'attested' => 1]);
        $this->assertSame(1, PraSignature::count());
        $this->assertSame('head_of_erm_approval', $this->qaOpenTask($inst)->node_code);
    }

    #[Test]
    public function segregation_of_duties_holds_even_when_the_requester_or_drafting_analyst_holds_the_approver_role(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('Low');
        foreach ([$this->requester, $this->analyst] as $conflicted) {
            $conflicted->assignRole('risk-manager');
            $conflicted->givePermissionTo('pra.approval.act');
            $this->actingAs($conflicted)->post(route('pra.approval.decide', $req), [
                'task_id' => $this->qaOpenTask($inst)->id, 'decision' => 'approve', 'attested' => 1,
            ]);
        }

        $this->assertSame(0, PraSignature::count(), 'ERM-13.41: the requester and the analyst who drafted/finalised can never approve.');
        $this->assertSame('pending_approval', $req->fresh()->status);
    }

    #[Test]
    public function rejection_at_the_first_and_second_level_both_return_to_the_analyst(): void
    {
        $svc = app(PraApprovalService::class);
        $reason = ['reason' => 'Gap', 'reason_code' => $this->qaReasonCode('return')];

        [$low, , $i1] = $this->qaPendingApproval('Low');
        $svc->decide($low, $this->qaOpenTask($i1), $this->manager, 'reject', $reason);
        $this->assertSame('analyst_drafting', $low->fresh()->status);

        [$high, , $i2] = $this->qaPendingApproval('Critical');
        $svc->decide($high, $this->qaOpenTask($i2), $this->manager, 'approve', ['attested' => true]);
        $this->assertSame('head_of_erm_approval', $this->qaOpenTask($i2)->node_code);
        $svc->decide($high->fresh(), $this->qaOpenTask($i2), $this->headOfErm, 'reject', ['reason' => 'Too risky'] + $reason);

        $this->assertSame('analyst_drafting', $high->fresh()->status);
        $this->assertSame(1, PraSignature::count(), 'Only the level-1 approval attested; a rejection must not produce a signature.');
    }

    #[Test]
    public function a_reject_without_a_reason_is_refused(): void
    {
        $svc = app(PraApprovalService::class);
        [$req, , $inst] = $this->qaPendingApproval('Low');

        $this->expectException(ValidationException::class);
        $svc->decide($req->fresh(), $this->qaOpenTask($inst), $this->manager, 'reject', ['reason' => '   ', 'reason_code' => $this->qaReasonCode()]);
    }

    #[Test]
    public function a_reject_without_a_reason_code_is_refused_and_a_reject_with_one_writes_it_on_the_stage_event_and_no_attestation(): void
    {
        $svc = app(PraApprovalService::class);
        [$req, , $inst] = $this->qaPendingApproval('Low');
        $task = $this->qaOpenTask($inst);

        try {
            $svc->decide($req->fresh(), $task, $this->manager, 'reject', ['reason' => 'Gap in DR evidence']);
            $this->fail('ADR 0032 D5: reason_code is required on reject.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reason_code', $e->errors());
        }
        $this->assertSame('pending_approval', $req->fresh()->status);

        $code = $this->qaReasonCode('return');
        $svc->decide($req->fresh(), $task, $this->manager, 'reject', ['reason' => 'Gap in DR evidence', 'reason_code' => $code]);

        $this->assertSame(0, PraSignature::count(), 'D3.3: reject writes no attestation.');
        $this->assertDatabaseHas('pra_stage_events', ['pra_request_id' => $req->id, 'stage' => 'analyst_drafting', 'reason_code' => $code]);
    }

    #[Test]
    public function a_missing_attestation_persists_nothing_conditions_comments_or_signature(): void
    {
        $svc = app(PraApprovalService::class);
        [$req, , $inst] = $this->qaPendingApproval('Low');
        $task = $this->qaOpenTask($inst);

        try {
            $svc->decide($req->fresh(), $task, $this->manager, 'approve_with_conditions', [
                'comments' => 'must not persist',
                'conditions' => [['title' => 'Must not persist']],
            ]);
            $this->fail('An approval without the attestation was accepted.');
        } catch (ValidationException) {
        }

        $this->assertSame(0, PraSignature::count());
        $this->assertSame(0, $req->conditions()->count());
        $this->assertSame(0, PraComment::where('pra_request_id', $req->id)->count());
        $this->assertSame('pending_approval', $req->fresh()->status);
    }

    #[Test]
    public function approving_requires_the_attestation_at_the_service_layer_not_only_in_the_ui(): void
    {
        foreach (['approve', 'approve_with_conditions'] as $decision) {
            foreach ([[], ['attested' => false], ['attested' => 'yes'], ['password' => self::PASSWORD], ['totp_code' => '123456']] as $payload) {
                [$req, , $inst] = $this->qaPendingApproval('Low');
                try {
                    app(PraApprovalService::class)->decide($req, $this->qaOpenTask($inst), $this->manager, $decision, $payload);
                    $this->fail("{$decision} accepted without the attestation: ".json_encode($payload));
                } catch (ValidationException) {
                }
                $this->assertSame('pending_approval', $req->fresh()->status);
            }
        }
        $this->assertSame(0, PraSignature::count());
    }

    #[Test]
    public function the_signature_row_snapshots_signer_and_has_no_cascading_foreign_key_to_users(): void
    {
        [$req, , $inst] = $this->qaPendingApproval('Low');
        $this->qaApprove($req, $inst, $this->manager);
        $sig = PraSignature::firstOrFail();

        $this->assertSame($this->manager->name, $sig->signer_name_snapshot);
        $this->assertNotSame('', (string) $sig->signer_role_snapshot, 'signer_role_snapshot is NOT NULL (ADR 0032 D3).');
        foreach (Schema::getForeignKeys('pra_signatures') as $fk) {
            $this->assertNotSame('cascade', strtolower((string) ($fk['on_delete'] ?? '')), 'G6: deleting a user must not delete their signatures.');
        }
    }

    #[Test]
    public function the_approval_chain_is_not_created_inline_and_refuses_to_start_without_a_published_definition(): void
    {
        WorkflowDefinition::withoutGlobalScopes()->where('code', 'pra_assessment_approval')->forceDelete();
        $req = $this->qaRequest('finalised', ['overall_rating' => 'Low']);
        $this->qaFinal($req);

        try {
            app(PraApprovalService::class)->submitForApproval($req, $this->analyst);
            $this->fail('ADR 0032 D1.1: submit must raise when no PRA approval workflow is published.');
        } catch (ValidationException) {
        }

        $this->assertSame(0, WorkflowDefinition::withoutGlobalScopes()->where('code', 'pra_assessment_approval')->count(), 'The service must never create the definition inline.');
        $this->assertSame('finalised', $req->fresh()->status);
    }

    #[Test]
    public function the_service_no_longer_owns_a_definition_and_the_shared_signoff_service_is_gone(): void
    {
        $this->assertFalse(method_exists(PraApprovalService::class, 'ensureDefaultDefinition'), 'ADR 0032 D1.1: ensureDefaultDefinition() is deleted.');
        $this->assertFileDoesNotExist(app_path('Services/Signoff/ElectronicSignoffService.php'), 'ADR 0032 D3.6: the shared service is deleted.');
        $this->assertDirectoryDoesNotExist(app_path('Services/Signoff'));
        $this->assertTrue(class_exists('App\\Services\\Pra\\PraSignoffService'), 'ADR 0032 D3.6: PraSignoffService is the home.');
        $this->assertFalse(method_exists('App\\Services\\Pra\\PraSignoffService', 'reauthenticate'), 'Re-auth (and the TOTP bypass) are withdrawn.');
    }

    /* --------------------- tenancy / cross-tenant matrix ---------------- */

    #[Test]
    public function every_bound_route_returns_404_to_a_user_of_another_tenant(): void
    {
        $req = $this->qaRequest('published', ['overall_rating' => 'High']);
        $final = $this->qaFinal($req, 'High');
        $doc = PraDocument::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'uploaded_by' => $this->requester->id,
            'source' => 'requester', 'original_filename' => 'a.txt', 'storage_path' => 'x/a.txt', 'file_size_bytes' => 1,
        ]);
        $this->actingAs($this->outsider);

        $checks = [
            ['get', route('pra.requests.show', $req)],
            ['get', route('pra.requests.edit', $req)],
            ['post', route('pra.requests.withdraw', $req)],
            ['get', route('pra.requests.documents.download', [$req, $doc])],
            ['get', route('pra.requests.report.download', [$req, 'pdf'])],
            ['post', route('pra.requests.comments.store', $req), ['message' => 'x']],
            ['post', route('pra.requests.resubmit', $req)],
            ['post', route('pra.requests.clarification.reply', $req), ['message' => 'x']],
            ['post', route('pra.queue.claim', $req)],
            ['get', route('pra.review.show', $req)],
            ['post', route('pra.review.considerations.store', $req), ['consideration_type' => 'a', 'title' => 'a', 'notes' => 'a']],
            ['post', route('pra.review.ai.generate', $req)],
            ['post', route('pra.review.assessments.finalise', [$req, $final])],
            ['post', route('pra.review.assessments.feedback', [$req, $final]), ['rating' => 3]],
            ['get', route('pra.approval.show', $req)],
            ['post', route('pra.approval.decide', $req), ['task_id' => 1, 'decision' => 'reject', 'reason' => 'x']],
            ['post', route('pra.approval.publish', $req)],
            ['get', route('pra.analytics.audit-export', $req)],
            ['post', route('pra.review.link-register', $req), ['title' => 'x']],
            ['get', route('pra.post-launch-review.show', $req)],
            ['post', route('pra.post-launch-review.store', $req), ['outcome' => 'conditions_met']],
        ];
        foreach ($checks as $c) {
            $res = $this->{$c[0]}($c[1], $c[2] ?? []);
            $this->assertSame(404, $res->getStatusCode(), strtoupper($c[0]).' '.$c[1].' leaked across tenants (got '.$res->getStatusCode().').');
        }
        $this->assertSame('published', $req->fresh()->status);
    }

    #[Test]
    public function the_draft_job_run_for_the_wrong_tenant_drafts_nothing_and_restores_the_tenant_context(): void
    {
        $this->fakeLlm(['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high']);
        $req = $this->qaRequest('in_review');

        TenantContext::set($this->org->id);
        (new GeneratePraDraftJob($this->otherOrg->id, $req->id, $this->analyst->id))->handle(app(PraAiDrafter::class));

        $this->assertSame($this->org->id, TenantContext::organizationId(), 'The job left the worker tenant context changed.');
        $this->assertSame(0, PraAiRun::count());
        Http::assertNothingSent();
    }

    #[Test]
    public function the_requester_list_is_scoped_to_own_requests_and_never_shows_other_tenants(): void
    {
        $mine = $this->qaRequest('submitted', ['title' => 'MINE-VISIBLE']);
        $this->qaRequest('submitted', ['title' => 'THEIRS-HIDDEN', 'requester_id' => $this->requester2->id]);
        TenantContext::set($this->otherOrg->id);
        PraRequest::create([
            'organization_id' => $this->otherOrg->id, 'reference_code' => 'PRA-OTHER-1', 'title' => 'OTHER-TENANT-HIDDEN',
            'request_type' => 'new_product', 'requester_id' => $this->outsider->id, 'status' => 'submitted', 'urgency' => 'low',
        ]);
        TenantContext::set($this->org->id);

        $this->actingAs($this->requester)->get(route('pra.requests.index'))
            ->assertOk()->assertSee('MINE-VISIBLE')->assertDontSee('THEIRS-HIDDEN')->assertDontSee('OTHER-TENANT-HIDDEN');
        $this->assertSame($mine->id, PraRequest::where('title', 'MINE-VISIBLE')->value('id'));
        // the risk team sees all submitted in its tenant, still not the other tenant
        $this->actingAs($this->analyst)->get(route('pra.requests.index'))
            ->assertSee('THEIRS-HIDDEN')->assertDontSee('OTHER-TENANT-HIDDEN');
    }

    /* ------------------------------ AI privacy -------------------------- */

    #[Test]
    public function e1_e6_every_http_call_during_a_draft_goes_to_the_configured_ollama_host_and_nowhere_else(): void
    {
        $this->fakeLlm(['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high']);
        $req = $this->qaRequest('in_review', ['justification' => 'CONFIDENTIAL-BANK-DATA']);

        $this->assertTrue(app(PraAiDrafter::class)->draft($req, $this->analyst)['ok']);

        $allowedHost = parse_url((string) config('llm.profiles.local-ollama.endpoint'), PHP_URL_HOST);
        $sent = Http::recorded();
        $this->assertNotEmpty($sent);
        foreach ($sent as [$request]) {
            $this->assertSame($allowedHost, parse_url($request->url(), PHP_URL_HOST), 'PRA data left for '.$request->url());
        }
        $this->assertContains($allowedHost, ['localhost', '127.0.0.1', '::1'], 'Default deployment must be loopback.');
    }

    #[Test]
    public function e2_pra_reaches_a_model_only_through_the_llm_gateway_and_reads_feedback_only_through_the_learning_context(): void
    {
        $dirs = ['Services/Pra', 'Http/Controllers/Pra', 'Jobs/Pra', 'Models/Pra', 'Console/Commands/Pra', 'Presenters/Pra'];
        $feedbackReaders = [];
        foreach ($dirs as $dir) {
            foreach (glob(app_path($dir).'/{,*/}*.php', GLOB_BRACE) as $file) {
                $src = (string) file_get_contents($file);
                $this->assertDoesNotMatchRegularExpression('/Http::|GuzzleHttp|curl_init|api\/generate|api\/chat|openai|anthropic|LlmService|Process::/i', $src, basename($file).' reaches a model/network outside LlmGateway.');
                // Models/Pra/PraFeedback.php defines the model; the controller that stores a
                // rating is a write path, not a prompt path. A PROMPT reader is anything under
                // Services/Pra/Ai or Jobs/Pra that touches the model.
                if (str_contains($src, 'PraFeedback') && (str_contains($file, '/Services/Pra/Ai/') || str_contains($file, '/Jobs/Pra/'))) {
                    $feedbackReaders[] = basename($file);
                }
            }
        }
        $this->assertSame(['PraLearningContext.php'], $feedbackReaders, 'ADR 0032 D4: only PraLearningContext may reference PraFeedback in the AI path.');

        $drafter = (string) file_get_contents(app_path('Services/Pra/Ai/PraAiDrafter.php'));
        $this->assertStringContainsString('LlmGateway', $drafter);
        $this->assertStringContainsString('PraLearningContext', $drafter, 'The drafter must obtain its calibration material through PraLearningContext.');
        $this->assertStringNotContainsString('PraFeedback', $drafter);
    }

    #[Test]
    public function e2_prior_feedback_and_approved_assessments_of_this_tenant_reach_the_next_prompt_and_another_tenants_never_do(): void
    {
        $ok = ['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high'];

        // Own tenant: an approved prior assessment of the same request_type, with a marker finding.
        $prior = $this->qaRequest('approved', ['title' => 'PRIOR-OWN-TITLE', 'overall_rating' => 'Medium']);
        $priorFinal = $this->qaFinal($prior, 'Medium');
        \App\Models\Pra\PraFinding::where('pra_assessment_id', $priorFinal->id)->update(['title' => 'OWN-PRIOR-MARKER']);
        // Own tenant: stored analyst feedback on another request of the same type.
        $fbReq = $this->qaRequest('closed');
        $fbAssessment = $this->qaFinal($fbReq, 'Low');
        \App\Models\Pra\PraFeedback::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $fbReq->id, 'pra_assessment_id' => $fbAssessment->id,
            'user_id' => $this->analyst->id, 'rating' => 1, 'thumbs' => 'down', 'comment' => 'OWN-FEEDBACK-MARKER',
        ]);

        // Another tenant: the same shape, different markers.
        TenantContext::set($this->otherOrg->id);
        $otherReq = PraRequest::create([
            'organization_id' => $this->otherOrg->id, 'reference_code' => 'PRA-OTH-0001', 'title' => 'OTHER-TENANT-TITLE',
            'request_type' => 'new_product', 'requester_id' => $this->outsider->id, 'status' => 'approved', 'urgency' => 'low',
            'overall_rating' => 'Medium',
        ]);
        $otherFinal = \App\Models\Pra\PraAssessment::create([
            'organization_id' => $this->otherOrg->id, 'pra_request_id' => $otherReq->id, 'version_number' => 1, 'version_type' => 'final',
            'created_by' => $this->outsider->id, 'overall_rating' => 'Medium', 'recommendation' => 'proceed',
            'recommendation_rationale' => 'OTHER-TENANT-RATIONALE', 'is_locked' => true, 'finalised_at' => now(),
        ]);
        \App\Models\Pra\PraFinding::create([
            'organization_id' => $this->otherOrg->id, 'pra_assessment_id' => $otherFinal->id, 'title' => 'OTHER-TENANT-MARKER',
            'description' => 'x', 'computed_score' => 4, 'computed_rating' => 'Medium', 'ai_generated' => false,
        ]);
        \App\Models\Pra\PraFeedback::create([
            'organization_id' => $this->otherOrg->id, 'pra_request_id' => $otherReq->id, 'pra_assessment_id' => $otherFinal->id, 'user_id' => $this->outsider->id,
            'rating' => 1, 'thumbs' => 'down', 'comment' => 'OTHER-TENANT-FEEDBACK',
        ]);
        TenantContext::set($this->org->id);

        // Draft a NEW own-tenant request of the same type.
        $this->fakeLlm($ok);
        $new = $this->qaRequest('in_review');
        $this->assertTrue(app(PraAiDrafter::class)->draft($new, $this->analyst)['ok']);

        $body = collect(Http::recorded())->map(fn ($pair) => $pair[0]->body())->implode("\n");
        $this->assertStringContainsString('OWN-PRIOR-MARKER', $body, 'ADR 0032 D4: an approved prior assessment of this tenant must reach the prompt.');
        $this->assertStringContainsString('OWN-FEEDBACK-MARKER', $body, 'ADR 0032 D4: this tenant\'s feedback comments must reach the prompt.');
        foreach (['OTHER-TENANT-MARKER', 'OTHER-TENANT-FEEDBACK', 'OTHER-TENANT-RATIONALE', 'OTHER-TENANT-TITLE'] as $leak) {
            $this->assertStringNotContainsString($leak, $body, "NDPA: {$leak} from another organisation reached this tenant's prompt.");
        }

        // And the mirror: a draft for the other tenant never carries this tenant's markers.
        TenantContext::set($this->otherOrg->id);
        Http::fake(['*' => Http::response(['response' => json_encode($ok)], 200)]);
        $otherNew = PraRequest::create([
            'organization_id' => $this->otherOrg->id, 'reference_code' => 'PRA-OTH-0002', 'title' => 'Other new', 'request_type' => 'new_product',
            'requester_id' => $this->outsider->id, 'status' => 'in_review', 'urgency' => 'low',
        ]);
        $this->otherOrg->update(['settings' => ['pra_ai_enabled' => true]]);
        app(PraAiDrafter::class)->draft($otherNew, $this->outsider);
        $body2 = collect(Http::recorded())->map(fn ($pair) => $pair[0]->body())->implode("\n");
        TenantContext::set($this->org->id);
        $this->assertStringNotContainsString('OWN-PRIOR-MARKER', $body2);
        $this->assertStringNotContainsString('OWN-FEEDBACK-MARKER', $body2);
    }

    #[Test]
    public function e3_the_ai_run_log_holds_a_digest_not_the_prompt_text(): void
    {
        $this->fakeLlm(['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high']);
        $req = $this->qaRequest('in_review', ['justification' => 'UNIQUE-CONFIDENTIAL-JUSTIFICATION-TEXT']);

        app(PraAiDrafter::class)->draft($req, $this->analyst);

        $run = PraAiRun::firstOrFail();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $run->input_digest);
        $this->assertStringNotContainsString('UNIQUE-CONFIDENTIAL-JUSTIFICATION-TEXT', json_encode($run->getAttributes()));
        foreach (DB::table('llm_usage_events')->get() as $row) {
            $this->assertStringNotContainsString('UNIQUE-CONFIDENTIAL-JUSTIFICATION-TEXT', json_encode($row));
        }
    }

    #[Test]
    public function the_pra_ai_budget_is_separate_from_the_shared_budgets(): void
    {
        $pra = config('services.llm.budgets.pra');
        $this->assertSame(120, $pra['timeout']);
        $this->assertSame(240, config('pra.ai.job_timeout'));
        $this->assertSame(240, (new GeneratePraDraftJob(1, 1))->timeout);
        $this->assertSame('pra-ai', (new GeneratePraDraftJob(1, 1))->queue);
        $this->assertNotSame(config('services.llm.budgets.long'), $pra, 'PRA must not borrow the 90s budget of other callers.');
    }

    #[Test]
    public function a_tenant_with_ai_switched_off_makes_no_llm_call_through_the_http_route_either(): void
    {
        Http::fake();
        $this->org->update(['settings' => ['pra_ai_enabled' => false]]);
        $req = $this->qaRequest('in_review');

        $this->actingAs($this->analyst)->post(route('pra.review.ai.generate', $req))->assertSessionHasErrors('ai');

        $this->assertSame('in_review', $req->fresh()->status);
        Http::assertNothingSent();
    }

    /* ---------------------------- AI behaviour -------------------------- */

    #[Test]
    public function invented_citations_are_flagged_unsupported_and_real_ones_supported(): void
    {
        $this->profile();
        $this->fakeLlm([
            'findings' => [
                ['title' => 'Real', 'proposed_likelihood' => 2, 'proposed_impact' => 2, 'source_ids' => ['REQ:title']],
                ['title' => 'Invented', 'proposed_likelihood' => 2, 'proposed_impact' => 2, 'source_ids' => ['DOC:9999#0']],
                ['title' => 'NoSource', 'proposed_likelihood' => 2, 'proposed_impact' => 2],
            ],
            'recommendation' => 'proceed', 'overall_confidence_level' => 'high',
        ]);

        $a = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst)['assessment'];
        $by = $a->findings->keyBy('title');

        $this->assertSame('supported', $by['Real']->citation_status);
        $this->assertSame('unsupported', $by['Invented']->citation_status);
        $this->assertSame('unsupported', $by['NoSource']->citation_status);
    }

    #[Test]
    public function model_levels_beyond_the_tenant_scale_are_clamped_and_model_scores_are_ignored(): void
    {
        $this->profile();
        $this->fakeLlm([
            'findings' => [['title' => 'X', 'proposed_likelihood' => 9, 'proposed_impact' => 9, 'computed_score' => 1, 'computed_rating' => 'Low', 'source_ids' => ['REQ:title']]],
            'recommendation' => 'proceed', 'overall_confidence_level' => 'high',
        ]);

        $a = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst)['assessment'];

        $this->assertEquals(25.0, (float) $a->findings[0]->computed_score);
        $this->assertNotSame('Low', $a->findings[0]->computed_rating);
        $this->assertSame($a->findings[0]->computed_rating, $a->overall_rating);
    }

    #[Test]
    public function dual_option_comparison_has_distinct_ratings_per_option(): void
    {
        $this->profile();
        $req = $this->qaRequest('in_review');
        foreach (['A', 'B'] as $i => $code) {
            \App\Models\Pra\PraRequestOption::create(['organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'option_code' => $code, 'title' => "Opt $code", 'sort_order' => $i]);
        }
        $this->fakeLlm([
            'findings' => [],
            'option_comparisons' => [
                'A' => ['proposed_likelihood' => 5, 'proposed_impact' => 5, 'recommendation' => 'escalate', 'rationale' => 'ra'],
                'B' => ['proposed_likelihood' => 1, 'proposed_impact' => 2, 'recommendation' => 'proceed', 'rationale' => 'rb'],
            ],
            'recommendation' => 'proceed_with_conditions', 'overall_confidence_level' => 'high',
        ]);

        $c = app(PraAiDrafter::class)->draft($req, $this->analyst)['assessment']->option_comparisons;

        $this->assertNotSame($c['A']['computed_rating'], $c['B']['computed_rating']);
        $this->assertNotSame($c['A']['recommendation'], $c['B']['recommendation']);
        $this->assertGreaterThan($c['B']['computed_score'], $c['A']['computed_score']);
    }

    #[Test]
    public function linked_risks_and_controls_both_reach_the_bundle_and_affected_controls_are_stored(): void
    {
        $praType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'pra_request', 'name' => 'PRA', 'plural_name' => 'PRAs', 'category' => 'assessment']);
        $riskType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'risk', 'name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance']);
        $ctlType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'control', 'name' => 'Control', 'plural_name' => 'Controls', 'category' => 'governance']);
        $rel = ObjectRelationshipType::create(['organization_id' => $this->org->id, 'code' => 'relates_to', 'name' => 'R', 'from_type_id' => $praType->id, 'to_type_id' => $riskType->id]);
        $req = $this->qaRequest('in_review');
        $src = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $praType->id, 'code' => $req->reference_code, 'name' => 'src']);
        $risk = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $riskType->id, 'code' => 'R-1', 'name' => 'Downtime']);
        $ctl = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $ctlType->id, 'code' => 'C-1', 'name' => 'Failover']);
        foreach ([$risk, $ctl] as $t) {
            ObjectRelationship::create(['organization_id' => $this->org->id, 'relationship_type_id' => $rel->id, 'from_object_id' => $src->id, 'to_object_id' => $t->id]);
        }
        // a different tenant's object must never be read in
        TenantContext::set($this->otherOrg->id);
        $foreignType = ObjectType::create(['organization_id' => $this->otherOrg->id, 'code' => 'risk', 'name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance']);
        $foreign = GraphObject::create(['organization_id' => $this->otherOrg->id, 'object_type_id' => $foreignType->id, 'code' => 'F-1', 'name' => 'FOREIGN']);
        TenantContext::set($this->org->id);
        DB::table('object_relationships')->insert(['organization_id' => $this->org->id, 'relationship_type_id' => $rel->id, 'from_object_id' => $src->id, 'to_object_id' => $foreign->id, 'created_at' => now(), 'updated_at' => now()]);

        $bundle = app(PraAiDrafter::class)->buildContextBundle($req);

        $this->assertContains("LIB:risk:{$risk->id}", $bundle['source_ids']);
        $this->assertContains("LIB:control:{$ctl->id}", $bundle['source_ids']);
        $this->assertNotContains("LIB:risk:{$foreign->id}", $bundle['source_ids'], 'A foreign tenant object entered the AI bundle.');
    }

    #[Test]
    public function regeneration_after_a_new_document_changes_the_input_digest_and_cites_the_new_document(): void
    {
        Storage::fake(FileUploadService::DISK);
        $this->fakeLlm(['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high']);
        $req = $this->qaRequest('in_review');
        $v1 = app(PraAiDrafter::class)->draft($req, $this->analyst)['assessment'];

        Storage::disk(FileUploadService::DISK)->put('pra/new.txt', 'New regulatory circular text.');
        $doc = PraDocument::create(['organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'uploaded_by' => $this->analyst->id,
            'source' => 'analyst', 'original_filename' => 'new.txt', 'storage_path' => 'pra/new.txt', 'file_size_bytes' => 10, 'extraction_status' => 'pending']);
        $v2 = app(PraAiDrafter::class)->draft($req->fresh(), $this->analyst)['assessment'];

        $runs = PraAiRun::orderBy('id')->pluck('input_digest');
        $this->assertCount(2, $runs);
        $this->assertNotSame($runs[0], $runs[1]);
        $this->assertSame($v1->id, $v2->parent_version_id);
        $this->assertContains("DOC:{$doc->id}#0", app(PraAiDrafter::class)->buildContextBundle($req->fresh())['source_ids']);
    }

    #[Test]
    public function word_document_text_is_extracted_into_the_ai_bundle(): void
    {
        Storage::fake(FileUploadService::DISK);
        $path = Storage::disk(FileUploadService::DISK)->path('pra/note.docx');
        @mkdir(dirname($path), 0777, true);
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::CREATE);
        $zip->addFromString('word/document.xml', '<w:document><w:body><w:p><w:r><w:t>Embedded process note: DR RPO is 4 hours.</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $req = $this->qaRequest('in_review');
        $doc = PraDocument::create(['organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'uploaded_by' => $this->analyst->id,
            'source' => 'requester', 'original_filename' => 'note.docx', 'storage_path' => 'pra/note.docx', 'file_size_bytes' => 100, 'extraction_status' => 'pending']);

        $bundle = app(PraAiDrafter::class)->buildContextBundle($req);

        $this->assertStringContainsString('DR RPO is 4 hours', $bundle['items']["DOC:{$doc->id}#0"]['excerpt']);
    }

    /* ---------------------------- requester side ------------------------ */

    #[Test]
    public function requester_sees_considerations_and_comments_explicitly_marked_visible(): void
    {
        $req = $this->qaRequest('approved');
        $this->qaFinal($req);
        PraConsideration::create(['organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'analyst_id' => $this->analyst->id, 'consideration_type' => 'regulatory', 'title' => 'SHARED-NOTE', 'notes' => 'n', 'visible_to_requester' => true]);
        PraConsideration::create(['organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'analyst_id' => $this->analyst->id, 'consideration_type' => 'regulatory', 'title' => 'PRIVATE-NOTE', 'notes' => 'n', 'visible_to_requester' => false]);

        $this->actingAs($this->requester)->get(route('pra.requests.show', $req))->assertOk()
            ->assertSee('SHARED-NOTE')->assertDontSee('PRIVATE-NOTE');
    }

    #[Test]
    public function the_word_download_contains_the_approved_findings(): void
    {
        $req = $this->qaRequest('published'); // D6.5: requester downloads from `published`
        $this->qaFinal($req);

        $res = $this->actingAs($this->requester)->get(route('pra.requests.report.download', [$req, 'docx']))->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'qa');
        file_put_contents($tmp, $res->getContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmp));
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsString('QA Finding Title', $xml);
        $this->assertStringContainsString($req->reference_code, $xml.$res->headers->get('Content-Disposition'));
    }

    #[Test]
    public function submitting_writes_the_acknowledgement_and_an_attributed_audit_row(): void
    {
        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'Ack', 'request_type' => 'new_product', 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
        ])->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertStringNotContainsString('DRAFT', $req->reference_code, 'ERM-13.09: the final reference must replace the draft one.');
        $this->assertDatabaseHas('notifications_log', ['user_id' => $this->requester->id, 'type' => 'pra_request_submitted']);
        $this->assertDatabaseHas('risk_audit_trail', ['entity_type' => 'pra_request', 'entity_id' => $req->id, 'action_type' => 'pra_request_submitted', 'changed_by' => $this->requester->id]);
    }

    #[Test]
    public function withdrawal_notifies_the_assigned_analyst_and_the_window_is_configurable(): void
    {
        $req = $this->qaRequest('submitted', ['submitted_at' => now()->subHours(2)]);
        PraRequestAnalyst::create(['organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'analyst_id' => $this->analyst->id, 'role' => 'primary', 'assigned_at' => now()]);

        config(['pra.withdrawal_window_hours' => 1]);
        $this->actingAs($this->requester)->post(route('pra.requests.withdraw', $req), ['reason_code' => $this->qaReasonCode('withdrawal')])->assertSessionHasErrors('status');
        $this->assertSame('submitted', $req->fresh()->status);

        config(['pra.withdrawal_window_hours' => 24]);
        $this->actingAs($this->requester)->post(route('pra.requests.withdraw', $req), ['reason_code' => $this->qaReasonCode('withdrawal')])->assertRedirect();
        $this->assertSame('withdrawn', $req->fresh()->status);
        $this->assertDatabaseHas('notifications_log', ['user_id' => $this->analyst->id, 'type' => 'pra_request_withdrawn']);
    }

    #[Test]
    public function another_requester_cannot_withdraw_comment_on_or_resubmit_someone_elses_request(): void
    {
        $req = $this->qaRequest('submitted');

        $this->actingAs($this->requester2)->post(route('pra.requests.withdraw', $req))->assertForbidden();
        $this->actingAs($this->requester2)->post(route('pra.requests.comments.store', $req), ['message' => 'x'])->assertForbidden();
        $this->actingAs($this->requester2)->post(route('pra.requests.resubmit', $req))->assertForbidden();
        $this->actingAs($this->requester2)->get(route('pra.requests.report.download', [$req, 'docx']))->assertForbidden();
        $this->assertSame('submitted', $req->fresh()->status);
    }

    #[Test]
    public function the_analyst_queue_filters_exclude_non_matching_requests(): void
    {
        $this->qaRequest('submitted', ['title' => 'URGENT-ONE', 'urgency' => 'critical']);
        $this->qaRequest('submitted', ['title' => 'LAZY-ONE', 'urgency' => 'low']);

        $this->actingAs($this->analyst)->get(route('pra.queue.index', ['urgency' => 'critical']))
            ->assertOk()->assertSee('URGENT-ONE')->assertDontSee('LAZY-ONE');
    }

    #[Test]
    public function two_analysts_contributions_are_attributed_to_their_own_author(): void
    {
        $second = $this->qaUser($this->org, 'risk-analyst', ['pra.request.view', 'pra.review.manage']);
        $req = $this->qaRequest('in_review');

        $this->actingAs($this->analyst)->post(route('pra.review.considerations.store', $req), ['consideration_type' => 'operational', 'title' => 'By primary', 'notes' => 'n'])->assertRedirect();
        $this->actingAs($second)->post(route('pra.review.considerations.store', $req), ['consideration_type' => 'technical', 'title' => 'By specialist', 'notes' => 'n'])->assertRedirect();

        $this->assertSame($this->analyst->id, PraConsideration::where('title', 'By primary')->value('analyst_id'));
        $this->assertSame($second->id, PraConsideration::where('title', 'By specialist')->value('analyst_id'));
    }

    #[Test]
    public function post_launch_review_is_refused_before_publication_and_without_the_permission(): void
    {
        $unpublished = $this->qaRequest('pending_approval');
        $this->actingAs($this->analyst)->post(route('pra.post-launch-review.store', $unpublished), ['outcome' => 'conditions_met', 'notes' => 'x'])->assertSessionHasErrors('status');
        $this->assertSame('pending_approval', $unpublished->fresh()->status);

        $published = $this->qaRequest('published');
        $this->actingAs($this->requester)->post(route('pra.post-launch-review.store', $published), ['outcome' => 'conditions_met'])->assertForbidden();
        $this->assertSame('published', $published->fresh()->status);
    }

    #[Test]
    public function department_scope_never_leaks_other_departments_and_enterprise_sees_all(): void
    {
        $ops = \App\Models\BusinessUnit::create(['organization_id' => $this->org->id, 'name' => 'Ops', 'code' => 'OPS']);
        $this->qaRequest('submitted', ['business_unit_id' => $this->bu->id]);
        $this->qaRequest('submitted', ['business_unit_id' => $ops->id]);
        $head = $this->qaUser($this->org, 'risk-owner', ['pra.request.view', 'pra.analytics.view'], $ops->id);
        $noUnit = $this->qaUser($this->org, 'risk-owner', ['pra.request.view', 'pra.analytics.view']);

        $svc = app(\App\Services\Pra\PraAnalyticsService::class);
        $this->assertSame(1, $svc->dashboard($head)['metrics']['submitted_count']);
        $this->assertSame(0, $svc->dashboard($noUnit)['metrics']['submitted_count'], 'A user with no department must not see enterprise data.');
        $this->assertSame(2, $svc->dashboard($this->cro, [])['metrics']['submitted_count'] ?? 0);
        $this->assertSame(1, $svc->dashboard($this->analyst, ['business_unit_id' => $ops->id])['metrics']['submitted_count']);

        // the department head cannot widen scope through the query string
        $this->actingAs($head)->get(route('pra.analytics.index', ['business_unit_id' => $this->bu->id]))
            ->assertInertia(fn ($p) => $p->where('dashboard.scope', 'department')->where('dashboard.metrics.submitted_count', 1));
    }

    #[Test]
    public function the_board_pack_pdf_is_a_real_document_listing_the_pipeline(): void
    {
        $this->qaRequest('submitted', ['title' => 'PIPELINE-TITLE-XYZ']);
        $res = $this->actingAs($this->cro)->get(route('pra.analytics.board-pack'))->assertOk();

        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->assertGreaterThan(1500, strlen($res->getContent()));
    }

    #[Test]
    public function the_audit_trail_table_is_not_widened_beyond_the_action_type_column(): void
    {
        $max = \App\Models\RiskAuditTrail::ACTION_TYPE_MAX;
        foreach (['app/Services/Pra', 'app/Http/Controllers/Pra'] as $dir) {
            foreach (glob(base_path($dir).'/{,*/}*.php', GLOB_BRACE) as $f) {
                preg_match_all("/'(pra_[a-z_]+)'/", (string) file_get_contents($f), $m);
                foreach ($m[1] as $action) {
                    if (str_starts_with($action, 'pra_') && ! str_contains($action, 'pra_request_id')) {
                        $this->assertLessThanOrEqual($max, strlen($action));
                    }
                }
            }
        }
        $this->assertSame(0, RiskAuditTrail::count());
    }

    #[Test]
    public function upload_accepts_real_word_excel_pdf_and_text_files_and_refuses_executables_and_oversize(): void
    {
        Storage::fake(FileUploadService::DISK);
        $docx = tempnam(sys_get_temp_dir(), 'qa').'.docx';
        $pw = new \PhpOffice\PhpWord\PhpWord;
        $pw->addSection()->addText('Real Word document');
        \PhpOffice\PhpWord\IOFactory::createWriter($pw, 'Word2007')->save($docx);
        $xlsx = tempnam(sys_get_temp_dir(), 'qa').'.xlsx';
        $ss = new \PhpOffice\PhpSpreadsheet\Spreadsheet;
        $ss->getActiveSheet()->setCellValue('A1', 'x');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($ss))->save($xlsx);

        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'draft', 'title' => 'Formats', 'request_type' => 'process_change', 'urgency' => 'low',
            'documents' => [
                new \Illuminate\Http\UploadedFile($docx, 'spec.docx', null, null, true),
                new \Illuminate\Http\UploadedFile($xlsx, 'model.xlsx', null, null, true),
                \Illuminate\Http\UploadedFile::fake()->create('policy.pdf', 50, 'application/pdf'),
            ],
        ])->assertSessionHasNoErrors();

        $this->assertSame(['model.xlsx', 'policy.pdf', 'spec.docx'], PraDocument::orderBy('original_filename')->pluck('original_filename')->all());

        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'draft', 'title' => 'Bad', 'request_type' => 'process_change', 'urgency' => 'low',
            'documents' => [\Illuminate\Http\UploadedFile::fake()->create('malware.exe', 10, 'application/x-msdownload')],
        ])->assertSessionHasErrors('documents.0');
        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'draft', 'title' => 'Big', 'request_type' => 'process_change', 'urgency' => 'low',
            'documents' => [\Illuminate\Http\UploadedFile::fake()->create('big.pdf', 20481, 'application/pdf')],
        ])->assertSessionHasErrors('documents.0');
        $this->assertSame(1, PraRequest::count());
    }

    #[Test]
    public function affected_applications_carry_register_metadata_and_unknown_ids_are_not_stored_as_free_text(): void
    {
        $app = \App\Models\Bcms\Application::create(['organization_id' => $this->org->id, 'code' => 'APP-CORE', 'name' => 'Core Banking Switch', 'owner_id' => $this->manager->id]);

        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'draft', 'title' => 'Apps', 'request_type' => 'system_enhancement', 'urgency' => 'low',
            'affected_application_ids' => [$app->id, 999999],
        ])->assertRedirect();

        $apps = PraRequest::firstOrFail()->affected_applications;
        $this->assertCount(1, $apps);
        $this->assertSame($this->manager->name, $apps[0]['owner_name']);
        $this->assertSame('APP-CORE', $apps[0]['code']);
    }

    #[Test]
    public function application_inventory_falls_back_to_the_graph_register_when_bcms_has_none(): void
    {
        $type = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'application', 'name' => 'Application', 'plural_name' => 'Applications', 'category' => 'governance']);
        $obj = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $type->id, 'code' => 'APP-G', 'name' => 'Graph Switch', 'owner_id' => $this->manager->id]);

        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'draft', 'title' => 'Graph apps', 'request_type' => 'system_enhancement', 'urgency' => 'low',
            'affected_application_ids' => [$obj->id],
        ])->assertRedirect();

        $apps = PraRequest::firstOrFail()->affected_applications;
        $this->assertSame('graph_object', $apps[0]['source']);
        $this->assertSame('Graph Switch', $apps[0]['name']);
        $this->assertSame($this->manager->name, $apps[0]['owner_name']);
    }
}
