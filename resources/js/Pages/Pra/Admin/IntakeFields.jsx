import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function IntakeFields({ fields = [], aiDataHandling = null }) {
    const { data, setData, post, processing, reset, errors } = useForm({
        code: '',
        label: '',
        data_type: 'text',
        is_required: false,
        sort_order: fields.length + 1,
    });

    const submit = (e) => {
        e.preventDefault();
        post(route('pra.admin.intake-fields.store'), {
            onSuccess: () => reset('code', 'label'),
        });
    };

    return (
        <AppLayout>
            <Head title="PRA Admin — Intake Form Fields" />

            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="PRA Admin: Intake Form Fields" subtitle="Configure additional intake fields and mandatory rules." />

                {aiDataHandling && (
                    <section className="rounded-lg border border-slate-200 bg-white p-4">
                        <h2 className="text-sm font-semibold text-slate-900">AI Data Handling (Read-Only)</h2>
                        <dl className="mt-2 grid grid-cols-1 gap-3 text-xs sm:grid-cols-4">
                            <div>
                                <dt className="text-slate-500">Profile</dt>
                                <dd className="font-medium text-slate-900">{aiDataHandling.profile}</dd>
                            </div>
                            <div>
                                <dt className="text-slate-500">Resolved Host</dt>
                                <dd className="font-mono font-medium text-slate-900">{aiDataHandling.host || '—'}</dd>
                            </div>
                            <div>
                                <dt className="text-slate-500">Classification</dt>
                                <dd className={`font-semibold ${aiDataHandling.classification === 'self_hosted' ? 'text-emerald-700' : 'text-red-700'}`}>
                                    {aiDataHandling.classification === 'self_hosted' ? 'Self-hosted (allowed)' : 'Refused (external/vendor)'}
                                </dd>
                            </div>
                            <div>
                                <dt className="text-slate-500">Model</dt>
                                <dd className="font-mono font-medium text-slate-900">{aiDataHandling.model}</dd>
                            </div>
                        </dl>
                    </section>
                )}

                <form onSubmit={submit} className="grid grid-cols-1 gap-3 rounded-lg border border-slate-200 bg-white p-4 sm:grid-cols-5">
                    <input
                        type="text"
                        value={data.code}
                        onChange={(e) => setData('code', e.target.value)}
                        placeholder="field_key"
                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                    />
                    <input
                        type="text"
                        value={data.label}
                        onChange={(e) => setData('label', e.target.value)}
                        placeholder="Field Label"
                        className="sm:col-span-2 rounded border border-slate-300 px-3 py-2 text-sm"
                    />
                    <select
                        value={data.data_type}
                        onChange={(e) => setData('data_type', e.target.value)}
                        className="rounded border border-slate-300 px-3 py-2 text-sm"
                    >
                        <option value="text">Text</option>
                        <option value="textarea">Textarea</option>
                        <option value="number">Number</option>
                        <option value="date">Date</option>
                        <option value="boolean">Yes/No</option>
                    </select>
                    <button
                        type="submit"
                        disabled={processing}
                        className="rounded-md bg-indigo-600 px-3 py-2 text-sm font-semibold text-white"
                    >
                        Add Field
                    </button>
                    {errors.code && <p className="sm:col-span-5 text-xs text-red-600">{errors.code}</p>}
                </form>

                <div className="overflow-x-auto rounded-lg border border-slate-200 bg-white">
                    <table className="min-w-full divide-y divide-slate-200 text-sm">
                        <thead className="bg-slate-50">
                            <tr>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Key</th>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Label</th>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Type</th>
                                <th className="px-4 py-2 text-left font-medium text-slate-600">Required</th>
                                <th className="px-4 py-2 text-right font-medium text-slate-600">Actions</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-slate-200">
                            {fields.map((f) => (
                                <tr key={f.id}>
                                    <td className="px-4 py-2 font-mono text-xs">{f.code}</td>
                                    <td className="px-4 py-2">{f.label}</td>
                                    <td className="px-4 py-2">{f.data_type}</td>
                                    <td className="px-4 py-2">{f.is_required ? 'Yes' : 'No'}</td>
                                    <td className="px-4 py-2 text-right">
                                        <button
                                            type="button"
                                            onClick={() => router.delete(route('pra.admin.intake-fields.destroy', f.id))}
                                            className="text-xs text-red-600 hover:underline"
                                        >
                                            Remove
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
