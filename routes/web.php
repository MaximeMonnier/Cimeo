<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\OpportunitiesController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', [DashboardController::class, 'index'])->name('home');

// Route Guide (fusion Présentation + Documentation)
Route::get('/guide', function () {
    return Inertia::render('Guide');
})->name('guide');

// Redirections pour compatibilité
Route::get('/presentation', function () {
    return redirect('/guide');
});
Route::get('/documentation', function () {
    return redirect('/guide?tab=guide');
});

Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');
Route::get('/api/analytics/companies-map', [AnalyticsController::class, 'companiesMap'])->name('api.analytics.companies-map');

Route::get('/opportunites', [OpportunitiesController::class, 'index'])->name('opportunites');
Route::get('/api/opportunites', [OpportunitiesController::class, 'list'])->name('api.opportunites.list');
Route::post('/api/opportunites/{companyId}/favorite', [OpportunitiesController::class, 'toggleFavorite'])->name('api.opportunites.favorite');
Route::patch('/api/opportunites/{companyId}/favorite/note', [OpportunitiesController::class, 'updateFavoriteNote'])->name('api.opportunites.favorite.note');
Route::get('/api/opportunites/export', [OpportunitiesController::class, 'exportCsv'])->name('api.opportunites.export');

require __DIR__ . '/insee.php';
require __DIR__ . '/bodacc.php';
// require __DIR__ . '/inpi.php';
require __DIR__ . '/company.php';
require __DIR__ . '/module_cessions.php';
