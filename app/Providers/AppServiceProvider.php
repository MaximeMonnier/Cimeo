<?php

namespace App\Providers;

use App\Services\NafService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(NafService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Monitoring des crons : enregistre chaque exécution de tâche planifiée
        // dans la table `cron_runs` (lu par monitor:cron-digest pour le récap ntfy).
        $cronEvents = [
            \Illuminate\Console\Events\ScheduledTaskFinished::class,
            \Illuminate\Console\Events\ScheduledBackgroundTaskFinished::class,
            \Illuminate\Console\Events\ScheduledTaskFailed::class,
        ];

        foreach ($cronEvents as $event) {
            \Illuminate\Support\Facades\Event::listen($event, \App\Listeners\RecordCronRun::class);
        }
    }
}
