# ADR 0031 — Product & Project Risk Assessment (PRA) Architecture & Schema Freeze

**Status:** Accepted (Phase 0 Freeze), **amended by ADR 0032** (§3c freeze, §3d E2/E3, §3e sign-off, §3f Word) · **Date:** 2026-12-09 · **Phase:** PRA-P0
**Author:** `architect` · **Consumers:** `ui-designer`, `backend-engineer`, `frontend-engineer`, `reliability-engineer`, `qa-engineer`, `code-reviewer`
**Requirements:** `docs/pra/PRA-REQUIREMENTS.md` (moved from `plans/pra/` so git tracks it; ERM-13.01 → ERM-13.60)
**Standards:** `docs/DEVELOPMENT_STANDARD.md`, `docs/adr/0015-*.md`, `docs/schema/workflow-engine.md`, `docs/ai-number-provenance.md`

---

## 1. Context

Atheris ERM needs a **Product & Project Risk Assessment (PRA)** module covering 60 POC requirements (`ERM-13.01` → `ERM-13.60`): configurable intake, analyst review & augmentation, AI-assisted risk assessment drafting, rating-based approval & e-sign-off, requester portal & PDF/Word downloads, and governance analytics.

Per `CLAUDE.md`, `DEVELOPMENT_STANDARD.md`, and `PRA-MODULE-CLAUDE-CODE-PROMPT.md`, PRA must reuse existing platform primitives, run on both **MariaDB 10.4** and **MySQL 8.0.46**, and freeze its schema in Phase 0.

---

## 2. Reuse Map Verification (Codebase Checked 2026-12-09)

Every primitive in §2 of the build prompt was verified against the live codebase:

| Need | Verified Existing Primitive | PRA Architecture Decision |
|---|---|---|
| Configurable intake form (13.01, 13.08) | `ObjectType` / `ObjectAttribute` + `FormSchemaPresenter` + `DynamicForm` / `DynamicDetail` + `ValidatesConfiguredAttributes` | **Confirmed.** PRA registers an `ObjectType` for intake custom attributes stored in `pra_requests.custom_attributes`. Core structural columns stay first-class on `pra_requests`. |
| Lists, queues, trackers | `GridPresenter` + `GridQuery` / `GridState` + `@thirdline/ui` `DataGrid` | **Confirmed.** One Grid definition per list in `app/Grids/Definitions/Pra/`. |
| Unique request ID (13.09) | `App\Services\ReferenceCodeService` | **Confirmed.** Use `ReferenceCodeService` with prefix `PRA-YYYY-NNNN`; no second sequence generator. |
| File uploads (13.02, 13.15, 13.34) | `App\Services\FileUploadService` + private evidence disk | **Confirmed.** Store files via `FileUploadService` on the private disk (`EvidenceStoragePrivacyTest` remains green). |
| Risk scoring (13.23) | `App\Services\RiskScoringService` + `ScoringProfile` | **Confirmed.** Model proposes likelihood/impact levels; server maps levels onto the tenant's `ScoringProfile`. No vendor-default scale. |
| Affected applications (13.04) | `App\Models\Bcms\Application` (`bcms_applications`) | **Confirmed with fallback.** When `features.bcms` is enabled (or `bcms_applications` has tenant rows), populate from `bcms_applications`; otherwise populate from an `ObjectType` `"Application"` in the metadata graph (`object_relationships`). Never free text. |
| Links to risks, processes, projects (13.11, 13.26, 13.56) | `Risk`, `BusinessProcess`, `RiskLibraryItem`, `Control`, `App\Models\ObjectRelationship` (`object_relationships`) | **Confirmed.** Use `object_relationships` bi-directional graph edges; no per-pair pivot tables. |
| Approvals, routing, rework, SoD, conditions (13.38–13.41, 13.44) | `WorkflowEngine` + `WorkflowDefinition` + `SubjectBinding` (WP-06) | **Confirmed.** Implement `PraRequestSubjectBinding` + seeded default `WorkflowDefinition` (`pra_assessment_approval`) using `exclusive_gateway` on `overall_rating`. No `approval_requests` writes. |
| Line manager visibility (13.49) | Org-graph `manager` rule (`workflow-engine.md`) | **Confirmed.** No `users.manager_id` column. Resolve line manager via org-graph `manager` rule. |
| AI drafting (13.21–13.36) | `App\Services\Llm\LlmGateway::call(LlmCall)` + `ModuleAiPolicyRegistry` + `BiaAiDrafter` shape | **Confirmed.** Register `App\Services\Pra\Ai\PraAiPolicy` under module `'pra'` in `ModuleAiPolicyRegistry`. Model `PraAiDrafter` on `Bcms\Bia\BiaAiDrafter`. Prompts versioned in `config/pra_prompts.php`. |
| Long-running AI job | Queued job + `hooks/useJobProgress` | **Confirmed.** Never synchronous HTTP. |
| PDF output (13.47, 13.59) | `ThirdLine\Reporting\DocumentRenderer` | **Confirmed.** Supports `pdf`, `xlsx`, `csv`. |
| Word output (13.47) & PPT (13.59) | `DocumentRenderer` currently excludes `docx`/`pptx` | **Decision in §3f below:** Add `phpoffice/phpword` inside `packages/reporting` for `docx` (required by 13.47). Defer `pptx` (13.59 is satisfied by presentation-ready PDF board pack; `phppresentation` is not added). |
| Notifications (13.10, 13.12, 13.16, 13.45) | `App\Services\NotificationService` | **Confirmed.** Recipients passed in event payload; reminders use daily digest. |
| Audit trail (13.57) | `App\Services\AuditTrailService` / `ActivityLogger` + `pra_stage_events` | **Confirmed.** Append-only audit trail + `pra_stage_events` for stage SLA timing. |
| Dashboards (13.20, 13.53) | `WidgetPayloadPresenter` + `WidgetSourceRegistry` + Chart.js | **Confirmed.** |
| Permissions & Tenancy & Feature Gate | `RiskPermissionCatalog` (`resource.verb`), `BelongsToOrganization`, `config/features.php` (`features.pra` default `false`, `feature:pra` middleware) | **Confirmed.** |

---

## 3. Core Architecture Decisions (§3 a–h)

### 3a. Namespace & Table Prefix
- **PHP Namespaces:** `App\Models\Pra`, `App\Services\Pra`, `App\Http\Controllers\Pra`, `App\Http\Requests\Pra`, `App\Presenters\Pra`, `App\Policies\PraRequestPolicy` (and related model policies).
- **Frontend:** `resources/js/Pages/Pra/`
- **Database Prefix:** `pra_*` (15 frozen tables).

### 3b. Status Model & SLA Pause
`pra_requests.status` lifecycle:
- `draft` → `submitted` → `in_review` → `pending_requester_input` ↔ `in_review` → `ai_drafting` → `analyst_drafting` → `finalised` → `pending_approval` → (`returned` → `analyst_drafting`) → `approved` | `approved_with_conditions` → `published` → `post_launch_review` → `closed`.
- **Reject Path on Every Approval Step:** Every `approval` node in the WP-06 `WorkflowDefinition` carries an explicit `reject`/`return` edge back to `analyst_drafting` with mandatory reason logging (ERM-13.40).
- **Post-Launch Review Stage:** After `published`, requests enter `post_launch_review` (tracked via `post_launch_review_due_at`, `post_launch_reviewed_at`, `post_launch_review_outcome`, `post_launch_review_notes`) before `closed` to verify pre-go-live conditions and residual risk.
- `withdrawn` is reachable from `submitted` only within the tenant's configurable withdrawal window (ERM-13.10).
- **SLA Clock:** Starts at `submitted_at` (`sla_started_at`). Entering `pending_requester_input` records `sla_paused_at`; leaving it adds elapsed pause seconds to `sla_paused_seconds` and extends `sla_due_at`. Every transition writes a `pra_stage_events` row (`entered_at`, `left_at`, `elapsed_seconds`).

### 3c. Frozen Schema (15 Tables)
Frozen by `2026_12_09_100001_create_pra_tables.php` and enforced by `tests/Feature/Pra/PraSchemaFreezeTest.php`:
1. `pra_requests` — core intake, status, SLA timestamps, `overall_rating`, `recommendation`, `parent_request_id` (resubmission link), `custom_attributes` (JSON), `affected_applications` (JSON).
2. `pra_request_options` — Option A / Option B / etc. per request (ERM-13.07).
3. `pra_documents` — `source` (`requester` | `analyst`), storage metadata, `extracted_text`, `extraction_status`.
4. `pra_considerations` — structured analyst inputs (`consideration_type`, `analyst_id`, `visible_to_requester`).
5. `pra_request_analysts` — multi-analyst assignment (`role`: `primary` | `specialist`, separate attribution).
6. `pra_comments` — `thread_type` (`clarification` | `internal` | `post_publish`), `visible_to_requester`.
7. `pra_assessments` — versioned (`ai_draft` | `analyst_edit` | `final`), `parent_version_id`, `is_locked`. Original `ai_draft` is immutable.
8. `pra_findings` — per-finding risk rows (`proposed_likelihood`, `proposed_impact`, `scoring_profile_id`, `computed_score`, `computed_rating`, `source_ids`, `citation_status`, `ai_generated`, `pra_request_option_id`).
9. `pra_ai_runs` — prompt key/version, model, endpoint, token counts, `duration_ms`, `input_digest` (CanonicalJson SHA-256), `outcome`, `refusal_reason`.
10. `pra_feedback` — analyst rating/thumbs/comment per AI run/assessment (ERM-13.36).
11. `pra_conditions` — tracked approval conditions with `owner_id`, `due_date`, `status` (ERM-13.44).
12. `pra_signatures` — in-app sign-off (`signer_id`, snapshots, `auth_method`, `pdf_sha256`, `signed_at`) (ERM-13.42).
13. `pra_stage_events` — stage-level SLA tracking (`stage`, `entered_at`, `left_at`, `elapsed_seconds`) (ERM-13.43).
14. `pra_routing_rules` — configurable `request_type` / `business_unit_id` → `assignee_user_id` / `assignee_role` (ERM-13.06).
15. `pra_report_templates` — configurable report sections JSON (ERM-13.33).

**Database Portability Rules:** All event timestamps use `dateTime()` (never bare `timestamp()`, per ADR 0022 & §13); `created_at`/`updated_at`/`deleted_at` use `->nullable()`; `date` columns use `DateBounds` (§14); JSON digests use `App\Support\CanonicalJson` (§15); no MySQL-8-only SQL (CTEs, window functions, raw JSON functions).

### 3d. AI Contract (ERM-13.21 → ERM-13.36)
- **Context Bundle Source IDs:** Every input passed to the LLM carries a stable ID: `REQ:<field>`, `OPT:<option_code>`, `ANL:<consideration_id>`, `DOC:<document_id>#<chunk_index>`, `LIB:<type>:<id>`.
- **Output JSON Schema:** `{ findings: [{ title, description, category, proposed_likelihood, proposed_impact, affected_control_ids[], mitigations[], source_ids[] (min 1), confidence_level (low|medium|high), confidence_reason, option_code? }], assumptions[], unrecognised_references[], recommendation (proceed|proceed_with_conditions|escalate), recommendation_rationale, overall_confidence_level, overall_confidence_reason }`.
- **CitationCheck (PRA-native):** `App\Services\Pra\Ai\PraCitationChecker` validates every `source_ids[]` against the bundle's issued IDs. Any finding with a missing or unknown `source_id` is flagged `citation_status = 'unsupported'`. Do **not** import `Tprm\Evidence\CitationVerifier`.
- **Server-Side Scoring:** LLM proposes ordinal `proposed_likelihood` and `proposed_impact`; `RiskScoringService` computes `computed_score` and `computed_rating` using the tenant's `ScoringProfile`. Model-supplied scores are never stored.
- **Insufficient Input (13.24) & Fictitious References (13.28):** Prompt + schema instruct the model to populate `assumptions[]` / `unrecognised_references[]` and set `confidence_level = 'low'` rather than inventing details.
- **Document Extraction (13.34):** `PraDocumentExtractor` extracts text from Word/PDF/text uploads and strips prompt-injection instructions using a module-blind `PraExtractionGuard` (modeled on `ExtractionGuard`, without importing TPRM).
- **Time Budget & Model (13.21):** Pinned to on-prem **Ollama Granite (`granite4:micro`) only**. Against the ADR 0015 measured `26–69s` per call, PRA uses a **separate AI timeout budget** (`services.llm.budgets.pra`: `120s` HTTP timeout, `240s` queued job timeout on `pra-ai`), **1–2 calls per draft** (1 for single-option, up to 2 for multi-option comparison). Expected duration: **30–140s**. The UI displays live `useJobProgress` stages and a graceful timeout/retry state if exceeded.
- **Data Privacy (13.35):** Default on-prem Ollama (`granite4:micro`); no tenant data leaves the deployment or trains shared models; `llm_usage_events` is personal data per ADR 0015 §10.

### 3e. Shared In-App E-Signature Mechanism (13.42)
- **One shared sign-off mechanism** (`App\Services\Signoff\ElectronicSignoffService`) is used across **PRA, Risk Acceptance, and RCSA** — no PRA-only sign-off silo.
- In-app sign-off requires **re-authentication** (current password, or TOTP when `features.mfa_totp` is enabled).
- Upon verification, the service renders the canonical final PDF, computes its **SHA-256** digest, persists the signature record (`pra_signatures` for PRA), locks `pra_assessments`, and stamps the signature block in the PDF footer.
- External e-signature providers (DocuSign, Adobe Sign, etc.) are explicitly **out of scope**.

### 3f. Shared Word (`docx`) & Presentation Output Dependency (13.47, 13.59)
- **One Word (`docx`) export** in `packages/reporting` (`DocumentRenderer::FORMAT_DOCX` via `phpoffice/phpword`, added in Phase 5) serves **both PRA (ERM-13.47) and the RCSA report** — not a PRA-local controller hack.
- **PowerPoint (`pptx`) for ERM-13.59:** `phppresentation` is **not** added. ERM-13.59 ("presentation-ready format (PDF/PPT)") is satisfied by a presentation-ready landscape **PDF** board pack via `DocumentRenderer`.

### 3g. Requester vs Internal Visibility (13.46, 13.49)
- `pra_considerations`, `internal` `pra_comments`, and `pra_ai_runs` are **excluded** from requester payloads by `PraRequesterPresenter` unless a record explicitly has `visible_to_requester = true` (where applicable).
- `PraRequestPolicy` and a dedicated query scope enforce requester-only access (and line manager via org-graph when configured).

### 3h. High/Critical Register Linkage (13.56)
- **Prompt-and-link, never silent auto-create:** When a PRA assessment is finalised/approved as `High` or `Critical`, the UI prompts the analyst with a pre-filled Draft Risk modal to create or link an Enterprise Risk (`object_relationships`).
- **Residual Score Boundary:** PRA **never** writes `risks.residual_score`, `risks.residual_likelihood`, or `risks.residual_impact`.

---

## 4. Consequences
- No structural migration may be added after Phase 0 without a new numbered ADR.
- Phase 1–6 implement against the 15 frozen tables and `PraSchemaFreezeTest`.
- Both MariaDB 10.4 and MySQL 8.0.46 CI legs must remain green.
