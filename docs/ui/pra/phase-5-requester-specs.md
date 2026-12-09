# PRA Phase 5 — Requester Visibility, Notification & Download UI Specifications (`docs/ui/pra/phase-5-requester-specs.md`)

**Phase:** PRA-P5 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Requirements:** ERM-13.45 → ERM-13.52 · **Accessibility:** WCAG 2.1 AA

1. **Requester Report View & Downloads (inside `/pra/requests/{request}`):**
   - Shows real-time workflow status badge (Submitted, In Review, Pending Approval, Approved, Published).
   - Once `published`, displays the approved `final` report sections, findings, conditions, and e-signature block — **never** internal analyst comments or `pra_ai_runs`.
   - Download buttons: **Download PDF** and **Download Word (.docx)**.
   - **Post-Publish Query/Comment thread (`ERM-13.50`):** Form to ask follow-up questions routed to the risk team.
   - **Resubmit Revised Proposal (`ERM-13.52`):** Action on published/approved/returned requests to open a linked revision (`parent_request_id`) carrying full history.
2. **Historical Request Repository (`/pra/requests`):**
   - Search by keyword, status, and date range over own historical requests (6+ months).
