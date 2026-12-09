<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule GRC commands
Schedule::command('issues:check-overdue')->dailyAt('08:00');
Schedule::command('kri:check-breaches')->dailyAt('07:00');
Schedule::command('treatments:check-overdue')->dailyAt('08:30');
Schedule::command('regulatory:check-deadlines')->twiceDaily(8, 16);

// ADR 0026 section 12. DAILY, never monthlyOn(1): the 1st is often not a working
// day (2026-11-01 is a Sunday), and the command itself acts only on the first
// working day. 07:00 Lagos is 06:00 UTC, before my:digest (07:30 UTC), so the
// digest carries the new return. The watchdog runs three hours later.
//
// `withoutOverlapping(60)`, NOT THE DEFAULT. The default mutex lives 1440
// minutes, which on a ONCE-A-DAY command is a trap: a run killed outright
// (OOM, deploy) keeps its mutex until the same minute tomorrow, and tomorrow's
// tick at that minute can find it still held and skip without a word. For the
// watchdog that is the watchdog going quiet. Sixty minutes is the watchdog's
// own "stuck" threshold: a run older than that is stuck by definition, so the
// mutex has nothing left to protect. `onOneServer()` as the BCMS daily jobs
// use it: `withoutOverlapping()` is per server, and two app servers would
// otherwise both run the cycle (harmless, the rows are the idempotency) and
// both raise the watchdog's alert (not harmless: every holder told twice).
Schedule::command('kri:open-cycle')->dailyAt('07:00')->timezone('Africa/Lagos')->withoutOverlapping(60)->onOneServer();
Schedule::command('loss:open-returns')->dailyAt('07:00')->timezone('Africa/Lagos')->withoutOverlapping(60)->onOneServer();
Schedule::command('kri:cycle-watchdog')->dailyAt('10:00')->timezone('Africa/Lagos')->withoutOverlapping(60)->onOneServer();

// RCSA v2 P5 (§9.3). After the other overdue sweeps, so a morning's digest
// reports one consistent picture. Reminders fire at exactly T-14, T-7 and T-0,
// which is what makes a second run in one day a duplicate rather than a wrong
// answer — see CheckRcsaActionPlans for why there is no "last reminded" column.
Schedule::command('rcsa:check-action-plans')->dailyAt('08:45');

// PRA (ADR 0032 D6.24). Both are no-ops while features.pra is off.
Schedule::command('pra:sweep-slas')->hourly()->withoutOverlapping(30)->onOneServer();
Schedule::command('pra:prune-ai-responses')->dailyAt('02:30')->withoutOverlapping(60)->onOneServer();

// P7 (§11). Before the action-plan sweep, so a unit that is behind hears about
// the assessment first and the remediation second. Same T-14/T-7/T-0 milestone
// shape, which is what makes both idempotent without a "last reminded" column.
Schedule::command('rcsa:check-cycle-deadlines')->dailyAt('08:40');

// WP-04. The CBN publishes rates on business days; the fetcher runs before the
// KRI check so a monetary limit is evaluated against that morning's rate.
Schedule::command('fx:fetch-cbn-rates')->weekdays()->dailyAt('06:30');

// WP-08. After the overnight checks above have updated statuses, so the
// digest reports the morning's truth. Weekdays: a Saturday digest of
// weekday-due work is noise that trains people to ignore Monday's.
Schedule::command('my:digest')->weekdays()->dailyAt('07:30');

// WP-06. Hourly, not nightly: an SLA measured in hours cannot be enforced by a
// job that runs once a day, and a loss event's level-1 decision sits inside the
// CBN seven-day reporting window.
Schedule::command('workflow:sweep-slas')->hourly()->withoutOverlapping();

// Definitions that trigger on a schedule — a quarterly re-attestation of
// accepted risks, an annual policy review. Nothing runs unless a definition
// declares the matching cadence.
Schedule::command('workflow:run-scheduled --cadence=daily')->dailyAt('06:00');
Schedule::command('workflow:run-scheduled --cadence=weekly')->weeklyOn(1, '06:15');
Schedule::command('workflow:run-scheduled --cadence=monthly')->monthlyOn(1, '06:30');
Schedule::command('workflow:run-scheduled --cadence=quarterly')->quarterlyOn(1, '06:45');

// WP-07. Connector syncs, per cadence. A connector that has never run does its
// first pass as a dry run, so its field mapping is proved against real rows
// before anything reaches the measure engine.
Schedule::command('connectors:run --schedule=hourly')->hourly()->withoutOverlapping();
Schedule::command('connectors:run --schedule=daily')->dailyAt('05:30');
Schedule::command('connectors:run --schedule=weekly')->weeklyOn(1, '05:45');
Schedule::command('connectors:run --schedule=monthly')->monthlyOn(1, '06:00');

// Formula thresholds are re-evaluated after a period closes. The close screen
// runs this too — this is the safety net for periods closed by a job, and for a
// denominator (capital, CPI) entered days after the close itself.
Schedule::command('measures:rebaseline-thresholds')->monthlyOn(2, '05:00');

// Licensing (migration Phase 0): keep the deployment visible to the
// LicensingServer — and pick up revocations and entitlement changes — even
// when the app receives no traffic. The command itself defers to the
// server-driven heartbeat / revocation cadence, so hourly is a ceiling.
Schedule::command('license:heartbeat')->hourly()->withoutOverlapping();

// TPRM Phase 3 (FR-EVD-02). Before the morning digest, so a relationship owner
// who has a certificate expiring in seven days reads it in the same sweep as
// the rest of their day. The command no-ops when the module's feature flag is
// off, so an installation without TPRM schedules nothing that does anything.
Schedule::command('tprm:check-evidence-expiry')->dailyAt('07:15');

// TPRM Phase 4. Renewals run BEFORE the obligation sweep: a contract whose
// notice window closes today is a bigger fact than a duty falling due, and a
// reader working down a morning's notifications should meet it first.
//
// FR-CTR-02 keys these to the NOTICE deadline, not the expiry date. A contract
// expiring in ninety days with a hundred-and-twenty-day notice period has
// already renewed, and an expiry-based reminder tells somebody about a
// decision that is no longer theirs to make.
Schedule::command('tprm:check-contract-renewals')->dailyAt('07:20');
Schedule::command('tprm:check-obligations')->dailyAt('07:25');

// TPRM Phase 5. After the obligation sweep, because a finding raised by that
// sweep should be in the register before the scores are recomputed. Lapsed
// risk acceptances reopen first, then the engagements whose inputs actually
// changed are rescored — never every engagement nightly, which would turn the
// score-run table into a record of the passage of time rather than of
// decisions.
Schedule::command('tprm:recompute-scores')->dailyAt('07:35');

// TPRM Phase 6 (FR-MON-09). Last of the TPRM sweeps, because it derives
// signals from the state the earlier ones have just updated — an obligation
// breached at 07:25 should appear in the monitoring stream at 07:40, not
// tomorrow. The internal generator runs whether or not any external feed is
// configured, which is what makes "continuous monitoring" true on day one for
// a client with no data budget.
Schedule::command('tprm:run-monitoring')->dailyAt('07:40');

// TPRM Phase 6. Before the monitoring sweep, so a designation published
// overnight is on the list by the time anything screens against it. A failed
// refresh leaves the previous list standing and the screening driver reports a
// failure rather than a clear result — an empty or stale list must never be
// mistaken for a clean search.
Schedule::command('tprm:refresh-sanctions-lists')->dailyAt('05:15');

// TPRM Phase 7. Before the monitoring sweep, because an expired grant becomes
// a Critical finding and the residual score should pick it up in the same
// night rather than the next one.
Schedule::command('tprm:reconcile-access')->dailyAt('07:30');

// TPRM Phase 9. EVERY FIFTEEN MINUTES, which is unusual here and is a property
// of the clocks rather than of the module: a 24-hour CBN window escalates at
// 50% and 80% — twelve and roughly nineteen hours — and a daily job would miss
// the first threshold entirely on an incident reported in the afternoon. The
// escalation table's unique index makes the frequency safe.
Schedule::command('tprm:run-clocks')->everyFifteenMinutes()->withoutOverlapping();

// TPRM Phase 10 (FR-RPT-09). After every sweep above, so a scheduled report
// carries the morning's findings rather than yesterday's: the obligation sweep
// at 07:25 and the monitoring run at 07:40 both change rows these reports read.
//
// The command decides what is due from each schedule's own frequency, so this
// entry is daily regardless of whether any schedule is weekly or monthly — and
// it is idempotent, because a schedule already sent today is skipped by its own
// `last_run_at` rather than by the cron not firing twice.
Schedule::command('tprm:send-scheduled-reports')->dailyAt('08:00')->withoutOverlapping();

// TPRM Phase 10 (FR-RPT-10). After the scheduled reports, and after every
// sweep above: seven of the nine metrics read state those commands have just
// changed, and a finding raised at 07:25 belongs in the average age published
// now rather than tomorrow.
//
// NO `--adopt`. Creating nine KRIs in a tenant's register is a change to their
// risk framework, not a reporting side effect, so adoption is a deliberate act
// on the overview screen or a hand-run command. A tenant that has not adopted
// them publishes nothing, which is the correct amount.
Schedule::command('tprm:publish-kris')->dailyAt('08:15')->withoutOverlapping();

// Weekly, not daily: concentration is a property of the portfolio's shape,
// which does not move overnight. Daily snapshots would bury the four quarters
// anybody wants to compare under three hundred near-identical rows.
Schedule::command('tprm:run-concentration')->weeklyOn(1, '04:30');

// Phase 11a, phase-11a-ai-contract.md §7.4. PLATFORM-LEVEL, not TPRM-only:
// llm_usage_events is written by every module through LlmGateway, so this
// command is flat here rather than dailyAt'd inside the TPRM block above —
// it is telemetry retention for the gateway, not a TPRM sweep. No tenant
// governance depends on it: tp_audit_logs and bcms_audit_logs hold the
// governance events, this table only holds the traffic.
Schedule::command('llm:prune-usage')->daily();

/*
|--------------------------------------------------------------------------
| BCMS
|--------------------------------------------------------------------------
*/

// BCMS Phase 0 skeleton, Phase 5 dispatch. HOURLY, not daily, and that is the
// whole design: the T-10 ladder is materialised with a `send_at` per intended
// send (ADR 0005), so the tick only has to be finer than the granularity
// customers can configure. A daily tick would send every tenant's reminders at
// whatever hour the scheduler happened to fire, ignoring the per-tenant
// `reminder_send_time` that Blueprint §5.4 makes configurable.
//
// `withoutOverlapping` because the claim is per row and idempotent, but two
// overlapping runs would still do the same work twice at a cost nobody wants
// during a busy exercise week.
Schedule::command('bcms:dispatch-reminders')->hourly()->withoutOverlapping();

// The watchdog runs on the half hour, offset from the dispatcher so it is
// looking at a settled state rather than at a tick in progress. Its whole
// purpose is to notice the failure that produces no error: a scheduler that
// stopped, a dispatcher throwing silently, a delivery written ahead of a
// provider call by a worker that then died. A silent reminder failure is a
// customer compliance breach, not a bug.
Schedule::command('bcms:watchdog')->hourlyAt(30)->withoutOverlapping();

// BCMS Phase 1. Early, before the morning digest, so an owner reading their
// overdue list at 08:00 is reading last night's state rather than yesterday
// morning's. Overdue is written by this sweep rather than computed on read: an
// accessor makes "overdue" a property of when you looked, and a board pack
// printed in March has to still say in December what it said in March.
Schedule::command('bcms:sweep-actions')->dailyAt('06:45');

// BCMS Phase 2. After the CAPA sweep and before the morning digest, so an owner
// opening their mail at 08:00 sees one message rather than two. The command
// chases on an interval rather than nightly — forty people taught to filter a
// daily reminder are forty people who will not read the escalation either.
Schedule::command('bcms:chase-bia')->dailyAt('07:00');

// BCMS Phase 3. Late enough that the day's BIA approvals and vendor changes are
// in, early enough that a plan owner opening the library at 08:00 sees last
// night's truth. Drift is ALSO detected the moment a BIA is approved — this
// catches the changes the application never sees, like a vendor soft-deleted in
// TPRM or a site closed, which cannot know that a plan depends on them.
Schedule::command('bcms:check-plan-drift')->dailyAt('05:30')->withoutOverlapping();

// BCMS Phase 6. EVERY MINUTE, because a minute is the unit the scorecard
// measures in: a node's response window is commonly ten or fifteen, and a sweep
// running every five would report a fifteen-minute window as having closed
// after twenty. It does nothing at all when no cascade is running, which is
// almost always. `withoutOverlapping` because a slow tick must not have a
// second one escalating the same node to the same deputy twice.
Schedule::command('bcms:cascade-tick')->everyMinute()->withoutOverlapping();

// BCMS Phase 6, and it runs AFTER the directory sync rather than performing
// one — a leaver is already an inactive contact by the time this looks. 05:15
// puts it before the plan-drift sweep at 05:30, so a call-tree binding that
// drift is about to re-resolve has already been flagged.
Schedule::command('bcms:call-tree-hygiene')->dailyAt('05:15')->withoutOverlapping();

// BCMS Phase 11 — links a completed exercise's present participants to their
// training record automatically (phase-11-spec §6 criterion 6). Idempotent
// (`linkOccurrenceParticipants()` checks curriculum/user/occurrence before
// every create, so a missed run is caught by the next one's seven-day
// lookback with no duplicate). A9: `onOneServer()` — a two-app-server
// deployment would otherwise run the same day's sweep twice; each write is
// idempotent so the second run costs nothing but wasted work, but that
// wasted work is what `onOneServer()` is for.
Schedule::command('bcms:training-link-exercises')->dailyAt('06:00')->withoutOverlapping()->onOneServer();

// BCMS Phase 11 — B7: BCMS-VENDOR-ATTEST is the one KRI this phase measures
// itself, and it used to move only when someone recorded a new attestation.
// This sweep recomputes it for every tenant so evidence ageing past its
// `next_due_at` moves the register on its own. After the training-link sweep,
// well before the morning digest.
Schedule::command('bcms:vendor-attestation-recompute')->dailyAt('06:15')->withoutOverlapping()->onOneServer();

// BCMS Phase 2C — ADR 0018 §3.1, §4. 02:30 so the reconciliation above (call
// tree hygiene, 05:15) and the plan-drift sweep (05:30) both see a roster
// already refreshed for the night rather than yesterday's. The nightly full
// run is what actually maintains the manager-chain hierarchy; the 15-minute
// delta below carries attribute changes and enable/disable flips only (ADR
// 0018 §3.1) and never re-resolves a manager edge, which is why it runs far
// more often without making the full run redundant.
//
// `onOneServer()` ON BOTH, WHICH THE OTHER BCMS ENTRIES DO NOT NEED AND THESE
// DO. `withoutOverlapping()` is a per-server mutex: on a two-app-server
// deployment both crons fire at 02:30 and both sweeps queue a job for the same
// connector. `SyncBcmsIdentityJob` is `ShouldBeUnique` and the service holds a
// connector lock, so the second would be dropped rather than run twice — but
// dropping it costs a `failed_jobs`-adjacent mystery for whoever is reading the
// Horizon dashboard at 03:00, and the fix is one method call. The commands that
// only mark rows overdue are idempotent enough not to care; a directory read
// that stages joiners is not.
//
// THE DELTA IS OFFSET OFF THE QUARTER HOUR ON PURPOSE. `everyFifteenMinutes()`
// fires at :00/:15/:30/:45 — the same minute as the nightly full — so every
// single night the two would race for one connector lock and the loser would be
// dropped. Losing a delta tick costs fifteen minutes; losing the FULL costs the
// manager hierarchy for a day, silently, because a successful delta keeps every
// freshness indicator green (ADR 0018 §3.1: the delta never re-resolves a
// manager edge). Seven minutes past each quarter makes the full the
// deterministic winner and lets `bcms:sync-directory --delta` see the running
// full and skip itself rather than queue behind it.
Schedule::command('bcms:sync-directory')->dailyAt('02:30')->withoutOverlapping()->onOneServer();
Schedule::command('bcms:sync-directory --delta')->cron('7,22,37,52 * * * *')->withoutOverlapping()->onOneServer();

Artisan::command('sm:create-demo-scenario {--org=1}', function () {
    $this->call(App\Console\Commands\CreateDemoScenarioCommand::class, ['--org' => $this->option('org')]);
})->purpose('Creates a realistic end-to-end operational risk scenario modelled across all 8 tabs');
