<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin dashboard - Asmrandle</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicons/admin-favicon.png">
    <style>
        * { box-sizing: border-box; }
        body { background: #171922; color: #f4f4f6; font: 16px system-ui, sans-serif; margin: 0; }
        main { max-width: 1200px; margin: auto; padding: 1.5rem; }
        header { display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; margin-bottom: 2rem; }
        header > div:first-child { flex: 1; }
        header h1 { margin: 0; }
        header h1 img { display: block; width: min(200px, 100%); height: auto; }
        header h1 + p { margin: 0.5rem 0 0 0; }
        button { padding: .6rem 1rem; cursor: pointer; font: inherit; }
        header form { flex-shrink: 0; }
        .panel { background: #242735; border-radius: .6rem; padding: 1.5rem; }
        .panel h2 { margin-top: 0; }
        .muted { color: #c3c6d1; }
        
        /* All-time stats panel */
        .all-time-stats { margin-bottom: 2rem; }
        .stats-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 1rem; }
        .stat { background: #1a1d26; border-radius: .4rem; padding: 1rem; text-align: center; }
        .stat[data-metric], .stat[data-detail-dialog] { cursor: pointer; box-shadow: inset 0 0 0 1px #8bb9ff; transition: background 0.2s, transform 0.2s; }
        .stat[data-metric]:hover, .stat[data-detail-dialog]:hover { background: #252c3c; transform: translateY(-2px); }
        .stat[data-detail-dialog]:focus-visible { outline: 2px solid #a9caff; outline-offset: 2px; }
        .stat strong { display: block; font-size: 1.8rem; margin-top: 0.5rem; }
        .stat strong.duration-value { font-size: 1.25rem; overflow-wrap: anywhere; }
        .stat-label { font-size: 0.9rem; color: #c3c6d1; }
        .range-header { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: start; gap: .75rem; padding-bottom: .75rem; }
        .range-form { display: flex; flex-wrap: wrap; align-items: end; gap: .5rem; }
        .range-form label { display: flex; flex-direction: column; font-size: .85rem; gap: .2rem; }
        .range-presets { display: flex; border: 1px solid #70758c; border-radius: .4rem; overflow: hidden; }
        .range-presets button { border: 0; border-right: 1px solid #70758c; border-radius: 0; color: #f4f4f6; background: #454b5e; font-size: .85rem; white-space: nowrap; }
        .range-presets button:last-child { border-right: 0; }
        .range-presets button[aria-pressed="true"] { background: #1a1d26; }
        .range-presets button:focus-visible { outline: 2px solid #a9caff; outline-offset: -2px; }
        .range-error { width: 100%; color: #ffaaaa; }
        .daily-summary { margin: 1rem 0; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); }
        button.stat { border: 0; color: inherit; width: 100%; }
        button.stat .stat-label { display: block; }
        .daily-legend { display: flex; gap: 1rem; margin-bottom: 1rem; font-size: 0.9rem; }
        
        /* Stat graph modal */
        .stat-graph-modal { display: none; position: fixed; inset: 0; z-index: 100; background: rgba(0,0,0,0.75); justify-content: center; align-items: center; padding: 1rem; }
        .stat-graph-modal.open { display: flex; }
        .stat-graph-modal-content { position: relative; background: #242735; border-radius: .6rem; padding: 1.5rem; max-width: 900px; width: 100%; max-height: 85vh; overflow-y: auto; }
        .stat-graph-modal h2 { margin-top: 0; color: #f4f4f6; }
        .stat-graph-container { position: relative; width: 100%; height: 350px; margin: 1rem 0; }
        .stat-graph-canvas { display: block; width: 100%; height: 100%; }
        .stat-graph-canvas.scrubbable { touch-action: none; cursor: crosshair; }
        .stat-graph-tooltip { position: absolute; background: rgba(0,0,0,0.9); color: #f4f4f6; padding: 0.5rem 0.75rem; border-radius: 0.3rem; font-size: 0.85rem; pointer-events: none; white-space: nowrap; display: none; z-index: 10; }
        .stat-graph-tooltip.visible { display: block; }
        .stat-graph-modal-close { position: absolute; top: 1rem; right: 1rem; background: none; border: none; color: #f4f4f6; font-size: 1.5rem; cursor: pointer; padding: 0.25rem 0.5rem; }
        .stat-graph-modal-close:hover { color: #aaa; }
        .detail-dialog { position: fixed; margin: auto; width: calc(100% - 2rem); max-width: 900px; max-height: 85vh; overflow-y: auto; border: 0; border-radius: .6rem; padding: 1.5rem; background: #242735; color: #f4f4f6; }
        .detail-dialog::backdrop { background: rgba(0,0,0,0.75); }
        .detail-dialog h2 { margin: 0 2rem 1rem 0; }
        .daily-score-dialog .chart { height: min(45vh, 360px); }
        .daily-score-dialog .bars { height: calc(100% - 3rem); }
        
        /* Content panels */
        .content-row { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-bottom: 2rem; }
        @media (max-width: 1000px) { .content-row { grid-template-columns: 1fr; } }
        @media (min-width: 701px) {
            main { max-width: none; padding: 1rem; }
            .stat-graph-modal-content { max-width: 94vw; }
            .stat-graph-container { height: 60vh; }
            .detail-dialog { max-width: 94vw; }
            .content-row { grid-template-columns: 1fr; }
        }
        
        .chart { display: flex; height: 190px; gap: .5rem; align-items: end; border-bottom: 1px solid #aaa; }
        .bar-group { flex: 1; min-width: 0; height: 100%; display: flex; flex-direction: column; justify-content: end; text-align: center; font-size: .75rem; }
        .bars { display: flex; justify-content: center; align-items: end; height: 145px; gap: 2px; }
        .bar { position: relative; width: 30%; max-width: 24px; min-height: 0; }
        .bar-label { position: absolute; bottom: calc(100% + .2rem); left: 50%; transform: translateX(-50%); white-space: nowrap; font-size: .65rem; color: #f4f4f6; font-weight: 600; }
        .regular { color: #8bb9ff; } .hard { color: #efad72; } .combined { color: #bde89f; }
        .bar, .legend span { background: currentColor; }
        .legend span { display: inline-block; width: .8rem; height: .8rem; margin-left: .8rem; }
        .pairs { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem; }
        .pair { border: 1px solid #555a70; border-radius: .5rem; padding: .8rem; }
        .images { display: flex; gap: .5rem; }
        .card { position: relative; width: 85px; padding: 0; border: 0; background: transparent; color: white; touch-action: manipulation; }
        .card > img { display: block; width: 100%; border-radius: .3rem; }
        .card .popularity { position: absolute; bottom: .2rem; left: .2rem; right: .2rem; background: rgba(0,0,0,.85); text-align: center; font-size: .8rem; padding: .15rem; }
        .card .preview { display: none; position: fixed; z-index: 10; top: 50%; left: 50%; transform: translate(-50%, -50%); width: min(320px, 75vw); max-height: 85vh; object-fit: contain; border-radius: .6rem; box-shadow: 0 0 0 100vmax rgba(0,0,0,.65); pointer-events: none; }
        .card:focus-visible .preview, .card.is-pressed .preview { display: block; }
        @media (hover: hover) { .card:hover .preview { display: block; } }
        .percentages { display: flex; gap: 1rem; margin-top: .6rem; font-weight: 600; }
        input { font: inherit; max-width: 100%; padding: .4rem; }
        .seeded-form label { display: block; margin: .5rem 0; }
        .seeded-form input[type="text"] { width: min(100%, 32rem); }
        .seeded-picker { display: flex; align-items: end; gap: .5rem; flex-wrap: wrap; }
        .seeded-picker label { flex: 1 1 15rem; }
        .seeded-picker input { width: 100%; }
        .seeded-suggestions { width: min(100%, 32rem); max-height: 16rem; overflow-y: auto; margin: .25rem 0; padding: 0; list-style: none; background: #1a1d26; border: 1px solid #70758c; border-radius: .3rem; }
        .seeded-suggestions[hidden] { display: none; }
        .seeded-suggestions [role="option"] { padding: .5rem; cursor: pointer; overflow-wrap: anywhere; }
        .seeded-suggestions [role="option"]:hover, .seeded-suggestions [aria-selected="true"] { background: #3a3f4f; }
        .seeded-slots { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: .5rem; }
        .seeded-slot { min-height: 135px; border: 1px dashed #70758c; border-radius: .3rem; padding: .25rem; }
        .seeded-slot.is-target { outline: 3px solid #8bb9ff; }
        .seeded-drag { position: relative; cursor: grab; touch-action: none; user-select: none; }
        .seeded-drag:active { cursor: grabbing; }
        .seeded-drag img { display: block; width: 100%; border-radius: .3rem; pointer-events: none; }
        .seeded-drag .popularity { position: absolute; bottom: .2rem; left: .2rem; right: .2rem; background: rgba(0,0,0,.85); text-align: center; font-size: .8rem; padding: .15rem; }
        .seeded-ghost { position: fixed; z-index: 20; pointer-events: none; opacity: .8; }
        .seeded-controls { display: flex; justify-content: center; gap: .2rem; margin-top: .3rem; }
        .seeded-controls button { padding: .2rem .35rem; font-size: .8rem; }
        .printing-dialog, .bulk-dialog { width: min(90vw, 60rem); max-height: 85vh; background: #232637; color: inherit; border: 1px solid #70758c; border-radius: .5rem; }
        .bulk-dialog textarea { display: block; width: 100%; min-height: 12rem; padding: .4rem; font: inherit; }
        #seeded-bulk-errors:empty { display: none; }
        .printing-options { display: grid; grid-template-columns: repeat(auto-fill, minmax(9rem, 1fr)); gap: .5rem; margin-top: .5rem; }
        .printing-option { display: flex; flex-direction: column; gap: .25rem; padding: .25rem; font-size: .8rem; }
        .printing-option img { width: 100%; border-radius: .3rem; }
        .printing-option[aria-pressed="true"] { outline: 3px solid #8bb9ff; }
        .actions { display: flex; align-items: center; flex-wrap: wrap; gap: .75rem; }
        a { color: #a9caff; }
        .errors { color: #ffb4a9; max-width: 1200px; margin: 1.5rem auto; }
        
        /* Manage runs styling */
        .manage-runs-table { width: 100%; border-collapse: collapse; margin-top: 1rem; }
        .manage-runs-table th { text-align: left; padding: 0.75rem; background: #1a1d26; border-bottom: 2px solid #555a70; font-weight: 600; }
        .manage-runs-table th.sortable a { color: inherit; text-decoration: none; }
        .manage-runs-table th.sortable a:hover { text-decoration: underline; }
        .manage-runs-row { border: 2px solid #3a3f4f; }
        .manage-runs-row.is-locked { background: #353949; }
        .manage-runs-row td { padding: 0.75rem; vertical-align: top; }
        .manage-runs-row:hover { background: #2a2f3b; }
        .manage-runs-row.is-locked:hover { background: #414657; }
        .runs-content-container { position: relative; }
        .runs-loading { position: absolute; inset: 0; background: rgba(23, 25, 34, .6); pointer-events: none; }
        .runs-loading[hidden] { display: none; }
        .runs-loading span { position: sticky; top: 1rem; display: block; width: max-content; max-width: 100%; margin: .75rem auto; padding: .5rem .75rem; background: #1a1d26; border-radius: .3rem; }
        .runs-pagination { display: flex; align-items: center; justify-content: center; gap: 1rem; margin-top: 1rem; }
        .runs-pagination a { text-decoration: none; }
        .runs-sort-mobile { display: none; }
        .run-matchup { display: flex; gap: 1rem; align-items: center; flex-wrap: wrap; }
        .run-name { position: relative; cursor: pointer; padding: 0.3rem 0.6rem; border-radius: 0.3rem; transition: background 0.2s; }
        .run-name:hover { background: #3a3f4f; }
        .run-name .preview { display: none; position: fixed; z-index: 10; top: 50%; left: 50%; transform: translate(-50%, -50%); width: min(320px, 75vw); max-height: 85vh; object-fit: contain; border-radius: .6rem; box-shadow: 0 0 0 100vmax rgba(0,0,0,.65); pointer-events: none; }
        .run-name:hover .preview { display: block; }
        .run-info { display: flex; gap: 1rem; flex-wrap: wrap; align-items: center; font-size: 0.9rem; }
        .run-info span { display: flex; align-items: center; gap: 0.3rem; }
        .run-emojis { font-size: 1rem; }
        .run-logo { background: #1a1d26; padding: 0.3rem 0.6rem; border-radius: 0.3rem; font-size: 0.85rem; }
        .run-actions { display: flex; gap: 0.5rem; flex-wrap: wrap; }
        .run-actions a, .run-actions button { padding: 0.4rem 0.5rem; font-size: 1rem; background: none; border: none; color: #a9caff; cursor: pointer; border-radius: 0.3rem; transition: background 0.2s; text-decoration: none; }
        .run-actions a:hover, .run-actions button:hover { background: #3a3f4f; }
        .run-actions button { padding: 0.4rem 0.5rem; }
        .run-status { font-size: 0.85rem; color: #c3c6d1; }
        .run-status.locked { color: #ffb4a9; }
        .run-matchups-toggle { background: none; border: none; color: #a9caff; cursor: pointer; padding: 0.3rem 0.6rem; border-radius: 0.3rem; transition: background 0.2s; font-weight: 600; }
        .run-matchups-toggle:hover { background: #3a3f4f; }
        .run-matchups-toggle::before { content: '▶ '; display: inline-block; transition: transform 0.2s; }
        .run-matchups-toggle.open::before { transform: rotate(90deg); }
        .run-matchups-list { display: none; margin-top: 0.5rem; }
        .run-matchups-list.open { display: block; }
        .run-matchups-list .matchup { display: flex; gap: 0.5rem; align-items: center; margin: 0.3rem 0; }
        .run-matchups-list .run-name { margin: 0; }
        @media (max-width: 700px) {
            .manage-runs-table, .manage-runs-table tbody, .manage-runs-row, .manage-runs-row td { display: block; width: 100%; }
            .manage-runs-table thead { display: none; }
            .runs-sort-mobile { display: inline-block; margin-top: .5rem; }
            .manage-runs-row { padding: .5rem 0; }
            .manage-runs-row td { padding: .4rem; overflow-wrap: anywhere; }
            .run-matchups-list .matchup { flex-wrap: wrap; }
        }
        
        /* Top controls for schedule-run */
        .schedule-run-top { display: flex; gap: 1rem; align-items: end; flex-wrap: wrap; margin-bottom: 1.5rem; }
        .schedule-run-top label { flex: 1 1 10rem; }
        .schedule-run-top input, .schedule-run-top select { width: 100%; }

        /* Side menu */
        .admin-layout { display: flex; gap: 1.5rem; align-items: flex-start; }
        .admin-nav { width: 11rem; flex: none; display: flex; flex-direction: column; gap: .4rem; position: sticky; top: 1rem; }
        .admin-nav a { padding: .5rem .75rem; border-radius: .4rem; color: #c3c6d1; text-decoration: none; background: #242735; }
        .admin-nav a.active { color: #f4f4f6; background: #343a4f; font-weight: 600; }
        .admin-menu-toggle { display: none; margin-bottom: 1rem; }
        .admin-content { flex: 1; min-width: 0; }
        @media (max-width: 700px) {
            .admin-layout { flex-direction: column; }
            .admin-menu-toggle { display: inline-block; }
            .admin-nav { display: none; width: 100%; position: static; }
            .admin-nav.open { display: flex; }
        }

        /* Stats insights */
        .insight-table-scroll, .hour-chart-scroll { overflow-x: auto; }
        .insight-table { width: 100%; border-collapse: collapse; font-size: .9rem; }
        .insight-table th, .insight-table td { padding: .35rem .5rem; text-align: left; border-bottom: 1px solid #343a4f; }
        .insight-table code { font-size: .8rem; word-break: break-all; }
        .meter { display: block; height: .6rem; min-width: 6rem; background: #343a4f; border-radius: .3rem; overflow: hidden; }
        .meter > span { display: block; height: 100%; background: #6aa9ff; }
        .hour-chart { display: grid; grid-template-columns: repeat(24, 1fr); gap: 2px; align-items: end; height: 220px; min-width: 720px; margin-top: .5rem; }
        .hour-bar { display: flex; flex-direction: column; justify-content: end; align-items: center; height: 100%; font-size: .6rem; color: #c3c6d1; }
        .hour-bar > span { display: block; width: 100%; background: #6aa9ff; min-height: 1px; }

    </style>
</head>
<body>
<main>
    <header>
        <div><h1><img src="/images/Logo-Play.png" alt="Admin dashboard"></h1><p class="muted">Game day <span id="current-date">{{ $date }}</span>@if ($date !== $gameDate)
 <span id="historical-label" style="color: #efad72;">(historical)</span>@else <span id="historical-label" style="color: #efad72;" hidden>(historical)</span>@endif <span id="countdown-timer"></span></p></div>
        <form method="post" action="{{ route('admin.logout', absolute: false) }}">@csrf<button type="submit">Log out</button></form>
    </header>
    
    <div class="admin-layout">
    <button type="button" class="admin-menu-toggle" aria-expanded="false" aria-controls="admin-nav">Menu</button>
    <nav class="admin-nav" id="admin-nav">
        <a href="{{ route('admin.dashboard', absolute: false) }}" class="{{ $page === 'stats' ? 'active' : '' }}">Stats</a>
        <a href="{{ route('admin.seeded-runs', absolute: false) }}" class="{{ $page === 'seeded' ? 'active' : '' }}">Seeded runs</a>
    </nav>
    <div class="admin-content">
    
    @if (session('status'))
        <p role="status">{{ session('status') }}</p>
    @endif
    @if ($errors->any())
        <div class="errors" role="alert">
            <p>Could not save your changes:</p>
            <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
        </div>
    @endif
    
    @if ($page === 'stats')
    <!-- All-time stats panel -->
    <div class="panel all-time-stats" data-from="{{ $statsFrom }}" data-to="{{ $statsTo }}">
        <div class="range-header">
            <h2>All-time Stats</h2>
            <form class="range-form" method="get" action="{{ route('admin.dashboard', absolute: false) }}">
                <input type="hidden" name="date" value="{{ $date }}">
                @if ($customInsights)
                    <input type="hidden" name="insights_from" value="{{ $insightsFrom }}">
                    <input type="hidden" name="insights_to" value="{{ $insightsTo }}">
                @endif
                <div class="range-presets" role="group" aria-label="All-time Stats date range">
                    @foreach ($presetStarts as $days => $presetStart)
                        <button type="button" data-range-days="{{ $days }}" data-range-start="{{ $presetStart }}" aria-pressed="{{ $statsFrom === $presetStart && $statsTo === $gameDate ? 'true' : 'false' }}">{{ $days }} days</button>
                    @endforeach
                </div>
                <label>Start date <input type="date" name="stats_from" value="{{ $statsFrom }}" max="{{ $gameDate }}" required></label>
                <label>End date <input type="date" name="stats_to" value="{{ $statsTo }}" max="{{ $gameDate }}" required></label>
                <span class="range-error" role="alert" hidden>Enter valid dates through the current game day, with start on or before end.</span>
            </form>
        </div>
        <div class="stats-grid">
            <div class="stat" data-metric="games" data-label="Completed games">
                <div class="stat-label">Completed games</div>
                <strong>{{ number_format($totalGames) }}</strong>
            </div>
            <div class="stat" data-metric="shares" data-label="Scores Shared">
                <div class="stat-label">Scores Shared</div>
                <strong>{{ number_format($totalScoresShared) }}</strong>
            </div>
            <div class="stat" data-metric="speedy" data-label="Speedy Runs">
                <div class="stat-label">Speedy Runs</div>
                <strong>{{ number_format($allTimeDurations['speedy']) }}</strong>
            </div>
            <div class="stat" data-metric="fastest" data-label="Fastest Run">
                <div class="stat-label">Fastest Run</div>
                <strong class="duration-value">{{ $allTimeDurations['fastest'] === null ? '—' : number_format($allTimeDurations['fastest'] / 1000, 1).' s' }}</strong>
            </div>
            <div class="stat" data-metric="avgDuration" data-label="Average Run Duration">
                <div class="stat-label">Average Run Duration</div>
                <strong class="duration-value">{{ $allTimeDurations['average'] === null ? '—' : number_format($allTimeDurations['average'] / 1000, 1).' s' }}</strong>
            </div>
            <div class="stat" data-metric="perfects" data-label="Perfect 10s per day">
                <div class="stat-label">Days with no perfect 10s</div>
                <strong>{{ $perfectScoreStats['noPerfects'] }}/{{ $perfectScoreStats['totalDays'] }} <span class="muted">({{ number_format($perfectScoreStats['percentage'], 1) }}%)</span></strong>
            </div>
            <div class="stat" data-metric="dailyPlays" data-label="Daily plays">
                <div class="stat-label">Daily plays per day</div>
                <strong>{{ number_format($dailyPlaysPerDay, 1) }}</strong>
            </div>
            <div class="stat" data-metric="avgScore" data-label="Average score">
                <div class="stat-label">Average score</div>
                <strong>{{ number_format($allTimeAverageScore, 2) }}</strong>
            </div>
        </div>
    </div>
    
    @endif
    
    <!-- Daily stats and Schedule run -->
    <div class="content-row">
        @if ($page === 'stats')
        <!-- Daily stats panel -->
        <div class="panel daily-stats">
            <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; justify-content: space-between; align-items: center; margin-bottom: 0.5rem;">
                <h2 style="margin: 0;">Daily Results</h2>
                <div>
                    <label for="date-selector" style="font-size: 0.9rem; margin-right: 0.5rem;">Date:</label>
                    <input type="date" id="date-selector" value="{{ $date }}" max="{{ $gameDate }}" style="font-size: 0.9rem;">
                </div>
            </div>
            <p id="daily-load-error" class="errors" role="alert" hidden></p>
            <div class="daily-content">
            <div class="stats-grid daily-summary">
                <button type="button" class="stat" data-detail-dialog="daily-scores-dialog" aria-haspopup="dialog" aria-controls="daily-scores-dialog"><span class="stat-label">Daily games</span><strong>{{ number_format($results->count()) }}</strong></button>
                <div class="stat"><div class="stat-label">Practice games</div><strong>{{ number_format($practiceToday) }}</strong></div>
                <div class="stat"><div class="stat-label">First 10 copied</div><strong>{{ $firstTenCopied ? '✓' : '—' }}</strong></div>
                <div class="stat"><div class="stat-label">Scores Shared</div><strong>{{ number_format($scoresShared) }}</strong></div>
                <div class="stat"><div class="stat-label">Speedy Runs</div><strong>{{ number_format($dailyDurations['speedy']) }}</strong></div>
                <div class="stat"><div class="stat-label">Fastest Run</div><strong class="duration-value">{{ $dailyDurations['fastest'] === null ? '—' : number_format($dailyDurations['fastest'] / 1000, 1).' s' }}</strong></div>
                <div class="stat"><div class="stat-label">Average Run Duration</div><strong class="duration-value">{{ $dailyDurations['average'] === null ? '—' : number_format($dailyDurations['average'] / 1000, 1).' s' }}</strong></div>
                <button type="button" class="stat" data-detail-dialog="daily-run-dialog" aria-haspopup="dialog" aria-controls="daily-run-dialog"><span class="stat-label">Hardest Question</span><strong class="duration-value">{{ $hardestQuestion === null ? '—' : $hardestQuestion['number'].': '.number_format($hardestQuestion['percentage'], 1).'%' }}</strong></button>
            </div>
            <dialog id="daily-scores-dialog" class="detail-dialog daily-score-dialog" aria-labelledby="daily-scores-title">
            <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
            <h2 id="daily-scores-title">Daily games — {{ $date }}</h2>
            <div class="daily-legend">
                <div><span class="legend"><span class="regular"></span> Regular</span></div>
                <div><span class="legend"><span class="hard"></span> Hard</span></div>
            </div>
            @php
                $maxCount = max(1, max($counts[0]), max($counts[1]));
            @endphp
            <div class="chart" role="img" aria-label="Daily scores: {{ collect(range(0, 10))->map(fn ($score) => $score . ': ' . $counts[0][$score] . ' regular, ' . $counts[1][$score] . ' hard')->implode('; ') }}">
                @foreach (range(0, 10) as $score)
                    @php
                        $regularCount = $counts[0][$score];
                        $hardCount = $counts[1][$score];
                        $sameValue = $regularCount === $hardCount && $regularCount > 0;
                    @endphp
                    <div class="bar-group">
                        <div class="bars">
                            <div class="bar regular" title="{{ $regularCount }} regular" style="height: {{ $regularCount / $maxCount * 100 }}%">
                                @if ($sameValue)
                                    <span class="bar-label">{{ $regularCount }}</span>
                                @elseif ($regularCount > 0)
                                    <span class="bar-label">{{ $regularCount }}</span>
                                @endif
                            </div>
                            <div class="bar hard" title="{{ $hardCount }} hard" style="height: {{ $hardCount / $maxCount * 100 }}%">
                                @if (!$sameValue && $hardCount > 0)
                                    <span class="bar-label">{{ $hardCount }}</span>
                                @endif
                            </div>
                        </div>
                        <div>{{ $score }}</div>
                    </div>
                @endforeach
            </div>
            </dialog>

            <dialog id="daily-run-dialog" class="detail-dialog" aria-labelledby="daily-run-title">
            <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
            <h2 id="daily-run-title">Daily Run — {{ $date }}</h2>
            @if (count($cards) === 0)
                <p>The daily challenge has not been started yet.</p>
            @else
                <div class="pairs">
                    @foreach (array_chunk($cards, 2) as $index => $pair)
                        <div class="pair">
                            <h4 style="margin: 0 0 0.5rem 0;">Round {{ $index + 1 }}</h4>
                            <div class="images">
                                @foreach ($pair as $card)
                                    <button class="card" type="button" aria-label="{{ $card['name'] }}, EDHRec inclusion {{ number_format($card['popularity'], 4) }}%. Preview card">
                                        <img src="{{ $card['img'] }}" alt="" loading="lazy">
                                        <span class="popularity" aria-hidden="true">{{ number_format($card['popularity'], 4) }}%</span>
                                        <img class="preview" src="{{ $card['img'] }}" alt="" aria-hidden="true" loading="lazy">
                                    </button>
                                @endforeach
                            </div>
                            <div class="percentages">
                                @foreach (['Regular', 'Hard', 'Combined'] as $mode => $label)
                                    @php
                                        $total = $mode === 2 ? array_sum($modeTotals) : $modeTotals[$mode];
                                        $right = $mode === 2 ? $correct[0][$index] + $correct[1][$index] : $correct[$mode][$index];
                                        $percentage = $total ? number_format($right / $total * 100, 1).'%' : 'N/A';
                                    @endphp
                                    <span class="{{ strtolower($label) }}" aria-label="{{ $label }} correct: {{ $total ? $percentage : 'No results' }}" title="{{ $label }} correct: {{ $total ? $percentage : 'No results' }}">{{ $percentage }}</span>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
            </dialog>
            </div>
        </div>
        
        @endif
        
        @if ($page === 'seeded')
        <!-- Schedule run panel -->
        <div class="panel schedule-run" id="seeded-editor">
            <h2>{{ $editing ? 'Edit seeded run' : 'Schedule a seeded run' }}</h2>
            <form class="seeded-form" method="post" action="{{ $editing ? route('admin.seeded-runs.update', $source->date, absolute: false) : route('admin.seeded-runs.store', absolute: false) }}">
                @csrf
                @if ($editing) @method('PUT') @endif
                <div class="schedule-run-top">
                    <label>Game date <input type="date" name="date" min="{{ $gameDate }}" value="{{ old('date', $editing ? $source->date : '') }}" required></label>
                    <label>Perfect score (10 emojis)
                        <input type="text" name="perfect_score_emojis" value="{{ old('perfect_score_emojis', $sourceEmojis) }}" autocomplete="off" placeholder="Leave blank for default">
                    </label>
                    <label>Site logo
                        <select name="logo">
                            @foreach ($logos as $value => $label)
                                <option value="{{ $value }}" @selected(old('logo', $source->logo ?? 'standard') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Welcome text
                        <input type="text" name="welcome_text" maxlength="40" value="{{ old('welcome_text', $source->welcome_text ?? '') }}" placeholder="Optional, up to 40 characters">
                    </label>
                </div>
                <div class="seeded-picker">
                    <label>Add a card
                        <input id="seeded-card-input" type="text" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="playable-cards" autocomplete="off" placeholder="Search by card name">
                    </label>
                    <button type="button" id="seeded-bulk-open">Bulk Input</button>
                </div>
                <ul id="playable-cards" class="seeded-suggestions" role="listbox" aria-label="Card suggestions" hidden></ul>
                <div class="actions">
                    <button type="button" id="seeded-fill-missing">Fill missing</button>
                    <button type="button" id="seeded-shuffle">Shuffle</button>
                    <button type="button" id="seeded-easy">Easy</button>
                    <button type="button" id="seeded-hard">Hard</button>
                </div>
                <p id="seeded-message" role="status" aria-live="polite"></p>
                <noscript><p class="errors">JavaScript is required to select and organize cards.</p></noscript>
                <div class="pairs" id="seeded-pairs">
                    @foreach (range(0, 9) as $round)
                        <div class="pair">
                            <h3>Round {{ $round + 1 }}</h3>
                            <div class="seeded-slots">
                                @foreach (range(0, 1) as $side)
                                    @php $index = $round * 2 + $side; @endphp
                                    <div class="seeded-slot" data-index="{{ $index }}">
                                        @php $printing = $sourceCards[$index]['printing'] ?? []; @endphp
                                        <input type="hidden" name="cards[{{ $index }}]" value="{{ old('cards.'.$index, $sourceCards[$index]['name'] ?? '') }}">
                                        <input type="hidden" name="printings[{{ $index }}][scryfall_id]" value="{{ old('printings.'.$index.'.scryfall_id', $printing['scryfall_id'] ?? '') }}">
                                        <input type="hidden" name="printings[{{ $index }}][img]" value="{{ old('printings.'.$index.'.img', $printing['img'] ?? '') }}">
                                        <input type="hidden" name="printings[{{ $index }}][artImg]" value="{{ old('printings.'.$index.'.artImg', $printing['artImg'] ?? '') }}">
                                        <div class="seeded-slot-contents"></div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
                <dialog id="seeded-bulk-dialog" class="bulk-dialog" aria-labelledby="seeded-bulk-title">
                    <h3 id="seeded-bulk-title">Bulk Input</h3>
                    <label for="seeded-bulk-input">Card names, one per line</label>
<textarea id="seeded-bulk-input" aria-describedby="seeded-bulk-errors"></textarea>
                    <ul id="seeded-bulk-errors" class="errors" role="alert"></ul>
                    <div class="actions">
                        <button type="button" id="seeded-bulk-save">Save</button>
                        <button type="button" id="seeded-bulk-cancel">Cancel</button>
                    </div>
                </dialog>
                <dialog id="printing-dialog" class="printing-dialog" aria-labelledby="printing-title">
                    <h3 id="printing-title"></h3>
                    <p id="printing-status" role="status" aria-live="polite"></p>
                    <div class="actions">
                        <button type="button" id="printing-default">Use default printing</button>
                        <button type="button" id="printing-close">Close</button>
                    </div>
                    <div class="printing-options" id="printing-options"></div>
                </dialog>
                <div class="actions">
                    <button type="submit" id="seeded-save" disabled>{{ $editing ? 'Save changes' : 'Save seeded run' }}</button>
                    @if ($source) <a href="{{ route('admin.seeded-runs', absolute: false) }}">Cancel</a> @endif
                </div>
            </form>
        </div>
    </div>
    
    @endif
    
    @if ($page === 'stats')
        @include('admin.insights')
    @endif
    
    @if ($page === 'seeded')
    <!-- Manage runs panel -->
    <div class="panel manage-runs" id="manage-runs">
        <h2>Manage seeded runs</h2>
        <p id="runs-load-error" class="errors" role="alert" hidden></p>
        <div class="runs-content-container">
        <div class="runs-content">
        @if ($seededRuns->total() > 0)
            @php
                $sortRunsUrl = route('admin.seeded-runs', array_merge(request()->query(), ['runs_order' => $runsOrder === 'asc' ? 'desc' : 'asc', 'runs_page' => 1]), absolute: false).'#manage-runs';
            @endphp
            <a class="runs-sort-mobile" href="{{ $sortRunsUrl }}">Date {{ $runsOrder === 'asc' ? '↑' : '↓' }} (change sort)</a>
            <table class="manage-runs-table">
                <thead>
                    <tr>
                        <th class="sortable" aria-sort="{{ $runsOrder === 'asc' ? 'ascending' : 'descending' }}">
                            <a id="sort-date" href="{{ $sortRunsUrl }}">Date {{ $runsOrder === 'asc' ? '↑' : '↓' }}</a>
                        </th>
                        <th>Matchups</th>
                        <th>Welcome text</th>
                        <th>Site logo</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody id="manage-runs-body">
                    @foreach ($seededRuns as $run)
                        @php
                            $runCards = json_decode($run->cards, true, flags: JSON_THROW_ON_ERROR);
                            $runEmojis = $run->perfect_score_emojis ? json_decode($run->perfect_score_emojis, true, flags: JSON_THROW_ON_ERROR) : null;
                            $editable = $run->started_at === null && $run->date >= $gameDate;
                        @endphp
                        <tr class="manage-runs-row {{ !$editable ? 'is-locked' : '' }}" data-date="{{ $run->date }}">
                            <td><strong>{{ $run->date }}</strong></td>
                            <td>
                                <div>
                                <button type="button" class="run-matchups-toggle" data-toggle="{{ $run->date }}" aria-expanded="false" aria-controls="matchups-{{ $run->date }}">View all matchups</button>
                                <div class="run-matchups-list" id="matchups-{{ $run->date }}" data-matchups="{{ $run->date }}">
                                    <div>Perfect score: <span class="run-emojis">{{ $runEmojis ?? '—' }}</span></div>
                                    @php
                                        for ($i = 0; $i < 10; $i++) {
                                            $card1Index = $i * 2;
                                            $card2Index = $i * 2 + 1;
                                            $card1Slug = $runCards[$card1Index]['name'];
                                            $card2Slug = $runCards[$card2Index]['name'];
                                            $card1Data = $allCardsMap->get($card1Slug);
                                            $card2Data = $allCardsMap->get($card2Slug);
                                            $card1Name = $card1Data?->name ?? $card1Slug;
                                            $card2Name = $card2Data?->name ?? $card2Slug;
                                            $card1Image = $runCards[$card1Index]['printing']['img'] ?? $runCards[$card1Index]['img'] ?? $card1Data?->image_url;
                                            $card2Image = $runCards[$card2Index]['printing']['img'] ?? $runCards[$card2Index]['img'] ?? $card2Data?->image_url;
                                    @endphp
                                        <div class="matchup">
                                            <strong>R{{ $i + 1 }}:</strong>
                                            <div class="run-name">
                                                {{ $card1Name }}
                                                @if ($card1Image)
                                                    <img class="preview" src="{{ $card1Image }}" alt="{{ $card1Name }}" loading="lazy">
                                                @endif
                                            </div>
                                            <span>vs</span>
                                            <div class="run-name">
                                                {{ $card2Name }}
                                                @if ($card2Image)
                                                    <img class="preview" src="{{ $card2Image }}" alt="{{ $card2Name }}" loading="lazy">
                                                @endif
                                            </div>
                                        </div>
                                    @php } @endphp
                                </div>
                                </div>
                            </td>
                            <td>
                                <span class="run-welcome">{{ $run->welcome_text ?? '—' }}</span>
                            </td>
                            <td>
                                <span class="run-logo">{{ $logos[$run->logo ?? 'standard'] }}</span>
                            </td>
                            <td>
                                <span class="run-status {{ !$editable ? 'locked' : '' }}">
                                    {{ $editable ? '(scheduled)' : '(locked)' }}
                                </span>
                            </td>
                            <td>
                                <div class="run-actions">
                                    @if ($editable)
                                        <a href="{{ route('admin.seeded-runs', ['edit' => $run->date], absolute: false) }}#seeded-editor" title="Edit">⚙️</a>
                                    @endif
                                    <a href="{{ route('admin.seeded-runs', ['copy' => $run->date], absolute: false) }}#seeded-editor" title="Copy">📋</a>
                                    @if ($editable)
                                        <form method="post" action="{{ route('admin.seeded-runs.delete', $run->date, absolute: false) }}" style="display: inline;" onsubmit="return confirm('Delete this seeded run?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" title="Delete">🗑️</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($seededRuns->hasPages())
                <nav class="runs-pagination" aria-label="Seeded runs pages" tabindex="-1">
                    @if ($seededRuns->onFirstPage())
                        <span class="muted" aria-hidden="true">←</span>
                    @else
                        <a href="{{ $seededRuns->previousPageUrl() }}" aria-label="Previous page">←</a>
                    @endif
                    <span>Page {{ $seededRuns->currentPage() }} of {{ $seededRuns->lastPage() }}</span>
                    @if ($seededRuns->hasMorePages())
                        <a href="{{ $seededRuns->nextPageUrl() }}" aria-label="Next page">→</a>
                    @else
                        <span class="muted" aria-hidden="true">→</span>
                    @endif
                </nav>
            @endif
        @else
            <p>No seeded runs saved.</p>
        @endif
        </div>
        <div class="runs-loading" id="runs-loading" role="status" hidden><span>Loading seeded runs…</span></div>
        </div>
    </div>

    @endif
    
    <!-- Stat graph modal -->
    <div id="stat-graph-modal" class="stat-graph-modal">
        <div class="stat-graph-modal-content">
            <button class="stat-graph-modal-close" aria-label="Close">×</button>
            <h2 id="stat-graph-title">Graph</h2>
            <div class="stat-graph-container">
                <canvas id="stat-graph-canvas" class="stat-graph-canvas"></canvas>
                <div id="stat-graph-tooltip" class="stat-graph-tooltip"></div>
            </div>
            <p id="stat-graph-loading" style="text-align: center; color: #c3c6d1;">Loading...</p>
        </div>
    </div>
    </div>
</main>
<script>
    const adminMenuToggle = document.querySelector('.admin-menu-toggle');
    const adminNav = document.getElementById('admin-nav');
    adminMenuToggle.addEventListener('click', () => {
        const open = adminNav.classList.toggle('open');
        adminMenuToggle.setAttribute('aria-expanded', String(open));
    });

    @if ($page === 'seeded')
    const seededSlots = [...document.querySelectorAll('.seeded-slot')];
    const seededInput = document.getElementById('seeded-card-input');
    const seededMessage = document.getElementById('seeded-message');
    const seededSuggestions = document.getElementById('playable-cards');
    const playableCards = @json($eligibleCards).map(card => ({
        slug: card.slug,
        name: card.name,
        image: card.image_url,
        popularity: Number(card.inclusion) / Number(card.potential_decks) * 100,
    }));
    const playableBySlug = new Map(playableCards.map(card => [card.slug, card]));
    const savedCards = new Map(@json($sourceCards).map(card => [card.name, card]));
    const seededValues = seededSlots.map(slot => slot.querySelector('input').value);
    const seededPrintings = seededSlots.map(slot => {
        const scryfallId = slot.querySelector('[name$="[scryfall_id]"]').value;
        return scryfallId ? {
            scryfall_id: scryfallId,
            img: slot.querySelector('[name$="[img]"]').value,
            artImg: slot.querySelector('[name$="[artImg]"]').value,
        } : null;
    });
    const printingDialog = document.getElementById('printing-dialog');
    const printingTitle = document.getElementById('printing-title');
    const printingStatus = document.getElementById('printing-status');
    const printingOptions = document.getElementById('printing-options');
    const printingCache = new Map();
    let printingIndex = null;

    function renderSeededCards() {
        seededSlots.forEach((slot, index) => {
            const slug = seededValues[index];
            const contents = slot.querySelector('.seeded-slot-contents');
            const printing = seededPrintings[index];
            slot.querySelector('input').value = slug;
            slot.querySelector('[name$="[scryfall_id]"]').value = printing?.scryfall_id ?? '';
            slot.querySelector('[name$="[img]"]').value = printing?.img ?? '';
            slot.querySelector('[name$="[artImg]"]').value = printing?.artImg ?? '';
            contents.replaceChildren();
            if (!slug) {
                contents.textContent = 'Empty';
                return;
            }
            const saved = savedCards.get(slug);
            const card = playableBySlug.get(slug) || (saved && {
                name: slug, image: saved.img, popularity: saved.popularity,
            });
            const name = card ? card.name : slug;
            if (card) {
                const drag = document.createElement('div');
                drag.className = 'seeded-drag';
                drag.title = `Drag ${name} to swap positions`;
                const image = document.createElement('img');
                image.src = printing?.img ?? card.image;
                image.alt = name;
                image.draggable = false;
                const popularity = document.createElement('span');
                popularity.className = 'popularity';
                popularity.textContent = `${card.popularity.toFixed(4)}%`;
                popularity.setAttribute('aria-label', `EDHRec inclusion ${card.popularity.toFixed(4)}%`);
                drag.append(image, popularity);
                contents.append(drag);
            } else {
                contents.textContent = name;
            }
            if (!playableBySlug.has(slug)) {
                const warning = document.createElement('div');
                warning.className = 'errors';
                warning.textContent = 'No longer playable; remove this card.';
                contents.append(warning);
            }
            const controls = document.createElement('div');
            controls.className = 'seeded-controls';
            const printingButton = document.createElement('button');
            printingButton.type = 'button';
            printingButton.className = 'seeded-printing';
            printingButton.textContent = '⚙️';
            printingButton.title = 'Choose printing';
            printingButton.setAttribute('aria-label', `Choose printing for ${name}`);
            printingButton.addEventListener('click', () => openPrintingPicker(index));
            const removeButton = document.createElement('button');
            removeButton.type = 'button';
            removeButton.textContent = '×';
            removeButton.setAttribute('aria-label', `Remove ${name}`);
            removeButton.addEventListener('click', () => {
                seededValues[index] = '';
                seededPrintings[index] = null;
                renderSeededCards();
                seededInput.focus();
            });
            controls.append(printingButton, removeButton);
            contents.append(controls);
        });
        seededMessage.textContent = `${seededValues.filter(Boolean).length} of 20 cards selected.`;
    }

    function swapSeededCards(from, to) {
        [seededValues[from], seededValues[to]] = [seededValues[to], seededValues[from]];
        [seededPrintings[from], seededPrintings[to]] = [seededPrintings[to], seededPrintings[from]];
        renderSeededCards();
    }

    function shuffleCards(items) {
        for (let i = items.length - 1; i > 0; i--) {
            const j = Math.floor(Math.random() * (i + 1));
            [items[i], items[j]] = [items[j], items[i]];
        }
    }

    function organizeSeededCards(mode) {
        const slots = seededValues.map((slug, index) => ({
            slug,
            printing: seededPrintings[index],
            popularity: playableBySlug.get(slug)?.popularity ?? savedCards.get(slug)?.popularity,
        }));
        const selected = slots.filter(card => card.slug);
        if (mode === 'shuffle' && selected.length === 0) {
            seededMessage.textContent = 'Select at least one card to shuffle.';
            return;
        }
        if (mode !== 'shuffle' && selected.length < 2) {
            seededMessage.textContent = 'Select at least two cards to organize.';
            return;
        }
        const cards = mode === 'shuffle' ? slots : selected;
        if (mode === 'shuffle') {
            shuffleCards(cards);
        } else {
            if (cards.some(card => !Number.isFinite(card.popularity))) {
                seededMessage.textContent = 'Cannot organize cards without inclusion percentages.';
                return;
            }
            cards.sort((a, b) => a.popularity - b.popularity);
            if (mode === 'easy') {
                const paired = [];
                let low = 0;
                let high = cards.length - 1;
                while (low <= high) {
                    paired.push(cards[low++]);
                    if (low <= high) paired.push(cards[high--]);
                }
                cards.splice(0, cards.length, ...paired);
            } else if (cards.length % 2) {
                let bestIndex = 0;
                let bestDifference = Infinity;
                // In sorted order, an optimal unpaired card has an even index.
                for (let index = 0; index < cards.length; index += 2) {
                    const paired = cards.filter((_, i) => i !== index);
                    let difference = 0;
                    for (let i = 0; i < paired.length; i += 2) {
                        difference += paired[i + 1].popularity - paired[i].popularity;
                    }
                    if (difference < bestDifference) {
                        bestDifference = difference;
                        bestIndex = index;
                    }
                }
                cards.push(cards.splice(bestIndex, 1)[0]);
            }
            const unpaired = cards.length % 2 ? cards.pop() : null;
            const pairs = [];
            for (let i = 0; i < cards.length; i += 2) {
                pairs.push([cards[i], cards[i + 1]]);
            }
            shuffleCards(pairs);
            cards.splice(0, cards.length, ...pairs.flat());
            if (unpaired) cards.push(unpaired);
        }
        seededSlots.forEach((slot, index) => {
            seededValues[index] = cards[index]?.slug ?? '';
            seededPrintings[index] = cards[index]?.printing ?? null;
        });
        renderSeededCards();
    }

    for (const mode of ['shuffle', 'easy', 'hard']) {
        document.getElementById(`seeded-${mode}`).addEventListener('click', () => organizeSeededCards(mode));
    }

    async function openPrintingPicker(index) {
        const slug = seededValues[index];
        printingIndex = index;
        printingTitle.textContent = `Choose a printing of ${playableBySlug.get(slug)?.name ?? slug}`;
        printingOptions.replaceChildren();
        printingStatus.textContent = 'Loading printings…';
        printingDialog.showModal();
        let printings = printingCache.get(slug);
        try {
            if (!printings) {
                const response = await fetch(`/admin/cards/${encodeURIComponent(slug)}/printings`, { headers: { Accept: 'application/json' } });
                if (!response.ok) throw new Error(`Request failed with ${response.status}`);
                printings = (await response.json()).printings;
                printingCache.set(slug, printings);
            }
        } catch (error) {
            console.error('Unable to load printings:', error);
            if (printingIndex === index) printingStatus.textContent = 'Could not load printings. Please try again.';
            return;
        }
        if (printingIndex !== index || !printingDialog.open) return;
        printingStatus.textContent = printings.length ? '' : 'No printings found for this card.';
        for (const printing of printings) {
            const label = `${printing.set_name} #${printing.collector_number}`;
            const option = document.createElement('button');
            option.type = 'button';
            option.className = 'printing-option';
            option.setAttribute('aria-pressed', String(seededPrintings[index]?.scryfall_id === printing.scryfall_id));
            const image = document.createElement('img');
            image.src = printing.img;
            image.alt = '';
            image.loading = 'lazy';
            const text = document.createElement('span');
            text.textContent = label;
            option.append(image, text);
            option.addEventListener('click', () => choosePrinting(index, printing));
            printingOptions.append(option);
        }
    }

    function choosePrinting(index, printing) {
        seededPrintings[index] = printing ? {
            scryfall_id: printing.scryfall_id, img: printing.img, artImg: printing.artImg,
        } : null;
        printingIndex = null;
        printingDialog.close();
        renderSeededCards();
        seededSlots[index].querySelector('.seeded-printing')?.focus();
    }

    document.getElementById('printing-default').addEventListener('click', () => choosePrinting(printingIndex, null));
    document.getElementById('printing-close').addEventListener('click', () => printingDialog.close());
    printingDialog.addEventListener('close', () => { printingIndex = null; });

    function findPlayableCards(name) {
        const search = name.trim().toLowerCase();
        return playableCards.filter(card => card.name.toLowerCase() === search);
    }

    let activeSuggestion = -1;

    function closeSeededSuggestions() {
        seededSuggestions.hidden = true;
        seededInput.setAttribute('aria-expanded', 'false');
        seededInput.removeAttribute('aria-activedescendant');
        activeSuggestion = -1;
    }

    function updateSeededSuggestions() {
        const search = seededInput.value.trim().toLowerCase();
        const matches = search ? playableCards.filter(card => card.name.toLowerCase().includes(search)).slice(0, 50) : [];
        const options = document.createDocumentFragment();
        matches.forEach((card, index) => {
            const option = document.createElement('li');
            option.id = `card-suggestion-${index}`;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            option.tabIndex = -1;
            option.textContent = card.name;
            options.append(option);
        });
        seededSuggestions.replaceChildren(options);
        closeSeededSuggestions();
        if (matches.length) {
            seededSuggestions.hidden = false;
            seededInput.setAttribute('aria-expanded', 'true');
        }
    }

    function selectSeededSuggestion(option) {
        seededInput.value = option.textContent;
        addSeededCard();
    }

    function addSeededCard() {
        const matches = findPlayableCards(seededInput.value);
        if (matches.length !== 1) {
            seededMessage.textContent = 'Choose a playable card from the suggestions.';
        } else if (seededValues.includes(matches[0].slug)) {
            seededMessage.textContent = 'That card is already selected.';
        } else if (!seededValues.includes('')) {
            seededMessage.textContent = 'All 20 slots are filled. Remove a card first.';
        } else {
            seededValues[seededValues.indexOf('')] = matches[0].slug;
            seededInput.value = '';
            seededSuggestions.replaceChildren();
            renderSeededCards();
        }
        closeSeededSuggestions();
        seededInput.focus();
    }

    const bulkDialog = document.getElementById('seeded-bulk-dialog');
    const bulkInput = document.getElementById('seeded-bulk-input');
    const bulkErrors = document.getElementById('seeded-bulk-errors');
    document.getElementById('seeded-bulk-open').addEventListener('click', () => {
        bulkDialog.showModal();
        bulkInput.focus();
    });
    document.getElementById('seeded-bulk-cancel').addEventListener('click', () => bulkDialog.close());
    bulkInput.addEventListener('input', () => bulkErrors.replaceChildren());
    const bulkSave = document.getElementById('seeded-bulk-save');
    const bulkCancel = document.getElementById('seeded-bulk-cancel');
    bulkDialog.addEventListener('cancel', event => {
        if (bulkSave.disabled) event.preventDefault();
    });
    bulkSave.addEventListener('click', async () => {
        const remaining = [];
        bulkErrors.replaceChildren();
        bulkSave.disabled = true;
        bulkCancel.disabled = true;
        bulkInput.disabled = true;
        for (const line of bulkInput.value.split(/\r?\n/)) {
            const text = line.trim();
            if (!text) continue;
            const printingMatch = text.match(/^(.+?)\s+\(([a-z0-9]+)\)\s+(\S+)$/i);
            let matches = findPlayableCards(text);
            const requestedPrinting = matches.length === 0 && printingMatch;
            if (requestedPrinting) matches = findPlayableCards(printingMatch[1]);
            if (matches.length === 0) {
                remaining.push(line);
                continue;
            }
            let error;
            if (matches.length > 1) {
                error = 'matches multiple playable cards';
            } else if (seededValues.includes(matches[0].slug)) {
                error = 'already selected';
            } else if (!seededValues.includes('')) {
                error = 'no empty slots remain';
            } else {
                let printing = null;
                if (requestedPrinting) {
                    try {
                        const [, , set, number] = printingMatch;
                        const response = await fetch(`/admin/cards/${encodeURIComponent(matches[0].slug)}/printings/${encodeURIComponent(set)}/${encodeURIComponent(number)}`, { headers: { Accept: 'application/json' } });
                        if (response.status === 404) {
                            error = 'printing not found for this card';
                        } else {
                            if (!response.ok) throw new Error(`Request failed with ${response.status}`);
                            printing = (await response.json()).printing;
                            if (!printing?.scryfall_id || !printing.img || !printing.artImg) throw new Error('Invalid printing response');
                        }
                    } catch (exception) {
                        console.error('Unable to load printing:', exception);
                        error = 'could not load printing; please try again';
                    }
                }
                if (!error) {
                    const index = seededValues.indexOf('');
                    seededValues[index] = matches[0].slug;
                    seededPrintings[index] = printing;
                    continue;
                }
            }
            remaining.push(line);
            const item = document.createElement('li');
            item.textContent = `${text}: ${error}.`;
            bulkErrors.append(item);
        }
        bulkInput.value = remaining.join('\n');
        renderSeededCards();
        bulkSave.disabled = false;
        bulkCancel.disabled = false;
        bulkInput.disabled = false;
        if (remaining.length) bulkInput.focus();
        else bulkDialog.close();
    });

    seededInput.addEventListener('input', updateSeededSuggestions);
    seededInput.addEventListener('focus', updateSeededSuggestions);
    seededSuggestions.addEventListener('mousedown', event => event.preventDefault());
    seededSuggestions.addEventListener('click', event => {
        const option = event.target.closest('[role="option"]');
        if (option) selectSeededSuggestion(option);
    });
    let suggestionPointerDown = false;
    document.addEventListener('pointerdown', () => { suggestionPointerDown = true; });
    document.addEventListener('pointerup', () => { suggestionPointerDown = false; });
    document.addEventListener('pointercancel', () => { suggestionPointerDown = false; });
    document.addEventListener('click', event => {
        if (event.target !== seededInput && !seededSuggestions.contains(event.target)) closeSeededSuggestions();
    });
    document.addEventListener('focusin', event => {
        if (!suggestionPointerDown && event.target !== seededInput && !seededSuggestions.contains(event.target)) closeSeededSuggestions();
    });
    document.getElementById('seeded-fill-missing').addEventListener('click', () => {
        const missing = seededValues.filter(value => !value).length;
        if (!missing) {
            seededMessage.textContent = 'All 20 slots are already filled.';
            return;
        }
        const selected = new Set(seededValues);
        const candidates = playableCards.filter(card => !selected.has(card.slug));
        if (candidates.length < missing) {
            seededMessage.textContent = 'Not enough distinct playable cards are available to fill the missing slots.';
            return;
        }
        for (let i = 0; i < missing; i++) {
            const randomIndex = i + Math.floor(Math.random() * (candidates.length - i));
            [candidates[i], candidates[randomIndex]] = [candidates[randomIndex], candidates[i]];
            seededValues[seededValues.indexOf('')] = candidates[i].slug;
        }
        renderSeededCards();
        seededMessage.textContent = `Filled ${missing} missing ${missing === 1 ? 'slot' : 'slots'} with random cards.`;
    });
    seededInput.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (seededSuggestions.hidden) updateSeededSuggestions();
            const options = seededSuggestions.children;
            if (!options.length || seededSuggestions.hidden) return;
            event.preventDefault();
            if (activeSuggestion >= 0) options[activeSuggestion].setAttribute('aria-selected', 'false');
            activeSuggestion = event.key === 'ArrowDown'
                ? (activeSuggestion + 1) % options.length
                : (activeSuggestion < 0 ? options.length - 1 : (activeSuggestion - 1 + options.length) % options.length);
            const option = options[activeSuggestion];
            option.setAttribute('aria-selected', 'true');
            seededInput.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        } else if (event.key === 'Escape' && !seededSuggestions.hidden) {
            event.preventDefault();
            closeSeededSuggestions();
        } else if (event.key === 'Tab') {
            closeSeededSuggestions();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (!seededSuggestions.hidden && activeSuggestion >= 0) {
                selectSeededSuggestion(seededSuggestions.children[activeSuggestion]);
            } else {
                addSeededCard();
            }
        }
    });
    document.querySelector('.seeded-form').addEventListener('submit', event => {
        if (seededValues.some(value => !value || !playableBySlug.has(value)) || new Set(seededValues).size !== 20) {
            event.preventDefault();
            seededMessage.textContent = 'Select 20 distinct playable cards before saving.';
            seededInput.focus();
        }
    });

    let seededDrag = null;
    document.getElementById('seeded-pairs').addEventListener('pointerdown', event => {
        const image = event.target.closest('.seeded-drag');
        if (!image || seededDrag || event.button !== 0) return;
        event.preventDefault();
        const rect = image.getBoundingClientRect();
        seededDrag = {
            pointerId: event.pointerId, image, from: Number(image.closest('.seeded-slot').dataset.index),
            x: event.clientX, y: event.clientY, width: rect.width, target: null, ghost: null, frame: null,
        };
        image.setPointerCapture(event.pointerId);
    });
    function updateSeededDragTarget() {
        seededDrag.target?.classList.remove('is-target');
        seededDrag.target = document.elementFromPoint(seededDrag.x, seededDrag.y)?.closest('.seeded-slot');
        seededDrag.target?.classList.add('is-target');
    }
    function scrollSeededDrag() {
        if (!seededDrag || !seededDrag.ghost) return;
        const edge = 64;
        const speed = seededDrag.y < edge ? -12 : seededDrag.y > window.innerHeight - edge ? 12 : 0;
        if (speed) {
            window.scrollBy(0, speed);
            updateSeededDragTarget();
        }
        seededDrag.frame = requestAnimationFrame(scrollSeededDrag);
    }
    document.getElementById('seeded-pairs').addEventListener('pointermove', event => {
        if (!seededDrag || event.pointerId !== seededDrag.pointerId) return;
        if (!seededDrag.ghost && Math.hypot(event.clientX - seededDrag.x, event.clientY - seededDrag.y) > 5) {
            seededDrag.ghost = seededDrag.image.cloneNode(true);
            seededDrag.ghost.classList.add('seeded-ghost');
            seededDrag.ghost.style.width = `${seededDrag.width}px`;
            document.body.append(seededDrag.ghost);
            seededDrag.frame = requestAnimationFrame(scrollSeededDrag);
        }
        if (!seededDrag.ghost) return;
        seededDrag.x = event.clientX;
        seededDrag.y = event.clientY;
        seededDrag.ghost.style.left = `${seededDrag.x - seededDrag.width / 2}px`;
        seededDrag.ghost.style.top = `${seededDrag.y - 30}px`;
        updateSeededDragTarget();
    });
    function finishSeededDrag(event, cancelled = false) {
        if (!seededDrag || event.pointerId !== seededDrag.pointerId) return;
        const from = seededDrag.from;
        const to = seededDrag.ghost && seededDrag.target ? Number(seededDrag.target.dataset.index) : null;
        seededDrag.target?.classList.remove('is-target');
        seededDrag.ghost?.remove();
        cancelAnimationFrame(seededDrag.frame);
        seededDrag = null;
        if (!cancelled && to !== null && from !== to) swapSeededCards(from, to);
    }
    document.getElementById('seeded-pairs').addEventListener('pointerup', finishSeededDrag);
    document.getElementById('seeded-pairs').addEventListener('pointercancel', event => finishSeededDrag(event, true));
    document.getElementById('seeded-pairs').addEventListener('lostpointercapture', event => finishSeededDrag(event, true));
    renderSeededCards();
    document.getElementById('seeded-save').disabled = false;

    @endif

    function bindCardPreviews() {
        document.querySelectorAll('.daily-content .card').forEach(card => {
            let timer;
            let start;
            const cancel = () => {
                clearTimeout(timer);
                timer = null;
                start = null;
                card.classList.remove('is-pressed');
            };
            card.addEventListener('pointerdown', event => {
                if (event.pointerType !== 'touch') return;
                start = { x: event.clientX, y: event.clientY };
                card.setPointerCapture(event.pointerId);
                timer = setTimeout(() => card.classList.add('is-pressed'), 450);
            });
            card.addEventListener('pointermove', event => {
                if (start && Math.hypot(event.clientX - start.x, event.clientY - start.y) > 10) cancel();
            });
            card.addEventListener('pointerup', cancel);
            card.addEventListener('pointercancel', cancel);
            card.addEventListener('lostpointercapture', cancel);
            card.addEventListener('contextmenu', event => event.preventDefault());
        });
    }
    bindCardPreviews();

    // Countdown timer for game day
    function updateCountdown() {
        const now = new Date();
        const currentDateStr = document.getElementById('current-date').textContent.trim();
        const nextDay = new Date(currentDateStr);
        nextDay.setUTCDate(nextDay.getUTCDate() + 1);
        nextDay.setUTCHours(6, 0, 0, 0);

        const diff = nextDay - now;
        if (diff > 0) {
            const hours = Math.floor(diff / (1000 * 60 * 60));
            const minutes = Math.floor((diff % (1000 * 60 * 60)) / (1000 * 60));
            const seconds = Math.floor((diff % (1000 * 60)) / 1000);
            document.getElementById('countdown-timer').textContent = `(${hours}h ${minutes}m ${seconds}s until next)`;
        } else {
            document.getElementById('countdown-timer').textContent = '';
        }
    }
    updateCountdown();
    setInterval(updateCountdown, 1000);

    @if ($page === 'seeded')
    const manageRuns = document.getElementById('manage-runs');
    const runsLoadError = document.getElementById('runs-load-error');
    const runsLoading = document.getElementById('runs-loading');
    let displayedRunsUrl = new URL(location.href);
    let runsRequest = null;
    @else
    const dateSelector = document.getElementById('date-selector');
    const dailyPanel = document.querySelector('.daily-stats');
    const dailyLoadError = document.getElementById('daily-load-error');
    let displayedDate = dateSelector.value;
    let dailyRequest = null;
    @endif
    history.replaceState({ ...history.state, adminPartial: true }, '', location.href);

    @if ($page === 'stats')
    document.querySelectorAll('.range-form').forEach(form => {
        const [from, to] = form.querySelectorAll('input[type="date"]');
        const error = form.querySelector('.range-error');
        const validRange = () => {
            const valid = from.value && to.value && from.value <= to.value && from.checkValidity() && to.checkValidity();
            error.hidden = Boolean(valid);
            return valid;
        };
        const updatePresets = () => {
            form.querySelectorAll('[data-range-days]').forEach(button => {
                button.setAttribute('aria-pressed', String(from.value === button.dataset.rangeStart && to.value === to.max));
            });
        };
        form.querySelectorAll('[data-range-days]').forEach(button => {
            button.addEventListener('click', () => {
                from.value = button.dataset.rangeStart;
                to.value = to.max;
                updatePresets();
                if (validRange()) form.requestSubmit();
            });
        });
        form.addEventListener('change', () => {
            updatePresets();
            if (validRange()) form.requestSubmit();
        });
        form.addEventListener('submit', event => { if (!validRange()) event.preventDefault(); });
    });
    document.querySelector('.admin-content').addEventListener('click', event => {
        const trigger = event.target.closest('[data-detail-dialog]');
        if (trigger) {
            document.getElementById(trigger.dataset.detailDialog).showModal();
            return;
        }
        const dialog = event.target.closest('.detail-dialog');
        if (!dialog) return;
        if (event.target.closest('[data-close-detail-dialog]')) {
            dialog.close();
        } else if (event.target === dialog) {
            const rect = dialog.getBoundingClientRect();
            if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) dialog.close();
        }
    });

    const localHourChart = document.getElementById('local-hour-chart');
    const resetTime = new Date(`${localHourChart.dataset.endDate}T06:00:00Z`);
    const resetMinute = resetTime.getHours() * 60 + resetTime.getMinutes();
    const localHours = Array(24).fill(0);
    for (const [minute, count] of Object.entries(JSON.parse(localHourChart.dataset.minutes))) {
        const time = new Date(Number(minute) * 60000);
        const localMinute = time.getHours() * 60 + time.getMinutes();
        const index = Math.floor(((localMinute - resetMinute + 1440) % 1440) / 60);
        localHours[index] += count;
    }
    const formatLocalHour = index => {
        const minute = (resetMinute + index * 60) % 1440;
        return `${String(Math.floor(minute / 60)).padStart(2, '0')}:${String(minute % 60).padStart(2, '0')}`;
    };
    const maxLocalHour = Math.max(...localHours);
    const hourDescriptions = [];
    localHours.forEach((count, index) => {
        const label = formatLocalHour(index);
        const description = `${label}–${formatLocalHour(index + 1)}: ${count} plays`;
        hourDescriptions.push(description);
        const bar = document.createElement('div');
        bar.className = 'hour-bar';
        bar.title = description;
        const fill = document.createElement('span');
        fill.style.height = `${maxLocalHour ? count / maxLocalHour * 100 : 0}%`;
        const text = document.createElement('small');
        text.textContent = label;
        bar.append(fill, text);
        localHourChart.append(bar);
    });
    localHourChart.setAttribute('aria-label', `Plays by local time: ${hourDescriptions.join('; ')}`);
    if (maxLocalHour > 0) {
        const peak = localHours.indexOf(maxLocalHour);
        document.getElementById('most-common-playtime').textContent = `${formatLocalHour(peak)}–${formatLocalHour(peak + 1)}`;
    }

    async function loadDaily(url, addHistory) {
        dailyRequest?.abort();
        const request = new AbortController();
        dailyRequest = request;
        dailyLoadError.hidden = true;
        dailyPanel.querySelector('.daily-content').setAttribute('aria-busy', 'true');
        try {
            const fetchUrl = new URL('{{ route('admin.dashboard', absolute: false) }}', location.origin);
            if (url.searchParams.has('date')) fetchUrl.searchParams.set('date', url.searchParams.get('date'));
            const response = await fetch(fetchUrl, { signal: request.signal });
            if (!response.ok) throw new Error(`Request failed (${response.status})`);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const content = page.querySelector('.daily-content');
            const selector = page.querySelector('#date-selector');
            if (!content || !selector) throw new Error('Daily results are missing from the response');
            if (request.signal.aborted) return;
            dailyPanel.querySelector('.daily-content').replaceWith(content);
            displayedDate = selector.value;
            dateSelector.value = displayedDate;
            document.querySelectorAll('.range-form input[name="date"]').forEach(input => { input.value = displayedDate; });
            document.getElementById('current-date').textContent = displayedDate;
            document.getElementById('historical-label').hidden = displayedDate === '{{ $gameDate }}';
            updateCountdown();
            bindCardPreviews();
            if (addHistory) {
                const currentUrl = new URL(location.href);
                if (displayedDate === '{{ $gameDate }}') currentUrl.searchParams.delete('date');
                else currentUrl.searchParams.set('date', displayedDate);
                history.pushState({ ...history.state, adminPartial: true }, '', currentUrl);
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('Unable to load daily results:', error);
            dateSelector.value = displayedDate;
            dailyLoadError.textContent = 'Could not load daily results. Please try again.';
            dailyLoadError.hidden = false;
        } finally {
            if (dailyRequest === request) {
                dailyRequest = null;
                dailyPanel.querySelector('.daily-content').removeAttribute('aria-busy');
            }
        }
    }

    dateSelector.addEventListener('change', () => {
        if (!dateSelector.value || !dateSelector.checkValidity()) {
            dateSelector.value = displayedDate;
            return;
        }
        const url = new URL(location.href);
        if (dateSelector.value === '{{ $gameDate }}') url.searchParams.delete('date');
        else url.searchParams.set('date', dateSelector.value);
        loadDaily(url, true);
    });
    @endif

    @if ($page === 'seeded')
    async function loadRuns(url, addHistory) {
        runsRequest?.abort();
        const request = new AbortController();
        runsRequest = request;
        runsLoadError.hidden = true;
        runsLoading.hidden = false;
        manageRuns.querySelector('.runs-content').setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: request.signal });
            if (!response.ok) throw new Error(`Request failed (${response.status})`);
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            const content = page.querySelector('#manage-runs .runs-content');
            if (!content) throw new Error('Seeded runs are missing from the response');
            if (request.signal.aborted) return;
            manageRuns.querySelector('.runs-content').replaceWith(content);
            displayedRunsUrl = new URL(url, location.href);
            if (addHistory) {
                const currentDate = new URL(location.href).searchParams.get('date');
                if (currentDate) displayedRunsUrl.searchParams.set('date', currentDate);
                else displayedRunsUrl.searchParams.delete('date');
                history.pushState({ ...history.state, adminPartial: true }, '', displayedRunsUrl);
                manageRuns.querySelector('.runs-pagination')?.focus({ preventScroll: true });
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
            console.error('Unable to load seeded runs:', error);
            runsLoadError.textContent = 'Could not load seeded runs. Please try again.';
            runsLoadError.hidden = false;
        } finally {
            if (runsRequest === request) {
                runsRequest = null;
                runsLoading.hidden = true;
                manageRuns.querySelector('.runs-content').removeAttribute('aria-busy');
            }
        }
    }

    manageRuns.addEventListener('click', event => {
        const toggle = event.target.closest('.run-matchups-toggle');
        if (toggle) {
            const list = document.getElementById(toggle.getAttribute('aria-controls'));
            toggle.classList.toggle('open');
            list.classList.toggle('open');
            toggle.setAttribute('aria-expanded', String(list.classList.contains('open')));
            return;
        }
        const link = event.target.closest('.runs-pagination a, .runs-sort-mobile, #sort-date');
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const url = new URL(link.href);
        const currentDate = new URL(location.href).searchParams.get('date');
        if (currentDate) url.searchParams.set('date', currentDate);
        else url.searchParams.delete('date');
        loadRuns(url.href, true);
    });
    @endif

    window.addEventListener('popstate', event => {
        if (!event.state?.adminPartial) {
            location.reload();
            return;
        }
        const url = new URL(location.href);
        @if ($page === 'stats')
        if ((url.searchParams.get('date') || '{{ $gameDate }}') !== displayedDate) {
            loadDaily(url, false);
        } else {
            dailyRequest?.abort();
            dateSelector.value = displayedDate;
        }
        @else
        if (['runs_page', 'runs_order'].some(key => url.searchParams.get(key) !== displayedRunsUrl.searchParams.get(key))) {
            loadRuns(url.href, false);
        } else {
            runsRequest?.abort();
        }
        @endif
    });

    // Stat graph functionality
    const statGraphModal = document.getElementById('stat-graph-modal');
    const statGraphTitle = document.getElementById('stat-graph-title');
    const statGraphCanvas = document.getElementById('stat-graph-canvas');
    const statGraphTooltip = document.getElementById('stat-graph-tooltip');
    const statGraphMessage = document.getElementById('stat-graph-loading');
    const closeModalBtn = statGraphModal.querySelector('.stat-graph-modal-close');
    const graphPadding = { left: 55, right: 25, top: 25, bottom: 40 };
    let graphState = null;
    let graphRequest = 0;
    let graphPointer = null;

    function formatGraphValue(metric, value) {
        if (value === null || value === undefined) return 'No data';
        if (['avgDuration', 'fastest'].includes(metric)) return (value / 1000).toFixed(1) + ' s';
        if (metric === 'avgScore') return value.toFixed(2);
        return String(Math.round(value));
    }

    function formatAxisValue(metric, value) {
        if (['avgDuration', 'fastest'].includes(metric)) return (value / 1000).toFixed(1);
        if (metric === 'avgScore') return value.toFixed(1);
        return String(Math.round(value));
    }

    function drawGraph() {
        const { data, metric, selected } = graphState;
        const canvas = statGraphCanvas;
        const ctx = canvas.getContext('2d');
        const rect = canvas.parentElement.getBoundingClientRect();
        canvas.width = rect.width;
        canvas.height = rect.height;

        const { left, right, top, bottom } = graphPadding;
        const graphWidth = canvas.width - left - right;
        const graphHeight = canvas.height - top - bottom;
        const values = data.map(d => d.value).filter(v => v !== null);
        const maxValue = values.reduce((max, value) => Math.max(max, value), 0) || 1;

        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.font = '12px system-ui, sans-serif';
        ctx.lineWidth = 1;
        for (let i = 0; i <= 5; i++) {
            const y = top + (graphHeight / 5) * i;
            ctx.strokeStyle = '#3a3f4f';
            ctx.beginPath();
            ctx.moveTo(left, y);
            ctx.lineTo(canvas.width - right, y);
            ctx.stroke();
            ctx.fillStyle = '#c3c6d1';
            ctx.textAlign = 'right';
            ctx.fillText(formatAxisValue(metric, maxValue - (maxValue / 5) * i), left - 8, y + 4);
        }

        const points = data.map((d, i) => ({
            x: left + (graphWidth / (data.length - 1 || 1)) * i,
            y: d.value === null ? null : top + graphHeight - (d.value / maxValue) * graphHeight,
            value: d.value,
            date: d.date,
            firstTenCopied: d.firstTenCopied,
        }));

        ctx.strokeStyle = '#8bb9ff';
        ctx.lineWidth = 2;
        ctx.beginPath();
        let drawing = false;
        points.forEach(point => {
            if (point.y === null) { drawing = false; return; }
            if (drawing) ctx.lineTo(point.x, point.y);
            else ctx.moveTo(point.x, point.y);
            drawing = true;
        });
        ctx.stroke();

        const selectedPoint = points.find(point => point.date === selected?.date);
        if (data.length > 40) {
            if (selectedPoint) {
                ctx.strokeStyle = 'rgba(190, 190, 190, 0.55)';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(selectedPoint.x, top);
                ctx.lineTo(selectedPoint.x, top + graphHeight);
                ctx.stroke();
            }
        } else {
            points.forEach(point => {
                if (point.y === null) return;
                const isSelected = point.date === selected?.date;
                if (metric === 'shares' && point.firstTenCopied) {
                    ctx.font = `${isSelected ? 18 : 14}px system-ui, sans-serif`;
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'middle';
                    ctx.fillText('☑️', point.x, point.y);
                    ctx.textBaseline = 'alphabetic';
                } else {
                    ctx.fillStyle = isSelected ? '#ffffff' : '#8bb9ff';
                    ctx.beginPath();
                    ctx.arc(point.x, point.y, isSelected ? 7 : 4, 0, Math.PI * 2);
                    ctx.fill();
                    if (isSelected) {
                        ctx.strokeStyle = '#8bb9ff';
                        ctx.lineWidth = 3;
                        ctx.stroke();
                    }
                }
            });
        }

        ctx.fillStyle = '#c3c6d1';
        ctx.textAlign = 'center';
        ctx.font = '11px system-ui, sans-serif';
        const step = Math.max(1, Math.floor(data.length / 8));
        const multipleYears = data[0].date.slice(0, 4) !== data[data.length - 1].date.slice(0, 4);
        points.forEach((point, i) => {
            if (i % step === 0 || i === data.length - 1) {
                const [year, month, day] = point.date.split('-');
                const label = `${Number(month)}/${Number(day)}${multipleYears ? '/' + year.slice(-2) : ''}`;
                ctx.fillText(label, point.x, canvas.height - bottom + 20);
            }
        });

        graphState.points = points;
        if (selectedPoint) {
            statGraphTooltip.textContent = `${selectedPoint.date}: ${formatGraphValue(metric, selectedPoint.value)}`;
            if (data.length > 40 && metric === 'shares' && selectedPoint.firstTenCopied) {
                statGraphTooltip.textContent += ' (first 10 copied)';
            }
            statGraphTooltip.style.left = Math.min(Math.max(selectedPoint.x, 70), canvas.width - 70) + 'px';
            statGraphTooltip.style.top = Math.max((selectedPoint.y ?? top + 40) - 40, 0) + 'px';
            statGraphTooltip.style.transform = 'translateX(-50%)';
            statGraphTooltip.classList.add('visible');
        } else {
            statGraphTooltip.classList.remove('visible');
        }
    }

    function pointAt(event) {
        if (!graphState?.points) return null;
        const rect = statGraphCanvas.getBoundingClientRect();
        const x = event.clientX - rect.left;
        const y = event.clientY - rect.top;
        let closest = null;
        let closestDistance = 16;
        graphState.points.forEach(point => {
            if (point.y === null) return;
            const distance = Math.hypot(point.x - x, point.y - y);
            if (distance <= closestDistance) {
                closest = point;
                closestDistance = distance;
            }
        });
        return closest;
    }

    statGraphCanvas.addEventListener('mousemove', event => {
        statGraphCanvas.style.cursor = graphState?.data.length > 40 ? 'crosshair' : pointAt(event) ? 'pointer' : 'default';
    });
    statGraphCanvas.addEventListener('click', event => {
        if (!graphState || graphState.data.length > 40) return;
        const point = pointAt(event);
        graphState.selected = point && point.date !== graphState.selected?.date ? point : null;
        drawGraph();
    });

    function selectGraphDay(event) {
        const rect = statGraphCanvas.getBoundingClientRect();
        const width = statGraphCanvas.width - graphPadding.left - graphPadding.right;
        const fraction = Math.min(1, Math.max(0, (event.clientX - rect.left - graphPadding.left) / width));
        const point = graphState.points[Math.round(fraction * (graphState.points.length - 1))];
        if (point.date !== graphState.selected?.date) {
            graphState.selected = point;
            drawGraph();
        }
    }

    statGraphCanvas.addEventListener('pointerdown', event => {
        if (!graphState || graphState.data.length <= 40 || !event.isPrimary || event.button !== 0) return;
        event.preventDefault();
        graphPointer = event.pointerId;
        statGraphCanvas.setPointerCapture(event.pointerId);
        selectGraphDay(event);
    });
    statGraphCanvas.addEventListener('pointermove', event => {
        if (graphState && graphPointer === event.pointerId) selectGraphDay(event);
    });
    for (const type of ['pointerup', 'pointercancel', 'lostpointercapture']) {
        statGraphCanvas.addEventListener(type, event => {
            if (graphPointer === event.pointerId) graphPointer = null;
        });
    }

    async function openStatGraph(metric, label, from, to) {
        const request = ++graphRequest;
        graphState = null;
        graphPointer = null;
        statGraphCanvas.classList.remove('scrubbable');
        statGraphTitle.textContent = `${label} — ${from} to ${to}`;
        statGraphMessage.textContent = 'Loading...';
        statGraphMessage.hidden = false;
        statGraphTooltip.classList.remove('visible');
        statGraphCanvas.getContext('2d').clearRect(0, 0, statGraphCanvas.width, statGraphCanvas.height);
        statGraphModal.classList.add('open');

        try {
            const params = new URLSearchParams({ metric, from, to });
            const response = await fetch(`{{ route('admin.stat-history', absolute: false) }}?${params}`, {
                headers: { Accept: 'application/json' },
            });
            if (!response.ok) throw new Error(`Request failed (${response.status})`);
            const { data } = await response.json();
            if (request !== graphRequest) return;
            if (data.every(d => d.value === null)) {
                statGraphMessage.textContent = 'No data for the selected date range.';
                return;
            }
            statGraphMessage.hidden = true;
            graphState = { data, metric, selected: null, points: [] };
            statGraphCanvas.classList.toggle('scrubbable', data.length > 40);
            drawGraph();
        } catch (error) {
            if (request !== graphRequest) return;
            console.error('Error loading stat graph:', error);
            statGraphMessage.textContent = 'Error loading data';
        }
    }

    function closeStatGraph() {
        graphRequest++;
        graphState = null;
        graphPointer = null;
        statGraphCanvas.classList.remove('scrubbable');
        statGraphModal.classList.remove('open');
        statGraphTooltip.classList.remove('visible');
    }

    document.querySelectorAll('.all-time-stats .stat[data-metric], .insights .stat[data-metric]').forEach(card => {
        card.addEventListener('click', () => {
            const panel = card.closest('.all-time-stats, .insights');
            openStatGraph(card.dataset.metric, card.dataset.label, panel.dataset.from, panel.dataset.to);
        });
    });
    closeModalBtn.addEventListener('click', closeStatGraph);
    statGraphModal.addEventListener('click', event => {
        if (event.target === statGraphModal) closeStatGraph();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && statGraphModal.classList.contains('open')) closeStatGraph();
    });
    window.addEventListener('resize', () => { if (graphState) drawGraph(); });
</script>
</body>
</html>
