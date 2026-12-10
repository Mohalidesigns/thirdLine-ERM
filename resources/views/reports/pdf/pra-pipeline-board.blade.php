<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>PRA Management Pipeline Report</title>
    <style>
        @page { size: A4 landscape; margin: 18mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1e293b; }
        h1 { font-size: 16px; margin-bottom: 4px; }
        .kpis { margin: 12px 0; }
        .kpi { display: inline-block; border: 1px solid #cbd5e1; padding: 8px 14px; margin-right: 10px; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { border: 1px solid #cbd5e1; padding: 6px; text-align: left; }
        th { background: #f1f5f9; }
    </style>
</head>
<body>
    <h1>Product &amp; Project Risk Assessment — Management Pipeline Report</h1>
    <p><strong>Scope:</strong> {{ ucfirst($dashboard['scope']) }} | <strong>Generated:</strong> {{ now()->toDateTimeString() }} UTC</p>

    <div class="kpis">
        <span class="kpi"><strong>Submitted:</strong> {{ $dashboard['metrics']['submitted_count'] }}</span>
        <span class="kpi"><strong>In Progress:</strong> {{ $dashboard['metrics']['in_progress_count'] }}</span>
        <span class="kpi"><strong>Completed:</strong> {{ $dashboard['metrics']['completed_count'] }}</span>
        <span class="kpi"><strong>Avg Turnaround:</strong> {{ $dashboard['metrics']['avg_turnaround_hours'] !== null ? $dashboard['metrics']['avg_turnaround_hours'].'h' : 'Not assessed' }}</span>
        <span class="kpi"><strong>SLA Breaches:</strong> {{ $dashboard['metrics']['sla_breaches'] }}</span>
    </div>

    <table>
        <thead>
            <tr>
                <th>Reference</th>
                <th>Title</th>
                <th>Department</th>
                <th>Status</th>
                <th>Rating</th>
                <th>SLA</th>
            </tr>
        </thead>
        <tbody>
            @forelse($dashboard['pipeline'] as $row)
                <tr>
                    <td>{{ $row['reference_code'] }}</td>
                    <td>{{ $row['title'] }}</td>
                    <td>{{ $row['department'] }}</td>
                    <td>{{ $row['status'] }}</td>
                    <td>{{ $row['overall_rating'] }}</td>
                    <td>{{ $row['sla_breached'] ? 'Breached' : 'On Track' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">No pipeline items in scope.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
