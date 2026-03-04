<?php

use App\Http\Controllers\ModuleCessions\AnalyseSectorielleController;
use App\Http\Controllers\ModuleCessions\ComparaisonAnnuelleController;
use App\Http\Controllers\ModuleCessions\CsvImportController;
use App\Http\Controllers\ModuleCessions\EntreprisesController;
use App\Http\Controllers\ModuleCessions\ReconciliationController;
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

Route::get('/module-cessions/reconciliation', function () {
    return Inertia::render('ModuleCessions/Reconciliation');
})->name('module-cessions.reconciliation');

Route::get('/module-cessions/analyse-sectorielle', function () {
    return Inertia::render('ModuleCessions/AnalyseSectorielle');
})->name('module-cessions.analyse-sectorielle');

Route::get('/module-cessions/comparaison-annuelle', function () {
    return Inertia::render('ModuleCessions/ComparaisonAnnuelle');
})->name('module-cessions.comparaison-annuelle');

// API endpoints
Route::prefix('api/module-cessions')->group(function () {
    Route::get('/stats',         [StatsController::class, 'index'])->name('module-cessions.stats');
    Route::get('/stats/monthly', [StatsController::class, 'monthly'])->name('module-cessions.stats.monthly');
    Route::get('/scan-jobs',     [StatsController::class, 'scanJobs'])->name('module-cessions.scan-jobs');

    // Réconciliation Altares
    Route::get('/reconciliation/stats',       [ReconciliationController::class, 'stats'])->name('module-cessions.reconciliation.stats');
    Route::get('/reconciliation/sous-types',  [ReconciliationController::class, 'sousTypes'])->name('module-cessions.reconciliation.sous-types');
    Route::get('/reconciliation/export',      [ReconciliationController::class, 'export'])->name('module-cessions.reconciliation.export');

    // Entreprises détectées
    Route::get('/entreprises',        [EntreprisesController::class, 'index'])->name('module-cessions.entreprises.list');
    Route::get('/entreprises/export', [EntreprisesController::class, 'export'])->name('module-cessions.entreprises.export');

    // Analyse sectorielle
    Route::get('/analyse/secteurs', [AnalyseSectorielleController::class, 'secteurs'])->name('module-cessions.analyse.secteurs');
    Route::get('/analyse/mensuel',  [AnalyseSectorielleController::class, 'mensuel'])->name('module-cessions.analyse.mensuel');
    Route::get('/analyse/carte',    [AnalyseSectorielleController::class, 'carte'])->name('module-cessions.analyse.carte');

    // Comparaison annuelle N vs N-1
    Route::get('/comparaison/kpis',    [ComparaisonAnnuelleController::class, 'kpis'])->name('module-cessions.comparaison.kpis');
    Route::get('/comparaison/mensuel', [ComparaisonAnnuelleController::class, 'mensuel'])->name('module-cessions.comparaison.mensuel');
    Route::get('/comparaison/secteurs',[ComparaisonAnnuelleController::class, 'secteurs'])->name('module-cessions.comparaison.secteurs');

    // Import CSV
    Route::post('/csv/analyze',              [CsvImportController::class, 'analyze'])->name('module-cessions.csv.analyze');
    Route::post('/csv/import',               [CsvImportController::class, 'import'])->name('module-cessions.csv.import');
    Route::get('/csv/import/{id}/status',    [CsvImportController::class, 'status'])->name('module-cessions.csv.status');
    Route::delete('/csv/import/{id}',        [CsvImportController::class, 'rollback'])->name('module-cessions.csv.rollback');
    Route::get('/csv/history',               [CsvImportController::class, 'history'])->name('module-cessions.csv.history');
});
