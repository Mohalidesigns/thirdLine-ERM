# PRA Phase 6 — Analytics, Governance & Post-Launch Review UI Specs (`docs/ui/pra/phase-6-analytics-specs.md`)

**Phase:** PRA-P6 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Requirements:** ERM-13.53 → ERM-13.60 + Post-Launch Review (ADR 0031) · **Accessibility:** WCAG 2.1 AA

1. **PRA Analytics & Governance Dashboard (`/pra/analytics`):**
   - **Role-Based Scope Banner (`ERM-13.60`):** Displays "Department Scope: <Unit>" for Department Heads or "Enterprise-Wide Scope" for CRO/Risk Leadership.
   - **Filters:** Department, Risk Category, Status, Quarter/Period.
   - **KPI Tiles (`ERM-13.53`):** Submitted, In Progress, Completed, Average Turnaround Hours (computed from `submitted_at` → `published_at`; shows "Not assessed" when 0 completed).
   - **Rating Distribution (`ERM-13.54`):** Low / Medium / High / Critical counts + CSV export.
   - **AI Usage & Override Tracking (`ERM-13.55`):** Total AI drafts, overridden count, upgraded vs downgraded vs unchanged.
   - **SLA Bottlenecks (`ERM-13.58`):** Breached requests + average seconds per workflow stage.
   - **Board Pipeline Pack (`ERM-13.59`):** One-click "Export Board Pipeline Pack (PDF)".
2. **High/Critical Register Linkage (`ERM-13.56`):**
   - Prompt modal on `High`/`Critical` assessments to create a Draft Enterprise Risk (`object_relationships` edge), never writing `risks.residual_*`.
3. **Post-Launch Review Screen (`/pra/requests/{request}/post-launch-review`):**
   - Captures `post_launch_review_outcome` (`conditions_met` | `residual_risk_acceptable` | `follow_up_required`) and `post_launch_review_notes`, closing the PRA lifecycle (`closed`).
