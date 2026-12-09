import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Index({ summary, byAnalyst = {}, requests = [] }) {
    return (
        <AppLayout>
            <Head title="PRA Risk-Team Workload & SLA" />

            <div className="space-y-6">
                <PageHeader title="PRA Risk-Team Workload & SLA" subtitle="Real-time pending requests, analyst workload, and SLA overdue flags." />

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <p className="text-xs text-slate-500">Total Pending</p>
                        <p className="mt-1 text-2xl font-bold text-slate-900">{summary?.total_pending ?? 0}</p>
                    </div>
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <p className="text-xs text-slate-500">Overdue (SLA Breached)</p>
                        <p className="mt-1 text-2xl font-bold text-red-600">{summary?.overdue ?? 0}</p>
                    </div>
                    <div className="rounded-lg border border-slate-200 bg-white p-4">
                        <p className="text-xs text-slate-500">Paused for Clarification</p>
                        <p className="mt-1 text-2xl font-bold text-amber-600">{summary?.paused_for_clarification ?? 0}</p>
                    </div>
                </div>

                <div className="rounded-lg border border-slate-200 bg-white p-5">
                    <h2 className="text-sm font-semibold text-slate-800">Workload by Analyst</h2>
                    <div className="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {Object.entries(byAnalyst).map(([name, count]) => (
                            <div key={name} className="rounded border border-slate-200 p-3 text-sm">
                                <p className="font-medium text-slate-700">{name}</p>
                                <p className="text-lg font-bold text-slate-900">{count}</p>
                            </div>
                        ))}
                    </div>
                </div>

                <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <thead className="bg-slate-50">
                            <tr>
                                <th className="px-4 py-3 text-left font-medium text-slate-600">Reference</th>
                                <th className="px-4 py-3 text-left font-medium text-slate-600">Title</th>
                                <th className="px-4 py-3 text-left font-medium text-slate-600">Status</th>
                                <th className="px-4 py-3 text-left font-medium text-slate-600">Age (Days)</th>
                                <th className="px-4 py-3 text-left font-medium text-slate-600">SLA Flag</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200">
                            {requests.map((r) => (
                                <tr key={r.uuid}>
                                    <td className="px-4 py-3 font-mono text-xs">
                                        <Link href={route('pra.review.show', r.uuid)} className="text-indigo-600 hover:underline">
                                            {r.reference_code}
                                        </Link>
                                    </td>
                                    <td className="px-4 py-3 font-medium">{r.title}</td>
                                    <td className="px-4 py-3">{r.status}</td>
                                    <td className="px-4 py-3">{r.age_days}</td>
                                    <td className="px-4 py-3">
                                        {r.is_overdue ? (
                                            <span className="inline-flex rounded-full bg-red-100 px-2 py-0.5 text-xs font-semibold text-red-700">Overdue</span>
                                        ) : (
                                            <span className="inline-flex rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-medium text-emerald-700">On Track</span>
                                        )}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </div>
        </AppLayout>
    );
}
