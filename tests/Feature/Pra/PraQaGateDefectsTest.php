<?php

namespace Tests\Feature\Pra;

use App\Models\AuditTrailIsAppendOnly;
use App\Models\GraphObject;
use App\Models\ObjectRelationship;
use App\Models\ObjectRelationshipType;
use App\Models\ObjectType;
use App\Models\Pra\PraAssessment;
use App\Models\Pra\PraFinding;
use App\Models\Pra\PraReportTemplate;
use App\Models\Pra\PraRequest;
use App\Models\Pra\PraSignature;
use App\Models\Risk;
use App\Models\RiskAuditTrail;
use App\Models\WorkflowTask;
use App\Services\AuditTrailService;
use App\Services\Pra\Ai\PraAiDrafter;
use App\Services\Pra\PraApprovalService;
use App\Services\Pra\PraAssessmentService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;

/**
 * QA gate 1 — tests the implementation was missing. Each test here asserts the
 * behaviour the acceptance criterion / ADR / clause map demands. A failure is a
 * production defect, NOT a test bug: the phase goes back to the implementing agent.
 */
class PraQaGateDefectsTest extends PraQaTestCase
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

    /**
     * Decide a REAL approval task with the attestation ticked and return the row it wrote
     * (ADR 0032 D3). The request must be `finalised` with a locked final; the decision is
     * the first-level (risk manager) approval of a Low-rated request.
     */
    private function sign(PraRequest $req, PraAssessment $final, $signer): PraSignature
    {
        $instance = app(PraApprovalService::class)->submitForApproval($req->fresh(), $this->analyst);
        app(PraApprovalService::class)->decide(
            $req->fresh(), $instance->tasks()->open()->firstOrFail(), $signer, 'approve', ['attested' => true],
        );

        return PraSignature::where('pra_assessment_id', $final->id)->orderByDesc('id')->firstOrFail();
    }

    /** A finalised Low request with its locked final, ready for sign(). */
    private function finalisedWithFinal(string $rating = 'Low'): array
    {
        $req = $this->qaRequest('finalised', ['overall_rating' => $rating]);

        return [$req, $this->qaFinal($req, $rating)];
    }

    /* ----------------------------------------------------------------- *
     * Approval bypass and state-machine holes
     * ----------------------------------------------------------------- */

    #[Test]
    public function publish_is_refused_while_approval_is_still_pending(): void
    {
        $req = $this->qaRequest('pending_approval', ['overall_rating' => 'High']);
        $this->qaFinal($req, 'High');

        $this->actingAs($this->manager)->post(route('pra.approval.publish', $req));

        $this->assertSame('pending_approval', $req->fresh()->status, 'ERM-13.38/13.29: publish must not skip the approval workflow.');
        $this->assertNull($req->fresh()->published_at);
    }

    #[Test]
    public function publish_is_refused_after_a_rejection_returned_the_request_to_the_analyst(): void
    {
        $req = $this->qaRequest('analyst_drafting');
        $this->qaFinal($req, 'Low'); // the locked final from the rejected cycle still exists

        $this->actingAs($this->manager)->post(route('pra.approval.publish', $req));

        $this->assertSame('analyst_drafting', $req->fresh()->status, 'ERM-13.40: a rejected report must not be publishable on the stale final version.');
    }

    #[Test]
    public function ai_generation_does_not_move_a_requesters_private_draft(): void
    {
        Queue::fake();
        $draft = $this->qaRequest('draft', ['submitted_at' => null]);

        $this->actingAs($this->analyst)->post(route('pra.review.ai.generate', $draft));

        $this->assertSame('draft', $draft->fresh()->status, 'ERM-13.03: a draft is requester-only; the risk team must not be able to act on it.');
    }

    #[Test]
    public function ai_generation_on_a_published_request_does_not_reset_its_status(): void
    {
        Queue::fake();
        $req = $this->qaRequest('published');

        $this->actingAs($this->analyst)->post(route('pra.review.ai.generate', $req));

        $this->assertSame('published', $req->fresh()->status);
    }

    #[Test]
    public function finalise_cannot_reopen_an_already_published_request(): void
    {
        $req = $this->qaRequest('published');
        $draft = PraAssessment::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'version_number' => 1,
            'version_type' => 'analyst_edit', 'created_by' => $this->analyst->id, 'overall_rating' => 'Low',
            'recommendation' => 'proceed',
        ]);

        try {
            $this->actingAs($this->analyst)->post(route('pra.review.assessments.finalise', [$req, $draft]));
        } catch (\Throwable) {
        }

        $this->assertSame('published', $req->fresh()->status, 'finalise() rewrote the status of a published request back to finalised.');
    }

    #[Test]
    public function approval_screen_is_not_open_to_approvers_for_another_users_draft(): void
    {
        $draft = $this->qaRequest('draft', ['submitted_at' => null]);

        $this->actingAs($this->manager)
            ->get(route('pra.approval.show', $draft))
            ->assertForbidden();
    }

    #[Test]
    public function queue_does_not_expose_or_claim_a_requesters_draft(): void
    {
        $draft = $this->qaRequest('draft', ['title' => 'SECRET DRAFT TITLE', 'submitted_at' => null]);

        $this->actingAs($this->analyst)->get(route('pra.queue.index'))->assertDontSee('SECRET DRAFT TITLE');

        $this->actingAs($this->analyst)->post(route('pra.queue.claim', $draft));
        $this->assertDatabaseMissing('pra_request_analysts', ['pra_request_id' => $draft->id]);
    }

    #[Test]
    public function risk_team_cannot_attach_considerations_to_a_requesters_draft(): void
    {
        $draft = $this->qaRequest('draft', ['submitted_at' => null]);

        $this->actingAs($this->analyst)->post(route('pra.review.considerations.store', $draft), [
            'consideration_type' => 'regulatory', 'title' => 'T', 'notes' => 'N',
        ]);

        $this->assertDatabaseMissing('pra_considerations', ['pra_request_id' => $draft->id]);
    }

    #[Test]
    public function decide_rejects_a_task_that_belongs_to_a_different_request(): void
    {
        $svc = app(PraApprovalService::class);
        $reqA = $this->qaRequest('finalised', ['overall_rating' => 'Low']);
        $reqB = $this->qaRequest('finalised', ['overall_rating' => 'Low']);
        $this->qaFinal($reqA);
        $this->qaFinal($reqB);
        $svc->submitForApproval($reqA, $this->analyst);
        $instB = $svc->submitForApproval($reqB, $this->analyst);
        $taskB = $instB->tasks()->open()->first();

        $this->actingAs($this->manager)->post(route('pra.approval.decide', $reqA), [
            'task_id' => $taskB->id, 'decision' => 'approve', 'attested' => 1,
        ]);

        $this->assertSame(1, $instB->fresh()->tasks()->open()->count(), 'B\'s task was decided through request A\'s URL.');
        $this->assertSame(0, PraSignature::count());
        $this->assertInstanceOf(WorkflowTask::class, $taskB);
    }

    #[Test]
    public function requester_cannot_download_the_report_before_it_is_approved(): void
    {
        $req = $this->qaRequest('pending_approval', ['overall_rating' => 'High']);
        $this->qaFinal($req, 'High');

        $this->actingAs($this->requester)
            ->get(route('pra.requests.report.download', [$req, 'pdf']))
            ->assertStatus(404); // or 403 — anything but a 200 with the unapproved report
    }

    #[Test]
    public function only_the_requester_can_answer_a_clarification_and_resume_the_sla_clock(): void
    {
        $req = $this->qaRequest('pending_requester_input', ['sla_paused_at' => now()->subHour()]);

        $this->actingAs($this->analyst)->post(route('pra.requests.clarification.reply', $req), ['message' => 'Answered by the risk team itself.']);

        $this->assertSame('pending_requester_input', $req->fresh()->status, 'ERM-13.16: an analyst replying "as requester" resumed the SLA clock.');
    }

    #[Test]
    public function an_assessment_with_no_rating_cannot_be_finalised_and_silently_routed_as_medium(): void
    {
        $req = $this->qaRequest('analyst_drafting');
        $draft = PraAssessment::create([
            'organization_id' => $this->org->id, 'pra_request_id' => $req->id, 'version_number' => 1,
            'version_type' => 'ai_draft', 'created_by' => $this->analyst->id, 'overall_rating' => null,
        ]);

        $this->expectException(ValidationException::class);
        app(PraAssessmentService::class)->finalise($draft, $this->analyst);
    }

    #[Test]
    public function high_or_critical_register_link_is_refused_for_a_low_rated_request_and_is_idempotent(): void
    {
        $low = $this->qaRequest('published', ['overall_rating' => 'Low']);
        $this->actingAs($this->cro)->post(route('pra.review.link-register', $low), ['title' => 'Should not exist']);
        $this->assertSame(0, Risk::count(), 'ERM-13.56 applies to High/Critical only.');

        $high = $this->qaRequest('published', ['overall_rating' => 'High']);
        $this->actingAs($this->cro)->post(route('pra.review.link-register', $high), ['title' => 'Once']);
        $this->actingAs($this->cro)->post(route('pra.review.link-register', $high), ['title' => 'Twice']);
        $this->assertSame(1, Risk::count(), 'Double-submit created a duplicate enterprise risk.');
    }

    /* ----------------------------------------------------------------- *
     * Audit (13.57) and scheduling (13.20)
     * ----------------------------------------------------------------- */

    #[Test]
    public function audit_export_carries_actor_and_timestamp_for_every_event(): void
    {
        $req = $this->qaRequest('published', ['overall_rating' => 'High']);
        $this->actingAs($this->cro);
        AuditTrailService::record($req, 'pra_request_submitted', 'status', 'draft', 'submitted', 'Submitted');

        $json = $this->get(route('pra.analytics.audit-export', $req));
        $json->assertOk();
        $event = $json->json('events.0');

        $this->assertNotNull($event['timestamp'], 'ERM-13.57: export has no timestamp (reads performed_at/created_at; the columns are changed_at).');
        $this->assertSame($this->cro->id, $event['user_id'], 'ERM-13.57: export has no actor (reads user_id; the column is changed_by).');
        $this->assertSame('Submitted', $event['reason'], 'export drops the reason (reads reason; the column is change_reason).');
    }

    #[Test]
    public function approve_decision_writes_an_audit_entry(): void
    {
        $req = $this->qaRequest('finalised', ['overall_rating' => 'Low']);
        $this->qaFinal($req);
        $task = app(PraApprovalService::class)->submitForApproval($req, $this->analyst)->tasks()->open()->first();

        $this->actingAs($this->manager)->post(route('pra.approval.decide', $req), [
            'task_id' => $task->id, 'decision' => 'approve', 'attested' => 1,
        ]);

        $this->assertTrue(
            RiskAuditTrail::where('entity_type', 'pra_request')->where('entity_id', $req->id)
                ->where('action_type', 'like', 'pra_approv%')->where('action_type', '!=', 'pra_approval_rejected')->exists()
            || RiskAuditTrail::where('entity_id', $req->id)->where('action_type', 'like', '%sign%')->exists(),
            'Every state change writes an audit entry: the approve/sign decision (the most important one) writes none.'
        );
    }

    #[Test]
    public function pra_sweep_slas_is_registered_in_the_scheduler(): void
    {
        Artisan::call('schedule:list');

        $this->assertStringContainsString('pra:sweep-slas', Artisan::output(), 'ERM-13.20: the overdue flag only ever runs if something schedules it.');
    }

    /* ----------------------------------------------------------------- *
     * ERM-13.42 / clause map G1-G9 — the e-signature
     * ----------------------------------------------------------------- */

    #[Test]
    public function g5_signature_rows_cannot_be_updated_or_deleted(): void
    {
        [$req, $final] = $this->finalisedWithFinal();
        $sig = $this->sign($req, $final, $this->manager);

        $updated = $deleted = false;
        try {
            $sig->update(['signer_name_snapshot' => 'Forged']);
            $updated = true;
        } catch (\Throwable) {
        }
        try {
            $sig->delete();
            $deleted = true;
        } catch (\Throwable) {
        }

        $this->assertFalse($updated, 'G5: pra_signatures must be append-only (update path open).');
        $this->assertFalse($deleted, 'G5: pra_signatures must be append-only (delete path open).');
        $this->assertSame(1, PraSignature::count());
    }

    #[Test]
    public function g5_a_second_decision_on_the_same_task_writes_no_second_attestation(): void
    {
        // High: after level 1 the instance waits at level 2, so a replay of the level-1
        // task is distinguishable from "nothing happened".
        [$req, $final, $instance] = $this->qaPendingApproval('High');
        $task = $this->qaOpenTask($instance);
        $this->assertSame('risk_manager_approval', $task->node_code);

        $post = fn () => $this->actingAs($this->manager)->post(route('pra.approval.decide', $req), [
            'task_id' => $task->id, 'decision' => 'approve', 'attested' => 1,
        ]);
        $post();
        $post(); // double-submit / replay

        $this->assertSame(1, PraSignature::where('workflow_task_id', $task->id)->count(), 'ADR 0032 D3: a double submit must write one attestation, not two.');
        $this->assertSame(1, PraSignature::count());
        $open = $instance->fresh()->tasks()->open()->get();
        $this->assertCount(1, $open, 'The replay must not advance the instance a second time.');
        $this->assertSame('head_of_erm_approval', $open->first()->node_code);

        // The unique key is the backstop under the application check.
        $row = PraSignature::firstOrFail()->getAttributes();
        unset($row['id']);
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('pra_signatures')->insert($row);
    }

    #[Test]
    public function g4_the_attestation_holds_the_statement_shown_the_level_the_decision_and_the_version(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(10, 30, 0));
        $serverNow = now()->copy();

        [$req, $final, $instance] = $this->qaPendingApproval('Low');
        $task = $this->qaOpenTask($instance);

        // The request tries to dictate the time. It must be ignored.
        $this->actingAs($this->manager)->post(route('pra.approval.decide', $req), [
            'task_id' => $task->id, 'decision' => 'approve', 'attested' => 1, 'signed_at' => '2001-01-01 00:00:00',
        ]);

        $sig = PraSignature::where('workflow_task_id', $task->id)->first();
        $this->assertNotNull($sig, 'No attestation row was written by a real decision.');

        $this->assertSame($req->id, (int) $sig->pra_request_id);
        $this->assertSame($final->id, (int) $sig->pra_assessment_id);
        $this->assertSame((int) $final->version_number, (int) $sig->assessment_version_number, 'The attestation must name the locked final version it applied to.');
        $this->assertSame('risk_manager_approval', $sig->approval_level);
        $this->assertNotSame('', trim((string) $sig->approval_level_name), 'The level name at the time must be snapshotted.');
        $this->assertSame('approve', $sig->decision);
        $this->assertSame($this->manager->id, (int) $sig->signer_id);
        $this->assertSame($this->manager->name, $sig->signer_name_snapshot);
        $this->assertSame('risk-manager', $sig->signer_role_snapshot, 'The role that made them a candidate for the task.');

        $statement = (string) config('pra.signoff.statement');
        $this->assertNotSame('', trim($statement), 'config(pra.signoff.statement) must exist: the text shown beside the checkbox.');
        $this->assertStringContainsString($req->reference_code, $sig->statement, 'The stored statement must carry the reference.');
        $this->assertMatchesRegularExpression('/\b'.$final->version_number.'\b/', $sig->statement, 'The stored statement must carry the version.');
        $this->assertDoesNotMatchRegularExpression('/\{[a-z_]+\}|:(reference|version|decision)\b|\[(reference|version|decision)\]/i', $sig->statement, 'Unsubstituted placeholders left in the stored statement.');

        $this->assertTrue($sig->signed_at->equalTo($serverNow), 'signed_at must be the server clock, never the request value.');
        $this->assertNotNull($sig->created_at);
        $this->assertFalse(Schema::hasColumn('pra_signatures', 'updated_at'), 'The row is never updated: no updated_at.');
        foreach (['auth_method', 'pdf_sha256'] as $dead) {
            $this->assertFalse(Schema::hasColumn('pra_signatures', $dead), "{$dead} was withdrawn by ADR 0032 and must not ship in the first released schema.");
        }
    }

    #[Test]
    public function g4_an_approve_with_conditions_attestation_records_that_decision(): void
    {
        [$req, , $instance] = $this->qaPendingApproval('Low');

        $this->qaApprove($req, $instance, $this->manager, ['conditions' => [['title' => 'Pen test']]], 'approve_with_conditions');

        $this->assertSame('approve_with_conditions', PraSignature::firstOrFail()->decision);
        $this->assertSame('approved_with_conditions', $req->fresh()->status);
    }

    #[Test]
    public function g3r_an_approve_without_the_attestation_ticked_is_refused_at_the_service_layer_and_persists_nothing(): void
    {
        [$req, , $instance] = $this->qaPendingApproval('Low');
        $task = $this->qaOpenTask($instance);
        $auditBefore = RiskAuditTrail::where('entity_id', $req->id)->count();

        foreach (['approve', 'approve_with_conditions'] as $decision) {
            foreach ([[], ['attested' => false], ['attested' => '1'], ['attested' => 'on'], ['attested' => 1]] as $payload) {
                try {
                    app(PraApprovalService::class)->decide($req->fresh(), $task, $this->manager, $decision, $payload + [
                        'comments' => 'must not persist', 'conditions' => [['title' => 'Must not persist']],
                    ]);
                    $this->fail("{$decision} was accepted without a strict attested === true: ".json_encode($payload));
                } catch (ValidationException $e) {
                    $this->assertArrayHasKey('attested', $e->errors());
                }
            }
        }

        $this->assertSame(0, PraSignature::count());
        $this->assertSame(0, $req->conditions()->count());
        $this->assertSame(0, \App\Models\Pra\PraComment::where('pra_request_id', $req->id)->count());
        $this->assertSame($auditBefore, RiskAuditTrail::where('entity_id', $req->id)->count(), 'A refused attestation must write no audit row.');
        $this->assertSame('pending_approval', $req->fresh()->status);
        $this->assertSame(1, $instance->fresh()->tasks()->open()->count(), 'The task must still be open.');
    }

    #[Test]
    public function g3r_the_decide_route_refuses_an_unticked_checkbox_and_saves_nothing(): void
    {
        [$req, , $instance] = $this->qaPendingApproval('Low');

        $this->actingAs($this->manager)->post(route('pra.approval.decide', $req), [
            'task_id' => $this->qaOpenTask($instance)->id, 'decision' => 'approve',
        ])->assertSessionHasErrors('attested');

        $this->assertSame(0, PraSignature::count());
        $this->assertSame('pending_approval', $req->fresh()->status);
    }

    #[Test]
    public function g2r_a_locked_final_and_its_findings_cannot_be_altered_so_a_re_rendered_report_matches_what_was_attested(): void
    {
        [$req, $final] = $this->finalisedWithFinal('Low');
        $this->sign($req, $final, $this->manager);
        $finding = PraFinding::where('pra_assessment_id', $final->id)->firstOrFail();
        $presenter = app(\App\Presenters\Pra\PraRequestPresenter::class);
        $before = view('reports.pdf.pra-assessment', $presenter->reportViewData($req->fresh()))->render();

        $attempts = [
            'assessment update' => fn () => $final->fresh()->update(['overall_rating' => 'Critical']),
            'assessment rationale' => fn () => $final->fresh()->update(['recommendation_rationale' => 'Forged']),
            'finding update' => fn () => $finding->fresh()->update(['title' => 'Forged finding']),
            'finding delete' => fn () => $finding->fresh()->delete(),
            'finding create' => fn () => PraFinding::create([
                'organization_id' => $this->org->id, 'pra_assessment_id' => $final->id, 'title' => 'Smuggled finding',
                'description' => 'x', 'computed_score' => 1, 'computed_rating' => 'Low', 'ai_generated' => false,
            ]),
        ];
        foreach ($attempts as $label => $attempt) {
            try {
                $attempt();
                $this->fail("A2: a locked final accepted an {$label}.");
            } catch (\PHPUnit\Framework\AssertionFailedError $e) {
                throw $e;
            } catch (\Throwable) {
                // refused, as required
            }
        }

        $this->assertSame('Low', $final->fresh()->overall_rating);
        $this->assertSame('QA rationale.', $final->fresh()->recommendation_rationale);
        $this->assertSame('QA Finding Title', $finding->fresh()->title);
        $this->assertSame(1, PraFinding::where('pra_assessment_id', $final->id)->count());

        $after = view('reports.pdf.pra-assessment', $presenter->reportViewData($req->fresh()))->render();
        $this->assertSame($before, $after, 'The re-rendered report differs from what was attested: its source was mutable.');
    }

    #[Test]
    public function g5_the_attestation_model_throws_the_append_only_exception_on_update_and_delete(): void
    {
        [$req, $final] = $this->finalisedWithFinal();
        $sig = $this->sign($req, $final, $this->manager);

        foreach ([fn () => $sig->update(['statement' => 'Forged']), fn () => $sig->delete()] as $op) {
            try {
                $op();
                $this->fail('PraSignature accepted an update/delete.');
            } catch (AuditTrailIsAppendOnly) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(1, PraSignature::count());
    }

    #[Test]
    public function the_report_lists_every_attestation_with_level_decision_and_system_clock_wording(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(9, 0, 0));
        [$req, , $instance] = $this->qaPendingApproval('High');
        $this->qaApprove($req, $instance, $this->manager);
        $this->travel(2)->hours();
        $this->qaApprove($req, $instance, $this->headOfErm, [], 'approve_with_conditions');
        $this->assertContains($req->fresh()->status, ['approved', 'approved_with_conditions']);

        $html = view('reports.pdf.pra-assessment', app(\App\Presenters\Pra\PraRequestPresenter::class)->reportViewData($req->fresh()))->render();
        $text = html_entity_decode(strip_tags($html));

        foreach (PraSignature::orderBy('id')->get() as $sig) {
            $this->assertStringContainsString($sig->signer_name_snapshot, $text);
            $this->assertStringContainsString($sig->signer_role_snapshot, $text);
            $this->assertStringContainsString($sig->approval_level_name, $text, 'Every attestation must list its approval level.');
            $this->assertStringContainsString($sig->signed_at->format('Y-m-d H:i'), $text, 'Every attestation must list its date and time.');
        }
        $this->assertSame(2, substr_count(strtolower($text), 'in-app attestation'), 'Both levels must be listed with the in-app attestation wording.');
        $this->assertGreaterThanOrEqual(2, substr_count(strtolower($text), 'system clock'), 'ADR 0032 D3.5: "time recorded by the system clock".');
        foreach (['digital signature', 'legally timestamped', 'sha-256', 'pdf sha'] as $banned) {
            $this->assertStringNotContainsStringIgnoringCase($banned, $text, "G7: the report must never say [{$banned}].");
        }
    }

    #[Test]
    public function g9_the_word_copy_is_labelled_unsigned(): void
    {
        $req = $this->qaRequest('published'); // D6.5: the requester gets the report from `published`
        $this->qaFinal($req);

        $res = $this->actingAs($this->requester)->get(route('pra.requests.report.download', [$req, 'docx']))->assertOk();
        $tmp = tempnam(sys_get_temp_dir(), 'qa');
        file_put_contents($tmp, $res->getContent());
        $zip = new \ZipArchive;
        $zip->open($tmp);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsStringIgnoringCase('unsigned', $xml, 'G9: the DOCX must say it is an unsigned rendition.');
    }

    #[Test]
    public function the_word_copy_carries_the_unsigned_label_reference_version_and_controlled_record_header(): void
    {
        $req = $this->qaRequest('published'); // D6.5
        $final = $this->qaFinal($req);

        $res = $this->actingAs($this->requester)->get(route('pra.requests.report.download', [$req, 'docx']))->assertOk();
        $text = $this->qaDocxText($res->getContent());

        $this->assertStringContainsString('Editable Word copy generated by Atheris ERM on', $text);
        $this->assertStringContainsString('It is not a controlled record.', $text);
        $this->assertStringContainsString('UNSIGNED WORD COPY', $text, 'ADR 0032 D2.3: the label is upper case, as specified.');
        $this->assertStringContainsString('not the signed record', $text);
        $this->assertStringContainsString($req->reference_code, $text);
        $this->assertMatchesRegularExpression('/assessment version '.$final->version_number.'\b/i', $text);
    }

    /* ----------------------------------------------------------------- *
     * AI: E1-E6, outage, context bundle
     * ----------------------------------------------------------------- */

    #[Test]
    public function e5_ai_is_refused_when_the_resolved_endpoint_is_not_self_hosted(): void
    {
        config(['llm.profiles.local-ollama.endpoint' => 'https://api.vendor-ai.example.com']);
        $this->fakeLlm(['findings' => [], 'recommendation' => 'proceed', 'overall_confidence_level' => 'high']);
        $req = $this->qaRequest('in_review');

        $res = app(PraAiDrafter::class)->draft($req, $this->analyst);

        $this->assertFalse($res['ok'], 'E5: PRA data was sent to a public endpoint; policy must block until the DPIA is updated.');
        Http::assertNothingSent();
    }

    #[Test]
    public function a_failed_ai_job_does_not_leave_the_request_stuck_in_ai_drafting(): void
    {
        config(['queue.default' => 'sync']);
        Http::fake([
            '*/api/tags' => Http::response(['models' => []], 200),
            '*/api/generate' => Http::response([], 503),
        ]);
        $req = $this->qaRequest('in_review');

        $this->actingAs($this->analyst)->post(route('pra.review.ai.generate', $req));

        $this->assertSame(1, \App\Models\Pra\PraAiRun::count(), 'precondition: the queued job ran inline and failed');
        $this->assertNotSame('ai_drafting', $req->fresh()->status, 'Outage: the request stays in ai_drafting for ever (no revert, no failed() handler).');
    }

    #[Test]
    public function a_link_made_at_intake_survives_the_reference_code_change_and_reaches_the_ai_bundle(): void
    {
        $praType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'pra_request', 'name' => 'PRA', 'plural_name' => 'PRAs', 'category' => 'assessment']);
        $riskType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'risk', 'name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance']);
        ObjectRelationshipType::create(['organization_id' => $this->org->id, 'code' => 'relates_to', 'name' => 'Relates', 'from_type_id' => $praType->id, 'to_type_id' => $riskType->id]);
        $risk = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $riskType->id, 'code' => 'RK-1', 'name' => 'Switch Downtime']);

        $this->actingAs($this->requester)->post(route('pra.requests.store'), [
            'intent' => 'submit', 'title' => 'Linked', 'request_type' => 'new_product', 'urgency' => 'low',
            'current_process' => 'A', 'proposed_process' => 'B', 'justification' => 'C',
            'linked_object_ids' => [$risk->id],
        ])->assertRedirect();

        $req = PraRequest::firstOrFail();
        $this->assertStringStartsWith('PRA-2', $req->reference_code);

        $bundle = app(PraAiDrafter::class)->buildContextBundle($req);
        $this->assertContains("LIB:risk:{$risk->id}", $bundle['source_ids'], 'ERM-13.11 -> 13.26: the graph node was keyed on the PRA-DRAFT code, so after submit the AI never sees the linked risk.');
        $this->assertTrue(ObjectRelationship::count() >= 1);
    }

    #[Test]
    public function fixture_4_risks_linked_to_an_affected_application_reach_the_ai_bundle(): void
    {
        $appType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'application', 'name' => 'App', 'plural_name' => 'Apps', 'category' => 'governance']);
        $riskType = ObjectType::create(['organization_id' => $this->org->id, 'code' => 'risk', 'name' => 'Risk', 'plural_name' => 'Risks', 'category' => 'governance']);
        $rel = ObjectRelationshipType::create(['organization_id' => $this->org->id, 'code' => 'relates_to', 'name' => 'Relates', 'from_type_id' => $appType->id, 'to_type_id' => $riskType->id]);
        $app = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $appType->id, 'code' => 'APP-CORE', 'name' => 'Core Banking Switch']);
        $risk = GraphObject::create(['organization_id' => $this->org->id, 'object_type_id' => $riskType->id, 'code' => 'R-001', 'name' => 'Switch Downtime']);
        ObjectRelationship::create(['organization_id' => $this->org->id, 'relationship_type_id' => $rel->id, 'from_object_id' => $app->id, 'to_object_id' => $risk->id]);

        $req = $this->qaRequest('in_review', ['affected_applications' => [['id' => $app->id, 'source' => 'graph_object', 'name' => 'Core Banking Switch']]]);
        $bundle = app(PraAiDrafter::class)->buildContextBundle($req);

        $this->assertContains("LIB:risk:{$risk->id}", $bundle['source_ids'], 'Fixture 4 / ERM-13.26: risks linked to the affected application are never traversed.');
    }

    #[Test]
    public function a_template_section_the_model_omitted_is_not_filled_with_the_unrecognised_references_list(): void
    {
        PraReportTemplate::create([
            'organization_id' => $this->org->id, 'name' => 'T', 'sections' => ['Executive Summary', 'Third-Party Impact'],
            'is_default' => true, 'is_active' => true,
        ]);
        $this->fakeLlm([
            'findings' => [], 'report_sections' => ['Executive Summary' => 'text'],
            'unrecognised_references' => ['CBN-Zeta-9999'], 'recommendation' => 'proceed', 'overall_confidence_level' => 'low',
        ]);

        $res = app(PraAiDrafter::class)->draft($this->qaRequest('in_review'), $this->analyst);

        $this->assertNotSame(['CBN-Zeta-9999'], $res['assessment']->report_sections['Third-Party Impact'] ?? null, 'ERM-13.33: an omitted section is back-filled with unrelated data.');
    }
}
