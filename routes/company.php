<?php

use App\Http\Controllers\Company\CompanyController;
use App\Http\Controllers\Company\CompanyEnrichmentController;
use App\Http\Controllers\Company\CompanyLookupController;

Route::get('/entreprise', [CompanyController::class, 'showEntreprises'])->name('show.entreprise');
Route::get('/api/companies', [CompanyController::class, 'index'])->name('companies.index');
Route::get('/entreprise/{siren}', [CompanyController::class, 'show'])->name('entreprise.show');
Route::get('/api/companies/{siren}', [CompanyController::class, 'showApi'])->name('companies.show.api');
Route::get('/api/companies/{company}/enrichment', [CompanyEnrichmentController::class, 'show'])->name('companies.enrichment');
Route::post('/companies/{siren}/sync', [CompanyController::class, 'sync']);
Route::post('/companies/search', [CompanyController::class, 'search'])->name('companies.search');


// Moteur de recherche entreprise (Dashboard widget)
Route::get('/api/lookup', [CompanyLookupController::class, 'search'])->name('api.lookup.search');
Route::post('/api/lookup/add', [CompanyLookupController::class, 'add'])->name('api.lookup.add');
