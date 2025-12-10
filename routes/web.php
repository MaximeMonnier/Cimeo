<?php

use App\Http\Controllers\AnalyticsController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Dashboard');
})->name('home');

Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');

Route::get('/documentation', function () {
    return Inertia::render('Documentation');
})->name('documentation');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function () {
        return Inertia::render('Dashboard');
    })->name('dashboard');
});

require __DIR__ . '/insee.php';
require __DIR__ . '/bodacc.php';
// require __DIR__ . '/inpi.php';
require __DIR__ . '/company.php';
