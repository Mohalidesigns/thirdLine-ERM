# PRA Module — Administrator Guide (`docs/pra/admin-guide.md`)

1. **Feature Flag:** Set `FEATURE_PRA=true` in `.env` (`config/features.php` → `pra`). When `false`, all `/pra/*` routes return `404`.
2. **Permissions:** Managed in `App\Authorization\RiskPermissionCatalog`:
   - Requesters (`risk-owner`): `pra.request.{view,create,update,withdraw}`, `pra.analytics.view` (department-scoped).
   - Analysts (`risk-analyst`): `pra.queue.view`, `pra.review.manage`, `pra.workload.view`, `pra.ai.generate`, `pra.assessment.{edit,finalise}`.
   - Leadership (`risk-manager`, `chief-risk-officer`): all PRA permissions including `pra.approval.act`, `pra.analytics.enterprise`, `pra.register.link`, `pra.admin`.
3. **Configurable Intake Fields:** Navigate to **Product & Project Risk → Intake Fields** (`/pra/admin/intake-fields`) to add, reorder, or mark custom fields required.
4. **Auto-Routing Rules:** Navigate to **Routing Rules** (`/pra/admin/routing-rules`) to map Request Type + Department to a default analyst or role.
5. **Report Templates:** Navigate to **Report Templates** (`/pra/admin/report-templates`) to customise the sections populated by AI drafting.
6. **AI Queue & SLA Scheduler:** Ensure a queue worker listens on `pra-ai` (`php artisan queue:work --queue=pra-ai --timeout=240`) and schedule `php artisan pra:sweep-slas` hourly.
