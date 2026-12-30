<?php

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class GameInsightsService
{
    private const WINDOW_DAYS = 30;

    private const FAST_PERFECT_MS = 33000;

    private const MAX_DAILY_SUBMISSIONS = 1;

    private const SUSPICIOUS_ROWS = 20;

    private const TOP_PLAYERS = 10;

    private const SPEED_BUCKETS = [
        ['label' => 'Under 33 s', 'max' => 33],
        ['label' => '33–40 s', 'max' => 41],
        ['label' => '41–49 s', 'max' => 50],
        ['label' => '50–55 s', 'max' => 56],
        ['label' => '56–59 s', 'max' => 60],
        ['label' => '60–70 s', 'max' => 71],
        ['label' => '71 s–<2 min', 'max' => 120],
        ['label' => '2–<3 min', 'max' => 180],
        ['label' => '3–<5 min', 'max' => 300],
        ['label' => '5 min+', 'max' => null],
    ];

    private const SPREAD_BUCKETS = [
        ['label' => '1 day', 'min' => 1, 'max' => 1],
        ['label' => '2–3 days', 'min' => 2, 'max' => 3],
        ['label' => '4–7 days', 'min' => 4, 'max' => 7],
        ['label' => '8–14 days', 'min' => 8, 'max' => 14],
        ['label' => '15+ days', 'min' => 15, 'max' => null],
    ];

    /**
     * Device-based metrics skip submissions without a device ID.
     */
    public function build(string $gameDate, ?string $from = null): array
    {
        $to = $gameDate;
        $from ??= $this->windowStart($gameDate, self::WINDOW_DAYS);
        $results = DB::table('game_results')->whereNotNull('completed_at')->whereBetween('date', [$from, $to])
            ->get(['device_id', 'date', 'hard_mode', 'score', 'duration_ms', 'completed_at', 'first_ten', 'score_copied']);

        $days = $this->days($from, $to);
        $activeByDate = $this->activeByDate($results);
        $firstSeen = $this->firstSeen();

        return [
            'from' => $from,
            'to' => $to,
            'windowDays' => count($days),
            'players' => $this->players($days, $this->dailyActivity($days, $activeByDate, $firstSeen), $activeByDate, $firstSeen, $to),
            'playTimes' => $this->playTimes($results, $from, $to),
            'modes' => $this->modes($results),
            'speed' => $this->speed($results),
            'suspicious' => $this->suspicious($results),
            'topPlayers' => $this->topPlayers($results, $days),
        ];
    }

    /**
     * Per-day active, new and returning device counts for the $days ending at $gameDate, used by the stat graphs.
     */
    public function deviceHistory(string $gameDate, int $days): array
    {
        $from = $this->windowStart($gameDate, $days);
        $window = $this->days($from, $gameDate);
        $results = DB::table('game_results')->whereNotNull('completed_at')->whereBetween('date', [$from, $gameDate])->get(['device_id', 'date']);

        return $this->dailyActivity($window, $this->activeByDate($results), $this->firstSeen());
    }

    private function windowStart(string $gameDate, int $days): string
    {
        return Carbon::parse($gameDate, 'UTC')->subDays($days - 1)->toDateString();
    }

    private function days(string $from, string $to): array
    {
        $days = [];
        for ($day = $from; $day <= $to; $day = Carbon::parse($day, 'UTC')->addDay()->toDateString()) {
            $days[] = $day;
        }

        return $days;
    }

    private function activeByDate($results): array
    {
        $activeByDate = [];
        foreach ($results as $result) {
            if ($result->device_id !== null) {
                $activeByDate[$result->date][$result->device_id] = true;
            }
        }

        return $activeByDate;
    }

    private function firstSeen()
    {
        return DB::table('game_results')->whereNotNull('completed_at')->whereNotNull('device_id')->groupBy('device_id')
            ->selectRaw('device_id, MIN(date) AS first_date')->pluck('first_date', 'device_id');
    }

    private function dailyActivity(array $days, array $activeByDate, $firstSeen): array
    {
        $daily = [];
        foreach ($days as $day) {
            $devices = array_keys($activeByDate[$day] ?? []);
            $new = count(array_filter($devices, fn ($id) => ($firstSeen[$id] ?? null) === $day));
            $daily[] = ['date' => $day, 'active' => count($devices), 'new' => $new, 'returning' => count($devices) - $new];
        }

        return $daily;
    }

    private function players(array $days, array $daily, array $activeByDate, $firstSeen, string $to): array
    {
        $deviceDays = [];
        foreach ($days as $day) {
            foreach (array_keys($activeByDate[$day] ?? []) as $id) {
                $deviceDays[$id] = ($deviceDays[$id] ?? 0) + 1;
            }
        }

        $uniqueDevices = count($deviceDays);
        $newDevices = count(array_filter($deviceDays, fn ($_, $id) => ($firstSeen[$id] ?? null) >= $days[0], ARRAY_FILTER_USE_BOTH));
        $returningDeviceDays = array_sum(array_column($daily, 'returning'));
        $activeDeviceDays = array_sum(array_column($daily, 'active'));

        $retention = [];
        foreach (['next day' => 1, 'after 7 days' => 7] as $label => $lag) {
            $base = 0;
            $kept = 0;
            foreach ($days as $day) {
                $target = Carbon::parse($day, 'UTC')->addDays($lag)->toDateString();
                if ($target > $to) {
                    continue;
                }
                $active = $activeByDate[$day] ?? [];
                $base += count($active);
                $kept += count(array_intersect_key($active, $activeByDate[$target] ?? []));
            }
            $retention[] = ['label' => $label, 'rate' => $this->rate($kept, $base)];
        }

        $spread = [];
        foreach (self::SPREAD_BUCKETS as $bucket) {
            $count = count(array_filter($deviceDays, fn ($days) => $days >= $bucket['min']
                && ($bucket['max'] === null || $days <= $bucket['max'])));
            $spread[] = ['label' => $bucket['label'], 'count' => $count, 'rate' => $this->rate($count, $uniqueDevices)];
        }

        return [
            'averageDaily' => round(array_sum(array_column($daily, 'active')) / count($days), 1),
            'uniqueDevices' => $uniqueDevices,
            'newDevices' => $newDevices,
            'returningRate' => $this->rate($returningDeviceDays, $activeDeviceDays),
            'retention' => $retention,
            'spread' => $spread,
        ];
    }

    private function playTimes($results, string $from, string $to): array
    {
        $hours = array_fill(0, 24, 0);
        $weekdays = array_fill(0, 7, 0);
        $weekdayDays = array_fill(0, 7, 0);
        $minutes = [];
        foreach ($this->days($from, $to) as $day) {
            $weekdayDays[Carbon::parse($day, 'UTC')->dayOfWeekIso - 1]++;
        }
        $timestamps = $results->pluck('completed_at')->all();
        $practice = DB::table('practice_plays')
            ->where('created_at', '>=', Carbon::parse($from, 'UTC')->addHours(6))
            ->where('created_at', '<', Carbon::parse($to, 'UTC')->addDays(1)->addHours(6))
            ->pluck('created_at')->all();
        foreach (array_merge($timestamps, $practice) as $timestamp) {
            $time = strtotime($timestamp.' UTC');
            $hours[(int) gmdate('G', $time)]++;
            $weekdays[(int) gmdate('N', $time - 6 * 3600) - 1]++;
            $minute = intdiv($time, 60);
            $minutes[$minute] = ($minutes[$minute] ?? 0) + 1;
        }

        return [
            'hours' => $hours,
            'minutes' => $minutes,
            'weekdays' => array_map(
                fn ($label, $count, $days) => ['label' => $label, 'count' => $count, 'average' => $days ? $count / $days : 0],
                ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
                $weekdays,
                $weekdayDays,
            ),
        ];
    }

    private function modes($results): array
    {
        $total = count($results);
        $modes = [];
        foreach (['Regular' => 0, 'Hard' => 1] as $label => $flag) {
            $rows = $results->filter(fn ($row) => (int) $row->hard_mode === $flag);
            $count = $rows->count();
            $modes[$label] = [
                'count' => $count,
                'share' => $this->rate($count, $total),
                'averageScore' => $count > 0 ? round($rows->avg('score'), 2) : null,
                'perfectRate' => $this->rate($rows->where('score', 10)->count(), $count),
            ];
        }
        $gap = $modes['Regular']['averageScore'] !== null && $modes['Hard']['averageScore'] !== null
            ? round($modes['Hard']['averageScore'] - $modes['Regular']['averageScore'], 2) : null;

        return ['byMode' => $modes, 'scoreGap' => $gap];
    }

    private function speed($results): array
    {
        $timed = $results->filter(fn ($row) => $row->duration_ms !== null);
        $buckets = [];
        $lower = 0;
        foreach (self::SPEED_BUCKETS as $bucket) {
            $upper = $bucket['max'];
            $rows = $timed->filter(fn ($row) => $row->duration_ms / 1000 >= $lower
                && ($upper === null || $row->duration_ms / 1000 < $upper));
            $buckets[] = [
                'label' => $bucket['label'],
                'count' => $rows->count(),
                'averageScore' => $rows->count() > 0 ? $rows->avg('score') : null,
                'perfectRate' => $this->rate($rows->where('score', 10)->count(), $rows->count()),
            ];
            $lower = $upper ?? $lower;
        }

        return ['buckets' => $buckets];
    }

    /**
     * Top devices by distinct days played in the range, with each day's average score for charting.
     */
    private function topPlayers($results, array $days): array
    {
        $scoresByDevice = [];
        $marksByDevice = [];
        foreach ($results as $result) {
            if ($result->device_id !== null) {
                $scoresByDevice[$result->device_id][$result->date][] = (int) $result->score;

                // A day is marked if any of its games qualifies.
                $marks = $marksByDevice[$result->device_id][$result->date] ?? ['speedy' => false, 'firstTen' => false, 'copied' => false];
                $marksByDevice[$result->device_id][$result->date] = [
                    'speedy' => $marks['speedy'] || ($result->duration_ms !== null && $result->duration_ms < 60000),
                    'firstTen' => $marks['firstTen'] || $result->first_ten,
                    'copied' => $marks['copied'] || $result->score_copied,
                ];
            }
        }

        $players = [];
        foreach ($scoresByDevice as $deviceId => $byDate) {
            $scores = [];
            $games = 0;
            foreach ($byDate as $date => $dailyScores) {
                $scores[$date] = round(array_sum($dailyScores) / count($dailyScores), 1);
                $games += count($dailyScores);
            }
            $players[] = [
                'label' => substr($deviceId, -5),
                'daysPlayed' => count($byDate),
                'games' => $games,
                'scores' => $scores,
                'marks' => $marksByDevice[$deviceId],
            ];
        }

        usort($players, fn ($a, $b) => [$b['daysPlayed'], $b['games'], $a['label']] <=> [$a['daysPlayed'], $a['games'], $b['label']]);

        return ['dates' => $days, 'players' => array_slice($players, 0, self::TOP_PLAYERS)];
    }

    private function suspicious($results): array
    {
        $perDevice = [];
        foreach ($results as $result) {
            if ($result->device_id !== null) {
                $perDevice[$result->date.'|'.$result->device_id] = ($perDevice[$result->date.'|'.$result->device_id] ?? 0) + 1;
            }
        }

        $rows = [];
        $fastPerfects = 0;
        $repeatSubmissions = 0;
        foreach ($results as $result) {
            $reasons = [];
            if ((int) $result->score === 10 && $result->duration_ms !== null && $result->duration_ms < self::FAST_PERFECT_MS) {
                $reasons[] = 'Perfect under 33 s';
                $fastPerfects++;
            }
            if ($result->device_id !== null && $perDevice[$result->date.'|'.$result->device_id] > self::MAX_DAILY_SUBMISSIONS) {
                $reasons[] = 'Repeat submission that day';
                $repeatSubmissions++;
            }
            if ($reasons) {
                $rows[] = [
                    'date' => $result->date,
                    'device' => $result->device_id === null ? '—' : substr((string) $result->device_id, 0, 8),
                    'mode' => (int) $result->hard_mode === 1 ? 'Hard' : 'Regular',
                    'score' => (int) $result->score,
                    'seconds' => $result->duration_ms === null ? null : round($result->duration_ms / 1000, 1),
                    'reasons' => implode(', ', $reasons),
                    'fastPerfect' => in_array('Perfect under 33 s', $reasons, true),
                    'repeat' => in_array('Repeat submission that day', $reasons, true),
                ];
            }
        }
        usort($rows, fn ($a, $b) => [$b['date'], $a['device']] <=> [$a['date'], $b['device']]);

        return [
            'total' => count($rows),
            'fastPerfects' => $fastPerfects,
            'repeatSubmissions' => $repeatSubmissions,
            'rows' => array_slice($rows, 0, self::SUSPICIOUS_ROWS),
            'fastRows' => array_slice(array_values(array_filter($rows, fn ($row) => $row['fastPerfect'])), 0, self::SUSPICIOUS_ROWS),
            'repeatRows' => array_slice(array_values(array_filter($rows, fn ($row) => $row['repeat'])), 0, self::SUSPICIOUS_ROWS),
        ];
    }

    private function rate(int $part, int $whole): ?float
    {
        return $whole > 0 ? round($part / $whole * 100, 1) : null;
    }
}
