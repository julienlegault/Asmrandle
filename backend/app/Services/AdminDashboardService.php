<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    public function __construct(
        private GameService $games,
        private StatisticsService $statistics,
        private GameInsightsService $insights,
    ) {}

    public function data(string $page, $viewDate, $runsOrder, bool $editing, bool $hasSource, $sourceDate, array $ranges = []): array
    {
        $gameDate = $this->games->gameDate();

        // Allow viewing historical dates via query parameter
        if ($viewDate) {
            try {
                $viewDate = Carbon::createFromFormat('Y-m-d', $viewDate, 'UTC')->toDateString();
                // Ensure viewing historical dates only (not future dates)
                if ($viewDate > $gameDate) {
                    $viewDate = null;
                }
            } catch (\Exception) {
                $viewDate = null;
            }
        }
        $date = $viewDate ?? $gameDate;

        $source = null;
        if ($hasSource) {
            $source = DB::table('daily_challenges')->where('seeded', true)
                ->where('date', $sourceDate)->first();
            abort_unless($source, 404);
            if ($editing && ($source->started_at !== null || $source->date < $gameDate)) {
                abort(409, 'This run has already started or its date has passed.');
            }
        }
        $sourceCards = $source ? json_decode($source->cards, true, flags: JSON_THROW_ON_ERROR) : [];
        $sourceEmojis = $source && $source->perfect_score_emojis
            ? json_decode($source->perfect_score_emojis, true, flags: JSON_THROW_ON_ERROR) : '';

        return array_merge(
            [
                'page' => $page,
                'date' => $date,
                'gameDate' => $gameDate,
                'source' => $source,
                'sourceCards' => $sourceCards,
                'sourceEmojis' => $sourceEmojis,
                'editing' => $editing,
                'logos' => SeededRunService::LOGOS,
            ],
            $page === 'stats' ? $this->statsData($date, $gameDate, $ranges) : [],
            $page === 'seeded' ? $this->seededData($runsOrder) : [],
        );
    }

    private function statsData(string $date, string $gameDate, array $ranges): array
    {
        $start = Carbon::parse($date, 'UTC')->addHours(6);
        $end = $start->copy()->addDay();
        $results = DB::table('game_results')->whereNotNull('completed_at')->where('date', $date)->get();

        $practiceToday = DB::table('practice_plays')->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)->count();

        $customStats = isset($ranges['stats_from']);
        $presetStarts = [];
        foreach ([30, 60, 365] as $days) {
            $presetStarts[$days] = Carbon::parse($gameDate, 'UTC')->subDays($days - 1)->toDateString();
        }
        $statsFrom = $ranges['stats_from'] ?? $presetStarts[30];
        $statsTo = $ranges['stats_to'] ?? $gameDate;
        $insightsFrom = $ranges['insights_from'] ?? $presetStarts[30];
        $insightsTo = $ranges['insights_to'] ?? $gameDate;
        $rangeResults = DB::table('game_results')->whereNotNull('completed_at')->whereBetween('date', [$statsFrom, $statsTo]);
        $rangePractice = DB::table('practice_plays')
            ->where('created_at', '>=', Carbon::parse($statsFrom, 'UTC')->addHours(6))
            ->where('created_at', '<', Carbon::parse($statsTo, 'UTC')->addDay()->addHours(6));
        $totalGames = (clone $rangeResults)->count() + (clone $rangePractice)->count();
        $totalScoresShared = (clone $rangeResults)->where('score_copied', true)->count();
        $totalAbandoned = DB::table('game_results')->whereNull('completed_at')->whereBetween('date', [$statsFrom, $statsTo])->count();
        $abandonedToday = DB::table('game_results')->whereNull('completed_at')->where('date', $date)->get();
        // rounds_completed N means the player quit during round N + 1.
        $abandonedByRound = array_fill(0, 10, 0);
        foreach ($abandonedToday as $run) {
            $abandonedByRound[min((int) $run->rounds_completed, 9)]++;
        }
        $allTimeDurations = $this->statistics->getDurationStats(clone $rangeResults, clone $rangePractice);
        $dailyDurations = $this->statistics->getDurationStats(
            DB::table('game_results')->whereNotNull('completed_at')->where('date', $date),
            DB::table('practice_plays')->where('created_at', '>=', $start)->where('created_at', '<', $end),
        );
        $challenge = DB::table('daily_challenges')->where('date', $date)->first();
        $cards = $challenge ? json_decode($challenge->cards, true, flags: JSON_THROW_ON_ERROR) : [];
        $counts = [array_fill(0, 11, 0), array_fill(0, 11, 0)];
        $correct = [array_fill(0, 10, 0), array_fill(0, 10, 0)];
        $modeTotals = [0, 0];

        foreach ($results as $result) {
            $mode = (int) $result->hard_mode;
            $modeTotals[$mode]++;
            $counts[$mode][$result->score]++;
            foreach (json_decode($result->answers, true, flags: JSON_THROW_ON_ERROR) as $index => $answer) {
                $correct[$mode][$index] += (int) $answer;
            }
        }

        $hardestQuestion = null;
        $totalDailyGames = array_sum($modeTotals);
        if ($totalDailyGames > 0) {
            foreach (array_chunk($cards, 2) as $index => $pair) {
                $right = $correct[0][$index] + $correct[1][$index];
                if ($hardestQuestion === null || $right < $hardestQuestion['correct']) {
                    $hardestQuestion = ['number' => $index + 1, 'correct' => $right];
                }
            }
        }
        if ($hardestQuestion !== null) {
            $hardestQuestion['percentage'] = $hardestQuestion['correct'] / $totalDailyGames * 100;
        }

        // Calculate statistics for the top section
        $scoresShared = $results->where('score_copied', true)->count();
        $firstTenCopied = $results->where('first_ten', true)->where('score_copied', true)->isNotEmpty();

        return compact(
            'results', 'practiceToday', 'totalGames', 'totalScoresShared', 'allTimeDurations', 'dailyDurations',
            'cards', 'counts', 'correct', 'modeTotals', 'hardestQuestion', 'scoresShared', 'firstTenCopied',
            'totalAbandoned', 'abandonedByRound',
        ) + [
            'abandonedToday' => count($abandonedToday),
            'perfectScoreStats' => $this->statistics->getPerfectScoreStats($statsTo, $statsFrom),
            'dailyPlaysPerDay' => $this->statistics->getDailyPlaysPerDayAverage($statsTo, $statsFrom),
            'allTimeAverageScore' => $this->statistics->getAllTimeAverageScore($statsFrom, $statsTo),
            'insights' => $this->insights->build($insightsTo, $insightsFrom),
            'statsFrom' => $statsFrom,
            'statsTo' => $statsTo,
            'insightsFrom' => $insightsFrom,
            'insightsTo' => $insightsTo,
            'presetStarts' => $presetStarts,
            'customStats' => $customStats,
            'customInsights' => isset($ranges['insights_from']),
        ];
    }

    private function seededData($runsOrder): array
    {
        $runsOrder = $runsOrder === 'asc' ? 'asc' : 'desc';
        $seededRuns = DB::table('daily_challenges')->where('seeded', true)
            ->orderBy('date', $runsOrder)->paginate(10, ['*'], 'runs_page')
            ->withPath(route('admin.seeded-runs', absolute: false))->withQueryString()->fragment('manage-runs');

        // Only the cards shown in the current page of runs need their names and images.
        $cardSlugs = $seededRuns->getCollection()
            ->flatMap(fn ($run) => collect(json_decode($run->cards, true, flags: JSON_THROW_ON_ERROR))->pluck('name'))
            ->filter()->unique()->values();
        $allCardsMap = DB::table('cards')->whereIn('slug', $cardSlugs)
            ->get(['slug', 'name', 'image_url'])->keyBy('slug');

        $eligibleCards = DB::table('cards')->where('legal', true)->whereNotNull('inclusion')
            ->where('potential_decks', '>', 0)->orderBy('name')
            ->get(['slug', 'name', 'image_url', 'inclusion', 'potential_decks']);

        return compact('runsOrder', 'seededRuns', 'eligibleCards', 'allCardsMap');
    }
}
