import { useState } from "react";
import { Link, router } from "@inertiajs/react";

/**
 * Phase C — Inherited Process Profile, Risk Movement Summary, Cycle History,
 * and inline Risk Identification (select existing or create new Central Risk).
 */
export default function ProcessContextBar({
    assessmentId,
    processProfile = null,
    movementSummary = null,
    processHistory = [],
    kriSignals = null,
    eventSignals = null,
    availableRisks = [],
    riskCategories = [],
    canAddRisk = false,
}) {
    const [showHistory, setShowHistory] = useState(false);
    const [showKris, setShowKris] = useState(false);
    const [showEvents, setShowEvents] = useState(false);
    const [showAddRisk, setShowAddRisk] = useState(false);
    const [mode, setMode] = useState("existing");
    const [submitting, setSubmitting] = useState(false);
    const [form, setForm] = useState({
        risk_id: "",
        title: "",
        description: "",
        category_id: riskCategories[0]?.id ? String(riskCategories[0].id) : "",
        inherent_likelihood: "3",
        inherent_impact: "3",
        existing_control: "",
    });

    const hasMovement =
        movementSummary &&
        ((movementSummary.improved ?? 0) > 0 ||
            (movementSummary.worsened ?? 0) > 0 ||
            (movementSummary.stable ?? 0) > 0 ||
            (movementSummary.new ?? 0) > 0);

    const hasKris = (kriSignals?.total ?? 0) > 0;
    const hasEvents = (eventSignals?.total ?? 0) > 0;

    if (!processProfile && !hasMovement && !canAddRisk && !hasKris && !hasEvents) {
        return null;
    }

    const handleSubmit = (e) => {
        e.preventDefault();
        setSubmitting(true);

        const payload =
            mode === "existing"
                ? { mode: "existing", risk_id: Number(form.risk_id) }
                : {
                      mode: "new",
                      title: form.title,
                      description: form.description || form.title,
                      category_id: form.category_id
                          ? Number(form.category_id)
                          : null,
                      inherent_likelihood: Number(form.inherent_likelihood),
                      inherent_impact: Number(form.inherent_impact),
                      existing_control: form.existing_control || null,
                  };

        router.post(route("rcsa.assessments.lines.store", assessmentId), payload, {
            preserveScroll: true,
            onSuccess: () => {
                setShowAddRisk(false);
                setForm((prev) => ({
                    ...prev,
                    risk_id: "",
                    title: "",
                    description: "",
                    existing_control: "",
                }));
            },
            onFinish: () => setSubmitting(false),
        });
    };

    return (
        <div className="mb-4 space-y-3">
            <div className="card p-4">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    {processProfile ? (
                        <div className="space-y-1">
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="rounded bg-indigo-50 px-2 py-0.5 text-xs font-semibold text-indigo-700">
                                    {processProfile.code}
                                </span>
                                <Link
                                    href={processProfile.url}
                                    className="text-sm font-semibold text-gray-900 hover:underline"
                                >
                                    {processProfile.name}
                                </Link>
                                <span className="rounded bg-gray-100 px-1.5 py-0.5 text-[11px] font-medium text-gray-600">
                                    {processProfile.current_version ? `v${processProfile.current_version}` : '—'}
                                </span>
                                {processProfile.criticality && (
                                    <span className="rounded bg-amber-50 px-1.5 py-0.5 text-[11px] font-medium capitalize text-amber-800">
                                        {processProfile.criticality}
                                    </span>
                                )}
                            </div>
                            <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-600">
                                {processProfile.process_group && (
                                    <span>
                                        <strong>Group:</strong>{" "}
                                        {processProfile.process_group}
                                    </span>
                                )}
                                {processProfile.owner && (
                                    <span>
                                        <strong>Process Owner:</strong>{" "}
                                        {processProfile.owner}
                                    </span>
                                )}
                                {processProfile.risk_owner && (
                                    <span>
                                        <strong>Risk Owner:</strong>{" "}
                                        {processProfile.risk_owner}
                                    </span>
                                )}
                                {(processProfile.key_systems?.length ?? 0) > 0 && (
                                    <span>
                                        <strong>Systems:</strong>{" "}
                                        {processProfile.key_systems.join(", ")}
                                    </span>
                                )}
                            </div>
                        </div>
                    ) : (
                        <div className="text-xs font-medium text-gray-500">
                            Risk Movement &amp; Identification
                        </div>
                    )}

                    <div className="flex flex-wrap items-center gap-2">
                        {hasMovement && (
                            <div className="flex flex-wrap items-center gap-1.5 text-xs">
                                <span className="rounded-full bg-green-50 px-2 py-0.5 font-medium text-green-700">
                                    Improved: {movementSummary.improved}
                                </span>
                                <span className="rounded-full bg-red-50 px-2 py-0.5 font-medium text-red-700">
                                    Worsened: {movementSummary.worsened}
                                </span>
                                <span className="rounded-full bg-gray-100 px-2 py-0.5 font-medium text-gray-700">
                                    Stable: {movementSummary.stable}
                                </span>
                                <span className="rounded-full bg-blue-50 px-2 py-0.5 font-medium text-blue-700">
                                    New: {movementSummary.new}
                                </span>
                                {movementSummary.residual_delta !== null &&
                                    movementSummary.residual_delta !== undefined && (
                                        <span className="rounded-full bg-slate-100 px-2 py-0.5 font-medium text-slate-700">
                                            Avg Δ:{" "}
                                            {movementSummary.residual_delta > 0
                                                ? `+${movementSummary.residual_delta}`
                                                : movementSummary.residual_delta}
                                        </span>
                                    )}
                            </div>
                        )}

                        {hasKris && (
                            <button
                                type="button"
                                onClick={() => setShowKris((v) => !v)}
                                className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium ${
                                    kriSignals.red > 0
                                        ? "border-red-200 bg-red-50 text-red-700"
                                        : kriSignals.amber > 0
                                            ? "border-amber-200 bg-amber-50 text-amber-800"
                                            : "border-emerald-200 bg-emerald-50 text-emerald-700"
                                }`}
                            >
                                <span>KRIs: {kriSignals.total}</span>
                                {kriSignals.red > 0 && <span>· {kriSignals.red} Red</span>}
                                {kriSignals.open_breaches > 0 && <span>· {kriSignals.open_breaches} Breach(es)</span>}
                            </button>
                        )}

                        {hasEvents && (
                            <button
                                type="button"
                                onClick={() => setShowEvents((v) => !v)}
                                className={`inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium ${
                                    eventSignals.loss_events > 0
                                        ? "border-rose-200 bg-rose-50 text-rose-700"
                                        : "border-sky-200 bg-sky-50 text-sky-700"
                                }`}
                            >
                                <span>Risk Events: {eventSignals.total}</span>
                                {eventSignals.loss_events > 0 && <span>· {eventSignals.loss_events} Loss</span>}
                                {eventSignals.near_misses > 0 && <span>· {eventSignals.near_misses} Near Miss</span>}
                            </button>
                        )}

                        {processHistory.length > 0 && (
                            <button
                                type="button"
                                onClick={() => setShowHistory((v) => !v)}
                                className="btn-secondary text-xs"
                            >
                                {showHistory
                                    ? "Hide cycle history"
                                    : `Cycle history (${processHistory.length})`}
                            </button>
                        )}

                        {canAddRisk && (
                            <button
                                type="button"
                                onClick={() => setShowAddRisk((v) => !v)}
                                className="btn-primary text-xs"
                            >
                                {showAddRisk ? "Cancel" : "+ Identify Risk"}
                            </button>
                        )}
                    </div>
                </div>

                {showKris && hasKris && (
                <div className="card p-4">
                    <div className="flex items-center justify-between mb-2">
                        <h4 className="text-xs font-semibold uppercase tracking-wide text-gray-500">
                            Linked KRI Monitoring Signals ({kriSignals.total})
                        </h4>
                        <span className="text-xs text-gray-500">
                            Red: {kriSignals.red} · Amber: {kriSignals.amber} · Green: {kriSignals.green}
                        </span>
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2">
                        {(kriSignals.items ?? []).map((item) => (
                            <Link
                                key={item.id}
                                href={item.url}
                                className="flex items-center justify-between rounded-lg border border-gray-200 px-3 py-2 hover:bg-gray-50 text-xs"
                            >
                                <div className="min-w-0 pr-2">
                                    <p className="font-mono font-semibold text-[#1A365D] truncate">{item.code}</p>
                                    <p className="text-gray-600 truncate">{item.name}</p>
                                </div>
                                <div className="text-right shrink-0 space-y-0.5">
                                    <span className={`inline-block rounded-full px-2 py-0.5 text-[11px] font-medium capitalize ${
                                        item.status === "red"
                                            ? "bg-red-100 text-red-700"
                                            : item.status === "amber" || item.status === "yellow"
                                                ? "bg-amber-100 text-amber-800"
                                                : "bg-green-100 text-green-700"
                                    }`}>
                                        {item.status ?? "unmeasured"}
                                    </span>
                                    {item.current_value !== null && (
                                        <p className="text-[11px] text-gray-500">
                                            {item.current_value}{item.unit ? ` ${item.unit}` : ""}
                                        </p>
                                    )}
                                </div>
                            </Link>
                        ))}
                    </div>
                </div>
            )}

            {showEvents && hasEvents && (
                <div className="card p-4">
                    <div className="flex items-center justify-between mb-2">
                        <h4 className="text-xs font-semibold uppercase tracking-wide text-gray-500">
                            Recent Risk Events &amp; Near Misses ({eventSignals.total})
                        </h4>
                        <span className="text-xs text-gray-500">
                            Loss Events: {eventSignals.loss_events} · Near Misses: {eventSignals.near_misses}
                            {eventSignals.reassessment_triggers > 0 && ` · ${eventSignals.reassessment_triggers} Triggered Reassessment`}
                        </span>
                    </div>
                    <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2">
                        {(eventSignals.events ?? []).map((ev) => (
                            <Link
                                key={ev.id}
                                href={ev.url}
                                className="flex items-center justify-between rounded-lg border border-gray-200 px-3 py-2 hover:bg-gray-50 text-xs"
                            >
                                <div className="min-w-0 pr-2">
                                    <p className="font-mono font-semibold text-[#1A365D] truncate">{ev.reference}</p>
                                    <p className="text-gray-600 truncate">{ev.title}</p>
                                </div>
                                <div className="text-right shrink-0 space-y-0.5">
                                    <span className={`inline-block rounded-full px-2 py-0.5 text-[11px] font-medium ${
                                        ev.is_near_miss
                                            ? "bg-blue-100 text-blue-700"
                                            : "bg-rose-100 text-rose-700"
                                    }`}>
                                        {ev.is_near_miss ? "Near miss" : (ev.severity ?? "Loss")}
                                    </span>
                                    {ev.date_of_loss && (
                                        <p className="text-[11px] text-gray-500">{ev.date_of_loss}</p>
                                    )}
                                </div>
                            </Link>
                        ))}
                    </div>
                </div>
            )}

            {showHistory && processHistory.length > 0 && (
                    <div className="mt-3 overflow-x-auto border-t border-gray-100 pt-3">
                        <table className="data-table text-xs">
                            <thead>
                                <tr>
                                    <th>Cycle</th>
                                    <th>Status</th>
                                    <th>Risks</th>
                                    <th>Avg Inherent</th>
                                    <th>Avg Residual</th>
                                    <th>Movement (↓ / ↑ / =)</th>
                                </tr>
                            </thead>
                            <tbody>
                                {processHistory.map((row) => (
                                    <tr key={row.assessment_id}>
                                        <td>
                                            <Link
                                                href={row.url}
                                                className="font-medium text-indigo-700 hover:underline"
                                            >
                                                {row.cycle_name}
                                            </Link>
                                        </td>
                                        <td className="capitalize">
                                            {String(row.status).replace(/_/g, " ")}
                                        </td>
                                        <td>{row.lines_count}</td>
                                        <td>{row.avg_inherent_score ?? "—"}</td>
                                        <td>{row.avg_residual_score ?? "—"}</td>
                                        <td>
                                            {row.improved} / {row.worsened} /{" "}
                                            {row.stable}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {showAddRisk && canAddRisk && (
                    <form
                        onSubmit={handleSubmit}
                        className="mt-3 space-y-3 border-t border-gray-100 pt-3"
                    >
                        <div className="flex items-center gap-2">
                            <button
                                type="button"
                                onClick={() => setMode("existing")}
                                className={`rounded px-2.5 py-1 text-xs font-medium ${
                                    mode === "existing"
                                        ? "bg-indigo-600 text-white"
                                        : "bg-gray-100 text-gray-700"
                                }`}
                            >
                                Select Existing Central Risk
                            </button>
                            <button
                                type="button"
                                onClick={() => setMode("new")}
                                className={`rounded px-2.5 py-1 text-xs font-medium ${
                                    mode === "new"
                                        ? "bg-indigo-600 text-white"
                                        : "bg-gray-100 text-gray-700"
                                }`}
                            >
                                Create New Risk
                            </button>
                        </div>

                        {mode === "existing" ? (
                            <div className="flex flex-wrap items-end gap-2">
                                <div className="min-w-[260px] flex-1">
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Central Risk Register
                                    </label>
                                    <select
                                        aria-label="Central Risk Register"
                                        className="form-select text-sm"
                                        value={form.risk_id}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                risk_id: e.target.value,
                                            })
                                        }
                                        required
                                    >
                                        <option value="">
                                            Choose a risk to add…
                                        </option>
                                        {availableRisks.map((risk) => (
                                            <option
                                                key={risk.id}
                                                value={risk.id}
                                            >
                                                {risk.risk_code} — {risk.title}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <button
                                    type="submit"
                                    disabled={submitting || !form.risk_id}
                                    className="btn-primary text-xs"
                                >
                                    {submitting ? "Adding…" : "Add to RCSA"}
                                </button>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Risk Title *
                                    </label>
                                    <input
                                        aria-label="Risk Title"
                                        type="text"
                                        className="form-input text-sm"
                                        value={form.title}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                title: e.target.value,
                                            })
                                        }
                                        required
                                        minLength={3}
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Risk Category
                                    </label>
                                    <select
                                        aria-label="Risk Category"
                                        className="form-select text-sm"
                                        value={form.category_id}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                category_id: e.target.value,
                                            })
                                        }
                                    >
                                        {riskCategories.map((cat) => (
                                            <option key={cat.id} value={cat.id}>
                                                {cat.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="md:col-span-2">
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Risk Statement / Description
                                    </label>
                                    <textarea
                                        aria-label="Risk Statement / Description"
                                        rows={2}
                                        className="form-textarea text-sm"
                                        value={form.description}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                description: e.target.value,
                                            })
                                        }
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Default Inherent Likelihood (1–5)
                                    </label>
                                    <input
                                        aria-label="Default Inherent Likelihood"
                                        type="number"
                                        min={1}
                                        max={5}
                                        className="form-input text-sm"
                                        value={form.inherent_likelihood}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                inherent_likelihood:
                                                    e.target.value,
                                            })
                                        }
                                    />
                                </div>
                                <div>
                                    <label className="mb-1 block text-xs font-medium text-gray-700">
                                        Default Inherent Impact (1–5)
                                    </label>
                                    <input
                                        aria-label="Default Inherent Impact"
                                        type="number"
                                        min={1}
                                        max={5}
                                        className="form-input text-sm"
                                        value={form.inherent_impact}
                                        onChange={(e) =>
                                            setForm({
                                                ...form,
                                                inherent_impact: e.target.value,
                                            })
                                        }
                                    />
                                </div>
                                <div className="md:col-span-2 flex justify-end">
                                    <button
                                        type="submit"
                                        disabled={submitting || !form.title}
                                        className="btn-primary text-xs"
                                    >
                                        {submitting
                                            ? "Creating…"
                                            : "Create Risk & Add to RCSA"}
                                    </button>
                                </div>
                            </div>
                        )}
                    </form>
                )}
            </div>
        </div>
    );
}
