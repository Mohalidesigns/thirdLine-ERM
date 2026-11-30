@if ($data['total_open'] === 0)
    <div class="empty">No issues are currently open or in progress.</div>
@else
    <p class="muted" style="font-size: 8pt;">
        Age is measured from the date the issue was raised to the position date on the cover.
    </p>

    <table class="data fixed">
        <thead>
            <tr>
                <th style="width: 60%;">Age band</th>
                <th style="width: 20%;" class="num">Open issues</th>
                <th style="width: 20%;" class="num">Share</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['buckets'] as $band => $count)
                <tr>
                    <td>{{ $band }}</td>
                    <td class="num">{{ number_format($count) }}</td>
                    <td class="num">
                        {{ $data['total_open'] > 0 ? number_format($count / $data['total_open'] * 100, 1).'%' : '—' }}
                    </td>
                </tr>
            @endforeach
            <tr style="font-weight: bold; background: #f4f6f8;">
                <td>Total</td>
                <td class="num">{{ number_format($data['total_open']) }}</td>
                <td class="num">100.0%</td>
            </tr>
        </tbody>
    </table>

    <p style="font-size: 8pt;">
        <strong>{{ number_format($data['overdue']) }}</strong> of these have passed their remediation due date.
    </p>

    <h2>Oldest open issues</h2>
    <table class="data fixed">
        <thead>
            <tr>
                <th style="width: 14%;">Reference</th>
                <th style="width: 34%;">Issue</th>
                <th style="width: 15%;">Owner</th>
                <th style="width: 12%;">Priority</th>
                <th style="width: 12.5%;">Raised</th>
                <th style="width: 12.5%;">Due</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['oldest'] as $issue)
                <tr>
                    <td>{{ $issue->issue_reference }}</td>
                    <td>{{ \Illuminate\Support\Str::limit($issue->title, 70) }}</td>
                    <td>{{ $issue->owner?->name ?? 'Unassigned' }}</td>
                    <td>{{ ucfirst(strtolower((string) $issue->priority)) }}</td>
                    <td class="nowrap">{{ $issue->created_at?->format('d M Y') ?? '—' }}</td>
                    <td class="nowrap">
                        {{ $issue->remediation_due_date
                            ? \Carbon\Carbon::parse($issue->remediation_due_date)->format('d M Y')
                            : '—' }}
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif
