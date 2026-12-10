<?php

namespace App\Http\Controllers\Risk;

use App\Grids\GridRegistry;
use App\Http\Controllers\Concerns\PersistsConfiguredAttributes;
use App\Http\Controllers\Controller;
use App\Http\Requests\Kri\AcknowledgeBreachRequest;
use App\Http\Requests\Kri\RecordKriMeasurementRequest;
use App\Http\Requests\Kri\ResolveBreachRequest;
use App\Http\Requests\Kri\StoreKriRequest;
use App\Http\Requests\Kri\UpdateKriRequest;
use App\Http\Requests\Kri\UpdateKriThresholdsRequest;
use App\Models\BusinessProcess;
use App\Models\BusinessUnit;
use App\Models\Control;
use App\Models\Issue;
use App\Models\KeyRiskIndicator;
use App\Models\KriReadingRevision;
use App\Models\KriThresholdChangeRequest;
use App\Models\MeasureBreach;
use App\Models\MeasureValue;
use App\Models\Rcsa\RcsaCycle;
use App\Models\Risk;
use App\Models\User;
use App\Presenters\FormSchemaPresenter;
use App\Presenters\GridPresenter;
use App\Presenters\Kri\KriLibraryPresenter;
use App\Presenters\Kri\KriReturnPresenter;
use App\Services\AuditTrailService;
use App\Services\Kri\KriGovernanceService;
use App\Services\Kri\KriRedBandService;
use App\Services\Kri\KriService;
use App\Services\Kri\RedBandExplanation;
use App\Services\KriMeasureBridge;
use App\Services\MeasureService;
use App\Services\PeriodService;
use App\Support\Kri\KriBandRule;
use App\Support\Kri\KriWorkingCalendar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use ThirdLine\Platform\Tenancy\TenantContext;

/**
 * Key risk indicators (migration Phase 4.1).
 *
 * Figures come from KriService, authorisation from KeyRiskIndicatorPolicy, and
 * every write body from a Form Request in App\Http\Requests\Kri. The node-scope
 * checks the trait used to make are the policy's job now, so EnforcesNodeScope
 * and its six hand-written organization_id comparisons are gone.
 */
class KriController extends Controller
{
    // WP-05 TASK 2 — receives the fields a tenant added through the builder.
    use PersistsConfiguredAttributes;

    private const OBJECT_TYPE = 'KeyRiskIndicator';

    public function __construct(
        private readonly KriService $kris,
        private readonly FormSchemaPresenter $schemas,
    ) {}

    /* ------------------------------------------------------------------ */
    /*  Dashboard */
    /* ------------------------------------------------------------------ */

    public function dashboard(Request $request, KriReturnPresenter $returns)
    {
        Gate::authorize('viewAny', KeyRiskIndicator::class);

        $kris = $this->kris->trafficLights();

        $filteredTrafficLights = $kris
            ->filter(fn (KeyRiskIndicator $kri) => in_array($kri->current_status, ['red', 'amber', 'yellow'], true))
            ->map(fn (KeyRiskIndicator $kri) => [
                'id' => $kri->id,
                'code' => $kri->kri_code,
                'name' => $kri->name,
                'status' => $kri->current_status,
                'value' => $kri->current_value,
                'unit' => $kri->unit_of_measure,
                'trend' => $kri->trend_direction,
                'url' => route('risk.kri.show', $kri),
            ])->values()->all();

        return Inertia::render('Kri/Dashboard', [
            'kpis' => $this->kris->kpis($kris),
            'statusDistribution' => $this->kris->statusDistribution($kris),
            'breachTrend' => $this->kris->breachTrend(),
            'breaching' => $this->kris->breaching($kris),
            'trafficLights' => $filteredTrafficLights,
            'canCreate' => Gate::allows('create', KeyRiskIndicator::class),
            // ADR 0026 section 16. A closure, so a partial reload with
            // `only: ['returnsCard']` and `?period=` re-computes just this.
            'returnsCard' => fn () => $returns->card($request->user(), $request->integer('period') ?: null),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  List / breach register */
    /* ------------------------------------------------------------------ */

    public function index(Request $request, GridPresenter $presenter, KriLibraryPresenter $library)
    {
        // ADR 0026 section 15: departments by default; the flat grid for
        // `?layout=flat` or any grid-state parameter, so every existing link that
        // carries grid state keeps working.
        $gridState = ['search', 'filters', 'sort', 'direction', 'dir', 'page', 'per_page', 'view', 'columns'];

        if ($request->query('layout') !== 'flat' && ! $request->hasAny($gridState)) {
            return Inertia::render('Kri/Index', $library->landing($request->user()));
        }

        // WP-09: search, filters, sorting and export live inside the shared
        // data grid (App\Grids\Definitions\KrisGrid); the controller computes
        // only what the page header still needs.
        // WP-00: scoped like KrisGrid, so the header total counts the rows the
        // grid beneath it will show.
        $scoped = fn () => KeyRiskIndicator::where('organization_id', TenantContext::organizationId())->visibleTo();

        return Inertia::render('Kri/Index', [
            'layout' => 'flat',
            'total' => $scoped()->count(),
            'activeBreachCount' => $scoped()->where('current_status', 'red')->count(),
            'grid' => fn () => $presenter->present(GridRegistry::resolve('kris'), $request, $request->user()),
        ]);
    }

    /**
     * The breach REGISTER, not a filtered list of readings. The table itself —
     * search, filters, sorting, bulk acknowledge/resolve, export — lives inside
     * KriBreachesGrid, which this action opens with status=active so the
     * default stays the work list.
     */
    public function breaches(Request $request, GridPresenter $presenter)
    {
        Gate::authorize('viewAny', KeyRiskIndicator::class);

        if (! $request->has('filters') && ! $request->filled('view')) {
            $request->query->set('filters', ['status' => 'active']);
        }

        $orgId = TenantContext::organizationId();
        $open = MeasureBreach::query()->where('organization_id', $orgId)->open();

        $openBreaches = (clone $open)->get(['breached_at']);
        $mttrHours = MeasureBreach::meanTimeToResolveHours(
            MeasureBreach::query()->where('organization_id', $orgId)
        );

        return Inertia::render('Kri/Breaches', [
            'activeBreaches' => (clone $open)->count(),
            'redBreaches' => (clone $open)->where('band_to', 'red')->count(),
            'amberBreaches' => (clone $open)->where('band_to', 'amber')->count(),
            'avgDaysInBreach' => $openBreaches->isEmpty()
                ? 0
                : (int) round($openBreaches->avg(fn (MeasureBreach $breach) => abs(now()->diffInDays($breach->breached_at)))),
            'mttrDays' => $mttrHours === null ? null : number_format($mttrHours / 24, 1),
            'unacknowledged' => (clone $open)->where('measure_breaches.status', 'open')->count(),
            'grid' => fn () => $presenter->present(GridRegistry::resolve('kri_breaches'), $request, $request->user()),
        ]);
    }

    /* ------------------------------------------------------------------ */
    /*  Create / store */
    /* ------------------------------------------------------------------ */

    public function create(Request $request)
    {
        Gate::authorize('create', KeyRiskIndicator::class);

        return Inertia::render('Kri/Create', array_merge($this->formOptions(), [
            'departments' => $this->departmentOptions(),
            'schema' => $this->schemas->configuredOnly($this->schemas->form(self::OBJECT_TYPE)),
            // "New KRI" on a risk's KRIs tab links here with ?risk_id; the
            // form selects it only if it is one of the risks it offers.
            'riskId' => $request->integer('risk_id') ?: null,
        ]));
    }

    public function store(StoreKriRequest $request)
    {
        $kri = $this->kris->create($request->validated(), $request->user()?->id);

        $this->saveConfiguredAttributes($request, $kri);

        return redirect()->route('risk.kri.show', $kri)
            ->with('success', "KRI {$kri->kri_code} has been created.");
    }

    /* ------------------------------------------------------------------ */
    /*  Show / edit / update / destroy */
    /* ------------------------------------------------------------------ */

    public function show(Request $request, KeyRiskIndicator $kri, KriRedBandService $redBand, KriBandRule $bandRule, KriMeasureBridge $bridge, PeriodService $periods)
    {
        Gate::authorize('view', $kri);

        $kri->load(['risk', 'risks', 'owner', 'dataProvider', 'approver', 'processes', 'controls']);
        $readings = $this->kris->readings($kri);
        $redInfo = $this->redReadingInfo($kri, collect($readings->items()));
        $defaultPeriod = $periods->resolve(KriWorkingCalendar::today(), $bridge->periodTypeFor($kri), TenantContext::organizationId());
        $orgId = TenantContext::organizationId();
        $user = $request->user();

        $revisions = KriReadingRevision::query()
            ->where('kri_id', $kri->id)
            ->with(['period', 'enteredBy', 'validatedBy'])
            ->orderByDesc('id')
            ->limit(30)
            ->get()
            ->map(fn (KriReadingRevision $rev) => [
                'id' => $rev->id,
                'period' => $rev->period?->name,
                'revisionNumber' => $rev->revision_number,
                'supersedesId' => $rev->supersedes_revision_id,
                'isSuperseded' => (bool) $rev->is_superseded,
                'validationStatus' => $rev->validation_status ?? KriReadingRevision::VALIDATION_PENDING,
                'validatedBy' => $rev->validatedBy?->name,
                'validatedAt' => $rev->validated_at?->format('d M Y, H:i'),
                'validationNotes' => $rev->validation_notes,
                'canValidate' => ! $rev->is_superseded
                    && $rev->isPendingValidation()
                    && $user !== null
                    && Gate::forUser($user)->allows('validateReading', [$kri, $rev]),
                'value' => (float) $rev->value,
                'band' => $rev->rag_band,
                'dataSource' => $rev->data_source,
                'correctionReason' => $rev->correction_reason,
                'enteredBy' => $rev->enteredBy?->name,
                'recordedAt' => $rev->entered_at?->format('d M Y, H:i'),
            ])->all();

        $thresholdChanges = KriThresholdChangeRequest::query()
            ->where('kri_id', $kri->id)
            ->with(['requester', 'decider'])
            ->orderByDesc('id')
            ->limit(20)
            ->get()
            ->map(fn (KriThresholdChangeRequest $req) => [
                'id' => $req->id,
                'direction' => $req->direction,
                'oldGreen' => $req->old_green_threshold,
                'oldRed' => $req->old_red_threshold,
                'newGreen' => $req->new_green_threshold,
                'newRed' => $req->new_red_threshold,
                'reason' => $req->change_reason,
                'status' => $req->status,
                'requestedBy' => $req->requester?->name,
                'requestedAt' => $req->requested_at?->format('d M Y, H:i'),
                'decidedBy' => $req->decider?->name,
                'decidedAt' => $req->decided_at?->format('d M Y, H:i'),
                'decisionNotes' => $req->decision_notes,
                'canDecide' => $req->isPending() && $user !== null && Gate::forUser($user)->allows('decideThresholdChange', [$kri, $req]),
            ])->all();

        $linkedProcesses = $kri->processes->map(fn (BusinessProcess $p) => [
            'id' => (int) $p->id,
            'code' => $p->code,
            'name' => $p->name,
            'url' => route('risk.processes.show', $p),
        ])->values()->all();

        $linkedControls = $kri->controls->map(fn (Control $c) => [
            'id' => (int) $c->id,
            'code' => $c->control_code,
            'name' => $c->name,
        ])->values()->all();

        $linkedRisks = $kri->risks->map(fn (Risk $r) => [
            'id' => (int) $r->id,
            'code' => $r->risk_code,
            'title' => $r->title,
            'url' => route('risk.register.show', $r),
        ])->values()->all();

        $processOptions = Gate::allows('update', $kri)
            ? BusinessProcess::query()
                ->where('organization_id', $orgId)
                ->orderBy('name')
                ->get(['id', 'code', 'name'])
                ->map(fn (BusinessProcess $p) => ['id' => (int) $p->id, 'code' => $p->code, 'name' => $p->name])
                ->all()
            : [];

        $controlOptions = Gate::allows('update', $kri)
            ? Control::query()
                ->where('organization_id', $orgId)
                ->orderBy('control_code')
                ->get(['id', 'control_code', 'name'])
                ->map(fn (Control $c) => ['id' => (int) $c->id, 'code' => $c->control_code, 'name' => $c->name])
                ->all()
            : [];

        $riskOptions = Gate::allows('update', $kri)
            ? Risk::query()
                ->where('organization_id', $orgId)
                ->orderBy('risk_code')
                ->limit(200)
                ->get(['id', 'risk_code', 'title'])
                ->map(fn (Risk $r) => ['id' => (int) $r->id, 'code' => $r->risk_code, 'title' => $r->title])
                ->all()
            : [];

        $openIssueOptions = Gate::allows('kri.acknowledge_breach')
            ? Issue::query()
                ->where('organization_id', $orgId)
                ->whereNotIn('issue_status', ['CLOSED', 'CANCELLED'])
                ->orderByDesc('id')
                ->limit(100)
                ->get(['id', 'issue_reference', 'title', 'issue_status'])
                ->map(fn (Issue $i) => [
                    'id' => (int) $i->id,
                    'reference' => $i->issue_reference,
                    'title' => $i->title,
                    'status' => $i->issue_status,
                ])
                ->all()
            : [];

        $openRcsaCycles = Gate::allows('kri.acknowledge_breach')
            ? RcsaCycle::query()
                ->where('organization_id', $orgId)
                ->whereIn('status', [RcsaCycle::OPEN, RcsaCycle::IN_REVIEW])
                ->orderByDesc('period_start')
                ->limit(20)
                ->get(['id', 'name', 'status'])
                ->map(fn (RcsaCycle $c) => ['id' => (int) $c->id, 'name' => $c->name, 'status' => $c->status])
                ->all()
            : [];

        $breaches = $this->kris->breachesFor($kri);
        if ($breaches instanceof \Illuminate\Database\Eloquent\Collection) {
            $breaches->loadMissing(['linkedIssue:id,issue_reference,issue_status', 'dispositionBy:id,name', 'triggeredRcsaAssessment:id,status']);
        }

        return Inertia::render('Kri/Show', [
            'kri' => $this->detail($kri),
            'history' => $this->kris->history($kri),
            'readings' => [
                'data' => collect($readings->items())->map(fn (MeasureValue $value) => [
                    'id' => $value->id,
                    'period' => $value->period?->name,
                    'value' => $value->value === null ? null : (float) $value->value,
                    'band' => $value->rag_band,
                    'enteredBy' => $value->enteredBy?->name,
                    'recordedAt' => $value->entered_at?->format('d M Y, H:i'),
                    'source' => $value->source,
                    'root_cause' => $redInfo[$value->period_id]['root_cause'] ?? null,
                    'issue' => $redInfo[$value->period_id]['issue'] ?? null,
                ])->all(),
                'links' => $readings->linkCollection()->toArray(),
                'meta' => [
                    'from' => $readings->firstItem(),
                    'to' => $readings->lastItem(),
                    'total' => $readings->total(),
                ],
            ],
            'readingRevisions' => $revisions,
            'thresholdChanges' => $thresholdChanges,
            'linkedRisks' => $linkedRisks,
            'linkedProcesses' => $linkedProcesses,
            'linkedControls' => $linkedControls,
            'riskOptions' => $riskOptions,
            'processOptions' => $processOptions,
            'controlOptions' => $controlOptions,
            'openIssueOptions' => $openIssueOptions,
            'openRcsaCycles' => $openRcsaCycles,
            'breachDispositions' => MeasureBreach::DISPOSITIONS,
            'breaches' => $breaches->map(fn (MeasureBreach $breach) => [
                'id' => $breach->id,
                'period' => $breach->period?->name,
                'from' => $breach->band_from,
                'to' => $breach->band_to,
                'status' => $breach->status,
                'disposition' => $breach->disposition,
                'dispositionNotes' => $breach->disposition_notes,
                'dispositionBy' => $breach->dispositionBy?->name,
                'breachedAt' => $breach->breached_at?->format('d M Y'),
                'acknowledgedBy' => $breach->acknowledgedBy?->name,
                'linkedIssue' => $breach->linkedIssue ? [
                    'id' => (int) $breach->linkedIssue->id,
                    'reference' => $breach->linkedIssue->issue_reference,
                    'status' => $breach->linkedIssue->issue_status,
                    'url' => route('risk.issues.show', $breach->linkedIssue),
                ] : null,
                'triggeredAssessment' => $breach->triggeredRcsaAssessment ? [
                    'id' => (int) $breach->triggeredRcsaAssessment->id,
                    'status' => $breach->triggeredRcsaAssessment->status,
                    'url' => route('rcsa.assessments.show', $breach->triggeredRcsaAssessment),
                ] : null,
                'reassessmentTriggeredAt' => $breach->reassessment_triggered_at?->format('d M Y, H:i'),
            ])->all(),
            'bandRule' => KriBandRule::withPeriod($bandRule->forReading($kri, $defaultPeriod), $defaultPeriod),
            'openKriIssue' => $this->openIssuePayload($redBand->openIssueFor($kri)),
            'ownerOptions' => $this->userOptions(),
            'redBandDefaults' => ['owner_id' => $kri->kri_owner_id ?? $kri->owner_id],
            'can' => [
                'update' => Gate::allows('update', $kri),
                'delete' => Gate::allows('delete', $kri),
                'recordMeasurement' => Gate::allows('recordMeasurement', $kri),
                'acknowledgeBreach' => $kri->id && Gate::allows('kri.acknowledge_breach'),
                'approveDefinition' => $user !== null && Gate::forUser($user)->allows('approveDefinition', $kri),
            ],
        ]);
    }

    public function edit(KeyRiskIndicator $kri, KriRedBandService $redBand, KriBandRule $bandRule)
    {
        Gate::authorize('update', $kri);

        $formDirection = $kri->threshold_direction === 'lower_worse' ? 'lower_is_worse' : 'higher_is_worse';
        $breach = $this->latestOpenRedBreach($kri);

        return Inertia::render('Kri/Edit', array_merge($this->formOptions(), [
            'departments' => $this->departmentOptions(),
            'bandRule' => $bandRule->forBoundaries($formDirection, $kri->green_threshold, $kri->red_threshold),
            'openKriIssue' => $this->openIssuePayload($redBand->openIssueFor($kri)),
            'openRedBreach' => $breach === null ? null : [
                'id' => (int) $breach->id,
                'period_label' => $breach->period?->name,
                'root_cause' => $breach->root_cause,
            ],
            'redBandDefaults' => ['owner_id' => $kri->kri_owner_id ?? $kri->owner_id],
            'kri' => [
                'id' => $kri->id,
                'code' => $kri->kri_code,
                'kri_name' => $kri->name,
                'description' => $kri->description,
                'measurement_unit' => $kri->unit_of_measure,
                'measurement_frequency' => $kri->measurement_frequency,
                'data_source' => $kri->data_source,
                'kri_owner_id' => $kri->owner_id,
                'target_value' => $kri->target_value,
                'formula' => $kri->formula,
                'is_active' => (bool) $kri->is_active,
                'business_unit_id' => $kri->business_unit_id,
                'direction' => $kri->threshold_direction === 'lower_worse' ? 'lower_is_worse' : 'higher_is_worse',
                'green_threshold' => $kri->green_threshold,
                'red_threshold' => $kri->red_threshold,
            ],
            'schema' => $this->schemas->configuredOnly($this->schemas->form(self::OBJECT_TYPE, $kri, omit: ['risk_id'])),
        ]));
    }

    public function update(UpdateKriRequest $request, KeyRiskIndicator $kri, KriBandRule $bands, KriRedBandService $redBand)
    {
        $validated = $request->validated();

        // The KRI update and the explanation share ONE transaction (ADR 0026 6.3).
        MeasureService::deferringAnnouncements(fn () => DB::transaction(function () use ($kri, $validated, $request, $bands, $redBand) {
            $this->kris->update($kri, $validated, $request->user()?->id);

            $target = $validated['target_value'] ?? null;
            $explanation = RedBandExplanation::fromPayload($validated['red_band'] ?? null);

            if ($explanation !== null && $target !== null && $bands->isRed(
                $bands->forBoundaries((string) $validated['direction'], $validated['green_threshold'] ?? null, $validated['red_threshold'] ?? null),
                (float) $target,
            )) {
                $redBand->applyToTarget($kri, $explanation, $request->user());
            }
        }));

        $this->saveConfiguredAttributes($request, $kri);

        return redirect()->route('risk.kri.show', $kri)
            ->with('success', "KRI {$kri->kri_code} has been updated.");
    }

    public function destroy(KeyRiskIndicator $kri)
    {
        Gate::authorize('delete', $kri);

        $code = $kri->kri_code;
        $kri->delete();

        return redirect()->route('risk.kri.index')->with('success', "KRI {$code} has been deleted.");
    }

    /* ------------------------------------------------------------------ */
    /*  Measurements */
    /* ------------------------------------------------------------------ */

    public function recordMeasurement(RecordKriMeasurementRequest $request, KeyRiskIndicator $kri)
    {
        $validated = $request->validated();

        $result = MeasureService::deferringAnnouncements(fn () => DB::transaction(function () use ($kri, $validated, $request) {
            $result = $this->kris->recordMeasurement($kri, $validated, $request->user()?->id);

            $explanation = RedBandExplanation::fromPayload($validated['red_band'] ?? null);

            if ($result['band'] === 'red' && $explanation !== null) {
                app(KriRedBandService::class)->applyToReading($kri, $result['period'], $result['value'], $explanation, $request->user());
            }

            return $result;
        }));

        $band = $result['band'];
        $message = "Measurement recorded for {$result['period']->name}.";

        if ($band !== null) {
            $message .= ' Status: '.strtoupper($band).'.';
        }

        if ($result['breach'] !== null && $result['breach']->wasRecentlyCreated) {
            $message .= ' A breach has been opened for acknowledgement.';
        }

        return back()->with($band === 'red' ? 'warning' : 'success', $message);
    }

    /**
     * Phase 4: Append-only correction of an existing KRI reading (supersession).
     */
    public function correctReading(Request $request, KeyRiskIndicator $kri, MeasureValue $reading, KriGovernanceService $governance)
    {
        Gate::authorize('recordMeasurement', $kri);

        $validated = $request->validate([
            'value' => ['required', 'numeric'],
            'correction_reason' => ['required', 'string', 'min:5', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $result = $governance->correctReading(
                $kri,
                $reading,
                (float) $validated['value'],
                $validated['correction_reason'],
                $request->user(),
                $validated['notes'] ?? null,
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with(
            'success',
            "Reading superseded with revision #{$result['revision']->revision_number}."
        );
    }

    /**
     * Phase 4: Request a governed threshold change (Maker step).
     */
    public function requestThresholdChange(Request $request, KeyRiskIndicator $kri, KriGovernanceService $governance)
    {
        Gate::authorize('update', $kri);

        $validated = $request->validate([
            'direction' => ['nullable', 'in:higher_is_worse,lower_is_worse'],
            'green_threshold' => ['nullable', 'numeric'],
            'red_threshold' => ['required', 'numeric'],
            'change_reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        $governance->requestThresholdChange(
            $kri,
            isset($validated['green_threshold']) ? (float) $validated['green_threshold'] : null,
            (float) $validated['red_threshold'],
            $validated['change_reason'],
            $request->user(),
            $validated['direction'] ?? null,
        );

        return back()->with('success', 'Threshold change request submitted for independent approval.');
    }

    /**
     * Phase 4: Approve or reject a pending threshold change request (Checker step, Maker-Checker SoD).
     */
    public function decideThresholdChange(Request $request, KeyRiskIndicator $kri, KriThresholdChangeRequest $changeRequest, KriGovernanceService $governance)
    {
        if ((int) $changeRequest->kri_id !== (int) $kri->id) {
            abort(404);
        }

        Gate::authorize('decideThresholdChange', [$kri, $changeRequest]);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'decision_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $governance->decideThresholdChange(
                $changeRequest,
                $validated['decision'],
                $validated['decision_notes'] ?? null,
                $request->user(),
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $verb = $validated['decision'] === 'approved' ? 'approved and applied' : 'rejected';

        return back()->with('success', "Threshold change request {$verb}.");
    }

    /**
     * Phase 4 / Phase F: Sync canonical KRI <-> Process, Control, and Risk M:N mappings.
     */
    public function syncMappings(Request $request, KeyRiskIndicator $kri, KriGovernanceService $governance)
    {
        Gate::authorize('update', $kri);

        $validated = $request->validate([
            'process_ids' => ['present', 'array'],
            'process_ids.*' => ['integer'],
            'control_ids' => ['present', 'array'],
            'control_ids.*' => ['integer'],
            'risk_ids' => ['nullable', 'array'],
            'risk_ids.*' => ['integer'],
        ]);

        $governance->syncMappings(
            $kri,
            $validated['process_ids'],
            $validated['control_ids'],
            $request->user(),
            array_key_exists('risk_ids', $validated) ? ($validated['risk_ids'] ?? []) : null,
        );

        return back()->with('success', 'KRI mappings updated.');
    }

    /**
     * Phase F (#49): Maker-Checker approval/rejection of a KRI definition.
     */
    public function decideApproval(Request $request, KeyRiskIndicator $kri, KriGovernanceService $governance)
    {
        Gate::authorize('approveDefinition', $kri);

        $validated = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $governance->decideKriApproval($kri, $validated['decision'], $validated['notes'] ?? null, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "KRI definition {$validated['decision']}.");
    }

    /**
     * Phase F (#49): Maker-Checker validation/rejection of a KRI reading revision.
     */
    public function validateReading(Request $request, KeyRiskIndicator $kri, KriReadingRevision $revision, KriGovernanceService $governance)
    {
        if ((int) $revision->kri_id !== (int) $kri->id) {
            abort(404);
        }

        Gate::authorize('validateReading', [$kri, $revision]);

        $validated = $request->validate([
            'decision' => ['required', 'in:validated,rejected'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $governance->validateReadingRevision($revision, $validated['decision'], $validated['notes'] ?? null, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "KRI reading revision #{$revision->revision_number} {$validated['decision']}.");
    }

    /**
     * Phase F (#50): Document investigation disposition for a KRI breach.
     */
    public function recordBreachDisposition(Request $request, MeasureBreach $breach, KriGovernanceService $governance)
    {
        Gate::authorize('recordDisposition', $breach);

        $validated = $request->validate([
            'disposition' => ['required', 'in:'.implode(',', MeasureBreach::DISPOSITIONS)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $governance->recordBreachDisposition($breach, $validated['disposition'], $validated['notes'] ?? null, $request->user());
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Breach investigation disposition recorded.');
    }

    /**
     * Phase F (#52): Link a KRI breach to an existing Issue rather than duplicating.
     */
    public function linkBreachIssue(Request $request, MeasureBreach $breach, KriGovernanceService $governance)
    {
        Gate::authorize('linkIssue', $breach);

        $validated = $request->validate([
            'issue_id' => ['required', 'integer', 'exists:issues,id'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $issue = Issue::query()
            ->where('organization_id', TenantContext::organizationId())
            ->findOrFail((int) $validated['issue_id']);

        try {
            $governance->linkBreachToExistingIssue($breach, $issue, $request->user(), $validated['notes'] ?? null);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Breach linked to existing issue {$issue->issue_reference}.");
    }

    /**
     * Phase F (#53): Trigger RCSA reassessment from a material KRI breach.
     */
    public function triggerBreachReassessment(Request $request, MeasureBreach $breach, KriGovernanceService $governance)
    {
        Gate::authorize('triggerReassessment', $breach);

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:2000'],
            'rcsa_cycle_id' => ['nullable', 'integer', 'exists:rcsa_cycles,id'],
        ]);

        try {
            $result = $governance->triggerRcsaReassessment(
                $breach,
                $request->user(),
                $validated['reason'] ?? null,
                isset($validated['rcsa_cycle_id']) ? (int) $validated['rcsa_cycle_id'] : null,
            );
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $msg = 'RCSA reassessment triggered.';
        if ($result['assessment'] !== null) {
            $msg .= " Assessment #{$result['assessment']->id} is ready in the RCSA workspace.";
        }

        return back()->with('success', $msg);
    }

    /* ------------------------------------------------------------------ */
    /*  Thresholds */
    /* ------------------------------------------------------------------ */

    public function thresholds(Request $request)
    {
        Gate::authorize('viewAny', KeyRiskIndicator::class);

        $kris = KeyRiskIndicator::where('organization_id', TenantContext::organizationId())
            ->with('risk')
            ->orderBy('kri_code')
            ->paginate(25);

        return Inertia::render('Kri/Thresholds', [
            'kris' => [
                'data' => collect($kris->items())->map(fn (KeyRiskIndicator $kri) => [
                    'id' => $kri->id,
                    'code' => $kri->kri_code,
                    'name' => $kri->name,
                    'unit' => $kri->unit_of_measure,
                    'status' => $kri->current_status,
                    'currentValue' => $kri->current_value === null ? null : (float) $kri->current_value,
                    'direction' => $kri->threshold_direction === 'lower_worse' ? 'lower_is_worse' : 'higher_is_worse',
                    'green_threshold' => $kri->green_threshold,
                    'amber_threshold' => $kri->amber_threshold,
                    'red_threshold' => $kri->red_threshold,
                    'riskCode' => $kri->risk?->risk_code,
                ])->all(),
                'links' => $kris->linkCollection()->toArray(),
                'meta' => ['from' => $kris->firstItem(), 'to' => $kris->lastItem(), 'total' => $kris->total()],
            ],
            'canManage' => Gate::allows('manageThresholds', KeyRiskIndicator::class),
        ]);
    }

    public function updateThresholds(UpdateKriThresholdsRequest $request)
    {
        $changed = $this->kris->updateThresholds($request->validated()['kris']);

        return redirect()->route('risk.kri.thresholds')->with(
            'success',
            $changed === 0
                ? 'No threshold changes to save.'
                : $changed.' '.($changed === 1 ? 'indicator' : 'indicators').' updated.',
        );
    }

    /* ------------------------------------------------------------------ */
    /*  Breach lifecycle */
    /* ------------------------------------------------------------------ */

    public function acknowledgeBreach(AcknowledgeBreachRequest $request, MeasureBreach $breach)
    {
        if ($breach->status !== 'open') {
            return back()->with('error', 'Only an open breach can be acknowledged.');
        }

        $validated = $request->validated();

        $breach->update([
            'status' => 'acknowledged',
            'acknowledged_by' => $request->user()->id,
            'acknowledged_at' => now(),
            'note' => $validated['note'] ?? $breach->note,
            'root_cause' => $validated['root_cause'] ?? $breach->root_cause,
        ]);

        AuditTrailService::record($breach, 'breach_acknowledged', 'status', 'open', 'acknowledged');

        return back()->with('success', 'Breach acknowledged.');
    }

    public function resolveBreach(ResolveBreachRequest $request, MeasureBreach $breach)
    {
        if (in_array($breach->status, ['resolved', 'false_positive'], true)) {
            return back()->with('error', 'This breach is already closed.');
        }

        $validated = $request->validated();
        $previous = $breach->status;

        $breach->update([
            'status' => $validated['outcome'],
            'resolved_at' => now(),
            'root_cause' => $validated['root_cause'] ?? $breach->root_cause,
            'note' => $validated['note'] ?? $breach->note,
        ]);

        AuditTrailService::record($breach, 'breach_closed', 'status', $previous, $validated['outcome']);

        return back()->with('success', 'Breach closed.');
    }

    /* ------------------------------------------------------------------ */
    /*  Presentation */
    /* ------------------------------------------------------------------ */

    /** @return list<array{id: int, name: string}> */
    private function departmentOptions(): array
    {
        return BusinessUnit::query()
            ->where('organization_id', TenantContext::organizationId())
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (BusinessUnit $unit) => ['id' => (int) $unit->id, 'name' => $unit->name])
            ->all();
    }

    /** @return list<array{id: int, name: string}> */
    private function userOptions(): array
    {
        return User::where('organization_id', TenantContext::organizationId())
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => (int) $user->id, 'name' => $user->name])
            ->all();
    }

    /** @return array<string, mixed>|null */
    private function openIssuePayload(?\App\Models\Issue $issue): ?array
    {
        return $issue === null ? null : [
            'id' => (int) $issue->id,
            'reference' => $issue->issue_reference,
            'status' => $issue->issue_status,
            'due_date' => $issue->remediation_due_date?->toDateString(),
            'action_plan' => $issue->action_plan,
            'observation' => $issue->observation,
            'responsible_owner_id' => $issue->responsible_owner_id,
            'url' => Gate::allows('view', $issue) ? route('risk.issues.show', $issue) : null,
        ];
    }

    private function latestOpenRedBreach(KeyRiskIndicator $kri): ?MeasureBreach
    {
        $measure = app(KriMeasureBridge::class)->measureFor($kri);

        return $measure === null ? null : MeasureBreach::query()
            ->where('measure_id', $measure->id)
            ->where('object_id', app(\App\Services\MeasureService::class)->objectIdFor($kri))
            ->where('band_to', 'red')
            ->whereIn('status', ['open', 'acknowledged'])
            ->with('period')
            ->orderByDesc('breached_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Root cause and Issue for the red readings on a page: one breach query,
     * keyed by period.
     *
     * @param  \Illuminate\Support\Collection<int, MeasureValue>  $values
     * @return array<int, array{root_cause: ?string, issue: ?array<string, mixed>}>
     */
    private function redReadingInfo(KeyRiskIndicator $kri, $values): array
    {
        $periodIds = $values->where('rag_band', 'red')->pluck('period_id')->unique()->all();
        $measure = app(KriMeasureBridge::class)->measureFor($kri);

        if ($periodIds === [] || $measure === null) {
            return [];
        }

        return MeasureBreach::query()
            ->where('measure_id', $measure->id)
            ->where('object_id', app(\App\Services\MeasureService::class)->objectIdFor($kri))
            ->where('band_to', 'red')
            ->whereIn('period_id', $periodIds)
            ->with('linkedIssue')
            ->orderBy('id')
            ->get()
            ->keyBy('period_id')
            ->map(fn (MeasureBreach $breach) => [
                'root_cause' => $breach->root_cause,
                'issue' => $breach->linkedIssue === null ? null : [
                    'reference' => $breach->linkedIssue->issue_reference,
                    'status' => $breach->linkedIssue->issue_status,
                    'due_date' => $breach->linkedIssue->remediation_due_date?->toDateString(),
                    'url' => Gate::allows('view', $breach->linkedIssue) ? route('risk.issues.show', $breach->linkedIssue) : null,
                ],
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private function formOptions(): array
    {
        $orgId = TenantContext::organizationId();

        return [
            'risks' => Risk::where('organization_id', $orgId)
                ->orderBy('risk_code')
                ->get()
                ->map(fn (Risk $risk) => ['id' => $risk->id, 'code' => $risk->risk_code, 'title' => $risk->title])
                ->all(),
            'users' => User::where('organization_id', $orgId)
                ->orderBy('name')
                ->get()
                ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name])
                ->all(),
            'frequencies' => KeyRiskIndicator::FREQUENCIES,
            'directions' => KeyRiskIndicator::DIRECTIONS,
        ];
    }

    /** @return array<string, mixed> */
    private function detail(KeyRiskIndicator $kri): array
    {
        return [
            'id' => $kri->id,
            'code' => $kri->kri_code,
            'name' => $kri->name,
            'description' => $kri->description,
            'unit' => $kri->unit_of_measure,
            'frequency' => $kri->measurement_frequency,
            'dataSource' => $kri->data_source,
            'formula' => $kri->formula,
            'status' => $kri->current_status,
            'currentValue' => $kri->current_value === null ? null : (float) $kri->current_value,
            'targetValue' => $kri->target_value === null ? null : (float) $kri->target_value,
            'trend' => $kri->trend_direction,
            'isActive' => (bool) $kri->is_active,
            'approvalStatus' => $kri->approval_status ?? KeyRiskIndicator::APPROVAL_APPROVED,
            'approvedBy' => $kri->approver?->name,
            'approvedAt' => $kri->approved_at?->format('d M Y, H:i'),
            'approvalNotes' => $kri->approval_notes,
            'direction' => $kri->threshold_direction,
            'greenThreshold' => $kri->green_threshold,
            'redThreshold' => $kri->red_threshold,
            'owner' => $kri->owner?->name,
            'dataProvider' => $kri->dataProvider?->name,
            'risk' => $kri->risk ? [
                'code' => $kri->risk->risk_code,
                'title' => $kri->risk->title,
                'url' => route('risk.register.show', $kri->risk),
            ] : null,
        ];
    }
}
