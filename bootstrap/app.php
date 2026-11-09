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
        $enableAnnuaireTasks = filter_var(env('SCHEDULE_ENABLE_ANNUAIRE_TASKS', true), FILTER_VALIDATE_BOOLEAN);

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
        // ENRICHISSEMENT SIRENE BODACC 2025 — 02:00
        // ========================
        // `--delay=2000` : même débit mesuré que le cron de 23:30 (voir son commentaire). Ces deux
        // crons sont des no-op tant que 2024-2025 sont enrichies à 100 %, mais `--reset-errors` est
        // la procédure de reprise documentée — à 300 ms ils repartiraient à 13× la limite INSEE.
        $schedule->command('bodacc:enrich-sirene --year=2025 --limit=10000 --delay=2000')
            ->dailyAt('02:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(480) // 10 000 SIREN à ~1 677/h ≈ 6 h : verrou de 8 h
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:enrich-sirene 2025 FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:enrich-sirene 2025 COMPLETED at '.now()));

        // ========================
        // ENRICHISSEMENT SIRENE BODACC 2024 — 03:00
        // ========================
        $schedule->command('bodacc:enrich-sirene --year=2024 --limit=10000 --delay=2000')
            ->dailyAt('03:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(480)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:enrich-sirene 2024 FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:enrich-sirene 2024 COMPLETED at '.now()));

        // ========================
        // RATTRAPAGE NAF CESSIONS — 16:00 (fenêtre libre, hors crons SIRENE 02h/03h)
        // Re-enrichit ~3000 SIREN cession/jour sans code_naf (stock empoisonné 429).
        // delay 4500ms = 2 appels INSEE/SIREN sous la limite 30 req/min. ~3,75h.
        // Auto-borné : reset+enrich par SIREN → pas d'exposition de masse aux crons de nuit.
        // ========================
        $schedule->command('bodacc:reenrich-cession-naf --limit=3000 --delay=4500')
            ->dailyAt('16:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(300)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:reenrich-cession-naf FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:reenrich-cession-naf COMPLETED at '.now()));

        // ========================
        // GÉOCODAGE ADRESSES — 04:00
        // ========================
        $schedule->command('enrich:geocode --limit=500')
            ->dailyAt('04:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 enrich:geocode FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ enrich:geocode COMPLETED at '.now()));

        // ========================
        // ENRICHISSEMENT INPI BODACC (Module Cessions) — 05:00
        // Tout le quota INPI (10k appels/j = ~5000 SIRENs) est alloué au Module Cessions.
        // Pour le Module Reprise, lancer manuellement :
        //   php artisan companies:enrich-inpi --limit=5000
        // ========================
        $schedule->command('bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600')
            ->dailyAt('05:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(360)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:enrich-inpi FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:enrich-inpi COMPLETED at '.now()));

        // DÉSACTIVÉ — Module Reprise INPI (quota basculé sur Module Cessions)
        // Réactiver quand Module Cessions sera suffisamment enrichi (~96 jours à 5000/j)
        // $schedule->command('companies:enrich-inpi --limit=5000')
        //     ->dailyAt('05:00')
        //     ->timezone('Europe/Paris')
        //     ->withoutOverlapping(360)
        //     ->runInBackground()
        //     ->onFailure(fn() => \Log::error('🔴 companies:enrich-inpi FAILED at ' . now()))
        //     ->onSuccess(fn() => \Log::info('✅ companies:enrich-inpi COMPLETED at ' . now()));

        // ========================
        // CORRECTION NAF MANQUANTS — 06:00  (RÉACTIVÉ le 2026-06-06 après expiration du ban IP data.gouv)
        // Pass A-C : SQL (rapide). Pass D : API Annuaire (300ms/req, ~5000/j = ~25 min).
        // Avait été désactivé le temps du test de silence Annuaire (IP de prod bannie) : le Pass D
        // envoyait jusqu'à 5000 appels/jour à l'API Annuaire → principal suspect du ban.
        // ⚠️ Si le ban réapparaît : repasser en 'bodacc:fix-naf --skip-api' (garde les passes SQL
        //    gratuites A-C, saute le Pass D Annuaire) ou recommenter ce bloc.
        // ========================
        if ($enableAnnuaireTasks) {
            $schedule->command('bodacc:fix-naf --api-limit=5000')
                ->dailyAt('06:00')
                ->timezone('Europe/Paris')
                ->withoutOverlapping(360)
                ->runInBackground()
                ->onFailure(fn () => \Log::error('🔴 bodacc:fix-naf FAILED at '.now()))
                ->onSuccess(fn () => \Log::info('✅ bodacc:fix-naf COMPLETED at '.now()));
        }

        // ========================
        // SCAN BODACC — 11:00
        // ========================
        $schedule->command('bodacc:scan')
            ->dailyAt('11:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:scan FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:scan COMPLETED at '.now()));

        // ========================
        // SCAN BODACC ANNÉE COURANTE (table bodacc_scan) — 21:00
        // ========================
        // ⚠️ `bodacc:scan` (11:00) et `bodacc:scan-year` alimentent DEUX tables différentes :
        //     - bodacc:scan       → companies + bodacc_announcements  (Module Reprise)
        //     - bodacc:scan-year  → bodacc_scan                        (Modules Vendeur + Cessions)
        // Faute de cron sur la seconde, `bodacc_scan` s'était figée au 31/12/2025 : l'année 2026
        // n'avait jamais été scannée, gelant la couche Vendeurs de la carte et tout le Module
        // Cessions.
        // `--resume` reprend sur les checkpoints `bodacc_scan_jobs` → un run interrompu repart
        // où il s'était arrêté ; une année déjà complète se termine en quelques secondes.
        // Placé à 21:00 pour alimenter la chaîne vendeur de 00:30 (scores) / 00:45 (rebuild).
        //
        // ⚠️ `--refresh=2` n'est PAS un réglage de confort : sans lui ce cron devient un no-op
        // silencieux dès que l'année en cours est marquée `done` une première fois. `--resume`
        // saute tout job `done` (BodaccScanService, garde `status === 'done'`), et seul `--force`
        // les rouvre — mais il remet le checkpoint à zéro, donc rescanne l'année entière (~44 h).
        // Constaté le 17/08/2026 : les jobs 2026 sont passés `done` le 14/08 à 10h31, et les runs
        // des nuits suivantes sont remontés « success » en ayant scanné ZÉRO page — `bodacc_scan`
        // figée au 13/08, couche Vendeurs de la carte et Module Cessions gelés avec elle. Même
        // panne que le gel au 31/12/2025 décrit plus haut, un cran plus bas.
        // `--refresh=2` repasse sur le mois courant et le précédent (le précédent pour rattraper
        // les publications tardives après un changement de mois), sans toucher au checkpoint de
        // l'année. Mesuré : 23 pages / 21 s pour bodacc_a sur un mois.
        // ========================
        $schedule->command('bodacc:scan-year '.date('Y').' --resume --refresh=2')
            ->dailyAt('21:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(180) // 3 h de verrou pour 11 min 32 s mesurées
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:scan-year FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:scan-year COMPLETED at '.now()));

        // ========================
        // ENRICHISSEMENT SIRENE BODACC ANNÉE COURANTE — 23:30
        // ========================
        // Après le scan de 21:00 : donne un NAF / des effectifs / une date de création aux
        // lignes fraîchement scannées, avant le scoring vendeur de 00:30 et le rebuild de 00:45.
        //
        // ⚠️ `--delay=2000`, et la valeur est MESURÉE, pas déduite. `enrichWithSirene()` fait deux
        //    appels INSEE par SIREN, dont le second est le plus souvent servi par le cache 24 h de
        //    `InseeService` — d'où un débit réel proche d'un appel par SIREN. Calibré le 20/08/2026
        //    sur des lots réels :
        //      delay=500  → 300 SIREN : 239 rejets 429, 92 succès (1 926/h, 69 % de gaspillage)
        //      delay=2000 → 150 SIREN :   0 rejet,      150 succès (1 677/h, 0 %)
        //      delay=4500 → 100 SIREN :   4 rejets,      96 succès (  726/h)
        //    2000 garde 87 % du débit de 500 sans rejeter un seul appel. 500 martelait l'API pour
        //    un gain marginal, en exposant l'IP à un blocage — déjà subi sur l'API INPI.
        // ========================
        $schedule->command('bodacc:enrich-sirene --year='.date('Y').' --limit=10000 --delay=2000')
            ->dailyAt('23:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(480) // 10 000 SIREN à ~1 677/h ≈ 6 h : verrou de 8 h
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 bodacc:enrich-sirene année courante FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ bodacc:enrich-sirene année courante COMPLETED at '.now()));

        // ========================
        // RÉCHAUFFAGE CACHE Analyse Sectorielle (Module Cessions) — 11:45
        // Après bodacc:scan (11:00) + enrichissements INPI/NAF du matin.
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
        // Après bodacc:scan (11:00) + valuation (01:00). Synthèse cold ~26 s (computeStats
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
        // ENRICHISSEMENT ANNUAIRE — 12:00  (RÉACTIVÉ le 2026-06-06 après expiration du ban IP data.gouv)
        // ========================
        // Avait été désactivé le temps du test de silence Annuaire (IP de prod bannie).
        // ⚠️ Si le ban réapparaît : recommenter ce bloc + vérifier l'IP via curl depuis le VPS.
        if ($enableAnnuaireTasks) {
            $schedule->command('enrich:annuaire')
                ->dailyAt('12:00')
                ->timezone('Europe/Paris')
                ->withoutOverlapping(960)
                ->runInBackground()
                ->onFailure(fn () => \Log::error('🔴 enrich:annuaire FAILED at '.now()))
                ->onSuccess(fn () => \Log::info('✅ enrich:annuaire COMPLETED at '.now()));

            // Récupération hebdomadaire des reprises NON LOCALISÉES sur la carte d'accueil :
            // retente l'Annuaire pour les is_target sans adresse (donc sans code postal). Le cron
            // quotidien ci-dessus ne les rattrape PAS (il exclut celles déjà loggées « success »
            // même si l'API n'avait alors rien renvoyé). Hebdomadaire (et non quotidien) pour ne
            // pas re-taper chaque jour les SIREN définitivement sans adresse publique (radiés/ND).
            // Ensuite : enrich:geocode (quotidien) remplit lat/lng, carte:warm (30 min) rafraîchit.
            $schedule->command('enrich:annuaire --missing-address --targets-only')
                ->weeklyOn(0, '23:00')
                ->timezone('Europe/Paris')
                ->withoutOverlapping(960)
                ->runInBackground()
                ->onFailure(fn () => \Log::error('🔴 enrich:annuaire --targets-only FAILED at '.now()))
                ->onSuccess(fn () => \Log::info('✅ enrich:annuaire --targets-only COMPLETED at '.now()));
        }

        // ========================
        // TIMELINE PROCÉDURES — 13:00
        // ========================
        $schedule->command('enrich:boamp')
            ->dailyAt('13:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping(120)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 enrich:boamp FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ enrich:boamp COMPLETED at '.now()));

        // ========================
        // ENRICHISSEMENT LEGIFRANCE — 14:00
        // ========================
        $schedule->command('enrich:legifrance')
            ->dailyAt('14:00')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 enrich:legifrance FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ enrich:legifrance COMPLETED at '.now()));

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
        // Traite les listings sans SIREN via l'Annuaire Entreprises (300ms/appel).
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
        // 300ms/appel BAN, max 300/run. Après la résolution SIREN de 08:00.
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
        // DECP MARCHÉS PUBLICS — 07:30 (rechargement complet, après les enrichissements INPI/NAF)
        // ========================
        $schedule->command('decp:import --force')
            ->weeklyOn(1, '07:30') // Lundi matin — le dataset est retraité quotidiennement par data.gouv.fr
            ->timezone('Europe/Paris')
            ->withoutOverlapping(240) // 4 h de verrou pour ~1 h de travail (2 Go à télécharger puis importer)
            ->runInBackground()
            ->onFailure(fn () => \Log::error('🔴 decp:import FAILED at '.now()))
            ->onSuccess(fn () => \Log::info('✅ decp:import COMPLETED at '.now()));

        // ========================
        // PURGE SOFT-DELETES — 1er du mois à 03:30
        // ========================
        $schedule->command('companies:purge --days=90')
            ->monthlyOn(1, '03:30')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(fn () => \Log::info('✅ companies:purge COMPLETED at '.now()));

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
        // commande, deux `model:prune` y porteraient le même nom. Hors de 11:00-11:45, où
        // `bodacc:scan` écrit la file.
        $schedule->command('model:prune', ['--model' => [\App\Models\BodaccSyncQueue::class, \App\Models\CronRun::class]])
            ->weeklyOn(0, '04:40')
            ->timezone('Europe/Paris')
            ->withoutOverlapping()
            ->onSuccess(fn () => \Log::info('✅ model:prune COMPLETED at '.now()));

        // ========================
        // PURGE CACHE EXPIRÉ — Quotidien à 10:15
        // ========================
        // Après les passes INPI et annonces du matin, avant `bodacc:scan` (11:00), hors des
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
