<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Bodacc\BodaccController;



Route::get('/bodacc/{siren}', [BodaccController::class, 'getBodaccData'])->where('siren', '\d{9}');


