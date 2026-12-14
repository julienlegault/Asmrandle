@php
    $pct = fn ($value) => $value === null ? '—' : number_format($value, 1).'%';
    $players = $insights['players'];
    $modes = $insights['modes'];
    $speed = $insights['speed']['buckets'];
    $suspicious = $insights['suspicious'];
    $hours = $insights['playTimes']['hours'];
    $weekdays = $insights['playTimes']['weekdays'];
    $peakHour = max(1, max($hours));
    $peakWeekday = max(1, max(array_column($weekdays, 'count')));
    $gap = $modes['scoreGap'];
@endphp
<div class="panel insights">
    <h2>Player &amp; Game Insights</h2>
    <p class="muted">Last {{ $insights['windowDays'] }} game days ({{ $insights['from'] }} to {{ $insights['to'] }}). Devices are browser IDs, not accounts. Play times are UTC.</p>

    <div class="insight-section">
        <h3>Players</h3>
        <p class="muted">Click a device stat to graph it over the last 30 days.</p>
        <div class="stats-grid">
            <div class="stat" data-metric="activeDevices" data-label="Average daily active devices"><div class="stat-label">Average daily active devices</div><strong>{{ number_format($players['averageDaily'], 1) }}</strong></div>
            <div class="stat"><div class="stat-label">Unique devices</div><strong>{{ number_format($players['uniqueDevices']) }}</strong></div>
            <div class="stat" data-metric="newDevices" data-label="New devices per day"><div class="stat-label">New devices</div><strong>{{ number_format($players['newDevices']) }}</strong></div>
            <div class="stat" data-metric="returningDevices" data-label="Returning devices per day"><div class="stat-label">Returning devices</div><strong>{{ $pct($players['returningRate']) }}</strong></div>
            <div class="stat"><div class="stat-label">Next-day retention</div><strong>{{ $pct($players['retention'][0]['rate']) }}</strong></div>
            <div class="stat"><div class="stat-label">7-day retention</div><strong>{{ $pct($players['retention'][1]['rate']) }}</strong></div>
        </div>
    </div>

    <div class="insight-section">
        <h3>Engagement: days played per device</h3>
        <table class="insight-table">
            <thead><tr><th>Days played</th><th>Devices</th><th>Share</th><th></th></tr></thead>
            <tbody>
            @foreach ($players['spread'] as $bucket)
                <tr>
                    <td>{{ $bucket['label'] }}</td>
                    <td>{{ number_format($bucket['count']) }}</td>
                    <td>{{ $pct($bucket['rate']) }}</td>
                    <td class="bar-cell"><span class="meter"><span style="width: {{ $bucket['rate'] ?? 0 }}%"></span></span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="insight-section">
        <h3>Play times (games and practice)</h3>
        <div class="hour-chart" aria-label="Plays by hour, UTC">
            @foreach ($hours as $hour => $count)
                <div class="hour-bar" title="{{ sprintf('%02d', $hour) }}:00 UTC: {{ $count }}">
                    <span style="height: {{ round($count / $peakHour * 100) }}%"></span>
                    <small>{{ $hour }}</small>
                </div>
            @endforeach
        </div>
        <table class="insight-table">
            <thead><tr><th>Weekday</th><th>Plays</th><th></th></tr></thead>
            <tbody>
            @foreach ($weekdays as $day)
                <tr>
                    <td>{{ $day['label'] }}</td>
                    <td>{{ number_format($day['count']) }}</td>
                    <td class="bar-cell"><span class="meter"><span style="width: {{ round($day['count'] / $peakWeekday * 100) }}%"></span></span></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="insight-section">
        <h3>Regular vs Hard</h3>
        <table class="insight-table">
            <thead><tr><th>Mode</th><th>Games</th><th>Share</th><th>Average score</th><th>Perfect 10s</th></tr></thead>
            <tbody>
            @foreach ($modes['byMode'] as $label => $mode)
                <tr>
                    <td>{{ $label }}</td>
                    <td>{{ number_format($mode['count']) }}</td>
                    <td>{{ $pct($mode['share']) }}</td>
                    <td>{{ $mode['averageScore'] === null ? '—' : number_format($mode['averageScore'], 2) }}</td>
                    <td>{{ $pct($mode['perfectRate']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="muted">Score gap (Hard minus Regular average): {{ $gap === null ? '—' : ($gap > 0 ? '+' : '').number_format($gap, 2) }}</p>
    </div>

    <div class="insight-section">
        <h3>Speed vs accuracy</h3>
        <table class="insight-table">
            <thead><tr><th>Run time</th><th>Games</th><th>Average score</th><th>Perfect 10s</th></tr></thead>
            <tbody>
            @foreach ($speed as $bucket)
                <tr>
                    <td>{{ $bucket['label'] }}</td>
                    <td>{{ number_format($bucket['count']) }}</td>
                    <td>{{ $bucket['averageScore'] === null ? '—' : number_format($bucket['averageScore'], 2) }}</td>
                    <td>{{ $pct($bucket['perfectRate']) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="insight-section">
        <h3>Suspicious submissions</h3>
        <div class="stats-grid">
            <div class="stat"><div class="stat-label">Flagged submissions</div><strong>{{ number_format($suspicious['total']) }}</strong></div>
            <div class="stat"><div class="stat-label">Perfect under 33 s</div><strong>{{ number_format($suspicious['fastPerfects']) }}</strong></div>
            <div class="stat"><div class="stat-label">Repeat submissions on a day</div><strong>{{ number_format($suspicious['repeatSubmissions']) }}</strong></div>
        </div>
        @if ($suspicious['rows'])
            <table class="insight-table">
                <thead><tr><th>Date</th><th>Device</th><th>Mode</th><th>Score</th><th>Time</th><th>Reason</th></tr></thead>
                <tbody>
                @foreach ($suspicious['rows'] as $row)
                    <tr>
                        <td>{{ $row['date'] }}</td>
                        <td><code>{{ $row['device'] }}</code></td>
                        <td>{{ $row['mode'] }}</td>
                        <td>{{ $row['score'] }}</td>
                        <td>{{ $row['seconds'] === null ? '—' : number_format($row['seconds'], 1).' s' }}</td>
                        <td>{{ $row['reasons'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            @if ($suspicious['total'] > count($suspicious['rows']))
                <p class="muted">Showing the {{ count($suspicious['rows']) }} most recent of {{ number_format($suspicious['total']) }}.</p>
            @endif
        @endif
    </div>
</div>
