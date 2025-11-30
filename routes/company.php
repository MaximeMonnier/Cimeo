<?php

use App\Http\Controllers\Company\CompanyController;

Route::get('/entreprise/{siren}', [CompanyController::class, 'show']);
Route::post('/companies/{siren}/sync', [CompanyController::class, 'sync']);
Route::post('/companies/search', [CompanyController::class, 'search'])->name('companies.search');

