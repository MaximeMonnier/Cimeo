<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\CarteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MesDonneesController;
use App\Http\Controllers\OpportunitiesController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware('auth')->group(function () {

    // Carte d'accueil — vue géographique unifiée des 3 couches (opportunités / vendeurs / annonces)
    Route::get('/', [CarteController::class, 'index'])->name('home');

    // Export CSV de la sélection du tableau — jusqu'à 80 requêtes SQL par appel, d'où le throttle
    // (la route `/` elle-même n'en a pas : elle sert des caches chauds).
    Route::middleware('throttle:10,1')->group(function () {
        Route::get('/export.csv', [CarteController::class, 'exportCsv'])->name('home.export');
    });

    // Recherches sauvegardées de la carte d'accueil — écritures Inertia (redirect `back()`),
    // pas des endpoints JSON : la prop `savedSearches` de `/` est rafraîchie par la réponse.
    Route::post('/recherches-sauvegardees', [SavedSearchController::class, 'store'])->name('saved-searches.store');
    Route::patch('/recherches-sauvegardees/{savedSearch}', [SavedSearchController::class, 'update'])->name('saved-searches.update');
    Route::delete('/recherches-sauvegardees/{savedSearch}', [SavedSearchController::class, 'destroy'])->name('saved-searches.destroy');

    // Dashboard Module Reprise (ex-accueil, déplacé dans son module)
    Route::get('/tableau-de-bord', [DashboardController::class, 'index'])->name('dashboard');

    // Route Guide (fusion Présentation + Documentation)
    Route::get('/guide', function () {
        return Inertia::render('Guide');
    })->name('guide');

    // Redirections pour compatibilité
    Route::get('/presentation', function () {
        return redirect('/guide');
    });
    Route::get('/documentation', function () {
        return redirect('/guide?tab=guide');
    });

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics');

    Route::middleware('throttle:60,1')->group(function () {
        Route::get('/api/analytics/companies-map', [AnalyticsController::class, 'companiesMap'])->name('api.analytics.companies-map');

        Route::get('/api/opportunites', [OpportunitiesController::class, 'list'])->name('api.opportunites.list');
        Route::post('/api/opportunites/{companyId}/favorite', [OpportunitiesController::class, 'toggleFavorite'])->name('api.opportunites.favorite');
        Route::patch('/api/opportunites/{companyId}/favorite/note', [OpportunitiesController::class, 'updateFavoriteNote'])->name('api.opportunites.favorite.note');
        Route::get('/api/opportunites/export', [OpportunitiesController::class, 'exportCsv'])->name('api.opportunites.export');
    });

    Route::get('/opportunites', [OpportunitiesController::class, 'index'])->name('opportunites');

    // Page "Mes données" + enrichissements on-demand
    Route::get('/mes-donnees', [MesDonneesController::class, 'index'])->name('mes-donnees');
    Route::middleware('throttle:10,1')->group(function () {
        Route::post('/api/companies/{siren}/enrich/annuaire',    [MesDonneesController::class, 'enrichAnnuaire'])->name('api.enrich.annuaire');
        Route::post('/api/companies/{siren}/enrich/pappers',     [MesDonneesController::class, 'enrichPappers'])->name('api.enrich.pappers');
        Route::post('/api/companies/{siren}/enrich/inpi',        [MesDonneesController::class, 'enrichInpi'])->name('api.enrich.inpi');
        Route::post('/api/companies/{siren}/enrich/infogreffe',  [MesDonneesController::class, 'enrichInfogreffe'])->name('api.enrich.infogreffe');
        Route::delete('/api/companies/{siren}/untrack', [MesDonneesController::class, 'untrack'])->name('api.untrack');
    });

    // Admin — état de la plateforme
    Route::get('/admin', [AdminController::class, 'index'])->name('admin');
    Route::get('/api/admin/status', [AdminController::class, 'status'])->name('api.admin.status');

    // Profil utilisateur
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/password', [PasswordController::class, 'update'])->name('password.update');

    require __DIR__ . '/insee.php';
    require __DIR__ . '/bodacc.php';
    // require __DIR__ . '/inpi.php';
    require __DIR__ . '/company.php';
    require __DIR__ . '/module_cessions.php';
    require __DIR__ . '/module_vendeur.php';
    require __DIR__ . '/module_entreprises_actives.php';

});
