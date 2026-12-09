import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';

export default function Show({ praRequest }) {
    const { data, setData, post, processing } = useForm({
        outcome: 'conditions_met',
        notes: '',
    });

    return (
        <AppLayout>
            <Head title={`Post-Launch Review — ${praRequest.reference_code}`} />
            <div className="mx-auto max-w-3xl space-y-6">
                <PageHeader
                    title={`Post-Launch Review: ${praRequest.reference_code}`}
                    subtitle={`Current status: ${praRequest.status}`}
                />

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        post(route('pra.post-launch-review.store', praRequest.uuid));
                    }}
                    className="space-y-4 rounded-lg border border-slate-200 bg-white p-6"
                >
                    <div>
                        <label htmlFor="plr-outcome" className="block text-sm font-medium text-slate-700">Review Outcome</label>
                        <select
                            id="plr-outcome"
                            value={data.outcome}
                            onChange={(e) => setData('outcome', e.target.value)}
                            className="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm"
                        >
                            <option value="conditions_met">Conditions Met — Close PRA</option>
                            <option value="residual_risk_acceptable">Residual Risk Acceptable — Close PRA</option>
                            <option value="follow_up_required">Follow-Up Required</option>
                        </select>
                    </div>
                    <div>
                        <label htmlFor="plr-notes" className="block text-sm font-medium text-slate-700">Review Notes</label>
                        <textarea
                            id="plr-notes"
                            rows={4}
                            value={data.notes}
                            onChange={(e) => setData('notes', e.target.value)}
                            className="mt-1 w-full rounded border border-slate-300 px-3 py-2 text-sm"
                        />
                    </div>
                    <button type="submit" disabled={processing} className="rounded bg-indigo-600 px-4 py-2 text-sm font-semibold text-white">
                        Complete Post-Launch Review &amp; Close
                    </button>
                </form>
            </div>
        </AppLayout>
    );
}
