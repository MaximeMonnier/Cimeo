<?php

use App\Http\Controllers\ModuleCessions\AnalyseSectorielleController;
use App\Http\Controllers\ModuleCessions\CessionsDetailController;
use App\Http\Controllers\ModuleCessions\CessionsEnrichmentController;
use App\Http\Controllers\ModuleCessions\ComparaisonController;
use App\Http\Controllers\ModuleCessions\CsvImportController;
use App\Http\Controllers\ModuleCessions\EntreprisesController;
use App\Http\Controllers\ModuleCessions\StatsController;
use App\Http\Controllers\ModuleCessions\SyntheseController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Pages Inertia
Route::get('/module-cessions',                          [StatsController::class,        'page'])->name('module-cessions.dashboard');
Route::get('/module-cessions/entreprises',              [EntreprisesController::class,  'page'])->name('module-cessions.entreprises');
Route::get('/module-cessions/cessions/{siren}',         [CessionsDetailController::class, 'show'])->where('siren', '\d{9}')->name('module-cessions.cession.show');
Route::get('/module-cessions/comparaison',         [ComparaisonController::class,        'page'])->name('module-cessions.comparaison');
Route::get('/module-cessions/analyse-sectorielle', [AnalyseSectorielleController::class, 'page'])->name('module-cessions.analyse-sectorielle');

Route::get('/module-cessions/guide', function () {
    return Inertia::render('ModuleCessions/Guide');
})->name('module-cessions.guide');

Route::get('/module-cessions/import', function () {
    return Inertia::render('ModuleCessions/CsvImport');
})->name('module-cessions.import');

Route::get('/module-cessions/synthese', [SyntheseController::class, 'index'])->name('module-cessions.synthese');

// API endpoints
Route::prefix('api/module-cessions')->group(function () {
    Route::get('/vue-ensemble',  [StatsController::class, 'vueEnsemble'])->name('module-cessions.vue-ensemble');
    Route::get('/stats',         [StatsController::class, 'index'])->name('module-cessions.stats');
    Route::get('/stats/monthly', [StatsController::class, 'monthly'])->name('module-cessions.stats.monthly');
    Route::get('/stats/guide',   [StatsController::class, 'guide'])->name('module-cessions.stats.guide');
    Route::get('/scan-jobs',     [StatsController::class, 'scanJobs'])->name('module-cessions.scan-jobs');

    // Comparaison & Réconciliation Altares (multi-années)
    Route::get('/comparaison/stats',      [ComparaisonController::class, 'stats'])->name('module-cessions.comparaison.stats');
    Route::get('/comparaison/sous-types', [ComparaisonController::class, 'sousTypes'])->name('module-cessions.comparaison.sous-types');
    Route::get('/comparaison/export',     [ComparaisonController::class, 'export'])->name('module-cessions.comparaison.export');
    Route::get('/comparaison/kpis',       [ComparaisonController::class, 'kpis'])->name('module-cessions.comparaison.kpis');
    Route::get('/comparaison/mensuel',    [ComparaisonController::class, 'mensuel'])->name('module-cessions.comparaison.mensuel');
    Route::get('/comparaison/secteurs',   [ComparaisonController::class, 'secteurs'])->name('module-cessions.comparaison.secteurs');

    // Entreprises détectées
    Route::get('/entreprises',        [EntreprisesController::class, 'index'])->name('module-cessions.entreprises.list');
    Route::get('/entreprises/export', [EntreprisesController::class, 'export'])->name('module-cessions.entreprises.export');

    // Synthèse Marché
    Route::get('/synthese', [SyntheseController::class, 'stats'])->name('module-cessions.synthese.stats');

    // Analyse sectorielle
    Route::get('/analyse/secteurs',  [AnalyseSectorielleController::class, 'secteurs'])->name('module-cessions.analyse.secteurs');
    Route::get('/analyse/mensuel',   [AnalyseSectorielleController::class, 'mensuel'])->name('module-cessions.analyse.mensuel');
    Route::get('/analyse/carte',     [AnalyseSectorielleController::class, 'carte'])->name('module-cessions.analyse.carte');
    Route::get('/analyse/naf-codes',   [AnalyseSectorielleController::class, 'nafCodes'])->name('module-cessions.analyse.naf-codes');
    Route::get('/analyse/acquereurs',        [AnalyseSectorielleController::class, 'acquereurs'])->name('module-cessions.analyse.acquereurs');
    Route::get('/analyse/signaux-precession', [AnalyseSectorielleController::class, 'signauxPrecession'])->name('module-cessions.analyse.signaux-precession');
    Route::get('/analyse/age-distribution',   [AnalyseSectorielleController::class, 'ageDistribution'])->name('module-cessions.analyse.age-distribution');

    // Enrichissement individuel (fiche cession)
    Route::post('/cessions/{siren}/enrich/sirene', [CessionsEnrichmentController::class, 'enrichSirene'])->where('siren', '\d{9}')->middleware('throttle:10,1')->name('module-cessions.cession.enrich.sirene');
    Route::post('/cessions/{siren}/enrich/inpi',   [CessionsEnrichmentController::class, 'enrichInpi'])->where('siren', '\d{9}')->middleware('throttle:10,1')->name('module-cessions.cession.enrich.inpi');

    // Import CSV
    Route::post('/csv/analyze',              [CsvImportController::class, 'analyze'])->name('module-cessions.csv.analyze');
    Route::post('/csv/import',               [CsvImportController::class, 'import'])->name('module-cessions.csv.import');
    Route::get('/csv/import/{id}/status',    [CsvImportController::class, 'status'])->name('module-cessions.csv.status');
    Route::delete('/csv/import/{id}',        [CsvImportController::class, 'rollback'])->name('module-cessions.csv.rollback');
    Route::get('/csv/history',               [CsvImportController::class, 'history'])->name('module-cessions.csv.history');
});
