import { useForm } from '@inertiajs/react';
import axios from 'axios';
import { useEffect, useState } from 'react';
import FormField from '@thirdline/ui/Components/FormField';
import InputError from '@thirdline/ui/Components/InputError';

/** Choose Risk Library items and create them as register risks on this process. */
export default function LibraryRiskPicker({ process, onDone }) {
    const [search, setSearch] = useState('');
    const [picker, setPicker] = useState({ items: [], owners: [], entities: [] });
    const [state, setState] = useState('loading');
    // Codes of chosen items, kept apart from the results so a new search does not lose them.
    const [chosen, setChosen] = useState({});
    const form = useForm({
        library_item_ids: [],
        entity_id: '',
        risk_owner_id: process.owner?.id ?? '',
    });

    useEffect(() => {
        const controller = new AbortController();
        const timer = setTimeout(() => {
            setState('loading');
            axios
                .get(route('risk.library.picker-options'), {
                    params: search.trim() ? { search: search.trim() } : {},
                    signal: controller.signal,
                })
                .then(({ data }) => {
                    setPicker(data);
                    setState('ready');
                })
                .catch((error) => {
                    if (!axios.isCancel(error)) setState('failed');
                });
        }, 250);

        return () => {
            clearTimeout(timer);
            controller.abort();
        };
    }, [search]);

    const toggle = (item) => {
        const next = { ...chosen };
        if (next[item.id]) delete next[item.id];
        else next[item.id] = item.code;
        setChosen(next);
        form.setData('library_item_ids', Object.keys(next).map(Number));
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(route('risk.processes.attach-library-risks', process.id), {
            preserveScroll: true,
            onSuccess: onDone,
        });
    };

    const count = form.data.library_item_ids.length;
    const itemError =
        form.errors.library_item_ids ??
        Object.entries(form.errors).find(([field]) => field.startsWith('library_item_ids.'))?.[1];

    return (
        <form onSubmit={submit} className="mb-4 space-y-4 rounded-lg border border-gray-200 bg-gray-50 p-4">
            <FormField label="Search the Risk Library">
                <input
                    type="search"
                    className="form-input"
                    placeholder="Code or title"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
            </FormField>

            <div className="max-h-64 overflow-y-auto rounded-lg border border-gray-200 bg-white" aria-busy={state === 'loading'}>
                {state === 'failed' ? (
                    <p role="alert" className="p-4 text-sm text-red-700">The Risk Library could not be loaded. Try the search again.</p>
                ) : picker.items.length === 0 ? (
                    <p role="status" className="p-4 text-sm text-gray-500">
                        {state === 'loading' ? 'Loading…' : 'No active library risks match.'}
                    </p>
                ) : (
                    <ul className="divide-y divide-gray-100">
                        {picker.items.map((item) => (
                            <li key={item.id}>
                                <label className="flex cursor-pointer items-start gap-3 px-4 py-2 text-sm hover:bg-gray-50">
                                    <input
                                        type="checkbox"
                                        className="form-checkbox mt-0.5"
                                        checked={Boolean(chosen[item.id])}
                                        onChange={() => toggle(item)}
                                    />
                                    <span className="min-w-0">
                                        <span className="font-mono text-xs font-semibold text-[#1A365D]">{item.code}</span>{' '}
                                        <span className="text-gray-900">{item.title}</span>
                                        {item.category_name && <span className="block text-xs text-gray-500">{item.category_name}</span>}
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                )}
            </div>
            <InputError message={itemError} />
            {count > 0 && <p className="text-xs text-gray-600">Selected: {Object.values(chosen).join(', ')}</p>}

            <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                <FormField
                    label="Entity"
                    error={form.errors.entity_id}
                    hint={process.business_unit ? `Leave blank to place the risk in ${process.business_unit.name}.` : 'This process has no business unit, so choose an entity.'}
                    required={!process.business_unit}
                >
                    <select className="form-select" value={form.data.entity_id} onChange={(e) => form.setData('entity_id', e.target.value)}>
                        <option value="">No entity</option>
                        {(picker.entities ?? []).map((entity) => (
                            <option key={entity.id} value={entity.id}>{entity.code} — {entity.name}</option>
                        ))}
                    </select>
                </FormField>
                <FormField label="Risk Owner" error={form.errors.risk_owner_id}>
                    <select className="form-select" value={form.data.risk_owner_id} onChange={(e) => form.setData('risk_owner_id', e.target.value)}>
                        <option value="">Unassigned</option>
                        {(picker.owners ?? []).map((owner) => (
                            <option key={owner.id} value={owner.id}>{owner.name}</option>
                        ))}
                    </select>
                </FormField>
            </div>

            <div className="flex justify-end gap-2">
                <button type="button" onClick={onDone} className="btn-secondary text-sm">Cancel</button>
                <button type="submit" disabled={form.processing || count === 0} className="btn-primary text-sm disabled:opacity-50">
                    {count === 0 ? 'Add risks' : `Add ${count} risk${count === 1 ? '' : 's'}`}
                </button>
            </div>
        </form>
    );
}
