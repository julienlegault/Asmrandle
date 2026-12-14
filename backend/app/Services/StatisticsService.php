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

    public function getPerfectScoreStats(string $date): array
    {
        $stats = DB::table('game_results')
            ->where('date', '<', $date)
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

    public function getDailyPlaysPerDayAverage(string $date): float
    {
        $stats = DB::table('game_results')
            ->where('date', '<', $date)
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

    public function getAllTimeAverageScore(): float
    {
        $result = DB::table('game_results')->selectRaw('AVG(score) as average')->first();

        return $result->average ?? 0;
    }

    public function history(string $metric, int $days): array
    {
        $endDate = Carbon::parse($this->games->gameDate(), 'UTC');
        $data = [];

        for ($offset = $days - 1; $offset >= 0; $offset--) {
            $date = $endDate->copy()->subDays($offset)->toDateString();
            $start = Carbon::parse($date, 'UTC')->addHours(6);
            $end = $start->copy()->addDay();
            $results = fn () => DB::table('game_results')->where('date', $date);
            $practice = fn () => DB::table('practice_plays')->where('created_at', '>=', $start)->where('created_at', '<', $end);

            $durations = fn () => $this->getDurationStats($results(), $practice());
            $durationTotals = in_array($metric, ['speedy', 'fastest', 'avgDuration'], true) ? $durations() : null;

            $value = match ($metric) {
                'games' => $results()->count() + $practice()->count(),
                'dailyPlays' => $results()->count(),
                'shares' => $results()->where('score_copied', true)->count(),
                'perfects' => $results()->where('score', 10)->count(),
                'speedy' => $durationTotals['speedy'],
                'fastest' => $durationTotals['fastest'],
                'avgDuration' => $durationTotals['average'],
                'avgScore' => ($avg = $results()->avg('score')) === null ? null : (float) $avg,
            };

            $point = ['date' => $date, 'value' => $value];
            if ($metric === 'shares') {
                $point['firstTenCopied'] = $results()->where('first_ten', true)->where('score_copied', true)->exists();
            }
            $data[] = $point;
        }

        return $data;
    }
}
