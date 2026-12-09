# PRA Module — Screen Index (`docs/ui/pra/00-screen-index.md`)

**Phase:** PRA-P0 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Scope:** Complete screen inventory for ERM-13.01 → ERM-13.60. Per-screen detailed specs (states, 100 kbps behaviour, WCAG 2.1 AA) are authored at the start of each delivery phase.

| # | Screen | Route / Surface | Phase | Requirement IDs Served |
|---|---|---|---|---|
| 1 | **PRA My Requests (Requester List & History)** | `/pra/requests` | P1, P5 | ERM-13.03, 13.05, 13.09, 13.48, 13.49, 13.51 |
| 2 | **New / Edit PRA Request (Intake Form)** | `/pra/requests/create`, `/pra/requests/{request}/edit` | P1, P5 | ERM-13.01, 13.02, 13.03, 13.04, 13.07, 13.08, 13.11, 13.52 |
| 3 | **PRA Request Detail (Requester View)** | `/pra/requests/{request}` | P1, P2, P5 | ERM-13.09, 13.10, 13.12, 13.16, 13.45, 13.46, 13.47, 13.48, 13.50, 13.52 |
| 4 | **PRA Analyst Intake Queue** | `/pra/queue` | P2 | ERM-13.13, 13.05, 13.06, 13.09 |
| 5 | **PRA Risk-Team Workload Dashboard** | `/pra/workload` | P2 | ERM-13.20, 13.43 |
| 6 | **PRA Analyst Review Workspace** | `/pra/requests/{request}/review` | P2, P3, P4 | ERM-13.14, 13.15, 13.16, 13.17, 13.18, 13.19, 13.21–13.37, 13.40, 13.43, 13.56 |
| 7 | **PRA Approval Task & Sign-Off View** | `/pra/requests/{request}/approval` | P4 | ERM-13.38, 13.39, 13.40, 13.41, 13.42, 13.43, 13.44 |
| 8 | **PRA Analytics & Governance Dashboard** | `/pra/analytics` | P6 | ERM-13.53, 13.54, 13.55, 13.57, 13.58, 13.59, 13.60 |
| 9 | **PRA Admin — Intake Form Fields** | `/pra/admin/intake-fields` | P1 | ERM-13.01, 13.08 |
| 10 | **PRA Admin — Auto-Routing Rules** | `/pra/admin/routing-rules` | P1 | ERM-13.06 |
| 11 | **PRA Admin — Report Template Sections** | `/pra/admin/report-templates` | P3 | ERM-13.33 |
| 12 | **PRA Post-Launch Review** | `/pra/requests/{request}/post-launch-review` | P6 | Post-launch review stage (closure verification of conditions & residual risk) |

---

## HANDOFF
- Phase: PRA-P0
- Agent: ui-designer (sonnet)
- Status: complete
- Delivered: `docs/ui/pra/00-screen-index.md` (11 screens mapping all ERM-13.01–13.60 IDs)
- Requirement IDs satisfied: Screen inventory coverage for ERM-13.01–13.60
- Contracts touched: None
- Assumptions made: Uses Inertia + React under `resources/js/Pages/Pra/` and `@thirdline/ui` `DataGrid` / `DynamicForm`.
- Known gaps: Per-screen wireframe/state specs deferred to each phase start per P0 instruction.
- Next agent: `qa-engineer`, to review acceptance criteria testability and draft fixture specs.
- Verification run: N/A (documentation deliverable only)
