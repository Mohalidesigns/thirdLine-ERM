import { Head, Link, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Show({
    praRequest,
    finalAssessment = null,
    visibleComments = [],
    canEdit,
    canWithdraw,
    canDownloadReport = false,
    canDownloadWord = false,
    canResubmit = false,
    canReplyClarification = false,
    withdrawalWindowHours,
    withdrawalReasonCodes = {},
}) {
    const queryForm = useForm({ message: '' });
    const clarifyForm = useForm({ message: '' });
    const withdrawForm = useForm({ reason_code: Object.keys(withdrawalReasonCodes)[0] ?? 'no_longer_needed', reason: '' });

    const handleWithdraw = () => {
        if (window.confirm(`Withdraw request ${praRequest.reference_code}?`)) {
            withdrawForm.post(route('pra.requests.withdraw', praRequest.uuid));
        }
    };

    return (
        <AppLayout>
            <Head title={`${praRequest.reference_code} — ${praRequest.title}`} />

            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader
                    title={`${praRequest.reference_code}: ${praRequest.title}`}
                    subtitle={`Status: ${praRequest.status} · Urgency: ${praRequest.urgency}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            {canEdit && (
                                <Link
                                    href={route('pra.requests.edit', praRequest.uuid)}
                                    className="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white hover:bg-indigo-500"
                                >
                                    Edit Draft
                                </Link>
                            )}
                            {canWithdraw && (
                                <div className="flex items-center gap-1">
                                    <select
                                        value={withdrawForm.data.reason_code}
                                        onChange={(e) => withdrawForm.setData('reason_code', e.target.value)}
                                        aria-label="Withdrawal reason code"
                                        className="rounded-md border border-slate-300 px-2 py-2 text-xs"
                                    >
                                        {Object.entries(withdrawalReasonCodes).map(([code, label]) => (
                                            <option key={code} value={code}>{label}</option>
                                        ))}
                                    </select>
                                    <button
                                        type="button"
                                        onClick={handleWithdraw}
                                        className="rounded-md border border-red-300 bg-white px-3 py-2 text-sm font-semibold text-red-700 hover:bg-red-50"
                                    >
                                        Withdraw ({withdrawalWindowHours}h window)
                                    </button>
                                </div>
                            )}
                            {canDownloadReport && (
                                <div className="flex flex-col items-end gap-1">
                                    <div className="flex gap-2">
                                        <a
                                            href={route('pra.requests.report.download', [praRequest.uuid, 'pdf'])}
                                            className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                        >
                                            Download PDF
                                        </a>
                                        {canDownloadWord && (
                                            <a
                                                href={route('pra.requests.report.download', [praRequest.uuid, 'docx'])}
                                                className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                                            >
                                                Download Word (.docx)
                                            </a>
                                        )}
                                    </div>
                                    {canDownloadWord && (
                                        <span className="text-[11px] text-slate-500">
                                            Word (.docx) is an editable copy and is not the signed record.
                                        </span>
                                    )}
                                </div>
                            )}
                            {canResubmit && (
                                <button
                                    type="button"
                                    onClick={() => router.post(route('pra.requests.resubmit', praRequest.uuid))}
                                    className="rounded-md bg-slate-800 px-3 py-2 text-sm font-semibold text-white"
                                >
                                    Resubmit Revised Proposal
                                </button>
                            )}
                        </div>
                    }
                />

                {praRequest.parent_request && (
                    <div className="rounded-md border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700">
                        Revision of{' '}
                        <Link href={route('pra.requests.show', praRequest.parent_request.uuid)} className="font-semibold text-indigo-600 hover:underline">
                            {praRequest.parent_request.reference_code}
                        </Link>
                    </div>
                )}

                <div aria-live="polite" className="grid grid-cols-1 gap-4 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-3">
                    <div>
                        <p className="text-xs text-slate-500">Department</p>
                        <p className="text-sm font-medium text-slate-900">{praRequest.business_unit?.name ?? praRequest.department_name ?? '—'}</p>
                    </div>
                    <div>
                        <p className="text-xs text-slate-500">SLA Started / Due</p>
                        <p className="text-sm font-medium text-slate-900">
                            {praRequest.sla_due_at ? new Date(praRequest.sla_due_at).toLocaleString() : 'Not started (draft)'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-slate-500">Assigned Analyst(s)</p>
                        <p className="text-sm font-medium text-slate-900">
                            {(praRequest.analysts ?? []).length > 0
                                ? praRequest.analysts.map((a) => a.analyst?.name ?? 'Analyst').join(', ')
                                : 'Pending assignment'}
                        </p>
                    </div>
                </div>

                {finalAssessment && (
                    <section className="space-y-4 rounded-lg border border-emerald-200 bg-white p-6 text-sm">
                        <h2 className="text-base font-semibold text-slate-900">Approved Risk Assessment Report</h2>
                        <p>
                            <span className="font-semibold">Overall Rating:</span> {finalAssessment.overall_rating ?? praRequest.overall_rating} ·{' '}
                            <span className="font-semibold">Recommendation:</span> {finalAssessment.recommendation}
                        </p>
                        <p className="text-slate-700">{finalAssessment.recommendation_rationale}</p>

                        <div className="space-y-2">
                            {(finalAssessment.findings ?? []).map((f) => (
                                <div key={f.id} className="rounded border border-slate-200 p-3">
                                    <div className="flex justify-between">
                                        <span className="font-semibold">{f.title}</span>
                                        <span className="text-xs text-slate-600">{f.computed_rating} ({f.computed_score})</span>
                                    </div>
                                    <p className="mt-1 text-slate-600">{f.description}</p>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                <div className="space-y-4 rounded-lg border border-slate-200 bg-white p-6 text-sm">
                    <div>
                        <h2 className="font-semibold text-slate-800">Current Process</h2>
                        <p className="mt-1 whitespace-pre-wrap text-slate-700">{praRequest.current_process || '—'}</p>
                    </div>
                    <div>
                        <h2 className="font-semibold text-slate-800">Proposed Process</h2>
                        <p className="mt-1 whitespace-pre-wrap text-slate-700">{praRequest.proposed_process || '—'}</p>
                    </div>
                    <div>
                        <h2 className="font-semibold text-slate-800">Justification / Business Case</h2>
                        <p className="mt-1 whitespace-pre-wrap text-slate-700">{praRequest.justification || '—'}</p>
                    </div>
                </div>

                {(praRequest.conditions ?? []).length > 0 && (
                    <section className="space-y-2 rounded-lg border border-slate-200 bg-white p-6 text-sm">
                        <h2 className="font-semibold text-slate-800">Approval Conditions</h2>
                        {praRequest.conditions.map((c) => (
                            <div key={c.id} className="flex items-center justify-between rounded border border-slate-200 p-3">
                                <div>
                                    <p className="font-medium text-slate-900">{c.title}</p>
                                    <p className="text-xs text-slate-500">Owner: {c.owner?.name ?? '—'} · Due: {c.due_date ?? '—'}</p>
                                </div>
                                <span className="rounded bg-slate-100 px-2 py-0.5 text-xs font-semibold uppercase text-slate-700">{c.status}</span>
                            </div>
                        ))}
                    </section>
                )}

                {canReplyClarification && (
                    <section className="space-y-3 rounded-lg border border-amber-200 bg-amber-50/40 p-6 text-sm">
                        <h2 className="font-semibold text-slate-900">Reply to Clarification Request</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                clarifyForm.post(route('pra.requests.clarification.reply', praRequest.uuid), {
                                    onSuccess: () => clarifyForm.reset('message'),
                                });
                            }}
                            className="flex gap-2"
                        >
                            <input
                                type="text"
                                value={clarifyForm.data.message}
                                onChange={(e) => clarifyForm.setData('message', e.target.value)}
                                placeholder="Provide the requested clarification..."
                                className="flex-1 rounded border border-slate-300 bg-white px-3 py-2 text-sm"
                            />
                            <button type="submit" disabled={clarifyForm.processing} className="rounded bg-amber-600 px-3 py-2 text-sm font-medium text-white">
                                Send Reply
                            </button>
                        </form>
                    </section>
                )}

                <section className="space-y-3 rounded-lg border border-slate-200 bg-white p-6 text-sm">
                    <h2 className="font-semibold text-slate-800">Queries &amp; Comments</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            queryForm.post(route('pra.requests.comments.store', praRequest.uuid), {
                                onSuccess: () => queryForm.reset('message'),
                            });
                        }}
                        className="flex gap-2"
                    >
                        <input
                            type="text"
                            value={queryForm.data.message}
                            onChange={(e) => queryForm.setData('message', e.target.value)}
                            placeholder="Ask a question about this assessment..."
                            className="flex-1 rounded border border-slate-300 px-3 py-2 text-sm"
                        />
                        <button type="submit" disabled={queryForm.processing} className="rounded bg-indigo-600 px-3 py-2 text-sm font-medium text-white">
                            Send Query
                        </button>
                    </form>
                    <div className="space-y-2">
                        {visibleComments.map((c) => (
                            <div key={c.id} className="rounded bg-slate-50 p-2.5">
                                <p className="text-xs font-medium text-slate-500">{c.author?.name} · {c.thread_type}</p>
                                <p className="mt-1 text-slate-800">{c.body}</p>
                            </div>
                        ))}
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
