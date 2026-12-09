# PRA Phase 4 — Review, Approval & Sign-Off Workflow (ERM-13.37 → ERM-13.44) Notes

**Phase:** PRA-P4 · **Date:** 2026-12-09 · **Branch:** `feat/pra-module`
**Status:** Complete — awaiting owner `"proceed"` for Phase 5 (uncommitted)

---

## 1. Deliverables

- **UI Specs:** `docs/ui/pra/phase-4-approval-specs.md`
- **Permissions:** `app/Authorization/RiskPermissionCatalog.php` (`pra.approval.act`, `pra.condition.manage`)
- **Models:** `app/Models/Pra/{PraCondition,PraSignature}.php` + relationships on `PraRequest.php`
- **Shared E-Sign-Off & Workflow Binding:** `app/Services/Signoff/ElectronicSignoffService.php` (shared re-auth + PDF SHA-256), `app/Services/Workflow/Subjects/PraRequestBinding.php`, `config/workflow.php`
- **Approval Service & PDF View:** `app/Services/Pra/PraApprovalService.php` (seeded `pra_assessment_approval` graph with `exclusive_gateway` on `overall_rating`, explicit `reject` path on every approval step, SoD checks, tracked conditions, stage cycle-time report), `resources/views/reports/pra-assessment.blade.php`
- **Controller, Request & UI:** `app/Http/Requests/Pra/DecidePraApprovalRequest.php`, `app/Http/Controllers/Pra/PraApprovalController.php`, `routes/web.php`, `resources/js/Pages/Pra/Approval/Show.jsx`
- **Tests:** `tests/Feature/Pra/PraApprovalTest.php` (8 tests covering `ERM-13.37`–`ERM-13.44`)

---

## 2. Verification & Gate 2 (`code-reviewer`) Verdict

**Verdict: ACCEPT**

| Check | Result |
|---|---|
| `npm run build` | **PASS** (1,896 modules, 19.85s) |
| `php artisan test tests/Feature/Pra/PraApprovalTest.php` | **PASS** (8 passed, 20 assertions) |
| `RouteAuthorizationTest`, `PermissionCatalogCoversRoutesTest`, `NoFabricatedNumbersTest` | **PASS** (18 passed) |

---

## HANDOFF
- Phase: PRA-P4
- Agent: code-reviewer (opus)
- Status: complete
- Requirement IDs satisfied: ERM-13.37 → ERM-13.44 (each with a passing named test in `PraApprovalTest`)
- Next phase: PRA-P5 (Requester visibility & download, ERM-13.45–13.52) — awaiting owner `"proceed"`.
