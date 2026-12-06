<?php

use App\Domaines\Commun\AppelsExternes\LimiteDebit;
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
        // Une tâche qui appelle l'extérieur porte `->when($appelsExternes)` : hors production, elle ne
        // part pas (`appels_externes.actifs`, #481). La porte refuserait ses appels, mais l'ancien code
        // n'y passe pas tout entier.
        $appelsExternes = fn (): bool => LimiteDebit::appelsActifs();

        // ========================
        // CHAÎNE DE NUIT — 01:15
        // ========================
        // Chaîne de nuit des procédures, de l'identité, des dirigeants, des comptes, des effectifs et des
        // scores (ADR-012, ADR-013, ADR-015, ADR-016) : lit le BODACC de la veille, rattache les annonces,
        // requalifie les entreprises, puis met à jour l'identité des entreprises (fichier SIRENE mensuel,
        // entreprises en attente, registre, géocodage, purge), les dirigeants (Annuaire, rattachement,
        // registre, reprise de l'ancien code), les comptes (ratios, dépôts du BODACC, bilans PDF, rattachement) et les tranches
        // d'effectif, et charge les stocks de l'INPI quand un nouveau paraît (dirigeants, bilans ; 2 h de
        // lecture au plus par stock et par nuit, plus le téléchargement : environ 40 min pour les 15 Go du
        // RNE). Enfin les scores, sur la qualification et les comptes du jour : ventes, marque « fragile »,
        // valorisation, score reprise, population et score vendeur ; chaque écriture périme les pages qui
        // les lisent, que `vendeur:warm` réchauffe après la fin de la chaîne. Chaque tâche a sa ligne dans `cron_runs`.
        // Verrou de 12 h pour les passages de rattrapage, le chargement mensuel du fichier SIRENE
        // (plusieurs heures) et une nuit qui cumule les stocks. Une chaîne longue croise les appels au RNE
        // (à :05 de chaque heure dès 02:00) : `bodacc_scan` ne s'y écrit que par `UPDATE … WHERE siren`,
        // hors transaction, aux verrous brefs.
        $schedule->command('taches:enchainer nuit')
            ->when($appelsExternes)
            ->dailyAt('01:15')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(720)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 taches:enchainer nuit FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ taches:enchainer nuit COMPLETED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Module Vendeur — au quart d'heure qui suit la fin de la chaîne de nuit
        // La chaîne (01:15), dont les scores périment les pages du module (ADR-016), n'a pas d'heure de
        // fin fixe : vérifié tous les quarts d'heure, lancé une fois après chaque fin de chaîne, et au
        // moins toutes les 24 h (`ApresChaineDeNuit`). TTL caches = 26 h > l'intervalle (24 h au plus).
        // ========================
        $schedule->command('vendeur:warm')
            ->everyFifteenMinutes()
            ->when(fn (): bool => \App\Support\ApresChaineDeNuit::aRelancer('vendeur:warm'))
            ->timezone('Europe/Paris')
            ->withoutOverlapping(60)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 vendeur:warm FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ vendeur:warm COMPLETED at '.now()));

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
                ->when($appelsExternes)
                ->hourlyAt(5)
                ->timezone('Europe/Paris')
                ->between($debut, $fin)
                ->withoutOverlapping(55)
                ->runInBackground()
                ->onFailure(fn () => \Log::error("🔴 {$commande} FAILED at ".now()));
        }

        // ========================
        // RÉCHAUFFAGE CACHE Analyse Sectorielle (Module Cessions) — après la fin de la chaîne de nuit
        // Recalcule les 6 panels (~97 s à froid pour year=0) hors requête HTTP, une fois après chaque
        // fin de chaîne et au moins toutes les 24 h (`ApresChaineDeNuit`).
        // TTL cache = 26 h → le cold path ne réapparaît jamais.
        // ========================
        $schedule->command('cessions:warm-analyse')
            ->everyFifteenMinutes()
            ->when(fn (): bool => \App\Support\ApresChaineDeNuit::aRelancer('cessions:warm-analyse'))
            ->timezone('Europe/Paris')
            ->withoutOverlapping(60)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 cessions:warm-analyse FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ cessions:warm-analyse COMPLETED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Synthèse Marché + Comparaison (Module Cessions) — après la fin de la chaîne de nuit
        // Une fois après chaque fin de chaîne, dont `scores:valoriser` change les sommes de
        // `company_valuations`, et au moins toutes les 24 h (`ApresChaineDeNuit`). Synthèse cold ~26 s (computeStats
        // + getCarte non caché ~12 s) ; Comparaison cold ~13 s (tout non caché). Réchauffe
        // la vue par défaut Synthèse (year=0) + chaque année + Comparaison (mode global +
        // paire récente). TTL caches = 26 h → le cold path ne réapparaît jamais.
        // ========================
        $schedule->command('cessions:warm-marche')
            ->everyFifteenMinutes()
            ->when(fn (): bool => \App\Support\ApresChaineDeNuit::aRelancer('cessions:warm-marche'))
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
        // TTL 30 min) ; reflète les crons d'enrichissement (scores de la chaîne de nuit 01:15,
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
        // PRESSE ÉCONOMIQUE — 06:30, 06:45, 07:45 (ADR-017)
        // Relève les flux, puis l'analyse relève le lot envoyé la veille et en envoie un nouveau
        // (traitement par lots asynchrone), enfin le rattachement cherche le SIREN des cibles des
        // articles pertinents, par le nom, au plus 200 par passage.
        // ========================
        foreach ([
            \App\Domaines\Presse\Taches\ReleverArticles::NOM => '06:30',
            \App\Domaines\Presse\Taches\AnalyserArticles::NOM => '06:45',
            \App\Domaines\Presse\Taches\RattacherArticles::NOM.' --limite=200' => '07:45',
        ] as $commande => $heure) {
            $schedule->command($commande)
                ->when($appelsExternes)
                ->dailyAt($heure)
                ->timezone('Europe/Paris')
                ->withoutOverlapping()
                ->runInBackground()
                ->onFailure(fn () => \Log::error("🔴 {$commande} FAILED at ".now()))
                ->onSuccess(fn () => \Log::info("✅ {$commande} COMPLETED at ".now()));
        }

        // ========================
        // ANNONCES DE CESSION — 07:00 (JAL annonces-legales.fr + Transentreprise RSS)
        // ⚠️ CGU Transentreprise : usage strictement personnel et privé.
        // ========================
        $schedule->command('listings:scrape --source=all')
            ->when($appelsExternes)
            ->dailyAt('07:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 listings:scrape FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ listings:scrape COMPLETED at '.now()));

        // ========================
        // OFFRES DE REPRISE ACTIFY — 23:00, avant la chaîne de nuit (01:15) et ses passes BODACC (#585)
        // Usage personnel (étude des sources de cessions, décision 2). 1 500 fiches au plus par passage,
        // ~50 min à 30 par minute : les ~7 200 fiches du premier relevé se lisent en cinq nuits, puis
        // quelques dizaines par nuit. Verrou de 2 h, sous les 24 h qui séparent deux passages.
        // ========================
        $schedule->command(\App\Domaines\Procedures\Taches\ReleverOffres::NOM)
            ->when($appelsExternes)
            ->dailyAt('23:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(120)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 '.\App\Domaines\Procedures\Taches\ReleverOffres::NOM.' FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ '.\App\Domaines\Procedures\Taches\ReleverOffres::NOM.' COMPLETED at '.now()));

        // Le relevé ne relit une fiche que si Actify la modifie : chaque dimanche à 20:00, loin de la
        // chaîne de nuit, le rattachement de toutes les offres se refait sur les entreprises en procédure
        // et le stock SIRENE du moment, sans appel externe. Verrou de 3 h.
        $schedule->command(\App\Domaines\Procedures\Taches\RattacherOffres::NOM)
            ->weeklyOn(0, '20:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(180)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 '.\App\Domaines\Procedures\Taches\RattacherOffres::NOM.' FAILED at '.now()));

        // ========================
        // RÉSOLUTION SIREN LISTINGS — 08:00 (après le scrape de 07:00)
        // Traite les listings sans SIREN via l'Annuaire Entreprises, par la porte (ADR-011).
        // JAL : nom réel disponible → taux de résolution estimé 60-70%.
        // ========================
        $schedule->command('listings:resolve-sirens --source=all --limit=200')
            ->when($appelsExternes)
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
            ->when($appelsExternes)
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
            ->when($appelsExternes)
            ->weeklyOn(0, '09:00') // Dimanche matin
            ->timezone('Europe/Paris')
            ->withoutOverlapping(30) // 30 min de verrou pour ~4 min de travail (500 HEAD à ~500 ms)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 listings:cleanup FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ listings:cleanup COMPLETED at '.now()));

        // ========================
        // MARCHÉS PUBLICS (DECP) — Lundi 07:30 (reconstruction complète, ADR-017)
        // Le fichier consolidé compressé se télécharge par la porte, se lit en flux dans une table
        // jumelle, échangée avec `public_contracts` à la fin : un échec avant l'échange laisse la table en place.
        // ========================
        $schedule->command(\App\Domaines\MarchesPublics\Taches\ImporterMarches::NOM)
            ->when($appelsExternes)
            ->weeklyOn(1, '07:30') // Lundi matin — le dataset est retraité quotidiennement par data.gouv.fr
            ->timezone('Europe/Paris')
            ->withoutOverlapping(240) // 4 h de verrou pour ~1 h de travail (téléchargement puis lecture)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 '.\App\Domaines\MarchesPublics\Taches\ImporterMarches::NOM.' FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ '.\App\Domaines\MarchesPublics\Taches\ImporterMarches::NOM.' COMPLETED at '.now()));

        // ========================
        // PURGE ENRICHMENT LOGS — Dimanche 04:30
        // ========================
        $schedule->command('logs:purge --days=30 --execute')
            ->weeklyOn(0, '04:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(fn () => \Log::info('✅ logs:purge COMPLETED at '.now()));

        // ========================
        // PURGE DES JOURNAUX DES CRONS — Dimanche 04:40
        // ========================
        // Un autre modèle à purger s'ajoute à cette tâche : `cron_runs` ne retient que le premier
        // mot de la commande, deux `model:prune` y porteraient le même nom.
        $schedule->command('model:prune', ['--model' => [\App\Models\CronRun::class]])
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
