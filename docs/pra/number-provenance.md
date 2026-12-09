# PRA Analytics — Number Provenance (`docs/pra/number-provenance.md`)

Every figure rendered on PRA Analytics & Workload screens is computed from stored rows (`pra_requests`, `pra_assessments`, `pra_stage_events`) or displayed as `null` / `"Not assessed"`.

| Figure | Query / Computation |
|---|---|
| `submitted_count` | `COUNT(pra_requests)` where `status != 'draft'` (scoped by `business_unit_id` for non-enterprise roles) |
| `in_progress_count` | `COUNT(pra_requests)` where `status IN (active_statuses)` |
| `completed_count` | `COUNT(pra_requests)` where `status IN ('approved', 'approved_with_conditions', 'published', 'post_launch_review', 'closed')` |
| `avg_turnaround_hours` | Mean of `TIMESTAMPDIFF(HOUR, submitted_at, published_at)` over published rows; `null` when 0 rows |
| `rating_distribution` | `GROUP BY overall_rating` (`Low`, `Medium`, `High`, `Critical`) |
| `ai_override_stats` | Compares `ai_draft` `pra_assessments` against latest `analyst_edit`/`final` descendant (`upgraded`, `downgraded`, `unchanged`) |
| `stage_bottlenecks` | `AVG(elapsed_seconds)` grouped by `pra_stage_events.stage` where `elapsed_seconds IS NOT NULL` |
| `sla_breaches` | `COUNT(pra_requests)` where `sla_breached_at IS NOT NULL` |
