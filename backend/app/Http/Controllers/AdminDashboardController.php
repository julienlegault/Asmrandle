<?php

namespace App\Http\Controllers;

use App\Services\AdminDashboardService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminDashboardController extends Controller
{
    public function __invoke(Request $request, AdminDashboardService $dashboard, string $page): Response
    {
        $editing = $request->filled('edit');
        $hasSource = $editing || $request->filled('copy');

        return response()->view('admin.dashboard', $dashboard->data(
            $page,
            $request->query('date'),
            $request->query('runs_order'),
            $editing,
            $hasSource,
            $hasSource ? $request->query($editing ? 'edit' : 'copy') : null,
        ));
    }
}
