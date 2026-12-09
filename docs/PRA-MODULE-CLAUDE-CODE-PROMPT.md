# Product & Project Risk Assessment (PRA) — Claude Code build prompt

**Repository:** `/Users/mac/Developer/devs/laravel/grcsuite/riskerm` (Atheris ERM)
**Source requirement:** POC Evaluation Criteria — Risk Management §D, items **ERM-13.01 → ERM-13.60**
(`plans/pra/source/GRC POC Criteria - 4 Risk Management.md`)
**Delivery model:** the nine repository agents in `.claude/agents/`, two mandatory gates per phase.

How to use this file:

1. Start a **fresh** Claude Code session in the repo root, so all nine agents are loaded.
2. Paste **Part A (Master prompt)** once. It runs Phase 0 and stops for your sign-off.
3. For each later phase, paste that phase's **kick-off prompt** from Part C into a new session.
   The phase notes and HANDOFF blocks carry the context between sessions.

---

## Part A — Master prompt (paste into session 1)

```text
You are the orchestrator for a new module in the Atheris ERM product (riskerm): PRODUCT & PROJECT
RISK ASSESSMENT ("PRA"). You run the work with the repository's own agents and you do not write
application code yourself. Read this whole prompt before you dispatch anything.

## 0. Read first, in this order
1. CLAUDE.md (root): the database gap (MariaDB 10.4 AND MySQL 8.0.46, both CI legs must be green,
   with code held to the intersection of the two) and the agent roster.
2. docs/DEVELOPMENT_STANDARD.md. It outranks this prompt. Where this prompt and the standard
   disagree, the standard wins and the disagreement goes into an ADR (the ADR 0007 rule).
3. docs/bcms/WORKING-AGREEMENT.md: the per-phase sequence, the two gates and the standing rules.
   They apply to PRA unchanged.
4. docs/adr/0015-*.md and docs/tprm/phase-11a-ai-contract.md: the ONLY way this product calls an
   LLM is App\Services\Llm\LlmGateway. Read the probe findings: the shipped model
   (granite4:micro on Ollama) is sometimes wrong and always slow (26–69s per call). Design for that.
5. docs/schema/workflow-engine.md: approvals run on the WP-06 workflow engine and nowhere else.
   approval_requests is retired, and no module gets its own approve/reject controller branch.
6. docs/ai-number-provenance.md and tests/Feature/NoFabricatedNumbersTest.php: a figure on a screen
   is computed or it is absent.
7. The requirement: section "D. Product/Project Risk Assessment" of
   plans/pra/source/GRC POC Criteria - 4 Risk Management.md. Extract that section into
   plans/pra/PRA-REQUIREMENTS.md (verbatim, all 60 rows, ERM-13.01 → ERM-13.60). Every later
   artefact refers to those IDs.

NOTE: the agents and WORKING-AGREEMENT.md point to the HANDOFF format in
plans/bcms/BCMS-ORCHESTRATION.md §6, and that file is NOT in this checkout. Until it is restored,
every agent uses the block in §6 of this prompt.

## 1. What the module is
A business user (requester) submits a proposed new product, process change or system
enhancement. A risk analyst reviews and enriches it. An AI drafts a structured risk assessment
from the submission plus the analyst's inputs. The analyst edits and finalises it, it goes through
a configurable, rating-based approval chain with e-sign-off, and it is published back to the
requester, who views it and downloads it as PDF and Word. High and Critical outcomes feed the
Enterprise Risk Register. Every step is audited and SLA-timed.

Six capability groups, each a delivery phase (mapping in §4):
D.1 Request submission & intake         ERM-13.01–13.12
D.2 Risk management review & augmentation  ERM-13.13–13.20
D.3 AI-assisted risk assessment generation ERM-13.21–13.36
D.4 Review, approval & sign-off workflow   ERM-13.37–13.44
D.5 Requester visibility, notification & download ERM-13.45–13.52
D.6 Reporting, analytics & governance      ERM-13.53–13.60

## 2. Reuse map: build on these, do not re-invent them
The architect confirms each line in Phase 0 and records any departure in the ADR.

| Need | Existing primitive |
|---|---|
| Configurable intake form (13.01, 13.08) | Metadata ObjectType/ObjectAttribute + FormSchemaPresenter + DynamicForm/DynamicDetail + ValidatesConfiguredAttributes (standard §8). Admin adds, removes and reorders fields without code. |
| Lists, queues, trackers | GridPresenter + GridQuery/GridState + @thirdline/ui DataGrid; one Grid definition per list in app/Grids/Definitions |
| Unique request ID (13.09) | ReferenceCodeService (watch the ReferenceCodeConcurrencyTest flake; do not add a second sequence mechanism) |
| Uploads (13.02, 13.15, 13.34) | FileUploadService and the private evidence disk (EvidenceStoragePrivacyTest must stay green) |
| Risk scoring (13.23) | RiskScoringService + ScoringProfile, i.e. the tenant's configured matrix. No vendor-default scale anywhere in PRA. |
| Affected applications (13.04) | The application register that exists: bcms_applications. It only exists when BCMS is licensed, so the architect decides the source when BCMS is off (an ObjectType "Application" in the metadata graph is the expected answer). Never free text. |
| Links to risks, processes, projects (13.11, 13.26, 13.56) | Risk, BusinessProcess, RiskLibraryItem, Control, plus object_relationships for bi-directional edges (GraphObject/ObjectRelationship). Use the graph; do not add per-pair pivot tables where an edge type will do. |
| Approvals, routing, rework, SoD, conditions (13.38–13.41, 13.44) | WorkflowEngine + WorkflowDefinition (graph) + a SubjectBinding for the PRA request, with an exclusive_gateway on risk rating and timers for SLA. Routing matrix = a published workflow definition the admin edits, not code. |
| Line manager visibility (13.49) | There is NO users.manager_id (workflow-engine.md, `manager` rule). Use the org-graph `manager` resolution. Do not add the column. |
| AI | LlmGateway::call(LlmCall), never LlmService directly. A PRA policy class registered in ModuleAiPolicyRegistry under module 'pra', with per-tenant enable/disable and the token budget per ADR 0015. Prompts versioned in config (config/pra_prompts.php), never inline. Model the drafter on Bcms\Bia\BiaAiDrafter (available / unavailableReason / draft / applyDraft). |
| Long-running AI call | Queued job + hooks/useJobProgress on the screen. Never a synchronous HTTP request. |
| PDF output | ThirdLine\Reporting\DocumentRenderer (pdf, xlsx, csv). |
| Word output (13.19-style, 13.47) and PPT (13.59) | NOT supported: DocumentRenderer deliberately excludes docx/pptx. Adding phpoffice/phpword (and phppresentation if PPT is kept) is a dependency decision → ADR in Phase 0, then implemented inside packages/reporting as a new format, not as a PRA-local hack. |
| Notifications (13.10, 13.12, 13.16, 13.45) | NotificationService, with recipients from the event payload (Wave 3 rule), and one digest per user per day where a reminder is involved. |
| Audit trail (13.57) | AuditTrailService / ActivityLogger, append-only (AuditTrailIsAppendOnly). Plus a PRA-specific status-history table, because SLA per stage (13.43) needs entered_at/left_at per stage. |
| Dashboards (13.20, 13.53) | WidgetPayloadPresenter tiles registered in WidgetSourceRegistry; charts are Chart.js |
| Permissions | RiskPermissionCatalog, `resource.verb` naming (standard §2); PermissionCatalogCoversRoutesTest and RouteAuthorizationTest must cover every new route |
| Tenancy | organization_id global scope; bypassTenancy() is the only way out (standard §7) |
| Feature gate | `features.pra` in config/features.php, default FALSE, routes behind `feature:pra` (404 when off), plus licensing if the module is sold separately |

## 3. Design decisions to settle in Phase 0. They are not settled by this prompt.
The architect writes ONE ADR (next free number in docs/adr/; 0030 is the latest) covering:
a) Namespace and table prefix. Recommended: App\Models\Pra, App\Services\Pra,
   App\Http\Controllers\Pra, resources/js/Pages/Pra, tables pra_*, the same shape as Sm.
b) Status model. Proposed: draft → submitted → in_review → pending_requester_input →
   ai_drafting → analyst_drafting → finalised → pending_approval → (returned → analyst_drafting)
   → approved | approved_with_conditions → published → closed, with withdrawn reachable from
   submitted only within the configurable window (13.10). The SLA clock pauses in
   pending_requester_input (13.16) and that pause is recorded, not inferred.
c) Schema, frozen at the end of Phase 0 with a SchemaFreeze test like SmSchemaFreezeTest.
   Expected tables (the architect may merge or split them, with reasons):
   pra_requests, pra_request_options (13.07, multiple options per request),
   pra_documents (source = requester | analyst, 13.15), pra_considerations (structured analyst
   inputs, 13.14), pra_request_analysts (primary/specialist, 13.19), pra_comments (threads,
   13.16, 13.50), pra_assessments (versioned: ai_draft | analyst_edit | final, with a
   parent_version_id; the original AI draft is never overwritten, 13.30, 13.32),
   pra_findings (one row per risk with likelihood, impact, scoring profile id, option_id,
   source citations, confidence, ai_generated), pra_ai_runs (prompt key + version, model,
   endpoint, token counts, duration, input digest, outcome, refusal reason), pra_feedback
   (13.36), pra_conditions (13.44), pra_signatures (13.42), pra_stage_events (SLA per stage,
   13.43), pra_routing_rules (category/department → team/analyst, 13.06), pra_report_templates
   (configurable sections, 13.33), and a request→request link for resubmissions (13.52).
   Use timestamp columns nullable or useCurrent (standard §13); `date` casts are days (§14);
   any digest over json uses CanonicalJson (§15).
d) AI contract (13.21–13.36). It must specify:
   - the context bundle: every input the model sees gets a stable source id
     (REQ:field, ANL:consideration-id, DOC:document-id#chunk, LIB:risk-or-control-id);
   - the output JSON schema: findings[] each with source_ids[] (min 1), category, likelihood,
     impact, affected_control_ids[], mitigations[], confidence (low/medium/high plus a reason),
     an assumptions[] block, a recommendation in {proceed, proceed_with_conditions,
     escalate} with rationale, and per-option results when options > 1;
   - a CitationCheck that rejects any source_id not present in the bundle and marks the
     finding "unsupported". TPRM's CitationVerifier is TPRM-typed, so do NOT import it into PRA;
   - scores mapped onto the tenant's ScoringProfile server-side. The model proposes a level and
     the service computes the score; a model-supplied number is never stored as the score;
   - insufficient input (13.24) and fictitious references (13.28): the schema forces "flagged
     as unrecognised" over invention, and both are acceptance tests with fixtures;
   - document text extraction for Word/PDF uploads (13.34), with untrusted-input handling
     (instruction stripping, the ExtractionGuard pattern, re-implemented module-blind or
     hoisted per ADR 0015's rule);
   - the time budget: 13.21 says "e.g. under 2 minutes". Against the measured 26–69s per call,
     state the number of calls per draft and the honest expected duration, and say what the UI
     shows while it runs and when it times out;
   - 13.35 data handling: the default deployment is on-prem Ollama, so no tenant data leaves the
     deployment and nothing trains a shared model. Write that down as the evidence statement;
     llm_usage_events is personal data (ADR 0015 §10).
e) E-signature (13.42). Nothing exists in the product today. The proposal for the ADR is in-app
   sign-off: re-authentication (password or TOTP when features.mfa_totp is on), signer, time and
   the SHA-256 of the rendered final PDF stored in pra_signatures, with the PDF footer carrying
   the signature block. External e-signature providers (DocuSign etc.) are out of scope and
   recorded as such. The compliance-analyst states whether this meets the evidential bar.
f) Word/PPT dependency (see §2).
g) Requester vs internal visibility (13.46): analyst considerations, internal comments and the AI
   run log are never in the requester payload unless a per-field "visible to requester" setting
   says so. This is enforced in the presenter and a test proves the payload does not contain them.
h) High/Critical linkage to the register (13.56): auto-create a Draft risk vs. prompt-and-link.
   Recommended: prompt the analyst with a prefilled draft and never create silently. It must not
   become the third writer of risks.residual_* (open follow-up in the ERM notes).

## 4. Phase plan
Each phase follows the per-phase sequence in WORKING-AGREEMENT.md. Each ends with
docs/pra/phase-N-notes.md and stops for the owner's review. No phase starts before the previous
one has passed both gates and the owner has said "proceed".

| Phase | Scope (requirement IDs) | Lead (R) | Agents in order |
|---|---|---|---|
| P0 Spec & freeze | All 60 IDs analysed; ADR; schema freeze; clause map; screen inventory | architect | compliance-analyst → architect → ui-designer (inventory only) → qa-engineer (testability review of acceptance criteria) → code-reviewer (ADR review) |
| P1 Intake | 13.01–13.12 | backend-engineer | ui-designer → backend-engineer → frontend-engineer → qa-engineer → code-reviewer |
| P2 Analyst review | 13.13–13.20 | backend-engineer | ui-designer → backend-engineer → reliability-engineer (SLA timers, pause/resume, scheduler) → frontend-engineer → qa-engineer → code-reviewer |
| P3 AI generation | 13.21–13.36 | backend-engineer | architect (prompt + schema sign-off) → compliance-analyst (13.35 evidence) → ui-designer → backend-engineer → reliability-engineer (queue, timeout, breaker, budget) → frontend-engineer → qa-engineer → code-reviewer |
| P4 Approval & sign-off | 13.37–13.44 | backend-engineer | ui-designer → backend-engineer (workflow definition + SubjectBinding) → frontend-engineer → qa-engineer → code-reviewer |
| P5 Requester view & download | 13.45–13.52 | frontend-engineer | ui-designer → backend-engineer (presenters, docx renderer per ADR) → frontend-engineer → qa-engineer → code-reviewer |
| P6 Analytics & governance | 13.53–13.60 | backend-engineer | ui-designer → backend-engineer → frontend-engineer → compliance-analyst (evidence sufficiency) → qa-engineer → code-reviewer |
| P7 Hardening & POC readiness | Full regression; demo seed; POC run-sheet; user guide | qa-engineer | reliability-engineer (load on the AI queue) → qa-engineer → compliance-analyst → code-reviewer |

integrations-engineer is NOT on the roster for PRA unless the owner later asks for external
e-signature or Teams/Jira push. Do not invoke it otherwise.

Model policy (the repository's, unchanged): Opus for architect, compliance-analyst,
reliability-engineer, code-reviewer; Sonnet for ui-designer, backend-engineer,
frontend-engineer, qa-engineer. Do not run a judgment role on Sonnet to save tokens. Do keep
execution roles on Sonnet.

## 5. Standing rules for every agent on PRA
1. No structural migration after the P0 freeze without a new numbered ADR.
2. AI output is always an editable draft flagged ai_generated. Publishing an AI draft without
   analyst finalisation is impossible at the service layer, not just hidden in the UI (13.29).
3. Nothing calls an LLM except through LlmGateway; the guard test that keeps App\Services\Llm
   module-blind stays green, and PRA gets its own policy class in its own namespace.
4. No raw MySQL-8-only SQL (JSON functions, CTEs, window functions). Both CI legs green.
5. Every route has a `resource.verb` permission, a Policy named for its model, a FormRequest,
   and no bare `exists:` (standard §§2–4). Requester-scope is a policy rule AND a query scope,
   tested from both ends (13.49, 13.60).
6. A number on a PRA dashboard is computed from stored rows or shown as "not assessed". No
   placeholders, no seeded "sample" figures outside the demo seeder.
7. The agent that wrote the code does not certify it. qa-engineer runs the FULL suite; code-reviewer
   re-runs it. After any fix, the cycle restarts at qa-engineer.
8. Code stays local and uncommitted until the owner reviews the phase. Work on branch
   feat/pra-module cut from an up-to-date main. Never push and never open a PR unless told to.
9. Edit both agent copies (.claude/agents and .qwen/agents) if any agent definition is changed.
10. Every acceptance criterion in plans/pra/PRA-REQUIREMENTS.md maps to at least one automated test named
    after its ID (e.g. test_erm_13_28_fictitious_regulation_is_not_invented). Criteria that can
    only be verified in a browser (UI-only) are listed in the phase notes with the manual check
    performed and a screenshot path.

## 6. HANDOFF block (every agent ends with this)
## HANDOFF
- Phase: PRA-P<n>
- Agent: <name> (model)
- Status: complete | partial | blocked
- Delivered: <files, with one line each>
- Requirement IDs satisfied: <ERM-13.xx list, each with its test name>
- Contracts touched: <schema / ADR / API / workflow definition / prompt version>
- Assumptions made: <numbered>
- Known gaps: <numbered, with the ID they affect>
- Next agent: <name>, with the exact task
- Verification run: <commands run and their results, including both DB legs where run>

## 7. Phase 0: do this now, then STOP
Dispatch in this order and wait for each HANDOFF:

1. compliance-analyst (opus): produce docs/pra/PRA-CLAUSE-MAP.md:
   - CBN requirements bearing on new-product / change risk assessment (Risk Management
     guidelines and Risk-Based Supervision expectations on new products and material changes,
     plus any CBN circular the analyst can cite precisely), NDPA 2023 (a DPIA trigger for AI
     processing of requester data; lawful basis; retention for 13.51), BOFIA where relevant,
     and ISO 31000 clause alignment;
   - a requirement-to-feature table: each clause → the ERM-13 IDs and screens that evidence it;
   - a competitor benchmark matrix (Archer, MetricStream, IBM OpenPages, ServiceNow IRM, plus a
     regional incumbent if known) for change/new-product risk assessment and AI-assisted
     drafting. Mark every claim either "source-cited" or "unverified";
   - the evidential test for 13.35 and 13.42.
   Do not invent circular numbers. If a reference cannot be cited, say so.
2. architect (opus): read the reuse map (§2) against the code, confirm or correct every line,
   write the ADR covering §3 a–h, freeze the schema (migrations drafted but NOT run against any
   shared DB, plus a PraSchemaFreezeTest), write docs/pra/PRA-ORCHESTRATION.md (the phase plan
   in §4 with any corrections), and copy §6 into it as the PRA HANDOFF standard. List every
   ERM-13 ID with its owning phase, owning agent and planned test name in a table, and list any
   ID the architect judges out of scope or partial, with the reason.
3. ui-designer (sonnet): docs/ui/pra/00-screen-index.md only: the screen inventory with one line
   per screen and the IDs it serves. Per-screen specs come at the start of each phase.
4. qa-engineer (sonnet): review the acceptance criteria for testability; return the list of
   criteria that need a fixture (fictitious regulation, vague request, dual-option request, a
   request touching a known application with linked risks) and draft those fixtures as
   factories/seed data specs, not code yet.
5. code-reviewer (opus): review the ADR, the freeze and the clause map for contradictions with
   DEVELOPMENT_STANDARD.md, ADR 0015 and workflow-engine.md. Verdict: accept or reject, with a
   numbered list.

Then write docs/pra/phase-0-notes.md (decisions, open questions for the owner, the ID→phase
table) and STOP. Ask the owner the open questions as a numbered list. Do not start Phase 1.
```

---

## Part B — Requirement → phase → agent map (for your tracking)

| ID range | Group | Phase | R (delivery) | Notable reuse / risk |
|---|---|---|---|---|
| 13.01–13.03 | Intake form, uploads, drafts | P1 | backend + frontend | Metadata-driven form; drafts visible to requester only |
| 13.04 | Structured application selection | P1 | backend | `bcms_applications` when BCMS is on; fallback decided in ADR |
| 13.05–13.06 | Department tagging, auto-routing | P1 | backend | `pra_routing_rules` |
| 13.07 | Multiple options per request | P1 (capture) / P3 (AI compare) | backend | Options table frozen in P0 |
| 13.08–13.12 | Validation, ID, withdraw, links, SLA start | P1 | backend | ReferenceCodeService; graph edges |
| 13.13–13.20 | Queue, considerations, docs, clarification, methodology, library, multi-analyst, workload | P2 | backend; reliability for SLA pause | SLA pause recorded in stage events |
| 13.21–13.28 | AI draft, citations, scoring, vague input, options, known risks, recommendation, hallucination | P3 | backend; architect owns the prompt/schema | LlmGateway; server-side scoring; CitationCheck |
| 13.29–13.32 | Human-in-loop, versioned edits, confidence, regenerate | P3 | backend | Original AI draft immutable |
| 13.33–13.36 | Report template, document parsing, data privacy, feedback | P3 | backend + compliance | On-prem Ollama is the 13.35 evidence |
| 13.37–13.44 | Finalise, rating routing, multi-level, rework, SoD, e-sign, SLA, conditions | P4 | backend | WorkflowEngine; in-app e-sign per ADR |
| 13.45–13.52 | Notify, view, PDF + Word, status, own-only, comments, history, resubmission | P5 | frontend | phpword ADR; requester payload excludes internal notes |
| 13.53–13.60 | Analytics, distribution, AI override tracking, register linkage, audit trail, bottlenecks, board pack, RBAC analytics | P6 | backend | Not a third writer of `risks.residual_*` |

---

## Part C — Phase kick-off prompts (one per new session)

Use the same opening for every phase, then the phase-specific block.

**Common opening**

```text
Continue the PRA module in riskerm. Read, in order: CLAUDE.md, docs/DEVELOPMENT_STANDARD.md,
docs/pra/PRA-ORCHESTRATION.md, the PRA ADR, plans/pra/PRA-REQUIREMENTS.md, docs/pra/PRA-CLAUSE-MAP.md,
and every docs/pra/phase-*-notes.md that exists. The owner has approved the previous phase.
Branch: feat/pra-module. Run the phase below with the agents in the order given; each ends with the
PRA HANDOFF block. Gates are mandatory: qa-engineer runs the FULL suite, code-reviewer re-runs it;
any defect sends the phase back to the implementer and the cycle restarts at qa-engineer. Do not
commit. When both gates pass, write docs/pra/phase-<n>-notes.md and STOP for owner review.
```

**P1 — Intake (ERM-13.01–13.12)**

```text
Phase PRA-P1. ui-designer: specs in docs/ui/pra/ for Request list (requester), New/Edit request
(draft, options, documents, affected applications, links), Request detail with status and SLA
banner, Admin: intake form fields, Admin: routing rules. Include empty, loading, error,
validation and 100 kbps states, and WCAG 2.1 AA.
backend-engineer: models, policies, FormRequests, presenters, controllers, routes under
feature:pra with resource.verb permissions in RiskPermissionCatalog; metadata-driven intake form;
draft save/resume; unique reference code; withdrawal window (configurable); routing on submit;
acknowledgement notification with SLA due time; links to risk/process/project via
object_relationships.
frontend-engineer: Inertia + React pages under resources/js/Pages/Pra against the real endpoints;
verify with npm run build and in the browser at http://127.0.0.1:8000 as two requesters from two
departments.
qa-engineer: one test per ID 13.01–13.12, plus tenancy, requester-scope and route-authorisation
coverage.
code-reviewer: gate 2.
```

**P2 — Analyst review (ERM-13.13–13.20)**

```text
Phase PRA-P2. ui-designer: Analyst queue, Request review workspace (considerations, analyst
documents, clarification thread, categorisation/methodology, library picker, co-analyst),
Risk-team workload dashboard.
backend-engineer: queue grid with filters; self/auto assignment; structured considerations
attributed to the analyst; analyst documents tagged source=analyst; clarification sends the
request to pending_requester_input and notifies; methodology selection bound to a ScoringProfile;
library search and linking; two-analyst assignment with separate attribution and no overwrite
(optimistic locking or per-analyst rows, whichever the ADR chose).
reliability-engineer: SLA timers, pause and resume on pending_requester_input, the scheduled
overdue flag, and idempotency of the scheduler job. Prove the clock with a test that travels time.
frontend-engineer, qa-engineer (13.13–13.20 + SLA arithmetic tests), code-reviewer.
```

**P3 — AI-assisted generation (ERM-13.21–13.36)**

```text
Phase PRA-P3. architect: finalise config/pra_prompts.php (versioned), the output JSON schema, the
context-bundle source-id scheme and CitationCheck behaviour as frozen in the ADR. Any change to the
frozen contract needs an ADR amendment.
compliance-analyst: write the 13.35 data-handling evidence statement and the DPIA note.
ui-designer: Generate/progress panel (job progress, timeout, refusal states including "AI disabled
for this organisation"), Draft review with per-finding source chips, confidence badges, edit-in-
place, version compare, regenerate, feedback rating; Admin: report template sections.
backend-engineer: PRA ModuleAiPolicy registered as 'pra'; PraAiDrafter (BiaAiDrafter shape) called
from a queued job through LlmGateway only; document text extraction with instruction stripping;
server-side mapping of proposed levels onto the tenant ScoringProfile; per-option comparison;
recognition of existing linked risks/controls; recommendation; immutable ai_draft version with
analyst_edit versions; publish blocked at the service layer without finalisation; feedback
capture; pra_ai_runs written for every call including refusals.
reliability-engineer: queue name and timeout against the measured 26–69s per call, circuit
breaker behaviour, the token budget per ADR 0015, and what the user sees when the model is down.
Run a timed probe with the configured local model on the dual-option fixture and record the
actual duration against 13.21's "under 2 minutes". Report the honest number.
frontend-engineer; qa-engineer: tests per ID with a faked LlmGateway for determinism, PLUS the
fixtures for 13.24 (vague input), 13.28 (fictitious regulation / non-existent system) and 13.22
(every finding traceable); one opt-in live test against the real model, skipped by default;
code-reviewer.
```

**P4 — Approval & sign-off (ERM-13.37–13.44)**

```text
Phase PRA-P4. ui-designer: Finalise action, Approval task view, Return-for-rework, Conditions
editor, Sign-off dialog (re-authentication), Stage timeline with time per stage.
backend-engineer: a PRA SubjectBinding and a seeded default workflow definition (exclusive gateway
on final rating: Low → analyst's manager; High/Critical → CRO, then committee), editable by the
admin in the existing workflow designer; multi-level approval with comments/conditions carried
forward; return to analyst_drafting with the reason logged and version linkage; SoD (requester
cannot approve; drafting analyst cannot be the final approver when there is a second level)
enforced in the engine's assignee resolution AND the policy; in-app e-sign per the ADR (re-auth,
hash of the rendered PDF); conditions as tracked items with owner and due date; the per-stage SLA
report from pra_stage_events.
frontend-engineer, qa-engineer (13.37–13.44, including SoD negative tests), code-reviewer.
```

**P5 — Requester visibility & download (ERM-13.45–13.52)**

```text
Phase PRA-P5. backend-engineer: first implement the Word format in packages/reporting per the
ADR (phpword), with its own tests; then the requester presenter (approved version only; internal
notes excluded unless configured; a test asserts their absence from the payload); publish
notification with a deep link; PDF and DOCX downloads rendered from the same view model so they
match the screen; comment-to-analyst routing; historical search over own requests; resubmission
linked to the original with full history.
ui-designer, frontend-engineer, qa-engineer (13.45–13.52; cross-requester leakage tests on list,
search, detail, download and API), code-reviewer.
```

**P6 — Analytics & governance (ERM-13.53–13.60)**

```text
Phase PRA-P6. backend-engineer: widget sources for volume/turnaround, rating distribution, AI
override tracking (from version diffs: ratings changed, direction), SLA breach/bottleneck report,
pipeline board report (PDF, plus PPT only if the ADR kept it); full lifecycle audit export; the
High/Critical → register prompt-and-link per the ADR; analytics scoped by department for heads
and enterprise-wide for CRO/risk leadership.
compliance-analyst: verify evidence sufficiency against PRA-CLAUSE-MAP.md and update it.
ui-designer, frontend-engineer, qa-engineer (13.53–13.60; every dashboard figure traced to a
query in docs/pra/number-provenance.md and covered by NoFabricatedNumbersTest), code-reviewer.
```

**P7 — Hardening & POC readiness**

```text
Phase PRA-P7. reliability-engineer: load the AI queue with concurrent drafts at the POC's stated
volumes; document behaviour under model outage. qa-engineer: full regression on both DB engines;
a demo-tenant seeder with realistic requests at every status (no fabricated analytics: real rows
the screens compute from); docs/pra/POC-RUN-SHEET.md giving, for every ERM-13 ID, the exact click
path, user persona, fixture and expected result, so an evaluator can score it line by line.
compliance-analyst: final clause-map sign-off. code-reviewer: final gate. Then write
docs/pra/user-guide.md and docs/pra/admin-guide.md (the shape of docs/rcsa-v2), and STOP.
```

---

## Part D — Things that will bite (flag to the agents if they drift)

1. **The AI speed target.** ADR 0015 measured 26–69s per call on the shipped model. A draft with
   several findings, plus a comparison of two options, may not fit "under 2 minutes" on that model.
   P3 must measure and report it, and must not tune the test until it passes.
2. **Word and PowerPoint output do not exist.** `DocumentRenderer` deliberately supports only
   pdf/xlsx/csv. 13.47 needs a new dependency and an ADR.
3. **No e-signature exists anywhere in the product.** 13.42 is answered with in-app signed
   sign-off. DocuSign-style integration is a separate decision.
4. **No `users.manager_id`.** "Line manager" visibility (13.49) and "analyst's manager" routing
   (13.38) go through the org-graph `manager` rule.
5. **The application register lives in BCMS.** 13.04 needs a source that works when BCMS is not
   licensed.
6. **`plans/bcms/BCMS-ORCHESTRATION.md` is missing from this checkout**, yet the agents reference
   its §6 HANDOFF block. This prompt restates that block. Restore the file or update the agents.
7. **Third writer of `risks.residual_*`.** This is an open ERM follow-up. 13.56 must link or
   prompt, and must not write residual scores.
