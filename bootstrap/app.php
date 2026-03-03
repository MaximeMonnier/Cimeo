<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Faire confiance aux proxies (ngrok, nginx reverse proxy)
        $middleware->trustProxies(at: '*');

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // Scan BODACC quotidien à 11h du matin
        $schedule->command('bodacc:scan')
            ->dailyAt('11:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();

        // Enrichissement Annuaire Entreprises - Toutes les 6 heures
        $schedule->command('enrich:annuaire')
            ->everyFourHours()
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();

        // Enrichissement Legifrance - Une fois par jour à 14h
        $schedule->command('enrich:legifrance')
            ->dailyAt('14:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();

        // Enrichissement BOAMP - Une fois par jour à 15h
        $schedule->command('enrich:boamp')
            ->dailyAt('15:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
