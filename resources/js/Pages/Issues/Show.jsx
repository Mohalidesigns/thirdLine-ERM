import { useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import AuthenticatedLayout from '@/Layouts/AppLayout';
import InputError from '@thirdline/ui/Components/InputError';
import KpiCard from '@thirdline/ui/Components/KpiCard';
import PageHeader from '@thirdline/ui/Components/PageHeader';
import { describeBand, normaliseDirection, HIGHER } from '@/lib/kri-band';
import { withUnit } from '@/lib/units';
import { priorityTone, statusTone, titleCase } from './format';

const TABS = [
    { key: 'details', label: 'Details', icon: 'info' },
    { key: 'actions', label: 'Remediation', icon: 'checklist' },
    { key: 'progress', label: 'Progress', icon: 'timeline' },
    { key: 'attachments', label: 'Evidence', icon: 'attach_file' },
];

const INPUT = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-[#1A365D]/20 focus:border-[#1A365D]';

/** "12% against a red boundary of 10% (red is 10% and above)" - wording from lib/kri-band.js. */
function redBoundaryLine(origin) {
    const b = origin.breach;
    const red = b?.red_threshold;

    if (!b || b.value === null || b.value === undefined) return null;

    const unit = origin.kri.unit;
    const v = withUnit(b.value, unit);

    if (red === null || red === undefined || red === '' || !Number.isFinite(Number(red))) return `${v} (no red boundary recorded)`;

    const band = normaliseDirection(origin.kri.direction) === HIGHER ? { min: Number(red), max: null } : { min: null, max: Number(red) };

    return `${v} against a red boundary of ${withUnit(Number(red), unit)} (red is ${describeBand(origin.kri.direction, band, (n) => withUnit(n, unit))})`;
}

function Card({ title, actions, children }) {
    return (
        <div className="bg-white rounded-xl border border-gray-200 overflow-hidden mb-6">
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
        <div className="flex justify-between items-start gap-4 py-1.5">
            <dt className="text-xs text-gray-500 shrink-0">{label}</dt>
            <dd className="text-xs font-medium text-right">{children}</dd>
        </div>
    );
}

function Prose({ title, body }) {
    if (!body) return null;

    return (
        <Card title={title}>
            <p className="text-sm text-gray-700 whitespace-pre-line">{body}</p>
        </Card>
    );
}

/** Record progress against the issue. */
function ProgressForm({ issue, updateTypes }) {
    const { data, setData, post, processing, errors } = useForm({
        description: '',
        update_type: 'progress',
        progress_pct: issue.progressPct ?? 0,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('risk.issues.add-update', issue.id), { preserveScroll: true, onSuccess: () => setData('description', '') });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Type</label>
                    <select value={data.update_type} onChange={(e) => setData('update_type', e.target.value)} className={INPUT}>
                        {updateTypes.map((type) => <option key={type} value={type}>{titleCase(type)}</option>)}
                    </select>
                    <InputError message={errors.update_type} className="mt-1" />
                </div>
                <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Progress %</label>
                    <input type="number" min="0" max="100" value={data.progress_pct} onChange={(e) => setData('progress_pct', e.target.value)} className={INPUT} />
                    <InputError message={errors.progress_pct} className="mt-1" />
                </div>
            </div>
            <div>
                <label className="block text-xs font-medium text-gray-600 mb-1">Update <span className="text-red-500">*</span></label>
                <textarea rows={3} value={data.description} onChange={(e) => setData('description', e.target.value)} className={INPUT} />
                <InputError message={errors.description} className="mt-1" />
            </div>
            <div className="flex justify-end">
                <button type="submit" disabled={processing} className="btn-primary text-sm disabled:opacity-50">Record Update</button>
            </div>
        </form>
    );
}

/** Add a remediation action. */
function ActionForm({ issue, users }) {
    const { data, setData, post, processing, errors } = useForm({ description: '', owner_id: '', target_date: '' });

    const submit = (e) => {
        e.preventDefault();
        post(route('risk.issues.add-action', issue.id), { preserveScroll: true, onSuccess: () => setData('description', '') });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <div>
                <label className="block text-xs font-medium text-gray-600 mb-1">Action <span className="text-red-500">*</span></label>
                <textarea rows={2} value={data.description} onChange={(e) => setData('description', e.target.value)} className={INPUT} />
                <InputError message={errors.description} className="mt-1" />
            </div>
            <div className="grid grid-cols-1 lg:grid-cols-2 gap-3">
                <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Owner <span className="text-red-500">*</span></label>
                    <select value={data.owner_id} onChange={(e) => setData('owner_id', e.target.value)} className={INPUT}>
                        <option value="">Select</option>
                        {users.map((user) => <option key={user.id} value={user.id}>{user.name}</option>)}
                    </select>
                    <InputError message={errors.owner_id} className="mt-1" />
                </div>
                <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Target Date <span className="text-red-500">*</span></label>
                    <input type="date" value={data.target_date} onChange={(e) => setData('target_date', e.target.value)} className={INPUT} />
                    <InputError message={errors.target_date} className="mt-1" />
                </div>
            </div>
            <div className="flex justify-end">
                <button type="submit" disabled={processing} className="btn-primary text-sm disabled:opacity-50">Add Action</button>
            </div>
        </form>
    );
}

/** Ask for the issue to be closed. */
function ClosureForm({ issue }) {
    const { data, setData, post, processing, errors } = useForm({ closure_justification: '', evidence_of_resolution: '' });

    const submit = (e) => {
        e.preventDefault();
        post(route('risk.issues.request-closure', issue.id), { preserveScroll: true });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <div>
                <label className="block text-xs font-medium text-gray-600 mb-1">
                    Why this can be closed <span className="text-red-500">*</span>
                </label>
                <textarea rows={3} value={data.closure_justification} onChange={(e) => setData('closure_justification', e.target.value)} className={INPUT} />
                <InputError message={errors.closure_justification} className="mt-1" />
            </div>
            <div>
                <label className="block text-xs font-medium text-gray-600 mb-1">Evidence of Resolution</label>
                <textarea rows={2} value={data.evidence_of_resolution} onChange={(e) => setData('evidence_of_resolution', e.target.value)} className={INPUT} />
                <InputError message={errors.evidence_of_resolution} className="mt-1" />
            </div>
            <div className="flex justify-end">
                <button type="submit" disabled={processing} className="btn-primary text-sm disabled:opacity-50">Request Closure</button>
            </div>
        </form>
    );
}

/** Phase E (#38): Independent validation & closure approval panel. */
function ClosureDecisionForm({ issue }) {
    const approve = useForm({ comments: '' });
    const reject = useForm({ rejection_reason: '' });

    return (
        <div className="space-y-4">
            {issue.hasUnverifiedActions && (
                <div className="rounded-lg bg-amber-50 border border-amber-200 px-3.5 py-2.5 text-xs text-amber-800">
                    All remediation actions must be completed and independently verified on the Remediation tab before closure can be approved.
                </div>
            )}
            <form
                onSubmit={(e) => {
                    e.preventDefault();
                    approve.post(route('risk.issues.approve-closure', issue.id), { preserveScroll: true });
                }}
                className="space-y-2"
            >
                <label className="block text-xs font-medium text-gray-600">Validation / Approval Notes</label>
                <textarea rows={2} value={approve.data.comments} onChange={(e) => approve.setData('comments', e.target.value)} placeholder="Independent validation comments (optional)" className={INPUT} />
                <div className="flex justify-end">
                    <button
                        type="submit"
                        disabled={approve.processing || issue.hasUnverifiedActions}
                        className="btn-primary text-sm disabled:opacity-50"
                    >
                        Approve Closure
                    </button>
                </div>
            </form>
            <div className="border-t border-gray-100 pt-3">
                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        reject.post(route('risk.issues.reject-closure', issue.id), { preserveScroll: true });
                    }}
                    className="space-y-2"
                >
                    <label className="block text-xs font-medium text-gray-600">Reject Closure (return to In Progress)</label>
                    <textarea rows={2} value={reject.data.rejection_reason} onChange={(e) => reject.setData('rejection_reason', e.target.value)} placeholder="Reason remediation is incomplete or insufficient" className={INPUT} />
                    <InputError message={reject.errors.rejection_reason} className="mt-1" />
                    <div className="flex justify-end">
                        <button type="submit" disabled={reject.processing || !reject.data.rejection_reason.trim()} className="btn-secondary text-sm text-red-700 border-red-200 hover:bg-red-50 disabled:opacity-50">
                            Reject Closure
                        </button>
                    </div>
                </form>
            </div>
        </div>
    );
}

/** Phase E (#40): Formally reopen an issue when remediation is ineffective. */
function ReopenForm({ issue }) {
    const { data, setData, post, processing, errors } = useForm({ reopen_reason: '' });

    return (
        <form
            onSubmit={(e) => {
                e.preventDefault();
                post(route('risk.issues.reopen', issue.id), {
                    preserveScroll: true,
                    onSuccess: () => setData('reopen_reason', ''),
                });
            }}
            className="space-y-3"
        >
            <div>
                <label className="block text-xs font-medium text-gray-600 mb-1">
                    Reason for reopening <span className="text-red-500">*</span>
                </label>
                <textarea rows={2} value={data.reopen_reason} onChange={(e) => setData('reopen_reason', e.target.value)} placeholder="Explain why remediation was ineffective or why additional actions are required" className={INPUT} />
                <InputError message={errors.reopen_reason} className="mt-1" />
            </div>
            <div className="flex justify-end">
                <button type="submit" disabled={processing || data.reopen_reason.trim().length < 5} className="btn-secondary text-sm text-amber-800 border-amber-300 hover:bg-amber-50 disabled:opacity-50">
                    Reopen Issue
                </button>
            </div>
        </form>
    );
}

/** Phase E (#36): Inline task/milestone form under a remediation action plan. */
function ActionTaskForm({ issueId, actionId, users, onAdded }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        title: '',
        milestone_label: '',
        responsible_user_id: '',
        due_date: '',
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('risk.issues.action-tasks.store', [issueId, actionId]), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onAdded?.();
            },
        });
    };

    return (
        <form onSubmit={submit} className="mt-3 p-3 bg-gray-50 rounded-lg border border-gray-200 space-y-2.5">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                <div>
                    <input type="text" value={data.title} onChange={(e) => setData('title', e.target.value)} placeholder="Task / deliverable title *" className={INPUT} />
                    <InputError message={errors.title} className="mt-1" />
                </div>
                <div>
                    <input type="text" value={data.milestone_label} onChange={(e) => setData('milestone_label', e.target.value)} placeholder="Milestone label (e.g. M1: Design)" className={INPUT} />
                </div>
                <div>
                    <select value={data.responsible_user_id} onChange={(e) => setData('responsible_user_id', e.target.value)} className={INPUT}>
                        <option value="">Responsible officer (default: action owner)</option>
                        {users.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                    </select>
                </div>
                <div>
                    <input type="date" value={data.due_date} onChange={(e) => setData('due_date', e.target.value)} className={INPUT} />
                </div>
            </div>
            <div className="flex justify-end">
                <button type="submit" disabled={processing || !data.title.trim()} className="btn-primary text-xs py-1.5 px-3 disabled:opacity-50">
                    Add Milestone Task
                </button>
            </div>
        </form>
    );
}

/** Phase E (#37): Upload remediation evidence attachment. */
function EvidenceUploadForm({ issue }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        file: null,
        document_type: 'evidence',
        is_regulatory: false,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('risk.issues.upload-attachment', issue.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => reset(),
        });
    };

    return (
        <form onSubmit={submit} className="space-y-3">
            <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Evidence File <span className="text-red-500">*</span></label>
                    <input type="file" onChange={(e) => setData('file', e.target.files?.[0] ?? null)} className={INPUT} />
                    <InputError message={errors.file} className="mt-1" />
                </div>
                <div>
                    <label className="block text-xs font-medium text-gray-600 mb-1">Document Type</label>
                    <select value={data.document_type} onChange={(e) => setData('document_type', e.target.value)} className={INPUT}>
                        <option value="evidence">Remediation Evidence</option>
                        <option value="remediation_proof">Remediation Proof</option>
                        <option value="validation_report">Independent Validation Report</option>
                        <option value="regulatory">Regulatory Correspondence</option>
                        <option value="other">Other</option>
                    </select>
                </div>
            </div>
            <label className="inline-flex items-center gap-2 text-xs text-gray-600">
                <input type="checkbox" checked={data.is_regulatory} onChange={(e) => setData('is_regulatory', e.target.checked)} className="rounded border-gray-300" />
                Mark as regulatory submission evidence
            </label>
            <div className="flex justify-end">
                <button type="submit" disabled={processing || !data.file} className="btn-primary text-sm disabled:opacity-50">
                    Upload Evidence
                </button>
            </div>
        </form>
    );
}

/** Migration Phase 4.4: risk/issues/show.blade.php. */
export default function Show({ issue, can = {}, options = {}, users = [] }) {
    const [tab, setTab] = useState('details');
    const [openTaskFormFor, setOpenTaskFormFor] = useState(null);

    const status = useForm({ issue_status: '', status_notes: '' });

    const changeStatus = (e) => {
        e.preventDefault();
        status.patch(route('risk.issues.update-status', issue.id), {
            preserveScroll: true,
            onSuccess: () => status.setData('issue_status', ''),
        });
    };

    return (
        <AuthenticatedLayout title={issue.reference}>
            <Head title={`${issue.reference} — ${issue.title}`} />

            <PageHeader
                title={issue.title}
                subtitle={`${issue.reference}${issue.businessUnit ? ` · ${issue.businessUnit}` : ''}`}
                breadcrumbs={[{ label: 'Issues', href: route('risk.issues.index') }, { label: issue.reference }]}
                actions={
                    can.update && (
                        <Link href={route('risk.issues.edit', issue.id)} className="btn-secondary inline-flex items-center gap-2 text-sm">
                            <span className="material-symbols-outlined text-lg">edit</span> Amend
                        </Link>
                    )
                }
            />

            {/* The overdue banner the Blade page could never show: it gated on
                `$issue->is_overdue`, which was neither a column nor an
                accessor, so it was null on every issue ever rendered. */}
            {issue.isOverdue && (
                <div className="mb-6 bg-red-50 border border-red-200 rounded-xl p-4 flex items-start gap-3">
                    <span className="material-symbols-outlined text-red-600">error</span>
                    <div>
                        <p className="text-sm font-semibold text-red-800">
                            Remediation is {issue.daysOverdue} {issue.daysOverdue === 1 ? 'day' : 'days'} overdue
                        </p>
                        <p className="text-xs text-red-700 mt-0.5">It was due on {issue.dueDate}.</p>
                    </div>
                </div>
            )}

            {issue.reopenCount > 0 && (
                <div className="mb-6 bg-amber-50 border border-amber-200 rounded-xl p-4 flex items-start gap-3">
                    <span className="material-symbols-outlined text-amber-600">replay</span>
                    <div>
                        <p className="text-sm font-semibold text-amber-900">
                            Reopened {issue.reopenCount} {issue.reopenCount === 1 ? 'time' : 'times'}
                            {issue.reopenedBy ? ` · last by ${issue.reopenedBy}` : ''}
                            {issue.reopenedAt ? ` on ${issue.reopenedAt}` : ''}
                        </p>
                        {issue.reopenReason && <p className="text-xs text-amber-800 mt-0.5">{issue.reopenReason}</p>}
                    </div>
                </div>
            )}

            <div className="flex flex-wrap items-center gap-3 mb-6">
                <span className={`badge ${statusTone(issue.status)}`}>{titleCase(issue.status)}</span>
                <span className={`badge ${priorityTone(issue.priority)}`}>{titleCase(issue.priority)}</span>
                {issue.regulatoryReportable && <span className="badge bg-red-100 text-red-700">Regulatory</span>}
                {issue.cbnReportable && <span className="badge bg-orange-100 text-orange-700">CBN reportable</span>}
            </div>

            <div className="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
                <KpiCard title="Progress" value={`${issue.progressPct}%`} icon="donut_large" color="primary" />
                <KpiCard title="Due" value={issue.dueDate ?? '—'} icon="event" color={issue.isOverdue ? 'danger' : 'info'} />
                <KpiCard title="Open Actions" value={issue.remediationActions.filter((a) => a.status !== 'completed').length} icon="checklist" color="warning" />
                <KpiCard title="Escalation Level" value={issue.escalationLevel ?? 0} icon="trending_up" color="danger" />
            </div>

            <div className="flex flex-wrap gap-1 border-b border-gray-200 mb-6">
                {TABS.map((entry) => (
                    <button
                        key={entry.key}
                        type="button"
                        onClick={() => setTab(entry.key)}
                        className={`inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium border-b-2 -mb-px transition-colors ${
                            tab === entry.key ? 'border-[#1A365D] text-[#1A365D]' : 'border-transparent text-gray-500 hover:text-gray-700'
                        }`}
                    >
                        <span className="material-symbols-outlined text-lg">{entry.icon}</span>
                        {entry.label}
                    </button>
                ))}
            </div>

            {tab === 'details' && (
                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2">
                        <Prose title="What Was Found" body={issue.description} />
                        <Prose title="Root Cause" body={issue.rootCause} />
                        <Prose title="Impact" body={issue.impactDescription} />
                        <Prose title="Recommended Action" body={issue.recommendedAction} />
                        <Prose title="Management Response" body={issue.managementResponse} />
                        <Prose title="Action Plan" body={issue.actionPlan} />
                        <Prose title="Interim Controls" body={issue.interimControls} />

                        {can.update && (
                            <Card title="Status">
                                <form onSubmit={changeStatus} className="flex flex-wrap items-start gap-2">
                                    <div>
                                        <select
                                            value={status.data.issue_status}
                                            onChange={(e) => status.setData('issue_status', e.target.value)}
                                            className={`${INPUT} w-56`}
                                        >
                                            <option value="">Move to…</option>
                                            {(options.statuses ?? []).map((s) => <option key={s} value={s}>{titleCase(s)}</option>)}
                                        </select>
                                        <InputError message={status.errors.issue_status} className="mt-1" />
                                    </div>
                                    <div className="flex-1 min-w-[12rem]">
                                        <input
                                            type="text"
                                            value={status.data.status_notes}
                                            onChange={(e) => status.setData('status_notes', e.target.value)}
                                            placeholder="Note (optional)"
                                            className={INPUT}
                                        />
                                        <InputError message={status.errors.status_notes} className="mt-1" />
                                    </div>
                                    <button type="submit" disabled={status.processing || !status.data.issue_status} className="btn-primary text-sm disabled:opacity-50">
                                        Update
                                    </button>
                                </form>
                            </Card>
                        )}

                        {can.update && issue.status !== 'PENDING_CLOSURE' && issue.status !== 'CLOSED' && (
                            <Card title="Request Closure">
                                <ClosureForm issue={issue} />
                            </Card>
                        )}

                        {can.close && issue.status === 'PENDING_CLOSURE' && (
                            <Card title="Independent Validation & Closure Approval">
                                <ClosureDecisionForm issue={issue} />
                            </Card>
                        )}

                        {can.reopen && ['CLOSED', 'PENDING_CLOSURE', 'CANCELLED'].includes(issue.status) && (
                            <Card title="Reopen Issue (Remediation Ineffective)">
                                <ReopenForm issue={issue} />
                            </Card>
                        )}
                    </div>

                    <div>
                        {issue.lossEventOrigin && (
                            <Card title="Raised from Risk / Loss Event">
                                <dl>
                                    <Row label="Event">
                                        <Link href={issue.lossEventOrigin.url} className="text-[#1A365D] underline">
                                            <span className="font-mono">{issue.lossEventOrigin.reference}</span> {issue.lossEventOrigin.title}
                                        </Link>
                                    </Row>
                                </dl>
                            </Card>
                        )}
                        {issue.kriOrigin && (
                            <Card title="Raised from KRI breach">
                                <dl>
                                    <Row label="KRI">
                                        <Link href={issue.kriOrigin.kri.url} className="text-[#1A365D] underline">
                                            <span className="font-mono">{issue.kriOrigin.kri.code}</span> {issue.kriOrigin.kri.name}
                                        </Link>
                                    </Row>
                                    <Row label="Breach">
                                        {issue.kriOrigin.breach
                                            ? <Link href={issue.kriOrigin.breach.url} className="text-[#1A365D] underline">Red breach{issue.kriOrigin.breach.period ? `, ${issue.kriOrigin.breach.period}` : ''}</Link>
                                            : 'No breach is linked'}
                                    </Row>
                                    {redBoundaryLine(issue.kriOrigin) && <Row label="Value">{redBoundaryLine(issue.kriOrigin)}</Row>}
                                    {issue.kriOrigin.root_cause && <Row label="Root cause"><span className="whitespace-pre-line text-left">{issue.kriOrigin.root_cause}</span></Row>}
                                    <Row label="Return">
                                        {issue.kriOrigin.return
                                            ? <Link href={issue.kriOrigin.return.url} className="text-[#1A365D] underline">{[issue.kriOrigin.return.department, issue.kriOrigin.return.period].filter(Boolean).join(', ')}</Link>
                                            : 'Not raised from a monthly return'}
                                    </Row>
                                    <Row label="Timeline">{issue.dueDate ?? '\u2014'}</Row>
                                </dl>
                            </Card>
                        )}

                        {issue.rcsaOrigin && (
                            <Card title="Raised from RCSA">
                                <dl>
                                    {issue.rcsaOrigin.cycleName && <Row label="Cycle">{issue.rcsaOrigin.cycleName}</Row>}
                                    <Row label="Risk Ref">
                                        {issue.rcsaOrigin.url ? (
                                            <Link href={issue.rcsaOrigin.url} className="text-[#1A365D] underline font-mono">
                                                {issue.rcsaOrigin.riskNo ?? `Assessment #${issue.rcsaOrigin.assessmentId}`}
                                            </Link>
                                        ) : (
                                            <span className="font-mono">{issue.rcsaOrigin.riskNo ?? '—'}</span>
                                        )}
                                    </Row>
                                    {issue.rcsaOrigin.residualLevel && <Row label="Residual">{titleCase(issue.rcsaOrigin.residualLevel)}</Row>}
                                </dl>
                            </Card>
                        )}

                        <Card title="Issue">
                            <dl>
                                <Row label="Reference">{issue.reference}</Row>
                                <Row label="Source">{issue.sourceLabel ?? titleCase(issue.source)}</Row>
                                {issue.sourceModule && <Row label="Source module">{titleCase(issue.sourceModule)}</Row>}
                                <Row label="Category">{issue.category ?? '—'}</Row>
                                <Row label="Owner">{issue.owner ?? '—'}</Row>
                                <Row label="Business unit">{issue.businessUnit ?? '—'}</Row>
                                {issue.process && (
                                    <Row label="Process">
                                        <Link href={issue.process.url} className="text-[#1A365D] hover:underline">
                                            <span className="font-mono">{issue.process.code}</span> {issue.process.name}
                                        </Link>
                                    </Row>
                                )}
                                {issue.control && (
                                    <Row label="Control">
                                        <Link href={issue.control.url} className="text-[#1A365D] hover:underline">
                                            <span className="font-mono">{issue.control.code}</span> {issue.control.title}
                                        </Link>
                                    </Row>
                                )}
                                <Row label="Department">{issue.department ?? '—'}</Row>
                                <Row label="Raised">{issue.createdAt ?? '—'}</Row>
                                <Row label="Due">{issue.dueDate ?? '—'}</Row>
                                <Row label="Response due">{issue.managementResponseDue ?? '—'}</Row>
                            </dl>
                        </Card>

                        <Card title="Regulatory">
                            <dl>
                                <Row label="Reportable">{issue.regulatoryReportable ? 'Yes' : 'No'}</Row>
                                <Row label="CBN reportable">{issue.cbnReportable ? 'Yes' : 'No'}</Row>
                                {/* The Blade page read `cbn_regulatory_deadline`;
                                    the column is `cbn_response_deadline`, so
                                    this never rendered. */}
                                <Row label="CBN response due">{issue.cbnResponseDeadline ?? '—'}</Row>
                                <Row label="Examination ref">{issue.examinationRef ?? '—'}</Row>
                            </dl>
                        </Card>

                        <Card title="Linked Risk">
                            {issue.risk ? (
                                <Link href={issue.risk.url} className="block p-3 bg-blue-50 rounded-lg hover:bg-blue-100">
                                    <p className="text-sm font-semibold text-[#1A365D]">{issue.risk.code}</p>
                                    <p className="text-xs text-gray-600 mt-1">{issue.risk.title}</p>
                                </Link>
                            ) : (
                                <p className="text-sm text-gray-400">Not linked to the register</p>
                            )}
                        </Card>

                        {issue.escalationLogs.length > 0 && (
                            <Card title="Escalations">
                                <ul className="divide-y divide-gray-100">
                                    {issue.escalationLogs.map((log) => (
                                        <li key={log.id} className="py-2">
                                            <p className="text-xs font-medium text-gray-800">
                                                Escalated to level {log.level}
                                                {log.escalatedTo ? ` · ${log.escalatedTo}` : ''}
                                                {log.isAutomatic && <span className="text-gray-400 font-normal"> (automatic)</span>}
                                            </p>
                                            <p className="text-[11px] text-gray-500 mt-0.5">
                                                {log.escalatedAt}{log.reason ? ` — ${log.reason}` : ''}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            </Card>
                        )}
                    </div>
                </div>
            )}

            {tab === 'actions' && (
                <>
                    <Card title="Remediation Actions">
                        {issue.remediationActions.length === 0 ? (
                            <p className="text-sm text-gray-400 py-6 text-center">No remediation actions recorded.</p>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {issue.remediationActions.map((action) => (
                                    <li key={action.id} className="py-3">
                                        <div className="flex items-start justify-between gap-3">
                                            <div className="min-w-0">
                                                <p className="text-sm text-gray-800">
                                                    <span className="text-gray-400 font-mono text-xs mr-2">#{action.number}</span>
                                                    {action.description}
                                                </p>
                                                <p className="text-xs text-gray-500 mt-1">
                                                    {action.owner ?? 'Unassigned'} · due {action.targetDate ?? '—'}
                                                    {action.approvedAt && ` · approved ${action.approvedAt} by ${action.approvedBy ?? 'Reviewer'}`}
                                                    {action.completedAt && ` · completed ${action.completedAt}`}
                                                    {action.completedBy && ` by ${action.completedBy}`}
                                                    {action.verifiedAt && ` · verified ${action.verifiedAt} by ${action.verifiedBy ?? 'Checker'}`}
                                                </p>
                                                {action.completionNotes && (
                                                    <p className="text-xs text-gray-500 mt-1 italic">{action.completionNotes}</p>
                                                )}
                                                {action.verificationNotes && (
                                                    <p className="text-xs text-teal-700 mt-1">Verification: {action.verificationNotes}</p>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-2 shrink-0">
                                                <span className={`badge ${action.approvalStatus === 'approved' ? 'bg-indigo-100 text-indigo-700' : 'bg-gray-100 text-gray-600'}`}>
                                                    {action.approvalStatus === 'approved' ? 'Approved' : 'Pending Approval'}
                                                </span>
                                                {action.verifiedAt && (
                                                    <span className="badge bg-teal-100 text-teal-700">Verified</span>
                                                )}
                                                <span className={`badge ${action.status === 'completed' ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700'}`}>
                                                    {titleCase(action.status)}
                                                </span>
                                                {action.canApprove && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(route('risk.issues.approve-action', [issue.id, action.id]), {}, { preserveScroll: true })}
                                                        className="btn-secondary text-xs py-1 px-2.5"
                                                    >
                                                        Approve Plan
                                                    </button>
                                                )}
                                                {action.canComplete && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.patch(route('risk.issues.complete-action', [issue.id, action.id]), {}, { preserveScroll: true })}
                                                        className="btn-secondary text-xs py-1 px-2.5"
                                                    >
                                                        Complete
                                                    </button>
                                                )}
                                                {action.canVerify && (
                                                    <button
                                                        type="button"
                                                        onClick={() => router.post(route('risk.issues.verify-action', [issue.id, action.id]), {}, { preserveScroll: true })}
                                                        className="btn-secondary text-xs py-1 px-2.5"
                                                    >
                                                        Verify
                                                    </button>
                                                )}
                                                {can.recordProgress && (
                                                    <button
                                                        type="button"
                                                        onClick={() => setOpenTaskFormFor(openTaskFormFor === action.id ? null : action.id)}
                                                        className="text-xs text-[#1A365D] hover:underline font-medium"
                                                    >
                                                        {openTaskFormFor === action.id ? 'Close' : '+ Task'}
                                                    </button>
                                                )}
                                            </div>
                                        </div>

                                        {(action.tasks?.length ?? 0) > 0 && (
                                            <ul className="mt-3 ml-4 pl-3 border-l-2 border-gray-100 space-y-2">
                                                {action.tasks.map((task) => (
                                                    <li key={task.id} className="flex items-center justify-between gap-3 text-xs">
                                                        <div className="min-w-0">
                                                            <span className="font-medium text-gray-800">
                                                                {task.milestoneLabel ? `[${task.milestoneLabel}] ` : ''}
                                                                {task.title}
                                                            </span>
                                                            <span className="text-gray-500 ml-2">
                                                                {task.responsibleUser ?? 'Unassigned'}
                                                                {task.dueDate ? ` · due ${task.dueDate}` : ''}
                                                                {task.completedAt ? ` · done ${task.completedAt}` : ''}
                                                            </span>
                                                        </div>
                                                        <div className="flex items-center gap-2 shrink-0">
                                                            <span className={`badge ${task.status === 'completed' ? 'bg-green-100 text-green-700' : 'bg-gray-100 text-gray-600'}`}>
                                                                {titleCase(task.status)}
                                                            </span>
                                                            {task.status !== 'completed' && can.recordProgress && (
                                                                <button
                                                                    type="button"
                                                                    onClick={() => router.patch(route('risk.issues.action-tasks.complete', [issue.id, action.id, task.id]), {}, { preserveScroll: true })}
                                                                    className="text-[#1A365D] hover:underline font-medium"
                                                                >
                                                                    Mark Done
                                                                </button>
                                                            )}
                                                        </div>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}

                                        {openTaskFormFor === action.id && (
                                            <ActionTaskForm
                                                issueId={issue.id}
                                                actionId={action.id}
                                                users={users}
                                                onAdded={() => setOpenTaskFormFor(null)}
                                            />
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {(issue.linkedRcsaActionPlans?.length ?? 0) > 0 && (
                        <Card title="Linked RCSA Action Plans">
                            <ul className="divide-y divide-gray-100">
                                {issue.linkedRcsaActionPlans.map((plan) => (
                                    <li key={plan.id} className="py-3 flex items-start justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-sm text-gray-800">{plan.controlToImplement}</p>
                                            <p className="text-xs text-gray-500 mt-1">
                                                {plan.owner ?? 'Unassigned'} · due {plan.targetDate ?? '—'} · {plan.progressPct}%
                                                {plan.verifiedAt && ` · verified ${plan.verifiedAt}`}
                                            </p>
                                        </div>
                                        <span className="badge bg-blue-100 text-blue-700 shrink-0">{titleCase(plan.status)}</span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    {can.recordProgress && (
                        <Card title="Add an Action">
                            <ActionForm issue={issue} users={users} />
                        </Card>
                    )}
                </>
            )}

            {tab === 'progress' && (
                <>
                    <Card title="Progress Updates">
                        {issue.progressUpdates.length === 0 ? (
                            <p className="text-sm text-gray-400 py-6 text-center">No updates recorded.</p>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {issue.progressUpdates.map((update) => (
                                    <li key={update.id} className="py-3">
                                        <div className="flex items-center justify-between gap-3">
                                            <span className="badge bg-gray-100 text-gray-600">{titleCase(update.type)}</span>
                                            <span className="text-xs text-gray-500">{update.createdAt}</span>
                                        </div>
                                        <p className="text-sm text-gray-700 mt-2 whitespace-pre-line">{update.content}</p>
                                        <p className="text-xs text-gray-500 mt-1">{update.author ?? 'System'}</p>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {can.recordProgress && (
                        <Card title="Record an Update">
                            <ProgressForm issue={issue} updateTypes={options.updateTypes ?? []} />
                        </Card>
                    )}
                </>
            )}

            {tab === 'attachments' && (
                <>
                    <Card title="Evidence">
                        {issue.attachments.length === 0 ? (
                            <p className="text-sm text-gray-400 py-6 text-center">No evidence attached.</p>
                        ) : (
                            <ul className="divide-y divide-gray-100">
                                {issue.attachments.map((attachment) => (
                                    <li key={attachment.id} className="flex items-center justify-between gap-4 py-3">
                                        <div className="min-w-0">
                                            <p className="text-sm font-medium text-gray-800 truncate">{attachment.name}</p>
                                            <p className="text-xs text-gray-500 mt-0.5">
                                                {titleCase(attachment.documentType)}
                                                {attachment.isRegulatory && ' · regulatory'}
                                            </p>
                                        </div>
                                        {/* A file response, not an Inertia visit. */}
                                        <a href={attachment.downloadUrl} className="text-xs text-[#1A365D] font-medium hover:underline shrink-0">
                                            Download
                                        </a>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Card>

                    {can.recordProgress && (
                        <Card title="Upload Remediation Evidence">
                            <EvidenceUploadForm issue={issue} />
                        </Card>
                    )}
                </>
            )}
        </AuthenticatedLayout>
    );
}
