<?php

use App\Http\Controllers\ModuleCessions\CsvImportController;
use App\Http\Controllers\ModuleCessions\EntreprisesController;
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

Route::get('/module-cessions/import', function () {
    return Inertia::render('ModuleCessions/CsvImport');
})->name('module-cessions.import');

Route::get('/module-cessions/entreprises', function () {
    return Inertia::render('ModuleCessions/Entreprises');
})->name('module-cessions.entreprises');

// API endpoints
Route::prefix('api/module-cessions')->group(function () {
    Route::get('/stats',         [StatsController::class, 'index'])->name('module-cessions.stats');
    Route::get('/stats/monthly', [StatsController::class, 'monthly'])->name('module-cessions.stats.monthly');
    Route::get('/scan-jobs',     [StatsController::class, 'scanJobs'])->name('module-cessions.scan-jobs');

    // Entreprises détectées
    Route::get('/entreprises',        [EntreprisesController::class, 'index'])->name('module-cessions.entreprises.list');
    Route::get('/entreprises/export', [EntreprisesController::class, 'export'])->name('module-cessions.entreprises.export');

    // Import CSV
    Route::post('/csv/analyze',              [CsvImportController::class, 'analyze'])->name('module-cessions.csv.analyze');
    Route::post('/csv/import',               [CsvImportController::class, 'import'])->name('module-cessions.csv.import');
    Route::get('/csv/import/{id}/status',    [CsvImportController::class, 'status'])->name('module-cessions.csv.status');
    Route::delete('/csv/import/{id}',        [CsvImportController::class, 'rollback'])->name('module-cessions.csv.rollback');
    Route::get('/csv/history',               [CsvImportController::class, 'history'])->name('module-cessions.csv.history');
});
