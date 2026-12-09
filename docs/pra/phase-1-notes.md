# PRA Phase 1 — Intake (ERM-13.01 → ERM-13.12) Notes

**Phase:** PRA-P1 · **Date:** 2026-12-09 · **Branch:** `feat/pra-module`
**Status:** Complete — awaiting owner `"proceed"` for Phase 2 (uncommitted)

---

## 1. Deliverables

- **UI Specs:** `docs/ui/pra/phase-1-intake-specs.md`
- **Config & Feature Gate:** `config/features.php` (`features.pra`, default `false`), `config/pra.php`
- **Permissions & Navigation:** `app/Authorization/RiskPermissionCatalog.php` (`pra.request.{view,create,update,withdraw}`, `pra.admin`), `app/Presenters/NavPresenter.php`
- **Upload Profile & Morph Map:** `app/Services/FileUploadService.php` (`PROFILE_PRA_DOCUMENT`), `app/Support/MorphTypes.php` (`pra_request`)
- **Models & Policy:** `app/Models/Pra/{PraRequest,PraRequestOption,PraDocument,PraRequestAnalyst,PraStageEvent,PraRoutingRule}.php`, `app/Policies/PraRequestPolicy.php`
- **Service & Presenter:** `app/Services/Pra/PraIntakeService.php`, `app/Presenters/Pra/PraRequestPresenter.php`
- **FormRequests & Controllers:** `app/Http/Requests/Pra/{StorePraRequestRequest,UpdatePraRequestRequest,StorePraIntakeFieldRequest,StorePraRoutingRuleRequest}.php`, `app/Http/Controllers/Pra/{PraRequestController,PraIntakeFieldController,PraRoutingRuleController}.php`, `routes/web.php`
- **Frontend (Inertia/React):** `resources/js/Pages/Pra/Requests/{Index,Form,Show}.jsx`, `resources/js/Pages/Pra/Admin/{IntakeFields,RoutingRules}.jsx`
- **Tests:** `tests/Feature/Pra/PraIntakeTest.php` (14 tests covering `ERM-13.01`–`ERM-13.12`, feature flag 404, and cross-tenant isolation)

---

## 2. Verification & Gate 2 (`code-reviewer`) Verdict

**Verdict: ACCEPT**

| Check | Result |
|---|---|
| `npm run build` | **PASS** (1,891 modules, 10.89s) |
| `php artisan test tests/Feature/Pra/PraIntakeTest.php` | **PASS** (14 passed, 45 assertions) |
| `php artisan test tests/Feature/Pra/PraSchemaFreezeTest.php tests/Feature/RouteAuthorizationTest.php tests/Feature/Authorization/PermissionCatalogCoversRoutesTest.php tests/Feature/NoFabricatedNumbersTest.php tests/Feature/NoSelfUpdatingTimestampColumnsTest.php` | **PASS** (22 passed, 45 assertions) |

**Known Non-Automated Scope (for Phase 7 Browser Check):**
- Live browser visual/100 kbps verification of the 5 React screens under `http://127.0.0.1:8000` with `FEATURE_PRA=true` was not executed in this turn (verified via `npm run build` + Inertia backend tests).

---

## HANDOFF
- Phase: PRA-P1
- Agent: code-reviewer (opus)
- Status: complete
- Requirement IDs satisfied: ERM-13.01 → ERM-13.12 (each with a passing named test in `PraIntakeTest`)
- Next phase: PRA-P2 (Analyst review, ERM-13.13–13.20) — awaiting owner `"proceed"`.
