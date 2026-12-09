import { Head, Link, useForm } from '@inertiajs/react';
import { useRef } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Form({
    praRequest = null,
    departments = [],
    applications = [],
    linkableObjects = [],
    linkedObjectIds = [],
    intakeFields = [],
    requestTypes = {},
    urgencies = {},
}) {
    const intentRef = useRef('draft');
    const isEdit = Boolean(praRequest?.uuid);

    const { data, setData, post, processing, errors, transform } = useForm({
        title: praRequest?.title ?? '',
        request_type: praRequest?.request_type ?? 'new_product',
        business_unit_id: praRequest?.business_unit_id ?? '',
        urgency: praRequest?.urgency ?? 'medium',
        current_process: praRequest?.current_process ?? '',
        proposed_process: praRequest?.proposed_process ?? '',
        justification: praRequest?.justification ?? '',
        impact_summary: praRequest?.impact_summary ?? {
            financial: '',
            operational: '',
            customer: '',
            regulatory: '',
        },
        comments: praRequest?.comments ?? '',
        custom_attributes: praRequest?.custom_attributes ?? {},
        affected_application_ids: (praRequest?.affected_applications ?? []).map((a) => a.id),
        linked_object_ids: linkedObjectIds ?? [],
        options: (praRequest?.options ?? []).length > 0
            ? praRequest.options.map((o) => ({ option_code: o.option_code, title: o.title, description: o.description ?? '' }))
            : [{ option_code: 'A', title: '', description: '' }],
        documents: [],
        _method: isEdit ? 'PUT' : 'POST',
    });

    const handleAction = (intent) => {
        intentRef.current = intent;
        transform((current) => ({
            ...current,
            intent: intentRef.current,
        }));

        const target = isEdit
            ? route('pra.requests.update', praRequest.uuid)
            : route('pra.requests.store');

        post(target, { forceFormData: true });
    };

    const toggleId = (field, id) => {
        const list = data[field] ?? [];
        setData(field, list.includes(id) ? list.filter((x) => x !== id) : [...list, id]);
    };

    const addOption = () => {
        const code = String.fromCharCode(65 + data.options.length);
        setData('options', [...data.options, { option_code: code, title: '', description: '' }]);
    };

    const updateOption = (index, key, value) => {
        const next = [...data.options];
        next[index] = { ...next[index], [key]: value };
        setData('options', next);
    };

    const removeOption = (index) => {
        setData('options', data.options.filter((_, i) => i !== index));
    };

    return (
        <AppLayout>
            <Head title={isEdit ? `Edit ${praRequest.reference_code}` : 'New Risk Assessment Request'} />

            <div className="mx-auto max-w-4xl space-y-6">
                <PageHeader
                    title={isEdit ? `Edit Draft ${praRequest.reference_code}` : 'New Risk Assessment Request'}
                    subtitle="Complete the intake details or save as draft to resume later."
                    actions={
                        <Link href={route('pra.requests.index')} className="text-sm text-slate-600 hover:underline">
                            Back to requests
                        </Link>
                    }
                />

                {Object.keys(errors).length > 0 && (
                    <div role="alert" className="rounded-md border border-red-200 bg-red-50 p-4 text-sm text-red-800">
                        <p className="font-semibold">Please correct the highlighted fields before continuing.</p>
                    </div>
                )}

                <form onSubmit={(e) => e.preventDefault()} className="space-y-6 rounded-lg border border-slate-200 bg-white p-6">
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div className="sm:col-span-2">
                            <label htmlFor="pra-title" className="block text-sm font-medium text-slate-700">Title *</label>
                            <input
                                id="pra-title"
                                type="text"
                                value={data.title}
                                onChange={(e) => setData('title', e.target.value)}
                                aria-invalid={Boolean(errors.title)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            />
                            {errors.title && <p className="mt-1 text-xs text-red-600">{errors.title}</p>}
                        </div>

                        <div>
                            <label htmlFor="pra-type" className="block text-sm font-medium text-slate-700">Request Type *</label>
                            <select
                                id="pra-type"
                                value={data.request_type}
                                onChange={(e) => setData('request_type', e.target.value)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            >
                                {Object.entries(requestTypes).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>

                        <div>
                            <label htmlFor="pra-urgency" className="block text-sm font-medium text-slate-700">Urgency *</label>
                            <select
                                id="pra-urgency"
                                value={data.urgency}
                                onChange={(e) => setData('urgency', e.target.value)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            >
                                {Object.entries(urgencies).map(([val, label]) => (
                                    <option key={val} value={val}>{label}</option>
                                ))}
                            </select>
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="pra-bu" className="block text-sm font-medium text-slate-700">Department / Business Unit</label>
                            <select
                                id="pra-bu"
                                value={data.business_unit_id}
                                onChange={(e) => setData('business_unit_id', e.target.value)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            >
                                <option value="">Select department...</option>
                                {departments.map((d) => (
                                    <option key={d.id} value={d.id}>{d.name}</option>
                                ))}
                            </select>
                        </div>
                    </div>

                    <div className="space-y-4">
                        <div>
                            <label htmlFor="pra-current" className="block text-sm font-medium text-slate-700">Current Process</label>
                            <textarea
                                id="pra-current"
                                rows={3}
                                value={data.current_process}
                                onChange={(e) => setData('current_process', e.target.value)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            />
                            {errors.current_process && <p className="mt-1 text-xs text-red-600">{errors.current_process}</p>}
                        </div>

                        <div>
                            <label htmlFor="pra-proposed" className="block text-sm font-medium text-slate-700">Proposed Process</label>
                            <textarea
                                id="pra-proposed"
                                rows={3}
                                value={data.proposed_process}
                                onChange={(e) => setData('proposed_process', e.target.value)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            />
                            {errors.proposed_process && <p className="mt-1 text-xs text-red-600">{errors.proposed_process}</p>}
                        </div>

                        <div>
                            <label htmlFor="pra-justification" className="block text-sm font-medium text-slate-700">Justification / Business Case</label>
                            <textarea
                                id="pra-justification"
                                rows={3}
                                value={data.justification}
                                onChange={(e) => setData('justification', e.target.value)}
                                className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                            />
                            {errors.justification && <p className="mt-1 text-xs text-red-600">{errors.justification}</p>}
                        </div>
                    </div>

                    <fieldset className="space-y-3 rounded-md border border-slate-200 p-4">
                        <legend className="px-1 text-sm font-semibold text-slate-800">Impact Assessment Summary</legend>
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            {['financial', 'operational', 'customer', 'regulatory'].map((axis) => (
                                <div key={axis}>
                                    <label htmlFor={`impact-${axis}`} className="block text-xs font-medium capitalize text-slate-700">{axis} Impact</label>
                                    <input
                                        id={`impact-${axis}`}
                                        type="text"
                                        value={data.impact_summary?.[axis] ?? ''}
                                        onChange={(e) => setData('impact_summary', { ...data.impact_summary, [axis]: e.target.value })}
                                        className="mt-1 w-full rounded-md border border-slate-300 px-3 py-1.5 text-sm"
                                    />
                                </div>
                            ))}
                        </div>
                    </fieldset>

                    {intakeFields.length > 0 && (
                        <fieldset className="space-y-3 rounded-md border border-slate-200 p-4">
                            <legend className="px-1 text-sm font-semibold text-slate-800">Additional Configured Fields</legend>
                            {intakeFields.map((field) => (
                                <div key={field.id}>
                                    <label htmlFor={`custom-${field.code}`} className="block text-sm font-medium text-slate-700">
                                        {field.label} {field.is_required ? '*' : ''}
                                    </label>
                                    <input
                                        id={`custom-${field.code}`}
                                        type="text"
                                        value={data.custom_attributes?.[field.code] ?? ''}
                                        onChange={(e) => setData('custom_attributes', { ...data.custom_attributes, [field.code]: e.target.value })}
                                        className="mt-1 w-full rounded-md border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    {errors[`custom_attributes.${field.code}`] && (
                                        <p className="mt-1 text-xs text-red-600">{errors[`custom_attributes.${field.code}`]}</p>
                                    )}
                                </div>
                            ))}
                        </fieldset>
                    )}

                    <fieldset className="space-y-3 rounded-md border border-slate-200 p-4">
                        <legend className="px-1 text-sm font-semibold text-slate-800">Affected Applications / Systems</legend>
                        {applications.length === 0 ? (
                            <p className="text-xs text-slate-500">No applications registered in inventory.</p>
                        ) : (
                            <div className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                {applications.map((app) => (
                                    <label key={app.id} className="flex items-start gap-2 rounded border border-slate-200 p-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={data.affected_application_ids.includes(app.id)}
                                            onChange={() => toggleId('affected_application_ids', app.id)}
                                        />
                                        <span>
                                            <span className="font-medium text-slate-800">{app.name}</span>
                                            {app.criticality && <span className="ml-2 text-xs text-slate-500">({app.criticality})</span>}
                                        </span>
                                    </label>
                                ))}
                            </div>
                        )}
                    </fieldset>

                    <fieldset className="space-y-3 rounded-md border border-slate-200 p-4">
                        <div className="flex items-center justify-between">
                            <legend className="px-1 text-sm font-semibold text-slate-800">Proposed Options</legend>
                            <button type="button" onClick={addOption} className="text-xs font-medium text-indigo-600 hover:underline">
                                + Add Option
                            </button>
                        </div>
                        {data.options.map((opt, idx) => (
                            <div key={idx} className="grid grid-cols-1 gap-2 rounded border border-slate-200 p-3 sm:grid-cols-4">
                                <input
                                    type="text"
                                    value={opt.option_code}
                                    onChange={(e) => updateOption(idx, 'option_code', e.target.value)}
                                    placeholder="Code"
                                    className="rounded border border-slate-300 px-2 py-1 text-sm"
                                />
                                <input
                                    type="text"
                                    value={opt.title}
                                    onChange={(e) => updateOption(idx, 'title', e.target.value)}
                                    placeholder="Option title"
                                    className="sm:col-span-2 rounded border border-slate-300 px-2 py-1 text-sm"
                                />
                                <button type="button" onClick={() => removeOption(idx)} className="text-xs text-red-600 hover:underline">
                                    Remove
                                </button>
                                <textarea
                                    rows={2}
                                    value={opt.description}
                                    onChange={(e) => updateOption(idx, 'description', e.target.value)}
                                    placeholder="Option description..."
                                    className="sm:col-span-4 rounded border border-slate-300 px-2 py-1 text-sm"
                                />
                            </div>
                        ))}
                    </fieldset>

                    <div>
                        <label htmlFor="pra-docs" className="block text-sm font-medium text-slate-700">
                            Supporting Documents (PDF, Word, Excel, PowerPoint, Visio)
                        </label>
                        <input
                            id="pra-docs"
                            type="file"
                            multiple
                            onChange={(e) => setData('documents', Array.from(e.target.files ?? []))}
                            className="mt-1 block w-full text-sm text-slate-600"
                        />
                    </div>

                    {linkableObjects.length > 0 && (
                        <fieldset className="space-y-2 rounded-md border border-slate-200 p-4">
                            <legend className="px-1 text-sm font-semibold text-slate-800">Link to Existing Risks, Processes or Projects</legend>
                            <div className="max-h-40 space-y-1 overflow-y-auto">
                                {linkableObjects.map((obj) => (
                                    <label key={obj.id} className="flex items-center gap-2 text-sm">
                                        <input
                                            type="checkbox"
                                            checked={data.linked_object_ids.includes(obj.id)}
                                            onChange={() => toggleId('linked_object_ids', obj.id)}
                                        />
                                        <span className="font-mono text-xs text-slate-500">{obj.code}</span>
                                        <span>{obj.name}</span>
                                        <span className="text-xs text-slate-400">({obj.type})</span>
                                    </label>
                                ))}
                            </div>
                        </fieldset>
                    )}

                    <div className="flex items-center justify-end gap-3 border-t border-slate-200 pt-4">
                        <button
                            type="button"
                            disabled={processing}
                            onClick={() => handleAction('draft')}
                            className="rounded-md border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50 disabled:opacity-50"
                        >
                            Save as Draft
                        </button>
                        <button
                            type="button"
                            disabled={processing}
                            onClick={() => handleAction('submit')}
                            className="rounded-md bg-indigo-600 px-4 py-2 text-sm font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
                        >
                            Submit Request
                        </button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
