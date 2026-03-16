<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Insee\InseeController;


Route::get('/insee/{siren}', [InseeController::class, 'getSirenData'])->where('siren', '\d{9}');


