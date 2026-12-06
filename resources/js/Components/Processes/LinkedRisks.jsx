import { Link, router, useForm } from '@inertiajs/react';
import { Fragment, useEffect, useState } from 'react';
import EmptyState from '@thirdline/ui/Components/EmptyState';
import FormField from '@thirdline/ui/Components/FormField';
import RatingBadge from '@thirdline/ui/Components/RatingBadge';
import StatusBadge from '@thirdline/ui/Components/StatusBadge';
import tryRoute from '@thirdline/ui/lib/tryRoute';
import { humanise } from '@/lib/labels';
import LibraryRiskPicker from './LibraryRiskPicker';

const TH = 'px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase';

/** The Linked Risks tab of a process: its register risks with their controls, then its RCSA risks. */
export default function LinkedRisks({ process, risks, rcsaRisks, total, can, attachableControls }) {
    const [picking, setPicking] = useState(false);
    const [openRisk, setOpenRisk] = useState(null);

    const newRiskUrl = can.addRisk ? tryRoute('risk.register.create', { return_to_process: process.id }) : null;

    return (
        <div className="space-y-4">
            {(newRiskUrl || can.addFromLibrary) && (
                <div className="flex flex-wrap justify-end gap-2">
                    {can.addFromLibrary && (
                        <button
                            type="button"
                            onClick={() => setPicking(!picking)}
                            aria-expanded={picking}
                            className="btn-secondary text-xs inline-flex items-center gap-1"
                        >
                            <span className="material-symbols-outlined text-base" aria-hidden="true">library_add</span>
                            Add from Risk Library
                        </button>
                    )}
                    {newRiskUrl && (
                        <Link href={newRiskUrl} className="btn-primary text-xs inline-flex items-center gap-1">
                            <span className="material-symbols-outlined text-base" aria-hidden="true">add</span>
                            Add New Risk
                        </Link>
                    )}
                </div>
            )}

            {picking && can.addFromLibrary && <LibraryRiskPicker process={process} onDone={() => setPicking(false)} />}

            {total === 0 && (rcsaRisks?.total ?? 0) > 0 ? (
                <p className="text-sm text-gray-500">No Risk Register risks are linked to this process yet.</p>
            ) : total === 0 ? (
                <EmptyState
                    icon="shield"
                    title="No risks linked to this process"
                    description={
                        can.addRisk
                            ? 'Add a new risk, or add one from the Risk Library, then attach the controls that mitigate it.'
                            : 'Risks placed on this process in the Risk Register will appear here.'
                    }
                />
            ) : risks.length === 0 ? null : (
                <div className="overflow-x-auto">
                    <table className="min-w-full divide-y divide-gray-200 text-sm">
                        <thead className="bg-gray-50">
                            <tr>
                                {['Risk Code', 'Title', 'Category', 'Entity', 'Owner', 'Residual Rating', 'Status', 'Controls'].map((head) => (
                                    <th key={head} scope="col" className={TH}>{head}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {risks.map((risk) => (
                                <Fragment key={risk.id}>
                                    <tr className="hover:bg-gray-50">
                                        <td className="px-4 py-3 font-mono text-xs font-semibold">
                                            <Link href={risk.url} className="text-[#1A365D] hover:underline">{risk.risk_code}</Link>
                                            {risk.library_code && (
                                                <span className="block text-[11px] font-normal text-gray-500">Library: {risk.library_code}</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3 font-medium text-gray-900">
                                            <Link href={risk.url} className="hover:text-[#1A365D] hover:underline">{risk.title}</Link>
                                        </td>
                                        <td className="px-4 py-3 text-gray-700">{risk.category_name ?? '—'}</td>
                                        <td className="px-4 py-3 text-gray-700">{risk.entity_name ?? '—'}</td>
                                        <td className="px-4 py-3 text-gray-700">{risk.owner_name ?? '—'}</td>
                                        <td className="px-4 py-3">
                                            {risk.residual_rating ? (
                                                <RatingBadge rating={risk.residual_rating} />
                                            ) : (
                                                <span className="text-xs text-gray-400">Not assessed</span>
                                            )}
                                        </td>
                                        <td className="px-4 py-3"><StatusBadge status={risk.status} /></td>
                                        <td className="px-4 py-3">
                                            {risk.controls === null ? (
                                                '—'
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => setOpenRisk(openRisk === risk.id ? null : risk.id)}
                                                    aria-expanded={openRisk === risk.id}
                                                    aria-controls={`risk-controls-${risk.id}`}
                                                    className="inline-flex items-center gap-1 whitespace-nowrap text-xs font-semibold text-[#1A365D] hover:underline"
                                                >
                                                    {risk.controls.length === 0 && (can.mapControl || can.createControl)
                                                        ? 'Add control'
                                                        : `${risk.controls.length} control${risk.controls.length === 1 ? '' : 's'}`}
                                                    <span className="material-symbols-outlined text-base" aria-hidden="true">
                                                        {openRisk === risk.id ? 'expand_less' : 'expand_more'}
                                                    </span>
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                    {openRisk === risk.id && risk.controls !== null && (
                                        <tr>
                                            <td id={`risk-controls-${risk.id}`} colSpan={8} className="bg-gray-50 px-4 py-4">
                                                <RiskControls
                                                    process={process}
                                                    risk={risk}
                                                    can={can}
                                                    attachableControls={attachableControls}
                                                />
                                            </td>
                                        </tr>
                                    )}
                                </Fragment>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            {rcsaRisks !== null && rcsaRisks.total > 0 && <RcsaRisks rcsa={rcsaRisks} />}
        </div>
    );
}

function RiskControls({ process, risk, can, attachableControls }) {
    const [attaching, setAttaching] = useState(false);
    const form = useForm({
        control_id: '',
        mapping_rationale: '',
        is_key_control: false,
        return_to_process: process.id,
    });

    const newControlUrl = can.createControl
        ? tryRoute('risk.controls.create', { risk_id: risk.id, return_to_process: process.id })
        : null;

    // An optional prop: any full page visit (a refused save included) drops it again.
    useEffect(() => {
        if (attaching && attachableControls === null) router.reload({ only: ['attachableControls'] });
    }, [attaching, attachableControls]);

    const submit = (e) => {
        e.preventDefault();
        form.post(route('risk.register.map-control', risk.id), {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => {
                form.reset();
                setAttaching(false);
            },
        });
    };

    const mapped = new Set(risk.controls.map((control) => control.id));
    const choices = (attachableControls ?? []).filter((control) => !mapped.has(control.id));

    return (
        <div className="space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-xs font-semibold uppercase tracking-wider text-gray-600">Controls for {risk.risk_code}</h4>
                <div className="flex gap-2">
                    {can.mapControl && (
                        <button type="button" onClick={() => setAttaching(!attaching)} aria-expanded={attaching} className="btn-secondary text-xs inline-flex items-center gap-1">
                            <span className="material-symbols-outlined text-base" aria-hidden="true">link</span>
                            {attaching ? 'Cancel' : 'Attach existing control'}
                        </button>
                    )}
                    {newControlUrl && (
                        <Link href={newControlUrl} className="btn-primary text-xs inline-flex items-center gap-1">
                            <span className="material-symbols-outlined text-base" aria-hidden="true">add</span>
                            New control
                        </Link>
                    )}
                </div>
            </div>

            {attaching && can.mapControl && (
                <form onSubmit={submit} className="space-y-3 rounded-lg border border-gray-200 bg-white p-4">
                    <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <FormField label="Control" required error={form.errors.control_id}>
                            <select
                                className="form-select"
                                value={form.data.control_id}
                                onChange={(e) => form.setData('control_id', e.target.value)}
                                disabled={attachableControls === null}
                            >
                                <option value="">{attachableControls === null ? 'Loading…' : 'Choose a control…'}</option>
                                {choices.map((control) => (
                                    <option key={control.id} value={control.id}>{control.control_code} — {control.name}</option>
                                ))}
                            </select>
                        </FormField>
                        <FormField label="Why this control mitigates the risk" error={form.errors.mapping_rationale}>
                            <input
                                type="text"
                                maxLength={1000}
                                className="form-input"
                                value={form.data.mapping_rationale}
                                onChange={(e) => form.setData('mapping_rationale', e.target.value)}
                            />
                        </FormField>
                    </div>
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <label className="flex items-center gap-2 text-sm text-gray-700">
                            <input
                                type="checkbox"
                                className="form-checkbox"
                                checked={form.data.is_key_control}
                                onChange={(e) => form.setData('is_key_control', e.target.checked)}
                            />
                            Key control
                        </label>
                        <button type="submit" disabled={form.processing} className="btn-primary text-sm disabled:opacity-50">Attach</button>
                    </div>
                </form>
            )}

            {risk.controls.length === 0 ? (
                <p className="text-sm text-gray-500">No controls attached yet.</p>
            ) : (
                <ul className="divide-y divide-gray-100 rounded-lg border border-gray-200 bg-white">
                    {risk.controls.map((control) => (
                        <li key={control.id} className="flex flex-wrap items-center gap-3 px-4 py-2 text-sm">
                            <Link href={control.url} className="font-mono text-xs font-semibold text-[#1A365D] hover:underline">
                                {control.control_code}
                            </Link>
                            <span className="min-w-0 flex-1 text-gray-900">{control.name}</span>
                            <span className="text-xs text-gray-600">{humanise(control.control_type)}</span>
                            {control.is_key_control && (
                                <span className="rounded-full bg-green-100 px-2 py-0.5 text-[11px] font-semibold text-green-700">Key</span>
                            )}
                            <StatusBadge status={control.status} />
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function RcsaRisks({ rcsa }) {
    return (
        <section aria-labelledby="rcsa-risks-heading" className="pt-4">
            <h3 id="rcsa-risks-heading" className="mb-2 text-sm font-semibold text-[#1A365D]">RCSA risks ({rcsa.total})</h3>
            <div className="overflow-x-auto">
                <table className="min-w-full divide-y divide-gray-200 text-sm">
                    <thead className="bg-gray-50">
                        <tr>
                            {['Risk No.', 'Risk', 'Business Unit', 'Sub-Process', 'Category', 'Controls', 'Status'].map((head) => (
                                <th key={head} scope="col" className={TH}>{head}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody className="divide-y divide-gray-100">
                        {rcsa.rows.map((risk) => (
                            <tr key={risk.id} className="hover:bg-gray-50">
                                <td className="px-4 py-3 font-mono text-xs font-semibold">
                                    <Link href={risk.url} className="text-[#1A365D] hover:underline">{risk.risk_no}</Link>
                                </td>
                                <td className="px-4 py-3 text-gray-900">{risk.potential_risk}</td>
                                <td className="px-4 py-3 text-gray-700">{risk.business_unit ?? '—'}</td>
                                <td className="px-4 py-3 text-gray-700">{risk.sub_process ?? '—'}</td>
                                <td className="px-4 py-3 text-gray-700">{risk.risk_category ?? '—'}</td>
                                <td className="px-4 py-3 text-gray-700">{risk.controls_count}</td>
                                <td className="px-4 py-3"><StatusBadge status={risk.status} /></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            {rcsa.total > rcsa.rows.length && (
                <p className="mt-2 text-xs text-gray-500">Showing the first {rcsa.rows.length} of {rcsa.total}.</p>
            )}
        </section>
    );
}
