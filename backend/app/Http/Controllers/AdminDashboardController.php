<?php

namespace App\Http\Controllers;

use App\Services\AdminDashboardService;
use App\Services\GameService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request, AdminDashboardService $dashboard, string $page): Response
    {
        $editing = $request->filled('edit');
        $hasSource = $editing || $request->filled('copy');
        $ranges = [];
        if ($page === 'stats') {
            $gameDate = app(GameService::class)->gameDate();
            foreach (['stats', 'insights'] as $name) {
                if ($request->has("{$name}_from") || $request->has("{$name}_to")) {
                    $ranges += $request->validate([
                        "{$name}_from" => ['required', 'date_format:Y-m-d', "before_or_equal:{$name}_to"],
                        "{$name}_to" => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$gameDate],
                    ]);
                }
            }
        }

        return response()->view('admin.dashboard', $dashboard->data(
            $page,
            $request->query('date'),
            $request->query('runs_order'),
            $editing,
            $hasSource,
            $hasSource ? $request->query($editing ? 'edit' : 'copy') : null,
            $ranges,
        ));
    }
}
