<?php

use App\Http\Controllers\AdminCardPrintingController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminSeededRunController;
use App\Http\Controllers\AdminStatisticsController;
use App\Http\Middleware\AuthenticateAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->file(base_path('../frontend/index.html')));

Route::get('/admin/login', [AdminController::class, 'loginForm'])->name('admin.login');
Route::post('/admin/login', [AdminController::class, 'login'])->middleware('throttle:20,1');
Route::middleware(AuthenticateAdmin::class)->group(function () {
    Route::get('/admin', AdminDashboardController::class)->defaults('page', 'stats')->name('admin.dashboard');
    Route::get('/admin/seeded-runs', AdminDashboardController::class)->defaults('page', 'seeded')->name('admin.seeded-runs');
    Route::post('/admin/logout', [AdminController::class, 'logout'])->name('admin.logout');
    Route::get('/admin/cards/{slug}/printings', [AdminCardPrintingController::class, 'index'])->name('admin.cards.printings');
    Route::get('/admin/cards/{slug}/printings/{set}/{number}', [AdminCardPrintingController::class, 'show'])
        ->where(['set' => '[A-Za-z0-9]+', 'number' => '.*']);
    Route::get('/admin/stat-history', [AdminStatisticsController::class, 'history'])->name('admin.stat-history');
    Route::post('/admin/seeded-runs', [AdminSeededRunController::class, 'save'])->name('admin.seeded-runs.store');
    Route::put('/admin/seeded-runs/{originalDate}', [AdminSeededRunController::class, 'save'])->name('admin.seeded-runs.update');
    Route::delete('/admin/seeded-runs/{date}', [AdminSeededRunController::class, 'delete'])->name('admin.seeded-runs.delete');
});

Route::get('/{directory}/{file}', function (string $directory, string $file) {
    abort_unless(in_array($directory, ['images', 'favicons', 'game'], true), 404);
    if ($directory === 'game') {
        abort_unless(in_array($file, ['game.css', 'game.js', 'score-history.js'], true), 404);
    }
    $path = base_path("../frontend/{$directory}/{$file}");
    abort_unless(is_file($path), 404);

    $headers = $directory === 'game'
        ? ['Content-Type' => str_ends_with($file, '.css') ? 'text/css; charset=utf-8' : 'text/javascript; charset=utf-8']
        : [];

    return response()->file($path, $headers);
})->where('file', '[A-Za-z0-9._-]+');
