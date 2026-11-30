@if ($data['total'] === 0)
    <div class="empty">No regulatory filing deadlines are recorded.</div>
@else
    @if ($data['overdue']->isNotEmpty())
        <h2 style="color: #a02222;">Overdue filings</h2>
        <table class="data fixed">
            <thead>
                <tr>
                    <th style="width: 14%;">Regulator</th>
                    <th style="width: 42%;">Return</th>
                    <th style="width: 14%;">Frequency</th>
                    <th style="width: 14%;">Due</th>
                    <th style="width: 16%;">Responsible</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['overdue'] as $deadline)
                    <tr>
                        <td>{{ $deadline->regulator }}</td>
                        <td>{{ $deadline->title }}</td>
                        <td>{{ ucfirst((string) $deadline->frequency) }}</td>
                        <td class="nowrap">{{ $deadline->deadline_date?->format('d M Y') }}</td>
                        <td>{{ $deadline->responsible?->name ?? 'Unassigned' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Due within 90 days</h2>
    @if ($data['upcoming']->isEmpty())
        <p>Nothing falls due in the next 90 days.</p>
    @else
        <table class="data fixed">
            <thead>
                <tr>
                    <th style="width: 14%;">Regulator</th>
                    <th style="width: 42%;">Return</th>
                    <th style="width: 14%;">Frequency</th>
                    <th style="width: 14%;">Due</th>
                    <th style="width: 16%;">Responsible</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($data['upcoming'] as $deadline)
                    <tr>
                        <td>{{ $deadline->regulator }}</td>
                        <td>{{ $deadline->title }}</td>
                        <td>{{ ucfirst((string) $deadline->frequency) }}</td>
                        <td class="nowrap">{{ $deadline->deadline_date?->format('d M Y') }}</td>
                        <td>{{ $deadline->responsible?->name ?? 'Unassigned' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endif
