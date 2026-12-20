<?php

namespace App\Http\Controllers;

use App\Services\GameInsightsService;
use App\Services\GameService;
use App\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class AdminStatisticsController extends Controller
{
    private const DEVICE_METRICS = [
        'activeDevices' => 'active',
        'newDevices' => 'new',
        'returningDevices' => 'returning',
    ];

    public function history(Request $request, StatisticsService $statistics, GameInsightsService $insights, GameService $games): JsonResponse
    {
        $metric = $request->query('metric');
        $days = (int) $request->query('days', 30);
        $endDate = $games->gameDate();

        $validMetrics = ['games', 'shares', 'speedy', 'fastest', 'avgDuration', 'perfects', 'dailyPlays', 'avgScore', 'abandoned'];
        $isDeviceMetric = array_key_exists($metric, self::DEVICE_METRICS);
        if (! $isDeviceMetric && ! in_array($metric, $validMetrics, true)) {
            return response()->json(['error' => 'Invalid parameters'], 400);
        }

        if ($request->has('from') || $request->has('to')) {
            $validated = $request->validate([
                'from' => ['required', 'date_format:Y-m-d', 'before_or_equal:to'],
                'to' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$endDate],
            ]);
            $endDate = $validated['to'];
            $days = (int) Carbon::parse($validated['from'], 'UTC')->diffInDays(Carbon::parse($endDate, 'UTC')) + 1;
        } elseif ($days < 1 || $days > 365) {
            return response()->json(['error' => 'Invalid parameters'], 400);
        }

        if (! $isDeviceMetric) {
            return response()->json(['data' => $statistics->history($metric, $days, $endDate)]);
        }

        $field = self::DEVICE_METRICS[$metric];
        $data = array_map(
            fn (array $day) => ['date' => $day['date'], 'value' => $day[$field]],
            $insights->deviceHistory($endDate, $days),
        );

        return response()->json(['data' => $data]);
    }
}
