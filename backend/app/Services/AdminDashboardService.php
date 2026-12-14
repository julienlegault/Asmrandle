<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminDashboardService
{
    private const COMPLETED_GAMES_OFFSET = 17966;

    public function __construct(
        private GameService $games,
        private StatisticsService $statistics,
        private GameInsightsService $insights,
    ) {}

    public function data(string $page, $viewDate, $runsOrder, bool $editing, bool $hasSource, $sourceDate): array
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

        $start = Carbon::parse($date, 'UTC')->addHours(6);
        $end = $start->copy()->addDay();
        $results = DB::table('game_results')->where('date', $date)->get();

        $practiceToday = DB::table('practice_plays')->where('created_at', '>=', $start)
            ->where('created_at', '<', $end)->count();

        $totalGames = DB::table('game_results')->count() + DB::table('practice_plays')->count() + self::COMPLETED_GAMES_OFFSET;
        $totalScoresShared = DB::table('game_results')->where('score_copied', true)->count();
        $allTimeDurations = $this->statistics->getDurationStats(DB::table('game_results'), DB::table('practice_plays'));
        $dailyDurations = $this->statistics->getDurationStats(
            DB::table('game_results')->where('date', $date),
            DB::table('practice_plays')->where('created_at', '>=', $start)->where('created_at', '<', $end),
        );
        $challenge = DB::table('daily_challenges')->where('date', $date)->first();
        $cards = $challenge ? json_decode($challenge->cards, true, flags: JSON_THROW_ON_ERROR) : [];
        $counts = [array_fill(0, 11, 0), array_fill(0, 11, 0)];
        $correct = [array_fill(0, 10, 0), array_fill(0, 10, 0)];
        $modeTotals = [0, 0];
        $runsOrder = $runsOrder === 'asc' ? 'asc' : 'desc';
        $seededRuns = DB::table('daily_challenges')->where('seeded', true)
            ->orderBy('date', $runsOrder)->paginate(10, ['*'], 'runs_page')
            ->withPath(route('admin.seeded-runs', absolute: false))->withQueryString()->fragment('manage-runs');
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
        $eligibleCards = DB::table('cards')->where('legal', true)->whereNotNull('inclusion')
            ->where('potential_decks', '>', 0)->orderBy('name')
            ->get(['slug', 'name', 'image_url', 'inclusion', 'potential_decks']);
        $logos = SeededRunService::LOGOS;

        $allCardsMap = DB::table('cards')->get()->keyBy('slug');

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

        $perfectScoreStats = $this->statistics->getPerfectScoreStats($gameDate);
        $dailyPlaysPerDay = $this->statistics->getDailyPlaysPerDayAverage($gameDate);
        $allTimeAverageScore = $this->statistics->getAllTimeAverageScore();
        $insights = $page === 'stats' ? $this->insights->build($gameDate) : null;

        return compact(
            'page', 'date', 'gameDate', 'totalGames', 'practiceToday', 'results', 'cards', 'counts', 'correct', 'modeTotals', 'hardestQuestion',
            'seededRuns', 'runsOrder', 'source', 'sourceCards', 'sourceEmojis', 'editing', 'eligibleCards', 'logos',
            'firstTenCopied', 'scoresShared', 'totalScoresShared', 'allTimeDurations', 'dailyDurations',
            'perfectScoreStats', 'dailyPlaysPerDay', 'allTimeAverageScore', 'allCardsMap', 'insights',
        );
    }
}
