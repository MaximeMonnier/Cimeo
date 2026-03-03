<?php

use App\Http\Controllers\ModuleCessions\StatsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Pages Inertia
Route::get('/module-cessions', function () {
    return Inertia::render('ModuleCessions/Dashboard');
})->name('module-cessions.dashboard');

Route::get('/module-cessions/guide', function () {
    return Inertia::render('ModuleCessions/Guide');
})->name('module-cessions.guide');

// API endpoints
Route::prefix('api/module-cessions')->group(function () {
    Route::get('/stats',         [StatsController::class, 'index'])->name('module-cessions.stats');
    Route::get('/stats/monthly', [StatsController::class, 'monthly'])->name('module-cessions.stats.monthly');
    Route::get('/scan-jobs',     [StatsController::class, 'scanJobs'])->name('module-cessions.scan-jobs');
});
