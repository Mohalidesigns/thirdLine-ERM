import { useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';
import StatusBadge from '@thirdline/ui/Components/StatusBadge';
import ScorePanel from '@/Components/Tprm/ScorePanel';
import TierBadge from '@/Components/Tprm/TierBadge';

/**
 * The Engagement Workspace — "the most important screen" (TRD §11).
 */
export default function Show({
    engagement,
    derivation,
    inherentVersion,
    history = [],
    score = null,
    findings = [],
    assessments = [],
    assessmentTemplates = [],
    issueAssessmentUrl = null,
    moduleLinks = [],
    can = {},
}) {
    const [tab, setTab] = useState('summary');
    const [overriding, setOverriding] = useState(false);
    const [issuingAssessment, setIssuingAssessment] = useState(false);

    return (
        <AppLayout title={engagement.reference}>
            <Head title={`${engagement.reference} — ${engagement.name}`} />

            <PageHeader
                title={engagement.name}
                subtitle={
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="font-mono text-xs">{engagement.reference}</span>
                        <span className="text-gray-300">·</span>
                        {engagement.third_party?.url ? (
                            <a href={engagement.third_party.url} className="text-blue-700 hover:underline">
                                {engagement.third_party.legal_name}
                            </a>
                        ) : engagement.third_party?.legal_name}
                        <span className="text-gray-300">·</span>
                        <span>{engagement.type_label}</span>
                    </span>
                }
                actions={
                    <div className="flex items-center gap-2">
                        <TierBadge tier={engagement.effective_tier} label={engagement.effective_tier_label} />
                        <StatusBadge status={engagement.status} />
                    </div>
                }
            />

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
                <div className="lg:col-span-2">
                    <div className="mb-4 flex flex-wrap gap-1 border-b border-gray-200">
                        {[
                            ['summary', 'Summary'],
                            ['inherent', 'Inherent Risk'],
                            ['assessments', `Assessments (${assessments.length})`],
                            ['findings', `Findings (${findings.length})`],
                            ['history', 'Score History'],
                        ].map(([key, label]) => (
                            <button
                                key={key}
                                type="button"
                                onClick={() => setTab(key)}
                                className={`px-3 py-2 text-sm font-medium ${
                                    tab === key
                                        ? 'border-b-2 border-blue-600 text-blue-700'
                                        : 'text-gray-500 hover:text-gray-700'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    {tab === 'summary' && (
                        <div className="space-y-6">
                            <div className="card p-5">
                                <h3 className="mb-3 text-sm font-semibold text-gray-900">Service</h3>
                                <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                                    <Field label="Service description" value={engagement.service_description} span />
                                    <Field label="Service type" value={engagement.service_type} />
                                    <Field label="Business unit" value={engagement.business_unit} />
                                    <Field label="Relationship owner" value={engagement.relationship_owner} />
                                    <Field label="Executive sponsor" value={engagement.executive_sponsor} />
                                </dl>
                            </div>

                            <div className="card p-5">
                                <h3 className="mb-3 text-sm font-semibold text-gray-900">Data and regulatory profile</h3>
                                <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                                    <Field label="Processes personal data" value={engagement.processes_personal_data ? 'Yes' : 'No'} />
                                    <Field label="Cross-border" value={engagement.cross_border ? 'Yes' : 'No'} />
                                    <Field
                                        label="Transfer basis"
                                        value={engagement.transfer_basis}
                                        // The absence of a lawful basis is the KO-PII-XB
                                        // condition, so it is called out rather than dashed.
                                        warn={engagement.cross_border && (!engagement.transfer_basis || engagement.transfer_basis === 'none')}
                                        warnText="No NDPA §41 basis recorded"
                                    />
                                    <Field label="PCI in scope" value={engagement.pci_in_scope ? 'Yes' : 'No'} />
                                    <Field label="Supports a critical function" value={engagement.supports_critical_function ? 'Yes' : 'No'} />
                                    <Field label="Next assessment due" value={engagement.next_assessment_due} />
                                </dl>
                            </div>

                            <div className="card p-5">
                                <h3 className="mb-3 text-sm font-semibold text-gray-900">
                                    Business functions supported
                                </h3>
                                {engagement.functions?.length ? (
                                    <table className="data-table">
                                        <thead>
                                            <tr>
                                                <th>Code</th>
                                                <th>Function</th>
                                                <th>Criticality</th>
                                                <th>RTO</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {engagement.functions.map((fn) => (
                                                <tr key={fn.id}>
                                                    <td className="font-mono text-xs">{fn.code}</td>
                                                    <td>{fn.name}</td>
                                                    <td className="capitalize">{fn.criticality}</td>
                                                    <td>{fn.rto_hours ? `${fn.rto_hours} h` : '—'}</td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                ) : (
                                    <p className="text-sm text-gray-500">No business functions are linked.</p>
                                )}
                            </div>
                        </div>
                    )}

                    {tab === 'inherent' && (
                        <div className="card p-5">
                            <h3 className="mb-3 text-sm font-semibold text-gray-900">Inherent risk assessment</h3>
                            {inherentVersion ? (
                                <>
                                    <dl className="grid grid-cols-2 gap-x-6 gap-y-3 text-sm">
                                        <Field label="Version" value={`v${inherentVersion.version}`} />
                                        <Field label="Ruleset" value={inherentVersion.ruleset_version} />
                                        <Field label="Weighted score" value={inherentVersion.raw_score} />
                                        <Field label="Resulting tier" value={inherentVersion.resulting_tier} />
                                        <Field label="Assessed" value={inherentVersion.assessed_at} span />
                                    </dl>
                                    <p className="mt-4 text-xs text-gray-500">
                                        The full derivation is in the score panel — open “Why this score”.
                                    </p>
                                </>
                            ) : (
                                <p className="text-sm text-gray-500">
                                    This engagement has not been tiered yet.
                                </p>
                            )}
                        </div>
                    )}

                    {tab === 'assessments' && (
                        <div className="card p-5 space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 className="text-sm font-semibold text-gray-900">Vendor assessments</h3>
                                    <p className="mt-0.5 text-xs text-gray-500">
                                        Scoped questionnaires issued to the vendor for this engagement.
                                    </p>
                                </div>
                                {can.issueAssessment && issueAssessmentUrl && assessmentTemplates.length > 0 && !issuingAssessment && (
                                    <button
                                        type="button"
                                        onClick={() => setIssuingAssessment(true)}
                                        className="btn-primary text-xs"
                                    >
                                        Issue Assessment
                                    </button>
                                )}
                            </div>

                            {issuingAssessment && issueAssessmentUrl && (
                                <IssueAssessmentForm
                                    engagementId={engagement.id}
                                    templates={assessmentTemplates}
                                    postUrl={issueAssessmentUrl}
                                    onClose={() => setIssuingAssessment(false)}
                                />
                            )}

                            {assessments.length === 0 ? (
                                <p className="text-sm text-gray-500">
                                    No assessments issued against this engagement yet.
                                </p>
                            ) : (
                                <ul className="divide-y divide-gray-100">
                                    {assessments.map((item) => (
                                        <li key={item.id} className="py-2.5 text-sm">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <a href={item.url} className="text-blue-700 hover:underline">
                                                    <span className="font-mono text-xs">{item.reference}</span>
                                                    {' — '}{item.template_name}
                                                </a>
                                                <span className="flex items-center gap-2 text-xs">
                                                    <span className="capitalize text-gray-500">{item.assessment_type}</span>
                                                    <StatusBadge status={item.status} label={item.status_label} />
                                                </span>
                                            </div>
                                            {item.due_at && (
                                                <p className="mt-0.5 text-xs text-gray-500">Due {item.due_at}</p>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}

                    {tab === 'findings' && (
                        <div className="card p-5">
                            <h3 className="text-sm font-semibold text-gray-900">Open and accepted findings</h3>
                            <p className="mt-0.5 text-xs text-gray-500">
                                These are the findings entering this engagement&rsquo;s residual score. A closed
                                one contributes nothing; an accepted one contributes at half until its
                                acceptance expires.
                            </p>

                            {findings.length === 0 ? (
                                <p className="mt-4 text-sm text-gray-500">
                                    No open findings against this engagement.
                                </p>
                            ) : (
                                <ul className="mt-3 divide-y divide-gray-100">
                                    {findings.map((finding) => (
                                        <li key={finding.id} className="py-2.5 text-sm">
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <a href={finding.url} className="text-blue-700 hover:underline">
                                                    <span className="font-mono text-xs">{finding.reference}</span>
                                                    {' — '}{finding.title}
                                                </a>
                                                <span className="flex items-center gap-2 text-xs">
                                                    <span className="capitalize text-gray-600">{finding.severity}</span>
                                                    <span className={
                                                        finding.risk_accepted ? 'text-gray-500'
                                                            : finding.is_overdue ? 'text-red-700' : 'text-gray-500'
                                                    }>
                                                        {finding.risk_accepted
                                                            ? 'Risk accepted'
                                                            : finding.is_overdue
                                                                ? `Overdue since ${finding.target_date}`
                                                                : finding.status_label}
                                                    </span>
                                                </span>
                                            </div>
                                            <p className="mt-0.5 text-xs text-gray-500">
                                                {finding.owner ?? 'Unassigned'}
                                                {finding.target_date ? ` · due ${finding.target_date}` : ''}
                                            </p>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </div>
                    )}

                    {tab === 'history' && (
                        <div className="card p-5">
                            <h3 className="mb-3 text-sm font-semibold text-gray-900">Score history</h3>
                            {history.length ? (
                                <table className="data-table">
                                    <thead>
                                        <tr>
                                            <th>When</th>
                                            <th>Run</th>
                                            <th>Ruleset</th>
                                            <th className="text-right">IR</th>
                                            <th className="text-right">RR</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {history.map((run) => (
                                            <tr key={run.id}>
                                                <td className="text-gray-600">{run.at}</td>
                                                <td className="capitalize">{run.run_type}</td>
                                                <td className="font-mono text-xs">{run.ruleset_version}</td>
                                                <td className="text-right tabular-nums">{run.ir ?? '—'}</td>
                                                <td className="text-right tabular-nums">{run.rr ?? '—'}</td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            ) : (
                                <p className="text-sm text-gray-500">No score runs recorded yet.</p>
                            )}
                        </div>
                    )}
                </div>

                <div className="space-y-4">
                    <ScorePanel engagement={engagement} derivation={derivation} score={score} />

                    {can.overrideTier && (
                        <div className="card p-5">
                            <h3 className="text-sm font-semibold text-gray-900">Tier override</h3>

                            {engagement.tier_override ? (
                                <div className="mt-3 space-y-2 text-xs">
                                    <div className="flex items-center gap-2">
                                        <TierBadge tier={engagement.tier_override} size="sm" />
                                        <span className="text-gray-500">until {engagement.tier_override_expires_at}</span>
                                    </div>
                                    <p className="text-gray-700">{engagement.tier_override_reason}</p>
                                    <button type="button"
                                        onClick={() => router.delete(engagement.tier_override_url, { preserveScroll: true })}
                                        className="font-medium text-red-700 hover:underline">
                                        Remove the override
                                    </button>
                                </div>
                            ) : (
                                <>
                                    <p className="form-hint">
                                        An override may raise a tier, never lower it — the model deciding a vendor
                                        needs less scrutiny is a ruleset change, not a per-vendor exception.
                                    </p>
                                    {overriding ? (
                                        <OverrideForm engagement={engagement} onClose={() => setOverriding(false)} />
                                    ) : (
                                        <button type="button" onClick={() => setOverriding(true)}
                                            className="btn-secondary mt-3 w-full text-sm">
                                            Raise the tier
                                        </button>
                                    )}
                                </>
                            )}
                        </div>
                    )}

                    {moduleLinks.length > 0 && (
                        <div className="card p-5">
                            <h3 className="text-sm font-semibold text-gray-900">Engagement modules</h3>
                            <p className="form-hint">
                                Jump directly to due diligence, SLAs, access controls, contracts, monitoring, and exit readiness.
                            </p>
                            <ul className="mt-3 space-y-1.5 text-xs">
                                {moduleLinks.map((mod) => (
                                    <li key={mod.label} className="flex items-center justify-between">
                                        <a href={mod.url} className="font-medium text-blue-700 hover:underline">
                                            {mod.label}
                                        </a>
                                        <span className="text-gray-400">→</span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

function IssueAssessmentForm({ engagementId, templates, postUrl, onClose }) {
    const defaultDue = new Date(Date.now() + 14 * 86400000).toISOString().slice(0, 10);
    const { data, setData, post, processing, errors } = useForm({
        engagement_id: engagementId,
        template_id: templates[0]?.id ?? '',
        assessment_type: 'initial',
        due_at: defaultDue,
    });

    const submit = (event) => {
        event.preventDefault();
        post(postUrl, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <form onSubmit={submit} className="rounded-lg border border-blue-200 bg-blue-50/50 p-4 space-y-3 text-sm">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div className="sm:col-span-2">
                    <label className="form-label">Questionnaire template</label>
                    <select
                        aria-label="Questionnaire template"
                        value={data.template_id}
                        onChange={(e) => setData('template_id', e.target.value)}
                        className="form-select mt-1"
                    >
                        {templates.map((tpl) => (
                            <option key={tpl.id} value={tpl.id}>
                                {tpl.name} {tpl.version ? `(v${tpl.version})` : ''}
                            </option>
                        ))}
                    </select>
                    {errors.template_id && <p className="form-error">{errors.template_id}</p>}
                </div>
                <div>
                    <label className="form-label">Type</label>
                    <select
                        aria-label="Assessment type"
                        value={data.assessment_type}
                        onChange={(e) => setData('assessment_type', e.target.value)}
                        className="form-select mt-1"
                    >
                        <option value="initial">Initial</option>
                        <option value="annual">Annual</option>
                        <option value="ad_hoc">Ad hoc</option>
                        <option value="reassessment">Reassessment</option>
                    </select>
                    {errors.assessment_type && <p className="form-error">{errors.assessment_type}</p>}
                </div>
            </div>
            <div>
                <label className="form-label">Due date</label>
                <input
                    aria-label="Due date"
                    type="date"
                    value={data.due_at}
                    onChange={(e) => setData('due_at', e.target.value)}
                    className="form-input mt-1 max-w-xs"
                />
                {errors.due_at && <p className="form-error">{errors.due_at}</p>}
            </div>
            <div className="flex gap-2">
                <button type="submit" disabled={processing} className="btn-primary text-xs">
                    {processing ? 'Scoping...' : 'Scope & Create Assessment'}
                </button>
                <button type="button" onClick={onClose} className="btn-secondary text-xs">
                    Cancel
                </button>
            </div>
        </form>
    );
}

function OverrideForm({ engagement, onClose }) {
    const { data, setData, post, processing, errors } = useForm({
        tier: 'critical',
        rationale: '',
        approver_role: '',
        expires_at: '',
    });

    const submit = (event) => {
        event.preventDefault();
        post(engagement.tier_override_url, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    };

    return (
        <form onSubmit={submit} className="mt-3 space-y-3 text-sm">
            <div>
                <label className="form-label">Tier</label>
                <select aria-label="Tier" value={data.tier} onChange={(e) => setData('tier', e.target.value)}
                    className="form-select mt-1">
                    <option value="moderate">Moderate</option>
                    <option value="high">High</option>
                    <option value="critical">Critical</option>
                </select>
                {errors.tier && <p className="form-error">{errors.tier}</p>}
            </div>

            <div>
                <label className="form-label">Rationale</label>
                <textarea aria-label="Rationale" rows="3" value={data.rationale} onChange={(e) => setData('rationale', e.target.value)}
                    placeholder="What the model is not seeing."
                    className="form-textarea mt-1" />
                {errors.rationale && <p className="form-error">{errors.rationale}</p>}
            </div>

            <div>
                <label className="form-label">Expires</label>
                <input aria-label="Expires" type="date" value={data.expires_at} onChange={(e) => setData('expires_at', e.target.value)}
                    className="form-input mt-1" />
                {errors.expires_at && <p className="form-error">{errors.expires_at}</p>}
            </div>

            <div className="flex gap-2">
                <button type="button" onClick={onClose} className="btn-secondary flex-1 text-sm">Cancel</button>
                <button type="submit" disabled={processing} className="btn-primary flex-1 text-sm">Apply</button>
            </div>
        </form>
    );
}

function Field({ label, value, span = false, warn = false, warnText }) {
    return (
        <div className={span ? 'col-span-2' : ''}>
            <dt className="text-xs font-medium uppercase tracking-wide text-gray-500">{label}</dt>
            <dd className={`mt-0.5 ${warn ? 'font-medium text-red-700' : 'text-gray-900'}`}>
                {warn && warnText ? warnText : (value ?? '—')}
            </dd>
        </div>
    );
}
