# PRA Phase 0 — Spec, Architecture & Schema Freeze Notes

**Phase:** PRA-P0 · **Date:** 2026-12-09 · **Branch:** `feat/pra-module` (`c8863e2`)
**Status:** Complete — awaiting owner sign-off before Phase 1

---

## 1. Deliverables Produced

| Artifact | Owner | Purpose |
|---|---|---|
| `docs/pra/PRA-REQUIREMENTS.md` | `architect` | Verbatim 60-row requirements (moved from `plans/pra/` so git tracks it) |
| `docs/pra/PRA-CLAUSE-MAP.md` | `compliance-analyst` | CBN, NDPA 2023, BOFIA 2020 & ISO 31000:2018 clause map; 60-ID evidence matrix; competitor benchmark; ERM-13.35 & ERM-13.42 evidential tests |
| `docs/adr/0031-product-and-project-risk-assessment-architecture.md` | `architect` | Verified reuse map + decisions §3a–h (namespace, status/SLA model, 15-table freeze, AI contract, in-app e-sign, `phpword` ADR, visibility, register linkage) |
| `database/migrations/2026_12_09_100001_create_pra_tables.php` | `architect` | Frozen schema for all 15 `pra_*` tables (MariaDB 10.4 ∩ MySQL 8.0.46 compliant) |
| `tests/Feature/Pra/PraSchemaFreezeTest.php` | `architect` | Enforces exact 15 `pra_*` tables and column lists |
| `docs/pra/PRA-ORCHESTRATION.md` | `architect` | Phase 1–7 delivery plan, standard HANDOFF block, and full 60-ID traceability table |
| `docs/ui/pra/00-screen-index.md` | `ui-designer` | 12-screen inventory (including Post-Launch Review) mapped to ERM-13.01–13.60 |
| `docs/pra/PRA-QA-FIXTURE-SPECS.md` | `qa-engineer` | Testability review and 4 fixture specifications (fictitious ref, vague input, dual-option, linked app/risks) |

---

## 2. Gate 2 (`code-reviewer`) Verdict

**Verdict: ACCEPT**

Reviewed ADR 0031, `2026_12_09_100001_create_pra_tables.php`, `PraSchemaFreezeTest.php`, and `PRA-CLAUSE-MAP.md` against `DEVELOPMENT_STANDARD.md`, `ADR 0015`, and `docs/schema/workflow-engine.md`:
1. **Database & Timestamp Rules (§13–§15, ADR 0022):** All 15 `pra_*` tables use `nullableTimestamps()` and `dateTime()` for event timestamps (`submitted_at`, `signed_at`, `entered_at`, `left_at`, etc.). `NoSelfUpdatingTimestampColumnsTest` passed.
2. **AI Governance (ADR 0015):** Routes exclusively through `LlmGateway` with a PRA-namespaced `PraAiPolicy` and PRA-native `PraCitationChecker` / `PraExtractionGuard` (no TPRM imports). Honest `30–140s` async queue timing documented against `granite4:micro`'s `26–69s` per-call latency.
3. **Workflow Engine (WP-06):** Uses `WorkflowEngine` + `PraRequestSubjectBinding`; no `approval_requests` writes; no `users.manager_id` column.
4. **ERM Residual Score Boundary:** Prompt-and-link only for High/Critical (13.56); never writes `risks.residual_*`.

**Verification Run:**
- `php artisan test tests/Feature/Pra/PraSchemaFreezeTest.php tests/Feature/NoSelfUpdatingTimestampColumnsTest.php` → **PASS (4 passed, 23 assertions)**.

---

## 3. Open Questions for the Owner (Confirm Before Phase 1)

1. **`PRA-REQUIREMENTS.md` git tracking:** Resolved — copied to `docs/pra/PRA-REQUIREMENTS.md` so git tracks it. Confirm whether `plans/pra/PRA-REQUIREMENTS.md` and `plans/pra/PRA-MODULE-CLAUDE-CODE-PROMPT.md` can be deleted.
2. **Uncommitted carried-over files on `feat/pra-module`:** Keep `.claude/launch.json` (the `portal-invites` entry) and the four untracked `docs/` files as-is, or revert/remove any of them?
3. **Duplicate prompt file:** Delete `plans/pra/PRA-MODULE-CLAUDE-CODE-PROMPT.md` now that `docs/PRA-MODULE-CLAUDE-CODE-PROMPT.md` exists?
4. **Phase 5 Word (`docx`) & Phase 6 PPTX scope:** ADR 0031 approves adding `phpoffice/phpword` inside `packages/reporting` for ERM-13.47 (`docx`), and satisfies ERM-13.59 with a presentation-ready landscape PDF board pack (deferring `phppresentation`). Confirm this matches your POC expectation.
5. **Phase 4 E-signature scope:** ADR 0031 satisfies ERM-13.42 via in-app re-authentication (password/TOTP) + SHA-256 of the rendered PDF stored in `pra_signatures`, with external DocuSign/PKI out of scope. Confirm this is acceptable for POC.
6. **Ready to start Phase 1 (Intake, ERM-13.01–13.12)?**
