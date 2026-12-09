import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

const TABS = [
    { key: 'overview', label: 'Overview' },
    { key: 'trends', label: 'Trends' },
    { key: 'sla', label: 'SLA & Ageing' },
    { key: 'returns', label: 'Returns & Reasons' },
    { key: 'analysts', label: 'Analysts', requiresAnalysts: true },
];

export default function Index({ dashboard, filters = {}, departments = [], periods = [] }) {
    const [activeTab, setActiveTab] = useState('overview');

    const metrics = dashboard?.metrics ?? {};
    const distribution = dashboard?.ratingDistribution ?? {};
    const overrides = dashboard?.aiOverrides ?? {};
    const bottlenecks = dashboard?.bottlenecks ?? [];
    const trends = dashboard?.trends ?? {};
    const sla = dashboard?.sla ?? {};
    const ageing = dashboard?.ageing ?? {};
    const returns = dashboard?.returns ?? {};
    const analysts = dashboard?.analysts ?? null;

    const visibleTabs = TABS.filter((t) => !t.requiresAnalysts || analysts !== null);

    const updateFilter = (key, value) => {
        router.get(route('pra.analytics.index'), { ...filters, [key]: value || undefined }, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="PRA Analytics & Governance" />
            <div className="space-y-6">
                <PageHeader
                    title="PRA Analytics & Governance"
                    subtitle={`Scope: ${dashboard?.scope === 'enterprise' ? 'Enterprise-Wide' : 'Department Only'}`}
                    actions={
                        <div className="flex flex-wrap items-center gap-2">
                            <a
                                href={route('risk.reports.custom', filters?.period ? { period: filters.period } : {})}
                                className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                Custom Report
                            </a>
                            <a
                                href={route('risk.grids.export', { grid: 'pra_requests', format: 'xlsx' })}
                                className="rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
                            >
                                Export PRA Grid (Excel)
                            </a>
                            <a
                                href={route('pra.analytics.board-pack', filters)}
                                className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500"
                            >
                                Export Board Pipeline Pack (PDF)
                            </a>
                        </div>
                    }
                />

                <div className="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white p-4">
                    {periods.length > 0 && (
                        <select
                            value={filters?.period ?? ''}
                            onChange={(e) => updateFilter('period', e.target.value)}
                            aria-label="Filter by reporting period"
                            className="rounded border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">All periods</option>
                            {periods.map((p) => (
                                <option key={p.id} value={p.id}>{p.name}</option>
                            ))}
                        </select>
                    )}

                    {dashboard?.scope === 'enterprise' && (
                        <select
                            value={filters?.business_unit_id ?? ''}
                            onChange={(e) => updateFilter('business_unit_id', e.target.value)}
                            aria-label="Filter by department"
                            className="rounded border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="">All departments</option>
                            {departments.map((d) => (
                                <option key={d.id} value={d.id}>{d.name}</option>
                            ))}
                        </select>
                    )}
                </div>

                <div className="border-b border-slate-200">
                    <nav className="-mb-px flex flex-wrap gap-4" aria-label="Analytics sections">
                        {visibleTabs.map((tab) => (
                            <button
                                key={tab.key}
                                type="button"
                                onClick={() => setActiveTab(tab.key)}
                                className={`border-b-2 px-1 pb-3 text-sm font-medium ${
                                    activeTab === tab.key
                                        ? 'border-indigo-600 text-indigo-600'
                                        : 'border-transparent text-slate-500 hover:border-slate-300 hover:text-slate-700'
                                }`}
                            >
                                {tab.label}
                            </button>
                        ))}
                    </nav>
                </div>

                {activeTab === 'overview' && (
                    <>
                        <div className="grid grid-cols-2 gap-4 sm:grid-cols-5">
                            <div className="rounded-lg border border-slate-200 bg-white p-4">
                                <p className="text-xs text-slate-500">Submitted</p>
                                <p className="mt-1 text-2xl font-bold">{metrics.submitted_count ?? 0}</p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-white p-4">
                                <p className="text-xs text-slate-500">In Progress</p>
                                <p className="mt-1 text-2xl font-bold">{metrics.in_progress_count ?? 0}</p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-white p-4">
                                <p className="text-xs text-slate-500">Completed</p>
                                <p className="mt-1 text-2xl font-bold">{metrics.completed_count ?? 0}</p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-white p-4">
                                <p className="text-xs text-slate-500">Avg Turnaround</p>
                                <p className="mt-1 text-2xl font-bold">
                                    {metrics.avg_turnaround_hours !== null && metrics.avg_turnaround_hours !== undefined
                                        ? `${metrics.avg_turnaround_hours}h`
                                        : 'Not assessed'}
                                </p>
                            </div>
                            <div className="rounded-lg border border-slate-200 bg-white p-4">
                                <p className="text-xs text-slate-500">SLA Breaches</p>
                                <p className="mt-1 text-2xl font-bold text-red-600">{metrics.sla_breaches ?? 0}</p>
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                            <section className="rounded-lg border border-slate-200 bg-white p-5">
                                <h2 className="text-sm font-semibold text-slate-900">Risk Rating Distribution</h2>
                                <div className="mt-3 grid grid-cols-4 gap-2 text-center text-sm">
                                    {Object.entries(distribution).map(([rating, count]) => (
                                        <div key={rating} className="rounded border border-slate-200 p-3">
                                            <p className="text-xs text-slate-500">{rating}</p>
                                            <p className="text-lg font-bold">{count}</p>
                                        </div>
                                    ))}
                                </div>
                            </section>

                            <section className="rounded-lg border border-slate-200 bg-white p-5">
                                <h2 className="text-sm font-semibold text-slate-900">AI Usage &amp; Override Tracking</h2>
                                <div className="mt-3 grid grid-cols-4 gap-2 text-center text-sm">
                                    <div className="rounded border border-slate-200 p-3">
                                        <p className="text-xs text-slate-500">AI Drafts</p>
                                        <p className="text-lg font-bold">{overrides.total_ai_drafts ?? 0}</p>
                                    </div>
                                    <div className="rounded border border-slate-200 p-3">
                                        <p className="text-xs text-slate-500">Overridden</p>
                                        <p className="text-lg font-bold">{overrides.overridden ?? 0}</p>
                                    </div>
                                    <div className="rounded border border-slate-200 p-3">
                                        <p className="text-xs text-slate-500">Upgraded</p>
                                        <p className="text-lg font-bold text-amber-600">{overrides.upgraded ?? 0}</p>
                                    </div>
                                    <div className="rounded border border-slate-200 p-3">
                                        <p className="text-xs text-slate-500">Downgraded</p>
                                        <p className="text-lg font-bold text-emerald-600">{overrides.downgraded ?? 0}</p>
                                    </div>
                                </div>
                            </section>
                        </div>
                    </>
                )}

                {activeTab === 'trends' && (
                    <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                        <section className="rounded-lg border border-slate-200 bg-white p-5">
                            <h2 className="text-sm font-semibold text-slate-900">By Department</h2>
                            <ul className="mt-3 divide-y divide-slate-200 text-sm">
                                {Object.entries(trends.by_department ?? {}).map(([dept, count]) => (
                                    <li key={dept} className="flex justify-between py-2">
                                        <span>{dept}</span>
                                        <span className="font-semibold">{count}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                        <section className="rounded-lg border border-slate-200 bg-white p-5">
                            <h2 className="text-sm font-semibold text-slate-900">By Category</h2>
                            <ul className="mt-3 divide-y divide-slate-200 text-sm">
                                {Object.entries(trends.by_category ?? {}).map(([cat, count]) => (
                                    <li key={cat} className="flex justify-between py-2">
                                        <span>{cat}</span>
                                        <span className="font-semibold">{count}</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </div>
                )}

                {activeTab === 'sla' && (
                    <div className="space-y-6">
                        <section className="rounded-lg border border-slate-200 bg-white p-5">
                            <h2 className="text-sm font-semibold text-slate-900">SLA Performance &amp; Open Ageing</h2>
                            <p className="mt-1 text-xs text-slate-600">
                                In scope: {sla.in_scope ?? 0} · Breached: {sla.breached ?? 0} ({sla.breach_rate_pct ?? 0}%)
                            </p>
                            <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-5">
                                {Object.entries(ageing).map(([bucket, count]) => (
                                    <div key={bucket} className="rounded border border-slate-200 p-3 text-center">
                                        <p className="text-xs text-slate-500">{bucket} days</p>
                                        <p className="text-lg font-bold">{count}</p>
                                    </div>
                                ))}
                            </div>
                        </section>

                        <section className="rounded-lg border border-slate-200 bg-white p-5">
                            <h2 className="text-sm font-semibold text-slate-900">Stage Bottlenecks (Average Elapsed Time)</h2>
                            <ul className="mt-3 divide-y divide-slate-200 text-sm">
                                {bottlenecks.map((b) => (
                                    <li key={b.stage} className="flex justify-between py-2">
                                        <span className="font-medium">{b.stage}</span>
                                        <span>{b.avg_elapsed_seconds}s avg ({b.transitions} transitions)</span>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </div>
                )}

                {activeTab === 'returns' && (
                    <section className="rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-900">Returns, Clarifications &amp; Withdrawals</h2>
                        <pre className="mt-3 overflow-x-auto rounded bg-slate-50 p-3 text-xs text-slate-700">
                            {JSON.stringify(returns, null, 2)}
                        </pre>
                    </section>
                )}

                {activeTab === 'analysts' && analysts !== null && (
                    <section className="rounded-lg border border-slate-200 bg-white p-5">
                        <h2 className="text-sm font-semibold text-slate-900">Per-Analyst Performance</h2>
                        <pre className="mt-3 overflow-x-auto rounded bg-slate-50 p-3 text-xs text-slate-700">
                            {JSON.stringify(analysts, null, 2)}
                        </pre>
                    </section>
                )}
            </div>
        </AppLayout>
    );
}
