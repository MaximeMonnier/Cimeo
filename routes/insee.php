<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InseeController;



Route::prefix('insee')->name('bodacc.')->group(function () {
    Route::get('/', [InseeController::class, 'getSirenData'])->name('siren-data');
});

