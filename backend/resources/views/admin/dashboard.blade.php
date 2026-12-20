<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Admin dashboard - Asmrandle</title>
    <link rel="icon" type="image/png" sizes="96x96" href="/favicons/admin-favicon.png">
    <link rel="stylesheet" href="/assets/admin.css">
</head>
<body data-page="{{ $page }}" data-game-date="{{ $gameDate }}" data-dashboard-url="{{ route('admin.dashboard', absolute: false) }}">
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
            <div class="stat" data-metric="abandoned" data-label="Abandoned runs">
                <div class="stat-label">Abandoned runs</div>
                <strong>{{ number_format($totalAbandoned) }}</strong>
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
                <button type="button" class="stat" data-detail-dialog="daily-abandoned-dialog" aria-haspopup="dialog" aria-controls="daily-abandoned-dialog"><span class="stat-label">Abandoned runs</span><strong>{{ number_format($abandonedToday) }}</strong></button>
            </div>
            <dialog id="daily-abandoned-dialog" class="detail-dialog daily-score-dialog" aria-labelledby="daily-abandoned-title">
            <button type="button" class="stat-graph-modal-close" data-close-detail-dialog aria-label="Close">×</button>
            <h2 id="daily-abandoned-title">Abandoned runs — {{ $date }}</h2>
            @php
                $maxAbandoned = max(1, max($abandonedByRound));
            @endphp
            <div class="chart" role="img" aria-label="Abandoned runs by round: {{ collect($abandonedByRound)->map(fn ($count, $index) => 'Round '.($index + 1).': '.$count)->implode('; ') }}">
                @foreach ($abandonedByRound as $index => $count)
                    <div class="bar-group">
                        <div class="bars">
                            <div class="bar combined" title="{{ $count }} abandoned in round {{ $index + 1 }}" style="height: {{ $count / $maxAbandoned * 100 }}%">
                                @if ($count > 0)
                                    <span class="bar-label">{{ $count }}</span>
                                @endif
                            </div>
                        </div>
                        <div>{{ $index + 1 }}</div>
                    </div>
                @endforeach
            </div>
            </dialog>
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
                                        <form method="post" action="{{ route('admin.seeded-runs.delete', $run->date, absolute: false) }}" class="delete-seeded-run">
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
    <div id="stat-graph-modal" class="stat-graph-modal" data-history-url="{{ route('admin.stat-history', absolute: false) }}">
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
@if ($page === 'seeded')
<script type="application/json" id="eligible-cards-data">@json($eligibleCards)</script>
<script type="application/json" id="source-cards-data">@json($sourceCards)</script>
<script src="/assets/seeded-editor.js"></script>
@endif
<script src="/assets/admin.js"></script>
<script src="/assets/stat-graph.js"></script>
</body>
</html>
