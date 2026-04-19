<?php

use App\Http\Controllers\ModuleVendeur\VendeurController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/module-vendeur',            [VendeurController::class, 'page'])->name('module-vendeur.dashboard');
Route::get('/module-vendeur/vendeurs',   [VendeurController::class, 'vendeurs'])->name('module-vendeur.vendeurs');
Route::get('/module-vendeur/acquereurs', [VendeurController::class, 'acquereurs'])->name('module-vendeur.acquereurs');
Route::get('/module-vendeur/guide', function () {
    return Inertia::render('ModuleVendeur/Guide');
})->name('module-vendeur.guide');
