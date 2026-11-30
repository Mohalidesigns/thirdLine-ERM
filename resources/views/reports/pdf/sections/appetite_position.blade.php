@if ($data['appetites']->isEmpty())
    <div class="empty">
        No risk appetite statements have been set. The Board cannot be shown a position against an appetite that does
        not exist in the system.
    </div>
@else
    <table class="data fixed">
        <thead>
            <tr>
                <th style="width: 13%;">Category</th>
                <th style="width: 11%;">Appetite</th>
                <th style="width: 27%;">Statement</th>
                <th style="width: 15%;">Tolerance metric</th>
                <th style="width: 12%;" class="num">Target</th>
                <th style="width: 10%;" class="num">Current</th>
                <th style="width: 12%;">Position</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($data['appetites'] as $appetite)
                @php
                    // "Within" is only asserted when both a limit and a current
                    // position are recorded. Anything else reads as not
                    // measured — never as compliant by default.
                    $current = $appetite->current_position;
                    $limit = $appetite->max_tolerance;
                    $state = ($current === null || $limit === null)
                        ? null
                        : ((float) $current <= (float) $limit);
                @endphp
                <tr>
                    <td>{{ $appetite->category?->name ?? '—' }}</td>
                    <td>{{ ucfirst((string) $appetite->appetite_level) }}</td>
                    <td>{{ \Illuminate\Support\Str::limit((string) $appetite->appetite_statement, 160) }}</td>
                    <td>{{ $appetite->tolerance_metric ?? '—' }}</td>
                    <td class="num wrap">
                        {{ $limit !== null ? \App\Support\MeasuredValue::format($limit, $appetite->unit_of_measure) : '—' }}
                    </td>
                    <td class="num wrap">{{ $current !== null ? \App\Support\MeasuredValue::format($current, $appetite->unit_of_measure) : '—' }}</td>
                    <td>
                        @if ($state === null)
                            <span class="muted">Not measured</span>
                        @elseif ($state)
                            <span class="badge badge-low">Within</span>
                        @else
                            <span class="badge badge-critical">Breached</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="note">
        A category shows "Not measured" where either the tolerance limit or the current position is absent. It is not
        counted as compliant.
    </div>
@endif
