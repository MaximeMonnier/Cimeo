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

// Redirection de /opportunites vers /entreprise?view=opportunities
Route::get('/opportunites', function () {
    return redirect('/entreprise?view=opportunities');
})->name('opportunites');
Route::get('/api/opportunites', [OpportunitiesController::class, 'list'])->name('api.opportunites.list');
Route::post('/api/opportunites/{companyId}/favorite', [OpportunitiesController::class, 'toggleFavorite'])->name('api.opportunites.favorite');
Route::get('/api/opportunites/export', [OpportunitiesController::class, 'exportCsv'])->name('api.opportunites.export');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

require __DIR__ . '/insee.php';
require __DIR__ . '/bodacc.php';
// require __DIR__ . '/inpi.php';
require __DIR__ . '/company.php';
require __DIR__ . '/module_cessions.php';
