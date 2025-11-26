<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InpiController;



Route::prefix('insee')->name('bodacc.')->group(function () {
    Route::get('/', [InpiController::class, 'getInpiData'])->name('inpi-data');
});

