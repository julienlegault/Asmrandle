@php
    $pct = fn ($value) => $value === null ? '—' : number_format($value, 1).'%';
    $players = $insights['players'];
    $modes = $insights['modes'];
    $speed = $insights['speed']['buckets'];
    $suspicious = $insights['suspicious'];
    $topPlayers = $insights['topPlayers']['players'];
    $weekdays = $insights['playTimes']['weekdays'];
    $peakWeekday = max(array_column($weekdays, 'average'));
    $bestDay = null;
    foreach ($weekdays as $day) {
        if ($day['count'] > 0 && ($bestDay === null || $day['average'] > $bestDay['average'])) $bestDay = $day;
    }
    $bestSpeed = null;
    foreach ($speed as $bucket) {
        if ($bucket['averageScore'] !== null && ($bestSpeed === null || $bucket['averageScore'] > $bestSpeed['averageScore'])) $bestSpeed = $bucket;
    }
    $gap = $modes['scoreGap'];
    $suspiciousDetails = [
        ['id' => 'flagged', 'label' => 'Flagged submissions', 'total' => $suspicious['total'], 'rows' => $suspicious['rows']],
        ['id' => 'fast-perfect', 'label' => 'Perfect under 33 s', 'total' => $suspicious['fastPerfects'], 'rows' => $suspicious['fastRows']],
        ['id' => 'repeat-submissions', 'label' => 'Repeat submissions on a day', 'total' => $suspicious['repeatSubmissions'], 'rows' => $suspicious['repeatRows']],
    ];
@endphp
<div class="panel insights" data-from="{{ $insightsFrom }}" data-to="{{ $insightsTo }}">
    <div class="range-header">
        <h2>Player &amp; Game Insights</h2>
        <form class="range-form" method="get" action="{{ route('admin.dashboard', absolute: false) }}">
            <input type="hidden" name="date" value="{{ $date }}">
            @if ($customStats)
                <input type="hidden" name="stats_from" value="{{ $statsFrom }}">
                <input type="hidden" name="stats_to" value="{{ $statsTo }}">
            @endif
            <div class="range-presets" role="group" aria-label="Player and Game Insights date range">
                @foreach ($presetStarts as $days => $presetStart)
                    <button type="button" data-range-days="{{ $days }}" data-range-start="{{ $presetStart }}" aria-pressed="{{ $insightsFrom === $presetStart && $insightsTo === $gameDate ? 'true' : 'false' }}">{{ $days }} days</button>
                @endforeach
            </div>
            <label>Start date <input type="date" name="insights_from" value="{{ $insightsFrom }}" max="{{ $gameDate }}" required></label>
            <label>End date <input type="date" name="insights_to" value="{{ $insightsTo }}" max="{{ $gameDate }}" required></label>
            <span class="range-error" role="alert" hidden>Enter valid dates through the current game day, with start on or before end.</span>
        </form>
    </div>
    <div class="stats-grid">
        <div class="stat" data-metric="activeDevices" data-label="Average daily active devices"><div class="stat-label">Average daily active devices</div><strong>{{ number_format($players['averageDaily'], 1) }}</strong></div>
        <div class="stat"><div class="stat-label">Unique devices</div><strong>{{ number_format($players['uniqueDevices']) }}</strong></div>
        <div class="stat" data-metric="newDevices" data-label="New devices per day"><div class="stat-label">New devices</div><strong>{{ number_format($players['newDevices']) }}</strong></div>
        <div class="stat" data-metric="returningDevices" data-label="Returning devices per day"><div class="stat-label">Returning devices</div><strong>{{ $pct($players['returningRate']) }}</strong></div>
        <div class="stat"><div class="stat-label">Next-day retention</div><strong>{{ $pct($players['retention'][0]['rate']) }}</strong></div>
        <button type="button" class="stat" data-detail-dialog="engagement-dialog" aria-haspopup="dialog" aria-controls="engagement-dialog"><span class="stat-label">7-day retention</span><strong>{{ $pct($players['retention'][1]['rate']) }}</strong></button>
        <button type="button" class="stat" data-detail-dialog="top-player-dialog" aria-haspopup="dialog" aria-controls="top-player-dialog"><span class="stat-label">Top Player</span><strong>{{ $topPlayers ? number_format($topPlayers[0]['daysPlayed']).' days' : '—' }}</strong></button>
        <button type="button" class="stat" data-detail-dialog="playtime-dialog" aria-haspopup="dialog" aria-controls="playtime-dialog"><span class="stat-label">Most Common Playtime</span><strong id="most-common-playtime" class="duration-value">—</strong></button>
        <button type="button" class="stat" data-detail-dialog="weekday-dialog" aria-haspopup="dialog" aria-controls="weekday-dialog"><span class="stat-label">Most Common Day</span><strong class="duration-value">{{ $bestDay['label'] ?? '—' }}</strong></button>
        <button type="button" class="stat" data-detail-dialog="mode-dialog" aria-haspopup="dialog" aria-controls="mode-dialog"><span class="stat-label">Score Gap</span><strong>{{ $gap === null ? '—' : ($gap > 0 ? '+' : '').number_format($gap, 2) }}</strong></button>
        <button type="button" class="stat" data-detail-dialog="speed-dialog" aria-haspopup="dialog" aria-controls="speed-dialog"><span class="stat-label">Most Accurate Speed</span><strong class="duration-value">{{ $bestSpeed['label'] ?? '—' }}</strong></button>
        @foreach ($suspiciousDetails as $detail)
            <button type="button" class="stat" data-detail-dialog="{{ $detail['id'] }}-dialog" aria-haspopup="dialog" aria-controls="{{ $detail['id'] }}-dialog"><span class="stat-label">{{ $detail['label'] }}</span><strong>{{ number_format($detail['total']) }}</strong></button>
        @endforeach
    </div>

    <dialog id="engagement-dialog" class="detail-dialog" aria-labelledby="engagement-title">
        <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
        <h2 id="engagement-title">Days played per device</h2>
        <p class="muted">{{ $insights['from'] }} to {{ $insights['to'] }} ({{ $insights['windowDays'] }} game days). Devices are browser IDs, not accounts.</p>
        <div class="insight-table-scroll"><table class="insight-table">
            <thead><tr><th>Days played</th><th>Devices</th><th>Share</th><th></th></tr></thead>
            <tbody>
            @foreach ($players['spread'] as $bucket)
                <tr><td>{{ $bucket['label'] }}</td><td>{{ number_format($bucket['count']) }}</td><td>{{ $pct($bucket['rate']) }}</td><td><span class="meter"><span style="width: {{ $bucket['rate'] ?? 0 }}%"></span></span></td></tr>
            @endforeach
            </tbody>
        </table></div>
    </dialog>

    <dialog id="top-player-dialog" class="detail-dialog top-player-dialog" aria-labelledby="top-player-title">
        <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
        <h2 id="top-player-title">Top players</h2>
        <p class="muted">Days played and daily average scores from {{ $insights['from'] }} to {{ $insights['to'] }}. Players are identified by the last 5 characters of their device ID.</p>
        <p class="muted">✨ First 10 of the day · 🏃🏻 Speedy (under 60 s) · ☑️ Score copied</p>
        @if ($topPlayers)
            <div class="top-player-layout" id="top-player" data-dates="{{ json_encode($insights['topPlayers']['dates'], JSON_THROW_ON_ERROR) }}" data-players="{{ json_encode($topPlayers, JSON_THROW_ON_ERROR) }}">
                <ol class="top-player-list">
                    @foreach ($topPlayers as $index => $player)
                        <li><button type="button" data-player-index="{{ $index }}" aria-pressed="{{ $index === 0 ? 'true' : 'false' }}"><code>{{ $player['label'] }}</code><span class="muted">{{ $player['daysPlayed'] }} days · {{ $player['games'] }} games</span></button></li>
                    @endforeach
                </ol>
                <div class="top-player-chart">
                    <canvas id="top-player-canvas" role="img" aria-label="Selected player's daily scores"></canvas>
                </div>
            </div>
        @else
            <p>No completed games in this range.</p>
        @endif
    </dialog>

    <dialog id="playtime-dialog" class="detail-dialog" aria-labelledby="playtime-title">
        <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
        <h2 id="playtime-title">Play times</h2>
        <p class="muted">Daily and practice plays from {{ $insights['from'] }} to {{ $insights['to'] }}, in your local time. The chart starts at the local time of the 06:00 UTC reset on {{ $insights['to'] }}.</p>
        <div class="hour-chart-scroll"><div id="local-hour-chart" class="hour-chart" role="img" data-minutes="{{ json_encode($insights['playTimes']['minutes'], JSON_THROW_ON_ERROR) }}" data-end-date="{{ $insights['to'] }}"></div></div>
    </dialog>

    <dialog id="weekday-dialog" class="detail-dialog" aria-labelledby="weekday-title">
        <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
        <h2 id="weekday-title">Average plays by game day</h2>
        <p class="muted">Daily and practice plays per weekday from {{ $insights['from'] }} to {{ $insights['to'] }}, starting at 06:00 UTC.</p>
        <div class="insight-table-scroll"><table class="insight-table">
            <thead><tr><th>Weekday</th><th>Average plays</th><th></th></tr></thead>
            <tbody>
            @foreach ($weekdays as $day)
                <tr><td>{{ $day['label'] }}</td><td>{{ number_format($day['average'], 1) }}</td><td><span class="meter"><span style="width: {{ $peakWeekday ? $day['average'] / $peakWeekday * 100 : 0 }}%"></span></span></td></tr>
            @endforeach
            </tbody>
        </table></div>
    </dialog>

    <dialog id="mode-dialog" class="detail-dialog" aria-labelledby="mode-title">
        <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
        <h2 id="mode-title">Regular vs Hard</h2>
        <p class="muted">Score gap: Hard minus Regular average.</p>
        <div class="insight-table-scroll"><table class="insight-table">
            <thead><tr><th>Mode</th><th>Games</th><th>Share</th><th>Average score</th><th>Perfect 10s</th></tr></thead>
            <tbody>
            @foreach ($modes['byMode'] as $label => $mode)
                <tr><td>{{ $label }}</td><td>{{ number_format($mode['count']) }}</td><td>{{ $pct($mode['share']) }}</td><td>{{ $mode['averageScore'] === null ? '—' : number_format($mode['averageScore'], 2) }}</td><td>{{ $pct($mode['perfectRate']) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </dialog>

    <dialog id="speed-dialog" class="detail-dialog" aria-labelledby="speed-title">
        <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
        <h2 id="speed-title">Speed vs accuracy</h2>
        <div class="insight-table-scroll"><table class="insight-table">
            <thead><tr><th>Run time</th><th>Games</th><th>Average score</th><th>Perfect 10s</th></tr></thead>
            <tbody>
            @foreach ($speed as $bucket)
                <tr><td>{{ $bucket['label'] }}</td><td>{{ number_format($bucket['count']) }}</td><td>{{ $bucket['averageScore'] === null ? '—' : number_format($bucket['averageScore'], 2) }}</td><td>{{ $pct($bucket['perfectRate']) }}</td></tr>
            @endforeach
            </tbody>
        </table></div>
    </dialog>

    @foreach ($suspiciousDetails as $detail)
        <dialog id="{{ $detail['id'] }}-dialog" class="detail-dialog" aria-labelledby="{{ $detail['id'] }}-title">
            <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
            <h2 id="{{ $detail['id'] }}-title">{{ $detail['label'] }}</h2>
            @if ($detail['rows'])
                <div class="insight-table-scroll"><table class="insight-table">
                    <thead><tr><th>Date</th><th>Device</th><th>Mode</th><th>Score</th><th>Time</th><th>Reason</th></tr></thead>
                    <tbody>
                    @foreach ($detail['rows'] as $row)
                        <tr><td>{{ $row['date'] }}</td><td><code>{{ $row['device'] }}</code></td><td>{{ $row['mode'] }}</td><td>{{ $row['score'] }}</td><td>{{ $row['seconds'] === null ? '—' : number_format($row['seconds'], 1).' s' }}</td><td>{{ $row['reasons'] }}</td></tr>
                    @endforeach
                    </tbody>
                </table></div>
                @if ($detail['total'] > count($detail['rows']))
                    <p class="muted">Showing the {{ count($detail['rows']) }} most recent of {{ number_format($detail['total']) }}.</p>
                @endif
            @else
                <p>No submissions in this category.</p>
            @endif
        </dialog>
    @endforeach
</div>
