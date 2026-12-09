# PRA Phase 2 — Analyst Review UI Specifications (`docs/ui/pra/phase-2-analyst-specs.md`)

**Phase:** PRA-P2 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Screens:** Analyst Intake Queue, Analyst Review Workspace, Risk-Team Workload Dashboard
**Requirements:** ERM-13.13 → ERM-13.20 · **Accessibility:** WCAG 2.1 AA · **100 kbps:** Skeleton states, zero uncomputed metrics.

1. **Analyst Intake Queue (`/pra/queue`)** — Filterable queue (`status`, `business_unit_id`, `urgency`, `unassigned_only`) with one-click "Assign to me" (`primary`) and link to Review Workspace.
2. **Analyst Review Workspace (`/pra/requests/{request}/review`)** —
   - Status & SLA banner (shows paused badge when `pending_requester_input`).
   - Structured Considerations panel (`consideration_type`, `title`, `notes`, `visible_to_requester`, attributed to `analyst_id`).
   - Analyst Supplementary Documents (`source='analyst'`, clearly separated from requester uploads).
   - Clarification Thread (`thread_type='clarification'`): "Request Clarification" moves status to `pending_requester_input`, pauses SLA, and notifies requester; requester reply resumes `in_review` and SLA.
   - Categorisation & Methodology selector (`risk_category_id`, `scoring_profile_id`).
   - Risk & Control Library picker (`RiskLibraryItem` / `Control` search + link via `object_relationships`).
   - Co-Analyst panel: assign primary & specialist analysts with separate attribution.
3. **Risk-Team Workload Dashboard (`/pra/workload`)** — Real-time computed counts by status, age bucket, urgency, assigned analyst, and automatic overdue SLA flag (`sla_breached_at` or `sla_due_at < now()` while active). Zero hardcoded fallback numbers.
