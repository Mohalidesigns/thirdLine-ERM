import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import EmptyState from '@thirdline/ui/Components/EmptyState';
import PageHeader from '@thirdline/ui/Components/PageHeader';

const STATUS_BADGES = {
    draft: 'bg-slate-100 text-slate-700',
    submitted: 'bg-blue-100 text-blue-800',
    withdrawn: 'bg-gray-100 text-gray-600',
    in_review: 'bg-amber-100 text-amber-800',
    pending_requester_input: 'bg-orange-100 text-orange-800',
    approved: 'bg-emerald-100 text-emerald-800',
    published: 'bg-emerald-100 text-emerald-900',
};

export default function Index({ requests, filters, departments, requestTypes, urgencies }) {
    const [search, setSearch] = useState(filters?.search ?? '');
    const [status, setStatus] = useState(filters?.status ?? '');
    const [requestType, setRequestType] = useState(filters?.request_type ?? '');
    const [departmentId, setDepartmentId] = useState(filters?.business_unit_id ?? '');

    const applyFilters = (overrides = {}) => {
        router.get(
            route('pra.requests.index'),
            {
                search,
                status,
                request_type: requestType,
                business_unit_id: departmentId,
                ...overrides,
            },
            { preserveState: true, replace: true }
        );
    };

    const rows = requests?.data ?? [];

    return (
        <AppLayout>
            <Head title="Product & Project Risk Assessments" />

            <div className="space-y-6">
                <PageHeader
                    title="Product & Project Risk Assessments"
                    subtitle="Submit and track risk assessments for new products, process changes, and system enhancements."
                    actions={
                        <Link
                            href={route('pra.requests.create')}
                            className="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-indigo-500"
                        >
                            New Risk Assessment Request
                        </Link>
                    }
                />

                <div className="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-4">
                    <input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        onKeyDown={(e) => e.key === 'Enter' && applyFilters()}
                        placeholder="Search reference or title..."
                        aria-label="Search requests"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    />
                    <select
                        value={status}
                        onChange={(e) => {
                            setStatus(e.target.value);
                            applyFilters({ status: e.target.value });
                        }}
                        aria-label="Filter by status"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All statuses</option>
                        <option value="draft">Draft</option>
                        <option value="submitted">Submitted</option>
                        <option value="in_review">In Review</option>
                        <option value="pending_requester_input">Pending Requester Input</option>
                        <option value="withdrawn">Withdrawn</option>
                        <option value="published">Published</option>
                    </select>
                    <select
                        value={requestType}
                        onChange={(e) => {
                            setRequestType(e.target.value);
                            applyFilters({ request_type: e.target.value });
                        }}
                        aria-label="Filter by request type"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All types</option>
                        {Object.entries(requestTypes ?? {}).map(([val, label]) => (
                            <option key={val} value={val}>{label}</option>
                        ))}
                    </select>
                    <select
                        value={departmentId}
                        onChange={(e) => {
                            setDepartmentId(e.target.value);
                            applyFilters({ business_unit_id: e.target.value });
                        }}
                        aria-label="Filter by department"
                        className="rounded-md border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">All departments</option>
                        {(departments ?? []).map((dept) => (
                            <option key={dept.id} value={dept.id}>{dept.name}</option>
                        ))}
                    </select>
                </div>

                {rows.length === 0 ? (
                    <EmptyState
                        title="No risk assessment requests yet"
                        description="Start a new product, process change, or system enhancement risk assessment."
                        action={
                            <Link
                                href={route('pra.requests.create')}
                                className="inline-flex items-center rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white"
                            >
                                New Risk Assessment Request
                            </Link>
                        }
                    />
                ) : (
                    <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                        <table className="min-w-full divide-y divide-slate-200 text-sm">
                            <thead className="bg-slate-50">
                                <tr>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Reference</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Title</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Type</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Department</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Urgency</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">Status</th>
                                    <th className="px-4 py-3 text-left font-medium text-slate-600">SLA Due</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-200">
                                {rows.map((item) => (
                                    <tr key={item.uuid} className="hover:bg-slate-50">
                                        <td className="px-4 py-3 font-mono text-xs text-slate-700">
                                            <Link href={route('pra.requests.show', item.uuid)} className="text-indigo-600 hover:underline">
                                                {item.reference_code}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3 font-medium text-slate-900">
                                            <Link href={route('pra.requests.show', item.uuid)} className="hover:underline">
                                                {item.title}
                                            </Link>
                                        </td>
                                        <td className="px-4 py-3 text-slate-600">{requestTypes?.[item.request_type] ?? item.request_type}</td>
                                        <td className="px-4 py-3 text-slate-600">{item.business_unit?.name ?? item.department_name ?? '—'}</td>
                                        <td className="px-4 py-3 text-slate-600">{urgencies?.[item.urgency] ?? item.urgency}</td>
                                        <td className="px-4 py-3">
                                            <span className={`inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ${STATUS_BADGES[item.status] ?? 'bg-slate-100 text-slate-700'}`}>
                                                {item.status}
                                            </span>
                                        </td>
                                        <td className="px-4 py-3 text-slate-600">
                                            {item.sla_due_at ? new Date(item.sla_due_at).toLocaleDateString() : '—'}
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
