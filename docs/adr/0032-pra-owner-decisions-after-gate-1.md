# ADR 0032 — PRA: the owner's decisions after gate 1, and the rulings the fix cycle builds against

**Status:** Accepted · **Date:** 2026-12-09 · **Phase:** PRA fix cycle 1 (after gate 1 FAIL)
**Author:** `architect` · **Amends:** ADR 0031 §3c (freeze), §3d (E2, E3), §3e (sign-off), §3f (Word)
**Decided by:** the owner, 2026-12-09, five binding decisions (D1–D5 below, quoted where wording matters)
**Consumers:** `backend-engineer` · `frontend-engineer` · `compliance-analyst` · `qa-engineer` · `code-reviewer` · ERM reporting surfaces (D2) · WP-06 workflow library (D1) · RCSA and Risk Acceptance tracks (D3 contract, adoption later)

## Context

Gate 1 on the overnight PRA build failed with **32 numbered defects** (qa-engineer report,
2026-12-09; 27 of them pinned by `tests/Feature/Pra/PraQaGateDefectsTest.php`). Several cannot be
fixed without a decision. The clearest case: G1–G5, G8 and G9 demanded a hash-chained, re-authenticated,
stored-PDF signature that ADR 0031 never adopted. The owner settled those questions the same day.
This ADR records the decisions, rules on every remaining defect, and re-freezes the schema.

**The freeze is amended in place, in `2026_12_09_100001_create_pra_tables.php`.** That migration has
never been committed, pushed, deployed or run on a shared database, so no database anywhere holds the
old shape. *Rejected alternative:* a second migration. It would pay for a deployed history that does
not exist, and it would ship two dead columns (`pdf_sha256`, `auth_method`) into the first released
schema. The rule in ADR 0031 §4 still binds from the moment this branch is committed. After that, any
further change needs a new migration and a new ADR.

Reading this file reveals five more defects, numbered **A1–A5** and ruled in §D6:
- **A1.** The approval nodes use an `assignee` key that `AssigneeResolver` never reads.
- **A2.** A locked final assessment is mutable.
- **A3.** The prompt is never fitted to the 4,096-token window.
- **A4.** The graph sync falls back to an arbitrary relationship type.
- **A5.** Widening `SUPPORTED` made Word output reachable on every report surface.

---

## D1 — Approvers are configured in the workflow, not in code

| # | Ruling |
|---|---|
| 1 | The graph moves out of `PraApprovalService::ensureDefaultDefinition()` (deleted) and into `WorkflowLibrary::praAssessmentApproval()`, the library's 11th blueprint. `WorkflowPublisher::provision()` installs it. That is idempotent, so a customer's designer edits survive a reinstall. From then on it is edited only in the WP-06 designer. `submitForApproval` calls `WorkflowEngine::startFor('pra_assessment_approval', …)`, which takes the latest published version. If none is published, it raises a `ValidationException` ("No published PRA approval workflow; ask an administrator"). It never creates a definition inline. |
| 2 | Nodes use the canonical keys `assignee_rule` / `assignee_config`. The current `'assignee' => [...]` is read by nothing, so `AssigneeResolver` defaults to `role` with no roles and offers every PRA task to nobody (**A1**). Every PRA approval node carries `required_permission: pra.approval.act`, `sla_hours: 72`, `allow_return: true`. |
| 3 | The default blueprint is below. `board-member` is removed. Each `*_approval` node has `outcome == 'reject'` → `end_rejected`. Gateways put their default (unconditional) edge last. |

| Node | Assignee (`role`) | Reached when |
|---|---|---|
| `risk_manager_approval` | `risk-manager` | every request |
| `rating_gateway_l2` → `head_of_erm_approval` | `head-of-erm` | L1 approved and `in_list(get(subject,'overall_rating'),['High','Critical'])`; otherwise `end_approved` |
| `rating_gateway_l3` → `cro_approval` | `chief-risk-officer` | L2 approved and `get(subject,'overall_rating') == 'Critical'`; otherwise `end_approved` |

| # | Ruling |
|---|---|
| 4 | **Who may decide is the engine's answer, not the controller's.** `PraRequestBinding::gate()` returns the policy ability `decideApproval`. That ability requires status `pending_approval` plus SoD 13.41: not the requester, and not an analyst who drafted or finalised the assessment. `WorkflowEngine::canAct()` therefore enforces assignment, `required_permission` and SoD together. `decide` calls `canAct()` and does not re-implement it. |
| 5 | **`PraApprovalDefinitionGuard`** runs at `submitForApproval` and fails closed. It checks that every `approval` node has an `outcome == 'reject'` edge reaching an `end` node with outcome `rejected`. It checks that every role named by a `role`/`group` rule holds `pra.approval.act` in `RiskPermissionCatalog::roles()`, and that every `user`-rule user holds it. A definition the designer can publish but PRA cannot use is refused with a message naming the node. *Rejected:* putting the reject-edge rule in the shared `WorkflowDefinitionValidator`. That would change the publishability of the ten shipped processes, which is a product-wide change and outside this module's remit. |
| 6 | **`head-of-erm` does not exist.** `RiskPermissionCatalog::roles()` defines `super-admin`, `risk-manager`, `risk-champion(s)`, `risk-owner`, `risk-analyst`, `chief-risk-officer`, `compliance-officer`, `board-member`, `loss-event-manager` and `issue-manager`, and no seeder creates another. It is introduced as `'head-of-erm' => $riskManager`. `$riskManager` already carries every `pra.*` grant and gains `pra.analytics.analyst` (D5), which `chief-risk-officer` inherits by spreading it. It is added to `config/authorization.php` `full_org_roles` and as a commented example in `config/sso.php`. *Rejected:* aliasing it to `risk-manager`. The owner named three distinct approvers, and an alias makes L1 and L2 one population, which leaves cross-level SoD unprovable. *Rejected:* a PRA-only `pra-approver` role. Approver identity is an organisational role, not a module one. |
| 7 | `PraRequestBinding::context()` and `submitForApproval` pass `overall_rating` as stored: no `?? 'Medium'`, and no `?? 'proceed_with_conditions'` (defect 7). |

## D2 — Word is offered alongside PDF, product-wide, surface by surface

| # | Ruling |
|---|---|
| 1 | `DocumentRenderer` keeps `FORMAT_DOCX` in `SUPPORTED` (what the renderer *can* produce). `normalise(string $format, ?array $offered = null)` gains an optional list of what the *surface* offers: a format outside it throws `InvalidArgumentException`, which the controller maps to 422. The reason is **A5**: widening `SUPPORTED` already made Word reachable, unreviewed, on ERM `executive`/`regulatory` (`ReportController::documentResponse`) and the report-library queue (`QueueReportRequest`). It also turned the "unreachable" `default` arm of five TPRM register controllers into a reachable 500. |
| 2 | Every `.docx` the renderer writes opens with one header line: *"Editable Word copy generated by Atheris ERM on {date}. It is not a controlled record."* |
| 3 | G9 still applies to PRA. The PRA Word copy also carries: *"UNSIGNED WORD COPY — not the signed record. The approval attestations are held in Atheris ERM against {reference}, assessment version {n}."* |
| 4 | `tests/Feature/DocumentOutputTest.php:132` becomes `excel_is_accepted_as_an_alias_html_and_pptx_are_refused_and_docx_is_produced`. It asserts that `html` and `pptx` throw, that `normalise('docx') === 'docx'`, and that `normalise('docx', ['pdf','xlsx','csv'])` throws. |

| Word **now** (this cycle) | Word **later** (own phase, not this branch) |
|---|---|
| PRA assessment report (ERM-13.47) | PRA pipeline board pack. It is a landscape table, so PDF/XLSX. |
| ERM Executive report, ERM Regulatory report: `documentResponse`, plus the report-library queue for those two types | Risk register extract. It is a wide table, so XLSX is the format. |
| Custom report page (`GenerateCustomReportRequest::FORMATS` and its `format` rule gain `docx`), including the new PRA sections (D5) | ERM, TPRM and BCMS board packs. They carry charts and landscape layout, and the HTML→Word import drops both. |
| | TPRM DORA, CBN, PCI, NDPA-CAR and operational registers: regulator formats are XLSX/CSV. These **must pass `$offered` without docx now**, so they refuse Word with a 422 instead of a 500. |
| | RCSA snapshot. It is a frozen evidence PDF stored at submission, a separate track. ADR 0031 §3f's "serves RCSA" is deferred, not withdrawn. |
| | BCMS plan document. It depends on the frozen-vs-live rendering decision (ADR 0011). |

## D3 — The e-signature is a checkbox attestation

The owner: *"a checkbox attestation, captured as 'signed' with a date stamp"*. Re-authentication,
a hash chain, a stored signed PDF and a verification export are **not required**.

**The `pra_signatures` row** is one per approval decision that approves:

| Column | Holds |
|---|---|
| `pra_request_id`, `pra_assessment_id`, `assessment_version_number` | the request and the locked final version the decision applied to |
| `workflow_task_id` (**unique**) | the WP-06 task decided. The unique key also makes a double-submit write one row, not two. |
| `approval_level`, `approval_level_name` | the node code and its name *at the time*. The designer can rename nodes later. |
| `decision` | `approve` \| `approve_with_conditions` |
| `signer_id`, `signer_name_snapshot`, `signer_role_snapshot` | the signer. The role is the one that made them a candidate for the task; for a `user` rule, their roles joined. There is no FK to `users`, so deleting a user deletes nothing (G6). |
| `statement` | the exact attestation text shown beside the checkbox, rendered from `config('pra.signoff.statement')` with reference, version and decision substituted |
| `signed_at` | `now()` on the server. **Never** read from the request. |
| `created_at` | there is no `updated_at`. The row is never updated. |

| # | Ruling |
|---|---|
| 1 | **Immutable at the model level.** `PraSignature` sets `UPDATED_AT = null`, and its `booted()` `updating`/`deleting` hooks throw `App\Models\AuditTrailIsAppendOnly`. That is the `RiskAuditTrail` / `Tprm\AuditLog` pattern. There is no DB trigger: the owner said model level, and `CREATE TRIGGER` needs SUPER on MySQL 8. *Known limit, accepted:* a raw query-builder write bypasses the guard, exactly as it does for BCMS. |
| 2 | **The attestation is enforced at the service layer.** `approve` / `approve_with_conditions` require `attested === true` in the payload, or a `ValidationException` is thrown and the whole transaction rolls back: no conditions, comments, signature, audit row or advance. The FormRequest rule is `accepted`. This replaces G3's "refused at the service layer, not only in the UI" with the owner's mechanism. |
| 3 | `reject` writes no attestation. It needs a `reason` (13.40) and a `reason_code` (D5). The record of a rejection is the audit row plus the engine's `workflow_actions`. |
| 4 | **A locked final is immutable (A2).** With G2 withdrawn, a later download is re-rendered, and it is faithful only if its source cannot change. `PraAssessment` refuses `updating` once `is_locked` was already true. `PraFinding` refuses `updating`/`deleting`/`creating` when its assessment is locked. |
| 5 | **Wording.** The UI, the PDF and every guide say *"Signed (in-app attestation) — {name}, {role}, {level}, {date time}, time recorded by the system clock"*. Never "digital signature", and never "legally timestamped" (G7; owner Q6 = no TSA). |
| 6 | **`ElectronicSignoffService` does not stay shared.** It moves to `App\Services\Pra\PraSignoffService`, and `app/Services/Signoff/` is deleted. It imports only PRA models, it has one consumer, and its docblock claim ("used across PRA, Risk Acceptance and RCSA") is false today. Without re-auth, hashing and PDF storage, what remains is a row insert, which does not earn a shared abstraction before a second consumer exists. **The row shape above is the shared part:** it is the product's attestation standard. ERM-07.20 and ERM-08.25 adopt it by their own ADR, and that is when it is extracted to a module-blind table (clause map §6.3, deferred, not rejected). |

**G1–G9 after the owner's decision:**

| | Status | What survives |
|---|---|---|
| G1 content hash and PDF hash | **Withdrawn** (owner) | Version binding through `pra_assessment_id` + `assessment_version_number`, and the A2 lock |
| G2 stored PDF bytes | **Withdrawn** (owner) | Re-render from the locked final plus the immutable attestations |
| G3 re-auth evidence | **Withdrawn** (owner) | The checkbox, enforced at the service layer (ruling 2) |
| G4 statement, level, task | **Applies** | `statement`, `approval_level(_name)`, `workflow_task_id`, `decision` |
| G5 append-only | **Applies**, model level | — |
| G5 hash chain, and G8 verification export | **Withdrawn** (owner) | The 13.57 audit export carries attestations (defect 22) |
| G6 no cascade on user delete | **Applies**, already met | — |
| G7 system-clock wording | **Applies** | ruling 5 |
| G9 Word copy labelled | **Applies** | D2.3 |

**`PraQaGateDefectsTest` g-tests.** The qa-engineer rewrites these; the implementing agent does not.

| Test | Verdict | Replacement assertion |
|---|---|---|
| `g5_signature_rows_cannot_be_updated_or_deleted` | **Still applies** | Body unchanged. Only the `sign()` helper changes: it decides a real task with `attested => true`. |
| `g5_signature_rows_are_hash_chained` | **Withdrawn** | `g5_a_second_decision_on_the_same_task_writes_no_second_attestation`: double POST to `decide` gives 1 row and 1 advance |
| `g1_g3_g4_signature_records_statement_content_hash_and_reauth_evidence` | **G4 applies; G1, G3 withdrawn** | `g4_the_attestation_holds_the_statement_shown_the_level_the_decision_and_the_version`: values from a real decide under `travelTo()`; `statement` equals the rendered config text, including reference and version; `signed_at` equals the travelled server time even when the request posts a `signed_at` |
| `g2_the_signed_pdf_bytes_are_stored_and_the_stored_file_matches_the_recorded_hash` | **Withdrawn** | `g3r_an_approve_without_the_attestation_ticked_is_refused_at_the_service_layer_and_persists_nothing` |
| `g2_the_downloaded_signed_report_is_byte_identical_to_what_was_signed` | **Withdrawn** | `g2r_a_locked_final_and_its_findings_cannot_be_altered_so_a_re_rendered_report_matches_what_was_attested`, plus `the_report_lists_every_attestation_with_level_decision_and_system_clock_wording` (asserted on the rendered Blade HTML) |
| `g9_the_word_copy_is_labelled_unsigned` | **Still applies** | Unchanged |

The same rule applies elsewhere:
- In `PraQaGateTest`:
  - `a_failed_reauth_persists_nothing_conditions_comments_or_signature` becomes `a_missing_attestation_persists_nothing_conditions_comments_or_signature`.
  - `signing_requires_credentials_at_the_service_layer_not_only_in_the_ui` becomes `approving_requires_the_attestation_at_the_service_layer_not_only_in_the_ui`.
  - `high_risk_goes_through_two_levels_and_each_level_signs_with_a_different_signer` stays, re-pointed at D1's default: High goes risk manager → head of ERM, and a Critical third level is added.
- `PraApprovalTest::test_erm_13_42_in_app_esignature_requires_reauth_and_hashes_pdf` becomes `test_erm_13_42_checkbox_attestation_is_recorded_with_system_time_and_cannot_be_altered`.
- Defect 14 (the TOTP bypass) is **withdrawn**: there is no re-auth left to bypass, and `reauthenticate()` is deleted.

## D4 — AI is Granite on the bank's host, and it "learns" by retrieval

> **WITHDRAWN IN PART by the owner, 2026-12-09:** "Leave Ai learning part out, We use Ollama
> Granite for AI drafting, just like we have here" (the AI Treatment Plan Builder,
> `resources/js/Pages/Treatments/Create.jsx`). The retrieval "learning" below is **not built**:
> no `PraLearningContext` and no `context_manifest.learning`. The E2 reversal is void, and the
> clause map's original E2 stands: stored feedback never reaches a prompt. Still in force from this
> section: Granite only, the E5 self-hosted endpoint block, and the E3 90-day prune. A3, fitting
> the prompt to the context window, is unchanged.

Granite does not retrain. Nothing in this product updates weights, and nothing will.
**"Learning" is defined as tenant-scoped retrieval.** Before each draft, the context bundle is given
calibration material drawn from this organisation's own reviewed work.

**E2 is reversed.** The clause map's E2 required that `pra_feedback` is never read into a prompt.
The owner has overruled that. NDPA reasoning:
- The data never leaves the bank's host. The model is the deployment's own Ollama (E1, E6), and E5
  makes a remote endpoint impossible by policy.
- The purpose is unchanged: assessing the bank's own change requests.
- The material is the bank's own reviewed records, already retained under owner Q5.
- No processor, transfer or new recipient is introduced (NDPA s.25 purpose, s.24(1)(b) compatibility).
- The DPIA records the change. `compliance-analyst` updates clause map §6.1 E2 and
  `PRA-DPIA-AND-13-35-EVIDENCE.md` in this cycle.
- The examiner answer to "does it learn from our data?" becomes: *"Yes, only within this
  organisation and only by being shown past approved assessments and analyst feedback at drafting
  time. It never updates the model, and nothing leaves the host."*

**`App\Services\Pra\Ai\PraLearningContext`** is the only class that reads `pra_feedback` or prior
assessments for a prompt.

| Rule | Value |
|---|---|
| Tenant | `organization_id = $request->organization_id`, explicit in every query and not trusted to the global scope alone. Every loaded row's `organization_id` is re-asserted, and a mismatch throws. The job already runs under `TenantContext`. |
| Exemplars | `pra_assessments` rows with `version_type = 'final'` and `is_locked`, whose request is in `approved`, `approved_with_conditions`, `published`, `post_launch_review` or `closed`. The current request is excluded. **Max 3.** |
| Feedback | `pra_feedback` rows with a non-empty `comment`. First this request's own earlier runs (the regeneration case), then other requests of the same `request_type`. Within each, low-rated or thumbs-down rows come before the rest. **Max 5.** |
| Ranking | Deterministic, so `input_digest` is reproducible: same `request_type` > same `risk_category_id` > same `business_unit_id`, then most recent `finalised_at`, then `id`. **No embeddings and no vector store.** MeiliSearch and Prism are not installed (ADR 0010). |
| Recency | `pra.ai.learning.lookback_months` = 24 |
| What an exemplar carries | Title (≤120 chars), request type, category name, final rating, recommendation, up to 5 finding titles with computed ratings, and rationale (≤300 chars). **No person's name, no requester or department.** A feedback note carries the comment (≤300 chars), thumbs and rating. |
| Source ids | `PRIOR:<assessment_id>` and `FB:<feedback_id>`. These are **calibration, not evidence**: `PraCitationChecker` treats them as non-citable, and a finding citing only these is `unsupported`. Prompt `pra.draft.v2` says so. |
| Switch | `pra.ai.learning.enabled` (default true) and the tenant setting `organizations.settings.pra_ai_learning_enabled` (default true; no schema). Learning is never shown to a requester. |

**Context window (A3).** The gateway declares `num_ctx = 4096` product-wide (`config/llm.php`,
ADR 0015 §6d), and PRA reserves `max_tokens = 2400`. The prompt today is never fitted to the window,
so llama.cpp evicts the earliest tokens, which are the system rules, without a trace. PRA adopts the
TPRM derivation, guard-tested the same way:

`input_chars = floor((num_ctx − budgets.pra.max_tokens) × 3.5) − rendered_overhead` ≈ 5,900 − overhead.

The bundle is filled in this order:
1. `REQ:*`
2. `OPT:*`
3. `ANL:*`
4. `LIB:*` (code and name; description ≤200 chars)
5. The **learning slice**, reserved at `pra.ai.learning.budget_share` = 0.20 of `input_chars`. If there are no candidates, the slice is released to documents.
6. `DOC:*` excerpts take what remains.

Everything cut or omitted is recorded. At this window, "learning" realistically means one exemplar
and two feedback notes: calibration, not breadth. The lever is `num_ctx`, which is a product-wide
ADR 0015 decision needing a probe on the bank's host, and is **not taken here**.

| | Ruling |
|---|---|
| E3 | `pra_ai_runs` gains `context_manifest` (json, never hashed): `{included[], truncated[], omitted[], learning:{assessments[], feedback[]}, budget:{num_ctx, max_tokens, input_chars}}`. These are ids, not text, which is what E3 asked for. `raw_response_json` is kept for **90 days** (`pra.ai.raw_response_retention_days`), then set to null by `pra:prune-ai-responses` (daily). The parsed `ai_draft` version is the permanent record (owner Q5). `raw_response_json` is never in a requester payload or an export. |
| E5 | **Stays.** `PraAiPolicy` resolves `llm.default_profile`'s endpoint host. The draft is refused, with no HTTP sent, `outcome = 'refused'` and `refusal_reason = 'endpoint_not_self_hosted'`, unless the host is one of these: `localhost`, `127.0.0.0/8`, `::1`, `10/8`, `172.16/12`, `192.168/16`, or listed in `pra.ai.self_hosted_hosts`. A profile with a non-null `unit_cost_per_1k_tokens_minor` is refused too. There is no DNS lookup, because a lookup can be rebound. |
| E1 | The PRA admin landing page shows a read-only **AI data handling** panel: profile, resolved host, *self-hosted / refused*, model, `num_ctx`, learning on or off, lookback and retention. It is served as props on the existing admin route, so it adds no route. |

## D5 — Analytics: more detail, built on the reports that already exist

**What exists, and is reused:**
- The custom report page `Risk\ReportController::custom/generateCustom`. It has a date range plus BU, category and rating filters, a sections list, `ReportDataService::payload`, the `GeneratedReport` library, and PDF/XLSX/CSV output.
- `GridPresenter` + `risk.grids.export`, which give CSV/XLSX for any grid definition.
- `PeriodService`, which holds the tenant's month, quarter and year periods.
- The `WidgetSourceRegistry` dashboards.
- The PRA analytics page and board pack, both fed by `PraAnalyticsService`.

**`PraAnalyticsService` stays the single computation**, and every surface below reads it. No second
metric store and no new report engine are built.

| Owner ask | Surface (existing) | Specification |
|---|---|---|
| Period / quarter filter, with export | PRA analytics page + custom report + grid | `period_id` (a tenant `periods` row, any type) **or** `date_from`/`date_to`, resolved by `PeriodService`. The default is the current quarter. Volume, ratings and trends are counted by `submitted_at` in the period. Turnaround and SLA are counted by the date the SLA clock stopped in the period. Ageing is as at the period end. Export runs through the custom report and the grid. |
| Per-analyst view | PRA analytics page tab + custom report section `pra_analysts` | Grouped by primary analyst (`pra_request_analysts.role = primary`); specialists are listed separately. Columns: assigned, finalised, median hours from assignment to finalisation, SLA met %, AI rating override rate, approval-rejection rate of their finals, open workload. The new permission **`pra.analytics.analyst`** (clause map §8) goes to `risk-manager`, `head-of-erm` and `chief-risk-officer`, and not to `risk-analyst`: no peer surveillance. |
| Reasons captured | stage events | `pra_stage_events.reason_code` (new) on the event that enters the new stage. It is **required** on reject (with the free-text reason), clarification request and withdrawal, from `pra.reason_codes.{return,clarification,withdrawal}`. Reported by count per code per period, and returns by approval level. SLA-breach reasons are not captured this cycle; 13.58 reports the stage the breach clock ran in. |
| Trends by BU, category, rating | PRA analytics page + custom report `pra_trends` | Quarter × (business unit \| category \| final `overall_rating`) counts over the last 4 quarters ending at the selected period |
| SLA performance | page + `pra_sla` | Met % means the request left `PraSlaService::ACTIVE_SLA_STATUSES` with `sla_breached_at` null; plus breaches, mean paused hours, and elapsed time per stage (`pra_stage_events`). Time per approval level comes from the engine's `workflow_tasks`, not a PRA copy. |
| Pipeline ageing | page + `pra_pipeline` | Open requests by days since `submitted_at` and days in the current stage (the open stage event), in buckets `pra.analytics.ageing_buckets_days` = [2, 5, 10, 20] |
| Rejection and return rates | page + `pra_returns` | Rejection rate per level is `reject` ÷ all decisions on `pra_assessment_approval` tasks decided in the period (the engine's records). Return-to-requester rate is the share of requests submitted in the period that entered `pending_requester_input`. Rework cycles are mean rejections per approved request. |
| Register export (13.53/13.54, examiner §8) | **`App\Grids\Definitions\Pra\PraRequestsGrid`** (ADR 0031 promised one per list; none exists) | Filters: period, status, rating, type, BU, category, primary analyst. Columns include approvers and attestation dates. CSV/XLSX through `risk.grids.export`. Scoped per 13.60. |

- The custom report sections `pra_pipeline`, `pra_trends`, `pra_sla`, `pra_returns` and `pra_analysts` are offered only when `features.pra` is on and the user holds `pra.analytics.view` (`pra_analysts`: `pra.analytics.analyst`).
- The form and the validator read one list (`GenerateCustomReportRequest::sectionsFor(User)`, per that class's own 4.6 rule).
- *Deferred:* a `pra_requests` widget source and a seeded dashboard (`business_unit_ref` kind). The registry's scoping kinds carry their own guard tests, and every owner ask above is met without it.

## D6 — Rulings on the remaining gate-1 defects

| # | Ruling |
|---|---|
| 1, 4 | **`App\Services\Pra\PraStateMachine`** owns every `pra_requests.status` write: the intake, review, AI, assessment, approval and analytics services, and `PraRequestBinding::onApproved`/`onRejected`. `transition($request, $to, $actor, $notes, ?$reasonCode)` row-locks the request (`lockForUpdate`), checks the table below, closes the open stage event, writes the new one and writes the audit row. An illegal move raises a `ValidationException`. `returned` leaves the vocabulary: a reject goes straight to `analyst_drafting`. **Publish** requires status `approved`/`approved_with_conditions`, the latest PRA workflow instance completed with outcome `approved`, and an attestation for the locked final at every approval node the instance traversed. |
| 2 | `decide` resolves the task as open, with `instance.entity_type = 'pra_request'`, `entity_id = $praRequest->id`, and `canAct()`. Anything else is a 404. |
| 3 | Every public action in `app/Http/Controllers/Pra` calls `$this->authorize()` against `PraRequestPolicy`, or uses a FormRequest whose `authorize()` does. The new abilities are `review`, `claim`, `generateAi`, `editAssessment`, `finalise`, `submitForApproval`, `viewApproval`, `decideApproval`, `publish`, `manageConditions`, `replyClarification`, `recordPostLaunchReview`, `linkRegister` and `exportAudit`. Every risk-team ability refuses `draft`. The queue query excludes `draft`. Guard test: `every_pra_controller_action_authorizes_against_a_policy` (reflection over the controller methods). |
| 5 | Report download (pdf/docx): the requester gets it from `published` onward. Risk team and approvers get it from `approved` onward. Otherwise 404. |
| 6 | `replyClarification` means `user_id === requester_id` and status `pending_requester_input`. |
| 7 | `finalise` refuses a null `overall_rating` with a `ValidationException`. An AI draft with no findings must be rated by the analyst. Nothing defaults to Medium (D1.7). |
| 8 | Register link: refused unless `overall_rating ∈ {High, Critical}` and status ≥ `approved`. Idempotent: it looks up an existing link from the PRA graph node (19) under `lockForUpdate`, and a second call returns the first risk. Still no `residual_*` write (ADR 0031 §3h). |
| 9–14 | See D3. 9 and 13 apply; 10, 12 and 14 are withdrawn; 11 is partly withdrawn (G4 applies). |
| 15–17 | See D4 (E5, E1, E3). |
| 18 | `GeneratePraDraftJob::failed()` reverts the request, through the state machine, to the status it left. That status is recorded on the `ai_drafting` stage event's `notes` as `from:<status>`. The job also writes a `failed` `pra_ai_runs` row if none was written. A synchronous failure inside `handle()` reverts the same way. |
| 19 | The PRA graph node is keyed on `source_model_type = 'pra_request'` + `source_model_id = $request->id`. `code` mirrors `reference_code` and is updated on submit. A missing `pra_request` ObjectType is provisioned per tenant (`firstOrCreate`), never silently skipped. Edges use the configured relationship code `pra.graph.relationship_code` (default `relates_to`), provisioned if absent. The `?? ObjectRelationshipType::first()` fallback is deleted (**A4**). |
| 20 | Fixture 4: for each `affected_applications` entry, the application's graph node is either the entry's id (`graph_object`) or the node whose `source_model_type = 'bcms_application'`. One hop, both directions, to objects whose type code is in `pra.ai.traversal_types` (`risk`, `control`), up to 10 per application and 25 in total, ordered by id. They are emitted as `LIB:<type>:<id>`. |
| 21 | A template section the model omitted is stored as `null` and listed in `report_sections._missing`. The draft screen shows it as "Not drafted — analyst to write". It is never back-filled. |
| 22, 23 | The audit export reads `changed_at`, `changed_by` (joined to the user's name) and `change_reason`, and includes the attestation rows. Every transition writes an audit row through D6.1, and each attestation writes `pra_signed`. |
| 24 | `routes/console.php`: `pra:sweep-slas` hourly and `pra:prune-ai-responses` daily. Both are no-ops while `features.pra` is off. |
| 25 | See D5. |
| 26 | `PATCH pra/approval/{praRequest}/conditions/{praCondition}` (scoped binding, `pra.condition.manage`, ability `manageConditions`) sets `status` to `satisfied` or `waived`, plus `closure_note` (required), `closed_by` and `closed_at`. `recordPostLaunchReview` is refused while any condition is `open`. |
| 27, 28 | `NavigationPermissionGateTest`: **26 sections** (`pra` inserted in `SECTIONS` at `NavPresenter`'s position) and **148 routes**, with the comment extended by "+ the eight PRA entries (ADR 0031/0032)". This cycle adds **no** nav entry. |
| 29 | See D2.4. |
| 30, 31 | `pint --test` clean. phpstan on the PRA paths reaches 0 errors with **no new baseline entries**. |
| 32 | `bcms_applications` has no criticality column. The dead read is removed, and the snapshot stores no criticality. 13.04's "where available" is answered as *not available from the register*. |

**`PraStateMachine::TRANSITIONS`** (from → allowed to). Anything not listed is refused.

| From | To |
|---|---|
| `draft` | `submitted` |
| `submitted` | `in_review`, `withdrawn` (withdrawal window only) |
| `in_review` | `pending_requester_input`, `ai_drafting`, `analyst_drafting` |
| `pending_requester_input` | `in_review` (requester reply only) |
| `ai_drafting` | `analyst_drafting`; on failure, back to the recorded `from:` status |
| `analyst_drafting` | `ai_drafting`, `pending_requester_input`, `finalised` |
| `finalised` | `pending_approval` |
| `pending_approval` | `approved`, `approved_with_conditions`, `analyst_drafting` (reject) |
| `approved`, `approved_with_conditions` | `published` |
| `published` | `post_launch_review` |
| `post_launch_review` | `closed` (no open conditions) |

`recordPostLaunchReview` passes from `published` through `post_launch_review` to `closed` in one
call, so it writes both stage events.

## Schema: the amended freeze (still 15 tables)

| Table | Change | Needed by |
|---|---|---|
| `pra_signatures` | − `auth_method`, − `pdf_sha256`, − `updated_at`; + `assessment_version_number`, + `workflow_task_id` (unique), + `approval_level`, + `approval_level_name`, + `decision`, + `statement`; `signer_role_snapshot` becomes NOT NULL | D3 |
| `pra_ai_runs` | + `context_manifest` json | D4 (E3, A3, learning traceability) |
| `pra_stage_events` | + `reason_code` (indexed) | D5 reasons |
| `pra_conditions` | `satisfied_at` → `closed_at`; + `closed_by`, + `closure_note` | defect 26 (`waived` is not `satisfied`) |

`tests/Feature/Pra/PraSchemaFreezeTest.php` moves in the same change. It also asserts the unique
index on `pra_signatures.workflow_task_id`.

## What this ADR deliberately does not do

- It adds no DB trigger, hash chain, timestamp authority, stored PDF or verification report.
- It does not change `llm.context.num_ctx`, does not fine-tune, and adds no embeddings or vector store.
- It adds no Word output to board packs, TPRM registers, BCMS or RCSA.
- It does not change `WorkflowDefinitionValidator` for the shipped processes.
- It adds no PRA widget source and no new nav entries.
- It does not extract a module-blind signature table. That happens with the second consumer, by ADR.

## Consequences

- `tests/Feature/Workflow/ApprovalMigrationTest.php:59` changes from 10 to 11 shipped processes.
- Any test that enumerates catalogue roles gains `head-of-erm`.
- Until `backend-engineer` lands the fix cycle, the working tree's PRA sign-off path is red against the amended schema. That is expected; it is not a regression.
- ADR 0031 §3e (re-auth, SHA-256 of the PDF), the "Word serves RCSA" line in §3f, and E2's "never read into a prompt" stance are superseded.
