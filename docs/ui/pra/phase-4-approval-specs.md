# PRA Phase 4 — Approval & Sign-Off UI Specifications (`docs/ui/pra/phase-4-approval-specs.md`)

**Phase:** PRA-P4 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Requirements:** ERM-13.37 → ERM-13.44 · **Accessibility:** WCAG 2.1 AA

1. **Finalise & Submit for Approval (inside Review Workspace):**
   - "Submit for Approval" action on `finalised` assessments, displaying routed approval chain preview (Low/Medium vs High/Critical).
2. **Approval Task & Sign-Off View (`/pra/requests/{request}/approval`):**
   - Displays finalised assessment summary, prior approval comments/conditions, and SoD notice if current user is requester or drafting analyst.
   - **Approve / Approve with Conditions:** Opens tracked conditions builder (`title`, `description`, `owner_id`, `due_date`) + **In-App E-Signature Re-Authentication Dialog** (password or TOTP when `features.mfa_totp` is active).
   - **Return / Reject for Rework:** Available on every approval step; requires mandatory reason, returns status to `analyst_drafting`, and logs reason.
   - **Stage Timeline (`pra_stage_events`):** Shows `stage`, `entered_at`, `left_at`, and elapsed time per stage.
