<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class StatisticsService
{
    public function __construct(private GameService $games) {}

    public function getDurationStats(Builder ...$queries): array
    {
        $count = 0;
        $total = 0;
        $fastest = null;
        $speedy = 0;

        foreach ($queries as $query) {
            $stats = $query->whereNotNull('duration_ms')
                ->selectRaw('COUNT(*) as run_count, SUM(duration_ms) as total_duration, MIN(duration_ms) as fastest_duration')
                ->selectRaw('SUM(CASE WHEN duration_ms < 60000 THEN 1 ELSE 0 END) as speedy_count')
                ->first();
            $count += (int) $stats->run_count;
            $total += (int) $stats->total_duration;
            $speedy += (int) $stats->speedy_count;
            if ($stats->fastest_duration !== null) {
                $duration = (int) $stats->fastest_duration;
                $fastest = $fastest === null ? $duration : min($fastest, $duration);
            }
        }

        return [
            'speedy' => $speedy,
            'fastest' => $fastest,
            'average' => $count ? $total / $count : null,
        ];
    }

    public function getPerfectScoreStats(string $date, string $from): array
    {
        $stats = DB::table('game_results')
            ->whereNotNull('completed_at')
            ->whereBetween('date', [$from, $date])
            ->selectRaw('COUNT(DISTINCT date) as total_days')
            ->selectRaw('COUNT(DISTINCT CASE WHEN score = 10 THEN date END) as days_with_perfects')
            ->first();

        $totalDays = (int) $stats->total_days;

        if ($totalDays === 0) {
            return ['noPerfects' => 0, 'totalDays' => 0, 'percentage' => 0];
        }

        $daysWithPerfects = (int) $stats->days_with_perfects;
        $daysWithNoPerfects = $totalDays - $daysWithPerfects;
        $percentage = ($daysWithNoPerfects / $totalDays) * 100;

        return [
            'noPerfects' => $daysWithNoPerfects,
            'totalDays' => $totalDays,
            'percentage' => $percentage,
        ];
    }

    public function getDailyPlaysPerDayAverage(string $date, string $from): float
    {
        $stats = DB::table('game_results')
            ->whereNotNull('completed_at')
            ->whereBetween('date', [$from, $date])
            ->selectRaw('COUNT(*) as total_plays')
            ->selectRaw('COUNT(DISTINCT date) as total_days')
            ->first();

        $totalDays = (int) $stats->total_days;
        $totalPlays = (int) $stats->total_plays;

        if ($totalDays === 0) {
            return 0;
        }

        return $totalPlays / $totalDays;
    }

    public function getAllTimeAverageScore(string $from, string $to): float
    {
        $result = DB::table('game_results')
            ->whereNotNull('completed_at')
            ->whereBetween('date', [$from, $to])
            ->selectRaw('AVG(score) as average')->first();

        return $result->average ?? 0;
    }

    public function history(string $metric, int $days, ?string $until = null): array
    {
        $endDate = Carbon::parse($until ?? $this->games->gameDate(), 'UTC');
        $firstDate = $endDate->copy()->subDays($days - 1)->toDateString();
        $lastDate = $endDate->toDateString();

        // A game day runs from 06:00 UTC on its date to 06:00 UTC the next day.
        $windowStart = Carbon::parse($firstDate, 'UTC')->addHours(6);
        $windowEnd = Carbon::parse($lastDate, 'UTC')->addDay()->addHours(6);

        $resultRows = DB::table('game_results')
            ->whereNotNull('completed_at')
            ->whereBetween('date', [$firstDate, $lastDate])
            ->groupBy('date')
            ->select('date')
            ->selectRaw('COUNT(*) as plays')
            ->selectRaw('SUM(CASE WHEN score_copied = 1 THEN 1 ELSE 0 END) as shares')
            ->selectRaw('MAX(CASE WHEN first_ten = 1 AND score_copied = 1 THEN 1 ELSE 0 END) as first_ten_copied')
            ->selectRaw('SUM(CASE WHEN score = 10 THEN 1 ELSE 0 END) as perfects')
            ->selectRaw('AVG(score) as avg_score')
            ->selectRaw('COUNT(duration_ms) as duration_count, SUM(duration_ms) as duration_total, MIN(duration_ms) as fastest')
            ->selectRaw('SUM(CASE WHEN duration_ms < 60000 THEN 1 ELSE 0 END) as speedy')
            ->get()
            ->keyBy('date');

        $abandonedRows = DB::table('game_results')
            ->whereNull('completed_at')
            ->whereBetween('date', [$firstDate, $lastDate])
            ->groupBy('date')
            ->select('date')
            ->selectRaw('COUNT(*) as abandoned')
            ->get()
            ->keyBy('date');

        $gameDay = $this->gameDayExpression();
        $practiceRows = DB::table('practice_plays')
            ->where('created_at', '>=', $windowStart)
            ->where('created_at', '<', $windowEnd)
            ->groupByRaw($gameDay)
            ->selectRaw("{$gameDay} as game_date")
            ->selectRaw('COUNT(*) as plays')
            ->selectRaw('COUNT(duration_ms) as duration_count, SUM(duration_ms) as duration_total, MIN(duration_ms) as fastest')
            ->selectRaw('SUM(CASE WHEN duration_ms < 60000 THEN 1 ELSE 0 END) as speedy')
            ->get()
            ->keyBy('game_date');

        $data = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = $endDate->copy()->subDays($offset)->toDateString();
            $results = $resultRows->get($date);
            $practice = $practiceRows->get($date);
            $abandoned = $abandonedRows->get($date);

            $durationCount = (int) ($results->duration_count ?? 0) + (int) ($practice->duration_count ?? 0);
            $durationTotal = (int) ($results->duration_total ?? 0) + (int) ($practice->duration_total ?? 0);
            $fastest = collect([$results->fastest ?? null, $practice->fastest ?? null])
                ->filter(fn ($duration) => $duration !== null)
                ->map(fn ($duration) => (int) $duration)
                ->min();

            $value = match ($metric) {
                'games' => (int) ($results->plays ?? 0) + (int) ($practice->plays ?? 0),
                'dailyPlays' => (int) ($results->plays ?? 0),
                'abandoned' => (int) ($abandoned->abandoned ?? 0),
                'shares' => (int) ($results->shares ?? 0),
                'perfects' => (int) ($results->perfects ?? 0),
                'speedy' => (int) ($results->speedy ?? 0) + (int) ($practice->speedy ?? 0),
                'fastest' => $fastest,
                'avgDuration' => $durationCount ? $durationTotal / $durationCount : null,
                'avgScore' => isset($results->avg_score) ? (float) $results->avg_score : null,
            };

            $point = ['date' => $date, 'value' => $value];
            if ($metric === 'shares') {
                $point['firstTenCopied'] = (bool) ($results->first_ten_copied ?? false);
            }
            $data[] = $point;
        }

        return $data;
    }

    private function gameDayExpression(): string
    {
        // Shift timestamps back six hours so each play is grouped under the game day it belongs to.
        return DB::connection()->getDriverName() === 'sqlite'
            ? "date(created_at, '-6 hours')"
            : 'DATE(DATE_SUB(created_at, INTERVAL 6 HOUR))';
    }
}
