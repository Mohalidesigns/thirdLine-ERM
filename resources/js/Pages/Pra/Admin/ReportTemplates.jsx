import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function ReportTemplates({ templates = [] }) {
    const { data, setData, post, processing, reset } = useForm({
        name: '',
        sections_text: 'Executive Summary\nKey Risks\nThird-Party Impact\nMitigations & Conditions',
        is_default: true,
    });

    const submit = (e) => {
        e.preventDefault();
        const sections = data.sections_text.split('\n').map((s) => s.trim()).filter(Boolean);
        router.post(
            route('pra.admin.report-templates.store'),
            { name: data.name, sections, is_default: data.is_default },
            { onSuccess: () => reset('name') }
        );
    };

    return (
        <AppLayout>
            <Head title="PRA Admin — Report Templates" />
            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader title="PRA Admin: Report Template Sections" subtitle="Customise the structured sections populated by AI drafting." />

                <form onSubmit={submit} className="space-y-3 rounded-lg border border-slate-200 bg-white p-5">
                    <input
                        type="text"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        placeholder="Template Name (e.g. NIBSS Standard PRA)"
                        className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                    />
                    <textarea
                        rows={4}
                        value={data.sections_text}
                        onChange={(e) => setData('sections_text', e.target.value)}
                        placeholder="One section title per line"
                        className="w-full rounded border border-slate-300 px-3 py-2 text-sm"
                    />
                    <button type="submit" disabled={processing} className="rounded bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">
                        Save Template
                    </button>
                </form>

                <div className="space-y-3">
                    {templates.map((t) => (
                        <div key={t.id} className="flex items-start justify-between rounded-lg border border-slate-200 bg-white p-4 text-sm">
                            <div>
                                <p className="font-semibold text-slate-900">{t.name} {t.is_default ? '(Default)' : ''}</p>
                                <p className="mt-1 text-slate-600">{(t.sections ?? []).join(' · ')}</p>
                            </div>
                            <button
                                type="button"
                                onClick={() => router.delete(route('pra.admin.report-templates.destroy', t.id))}
                                className="text-xs text-red-600 hover:underline"
                            >
                                Delete
                            </button>
                        </div>
                    ))}
                </div>
            </div>
        </AppLayout>
    );
}
