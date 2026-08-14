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
| Une seule page pour l'instant. La fiche de détail par SIREN viendra
| ensuite — d'où le nommage `.index` dès maintenant.
|
*/

Route::get('/entreprises-actives', [EntreprisesActivesController::class, 'index'])
    ->name('entreprises-actives.index');
