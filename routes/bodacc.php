<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\BodaccController;



Route::prefix('bodacc')->name('bodacc.')->group(function () {
    Route::get('/', [BodaccController::class, 'getBodaccData'])->name('bodacc-data');
    Route::get('/search/{siren}', [BodaccController::class, 'search'])->name('search');
});

