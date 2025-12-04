<?php

use App\Http\Controllers\Company\CompanyController;

Route::get('/entreprise', [CompanyController::class, 'showEntreprises'])->name('show.entreprise');
Route::get('/api/companies', [CompanyController::class, 'index'])->name('companies.index');
Route::get('/companies/{siren}', [CompanyController::class, 'show']);
Route::post('/companies/{siren}/sync', [CompanyController::class, 'sync']);
Route::post('/companies/search', [CompanyController::class, 'search'])->name('companies.search');

