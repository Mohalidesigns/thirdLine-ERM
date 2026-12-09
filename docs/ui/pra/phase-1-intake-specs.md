# PRA Phase 1 — UI Specifications (`docs/ui/pra/phase-1-intake-specs.md`)

**Phase:** PRA-P1 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Screens:** Request List (Requester), New/Edit Request (Intake Form), Request Detail (with Status & SLA Banner), Admin: Intake Form Fields, Admin: Auto-Routing Rules
**Requirements:** ERM-13.01 → ERM-13.12 · **Accessibility:** WCAG 2.1 AA · **100 kbps:** No heavy inline assets; skeleton/disabled submit states.

---

## 1. Screen 1 — PRA My Requests (`/pra/requests`)
- **Component:** `resources/js/Pages/Pra/Requests/Index.jsx` using `@thirdline/ui` `DataGrid` + `GridPresenter`.
- **Columns:** Reference Code (`PRA-YYYY-NNNN`), Title, Type, Department, Status badge, Urgency badge, Submitted At, SLA Due At.
- **Filters:** Status, Request Type, Department (`business_unit_id`), Urgency, search by reference/title.
- **Primary CTA:** `New Risk Assessment Request` (`pra.request.create`).
- **States:**
  - *Empty:* Clear callout "No risk assessment requests yet" with primary CTA.
  - *Loading (100 kbps):* `DataGrid` skeleton rows; filter controls disabled while request in flight.
  - *Error:* Dismissible inline alert banner with retry action.

## 2. Screen 2 — New / Edit PRA Request (`/pra/requests/create`, `/pra/requests/{request}/edit`)
- **Component:** `resources/js/Pages/Pra/Requests/Form.jsx`
- **Sections:**
  1. **Core Details:** Title, Request Type (`new_product`, `process_change`, `system_enhancement`, `other`), Urgency (`low`, `medium`, `high`, `critical`), Department (auto-tagged from requester's unit, editable if permitted), Current Process, Proposed Process, Justification / Business Case, Impact Summary (Financial, Operational, Customer, Regulatory), Free-text Comments.
  2. **Configurable Intake Fields (ERM-13.01, 13.08):** Rendered via `DynamicForm` from `FormSchemaPresenter` (`ObjectType: pra_request`). Admin-configured mandatory fields enforced both client-side and server-side.
  3. **Affected Applications (ERM-13.04):** Multi-select searchable picker populated from `bcms_applications` (when BCMS active/populated) or metadata `Application` register, displaying owner & criticality metadata chips. Never free text.
  4. **Proposed Options (ERM-13.07):** Repeatable Option cards (`Option A`, `Option B`, ...) with Title and Description; add/remove option buttons.
  5. **Supporting Documents (ERM-13.02):** Multi-file upload (`docx`, `xlsx`, `pdf`, `vsdx`, `pptx`, max configurable size), showing file name, size, and remove action.
  6. **Linked Risks, Processes & Projects (ERM-13.11):** Searchable picker linking existing `Risk`, `BusinessProcess`, or `Project` records (`object_relationships`).
- **Two-Submit-Button Rule (`DEVELOPMENT_STANDARD.md` §9):** "Save Draft" (`pra.request.create`) vs "Submit Request" uses a `useRef` intent + Inertia `transform()` — never `setData()` before `post()`.
- **States:**
  - *Validation:* Field-level inline errors (`aria-describedby`, `aria-invalid="true"`) + top summary focusable alert.
  - *100 kbps:* Submit/Save buttons disable with spinner (`aria-busy="true"`), upload progress indicator per file.

## 3. Screen 3 — PRA Request Detail (`/pra/requests/{request}`)
- **Component:** `resources/js/Pages/Pra/Requests/Show.jsx`
- **Top Status & SLA Banner (ERM-13.09, 13.12, 13.48):** Displays Reference Code, current Status badge, Assigned Analyst (if assigned), SLA Started At, SLA Due At, and Paused indicator (if `pending_requester_input`).
- **Actions:**
  - *Edit Draft* (only when `status === 'draft'` and requester owns it).
  - *Withdraw Request* (only when `status === 'submitted'` within configurable withdrawal window, ERM-13.10) with confirmation modal.
- **Sections:** Summary & Custom Attributes (`DynamicDetail`), Affected Applications with metadata, Proposed Options comparison list, Uploaded Documents (downloadable), Linked Risks/Processes/Projects, Stage Timeline (`pra_stage_events`).
- **States:** Loading skeleton, error banner on failed withdrawal, accessible status live-region (`aria-live="polite"`).

## 4. Screen 9 — PRA Admin: Intake Form Fields (`/pra/admin/intake-fields`)
- **Component:** `resources/js/Pages/Pra/Admin/IntakeFields.jsx`
- **Purpose (ERM-13.01, 13.08):** Manage `ObjectAttribute` definitions on `ObjectType` `pra_request`: add field (label, key, type, required, options), reorder (`sort_order`), toggle `is_required` / `is_active`, delete unused.

## 5. Screen 10 — PRA Admin: Auto-Routing Rules (`/pra/admin/routing-rules`)
- **Component:** `resources/js/Pages/Pra/Admin/RoutingRules.jsx`
- **Purpose (ERM-13.06):** CRUD table for `pra_routing_rules`: Rule Name, Request Type, Department (`business_unit_id`), Target Analyst (`assignee_user_id`) or Role (`assignee_role`), Priority, Active toggle.

---

## HANDOFF
- Phase: PRA-P1
- Agent: ui-designer (sonnet)
- Status: complete
- Delivered: `docs/ui/pra/phase-1-intake-specs.md` (specs for all 5 P1 screens, states, WCAG 2.1 AA, 100 kbps)
- Next agent: `backend-engineer`
