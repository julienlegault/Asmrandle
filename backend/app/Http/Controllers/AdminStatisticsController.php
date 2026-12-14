<?php

namespace App\Http\Controllers;

use App\Services\StatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminStatisticsController extends Controller
{
    public function history(Request $request, StatisticsService $statistics): JsonResponse
    {
        $metric = $request->query('metric');
        $days = (int) $request->query('days', 30);

        $validMetrics = ['games', 'shares', 'speedy', 'fastest', 'avgDuration', 'perfects', 'dailyPlays', 'avgScore'];
        if (! in_array($metric, $validMetrics, true) || $days < 1 || $days > 365) {
            return response()->json(['error' => 'Invalid parameters'], 400);
        }

        return response()->json(['data' => $statistics->history($metric, $days)]);
    }
}
