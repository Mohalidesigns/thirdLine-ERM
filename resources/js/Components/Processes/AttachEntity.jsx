import { router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import FormField from '@thirdline/ui/Components/FormField';

/** Attach this process to an entity, from the process's own Linked Entities tab. */
export default function AttachEntity({ process, entities }) {
    const [open, setOpen] = useState(false);
    const form = useForm({ entity_id: '', business_process_id: process.id, return_to_process: process.id });

    // An optional prop: any full page visit (a refused save included) drops it again.
    useEffect(() => {
        if (open && entities === null) router.reload({ only: ['attachableEntities'] });
    }, [open, entities]);

    const submit = (e) => {
        e.preventDefault();
        if (!form.data.entity_id) {
            form.setError('entity_id', 'Choose an entity.');
            return;
        }
        form.post(route('risk.scoping.attach-process', form.data.entity_id), {
            preserveScroll: true,
            onSuccess: () => {
                form.reset('entity_id');
                setOpen(false);
            },
        });
    };

    return (
        <div className="mb-4">
            <div className="flex justify-end">
                <button type="button" onClick={() => setOpen(!open)} aria-expanded={open} className="btn-secondary text-xs inline-flex items-center gap-1">
                    <span className="material-symbols-outlined text-base" aria-hidden="true">link</span>
                    {open ? 'Cancel' : 'Attach Entity'}
                </button>
            </div>
            {open && (
                <form onSubmit={submit} className="mt-3 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-gray-50 p-4">
                    <FormField label="Entity" required error={form.errors.entity_id ?? form.errors.business_process_id} className="min-w-0 flex-1">
                        <select
                            className="form-select"
                            value={form.data.entity_id}
                            onChange={(e) => form.setData('entity_id', e.target.value)}
                            disabled={entities === null}
                        >
                            <option value="">{entities === null ? 'Loading…' : 'Choose an entity…'}</option>
                            {(entities ?? []).map((entity) => (
                                <option key={entity.id} value={entity.id}>
                                    {entity.entity_code} — {entity.name}
                                </option>
                            ))}
                        </select>
                    </FormField>
                    <button type="submit" disabled={form.processing} className="btn-primary text-sm disabled:opacity-50">
                        Attach
                    </button>
                </form>
            )}
        </div>
    );
}
