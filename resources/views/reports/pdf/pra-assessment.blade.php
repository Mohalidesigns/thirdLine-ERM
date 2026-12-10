<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $praRequest->reference_code }} — PRA Report</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1e293b; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        h2 { font-size: 13px; margin-top: 16px; border-bottom: 1px solid #cbd5e1; padding-bottom: 3px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; text-align: left; font-size: 10px; }
        th { background: #f8fafc; }
        .footer-sign { margin-top: 24px; border-top: 2px solid #0f172a; padding-top: 8px; font-size: 10px; }
    </style>
</head>
<body>
    <h1>Product &amp; Project Risk Assessment: {{ $praRequest->reference_code }}</h1>
    <p><strong>Title:</strong> {{ $praRequest->title }} | <strong>Status:</strong> {{ $praRequest->status }} | <strong>Overall Rating:</strong> {{ $assessment->overall_rating ?? $praRequest->overall_rating ?? 'Unrated' }}</p>
    <p><strong>Recommendation:</strong> {{ $assessment->recommendation ?? $praRequest->recommendation ?? '—' }}</p>
    @if(!empty($assessment?->recommendation_rationale))
        <p>{{ $assessment->recommendation_rationale }}</p>
    @endif

    <h2>Identified Risk Findings</h2>
    <table>
        <thead>
            <tr>
                <th>Title</th>
                <th>Category</th>
                <th>Score / Rating</th>
                <th>Mitigations</th>
            </tr>
        </thead>
        <tbody>
            @forelse(($assessment?->findings ?? []) as $finding)
                <tr>
                    <td>{{ $finding->title }}</td>
                    <td>{{ $finding->risk_category ?? '—' }}</td>
                    <td>{{ $finding->computed_rating }} ({{ $finding->computed_score }})</td>
                    <td>{{ is_array($finding->mitigations) ? implode('; ', $finding->mitigations) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="4">No findings recorded.</td></tr>
            @endforelse
        </tbody>
    </table>

    @if(($praRequest->conditions ?? collect())->isNotEmpty())
        <h2>Approval Conditions</h2>
        <ul>
            @foreach($praRequest->conditions as $cond)
                <li><strong>{{ $cond->title }}</strong> (Due: {{ $cond->due_date?->toDateString() ?? 'TBD' }}, Status: {{ $cond->status }})</li>
            @endforeach
        </ul>
    @endif

    @if(($wordCopy ?? false))
        <p><strong>UNSIGNED WORD COPY — not the signed record. The approval attestations are held in Atheris ERM against {{ $praRequest->reference_code }}, assessment version {{ $assessment->version_number }}.</strong></p>
    @endif

    @if(($praRequest->signatures ?? collect())->isNotEmpty())
        <div class="footer-sign">
            <strong>Approval attestations</strong>
            @foreach($praRequest->signatures as $sig)
                <p>
                    Signed (in-app attestation) — {{ $sig->signer_name_snapshot }}, {{ $sig->signer_role_snapshot }}, {{ $sig->approval_level_name }},
                    {{ $sig->signed_at?->format('Y-m-d H:i:s') }} UTC, time recorded by the system clock.
                    Decision: {{ str_replace('_', ' ', $sig->decision) }}. Assessment version {{ $sig->assessment_version_number }}.
                    <br><em>{{ $sig->statement }}</em>
                </p>
            @endforeach
        </div>
    @endif
</body>
</html>
