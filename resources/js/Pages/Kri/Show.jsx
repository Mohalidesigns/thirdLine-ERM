import { Fragment, useEffect, useRef, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AppLayout';
import InputError from '@thirdline/ui/Components/InputError';
import KpiCard from '@thirdline/ui/Components/KpiCard';
import PageHeader from '@thirdline/ui/Components/PageHeader';
import Pagination from '@thirdline/ui/Components/Pagination';
import TrendChart from '@thirdline/ui/Components/TrendChart';
import { withUnit } from '@/lib/units';
import { BandBadge } from '@/Components/Kri/Badges';
import RedBandSection, { emptyRedBand, redBandPayload, useRedBandHost, validateRedBand } from '@/Components/Kri/RedBandSection';
import { bandFor, legendRows } from '@/lib/kri-band';
import { formatDay, lagosToday } from '@/lib/kri-format';

const BAND = {
    red: 'bg-red-100 text-red-700',
    amber: 'bg-yellow-100 text-yellow-700',
    yellow: 'bg-yellow-100 text-yellow-700',
    green: 'bg-green-100 text-green-700',
};

const BREACH_STATUS = {
    open: 'bg-red-100 text-red-700',
    acknowledged: 'bg-yellow-100 text-yellow-700',
    resolved: 'bg-green-100 text-green-700',
    false_positive: 'bg-gray-100 text-gray-600',
};

function titleCase(value) {
    return value ? value.charAt(0).toUpperCase() + value.slice(1).replace(/_/g, ' ') : '—';
}

function Card({ title, actions, children }) {
    return (
        <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div className="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                <h3 className="text-sm font-semibold text-[#1A365D]">{title}</h3>
                {actions}
            </div>
            <div className="p-5">{children}</div>
        </div>
    );
}

function Row({ label, children }) {
    return (
        <div className="flex justify-between items-center gap-3">
            <dt className="text-xs text-gray-500">{label}</dt>
            <dd className="text-xs font-medium text-right">{children}</dd>
        </div>
    );
}

/** Enter a reading. A panel rather than a page - three fields, and the red-band explanation when the value is red. */
function RecordMeasurement({ kri, bandRule, openKriIssue, ownerOptions, redBandDefaults, onClose }) {
    const today = lagosToday();
    const formRef = useRef(null);
    const { data, setData, post, processing, errors, transform } = useForm({
        measurement_date: today,
        value: '',
        notes: '',
    });
    const [redValues, setRedValues] = useState(() => emptyRedBand({ owner_id: openKriIssue ? '' : (redBandDefaults?.owner_id ?? '') }));
    const [clientErrors, setClientErrors] = useState({});

    // The rule was built for ONE period (A1.2). A live band is honest only while the
    // date lies inside it; for any other date the server's 422 is the authority.
    const period = bandRule?.period ?? null;
    const inPeriod = Boolean(period && data.measurement_date >= period.start_date && data.measurement_date <= period.end_date);
    const hasValue = data.value !== '' && Number.isFinite(Number(data.value));
    const band = inPeriod && hasValue ? bandFor(bandRule, data.value) : null;
    const isRed = band === 'red';

    const serverErrors = {
        root_cause: errors['red_band.root_cause'],
        action_point: errors['red_band.action_point'],
        timeline: errors['red_band.timeline'],
        owner_id: errors['red_band.owner_id'],
        timeline_change_reason: errors['red_band.timeline_change_reason'],
    };
    const serverForced = !isRed && Object.values(serverErrors).some(Boolean);
    const redErrors = { ...clientErrors, ...Object.fromEntries(Object.entries(serverErrors).filter(([, v]) => v)) };

    const host = useRedBandHost({
        isRed,
        serverForced,
        messages: {
            enter: `${kri.code} is in the red band. Root cause, action point and timeline are now required.`,
            leave: `${kri.code} is no longer in the red band. The explanation fields are hidden. What you typed is kept.`,
            forced: 'The server reads this value as red. Explanation required.',
        },
    });
    const showSection = isRed || serverForced;

    transform((form) => ({ ...form, ...(showSection ? { red_band: redBandPayload(redValues, openKriIssue) } : {}) }));

    useEffect(() => {
        if (Object.keys(errors).length > 0) {
            requestAnimationFrame(() => formRef.current?.querySelector('[aria-invalid="true"]')?.focus());
        }
    }, [errors]);

    const onRedChange = (field, value) => {
        setRedValues((v) => ({ ...v, [field]: value }));
        setClientErrors((e) => {
            if (!e[field]) return e;
            const { [field]: _gone, ...rest } = e;

            return rest;
        });
    };

    const submit = (e) => {
        e.preventDefault();

        if (showSection) {
            const problems = validateRedBand(redValues, { openIssue: openKriIssue, today });

            if (Object.keys(problems).length > 0) {
                setClientErrors(problems);
                requestAnimationFrame(() => formRef.current?.querySelector('[aria-invalid="true"]')?.focus());

                return;
            }
        }

        setClientErrors({});
        post(route('risk.kri.record-measurement', kri.id), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    const input = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#1A365D]/20 focus:border-[#1A365D]';
    const incomplete = showSection && Object.keys(validateRedBand(redValues, { openIssue: openKriIssue, today })).length > 0;
    const star = <><span aria-hidden="true" className="text-red-500">*</span><span className="sr-only"> (required)</span></>;

    let badge;

    if (!hasValue) badge = <span className="text-xs text-gray-600">Enter a value to see the band</span>;
    else if (!inPeriod) badge = <span className="text-xs text-gray-600">Band will be checked when you record this date</span>;
    else badge = <BandBadge band={band} />;

    return (
        <form ref={formRef} onSubmit={submit} noValidate className="mb-6 bg-white rounded-xl border border-blue-200 p-5">
            <h3 className="text-sm font-semibold text-[#1A365D] mb-4">Record a Measurement</h3>
            <div className="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <div>
                    <label htmlFor="rm-date" className="block text-xs font-medium text-gray-600 mb-1">Measurement Date {star}</label>
                    <input id="rm-date" type="date" required aria-required="true" value={data.measurement_date} onChange={(e) => setData('measurement_date', e.target.value)}
                        aria-invalid={errors.measurement_date ? 'true' : undefined} aria-describedby={errors.measurement_date ? 'rm-date-error' : undefined} className={input} />
                    <InputError message={errors.measurement_date} id="rm-date-error" className="mt-1" />
                </div>
                <div>
                    <label htmlFor="rm-value" className="block text-xs font-medium text-gray-600 mb-1">
                        Value {star}{kri.unit ? ` (${kri.unit})` : ''}
                    </label>
                    <input id="rm-value" type="number" step="0.0001" required aria-required="true" value={data.value}
                        onChange={(e) => setData('value', e.target.value)}
                        onKeyDown={(e) => host.onValueKeyDown(e, incomplete)}
                        onBlur={host.flush}
                        aria-invalid={errors.value ? 'true' : undefined} aria-describedby={['rm-band', errors.value ? 'rm-value-error' : null].filter(Boolean).join(' ')} className={input} />
                    <div id="rm-band" className="mt-1">{badge}</div>
                    <InputError message={errors.value} id="rm-value-error" className="mt-1" />
                </div>
                <div>
                    <label htmlFor="rm-notes" className="block text-xs font-medium text-gray-600 mb-1">Notes</label>
                    <input id="rm-notes" type="text" value={data.notes} onChange={(e) => setData('notes', e.target.value)}
                        aria-invalid={errors.notes ? 'true' : undefined} aria-describedby={errors.notes ? 'rm-notes-error' : undefined} className={input} />
                    <InputError message={errors.notes} id="rm-notes-error" className="mt-1" />
                </div>
            </div>

            {host.liveRegion}
            {showSection && (
                <RedBandSection
                    idPrefix="rm-redband"
                    title="This reading is in the red band: explain it"
                    context="reading"
                    values={redValues}
                    onChange={onRedChange}
                    errors={redErrors}
                    openIssue={openKriIssue}
                    ownerOptions={ownerOptions}
                    lagosToday={today}
                    sectionRef={host.sectionRef}
                />
            )}

            <p className="text-xs text-gray-600 mt-3">
                The reading is filed against the period its date falls in, and read against the limits that were in force
                then - so a correction to an old month is judged by that month&apos;s thresholds, not today&apos;s.
                {period && !inPeriod && ` The band shown applies to ${period.label} only.`}
            </p>
            <div className="flex justify-end gap-2 mt-4">
                <button type="button" onClick={onClose} className="btn-secondary text-sm">Cancel</button>
                <button type="submit" disabled={processing} aria-busy={processing} className="btn-primary text-sm disabled:opacity-50">{processing ? 'Recording\u2026' : 'Record'}</button>
            </div>
        </form>
    );
}

/** The explanation beneath a red reading: root cause (three lines, then Show more) and the Issue it raised. */
function Explanation({ reading }) {
    const [open, setOpen] = useState(false);
    const text = reading.root_cause ?? '';
    const long = text.length > 220 || text.split('\n').length > 3;

    if (!text && !reading.issue) return <p><span className="font-medium">Explanation:</span> No explanation recorded.</p>;

    return (
        <div className="space-y-1">
            {text && (
                <p className={open ? 'whitespace-pre-line' : 'line-clamp-3 whitespace-pre-line'}>
                    <span className="font-medium">Explanation: </span>{text}
                </p>
            )}
            {text && long && (
                <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="text-[#1A365D] underline">
                    {open ? 'Show less' : 'Show more'}
                </button>
            )}
            {reading.issue && (
                <p>
                    <span className="font-medium">Issue </span>
                    {reading.issue.url
                        ? <Link href={reading.issue.url} className="font-mono text-[#1A365D] underline">{reading.issue.reference}</Link>
                        : <span className="font-mono">{reading.issue.reference}</span>}
                    {` (${String(reading.issue.status ?? '').replace(/_/g, ' ').toLowerCase()})`}
                    {reading.issue.due_date && ` due ${formatDay(reading.issue.due_date)}`}
                </p>
            )}
        </div>
    );
}

/** Phase 4: Inline append-only reading correction panel. */
function CorrectReadingPanel({ kri, reading, onClose }) {
    const { data, setData, post, processing, errors } = useForm({
        value: reading.value ?? '',
        correction_reason: '',
        notes: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('risk.kri.readings.correct', [kri.id, reading.id]), {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <form onSubmit={submit} className="p-4 bg-amber-50 border-t border-amber-200 space-y-3">
            <div className="flex items-center justify-between">
                <p className="text-xs font-semibold text-amber-900">
                    Supersede reading for {reading.period} (current: {withUnit(reading.value, kri.unit)})
                </p>
                <button type="button" onClick={onClose} className="text-xs text-gray-500 hover:text-gray-700">Cancel</button>
            </div>
            <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label className="block text-xs font-medium text-gray-700 mb-1">Corrected Value *</label>
                    <input
                        type="number"
                        step="0.0001"
                        required
                        value={data.value}
                        onChange={(e) => setData('value', e.target.value)}
                        className="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs"
                    />
                    <InputError message={errors.value} className="mt-1" />
                </div>
                <div className="md:col-span-2">
                    <label className="block text-xs font-medium text-gray-700 mb-1">Correction Reason (immutable audit log) *</label>
                    <input
                        type="text"
                        required
                        minLength={5}
                        placeholder="Why is this historical reading being superseded?"
                        value={data.correction_reason}
                        onChange={(e) => setData('correction_reason', e.target.value)}
                        className="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs"
                    />
                    <InputError message={errors.correction_reason} className="mt-1" />
                </div>
            </div>
            <div className="flex justify-end gap-2">
                <button type="button" onClick={onClose} className="btn-secondary text-xs">Cancel</button>
                <button type="submit" disabled={processing} className="btn-primary text-xs">
                    {processing ? 'Saving…' : 'Record Superseding Correction'}
                </button>
            </div>
        </form>
    );
}

/** Phase 4: Governed threshold change requests with Maker-Checker SoD. */
function ThresholdGovernanceCard({ kri, thresholdChanges = [], canUpdate }) {
    const [requesting, setRequesting] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        green_threshold: kri.greenThreshold ?? '',
        red_threshold: kri.redThreshold ?? '',
        change_reason: '',
    });

    const submitRequest = (e) => {
        e.preventDefault();
        post(route('risk.kri.threshold-changes.store', kri.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset('change_reason');
                setRequesting(false);
            },
        });
    };

    const decide = (changeId, decision) => {
        router.post(
            route('risk.kri.threshold-changes.decide', [kri.id, changeId]),
            { decision },
            { preserveScroll: true },
        );
    };

    const statusBadge = {
        pending: 'bg-amber-100 text-amber-800',
        approved: 'bg-green-100 text-green-700',
        rejected: 'bg-red-100 text-red-700',
    };

    return (
        <Card
            title="Threshold Governance (Maker-Checker)"
            actions={canUpdate && !requesting && (
                <button type="button" onClick={() => setRequesting(true)} className="text-xs font-medium text-[#1A365D] hover:underline">
                    + Request Change
                </button>
            )}
        >
            {requesting && (
                <form onSubmit={submitRequest} className="mb-4 p-3 bg-gray-50 rounded-lg border border-gray-200 space-y-3">
                    <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label className="block text-xs font-medium text-gray-700 mb-1">Proposed Green Boundary</label>
                            <input type="number" step="0.0001" value={data.green_threshold} onChange={(e) => setData('green_threshold', e.target.value)} className="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs" />
                            <InputError message={errors.green_threshold} className="mt-1" />
                        </div>
                        <div>
                            <label className="block text-xs font-medium text-gray-700 mb-1">Proposed Red Boundary *</label>
                            <input type="number" step="0.0001" required value={data.red_threshold} onChange={(e) => setData('red_threshold', e.target.value)} className="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs" />
                            <InputError message={errors.red_threshold} className="mt-1" />
                        </div>
                    </div>
                    <div>
                        <label className="block text-xs font-medium text-gray-700 mb-1">Change Justification *</label>
                        <input type="text" required minLength={5} placeholder="Board risk appetite revision, calibration..." value={data.change_reason} onChange={(e) => setData('change_reason', e.target.value)} className="w-full px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs" />
                        <InputError message={errors.change_reason} className="mt-1" />
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => setRequesting(false)} className="btn-secondary text-xs">Cancel</button>
                        <button type="submit" disabled={processing} className="btn-primary text-xs">{processing ? 'Submitting…' : 'Submit for Approval'}</button>
                    </div>
                </form>
            )}

            {thresholdChanges.length === 0 ? (
                <p className="text-xs text-gray-400">No threshold change requests recorded.</p>
            ) : (
                <div className="space-y-3">
                    {thresholdChanges.map((req) => (
                        <div key={req.id} className="p-3 rounded-lg border border-gray-200 text-xs space-y-1.5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="font-medium text-gray-800">
                                    Green: {req.oldGreen ?? '—'} → {req.newGreen ?? '—'} · Red: {req.oldRed ?? '—'} → {req.newRed ?? '—'}
                                </span>
                                <span className={`badge ${statusBadge[req.status] ?? 'bg-gray-100 text-gray-600'}`}>{titleCase(req.status)}</span>
                            </div>
                            <p className="text-gray-600">{req.reason}</p>
                            <div className="flex items-center justify-between text-gray-500 pt-1">
                                <span>
                                    Requested by {req.requestedBy ?? '—'} ({req.requestedAt})
                                    {req.decidedBy && ` · Decided by ${req.decidedBy} (${req.decidedAt})`}
                                </span>
                                {req.canDecide && (
                                    <div className="flex gap-2">
                                        <button type="button" onClick={() => decide(req.id, 'approved')} className="px-2 py-1 rounded bg-green-600 text-white hover:bg-green-700 font-medium">Approve</button>
                                        <button type="button" onClick={() => decide(req.id, 'rejected')} className="px-2 py-1 rounded bg-red-600 text-white hover:bg-red-700 font-medium">Reject</button>
                                    </div>
                                )}
                            </div>
                        </div>
                    ))}
                </div>
            )}
        </Card>
    );
}

/** Phase 4 / Phase F: Canonical Risk, Process & Control M:N mapping card. */
function LinkedProcessesControlsCard({
    kri,
    linkedRisks = [],
    linkedProcesses = [],
    linkedControls = [],
    riskOptions = [],
    processOptions = [],
    controlOptions = [],
    canUpdate,
}) {
    const [editing, setEditing] = useState(false);
    const { data, setData, put, processing } = useForm({
        risk_ids: linkedRisks.map((r) => r.id),
        process_ids: linkedProcesses.map((p) => p.id),
        control_ids: linkedControls.map((c) => c.id),
    });

    const toggleId = (field, id) => {
        const current = data[field];
        setData(field, current.includes(id) ? current.filter((x) => x !== id) : [...current, id]);
    };

    const submit = (e) => {
        e.preventDefault();
        put(route('risk.kri.mappings.sync', kri.id), {
            preserveScroll: true,
            onSuccess: () => setEditing(false),
        });
    };

    return (
        <Card
            title="Risks, Processes & Controls"
            actions={canUpdate && !editing && (
                <button type="button" onClick={() => setEditing(true)} className="text-xs font-medium text-[#1A365D] hover:underline">Manage</button>
            )}
        >
            {editing ? (
                <form onSubmit={submit} className="space-y-3 text-xs">
                    <div>
                        <p className="font-medium text-gray-700 mb-1">Risks</p>
                        <div className="max-h-32 overflow-y-auto border border-gray-200 rounded p-2 space-y-1">
                            {riskOptions.map((r) => (
                                <label key={r.id} className="flex items-center gap-2">
                                    <input type="checkbox" checked={data.risk_ids.includes(r.id)} onChange={() => toggleId('risk_ids', r.id)} />
                                    <span>{r.code} — {r.title}</span>
                                </label>
                            ))}
                            {riskOptions.length === 0 && <span className="text-gray-400">No risks available.</span>}
                        </div>
                    </div>
                    <div>
                        <p className="font-medium text-gray-700 mb-1">Business Processes</p>
                        <div className="max-h-32 overflow-y-auto border border-gray-200 rounded p-2 space-y-1">
                            {processOptions.map((p) => (
                                <label key={p.id} className="flex items-center gap-2">
                                    <input type="checkbox" checked={data.process_ids.includes(p.id)} onChange={() => toggleId('process_ids', p.id)} />
                                    <span>{p.code} — {p.name}</span>
                                </label>
                            ))}
                            {processOptions.length === 0 && <span className="text-gray-400">No processes available.</span>}
                        </div>
                    </div>
                    <div>
                        <p className="font-medium text-gray-700 mb-1">Controls</p>
                        <div className="max-h-32 overflow-y-auto border border-gray-200 rounded p-2 space-y-1">
                            {controlOptions.map((c) => (
                                <label key={c.id} className="flex items-center gap-2">
                                    <input type="checkbox" checked={data.control_ids.includes(c.id)} onChange={() => toggleId('control_ids', c.id)} />
                                    <span>{c.code} — {c.name}</span>
                                </label>
                            ))}
                            {controlOptions.length === 0 && <span className="text-gray-400">No controls available.</span>}
                        </div>
                    </div>
                    <div className="flex justify-end gap-2">
                        <button type="button" onClick={() => setEditing(false)} className="btn-secondary text-xs">Cancel</button>
                        <button type="submit" disabled={processing} className="btn-primary text-xs">{processing ? 'Saving…' : 'Save Mappings'}</button>
                    </div>
                </form>
            ) : (
                <div className="space-y-3 text-xs">
                    <div>
                        <p className="font-medium text-gray-500 mb-1">Mapped Risks</p>
                        {linkedRisks.length === 0 ? (
                            <p className="text-gray-400">No additional risks linked</p>
                        ) : (
                            <ul className="space-y-1">
                                {linkedRisks.map((r) => (
                                    <li key={r.id}>
                                        <Link href={r.url} className="text-[#1A365D] hover:underline font-medium">{r.code}</Link> · {r.title}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    <div>
                        <p className="font-medium text-gray-500 mb-1">Processes</p>
                        {linkedProcesses.length === 0 ? (
                            <p className="text-gray-400">No processes linked</p>
                        ) : (
                            <ul className="space-y-1">
                                {linkedProcesses.map((p) => (
                                    <li key={p.id}>
                                        <Link href={p.url} className="text-[#1A365D] hover:underline font-medium">{p.code}</Link> · {p.name}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </div>
                    <div>
                        <p className="font-medium text-gray-500 mb-1">Controls</p>
                        {linkedControls.length === 0 ? (
                            <p className="text-gray-400">No controls linked</p>
                        ) : (
                            <ul className="space-y-1">
                                {linkedControls.map((c) => (
                                    <li key={c.id}><span className="font-mono text-gray-700">{c.code}</span> · {c.name}</li>
                                ))}
                            </ul>
                        )}
                    </div>
                </div>
            )}
        </Card>
    );
}

/** Phase F: Inline Breach Investigation Disposition, Link Existing Issue & Trigger RCSA Reassessment panel. */
function BreachActionPanel({ breach, openIssueOptions = [], openRcsaCycles = [], breachDispositions = [], onClose }) {
    const [tab, setTab] = useState('disposition');
    const [disposition, setDisposition] = useState(breach.disposition || 'under_investigation');
    const [issueId, setIssueId] = useState(openIssueOptions[0]?.id ? String(openIssueOptions[0].id) : '');
    const [cycleId, setCycleId] = useState(openRcsaCycles[0]?.id ? String(openRcsaCycles[0].id) : '');
    const [notes, setNotes] = useState('');
    const [busy, setBusy] = useState(false);

    const submit = (e) => {
        e.preventDefault();
        setBusy(true);

        if (tab === 'disposition') {
            router.post(
                route('risk.kri.breaches.disposition', breach.id),
                { disposition, notes: notes || null },
                { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) },
            );
        } else if (tab === 'link-issue') {
            router.post(
                route('risk.kri.breaches.link-issue', breach.id),
                { issue_id: Number(issueId), notes: notes || null },
                { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) },
            );
        } else {
            router.post(
                route('risk.kri.breaches.trigger-reassessment', breach.id),
                { reason: notes || null, rcsa_cycle_id: cycleId ? Number(cycleId) : null },
                { preserveScroll: true, onSuccess: onClose, onFinish: () => setBusy(false) },
            );
        }
    };

    return (
        <form onSubmit={submit} className="bg-slate-50 border-t border-slate-200 p-4 space-y-3 text-xs">
            <div className="flex flex-wrap items-center gap-2">
                <button type="button" onClick={() => setTab('disposition')} className={`px-2.5 py-1 rounded font-medium ${tab === 'disposition' ? 'bg-[#1A365D] text-white' : 'bg-white border border-gray-200 text-gray-700'}`}>
                    Record Disposition
                </button>
                <button type="button" onClick={() => setTab('link-issue')} className={`px-2.5 py-1 rounded font-medium ${tab === 'link-issue' ? 'bg-[#1A365D] text-white' : 'bg-white border border-gray-200 text-gray-700'}`}>
                    Link Existing Issue
                </button>
                <button type="button" onClick={() => setTab('reassessment')} className={`px-2.5 py-1 rounded font-medium ${tab === 'reassessment' ? 'bg-[#1A365D] text-white' : 'bg-white border border-gray-200 text-gray-700'}`}>
                    Trigger RCSA Reassessment
                </button>
            </div>

            {tab === 'disposition' && (
                <div>
                    <label className="block font-medium text-gray-600 mb-1">Investigation Disposition</label>
                    <select value={disposition} onChange={(e) => setDisposition(e.target.value)} className="w-full px-2.5 py-1.5 border border-gray-300 rounded bg-white">
                        {breachDispositions.map((d) => (
                            <option key={d} value={d}>{titleCase(d)}</option>
                        ))}
                    </select>
                </div>
            )}

            {tab === 'link-issue' && (
                <div>
                    <label className="block font-medium text-gray-600 mb-1">Existing Open Issue</label>
                    {openIssueOptions.length === 0 ? (
                        <p className="text-gray-500">No open issues available to link.</p>
                    ) : (
                        <select value={issueId} onChange={(e) => setIssueId(e.target.value)} required className="w-full px-2.5 py-1.5 border border-gray-300 rounded bg-white">
                            {openIssueOptions.map((i) => (
                                <option key={i.id} value={i.id}>{i.reference} — {i.title}</option>
                            ))}
                        </select>
                    )}
                </div>
            )}

            {tab === 'reassessment' && (
                <div className="space-y-2">
                    <p className="text-gray-600">
                        Flags linked risk(s) for review and initiates/opens a process-scoped RCSA reassessment when a process is mapped.
                    </p>
                    {openRcsaCycles.length > 0 && (
                        <div>
                            <label className="block font-medium text-gray-600 mb-1">Target RCSA Cycle (optional)</label>
                            <select value={cycleId} onChange={(e) => setCycleId(e.target.value)} className="w-full px-2.5 py-1.5 border border-gray-300 rounded bg-white">
                                <option value="">Auto-select open cycle</option>
                                {openRcsaCycles.map((c) => (
                                    <option key={c.id} value={c.id}>{c.name} ({c.status})</option>
                                ))}
                            </select>
                        </div>
                    )}
                </div>
            )}

            <div>
                <label className="block font-medium text-gray-600 mb-1">Notes / Rationale</label>
                <input
                    type="text"
                    value={notes}
                    onChange={(e) => setNotes(e.target.value)}
                    placeholder="Document investigation findings or rationale..."
                    className="w-full px-2.5 py-1.5 border border-gray-300 rounded bg-white"
                />
            </div>

            <div className="flex justify-end gap-2">
                <button type="button" onClick={onClose} className="btn-secondary text-xs">Cancel</button>
                <button
                    type="submit"
                    disabled={busy || (tab === 'link-issue' && !issueId)}
                    className="btn-primary text-xs disabled:opacity-50"
                >
                    {busy ? 'Saving…' : 'Confirm'}
                </button>
            </div>
        </form>
    );
}

/** Migration Phase 4.1: risk/kri/show.blade.php. */
export default function Show({
    kri,
    history = {},
    readings = {},
    readingRevisions = [],
    thresholdChanges = [],
    linkedRisks = [],
    linkedProcesses = [],
    linkedControls = [],
    riskOptions = [],
    processOptions = [],
    controlOptions = [],
    openIssueOptions = [],
    openRcsaCycles = [],
    breachDispositions = [],
    breaches = [],
    can = {},
    bandRule = null,
    openKriIssue = null,
    ownerOptions = [],
    redBandDefaults = {},
}) {
    const [recording, setRecording] = useState(false);
    const [correctingId, setCorrectingId] = useState(null);
    const [activeBreachId, setActiveBreachId] = useState(null);

    const handleApprovalDecision = (decision) => {
        router.post(route('risk.kri.approval.decide', kri.id), { decision }, { preserveScroll: true });
    };

    const handleValidateRevision = (revId, decision) => {
        router.post(route('risk.kri.revisions.validate', [kri.id, revId]), { decision }, { preserveScroll: true });
    };

    const points = (history.points ?? []).map((point) => ({ month: point.period, value: point.value ?? 0 }));
    const hasReadings = (history.points ?? []).some((point) => point.value !== null);

    return (
        <AuthenticatedLayout title={kri.name}>
            <Head title={kri.name} />

            <PageHeader
                title={kri.name}
                subtitle={`${kri.code}${kri.risk ? ` · monitors ${kri.risk.code}` : ''}`}
                breadcrumbs={[{ label: 'KRI Monitoring', href: route('risk.kri.index') }, { label: kri.code ?? kri.name }]}
                actions={
                    <>
                        {can.recordMeasurement && !recording && (
                            <button type="button" onClick={() => setRecording(true)} className="btn-primary inline-flex items-center gap-2 text-sm">
                                <span className="material-symbols-outlined text-lg">add_chart</span> Record Measurement
                            </button>
                        )}
                        {can.update && (
                            <Link href={route('risk.kri.edit', kri.id)} className="btn-secondary inline-flex items-center gap-2 text-sm">
                                <span className="material-symbols-outlined text-lg">edit</span> Edit
                            </Link>
                        )}
                    </>
                }
            />

            {kri.approvalStatus === 'pending' && (
                <div className="mb-4 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 flex flex-wrap items-center justify-between gap-3">
                    <div className="text-xs text-amber-900">
                        <span className="font-semibold">Pending KRI Approval:</span> This KRI definition awaits independent Maker-Checker review.
                    </div>
                    {can.approveDefinition && (
                        <div className="flex items-center gap-2">
                            <button type="button" onClick={() => handleApprovalDecision('approved')} className="btn-primary text-xs">
                                Approve KRI
                            </button>
                            <button type="button" onClick={() => handleApprovalDecision('rejected')} className="btn-secondary text-xs">
                                Reject
                            </button>
                        </div>
                    )}
                </div>
            )}

            {recording && <RecordMeasurement kri={kri} bandRule={bandRule} openKriIssue={openKriIssue} ownerOptions={ownerOptions} redBandDefaults={redBandDefaults} onClose={() => setRecording(false)} />}

            <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                <KpiCard
                    title="Current Value"
                    value={kri.currentValue === null ? '—' : withUnit(kri.currentValue, kri.unit)}
                    icon="speed"
                    color={kri.status === 'red' ? 'danger' : kri.status === 'amber' ? 'warning' : 'success'}
                    unavailable={kri.currentValue === null}
                    unavailableLabel="No reading yet"
                />
                {/* current_status defaults to green on create, so with no
                    reading it would claim a healthy indicator nobody has read. */}
                <KpiCard
                    title="Status"
                    value={titleCase(kri.status)}
                    icon="monitor_heart"
                    color={kri.status === 'red' ? 'danger' : kri.status === 'amber' ? 'warning' : 'success'}
                    unavailable={kri.currentValue === null}
                    unavailableLabel="Not yet read"
                />
                <KpiCard
                    title="Target"
                    value={kri.targetValue === null ? '—' : withUnit(kri.targetValue, kri.unit)}
                    icon="flag"
                    color="primary"
                    unavailable={kri.targetValue === null}
                    unavailableLabel="Not set"
                />
                <KpiCard title="Frequency" value={titleCase(kri.frequency)} icon="event_repeat" color="info" />
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                <div className="lg:col-span-2 space-y-6">
                    <Card title="Reading History">
                        {hasReadings ? (
                            <TrendChart data={points} series={[{ key: 'value', label: kri.unit || 'Value', color: '#1A365D' }]} />
                        ) : (
                            <p className="text-sm text-gray-400 py-8 text-center">No readings in the last twelve periods.</p>
                        )}
                        {(history.bands ?? []).length > 0 && (
                            <div className="flex flex-wrap items-center gap-3 mt-4 text-xs text-gray-700">
                                <span className="font-semibold">Bands in force:</span>
                                {legendRows({ direction: bandRule?.direction ?? kri.direction, bands: history.bands }, (n) => withUnit(n, kri.unit)).map((row) => (
                                    <span key={row.code} className={`badge ${BAND[row.code] ?? 'bg-gray-100 text-gray-600'}`}>
                                        {row.name}: {row.text}
                                    </span>
                                ))}
                            </div>
                        )}
                    </Card>

                    <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
                        <div className="px-5 py-4 border-b border-gray-100">
                            <h3 className="text-sm font-semibold text-[#1A365D]">Readings</h3>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="data-table">
                                <thead>
                                    <tr><th>Period</th><th>Value</th><th>Band</th><th>Entered By</th><th>Recorded</th>{can.recordMeasurement && <th></th>}</tr>
                                </thead>
                                <tbody>
                                    {(readings.data ?? []).length === 0 && (
                                        <tr><td colSpan={can.recordMeasurement ? 6 : 5} className="text-center py-8 text-gray-400">No readings recorded yet.</td></tr>
                                    )}
                                    {(readings.data ?? []).map((reading) => (
                                        <Fragment key={reading.id}>
                                        <tr>
                                            <td className="text-xs font-medium">{reading.period ?? '—'}</td>
                                            <td className="text-sm">
                                                {withUnit(reading.value, kri.unit)}
                                                {reading.source === 'correction' && (
                                                    <span className="ml-1.5 badge bg-amber-100 text-amber-800 text-[10px]">Corrected</span>
                                                )}
                                            </td>
                                            <td>
                                                {reading.band
                                                    ? <span className={`badge ${BAND[reading.band] ?? 'bg-gray-100 text-gray-600'}`}>{titleCase(reading.band)}</span>
                                                    : <span className="text-xs text-gray-400">—</span>}
                                            </td>
                                            <td className="text-xs">{reading.enteredBy ?? '—'}</td>
                                            <td className="text-xs text-gray-500">{reading.recordedAt ?? '—'}</td>
                                            {can.recordMeasurement && (
                                                <td className="text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => setCorrectingId(correctingId === reading.id ? null : reading.id)}
                                                        className="text-xs text-[#1A365D] hover:underline font-medium"
                                                    >
                                                        Correct
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                        {correctingId === reading.id && (
                                            <tr>
                                                <td colSpan={6} className="p-0">
                                                    <CorrectReadingPanel kri={kri} reading={reading} onClose={() => setCorrectingId(null)} />
                                                </td>
                                            </tr>
                                        )}
                                        {reading.band === 'red' && (
                                            <tr>
                                                <td colSpan={can.recordMeasurement ? 6 : 5} className="bg-red-50 text-xs text-gray-800">
                                                    <Explanation reading={reading} />
                                                </td>
                                            </tr>
                                        )}
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                        <Pagination links={readings.links} meta={readings.meta} />
                    </div>

                    {readingRevisions.length > 0 && (
                        <Card title="Immutable Reading Revision Ledger">
                            <div className="overflow-x-auto">
                                <table className="data-table">
                                    <thead>
                                        <tr><th>Period</th><th>Rev</th><th>Value</th><th>State</th><th>Validation</th><th>Reason</th><th>Recorded By</th></tr>
                                    </thead>
                                    <tbody>
                                        {readingRevisions.map((rev) => (
                                            <tr key={rev.id} className={rev.isSuperseded ? 'opacity-60' : ''}>
                                                <td className="text-xs font-medium">{rev.period ?? '—'}</td>
                                                <td className="text-xs font-mono">v{rev.revisionNumber}</td>
                                                <td className="text-xs">{withUnit(rev.value, kri.unit)}</td>
                                                <td>
                                                    <span className={`badge ${rev.isSuperseded ? 'bg-gray-100 text-gray-600' : 'bg-green-100 text-green-700'}`}>
                                                        {rev.isSuperseded ? 'Superseded' : 'Active'}
                                                    </span>
                                                </td>
                                                <td className="text-xs">
                                                    <span className={`badge ${
                                                        rev.validationStatus === 'validated'
                                                            ? 'bg-emerald-100 text-emerald-700'
                                                            : rev.validationStatus === 'rejected'
                                                                ? 'bg-red-100 text-red-700'
                                                                : 'bg-amber-100 text-amber-700'
                                                    }`}>
                                                        {titleCase(rev.validationStatus)}
                                                    </span>
                                                    {rev.canValidate && (
                                                        <span className="ml-2 inline-flex gap-1.5">
                                                            <button type="button" onClick={() => handleValidateRevision(rev.id, 'validated')} className="text-emerald-700 hover:underline font-medium">
                                                                Validate
                                                            </button>
                                                            <button type="button" onClick={() => handleValidateRevision(rev.id, 'rejected')} className="text-red-700 hover:underline font-medium">
                                                                Reject
                                                            </button>
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="text-xs text-gray-600">{rev.correctionReason ?? 'Initial reading'}</td>
                                                <td className="text-xs text-gray-500">{rev.enteredBy ?? '—'} · {rev.recordedAt ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        </Card>
                    )}

                    <ThresholdGovernanceCard kri={kri} thresholdChanges={thresholdChanges} canUpdate={can.update} />

                    <div className="bg-white rounded-xl border border-gray-200 overflow-hidden">
                        <div className="flex items-center justify-between px-5 py-4 border-b border-gray-100">
                            <h3 className="text-sm font-semibold text-[#1A365D]">Breaches</h3>
                            <Link href={route('risk.kri.breaches')} className="text-xs text-[#1A365D] font-medium hover:underline">Breach register</Link>
                        </div>
                        <div className="overflow-x-auto">
                            <table className="data-table">
                                <thead>
                                    <tr><th>Period</th><th>Crossing</th><th>Status</th><th>Disposition &amp; Linkage</th><th>Breached</th>{can.acknowledgeBreach && <th></th>}</tr>
                                </thead>
                                <tbody>
                                    {breaches.length === 0 && (
                                        <tr><td colSpan={can.acknowledgeBreach ? 6 : 5} className="text-center py-8 text-gray-400">No breaches raised.</td></tr>
                                    )}
                                    {breaches.map((breach) => (
                                        <Fragment key={breach.id}>
                                        <tr>
                                            <td className="text-xs font-medium">{breach.period ?? '—'}</td>
                                            <td className="text-xs">{titleCase(breach.from)} → {titleCase(breach.to)}</td>
                                            <td><span className={`badge ${BREACH_STATUS[breach.status] ?? 'bg-gray-100 text-gray-600'}`}>{titleCase(breach.status)}</span></td>
                                            <td className="text-xs space-y-1">
                                                {breach.disposition && (
                                                    <div>
                                                        <span className="badge bg-indigo-50 text-indigo-700">{titleCase(breach.disposition)}</span>
                                                    </div>
                                                )}
                                                {breach.linkedIssue && (
                                                    <div>
                                                        Issue: <Link href={breach.linkedIssue.url} className="font-mono text-[#1A365D] underline">{breach.linkedIssue.reference}</Link>
                                                    </div>
                                                )}
                                                {breach.triggeredAssessment && (
                                                    <div>
                                                        RCSA: <Link href={breach.triggeredAssessment.url} className="text-[#1A365D] underline">Assessment #{breach.triggeredAssessment.id}</Link>
                                                    </div>
                                                )}
                                                {!breach.disposition && !breach.linkedIssue && !breach.triggeredAssessment && (
                                                    <span className="text-gray-400">—</span>
                                                )}
                                            </td>
                                            <td className="text-xs text-gray-500">{breach.breachedAt ?? '—'}</td>
                                            {can.acknowledgeBreach && (
                                                <td className="text-right">
                                                    <button
                                                        type="button"
                                                        onClick={() => setActiveBreachId(activeBreachId === breach.id ? null : breach.id)}
                                                        className="text-xs text-[#1A365D] hover:underline font-medium"
                                                    >
                                                        {activeBreachId === breach.id ? 'Close' : 'Actions'}
                                                    </button>
                                                </td>
                                            )}
                                        </tr>
                                        {activeBreachId === breach.id && (
                                            <tr>
                                                <td colSpan={6} className="p-0">
                                                    <BreachActionPanel
                                                        breach={breach}
                                                        openIssueOptions={openIssueOptions}
                                                        openRcsaCycles={openRcsaCycles}
                                                        breachDispositions={breachDispositions}
                                                        onClose={() => setActiveBreachId(null)}
                                                    />
                                                </td>
                                            </tr>
                                        )}
                                        </Fragment>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div className="space-y-6">
                    <Card title="Definition">
                        <dl className="space-y-3">
                            <Row label="Code">{kri.code}</Row>
                            <Row label="Owner">{kri.owner ?? '—'}</Row>
                            {kri.dataProvider && <Row label="Data provider">{kri.dataProvider}</Row>}
                            <Row label="Approval">{titleCase(kri.approvalStatus)}</Row>
                            <Row label="Unit">{kri.unit ?? '—'}</Row>
                            <Row label="Direction">{kri.direction === 'lower_worse' ? 'Lower is worse' : 'Higher is worse'}</Row>
                            <Row label="Green boundary">{kri.greenThreshold ?? 'Not set'}</Row>
                            <Row label="Red boundary">{kri.redThreshold ?? 'Not set'}</Row>
                            <Row label="Data source">{kri.dataSource || '—'}</Row>
                            <Row label="Monitored">{kri.isActive ? 'Yes' : 'No'}</Row>
                        </dl>
                    </Card>

                    {kri.description && (
                        <Card title="Description">
                            <p className="text-sm text-gray-700 whitespace-pre-line">{kri.description}</p>
                        </Card>
                    )}

                    {kri.formula && (
                        <Card title="Calculation">
                            <p className="text-sm text-gray-700 whitespace-pre-line">{kri.formula}</p>
                        </Card>
                    )}

                    <Card title="Linked Risk">
                        {kri.risk ? (
                            <Link href={kri.risk.url} className="block p-3 bg-blue-50 rounded-lg hover:bg-blue-100 transition-colors">
                                <p className="text-sm font-semibold text-[#1A365D]">{kri.risk.code}</p>
                                <p className="text-xs text-gray-600 mt-1">{kri.risk.title}</p>
                            </Link>
                        ) : (
                            <p className="text-sm text-gray-400">Not linked to a risk</p>
                        )}
                    </Card>

                    <LinkedProcessesControlsCard
                        kri={kri}
                        linkedRisks={linkedRisks}
                        linkedProcesses={linkedProcesses}
                        linkedControls={linkedControls}
                        riskOptions={riskOptions}
                        processOptions={processOptions}
                        controlOptions={controlOptions}
                        canUpdate={can.update}
                    />
                </div>
            </div>
        </AuthenticatedLayout>
    );
}
