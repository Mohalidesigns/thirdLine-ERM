import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function RoutingRules({ rules = [], departments = [], analysts = [], requestTypes = {} }) {
    const { data, setData, post, processing, reset } = useForm({
        name: '',
        request_type: '',
        business_unit_id: '',
        assignee_user_id: '',
        priority: 100,
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('pra.admin.routing-rules.store'), {
            onSuccess: () => reset('name'),
        });
    };

    return (
        <AppLayout>
            <Head title="PRA Admin — Auto-Routing Rules" />

            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="PRA Admin: Auto-Routing Rules" subtitle="Assign submitted requests automatically by category and department." />

                <form onSubmit={submit} className="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-5">
                    <input
                        type="text"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Rule Name"
                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                    />
                    <select
                        value={data.request_type}
                        onChange={(e) => setData('request_type', e.target.value)}
                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">Any type</option>
                        {Object.entries(requestTypes).map(([val, label]) => (
                            <option key={val} value={val}>{label}</option>
                        ))}
                    </select>
                    <select
                        value={data.business_unit_id}
                        onChange={(e) => setData('business_unit_id', e.target.value)}
                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">Any department</option>
                        {departments.map((d) => (
                            <option key={d.id} value={d.id}>{d.name}</option>
                        ))}
                    </select>
                    <select
                        value={data.assignee_user_id}
                        onChange={(e) => setData('assignee_user_id', e.target.value)}
                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="">Select analyst...</option>
                        {analysts.map((a) => (
                            <option key={a.id} value={a.id}>{a.name}</option>
                        ))}
                    </select>
                    <button
                        type="submit"
                        disabled={processing}
                        className="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white"
                    >
                        Add Rule
                    </button>
                </form>

                <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <thead className="bg-slate-50">
                            <tr>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Rule</th>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Type</th>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Department</th>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Analyst</th>
                                <th className="px-4 py-2 text-right font-medium text-slate-600">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200">
                            {rules.map((r) => (
                                <tr key={r.id}>
                                    <td className="px-4 py-2 font-medium">{r.name}</td>
                                    <td className="px-4 py-2">{r.request_type ?? 'Any'}</td>
                                    <td className="px-4 py-2">{r.business_unit?.name ?? 'Any'}</td>
                                    <td className="px-4 py-2">{r.assignee_user?.name ?? r.assignee_role ?? '—'}</td>
                                    <td className="px-4 py-2 text-right">
                                        <button
                                            type="button"
                                            onClick={() => router.delete(route('pra.admin.routing-rules.destroy', r.id))}
                                            className="text-xs text-red-600 hover:underline"
                                        >
                                            Delete
                                        </button>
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
