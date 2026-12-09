import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@thirdline/ui/Components/EmptyState';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Index({ requests, filters, departments, urgencies }) {
    const [status, setStatus] = useState(filters?.status ?? '');
    const [departmentId, setDepartmentId] = useState(filters?.business_unit_id ?? '');
    const [urgency, setUrgency] = useState(filters?.urgency ?? '');

    const apply = (overrides = {}) => {
        router.get(
            route('pra.queue.index'),
            { status, business_unit_id: departmentId, urgency, ...overrides },
            { preserveState: true, replace: true }
        );
    };

    const rows = requests?.data ?? [];

    return (
        <AppLayout>
            <Head title="PRA Analyst Intake Queue" />
            <div className="space-y-6">
                <PageHeader title="PRA Analyst Intake Queue" subtitle="Claim, filter, and review submitted risk assessment requests." />

                <div className="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-3">
                    <select
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value);
                            apply({ status: e.target.value });
                        }}
                        aria-label="Filter by status"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All active statuses</option>
                        <option value="submitted">Submitted</option>
                        <option value="in_review">In Review</option>
                        <option value="pending_requester_input">Pending Requester Input</option>
                    </select>
                    <select
                        value={departmentId}
                        onChange={(e) => {
                            setDepartmentId(e.target.value);
                            apply({ business_unit_id: e.target.value });
                        }}
                        aria-label="Filter by department"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All departments</option>
                        {(departments ?? []).map((d) => (
                            <option key={d.id} value={d.id}>{d.name}</option>
                        ))}
                    </select>
                    <select
                        value={urgency}
                        onChange={(e) => {
                            setUrgency(e.target.value);
                            apply({ urgency: e.target.value });
                        }}
                        aria-label="Filter by urgency"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All urgencies</option>
                        {Object.entries(urgencies ?? {}).map(([val, label]) => (
                            <option key={val} value={val}>{label}</option>
                        ))}
                    </select>
                </div>

                {rows.length === 0 ? (
                    <EmptyState title="Queue is empty" description="No active PRA requests match the current filters." />
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                        <table className="min-w-full divide-y divide-slate-200 text-sm">
                            <thead className="bg-slate-50">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Reference</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Title</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Department</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Status</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Assigned</th>
                                    <th className="px-4 py-3 text-right font-medium text-slate-600">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200">
                                {rows.map((item) => (
                                    <tr key={item.uuid}>
                                        <td className="px-4 py-3 font-mono text-xs">{item.reference_code}</td>
                                        <td className="px-4 py-3 font-medium text-slate-900">{item.title}</td>
                                        <td className="px-4 py-3">{item.business_unit?.name ?? item.department_name ?? '—'}</td>
                                        <td className="px-4 py-3">{item.status}</td>
                                        <td className="px-4 py-3">
                                            {(item.analysts ?? []).map((a) => a.analyst?.name).filter(Boolean).join(', ') || 'Unassigned'}
                                        </td>
                                        <td className="space-x-2 px-4 py-3 text-right">
                                            <button
                                                type="button"
                                                onClick={() => router.post(route('pra.queue.claim', item.uuid))}
                                                className="text-xs font-medium text-indigo-600 hover:underline"
                                            >
                                                Claim
                                            </button>
                                            <Link href={route('pra.review.show', item.uuid)} className="text-xs font-medium text-slate-700 hover:underline">
                                                Open Review
                                            </Link>
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
