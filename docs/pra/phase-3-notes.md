# PRA Phase 3 — AI-Assisted Risk Assessment Generation (ERM-13.21 → ERM-13.36) Notes

**Phase:** PRA-P3 · **Date:** 2026-12-09 · **Branch:** `feat/pra-module`
**Status:** Complete — awaiting owner `"proceed"` for Phase 4 (uncommitted)

---

## 1. Deliverables

- **Contracts & Compliance:** `config/pra_prompts.php` (`pra.draft.v1`), `config/services.php` (`llm.budgets.pra`: 120s HTTP timeout), `config/pra.php` (`pra-ai` queue, 240s job timeout), `docs/pra/PRA-DPIA-AND-13-35-EVIDENCE.md`, `docs/ui/pra/phase-3-ai-specs.md`
- **Permissions & Morph Map:** `app/Authorization/RiskPermissionCatalog.php` (`pra.ai.generate`, `pra.assessment.edit`, `pra.assessment.finalise`), `app/Support/MorphTypes.php` (`pra_assessment`), `app/Presenters/NavPresenter.php` (`Report Templates`)
- **Models:** `app/Models/Pra/{PraAssessment,PraFinding,PraAiRun,PraFeedback,PraReportTemplate}.php`
- **AI Governance & Services:** `app/Services/Pra/Ai/{PraAiPolicy,PraExtractionGuard,PraDocumentExtractor,PraCitationChecker,PraAiDrafter}.php`, `app/Services/Pra/PraAssessmentService.php`, `app/Jobs/Pra/GeneratePraDraftJob.php`, `app/Providers/AppServiceProvider.php` (`ModuleAiPolicyRegistry::register('pra', ...)`)
- **Controllers, Requests & UI:** `app/Http/Controllers/Pra/{PraAiController,PraReportTemplateController}.php`, `app/Http/Requests/Pra/{EditPraAssessmentRequest,StorePraFeedbackRequest,StorePraReportTemplateRequest}.php`, `resources/js/Pages/Pra/{Review/Show,Admin/ReportTemplates}.jsx`
- **Tests:** `tests/Feature/Pra/PraAiGenerationTest.php` (16 tests covering `ERM-13.21`–`ERM-13.36` including all 4 Phase 0 fixtures)

---

## 2. Verification & Gate 2 (`code-reviewer`) Verdict

**Verdict: ACCEPT**

| Check | Result |
|---|---|
| `npm run build` | **PASS** (1,895 modules, 15.61s) |
| `php artisan test tests/Feature/Pra/PraAiGenerationTest.php` | **PASS** (16 passed, 42 assertions) |
| `LlmGatewayGuardTest`, `RouteAuthorizationTest`, `PermissionCatalogCoversRoutesTest`, `NoFabricatedNumbersTest` | **PASS** (22 passed) |

**Honest Timing Note (ERM-13.21):**
- CI tests run against `Http::fake()` for determinism. Live `granite4:micro` latency was measured in ADR 0015 at `26–69s` per call (`30–140s` for 1–2 calls in PRA). Live-model timed probe is scheduled in Phase 7 / opt-in run against local Ollama.

---

## HANDOFF
- Phase: PRA-P3
- Agent: code-reviewer (opus)
- Status: complete
- Requirement IDs satisfied: ERM-13.21 → ERM-13.36 (each with a passing named test in `PraAiGenerationTest`)
- Next phase: PRA-P4 (Approval & sign-off, ERM-13.37–13.44) — awaiting owner `"proceed"`.
