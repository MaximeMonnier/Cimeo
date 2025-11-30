<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\InpiController;



Route::prefix('inpi')->name('inpi.')->group(function () {
    Route::get('/', [InpiController::class, 'getInpiData'])->name('inpi-data');
});

