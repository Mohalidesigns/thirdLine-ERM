import { useState } from 'react';
import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import PageHeader from '@thirdline/ui/Components/PageHeader';
import StatusBadge from '@thirdline/ui/Components/StatusBadge';
import TierBadge from '@/Components/Tprm/TierBadge';
import tryRoute from '@thirdline/ui/lib/tryRoute';

/**
 * The Third-Party Profile (TRD §11).
 *
 * The header carries the aggregate residual, a tier chip per engagement and
 * the data-confidence badge. Where a figure has not been computed it says so
 * — "Not scored" rather than 0.0 — because an unscored vendor does not have a
 * residual risk of nought and the product's standard §5 forbids showing one.
 */
export default function Show({ thirdParty, engagements = [], certificates = null, portalAccess = null, can = {} }) {
    const [tab, setTab] = useState('overview');
    const editUrl = tryRoute('tprm.third-parties.edit', thirdParty.uuid);
    const intakeUrl = tryRoute('tprm.intake.create');

    const portalCount = (portalAccess?.users?.length ?? 0) + (portalAccess?.invitations?.filter((i) => i.status === 'pending')?.length ?? 0);

    const tabs = [
        ['overview', 'Overview'],
        ['engagements', `Engagements (${engagements.length})`],
        ['contacts', `Contacts & Ownership (${(thirdParty.contacts?.length ?? 0) + (thirdParty.ownership?.length ?? 0)})`],
        ['portal', `Portal Access (${portalCount})`],
        ['locations', `Locations (${thirdParty.locations?.length ?? 0})`],
    ];

    if (can.viewEvidence) {
        // Labelled by what is WRONG rather than by how many certificates are
        // held. A tab reading "Certificates (7)" invites nobody to open it;
        // one reading "2 missing" is the whole point of the register.
        const gaps = (certificates?.missing_expected ?? 0) + (certificates?.expired ?? 0);
        tabs.push(['certificates', gaps > 0 ? `Certificates (${gaps} to chase)` : 'Certificates']);
    }

    return (
        <AppLayout title={thirdParty.legal_name}>
            <Head title={thirdParty.legal_name} />

            <PageHeader
                title={thirdParty.legal_name}
                subtitle={
                    <span className="flex flex-wrap items-center gap-2">
                        {thirdParty.registration_number && <span className="font-mono text-xs">RC {thirdParty.registration_number}</span>}
                        {thirdParty.category && <><span className="text-gray-300">·</span><span>{thirdParty.category}</span></>}
                        {thirdParty.country_of_incorporation && <><span className="text-gray-300">·</span><span>{thirdParty.country_of_incorporation}</span></>}
                    </span>
                }
                actions={
                    <div className="flex items-center gap-2">
                        <StatusBadge status={thirdParty.status} />
                        {can.raiseIntake && intakeUrl && (
                            <a href={`${intakeUrl}?third_party=${thirdParty.id}`} className="btn-secondary text-sm">
                                Raise an intake
                            </a>
                        )}
                        {can.edit && editUrl && <a href={editUrl} className="btn-primary text-sm">Edit</a>}
                    </div>
                }
            />

            <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <Tile label="Aggregate residual" value={thirdParty.aggregate_residual ?? 'Not scored'} />
                <Tile label="Data confidence" value={thirdParty.data_confidence ?? 'Not assessed'} />
                <Tile label="Live engagements" value={engagements.length} />
                <Tile label="Last screened" value={thirdParty.last_screened_at ?? 'Never'} />
            </div>

            <div className="mb-4 flex flex-wrap gap-1 border-b border-gray-200">
                {tabs.map(([key, label]) => (
                    <button
                        key={key}
                        type="button"
                        onClick={() => setTab(key)}
                        className={`px-3 py-2 text-sm font-medium ${
                            tab === key ? 'border-b-2 border-blue-600 text-blue-700' : 'text-gray-500 hover:text-gray-700'
                        }`}
                    >
                        {label}
                    </button>
                ))}
            </div>

            {tab === 'overview' && (
                <div className="card p-5">
                    <dl className="grid grid-cols-2 gap-x-8 gap-y-4 text-sm lg:grid-cols-3">
                        <Field label="Legal name" value={thirdParty.legal_name} />
                        <Field label="Trading name" value={thirdParty.trading_name} />
                        <Field label="Entity type" value={thirdParty.entity_type} />
                        <Field label="RC number" value={thirdParty.registration_number} />
                        <Field label="TIN" value={thirdParty.tax_id} />
                        <Field label="LEI" value={thirdParty.lei} />
                        <Field label="Country of incorporation" value={thirdParty.country_of_incorporation} />
                        <Field label="Country of HQ" value={thirdParty.country_of_hq} />
                        <Field label="Website" value={thirdParty.website} />
                        <Field label="Ultimate parent" value={thirdParty.ultimate_parent} />
                        <Field label="Intra-group" value={thirdParty.is_intra_group ? 'Yes' : 'No'} />
                        <Field label="Category" value={thirdParty.category} />
                        {/* FR-TPR-06: neither owner may be vacant while the entity is
                            active, so an empty one is called out rather than dashed. */}
                        <Field label="Relationship owner" value={thirdParty.relationship_owner} warnIfEmpty />
                        <Field label="Oversight owner" value={thirdParty.oversight_owner} warnIfEmpty />
                    </dl>
                    {thirdParty.notes && (
                        <div className="mt-6 border-t border-gray-100 pt-4">
                            <h4 className="text-xs font-medium uppercase tracking-wide text-gray-500">Notes</h4>
                            <p className="mt-1 whitespace-pre-line text-sm text-gray-700">{thirdParty.notes}</p>
                        </div>
                    )}
                </div>
            )}

            {tab === 'engagements' && (
                <div className="card p-5">
                    {engagements.length ? (
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Reference</th>
                                    <th>Engagement</th>
                                    <th>Tier</th>
                                    <th>Status</th>
                                    <th className="text-right">Inherent</th>
                                    <th className="text-right">Residual</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {engagements.map((e) => (
                                    <tr key={e.id}>
                                        <td>
                                            <a href={e.url} className="font-mono text-xs text-blue-700 hover:underline">{e.reference}</a>
                                        </td>
                                        <td>{e.name}</td>
                                        <td><TierBadge tier={e.tier} label={e.tier_label} size="sm" /></td>
                                        <td><StatusBadge status={e.status} /></td>
                                        <td className="text-right tabular-nums">{e.inherent_score ?? '—'}</td>
                                        <td className="text-right tabular-nums text-gray-500">
                                            {e.residual_score ?? 'Not yet scored'}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : (
                        <p className="text-sm text-gray-500">
                            No engagements yet. Risk is assessed per engagement, so this third party has no
                            tier until one is raised.
                        </p>
                    )}
                </div>
            )}

            {tab === 'contacts' && (
                <div className="grid gap-6 lg:grid-cols-2">
                    <div className="card p-5">
                        <h3 className="mb-3 text-sm font-semibold text-gray-900">Contacts</h3>
                        {thirdParty.contacts?.length ? (
                            <ul className="divide-y divide-gray-100 text-sm">
                                {thirdParty.contacts.map((c) => (
                                    <li key={c.id} className="py-2">
                                        <p className="font-medium text-gray-900">{c.name}</p>
                                        <p className="text-xs capitalize text-gray-500">{c.role_type?.replace('_', ' ')}</p>
                                        {c.email && <p className="text-xs text-gray-600">{c.email}</p>}
                                    </li>
                                ))}
                            </ul>
                        ) : <p className="text-sm text-gray-500">No contacts recorded.</p>}
                    </div>

                    <div className="card p-5">
                        <h3 className="mb-3 text-sm font-semibold text-gray-900">Ownership and control</h3>
                        <p className="mb-3 text-xs text-gray-500">
                            Directors and beneficial owners are screened individually — CBN AML/CFT Reg. 29.
                        </p>
                        {thirdParty.ownership?.length ? (
                            <ul className="divide-y divide-gray-100 text-sm">
                                {thirdParty.ownership.map((o) => (
                                    <li key={o.id} className="flex items-center justify-between py-2">
                                        <span>
                                            <span className="font-medium text-gray-900">{o.holder_name}</span>
                                            <span className="ml-2 text-xs capitalize text-gray-500">{o.relationship}</span>
                                        </span>
                                        <span className="flex items-center gap-2 text-xs">
                                            {o.percentage && <span className="tabular-nums text-gray-600">{o.percentage}%</span>}
                                            {o.is_pep && (
                                                <span className="rounded bg-amber-100 px-1.5 py-0.5 font-medium text-amber-800">PEP</span>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        ) : <p className="text-sm text-gray-500">No ownership recorded.</p>}
                    </div>
                </div>
            )}

            {tab === 'portal' && (
                <PortalAccessTab portalAccess={portalAccess} canInvite={Boolean(can.edit)} />
            )}

            {tab === 'locations' && (
                <div className="card p-5">
                    {thirdParty.locations?.length ? (
                        <table className="data-table">
                            <thead>
                                <tr>
                                    <th>Role</th>
                                    <th>City</th>
                                    <th>Country</th>
                                    <th>Data processing</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-gray-100">
                                {thirdParty.locations.map((l) => (
                                    <tr key={l.id}>
                                        <td className="capitalize">{l.role?.replace('_', ' ')}</td>
                                        <td>{l.city ?? '—'}</td>
                                        <td>{l.country ?? '—'}</td>
                                        <td>{l.is_data_processing_location ? 'Yes' : 'No'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    ) : <p className="text-sm text-gray-500">No locations recorded.</p>}
                </div>
            )}

            {tab === 'certificates' && <CertificateRegister register={certificates} />}
        </AppLayout>
    );
}

/**
 * The certificate register — FR-DDL-07.
 *
 * It enumerates the certificates we EXPECT and reports each as held, expired
 * or missing. A list of uploaded files can only answer "what do we have"; the
 * question a reviewer has is "what is missing", and an absence never appears
 * in a list of presences.
 */
function CertificateRegister({ register }) {
    if (!register) {
        return <div className="card p-5 text-sm text-gray-500">Loading the certificate register…</div>;
    }

    const { certificates = [], missing_expected: missing = 0, expired = 0 } = register;

    return (
        <div className="space-y-4">
            {(missing > 0 || expired > 0) && (
                <div className="rounded-md border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
                    {missing > 0 && <p>{missing} expected certificate(s) are not held.</p>}
                    {expired > 0 && <p>{expired} certificate(s) on file have lapsed and not been replaced.</p>}
                </div>
            )}

            <div className="card divide-y divide-gray-100">
                {certificates.map((entry) => (
                    <div key={entry.code} className="p-5">
                        <div className="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <p className="text-sm font-semibold text-gray-900">{entry.label}</p>
                                {entry.note && <p className="mt-0.5 text-xs text-gray-500">{entry.note}</p>}
                                {entry.expectation_basis && (
                                    <p className="mt-0.5 text-xs text-gray-500">{entry.expectation_basis}</p>
                                )}
                            </div>
                            <CertificateStatus status={entry.status} />
                        </div>

                        {entry.document && (
                            <dl className="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 text-sm lg:grid-cols-4">
                                <Field label="Issuer" value={entry.document.issuer} />
                                <Field label="Issued" value={entry.document.issue_date} />
                                <Field label="Expires" value={entry.document.valid_to ?? 'No expiry'} />
                                <div>
                                    <dt className="text-xs font-medium uppercase tracking-wide text-gray-500">Document</dt>
                                    <dd className="mt-0.5">
                                        <a href={entry.document.url} className="text-blue-700 underline">
                                            {entry.document.title}
                                        </a>
                                    </dd>
                                </div>
                            </dl>
                        )}

                        {entry.document?.scope_text && (
                            <p className="mt-3 border-l-2 border-gray-200 pl-3 text-xs italic text-gray-600">
                                “{entry.document.scope_text}”
                            </p>
                        )}

                        {(entry.scope_gaps ?? []).length > 0 && (
                            <div className="mt-3 rounded border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900">
                                <p className="font-medium">
                                    This certificate&rsquo;s scope does not appear to name every service we buy.
                                </p>
                                <ul className="mt-1 list-disc pl-5">
                                    {entry.scope_gaps.map((gap) => (
                                        <li key={gap.engagement}>
                                            {gap.engagement} — {gap.name}. Confirming the mismatch applies a
                                            ×{gap.modifier} modifier to the confidence in every answer it evidences.
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}

                        {(entry.superseded_or_expired ?? []).length > 0 && (
                            <p className="mt-2 text-xs text-gray-500">
                                Also on file: {entry.superseded_or_expired.map((doc) => doc.title).join(', ')}.
                            </p>
                        )}
                    </div>
                ))}
            </div>
        </div>
    );
}

function CertificateStatus({ status }) {
    const [label, tone] = {
        held: ['Held and current', 'bg-green-100 text-green-800'],
        expired: ['Lapsed', 'bg-red-100 text-red-800'],
        missing: ['Expected, not held', 'bg-amber-100 text-amber-800'],
        // Absent and not expected is not a gap, and does not get a colour that
        // says it is.
        not_held: ['Not held', 'bg-gray-100 text-gray-600'],
    }[status] ?? [status, 'bg-gray-100 text-gray-600'];

    return (
        <span className={`shrink-0 rounded-full px-2.5 py-0.5 text-xs font-medium ${tone}`}>
            {label}
        </span>
    );
}

function Tile({ label, value }) {
    return (
        <div className="card p-4">
            <p className="text-xs font-medium uppercase tracking-wide text-gray-500">{label}</p>
            <p className="mt-1 text-lg font-semibold text-gray-900">{value}</p>
        </div>
    );
}

function Field({ label, value, warnIfEmpty = false }) {
    const empty = value === null || value === undefined || value === '';

    return (
        <div>
            <dt className="text-xs font-medium uppercase tracking-wide text-gray-500">{label}</dt>
            <dd className={`mt-0.5 ${empty && warnIfEmpty ? 'font-medium text-amber-700' : 'text-gray-900'}`}>
                {empty ? (warnIfEmpty ? 'Not assigned' : '—') : value}
            </dd>
        </div>
    );
}

function PortalAccessTab({ portalAccess, canInvite }) {
    const users = portalAccess?.users ?? [];
    const invitations = portalAccess?.invitations ?? [];
    const roles = portalAccess?.roles ?? ['responder', 'admin'];
    const { data, setData, post, processing, errors, reset } = useForm({
        email: '',
        role: roles[0] ?? 'responder',
    });

    const submit = (e) => {
        e.preventDefault();
        if (!portalAccess?.invite_url) return;
        post(portalAccess.invite_url, {
            preserveScroll: true,
            onSuccess: () => reset('email'),
        });
    };

    return (
        <div className="space-y-6">
            {canInvite && portalAccess?.invite_url && (
                <div className="card p-5">
                    <h3 className="text-sm font-semibold text-gray-900">Invite to Vendor Portal</h3>
                    <p className="mt-1 text-xs text-gray-500">
                        Emails a single-use registration link so the vendor contact can set their password, enrol MFA,
                        and respond to assessments.
                    </p>
                    <form onSubmit={submit} className="mt-4 flex flex-wrap items-end gap-3">
                        <div className="min-w-[260px] flex-1">
                            <label className="form-label">Vendor contact email</label>
                            <input
                                aria-label="Vendor contact email"
                                type="email"
                                required
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="security@vendor.com"
                                className="form-input mt-1 w-full"
                            />
                            {errors.email && <p className="form-error">{errors.email}</p>}
                        </div>
                        <div className="w-40">
                            <label className="form-label">Portal role</label>
                            <select
                                aria-label="Portal role"
                                value={data.role}
                                onChange={(e) => setData('role', e.target.value)}
                                className="form-select mt-1 w-full capitalize"
                            >
                                {roles.map((r) => (
                                    <option key={r} value={r}>
                                        {r}
                                    </option>
                                ))}
                            </select>
                            {errors.role && <p className="form-error">{errors.role}</p>}
                        </div>
                        <button type="submit" disabled={processing} className="btn-primary text-sm">
                            {processing ? 'Sending...' : 'Send invitation'}
                        </button>
                    </form>
                    {portalAccess?.sign_in_url && (
                        <p className="mt-3 text-xs text-gray-500">
                            Returning vendor sign-in URL:{' '}
                            <a
                                href={portalAccess.sign_in_url}
                                target="_blank"
                                rel="noreferrer"
                                className="font-mono text-blue-700 hover:underline"
                            >
                                {portalAccess.sign_in_url}
                            </a>
                        </p>
                    )}
                </div>
            )}

            <div className="card p-5">
                <h3 className="text-sm font-semibold text-gray-900">Active portal users ({users.length})</h3>
                {users.length === 0 ? (
                    <p className="mt-2 text-sm text-gray-500">No vendor contacts have registered yet.</p>
                ) : (
                    <table className="data-table mt-3">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>MFA</th>
                                <th>Last login</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {users.map((u) => (
                                <tr key={u.id}>
                                    <td className="font-medium text-gray-900">{u.name}</td>
                                    <td className="font-mono text-xs text-gray-700">{u.email}</td>
                                    <td><StatusBadge status={u.status} /></td>
                                    <td className="capitalize text-xs text-gray-600">{u.mfa_method ?? 'email'}</td>
                                    <td className="text-xs text-gray-500">{u.last_login_at ?? 'Never'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>

            <div className="card p-5">
                <h3 className="text-sm font-semibold text-gray-900">Invitations ({invitations.length})</h3>
                {invitations.length === 0 ? (
                    <p className="mt-2 text-sm text-gray-500">No portal invitations sent yet.</p>
                ) : (
                    <table className="data-table mt-3">
                        <thead>
                            <tr>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Sent</th>
                                <th>Expires</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-gray-100">
                            {invitations.map((inv) => (
                                <tr key={inv.id}>
                                    <td className="font-mono text-xs text-gray-800">{inv.email}</td>
                                    <td className="capitalize text-xs text-gray-600">{inv.role}</td>
                                    <td><StatusBadge status={inv.status} /></td>
                                    <td className="text-xs text-gray-500">{inv.sent_at ?? '—'}</td>
                                    <td className="text-xs text-gray-500">{inv.expires_at ?? '—'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                )}
            </div>
        </div>
    );
}
