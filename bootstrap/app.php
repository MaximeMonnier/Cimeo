<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withCommands(glob(__DIR__.'/../app/Domaines/*/Taches', GLOB_ONLYDIR) ?: [])
    ->withMiddleware(function (Middleware $middleware): void {
        // Faire confiance aux proxies (ngrok, nginx reverse proxy)
        // Seuls For (posé par nginx) et Proto (https) sont crus : Host, Port et Prefix viendraient du client.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withSchedule(function (Schedule $schedule): void {
        // ⚠️ withoutOverlapping() prend des MINUTES (Laravel : `expiresAt * 60`), pas des secondes.
        //    Le verrou survit au process : trop long, il gèle la commande sans qu'elle apparaisse
        //    jamais en échec. Mesuré le 19/08/2026 : `3600` = 60 h, enrich:annuaire gelée 2 jours.
        //    Régler > durée réelle du run, et < intervalle entre deux passages.
        //    `withoutOverlapping()` nu vaut 1440 min : accepté sur les tâches QUOTIDIENNES
        //    (un gel y coûte exactement un passage), jamais sur les tâches plus fréquentes.

        // ========================
        // SCORING M&A — 00:00
        // ========================
        $schedule->command('scoring:calculate')
            ->dailyAt('00:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 scoring:calculate FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ scoring:calculate COMPLETED at '.now()));

        // ========================
        // SCORING VENDEUR — 00:30 (incrémental) + dimanche 22:00 (complet)
        //
        // ⚠️ Sans `--force`, la commande pose `whereNull('vs.siren')` : elle ne traite QUE les SIREN
        //    dépourvus de score. Un SIREN déjà scoré n'est donc JAMAIS repris — mesuré le 18/08/2026,
        //    217 237 des 217 238 lignes avaient `created_at` = `calculated_at`. Le score était un
        //    instantané pris à la découverte du SIREN, et aucun changement de barème, de seuil, de
        //    classement NAF, ni aucune donnée arrivée depuis n'y parvenait — `ListingDetectedCriterion`
        //    (+20 pts) ne pouvait pas se déclencher une seule fois.
        //
        // La passe complète coûte **1 h 07 en prod** (226 155 SIREN, ~56/s le 19/08/2026) : elle ne
        // tient donc pas dans les 15 minutes qui séparent 00:30 du rebuild de 00:45. D'où un créneau
        // propre le dimanche soir — le rebuild de la nuit suivante fige des scores frais sans rien
        // réordonner. ⚠️ Le « ~15 min / 250 SIREN/s » qui figurait ici était une mesure LOCALE.
        // ========================
        $schedule->command('vendeur:calculate-scores')
            ->dailyAt('00:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 vendeur:calculate-scores FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ vendeur:calculate-scores COMPLETED at '.now()));

        // Recalcul COMPLET hebdomadaire — c'est lui qui fait suivre le score à sa donnée.
        $schedule->command('vendeur:calculate-scores --force')
            ->weeklyOn(0, '22:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(180) // 3 h de verrou pour ~1 h 07 mesurées en prod
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 vendeur:calculate-scores --force FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ vendeur:calculate-scores --force COMPLETED at '.now()));

        // ========================
        // TABLE PRÉCALCULÉE Vendeurs potentiels — 00:45
        // Chaînée APRÈS vendeur:calculate-scores (00:30) pour figer les scores frais.
        // Reconstruit `vendeur_potentiels` (pages Vendeurs + Analyse) hors requête HTTP :
        // page Vendeurs ~60 s cold → <150 ms ; page Analyse ~158 s cold → <200 ms.
        // ========================
        $schedule->command('vendeur:rebuild-potentiels')
            ->dailyAt('00:45')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(60)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 vendeur:rebuild-potentiels FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ vendeur:rebuild-potentiels COMPLETED at '.now()));

        // ========================
        // VALORISATION — 01:00
        // `--force` obligatoire : sans lui la commande applique `doesntHave('valuation')` et ne
        // valorise que les cibles NEUVES. Une entreprise déjà valorisée n'était jamais reprise,
        // donc ni un marché public importé, ni un bilan déposé, ni un changement de barème ne
        // l'atteignait — mesuré le 20/08/2026 : 652 cibles portaient une valorisation privée du
        // bonus marchés publics, dont 303 au palier ×1,30. Même défaut que la passe vendeur
        // ci-dessus, mais ici le recalcul complet coûte **1 min 40** pour les
        // 42 944 cibles : il tient dans le créneau quotidien, pas besoin d'un second cron
        // hebdomadaire. ⚠️ Ne pas dimensionner cette passe au `--dry-run` (6,5 s / 10 000) —
        // il saute les écritures, qui sont l'essentiel du coût.
        // ========================
        $schedule->command('valuation:calculate --only-targets --force --no-interaction')
            ->dailyAt('01:00')
            ->timezone('Europe/Paris')
            // Verrou borné à 10 min (6× la durée mesurée). Le défaut de `withoutOverlapping()`
            // est de 24 h : une passe tuée en cours laisse alors le cron en no-op SILENCIEUX
            // jusqu'à l'expiration — constaté le 20/08/2026 sur `bodacc:reenrich-cession-naf`,
            // bloqué 14 jours par un verrou orphelin, statut « success » chaque nuit.
            ->withoutOverlapping(10)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 valuation:calculate FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ valuation:calculate COMPLETED at '.now()));

        // ========================
        // CHAÎNE DE NUIT — 01:15
        // ========================
        // Chaîne de nuit des procédures, de l'identité, des dirigeants, des comptes et des effectifs
        // (ADR-012, ADR-013, ADR-015) : lit le BODACC de la veille, rattache les annonces, requalifie
        // les entreprises, puis met à jour l'identité des entreprises (fichier SIRENE mensuel,
        // entreprises en attente, registre, géocodage, purge), les dirigeants (Annuaire, rattachement,
        // registre, reprise de l'ancien code), les comptes (ratios, dépôts du BODACC, bilans PDF, rattachement) et les tranches
        // d'effectif, et charge les stocks de l'INPI quand un nouveau paraît (dirigeants, bilans ; 2 h de
        // lecture au plus par stock et par nuit, plus le téléchargement : environ 40 min pour les 15 Go du
        // RNE) ; chaque tâche a sa ligne dans `cron_runs`. Verrou de 12 h pour les passages de rattrapage,
        // le chargement mensuel du fichier SIRENE (plusieurs heures) et une nuit qui cumule les stocks.
        // ⚠️ Après les calculs de 00:00 à 01:00 : l'`INSERT … SELECT` de `vendeur:rebuild-potentiels`
        //    verrouille les lignes de `bodacc_scan` qu'il lit. Partie à 21:00, la chaîne l'a croisé
        //    le 22/11/2026 et une écriture de `identite:completer-registre` a échoué sur l'attente
        //    de verrou (#480). Mesuré en prod cette nuit-là : reconstruction finie à 00:47, valorisation
        //    à 01:02. Une chaîne longue croise les appels au RNE (à :05 de chaque heure dès 02:00) :
        //    `bodacc_scan` ne s'y écrit que par `UPDATE … WHERE siren`, hors transaction, aux verrous brefs.
        //    Prix accepté (ADR-013) : scores et valorisation lisent la qualification de la veille.
        $schedule->command('taches:enchainer nuit')
            ->dailyAt('01:15')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(720)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 taches:enchainer nuit FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ taches:enchainer nuit COMPLETED at '.now()));

        // ========================
        // APPELS AU RNE — chaque heure à :05, hors de la chaîne (ADR-015)
        // ========================
        // Un seul à la fois sur une heure donnée, aucun au départ de la chaîne de nuit (01:15), qu'une
        // chaîne longue peut croiser : chacun son créneau, verrou de 55 min, sous l'heure qui le
        // sépare du suivant. Délais attendus, à mesurer :
        // dirigeants des cibles sans mandat `rne` en ~30 jours (8 passages de 150 par jour), liste et
        // PDF des bilans des cibles en ~55 jours (8 passages de 80).
        foreach ([
            'dirigeants:rafraichir-modifies' => ['02:00', '07:59'],
            'dirigeants:rafraichir-cibles' => ['08:00', '15:59'],
            'comptes:telecharger-bilans-pdf' => ['16:00', '23:59'],
        ] as $commande => [$debut, $fin]) {
            // `timezone()` avant `between()` : `between()` lit le fuseau au moment où il est appelé.
            $schedule->command($commande)
                ->hourlyAt(5)
                ->timezone('Europe/Paris')
                ->between($debut, $fin)
                ->withoutOverlapping(55)
                ->runInBackground()
                ->onFailure(fn () => \Log::error("🔴 {$commande} FAILED at ".now()));
        }

        // ========================
        // RÉCHAUFFAGE CACHE Analyse Sectorielle (Module Cessions) — 11:45
        // Recalcule les 6 panels (~97 s à froid pour year=0) hors requête HTTP.
        // TTL cache = 26 h → le cold path ne réapparaît jamais.
        // ========================
        $schedule->command('cessions:warm-analyse')
            ->dailyAt('11:45')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(60)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 cessions:warm-analyse FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ cessions:warm-analyse COMPLETED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Synthèse Marché + Comparaison (Module Cessions) — 11:50
        // Après la valuation (01:00). Synthèse cold ~26 s (computeStats
        // + getCarte non caché ~12 s) ; Comparaison cold ~13 s (tout non caché). Réchauffe
        // la vue par défaut Synthèse (year=0) + chaque année + Comparaison (mode global +
        // paire récente). TTL caches = 26 h → le cold path ne réapparaît jamais.
        // ========================
        $schedule->command('cessions:warm-marche')
            ->dailyAt('11:50')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(60)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 cessions:warm-marche FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ cessions:warm-marche COMPLETED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE /admin — toutes les 4 min
        // Les 3 agrégations lourdes de getStatus() (~9,5 s à froid) ne doivent jamais
        // s'exécuter dans une requête HTTP. TTL agrégats = 600 s ≥ 2× l'intervalle (4 min)
        // → le cold path ne réapparaît jamais entre deux warms.
        // ========================
        $schedule->command('admin:warm-status')
            ->everyFourMinutes()
            ->timezone('Europe/Paris')
            ->withoutOverlapping(5)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 admin:warm-status FAILED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Dashboard (/) — toutes les 30 min
        // Le calcul (~1 s : agrégation companies 230k + scores) ne doit jamais s'exécuter
        // dans une requête HTTP. Cadence 30 min = contrat de fraîcheur existant (ancien
        // TTL 30 min) ; reflète les crons d'enrichissement (scoring 00:00, valuation 01:00,
        // scan 11:00) dans les 30 min. TTL agrégats = 90 min ≥ 3× l'intervalle → le cold
        // path ne réapparaît jamais, même si un cycle de warm est manqué.
        // ========================
        $schedule->command('dashboard:warm')
            ->everyThirtyMinutes()
            ->timezone('Europe/Paris')
            ->withoutOverlapping(10)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 dashboard:warm FAILED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Analytics (/analytics) — toutes les 30 min
        // Le calcul (~2,3 s : bloc agrégé getGeographicData ~850 ms + getTopNafCodes + 6 panels
        // + getTimelineData ~780 ms) ne doit jamais s'exécuter dans une requête HTTP. Réchauffe
        // ANALYTICS_INDEX + ANALYTICS_TOP_OPPORTUNITIES + les 3 vues timeline (6/12/24). Cadence
        // 30 min ; TTL caches = 90 min ≥ 3× l'intervalle (CacheKeys::ANALYTICS_TTL) → le cold path
        // ne réapparaît jamais, même si un cycle de warm est manqué.
        // ========================
        $schedule->command('analytics:warm')
            ->everyThirtyMinutes()
            ->timezone('Europe/Paris')
            ->withoutOverlapping(10)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 analytics:warm FAILED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Carte d'accueil (/) — toutes les 30 min
        // Les 2 couches lourdes (opportunités ~357 ms, vendeurs ~133 ms) agrégées par
        // (département × famille) ne doivent jamais se calculer dans une requête HTTP.
        // Réchauffe CARTE_OPPORTUNITES + CARTE_VENDEURS (la couche annonces ~9 ms n'est pas
        // réchauffée — cold path négligeable). TTL caches = 90 min ≥ 3× l'intervalle
        // (CacheKeys::CARTE_TTL) → le cold path ne réapparaît jamais, même si un cycle est manqué.
        // ========================
        $schedule->command('carte:warm')
            ->everyThirtyMinutes()
            ->timezone('Europe/Paris')
            ->withoutOverlapping(10)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 carte:warm FAILED at '.now()));

        // ========================
        // RÉCAP CRONS (monitoring ntfy) — 20:00
        // Envoie un récap quotidien de l'état des crons (réussis / échoués / non exécutés).
        // Voir App\Console\Commands\CronDigestCommand + App\Listeners\RecordCronRun.
        // Nécessite NTFY_TOPIC dans .env (sinon no-op).
        // ========================
        $schedule->command('monitor:cron-digest')
            ->dailyAt('20:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onFailure(fn () => \Log::error('🔴 monitor:cron-digest FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ monitor:cron-digest COMPLETED at '.now()));

        // ========================
        // PRESSE M&A — 06:30 (La Tribune + Google News M&A + Google News OPA/Bourse)
        // Extraction d'entités M&A via Claude Haiku 4.5 (~0.001€/article, ~1.50€/mois)
        // ~130 articles/jour, 49% pertinents, 52/140 SIREN résolus (mai 2026)
        // ========================
        $schedule->command('ma:watch-rss')
            ->dailyAt('06:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 ma:watch-rss FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ ma:watch-rss COMPLETED at '.now()));

        // ========================
        // ANNONCES DE CESSION — 07:00 (JAL annonces-legales.fr + Transentreprise RSS)
        // ⚠️ CGU Transentreprise : usage strictement personnel et privé.
        // ========================
        $schedule->command('listings:scrape --source=all')
            ->dailyAt('07:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 listings:scrape FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ listings:scrape COMPLETED at '.now()));

        // ========================
        // RÉSOLUTION SIREN LISTINGS — 08:00 (après le scrape de 07:00)
        // Traite les listings sans SIREN via l'Annuaire Entreprises, par la porte (ADR-011).
        // JAL : nom réel disponible → taux de résolution estimé 60-70%.
        // ========================
        $schedule->command('listings:resolve-sirens --source=all --limit=200')
            ->dailyAt('08:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 listings:resolve-sirens FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ listings:resolve-sirens COMPLETED at '.now()));

        // ========================
        // GÉOCODAGE LISTINGS — 08:30 (commune → lat/lng pour les markers carte d'accueil)
        // par la porte (ADR-011), max 300/run. Après la résolution SIREN de 08:00.
        // ========================
        $schedule->command('listings:geocode --limit=300')
            ->dailyAt('08:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(60)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 listings:geocode FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ listings:geocode COMPLETED at '.now()));

        // ========================
        // CLEANUP LISTINGS — Dimanche 09:00 (vérification 404 des URLs actives)
        // ========================
        $schedule->command('listings:cleanup --source=all --limit=500')
            ->weeklyOn(0, '09:00') // Dimanche matin
            ->timezone('Europe/Paris')
            ->withoutOverlapping(30) // 30 min de verrou pour ~4 min de travail (500 HEAD à ~500 ms)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 listings:cleanup FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ listings:cleanup COMPLETED at '.now()));

        // ========================
        // DECP MARCHÉS PUBLICS — 07:30 (rechargement complet)
        // ========================
        $schedule->command('decp:import --force')
            ->weeklyOn(1, '07:30') // Lundi matin — le dataset est retraité quotidiennement par data.gouv.fr
            ->timezone('Europe/Paris')
            ->withoutOverlapping(240) // 4 h de verrou pour ~1 h de travail (2 Go à télécharger puis importer)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 decp:import FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ decp:import COMPLETED at '.now()));

        // ========================
        // PURGE ENRICHMENT LOGS — Dimanche 04:30
        // ========================
        $schedule->command('logs:purge --days=30 --execute')
            ->weeklyOn(0, '04:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(fn () => \Log::info('✅ logs:purge COMPLETED at '.now()));

        // ========================
        // PURGE FILE BODACC ET JOURNAUX DES CRONS — Dimanche 04:40
        // ========================
        // Une seule tâche pour les deux tables : `cron_runs` ne retient que le premier mot de la
        // commande, deux `model:prune` y porteraient le même nom.
        $schedule->command('model:prune', ['--model' => [\App\Models\BodaccSyncQueue::class, \App\Models\CronRun::class]])
            ->weeklyOn(0, '04:40')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(fn () => \Log::info('✅ model:prune COMPLETED at '.now()));

        // ========================
        // PURGE CACHE EXPIRÉ — Quotidien à 10:15
        // ========================
        // Après les passes INPI et annonces du matin, hors des
        // minutes :00 et :30 où les commandes `*:warm` écrivent le cache.
        $schedule->command('cache:purge-expired --execute')
            ->dailyAt('10:15')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(fn () => \Log::info('✅ cache:purge-expired COMPLETED at '.now()));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (mixed $response, \Throwable $_exception, Request $request) {
            if (! $response instanceof SymfonyResponse) {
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
