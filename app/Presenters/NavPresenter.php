<?php

namespace App\Presenters;

use App\Models\User;
use App\Support\Kri\KriDepartmentScope;
use App\Support\Migration\Ported;
use App\Support\Rcsa\RcsaCutover;
use Illuminate\Support\Facades\Route;

/**
 * The sidebar as data.
 *
 * ONE SOURCE. The React layout (resources/js/Layouts/AuthenticatedLayout.jsx)
 * renders whatever this class emits through the `navigation` shared prop, and
 * NavigationPermissionGateTest holds every entry to its route: the
 * `permission` declared here must equal the `permission:` middleware of the
 * named route, so a menu entry can never lead to a 403 and a route can never
 * be reachable from the menu without the guard the router applies.
 *
 * Transcribed from resources/views/layouts/partials/sidebar.blade.php, which
 * keeps rendering the Blade screens until Phase 6 retires it. Two things are
 * corrected in the transcription rather than copied:
 *
 *   - the Blade sections were not permission-gated at all (a user without
 *     kri.view still saw "KRI Monitoring" and got a 403 on click);
 *   - the Risk Intelligence section was appended to `$sections`, a variable
 *     the Blade never reads, so it never rendered even with the flag on.
 *
 * Ordered following the ISO 31000 / COSO ERM lifecycle, as the Blade is:
 * Context → Identify → Assess → Control → Treat → Monitor → Incidents →
 * Issues → Analyze → Quantify → Report → Intelligence.
 */
class NavPresenter
{
    /**
     * Whether the legacy RCSA entries are labelled, or hidden, for the user
     * `for()` is currently resolving. Set once per call so the tenant is read
     * once rather than once per menu entry.
     *
     * @var array{v2: bool, cutOver: bool, cutOverAt: string|null}
     */
    private array $legacyRcsa = ['v2' => false, 'cutOver' => false, 'cutOverAt' => null];

    /**
     * Whether the user `for()` is resolving is a configured KRI risk champion of
     * at least one department. Resolved once per call, lazily, so a request that
     * never reaches the champion entry costs no query.
     */
    private ?bool $kriChampion = null;

    /**
     * Entries that sit above the sections: the four navigation surfaces.
     *
     * @return list<array{key: string, label: string, icon: string, route: string, permission: string}>
     */
    public static function primary(): array
    {
        return [
            ['key' => 'dashboard', 'label' => 'Command Centre', 'icon' => 'home', 'route' => 'risk.dashboard', 'permission' => 'dashboard.view'],
            ['key' => 'my', 'label' => 'My Responsibilities', 'icon' => 'checklist', 'route' => 'my.index', 'permission' => 'my.view'],
            ['key' => 'hq', 'label' => 'Business HQ', 'icon' => 'corporate_fare', 'route' => 'hq.index', 'permission' => 'hq.view'],
            ['key' => 'dashboards', 'label' => 'Dashboards', 'icon' => 'dashboard', 'route' => 'risk.dashboards.index', 'permission' => 'dashboard.manage'],
        ];
    }

    /**
     * The 25 module sections.
     *
     * This said "22" while `NavigationPermissionGateTest` already asserted 24 — a number
     * that was wrong twice, and the reason spec 05 §4 asks that it be corrected in the same
     * change that moves it rather than left for the next person to trust.
     *
     * `prefixes` are URL path prefixes used only for "which section is open"
     * highlighting; `feature` names a config('features.*') flag whose routes
     * 404 while the flag is off, so the section is withheld rather than linked.
     *
     * @return list<array<string, mixed>>
     */
    public static function sections(): array
    {
        return [
            // ── Phase 1: Context & Governance ──────────────────────────
            [
                'key' => 'scoping', 'label' => 'Scoping', 'icon' => 'account_tree', 'prefixes' => ['/risk/scoping'],
                'items' => [
                    ['label' => 'Entity Dashboard', 'route' => 'risk.scoping.dashboard', 'permission' => 'entity.view'],
                    ['label' => 'Entity Register', 'route' => 'risk.scoping.index', 'permission' => 'entity.view'],
                    ['label' => 'Create Entity', 'route' => 'risk.scoping.create', 'permission' => 'entity.create'],
                ],
            ],
            [
                'key' => 'processes', 'label' => 'Processes', 'icon' => 'schema', 'prefixes' => ['/risk/processes', '/risk/process-groups'],
                'items' => [
                    ['label' => 'Process Dashboard', 'route' => 'risk.processes.dashboard', 'permission' => 'process.view'],
                    ['label' => 'Process Catalogue', 'route' => 'risk.processes.index', 'permission' => 'process.view'],
                    ['label' => 'Process Groups', 'route' => 'risk.process-groups.index', 'permission' => 'process.view'],
                ],
            ],

            // ── Phase 2: Risk Identification & Assessment ──────────────
            [
                'key' => 'risk_register', 'label' => 'Risk Register', 'icon' => 'assessment', 'prefixes' => ['/risk/register', '/risk/library'],
                'items' => [
                    ['label' => 'Risk Register', 'route' => 'risk.register.index', 'permission' => 'risk.view'],
                    ['label' => 'Risk Library', 'route' => 'risk.library.index', 'permission' => 'risk_library.view'],
                    ['label' => 'Create New Risk', 'route' => 'risk.register.create', 'permission' => 'risk.create'],
                ],
            ],
            [
                'key' => 'rcsa', 'label' => 'RCSA', 'icon' => 'fact_check', 'prefixes' => ['/risk/rcsa'],
                'items' => [
                    // THE LEGACY MODULE (`legacy_label`). With `rcsa_v2` off it is
                    // the install's only RCSA and keeps the plain label. With it on
                    // there are two modules and the legacy one reads the enterprise
                    // register, not the cycle tables — two entries called
                    // "Dashboard" with different numbers (RCSA-02). So it is
                    // relabelled while the tenant is still in the parallel run and
                    // left out of the menu once it has cut over (the URLs stay
                    // reachable, §13). See RcsaCutover for the rule.
                    ['label' => 'Dashboard', 'legacy_label' => 'Register RCSA (legacy)', 'route' => 'risk.rcsa.dashboard', 'permission' => 'rcsa.view', 'legacy' => true],
                    ['label' => 'Worksheet', 'legacy_label' => 'Legacy worksheet', 'route' => 'risk.rcsa.worksheet', 'permission' => 'rcsa.view', 'legacy' => true],
                    ['label' => 'Risk Matrix', 'legacy_label' => 'Legacy risk matrix', 'route' => 'risk.rcsa.matrix', 'permission' => 'rcsa.view', 'legacy' => true],
                    // RCSA v2. Sits beside the module it will replace for the
                    // duration of the parallel run; the flag is what keeps it
                    // out of every install that has not opted in.
                    ['label' => 'Universe', 'route' => 'rcsa.universe.index', 'permission' => 'rcsa_universe.view', 'feature' => 'rcsa_v2'],
                    ['label' => 'Cycles', 'route' => 'rcsa.cycles.index', 'permission' => 'rcsa_cycle.view', 'feature' => 'rcsa_v2'],
                    ['label' => 'My Assessments', 'route' => 'rcsa.assessments.index', 'permission' => 'rcsa_assessment.view', 'feature' => 'rcsa_v2'],
                    ['label' => 'ORM Review', 'route' => 'rcsa.review.index', 'permission' => 'rcsa_assessment.review', 'feature' => 'rcsa_v2'],
                    ['label' => 'Action Plans', 'route' => 'rcsa.action-plans.index', 'permission' => 'rcsa_actionplan.view', 'feature' => 'rcsa_v2'],
                    ['label' => 'RCSA Dashboard', 'route' => 'rcsa.dashboard.index', 'permission' => 'rcsa_assessment.view', 'feature' => 'rcsa_v2'],
                    ['label' => 'Export', 'route' => 'rcsa.exports.index', 'permission' => 'rcsa_export.bulk', 'feature' => 'rcsa_v2'],
                ],
            ],
            // Third-Party Risk Management. Its own section rather than an
            // entry under the register: TRD §5.1 assesses risk at the
            // engagement, and folding vendor engagements into the risk
            // register's navigation would suggest they are the same objects.
            [
                'key' => 'tprm', 'label' => 'Third-Party Risk', 'icon' => 'handshake', 'prefixes' => ['/risk/tprm'],
                'items' => [
                    ['label' => 'Overview', 'route' => 'tprm.overview', 'permission' => 'tprm.view', 'feature' => 'tprm'],
                    ['label' => 'Third-Party Register', 'route' => 'tprm.third-parties.index', 'permission' => 'tprm.view', 'feature' => 'tprm'],
                    ['label' => 'Engagements', 'route' => 'tprm.engagements.index', 'permission' => 'tprm.view', 'feature' => 'tprm'],
                    ['label' => 'Raise an Intake', 'route' => 'tprm.intake.create', 'permission' => 'tprm.create', 'feature' => 'tprm'],
                    ['label' => 'Intake Queue', 'route' => 'tprm.intake.index', 'permission' => 'tprm.view', 'feature' => 'tprm'],
                    ['label' => 'Assessments', 'route' => 'tprm.assessments.index', 'permission' => 'tprm.assessment.view', 'feature' => 'tprm'],
                    ['label' => 'Questionnaires', 'route' => 'tprm.templates.index', 'permission' => 'tprm.assessment.view', 'feature' => 'tprm'],
                    ['label' => 'Evidence Library', 'route' => 'tprm.documents.index', 'permission' => 'tprm.evidence.view', 'feature' => 'tprm'],
                    ['label' => 'Contracts', 'route' => 'tprm.contracts.index', 'permission' => 'tprm.contract.view', 'feature' => 'tprm'],
                    ['label' => 'Obligations', 'route' => 'tprm.obligations.index', 'permission' => 'tprm.contract.view', 'feature' => 'tprm'],
                    ['label' => 'Findings', 'route' => 'tprm.findings.index', 'permission' => 'tprm.finding.view', 'feature' => 'tprm'],
                    ['label' => 'Monitoring', 'route' => 'tprm.monitoring.index', 'permission' => 'tprm.monitoring.view', 'feature' => 'tprm'],
                    ['label' => 'Screening', 'route' => 'tprm.screening.index', 'permission' => 'tprm.screening.view', 'feature' => 'tprm'],
                    ['label' => 'Incidents', 'route' => 'tprm.incidents.index', 'permission' => 'tprm.incident.view', 'feature' => 'tprm'],
                    ['label' => 'Exit Readiness', 'route' => 'tprm.exit.index', 'permission' => 'tprm.exit.view', 'feature' => 'tprm'],
                    ['label' => 'Concentration', 'route' => 'tprm.concentration.index', 'permission' => 'tprm.graph.view', 'feature' => 'tprm'],
                    ['label' => 'Access Reconciliation', 'route' => 'tprm.access.index', 'permission' => 'tprm.access.view', 'feature' => 'tprm'],
                    ['label' => 'CBN ICT Register', 'route' => 'tprm.reports.cbn-register', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'Register of Information', 'route' => 'tprm.reports.dora-register', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'NDPA Audit Return', 'route' => 'tprm.reports.ndpa-car', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'PCI DSS 12.8 Pack', 'route' => 'tprm.reports.pci-pack', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'Board Packs', 'route' => 'tprm.reports.board-packs', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'Programme Maturity', 'route' => 'tprm.reports.maturity', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'Operational Reports', 'route' => 'tprm.reports.operational', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'Report Schedules', 'route' => 'tprm.reports.schedules', 'permission' => 'tprm.report.view', 'feature' => 'tprm'],
                    ['label' => 'Override Register', 'route' => 'tprm.overrides.index', 'permission' => 'tprm.view', 'feature' => 'tprm'],
                    ['label' => 'Bulk Import', 'route' => 'tprm.imports.index', 'permission' => 'tprm.create', 'feature' => 'tprm'],
                    ['label' => 'Tiering Rulesets', 'route' => 'tprm.rulesets.index', 'permission' => 'tprm.ruleset.manage', 'feature' => 'tprm'],
                    ['label' => 'Clause Library', 'route' => 'tprm.clauses.index', 'permission' => 'tprm.contract.view', 'feature' => 'tprm'],
                    ['label' => 'Programme Settings', 'route' => 'tprm.settings.programme', 'permission' => 'tprm.admin', 'feature' => 'tprm'],
                    // Phase 11a. Same gate as Programme Settings above —
                    // ADR 0015 §8.
                    ['label' => 'AI Settings', 'route' => 'tprm.settings.ai', 'permission' => 'tprm.admin', 'feature' => 'tprm'],
                    ['label' => 'AI Usage Report', 'route' => 'tprm.settings.ai.usage', 'permission' => 'tprm.admin', 'feature' => 'tprm'],
                ],
            ],

            // Business Continuity Management. Its own section for the reason
            // TPRM has one: an exercise occurrence and a risk are different
            // objects, and folding the resilience calendar under the register
            // would suggest otherwise.
            //
            // THE ITEM LIST IS BUILT FROM App\Support\Bcms\ModuleSections,
            // which is also what registers the routes. A hand-typed list here
            // is a menu item pointing at a route nobody registered — a 500 on
            // a customer's screen, found by a customer.
            [
                'key' => 'bcms', 'label' => 'Business Continuity', 'icon' => 'health_and_safety', 'prefixes' => ['/risk/bcms'],
                'items' => array_merge(
                    [['label' => 'BCMS Home', 'route' => 'bcms.home', 'permission' => 'bcms.view', 'feature' => 'bcms']],
                    array_map(
                        fn (array $section) => [
                            'label' => $section['label'],
                            'route' => 'bcms.'.$section['key'].'.index',
                            'permission' => $section['permission'],
                            'feature' => 'bcms',
                        ],
                        \App\Support\Bcms\ModuleSections::all()
                    ),
                    [
                        // Not a §4.1 sub-module — the BC policy is one artefact,
                        // and clause 5.2 makes it the one an auditor opens
                        // first. Two clicks inside the programme screen is the
                        // wrong place for it.
                        ['label' => 'BC Policy', 'route' => 'bcms.policy.index', 'permission' => 'bcms.plan.view', 'feature' => 'bcms'],
                        ['label' => 'BCMS Settings', 'route' => 'bcms.settings.index', 'permission' => 'bcms.admin', 'feature' => 'bcms'],
                    ],
                ),
            ],

            [
                'key' => 'assessments', 'label' => 'Risk Assessments', 'icon' => 'rate_review', 'prefixes' => ['/risk/assessments'],
                'items' => [
                    ['label' => 'All Assessments', 'route' => 'risk.assessments.index', 'permission' => 'assessment.view'],
                    ['label' => 'New Assessment', 'route' => 'risk.assessments.create', 'permission' => 'assessment.create'],
                ],
            ],

            // ── Phase 3: Controls & Treatment ──────────────────────────
            [
                'key' => 'controls', 'label' => 'Control Library', 'icon' => 'verified_user', 'prefixes' => ['/risk/controls', '/risk/control-tests'],
                'items' => [
                    ['label' => 'All Controls', 'route' => 'risk.controls.index', 'permission' => 'control.view'],
                    ['label' => 'New Control', 'route' => 'risk.controls.create', 'permission' => 'control.create'],
                    ['label' => 'Testing Dashboard', 'route' => 'risk.control-tests.dashboard', 'permission' => 'control_test.view'],
                    ['label' => 'All Tests', 'route' => 'risk.control-tests.index', 'permission' => 'control_test.view'],
                    ['label' => 'Schedule Test', 'route' => 'risk.control-tests.create', 'permission' => 'control_test.create'],
                ],
            ],
            [
                'key' => 'treatment_plans', 'label' => 'Treatment Plans', 'icon' => 'healing', 'prefixes' => ['/risk/treatments'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.treatments.dashboard', 'permission' => 'treatment.view'],
                    ['label' => 'Active Plans', 'route' => 'risk.treatments.index', 'permission' => 'treatment.view'],
                    ['label' => 'New Plan', 'route' => 'risk.treatments.create', 'permission' => 'treatment.create'],
                    ['label' => 'Review', 'route' => 'risk.treatments.review', 'permission' => 'treatment.approve'],
                ],
            ],
            [
                'key' => 'risk_appetite', 'label' => 'Risk Appetite', 'icon' => 'tune', 'prefixes' => ['/risk/appetite'],
                'items' => [
                    ['label' => 'Appetite Statements', 'route' => 'risk.appetite.index', 'permission' => 'appetite.view'],
                ],
            ],
            [
                'key' => 'approvals', 'label' => 'Approvals', 'icon' => 'approval', 'prefixes' => ['/risk/approvals'],
                'items' => [
                    ['label' => 'Pending Approvals', 'route' => 'risk.approvals.dashboard', 'permission' => 'approval.view'],
                    ['label' => 'Approval History', 'route' => 'risk.approvals.history', 'permission' => 'approval.view'],
                ],
            ],

            // ── Phase 4: Monitoring & Events ───────────────────────────
            [
                'key' => 'kri_monitoring', 'label' => 'KRI Monitoring', 'icon' => 'speed', 'prefixes' => ['/risk/kri', '/risk/settings/holidays'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.kri.dashboard', 'permission' => 'kri.view'],
                    ['label' => 'KRI Library', 'route' => 'risk.kri.index', 'permission' => 'kri.view'],
                    ['label' => 'Thresholds', 'route' => 'risk.kri.thresholds', 'permission' => 'kri.view'],
                    ['label' => 'Breach Register', 'route' => 'risk.kri.breaches', 'permission' => 'kri.view'],
                    // ADR 0026 section 15. Each permission equals its route's
                    // middleware (NavigationPermissionGateTest). The champion
                    // entry is also hidden from anyone who is not a configured
                    // risk champion of a department, so a role that holds the
                    // permission but no department is not shown a dead end.
                    ['label' => 'Complete my KRIs', 'route' => 'risk.kri.my-return', 'permission' => 'kri.submit_return', 'requires' => 'kri_champion'],
                    ['label' => 'Department Contacts', 'route' => 'risk.kri.contacts.index', 'permission' => 'kri.manage_department_contacts'],
                    ['label' => 'Holidays', 'route' => 'risk.holidays.index', 'permission' => 'holiday.manage'],
                ],
            ],
            [
                'key' => 'reporting_periods', 'label' => 'Reporting Periods', 'icon' => 'calendar_month', 'prefixes' => ['/risk/periods', '/risk/thresholds'],
                'items' => [
                    ['label' => 'Calendar & Close', 'route' => 'risk.periods.index', 'permission' => 'period.view'],
                    ['label' => 'Threshold Re-baselining', 'route' => 'risk.thresholds.rebaseline', 'permission' => 'threshold.view'],
                ],
            ],
            [
                'key' => 'loss_events', 'label' => 'Loss Events', 'icon' => 'report_problem', 'prefixes' => ['/risk/loss-events'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.loss-events.dashboard', 'permission' => 'loss_event.view'],
                    ['label' => 'Event Register', 'route' => 'risk.loss-events.index', 'permission' => 'loss_event.view'],
                    ['label' => 'New Event', 'route' => 'risk.loss-events.create', 'permission' => 'loss_event.create'],
                    ['label' => 'Monthly Loss Returns', 'route' => 'risk.loss-events.returns.index', 'permission' => 'loss_event.view'],
                    ['label' => 'Near Misses', 'route' => 'risk.loss-events.near-misses', 'permission' => 'loss_event.view'],
                    ['label' => 'Approvals', 'route' => 'risk.loss-events.approvals', 'permission' => 'loss_event.approve'],
                    ['label' => 'Root Cause', 'route' => 'risk.loss-events.rca', 'permission' => 'loss_event.view'],
                    ['label' => 'Reports', 'route' => 'risk.loss-events.reports', 'permission' => 'loss_event.view'],
                ],
            ],
            [
                'key' => 'incidents', 'label' => 'Incident Register', 'icon' => 'notification_important', 'prefixes' => ['/risk/incidents'],
                'items' => [
                    ['label' => 'Incident Register', 'route' => 'risk.incidents.index', 'permission' => 'incident.view'],
                    ['label' => 'Report Incident', 'route' => 'risk.incidents.create', 'permission' => 'incident.create'],
                ],
            ],
            [
                'key' => 'issues', 'label' => 'Issues & Action Plans', 'icon' => 'bug_report', 'prefixes' => ['/risk/issues'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.issues.dashboard', 'permission' => 'issue.view'],
                    ['label' => 'Issue Register', 'route' => 'risk.issues.index', 'permission' => 'issue.view'],
                    ['label' => 'Create Issue', 'route' => 'risk.issues.create', 'permission' => 'issue.create'],
                    ['label' => 'Ageing Report', 'route' => 'risk.issues.ageing', 'permission' => 'issue.view'],
                    ['label' => 'Closure Queue', 'route' => 'risk.issues.closure', 'permission' => 'issue.close'],
                ],
            ],
            [
                'key' => 'campaigns', 'label' => 'Campaigns', 'icon' => 'campaign', 'prefixes' => ['/risk/campaigns', '/risk/questionnaires', '/risk/question-library'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.campaigns.dashboard', 'permission' => 'campaign.view'],
                    ['label' => 'All Campaigns', 'route' => 'risk.campaigns.index', 'permission' => 'campaign.view'],
                    ['label' => 'New Campaign', 'route' => 'risk.campaigns.create', 'permission' => 'campaign.create'],
                    ['label' => 'Questionnaires', 'route' => 'risk.questionnaires.index', 'permission' => 'questionnaire.view'],
                    ['label' => 'Question Library', 'route' => 'risk.questionnaires.library', 'permission' => 'questionnaire.view'],
                ],
            ],
            [
                'key' => 'workflows', 'label' => 'Workflows', 'icon' => 'device_hub', 'prefixes' => ['/risk/workflows', '/risk/my-tasks'],
                'items' => [
                    // First, because it is the one entry here most people use
                    // daily: everything a person owes, from every module.
                    ['label' => 'My Tasks', 'route' => 'risk.my-tasks.index', 'permission' => 'task.view'],
                    ['label' => 'Dashboard', 'route' => 'risk.workflows.dashboard', 'permission' => 'workflow.view'],
                    ['label' => 'Definitions', 'route' => 'risk.workflows.definitions', 'permission' => 'workflow.view'],
                    ['label' => 'Designer', 'route' => 'risk.workflows.create-definition', 'permission' => 'workflow.manage'],
                ],
            ],

            // ── Phase 5: Analysis & Quantification ─────────────────────
            [
                'key' => 'analysis', 'label' => 'Risk Analysis', 'icon' => 'analytics', 'prefixes' => ['/risk/analysis'],
                'items' => [
                    ['label' => 'Heat Map', 'route' => 'risk.analysis.heatmap', 'permission' => 'analysis.view'],
                    ['label' => 'Bow-Tie', 'route' => 'risk.analysis.bowtie', 'permission' => 'analysis.view'],
                    ['label' => 'Trends', 'route' => 'risk.analysis.trends', 'permission' => 'analysis.view'],
                    // The route name stays `correlation` so bookmarks keep
                    // working; the page measures shared-control overlap.
                    ['label' => 'Shared Controls', 'route' => 'risk.analysis.correlation', 'permission' => 'analysis.view'],
                ],
            ],
            /*
             * Scenario Modelling & Analysis (ADR 0027 §A1.11, spec 05). Verbatim from the
             * freeze: key, label, icon, prefixes, items, permissions and flag.
             *
             * PLACED IMMEDIATELY BEFORE `quantification` because Sm is UPSTREAM of it, not a
             * replacement (plan §2) — a signed-off scenario's frequency and severities become
             * the quantification bridge's Poisson lambda and lognormal anchors (D5), so a user
             * reading the menu top to bottom meets scenario design before capital
             * quantification. Both sit after Risk Analysis because both are analysis-of-record
             * rather than register entry.
             *
             * `prefixes` is the URL prefix `/risk/scenarios`, NOT the route-name prefix: it is
             * what makes the sidebar highlight and auto-expand on every page of the module,
             * including a workspace deep link like `/risk/scenarios/42?tab=qualitative`.
             *
             * TWO ITEMS BECAUSE PHASE 1 HAS TWO SCREENS. The dashboard, action tracker and
             * library items arrive with their own phases and their own permissions; they are
             * not declared now because PermissionCatalogCoversRoutesTest fails on a declared
             * permission no role holds, and an administrator reading a role-assignment screen
             * reads an entry as available authority.
             *
             * `Scenarios` MUST BE FIRST. On the collapsed icon rail a section renders as one
             * anchor to `items[0]` (AuthenticatedLayout.jsx:118-131), so were "New Scenario"
             * declared first, every collapsed-sidebar user clicking the module icon would land
             * in a create form.
             *
             * `key` MUST STAY `scenario_modelling`: the panel id derives from it, and changing
             * it orphans the section header's `aria-controls`.
             *
             * Per §A1.10's grants, risk-manager and chief-risk-officer see both items;
             * risk-analyst, risk-owner, compliance-officer and board-member see Scenarios ONLY.
             * That is the module's separation of duties becoming visible for the first time: an
             * analyst — "challenges every line, decides nothing" — can open a scenario and add a
             * dissent but cannot create or edit one.
             */
            [
                'key' => 'scenario_modelling', 'label' => 'Scenario Modelling', 'icon' => 'timeline',
                'prefixes' => ['/risk/scenarios'],
                'items' => [
                    ['label' => 'Scenarios', 'route' => 'scenario.index', 'permission' => 'scenario.view', 'feature' => 'scenario_modelling'],
                    ['label' => 'New Scenario', 'route' => 'scenario.create', 'permission' => 'scenario.create', 'feature' => 'scenario_modelling'],
                ],
            ],
            [
                'key' => 'pra', 'label' => 'Product & Project Risk', 'icon' => 'assignment_turned_in',
                'prefixes' => ['/risk/pra'],
                'items' => [
                    ['label' => 'My Requests', 'route' => 'pra.requests.index', 'permission' => 'pra.request.view', 'feature' => 'pra'],
                    ['label' => 'New Request', 'route' => 'pra.requests.create', 'permission' => 'pra.request.create', 'feature' => 'pra'],
                    ['label' => 'Analyst Queue', 'route' => 'pra.queue.index', 'permission' => 'pra.queue.view', 'feature' => 'pra'],
                    ['label' => 'Workload & SLA', 'route' => 'pra.workload.index', 'permission' => 'pra.workload.view', 'feature' => 'pra'],
                    ['label' => 'Analytics', 'route' => 'pra.analytics.index', 'permission' => 'pra.analytics.view', 'feature' => 'pra'],
                    ['label' => 'Intake Fields', 'route' => 'pra.admin.intake-fields.index', 'permission' => 'pra.admin', 'feature' => 'pra'],
                    ['label' => 'Routing Rules', 'route' => 'pra.admin.routing-rules.index', 'permission' => 'pra.admin', 'feature' => 'pra'],
                    ['label' => 'Report Templates', 'route' => 'pra.admin.report-templates.index', 'permission' => 'pra.admin', 'feature' => 'pra'],
                ],
            ],
            [
                'key' => 'quantification', 'label' => 'Risk Quantification', 'icon' => 'calculate', 'prefixes' => ['/risk/quantification'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.quantification.dashboard', 'permission' => 'quantification.view'],
                    ['label' => 'Scenarios', 'route' => 'risk.quantification.scenarios', 'permission' => 'quantification.view'],
                    ['label' => 'Simulate', 'route' => 'risk.quantification.simulate', 'permission' => 'quantification.view'],
                    ['label' => 'Results', 'route' => 'risk.quantification.results', 'permission' => 'quantification.view'],
                    ['label' => 'ICAAP', 'route' => 'risk.quantification.icaap', 'permission' => 'quantification.view'],
                    ['label' => 'Library', 'route' => 'risk.quantification.library', 'permission' => 'quantification.view'],
                    ['label' => 'Settings', 'route' => 'risk.quantification.settings', 'permission' => 'quantification.view'],
                    ['label' => 'Reports', 'route' => 'risk.quantification.reports', 'permission' => 'quantification.view'],
                ],
            ],

            // ── Regulatory Compliance ────────────────────────────────────
            [
                'key' => 'regulatory', 'label' => 'Regulatory', 'icon' => 'gavel', 'prefixes' => ['/risk/regulatory'],
                'items' => [
                    ['label' => 'Dashboard', 'route' => 'risk.regulatory.dashboard', 'permission' => 'regulatory.view'],
                    ['label' => 'Calendar', 'route' => 'risk.regulatory.calendar', 'permission' => 'regulatory.view'],
                    ['label' => 'Deadlines', 'route' => 'risk.regulatory.deadlines', 'permission' => 'regulatory.view'],
                    ['label' => 'Circulars', 'route' => 'risk.regulatory.circulars', 'permission' => 'regulatory.view'],
                    ['label' => 'Taxonomy', 'route' => 'risk.regulatory.taxonomy', 'permission' => 'regulatory.view'],
                ],
            ],

            // ── Data Import ─────────────────────────────────────────────
            [
                'key' => 'imports', 'label' => 'Data Import', 'icon' => 'upload_file', 'prefixes' => ['/risk/imports'],
                'items' => [
                    ['label' => 'Import History', 'route' => 'risk.imports.index', 'permission' => 'import.view'],
                    ['label' => 'New Import', 'route' => 'risk.imports.create', 'permission' => 'import.create'],
                ],
            ],

            // ── Document Repository ────────────────────────────────────
            [
                'key' => 'documents', 'label' => 'Documents', 'icon' => 'folder_open', 'prefixes' => ['/risk/documents'],
                'items' => [
                    ['label' => 'Repository', 'route' => 'risk.documents.index', 'permission' => 'document.view'],
                ],
            ],

            // ── Phase 6: Reporting & Intelligence ──────────────────────
            [
                'key' => 'reports', 'label' => 'Reports', 'icon' => 'summarize', 'prefixes' => ['/risk/reports'],
                'items' => [
                    ['label' => 'Executive', 'route' => 'risk.reports.executive', 'permission' => 'report.view'],
                    ['label' => 'Board', 'route' => 'risk.reports.board', 'permission' => 'report.view'],
                    ['label' => 'Regulatory', 'route' => 'risk.reports.regulatory', 'permission' => 'report.view'],
                    ['label' => 'Custom', 'route' => 'risk.reports.custom', 'permission' => 'report.view'],
                    ['label' => 'Library', 'route' => 'risk.reports.library', 'permission' => 'report.view'],
                ],
            ],
            [
                'key' => 'emerging', 'label' => 'Emerging Risk', 'icon' => 'radar', 'prefixes' => ['/risk/emerging-risks'],
                'items' => [
                    ['label' => 'Register', 'route' => 'risk.emerging.index', 'permission' => 'risk.view'],
                ],
            ],
            [
                'key' => 'ai_intelligence', 'label' => 'Risk Intelligence', 'icon' => 'psychology', 'prefixes' => ['/risk/ai'],
                'feature' => 'ai_intelligence',
                'items' => [
                    ['label' => 'Forecast', 'route' => 'risk.ai.predictive', 'permission' => 'ai.view', 'feature' => 'ai_intelligence'],
                    ['label' => 'Emerging Risk Radar', 'route' => 'risk.ai.radar', 'permission' => 'ai.view', 'feature' => 'ai_intelligence'],
                    ['label' => 'Regulatory Pulse', 'route' => 'risk.ai.regulatory-pulse', 'permission' => 'ai.view', 'feature' => 'ai_intelligence'],
                ],
            ],
        ];
    }

    /**
     * The Administration section: three groups of entries, each gated on the
     * permission its route enforces rather than on a role.
     *
     * @return list<array{label: string, items: list<array{label: string, route: string, permission: string}>}>
     */
    public static function adminGroups(): array
    {
        return [
            [
                'label' => 'Access',
                'items' => [
                    ['label' => 'User Management', 'route' => 'admin.users.index', 'permission' => 'admin.users'],
                    ['label' => 'SSO', 'route' => 'admin.settings.sso', 'permission' => 'admin.sso'],
                ],
            ],
            [
                'label' => 'Configuration',
                'items' => [
                    ['label' => 'Metadata Builder', 'route' => 'admin.builder', 'permission' => 'admin.metadata'],
                    ['label' => 'Scoring Profiles', 'route' => 'admin.builder.scoring-profiles', 'permission' => 'admin.scoring'],
                    ['label' => 'Configuration Bundles', 'route' => 'admin.configuration', 'permission' => 'admin.configuration'],
                    ['label' => 'Settings', 'route' => 'admin.settings', 'permission' => 'admin.settings'],
                ],
            ],
            [
                'label' => 'Integration',
                'items' => [
                    ['label' => 'Webhooks', 'route' => 'admin.webhooks.index', 'permission' => 'webhook.view'],
                    ['label' => 'API Tokens', 'route' => 'admin.api-tokens.index', 'permission' => 'api.tokens'],
                    ['label' => 'Connectors', 'route' => 'admin.connectors.index', 'permission' => 'connector.view'],
                    ['label' => 'Job Runs', 'route' => 'admin.jobs.index', 'permission' => 'job.view'],
                ],
            ],
            [
                'label' => 'Platform',
                'items' => [
                    ['label' => 'License', 'route' => 'admin.license', 'permission' => 'license.manage'],
                    ['label' => 'Activity Log', 'route' => 'admin.activity-log', 'permission' => 'admin.activity_log'],
                ],
            ],
        ];
    }

    /**
     * Every leaf entry in the definition, flattened — the surface
     * NavigationPermissionGateTest walks.
     *
     * @return list<array{label: string, route: string, permission: string, feature?: string, section: string}>
     */
    public static function allItems(): array
    {
        $items = [];

        foreach (self::primary() as $entry) {
            $items[] = $entry + ['section' => 'primary'];
        }

        foreach (self::sections() as $section) {
            foreach ($section['items'] as $item) {
                $items[] = $item + ['section' => $section['key']];
            }
        }

        foreach (self::adminGroups() as $group) {
            foreach ($group['items'] as $item) {
                $items[] = $item + ['section' => 'administration'];
            }
        }

        return $items;
    }

    /**
     * The tree for one user: entries the user may open, with URLs resolved.
     * Sections with nothing visible inside them are omitted, so the sidebar
     * shows a person only the modules they can actually use.
     *
     * @return array{primary: list<array<string, mixed>>, sections: list<array<string, mixed>>, admin: array<string, mixed>|null}
     */
    public function for(?User $user): array
    {
        if ($user === null) {
            return ['primary' => [], 'sections' => [], 'admin' => null];
        }

        $this->legacyRcsa = app(RcsaCutover::class)->legacyState($user->organization_id);
        $this->kriChampion = null;

        $isChampionOnly = $user->hasRole(['risk-champion', 'risk-champions'])
            && ! $user->hasRole([
                'super-admin', 'chief-risk-officer', 'risk-manager', 'risk-owner',
                'risk-analyst', 'compliance-officer', 'loss-event-manager', 'issue-manager',
            ]);

        $primary = $isChampionOnly ? [] : array_values(array_filter(
            array_map(fn (array $item) => $this->resolve($item, $user), self::primary())
        ));

        $sections = [];

        foreach (self::sections() as $section) {
            if ($isChampionOnly && ! in_array($section['key'], ['kri_monitoring', 'workflows', 'rcsa', 'loss_events'], true)) {
                continue;
            }

            if (isset($section['feature']) && ! $this->featureEnabled($section['feature'])) {
                continue;
            }

            $items = array_values(array_filter(
                array_map(fn (array $item) => $this->resolve($item, $user), $section['items'])
            ));

            if ($items === []) {
                continue;
            }

            $sections[] = [
                'key' => $section['key'],
                'label' => $section['label'],
                'icon' => $section['icon'],
                'prefixes' => $section['prefixes'],
                'items' => $items,
            ];
        }

        $groups = [];

        if (! $isChampionOnly) {
            foreach (self::adminGroups() as $group) {
                $items = array_values(array_filter(
                    array_map(fn (array $item) => $this->resolve($item, $user), $group['items'])
                ));

                if ($items !== []) {
                    $groups[] = ['label' => $group['label'], 'items' => $items];
                }
            }
        }

        $admin = $groups === [] ? null : [
            'key' => 'administration',
            'label' => 'Administration',
            'icon' => 'admin_panel_settings',
            'prefixes' => ['/admin'],
            'groups' => $groups,
        ];

        return ['primary' => $primary, 'sections' => $sections, 'admin' => $admin];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>|null
     */
    private function resolve(array $item, User $user): ?array
    {
        // Belt and braces, as the Blade sidebar has for hq.index: permissions
        // are seeded independently of routes, so a tenant can hold a grant
        // for a surface that has been withdrawn, and route() would then throw
        // on every page of the site.
        if (! Route::has($item['route'])) {
            return null;
        }

        if (isset($item['feature']) && ! $this->featureEnabled($item['feature'])) {
            return null;
        }

        if (! $user->can($item['permission'])) {
            return null;
        }

        if (($item['requires'] ?? null) === 'kri_champion') {
            $this->kriChampion ??= app(KriDepartmentScope::class)->championUnitIdsFor($user) !== [];

            if (! $this->kriChampion) {
                return null;
            }
        }

        $label = $item['label'];

        if (($item['legacy'] ?? false) === true && $this->legacyRcsa['v2']) {
            // Cut over: the entry leaves the menu, the route stays reachable.
            if ($this->legacyRcsa['cutOver']) {
                return null;
            }

            $label = $item['legacy_label'] ?? $label;
        }

        return [
            'key' => $item['key'] ?? $item['route'],
            'label' => $label,
            'icon' => $item['icon'] ?? null,
            'route' => $item['route'],
            'url' => (string) parse_url(route($item['route']), PHP_URL_PATH),
            'permission' => $item['permission'],
            // True for every route since Phase 6.8 — there is no Blade page
            // left to need a full-page navigation. The layout still branches on
            // it; see App\Support\Migration\Ported for why both survive into
            // Phase 7 rather than being unpicked here.
            'inertia' => Ported::isRoute($item['route']),
        ];
    }

    private function featureEnabled(string $feature): bool
    {
        return filter_var(config("features.{$feature}", false), FILTER_VALIDATE_BOOLEAN);
    }
}
