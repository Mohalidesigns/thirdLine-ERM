import { Head, router, useForm } from '@inertiajs/react';
import { useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Show({
    praRequest,
    openTasks = [],
    myTaskId = null,
    levels = [],
    attestationStatements = {},
    reasonCodes = {},
    stageReport = [],
    users = [],
    can = {},
}) {
    const decisionRef = useRef('approve');
    const activeTask = openTasks.find((t) => t.id === myTaskId) ?? openTasks[0] ?? null;

    const { data, setData, post, processing, errors, transform } = useForm({
        task_id: activeTask?.id ?? '',
        reason_code: '',
        reason: '',
        comments: '',
        attested: false,
        conditions: [],
    });

    const [conditionNotes, setConditionNotes] = useState({});

    const submitDecision = (decision) => {
        decisionRef.current = decision;
        transform((current) => ({ ...current, decision: decisionRef.current }));
        post(route('pra.approval.decide', praRequest.uuid));
    };

    const addCondition = () => {
        setData('conditions', [...data.conditions, { title: '', owner_id: '', due_date: '' }]);
    };

    const closeCondition = (conditionId, status) => {
        const closure_note = (conditionNotes[conditionId] ?? '').trim();
        if (!closure_note) {
            return;
        }
        router.patch(route('pra.approval.conditions.close', [praRequest.uuid, conditionId]), {
            status,
            closure_note,
        });
    };

    return (
        <AppLayout>
            <Head title={`Approval — ${praRequest.reference_code}`} />
            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader
                    title={`Approval & Attestation: ${praRequest.reference_code}`}
                    subtitle={`Status: ${praRequest.status} · Rating: ${praRequest.overall_rating ?? 'Unrated'}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {can.publish && (
                                <button
                                    type="button"
                                    onClick={() => router.post(route('pra.approval.publish', praRequest.uuid))}
                                    className="rounded-md bg-emerald-600 px-3 py-2 text-sm font-semibold text-white hover:bg-emerald-500"
                                >
                                    Publish Report
                                </button>
                            )}
                            {can.downloadReport && (
                                <>
                                    <a
                                        href={route('pra.requests.report.download', [praRequest.uuid, 'pdf'])}
                                        className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        Download PDF
                                    </a>
                                    <a
                                        href={route('pra.requests.report.download', [praRequest.uuid, 'docx'])}
                                        className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                    >
                                        Download Word (.docx)
                                    </a>
                                </>
                            )}
                        </div>
                    }
                />

                {Object.keys(errors).length > 0 && (
                    <div role="alert" className="rounded border border-red-200 bg-red-50 p-3 text-sm text-red-800">
                        {Object.values(errors).flat().join(' ')}
                    </div>
                )}

                {activeTask && can.decide && (
                    <section className="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-900">Active Task: {activeTask.node_name ?? activeTask.node_code}</h2>
                        <textarea
                            rows={2}
                            value={data.comments}
                            onChange={(e) => setData('comments', e.target.value)}
                            placeholder="Approval comments (carried forward)..."
                            className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                        />

                        <div className="space-y-2 rounded border border-slate-200 p-3">
                            <div className="flex items-center justify-between">
                                <span className="text-xs font-semibold text-slate-700">Pre-Go-Live Conditions</span>
                                <button type="button" onClick={addCondition} className="text-xs text-indigo-600 hover:underline">+ Add Condition</button>
                            </div>
                            {data.conditions.map((c, idx) => (
                                <div key={idx} className="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <input
                                        type="text"
                                        value={c.title}
                                        onChange={(e) => {
                                            const next = [...data.conditions];
                                            next[idx].title = e.target.value;
                                            setData('conditions', next);
                                        }}
                                        placeholder="Condition title"
                                        className="rounded border border-slate-300 px-2 py-1 text-sm"
                                    />
                                    <select
                                        value={c.owner_id}
                                        onChange={(e) => {
                                            const next = [...data.conditions];
                                            next[idx].owner_id = e.target.value;
                                            setData('conditions', next);
                                        }}
                                        className="rounded border border-slate-300 px-2 py-1 text-sm"
                                    >
                                        <option value="">Owner...</option>
                                        {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                                    </select>
                                    <input
                                        type="date"
                                        value={c.due_date}
                                        onChange={(e) => {
                                            const next = [...data.conditions];
                                            next[idx].due_date = e.target.value;
                                            setData('conditions', next);
                                        }}
                                        className="rounded border border-slate-300 px-2 py-1 text-sm"
                                    />
                                </div>
                            ))}
                        </div>

                        <label className="flex items-start gap-3 rounded border border-indigo-200 bg-indigo-50/40 p-3 text-sm text-slate-800">
                            <input
                                type="checkbox"
                                checked={data.attested}
                                onChange={(e) => setData('attested', e.target.checked)}
                                className="mt-0.5 h-4 w-4 rounded border-slate-300 text-indigo-600"
                            />
                            <span>
                                {attestationStatements.approve ?? 'I have reviewed this risk assessment and confirm this is my own decision, taken in my own name.'}
                            </span>
                        </label>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <select
                                value={data.reason_code}
                                onChange={(e) => setData('reason_code', e.target.value)}
                                aria-label="Return reason code"
                                className="rounded border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">Return reason code (if rejecting)...</option>
                                {Object.entries(reasonCodes).map(([code, label]) => (
                                    <option key={code} value={code}>{label}</option>
                                ))}
                            </select>
                            <input
                                type="text"
                                value={data.reason}
                                onChange={(e) => setData('reason', e.target.value)}
                                placeholder="Rejection reason (required if returning for rework)"
                                className="sm:col-span-2 rounded border border-slate-300 px-3 py-2 text-sm"
                            />
                        </div>

                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                disabled={processing || !data.attested}
                                onClick={() => submitDecision('approve')}
                                className="rounded bg-emerald-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                            >
                                Attest &amp; Approve
                            </button>
                            <button
                                type="button"
                                disabled={processing || !data.attested}
                                onClick={() => submitDecision('approve_with_conditions')}
                                className="rounded bg-amber-600 px-4 py-2 text-sm font-semibold text-white disabled:opacity-50"
                            >
                                Attest &amp; Approve with Conditions
                            </button>
                            <button
                                type="button"
                                disabled={processing}
                                onClick={() => submitDecision('reject')}
                                className="rounded border border-red-300 bg-white px-4 py-2 text-sm font-semibold text-red-700"
                            >
                                Reject / Return for Rework
                            </button>
                        </div>
                    </section>
                )}

                <section className="rounded-lg border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-semibold text-slate-900">Approval Levels &amp; Attestations</h2>
                    <ul className="mt-3 divide-y divide-slate-200 text-xs text-slate-700">
                        {levels.map((lvl, idx) => (
                            <li key={idx} className="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div>
                                    <span className="font-semibold text-slate-900">{lvl.node_name ?? lvl.level ?? lvl.node_code}</span>
                                    {lvl.signer_name && <span className="ml-2 text-slate-600">· Decided by {lvl.signer_name}</span>}
                                </div>
                                <div className="text-right">
                                    {lvl.decision ? (
                                        <span>
                                            <span className="font-medium capitalize">{String(lvl.decision).replace(/_/g, ' ')}</span>
                                            {lvl.signed_at && (
                                                <span className="ml-2 text-slate-500">
                                                    · Signed (in-app attestation) {lvl.signed_at} — time recorded by the system clock
                                                </span>
                                            )}
                                        </span>
                                    ) : (
                                        <span className="text-slate-400">Pending</span>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="rounded-lg border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-semibold text-slate-900">Approval Conditions ({(praRequest.conditions ?? []).length})</h2>
                    <div className="mt-3 space-y-3 text-sm">
                        {(praRequest.conditions ?? []).map((c) => (
                            <div key={c.id} className="rounded border border-slate-200 p-3">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="font-medium text-slate-900">{c.title}</p>
                                        <p className="text-xs text-slate-500">
                                            Owner: {c.owner?.name ?? '—'} · Due: {c.due_date ?? '—'} · Status: <span className="font-semibold uppercase">{c.status}</span>
                                        </p>
                                        {c.closure_note && <p className="mt-1 text-xs text-slate-600">Closure note: {c.closure_note}</p>}
                                    </div>
                                    {can.manageConditions && c.status === 'open' && (
                                        <div className="flex flex-wrap items-center gap-2">
                                            <input
                                                type="text"
                                                value={conditionNotes[c.id] ?? ''}
                                                onChange={(e) => setConditionNotes({ ...conditionNotes, [c.id]: e.target.value })}
                                                placeholder="Closure note (required)..."
                                                className="rounded border border-slate-300 px-2 py-1 text-xs"
                                            />
                                            <button
                                                type="button"
                                                disabled={!(conditionNotes[c.id] ?? '').trim()}
                                                onClick={() => closeCondition(c.id, 'satisfied')}
                                                className="rounded bg-emerald-600 px-2.5 py-1 text-xs font-medium text-white disabled:opacity-50"
                                            >
                                                Mark Satisfied
                                            </button>
                                            <button
                                                type="button"
                                                disabled={!(conditionNotes[c.id] ?? '').trim()}
                                                onClick={() => closeCondition(c.id, 'waived')}
                                                className="rounded border border-slate-300 px-2.5 py-1 text-xs font-medium text-slate-700 disabled:opacity-50"
                                            >
                                                Waive
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </div>
                        ))}
                        {(praRequest.conditions ?? []).length === 0 && (
                            <p className="text-xs text-slate-500">No conditions recorded.</p>
                        )}
                    </div>
                </section>

                <section className="rounded-lg border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-semibold text-slate-900">Workflow Stage Cycle Time (SLA)</h2>
                    <ul className="mt-2 divide-y divide-slate-200 text-xs text-slate-600">
                        {stageReport.map((s, idx) => (
                            <li key={idx} className="flex justify-between py-1.5">
                                <span className="font-medium text-slate-800">{s.stage}</span>
                                <span>{s.elapsed_seconds ?? 0}s</span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>
        </AppLayout>
    );
}
