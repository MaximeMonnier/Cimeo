<?php

use App\Http\Controllers\ModuleVendeur\VendeurController;
use App\Http\Controllers\ModuleVendeur\VendeurEnrichmentController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/module-vendeur',            [VendeurController::class, 'page'])->name('module-vendeur.dashboard');
Route::get('/module-vendeur/vendeurs',   [VendeurController::class, 'vendeurs'])->name('module-vendeur.vendeurs');
Route::get('/module-vendeur/acquereurs', [VendeurController::class, 'acquereurs'])->name('module-vendeur.acquereurs');
Route::get('/module-vendeur/analyse',    [VendeurController::class, 'analyse'])->name('module-vendeur.analyse');

Route::get('/module-vendeur/vendeurs/{siren}',   [VendeurController::class, 'vendeurDetail'])
    ->where('siren', '\d{9}')
    ->name('module-vendeur.vendeur-detail');

Route::get('/module-vendeur/acquereurs/{siren}', [VendeurController::class, 'acquereurDetail'])
    ->where('siren', '\d{9}')
    ->name('module-vendeur.acquereur-detail');

Route::get('/api/module-vendeur/search', [VendeurController::class, 'search'])
    ->middleware('throttle:60,1')
    ->name('module-vendeur.search');

Route::get('/api/module-vendeur/companies-map', [VendeurController::class, 'companiesMap'])
    ->middleware('throttle:60,1')
    ->name('module-vendeur.companies-map');

Route::prefix('api/module-vendeur')->group(function () {
    Route::post('/vendeurs/{siren}/enrich/annuaire', [VendeurEnrichmentController::class, 'enrichVendeurAnnuaire'])
        ->where('siren', '\d{9}')
        ->middleware('throttle:20,1')
        ->name('module-vendeur.vendeur.enrich.annuaire');

    Route::post('/vendeurs/{siren}/enrich/inpi', [VendeurEnrichmentController::class, 'enrichInpi'])
        ->where('siren', '\d{9}')
        ->middleware('throttle:10,1')
        ->name('module-vendeur.vendeur.enrich.inpi');

    Route::post('/vendeurs/{siren}/enrich/infogreffe', [VendeurEnrichmentController::class, 'enrichVendeurInfogreffe'])
        ->where('siren', '\d{9}')
        ->middleware('throttle:20,1')
        ->name('module-vendeur.vendeur.enrich.infogreffe');

    Route::post('/vendeurs/{siren}/recalculate-score', [VendeurEnrichmentController::class, 'recalculateVendeurScore'])
        ->where('siren', '\d{9}')
        ->middleware('throttle:10,1')
        ->name('module-vendeur.vendeur.recalculate-score');

    Route::post('/acquereurs/{siren}/enrich/annuaire', [VendeurEnrichmentController::class, 'enrichAcquereurAnnuaire'])
        ->where('siren', '\d{9}')
        ->middleware('throttle:20,1')
        ->name('module-vendeur.acquereur.enrich.annuaire');

    Route::post('/acquereurs/{siren}/enrich/inpi', [VendeurEnrichmentController::class, 'enrichAcquereurInpi'])
        ->where('siren', '\d{9}')
        ->middleware('throttle:10,1')
        ->name('module-vendeur.acquereur.enrich.inpi');
});

Route::get('/module-vendeur/annonces', [VendeurController::class, 'annonces'])->name('module-vendeur.annonces');
Route::get('/module-vendeur/presse-ma', [VendeurController::class, 'presseMA'])->name('module-vendeur.presse-ma');

Route::get('/module-vendeur/guide', function () {
    return Inertia::render('ModuleVendeur/Guide');
})->name('module-vendeur.guide');
