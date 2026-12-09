# PRA Phase 3 — AI Generation UI Specifications (`docs/ui/pra/phase-3-ai-specs.md`)

**Phase:** PRA-P3 · **Agent:** `ui-designer` (sonnet) · **Date:** 2026-12-09
**Requirements:** ERM-13.21 → ERM-13.36 · **Accessibility:** WCAG 2.1 AA · **100 kbps:** Queued job progress + graceful timeout/refusal states.

1. **AI Generation & Progress Panel (inside Review Workspace `/pra/requests/{request}/review`):**
   - "Generate AI Draft" button (disabled if `ai_drafting` in flight or AI disabled for tenant, showing clear `unavailableReason` banner).
   - Queued job progress indicator (`pra-ai` queue, honest `30–140s` expected duration, timeout/error retry state).
   - "Regenerate Draft" action when new inputs/documents are added (retains prior versions).
2. **Draft Review & Edit-in-Place:**
   - Displays `version_number` & `version_type` (`ai_draft` | `analyst_edit` | `final`), `overall_confidence_level` badge + reason, `assumptions[]`, `unrecognised_references[]`, and `recommendation` + rationale.
   - Side-by-side Option A vs Option B comparison cards when options > 1.
   - Per-finding cards showing `computed_score` / `computed_rating` (from `ScoringProfile`), `source_ids[]` citation chips (`supported` vs `unsupported` badge), `ai_generated` badge, and inline edit form (saves as a new `analyst_edit` version, never overwriting `ai_draft`).
   - "Finalise Report" button (creates locked `final` version; distinct auditable action).
   - AI Feedback widget (1–5 star / thumbs up-down + comment, ERM-13.36).
3. **Admin: Report Template Sections (`/pra/admin/report-templates`):**
   - Configure custom report sections (e.g., "Third-Party Impact") for `pra_report_templates`.
