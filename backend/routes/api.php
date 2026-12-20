<?php

use App\Http\Controllers\GameController;
use App\Http\Controllers\ResultsController;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:120,1')->group(function () {
    Route::get('/config', [GameController::class, 'config']);
    Route::get('/preview/welcome', [GameController::class, 'previewWelcome']);
    Route::post('/games', [GameController::class, 'store']);
    Route::post('/games/preview', [GameController::class, 'preview']);
    Route::get('/games/{id}/rounds/{round}', [GameController::class, 'round']);
    Route::get('/community', [ResultsController::class, 'community']);
    Route::post('/results', [ResultsController::class, 'store']);
    Route::post('/results/{submissionId}/mark-copied', [ResultsController::class, 'markCopied']);
    Route::post('/results/{submissionId}/rounds', [ResultsController::class, 'progress']);
    Route::get('/results/history', [ResultsController::class, 'history']);
    Route::get('/results/today', [ResultsController::class, 'today']);
    Route::post('/results/lookup', [ResultsController::class, 'lookup']);
});
