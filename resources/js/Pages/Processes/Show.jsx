import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AuthenticatedLayout from '@/Layouts/AppLayout';
import EmptyState from '@thirdline/ui/Components/EmptyState';
import PageHeader from '@thirdline/ui/Components/PageHeader';
import RatingBadge from '@thirdline/ui/Components/RatingBadge';
import StatusBadge from '@thirdline/ui/Components/StatusBadge';
import tryRoute from '@thirdline/ui/lib/tryRoute';

const CRITICALITY_BADGE = {
    critical: { label: 'Critical', cls: 'bg-red-50 text-red-700 border-red-200' },
    high: { label: 'High', cls: 'bg-orange-50 text-orange-700 border-orange-200' },
    medium: { label: 'Medium', cls: 'bg-amber-50 text-amber-700 border-amber-200' },
    low: { label: 'Low', cls: 'bg-green-50 text-[#2D7D46] border-green-200' },
};

const formatDateTime = (value) =>
    value
        ? new Date(value).toLocaleString('en-GB', {
              day: '2-digit',
              month: 'short',
              year: 'numeric',
              hour: '2-digit',
              minute: '2-digit',
          })
        : '—';

const humaniseAction = (value) =>
    (value ?? '')
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());

function CriticalityBadge({ criticality }) {
    if (!criticality) {
        return (
            <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600 border border-gray-200">
                Unclassified
            </span>
        );
    }
    const meta = CRITICALITY_BADGE[criticality] ?? {
        label: criticality,
        cls: 'bg-gray-100 text-gray-700 border-gray-200',
    };
    return (
        <span
            className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ${meta.cls}`}
        >
            {meta.label}
        </span>
    );
}

/**
 * Business Process / Sub-Process Detail (ADR 0028 Phase 2).
 */
export default function Show({
    process,
    activities = [],
    subProcesses = [],
    entities = [],
    risks = [],
    controls = [],
    kris = [],
    rcsaRisks = [],
    rcsaAssessments = [],
    issues = [],
    riskEvents = [],
    riskEventsSummary = { total: 0, loss_events: 0, near_misses: 0, incidents: 0, total_net_loss_minor: 0 },
    owners = [],
    versions = [],
    auditTrail = [],
    recommendations = { suggestions: [], decisions: [], summary: { total: 0, pending: 0, accepted: 0, rejected: 0 }, governance_notice: '' },
    linkedCounts = { risks: 0, risks_hidden: 0, can_view_risks: false, entities: 0, entities_hidden: 0 },
    can = {},
}) {
    const isSubProcess = Boolean(process.is_sub_process);
    const isActive = Boolean(process.is_active);
    const [toggling, setToggling] = useState(false);
    const [startingRcsa, setStartingRcsa] = useState(false);
    const [decidingKey, setDecidingKey] = useState(null);

    const tabs = [
        ...(!isSubProcess
            ? [{ key: 'sub_processes', label: `Sub-Processes (${subProcesses.length})` }]
            : []),
        { key: 'activities', label: `Activities (${linkedCounts.activities ?? activities.length})` },
        { key: 'entities', label: `Linked Entities (${linkedCounts.entities ?? entities.length})` },
        { key: 'risks', label: `Linked Risks (${linkedCounts.risks ?? risks.length})` },
        { key: 'controls', label: `Controls (${linkedCounts.controls ?? controls.length})` },
        { key: 'kris', label: `KRIs (${linkedCounts.kris ?? kris.length})` },
        { key: 'rcsa', label: `RCSA (${linkedCounts.rcsa_risks ?? rcsaRisks.length})` },
        { key: 'issues', label: `Issues (${linkedCounts.issues ?? issues.length})` },
        { key: 'events', label: `Risk Events (${linkedCounts.events ?? riskEvents.length})` },
        { key: 'suggestions', label: `Risk Suggestions (${recommendations?.summary?.pending ?? 0})` },
        { key: 'versions', label: `Versions (${versions.length})` },
        { key: 'audit', label: `Audit Trail (${auditTrail.length})` },
    ];

    const handleDecideSuggestion = (suggestion, decision) => {
        setDecidingKey(suggestion.suggestion_key);
        router.post(
            route('risk.processes.recommendations.decide', process.id),
            {
                decision,
                source: suggestion.source,
                suggestion_key: suggestion.suggestion_key,
                title: suggestion.title,
                target_id: suggestion.target_id,
                payload: suggestion.payload,
            },
            {
                preserveScroll: true,
                onFinish: () => setDecidingKey(null),
            },
        );
    };

    const handleStartRcsa = () => {
        setStartingRcsa(true);
        router.post(
            route('risk.processes.rcsa.start', process.id),
            {},
            { onFinish: () => setStartingRcsa(false) },
        );
    };

    const [tab, setTab] = useState(tabs[0].key);

    const handleTabKeyDown = (e, index) => {
        if (e.key === 'ArrowRight') {
            e.preventDefault();
            setTab(tabs[(index + 1) % tabs.length].key);
        } else if (e.key === 'ArrowLeft') {
            e.preventDefault();
            setTab(tabs[(index - 1 + tabs.length) % tabs.length].key);
        }
    };

    const handleToggleActive = () => {
        const promptText = isActive
            ? `Deactivate ${process.code} — ${process.name}? Linked risks and audit history will remain intact, but this process will be hidden from new pickers.`
            : `Reactivate ${process.code} — ${process.name}? It will reappear in active process selectors.`;

        if (!window.confirm(promptText)) {
            return;
        }

        setToggling(true);
        router.post(
            route('risk.processes.toggle-active', process.id),
            {},
            {
                preserveScroll: true,
                onFinish: () => setToggling(false),
            },
        );
    };

    const catalogueUrl = tryRoute('risk.processes.index');
    const editUrl = tryRoute('risk.processes.edit', process.id);
    const addSubProcessUrl = tryRoute('risk.processes.create')
        ? `${route('risk.processes.create')}?level=sub_process&parent_id=${process.id}`
        : null;

    const breadcrumbs = [
        ...(catalogueUrl ? [{ label: 'Process Catalogue', href: catalogueUrl }] : []),
        ...(isSubProcess && process.parent
            ? [{ label: process.parent.code, href: process.parent.url }]
            : []),
        { label: process.code },
    ];

    return (
        <AuthenticatedLayout title={process.code}>
            <Head title={`${process.code} — ${process.name} | Process Catalogue`} />

            <PageHeader
                title={`${process.code} — ${process.name}`}
                subtitle={
                    isSubProcess && process.parent
                        ? `Sub-Process of ${process.parent.code} — ${process.parent.name}`
                        : process.process_group
                          ? `${process.process_group.code} — ${process.process_group.name}`
                          : 'Ungrouped Business Process'
                }
                breadcrumbs={breadcrumbs}
                actions={
                    <div className="flex flex-wrap items-center gap-2">
                        {can.startRcsa && (
                            <button
                                type="button"
                                disabled={startingRcsa}
                                onClick={handleStartRcsa}
                                className="btn-secondary text-sm inline-flex items-center gap-1.5 disabled:opacity-50"
                            >
                                <span className="material-symbols-outlined text-lg">fact_check</span>
                                {startingRcsa ? 'Starting RCSA…' : 'Start RCSA'}
                            </button>
                        )}
                        {can.createSubProcess && addSubProcessUrl && (
                            <Link
                                href={addSubProcessUrl}
                                className="btn-secondary text-sm inline-flex items-center gap-1.5"
                            >
                                <span className="material-symbols-outlined text-lg">
                                    account_tree
                                </span>
                                + Add Sub-Process
                            </Link>
                        )}
                        {can.update && editUrl && (
                            <Link
                                href={editUrl}
                                className="btn-primary text-sm inline-flex items-center gap-1.5"
                            >
                                <span className="material-symbols-outlined text-lg">edit</span>
                                Edit
                            </Link>
                        )}
                        {can.update && (
                            <button
                                type="button"
                                disabled={toggling}
                                onClick={handleToggleActive}
                                className={`btn-secondary text-sm inline-flex items-center gap-1.5 disabled:opacity-50 ${
                                    isActive
                                        ? 'text-red-700 border-red-200 hover:bg-red-50'
                                        : 'text-[#2D7D46] border-green-200 hover:bg-green-50'
                                }`}
                            >
                                <span className="material-symbols-outlined text-lg">
                                    {isActive ? 'pause_circle' : 'play_circle'}
                                </span>
                                {toggling
                                    ? 'Updating…'
                                    : isActive
                                      ? 'Deactivate'
                                      : 'Reactivate'}
                            </button>
                        )}
                    </div>
                }
            />

            {/* Header Status & Hierarchy Badges */}
            <div className="flex flex-wrap items-center gap-2 mb-5">
                <StatusBadge status={isActive ? 'active' : 'inactive'} />
                <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-[#1A365D] border border-blue-200">
                    {isSubProcess ? 'Sub-Process' : 'Top-Level Process'}
                </span>
                <CriticalityBadge criticality={process.criticality} />
                {process.apqc_code && (
                    <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-mono font-medium bg-gray-100 text-gray-800 border border-gray-200">
                        APQC {process.apqc_code}
                    </span>
                )}
            </div>

            {/* Metadata Summary Card */}
            <div className="bg-white rounded-xl border border-gray-200 p-6 mb-6 space-y-5">
                <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <p className="text-xs font-medium text-gray-500 uppercase tracking-wide">
                            Process Group
                        </p>
                        <p className="text-sm font-semibold text-gray-900 mt-1">
                            {process.process_group
                                ? `${process.process_group.code} — ${process.process_group.name}`
                                : 'Ungrouped'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs font-medium text-gray-500 uppercase tracking-wide">
                            Department
                        </p>
                        <p className="text-sm font-semibold text-gray-900 mt-1">
                            {process.business_unit?.name ?? 'Enterprise / Cross-Departmental'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs font-medium text-gray-500 uppercase tracking-wide">
                            Process Owner
                        </p>
                        <p className="text-sm font-semibold text-gray-900 mt-1">
                            {process.owner?.name ?? '—'}
                        </p>
                        {process.owner?.email && (
                            <p className="text-xs text-gray-500">{process.owner.email}</p>
                        )}
                    </div>
                    <div>
                        <p className="text-xs font-medium text-gray-500 uppercase tracking-wide">
                            {isSubProcess ? 'Parent Process' : 'APQC PCF Code'}
                        </p>
                        <p className="text-sm font-semibold text-gray-900 mt-1">
                            {isSubProcess && process.parent ? (
                                <Link
                                    href={process.parent.url}
                                    className="text-[#1A365D] hover:underline"
                                >
                                    {process.parent.code} — {process.parent.name}
                                </Link>
                            ) : (
                                process.apqc_code ?? '—'
                            )}
                        </p>
                    </div>
                </div>

                {process.description && (
                    <div className="pt-4 border-t border-gray-100">
                        <h2 className="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                            Description
                        </h2>
                        <p className="text-sm text-gray-800 whitespace-pre-line leading-relaxed">
                            {process.description}
                        </p>
                    </div>
                )}

                {((process.key_systems?.length ?? 0) > 0 || (process.third_party_dependencies?.length ?? 0) > 0) && (
                    <div className="pt-4 border-t border-gray-100 grid grid-cols-1 md:grid-cols-2 gap-4">
                        {(process.key_systems?.length ?? 0) > 0 && (
                            <div>
                                <h2 className="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                                    Key Systems &amp; Applications
                                </h2>
                                <div className="flex flex-wrap gap-1.5">
                                    {process.key_systems.map((sys) => (
                                        <span key={sys} className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-50 text-indigo-700 border border-indigo-200">
                                            {sys}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}
                        {(process.third_party_dependencies?.length ?? 0) > 0 && (
                            <div>
                                <h2 className="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5">
                                    Third-Party Dependencies
                                </h2>
                                <div className="flex flex-wrap gap-1.5">
                                    {process.third_party_dependencies.map((tp) => (
                                        <span key={tp} className="px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-50 text-amber-800 border border-amber-200">
                                            {tp}
                                        </span>
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                )}

                <div className="text-xs text-gray-500 pt-3 border-t border-gray-100 flex flex-wrap justify-between gap-2">
                    <span>Version {process.current_version ? `v${process.current_version}` : '—'} · Last updated: {formatDateTime(process.updated_at)}</span>
                    <span>
                        ERM Criticality is qualitative; BCMS critical-service designation is managed
                        in Business Continuity.
                    </span>
                </div>
            </div>

            {/* Tabs */}
            <div className="bg-white rounded-t-xl border border-b-0 border-gray-200">
                <div
                    role="tablist"
                    aria-label="Process detail sections"
                    className="flex gap-8 px-6 border-b border-gray-200 overflow-x-auto"
                >
                    {tabs.map((t, index) => (
                        <button
                            key={t.key}
                            id={`tab-${t.key}`}
                            type="button"
                            role="tab"
                            aria-selected={tab === t.key}
                            aria-controls={`panel-${t.key}`}
                            onClick={() => setTab(t.key)}
                            onKeyDown={(e) => handleTabKeyDown(e, index)}
                            className={`border-b-2 py-4 text-sm whitespace-nowrap transition-colors ${
                                tab === t.key
                                    ? 'border-[#1A365D] text-[#1A365D] font-semibold'
                                    : 'border-transparent text-gray-600 hover:text-[#1A365D]'
                            }`}
                        >
                            {t.label}
                        </button>
                    ))}
                </div>
            </div>

            <div className="bg-white rounded-b-xl border border-t-0 border-gray-200 p-6">
                {/* TAB: Sub-Processes */}
                {tab === 'sub_processes' && !isSubProcess && (
                    <div
                        id="panel-sub_processes"
                        role="tabpanel"
                        aria-labelledby="tab-sub_processes"
                        className="space-y-4"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <p className="text-xs text-gray-600">
                                Level-3 sub-processes operating under <strong>{process.name}</strong>.
                            </p>
                            {can.createSubProcess && addSubProcessUrl && (
                                <Link
                                    href={addSubProcessUrl}
                                    className="btn-secondary text-xs inline-flex items-center gap-1"
                                >
                                    <span className="material-symbols-outlined text-base">add</span>
                                    Add Sub-Process
                                </Link>
                            )}
                        </div>

                        {subProcesses.length === 0 ? (
                            <EmptyState
                                icon="account_tree"
                                title="No sub-processes yet"
                                description="Break this process down into specific sub-processes for granular risk and control mapping."
                                actionLabel={
                                    can.createSubProcess && addSubProcessUrl
                                        ? '+ Add Sub-Process'
                                        : null
                                }
                                actionHref={can.createSubProcess ? addSubProcessUrl : null}
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Code
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Sub-Process Name
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Owner
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Criticality
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Linked Risks
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Status
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {subProcesses.map((sub) => (
                                            <tr key={sub.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                    <Link
                                                        href={sub.url}
                                                        className="text-[#1A365D] hover:underline"
                                                    >
                                                        {sub.code}
                                                    </Link>
                                                    {sub.apqc_code && (
                                                        <span className="block text-[11px] text-gray-500 font-normal">
                                                            APQC {sub.apqc_code}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 font-medium text-gray-900">
                                                    <Link
                                                        href={sub.url}
                                                        className="hover:text-[#1A365D] hover:underline"
                                                    >
                                                        {sub.name}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 text-gray-700">
                                                    {sub.owner_name ?? '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <CriticalityBadge
                                                        criticality={sub.criticality}
                                                    />
                                                </td>
                                                <td className="px-4 py-3 text-right tabular-nums">
                                                    {sub.linked_risks_count ?? 0}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge
                                                        status={
                                                            sub.is_active ? 'active' : 'inactive'
                                                        }
                                                    />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Linked Entities */}
                {tab === 'entities' && (
                    <div
                        id="panel-entities"
                        role="tabpanel"
                        aria-labelledby="tab-entities"
                    >
                        {(linkedCounts.entities_hidden ?? 0) > 0 && (
                            <p className="text-sm text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-4 py-3 mb-4">
                                {linkedCounts.entities_hidden} linked {linkedCounts.entities_hidden === 1 ? 'entity is' : 'entities are'} not listed because {linkedCounts.entities_hidden === 1 ? 'it sits' : 'they sit'} outside what you can view in Scoping.
                            </p>
                        )}
                        {(linkedCounts.entities ?? entities.length) === 0 ? (
                            <EmptyState
                                icon="domain"
                                title="No linked entities"
                                description="Attach this process to one or more entities in Scoping to track entity-level risk coverage."
                            />
                        ) : entities.length === 0 ? null : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Entity Code
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Entity Name
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Type
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Role
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {entities.map((entity) => (
                                            <tr key={entity.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                    <Link
                                                        href={entity.url}
                                                        className="text-[#1A365D] hover:underline"
                                                    >
                                                        {entity.entity_code}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 font-medium text-gray-900">
                                                    <Link
                                                        href={entity.url}
                                                        className="hover:text-[#1A365D] hover:underline"
                                                    >
                                                        {entity.name}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 text-gray-700">
                                                    {entity.entity_type ?? '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {entity.is_primary ? (
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-[#1A365D] border border-blue-200">
                                                            Primary
                                                        </span>
                                                    ) : (
                                                        <span className="text-xs text-gray-500">
                                                            Linked
                                                        </span>
                                                    )}
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Linked Risks */}
                {tab === 'risks' && (
                    <div id="panel-risks" role="tabpanel" aria-labelledby="tab-risks">
                        {(linkedCounts.risks_hidden ?? 0) > 0 && (
                            <p className="text-sm text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-4 py-3 mb-4">
                                {linkedCounts.can_view_risks ? `${linkedCounts.risks_hidden} linked ${linkedCounts.risks_hidden === 1 ? 'risk is' : 'risks are'} not listed: outside the part of the organisation you can view, or beyond the first 200.` : 'You can see how many risks are linked, but not the risks themselves: that needs access to the Risk Register.'}
                            </p>
                        )}
                        {(linkedCounts.risks ?? risks.length) === 0 ? (
                            <EmptyState
                                icon="shield"
                                title="No risks linked to this process"
                                description="Link risks from the Risk Register or Master Risk Library to establish risk coverage for this process."
                            />
                        ) : risks.length === 0 ? null : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Risk Code
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Title
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Category
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Entity
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Owner
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Residual Rating
                                            </th>
                                            <th
                                                scope="col"
                                                className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase"
                                            >
                                                Status
                                            </th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {risks.map((risk) => (
                                            <tr key={risk.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                    <Link
                                                        href={risk.url}
                                                        className="text-[#1A365D] hover:underline"
                                                    >
                                                        {risk.risk_code}
                                                    </Link>
                                                    {risk.library_code && (
                                                        <span className="block text-[11px] font-normal text-gray-500">
                                                            Library: {risk.library_code}
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3 font-medium text-gray-900">
                                                    <Link
                                                        href={risk.url}
                                                        className="hover:text-[#1A365D] hover:underline"
                                                    >
                                                        {risk.title}
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 text-gray-700">
                                                    {risk.category_name ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 text-gray-700">
                                                    {risk.entity_name ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 text-gray-700">
                                                    {risk.owner_name ?? '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    {risk.residual_rating ? (
                                                        <RatingBadge rating={risk.residual_rating} />
                                                    ) : (
                                                        <span className="text-xs text-gray-400">
                                                            Not assessed
                                                        </span>
                                                    )}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <StatusBadge status={risk.status} />
                                                </td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Activities */}
                {tab === 'activities' && (
                    <div id="panel-activities" role="tabpanel" aria-labelledby="tab-activities">
                        {activities.length === 0 ? (
                            <EmptyState
                                icon="checklist"
                                title="No activities defined"
                                description="Break this process into sequential activities to map risks and controls at step level."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Code</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Activity</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Owner</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Systems</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {activities.map((a) => (
                                            <tr key={a.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold text-[#1A365D]">{a.code}</td>
                                                <td className="px-4 py-3 font-medium text-gray-900">{a.name}</td>
                                                <td className="px-4 py-3 text-gray-700">{a.owner_name ?? '—'}</td>
                                                <td className="px-4 py-3 text-gray-700">{a.systems_used ?? '—'}</td>
                                                <td className="px-4 py-3"><StatusBadge status={a.status} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Controls */}
                {tab === 'controls' && (
                    <div id="panel-controls" role="tabpanel" aria-labelledby="tab-controls">
                        {controls.length === 0 ? (
                            <EmptyState
                                icon="verified_user"
                                title="No controls mapped"
                                description="Controls linked to this process will appear here."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Code</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Control</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Type</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Effectiveness</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {controls.map((c) => (
                                            <tr key={c.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                    <Link href={c.url} className="text-[#1A365D] hover:underline">{c.control_code}</Link>
                                                </td>
                                                <td className="px-4 py-3 font-medium text-gray-900">{c.name}</td>
                                                <td className="px-4 py-3 text-gray-700 capitalize">{c.control_type ?? '—'}</td>
                                                <td className="px-4 py-3 text-gray-700 capitalize">{c.effectiveness_rating ?? '—'}</td>
                                                <td className="px-4 py-3"><StatusBadge status={c.status} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: KRIs */}
                {tab === 'kris' && (
                    <div id="panel-kris" role="tabpanel" aria-labelledby="tab-kris">
                        {kris.length === 0 ? (
                            <EmptyState
                                icon="monitoring"
                                title="No KRIs mapped"
                                description="Key Risk Indicators monitoring this process will appear here."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Code</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Indicator</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Current Value</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Owner</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {kris.map((k) => (
                                            <tr key={k.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                    <Link href={k.url} className="text-[#1A365D] hover:underline">{k.kri_code}</Link>
                                                </td>
                                                <td className="px-4 py-3 font-medium text-gray-900">{k.name}</td>
                                                <td className="px-4 py-3 text-gray-700 tabular-nums">{k.current_value ?? '—'}</td>
                                                <td className="px-4 py-3 text-gray-700">{k.owner_name ?? '—'}</td>
                                                <td className="px-4 py-3"><StatusBadge status={k.current_status} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: RCSA */}
                {tab === 'rcsa' && (
                    <div id="panel-rcsa" role="tabpanel" aria-labelledby="tab-rcsa">
                        {rcsaAssessments.length > 0 && (
                            <div className="mb-4 overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Cycle</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Assignee</th>
                                            <th className="px-4 py-3 text-right text-xs font-semibold text-gray-600 uppercase">Lines</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {rcsaAssessments.map((a) => (
                                            <tr key={a.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-medium">
                                                    <Link href={a.url} className="text-[#1A365D] hover:underline">{a.cycle_name ?? `Assessment #${a.id}`}</Link>
                                                </td>
                                                <td className="px-4 py-3 text-gray-700">{a.assignee_name ?? '—'}</td>
                                                <td className="px-4 py-3 text-right tabular-nums">{a.lines_count}</td>
                                                <td className="px-4 py-3"><StatusBadge status={a.status} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                        {rcsaRisks.length === 0 && rcsaAssessments.length === 0 ? (
                            <EmptyState
                                icon="fact_check"
                                title="No RCSA records"
                                description="RCSA assessments and universe risks linked to this process will appear here."
                            />
                        ) : rcsaRisks.length > 0 ? (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Risk No</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Potential Risk</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Category</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {rcsaRisks.map((r) => (
                                            <tr key={r.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold text-[#1A365D]">{r.risk_no}</td>
                                                <td className="px-4 py-3 font-medium text-gray-900">{r.potential_risk}</td>
                                                <td className="px-4 py-3 text-gray-700">{r.risk_category ?? '—'}</td>
                                                <td className="px-4 py-3"><StatusBadge status={r.status} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        ) : null}
                    </div>
                )}

                {/* TAB: Issues */}
                {tab === 'issues' && (
                    <div id="panel-issues" role="tabpanel" aria-labelledby="tab-issues">
                        {issues.length === 0 ? (
                            <EmptyState
                                icon="bug_report"
                                title="No issues linked to this process"
                                description="Issues raised against this process or its risks will appear here."
                            />
                        ) : (
                            <div className="overflow-x-auto">
                                <table className="min-w-full divide-y divide-gray-200 text-sm">
                                    <thead className="bg-gray-50">
                                        <tr>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Reference</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Title</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Priority</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Owner</th>
                                            <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y divide-gray-100">
                                        {issues.map((i) => (
                                            <tr key={i.id} className="hover:bg-gray-50">
                                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                    <Link href={i.url} className="text-[#1A365D] hover:underline">{i.issue_reference}</Link>
                                                </td>
                                                <td className="px-4 py-3 font-medium text-gray-900">{i.title}</td>
                                                <td className="px-4 py-3 text-gray-700 capitalize">{i.priority ?? '—'}</td>
                                                <td className="px-4 py-3 text-gray-700">{i.owner_name ?? '—'}</td>
                                                <td className="px-4 py-3"><StatusBadge status={i.status} /></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Unified Risk Events (Losses, Near Misses, Incidents) */}
                {tab === 'events' && (
                    <div id="panel-events" role="tabpanel" aria-labelledby="tab-events">
                        {riskEvents.length === 0 ? (
                            <EmptyState
                                icon="warning"
                                title="No risk events linked to this process"
                                description="Operational loss events, near misses, and incidents linked to this process or its risks will appear here."
                            />
                        ) : (
                            <div className="space-y-4">
                                <div className="flex flex-wrap items-center gap-3 text-xs">
                                    <span className="px-2.5 py-1 rounded-full bg-red-50 text-red-700 border border-red-200 font-medium">
                                        Loss Events: {riskEventsSummary.loss_events ?? 0}
                                    </span>
                                    <span className="px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 border border-blue-200 font-medium">
                                        Near Misses: {riskEventsSummary.near_misses ?? 0}
                                    </span>
                                    <span className="px-2.5 py-1 rounded-full bg-amber-50 text-amber-800 border border-amber-200 font-medium">
                                        Incidents: {riskEventsSummary.incidents ?? 0}
                                    </span>
                                </div>
                                <div className="overflow-x-auto">
                                    <table className="min-w-full divide-y divide-gray-200 text-sm">
                                        <thead className="bg-gray-50">
                                            <tr>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Type</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Reference</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Title</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Severity</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Occurred</th>
                                                <th className="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
                                            </tr>
                                        </thead>
                                        <tbody className="divide-y divide-gray-100">
                                            {riskEvents.map((ev) => (
                                                <tr key={`${ev.kind}-${ev.id}`} className="hover:bg-gray-50">
                                                    <td className="px-4 py-3">
                                                        <span className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-gray-100 text-gray-700 capitalize">
                                                            {String(ev.kind ?? '').replace(/_/g, ' ')}
                                                        </span>
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-xs font-semibold">
                                                        <Link href={ev.url} className="text-[#1A365D] hover:underline">
                                                            {ev.reference}
                                                        </Link>
                                                    </td>
                                                    <td className="px-4 py-3 font-medium text-gray-900">
                                                        <Link href={ev.url} className="hover:text-[#1A365D] hover:underline">
                                                            {ev.title}
                                                        </Link>
                                                    </td>
                                                    <td className="px-4 py-3 text-gray-700 capitalize">{ev.severity ?? '—'}</td>
                                                    <td className="px-4 py-3 text-gray-700 tabular-nums">{ev.occurred_on ?? '—'}</td>
                                                    <td className="px-4 py-3">
                                                        <StatusBadge status={ev.status} />
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Version History */}
                {tab === 'versions' && (
                    <div id="panel-versions" role="tabpanel" aria-labelledby="tab-versions">
                        {versions.length === 0 ? (
                            <EmptyState
                                icon="history"
                                title="No version snapshots recorded yet"
                                description="Updating this process's description, ownership, scope, or dependencies will automatically record an immutable version snapshot."
                            />
                        ) : (
                            <div className="divide-y divide-gray-100">
                                {versions.map((ver) => (
                                    <div key={ver.id} className="py-3.5 flex flex-wrap items-start justify-between gap-3">
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <span className="px-2 py-0.5 rounded text-xs font-semibold bg-[#1A365D]/10 text-[#1A365D]">
                                                    v{ver.version_number}
                                                </span>
                                                <p className="text-sm font-semibold text-gray-900">
                                                    {ver.change_summary || 'Process revision'}
                                                </p>
                                            </div>
                                            {(ver.changed_fields?.length ?? 0) > 0 && (
                                                <p className="text-xs text-gray-500 mt-1">
                                                    Changed fields: {ver.changed_fields.join(', ')}
                                                </p>
                                            )}
                                            <p className="text-xs text-gray-500 mt-0.5">
                                                By {ver.author_name}
                                            </p>
                                        </div>
                                        <span className="text-xs text-gray-500 tabular-nums">
                                            {formatDateTime(ver.effective_from)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Governed Risk Suggestions (Phase I) */}
                {tab === 'suggestions' && (
                    <div id="panel-suggestions" role="tabpanel" aria-labelledby="tab-suggestions" className="space-y-4">
                        <div className="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-900">
                            <span className="font-semibold">Human Review Required:</span>{' '}
                            {recommendations?.governance_notice || 'Suggestions only — authorised users must review and accept before linking to this process.'}
                        </div>

                        {(recommendations?.suggestions ?? []).length === 0 ? (
                            <EmptyState
                                icon="sparkles"
                                title="No additional risk suggestions"
                                description="No unlinked Risk Library or Central Risk Register entries currently match this process description and activities."
                            />
                        ) : (
                            <div className="divide-y divide-gray-100">
                                {recommendations.suggestions.map((s) => (
                                    <div key={s.suggestion_key} className="py-3.5 flex flex-wrap items-start justify-between gap-4">
                                        <div className="min-w-0 flex-1">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <span className="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200">
                                                    Suggestion
                                                </span>
                                                <span className="text-xs text-gray-500">{s.source_label}</span>
                                                {s.category_name && (
                                                    <span className="text-xs text-gray-500">· {s.category_name}</span>
                                                )}
                                                {s.status !== 'pending' && (
                                                    <span className={`inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold ${
                                                        s.status === 'accepted'
                                                            ? 'bg-green-50 text-green-700 border border-green-200'
                                                            : 'bg-gray-100 text-gray-600 border border-gray-200'
                                                    }`}>
                                                        {s.status === 'accepted' ? 'Accepted' : 'Rejected'}
                                                        {s.decided_by ? ` by ${s.decided_by}` : ''}
                                                    </span>
                                                )}
                                            </div>
                                            <p className="text-sm font-semibold text-gray-900 mt-1">{s.title}</p>
                                            {s.description && (
                                                <p className="text-xs text-gray-600 mt-0.5">{s.description}</p>
                                            )}
                                            {Array.isArray(s.matched_terms) && s.matched_terms.length > 0 && (
                                                <p className="text-[11px] text-gray-500 mt-1">
                                                    Matched terms: {s.matched_terms.join(', ')}
                                                </p>
                                            )}
                                        </div>
                                        {can.update && s.status === 'pending' && (
                                            <div className="flex items-center gap-2 shrink-0">
                                                <button
                                                    type="button"
                                                    disabled={decidingKey === s.suggestion_key}
                                                    onClick={() => handleDecideSuggestion(s, 'accepted')}
                                                    className="px-3 py-1.5 rounded-lg text-xs font-semibold bg-[#1A365D] text-white hover:bg-[#13294B] disabled:opacity-50"
                                                >
                                                    {s.target_id ? 'Accept & Link Risk' : 'Accept Suggestion'}
                                                </button>
                                                <button
                                                    type="button"
                                                    disabled={decidingKey === s.suggestion_key}
                                                    onClick={() => handleDecideSuggestion(s, 'rejected')}
                                                    className="px-3 py-1.5 rounded-lg text-xs font-medium bg-white text-gray-700 border border-gray-300 hover:bg-gray-50 disabled:opacity-50"
                                                >
                                                    Reject
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {/* TAB: Audit Trail */}
                {tab === 'audit' && (
                    <div id="panel-audit" role="tabpanel" aria-labelledby="tab-audit">
                        {auditTrail.length === 0 ? (
                            <EmptyState
                                icon="history"
                                title="No audit events recorded"
                                description="Changes to this process will appear here automatically."
                            />
                        ) : (
                            <div className="divide-y divide-gray-100">
                                {auditTrail.map((entry) => (
                                    <div
                                        key={entry.id}
                                        className="py-3.5 flex flex-wrap items-start justify-between gap-3"
                                    >
                                        <div>
                                            <p className="text-sm font-semibold text-gray-900">
                                                {humaniseAction(entry.action_type)}
                                            </p>
                                            {entry.summary && (
                                                <p className="text-xs text-gray-600 mt-0.5">
                                                    {entry.summary}
                                                </p>
                                            )}
                                            <p className="text-xs text-gray-500 mt-0.5">
                                                By {entry.actor_name}
                                            </p>
                                        </div>
                                        <span className="text-xs text-gray-500 tabular-nums">
                                            {formatDateTime(entry.created_at)}
                                        </span>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>
                )}
            </div>
        </AuthenticatedLayout>
    );
}
