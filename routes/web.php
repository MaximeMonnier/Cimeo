<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\OpportunitiesController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Dashboard');
})->name('home');

Route::get('/presentation', function () {
    return Inertia::render('Presentation');
})->name('presentation');

Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');

Route::get('/opportunites', [OpportunitiesController::class, 'index'])->name('opportunites');
Route::get('/api/opportunites', [OpportunitiesController::class, 'list'])->name('api.opportunites.list');
Route::post('/api/opportunites/{companyId}/favorite', [OpportunitiesController::class, 'toggleFavorite'])->name('api.opportunites.favorite');
Route::get('/api/opportunites/export', [OpportunitiesController::class, 'exportCsv'])->name('api.opportunites.export');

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
