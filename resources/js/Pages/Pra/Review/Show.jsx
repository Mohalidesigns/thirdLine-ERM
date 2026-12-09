import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Show({
    praRequest,
    analysts = [],
    riskCategories = [],
    scoringProfiles = [],
    aiAvailable = true,
    aiUnavailableReason = null,
    clarificationReasonCodes = {},
}) {
    const considerationForm = useForm({
        consideration_type: 'regulatory',
        title: '',
        notes: '',
        visible_to_requester: false,
    });

    const clarificationForm = useForm({
        message: '',
        reason_code: Object.keys(clarificationReasonCodes)[0] ?? 'missing_information',
    });
    const assignForm = useForm({ analyst_id: '', role: 'specialist' });
    const catForm = useForm({
        risk_category_id: praRequest.risk_category_id ?? '',
        scoring_profile_id: praRequest.scoring_profile_id ?? '',
    });
    const docForm = useForm({ document: null });

    const assessments = praRequest.assessments ?? [];
    const latestAssessment = assessments.length > 0 ? assessments[assessments.length - 1] : null;
    const aiRuns = praRequest.ai_runs ?? [];
    const latestAiRun = aiRuns.length > 0 ? aiRuns[aiRuns.length - 1] : null;
    const manifest = latestAiRun?.context_manifest ?? null;
    const missingSections = latestAssessment?.report_sections?._missing ?? [];
    const [editing, setEditing] = useState(false);

    const editForm = useForm({
        overall_rating: latestAssessment?.overall_rating ?? '',
        recommendation: latestAssessment?.recommendation ?? 'proceed_with_conditions',
        recommendation_rationale: latestAssessment?.recommendation_rationale ?? '',
        findings: latestAssessment?.findings ?? [],
    });

    const feedbackForm = useForm({ rating: 5, thumbs: 'up', comment: '' });

    return (
        <AppLayout>
            <Head title={`Review ${praRequest.reference_code}`} />

            <div className="mx-auto max-w-5xl space-y-6">
                <PageHeader
                    title={`Analyst Review: ${praRequest.reference_code} — ${praRequest.title}`}
                    subtitle={`Status: ${praRequest.status}${praRequest.sla_paused_at ? ' (SLA Paused)' : ''}`}
                    actions={
                        <button
                            type="button"
                            disabled={!aiAvailable || praRequest.status === 'ai_drafting'}
                            onClick={() => router.post(route('pra.review.ai.generate', praRequest.uuid))}
                            className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                        >
                            {latestAssessment ? 'Regenerate AI Draft' : 'Generate AI Draft'}
                        </button>
                    }
                />

                {!aiAvailable && (
                    <div role="status" className="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        AI drafting unavailable: {aiUnavailableReason ?? 'Disabled for this organisation.'}
                    </div>
                )}

                {praRequest.status === 'ai_drafting' && (
                    <div role="status" aria-live="polite" className="rounded-md border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800">
                        AI risk assessment draft is running in the background queue (expected 30–140s on local Ollama Granite).
                    </div>
                )}

                {latestAssessment && (
                    <section className="space-y-4 rounded-lg border border-indigo-200 bg-white p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="text-base font-semibold text-slate-900">
                                    Assessment v{latestAssessment.version_number} ({latestAssessment.version_type})
                                </h2>
                                <p className="text-xs text-slate-500">
                                    Confidence: <span className="font-semibold uppercase">{latestAssessment.confidence_level}</span>
                                    {latestAssessment.confidence_reason ? ` — ${latestAssessment.confidence_reason}` : ''}
                                </p>
                            </div>
                            <div className="flex gap-2">
                                {!latestAssessment.is_locked && (
                                    <>
                                        <button
                                            type="button"
                                            onClick={() => setEditing(!editing)}
                                            className="rounded border border-slate-300 px-3 py-1.5 text-xs font-medium text-slate-700"
                                        >
                                            {editing ? 'Cancel Edit' : 'Edit Draft'}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => router.post(route('pra.review.assessments.finalise', [praRequest.uuid, latestAssessment.id]))}
                                            className="rounded bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white"
                                        >
                                            Finalise Report
                                        </button>
                                    </>
                                )}
                            </div>
                        </div>

                        {editing ? (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    editForm.post(route('pra.review.assessments.edit', [praRequest.uuid, latestAssessment.id]), {
                                        onSuccess: () => setEditing(false),
                                    });
                                }}
                                className="space-y-3 rounded border border-slate-200 p-4"
                            >
                                <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <select
                                        value={editForm.data.recommendation}
                                        onChange={(e) => editForm.setData('recommendation', e.target.value)}
                                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="proceed">Proceed</option>
                                        <option value="proceed_with_conditions">Proceed with Conditions</option>
                                        <option value="escalate">Escalate</option>
                                    </select>
                                    <input
                                        type="text"
                                        value={editForm.data.overall_rating}
                                        onChange={(e) => editForm.setData('overall_rating', e.target.value)}
                                        placeholder="Overall Rating"
                                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                                    />
                                </div>
                                <textarea
                                    rows={3}
                                    value={editForm.data.recommendation_rationale}
                                    onChange={(e) => editForm.setData('recommendation_rationale', e.target.value)}
                                    className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                                />
                                <button type="submit" disabled={editForm.processing} className="rounded bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">
                                    Save Analyst Edit Version
                                </button>
                            </form>
                        ) : (
                            <div className="space-y-3 text-sm">
                                <p>
                                    <span className="font-semibold">Recommendation:</span> {latestAssessment.recommendation} ({latestAssessment.overall_rating ?? 'Unrated'})
                                </p>
                                <p className="text-slate-700">{latestAssessment.recommendation_rationale}</p>

                                <div className="space-y-2">
                                    <h3 className="font-semibold text-slate-800">Identified Risk Findings</h3>
                                    {(latestAssessment.findings ?? []).map((f) => (
                                        <div key={f.id} className="rounded border border-slate-200 p-3">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <span className="font-medium text-slate-900">{f.title}</span>
                                                <div className="flex gap-2 text-xs">
                                                    <span className="rounded bg-slate-100 px-2 py-0.5">{f.computed_rating} ({f.computed_score})</span>
                                                    <span className={`rounded px-2 py-0.5 ${f.citation_status === 'supported' ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-800'}`}>
                                                        {f.citation_status}
                                                    </span>
                                                    {f.ai_generated && <span className="rounded bg-indigo-100 px-2 py-0.5 text-indigo-800">AI Draft</span>}
                                                </div>
                                            </div>
                                            <p className="mt-1 text-slate-600">{f.description}</p>
                                            <div className="mt-2 flex flex-wrap gap-1">
                                                {(f.source_ids ?? []).map((sid) => (
                                                    <span key={sid} className="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-xs text-slate-700">{sid}</span>
                                                ))}
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                {missingSections.length > 0 && (
                                    <div className="rounded border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                        <p className="font-semibold">Missing Template Sections (Not drafted — analyst to write):</p>
                                        <ul className="mt-1 list-disc pl-5">
                                            {missingSections.map((sec) => (
                                                <li key={sec}>{sec}: Not drafted — analyst to write</li>
                                            ))}
                                        </ul>
                                    </div>
                                )}

                                {manifest && (
                                    <div className="grid grid-cols-1 gap-3 rounded border border-slate-200 bg-slate-50 p-3 text-xs sm:grid-cols-2">
                                        <div>
                                            <p className="font-semibold text-slate-800">What the model read</p>
                                            <p className="mt-1 text-slate-600">
                                                Included: {(manifest.included ?? []).length} · Truncated: {(manifest.truncated ?? []).length} · Omitted: {(manifest.omitted ?? []).length}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="font-semibold text-slate-800">Learned from (tenant calibration)</p>
                                            <p className="mt-1 text-slate-600">
                                                Prior assessments: {(manifest.learning?.assessments ?? []).join(', ') || 'None'} · Feedback: {(manifest.learning?.feedback ?? []).join(', ') || 'None'}
                                            </p>
                                        </div>
                                    </div>
                                )}

                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        feedbackForm.post(route('pra.review.assessments.feedback', [praRequest.uuid, latestAssessment.id]));
                                    }}
                                    className="flex flex-wrap items-center gap-2 border-t border-slate-200 pt-3"
                                >
                                    <select
                                        value={feedbackForm.data.thumbs}
                                        onChange={(e) => feedbackForm.setData('thumbs', e.target.value)}
                                        className="rounded border border-slate-300 px-2 py-1 text-xs"
                                    >
                                        <option value="up">Thumbs Up</option>
                                        <option value="down">Thumbs Down</option>
                                    </select>
                                    <input
                                        type="text"
                                        value={feedbackForm.data.comment}
                                        onChange={(e) => feedbackForm.setData('comment', e.target.value)}
                                        placeholder="Feedback on AI draft quality..."
                                        className="flex-1 rounded border border-slate-300 px-2 py-1 text-xs"
                                    />
                                    <button type="submit" className="rounded bg-slate-800 px-3 py-1 text-xs text-white">Submit Feedback</button>
                                </form>
                            </div>
                        )}
                    </section>
                )}

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <section className="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-800">Categorisation & Scoring Methodology</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                catForm.post(route('pra.review.categorisation.update', praRequest.uuid));
                            }}
                            className="space-y-3"
                        >
                            <select
                                value={catForm.data.risk_category_id}
                                onChange={(e) => catForm.setData('risk_category_id', e.target.value)}
                                className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">Select risk category...</option>
                                {riskCategories.map((c) => (
                                    <option key={c.id} value={c.id}>{c.name}</option>
                                ))}
                            </select>
                            <select
                                value={catForm.data.scoring_profile_id}
                                onChange={(e) => catForm.setData('scoring_profile_id', e.target.value)}
                                className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">Select scoring profile...</option>
                                {scoringProfiles.map((s) => (
                                    <option key={s.id} value={s.id}>{s.name}</option>
                                ))}
                            </select>
                            <button type="submit" disabled={catForm.processing} className="rounded bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">
                                Save Methodology
                            </button>
                        </form>
                    </section>

                    <section className="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-800">Assigned Analysts (Multi-Analyst)</h2>
                        <ul className="space-y-1 text-sm">
                            {(praRequest.analysts ?? []).map((a) => (
                                <li key={a.id} className="flex justify-between rounded bg-slate-50 px-3 py-1.5">
                                    <span>{a.analyst?.name}</span>
                                    <span className="text-xs uppercase text-slate-500">{a.role}</span>
                                </li>
                            ))}
                        </ul>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                assignForm.post(route('pra.review.assign', praRequest.uuid));
                            }}
                            className="flex gap-2"
                        >
                            <select
                                value={assignForm.data.analyst_id}
                                onChange={(e) => assignForm.setData('analyst_id', e.target.value)}
                                className="flex-1 rounded border border-slate-300 px-2 py-1.5 text-sm"
                            >
                                <option value="">Select analyst...</option>
                                {analysts.map((u) => (
                                    <option key={u.id} value={u.id}>{u.name}</option>
                                ))}
                            </select>
                            <select
                                value={assignForm.data.role}
                                onChange={(e) => assignForm.setData('role', e.target.value)}
                                className="rounded border border-slate-300 px-2 py-1.5 text-sm"
                            >
                                <option value="primary">Primary</option>
                                <option value="specialist">Specialist</option>
                            </select>
                            <button type="submit" disabled={assignForm.processing} className="rounded bg-slate-800 px-3 py-1.5 text-sm text-white">
                                Assign
                            </button>
                        </form>
                    </section>
                </div>

                <section className="space-y-4 rounded-lg border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-semibold text-slate-800">Analyst Key Considerations</h2>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            considerationForm.post(route('pra.review.considerations.store', praRequest.uuid), {
                                onSuccess: () => considerationForm.reset('title', 'notes'),
                            });
                        }}
                        className="grid grid-cols-1 gap-3 sm:grid-cols-3"
                    >
                        <select
                            value={considerationForm.data.consideration_type}
                            onChange={(e) => considerationForm.setData('consideration_type', e.target.value)}
                            className="rounded border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="regulatory">Regulatory</option>
                            <option value="control">Control</option>
                            <option value="prior_assessment">Prior Assessment</option>
                            <option value="technical">Technical</option>
                            <option value="operational">Operational</option>
                        </select>
                        <input
                            type="text"
                            value={considerationForm.data.title}
                            onChange={(e) => considerationForm.setData('title', e.target.value)}
                            placeholder="Consideration title"
                            className="sm:col-span-2 rounded border border-slate-300 px-3 py-2 text-sm"
                        />
                        <textarea
                            rows={2}
                            value={considerationForm.data.notes}
                            onChange={(e) => considerationForm.setData('notes', e.target.value)}
                            placeholder="Detailed analyst notes..."
                            className="sm:col-span-3 rounded border border-slate-300 px-3 py-2 text-sm"
                        />
                        <button type="submit" disabled={considerationForm.processing} className="w-fit rounded bg-indigo-600 px-3 py-1.5 text-sm font-medium text-white">
                            Add Consideration
                        </button>
                    </form>

                    <div className="space-y-2">
                        {(praRequest.considerations ?? []).map((c) => (
                            <div key={c.id} className="rounded border border-slate-200 p-3 text-sm">
                                <div className="flex justify-between">
                                    <span className="font-semibold text-slate-800">{c.title}</span>
                                    <span className="text-xs text-slate-500">By {c.analyst?.name} · {c.consideration_type}</span>
                                </div>
                                <p className="mt-1 text-slate-600">{c.notes}</p>
                            </div>
                        ))}
                    </div>
                </section>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <section className="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-800">Analyst Supplementary Documents</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                docForm.post(route('pra.review.documents.store', praRequest.uuid), { forceFormData: true });
                            }}
                            className="flex gap-2"
                        >
                            <input type="file" onChange={(e) => docForm.setData('document', e.target.files?.[0] ?? null)} className="text-sm" />
                            <button type="submit" disabled={docForm.processing} className="rounded bg-slate-800 px-3 py-1.5 text-sm text-white">
                                Upload
                            </button>
                        </form>
                        <ul className="divide-y divide-slate-200 text-sm">
                            {(praRequest.documents ?? []).map((d) => (
                                <li key={d.id} className="flex justify-between py-1.5">
                                    <span>{d.original_filename}</span>
                                    <span className="text-xs uppercase text-slate-500">{d.source}</span>
                                </li>
                            ))}
                        </ul>
                    </section>

                    <section className="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-800">Clarification Thread (Pauses SLA)</h2>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                clarificationForm.post(route('pra.review.clarification.request', praRequest.uuid), {
                                    onSuccess: () => clarificationForm.reset('message'),
                                });
                            }}
                            className="space-y-2"
                        >
                            <select
                                value={clarificationForm.data.reason_code}
                                onChange={(e) => clarificationForm.setData('reason_code', e.target.value)}
                                aria-label="Clarification reason code"
                                className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                            >
                                {Object.entries(clarificationReasonCodes).map(([code, label]) => (
                                    <option key={code} value={code}>{label}</option>
                                ))}
                            </select>
                            <textarea
                                rows={2}
                                value={clarificationForm.data.message}
                                onChange={(e) => clarificationForm.setData('message', e.target.value)}
                                placeholder="Ask requester for clarification..."
                                className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                            />
                            <button type="submit" disabled={clarificationForm.processing} className="rounded bg-amber-600 px-3 py-1.5 text-sm font-medium text-white">
                                Request Clarification
                            </button>
                        </form>
                        <div className="space-y-2 text-sm">
                            {(praRequest.comments ?? []).map((cm) => (
                                <div key={cm.id} className="rounded bg-slate-50 p-2.5">
                                    <p className="text-xs font-medium text-slate-500">{cm.author?.name} · {cm.thread_type}</p>
                                    <p className="mt-1 text-slate-800">{cm.body}</p>
                                </div>
                            ))}
                        </div>
                    </section>
                </div>
            </div>
        </AppLayout>
    );
}
