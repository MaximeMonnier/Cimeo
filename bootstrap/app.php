<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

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

        // Enrichissement SIRENE des scans BODACC 2025 - chaque nuit à 2h (500 SIREN/batch)
        $schedule->command('bodacc:enrich-sirene --limit=500')
            ->dailyAt('02:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onOneServer()
            ->runInBackground();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (mixed $response, \Throwable $exception, Request $request) {
            if (!$response instanceof SymfonyResponse) {
                return $response;
            }

            $status = $response->getStatusCode();

            // Leave JSON/API requests unchanged
            if ($request->expectsJson()) {
                return $response;
            }

            // In debug mode, keep the detailed error page for server errors
            if (config('app.debug') && in_array($status, [500, 503])) {
                return $response;
            }

            if (in_array($status, [404, 403, 500, 503])) {
                return Inertia::render('errors/Error', ['status' => $status])
                    ->toResponse($request)
                    ->setStatusCode($status);
            }

            return $response;
        });
    })->create();
