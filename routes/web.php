<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\ConfigurationBuilderController;
use App\Http\Controllers\Admin\ConfigurationBundleController;
use App\Http\Controllers\Admin\ConnectorController;
use App\Http\Controllers\Admin\JobRunController;
use App\Http\Controllers\Admin\Metadata\LifecycleController;
use App\Http\Controllers\Admin\Metadata\ObjectAttributeController;
use App\Http\Controllers\Admin\Metadata\ObjectTypeController;
use App\Http\Controllers\Admin\Metadata\RelationshipTypeController;
use App\Http\Controllers\Admin\OrganizationSettingsController;
use App\Http\Controllers\Admin\ScoringProfileController;
use App\Http\Controllers\Admin\SsoSettingsController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\WebhookController;
use App\Http\Controllers\Auth\SsoController;
use App\Http\Controllers\Bcms\AarController as BcmsAarController;
use App\Http\Controllers\Bcms\AlertController as BcmsAlertController;
use App\Http\Controllers\Bcms\AlertTemplateController as BcmsAlertTemplateController;
use App\Http\Controllers\Bcms\BiaCampaignController as BcmsBiaCampaignController;
use App\Http\Controllers\Bcms\BiaController as BcmsBiaController;
use App\Http\Controllers\Bcms\BiaReportController as BcmsBiaReportController;
use App\Http\Controllers\Bcms\BoardPackController as BcmsBoardPackController;
use App\Http\Controllers\Bcms\CalendarController as BcmsCalendarController;
use App\Http\Controllers\Bcms\CallTreeController as BcmsCallTreeController;
use App\Http\Controllers\Bcms\CallTreeTestController as BcmsCallTreeTestController;
use App\Http\Controllers\Bcms\ComplianceController as BcmsComplianceController;
use App\Http\Controllers\Bcms\DependencyController as BcmsDependencyController;
use App\Http\Controllers\Bcms\DrSystemController as BcmsDrSystemController;
use App\Http\Controllers\Bcms\DrTestController as BcmsDrTestController;
use App\Http\Controllers\Bcms\EvidenceController as BcmsEvidenceController;
use App\Http\Controllers\Bcms\EvidencePackController as BcmsEvidencePackController;
use App\Http\Controllers\Bcms\ExecutionController as BcmsExecutionController;
use App\Http\Controllers\Bcms\ExerciseDefinitionController as BcmsExerciseDefinitionController;
use App\Http\Controllers\Bcms\ExerciseProgrammeController as BcmsExerciseProgrammeController;
use App\Http\Controllers\Bcms\FindingController as BcmsFindingController;
use App\Http\Controllers\Bcms\HomeController as BcmsHomeController;
use App\Http\Controllers\Bcms\IdentityController as BcmsIdentityController;
use App\Http\Controllers\Bcms\IdentitySyncController as BcmsIdentitySyncController;
use App\Http\Controllers\Bcms\IncidentController as BcmsIncidentController;
use App\Http\Controllers\Bcms\IncidentNotificationController as BcmsIncidentNotificationController;
use App\Http\Controllers\Bcms\IncidentReviewController as BcmsIncidentReviewController;
use App\Http\Controllers\Bcms\MyResilienceController as BcmsMyResilienceController;
use App\Http\Controllers\Bcms\OccurrenceController as BcmsOccurrenceController;
use App\Http\Controllers\Bcms\PlanController as BcmsPlanController;
use App\Http\Controllers\Bcms\PlanDocumentController as BcmsPlanDocumentController;
use App\Http\Controllers\Bcms\PolicyController as BcmsPolicyController;
use App\Http\Controllers\Bcms\ProcessController as BcmsProcessController;
use App\Http\Controllers\Bcms\ProgrammeController as BcmsProgrammeController;
use App\Http\Controllers\Bcms\ReadinessController as BcmsReadinessController;
use App\Http\Controllers\Bcms\ScoreController as BcmsScoreController;
use App\Http\Controllers\Bcms\SectionController as BcmsSectionController;
use App\Http\Controllers\Bcms\SettingsController as BcmsSettingsController;
use App\Http\Controllers\Bcms\StrategyController as BcmsStrategyController;
use App\Http\Controllers\Bcms\SupplierResilienceController as BcmsSupplierResilienceController;
use App\Http\Controllers\Bcms\TrainingController as BcmsTrainingController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProcessController;
use App\Http\Controllers\ProcessGroupController;
use App\Http\Controllers\Rcsa\ActionPlanController as RcsaActionPlanController;
use App\Http\Controllers\Rcsa\AssessmentController as RcsaAssessmentController;
use App\Http\Controllers\Rcsa\AuditController as RcsaAuditController;
use App\Http\Controllers\Rcsa\CycleController as RcsaCycleController;
use App\Http\Controllers\Rcsa\DashboardController as RcsaDashboardController;
use App\Http\Controllers\Rcsa\ExportController as RcsaExportController;
use App\Http\Controllers\Rcsa\ImportController as RcsaImportController;
use App\Http\Controllers\Rcsa\ModuleRootController as RcsaModuleRootController;
use App\Http\Controllers\Rcsa\ReviewController as RcsaReviewController;
use App\Http\Controllers\Rcsa\RoundTripController as RcsaRoundTripController;
use App\Http\Controllers\Rcsa\UniverseController as RcsaUniverseController;
use App\Http\Controllers\Risk\AiIntelligenceController;
use App\Http\Controllers\Risk\AiToolsController;
use App\Http\Controllers\Risk\AnalysisController;
use App\Http\Controllers\Risk\ApprovalController;
use App\Http\Controllers\Risk\CampaignController;
use App\Http\Controllers\Risk\ControlController;
use App\Http\Controllers\Risk\ControlTestController;
use App\Http\Controllers\Risk\DashboardBuilderController;
use App\Http\Controllers\Risk\DashboardController;
use App\Http\Controllers\Risk\DataImportController;
use App\Http\Controllers\Risk\DocumentRepositoryController;
use App\Http\Controllers\Risk\EmergingRiskController;
use App\Http\Controllers\Risk\ExportController;
use App\Http\Controllers\Risk\GlobalSearchController;
use App\Http\Controllers\Risk\GridController;
use App\Http\Controllers\Risk\HolidayController;
use App\Http\Controllers\Risk\HqController;
use App\Http\Controllers\Risk\IncidentController;
use App\Http\Controllers\Risk\IssueController;
use App\Http\Controllers\Risk\JobProgressController;
use App\Http\Controllers\Risk\KriController;
use App\Http\Controllers\Risk\KriDepartmentContactController;
use App\Http\Controllers\Risk\KriDepartmentController;
use App\Http\Controllers\Risk\KriMyReturnController;
use App\Http\Controllers\Risk\KriReturnController;
use App\Http\Controllers\Risk\LossEventController;
use App\Http\Controllers\Risk\LossEventReturnController;
use App\Http\Controllers\Risk\MyResponsibilitiesController;
use App\Http\Controllers\Risk\MyTaskController;
use App\Http\Controllers\Risk\PeriodController;
use App\Http\Controllers\Risk\QuantificationController;
use App\Http\Controllers\Risk\QuestionnaireController;
use App\Http\Controllers\Risk\RcsaController;
use App\Http\Controllers\Risk\RegulatoryComplianceController;
use App\Http\Controllers\Risk\ReportController;
use App\Http\Controllers\Risk\RiskAppetiteController;
use App\Http\Controllers\Risk\RiskAssessmentController;
use App\Http\Controllers\Risk\RiskRegisterController;
use App\Http\Controllers\Risk\ScopingController;
use App\Http\Controllers\Risk\ThresholdController;
use App\Http\Controllers\Risk\TreatmentPlanController;
use App\Http\Controllers\Risk\WidgetController;
use App\Http\Controllers\Risk\WorkflowController;
use App\Http\Controllers\RiskLibraryController;
use App\Http\Controllers\Sm\ScenarioActionController as SmScenarioActionController;
use App\Http\Controllers\Sm\ScenarioController as SmScenarioController;
use App\Http\Controllers\Sm\ScenarioGovernanceController as SmScenarioGovernanceController;
use App\Http\Controllers\Tprm\AccessController as TprmAccessController;
use App\Http\Controllers\Tprm\AiSettingsController as TprmAiSettingsController;
use App\Http\Controllers\Tprm\AiUsageController as TprmAiUsageController;
use App\Http\Controllers\Tprm\AssessmentController as TprmAssessmentController;
use App\Http\Controllers\Tprm\ClauseLibraryController as TprmClauseLibraryController;
use App\Http\Controllers\Tprm\ConcentrationController as TprmConcentrationController;
use App\Http\Controllers\Tprm\ContractController as TprmContractController;
use App\Http\Controllers\Tprm\DocumentController as TprmDocumentController;
use App\Http\Controllers\Tprm\DueDiligenceController as TprmDueDiligenceController;
use App\Http\Controllers\Tprm\EngagementController as TprmEngagementController;
use App\Http\Controllers\Tprm\ExitReadinessController as TprmExitReadinessController;
use App\Http\Controllers\Tprm\FindingController as TprmFindingController;
use App\Http\Controllers\Tprm\ImportController as TprmImportController;
use App\Http\Controllers\Tprm\IncidentController as TprmIncidentController;
use App\Http\Controllers\Tprm\IntakeController as TprmIntakeController;
use App\Http\Controllers\Tprm\MonitoringController as TprmMonitoringController;
use App\Http\Controllers\Tprm\ObligationController as TprmObligationController;
use App\Http\Controllers\Tprm\OverviewController as TprmOverviewController;
use App\Http\Controllers\Tprm\PciMatrixController as TprmPciMatrixController;
use App\Http\Controllers\Tprm\ProgrammeSettingsController as TprmProgrammeSettingsController;
use App\Http\Controllers\Tprm\QuestionnaireController as TprmQuestionnaireController;
use App\Http\Controllers\Tprm\Reports\BoardPackController as TprmBoardPackController;
use App\Http\Controllers\Tprm\Reports\CbnRegisterController as TprmCbnRegisterController;
use App\Http\Controllers\Tprm\Reports\DoraRegisterController as TprmDoraRegisterController;
use App\Http\Controllers\Tprm\Reports\MaturityController as TprmMaturityController;
use App\Http\Controllers\Tprm\Reports\NdpaCarPackController as TprmNdpaCarPackController;
use App\Http\Controllers\Tprm\Reports\OperationalReportController as TprmOperationalReportController;
use App\Http\Controllers\Tprm\Reports\PciPackController as TprmPciPackController;
use App\Http\Controllers\Tprm\Reports\ReportScheduleController as TprmReportScheduleController;
use App\Http\Controllers\Tprm\RulesetController as TprmRulesetController;
use App\Http\Controllers\Tprm\ScreeningController as TprmScreeningController;
use App\Http\Controllers\Tprm\SlaController as TprmSlaController;
use App\Http\Controllers\Tprm\ThirdPartyController as TprmThirdPartyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authorization
|--------------------------------------------------------------------------
|
| Every route below carries a `permission:` guard. RouteAuthorizationTest
| enumerates the router and fails the build if one does not — the only
| exemptions are the unauthenticated auth flow and per-user account security
| (MFA enrolment), which cannot be gated on a permission without locking users
| out of the very control they are being asked to enable.
|
| The resource routes are written out verb by verb on purpose. Route::resource
| applies one middleware stack to all seven actions, which would have meant
| granting delete rights to anyone who can view.
|
*/

// WP-08: the landing page is role-shaped. Risk professionals land on the
// command centre; everyone else lands on their own queue — the first-line
// adoption surface. Guests fall through to the login redirect as before.
Route::get('/', function () {
    $user = auth()->user();

    if ($user !== null && $user->hasRole(['risk-champion', 'risk-champions']) && ! $user->hasRole(['super-admin', 'risk-manager', 'chief-risk-officer'])) {
        return redirect()->route('risk.kri.dashboard');
    }

    if ($user === null || $user->can('risk.view')) {
        return redirect('/risk/dashboard');
    }

    return redirect()->route('my.index');
});

/* ---------------------------------------------------------------------- */
/*  Authentication (public) */
/* ---------------------------------------------------------------------- */

// Migration Phase 1: sign-in, sign-out, password reset, MFA and the profile
// live in routes/auth.php (Breeze-shaped controllers, Inertia pages). Route
// names are unchanged; the limiters they reference are registered in
// `AppServiceProvider::registerAuthRateLimiters()`.
require __DIR__.'/auth.php';

/* ---------------------------------------------------------------------- */
/*  Single sign-on (public: the whole point is that the user is not yet */
/*  authenticated here) */
/* ---------------------------------------------------------------------- */

// {slug} selects the client organization, because none of this can rely on an
// authenticated user to tell us which tenant we are federating with.
// Discovery answers "is this domain federated", which is information about a
// customer. The limiter keeps that answer from being enumerated in bulk.
Route::post('auth/sso/discover', [SsoController::class, 'discover'])
    ->middleware('throttle:sso-discover')->name('sso.discover');
Route::get('auth/sso/{slug}', [SsoController::class, 'redirect'])->name('sso.redirect');
Route::get('auth/sso/{slug}/callback', [SsoController::class, 'callback'])->name('sso.callback');
Route::get('auth/sso/{slug}/metadata', [SsoController::class, 'metadata'])->name('sso.metadata');

// The IdP posts the assertion from the user's browser, so there is no session
// CSRF token to present. The signed assertion is the authentication.
Route::post('auth/sso/{slug}/acs', [SsoController::class, 'acs'])
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class])
    ->name('sso.acs');

/* ---------------------------------------------------------------------- */
/*  Account self-service (authenticated, deliberately not permission-gated) */
/* ---------------------------------------------------------------------- */

Route::middleware(['auth'])->group(function () {
    Route::middleware('permission:notification.view')->group(function () {
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::get('notifications/{id}/read', [NotificationController::class, 'read'])->name('notifications.read');
        // Polled by the React topbar bell every 30 s (migration Phase 1).
        Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    });
});

/* ---------------------------------------------------------------------- */
/*  WP-08 — Business HQ, My Responsibilities, global search */
/* ---------------------------------------------------------------------- */

/*
 | Business HQ (/hq) and the dashboard builder (/risk/dashboards).
 |
 | These were retired in 559b74b because the org-tree page rendered
 | "No dashboard published for Enterprise" on most nodes. That was never a
 | judgement about the surfaces — it was a seeding bug three layers down:
 | dashboards.organization_id was NOT NULL and WidgetDashboardSeeder only ran
 | its dashboard half for the demo bank, so every other tenant had zero rows
 | in the table and DashboardResolver correctly returned null every time.
 |
 | WP-12 fixes the cause (system dashboards, see the 2026_08_20_140000
 | migration) and restores the routes. A node with no dashboard composed for
 | its type now falls through to the published system default, so the empty
 | state in hq/show.blade.php is reachable only if someone unpublishes
 | everything on purpose.
 */
Route::middleware(['auth'])->group(function () {
    Route::get('hq', [HqController::class, 'index'])
        ->middleware('permission:hq.view')->name('hq.index');
    Route::get('hq/{object}', [HqController::class, 'show'])
        ->middleware('permission:hq.view')->name('hq.show');

    // Migration Phase 2: one widget's payload on demand (refresh, register
    // search and paging) and its CSV export. dashboard.view is the platform's
    // "may use this application" grant; the engine's own source gate decides
    // per widget what the viewer may actually see.
    Route::middleware('permission:dashboard.view')->group(function () {
        Route::get('risk/widgets/{widget}/payload', [WidgetController::class, 'payload'])->name('risk.widgets.payload');
        Route::get('risk/widgets/{widget}/export', [WidgetController::class, 'export'])->name('risk.widgets.export');
    });

    Route::middleware('permission:dashboard.manage')->group(function () {
        Route::get('risk/dashboards', [DashboardBuilderController::class, 'index'])
            ->name('risk.dashboards.index');
        Route::get('risk/dashboards/create', [DashboardBuilderController::class, 'create'])
            ->name('risk.dashboards.create');
        Route::get('risk/dashboards/{dashboard}/edit', [DashboardBuilderController::class, 'edit'])
            ->name('risk.dashboards.edit');

        // Migration Phase 2: the builder's actions (formerly the Livewire
        // DashboardBuilder component's methods). Every one edits the DRAFT;
        // publish copies it over the live layout.
        Route::patch('risk/dashboards/{dashboard}', [DashboardBuilderController::class, 'update'])->name('risk.dashboards.update');
        Route::post('risk/dashboards/{dashboard}/layout', [DashboardBuilderController::class, 'updateLayout'])->name('risk.dashboards.layout');
        Route::post('risk/dashboards/{dashboard}/tabs', [DashboardBuilderController::class, 'storeTab'])->name('risk.dashboards.tabs.store');
        Route::patch('risk/dashboards/{dashboard}/tabs/{tab}', [DashboardBuilderController::class, 'updateTab'])->name('risk.dashboards.tabs.update');
        Route::delete('risk/dashboards/{dashboard}/tabs/{tab}', [DashboardBuilderController::class, 'destroyTab'])->name('risk.dashboards.tabs.destroy');
        Route::post('risk/dashboards/{dashboard}/tabs/{tab}/widgets', [DashboardBuilderController::class, 'storeWidget'])->name('risk.dashboards.widgets.store');
        Route::patch('risk/dashboards/{dashboard}/tabs/{tab}/widgets/{position}', [DashboardBuilderController::class, 'updateWidget'])->name('risk.dashboards.widgets.update');
        Route::delete('risk/dashboards/{dashboard}/tabs/{tab}/widgets/{position}', [DashboardBuilderController::class, 'destroyWidget'])->name('risk.dashboards.widgets.destroy');
        Route::post('risk/dashboards/{dashboard}/publish', [DashboardBuilderController::class, 'publish'])->name('risk.dashboards.publish');
        Route::post('risk/dashboards/{dashboard}/unpublish', [DashboardBuilderController::class, 'unpublish'])->name('risk.dashboards.unpublish');
        Route::post('risk/dashboards/{dashboard}/discard', [DashboardBuilderController::class, 'discard'])->name('risk.dashboards.discard');
        Route::post('risk/dashboards/{dashboard}/duplicate', [DashboardBuilderController::class, 'duplicate'])->name('risk.dashboards.duplicate');
    });

    // Migration Phase 2: the session-authenticated twin of api/v1/jobs/{jobRun}
    // for the SPA's useJobProgress hook. Same grant as the jobs screen.
    Route::get('risk/jobs/{jobRun}/progress', [JobProgressController::class, 'show'])
        ->middleware('permission:job.view')->name('risk.jobs.progress');
});

Route::middleware(['auth'])->group(function () {
    // The personal work queue — the adoption surface. Supersedes
    // risk/my-tasks as the landing page; that route stays for deep links.
    Route::get('my', [MyResponsibilitiesController::class, 'index'])
        ->middleware('permission:my.view')->name('my.index');

    // Migration Phase 2: the shared data grid's endpoints. `view-grid`
    // resolves the named definition's own permission (AppServiceProvider);
    // GridController re-checks edit / bulk permissions per action.
    Route::prefix('risk/grids/{grid}')->middleware('can:view-grid,grid')->group(function () {
        Route::get('/', [GridController::class, 'show'])->name('risk.grids.show');
        Route::post('cell', [GridController::class, 'cell'])->name('risk.grids.cell');
        Route::post('bulk/{action}', [GridController::class, 'bulk'])->name('risk.grids.bulk');
        Route::post('views', [GridController::class, 'storeView'])->name('risk.grids.views.store');
        Route::delete('views/{view}', [GridController::class, 'destroyView'])->name('risk.grids.views.destroy');
        Route::get('export/{format}', [GridController::class, 'export'])->name('risk.grids.export');
    });
    // Global search: type-ahead JSON and the full results page.
    Route::get('search', [GlobalSearchController::class, 'index'])
        ->middleware('permission:search.view')->name('search.index');
    Route::get('search/suggest', [GlobalSearchController::class, 'suggest'])
        ->middleware('permission:search.view')->name('search.suggest');
});

/* ---------------------------------------------------------------------- */
/*  Admin */
/* ---------------------------------------------------------------------- */

Route::prefix('admin')->middleware(['auth'])->group(function () {
    Route::middleware('permission:admin.users')->group(function () {
        Route::get('users', [UserManagementController::class, 'index'])->name('admin.users.index');
        Route::get('users/create', [UserManagementController::class, 'create'])->name('admin.users.create');
        Route::post('users', [UserManagementController::class, 'store'])->name('admin.users.store');
        Route::get('users/{user}', [UserManagementController::class, 'show'])->name('admin.users.show');
        Route::get('users/{user}/edit', [UserManagementController::class, 'edit'])->name('admin.users.edit');
        Route::match(['put', 'patch'], 'users/{user}', [UserManagementController::class, 'update'])->name('admin.users.update');
        Route::delete('users/{user}', [UserManagementController::class, 'destroy'])->name('admin.users.destroy');
        Route::patch('users/{user}/toggle-active', [UserManagementController::class, 'toggleActive'])->name('admin.users.toggle-active');
        Route::post('users/{user}/reset-password', [UserManagementController::class, 'resetPassword'])->name('admin.users.reset-password');
    });

    Route::middleware('permission:admin.settings')->group(function () {
        Route::get('settings', [OrganizationSettingsController::class, 'index'])->name('admin.settings');
        Route::put('settings/profile', [OrganizationSettingsController::class, 'updateProfile'])->name('admin.settings.profile');
        Route::put('settings/risk', [OrganizationSettingsController::class, 'updateRiskSettings'])->name('admin.settings.risk');
        // Phase 6.2 replaces `settings/thresholds` and `settings/notifications`.
        // Between them those two wrote ten keys that nothing on the platform
        // ever read; this one writes the settings that have consumers.
        Route::put('settings/organization', [OrganizationSettingsController::class, 'updateSettings'])->name('admin.settings.organization');
    });

    // Single sign-on: the client configures their own identity provider here.
    Route::middleware('permission:admin.sso')->group(function () {
        Route::get('settings/sso', [SsoSettingsController::class, 'edit'])->name('admin.settings.sso');
        Route::put('settings/sso', [SsoSettingsController::class, 'update'])->name('admin.settings.sso.update');
    });

    // Migration Phase 0: the ThirdLine licensing client. license.manage is a
    // super-admin grant — activating, deactivating or re-binding the licence
    // is a platform act, not an organisation setting.
    Route::middleware('permission:license.manage')->group(function () {
        Route::get('settings/license', [LicenseController::class, 'index'])->name('admin.license');

        // Each of these reaches the LicensingServer; see the license-activate
        // limiter in `AppServiceProvider::registerAuthRateLimiters()`.
        Route::middleware('throttle:license-activate')->group(function () {
            Route::post('settings/license/activate', [LicenseController::class, 'activate'])->name('admin.license.activate');
            Route::post('settings/license/offline-activate', [LicenseController::class, 'offlineActivate'])->name('admin.license.offline-activate');
            Route::post('settings/license/sync', [LicenseController::class, 'syncHeartbeat'])->name('admin.license.sync');
        });

        Route::post('settings/license/generate-fingerprint', [LicenseController::class, 'generateFingerprint'])->name('admin.license.generate-fingerprint');
        Route::post('settings/license/deactivate', [LicenseController::class, 'deactivate'])->name('admin.license.deactivate');
    });

    // Application activity audit log.
    Route::middleware('permission:admin.activity_log')->group(function () {
        Route::get('activity-log', [ActivityLogController::class, 'index'])->name('admin.activity-log');
        Route::get('activity-log/export/csv', [\App\Http\Controllers\Risk\AuditExportController::class, 'exportActivityLog'])
            ->name('admin.activity-log.export.csv');
    });

    /* ------------------------------------------------------------------ */
    /*  WP-05 — the configuration builder */
    /* ------------------------------------------------------------------ */

    // Object types, their fields, their edges and their state machines.
    // Behind its own permission rather than admin.settings: these change the
    // shape of every record in the tenant, not a preference.
    Route::middleware('permission:admin.metadata')->group(function () {
        Route::get('builder', [ConfigurationBuilderController::class, 'index'])->name('admin.builder');

        // Phase 6.3 — the four Livewire builders became pages with ordinary
        // write routes. The GET names are unchanged, because the sidebar, the
        // parity checklist and AdminNavigationTest all name them.
        Route::get('builder/object-types', [ObjectTypeController::class, 'index'])->name('admin.builder.object-types');
        Route::post('builder/object-types', [ObjectTypeController::class, 'store'])->name('admin.builder.object-types.store');
        Route::put('builder/object-types/{objectType}', [ObjectTypeController::class, 'update'])->name('admin.builder.object-types.update');
        Route::delete('builder/object-types/{objectType}', [ObjectTypeController::class, 'destroy'])->name('admin.builder.object-types.destroy');

        Route::get('builder/object-types/{objectType}/attributes', [ObjectAttributeController::class, 'index'])->name('admin.builder.attributes');
        Route::get('builder/object-types/{objectType}/attributes/{attribute}/impact', [ObjectAttributeController::class, 'impact'])->name('admin.builder.attributes.impact');
        Route::post('builder/object-types/{objectType}/attributes', [ObjectAttributeController::class, 'store'])->name('admin.builder.attributes.store');
        Route::put('builder/object-types/{objectType}/attributes/{attribute}', [ObjectAttributeController::class, 'update'])->name('admin.builder.attributes.update');
        Route::delete('builder/object-types/{objectType}/attributes/{attribute}', [ObjectAttributeController::class, 'destroy'])->name('admin.builder.attributes.destroy');

        Route::get('builder/relationship-types', [RelationshipTypeController::class, 'index'])->name('admin.builder.relationship-types');
        Route::post('builder/relationship-types', [RelationshipTypeController::class, 'store'])->name('admin.builder.relationship-types.store');
        Route::put('builder/relationship-types/{relationshipType}', [RelationshipTypeController::class, 'update'])->name('admin.builder.relationship-types.update');
        Route::delete('builder/relationship-types/{relationshipType}', [RelationshipTypeController::class, 'destroy'])->name('admin.builder.relationship-types.destroy');

        Route::get('builder/lifecycles', [LifecycleController::class, 'index'])->name('admin.builder.lifecycles');
        Route::post('builder/lifecycles', [LifecycleController::class, 'store'])->name('admin.builder.lifecycles.store');
        Route::put('builder/lifecycles/{lifecycle}', [LifecycleController::class, 'update'])->name('admin.builder.lifecycles.update');
        Route::delete('builder/lifecycles/{lifecycle}', [LifecycleController::class, 'destroy'])->name('admin.builder.lifecycles.destroy');
    });

    // Redefining what Critical means re-rates the whole register, so it is
    // grantable separately from the rest of the builder.
    Route::middleware('permission:admin.scoring')->group(function () {
        Route::get('builder/scoring-profiles', [ScoringProfileController::class, 'index'])->name('admin.builder.scoring-profiles');
        Route::get('builder/scoring-profiles/create', [ScoringProfileController::class, 'create'])->name('admin.scoring-profiles.create');
        Route::get('builder/scoring-profiles/{scoringProfile}/edit', [ScoringProfileController::class, 'edit'])->name('admin.scoring-profiles.edit');
        Route::post('builder/scoring-profiles', [ScoringProfileController::class, 'store'])->name('admin.scoring-profiles.store');
        Route::put('builder/scoring-profiles/{scoringProfile}', [ScoringProfileController::class, 'update'])->name('admin.scoring-profiles.update');
        Route::delete('builder/scoring-profiles/{scoringProfile}', [ScoringProfileController::class, 'destroy'])->name('admin.scoring-profiles.destroy');

        // Asked while the operator is still typing: whether the residual
        // formula evaluates, and how many risks the bands would move.
        Route::post('builder/scoring-profiles/validate-formula', [ScoringProfileController::class, 'validateFormula'])->name('admin.scoring-profiles.validate-formula');
        Route::post('builder/scoring-profiles/preview', [ScoringProfileController::class, 'preview'])->name('admin.scoring-profiles.preview');
    });

    // Configuration bundles: export, diff, import, rollback. The narrowest
    // grant in the product — an import rewrites the tenant's definition set.
    Route::middleware('permission:admin.configuration')->group(function () {
        Route::get('configuration', [ConfigurationBundleController::class, 'index'])->name('admin.configuration');
        Route::post('configuration/export', [ConfigurationBundleController::class, 'export'])->name('admin.configuration.export');
        Route::get('configuration/{bundle}/download', [ConfigurationBundleController::class, 'download'])->name('admin.configuration.download');
        Route::post('configuration/diff', [ConfigurationBundleController::class, 'diff'])->name('admin.configuration.diff');
        Route::post('configuration/{bundle}/apply', [ConfigurationBundleController::class, 'apply'])->name('admin.configuration.apply');
        Route::post('configuration/applications/{application}/rollback', [ConfigurationBundleController::class, 'rollback'])->name('admin.configuration.rollback');
    });

    /* ------------------------------------------------------------------ */
    /*  WP-07 — the integration surface */
    /* ------------------------------------------------------------------ */

    // Webhooks. Viewing the delivery log and creating a subscription are
    // separate grants: a delivery body carries risk data, and creating a
    // subscription sends that data to an external URL — which is an
    // integration decision, not a preference.
    Route::middleware('permission:webhook.view')->group(function () {
        Route::get('webhooks', [WebhookController::class, 'index'])->name('admin.webhooks.index');
        Route::get('webhooks/{webhook}/deliveries', [WebhookController::class, 'deliveries'])->name('admin.webhooks.deliveries');
    });

    Route::middleware('permission:webhook.manage')->group(function () {
        Route::post('webhooks', [WebhookController::class, 'store'])->name('admin.webhooks.store');
        Route::match(['put', 'patch'], 'webhooks/{webhook}', [WebhookController::class, 'update'])->name('admin.webhooks.update');
        Route::delete('webhooks/{webhook}', [WebhookController::class, 'destroy'])->name('admin.webhooks.destroy');
        Route::post('webhooks/{webhook}/rotate-secret', [WebhookController::class, 'rotateSecret'])->name('admin.webhooks.rotate-secret');
        Route::post('webhooks/{webhook}/test', [WebhookController::class, 'test'])->name('admin.webhooks.test');
        Route::post('webhook-deliveries/{delivery}/replay', [WebhookController::class, 'replay'])->name('admin.webhooks.replay');
    });

    // API tokens. Issuing one for yourself is universal (a token can never
    // exceed its owner's permissions); issuing a machine token, or revoking
    // somebody else's, is not.
    Route::middleware('permission:api.tokens')->group(function () {
        Route::get('api-tokens', [ApiTokenController::class, 'index'])->name('admin.api-tokens.index');
        Route::post('api-tokens', [ApiTokenController::class, 'store'])->name('admin.api-tokens.store');
        Route::delete('api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('admin.api-tokens.destroy');
    });

    // Connectors: scheduled pulls into the measure engine, holding encrypted
    // credentials for the systems they read.
    Route::middleware('permission:connector.view')->group(function () {
        Route::get('connectors', [ConnectorController::class, 'index'])->name('admin.connectors.index');
        Route::get('connectors/{connector}', [ConnectorController::class, 'show'])->name('admin.connectors.show');
    });

    Route::middleware('permission:connector.manage')->group(function () {
        Route::post('connectors', [ConnectorController::class, 'store'])->name('admin.connectors.store');
        Route::match(['put', 'patch'], 'connectors/{connector}', [ConnectorController::class, 'update'])->name('admin.connectors.update');
        Route::delete('connectors/{connector}', [ConnectorController::class, 'destroy'])->name('admin.connectors.destroy');
        Route::post('connectors/{connector}/test', [ConnectorController::class, 'test'])->name('admin.connectors.test');
    });

    Route::middleware('permission:connector.run')->group(function () {
        Route::post('connectors/{connector}/run', [ConnectorController::class, 'run'])->name('admin.connectors.run');
    });

    // Background jobs raised by this user. A job you started is yours to watch
    // and to stop.
    Route::middleware('permission:job.view')->group(function () {
        Route::get('jobs', [JobRunController::class, 'index'])->name('admin.jobs.index');
        Route::post('jobs/{jobRun}/cancel', [JobRunController::class, 'cancel'])->name('admin.jobs.cancel');
    });
});

Route::prefix('risk')->middleware(['auth'])->group(function () {
    // Dashboard
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('permission:dashboard.view')->name('risk.dashboard');

    /* ------------------------------------------------------------------ */
    /*  Scoping / Entity Management */
    /* ------------------------------------------------------------------ */
    Route::get('scoping/dashboard', [ScopingController::class, 'dashboard'])
        ->middleware('permission:entity.view')->name('risk.scoping.dashboard');
    Route::get('scoping', [ScopingController::class, 'index'])
        ->middleware('permission:entity.view')->name('risk.scoping.index');
    Route::get('scoping/create', [ScopingController::class, 'create'])
        ->middleware('permission:entity.create')->name('risk.scoping.create');
    Route::post('scoping', [ScopingController::class, 'store'])
        ->middleware('permission:entity.create')->name('risk.scoping.store');
    Route::get('scoping/{scoping}', [ScopingController::class, 'show'])
        ->middleware('permission:entity.view')->name('risk.scoping.show');
    Route::get('scoping/{scoping}/edit', [ScopingController::class, 'edit'])
        ->middleware('permission:entity.edit')->name('risk.scoping.edit');
    Route::match(['put', 'patch'], 'scoping/{scoping}', [ScopingController::class, 'update'])
        ->middleware('permission:entity.edit')->name('risk.scoping.update');
    Route::delete('scoping/{scoping}', [ScopingController::class, 'destroy'])
        ->middleware('permission:entity.delete')->name('risk.scoping.destroy');
    Route::post('scoping/{scoping}/risks/attach-from-library', [ScopingController::class, 'attachLibraryRisks'])
        ->middleware('permission:risk.create')->name('risk.scoping.attach-library-risks');
    Route::get('scoping/{scoping}/processes/attachable', [ScopingController::class, 'attachableProcesses'])
        ->middleware('permission:process.view')->name('risk.scoping.attachable-processes');
    Route::post('scoping/{scoping}/processes/attach', [ScopingController::class, 'attachProcess'])
        ->middleware('permission:process.update')->name('risk.scoping.attach-process');
    Route::post('scoping/{scoping}/processes', [ScopingController::class, 'storeProcess'])
        ->middleware('permission:process.create')->name('risk.scoping.store-process');
    Route::delete('scoping/{scoping}/processes/{process}', [ScopingController::class, 'detachProcess'])
        ->middleware('permission:process.update')->name('risk.scoping.detach-process');

    /* ------------------------------------------------------------------ */
    /*  Risk Register */
    /* ------------------------------------------------------------------ */
    Route::post('register/{register}/map-control', [RiskRegisterController::class, 'mapControl'])
        ->middleware('permission:risk.edit')->name('risk.register.map-control');
    Route::post('register/{register}/map-process', [RiskRegisterController::class, 'mapProcess'])
        ->middleware('permission:risk.edit')->name('risk.register.map-process');
    Route::delete('register/{register}/unlink-process/{process}', [RiskRegisterController::class, 'unlinkProcess'])
        ->middleware('permission:risk.edit')->name('risk.register.unlink-process');
    Route::get('register', [RiskRegisterController::class, 'index'])
        ->middleware('permission:risk.view')->name('risk.register.index');
    Route::get('register/aggregation', [RiskRegisterController::class, 'aggregation'])
        ->middleware('permission:risk.view')->name('risk.register.aggregation');
    Route::get('register/create', [RiskRegisterController::class, 'create'])
        ->middleware('permission:risk.create')->name('risk.register.create');
    Route::post('register', [RiskRegisterController::class, 'store'])
        ->middleware('permission:risk.create')->name('risk.register.store');
    Route::get('register/{register}', [RiskRegisterController::class, 'show'])
        ->middleware('permission:risk.view')->name('risk.register.show');
    Route::get('register/{register}/edit', [RiskRegisterController::class, 'edit'])
        ->middleware('permission:risk.edit')->name('risk.register.edit');
    Route::match(['put', 'patch'], 'register/{register}', [RiskRegisterController::class, 'update'])
        ->middleware('permission:risk.edit')->name('risk.register.update');
    Route::delete('register/{register}', [RiskRegisterController::class, 'destroy'])
        ->middleware('permission:risk.delete')->name('risk.register.destroy');
    // Migration Phase 3.2: the Attributes tab. The Blade page edited the
    // tenant-configured fields through a Livewire component that saved itself;
    // the Inertia page posts them here, validated by rules derived from the
    // same attribute definitions.
    Route::patch('register/{register}/attributes', [RiskRegisterController::class, 'updateAttributes'])
        ->middleware('permission:risk.edit')->name('risk.register.attributes');
    Route::post('register/{register}/library-update', [RiskRegisterController::class, 'reviewLibraryUpdate'])
        ->middleware('permission:risk.edit')->name('risk.register.library-update');
    // Phase 6 — Governed Mapping & Recommendation Engine + Shared Evidence & Audit Export
    Route::get('register/{register}/recommendations', [RiskRegisterController::class, 'recommendations'])
        ->middleware('permission:risk.view')->name('risk.register.recommendations.index');
    Route::post('register/{register}/recommendations/decide', [RiskRegisterController::class, 'decideRecommendation'])
        ->middleware('permission:risk.edit')->name('risk.register.recommendations.decide');
    Route::get('audit-trail/export/csv', [\App\Http\Controllers\Risk\AuditExportController::class, 'exportRiskAuditTrail'])
        ->middleware('permission:risk.view')->name('risk.audit-trail.export.csv');
    Route::post('evidence/{type}/{id}', [\App\Http\Controllers\Risk\ErmEvidenceController::class, 'store'])
        ->middleware('permission:risk.edit')->name('risk.evidence.store');
    Route::get('evidence/{evidence}/download', [\App\Http\Controllers\Risk\ErmEvidenceController::class, 'download'])
        ->middleware('permission:risk.view')->name('risk.evidence.download');
    Route::delete('evidence/{evidence}', [\App\Http\Controllers\Risk\ErmEvidenceController::class, 'destroy'])
        ->middleware('permission:risk.edit')->name('risk.evidence.destroy');

    /* ------------------------------------------------------------------ */
    /*  Risk Library (ADR 0028 Phase 1 — no DELETE route) */
    /* ------------------------------------------------------------------ */
    Route::get('library', [RiskLibraryController::class, 'index'])
        ->middleware('permission:risk_library.view')->name('risk.library.index');
    Route::get('library/create', [RiskLibraryController::class, 'create'])
        ->middleware('permission:risk_library.create')->name('risk.library.create');
    Route::post('library', [RiskLibraryController::class, 'store'])
        ->middleware('permission:risk_library.create')->name('risk.library.store');
    Route::get('library/duplicates', [RiskLibraryController::class, 'duplicates'])
        ->middleware('permission:risk_library.view')->name('risk.library.duplicates');
    Route::get('library/picker-options', [RiskLibraryController::class, 'pickerOptions'])
        ->middleware('permission:risk_library.view')->name('risk.library.picker-options');
    Route::get('library/export', [RiskLibraryController::class, 'export'])
        ->middleware('permission:risk_library.view')->name('risk.library.export');
    Route::get('library/export/csv', [RiskLibraryController::class, 'exportCsv'])
        ->middleware('permission:risk_library.view')->name('risk.library.export.csv');
    Route::get('library/export/pdf', [RiskLibraryController::class, 'exportPdf'])
        ->middleware('permission:risk_library.view')->name('risk.library.export.pdf');
    Route::post('library/bulk-apply/preview', [RiskLibraryController::class, 'previewBulkApply'])
        ->middleware('permission:risk.create')->name('risk.library.bulk-apply.preview');
    Route::post('library/bulk-apply', [RiskLibraryController::class, 'bulkApply'])
        ->middleware('permission:risk.create')->name('risk.library.bulk-apply');
    Route::get('library/{item}', [RiskLibraryController::class, 'show'])
        ->middleware('permission:risk_library.view')->name('risk.library.show');
    Route::get('library/{item}/edit', [RiskLibraryController::class, 'edit'])
        ->middleware('permission:risk_library.update')->name('risk.library.edit');
    Route::match(['put', 'patch'], 'library/{item}', [RiskLibraryController::class, 'update'])
        ->middleware('permission:risk_library.update')->name('risk.library.update');
    Route::post('library/{item}/retire', [RiskLibraryController::class, 'retire'])
        ->middleware('permission:risk_library.retire')->name('risk.library.retire');
    Route::post('library/{item}/reactivate', [RiskLibraryController::class, 'reactivate'])
        ->middleware('permission:risk_library.retire')->name('risk.library.reactivate');
    Route::get('library/{item}/export-pdf', [RiskLibraryController::class, 'exportItemPdf'])
        ->middleware('permission:risk_library.view')->name('risk.library.export-item');

    /* ------------------------------------------------------------------ */
    /*  Process Module & Process Groups (ADR 0028 Phase 2) */
    /* ------------------------------------------------------------------ */
    Route::get('processes/dashboard', [ProcessController::class, 'dashboard'])
        ->middleware('permission:process.view')->name('risk.processes.dashboard');
    Route::get('processes', [ProcessController::class, 'index'])
        ->middleware('permission:process.view')->name('risk.processes.index');
    Route::get('processes/create', [ProcessController::class, 'create'])
        ->middleware('permission:process.create')->name('risk.processes.create');
    Route::post('processes', [ProcessController::class, 'store'])
        ->middleware('permission:process.create')->name('risk.processes.store');
    Route::get('processes/export', [ProcessController::class, 'export'])
        ->middleware('permission:process.view')->name('risk.processes.export');
    Route::get('processes/export/csv', [ProcessController::class, 'exportCsv'])
        ->middleware('permission:process.view')->name('risk.processes.export.csv');
    Route::get('processes/export/pdf', [ProcessController::class, 'exportPdf'])
        ->middleware('permission:process.view')->name('risk.processes.export.pdf');
    Route::get('processes/{process}', [ProcessController::class, 'show'])
        ->middleware('permission:process.view')->name('risk.processes.show');
    Route::get('processes/{process}/edit', [ProcessController::class, 'edit'])
        ->middleware('permission:process.update')->name('risk.processes.edit');
    Route::match(['put', 'patch'], 'processes/{process}', [ProcessController::class, 'update'])
        ->middleware('permission:process.update')->name('risk.processes.update');
    Route::post('processes/{process}/toggle-active', [ProcessController::class, 'toggleActive'])
        ->middleware('permission:process.update')->name('risk.processes.toggle-active');
    Route::post('processes/{process}/activities', [ProcessController::class, 'storeActivity'])
        ->middleware('permission:process.update')->name('risk.processes.activities.store');
    Route::match(['put', 'patch'], 'processes/{process}/activities/{activity}', [ProcessController::class, 'updateActivity'])
        ->middleware('permission:process.update')->name('risk.processes.activities.update');
    Route::delete('processes/{process}/activities/{activity}', [ProcessController::class, 'destroyActivity'])
        ->middleware('permission:process.update')->name('risk.processes.activities.destroy');
    Route::post('processes/{process}/rcsa/start', [ProcessController::class, 'startRcsa'])
        ->middleware(['feature:rcsa_v2', 'permission:rcsa_assessment.complete|rcsa_cycle.open'])
        ->name('risk.processes.rcsa.start');
    Route::get('processes/{process}/recommendations', [ProcessController::class, 'recommendations'])
        ->middleware('permission:process.view')
        ->name('risk.processes.recommendations');
    Route::post('processes/{process}/recommendations/decide', [ProcessController::class, 'decideRecommendation'])
        ->middleware('permission:process.update')
        ->name('risk.processes.recommendations.decide');

    Route::get('process-groups', [ProcessGroupController::class, 'index'])
        ->middleware('permission:process.view')->name('risk.process-groups.index');
    Route::post('process-groups', [ProcessGroupController::class, 'store'])
        ->middleware('permission:process_group.manage')->name('risk.process-groups.store');
    Route::match(['put', 'patch'], 'process-groups/{processGroup}', [ProcessGroupController::class, 'update'])
        ->middleware('permission:process_group.manage')->name('risk.process-groups.update');
    Route::post('process-groups/{processGroup}/deactivate', [ProcessGroupController::class, 'deactivate'])
        ->middleware('permission:process_group.manage')->name('risk.process-groups.deactivate');
    Route::post('process-groups/{processGroup}/toggle-active', [ProcessGroupController::class, 'toggleActive'])
        ->middleware('permission:process_group.manage')->name('risk.process-groups.toggle-active');

    /* ------------------------------------------------------------------ */
    /*  Risk Assessments */
    /* ------------------------------------------------------------------ */
    Route::get('assessments', [RiskAssessmentController::class, 'index'])
        ->middleware('permission:assessment.view')->name('risk.assessments.index');
    Route::get('assessments/create', [RiskAssessmentController::class, 'create'])
        ->middleware('permission:assessment.create')->name('risk.assessments.create');
    Route::post('assessments', [RiskAssessmentController::class, 'store'])
        ->middleware('permission:assessment.create')->name('risk.assessments.store');
    // Migration Phase 3.3, Decision 5b. The running totals on the assessment
    // form used to be an Alpine mirror of RiskScoringService and
    // AssessmentChainService that could not evaluate a tenant's configured
    // residual formula. The form now asks the server, which scores the chain
    // with the same code that saves it.
    Route::post('assessments/preview', [RiskAssessmentController::class, 'preview'])
        ->middleware('permission:assessment.create')->name('risk.assessments.preview');
    Route::get('assessments/{assessment}', [RiskAssessmentController::class, 'show'])
        ->middleware('permission:assessment.view')->name('risk.assessments.show');
    Route::get('assessments/{assessment}/edit', [RiskAssessmentController::class, 'edit'])
        ->middleware('permission:assessment.create')->name('risk.assessments.edit');
    Route::put('assessments/{assessment}', [RiskAssessmentController::class, 'update'])
        ->middleware('permission:assessment.create')->name('risk.assessments.update');
    Route::post('assessments/{assessment}/submit', [RiskAssessmentController::class, 'submit'])
        ->middleware('permission:assessment.submit')->name('risk.assessments.submit');
    Route::post('assessments/{assessment}/approve', [RiskAssessmentController::class, 'approve'])
        ->middleware('permission:assessment.approve')->name('risk.assessments.approve');
    Route::post('assessments/{assessment}/reject', [RiskAssessmentController::class, 'reject'])
        ->middleware('permission:assessment.reject')->name('risk.assessments.reject');
    Route::post('assessments/{assessment}/resubmit', [RiskAssessmentController::class, 'resubmit'])
        ->middleware('permission:assessment.submit')->name('risk.assessments.resubmit');

    /* ------------------------------------------------------------------ */
    /*  Controls */
    /* ------------------------------------------------------------------ */
    Route::get('controls', [ControlController::class, 'index'])
        ->middleware('permission:control.view')->name('risk.controls.index');
    Route::get('controls/create', [ControlController::class, 'create'])
        ->middleware('permission:control.create')->name('risk.controls.create');
    Route::post('controls', [ControlController::class, 'store'])
        ->middleware('permission:control.create')->name('risk.controls.store');
    Route::get('controls/{control}', [ControlController::class, 'show'])
        ->middleware('permission:control.view')->name('risk.controls.show');
    Route::get('controls/{control}/edit', [ControlController::class, 'edit'])
        ->middleware('permission:control.edit')->name('risk.controls.edit');
    Route::match(['put', 'patch'], 'controls/{control}', [ControlController::class, 'update'])
        ->middleware('permission:control.edit')->name('risk.controls.update');
    Route::delete('controls/{control}', [ControlController::class, 'destroy'])
        ->middleware('permission:control.delete')->name('risk.controls.destroy');
    Route::post('controls/{control}/link-risk', [ControlController::class, 'linkToRisk'])
        ->middleware('permission:control.edit')->name('risk.controls.link-risk');
    Route::delete('controls/{control}/unlink-risk/{risk}', [ControlController::class, 'unlinkFromRisk'])
        ->middleware('permission:control.edit')->name('risk.controls.unlink-risk');
    Route::post('controls/{control}/link-process', [ControlController::class, 'linkToProcess'])
        ->middleware('permission:control.edit')->name('risk.controls.link-process');
    Route::delete('controls/{control}/unlink-process/{process}', [ControlController::class, 'unlinkFromProcess'])
        ->middleware('permission:control.edit')->name('risk.controls.unlink-process');

    /* ------------------------------------------------------------------ */
    /*  Treatment Plans */
    /* ------------------------------------------------------------------ */
    Route::get('treatments/dashboard', [TreatmentPlanController::class, 'dashboard'])
        ->middleware('permission:treatment.view')->name('risk.treatments.dashboard');
    Route::get('treatments/review', [TreatmentPlanController::class, 'review'])
        ->middleware('permission:treatment.approve')->name('risk.treatments.review');
    Route::get('treatments', [TreatmentPlanController::class, 'index'])
        ->middleware('permission:treatment.view')->name('risk.treatments.index');
    Route::get('treatments/create', [TreatmentPlanController::class, 'create'])
        ->middleware('permission:treatment.create')->name('risk.treatments.create');
    Route::post('treatments', [TreatmentPlanController::class, 'store'])
        ->middleware('permission:treatment.create')->name('risk.treatments.store');
    Route::get('treatments/{treatment}', [TreatmentPlanController::class, 'show'])
        ->middleware('permission:treatment.view')->name('risk.treatments.show');
    Route::get('treatments/{treatment}/edit', [TreatmentPlanController::class, 'edit'])
        ->middleware('permission:treatment.edit')->name('risk.treatments.edit');
    Route::match(['put', 'patch'], 'treatments/{treatment}', [TreatmentPlanController::class, 'update'])
        ->middleware('permission:treatment.edit')->name('risk.treatments.update');
    Route::delete('treatments/{treatment}', [TreatmentPlanController::class, 'destroy'])
        ->middleware('permission:treatment.delete')->name('risk.treatments.destroy');
    Route::post('treatments/{treatment}/submit', [TreatmentPlanController::class, 'submitForReview'])
        ->middleware('permission:treatment.create')->name('risk.treatments.submit');
    Route::post('treatments/{treatment}/approve', [TreatmentPlanController::class, 'approve'])
        ->middleware('permission:treatment.approve')->name('risk.treatments.approve');
    Route::post('treatments/{treatment}/reject', [TreatmentPlanController::class, 'reject'])
        ->middleware('permission:treatment.approve')->name('risk.treatments.reject');
    Route::post('treatments/{treatment}/resubmit', [TreatmentPlanController::class, 'resubmit'])
        ->middleware('permission:treatment.create')->name('risk.treatments.resubmit');
    Route::post('treatments/{treatment}/comment', [TreatmentPlanController::class, 'comment'])
        ->middleware('permission:treatment.view')->name('risk.treatments.comment');

    /* ------------------------------------------------------------------ */
    /*  Reporting periods (WP-04) */
    /* ------------------------------------------------------------------ */
    // Changing the selected period is a read operation on every screen the
    // user can already see, so it is gated on the same baseline permission
    // that admits a user to the application at all.
    Route::get('periods/select', [PeriodController::class, 'select'])
        ->middleware('permission:dashboard.view')->name('risk.periods.select');
    Route::get('periods', [PeriodController::class, 'index'])
        ->middleware('permission:period.view')->name('risk.periods.index');
    Route::post('periods/{period}/close', [PeriodController::class, 'close'])
        ->middleware('permission:period.close')->name('risk.periods.close');
    Route::post('periods/{period}/reopen', [PeriodController::class, 'reopen'])
        ->middleware('permission:period.reopen')->name('risk.periods.reopen');

    /* ------------------------------------------------------------------ */
    /*  Threshold re-baselining (WP-04) */
    /* ------------------------------------------------------------------ */
    Route::get('thresholds/rebaseline', [ThresholdController::class, 'index'])
        ->middleware('permission:threshold.view')->name('risk.thresholds.rebaseline');
    Route::post('thresholds/rebaseline/{approval}/approve', [ThresholdController::class, 'approve'])
        ->middleware('permission:threshold.rebaseline_approve')->name('risk.thresholds.rebaseline.approve');
    Route::post('thresholds/rebaseline/{approval}/reject', [ThresholdController::class, 'reject'])
        ->middleware('permission:threshold.rebaseline_approve')->name('risk.thresholds.rebaseline.reject');

    /* ------------------------------------------------------------------ */
    /*  KRI Monitoring */
    /* ------------------------------------------------------------------ */
    Route::get('kri/dashboard', [KriController::class, 'dashboard'])
        ->middleware('permission:kri.view')->name('risk.kri.dashboard');
    Route::get('kri/thresholds', [KriController::class, 'thresholds'])
        ->middleware('permission:kri.view')->name('risk.kri.thresholds');
    Route::put('kri/thresholds', [KriController::class, 'updateThresholds'])
        ->middleware('permission:kri.edit')->name('risk.kri.thresholds.update');
    Route::get('kri/breaches', [KriController::class, 'breaches'])
        ->middleware('permission:kri.view')->name('risk.kri.breaches');
    // The breach lifecycle. Acknowledgement is what makes MTTR computable, so
    // it carries its own permission rather than riding on kri.edit.
    Route::post('kri/breaches/{breach}/acknowledge', [KriController::class, 'acknowledgeBreach'])
        ->middleware('permission:kri.acknowledge_breach')->name('risk.kri.breaches.acknowledge');
    Route::post('kri/breaches/{breach}/resolve', [KriController::class, 'resolveBreach'])
        ->middleware('permission:kri.acknowledge_breach')->name('risk.kri.breaches.resolve');
    Route::post('kri/breaches/{breach}/disposition', [KriController::class, 'recordBreachDisposition'])
        ->middleware('permission:kri.acknowledge_breach')->whereNumber('breach')->name('risk.kri.breaches.disposition');
    Route::post('kri/breaches/{breach}/link-issue', [KriController::class, 'linkBreachIssue'])
        ->middleware('permission:kri.acknowledge_breach')->whereNumber('breach')->name('risk.kri.breaches.link-issue');
    Route::post('kri/breaches/{breach}/trigger-reassessment', [KriController::class, 'triggerBreachReassessment'])
        ->middleware('permission:kri.acknowledge_breach')->whereNumber('breach')->name('risk.kri.breaches.trigger-reassessment');
    // ADR 0026 section 15 - the departmental KRI cycle. EVERY literal `kri/...`
    // route sits before `kri/{kri}`, as dashboard, thresholds and breaches do:
    // `my-return` would otherwise bind as a KRI id.
    Route::post('kri/departments', [KriDepartmentController::class, 'store'])
        ->middleware('permission:kri.view')->name('risk.kri.departments.store');
    Route::get('kri/departments/unassigned', [KriDepartmentController::class, 'unassigned'])
        ->middleware('permission:kri.view')->name('risk.kri.departments.unassigned');
    Route::get('kri/departments/{department}', [KriDepartmentController::class, 'show'])
        ->middleware('permission:kri.view')->whereNumber('department')->name('risk.kri.departments.show');
    Route::get('kri/returns', [KriReturnController::class, 'index'])
        ->middleware('permission:kri.view')->name('risk.kri.returns.index');
    Route::post('kri/returns/remind', [KriReturnController::class, 'remind'])
        ->middleware(['permission:kri.send_reminder', 'throttle:kri-reminders'])->name('risk.kri.returns.remind');
    // Amendment 1, A1.1: `can:view,return`, not kri.view - every contact of the
    // department receives a link here and team leads and heads rarely hold kri.view.
    Route::get('kri/returns/{return}', [KriReturnController::class, 'show'])
        ->middleware('can:view,return')->whereNumber('return')->name('risk.kri.returns.show');
    Route::get('kri/returns/{return}/notices', [KriReturnController::class, 'notices'])
        ->middleware('can:view,return')->whereNumber('return')->name('risk.kri.returns.notices');
    Route::get('kri/my-return/{department?}/{period?}', [KriMyReturnController::class, 'show'])
        ->middleware('permission:kri.submit_return')->whereNumber('department')->whereNumber('period')->name('risk.kri.my-return');
    Route::put('kri/my-return/{return}/draft', [KriMyReturnController::class, 'saveDraft'])
        ->middleware('permission:kri.submit_return')->whereNumber('return')->name('risk.kri.my-return.draft');
    Route::post('kri/my-return/{return}/submit', [KriMyReturnController::class, 'submit'])
        ->middleware('permission:kri.submit_return')->whereNumber('return')->name('risk.kri.my-return.submit');
    Route::post('kri/my-return/{return}/reopen', [KriMyReturnController::class, 'reopen'])
        ->middleware('permission:kri.submit_return')->whereNumber('return')->name('risk.kri.my-return.reopen');
    Route::get('kri/settings/contacts', [KriDepartmentContactController::class, 'index'])
        ->middleware('permission:kri.manage_department_contacts')->name('risk.kri.contacts.index');
    Route::get('kri/settings/contacts/users', [KriDepartmentContactController::class, 'users'])
        ->middleware('permission:kri.manage_department_contacts')->name('risk.kri.contacts.users');
    Route::post('kri/settings/contacts', [KriDepartmentContactController::class, 'store'])
        ->middleware('permission:kri.manage_department_contacts')->name('risk.kri.contacts.store');
    Route::delete('kri/settings/contacts/{contact}', [KriDepartmentContactController::class, 'destroy'])
        ->middleware('permission:kri.manage_department_contacts')->whereNumber('contact')->name('risk.kri.contacts.destroy');
    Route::get('settings/holidays', [HolidayController::class, 'index'])
        ->middleware('permission:holiday.manage')->name('risk.holidays.index');
    Route::post('settings/holidays', [HolidayController::class, 'store'])
        ->middleware('permission:holiday.manage')->name('risk.holidays.store');
    Route::delete('settings/holidays/{holiday}', [HolidayController::class, 'destroy'])
        ->middleware('permission:holiday.manage')->whereNumber('holiday')->name('risk.holidays.destroy');
    Route::post('kri/{kri}/measurement', [KriController::class, 'recordMeasurement'])
        ->middleware('permission:kri.record_measurement')->name('risk.kri.record-measurement');
    Route::post('kri/{kri}/readings/{reading}/correct', [KriController::class, 'correctReading'])
        ->middleware('permission:kri.record_measurement')->whereNumber(['kri', 'reading'])->name('risk.kri.readings.correct');
    Route::post('kri/{kri}/threshold-changes', [KriController::class, 'requestThresholdChange'])
        ->middleware('permission:kri.edit')->whereNumber('kri')->name('risk.kri.threshold-changes.store');
    Route::post('kri/{kri}/threshold-changes/{changeRequest}/decide', [KriController::class, 'decideThresholdChange'])
        ->middleware('permission:kri.edit')->whereNumber(['kri', 'changeRequest'])->name('risk.kri.threshold-changes.decide');
    Route::put('kri/{kri}/mappings', [KriController::class, 'syncMappings'])
        ->middleware('permission:kri.edit')->whereNumber('kri')->name('risk.kri.mappings.sync');
    Route::post('kri/{kri}/approval', [KriController::class, 'decideApproval'])
        ->middleware('permission:kri.edit')->whereNumber('kri')->name('risk.kri.approval.decide');
    Route::post('kri/{kri}/revisions/{revision}/validate', [KriController::class, 'validateReading'])
        ->middleware('permission:kri.edit')->whereNumber(['kri', 'revision'])->name('risk.kri.revisions.validate');
    Route::get('kri', [KriController::class, 'index'])
        ->middleware('permission:kri.view')->name('risk.kri.index');
    Route::get('kri/create', [KriController::class, 'create'])
        ->middleware('permission:kri.create')->name('risk.kri.create');
    Route::post('kri', [KriController::class, 'store'])
        ->middleware('permission:kri.create')->name('risk.kri.store');
    Route::get('kri/{kri}', [KriController::class, 'show'])
        ->middleware('permission:kri.view')->name('risk.kri.show');
    Route::get('kri/{kri}/edit', [KriController::class, 'edit'])
        ->middleware('permission:kri.edit')->name('risk.kri.edit');
    Route::match(['put', 'patch'], 'kri/{kri}', [KriController::class, 'update'])
        ->middleware('permission:kri.edit')->name('risk.kri.update');
    Route::delete('kri/{kri}', [KriController::class, 'destroy'])
        ->middleware('permission:kri.delete')->name('risk.kri.destroy');

    /* ------------------------------------------------------------------ */
    /*  Risk Appetite */
    /* ------------------------------------------------------------------ */
    Route::get('appetite', [RiskAppetiteController::class, 'index'])
        ->middleware('permission:appetite.view')->name('risk.appetite.index');
    Route::post('appetite', [RiskAppetiteController::class, 'store'])
        ->middleware('permission:appetite.manage')->name('risk.appetite.store');
    Route::put('appetite/{appetite}', [RiskAppetiteController::class, 'update'])
        ->middleware('permission:appetite.manage')->name('risk.appetite.update');

    /* ------------------------------------------------------------------ */
    /*  Loss Events */
    /* ------------------------------------------------------------------ */
    Route::get('loss-events/dashboard', [LossEventController::class, 'dashboard'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.dashboard');
    Route::get('loss-events/near-misses', [LossEventController::class, 'nearMisses'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.near-misses');
    Route::post('loss-events/near-misses', [LossEventController::class, 'storeNearMiss'])
        ->middleware('permission:loss_event.create')->name('risk.loss-events.store-near-miss');
    Route::get('loss-events/near-misses/create', [LossEventController::class, 'createNearMiss'])
        ->middleware('permission:loss_event.create')->name('risk.loss-events.create-near-miss');
    Route::post('loss-events/convert-near-miss/{nearMiss}', [LossEventController::class, 'convertNearMiss'])
        ->middleware('permission:loss_event.create')->name('risk.loss-events.convert-near-miss');
    Route::get('loss-events/approvals', [LossEventController::class, 'approvals'])
        ->middleware('permission:loss_event.approve')->name('risk.loss-events.approvals');
    Route::get('loss-events/rca', [LossEventController::class, 'rcaIndex'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.rca');
    Route::get('loss-events/reports', [LossEventController::class, 'reports'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.reports');

    Route::get('loss-events/returns', [LossEventReturnController::class, 'index'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.returns.index');
    Route::post('loss-events/returns/{return}/submit', [LossEventReturnController::class, 'submit'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.returns.submit');
    Route::post('loss-events/returns/remind', [LossEventReturnController::class, 'sendReminders'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.returns.remind');

    // Regulatory and management extracts (ExportController) — declared before
    // the {lossEvent} routes so the literal "reports" segment wins.
    Route::match(['get', 'post'], 'loss-events/reports/cbn-orms', [ExportController::class, 'lossEventsCbnOrms'])
        ->middleware('permission:report.export')->name('risk.export.loss-events.cbn-orms');
    Route::match(['get', 'post'], 'loss-events/reports/basel', [ExportController::class, 'lossEventsBasel'])
        ->middleware('permission:report.export')->name('risk.export.loss-events.basel');
    Route::match(['get', 'post'], 'loss-events/reports/management', [ExportController::class, 'lossEventsManagement'])
        ->middleware('permission:report.export')->name('risk.export.loss-events.management');
    Route::match(['get', 'post'], 'loss-events/reports/nfiu', [ExportController::class, 'lossEventsNfiu'])
        ->middleware('permission:report.export')->name('risk.export.loss-events.nfiu');
    Route::match(['get', 'post'], 'loss-events/reports/trends', [ExportController::class, 'lossEventsTrends'])
        ->middleware('permission:report.export')->name('risk.export.loss-events.trends');
    Route::match(['get', 'post'], 'loss-events/reports/export', [ExportController::class, 'lossEventsFullExport'])
        ->middleware('permission:report.export')->name('risk.export.loss-events.full');

    Route::get('loss-events/{lossEvent}/rca', [LossEventController::class, 'rca'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.show-rca');
    Route::post('loss-events/{lossEvent}/rca', [LossEventController::class, 'storeRca'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.store-rca');
    Route::post('loss-events/{lossEvent}/rca/approve', [LossEventController::class, 'approveRca'])
        ->middleware('permission:loss_event.approve')->name('risk.loss-events.approve-rca');
    Route::post('loss-events/{lossEvent}/attachments', [LossEventController::class, 'uploadAttachment'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.upload-attachment');
    Route::get('loss-events/{lossEvent}/attachments/{attachment}/download', [LossEventController::class, 'downloadAttachment'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.download-attachment');
    Route::delete('loss-events/{lossEvent}/attachments/{attachment}', [LossEventController::class, 'deleteAttachment'])
        ->middleware('permission:loss_event.delete')->name('risk.loss-events.delete-attachment');
    Route::patch('loss-events/{lossEvent}/status', [LossEventController::class, 'updateStatus'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.update-status');
    Route::post('loss-events/{lossEvent}/approval', [LossEventController::class, 'submitApproval'])
        ->middleware('permission:loss_event.approve')->name('risk.loss-events.submit-approval');
    Route::post('loss-events/{lossEvent}/issues', [LossEventController::class, 'createIssue'])
        ->middleware('permission:issue.create')->name('risk.loss-events.issues.store');
    Route::put('loss-events/{lossEvent}/mappings', [LossEventController::class, 'syncMappings'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.mappings.sync');
    Route::post('loss-events/{lossEvent}/link-issue', [LossEventController::class, 'linkIssue'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.link-issue');
    Route::post('loss-events/{lossEvent}/trigger-reassessment', [LossEventController::class, 'triggerReassessment'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.trigger-reassessment');

    Route::get('loss-events', [LossEventController::class, 'index'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.index');
    Route::get('loss-events/create', [LossEventController::class, 'create'])
        ->middleware('permission:loss_event.create')->name('risk.loss-events.create');
    Route::post('loss-events', [LossEventController::class, 'store'])
        ->middleware('permission:loss_event.create')->name('risk.loss-events.store');
    Route::get('loss-events/{loss_event}', [LossEventController::class, 'show'])
        ->middleware('permission:loss_event.view')->name('risk.loss-events.show');
    Route::get('loss-events/{loss_event}/edit', [LossEventController::class, 'edit'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.edit');
    Route::match(['put', 'patch'], 'loss-events/{loss_event}', [LossEventController::class, 'update'])
        ->middleware('permission:loss_event.edit')->name('risk.loss-events.update');
    Route::delete('loss-events/{loss_event}', [LossEventController::class, 'destroy'])
        ->middleware('permission:loss_event.delete')->name('risk.loss-events.destroy');

    /* ------------------------------------------------------------------ */
    /*  Issues */
    /* ------------------------------------------------------------------ */
    Route::get('issues/dashboard', [IssueController::class, 'dashboard'])
        ->middleware('permission:issue.view')->name('risk.issues.dashboard');
    Route::get('issues/ageing', [IssueController::class, 'ageingReport'])
        ->middleware('permission:issue.view')->name('risk.issues.ageing');
    Route::get('issues/closure', [IssueController::class, 'closureList'])
        ->middleware('permission:issue.close')->name('risk.issues.closure');
    Route::patch('issues/{issue}/status', [IssueController::class, 'updateStatus'])
        ->middleware('permission:issue.edit')->name('risk.issues.update-status');
    Route::post('issues/{issue}/remediation-actions', [IssueController::class, 'addRemediationAction'])
        ->middleware('permission:issue.edit')->name('risk.issues.add-action');
    Route::post('issues/{issue}/remediation-actions/{action}/approve', [IssueController::class, 'approveAction'])
        ->middleware('permission:issue.close')->name('risk.issues.approve-action');
    Route::post('issues/{issue}/remediation-actions/{action}/tasks', [IssueController::class, 'addActionTask'])
        ->middleware('permission:issue.edit')->name('risk.issues.action-tasks.store');
    Route::patch('issues/{issue}/remediation-actions/{action}/tasks/{task}/complete', [IssueController::class, 'completeActionTask'])
        ->middleware('permission:issue.edit')->name('risk.issues.action-tasks.complete');
    Route::patch('issues/{issue}/remediation-actions/{action}/complete', [IssueController::class, 'completeAction'])
        ->middleware('permission:issue.edit')->name('risk.issues.complete-action');
    Route::post('issues/{issue}/remediation-actions/{action}/verify', [IssueController::class, 'verifyAction'])
        ->middleware('permission:issue.close')->name('risk.issues.verify-action');
    Route::post('issues/{issue}/progress-updates', [IssueController::class, 'addProgressUpdate'])
        ->middleware('permission:issue.edit')->name('risk.issues.add-update');
    Route::post('issues/{issue}/request-closure', [IssueController::class, 'requestClosure'])
        ->middleware('permission:issue.edit')->name('risk.issues.request-closure');
    Route::post('issues/{issue}/approve-closure', [IssueController::class, 'approveClosure'])
        ->middleware('permission:issue.close')->name('risk.issues.approve-closure');
    Route::post('issues/{issue}/reject-closure', [IssueController::class, 'rejectClosure'])
        ->middleware('permission:issue.close')->name('risk.issues.reject-closure');
    Route::post('issues/{issue}/reopen', [IssueController::class, 'reopen'])
        ->middleware('permission:issue.close')->name('risk.issues.reopen');
    Route::post('issues/{issue}/escalate', [IssueController::class, 'escalate'])
        ->middleware('permission:issue.escalate')->name('risk.issues.escalate');
    Route::get('issues/{issue}/attachments/{attachment}/download', [IssueController::class, 'downloadAttachment'])
        ->middleware('permission:issue.view')->name('risk.issues.download-attachment');
    Route::post('issues/{issue}/attachments', [IssueController::class, 'uploadAttachment'])
        ->middleware('permission:issue.edit')->name('risk.issues.upload-attachment');

    Route::get('issues', [IssueController::class, 'index'])
        ->middleware('permission:issue.view')->name('risk.issues.index');
    Route::get('issues/create', [IssueController::class, 'create'])
        ->middleware('permission:issue.create')->name('risk.issues.create');
    Route::post('issues', [IssueController::class, 'store'])
        ->middleware('permission:issue.create')->name('risk.issues.store');
    Route::get('issues/{issue}', [IssueController::class, 'show'])
        ->middleware('permission:issue.view')->name('risk.issues.show');
    Route::get('issues/{issue}/edit', [IssueController::class, 'edit'])
        ->middleware('permission:issue.edit')->name('risk.issues.edit');
    Route::match(['put', 'patch'], 'issues/{issue}', [IssueController::class, 'update'])
        ->middleware('permission:issue.edit')->name('risk.issues.update');
    Route::delete('issues/{issue}', [IssueController::class, 'destroy'])
        ->middleware('permission:issue.delete')->name('risk.issues.destroy');

    /* ------------------------------------------------------------------ */
    /*  Incident Register */
    /* ------------------------------------------------------------------ */
    Route::get('incidents', [IncidentController::class, 'index'])
        ->middleware('permission:incident.view')->name('risk.incidents.index');
    Route::get('incidents/create', [IncidentController::class, 'create'])
        ->middleware('permission:incident.create')->name('risk.incidents.create');
    Route::post('incidents', [IncidentController::class, 'store'])
        ->middleware('permission:incident.create')->name('risk.incidents.store');
    Route::get('incidents/{incident}', [IncidentController::class, 'show'])
        ->middleware('permission:incident.view')->name('risk.incidents.show');
    Route::match(['put', 'patch'], 'incidents/{incident}', [IncidentController::class, 'update'])
        ->middleware('permission:incident.edit')->name('risk.incidents.update');

    Route::post('incidents/{incident}/triage', [IncidentController::class, 'triage'])
        ->middleware('permission:incident.triage')->name('risk.incidents.triage');
    Route::post('incidents/{incident}/progress', [IncidentController::class, 'progress'])
        ->middleware('permission:incident.edit')->name('risk.incidents.progress');
    Route::post('incidents/{incident}/loss', [IncidentController::class, 'recordLoss'])
        ->middleware('permission:incident.edit')->name('risk.incidents.loss');
    Route::post('incidents/{incident}/close', [IncidentController::class, 'close'])
        ->middleware('permission:incident.close')->name('risk.incidents.close');
    Route::post('incidents/{incident}/reopen', [IncidentController::class, 'reopen'])
        ->middleware('permission:incident.close')->name('risk.incidents.reopen');

    Route::post('incidents/{incident}/actions', [IncidentController::class, 'storeAction'])
        ->middleware('permission:incident.edit')->name('risk.incidents.actions.store');
    Route::match(['put', 'patch'], 'incidents/{incident}/actions/{action}', [IncidentController::class, 'updateAction'])
        ->middleware('permission:incident.edit')->name('risk.incidents.actions.update');

    Route::post('incidents/{incident}/controls', [IncidentController::class, 'linkControls'])
        ->middleware('permission:incident.edit')->name('risk.incidents.controls.link');
    Route::post('incidents/{incident}/promote-loss-event', [IncidentController::class, 'promoteToLossEvent'])
        ->middleware('permission:loss_event.create')->name('risk.incidents.promote-loss-event');
    Route::post('incidents/{incident}/issues', [IncidentController::class, 'createIssue'])
        ->middleware('permission:issue.create')->name('risk.incidents.issues.store');

    Route::post('incidents/{incident}/notifications/refresh', [IncidentController::class, 'refreshNotifications'])
        ->middleware('permission:incident.notify')->name('risk.incidents.notifications.refresh');
    Route::post('incidents/{incident}/notifications/{notification}', [IncidentController::class, 'recordNotification'])
        ->middleware('permission:incident.notify')->name('risk.incidents.notifications.record');
    Route::post('incidents/{incident}/notifications/{notification}/waive', [IncidentController::class, 'waiveNotification'])
        ->middleware('permission:incident.notify')->name('risk.incidents.notifications.waive');

    /* ------------------------------------------------------------------ */
    /*  Unified document / evidence repository */
    /* ------------------------------------------------------------------ */
    Route::get('documents', [DocumentRepositoryController::class, 'index'])
        ->middleware('permission:document.view')->name('risk.documents.index');

    /* ------------------------------------------------------------------ */
    /*  Quantification */
    /* ------------------------------------------------------------------ */
    Route::get('quantification/dashboard', [QuantificationController::class, 'dashboard'])
        ->middleware('permission:quantification.view')->name('risk.quantification.dashboard');
    Route::get('quantification/scenarios', [QuantificationController::class, 'scenarios'])
        ->middleware('permission:quantification.view')->name('risk.quantification.scenarios');
    Route::get('quantification/scenarios/create', [QuantificationController::class, 'createScenario'])
        ->middleware('permission:quantification.create')->name('risk.quantification.create-scenario');
    Route::post('quantification/scenarios', [QuantificationController::class, 'storeScenario'])
        ->middleware('permission:quantification.create')->name('risk.quantification.store-scenario');
    Route::get('quantification/scenarios/{scenario}', [QuantificationController::class, 'showScenario'])
        ->middleware('permission:quantification.view')->name('risk.quantification.show-scenario');
    Route::get('quantification/scenarios/{scenario}/edit', [QuantificationController::class, 'editScenario'])
        ->middleware('permission:quantification.create')->name('risk.quantification.edit-scenario');
    Route::put('quantification/scenarios/{scenario}', [QuantificationController::class, 'updateScenario'])
        ->middleware('permission:quantification.create')->name('risk.quantification.update-scenario');
    Route::get('quantification/simulate', [QuantificationController::class, 'simulate'])
        ->middleware('permission:quantification.view')->name('risk.quantification.simulate');
    Route::post('quantification/simulate', [QuantificationController::class, 'runSimulation'])
        ->middleware('permission:quantification.run_simulation')->name('risk.quantification.run-simulation');
    Route::get('quantification/results', [QuantificationController::class, 'results'])
        ->middleware('permission:quantification.view')->name('risk.quantification.results');
    Route::get('quantification/results/{simulation}', [QuantificationController::class, 'showResults'])
        ->middleware('permission:quantification.view')->name('risk.quantification.show-results');
    // WP-07: a simulation now runs on a queue, so it needs a stop button.
    Route::post('quantification/results/{simulation}/cancel', [QuantificationController::class, 'cancelSimulation'])
        ->middleware('permission:quantification.run_simulation')->name('risk.quantification.cancel-simulation');
    Route::get('quantification/icaap', [QuantificationController::class, 'icaap'])
        ->middleware('permission:quantification.view')->name('risk.quantification.icaap');
    Route::get('quantification/library', [QuantificationController::class, 'library'])
        ->middleware('permission:quantification.view')->name('risk.quantification.library');
    Route::post('quantification/library/import/{libraryId}', [QuantificationController::class, 'importLibrary'])
        ->middleware('permission:quantification.create')->name('risk.quantification.library.import');
    Route::get('quantification/settings', [QuantificationController::class, 'settings'])
        ->middleware('permission:quantification.view')->name('risk.quantification.settings');
    Route::put('quantification/settings', [QuantificationController::class, 'updateSettings'])
        ->middleware('permission:quantification.create')->name('risk.quantification.update-settings');
    Route::get('quantification/reports', [QuantificationController::class, 'reports'])
        ->middleware('permission:quantification.view')->name('risk.quantification.reports');
    Route::get('quantification/reports/capital-adequacy', [QuantificationController::class, 'capitalAdequacyReport'])
        ->middleware('permission:quantification.view')->name('risk.quantification.reports.capital-adequacy');
    Route::get('quantification/reports/stress-testing', [QuantificationController::class, 'stressTestingReport'])
        ->middleware('permission:quantification.view')->name('risk.quantification.reports.stress-testing');
    Route::get('quantification/reports/risk-contribution', [QuantificationController::class, 'riskContributionReport'])
        ->middleware('permission:quantification.view')->name('risk.quantification.reports.risk-contribution');
    Route::get('quantification/reports/regulatory-pack', [QuantificationController::class, 'regulatoryPack'])
        ->middleware('permission:quantification.view')->name('risk.quantification.reports.regulatory-pack');

    /* ------------------------------------------------------------------ */
    /*  RCSA */
    /* ------------------------------------------------------------------ */
    Route::get('rcsa/dashboard', [RcsaController::class, 'dashboard'])
        ->middleware('permission:rcsa.view')->name('risk.rcsa.dashboard');
    Route::get('rcsa/worksheet', [RcsaController::class, 'worksheet'])
        ->middleware('permission:rcsa.view')->name('risk.rcsa.worksheet');
    Route::post('rcsa/worksheet', [RcsaController::class, 'storeWorksheet'])
        ->middleware('permission:rcsa.submit')->name('risk.rcsa.worksheet.store');
    Route::get('rcsa/controls', [RcsaController::class, 'controls'])
        ->middleware('permission:rcsa.view')->name('risk.rcsa.controls');
    Route::get('rcsa/matrix', [RcsaController::class, 'matrix'])
        ->middleware('permission:rcsa.view')->name('risk.rcsa.matrix');

    /* ------------------------------------------------------------------ */
    /*  RCSA v2 — the rewritten module (plan §6), behind `rcsa_v2` */
    /* ------------------------------------------------------------------ */
    /*
     * A SECOND, SEPARATE RCSA. The four routes above belong to the module this
     * one replaces; both are live during the parallel run and neither knows
     * about the other. `feature:rcsa_v2` 404s when the flag is off, so on a
     * default install these URLs do not exist — which is why they can sit here
     * beside the legacy ones without confusing anybody.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/universe')->name('rcsa.universe.')->group(function () {
        Route::get('/', [RcsaUniverseController::class, 'index'])
            ->middleware('permission:rcsa_universe.view')->name('index');

        Route::post('/', [RcsaUniverseController::class, 'store'])
            ->middleware('permission:rcsa_universe.create')->name('store');

        Route::put('{risk}', [RcsaUniverseController::class, 'update'])
            ->middleware('permission:rcsa_universe.update')->name('update');

        Route::delete('{risk}', [RcsaUniverseController::class, 'destroy'])
            ->middleware('permission:rcsa_universe.delete')->name('destroy');

        Route::post('{risk}/duplicate', [RcsaUniverseController::class, 'duplicate'])
            ->middleware('permission:rcsa_universe.create')->name('duplicate');

        // Publish and retire are the same authority — letting a row into future
        // cycles, and taking it out again.
        Route::post('publish', [RcsaUniverseController::class, 'publish'])
            ->middleware('permission:rcsa_universe.publish')->name('publish');

        Route::post('retire', [RcsaUniverseController::class, 'retire'])
            ->middleware('permission:rcsa_universe.publish')->name('retire');

        Route::post('bulk-update', [RcsaUniverseController::class, 'bulkUpdate'])
            ->middleware('permission:rcsa_universe.update')->name('bulk-update');

        // Inline process creation from the Add Risk panel (§6.2).
        Route::post('processes', [RcsaUniverseController::class, 'storeProcess'])
            ->middleware('permission:rcsa_universe.create')->name('processes.store');

        // Phase 2: live duplicate check against Risk Library & Central Risk Register.
        Route::get('check-duplicates', [RcsaUniverseController::class, 'checkDuplicates'])
            ->middleware('permission:rcsa_universe.view')->name('check-duplicates');
    });

    /* ------------------------------------------------------------------ */
    /*  RCSA v2 — template download and bulk upload (plan §7) */
    /* ------------------------------------------------------------------ */
    /*
     * The upload routes are gated on `rcsa_universe.import`; PUBLISH is gated
     * on `rcsa_universe.publish`, because preparing a spreadsheet and approving
     * what it does to the master data are different acts. Everything staged by
     * an upload is inert until that second permission is exercised.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/imports')->name('rcsa.imports.')->group(function () {
        Route::get('template', [RcsaImportController::class, 'template'])
            ->middleware('permission:rcsa_universe.view')->name('template');

        Route::post('/', [RcsaImportController::class, 'store'])
            ->middleware('permission:rcsa_universe.import')->name('store');

        Route::get('{batch}', [RcsaImportController::class, 'show'])
            ->middleware('permission:rcsa_universe.import')->name('show');

        Route::patch('{batch}/rows/{row}', [RcsaImportController::class, 'updateRow'])
            ->middleware('permission:rcsa_universe.import')->name('rows.update');

        Route::get('{batch}/errors', [RcsaImportController::class, 'errorWorkbook'])
            ->middleware('permission:rcsa_universe.import')->name('errors');

        Route::post('{batch}/publish', [RcsaImportController::class, 'publish'])
            ->middleware('permission:rcsa_universe.publish')->name('publish');

        Route::delete('{batch}', [RcsaImportController::class, 'destroy'])
            ->middleware('permission:rcsa_universe.import')->name('destroy');
    });

    /* ------------------------------------------------------------------ */
    /*  RCSA v2 — cycles and the assessment workspace (plan §8) */
    /* ------------------------------------------------------------------ */
    /*
     * OPENING A CYCLE HAS ITS OWN PERMISSION. It copies the whole published
     * universe into an assessment for every business unit and cannot be
     * undone, so scheduling a cycle (`manage`) and pulling that trigger
     * (`open`) are separate — which lets a coordinator draft the quarter while
     * the Head of ORM decides when it starts.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/cycles')->name('rcsa.cycles.')->group(function () {
        Route::get('/', [RcsaCycleController::class, 'index'])
            ->middleware('permission:rcsa_cycle.view')->name('index');

        Route::post('/', [RcsaCycleController::class, 'store'])
            ->middleware('permission:rcsa_cycle.manage')->name('store');

        Route::get('{cycle}', [RcsaCycleController::class, 'show'])
            ->middleware('permission:rcsa_cycle.view')->name('show');

        Route::get('{cycle}/scope', [RcsaCycleController::class, 'scope'])
            ->middleware('permission:rcsa_cycle.view')->name('scope');

        Route::put('{cycle}', [RcsaCycleController::class, 'update'])
            ->middleware('permission:rcsa_cycle.manage')->name('update');

        Route::post('{cycle}/open', [RcsaCycleController::class, 'open'])
            ->middleware('permission:rcsa_cycle.open')->name('open');

        Route::post('{cycle}/close', [RcsaCycleController::class, 'close'])
            ->middleware('permission:rcsa_cycle.close')->name('close');

        // Who does each unit's assessment (RCSA-05). Per row and in bulk — one
        // body, `assessment_ids` of any length up to 500.
        Route::post('{cycle}/assign', [RcsaCycleController::class, 'assign'])
            ->middleware('permission:rcsa_cycle.manage')->name('assign');

        Route::delete('{cycle}', [RcsaCycleController::class, 'destroy'])
            ->middleware('permission:rcsa_cycle.manage')->name('destroy');
    });

    Route::middleware('feature:rcsa_v2')->prefix('rcsa/assessments')->name('rcsa.assessments.')->group(function () {
        Route::get('/', [RcsaAssessmentController::class, 'index'])
            ->middleware('permission:rcsa_assessment.view')->name('index');

        Route::get('{assessment}', [RcsaAssessmentController::class, 'show'])
            ->middleware('permission:rcsa_assessment.view')->name('show');

        Route::get('{assessment}/outstanding', [RcsaAssessmentController::class, 'outstanding'])
            ->middleware('permission:rcsa_assessment.view')->name('outstanding');

        // Per-cell autosave. PATCH, and it answers JSON rather than an Inertia
        // redirect: the grid updates one row in place and a full page response
        // would throw away the user's cursor position on every keystroke.
        Route::post('{assessment}/lines', [RcsaAssessmentController::class, 'storeLine'])
            ->middleware('permission:rcsa_assessment.complete')->name('lines.store');

        Route::patch('{assessment}/lines/{line}', [RcsaAssessmentController::class, 'updateLine'])
            ->middleware('permission:rcsa_assessment.complete')->name('lines.update');

        Route::post('{assessment}/lines/{line}/lock', [RcsaAssessmentController::class, 'lock'])
            ->middleware('permission:rcsa_assessment.complete')->name('lines.lock');

        Route::post('{assessment}/bulk-apply', [RcsaAssessmentController::class, 'bulkApply'])
            ->middleware('permission:rcsa_assessment.complete')->name('bulk-apply');

        /*
         * Action plans — the workbook's columns U, V and W. Recording them is
         * part of completing the assessment, so they are gated on `complete`
         * rather than a permission of their own; the action-plan REGISTER that
         * outlives the cycle (closure, verification, reminders) is P5 and gets
         * its own.
         */
        Route::post('{assessment}/lines/{line}/plans', [RcsaAssessmentController::class, 'storePlan'])
            ->middleware('permission:rcsa_assessment.complete')->name('plans.store');

        Route::put('{assessment}/lines/{line}/plans/{plan}', [RcsaAssessmentController::class, 'updatePlan'])
            ->middleware('permission:rcsa_assessment.complete')->name('plans.update');

        Route::delete('{assessment}/lines/{line}/plans/{plan}', [RcsaAssessmentController::class, 'destroyPlan'])
            ->middleware('permission:rcsa_assessment.complete')->name('plans.destroy');

        // Submission locks every line and hands the work to the second line,
        // so it is its own permission — see the catalog for why.
        Route::post('{assessment}/submit', [RcsaAssessmentController::class, 'submit'])
            ->middleware('permission:rcsa_assessment.submit')->name('submit');

        /*
         * The optional BU-head step of §9.1, enabled per tenant in
         * `organizations.settings['rcsa']['bu_approval_required']`. The
         * permission exists whether or not a tenant uses the step; the policy
         * refuses it outside `bu_approval`, and refuses it to the person who
         * submitted, because an approval you give yourself is not one.
         */
        Route::post('{assessment}/approve', [RcsaAssessmentController::class, 'approve'])
            ->middleware('permission:rcsa_assessment.approve')->name('approve');

        Route::post('{assessment}/reject', [RcsaAssessmentController::class, 'reject'])
            ->middleware('permission:rcsa_assessment.approve')->name('reject');

        // The assessor answering an ORM challenge on a reopened line. Gated on
        // `complete`, because replying to a challenge is part of doing the
        // assessment rather than of reviewing it.
        Route::post('{assessment}/lines/{line}/respond', [RcsaAssessmentController::class, 'respond'])
            ->middleware('permission:rcsa_assessment.complete')->name('lines.respond');

        // Phase 2: promote an unlinked RCSA assessment line to the Central Risk Register.
        Route::post('{assessment}/lines/{line}/promote-to-register', [RcsaAssessmentController::class, 'promoteLineToRegister'])
            ->middleware('permission:rcsa_assessment.complete')->name('lines.promote');

        // Phase 3: create or link a Central Issue directly from an RCSA assessment line.
        Route::post('{assessment}/lines/{line}/issues', [RcsaAssessmentController::class, 'createIssueFromLine'])
            ->middleware('permission:issue.create')->name('lines.issues.store');

        Route::post('{assessment}/lines/{line}/issues/link', [RcsaAssessmentController::class, 'linkIssueToLine'])
            ->middleware('permission:issue.edit')->name('lines.issues.link');
    });

    /* ------------------------------------------------------------------ */
    /*  RCSA v2 — ORM review (plan §9.1, §9.2) */
    /* ------------------------------------------------------------------ */
    /*
     * THREE PERMISSIONS, NOT ONE. `review` opens the queue, claims an
     * assessment, challenges a line and escalates — the ORM Analyst's work.
     * `validate` and `return` are the decisions, and they are the Head of
     * ORM's. Handing an analyst all three collapses §9's two-person control
     * into one person, and the policy adds the other half of it: whoever
     * submitted an assessment cannot review it, whatever they hold.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/review')->name('rcsa.review.')->group(function () {
        Route::get('/', [RcsaReviewController::class, 'index'])
            ->middleware('permission:rcsa_assessment.review')->name('index');

        Route::get('{assessment}', [RcsaReviewController::class, 'show'])
            ->middleware('permission:rcsa_assessment.review')->name('show');

        // The PDF filed at submission — streamed from storage, never
        // re-rendered. P4 wrote it and this is the first thing that reads it.
        Route::get('{assessment}/snapshot', [RcsaReviewController::class, 'snapshot'])
            ->middleware('permission:rcsa_assessment.view')->name('snapshot');

        Route::post('{assessment}/claim', [RcsaReviewController::class, 'claim'])
            ->middleware('permission:rcsa_assessment.review')->name('claim');

        Route::post('{assessment}/lines/{line}/challenge', [RcsaReviewController::class, 'challenge'])
            ->middleware('permission:rcsa_assessment.review')->name('lines.challenge');

        Route::post('{assessment}/lines/{line}/mark', [RcsaReviewController::class, 'mark'])
            ->middleware('permission:rcsa_assessment.review')->name('lines.mark');

        Route::post('{assessment}/validate', [RcsaReviewController::class, 'validateAssessment'])
            ->middleware('permission:rcsa_assessment.validate')->name('validate');

        Route::post('{assessment}/return', [RcsaReviewController::class, 'returnForRework'])
            ->middleware('permission:rcsa_assessment.return')->name('return');

        Route::post('{assessment}/escalate', [RcsaReviewController::class, 'escalate'])
            ->middleware('permission:rcsa_assessment.review')->name('escalate');
    });

    /*
     * §11's read-only audit view. Gated on `rcsa_assessment.view` and scoped by
     * the same policy as the assessment itself: seeing who changed what on your
     * own unit's assessment is ordinary work. The ESTATE-WIDE trail beside it —
     * the hash-chained rows, with IP addresses — is gated inside the controller
     * on `rcsa_audit.view`.
     *
     * There is no write route here and there is nowhere for one to go: all
     * three sources are append-only, two by construction and one by database
     * trigger.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/assessments/{assessment}')->name('rcsa.audit.')->group(function () {
        Route::get('audit', [RcsaAuditController::class, 'show'])
            ->middleware('permission:rcsa_assessment.view')->name('show');
    });

    /* ------------------------------------------------------------------ */
    /*  RCSA v2 — reporting: bulk download, dashboards, offline round trip */
    /*  (plan §10) */
    /* ------------------------------------------------------------------ */
    /*
     * THE EXPORT IS THE MOST SENSITIVE ROUTE IN THE MODULE. A completed RCSA is
     * the bank's operational risk profile in one file, so `rcsa_export.bulk` is
     * its own permission, every run writes a `rcsa_export_jobs` row before the
     * file exists, and the queued download is a SIGNED link that is still
     * checked against the permission, the tenant and the owner at the far end.
     * The signature stops a URL being guessed; it is not authorisation.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/exports')->name('rcsa.exports.')->group(function () {
        Route::get('/', [RcsaExportController::class, 'index'])
            ->middleware('permission:rcsa_export.bulk')->name('index');

        // The row count the current filters select, so the screen can say
        // whether the file will arrive now or as a link before the user commits.
        Route::get('preview', [RcsaExportController::class, 'preview'])
            ->middleware('permission:rcsa_export.bulk')->name('preview');

        Route::post('/', [RcsaExportController::class, 'store'])
            ->middleware('permission:rcsa_export.bulk')->name('store');

        Route::get('{export}/download', [RcsaExportController::class, 'download'])
            ->middleware(['signed', 'permission:rcsa_export.bulk'])->name('download');
    });

    /*
     * The dashboards of §10.3. Gated on `rcsa_assessment.view`, not on the
     * export permission: reading the bank's own risk profile on a screen is
     * ordinary work, and taking it away as a file is the act that needs its own
     * authority.
     *
     * `rcsa/dashboardS`, PLURAL, and that is not cosmetic. The legacy module's
     * dashboard is `rcsa/dashboard`, and registering this one on the same URI
     * silently replaced it in the route table — `route('risk.rcsa.dashboard')`
     * then threw, and four legacy tests went red. §13's rule is that the module
     * being replaced stays live and untouched until cutover, and a URI
     * collision is one of the quieter ways to break it.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/dashboards')->name('rcsa.dashboard.')->group(function () {
        Route::get('/', [RcsaDashboardController::class, 'index'])
            ->middleware('permission:rcsa_assessment.view')->name('index');
    });

    /*
     * `/risk/rcsa` on its own: the URL a person types, or trims a deeper one
     * back to. It was a 404 because every RCSA route sits one segment lower.
     *
     * NOT behind `feature:rcsa_v2`, because it has to answer in both states —
     * to the v2 cycle dashboard when the flag is on, to the legacy dashboard
     * when it is off, so the legacy module stays reachable and untouched
     * until cutover. It renders nothing and reads nothing. The controller
     * picks the first target the user can actually OPEN (v2 needs the flag
     * AND `rcsa_assessment.view`; legacy needs `rcsa.view`) rather than going
     * by the flag alone, which sent a legacy-only user into a 403. The
     * middleware here exists because every route carries one; either
     * module's viewer may land on it.
     */
    Route::get('rcsa', RcsaModuleRootController::class)
        ->middleware('permission:rcsa_assessment.view|rcsa.view')->name('rcsa.landing');

    /*
     * The offline round trip of §10.4, nested under the assessment because that
     * is what it belongs to. Gated on `rcsa_assessment.complete` throughout —
     * taking your own unit's assessment away to fill in is part of doing it,
     * and requiring `rcsa_export.bulk` would mean branch staff could not use
     * the feature built for exactly their connectivity.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/assessments/{assessment}')->name('rcsa.round-trip.')->group(function () {
        Route::get('working-copy', [RcsaExportController::class, 'workingCopy'])
            ->middleware('permission:rcsa_assessment.complete')->name('working-copy');

        Route::post('round-trip', [RcsaRoundTripController::class, 'store'])
            ->middleware('permission:rcsa_assessment.complete')->name('store');

        Route::get('round-trip/{batch}', [RcsaRoundTripController::class, 'show'])
            ->middleware('permission:rcsa_assessment.complete')->name('show');

        Route::post('round-trip/{batch}/rows/{row}', [RcsaRoundTripController::class, 'resolve'])
            ->middleware('permission:rcsa_assessment.complete')->name('resolve');

        Route::post('round-trip/{batch}/apply', [RcsaRoundTripController::class, 'apply'])
            ->middleware('permission:rcsa_assessment.complete')->name('apply');
    });

    /* ------------------------------------------------------------------ */
    /*  RCSA v2 — the action-plan register (plan §9.3) */
    /* ------------------------------------------------------------------ */
    /*
     * IT OUTLIVES THE CYCLE, so it is not nested under one. A plan raised in
     * 2026 H1 and due in October is still the ORM's business in H2, and the
     * register is the screen that says so.
     *
     * `close` (the owner's claim) and `verify` (the second line accepting it)
     * are separate permissions, and the policy stops one person doing both on
     * the same plan even where they hold both.
     */
    Route::middleware('feature:rcsa_v2')->prefix('rcsa/action-plans')->name('rcsa.action-plans.')->group(function () {
        Route::get('/', [RcsaActionPlanController::class, 'index'])
            ->middleware('permission:rcsa_actionplan.view')->name('index');

        Route::patch('{plan}/progress', [RcsaActionPlanController::class, 'progress'])
            ->middleware('permission:rcsa_actionplan.update')->name('progress');

        Route::post('{plan}/complete', [RcsaActionPlanController::class, 'complete'])
            ->middleware('permission:rcsa_actionplan.update')->name('complete');

        Route::post('{plan}/extension', [RcsaActionPlanController::class, 'requestExtension'])
            ->middleware('permission:rcsa_actionplan.update')->name('extension');

        Route::post('{plan}/extension/decide', [RcsaActionPlanController::class, 'decideExtension'])
            ->middleware('permission:rcsa_actionplan.close')->name('extension.decide');

        Route::post('{plan}/verify', [RcsaActionPlanController::class, 'verify'])
            ->middleware('permission:rcsa_actionplan.verify')->name('verify');

        // Phase 3: evidence file upload & download on RCSA action plans.
        Route::post('{plan}/evidence', [RcsaActionPlanController::class, 'uploadEvidence'])
            ->middleware('permission:rcsa_actionplan.update')->name('evidence.store');

        Route::get('{plan}/evidence/{evidenceId}/download', [RcsaActionPlanController::class, 'downloadEvidence'])
            ->middleware('permission:rcsa_actionplan.view')->name('evidence.download');
    });

    /* ------------------------------------------------------------------ */
    /*  Analysis */
    /* ------------------------------------------------------------------ */
    Route::middleware('permission:analysis.view')->group(function () {
        Route::get('analysis/heatmap', [AnalysisController::class, 'heatmap'])->name('risk.analysis.heatmap');
        Route::get('analysis/bowtie', [AnalysisController::class, 'bowtie'])->name('risk.analysis.bowtie');
        Route::get('analysis/trends', [AnalysisController::class, 'trends'])->name('risk.analysis.trends');
        Route::get('analysis/correlation', [AnalysisController::class, 'correlation'])->name('risk.analysis.correlation');
    });

    /* ------------------------------------------------------------------ */
    /*  Reports */
    /* ------------------------------------------------------------------ */
    Route::get('reports/executive', [ReportController::class, 'executive'])
        ->middleware('permission:report.view')->name('risk.reports.executive');
    Route::get('reports/board', [ReportController::class, 'board'])
        ->middleware('permission:report.view')->name('risk.reports.board');
    Route::get('reports/regulatory', [ReportController::class, 'regulatory'])
        ->middleware('permission:report.view')->name('risk.reports.regulatory');
    Route::get('reports/custom', [ReportController::class, 'custom'])
        ->middleware('permission:report.view')->name('risk.reports.custom');
    Route::match(['get', 'post'], 'reports/custom/generate', [ReportController::class, 'generateCustom'])
        ->middleware('permission:report.generate')->name('risk.reports.custom.generate');

    // Queued document generation and the stored-artifact download.
    Route::get('reports/library', [ReportController::class, 'library'])
        ->middleware('permission:report.view')->name('risk.reports.library');
    Route::post('reports/queue', [ReportController::class, 'queue'])
        ->middleware('permission:report.generate')->name('risk.reports.queue');
    Route::get('reports/{report}/status', [ReportController::class, 'status'])
        ->middleware('permission:report.view')->name('risk.reports.status');
    Route::get('reports/{report}/status.json', [ReportController::class, 'statusJson'])
        ->middleware('permission:report.view')->name('risk.reports.status-json');
    Route::get('reports/{report}/download', [ReportController::class, 'download'])
        ->middleware('permission:report.view')->name('risk.reports.download');

    // Board pack section configuration — order and inclusion, per organization.
    Route::get('reports/board-pack/sections', [ReportController::class, 'boardPackSections'])
        ->middleware('permission:report.view')->name('risk.reports.board-pack.sections');
    Route::put('reports/board-pack/sections', [ReportController::class, 'updateBoardPackSections'])
        ->middleware('permission:report.generate')->name('risk.reports.board-pack.sections.update');

    /* ------------------------------------------------------------------ */
    /*  AI Intelligence */
    /* ------------------------------------------------------------------ */
    // The three intelligence screens are gated by config('features.ai_intelligence')
    // in ADDITION to the permission check: they 404 outright unless the
    // environment has explicitly opted in. AI tools health is not gated —
    // it reports on the LLM connection, which is a separate concern.
    Route::middleware(['permission:ai.view', 'feature:ai_intelligence'])->group(function () {
        Route::get('ai/predictive', [AiIntelligenceController::class, 'predictive'])->name('risk.ai.predictive');
        Route::get('ai/radar', [AiIntelligenceController::class, 'radar'])->name('risk.ai.radar');
        Route::get('ai/regulatory-pulse', [AiIntelligenceController::class, 'regulatoryPulse'])->name('risk.ai.regulatory-pulse');
    });

    Route::middleware('permission:ai.view')->group(function () {
        Route::get('ai/tools/health', [AiToolsController::class, 'health'])->name('risk.ai.tools.health');
    });

    /* ------------------------------------------------------------------ */
    /*  Emerging risk register (what the Risk Radar plots) */
    /* ------------------------------------------------------------------ */
    // Not feature-gated: the register is a plain register, useful with or
    // without the radar screen in front of it. It reuses the risk.* permission
    // set — an emerging risk is a register object.
    Route::get('emerging-risks', [EmergingRiskController::class, 'index'])
        ->middleware('permission:risk.view')->name('risk.emerging.index');
    Route::get('emerging-risks/create', [EmergingRiskController::class, 'create'])
        ->middleware('permission:risk.create')->name('risk.emerging.create');
    Route::post('emerging-risks', [EmergingRiskController::class, 'store'])
        ->middleware('permission:risk.create')->name('risk.emerging.store');
    Route::get('emerging-risks/{emerging}/edit', [EmergingRiskController::class, 'edit'])
        ->middleware('permission:risk.edit')->name('risk.emerging.edit');
    Route::put('emerging-risks/{emerging}', [EmergingRiskController::class, 'update'])
        ->middleware('permission:risk.edit')->name('risk.emerging.update');
    Route::post('emerging-risks/{emerging}/review', [EmergingRiskController::class, 'review'])
        ->middleware('permission:risk.edit')->name('risk.emerging.review');
    Route::delete('emerging-risks/{emerging}', [EmergingRiskController::class, 'destroy'])
        ->middleware('permission:risk.delete')->name('risk.emerging.destroy');

    // Live LLM calls: separate permission, because these spend tokens and can
    // echo record content back to the caller.
    Route::middleware('permission:ai.use')->group(function () {
        Route::post('ai/tools/risk-statement', [AiToolsController::class, 'riskStatement'])->name('risk.ai.tools.risk-statement');
        Route::post('ai/tools/control-recommendations', [AiToolsController::class, 'controlRecommendations'])->name('risk.ai.tools.control-recommendations');
        Route::post('ai/tools/kri-suggestions', [AiToolsController::class, 'kriSuggestions'])->name('risk.ai.tools.kri-suggestions');
        Route::post('ai/tools/control-description', [AiToolsController::class, 'controlDescription'])->name('risk.ai.tools.control-description');
        Route::post('ai/tools/treatment-description', [AiToolsController::class, 'treatmentDescription'])->name('risk.ai.tools.treatment-description');
        Route::post('ai/tools/kri-description', [AiToolsController::class, 'kriDescription'])->name('risk.ai.tools.kri-description');
        Route::post('ai/tools/executive-narrative', [AiToolsController::class, 'executiveNarrative'])->name('risk.ai.tools.executive-narrative');
    });

    /* ------------------------------------------------------------------ */
    /*  Exports (CSV downloads) */
    /* ------------------------------------------------------------------ */
    Route::middleware('permission:report.export')->group(function () {
        Route::get('export/dashboard', [ExportController::class, 'dashboard'])->name('risk.export.dashboard');
        Route::get('export/register', [ExportController::class, 'risks'])->name('risk.export.register');
        Route::get('export/assessments', [ExportController::class, 'assessments'])->name('risk.export.assessments');
        Route::get('export/controls', [ExportController::class, 'controls'])->name('risk.export.controls');
        Route::get('export/appetite', [ExportController::class, 'appetite'])->name('risk.export.appetite');
        Route::get('export/rcsa-matrix', [ExportController::class, 'rcsaMatrix'])->name('risk.export.rcsa-matrix');
        Route::get('export/issues', [ExportController::class, 'issues'])->name('risk.export.issues');
        Route::get('export/issues-ageing', [ExportController::class, 'issuesAgeing'])->name('risk.export.issues-ageing');
        Route::get('export/loss-events', [ExportController::class, 'lossEvents'])->name('risk.export.loss-events');
        Route::get('export/quantification-results', [ExportController::class, 'quantificationResults'])->name('risk.export.quantification-results');
    });

    /* ------------------------------------------------------------------ */
    /*  Approvals */
    /* ------------------------------------------------------------------ */
    Route::get('approvals', [ApprovalController::class, 'dashboard'])
        ->middleware('permission:approval.view')->name('risk.approvals.dashboard');
    Route::get('approvals/history', [ApprovalController::class, 'history'])
        ->middleware('permission:approval.view')->name('risk.approvals.history');
    Route::post('approvals/{approval}/approve', [ApprovalController::class, 'approve'])
        ->middleware('permission:approval.act')->name('risk.approvals.approve');
    Route::post('approvals/{approval}/reject', [ApprovalController::class, 'reject'])
        ->middleware('permission:approval.act')->name('risk.approvals.reject');

    /* ------------------------------------------------------------------ */
    /*  Control Testing */
    /* ------------------------------------------------------------------ */
    Route::get('control-tests/dashboard', [ControlTestController::class, 'dashboard'])
        ->middleware('permission:control_test.view')->name('risk.control-tests.dashboard');
    Route::get('control-tests', [ControlTestController::class, 'index'])
        ->middleware('permission:control_test.view')->name('risk.control-tests.index');
    Route::get('control-tests/create', [ControlTestController::class, 'create'])
        ->middleware('permission:control_test.create')->name('risk.control-tests.create');
    Route::post('control-tests', [ControlTestController::class, 'store'])
        ->middleware('permission:control_test.create')->name('risk.control-tests.store');
    Route::get('control-tests/{controlTest}', [ControlTestController::class, 'show'])
        ->middleware('permission:control_test.view')->name('risk.control-tests.show');
    Route::get('control-tests/{controlTest}/edit', [ControlTestController::class, 'edit'])
        ->middleware('permission:control_test.edit')->name('risk.control-tests.edit');
    Route::put('control-tests/{controlTest}', [ControlTestController::class, 'update'])
        ->middleware('permission:control_test.edit')->name('risk.control-tests.update');
    Route::post('control-tests/{controlTest}/start', [ControlTestController::class, 'startTest'])
        ->middleware('permission:control_test.execute')->name('risk.control-tests.start');
    Route::post('control-tests/{controlTest}/complete', [ControlTestController::class, 'completeTest'])
        ->middleware('permission:control_test.execute')->name('risk.control-tests.complete');
    Route::post('control-tests/{controlTest}/review', [ControlTestController::class, 'reviewTest'])
        ->middleware('permission:control_test.review')->name('risk.control-tests.review');
    Route::post('control-tests/{controlTest}/resubmit', [ControlTestController::class, 'resubmit'])
        ->middleware('permission:control_test.execute')->name('risk.control-tests.resubmit');
    Route::post('control-tests/{controlTest}/evidence', [ControlTestController::class, 'uploadEvidence'])
        ->middleware('permission:control_test.execute')->name('risk.control-tests.upload-evidence');
    Route::get('control-tests/{controlTest}/evidence/{evidence}/download', [ControlTestController::class, 'downloadEvidence'])
        ->middleware('permission:control_test.view')->name('risk.control-tests.download-evidence');

    /* ------------------------------------------------------------------ */
    /*  Assessment Campaigns */
    /* ------------------------------------------------------------------ */
    Route::get('campaigns/dashboard', [CampaignController::class, 'dashboard'])
        ->middleware('permission:campaign.view')->name('risk.campaigns.dashboard');
    Route::get('campaigns', [CampaignController::class, 'index'])
        ->middleware('permission:campaign.view')->name('risk.campaigns.index');
    Route::get('campaigns/create', [CampaignController::class, 'create'])
        ->middleware('permission:campaign.create')->name('risk.campaigns.create');
    Route::post('campaigns', [CampaignController::class, 'store'])
        ->middleware('permission:campaign.create')->name('risk.campaigns.store');
    Route::get('campaigns/assignments/{assignment}/submission', [CampaignController::class, 'submission'])
        ->middleware('permission:campaign.view')->name('risk.campaigns.submission');
    Route::get('campaigns/assignments/{assignment}/respond', [CampaignController::class, 'respond'])
        ->middleware('permission:campaign.respond')->name('risk.campaigns.respond');
    Route::post('campaigns/assignments/{assignment}/submit', [CampaignController::class, 'submitResponse'])
        ->middleware('permission:campaign.respond')->name('risk.campaigns.submit-response');
    Route::post('campaigns/assignments/{assignment}/review', [CampaignController::class, 'reviewAssignment'])
        ->middleware('permission:campaign.review')->name('risk.campaigns.review-assignment');
    Route::get('campaigns/{campaign}', [CampaignController::class, 'show'])
        ->middleware('permission:campaign.view')->name('risk.campaigns.show');
    Route::post('campaigns/{campaign}/assignments', [CampaignController::class, 'addAssignment'])
        ->middleware('permission:campaign.manage')->name('risk.campaigns.add-assignment');
    Route::post('campaigns/{campaign}/launch', [CampaignController::class, 'launch'])
        ->middleware('permission:campaign.manage')->name('risk.campaigns.launch');
    Route::post('campaigns/{campaign}/close', [CampaignController::class, 'closeCampaign'])
        ->middleware('permission:campaign.manage')->name('risk.campaigns.close');

    /* ------------------------------------------------------------------ */
    /*  Questionnaire Engine */
    /* ------------------------------------------------------------------ */
    Route::get('questionnaires', [QuestionnaireController::class, 'index'])
        ->middleware('permission:questionnaire.view')->name('risk.questionnaires.index');
    Route::get('questionnaires/create', [QuestionnaireController::class, 'create'])
        ->middleware('permission:questionnaire.create')->name('risk.questionnaires.create');
    Route::post('questionnaires', [QuestionnaireController::class, 'store'])
        ->middleware('permission:questionnaire.create')->name('risk.questionnaires.store');
    Route::get('questionnaires/{questionnaire}', [QuestionnaireController::class, 'show'])
        ->middleware('permission:questionnaire.view')->name('risk.questionnaires.show');
    Route::get('questionnaires/{questionnaire}/edit', [QuestionnaireController::class, 'edit'])
        ->middleware('permission:questionnaire.edit')->name('risk.questionnaires.edit');
    Route::post('questionnaires/{questionnaire}/sections', [QuestionnaireController::class, 'addSection'])
        ->middleware('permission:questionnaire.edit')->name('risk.questionnaires.add-section');
    Route::post('questionnaires/sections/{section}/questions', [QuestionnaireController::class, 'addQuestion'])
        ->middleware('permission:questionnaire.edit')->name('risk.questionnaires.add-question');
    Route::delete('questionnaires/questions/{question}', [QuestionnaireController::class, 'removeQuestion'])
        ->middleware('permission:questionnaire.edit')->name('risk.questionnaires.remove-question');
    Route::post('questionnaires/{questionnaire}/publish', [QuestionnaireController::class, 'publish'])
        ->middleware('permission:questionnaire.publish')->name('risk.questionnaires.publish');
    Route::get('question-library', [QuestionnaireController::class, 'library'])
        ->middleware('permission:questionnaire.view')->name('risk.questionnaires.library');
    Route::post('question-library', [QuestionnaireController::class, 'storeLibraryQuestion'])
        ->middleware('permission:questionnaire.create')->name('risk.questionnaires.store-library');

    /* ------------------------------------------------------------------ */
    /*  Workflow Engine */
    /* ------------------------------------------------------------------ */
    Route::get('workflows/dashboard', [WorkflowController::class, 'dashboard'])
        ->middleware('permission:workflow.view')->name('risk.workflows.dashboard');
    Route::get('workflows/definitions', [WorkflowController::class, 'definitions'])
        ->middleware('permission:workflow.view')->name('risk.workflows.definitions');
    Route::get('workflows/definitions/create', [WorkflowController::class, 'createDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.create-definition');
    Route::post('workflows/definitions', [WorkflowController::class, 'storeDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.store-definition');
    // WP-06: the designer. Editing a PUBLISHED definition opens a draft of the
    // next version rather than mutating the one running instances are pinned to.
    Route::get('workflows/definitions/{definition}/design', [WorkflowController::class, 'editDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.edit-definition');
    // Phase 6.5: the designer posts the whole graph here. Two routes rather
    // than one because a design saved for the first time has no definition to
    // address yet.
    Route::post('workflows/definitions/design', [WorkflowController::class, 'updateDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.create-design');
    Route::put('workflows/definitions/{definition}/design', [WorkflowController::class, 'updateDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.save-design');
    Route::post('workflows/definitions/{definition}/publish', [WorkflowController::class, 'publishDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.publish-definition');
    Route::post('workflows/definitions/{definition}/unpublish', [WorkflowController::class, 'unpublishDefinition'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.unpublish-definition');
    Route::post('workflows/start', [WorkflowController::class, 'startWorkflow'])
        ->middleware('permission:workflow.manage')->name('risk.workflows.start');
    Route::get('workflows/{instance}', [WorkflowController::class, 'showInstance'])
        ->middleware('permission:workflow.view')->name('risk.workflows.show-instance');
    Route::post('workflows/{instance}/act', [WorkflowController::class, 'actOnWorkflow'])
        ->middleware('permission:workflow.act')->name('risk.workflows.act');

    /* ------------------------------------------------------------------ */
    /*  My tasks (WP-06 TASK 5 — the foundation for My Responsibilities) */
    /* ------------------------------------------------------------------ */
    Route::get('my-tasks', [MyTaskController::class, 'index'])
        ->middleware('permission:task.view')->name('risk.my-tasks.index');
    Route::get('my-tasks/{task}', [MyTaskController::class, 'show'])
        ->middleware('permission:task.view')->name('risk.my-tasks.show');
    Route::post('my-tasks/{task}/act', [MyTaskController::class, 'act'])
        ->middleware('permission:task.act')->name('risk.my-tasks.act');
    Route::post('my-tasks/{task}/delegate', [MyTaskController::class, 'delegate'])
        ->middleware('permission:task.act')->name('risk.my-tasks.delegate');
    Route::post('my-tasks/{task}/return', [MyTaskController::class, 'returnForRework'])
        ->middleware('permission:task.act')->name('risk.my-tasks.return');

    /* ------------------------------------------------------------------ */
    /*  Regulatory Compliance */
    /* ------------------------------------------------------------------ */
    Route::get('regulatory/dashboard', [RegulatoryComplianceController::class, 'dashboard'])
        ->middleware('permission:regulatory.view')->name('risk.regulatory.dashboard');
    Route::get('regulatory/calendar', [RegulatoryComplianceController::class, 'calendar'])
        ->middleware('permission:regulatory.view')->name('risk.regulatory.calendar');
    Route::get('regulatory/deadlines', [RegulatoryComplianceController::class, 'deadlines'])
        ->middleware('permission:regulatory.view')->name('risk.regulatory.deadlines');
    Route::get('regulatory/deadlines/create', [RegulatoryComplianceController::class, 'createDeadline'])
        ->middleware('permission:regulatory.manage')->name('risk.regulatory.create-deadline');
    Route::post('regulatory/deadlines', [RegulatoryComplianceController::class, 'storeDeadline'])
        ->middleware('permission:regulatory.manage')->name('risk.regulatory.store-deadline');
    Route::post('regulatory/deadlines/{deadline}/filing', [RegulatoryComplianceController::class, 'submitFiling'])
        ->middleware('permission:regulatory.file')->name('risk.regulatory.submit-filing');
    Route::get('regulatory/circulars', [RegulatoryComplianceController::class, 'circulars'])
        ->middleware('permission:regulatory.view')->name('risk.regulatory.circulars');
    Route::get('regulatory/circulars/create', [RegulatoryComplianceController::class, 'createCircular'])
        ->middleware('permission:regulatory.manage')->name('risk.regulatory.create-circular');
    Route::post('regulatory/circulars', [RegulatoryComplianceController::class, 'storeCircular'])
        ->middleware('permission:regulatory.manage')->name('risk.regulatory.store-circular');
    Route::get('regulatory/circulars/{circular}', [RegulatoryComplianceController::class, 'showCircular'])
        ->middleware('permission:regulatory.view')->name('risk.regulatory.show-circular');
    Route::patch('regulatory/circulars/{circular}/compliance', [RegulatoryComplianceController::class, 'updateCompliance'])
        ->middleware('permission:regulatory.manage')->name('risk.regulatory.update-compliance');
    Route::get('regulatory/taxonomy', [RegulatoryComplianceController::class, 'taxonomyIndex'])
        ->middleware('permission:regulatory.view')->name('risk.regulatory.taxonomy');
    Route::post('regulatory/taxonomy', [RegulatoryComplianceController::class, 'storeTaxonomy'])
        ->middleware('permission:regulatory.manage')->name('risk.regulatory.store-taxonomy');

    /* ------------------------------------------------------------------ */
    /*  Data Import */
    /* ------------------------------------------------------------------ */
    Route::get('imports', [DataImportController::class, 'index'])
        ->middleware('permission:import.view')->name('risk.imports.index');
    Route::get('imports/create', [DataImportController::class, 'create'])
        ->middleware('permission:import.create')->name('risk.imports.create');
    Route::post('imports/upload', [DataImportController::class, 'upload'])
        ->middleware('permission:import.create')->name('risk.imports.upload');
    Route::post('imports/{import}/process', [DataImportController::class, 'processImport'])
        ->middleware('permission:import.process')->name('risk.imports.process');

    /* ------------------------------------------------------------------ */
    /*  Third-Party Risk Management (TPRM), behind `tprm` */
    /* ------------------------------------------------------------------ */
    /*
     * `feature:tprm` 404s when the flag is off, so on a default install these
     * URLs do not exist. Every route carries a permission, per standard §2 and
     * RouteAuthorizationTest.
     *
     * The three that are not plain `tprm.view` are the ones that matter:
     * raising an intake is `tprm.create`, deciding one is
     * `tprm.intake.approve`, and they are deliberately different permissions
     * because the person who prepares an intake must not be the person who
     * approves it.
     */
    Route::middleware('feature:tprm')->prefix('tprm')->name('tprm.')->group(function () {
        /*
         * The module's front door — item 10 of Phase 10.
         *
         * `tprm.view`, the same permission as the register, because somebody
         * who can see the register should land somewhere that tells them what
         * needs doing. The KRI panel on it is gated separately in the
         * controller, and adopting the nine indicators is `tprm.admin`:
         * creating KRIs in a bank's register changes their risk framework.
         */
        Route::get('/', [TprmOverviewController::class, 'index'])
            ->middleware('permission:tprm.view')->name('overview');
        Route::post('kris/adopt', [TprmOverviewController::class, 'adoptKris'])
            ->middleware('permission:tprm.admin')->name('kris.adopt');

        /* --- Third-party register (the CBN App. II §1.4 artefact) ------ */
        Route::get('third-parties', [TprmThirdPartyController::class, 'index'])
            ->middleware('permission:tprm.view')->name('third-parties.index');
        Route::get('third-parties/create', [TprmThirdPartyController::class, 'create'])
            ->middleware('permission:tprm.create')->name('third-parties.create');
        // Ahead of the {third_party} routes, or "create" and "duplicate-check"
        // bind as a slug and 404.
        Route::post('third-parties/duplicate-check', [TprmThirdPartyController::class, 'duplicateCheck'])
            ->middleware('permission:tprm.create')->name('third-parties.duplicate-check');
        Route::post('third-parties', [TprmThirdPartyController::class, 'store'])
            ->middleware('permission:tprm.create')->name('third-parties.store');
        Route::get('third-parties/{third_party}', [TprmThirdPartyController::class, 'show'])
            ->middleware('permission:tprm.view')->name('third-parties.show');
        Route::get('third-parties/{third_party}/edit', [TprmThirdPartyController::class, 'edit'])
            ->middleware('permission:tprm.edit')->name('third-parties.edit');
        Route::put('third-parties/{third_party}', [TprmThirdPartyController::class, 'update'])
            ->middleware('permission:tprm.edit')->name('third-parties.update');
        Route::post('third-parties/{third_party}/status', [TprmThirdPartyController::class, 'changeStatus'])
            ->middleware('permission:tprm.edit')->name('third-parties.status');
        Route::post('third-parties/{third_party}/portal-invitations', [TprmThirdPartyController::class, 'invitePortalUser'])
            ->middleware('permission:tprm.edit')->name('third-parties.portal-invitations.store');

        /* --- Engagement register and workspace ------------------------ */
        Route::get('engagements', [TprmEngagementController::class, 'index'])
            ->middleware('permission:tprm.view')->name('engagements.index');
        Route::get('engagements/{engagement}', [TprmEngagementController::class, 'show'])
            ->middleware('permission:tprm.view')->name('engagements.show');

        /* --- Intake --------------------------------------------------- */
        Route::get('intake', [TprmIntakeController::class, 'index'])
            ->middleware('permission:tprm.view')->name('intake.index');
        Route::get('intake/new', [TprmIntakeController::class, 'create'])
            ->middleware('permission:tprm.create')->name('intake.create');
        // The live tier preview. `tprm.create` rather than `tprm.view`: it
        // runs the scoring engine over arbitrary posted answers, which is a
        // capability, not a read.
        Route::post('intake/preview', [TprmIntakeController::class, 'preview'])
            ->middleware('permission:tprm.create')->name('intake.preview');
        Route::post('intake', [TprmIntakeController::class, 'store'])
            ->middleware('permission:tprm.create')->name('intake.store');
        Route::post('intake/{engagement}/approve', [TprmIntakeController::class, 'approve'])
            ->middleware('permission:tprm.intake.approve')->name('intake.approve');
        Route::post('intake/{engagement}/reject', [TprmIntakeController::class, 'reject'])
            ->middleware('permission:tprm.intake.approve')->name('intake.reject');

        /* --- Tier overrides and the override register ------------------ */
        /*
         * `tprm.tier.override` sits with the CRO rather than the programme
         * manager: raising a tier is deciding a vendor needs more scrutiny
         * than the model gives it, and the register below is what the risk
         * committee reads (FR-TIER-04).
         */
        Route::post('engagements/{engagement}/tier-override', [TprmEngagementController::class, 'overrideTier'])
            ->middleware('permission:tprm.tier.override')->name('engagements.tier-override');
        Route::delete('engagements/{engagement}/tier-override', [TprmEngagementController::class, 'clearOverride'])
            ->middleware('permission:tprm.tier.override')->name('engagements.tier-override.clear');
        Route::get('overrides', [TprmEngagementController::class, 'overrideRegister'])
            ->middleware('permission:tprm.view')->name('overrides.index');

        /* --- Bulk import (FR-TPR-09) ----------------------------------- */
        Route::get('imports', [TprmImportController::class, 'index'])
            ->middleware('permission:tprm.create')->name('imports.index');
        Route::post('imports', [TprmImportController::class, 'store'])
            ->middleware('permission:tprm.create')->name('imports.store');
        Route::get('imports/{batch}', [TprmImportController::class, 'show'])
            ->middleware('permission:tprm.create')->name('imports.show');
        Route::post('imports/{batch}/dry-run', [TprmImportController::class, 'dryRun'])
            ->middleware('permission:tprm.create')->name('imports.dry-run');
        Route::post('imports/{batch}/commit', [TprmImportController::class, 'commit'])
            ->middleware('permission:tprm.create')->name('imports.commit');
        Route::post('imports/{batch}/roll-back', [TprmImportController::class, 'rollBack'])
            ->middleware('permission:tprm.create')->name('imports.roll-back');

        /* --- Assessments (Phase 2) ------------------------------------- */
        /*
         * Four permissions rather than one, because issuing a questionnaire,
         * reviewing an answer and validating the score it produces are
         * different acts by different people. Validation in particular is the
         * moment an assurance number becomes the one a residual risk is
         * computed from.
         */
        Route::get('assessments', [TprmAssessmentController::class, 'index'])
            ->middleware('permission:tprm.assessment.view')->name('assessments.index');
        Route::post('assessments', [TprmAssessmentController::class, 'store'])
            ->middleware('permission:tprm.assessment.issue')->name('assessments.store');
        Route::get('assessments/{assessment}', [TprmAssessmentController::class, 'show'])
            ->middleware('permission:tprm.assessment.view')->name('assessments.show');
        Route::post('assessments/{assessment}/send', [TprmAssessmentController::class, 'send'])
            ->middleware('permission:tprm.assessment.issue')->name('assessments.send');
        Route::post('assessments/{assessment}/responses/{response}/review', [TprmAssessmentController::class, 'review'])
            ->middleware('permission:tprm.assessment.review')->name('assessments.review');
        Route::post('assessments/{assessment}/clarify', [TprmAssessmentController::class, 'requestClarification'])
            ->middleware('permission:tprm.assessment.review')->name('assessments.clarify');
        Route::post('assessments/{assessment}/validate', [TprmAssessmentController::class, 'validateAssessment'])
            ->middleware('permission:tprm.assessment.validate')->name('assessments.validate');

        /* --- Evidence library (Phase 3) -------------------------------- */
        /*
         * `tprm.evidence.confirm` is deliberately separate from
         * `tprm.evidence.upload`. Uploading a SOC 2 is filing; confirming what
         * a machine read out of it applies pre-answers, findings and internal
         * obligations to the register, and the second is the act a supervisor
         * would ask who performed.
         *
         * The download route carries BOTH `signed` and the view permission,
         * and the two do different jobs. The signature bounds the link in
         * time — five minutes, so a URL pasted into a chat is dead by the time
         * anyone else opens it. The permission bounds it by person, so a link
         * forwarded inside that window still refuses a colleague who may not
         * see this vendor's evidence.
         *
         * An earlier version of this route omitted the permission on the
         * argument that the signature was the authorisation. `RouteAuthorizationTest`
         * refused it, and the guard was right: a bearer token that anyone in
         * possession of can redeem is not authorisation, it is a lock with the
         * key taped to it.
         */
        Route::get('documents', [TprmDocumentController::class, 'index'])
            ->middleware('permission:tprm.evidence.view')->name('documents.index');
        Route::post('documents', [TprmDocumentController::class, 'store'])
            ->middleware('permission:tprm.evidence.upload')->name('documents.store');
        Route::get('documents/{document}', [TprmDocumentController::class, 'show'])
            ->middleware('permission:tprm.evidence.view')->name('documents.show');
        Route::get('documents/{document}/download', [TprmDocumentController::class, 'download'])
            ->middleware(['signed', 'permission:tprm.evidence.view'])->name('documents.download');
        Route::post('documents/{document}/replace', [TprmDocumentController::class, 'replace'])
            ->middleware('permission:tprm.evidence.upload')->name('documents.replace');
        Route::post('documents/{document}/extract', [TprmDocumentController::class, 'extract'])
            ->middleware('permission:tprm.evidence.confirm')->name('documents.extract');
        Route::post('documents/{document}/manual', [TprmDocumentController::class, 'enterManually'])
            ->middleware('permission:tprm.evidence.confirm')->name('documents.manual');
        Route::post('documents/{document}/extractions/{extraction}/confirm', [TprmDocumentController::class, 'confirm'])
            ->middleware('permission:tprm.evidence.confirm')->name('documents.extractions.confirm');
        Route::post('documents/{document}/extractions/{extraction}/reject', [TprmDocumentController::class, 'reject'])
            ->middleware('permission:tprm.evidence.confirm')->name('documents.extractions.reject');
        // The SECOND confirmation. Separate route, separate click, because it
        // is a separate judgement — see Soc2Cascade.
        Route::post('documents/{document}/cascade', [TprmDocumentController::class, 'applyCascade'])
            ->middleware('permission:tprm.evidence.confirm')->name('documents.cascade');

        /* --- Questionnaire builder (FR-ASM-01, FR-ASM-05) -------------- */
        Route::get('templates', [TprmQuestionnaireController::class, 'index'])
            ->middleware('permission:tprm.assessment.view')->name('templates.index');
        // Ahead of {template}, or "preview-rule" binds as a template id.
        Route::post('templates/preview-rule', [TprmQuestionnaireController::class, 'previewRule'])
            ->middleware('permission:tprm.assessment.view')->name('templates.preview-rule');
        Route::get('templates/{template}', [TprmQuestionnaireController::class, 'show'])
            ->middleware('permission:tprm.assessment.view')->name('templates.show');
        Route::post('templates/{template}/clone', [TprmQuestionnaireController::class, 'clone'])
            ->middleware('permission:tprm.questionnaire.manage')->name('templates.clone');
        Route::post('templates/{template}/publish', [TprmQuestionnaireController::class, 'publish'])
            ->middleware('permission:tprm.questionnaire.manage')->name('templates.publish');

        /* --- Contracts, clauses and obligations (Phase 4) --------------- */
        /*
         * `tprm.contract.view` is wide — a relationship owner needs to see
         * what the agreement commits them to. `tprm.contract.manage` records
         * and amends it. Waiving a blocking clause is neither: it is
         * `tprm.waiver.approve`, held by the risk function, because it admits
         * a vendor a required term does not cover and lands on the override
         * register the risk committee reads.
         */
        Route::get('contracts', [TprmContractController::class, 'index'])
            ->middleware('permission:tprm.contract.view')->name('contracts.index');
        Route::get('contracts/{contract}', [TprmContractController::class, 'show'])
            ->middleware('permission:tprm.contract.view')->name('contracts.show');
        Route::get('contracts/{contract}/gap-report', [TprmContractController::class, 'gapReport'])
            ->middleware('permission:tprm.contract.view')->name('contracts.gap-report');
        Route::post('engagements/{engagement}/contracts', [TprmContractController::class, 'store'])
            ->middleware('permission:tprm.contract.manage')->name('contracts.store');
        Route::put('contracts/{contract}', [TprmContractController::class, 'update'])
            ->middleware('permission:tprm.contract.manage')->name('contracts.update');
        Route::post('contracts/{contract}/analyse', [TprmContractController::class, 'analyse'])
            ->middleware('permission:tprm.contract.manage')->name('contracts.analyse');
        Route::post('contracts/{contract}/clauses/{clause}/determine', [TprmContractController::class, 'determineClause'])
            ->middleware('permission:tprm.contract.manage')->name('contracts.clauses.determine');
        Route::post('contracts/{contract}/clause-rows/{contractClause}/review', [TprmContractController::class, 'reviewClause'])
            ->middleware('permission:tprm.contract.manage')->name('contracts.clauses.review');
        Route::post('contracts/{contract}/clause-rows/{contractClause}/waive', [TprmContractController::class, 'waiveClause'])
            ->middleware('permission:tprm.waiver.approve')->name('contracts.clauses.waive');
        Route::post('contracts/{contract}/obligations', [TprmContractController::class, 'generateObligations'])
            ->middleware('permission:tprm.contract.manage')->name('contracts.obligations.generate');

        Route::get('obligations', [TprmObligationController::class, 'index'])
            ->middleware('permission:tprm.contract.view')->name('obligations.index');
        Route::post('obligations/{obligation}/satisfy', [TprmObligationController::class, 'satisfy'])
            ->middleware('permission:tprm.contract.manage')->name('obligations.satisfy');
        Route::post('obligations/{obligation}/assign', [TprmObligationController::class, 'assign'])
            ->middleware('permission:tprm.contract.manage')->name('obligations.assign');
        Route::post('obligations/{obligation}/breach', [TprmObligationController::class, 'breach'])
            ->middleware('permission:tprm.contract.manage')->name('obligations.breach');

        /* --- Service levels (FR-CTR-07) -------------------------------- */
        Route::get('engagements/{engagement}/slas', [TprmSlaController::class, 'index'])
            ->middleware('permission:tprm.contract.view')->name('slas.index');
        Route::post('engagements/{engagement}/slas', [TprmSlaController::class, 'store'])
            ->middleware('permission:tprm.contract.manage')->name('slas.store');
        Route::post('engagements/{engagement}/slas/import', [TprmSlaController::class, 'import'])
            ->middleware('permission:tprm.contract.manage')->name('slas.import');
        Route::post('slas/{sla}/measurements', [TprmSlaController::class, 'recordMeasurement'])
            ->middleware('permission:tprm.contract.manage')->name('slas.measurements.store');

        /* --- PCI DSS 12.8.5 responsibility matrix (FR-CTR-08) ---------- */
        Route::get('engagements/{engagement}/pci-matrix', [TprmPciMatrixController::class, 'show'])
            ->middleware('permission:tprm.contract.view')->name('pci-matrix.show');
        Route::get('engagements/{engagement}/pci-matrix/export', [TprmPciMatrixController::class, 'export'])
            ->middleware('permission:tprm.contract.view')->name('pci-matrix.export');
        Route::post('engagements/{engagement}/pci-matrix/prepopulate', [TprmPciMatrixController::class, 'prepopulate'])
            ->middleware('permission:tprm.contract.manage')->name('pci-matrix.prepopulate');
        Route::post('engagements/{engagement}/pci-matrix/{row}/confirm', [TprmPciMatrixController::class, 'confirm'])
            ->middleware('permission:tprm.contract.manage')->name('pci-matrix.confirm');

        /* --- Findings and risk acceptance (Phase 5) --------------------- */
        /*
         * `tprm.finding.accept_risk` is not `manage` with a flag. It is the
         * authority to say the institution will carry a control failure in a
         * third party, and it belongs with the risk function rather than with
         * whoever is chasing the vendor. `RiskAcceptanceService` checks a
         * severity-specific permission again on top of the route's, because a
         * Critical acceptance is a different decision from a Low one.
         */
        Route::get('findings', [TprmFindingController::class, 'index'])
            ->middleware('permission:tprm.finding.view')->name('findings.index');
        Route::get('findings/{finding}', [TprmFindingController::class, 'show'])
            ->middleware('permission:tprm.finding.view')->name('findings.show');
        Route::post('engagements/{engagement}/findings', [TprmFindingController::class, 'store'])
            ->middleware('permission:tprm.finding.manage')->name('findings.store');
        Route::post('findings/{finding}/transition', [TprmFindingController::class, 'transition'])
            ->middleware('permission:tprm.finding.manage')->name('findings.transition');
        Route::post('findings/{finding}/plan', [TprmFindingController::class, 'recordPlan'])
            ->middleware('permission:tprm.finding.manage')->name('findings.plan');
        Route::post('findings/{finding}/verify', [TprmFindingController::class, 'submitForVerification'])
            ->middleware('permission:tprm.finding.manage')->name('findings.verify');
        Route::post('findings/{finding}/close', [TprmFindingController::class, 'close'])
            ->middleware('permission:tprm.finding.manage')->name('findings.close');
        Route::post('findings/{finding}/accept-risk', [TprmFindingController::class, 'acceptRisk'])
            ->middleware('permission:tprm.finding.accept_risk')->name('findings.accept-risk');
        Route::post('findings/{finding}/acceptances/{acceptance}/withdraw', [TprmFindingController::class, 'withdrawAcceptance'])
            ->middleware('permission:tprm.finding.accept_risk')->name('findings.acceptances.withdraw');

        /* --- Due diligence, screening and monitoring (Phase 6) ---------- */
        /*
         * `tprm.screening.decide` is the sharpest permission in the module.
         * Confirming a sanctions match suspends every engagement with a
         * vendor, blacklists it, forces its residual score to the maximum and
         * starts a 24-hour regulatory clock — so it sits with the AML function
         * rather than with whoever is running the onboarding.
         */
        Route::get('engagements/{engagement}/due-diligence', [TprmDueDiligenceController::class, 'show'])
            ->middleware('permission:tprm.view')->name('due-diligence.show');
        Route::post('engagements/{engagement}/due-diligence', [TprmDueDiligenceController::class, 'generate'])
            ->middleware('permission:tprm.edit')->name('due-diligence.generate');
        Route::post('due-diligence/items/{item}/complete', [TprmDueDiligenceController::class, 'completeItem'])
            ->middleware('permission:tprm.edit')->name('due-diligence.items.complete');
        Route::post('due-diligence/items/{item}/waive', [TprmDueDiligenceController::class, 'waiveItem'])
            ->middleware('permission:tprm.waiver.approve')->name('due-diligence.items.waive');
        Route::post('due-diligence/{checklist}/complete', [TprmDueDiligenceController::class, 'complete'])
            ->middleware('permission:tprm.edit')->name('due-diligence.complete');

        Route::get('screening', [TprmScreeningController::class, 'index'])
            ->middleware('permission:tprm.screening.view')->name('screening.index');
        Route::get('screening/{thirdParty}/history', [TprmScreeningController::class, 'history'])
            ->middleware('permission:tprm.screening.view')->name('screening.history');
        Route::post('screening/{thirdParty}/run', [TprmScreeningController::class, 'screen'])
            ->middleware('permission:tprm.screening.decide')->name('screening.run');
        Route::post('screening/matches/{match}/decide', [TprmScreeningController::class, 'decide'])
            ->middleware('permission:tprm.screening.decide')->name('screening.decide');

        Route::get('monitoring', [TprmMonitoringController::class, 'index'])
            ->middleware('permission:tprm.monitoring.view')->name('monitoring.index');
        Route::post('monitoring/run', [TprmMonitoringController::class, 'run'])
            ->middleware('permission:tprm.monitoring.manage')->name('monitoring.run');
        Route::post('monitoring/rules', [TprmMonitoringController::class, 'storeRule'])
            ->middleware('permission:tprm.monitoring.manage')->name('monitoring.rules.store');
        Route::put('monitoring/rules/{rule}', [TprmMonitoringController::class, 'updateRule'])
            ->middleware('permission:tprm.monitoring.manage')->name('monitoring.rules.update');
        Route::post('monitoring/alerts/{alert}/acknowledge', [TprmMonitoringController::class, 'acknowledge'])
            ->middleware('permission:tprm.monitoring.view')->name('monitoring.alerts.acknowledge');
        Route::post('monitoring/alerts/{alert}/mute', [TprmMonitoringController::class, 'mute'])
            ->middleware('permission:tprm.monitoring.manage')->name('monitoring.alerts.mute');

        /* --- Clause library settings ----------------------------------- */
        Route::get('settings/clauses', [TprmClauseLibraryController::class, 'index'])
            ->middleware('permission:tprm.contract.view')->name('clauses.index');
        Route::post('settings/clauses', [TprmClauseLibraryController::class, 'store'])
            ->middleware('permission:tprm.contract.manage')->name('clauses.store');
        Route::put('settings/clauses/{clause}', [TprmClauseLibraryController::class, 'update'])
            ->middleware('permission:tprm.contract.manage')->name('clauses.update');
        Route::delete('settings/clauses/{clause}', [TprmClauseLibraryController::class, 'destroy'])
            ->middleware('permission:tprm.contract.manage')->name('clauses.destroy');

        /* --- Ruleset editor and sandbox (FR-TIER-09) ------------------- */
        /*
         * `tprm.ruleset.manage` redefines what Critical means for every vendor
         * at once — the TPRM equivalent of `admin.scoring`, and held by the
         * same kind of person.
         */
        Route::get('settings/rulesets', [TprmRulesetController::class, 'index'])
            ->middleware('permission:tprm.ruleset.manage')->name('rulesets.index');
        Route::post('settings/rulesets/draft', [TprmRulesetController::class, 'draft'])
            ->middleware('permission:tprm.ruleset.manage')->name('rulesets.draft');
        Route::get('settings/rulesets/{ruleset}', [TprmRulesetController::class, 'show'])
            ->middleware('permission:tprm.ruleset.manage')->name('rulesets.show');
        Route::put('settings/rulesets/{ruleset}', [TprmRulesetController::class, 'update'])
            ->middleware('permission:tprm.ruleset.manage')->name('rulesets.update');
        Route::post('settings/rulesets/{ruleset}/simulate', [TprmRulesetController::class, 'simulate'])
            ->middleware('permission:tprm.ruleset.manage')->name('rulesets.simulate');
        Route::post('settings/rulesets/{ruleset}/publish', [TprmRulesetController::class, 'publish'])
            ->middleware('permission:tprm.ruleset.manage')->name('rulesets.publish');

        /*
         * Supply chain and concentration — FR-NTH.
         *
         * `chain` returns JSON rather than an Inertia page: it is the
         * drill-down a node opens, and re-rendering the whole screen to expand
         * one vendor would throw away the graph's layout every time somebody
         * looked at a branch.
         */
        Route::get('concentration', [TprmConcentrationController::class, 'index'])
            ->middleware('permission:tprm.graph.view')->name('concentration.index');
        Route::post('concentration/run', [TprmConcentrationController::class, 'run'])
            ->middleware('permission:tprm.graph.manage')->name('concentration.run');
        Route::get('concentration/chain/{thirdParty}', [TprmConcentrationController::class, 'chain'])
            ->middleware('permission:tprm.graph.view')->name('concentration.chain');
        Route::post('concentration/discover/{document}', [TprmConcentrationController::class, 'discover'])
            ->middleware('permission:tprm.graph.manage')->name('concentration.discover');
        Route::post('concentration/edges/{edge}/confirm', [TprmConcentrationController::class, 'confirmEdge'])
            ->middleware('permission:tprm.graph.manage')->name('concentration.edges.confirm');
        Route::post('concentration/edges/{edge}/reject', [TprmConcentrationController::class, 'rejectEdge'])
            ->middleware('permission:tprm.graph.manage')->name('concentration.edges.reject');

        /*
         * Incidents and their regulatory clocks — AC-07.
         *
         * `drafts.submit` is the only route in the module that stops a
         * statutory clock, and it is behind `tprm.incident.notify` — a
         * permission held by the people who can actually sign a notification.
         * Nothing is ever transmitted to a regulator from here; the route
         * records that a named officer sent it.
         */
        Route::get('incidents', [TprmIncidentController::class, 'index'])
            ->middleware('permission:tprm.incident.view')->name('incidents.index');
        Route::get('incidents/{incident}', [TprmIncidentController::class, 'show'])
            ->middleware('permission:tprm.incident.view')->name('incidents.show');
        Route::post('incidents/{incident}/assess', [TprmIncidentController::class, 'assess'])
            ->middleware('permission:tprm.incident.manage')->name('incidents.assess');
        Route::post('incidents/{incident}/drafts', [TprmIncidentController::class, 'buildDrafts'])
            ->middleware('permission:tprm.incident.manage')->name('incidents.drafts.build');
        Route::post('incidents/{incident}/loss-register', [TprmIncidentController::class, 'postToLossRegister'])
            ->middleware('permission:tprm.incident.manage')->name('incidents.loss-register');
        Route::post('incident-drafts/{draft}/approve', [TprmIncidentController::class, 'approveDraft'])
            ->middleware('permission:tprm.incident.notify')->name('incidents.drafts.approve');
        Route::post('incident-drafts/{draft}/submitted', [TprmIncidentController::class, 'recordSubmission'])
            ->middleware('permission:tprm.incident.notify')->name('incidents.drafts.submit');

        /* Exit readiness — Phase 9, and the stage every competitor skips. */
        Route::get('exit-readiness', [TprmExitReadinessController::class, 'index'])
            ->middleware('permission:tprm.exit.view')->name('exit.index');
        Route::post('exit-plans/{exitPlan}/tests', [TprmExitReadinessController::class, 'recordTest'])
            ->middleware('permission:tprm.exit.manage')->name('exit.tests.store');

        /*
         * Regulatory returns — Phase 10, FR-RPT.
         *
         * `tprm.report.view` sees a return; `tprm.report.export` produces the
         * file. They are separate because the export is the artefact that
         * leaves the building carrying a named preparer, and a reader of the
         * register is not automatically the person who files it.
         */
        Route::get('reports/cbn-register', [TprmCbnRegisterController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.cbn-register');
        Route::get('reports/cbn-register/export', [TprmCbnRegisterController::class, 'export'])
            ->middleware('permission:tprm.report.export')->name('reports.cbn-register.export');

        Route::get('reports/register-of-information', [TprmDoraRegisterController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.dora-register');
        Route::get('reports/register-of-information/export', [TprmDoraRegisterController::class, 'export'])
            ->middleware('permission:tprm.report.export')->name('reports.dora-register.export');

        Route::get('reports/ndpa-car', [TprmNdpaCarPackController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.ndpa-car');
        Route::get('reports/ndpa-car/export', [TprmNdpaCarPackController::class, 'export'])
            ->middleware('permission:tprm.report.export')->name('reports.ndpa-car.export');

        Route::get('reports/pci-pack', [TprmPciPackController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.pci-pack');
        Route::get('reports/pci-pack/export', [TprmPciPackController::class, 'export'])
            ->middleware('permission:tprm.report.export')->name('reports.pci-pack.export');

        /*
         * The Board and Risk Committee pack — FR-RPT-05.
         *
         * `transition` is the only route here NOT behind a report permission
         * at the route level: it carries both moves and authorises each one
         * separately in the controller, because signing off is `tprm.admin`
         * and submitting for review is not. Guarding the route with the
         * stronger of the two would stop a preparer submitting their own pack.
         */
        Route::get('reports/board-packs', [TprmBoardPackController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.board-packs');
        Route::post('reports/board-packs', [TprmBoardPackController::class, 'prepare'])
            ->middleware('permission:tprm.report.export')->name('reports.board-packs.prepare');
        Route::get('reports/board-packs/{boardPack}', [TprmBoardPackController::class, 'show'])
            ->middleware('permission:tprm.report.view')->name('reports.board-packs.show');
        Route::put('reports/board-packs/{boardPack}/narrative', [TprmBoardPackController::class, 'updateNarrative'])
            ->middleware('permission:tprm.report.export')->name('reports.board-packs.narrative');
        Route::post('reports/board-packs/{boardPack}/transition', [TprmBoardPackController::class, 'transition'])
            ->middleware('permission:tprm.report.view')->name('reports.board-packs.transition');
        Route::get('reports/board-packs/{boardPack}/export', [TprmBoardPackController::class, 'export'])
            ->middleware('permission:tprm.report.export')->name('reports.board-packs.export');

        /*
         * Programme maturity — FR-RPT-06.
         *
         * Reading is `tprm.report.view`, because the point of a maturity
         * self-assessment is that the business units it describes can see it.
         * SCORING IS `tprm.admin`: the number recorded here is what a
         * regulator is shown when it asks how mature this institution's
         * third-party management is, and whoever can run a register export
         * should not be able to raise it.
         */
        Route::get('reports/maturity', [TprmMaturityController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.maturity');
        Route::post('reports/maturity', [TprmMaturityController::class, 'open'])
            ->middleware('permission:tprm.admin')->name('reports.maturity.open');
        Route::get('reports/maturity/{maturityAssessment}', [TprmMaturityController::class, 'show'])
            ->middleware('permission:tprm.report.view')->name('reports.maturity.show');
        Route::put('reports/maturity/scores/{maturityScore}', [TprmMaturityController::class, 'score'])
            ->middleware('permission:tprm.admin')->name('reports.maturity.score');
        Route::post('reports/maturity/{maturityAssessment}/approve', [TprmMaturityController::class, 'approve'])
            ->middleware('permission:tprm.admin')->name('reports.maturity.approve');

        /*
         * The eight standard operational reports — FR-RPT-07.
         *
         * The route guard is the HUB's permission. Each report's own
         * permission is checked in the controller, because they differ per
         * report — the screening log needs `tprm.screening.view` and the
         * access reconciliation needs `tprm.access.view`. Guarding the route
         * with any one of them would either lock everybody out of seven
         * reports or let the reports page become a way around the module's
         * own gates.
         */
        Route::get('reports/operational', [TprmOperationalReportController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.operational');
        Route::get('reports/operational/{report}', [TprmOperationalReportController::class, 'show'])
            ->middleware('permission:tprm.report.view')->name('reports.operational.show');
        Route::get('reports/operational/{report}/export', [TprmOperationalReportController::class, 'export'])
            ->middleware('permission:tprm.report.export')->name('reports.operational.export');

        /*
         * Standing report schedules — FR-RPT-09.
         *
         * The LIST is `tprm.report.view`, and it shows every schedule
         * including ones reading data the viewer cannot open. A schedule is a
         * standing instruction to email data out of the institution, and
         * somebody reviewing that estate needs to see it exists. Only the
         * schedule's name, frequency and recipients are shown — never its
         * contents.
         *
         * Creating one is `tprm.report.export`, and the form request checks
         * the REPORT'S own permission too: scheduling a report you cannot read
         * would be a permission bypass with a one-day delay.
         */
        Route::get('reports/schedules', [TprmReportScheduleController::class, 'index'])
            ->middleware('permission:tprm.report.view')->name('reports.schedules');
        Route::post('reports/schedules', [TprmReportScheduleController::class, 'store'])
            ->middleware('permission:tprm.report.export')->name('reports.schedules.store');
        Route::put('reports/schedules/{reportSchedule}', [TprmReportScheduleController::class, 'update'])
            ->middleware('permission:tprm.report.export')->name('reports.schedules.update');
        Route::delete('reports/schedules/{reportSchedule}', [TprmReportScheduleController::class, 'destroy'])
            ->middleware('permission:tprm.report.export')->name('reports.schedules.destroy');
        Route::post('reports/schedules/{reportSchedule}/run', [TprmReportScheduleController::class, 'runNow'])
            ->middleware('permission:tprm.report.export')->name('reports.schedules.run');

        /*
         * Programme settings — `tprm.admin`, not `tprm.report.*`.
         *
         * The shareholders' funds figure entered here moves the threshold at
         * which a third-party incident becomes reportable to the Central Bank.
         * That is a programme administration decision and not a reporting one,
         * and it must not sit behind the permission that lets somebody read a
         * register.
         */
        Route::get('settings/programme', [TprmProgrammeSettingsController::class, 'edit'])
            ->middleware('permission:tprm.admin')->name('settings.programme');
        Route::put('settings/programme', [TprmProgrammeSettingsController::class, 'update'])
            ->middleware('permission:tprm.admin')->name('settings.programme.update');

        /*
         * AI settings and usage report — Phase 11a, ADR 0015 §8,
         * phase-11a-ai-contract.md §7. `tprm.admin`, same as Programme
         * settings above and for the same reason: not folded into
         * ProgrammeSettingsController, which is about regulatory identity —
         * a two-purpose settings screen is how one of the two ends up
         * unmaintained. NO POLICY: TprmServiceProvider::POLICIES stays exact.
         */
        Route::get('settings/ai', [TprmAiSettingsController::class, 'edit'])
            ->middleware('permission:tprm.admin')->name('settings.ai');
        Route::put('settings/ai', [TprmAiSettingsController::class, 'update'])
            ->middleware('permission:tprm.admin')->name('settings.ai.update');
        Route::get('settings/ai/usage', [TprmAiUsageController::class, 'index'])
            ->middleware('permission:tprm.admin')->name('settings.ai.usage');

        /* Connections, access grants and the reconciliation report — FR-ACC. */
        Route::get('access', [TprmAccessController::class, 'index'])
            ->middleware('permission:tprm.access.view')->name('access.index');
        Route::get('access/engagements/{engagement}', [TprmAccessController::class, 'show'])
            ->middleware('permission:tprm.access.view')->name('access.show');
        Route::post('access/engagements/{engagement}/connections', [TprmAccessController::class, 'storeConnection'])
            ->middleware('permission:tprm.access.manage')->name('access.connections.store');
        Route::post('access/connections/{connection}/close', [TprmAccessController::class, 'closeConnection'])
            ->middleware('permission:tprm.access.manage')->name('access.connections.close');
        Route::post('access/engagements/{engagement}/grants', [TprmAccessController::class, 'storeGrant'])
            ->middleware('permission:tprm.access.manage')->name('access.grants.store');
        Route::post('access/grants/{grant}/approve', [TprmAccessController::class, 'approveGrant'])
            ->middleware('permission:tprm.access.manage')->name('access.grants.approve');
        Route::post('access/grants/{grant}/revoke', [TprmAccessController::class, 'revokeGrant'])
            ->middleware('permission:tprm.access.manage')->name('access.grants.revoke');
    });

    /* ------------------------------------------------------------------ */
    /*  Business Continuity Management (BCMS), behind `bcms` */
    /* ------------------------------------------------------------------ */
    /*
     * `feature:bcms` 404s when the flag is off, so on a default install these
     * URLs do not exist. Every route carries a permission, per standard §2 and
     * RouteAuthorizationTest.
     *
     * PHASE 0 REGISTERS THE URLS AND THE PERMISSIONS AND NOTHING ELSE. The
     * twelve sub-module routes render a shell that says which phase delivers
     * them; each is replaced in place by its phase's real controller. The URL
     * and the permission are the contract, settled now so that four parallel
     * tracks do not each invent their own — and so a menu item can never point
     * at a route nobody registered, because both come from
     * App\Support\Bcms\ModuleSections.
     *
     * The section permission is NOT a blanket `bcms.view`. A user who may see
     * the calendar but not the contact roster gets the calendar and no menu
     * entry for the roster; that split is far easier to get right now than to
     * retrofit over twelve screens.
     */
    Route::middleware('feature:bcms')->prefix('bcms')->name('bcms.')->group(function () {
        Route::get('/', [BcmsHomeController::class, 'index'])
            ->middleware('permission:bcms.view')->name('home');

        // Settings before the wildcard section route, or `settings` binds as a
        // section key and 404s.
        Route::get('settings', [BcmsSettingsController::class, 'index'])
            ->middleware('permission:bcms.admin')->name('settings.index');
        Route::put('settings', [BcmsSettingsController::class, 'update'])
            ->middleware('permission:bcms.admin')->name('settings.update');

        /*
         * Phase 2C (reduced) — ADR 0018. The Entra connector is a section of
         * BCMS settings, not a screen of its own: no `ModuleSections` entry,
         * no new nav item (ADR 0018 §5). Registered here, before the wildcard
         * section route, for the same reason `settings` is.
         */
        Route::get('settings/identity', [BcmsIdentityController::class, 'show'])
            ->middleware('permission:bcms.identity.manage')->name('settings.identity');
        Route::put('settings/identity', [BcmsIdentityController::class, 'update'])
            ->middleware('permission:bcms.identity.manage')->name('settings.identity.update');
        Route::post('settings/identity/test', [BcmsIdentityController::class, 'test'])
            ->middleware('permission:bcms.identity.manage')->name('settings.identity.test');
        Route::post('settings/identity/sync', [BcmsIdentityController::class, 'sync'])
            ->middleware('permission:bcms.identity.manage')->name('settings.identity.sync');
        // The run-in-progress poll (identity-connector.md §6) — a small JSON
        // document, latest run only, mirroring `call-tree-tests/{test}/live.json`.
        Route::get('settings/identity/runs-status', [BcmsIdentityController::class, 'runsStatus'])
            ->middleware('permission:bcms.identity.manage')->name('settings.identity.runs-status');

        // `bcms.identity.review`, not `.manage` — deciding a joiner/leaver/
        // mover is day-to-day continuity work, not the credential-holding
        // administrator's authority (ADR 0018 §7). `{run}` binds by uuid;
        // `{change}` is a numeric child scoped through `IdentitySyncRun::
        // changes()` via `->scopeBindings()` (ADR 0017 §5) — an id from
        // another run 404s rather than resolving.
        Route::get('identity/runs', [BcmsIdentitySyncController::class, 'index'])
            ->middleware('permission:bcms.identity.review')->name('identity.runs.index');
        Route::get('identity/runs/{run}', [BcmsIdentitySyncController::class, 'show'])
            ->middleware('permission:bcms.identity.review')->name('identity.runs.show');
        Route::post('identity/runs/{run}/changes/{change}/decide', [BcmsIdentitySyncController::class, 'decide'])
            ->middleware('permission:bcms.identity.review')->name('identity.changes.decide')->scopeBindings();
        Route::post('identity/runs/{run}/changes/decide', [BcmsIdentitySyncController::class, 'bulkDecide'])
            ->middleware('permission:bcms.identity.review')->name('identity.changes.bulk-decide');

        /*
         * Phase 1 — three sections now have real screens. They keep the SAME
         * route names the shells had, so navigation, permissions, bookmarks and
         * every test that names them survive the replacement. That is what the
         * `live` flag on a section is for.
         */

        /* --- Programme governance (clauses 4, 5, 6, 9.3) --------------- */
        Route::get('programme', [BcmsProgrammeController::class, 'index'])
            ->middleware('permission:bcms.view')->name('programme.index');
        Route::post('programme', [BcmsProgrammeController::class, 'store'])
            ->middleware('permission:bcms.programme.manage')->name('programme.store');
        Route::put('programme/{programme}', [BcmsProgrammeController::class, 'update'])
            ->middleware('permission:bcms.programme.manage')->name('programme.update');
        // Approving is a different authority from editing: a programme signed
        // off by the person who wrote it has had no oversight.
        Route::post('programme/{programme}/approve', [BcmsProgrammeController::class, 'approve'])
            ->middleware('permission:bcms.programme.approve')->name('programme.approve');
        Route::post('programme/{programme}/activate', [BcmsProgrammeController::class, 'activate'])
            ->middleware('permission:bcms.programme.approve')->name('programme.activate');
        Route::post('programme/{programme}/scope', [BcmsProgrammeController::class, 'storeScope'])
            ->middleware('permission:bcms.programme.manage')->name('programme.scope.store');
        Route::post('programme/{programme}/obligations', [BcmsProgrammeController::class, 'seedObligations'])
            ->middleware('permission:bcms.programme.manage')->name('programme.obligations.seed');
        Route::put('obligations/{obligation}', [BcmsProgrammeController::class, 'updateObligation'])
            ->middleware('permission:bcms.programme.manage')->name('obligations.update');
        Route::post('programme/{programme}/reviews', [BcmsProgrammeController::class, 'storeReview'])
            ->middleware('permission:bcms.programme.manage')->name('reviews.store');
        Route::post('reviews/{review}/capture', [BcmsProgrammeController::class, 'captureReviewInputs'])
            ->middleware('permission:bcms.programme.manage')->name('reviews.capture');
        Route::post('reviews/{review}/approve', [BcmsProgrammeController::class, 'approveReview'])
            ->middleware('permission:bcms.programme.approve')->name('reviews.approve');
        // bcms.report.view is sufficient to READ an approved review — it is
        // exactly the kind of artefact the compliance matrix links out to,
        // and an examiner should not need programme-management rights to
        // open it (docs/bcms/screens/management-review-inputs.md).
        Route::get('reviews/{review}', [BcmsProgrammeController::class, 'showReview'])
            ->middleware('permission:bcms.report.view')->name('reviews.show');
        Route::post('maturity/assess', [BcmsProgrammeController::class, 'assessMaturity'])
            ->middleware('permission:bcms.report.view')->name('maturity.assess');

        /* ================================================================
         * PHASE 11 — Training & competency, supply-chain resilience,
         * reporting/analytics/evidence (phase-11-spec, ADR 0021).
         * ================================================================ */

        /* --- Training & competency (clauses 7.2, 7.3) ------------------- */
        Route::get('training/compliance', [BcmsTrainingController::class, 'compliance'])
            ->middleware('permission:bcms.training.view')->name('training.compliance');
        Route::post('training-curricula', [BcmsTrainingController::class, 'storeCurriculum'])
            ->middleware('permission:bcms.training.manage')->name('training-curricula.store');
        Route::post('training-records', [BcmsTrainingController::class, 'storeRecord'])
            ->middleware('permission:bcms.training.manage')->name('training-records.store');
        Route::post('training-records/{record}/assess', [BcmsTrainingController::class, 'assess'])
            ->middleware('permission:bcms.training.manage')->name('training-records.assess');

        /* --- Supplier resilience (ISO 22318) — read-through of TPRM ----- */
        Route::get('vendors/continuity', [BcmsSupplierResilienceController::class, 'index'])
            ->middleware('permission:bcms.report.view')->name('vendors.continuity');
        Route::get('vendors/concentration', [BcmsSupplierResilienceController::class, 'concentration'])
            ->middleware('permission:bcms.report.view')->name('vendors.concentration');
        // Writes tp_bcp_tests via TPRM's own service and authority check —
        // bcms.report.view is the floor, not the whole gate (phase-11-spec §5).
        Route::post('vendors/{thirdParty}/attestation', [BcmsSupplierResilienceController::class, 'storeAttestation'])
            ->middleware('permission:bcms.report.view')->name('vendors.attestation.store');

        /* --- Reporting, analytics & evidence ---------------------------- */
        /*
         * `ModuleSections`' `compliance` flips to live alongside Phase 11
         * (`docs/bcms/phase-11-notes.md`) — the shell's own route name is
         * kept, redirecting to the screen that is actually the section's
         * landing page, exactly as `it-dr.index` redirects to
         * `dr-systems.index` above.
         */
        Route::get('compliance', fn () => redirect()->route('bcms.reports.compliance-matrix'))
            ->middleware('permission:bcms.report.view')->name('compliance.index');

        Route::get('metrics/resilience-kris', [BcmsComplianceController::class, 'resilienceKris'])
            ->middleware('permission:bcms.report.view')->name('metrics.resilience-kris');
        Route::get('reports/compliance-matrix', [BcmsComplianceController::class, 'matrix'])
            ->middleware('permission:bcms.report.view')->name('reports.compliance-matrix');
        Route::get('reports/maturity-heatmap', [BcmsComplianceController::class, 'maturityHeatmap'])
            ->middleware('permission:bcms.report.view')->name('reports.maturity-heatmap');
        Route::post('reports/gap-analysis/ai', [BcmsComplianceController::class, 'gapAnalysis'])
            ->middleware('permission:bcms.report.view')->name('reports.gap-analysis.ai');
        Route::post('reports/gap-analysis/raise', [BcmsComplianceController::class, 'raiseFromGapAnalysis'])
            ->middleware('permission:bcms.finding.manage')->name('reports.gap-analysis.raise');

        Route::get('reports/regulatory-evidence', [BcmsEvidencePackController::class, 'index'])
            ->middleware('permission:bcms.report.export')->name('reports.regulatory-evidence.index');
        Route::get('reports/regulatory-evidence/preview', [BcmsEvidencePackController::class, 'preview'])
            ->middleware('permission:bcms.report.export')->name('reports.regulatory-evidence.preview');
        Route::post('reports/regulatory-evidence', [BcmsEvidencePackController::class, 'store'])
            ->middleware('permission:bcms.report.export')->name('reports.regulatory-evidence.store');
        Route::post('reports/csat-prefill', [BcmsEvidencePackController::class, 'csatPrefill'])
            ->middleware('permission:bcms.report.export')->name('reports.csat-prefill');

        Route::get('reports/board-pack', [BcmsBoardPackController::class, 'index'])
            ->middleware('permission:bcms.report.view')->name('reports.board-pack');
        Route::get('reports/board-pack/export', [BcmsBoardPackController::class, 'export'])
            ->middleware('permission:bcms.report.export')->name('reports.board-pack.export');

        /* --- My Resilience (employee) ----------------------------------- */
        // Permission decided here (docs/bcms/screens/my-resilience.md's own
        // open question): `my.view` is the existing baseline "see your own
        // responsibilities page" grant every employee already holds, so this
        // route sits behind it rather than a BCMS-specific permission nobody
        // outside the module's own users would hold.
        Route::get('me/resilience', [BcmsMyResilienceController::class, 'index'])
            ->middleware('permission:my.view')->name('myresilience.index');

        /* --- The BC policy (clause 5.2) -------------------------------- */
        Route::get('policy', [BcmsPolicyController::class, 'index'])
            ->middleware('permission:bcms.plan.view')->name('policy.index');
        Route::post('policy', [BcmsPolicyController::class, 'store'])
            ->middleware('permission:bcms.plan.manage')->name('policy.store');
        Route::put('policy/{plan}', [BcmsPolicyController::class, 'update'])
            ->middleware('permission:bcms.plan.manage')->name('policy.update');
        Route::post('policy/{plan}/approve', [BcmsPolicyController::class, 'approve'])
            ->middleware('permission:bcms.plan.approve')->name('policy.approve');
        Route::post('policy/{plan}/supersede', [BcmsPolicyController::class, 'supersede'])
            ->middleware('permission:bcms.plan.manage')->name('policy.supersede');
        // Board attestation is a board act, so it carries the programme
        // approval grant rather than a plan grant.
        Route::post('policy/{plan}/attest', [BcmsPolicyController::class, 'attest'])
            ->middleware('permission:bcms.programme.approve')->name('policy.attest');

        /* --- The process catalogue ------------------------------------- */
        Route::get('processes', [BcmsProcessController::class, 'index'])
            ->middleware('permission:bcms.process.view')->name('processes.index');
        // Ahead of {process}, or `import` and `export` bind as a model and 404.
        Route::post('processes/import/dry-run', [BcmsProcessController::class, 'dryRun'])
            ->middleware('permission:bcms.process.manage')->name('processes.import.dry-run');
        Route::post('processes/import', [BcmsProcessController::class, 'import'])
            ->middleware('permission:bcms.process.manage')->name('processes.import');
        Route::get('processes/export', [BcmsProcessController::class, 'export'])
            ->middleware('permission:bcms.process.view')->name('processes.export');
        Route::put('processes/{process}', [BcmsProcessController::class, 'update'])
            ->middleware('permission:bcms.process.manage')->name('processes.update');
        Route::post('processes/{process}/raci', [BcmsProcessController::class, 'assignRaci'])
            ->middleware('permission:bcms.process.manage')->name('processes.raci.store');
        Route::delete('processes/{process}/raci', [BcmsProcessController::class, 'removeRaci'])
            ->middleware('permission:bcms.process.manage')->name('processes.raci.destroy');

        /* --- The BIA engine (clause 8.2.2, ISO/TS 22317) ---------------- */
        /*
         * `bia` keeps the route name its Phase 0 shell had, so navigation,
         * permissions and bookmarks survive the replacement.
         *
         * Completing an assessment and APPROVING one are different grants, and
         * the service refuses an approver who is the assessor even when they
         * hold both: approving fixes the recovery objectives every strategy,
         * plan and DR tier downstream is measured against.
         */
        Route::get('bia', [BcmsBiaController::class, 'index'])
            ->middleware('permission:bcms.bia.view')->name('bia.index');
        Route::get('bia/assessments/{assessment}', [BcmsBiaController::class, 'show'])
            ->middleware('permission:bcms.bia.view')->name('bia.show');
        Route::post('bia/processes/{process}', [BcmsBiaController::class, 'store'])
            ->middleware('permission:bcms.bia.complete')->name('bia.store');
        Route::put('bia/assessments/{assessment}', [BcmsBiaController::class, 'update'])
            ->middleware('permission:bcms.bia.complete')->name('bia.update');
        Route::post('bia/assessments/{assessment}/impacts', [BcmsBiaController::class, 'scoreImpact'])
            ->middleware('permission:bcms.bia.complete')->name('bia.impacts.store');
        Route::post('bia/assessments/{assessment}/accept-derived-mtpd', [BcmsBiaController::class, 'acceptDerivedMtpd'])
            ->middleware('permission:bcms.bia.complete')->name('bia.accept-mtpd');
        Route::post('bia/assessments/{assessment}/submit', [BcmsBiaController::class, 'submit'])
            ->middleware('permission:bcms.bia.complete')->name('bia.submit');
        Route::post('bia/assessments/{assessment}/approve', [BcmsBiaController::class, 'approve'])
            ->middleware('permission:bcms.bia.approve')->name('bia.approve');
        Route::post('bia/assessments/{assessment}/return', [BcmsBiaController::class, 'returnForRework'])
            ->middleware('permission:bcms.bia.approve')->name('bia.return');
        // Standing rule 4: what comes back is a draft, flagged, with its
        // reasoning, and it cannot submit or approve itself.
        Route::post('bia/assessments/{assessment}/ai-draft', [BcmsBiaController::class, 'aiDraft'])
            ->middleware('permission:bcms.bia.complete')->name('bia.ai-draft');
        Route::post('bia/assessments/{assessment}/dependencies', [BcmsBiaController::class, 'storeDependency'])
            ->middleware('permission:bcms.bia.complete')->name('bia.dependencies.store');
        // ADR 0017 §5: `->scopeBindings()` resolves {dependency} through the
        // assessment's own `dependencies()` relation rather than globally by
        // id, and `Dependency::orgAnchorPath()` then applies its own filter.
        Route::delete('bia/assessments/{assessment}/dependencies/{dependency}', [BcmsBiaController::class, 'destroyDependency'])
            ->middleware('permission:bcms.bia.complete')->name('bia.dependencies.destroy')->scopeBindings();

        /* --- BIA campaigns --------------------------------------------- */
        Route::get('bia-campaigns', [BcmsBiaCampaignController::class, 'index'])
            ->middleware('permission:bcms.bia.view')->name('bia-campaigns.index');
        Route::post('bia-campaigns', [BcmsBiaCampaignController::class, 'store'])
            ->middleware('permission:bcms.bia.campaign.manage')->name('bia-campaigns.store');
        Route::post('bia-campaigns/{campaign}/distribute', [BcmsBiaCampaignController::class, 'distribute'])
            ->middleware('permission:bcms.bia.campaign.manage')->name('bia-campaigns.distribute');
        Route::post('bia-campaigns/{campaign}/chase', [BcmsBiaCampaignController::class, 'chase'])
            ->middleware('permission:bcms.bia.campaign.manage')->name('bia-campaigns.chase');
        Route::post('bia-campaigns/{campaign}/close', [BcmsBiaCampaignController::class, 'close'])
            ->middleware('permission:bcms.bia.campaign.manage')->name('bia-campaigns.close');

        /* --- Dependencies and the reverse view -------------------------- */
        Route::get('dependencies', [BcmsDependencyController::class, 'index'])
            ->middleware('permission:bcms.bia.view')->name('dependencies.index');
        // A morph key and an id rather than a bound model: the seven types live
        // in four modules and a binding would need seven routes.
        Route::get('dependencies/impact-of/{type}/{id}', [BcmsDependencyController::class, 'impactOf'])
            ->whereNumber('id')
            ->middleware('permission:bcms.bia.view')->name('dependencies.impact-of');

        /* --- The BIA report --------------------------------------------- */
        Route::get('bia-report', [BcmsBiaReportController::class, 'index'])
            ->middleware('permission:bcms.bia.view')->name('bia-report.index');
        Route::get('bia-report/export', [BcmsBiaReportController::class, 'export'])
            ->middleware('permission:bcms.report.export')->name('bia-report.export');

        /* --- Findings and corrective actions (clause 10.1) -------------- */
        /*
         * The cross-track contract of Orchestration §5. Track A owns this
         * surface; P6, P9, P10 and thirdLine only CREATE findings, through
         * FindingService rather than through these routes.
         */
        Route::get('findings', [BcmsFindingController::class, 'index'])
            ->middleware('permission:bcms.finding.view')->name('findings.index');
        Route::post('findings', [BcmsFindingController::class, 'store'])
            ->middleware('permission:bcms.finding.manage')->name('findings.store');
        Route::post('findings/{finding}/close', [BcmsFindingController::class, 'close'])
            ->middleware('permission:bcms.finding.manage')->name('findings.close');
        Route::post('findings/{finding}/accept-risk', [BcmsFindingController::class, 'acceptRisk'])
            ->middleware('permission:bcms.finding.accept_risk')->name('findings.accept-risk');
        Route::post('findings/{finding}/actions', [BcmsFindingController::class, 'storeAction'])
            ->middleware('permission:bcms.finding.manage')->name('actions.store');
        Route::post('actions/{action}/complete', [BcmsFindingController::class, 'completeAction'])
            ->middleware('permission:bcms.finding.manage')->name('actions.complete');
        // Verification asks whether the action WORKED, which the person who did
        // it cannot answer about themselves — a separate grant, and the service
        // refuses the owner by name even if somebody holds both.
        Route::post('actions/{action}/verify', [BcmsFindingController::class, 'verifyAction'])
            ->middleware('permission:bcms.finding.verify')->name('actions.verify');
        Route::post('actions/{action}/accept-risk', [BcmsFindingController::class, 'acceptAction'])
            ->middleware('permission:bcms.finding.accept_risk')->name('actions.accept-risk');

        /* --- Continuity strategy (clause 8.3, ISO 22331) ---------------- */
        /*
         * `gap-analysis` is a route of its own rather than a tab on the
         * register, because it is the page a CRO is sent a link to. Its export
         * is behind `bcms.report.export` — the register is an internal working
         * view; the gap table goes into a board pack.
         */
        Route::get('strategy', [BcmsStrategyController::class, 'index'])
            ->middleware('permission:bcms.strategy.view')->name('strategy.index');
        Route::get('strategy/gap-analysis', [BcmsStrategyController::class, 'gapAnalysis'])
            ->middleware('permission:bcms.strategy.view')->name('strategy.gap');
        Route::get('strategy/gap-analysis/export', [BcmsStrategyController::class, 'exportGapAnalysis'])
            ->middleware('permission:bcms.report.export')->name('strategy.gap.export');
        Route::get('strategy/processes/{process}', [BcmsStrategyController::class, 'show'])
            ->middleware('permission:bcms.strategy.view')->name('strategy.show');
        Route::post('strategy', [BcmsStrategyController::class, 'store'])
            ->middleware('permission:bcms.strategy.manage')->name('strategy.store');
        Route::patch('strategy/{strategy}', [BcmsStrategyController::class, 'update'])
            ->middleware('permission:bcms.strategy.manage')->name('strategy.update');
        Route::post('strategy/{strategy}/reassess', [BcmsStrategyController::class, 'reassess'])
            ->middleware('permission:bcms.strategy.manage')->name('strategy.reassess');
        // Selecting is the decision; approving is the signature. Both sit
        // behind the same grant because in practice one committee does both.
        Route::post('strategy/{strategy}/select', [BcmsStrategyController::class, 'select'])
            ->middleware('permission:bcms.strategy.approve')->name('strategy.select');
        Route::post('strategy/{strategy}/approve', [BcmsStrategyController::class, 'approve'])
            ->middleware('permission:bcms.strategy.approve')->name('strategy.approve');
        Route::post('strategy/{strategy}/reject', [BcmsStrategyController::class, 'reject'])
            ->middleware('permission:bcms.strategy.approve')->name('strategy.reject');

        /* --- Plans (clause 8.4) ----------------------------------------- */
        /*
         * `plans/stale` is declared BEFORE `plans/{plan}`, or "stale" binds as
         * a plan id and the KRI's own list 404s.
         *
         * Every section route carries `{plan}` as well as `{section}`: the
         * controller checks the second belongs to the first. Tenancy would stop
         * a cross-tenant edit anyway; this stops the one INSIDE an organisation,
         * which is the scoping bug that survives a tenancy test.
         */
        Route::get('plans', [BcmsPlanController::class, 'index'])
            ->middleware('permission:bcms.plan.view')->name('plans.index');
        Route::get('plans/stale', [BcmsPlanController::class, 'stale'])
            ->middleware('permission:bcms.plan.view')->name('plans.stale');
        Route::post('plans', [BcmsPlanController::class, 'store'])
            ->middleware('permission:bcms.plan.manage')->name('plans.store');
        // Declared before `plans/{plan}` for the same reason `plans/stale` is.
        Route::post('plans/review-cycle', [BcmsPlanController::class, 'setReviewCycle'])
            ->middleware('permission:bcms.plan.manage')->name('plans.review-cycle');
        Route::get('plans/{plan}', [BcmsPlanController::class, 'show'])
            ->middleware('permission:bcms.plan.view')->name('plans.show');
        Route::patch('plans/{plan}', [BcmsPlanController::class, 'update'])
            ->middleware('permission:bcms.plan.manage')->name('plans.update');
        Route::post('plans/{plan}/template', [BcmsPlanController::class, 'applyTemplate'])
            ->middleware('permission:bcms.plan.manage')->name('plans.template');
        Route::post('plans/{plan}/assemble', [BcmsPlanController::class, 'assemble'])
            ->middleware('permission:bcms.plan.manage')->name('plans.assemble');
        Route::post('plans/{plan}/preview-binding', [BcmsPlanController::class, 'previewBinding'])
            ->middleware('permission:bcms.plan.manage')->name('plans.preview-binding');
        Route::post('plans/{plan}/submit-review', [BcmsPlanController::class, 'submitForReview'])
            ->middleware('permission:bcms.plan.manage')->name('plans.submit-review');
        Route::post('plans/{plan}/approve', [BcmsPlanController::class, 'approve'])
            ->middleware('permission:bcms.plan.approve')->name('plans.approve');
        Route::post('plans/{plan}/supersede', [BcmsPlanController::class, 'supersede'])
            ->middleware('permission:bcms.plan.manage')->name('plans.supersede');
        Route::post('plans/{plan}/check-drift', [BcmsPlanController::class, 'checkDrift'])
            ->middleware('permission:bcms.plan.view')->name('plans.check-drift');
        Route::post('plans/{plan}/ai-draft', [BcmsPlanController::class, 'aiDraft'])
            ->middleware('permission:bcms.plan.manage')->name('plans.ai-draft');

        Route::post('plans/{plan}/sections', [BcmsPlanController::class, 'storeSection'])
            ->middleware('permission:bcms.plan.manage')->name('plans.sections.store');
        // ADR 0017 §5: without `->scopeBindings()`, {section} resolves
        // globally by id — a section belonging to another division's plan
        // could be addressed through a plan the user can see.
        Route::patch('plans/{plan}/sections/{section}', [BcmsPlanController::class, 'updateSection'])
            ->middleware('permission:bcms.plan.manage')->name('plans.sections.update')->scopeBindings();
        Route::delete('plans/{plan}/sections/{section}', [BcmsPlanController::class, 'destroySection'])
            ->middleware('permission:bcms.plan.manage')->name('plans.sections.destroy')->scopeBindings();

        /* --- Plan distribution ------------------------------------------ */
        /*
         * The offline bundle is behind `bcms.contact.export`, not
         * `bcms.plan.view`. It carries mobile numbers off the platform onto a
         * phone — that is its entire purpose — and a bulk personal-data export
         * under the NDPA is what it is however the button is labelled.
         *
         * Acknowledging needs no grant beyond seeing the plan. Requiring one
         * would mean the people a plan is distributed to could not produce the
         * clause 7.4 evidence that it was.
         */
        Route::get('plans/{plan}/pdf', [BcmsPlanDocumentController::class, 'pdf'])
            ->middleware('permission:bcms.plan.view')->name('plans.pdf');
        Route::post('plans/{plan}/offline-bundle', [BcmsPlanDocumentController::class, 'generateBundle'])
            ->middleware('permission:bcms.contact.export')->name('plans.bundle.generate');
        Route::get('plans/{plan}/offline-bundle', [BcmsPlanDocumentController::class, 'bundle'])
            ->middleware('permission:bcms.contact.export')->name('plans.bundle');
        // GAP 5: `my.view` is the other arm — the ownership-scoped check
        // (a plan actually distributed to this caller) lives in the
        // controller, not here; this middleware only says who may knock.
        Route::post('plans/{plan}/acknowledge', [BcmsPlanDocumentController::class, 'acknowledge'])
            ->middleware('permission:bcms.plan.view|my.view')->name('plans.acknowledge');
        Route::get('plans/{plan}/acknowledgements/export', [BcmsPlanDocumentController::class, 'acknowledgements'])
            ->middleware('permission:bcms.report.export')->name('plans.acknowledgements.export');
        Route::post('plans/{plan}/activate', [BcmsPlanDocumentController::class, 'activate'])
            ->middleware('permission:bcms.plan.activate')->name('plans.activate');
        // ADR 0017 §5: {activation} through the plan's own relation.
        Route::post('plans/{plan}/activations/{activation}/deactivate', [BcmsPlanDocumentController::class, 'deactivate'])
            ->middleware('permission:bcms.plan.activate')->name('plans.deactivate')->scopeBindings();

        /* --- The resilience calendar (clause 8.5, ISO 22398) ------------ */
        /*
         * ONE ROUTE, EIGHT VIEWS. `?view=year|month|week|agenda|gantt|
         * compliance|mine|unscheduled` — they are one calendar and a route each
         * would be eight sets of filters to keep in step.
         *
         * `exercises` keeps the shell's route name so navigation, permissions
         * and bookmarks survive; it is the calendar's own alias.
         */
        Route::get('calendar', [BcmsCalendarController::class, 'index'])
            ->middleware('permission:bcms.exercise.view')->name('calendar.index');

        /*
         * `ModuleSections`' `exercises` flips to live alongside Phase 9
         * (`docs/bcms/phase-9-notes.md`) — the shell's own route name is
         * kept, redirecting to the screen that is actually the section's
         * landing page (the programme and its occurrences, from which the
         * T-10 ladder, the execution workspace and the AAR are all reached),
         * exactly as `it-dr.index` redirects to `dr-systems.index` below.
         */
        Route::get('exercises', fn () => redirect()->route('bcms.exercise-programmes.index'))
            ->middleware('permission:bcms.exercise.view')->name('exercises.index');

        /* --- Exercise programmes and definitions ------------------------ */
        Route::get('exercise-programmes', [BcmsExerciseProgrammeController::class, 'index'])
            ->middleware('permission:bcms.exercise.view')->name('exercise-programmes.index');
        Route::post('exercise-programmes', [BcmsExerciseProgrammeController::class, 'store'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-programmes.store');
        Route::get('exercise-programmes/{programme}', [BcmsExerciseProgrammeController::class, 'show'])
            ->middleware('permission:bcms.exercise.view')->name('exercise-programmes.show');
        // Approving freezes `total_planned` as the year's commitment, which is
        // what clause 8.5 asks to be able to compare delivery against.
        Route::post('exercise-programmes/{programme}/approve', [BcmsExerciseProgrammeController::class, 'approve'])
            ->middleware('permission:bcms.exercise.approve')->name('exercise-programmes.approve');
        Route::post('exercise-programmes/{programme}/generate', [BcmsExerciseProgrammeController::class, 'generate'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-programmes.generate');
        Route::post('exercise-programmes/{programme}/ai-advise', [BcmsExerciseProgrammeController::class, 'advise'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-programmes.advise');

        Route::post('exercise-programmes/{programme}/definitions', [BcmsExerciseDefinitionController::class, 'store'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-definitions.store');
        // JSON, because the wizard's "this will create 4 occurrences and 56
        // notifications" updates as the frequency changes.
        Route::post('exercise-programmes/{programme}/preview', [BcmsExerciseDefinitionController::class, 'preview'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-definitions.preview');
        Route::patch('exercise-definitions/{definition}', [BcmsExerciseDefinitionController::class, 'update'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-definitions.update');
        Route::post('exercise-definitions/{definition}/generate', [BcmsExerciseDefinitionController::class, 'generate'])
            ->middleware('permission:bcms.exercise.manage')->name('exercise-definitions.generate');

        /* --- Occurrence governance -------------------------------------- */
        /*
         * `bcms.exercise.schedule` and not `.manage`: moving a booked exercise
         * is a different act from designing the programme, and in practice a
         * different person does it.
         */
        Route::post('occurrences/{occurrence}/reschedule', [BcmsOccurrenceController::class, 'reschedule'])
            ->middleware('permission:bcms.exercise.schedule')->name('occurrences.reschedule');
        Route::post('occurrences/{occurrence}/cancel', [BcmsOccurrenceController::class, 'cancel'])
            ->middleware('permission:bcms.exercise.schedule')->name('occurrences.cancel');

        /* --- Readiness and the T-10 countdown (Gate G1) ----------------- */
        /*
         * `me/readiness-tasks` is declared BEFORE `occurrences/{occurrence}`
         * for the same reason `plans/stale` is: a literal segment that could
         * be read as an identifier has to win.
         *
         * OVERRIDING A BLOCKING TASK IS ITS OWN PERMISSION. `bcms.readiness.
         * override` is held by fewer people than `bcms.exercise.facilitate`,
         * because overriding is deciding to run an exercise unprepared and
         * that decision belongs to somebody who will answer for it.
         */
        // GAP 5: `my.view` is the other arm — `mine()`'s own query is
        // already scoped to `owner_id = $request->user()`, so nobody sees
        // another employee's tasks through it regardless of which grant
        // let them in.
        Route::get('me/readiness-tasks', [BcmsReadinessController::class, 'mine'])
            ->middleware('permission:bcms.exercise.view|my.view')->name('readiness.mine');
        Route::get('occurrences/{occurrence}/readiness', [BcmsReadinessController::class, 'show'])
            ->middleware('permission:bcms.exercise.view')->name('occurrences.readiness');
        Route::post('occurrences/{occurrence}/reminder-schedule/regenerate', [BcmsReadinessController::class, 'regenerate'])
            ->middleware('permission:bcms.exercise.manage')->name('occurrences.reminders.regenerate');
        // No extra grant beyond seeing the exercise: the people being asked to
        // confirm are the participants, and requiring a permission would mean
        // they could not answer.
        Route::post('occurrences/{occurrence}/confirm-attendance', [BcmsReadinessController::class, 'confirmAttendance'])
            ->middleware('permission:bcms.exercise.view')->name('occurrences.confirm-attendance');
        Route::get('occurrences/{occurrence}/deliveries/export', [BcmsReadinessController::class, 'deliveries'])
            ->middleware('permission:bcms.report.export')->name('occurrences.deliveries.export');
        // GAP 5: `my.view` is the other arm — `ReadinessController::
        // complete()` only lets it through for the task's OWN owner; anyone
        // else with only `my.view` is refused there, not here.
        Route::post('readiness-tasks/{task}/complete', [BcmsReadinessController::class, 'complete'])
            ->middleware('permission:bcms.exercise.facilitate|my.view')->name('readiness-tasks.complete');
        Route::post('readiness-tasks/{task}/override', [BcmsReadinessController::class, 'override'])
            ->middleware('permission:bcms.readiness.override')->name('readiness-tasks.override');

        /* --- Phase 9: the exercise execution workspace and the AAR ------- */
        /*
         * `start` calls the EXISTING readiness gate (`ReadinessService::
         * gate()`, Phase 5) — clause map §2.1's own instruction not to write a
         * second one. `workspace` 404s until `actual_start` is set: starting
         * is the readiness screen's job, not this one's.
         */
        Route::post('occurrences/{occurrence}/start', [BcmsExecutionController::class, 'start'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.start');
        Route::get('occurrences/{occurrence}/workspace', [BcmsExecutionController::class, 'show'])
            ->middleware('permission:bcms.exercise.view')->name('occurrences.workspace');
        Route::post('occurrences/{occurrence}/complete', [BcmsExecutionController::class, 'complete'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.complete');
        Route::post('occurrences/{occurrence}/timeline', [BcmsExecutionController::class, 'storeTimelineEntry'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.timeline.store');
        Route::post('occurrences/{occurrence}/injects/{inject}/release', [BcmsExecutionController::class, 'releaseInject'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.injects.release')->scopeBindings();
        // GAP 2: authoring. `bcms_exercise_injects` existed with nothing
        // outside a test factory ever creating a row — same permission as
        // release, the one role actually running the exercise.
        Route::post('occurrences/{occurrence}/injects', [BcmsExecutionController::class, 'storeInject'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.injects.store');
        Route::patch('occurrences/{occurrence}/injects/{inject}', [BcmsExecutionController::class, 'updateInject'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.injects.update')->scopeBindings();
        Route::delete('occurrences/{occurrence}/injects/{inject}', [BcmsExecutionController::class, 'destroyInject'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.injects.destroy')->scopeBindings();
        Route::post('occurrences/{occurrence}/injects/reorder', [BcmsExecutionController::class, 'reorderInjects'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.injects.reorder');
        Route::post('occurrences/{occurrence}/check-in', [BcmsExecutionController::class, 'checkIn'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.check-in');
        Route::get('occurrences/{occurrence}/check-in-poster', [BcmsExecutionController::class, 'checkInPoster'])
            ->middleware('permission:bcms.exercise.facilitate')->name('occurrences.check-in-poster');
        // JSON, not a full Inertia page — the 5-second poll (spec §6).
        Route::get('occurrences/{occurrence}/live-metrics', [BcmsExecutionController::class, 'liveMetrics'])
            ->middleware('permission:bcms.exercise.view')->name('occurrences.live-metrics');
        Route::get('occurrences/{occurrence}/carried-actions', [BcmsExecutionController::class, 'carriedActions'])
            ->middleware('permission:bcms.exercise.view')->name('occurrences.carried-actions');
        Route::get('occurrences/{occurrence}/aar/export', [BcmsExecutionController::class, 'aarExport'])
            ->middleware('permission:bcms.report.export')->name('occurrences.aar.export');

        /* --- Observer scoring (evaluate is narrower than facilitate) ----- */
        Route::get('occurrences/{occurrence}/score', [BcmsScoreController::class, 'show'])
            ->middleware('permission:bcms.exercise.evaluate')->name('occurrences.score.show');
        Route::post('occurrences/{occurrence}/scores', [BcmsScoreController::class, 'store'])
            ->middleware('permission:bcms.exercise.evaluate')->name('occurrences.scores.store');

        /* --- Evidence (ADR 0019) — nested under the occurrence, scoped ---- */
        // Upload requires facilitate OR evaluate (ADR 0019 §4: "the two roles
        // actually present at an exercise") — `permission:a|b` is Spatie's
        // `canAny()`, not a typo'd single permission.
        Route::post('occurrences/{occurrence}/evidence', [BcmsEvidenceController::class, 'store'])
            ->middleware('permission:bcms.exercise.facilitate|bcms.exercise.evaluate')->name('evidence.store');
        Route::get('occurrences/{occurrence}/evidence/{evidence}/download', [BcmsEvidenceController::class, 'download'])
            ->middleware('permission:bcms.exercise.view')->name('evidence.download')->scopeBindings();
        Route::delete('occurrences/{occurrence}/evidence/{evidence}', [BcmsEvidenceController::class, 'destroy'])
            ->middleware('permission:bcms.exercise.facilitate')->name('evidence.destroy')->scopeBindings();

        /* --- The after-action report ------------------------------------- */
        Route::get('aars/{aar}', [BcmsAarController::class, 'show'])
            ->middleware('permission:bcms.exercise.view')->name('aars.show');
        Route::patch('aars/{aar}', [BcmsAarController::class, 'update'])
            ->middleware('permission:bcms.aar.manage')->name('aars.update');
        Route::post('aars/{aar}/finalise', [BcmsAarController::class, 'finalise'])
            ->middleware('permission:bcms.aar.approve')->name('aars.finalise');
        Route::post('aars/{aar}/reopen', [BcmsAarController::class, 'reopen'])
            ->middleware('permission:bcms.aar.approve')->name('aars.reopen');
        Route::post('aars/{aar}/distribute', [BcmsAarController::class, 'distribute'])
            ->middleware('permission:bcms.aar.approve')->name('aars.distribute');
        Route::post('aars/{aar}/ai-draft', [BcmsAarController::class, 'aiDraft'])
            ->middleware('permission:bcms.aar.manage')->name('aars.ai-draft');

        /* --- Call trees (Phase 6) --------------------------------------- */
        /*
         * THREE PERMISSIONS, NOT TWO. Seeing a tree, editing it and firing it
         * at two hundred people are three different authorities: the third one
         * puts a message on the phone of every teller in a branch at 03:00, and
         * whoever holds it is a shorter list than whoever may draw the diagram.
         */
        Route::get('call-trees', [BcmsCallTreeController::class, 'index'])
            ->middleware('permission:bcms.calltree.view')->name('call-trees.index');
        Route::post('call-trees', [BcmsCallTreeController::class, 'store'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.store');
        Route::post('call-trees/generate', [BcmsCallTreeController::class, 'generate'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.generate');
        Route::get('call-trees/generate/preview', [BcmsCallTreeController::class, 'preview'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.generate.preview');
        Route::get('call-trees/{call_tree}', [BcmsCallTreeController::class, 'show'])
            ->middleware('permission:bcms.calltree.view')->name('call-trees.show');
        Route::patch('call-trees/{call_tree}', [BcmsCallTreeController::class, 'update'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.update');
        Route::get('call-trees/{call_tree}/versions', [BcmsCallTreeController::class, 'versions'])
            ->middleware('permission:bcms.calltree.view')->name('call-trees.versions');
        Route::get('call-trees/{call_tree}/candidates', [BcmsCallTreeController::class, 'candidates'])
            ->middleware('permission:bcms.calltree.view')->name('call-trees.candidates');
        Route::post('call-trees/{call_tree}/approve', [BcmsCallTreeController::class, 'approve'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.approve');
        Route::post('call-trees/{call_tree}/supersede', [BcmsCallTreeController::class, 'supersede'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.supersede');
        Route::post('call-trees/{call_tree}/review', [BcmsCallTreeController::class, 'review'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.review');
        Route::post('call-trees/{call_tree}/nodes', [BcmsCallTreeController::class, 'storeNode'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.nodes.store');
        // ADR 0017 §5: {node} through the tree's own `nodes()` relation.
        Route::patch('call-trees/{call_tree}/nodes/{node}', [BcmsCallTreeController::class, 'updateNode'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.nodes.update')->scopeBindings();
        Route::delete('call-trees/{call_tree}/nodes/{node}', [BcmsCallTreeController::class, 'destroyNode'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.nodes.destroy')->scopeBindings();
        Route::post('call-trees/{call_tree}/nodes/{node}/reparent', [BcmsCallTreeController::class, 'reparentNode'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.nodes.reparent')->scopeBindings();
        Route::post('call-trees/{call_tree}/nodes/{node}/deputy', [BcmsCallTreeController::class, 'assignDeputy'])
            ->middleware('permission:bcms.calltree.manage')->name('call-trees.nodes.deputy')->scopeBindings();

        Route::post('call-trees/{call_tree}/tests', [BcmsCallTreeTestController::class, 'store'])
            ->middleware('permission:bcms.calltree.test')->name('call-trees.tests.store');
        Route::get('call-tree-tests/{test}', [BcmsCallTreeTestController::class, 'show'])
            ->middleware('permission:bcms.calltree.view')->name('call-tree-tests.show');
        Route::get('call-tree-tests/{test}/live', [BcmsCallTreeTestController::class, 'liveScreen'])
            ->middleware('permission:bcms.calltree.view')->name('call-tree-tests.live');
        Route::get('call-tree-tests/{test}/live.json', [BcmsCallTreeTestController::class, 'live'])
            ->middleware('permission:bcms.calltree.view')->name('call-tree-tests.live.json');
        Route::get('call-tree-tests/{test}/scorecard', [BcmsCallTreeTestController::class, 'scorecard'])
            ->middleware('permission:bcms.calltree.view')->name('call-tree-tests.scorecard');
        Route::get('call-tree-tests/{test}/broken-branches', [BcmsCallTreeTestController::class, 'brokenBranches'])
            ->middleware('permission:bcms.calltree.view')->name('call-tree-tests.broken-branches');
        Route::post('call-tree-tests/{test}/initiate', [BcmsCallTreeTestController::class, 'initiate'])
            ->middleware('permission:bcms.calltree.test')->name('call-tree-tests.initiate');
        Route::post('call-tree-tests/{test}/complete', [BcmsCallTreeTestController::class, 'complete'])
            ->middleware('permission:bcms.calltree.test')->name('call-tree-tests.complete');
        Route::post('call-tree-tests/{test}/abort', [BcmsCallTreeTestController::class, 'abort'])
            ->middleware('permission:bcms.calltree.test')->name('call-tree-tests.abort');
        /*
         * ACKNOWLEDGING IS `calltree.view`, NOT `calltree.test`. The person
         * confirming they were reached is a teller, not the BC team; requiring
         * the dispatch permission to answer a cascade would mean nobody on the
         * tree could record their own response.
         */
        // ADR 0017 §5: {node} through the test's own `nodes()` relation, on
        // all four routes below.
        Route::post('call-tree-tests/{test}/nodes/{node}/ack', [BcmsCallTreeTestController::class, 'acknowledge'])
            ->middleware('permission:bcms.calltree.view')->name('call-tree-tests.nodes.ack')->scopeBindings();
        Route::post('call-tree-tests/{test}/nodes/{node}/failure', [BcmsCallTreeTestController::class, 'recordFailure'])
            ->middleware('permission:bcms.calltree.test')->name('call-tree-tests.nodes.failure')->scopeBindings();
        Route::post('call-tree-tests/{test}/nodes/{node}/fix-contact', [BcmsCallTreeTestController::class, 'fixContact'])
            ->middleware('permission:bcms.contact.manage')->name('call-tree-tests.nodes.fix-contact')->scopeBindings();
        Route::post('call-tree-tests/{test}/nodes/{node}/finding', [BcmsCallTreeTestController::class, 'raiseFinding'])
            ->middleware('permission:bcms.finding.manage')->name('call-tree-tests.nodes.finding')->scopeBindings();

        /* --- Emergency notification (Phase 7) --------------------------- */
        /*
         * DISPATCH CARRIES `mfa` AND THAT IS ACCEPTANCE CRITERION 13, not a
         * hardening task for Phase 12. Live dispatch ships in this phase: from
         * today a stolen session can put a sentence on twelve thousand phones,
         * and a password alone is not a proportionate control over that. The
         * compose and approve routes deliberately do NOT require it — an
         * operator drafting under stress should hit the second factor once, at
         * the moment it matters, rather than three times while a building is
         * being evacuated.
         */
        Route::get('emns', [BcmsAlertController::class, 'index'])
            ->middleware('permission:bcms.alert.view')->name('emns.index');
        Route::get('alerts/{alert}', [BcmsAlertController::class, 'show'])
            ->middleware('permission:bcms.alert.view')->name('alerts.show');
        Route::get('alerts/{alert}/live.json', [BcmsAlertController::class, 'live'])
            ->middleware('permission:bcms.alert.view')->name('alerts.live');
        Route::get('alerts/{alert}/roll-call', [BcmsAlertController::class, 'rollCall'])
            ->middleware('permission:bcms.alert.view')->name('alerts.roll-call');
        Route::post('alerts', [BcmsAlertController::class, 'store'])
            ->middleware('permission:bcms.alert.compose')->name('alerts.store');
        Route::post('alerts/{alert}/estimate', [BcmsAlertController::class, 'estimate'])
            ->middleware('permission:bcms.alert.compose')->name('alerts.estimate');
        Route::post('alerts/{alert}/approve', [BcmsAlertController::class, 'approve'])
            ->middleware('permission:bcms.alert.approve')->name('alerts.approve');
        Route::post('alerts/{alert}/escalate-live', [BcmsAlertController::class, 'escalateLive'])
            ->middleware('permission:bcms.alert.life_safety')->name('alerts.escalate-live');
        Route::post('alerts/{alert}/dispatch', [BcmsAlertController::class, 'dispatchAlert'])
            ->middleware(['permission:bcms.alert.dispatch', 'mfa:strict'])->name('alerts.dispatch');
        Route::post('alerts/{alert}/recipients/{recipient}/respond', [BcmsAlertController::class, 'respond'])
            ->middleware('permission:bcms.alert.dispatch')->name('alerts.respond');
        /*
         * `bcms.report.export` is the floor for this route, not the whole
         * gate. The controller separately checks `bcms.contact.export` and
         * withholds `Address` and `Response text` — the same bulk-contact and
         * free-text material `bcms.contact.export` already gates on the
         * offline plan bundle above — from anyone who does not hold it. Keep
         * this middleware and the controller's `Gate::authorize()` on the
         * same permission; the two-tier decision belongs to the controller.
         */
        Route::get('alerts/{alert}/evidence', [BcmsAlertController::class, 'evidence'])
            ->middleware('permission:bcms.report.export')->name('alerts.evidence');

        Route::get('alert-templates', [BcmsAlertTemplateController::class, 'index'])
            ->middleware('permission:bcms.alert.view')->name('alert-templates.index');
        Route::post('alert-templates', [BcmsAlertTemplateController::class, 'store'])
            ->middleware('permission:bcms.alert.template.manage')->name('alert-templates.store');
        Route::patch('alert-templates/{template}', [BcmsAlertTemplateController::class, 'update'])
            ->middleware('permission:bcms.alert.template.manage')->name('alert-templates.update');
        Route::post('alert-templates/{template}/activate', [BcmsAlertTemplateController::class, 'activate'])
            ->middleware('permission:bcms.alert.template.manage')->name('alert-templates.activate');
        Route::get('alert-templates/inspect', [BcmsAlertTemplateController::class, 'inspect'])
            ->middleware('permission:bcms.alert.view')->name('alert-templates.inspect');
        Route::get('providers', [BcmsAlertTemplateController::class, 'providers'])
            ->middleware('permission:bcms.alert.view')->name('providers.index');

        /*
         * Phase 10 — incident & crisis management, and IT disaster recovery
         * (ADR 0020, `plans/bcms/prompts/PHASE-10-incident-crisis-itdr.md`).
         * Both `ModuleSections` entries flip `live` to true alongside this
         * block, so it must land in the same change (`incidents.index` and
         * `it-dr.index` are read from `ModuleSections::all()` above, and a
         * live section with no route registered here 404s the whole nav
         * item). uuid route-model binding throughout, per the keys declared
         * on `Incident`/`DrSystem`; children with no uuid of their own
         * (`IncidentTask`, `IncidentNotification`, `DrTest`) bind on id,
         * scoped to their parent by `BindsToVisibleRecord`/the pinned
         * organisation-level map (`BcmsRecordVisibilityTest`).
         */

        /* --- Incident declaration, the crisis room, stand-down --------- */
        Route::get('incidents', [BcmsIncidentController::class, 'index'])
            ->middleware('permission:bcms.incident.view')->name('incidents.index');
        Route::get('incidents/declare', [BcmsIncidentController::class, 'declareForm'])
            ->middleware('permission:bcms.incident.declare')->name('incidents.declare-form');
        Route::post('incidents', [BcmsIncidentController::class, 'store'])
            ->middleware('permission:bcms.incident.declare')->name('incidents.store');
        Route::get('incidents/{incident}/crisis-room', [BcmsIncidentController::class, 'crisisRoom'])
            ->middleware('permission:bcms.incident.view')->name('incidents.crisis-room');
        Route::get('incidents/{incident}/live-metrics', [BcmsIncidentController::class, 'liveMetrics'])
            ->middleware('permission:bcms.incident.view')->name('incidents.live-metrics');
        Route::post('incidents/{incident}/log', [BcmsIncidentController::class, 'storeLog'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.log.store');
        Route::post('incidents/{incident}/tasks', [BcmsIncidentController::class, 'storeTask'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.tasks.store');
        Route::post('incidents/{incident}/tasks/{task}/complete', [BcmsIncidentController::class, 'completeTask'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.tasks.complete')->scopeBindings();
        Route::post('incidents/{incident}/classify', [BcmsIncidentController::class, 'classify'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.classify');
        Route::post('incidents/{incident}/regrade', [BcmsIncidentController::class, 'regrade'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.regrade');
        Route::get('incidents/{incident}/stand-down', [BcmsIncidentController::class, 'standDownForm'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.stand-down-form');
        Route::post('incidents/{incident}/stand-down', [BcmsIncidentController::class, 'standDown'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.stand-down');

        // Read-only evidence assembly for a REAL invocation — never a DR
        // test (ADR 0020 §4, `dr-failover-failback-record.md`). No store
        // route: the controller itself also authorizes `bcms.dr.view` as a
        // conjunction, so the route-level permission below is the coarser
        // of the two gates.
        Route::get('incidents/{incident}/dr-invocation', [BcmsIncidentController::class, 'drInvocation'])
            ->middleware('permission:bcms.incident.view')->name('incidents.dr-invocation.show');

        /* --- Regulatory notification log -------------------------------- */
        Route::get('incidents/{incident}/notifications', [BcmsIncidentNotificationController::class, 'index'])
            ->middleware('permission:bcms.incident.view')->name('incidents.notifications.index');
        Route::post('incidents/{incident}/notifications/classify', [BcmsIncidentNotificationController::class, 'classify'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.notifications.classify');
        Route::post('incidents/{incident}/notifications', [BcmsIncidentNotificationController::class, 'store'])
            ->middleware('permission:bcms.incident.notify')->name('incidents.notifications.store');
        // Gate 2 review #1 defect 8: the general export permission alone is
        // not enough for incident-specific regulatory evidence — chained
        // `permission:` middleware is AND (Spatie's single-middleware form is
        // OR via `canAny()`), so both are required.
        Route::get('incidents/{incident}/notifications/export', [BcmsIncidentNotificationController::class, 'export'])
            ->middleware(['permission:bcms.report.export', 'permission:bcms.incident.view'])->name('incidents.notifications.export');

        /* --- Post-incident review — an Aar row, see IncidentReviewController --- */
        Route::post('incidents/{incident}/review', [BcmsIncidentReviewController::class, 'start'])
            ->middleware('permission:bcms.incident.manage')->name('incidents.review.start');
        // A standalone screen, not `bcms.aars.show` (`pir-post-incident-review.md`'s
        // own preference) — `AarController`/`Aar.jsx` sit outside this session's
        // edit boundary and assume an occurrence exists, so this route renders
        // `Bcms/Incidents/Review` instead, gated on `bcms.incident.view` alone per
        // the spec's own permission note (§1) rather than `bcms.exercise.view`.
        Route::get('incidents/{incident}/review', [BcmsIncidentReviewController::class, 'show'])
            ->middleware('permission:bcms.incident.view')->name('incidents.review.show');
        // Gate 1 re-gate defect 5: `pir-post-incident-review.md` §1 requires
        // BOTH `bcms.incident.manage` and `bcms.aar.approve` on the manage/
        // approve actions — the presenter's `can.approve` already computes
        // this conjunction; the route now enforces it too.
        Route::post('incidents/{incident}/review/finalise', [BcmsIncidentReviewController::class, 'finalise'])
            ->middleware(['permission:bcms.incident.manage', 'permission:bcms.aar.approve'])->name('incidents.review.finalise');
        // Same conjunction as the notification export — a PIR can carry
        // personal data about staff and customers (Gate 2 review #1 defect 8).
        Route::get('incidents/{incident}/review/export', [BcmsIncidentReviewController::class, 'export'])
            ->middleware(['permission:bcms.report.export', 'permission:bcms.incident.view'])->name('incidents.review.export');

        /* --- IT disaster recovery register and test records ------------- */
        Route::get('it-dr', fn () => redirect()->route('bcms.dr-systems.index'))
            ->middleware('permission:bcms.dr.view')->name('it-dr.index');
        Route::get('dr-systems', [BcmsDrSystemController::class, 'index'])
            ->middleware('permission:bcms.dr.view')->name('dr-systems.index');
        Route::post('dr-systems', [BcmsDrSystemController::class, 'store'])
            ->middleware('permission:bcms.dr.manage')->name('dr-systems.store');
        Route::patch('dr-systems/{system}', [BcmsDrSystemController::class, 'update'])
            ->middleware('permission:bcms.dr.manage')->name('dr-systems.update');
        Route::post('dr-systems/{system}/backup-attestation', [BcmsDrSystemController::class, 'backupAttestation'])
            ->middleware('permission:bcms.dr.manage')->name('dr-systems.backup-attestation');
        Route::get('dr-systems/{system}/tests', [BcmsDrTestController::class, 'index'])
            ->middleware('permission:bcms.dr.view')->name('dr-systems.tests.index');
        Route::post('dr-systems/{system}/tests', [BcmsDrTestController::class, 'store'])
            ->middleware('permission:bcms.dr.test.record')->name('dr-systems.tests.store');
        Route::get('dr-tests/{test}', [BcmsDrTestController::class, 'show'])
            ->middleware('permission:bcms.dr.view')->name('dr-tests.show');
        Route::post('dr-tests/{test}/confirm-objectives', [BcmsDrTestController::class, 'confirmObjectives'])
            ->middleware('permission:bcms.dr.test.record')->name('dr-tests.confirm-objectives');

        /* --- The sections whose phase has not landed yet ---------------- */
        foreach (\App\Support\Bcms\ModuleSections::all() as $bcmsSection) {
            if ($bcmsSection['live']) {
                continue;
            }

            Route::get($bcmsSection['key'], [BcmsSectionController::class, 'show'])
                ->defaults('section', $bcmsSection['key'])
                ->middleware('permission:'.$bcmsSection['permission'])
                ->name($bcmsSection['key'].'.index');
        }
    });

    /* ------------------------------------------------------------------ */
    /*  Scenario Modelling & Analysis (ADR 0027 §A1.11) */
    /* ------------------------------------------------------------------ */
    /*
     * URLs are `/risk/scenarios/...`. The enclosing group supplies `auth`; the `web`
     * group supplies `ResolveTenant` BEFORE `SubstituteBindings`
     * (bootstrap/app.php:82-97), so a `{scenario}` binding cannot resolve another
     * tenant's row — tenancy needs nothing added here, and a cross-tenant id 404s
     * rather than answering a question the caller is not entitled to ask.
     *
     * NAME PREFIX `scenario.` (SINGULAR), URL PREFIX `scenarios` (PLURAL) —
     * DELIBERATELY DIFFERENT, and recorded so nobody "fixes" the mismatch. BCMS's
     * `bcms.` matches both because its permission namespace is also `bcms.*`; here the
     * namespace is `scenario.*` (plan §6.1), and aligning route NAMES with it makes
     * `permission:scenario.view` on `scenario.index` read as one vocabulary.
     *
     * LITERAL ROUTES BEFORE `{scenario}`, or `create` and `risk-search` bind as a
     * scenario — the trap the BCMS block above documents for `settings`.
     *
     * `{scenario}` binds `App\Models\Sm\Scenario` BY ID, which is the key the routes
     * declare and the key the policies check; the uuid is for the Phase 4 graph mirror
     * (§A1.11), not for binding. Binding a child on a different key than the one declared
     * is a recurring defect family here (backend rule 6).
     */
    /*
     * Product & Project Risk Assessment (PRA — ADR 0031, Phase 1 Intake).
     */
    Route::middleware('feature:pra')->prefix('pra')->name('pra.')->group(function () {
        Route::prefix('requests')->name('requests.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Pra\PraRequestController::class, 'index'])
                ->middleware('permission:pra.request.view')->name('index');
            Route::get('create', [\App\Http\Controllers\Pra\PraRequestController::class, 'create'])
                ->middleware('permission:pra.request.create')->name('create');
            Route::post('/', [\App\Http\Controllers\Pra\PraRequestController::class, 'store'])
                ->middleware('permission:pra.request.create')->name('store');
            Route::get('{praRequest}', [\App\Http\Controllers\Pra\PraRequestController::class, 'show'])
                ->middleware('permission:pra.request.view')->name('show');
            Route::get('{praRequest}/edit', [\App\Http\Controllers\Pra\PraRequestController::class, 'edit'])
                ->middleware('permission:pra.request.update')->name('edit');
            Route::put('{praRequest}', [\App\Http\Controllers\Pra\PraRequestController::class, 'update'])
                ->middleware('permission:pra.request.update')->name('update');
            Route::post('{praRequest}/withdraw', [\App\Http\Controllers\Pra\PraRequestController::class, 'withdraw'])
                ->middleware('permission:pra.request.withdraw')->name('withdraw');
            Route::get('{praRequest}/documents/{document}', [\App\Http\Controllers\Pra\PraRequestController::class, 'downloadDocument'])
                ->middleware('permission:pra.request.view')->name('documents.download');
            Route::post('{praRequest}/clarification-reply', [\App\Http\Controllers\Pra\PraReviewController::class, 'replyClarification'])
                ->middleware('permission:pra.request.view')->name('clarification.reply');
            Route::get('{praRequest}/report/{format}', [\App\Http\Controllers\Pra\PraRequestController::class, 'downloadReport'])
                ->whereIn('format', ['pdf', 'docx'])
                ->middleware('permission:pra.request.view')->name('report.download');
            Route::post('{praRequest}/comments', [\App\Http\Controllers\Pra\PraRequestController::class, 'postPublishComment'])
                ->middleware('permission:pra.request.view')->name('comments.store');
            Route::post('{praRequest}/resubmit', [\App\Http\Controllers\Pra\PraRequestController::class, 'resubmit'])
                ->middleware('permission:pra.request.create')->name('resubmit');
        });

        Route::get('queue', [\App\Http\Controllers\Pra\PraQueueController::class, 'index'])
            ->middleware('permission:pra.queue.view')->name('queue.index');
        Route::post('queue/{praRequest}/claim', [\App\Http\Controllers\Pra\PraQueueController::class, 'claim'])
            ->middleware('permission:pra.review.manage')->name('queue.claim');

        Route::get('workload', [\App\Http\Controllers\Pra\PraWorkloadController::class, 'index'])
            ->middleware('permission:pra.workload.view')->name('workload.index');

        Route::prefix('analytics')->name('analytics.')->middleware('permission:pra.analytics.view')->group(function () {
            Route::get('/', [\App\Http\Controllers\Pra\PraAnalyticsController::class, 'index'])->name('index');
            Route::get('board-pack', [\App\Http\Controllers\Pra\PraAnalyticsController::class, 'exportBoardPack'])->name('board-pack');
            Route::get('{praRequest}/audit-export', [\App\Http\Controllers\Pra\PraAnalyticsController::class, 'auditExport'])->name('audit-export');
        });

        Route::post('review/{praRequest}/link-register', [\App\Http\Controllers\Pra\PraAnalyticsController::class, 'linkRegister'])
            ->middleware('permission:pra.register.link')->name('review.link-register');

        Route::prefix('post-launch-review/{praRequest}')->name('post-launch-review.')->middleware('permission:pra.review.manage')->group(function () {
            Route::get('/', [\App\Http\Controllers\Pra\PraPostLaunchReviewController::class, 'show'])->name('show');
            Route::post('/', [\App\Http\Controllers\Pra\PraPostLaunchReviewController::class, 'store'])->name('store');
        });

        Route::prefix('review/{praRequest}')->name('review.')->middleware('permission:pra.review.manage')->group(function () {
            Route::get('/', [\App\Http\Controllers\Pra\PraReviewController::class, 'show'])->name('show');
            Route::post('assign', [\App\Http\Controllers\Pra\PraReviewController::class, 'assignAnalyst'])->name('assign');
            Route::post('considerations', [\App\Http\Controllers\Pra\PraReviewController::class, 'storeConsideration'])->name('considerations.store');
            Route::post('documents', [\App\Http\Controllers\Pra\PraReviewController::class, 'storeDocument'])->name('documents.store');
            Route::post('clarification', [\App\Http\Controllers\Pra\PraReviewController::class, 'requestClarification'])->name('clarification.request');
            Route::post('categorisation', [\App\Http\Controllers\Pra\PraReviewController::class, 'updateCategorisation'])->name('categorisation.update');
            Route::post('library-links', [\App\Http\Controllers\Pra\PraReviewController::class, 'linkLibrary'])->name('library.link');
            Route::post('ai/generate', [\App\Http\Controllers\Pra\PraAiController::class, 'generate'])
                ->middleware('permission:pra.ai.generate')->name('ai.generate');
            Route::post('assessments/{assessment}/edit', [\App\Http\Controllers\Pra\PraAiController::class, 'edit'])
                ->middleware('permission:pra.assessment.edit')->name('assessments.edit');
            Route::post('assessments/{assessment}/finalise', [\App\Http\Controllers\Pra\PraAiController::class, 'finalise'])
                ->middleware('permission:pra.assessment.finalise')->name('assessments.finalise');
            Route::post('assessments/{assessment}/feedback', [\App\Http\Controllers\Pra\PraAiController::class, 'feedback'])
                ->name('assessments.feedback');
        });

        Route::prefix('approval/{praRequest}')->name('approval.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Pra\PraApprovalController::class, 'show'])
                ->middleware('permission:pra.approval.act')->name('show');
            Route::post('submit', [\App\Http\Controllers\Pra\PraApprovalController::class, 'submit'])
                ->middleware('permission:pra.assessment.finalise')->name('submit');
            Route::post('decide', [\App\Http\Controllers\Pra\PraApprovalController::class, 'decide'])
                ->middleware('permission:pra.approval.act')->name('decide');
            Route::post('publish', [\App\Http\Controllers\Pra\PraAiController::class, 'publish'])
                ->middleware('permission:pra.approval.act')->name('publish');
            Route::patch('conditions/{praCondition}', [\App\Http\Controllers\Pra\PraApprovalController::class, 'closeCondition'])
                ->middleware('permission:pra.condition.manage')->name('conditions.close');
        });

        Route::prefix('admin')->name('admin.')->middleware('permission:pra.admin')->group(function () {
            Route::get('intake-fields', [\App\Http\Controllers\Pra\PraIntakeFieldController::class, 'index'])
                ->name('intake-fields.index');
            Route::post('intake-fields', [\App\Http\Controllers\Pra\PraIntakeFieldController::class, 'store'])
                ->name('intake-fields.store');
            Route::put('intake-fields/{attribute}', [\App\Http\Controllers\Pra\PraIntakeFieldController::class, 'update'])
                ->name('intake-fields.update');
            Route::delete('intake-fields/{attribute}', [\App\Http\Controllers\Pra\PraIntakeFieldController::class, 'destroy'])
                ->name('intake-fields.destroy');

            Route::get('routing-rules', [\App\Http\Controllers\Pra\PraRoutingRuleController::class, 'index'])
                ->name('routing-rules.index');
            Route::post('routing-rules', [\App\Http\Controllers\Pra\PraRoutingRuleController::class, 'store'])
                ->name('routing-rules.store');
            Route::put('routing-rules/{rule}', [\App\Http\Controllers\Pra\PraRoutingRuleController::class, 'update'])
                ->name('routing-rules.update');
            Route::delete('routing-rules/{rule}', [\App\Http\Controllers\Pra\PraRoutingRuleController::class, 'destroy'])
                ->name('routing-rules.destroy');

            Route::get('report-templates', [\App\Http\Controllers\Pra\PraReportTemplateController::class, 'index'])
                ->name('report-templates.index');
            Route::post('report-templates', [\App\Http\Controllers\Pra\PraReportTemplateController::class, 'store'])
                ->name('report-templates.store');
            Route::delete('report-templates/{template}', [\App\Http\Controllers\Pra\PraReportTemplateController::class, 'destroy'])
                ->name('report-templates.destroy');
        });
    });

    Route::middleware('feature:scenario_modelling')->prefix('scenarios')->name('scenario.')->group(function () {
        Route::get('/', [SmScenarioController::class, 'index'])
            ->middleware('permission:scenario.view')->name('index');

        Route::get('create', [SmScenarioController::class, 'create'])
            ->middleware('permission:scenario.create')->name('create');

        Route::post('/', [SmScenarioController::class, 'store'])
            ->middleware('permission:scenario.create')->name('store');

        // The linked-risk type-ahead (spec 02 §5.7). An ON-DEMAND endpoint rather than a
        // shipped list: a register is thousands of rows and shipping it would cost 60 KB+,
        // five seconds at 100 kbps for a list most users never open. Gated by
        // `scenario.view` — it is part of the workspace — while the RESULTS are narrowed
        // per row by `Risk::visibleTo()`, and `url` is null for a caller without
        // `risk.view` so the combobox renders plain text instead of a link that 403s.
        Route::get('risk-search', [SmScenarioController::class, 'riskSearch'])
            ->middleware('permission:scenario.view')->name('risk-search');

        // Global Action Tracker (spec 13, ADR 0027 Amendment 3 §A3.5).
        // Declared BEFORE {scenario} so 'actions' does not bind as an ID.
        Route::get('actions', [SmScenarioActionController::class, 'index'])
            ->middleware('permission:scenario.view')->name('actions.index');

        Route::get('{scenario}', [SmScenarioController::class, 'show'])
            ->middleware('permission:scenario.view')->name('show');

        // Executive Presentation Deck View (spec 12, ADR 0027 Amendment 3 §A3.5).
        Route::get('{scenario}/deck', [SmScenarioController::class, 'deck'])
            ->middleware('permission:scenario.view')->name('deck');

        // Correction 1 §C1.4: a REDIRECT to `scenario.show`, with no screen behind it.
        // The workspace is tabbed and already carries `?tab=`, so a separate edit page
        // would be a second rendering of one form with its own validation path — the
        // divergence risk standard §10 warns about, since no test here executes
        // JavaScript. The route STAYS REGISTERED rather than being dropped, so both route
        // guards keep seeing it, `permission:scenario.update` stays declared against a real
        // route, and a bookmark or an emailed `/edit` link resolves instead of 404ing.
        Route::get('{scenario}/edit', [SmScenarioController::class, 'edit'])
            ->middleware('permission:scenario.update')->name('edit');

        // A PARTIAL update, and BOTH TABS POST TO IT (spec 01 §6.1). Neither tab loads the
        // other's fields, so a whole-object write from Qualitative would null
        // `background`, `rationale` and every governance field — silently, with a 200.
        Route::put('{scenario}', [SmScenarioController::class, 'update'])
            ->middleware('permission:scenario.update')->name('update');

        Route::put('{scenario}/causes', [SmScenarioController::class, 'updateCauses'])
            ->middleware('permission:scenario.update')->name('causes.update');

        // The sum-to-100 invariant is NOT enforced here. §A1.5 puts it at the
        // `in_design → designed` TRANSITION "and not on every draft save — a draft
        // legitimately sums to 60% mid-entry", and patched spec 03 §5.2 is explicit that
        // saving 60% must SUCCEED.
        Route::put('{scenario}/allocations', [SmScenarioController::class, 'updateAllocations'])
            ->middleware('permission:scenario.update')->name('allocations.update');

        // Phase 2 quantitative routes — gated by permission:scenario.design (ADR 0027 Amendment 2 §A2.7)
        Route::put('{scenario}/scorecard', [SmScenarioController::class, 'updateScorecard'])
            ->middleware('permission:scenario.design')->name('scorecard.update');

        Route::put('{scenario}/frequency', [SmScenarioController::class, 'updateFrequency'])
            ->middleware('permission:scenario.design')->name('frequency.update');

        Route::put('{scenario}/impact', [SmScenarioController::class, 'updateImpact'])
            ->middleware('permission:scenario.design')->name('impact.update');

        Route::put('{scenario}/insurance', [SmScenarioController::class, 'updateInsurance'])
            ->middleware('permission:scenario.design')->name('insurance.update');

        // Phase 3 variant decks & action routes (ADR 0027 Amendment 3 §A3.5)
        Route::put('{scenario}/variants', [SmScenarioController::class, 'updateVariants'])
            ->middleware('permission:scenario.update')->name('variants.update');

        Route::post('{scenario}/actions', [SmScenarioActionController::class, 'store'])
            ->middleware('permission:scenario.manage_actions')->name('actions.store');

        Route::put('{scenario}/actions/{action}', [SmScenarioActionController::class, 'update'])
            ->middleware('permission:scenario.manage_actions')->name('actions.update');

        Route::delete('{scenario}/actions/{action}', [SmScenarioActionController::class, 'destroy'])
            ->middleware('permission:scenario.manage_actions')->name('actions.destroy');

        Route::post('{scenario}/actions/{action}/promote', [SmScenarioActionController::class, 'promote'])
            ->middleware('permission:scenario.manage_actions')->name('actions.promote');

        // EVERY lifecycle transition rides this one route, including `draft → in_design`
        // (spec 01 §3). `scenario.design` does not exist in Phase 1 — §A1.10 defers it to
        // Phase 2, because nothing here is quantitative and `scenario.update` covers the
        // qualitative tabs.
        Route::post('{scenario}/status', [SmScenarioGovernanceController::class, 'status'])
            ->middleware('permission:scenario.validate')->name('status');

        Route::post('{scenario}/signoffs', [SmScenarioGovernanceController::class, 'storeSignoffs'])
            ->middleware('permission:scenario.sign_off')->name('signoffs.store');

        // STORE ONLY. §A1.7: "Append-only: Phase 1 registers no update and no destroy
        // route. A corrected note is a new note." The absence of routes here and of the
        // abilities in NotePolicy are the enforcement — not a DB trigger, which the
        // product has none of.
        Route::post('{scenario}/notes', [SmScenarioGovernanceController::class, 'storeNotes'])
            ->middleware('permission:scenario.note')->name('notes.store');
    });
});

/* ---------------------------------------------------------------------- */
/*  The BCMS calendar subscription feed — deliberately outside `auth`. */
/* ---------------------------------------------------------------------- */
/*
 * Outlook and Google fetch a subscribed calendar with no cookie and no bearer
 * token, so a feed behind the session would simply never work. The SIGNATURE is
 * the credential: per user, tamper-evident, and revocable by rotating the app
 * key (ADR 0012 — a token column would be a stored secret whose only advantage
 * is individual revocation).
 *
 * It still sits behind `feature:bcms`, and the controller sets the tenant from
 * the bound user before it reads anything. That second part is not belt and
 * braces: `OrganizationScope` is INERT with no tenant resolved, so without it
 * this route would serve every organisation's exercises in every feed.
 */
Route::middleware(['signed', 'feature:bcms'])
    ->get('bcms/calendar/{user}/calendar.ics', [\App\Http\Controllers\Bcms\CalendarController::class, 'ics'])
    ->name('bcms.calendar.ics');

/* ---------------------------------------------------------------------- */
/*  Cascade acknowledgement — the web-facing half. */
/* ---------------------------------------------------------------------- */
/*
 * A branch teller with a feature phone at three in the morning does not log
 * into a GRC platform to say "received". Criterion 3 wants three ways in:
 * the app, the signed link in the message (these two routes — a real browser
 * session, real cookies, a real CSRF token on the form `store` submits), and
 * an inbound reply posted by a gateway. That third way in has NO session and
 * never will, so it is not here — see routes/bcms-webhooks.php, registered
 * outside the `web` group in bootstrap/app.php, for it and for the two EMNS
 * provider-callback routes that were living in this same group.
 *
 * GATE 2, BCMS PHASE 7 DEFECT 1: `bcms/cascade-inbound`, `bcms/alert-reply`
 * and `bcms/provider-status` were declared inside THIS group, which put them
 * behind `ValidateCsrfToken` like every other route in `web`. A gateway posts
 * no `_token` and no session cookie, so every one of those requests 419'd
 * before the controller — and therefore the HMAC check — ever ran. That is
 * the entire inbound half of EMNS, roll-call acknowledgement included, dead
 * on arrival. Moving them out is the fix; the credential was never the
 * session, it was the HMAC in the body.
 *
 * The credential on `show`/`store` here is the signed token in the URL, an
 * HMAC of the node id compared with `hash_equals`. The controller sets
 * `TenantContext` from the resolved node before it reads anything else —
 * `OrganizationScope` is inert untenanted, and this is the second route in
 * the product where that matters.
 */
Route::middleware(['feature:bcms'])->group(function () {
    Route::get('bcms/cascade/{token}', [\App\Http\Controllers\Bcms\CascadeAckController::class, 'show'])
        ->name('bcms.cascade.ack');
    Route::post('bcms/cascade/{token}', [\App\Http\Controllers\Bcms\CascadeAckController::class, 'store'])
        ->name('bcms.cascade.ack.store');
});

/* ---------------------------------------------------------------------- */
/*  Phase 9 — exercise check-in, the same unauthenticated category. */
/* ---------------------------------------------------------------------- */
/*
 * A participant walking past a poster at an assembly point has no session
 * and no reason to have one — the same argument `CascadeAckController` makes,
 * and this is built from its exact template (class docblock,
 * `CheckInController`). The credential is the per-participant HMAC token
 * (`CheckInService::tokenFor()`/`shortCodeFor()`), verified with
 * `hash_equals`, not a permission — there is no user to check one against.
 *
 * `bcms/check-in` (no token) is the SMS/marshal short-code fallback form,
 * declared before `bcms/check-in/{token}` for the same reason `me/
 * readiness-tasks` precedes `occurrences/{occurrence}` above: it has fewer
 * segments, so there is no ambiguity to resolve, but declaring the literal
 * route first is the house convention.
 */
// Gate 2 defect 4 (BCMS Phase 9), split in two by Gate 2 review #2
// (`AppServiceProvider::registerBcmsCheckInRateLimiters()`): the short-code
// form is a human-typed 8-hex-character guess surface and stays keyed on ip
// alone (`bcms-check-in-code`); the per-participant token routes are keyed
// per TOKEN plus a generous per-ip ceiling (`bcms-check-in-token`), so a
// crowd behind one NAT each scanning their OWN code is never locked out by
// the same bucket a token-guessing attacker would exhaust.
Route::middleware(['feature:bcms', 'throttle:bcms-check-in-code'])->group(function () {
    Route::get('bcms/check-in', [\App\Http\Controllers\Bcms\CheckInController::class, 'codeForm'])
        ->name('bcms.check-in.code');
    Route::post('bcms/check-in', [\App\Http\Controllers\Bcms\CheckInController::class, 'codeStore'])
        ->name('bcms.check-in.code.store');
});
Route::middleware(['feature:bcms', 'throttle:bcms-check-in-token'])->group(function () {
    Route::get('bcms/check-in/{token}', [\App\Http\Controllers\Bcms\CheckInController::class, 'show'])
        ->name('bcms.check-in.show');
    Route::post('bcms/check-in/{token}', [\App\Http\Controllers\Bcms\CheckInController::class, 'store'])
        ->name('bcms.check-in.store');
});
