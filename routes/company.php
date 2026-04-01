<?php

use App\Http\Controllers\Company\CompanyController;
use App\Http\Controllers\Company\CompanyEnrichmentController;
use App\Http\Controllers\Company\CompanyLookupController;

Route::get('/entreprise', [CompanyController::class, 'showEntreprises'])->name('show.entreprise');
Route::get('/entreprise/{siren}', [CompanyController::class, 'show'])->name('entreprise.show');
Route::post('/companies/{siren}/sync', [CompanyController::class, 'sync']);
Route::post('/companies/search', [CompanyController::class, 'search'])->name('companies.search');

Route::middleware('throttle:60,1')->group(function () {
    Route::get('/api/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/api/companies/{siren}', [CompanyController::class, 'showApi'])->name('companies.show.api');

    // Moteur de recherche entreprise (Dashboard widget)
    Route::get('/api/lookup', [CompanyLookupController::class, 'search'])->name('api.lookup.search');
    Route::post('/api/lookup/add', [CompanyLookupController::class, 'add'])->name('api.lookup.add');
});

// Enrichissement : throttle plus restrictif (données sensibles)
Route::get('/api/companies/{company}/enrichment', [CompanyEnrichmentController::class, 'show'])
    ->middleware('throttle:30,1')
    ->name('companies.enrichment');
