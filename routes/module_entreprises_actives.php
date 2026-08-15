<?php

use App\Http\Controllers\ModuleEntreprisesActives\EntreprisesActivesController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Module « Entreprises actives »
|--------------------------------------------------------------------------
|
| Le marché actif tel que publié par l'INSEE (stock SIRENE) : sociétés
| commerciales en activité, sans scoring ni signal de détection.
|
| Deux routes : la liste filtrable et la fiche de détail par SIREN.
|
*/

Route::get('/entreprises-actives', [EntreprisesActivesController::class, 'index'])
    ->name('entreprises-actives.index');

// Fiche de détail. La contrainte `\d{9}` est obligatoire sur toute route `{siren}`
// (cf. routes/CLAUDE.md) : elle écarte aussi tout conflit avec un futur segment littéral.
Route::get('/entreprises-actives/{siren}', [EntreprisesActivesController::class, 'show'])
    ->where('siren', '\d{9}')
    ->name('entreprises-actives.show');
