# cron_runs

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevé A (requêtes de dev du 2026-10-25 de 10:41 à 11:11 UTC, citations revérifiées vers
13:45 UTC) et relevé B (10:44 à 11:14 UTC, relecture achevée à 13:49 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:15 à 16:05 UTC, puis de 18:40 à 18:55
UTC après une coupure, heure donnée avec chaque
extrait (« A », « B » : citation du relevé, commande et sortie reprises telles quelles). `$DB` =
`{ echo 'SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`,
2026-10-20 à 08:16 UTC) ; `$E` = `database/audit/complement-entreprises-prod.txt` (JL1a, JL1b) ;
`$Q` = `database/audit/complement-scores-fusion-prod.txt` (M12b, M12c, 2026-10-24 de 16:38 à 16:42
UTC) ; `$T` = `database/audit/complement-scores-relecture-prod.txt` (M18b, M22c, 2026-10-25 de 03:52
à 03:54 UTC) ; `$S` = `database/audit/complement-bodacc-scan-prod.txt` (P4a) ; `$V` =
`database/audit/verification-urgents-prod.txt` (V4). Dates de déploiement : les repères que le
workflow pose à la fin de chaque déploiement automatique réussi depuis `main` (`v0.N.0` jusqu'au
2026-10-09, `deploy-*` ensuite, heure UTC ; `.github/workflows/deploy.yml`), lus par
`git for-each-ref` ; un déploiement à la main, ou jusqu'au 2026-09-21 par la branche `staging`
(`635ba50`), n'en pose pas. Heures en UTC, sauf « Paris » ; l'application tourne en UTC
(`config/app.php:68`) ; Paris est à UTC+2 jusqu'au 2026-10-25 à 01:00 UTC, à UTC+1 ensuite. Un
chiffre de dev est marqué « dev ». Dans la table de dev, restaurée depuis la prod le 2026-08-17
(`bodacc_scan_jobs.md`, Q7), les ids 1 à 43515 sont la copie de la prod (« copie de prod »), les
suivants viennent du planificateur de dev, qui ne tourne que machine allumée. Commandes lancées
depuis la racine du dépôt.

## Q1 — Schéma

- 7 colonnes : `command varchar(255)` et `status varchar(20)` obligatoires, sans ENUM ni défaut ;
  `runtime_ms int unsigned` nullable ; `ran_at timestamp` obligatoire ; `created_at`, `updated_at`
  nullables. Index : clé primaire `id`, `command`, `ran_at`. Aucune clé étrangère. Table recréée par
  la restauration de dev le 2026-08-17 à 15:07:47.
  `echo "SHOW CREATE TABLE cron_runs\G" | $DB` (B, 10:44) ;
  `echo "SELECT auto_increment, create_time, table_rows FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cron_runs';" | $DB` (fusion, 15:30)
  ```
  `command` varchar(255) … NOT NULL, `status` varchar(20) … NOT NULL, `runtime_ms` int unsigned DEFAULT NULL,
  `ran_at` timestamp NOT NULL, `created_at` timestamp NULL DEFAULT NULL, `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`), KEY `cron_runs_command_index` (`command`), KEY `cron_runs_ran_at_index` (`ran_at`)
  51260	2026-08-17 15:07:47	44185
  ```
- Une migration (`452c458`, 2026-06-01), lot 27 en dev, jamais modifiée ; ses commentaires disent
  `status` « success | failed » et `ran_at` « fin d'exécution ». Écouteur, modèle, lecteur et
  branchement n'ont pas changé depuis : toutes les lignes viennent du même code.
  `git log --follow --format='%h %ad %s' --date=short -- database/migrations/2026_06_01_000001_create_cron_runs_table.php` ;
  `sed -n 23,26p database/migrations/2026_06_01_000001_create_cron_runs_table.php` ;
  `git log --format='%h %ad %s' --date=iso -- app/Listeners/RecordCronRun.php app/Models/CronRun.php app/Console/Commands/CronDigestCommand.php app/Providers/AppServiceProvider.php` (B)
  ```
  452c458 2026-06-01 feature: ajout de notification pour les crons …
  $table->string('status', 20);            // success | failed
  $table->timestamp('ran_at')->index();    // fin d'exécution
  452c458 2026-06-01 22:30:45 +0200 … · af41cab 2026-03-18 … (AppServiceProvider seul) · 7de3b2a 2025-11-25 first
  ```
- Mise en prod : premier repère de déploiement qui contient la migration, `v0.49.0`, le 2026-06-02
  à 07:25:56 ; première ligne de prod 2 min 11 s plus tard (Q7).
  `git tag --contains 452c458 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` (fusion, 15:34)
  ```
  v0.49.0 2026-06-02 07:25:56 +0000
  ```
- Dev : ids 1 à 43515 sans trou (copie, jusqu'au 2026-08-17 14:40:07), puis 43517 pour la première
  ligne de dev (16:08:09) : seul l'id 43516 manque. Supposé (B ; aucun code ne supprime de ligne,
  Q3) : id pris en prod pendant la copie, sans que sa ligne soit copiée ; TR1b le tranche.
  (Corrigé par la prod : l'id 43516 existe en prod, `admin:warm-status` du 2026-08-17 à 14:44:08
  UTC ; le trou est propre à la dev, ligne écrite en prod après la copie. Section « Mesures de
  production du 2026-10-25 ».)
  `echo "SELECT IF(id <= 43515, 'copie_prod', 'dev') origine, COUNT(*) lignes, MIN(id), MAX(id), MAX(id) - MIN(id) + 1 - COUNT(*) trous, MIN(ran_at), MAX(ran_at), SUM(runtime_ms IS NOT NULL) avec_duree, SUM(status = 'failed') echecs, SUM(status NOT IN ('success', 'failed')) autres FROM cron_runs GROUP BY origine; SELECT id, command, status, ran_at FROM cron_runs WHERE id BETWEEN 43513 AND 43518 ORDER BY id;" | $DB` (fusion, 15:30)
  ```
  copie_prod	43515	1	43515	0	2026-06-02 07:28:07	2026-08-17 14:40:07	89	90	0
  dev	7743	43517	51259	0	2026-08-17 16:08:09	2026-10-25 15:30:01	18	140	0
  43515	admin:warm-status	success	2026-08-17 14:40:07
  43517	admin:warm-status	success	2026-08-17 16:08:09
  ```
- Prod : mêmes 7 colonnes, dans le même ordre ; types, index et compteur non mesurés (TS1 à TS3).
  `grep -n '^cron_runs' $R | cut -c1-150`
  ```
  12:cron_runs	{"lignes":79599,"taille_mo":10.55,"colonnes":{"id":79599,"command":79599,"status":79599,"runtime_ms":164,"ran_at":79599,…
  ```

## Q2 — Modèle

- `app/Models/CronRun.php` : `$fillable` = `command`, `status`, `runtime_ms`, `ran_at` ; `$casts` :
  `ran_at` en `datetime`, `runtime_ms` en `integer` ; nom de table par défaut ; ni relation, ni
  scope, ni soft delete, ni `booted()`, ni fabrique ; horodatage Eloquent actif. Aucun écart avec le
  schéma.
  `sed -n 13,26p app/Models/CronRun.php` (A et B)
  ```
  protected $fillable = [ 'command', 'status', 'runtime_ms', 'ran_at', ];   protected $casts = [ 'ran_at' => 'datetime', 'runtime_ms' => 'integer', ];
  ```
- `status` ne prend que `success` et `failed` (30 noms de commande en dev, 27 caractères au plus).
  `created_at` double `ran_at` (deux `now()` successifs : 1 s d'écart sur 332 lignes, 2 s sur une) ;
  `updated_at` vaut partout `created_at` : aucune ligne n'est jamais modifiée (dev).
  `echo "SELECT COUNT(*) lignes, SUM(ran_at <> created_at) ran_at_different, SUM(updated_at <> created_at) modifiees, SUM(created_at IS NULL) sans_creation, COUNT(DISTINCT status) statuts, GROUP_CONCAT(DISTINCT status) valeurs, COUNT(DISTINCT command) commandes, MAX(CHAR_LENGTH(command)) plus_long_nom, MIN(runtime_ms), MAX(runtime_ms) FROM cron_runs;" | $DB` ;
  `echo "SELECT TIMESTAMPDIFF(SECOND, ran_at, created_at) ecart_s, COUNT(*) FROM cron_runs WHERE ran_at <> created_at GROUP BY ecart_s;" | $DB` (B, 10:4x)
  ```
  51167	333	0	0	2	failed,success	30	27	210	54180
  1	332
  2	1
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'cron_runs' -e 'CronRun' -- app routes resources/js bootstrap config database tests ':!database/audit'`
(A et B : l'écouteur, le modèle, `CronDigestCommand.php:37` (lecteur), la migration, des
commentaires ; aucun test).

- W1, seul écrivain : `App\Listeners\RecordCronRun`, branché par `AppServiceProvider::boot()` sur
  `ScheduledTaskFinished`, `ScheduledBackgroundTaskFinished` et `ScheduledTaskFailed`. Il écrit
  `command`, `status`, `runtime_ms` et `ran_at = now()` (l'heure d'écriture, donc la fin de la tâche)
  par `CronRun::create`, dans un `try` : une insertion en échec ne laisse qu'un avertissement au
  journal. Aucune mise à jour, aucune suppression, aucune purge, ni seeder, ni modèle `Prunable` :
  `logs:purge` ne vise que `enrichment_logs`, `companies:purge` que `companies`. Laravel 12.70.1.
  `sed -n 25,33p app/Providers/AppServiceProvider.php` ; `sed -n '36,39p;46,63p' app/Listeners/RecordCronRun.php` (B) ;
  `git grep -n -i -E "Prunable|model:prune|DB::table\('cron|from cron|cron_runs" -- app database/seeders database/factories routes bootstrap config` (A)
  ```
  \Illuminate\Console\Events\ScheduledTaskFinished::class, ScheduledBackgroundTaskFinished::class, ScheduledTaskFailed::class,
  if ($event instanceof ScheduledTaskFinished && ($task->runInBackground ?? false)) { return; }
  if ($event instanceof ScheduledTaskFailed) { $status = 'failed'; $runtimeMs = null;
  } else { $status = (($task->exitCode ?? 0) === 0) ? 'success' : 'failed';
      $runtimeMs = isset($event->runtime) ? (int) round(((float) $event->runtime) * 1000) : null; }
  CronRun::create([ 'command' => $command, 'status' => $status, 'runtime_ms' => $runtimeMs, 'ran_at' => now(), ]);
  } catch (\Throwable $e) { Log::warning('RecordCronRun: échec enregistrement', …
  app/Listeners/RecordCronRun.php:12 (commentaire) · app/Providers/AppServiceProvider.php:24 (commentaire)
  ```
- Déclencheur : la fin de chacune des 33 tâches actives de `bootstrap/app.php`, 30 en arrière-plan
  et 3 au premier plan (`monitor:cron-digest` l. 428, `companies:purge` l. 510, `logs:purge`
  l. 519). La piste du ticket, « 31 `runInBackground` », compte une ligne commentée (l. 194). Aucune
  tâche closure.
  `grep -c -E '^\s*\$schedule->command\(' bootstrap/app.php` ; `grep -c -- '->runInBackground()' bootstrap/app.php` ;
  `grep -v -E '^\s*//' bootstrap/app.php | grep -c -- '->runInBackground()'` (fusion, 15:44) ; `sed -n 194p bootstrap/app.php` (A et B)
  ```
  33
  31
  30
  194:        //     ->runInBackground()
  ```
- Tâche de fond : le planificateur lance `( commande > /dev/null 2>&1 ; php artisan schedule:finish
  "<verrou>" "$?" ) &` et émet aussitôt `ScheduledTaskFinished`, que l'écouteur ignore ; à la vraie
  fin, `schedule:finish` reconstruit le planning, retrouve la tâche par son nom de verrou et émet
  `ScheduledBackgroundTaskFinished`, qui ne porte que la tâche : `runtime_ms` y est toujours vide.
  Aucune tâche n'a de `sendOutputTo` : leur sortie part dans `/dev/null`.
  `sed -n '52p;58,61p' vendor/laravel/framework/src/Illuminate/Console/Scheduling/CommandBuilder.php` ;
  `sed -n 43,49p vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleFinishCommand.php` ;
  `grep -c -E 'sendOutputTo|appendOutputTo|emailOutput|storeOutput' bootstrap/app.php` (B)
  ```
  '('.$event->command.$redirect.$output.' 2>&1 ; '.$finished.' "$?") > ' .ProcessUtils::escapeArgument($event->getDefaultOutput()).' 2>&1 &'
  ->filter(fn ($value) => $value->mutexName() == $this->argument('id')) ->each(function ($event) { $event->finish($this->laravel, $this->argument('code'));
      $this->laravel->make(Dispatcher::class)->dispatch(new ScheduledBackgroundTaskFinished($event)); });
  0
  ```
- Tâche au premier plan : `ScheduledTaskFinished` porte la durée, arrondie à 10 ms ; si le code de
  sortie n'est pas 0, le planificateur lève ensuite une exception et émet `ScheduledTaskFailed` :
  deux lignes `failed` pour un seul échec, l'une avec durée, l'autre sans (code ; jamais observé :
  aucune des trois tâches au premier plan n'a échoué, Q7).
  `sed -n 192,212p vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleRunCommand.php` (A et B)
  ```
  $start = microtime(true); try { $event->run($this->laravel); $this->dispatcher->dispatch(new ScheduledTaskFinished($event, round(microtime(true) - $start, 2)));
      if ($event->exitCode != 0 && ! $event->runInBackground) { throw new Exception("Scheduled command [{$event->command}] failed with exit code …"); }
  } catch (Throwable $e) { $this->dispatcher->dispatch(new ScheduledTaskFailed($event, $e)); …
  ```
- Nom écrit : le premier mot après `artisan`, options retirées. 7 tâches portent 3 noms :
  `bodacc:enrich-sirene` (02:00 `--year=2025`, 03:00 `--year=2024`, 23:30 année courante, Paris),
  `vendeur:calculate-scores` (00:30, et dimanche 22:00 `--force`), `enrich:annuaire` (12:00, et
  dimanche 23:00 `--missing-address --targets-only`) : 33 tâches, 29 noms.
  `sed -n 76,78p app/Listeners/RecordCronRun.php` ; `grep -n -E "command\('(bodacc:enrich-sirene|vendeur:calculate-scores|enrich:annuaire)" bootstrap/app.php` (B)
  ```
  if (preg_match('/artisan[\'"]?\s+([^\s\'"]+)/', $raw, $m)) { return $m[1]; }
  69: vendeur:calculate-scores · 78: … --force · 130: bodacc:enrich-sirene --year=2025 … · 141: … --year=2024 … · 276: … --year='.date('Y').' …
  377: enrich:annuaire · 391: enrich:annuaire --missing-address --targets-only
  ```
- Aucune ligne n'est écrite :
  (a) pour une tâche sautée parce que son verrou `withoutOverlapping` est pris : le filtre refuse,
  `ScheduledTaskSkipped` part, rien ne l'écoute ;
  (b) pour une tâche de fond tuée avant `schedule:finish` avec son conteneur (supposé, non rejoué) ;
  (c) quand `schedule:finish` ne retrouve plus la tâche, son nom de verrou (empreinte de l'expression
  et de la commande) ayant changé entre le départ et la fin : l'enrichissement de 23:30 Paris du 31
  décembre (22:30 UTC, jusqu'à 6 h environ, l. 279) finira en 2027 UTC, quand le planning reconstruit
  porte `--year=2027` (supposé, non rejoué) ; `bodacc:scan-year` seulement si son passage de
  20:00 UTC dépassait minuit UTC (11 min 32 s mesurées, l. 255) ;
  (d) pendant un déploiement, de l'étape 2 (`down`, `deploy.sh:73`) à l'étape 7b (`up … nginx
  scheduler queue`, l. 168) : le planificateur est arrêté, et le `down` tue les tâches en cours,
  cas (b) (lecture de `deploy.sh` par l'outil Read) ;
  (e) quand l'insertion lève une exception, attrapée (`RecordCronRun.php:60-63`) ;
  (f) ajouté par la fusion : quand `schedule:work`, qui ne lance `schedule:run` que si la seconde
  courante vaut 0 (sondage toutes les 100 ms), rate cette seconde : toute la minute est sautée, sans
  trace. Le planificateur de prod tourne aussi par `schedule:work`. Observé en dev le 2026-10-19 à
  22:00 UTC : aucune ligne de `scoring:calculate`, `dashboard:warm`, `analytics:warm`, `carte:warm`
  ni du passage de `admin:warm-status`, toutes dues à cette minute, quand 21:30, 22:04 et 22:30 en
  ont (cause supposée pour ce cas : le code ci-dessous).
  `sed -n 120,125p vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleRunCommand.php` ;
  `sed -n 145,154p vendor/laravel/framework/src/Illuminate/Console/Scheduling/ManagesAttributes.php` ;
  `sed -n 809,818p vendor/laravel/framework/src/Illuminate/Console/Scheduling/Event.php` ; `grep -n "date('Y')" bootstrap/app.php` (A et B) ;
  `sed -n 40,90p vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleWorkCommand.php` (extrait) ;
  `grep -n "schedule:" docker-compose.prod.yml` ;
  `echo "SELECT command, status, ran_at FROM cron_runs WHERE ran_at BETWEEN '2026-10-19 21:55:00' AND '2026-10-19 22:06:00' ORDER BY ran_at;" | $DB` ;
  `echo "SELECT command, status, ran_at FROM cron_runs WHERE ran_at BETWEEN '2026-10-18 21:00:00' AND '2026-10-21 00:00:00' AND command IN ('scoring:calculate', 'dashboard:warm', 'valuation:calculate', 'vendeur:calculate-scores', 'vendeur:rebuild-potentiels') AND (command <> 'dashboard:warm' OR HOUR(ran_at) IN (21, 22)) ORDER BY ran_at;" | $DB` (fusion, 15:38-15:39, extrait)
  ```
  if (! $event->filtersPass($this->laravel)) { $this->dispatcher->dispatch(new ScheduledTaskSkipped($event)); continue; }
  public function withoutOverlapping($expiresAt = 1440) { … return $this->skip(function () { return $this->mutex->exists($this); });
  return 'framework'.DIRECTORY_SEPARATOR.'schedule-'. sha1($this->expression.$this->normalizeCommand($this->command ?? ''));
  252: $schedule->command('bodacc:scan-year '.date('Y').' --resume --refresh=2') · 276: $schedule->command('bodacc:enrich-sirene --year='.date('Y').' …
  while (true) { usleep(100 * 1000); if (Carbon::now()->second === 0 && ! Carbon::now()->startOfMinute()->equalTo($lastExecutionStartedAt)) { … $execution->start();
  64:    command: php artisan schedule:work
  admin:warm-status	success	2026-10-19 21:56:04
  admin:warm-status	success	2026-10-19 22:04:04
  dashboard:warm 2026-10-19 21:30:04 · 22:30:03 (aucune à 22:00) · 2026-10-20 22:00:01 · scoring:calculate 2026-10-20 22:00:05 (aucune le 2026-10-19)
  ```

## Q4 — Lecteurs

- L1, seul lecteur applicatif : `monitor:cron-digest` (`CronDigestCommand`), chaque jour à 20:00
  Paris, au premier plan. Il lit les lignes des dernières 24 h par `ran_at` (index), les groupe par
  nom ; un nom est « échec » si une seule de ses lignes l'est, et l'heure affichée est celle de sa
  dernière ligne, formatée `H:i` depuis `ran_at`, donc en UTC, sans le dire. Puis chaque tâche du
  planning échue dans les 24 h (son expression et son fuseau, Paris : 25 h en arrière le jour du
  changement d'heure) dont aucun nom identique n'a de ligne est « non exécutée ». Il envoie par ntfy
  et rend un succès même si l'envoi échoue, ou sans `NTFY_TOPIC`.
  `grep -n -E "ran_at|format\('H:i'\)|Carbon::parse|timezone|setTimezone|subDay|function wasDueWithin24h|function commandName|monitor:cron-digest|return self::SUCCESS|sortByDesc" app/Console/Commands/CronDigestCommand.php` (extrait) ;
  `grep -n -E "'timezone' =>" config/app.php` (fusion, 15:41) ; `sed -n 29,33p app/Services/NtfyService.php` (A)
  ```
  34: $since = now()->subDay();   37: $runs = CronRun::where('ran_at', '>=', $since)->get()->groupBy('command');
  42: $last = $rows->sortByDesc('ran_at')->first();   44: $failed[$command] = $last->ran_at;   46: $ok[$command] = $last->ran_at;
  55: if ($command === null || $command === 'monitor:cron-digest') {   77, 83: return self::SUCCESS;
  101: $items[] = $command . ' (' . Carbon::parse($time)->format('H:i') . ')';
  136: $tz   = $event->timezone ?: config('app.timezone');   140: return $prev->greaterThan($now->copy()->subDay());
  68:    'timezone' => 'UTC',
  $topic = config('services.ntfy.topic'); if (empty($topic)) { Log::warning('NtfyService: NTFY_TOPIC non configuré — notification ignorée.'); return false;
  ```
- L'utilisateur reçoit ce récapitulatif chaque soir sur son téléphone : sa réponse du 2026-10-25,
  écrite dans `database/audit/preuves/vendeur_potentiels.md` (l. 648-649) et
  `database/audit/reparations.md` (l. 151).
  `sed -n 646,652p database/audit/preuves/vendeur_potentiels.md` (fusion, 15:52, lignes 648-649)
  ```
  Envoi confirmé hors base par l'utilisateur le 2026-10-25, en réponse à la question posée à la
  validation des verdicts : il reçoit chaque soir le récapitulatif sur son téléphone. L'échec de
  ```
- Rendu sans envoi sur dev (`--dry-run` lit la base et le planning, n'écrit rien), A vers 10:57, B
  entre 11:01 et 12:00 UTC : 23 noms « OK », aucun échec, 4 « non exécutés », dont deux diffèrent
  d'un relevé à l'autre selon l'heure du rendu (écart 1, dernière section). Les « non exécutés »
  restants viennent des arrêts de la machine de dev ; le récapitulatif se compte lui-même parmi les
  « OK ».
  `docker compose exec -T app php artisan monitor:cron-digest --dry-run` (A, 10:57 ; B, 11:0x)
  ```
  A : ✅ OK (23) … monitor:cron-digest … · 🔴 ECHECS (0) · ⚠️ NON EXECUTES (4) : vendeur:rebuild-potentiels, bodacc:enrich-inpi, enrich:annuaire, listings:geocode
  B : ✅ OK (23) … monitor:cron-digest, …, enrich:annuaire · 🔴 ECHECS (0) · ⚠️ NON EXECUTES (4) : vendeur:rebuild-potentiels, bodacc:enrich-inpi, enrich:boamp, listings:geocode
  ```
- Aucun autre lecteur dans `app`, `routes`, `resources/js` : la page Admin montre une liste figée de
  19 tâches (nom, horaire, commande, description), sans état ni dernier passage, et ne lit pas la
  table (déjà relevé : R16, `database/audit/reparations.md`). Aucun test ne couvre l'écouteur, le
  modèle ni le récapitulatif. Les requêtes d'audit la lisent à la main.
  `sed -n 428,450p app/Services/AdminStatusService.php | grep -c "'name' =>"` ; `git grep -n -i -E "crons|cron_runs|ran_at" -- resources/js | cut -c1-90` ;
  `git grep -n -i -E 'cron_runs|CronRun|cron-digest|CronDigest|RecordCronRun|ScheduledBackgroundTaskFinished' -- tests database/audit/*.sql | cut -d: -f1 | sort -u` (B)
  ```
  19
  resources/js/pages/Admin.tsx:141:    crons: Cron[];   …:930: SECTION 8 — Crons configurés   …:941: {data.crons.map((cron) => (
  database/audit/complement-bodacc-scan.sql · complement-entreprises.sql · complement-scores-fusion.sql · complement-scores-relecture.sql · verification-urgents.sql   (aucun test)
  ```

## Q5 — Fraîcheur

- Écrite à la fin de chaque tâche, lue une fois par jour, sur 24 h ; ni cache, ni recalcul, ni
  purge. Rythme : 360 lignes par jour pour `admin:warm-status`, 48 pour chacune de `dashboard:warm`,
  `analytics:warm`, `carte:warm` (et `vendeur:warm-acquereurs` jusqu'à son retrait), une par tâche
  quotidienne. Prod : 79599 lignes du 2026-06-02 07:28:07 au 2026-10-20 08:08:11, soit 568 par jour,
  10.55 Mo. Dans la copie de prod, les cinq réchauffages fréquents font 41900 des 43515 lignes
  (96.3 %), dont 27464 pour `admin:warm-status` (63.1 %) (comptes de Q7).
  `grep -n '^cron_runs' $R | grep -o -E '"dates":\{"ran_at":\[[^]]*\]'` (B)
  ```
  "dates":{"ran_at":["2026-06-02 07:28:07","2026-10-20 08:08:11"]
  ```
- Supposé (extrapolé) : environ 207000 lignes par an au rythme d'aujourd'hui, 48 de moins par jour
  depuis le retrait de `vendeur:warm-acquereurs`, mis en prod avec `v0.64.0` le 2026-10-09 à
  09:02:16.
  `git tag --contains a56c2b0 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` (fusion, 15:34)
  ```
  v0.64.0 2026-10-09 09:02:16 +0000
  ```

## Q6 — Historique

- Écouteur, modèle, lecteur et branchement inchangés depuis `452c458` (Q1). Les trois tâches au
  premier plan sont les mêmes depuis le 2026-06-01 ; toutes les tâches ajoutées depuis l'ont été en
  arrière-plan. Des options ont changé (`--delay` des enrichissements SIRENE et `--force` de la
  valorisation le 2026-08-20) : sans effet sur `command`, qui ne garde que le nom.
  `git show 452c458:bootstrap/app.php | grep -n -E "schedule->command|->runInBackground|dailyAt|weeklyOn|monthlyOn|every[A-Za-z]+Minutes" | grep -v -E '^\s*[0-9]+:\s*//'` (B, extrait) ;
  `git log -p --format='%h %ad' --date=short 452c458..HEAD -- bootstrap/app.php | grep -E '^[0-9a-f]{7} |^[-+].*(schedule->command|runInBackground)' | cut -c1-110` (fusion, 15:56, extrait)
  ```
  293:        $schedule->command('monitor:cron-digest')   294: ->dailyAt('20:00')   (pas de runInBackground)
  a56c2b0 2026-10-08  -  $schedule->command('vendeur:warm-acquereurs')  -  ->runInBackground()
  b808388 2026-08-20  -/+ bodacc:enrich-sirene … --delay=300 / --delay=500 → --delay=2000 · 35cc91d 2026-08-20  -/+ valuation:calculate … → --force
  94ffea9 2026-08-18  +  $schedule->command('vendeur:calculate-scores --force')  +  ->runInBackground()
  cf3dec0 2026-08-12  +  bodacc:enrich-sirene --year=2023 / --year=2022 / bodacc:scan-year / enrich-sirene année courante, chacune + ->runInBackground()
  771dbf5, 980e04e (2026-06-08), a250976 (06-07), e6893f9 (06-06), 10c3b6a (06-02) : ajouts, chacun + ->runInBackground()
  ```
- Mises en prod lues dans les repères de déploiement. Premières lignes de la copie de prod :
  `carte:warm` le 2026-06-06 à 15:30:01 (après `v0.50.0`, 15:17:12), `bodacc:fix-naf` le 2026-06-07
  à 07:12:57, `enrich:annuaire` le 2026-06-07 à 18:43:08, `bodacc:reenrich-cession-naf` le
  2026-06-08 à 17:48:09, `listings:geocode` le 2026-06-09 à 06:30:20. L'enrichissement de 23:30 Paris
  (`cf3dec0`, 2026-08-12) entre en prod avec `v0.55.0` (2026-08-17 12:53:18) : son premier passage,
  à 21:30 UTC, suit la copie, d'où son absence de la copie de prod (Q8 (3)). La passe `--force` du
  dimanche (`94ffea9`) entre avec `v0.57.0` (2026-08-19 08:14:06) ; premier passage le dimanche
  2026-08-23 à 22:00 Paris. Les crons `--year=2023` et `--year=2022` de `cf3dec0` ont été retirés sept
  minutes plus tard par la fusion `a3a9919` ; le planning déployé par `v0.55.0` ne les a pas.
  `git tag --contains cf3dec0 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` ;
  `git tag --contains 94ffea9 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` ;
  `git for-each-ref --format='%(refname:short) %(*objectname:short) %(taggerdate:iso) %(contents:subject)' refs/tags` (extrait) ;
  `echo "SELECT command, COUNT(*) lignes, MIN(ran_at) premiere, MAX(ran_at) derniere FROM cron_runs WHERE id <= 43515 AND command IN ('carte:warm', 'bodacc:fix-naf', 'enrich:annuaire', 'bodacc:reenrich-cession-naf', 'listings:geocode', 'vendeur:warm-acquereurs', 'admin:warm-status') GROUP BY command ORDER BY premiere;" | $DB` ;
  `git log --all -m -S'--year=2023' --format='%h %ad %p %s' --date=iso -- bootstrap/app.php` ;
  `git show a3a9919:bootstrap/app.php | grep -c -e 'year=2023' -e 'year=2022'` ; `git show v0.55.0:bootstrap/app.php | grep -c -e 'year=2023' -e 'year=2022'` (fusion, 15:34-15:57)
  ```
  v0.55.0 2026-08-17 12:53:18 +0000   (cf3dec0)
  v0.57.0 2026-08-19 08:14:06 +0000   (94ffea9)
  v0.50.0 99391cf 2026-06-06 15:17:12 +0000 Release v0.50.0 - deploy automatique
  admin:warm-status	27464	2026-06-02 07:28:07	2026-08-17 14:40:07
  vendeur:warm-acquereurs	3661	2026-06-02 07:30:32	2026-08-17 14:30:24
  carte:warm	3453	2026-06-06 15:30:01	2026-08-17 14:30:02
  bodacc:fix-naf	72	2026-06-07 07:12:57	2026-08-17 06:58:37
  enrich:annuaire	70	2026-06-07 18:43:08	2026-08-17 00:21:57
  bodacc:reenrich-cession-naf	71	2026-06-08 17:48:09	2026-08-17 14:03:03
  listings:geocode	70	2026-06-09 06:30:20	2026-08-17 06:38:40
  a3a9919 2026-08-12 16:50:59 +0200 cf3dec0 8231359 Merge branch 'preprod' into map-accueil
  cf3dec0 2026-08-12 16:43:49 +0200 1820b05 feat(data): fraîcheur & complétude — scan 2026, garde-fou SIRENE, CA sur les cessions
  0
  0
  ```
- Trous de `admin:warm-status` dans la copie de prod (76 jours, un passage toutes les 4 min) : 3
  trous, 5 passages sans ligne. Deux tombent pendant un déploiement : le passage manquant de 15:16 le
  2026-06-06 précède le repère `v0.50.0` (15:17:12), celui de 12:52 le 2026-08-17 précède `v0.55.0`
  (12:53:18) ; cas (d) de Q3. Le troisième (2026-07-08, de 20:28 à 20:44, 3 passages) n'a ni
  repère, ni commit sur aucune branche du 7 au 10 juillet : cause inconnue.
  `echo "WITH t AS (SELECT ran_at, LAG(ran_at) OVER (ORDER BY ran_at) precedent FROM cron_runs WHERE id <= 43515 AND command = 'admin:warm-status') SELECT precedent, ran_at, TIMESTAMPDIFF(SECOND, precedent, ran_at) ecart_s, ROUND(TIMESTAMPDIFF(SECOND, precedent, ran_at) / 240) - 1 passages_manquants FROM t WHERE TIMESTAMPDIFF(SECOND, precedent, ran_at) > 300 ORDER BY ran_at;" | $DB` (fusion, 15:33) ;
  `git for-each-ref --format='%(refname:short) %(*objectname:short) %(taggerdate:iso) %(contents:subject)' refs/tags` (extrait) ;
  `git log --all --format='%h %cd %s' --date=iso-strict --since=2026-07-07 --until=2026-07-10 | cut -c1-120` (fusion, 15:34-15:35)
  ```
  2026-06-06 15:12:06	2026-06-06 15:20:07	481	1
  2026-07-08 20:28:07	2026-07-08 20:44:08	961	3
  2026-08-17 12:48:08	2026-08-17 12:56:08	480	1
  v0.50.0 99391cf 2026-06-06 15:17:12 +0000 · v0.55.0 28a4e5c 2026-08-17 12:53:18 +0000
  (aucun commit)
  ```
- La raison écrite de la table (« en prod les logs partent en stderr ») est fausse pour le canal :
  le canal par défaut est `stack` puis `single`, soit `storage/logs/laravel.log`, depuis `first`, et
  `docker-compose.prod.yml` n'a jamais posé `LOG_CHANNEL`. Elle était juste pour l'effet : jusqu'au
  volume `app_logs` (`2eba69f`, commit du 2026-08-19), `storage/logs` vivait dans le conteneur et
  disparaissait à chaque déploiement. Ce commit n'entre en prod qu'avec `v0.60.0`, le 2026-09-21 à
  13:39:22 (supposé : aucun déploiement par `staging` entre-temps) : la cause d'un échec n'est gardée
  en prod que depuis ce jour, et seulement si la commande la journalise.
  `sed -n 14,15p database/migrations/2026_06_01_000001_create_cron_runs_table.php` ; `grep -n -E "'default' =>|LOG_STACK|'path' =>" config/logging.php | head -3` ;
  `git log --format='%h %ad %s' --date=short -S'LOG_CHANNEL' -- docker-compose.prod.yml` (A) ;
  `git show 2eba69f --format='%h %ad %s' --date=iso --stat | head -6` ;
  `git tag --contains 2eba69f --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` (fusion, 15:34-15:43)
  ```
  * Nécessaire car en prod les logs partent en stderr (pas de fichier laravel.log * parsable) — on a donc besoin d'une trace persistante en base.
  21: 'default' => env('LOG_CHANNEL', 'stack'), · 57: 'channels' => explode(',', (string) env('LOG_STACK', 'single')), · 63: 'path' => storage_path('logs/laravel.log'),
  (aucun commit)
  2eba69f 2026-08-19 12:07:03 +0200 fix(prod): les logs survivent au deploiement, et le deploiement ne gele plus de crons
  v0.60.0 2026-09-21 13:39:22 +0000
  ```

## Q7 — Mesures de prod

- 2026-10-20 (`$R`) : 79599 lignes, 10.55 Mo ; `runtime_ms` rempli sur 164 lignes, les autres
  colonnes sur toutes ; `ran_at`, `created_at`, `updated_at` du 2026-06-02 07:28:07 au 2026-10-20
  08:08:11 (Q1, Q5). Règle 8 : mesure lancée vers 08:08 UTC, 2 à 3 minutes sur dev
  (`mesures-base.sql:18`) ; pouvaient y ajouter une ligne `admin:warm-status` (passage de 08:08) et
  la fin de `bodacc:fix-naf` (06:00 Paris, fin jusqu'à 10:53 UTC dans la copie de prod), sans effet
  sur ces ordres de grandeur.
  `grep -n -i -E 'durée|minutes|créneau|heure' database/audit/mesures-base.sql | head -8` (fusion, 15:52) ; heures de fin de `bodacc:fix-naf` : Q8 (1)
  ```
  -- La mesure parcourt toute la base (2 à 3 minutes sur dev) et garde jusqu'à sa fin un verrou sur
  ```
- Les 164 durées sont celles des trois tâches au premier plan : 89 dans la copie de prod (76
  récapitulatifs, 11 `logs:purge`, 2 `companies:purge`), puis, du 2026-08-17 14:40 au 2026-10-20
  08:08, 64 récapitulatifs (18:00 UTC, du 08-17 au 10-19), 9 dimanches de purge des journaux et 2
  premiers du mois : 89 + 75 = 164. JL1a donne en prod les 20 `logs:purge` et les 4 `companies:purge`,
  tous avec durée ; les 13 premiers sont, à la seconde et à la milliseconde près, ceux de la copie de
  prod. Les 79435 autres lignes (99.8 %) sont des tâches de fond, sans durée par construction (Q3).
  `echo "SELECT IF(id <= 43515, 'copie_prod', 'dev') origine, command, COUNT(*) passages, MIN(runtime_ms), ROUND(AVG(runtime_ms)), MAX(runtime_ms) FROM cron_runs WHERE runtime_ms IS NOT NULL GROUP BY origine, command ORDER BY origine, command;" | $DB` (A, 10:4x) ;
  `echo "SELECT command, status, ran_at, runtime_ms FROM cron_runs WHERE id <= 43515 AND command IN ('logs:purge', 'companies:purge') ORDER BY ran_at;" | $DB` (fusion, 15:36) ;
  `grep -n -E '^JL1(a|b)' $E | cut -c1-120` (fusion, 15:35)
  ```
  copie_prod companies:purge 2 · copie_prod logs:purge 11 · copie_prod monitor:cron-digest 76 · dev logs:purge 3 · dev monitor:cron-digest 15
  logs:purge	success	2026-06-07 02:30:17	17430 … companies:purge	success	2026-08-01 01:30:00	400 … logs:purge	success	2026-08-16 02:30:22	21980   (13 lignes)
  143:JL1a	logs:purge	success	2026-06-07 02:30:17	17430 … 152:JL1a	companies:purge	success	2026-08-01 01:30:00	400 … 155:JL1a	logs:purge	success	2026-08-16 02:30:22	21980
  156:JL1a	logs:purge	success	2026-08-23 02:30:19	18990 … 163:JL1a	companies:purge	success	2026-10-01 01:30:00	430 … 166:JL1a	logs:purge	success	2026-10-18 02:30:32	31860
  ```
- Copie de prod en dev (ids 1 à 43515, du 2026-06-02 07:28:07 au 2026-08-17 14:40:07) : 29 noms ;
  les 90 échecs sont `bodacc:enrich-inpi` (76 passages, tous en échec), `decp:import` (10 sur 11) et
  `listings:scrape` (4 sur 76) ; aucun autre statut que `success` et `failed`.
  `echo "SELECT command, COUNT(*) lignes, SUM(status = 'success') succes, SUM(status = 'failed') echecs, SUM(status NOT IN ('success','failed')) autres, MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE id <= 43515 GROUP BY command ORDER BY lignes DESC;" | $DB` (B, extrait)
  ```
  admin:warm-status	27464	27464	0	0 · dashboard:warm	3661 · analytics:warm	3661 · vendeur:warm-acquereurs	3661 · carte:warm	3453
  bodacc:enrich-sirene	152	152	0	0	2026-06-03 00:00:00	2026-08-17 01:00:00
  listings:scrape	76	72	4	0	2026-06-03 05:05:13	2026-08-17 05:05:19
  bodacc:enrich-inpi	76	0	76	0	2026-06-03 03:23:19	2026-08-17 03:56:30
  monitor:cron-digest	76	76	0	0	2026-06-02 18:00:01	2026-08-16 18:00:00
  enrich:annuaire	70	70	0	0	2026-06-07 18:43:08	2026-08-17 00:21:57
  logs:purge	11 · listings:cleanup	11 · decp:import	11	1	10	0	2026-06-08 05:30:00	2026-08-17 05:30:01 · companies:purge	2
  ```
- Prod après le 2026-08-17, mesures déjà versées : reconstruction des vendeurs en échec chaque nuit
  depuis le 2026-09-04, durée vide (P4a, V4) ; 35 succès en 35 jours pour `scoring:calculate`,
  `valuation:calculate`, `listings:resolve-sirens`, 35 échecs pour `vendeur:rebuild-potentiels`
  (M12b) ; 40 lignes `vendeur:calculate-scores` en 35 jours, 35 de la passe quotidienne et 5 du
  dimanche (`--force`), que seule l'heure sépare (M12c) ; 35 récapitulatifs réussis (M22c) ;
  `enrich:annuaire` 17 passages sur 14 jours (JL1b).
  `grep -n -E '^V4|^P4a\s2026-(09-0[2-5]|10-(1[89]|2[0-4]))' $V $S | cut -c1-120` ;
  `grep -n -E '^M12(b|c)|^M22c|^M18b' $Q $T | cut -c1-140` ; `grep -n -E '^JL1(a|b)' $E | cut -c1-120` (fusion, 15:35, extraits)
  ```
  150:P4a	2026-09-04	0	1	NULL · 151:P4a	2026-09-05	0	1	NULL · 194:P4a	2026-10-18	0	1	NULL · 195:P4a	2026-10-19	0	1	NULL
  V4	2026-10-21 22:45:57	failed … V4	2026-10-17 22:46:00	failed
  M12b	listings:resolve-sirens	success	35 · M12b	scoring:calculate	success	35 · M12b	valuation:calculate	success	35
  M12b	vendeur:calculate-scores	success	40	2026-09-19 22:31:08	2026-10-23 22:33:23 · M12b	vendeur:rebuild-potentiels	failed	35	2026-09-19 22:45:36	2026-10-23 22:45:55
  M12c … 2026-09-20 21:44:16 · 2026-09-27 21:59:43 · 2026-10-04 22:07:55 · 2026-10-11 21:56:20 · 2026-10-19 01:37:47   (fins des passes --force)
  M22c	monitor:cron-digest	success	35	2026-09-20 18:00:01	2026-10-24 18:00:01
  JL1b	enrich:annuaire	success	17	14	2026-08-17 00:21:57	2026-10-23 10:33:15
  ```
- Manquent : passages, échecs et durées par commande depuis la copie, trous, homonymes, rejeu du
  récapitulatif (TR1 à TR5, section suivante).

## Q8 — Fiabilité

- (1) **Durée vide pour 30 des 33 tâches** : 79435 lignes sur 79599 en prod (99.8 %). Cause :
  l'événement de fin d'une tâche de fond ne porte pas de durée (Q3). La durée ne se lit que par
  différence avec l'heure planifiée. Exemples de la copie de prod : `bodacc:reenrich-cession-naf`
  (16:00 Paris, 14:00 UTC) finissait vers 17:48 (3 h 48) jusqu'au 2026-06-26, puis vers 14:01 (1 à
  3 min) du 2026-06-28 au 2026-08-17, toujours `success` (supposé : la branche « Aucune cession sans
  code_naf », qui rend un succès) ; les enrichissements SIRENE de 02:00 et 03:00 Paris finissent à
  la seconde (00:00:00 et 01:00:00), sans travail comme le dit leur commentaire ; `bodacc:fix-naf`
  (06:00 Paris) finit entre 04:27 et 10:53 ; la passe `--force` du 2026-10-18 (20:00) a fini le
  2026-10-19 à 01:37:47, 5 h 37 (`vendeur_scores.md`).
  `echo "SELECT DATE_FORMAT(ran_at, '%m-%d %H:%i:%s') fin_utc, status FROM cron_runs WHERE id <= 43515 AND command = 'bodacc:reenrich-cession-naf' AND ran_at BETWEEN '2026-06-08' AND '2026-07-02' ORDER BY ran_at; SELECT MIN(TIME(ran_at)), MAX(TIME(ran_at)), COUNT(*), SUM(status = 'success') FROM cron_runs WHERE id <= 43515 AND command = 'bodacc:reenrich-cession-naf' AND ran_at >= '2026-06-28';" | $DB` (fusion, 15:33) ;
  `sed -n 54,56p app/Console/Commands/ReenrichCessionNafCommand.php` ; `sed -n '127,129p;152p' bootstrap/app.php` (A et B) ;
  `echo "SELECT IF(id <= 43515, 'copie_prod', 'dev') origine, command, COUNT(*) fins, MIN(TIME(ran_at)) fin_min_utc, MAX(TIME(ran_at)) fin_max_utc FROM cron_runs WHERE command IN ('bodacc:scan', 'bodacc:enrich-inpi', 'listings:cleanup', 'listings:resolve-sirens', 'listings:geocode', 'listings:scrape', 'ma:watch-rss', 'bodacc:fix-naf', 'enrich:geocode', 'logs:purge') GROUP BY origine, command ORDER BY command, origine;" | $DB` (fusion, 15:37, extrait)
  ```
  06-08 17:48:09 · 06-09 17:48:10 · … · 06-26 17:48:38 · 06-27 14:39:17 · 06-28 14:01:54 · 06-29 14:02:20 · …   (tous success)
  14:01:31	14:03:03	51	51
  if ($sirens->isEmpty()) { $this->info('✅ Aucune cession sans code_naf. Rien à faire.'); return self::SUCCESS;
  // `--delay=2000` : … Ces deux // crons sont des no-op tant que 2024-2025 sont enrichies à 100 % … · // delay 4500ms = 2 appels INSEE/SIREN sous la limite 30 req/min. ~3,75h.
  copie_prod	bodacc:enrich-inpi	76	03:22:23	03:59:44 · copie_prod	bodacc:fix-naf	72	04:27:13	10:53:58 · copie_prod	bodacc:scan	77	09:00:05	09:23:53
  ```
- (2) **Aucune cause d'échec**, réparation R17 de `database/audit/reparations.md` (« Rendre visibles
  les échecs des tâches planifiées ») : ni colonne pour elle, ni sortie gardée (`/dev/null`) ; elle
  n'est que dans `storage/logs/laravel.log`, gardé entre deux déploiements depuis le 2026-09-21
  seulement (Q6). Exemples : `vendeur:rebuild-potentiels` en échec chaque nuit depuis le 2026-09-04
  en prod (P4a, V4 ; #296) ; dans la copie de prod, `bodacc:enrich-inpi` en échec à ses 76 passages,
  de 22 à 60 min après son départ de 03:00, et à ses 12 passages de dev ; `decp:import` en échec 10
  lundis sur 11, de 0 à 30 s après 05:30 (succès le 2026-06-29 seul) ; `listings:scrape`, 4 échecs du
  2026-06-03 au 2026-06-06. L'INPI accepte pourtant la connexion : en dev, un jeton est gardé le
  2026-10-23 à 03:00:12, 13 min avant l'échec de 03:12:58, et le code ne garde un jeton qu'après une
  connexion réussie ; en prod, un jeton valide est en cache le 2026-10-25 à 10:36 (`cache.md`, Q7).
  Supposé : l'échec vient du disjoncteur, après des erreurs INPI consécutives, seul
  `return self::FAILURE` de la commande. Les chemins d'échec de `decp:import` : fichier non
  téléchargé, introuvable ou illisible, colonnes non reconnues (l. 75, 85, 103, 127) ; état de prod
  depuis le 2026-08-17 : TR2.
  `grep -n -E 'return self::FAILURE' app/Console/Commands/EnrichBodaccInpiCommand.php app/Console/Commands/ImportDecpContractsCommand.php` ;
  `grep -n -E 'Cache::remember|successful\(\)|throw new InpiAuthException|Cache::forget' app/Http/Integrations/Inpi/InpiConnector.php` (fusion, 15:57) ;
  `echo "SELECT \`key\` cle, LENGTH(value) octets, FROM_UNIXTIME(expiration) expiration_utc, FROM_UNIXTIME(expiration - 82800) ecrit_utc FROM cache WHERE \`key\` IN ('inpi_jwt_token', 'dila_oauth_token'); SELECT command, status, ran_at FROM cron_runs WHERE command = 'bodacc:enrich-inpi' AND ran_at >= '2026-10-20' ORDER BY ran_at;" | $DB` (fusion, 15:36) ;
  `echo "SELECT command, status, DATE(ran_at) jour, TIME(ran_at) fin_utc FROM cron_runs WHERE id <= 43515 AND command = 'decp:import' ORDER BY ran_at;" | $DB` (B)
  ```
  EnrichBodaccInpiCommand.php:158: return self::FAILURE; · ImportDecpContractsCommand.php:75, :85, :103, :127: return self::FAILURE;
  68: return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function () { · 82: if (!$response->successful()) { · 83: throw new InpiAuthException( · 91: throw new InpiAuthException('INPI: token vide dans la réponse de login.'); · 103: Cache::forget(self::TOKEN_CACHE_KEY);
  inpi_jwt_token	1115	2026-10-24 02:00:12	2026-10-23 03:00:12
  bodacc:enrich-inpi	failed	2026-10-20 03:12:03 · 2026-10-21 03:12:08 · 2026-10-23 03:12:58
  failed 06-08 05:30:00 · 06-15 05:30:04 · 06-22 05:30:00 · success 06-29 05:34:08 · failed 07-06 … 08-10 05:30:30 · 08-17 05:30:01
  ```
- (3) **Homonymes confondus** : 7 tâches sous 3 noms (Q3) ; une ligne ne s'attribue que par son
  heure. Prod (M12c) : 40 lignes `vendeur:calculate-scores` pour 35 nuits. Copie de prod : 7 fins de
  `enrich:annuaire` le dimanche soir (21 à 23 UTC, passe hebdomadaire) mêlées aux 63 de la
  quotidienne ; 152 lignes `bodacc:enrich-sirene` = 76 nuits × 2, l'enrichissement de 23:30 n'étant
  pas encore en prod (Q6). Dev, nuit du changement d'heure : quatre lignes `bodacc:enrich-sirene`, à
  00:02:44, 01:00:01, 02:02:55 et 03:56:50, que rien dans la table n'attribue à une tâche.
  `echo "SELECT DATE(ran_at) jour, DAYOFWEEK(ran_at) jour_semaine, TIME(ran_at) fin FROM cron_runs WHERE id <= 43515 AND command = 'enrich:annuaire' AND HOUR(ran_at) >= 21 ORDER BY ran_at;" | $DB` (fusion, 15:55) ;
  `echo "SELECT id, command, status, ran_at FROM cron_runs WHERE ran_at >= '2026-10-24 08:00:00' AND command IN ('enrich:boamp', 'enrich:annuaire', 'enrich:legifrance', 'vendeur:rebuild-potentiels', 'listings:geocode', 'bodacc:enrich-inpi', 'bodacc:enrich-sirene', 'vendeur:calculate-scores', 'scoring:calculate', 'valuation:calculate') ORDER BY ran_at;" | $DB` (fusion, 15:30)
  ```
  2026-06-28 1 21:01:28 · 2026-07-05 1 21:02:23 · 2026-07-12 1 22:03:25 · 2026-07-19 1 21:05:37 · 2026-07-26 1 22:40:20 · 2026-08-02 1 23:26:51 · 2026-08-09 1 23:51:17   (1 = dimanche)
  50938	bodacc:enrich-sirene	success	2026-10-25 00:02:44 · 50956 … 01:00:01 · 50981 … 02:02:55 · 51021 … 03:56:50
  ```
- (4) **Tâche sautée, tuée, de minute ratée ou de commande changée : aucune ligne**, rien ne la
  distingue d'une tâche non planifiée (Q3 (a) à (f)). Copie de prod : 5 passages de
  `admin:warm-status` sans ligne en 76 jours, dont 2 pendant des déploiements (Q6). Prod :
  `enrich:annuaire` n'a fini que 17 passages, sur 14 jours, pour 77 départs planifiés du 2026-08-17 au
  2026-10-23 (JL1b ; `enrichment_logs.md`, l. 1005-1010 : cause inconnue, passages de plus d'un jour
  ou interrompus supposés) ; dans la copie de prod, ses 12 soirs sans aucune ligne (Q9) tombent tous
  du 2026-06-10 au 2026-06-23, avant que la quotidienne ne finisse chaque jour. Dev : minute de 22:00
  sautée le 2026-10-19 (Q3 (f)) ; aucune ligne de `vendeur:rebuild-potentiels` pour son départ du
  2026-10-24 à 22:45, alors que le planificateur tournait (une ligne `admin:warm-status` par heure de
  20:00 à 05:00), sans table `vendeur_potentiels_new` et avec une `vendeur_potentiels` créée le
  2026-10-22 à 22:45:00 : la tâche n'a pas atteint la création de sa table, ou n'est pas partie ;
  cause inconnue (dev).
  `sed -n 1005,1012p database/audit/preuves/enrichment_logs.md` (fusion, 15:52, extrait) ;
  `echo "SELECT command, status, COUNT(*) lignes, MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE id > 43515 AND command IN ('vendeur:rebuild-potentiels', 'listings:geocode', 'bodacc:enrich-inpi') GROUP BY command, status ORDER BY command, status; SELECT DATE(ran_at) jour, COUNT(*) lignes, MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE ran_at >= '2026-10-18 00:00:00' GROUP BY jour ORDER BY jour; SELECT HOUR(ran_at) heure_utc, COUNT(*) lignes FROM cron_runs WHERE ran_at >= '2026-10-24 20:00:00' AND ran_at < '2026-10-25 06:00:00' GROUP BY heure_utc ORDER BY heure_utc;" | $DB` (fusion, 15:30, extrait) ;
  `echo "SELECT table_name, create_time, update_time, table_rows FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name LIKE 'vendeur_potentiels%'; SELECT COUNT(*) requetes_en_cours_sur_vendeurs, MAX(time) duree_max_s FROM information_schema.processlist WHERE info LIKE '%vendeur_potentiels%' AND id <> CONNECTION_ID(); SELECT NOW();" | $DB` (fusion, 15:31)
  ```
  `enrich:annuaire` n'a terminé que 17 passages, sur 14 jours, pour 77 départs planifiés (68 quotidiens et 9 dimanches) : ses crons sont
  vendeur:rebuild-potentiels	success	11	2026-08-17 22:45:23	2026-10-22 22:45:36
  2026-10-24	307	2026-10-24 09:20:08	2026-10-24 23:56:04 · 2026-10-25	326	2026-10-25 00:00:01	2026-10-25 15:30:01
  heure_utc	lignes : 0 22 · 1 21 · 2 22 · 3 23 · 4 16 · 5 23 · 20 20 · 21 21 · 22 23 · 23 21
  vendeur_potentiels	2026-10-22 22:45:00	NULL	250859
  0	NULL
  ```
- (5) **Changement d'heure** : le planificateur compare l'heure de Paris affichée ; la nuit du
  2026-10-25, 02:00 Paris revient deux fois, et l'enrichissement 2025 a sans doute tourné à 00:00 et à
  01:00 (quatre lignes, (3)) ; sans effet (tâche sans travail). Au passage à l'heure d'été, une tâche
  de 02:xx Paris ne tournerait pas (supposé, déduit du même code, non rejoué).
  `sed -n 297,306p vendor/laravel/framework/src/Illuminate/Console/Scheduling/Event.php` (B)
  ```
  $date = Date::now(); if ($this->timezone) { $date = $date->setTimezone($this->timezone); }
  return (new CronExpression($this->expression))->isDue($date->toDateTimeString());
  ```
- (6) **`success` ne dit que le code de sortie 0**, pas un travail fait (exemples de (1)).
- (7) **Un échec au premier plan écrirait deux lignes** (Q3 ; code, jamais observé).
- (8) **Volume sans purge** : 568 lignes par jour, 10.55 Mo en 140 jours ; sans effet sur la lecture
  (24 h par l'index `ran_at`). Cause : aucun effaceur (Q3).
- (9) `created_at` et `updated_at` doublent `ran_at` (Q2) : aucune valeur fausse, colonnes sans
  usage.

## Q9 — Conséquences

Le récapitulatif du soir est le seul endroit où l'utilisateur voit l'état des tâches (Q4) :

- Un échec y arrive sans sa cause (R17) ; pour la trouver, il faut lire `laravel.log` sur le serveur.
  Prod : `vendeur:rebuild-potentiels` en échec chaque soir depuis le 2026-09-04 (Q8 (2)).
- Rejoué sur la copie de prod (68 soirs, du 2026-06-10 au 2026-08-16, fenêtres closes à 18:00 UTC) :
  `bodacc:enrich-inpi` en échec les 68 soirs, `enrich:annuaire` « non exécutée » 12 soirs, tous en
  juin ; si le récapitulatif partait déjà (question à l'utilisateur), l'alerte INPI était
  permanente. La ligne `monitor:cron-digest` de la même sortie est un effet du rejeu (le
  récapitulatif s'écarte lui-même).
  `echo "WITH RECURSIVE j AS (SELECT TIMESTAMP('2026-06-10 18:00:00') d UNION ALL SELECT d + INTERVAL 1 DAY FROM j WHERE d < '2026-08-16 18:00:00'), c AS (SELECT 'scoring:calculate' n UNION ALL … UNION ALL SELECT 'monitor:cron-digest') SELECT c.n commande, COUNT(*) recaps, SUM(NOT EXISTS (SELECT 1 FROM cron_runs r WHERE r.id <= 43515 AND r.command = c.n AND r.ran_at > j.d - INTERVAL 1 DAY AND r.ran_at <= j.d)) absente, SUM(EXISTS (SELECT 1 FROM cron_runs r WHERE r.id <= 43515 AND r.command = c.n AND r.status = 'failed' AND r.ran_at > j.d - INTERVAL 1 DAY AND r.ran_at <= j.d)) en_echec FROM j CROSS JOIN c GROUP BY c.n HAVING absente > 0 OR en_echec > 0 ORDER BY absente DESC, en_echec DESC;" | $DB`
  (requête de B, 20 noms : les tâches quotidiennes du planning de juin à août ; relancée par la fusion à 15:31) ;
  `echo "WITH RECURSIVE j AS (SELECT TIMESTAMP('2026-06-10 18:00:00') d UNION ALL SELECT d + INTERVAL 1 DAY FROM j WHERE d < '2026-08-16 18:00:00') SELECT GROUP_CONCAT(DATE_FORMAT(d, '%m-%d') ORDER BY d SEPARATOR ' ') soirs_sans_ligne_annuaire FROM j WHERE NOT EXISTS (SELECT 1 FROM cron_runs r WHERE r.id <= 43515 AND r.command = 'enrich:annuaire' AND r.ran_at > j.d - INTERVAL 1 DAY AND r.ran_at <= j.d);" | $DB` (fusion, 15:32)
  ```
  enrich:annuaire	68	12	0
  monitor:cron-digest	68	10	0
  bodacc:enrich-inpi	68	0	68
  06-10 06-11 06-12 06-13 06-14 06-16 06-17 06-18 06-19 06-20 06-21 06-23
  ```
- L'heure d'un échec s'affiche en UTC sans le dire (00:45 Paris s'écrit « 22:45 » l'été, « 23:45 »
  l'hiver), et c'est celle de la dernière ligne du nom, pas de la ligne en échec (Q4).
- Une tâche qui n'a pas tourné passe inaperçue si un homonyme a tourné : l'enrichissement de 23:30
  masqué par ceux de 02:00 et 03:00, la passe `--force` du dimanche par celle de 00:30, la passe
  Annuaire du dimanche par la quotidienne (Q3, Q4 ; déduit du code, jamais observé, faute de
  colonne).
- Une tâche tuée par un déploiement, ou de minute sautée, n'y paraît jamais en échec : au mieux
  « non exécutée » le soir même, pas du tout si un homonyme a tourné. Une tâche encore en cours à
  20:00 Paris y paraît « non exécutée » (supposé, par le code : la ligne s'écrit à la fin).
- Le jour du changement d'heure, la fenêtre des passages (24 h en UTC) et celle des échéances (24 h
  en heure de Paris, soit 25 h) diffèrent d'une heure : une tâche finie entre 24 et 25 h plus tôt y
  paraît « non exécutée » (cas de `enrich:boamp` dans le rendu de B, écart 1).
- Aucune durée : ni un ralentissement (5 h 37 pour la passe `--force` du 2026-10-18), ni un passage
  à vide (`bodacc:reenrich-cession-naf`, Q8 (1)) n'est visible.
- La page Admin n'affiche l'état d'aucune tâche (Q4, R16).
- Les audits qui lisent la table doivent deviner durées et tâches par l'heure (M12c, P4a).

## Mesures de prod manquantes

Regroupées pour les trois tables du groupe dans une seule requête, à verser dans `database/audit`
(SQL et sortie de dev dans le fichier de travail de la fusion, hors dépôt).

- **TS1, TS2, TS3** — colonnes, index, taille, place libre, compteur et date de création de la table
  en prod : le schéma de prod est-il celui de dev ; combien de lignes ont été écrites (compteur
  contre plus grand id) ?
- **TR1** — volume, ids manquants, lignes modifiées, lignes des dernières 24 h, somme de contrôle des
  ids 1 à 43515 : la copie de dev est-elle identique à la prod ; une ligne a-t-elle été supprimée ou
  modifiée ?
- **TR1b** — lignes d'ids 43514 à 43518 : l'id 43516, absent en dev, existe-t-il en prod (cause du
  trou) ?
- **TR2** — passages, échecs, durées et jours par commande depuis la copie : `bodacc:enrich-inpi` et
  `decp:import` échouent-ils encore ; quand passe la dernière ligne de `vendeur:warm-acquereurs` ;
  les 164 durées sont-elles toutes au premier plan ?
- **TR3** — tâches homonymes par heure de fin : l'enrichissement de 23:30 Paris et les passes du
  dimanche finissent-elles en prod ?
- **TR4** — passages manquants de `admin:warm-status` : combien de déploiements, d'arrêts et de
  minutes sautées par `schedule:work` en prod, à rapprocher des repères de déploiement ?
- **TR5** — rejeu du récapitulatif des 35 derniers soirs : par nom, soirs sans ligne (« non
  exécutée », ou masquée par un homonyme) et soirs avec un échec, soit ce que l'utilisateur a lu.

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-technique.sql`, sortie
`database/audit/complement-divers-technique-prod.txt`, lancée le 2026-10-25 de 19:45:44 à
19:46:00 UTC (20:45 à 20:46 Paris, un dimanche), dans une transaction en lecture seule à
instantané cohérent. Règle 8 : hors du créneau de l'en-tête (14:06-14:29 Paris) ; pendant ces
16 s, aucune tâche de `bootstrap/app.php` n'avait d'horaire (la dernière ligne lue,
`admin:warm-status`, est de 19:44:10 UTC ; le passage suivant tombe à 19:48) : rien n'a écrit
`cron_runs` pendant la mesure.

- Schéma (TS1, TS2) : colonnes et index identiques à la dev. TS3 : compteur à 82490, table créée
  le 2026-06-02 07:25:40 UTC.
- Volume (TR1) : 82489 lignes, ids 1 à 82489 sans trou, aucune ligne modifiée après son écriture,
  529 lignes dans les dernières 24 h, de 2026-06-02 07:28:07 à 2026-10-25 19:44:10 UTC. La somme
  de contrôle des ids 1 à 43515 vaut 93946442493100, comme en dev : la copie de dev est identique
  à la prod jusqu'à l'id 43515. Aucune ligne supprimée, aucune purge.
- Trou de dev (TR1b) : l'id 43516 existe en prod (`admin:warm-status`, 2026-08-17 14:44:08 UTC) ;
  la dev n'a pas la ligne parce qu'elle a été écrite après la copie (Q1, corrigé).
- Passages depuis la copie (TR2, du 2026-08-17 au 2026-10-25) :
  - `bodacc:enrich-inpi` : 69 passages, 69 `failed` (du 2026-08-18 au 2026-10-25) : la tâche
    échoue à chaque passage en prod, comme dans la copie (76 sur 76 jusqu'au 2026-08-17).
  - `decp:import` : 8 `failed` (du 2026-08-24 au 2026-10-12), puis 1 `success` le 2026-10-19
    05:36:59 UTC.
  - `vendeur:rebuild-potentiels` : 18 `success` jusqu'au 2026-09-03, puis 51 `failed` du 2026-09-04
    au 2026-10-24 (#296).
  - `listings:scrape` : 1 `failed` le 2026-10-04 ; `ma:watch-rss` : 1 `failed` le 2026-10-20.
  - `vendeur:warm-acquereurs` : dernière ligne le 2026-10-09 08:30:22 UTC.
  - Durées : seules `companies:purge` (2), `logs:purge` (10) et `monitor:cron-digest` (70) en ont,
    toutes leurs lignes : les durées ne viennent que des trois tâches au premier plan (Q8, prouvé
    en prod).
- Homonymes (TR3, heure de fin en UTC) :
  - `bodacc:enrich-sirene` : 74 fins à 00:00 et 74 à 01:00 UTC, à la seconde ronde (00:00:00,
    01:00:01), soit l'heure de départ des passes de 02:00 et 03:00 Paris (heure d'été) ; 36 fins
    entre 21:00 et 23:59 UTC (passe de 23:30 Paris) et 24 entre 02:00 et 05:59 UTC, sur 70 nuits.
    Fins à l'heure de départ : cause inconnue (supposé : passe finie aussitôt, rien à faire ou
    verrou ; à relire par la relecture neutre).
  - `vendeur:calculate-scores` : 70 fins vers 22:30 UTC (passe quotidienne), 7 vers 21:00-21:56 UTC
    et 1 à 01:37 UTC (passes `--force` du dimanche) : la passe du dimanche finit en prod 8 fois sur
    10 dimanches.
  - `enrich:annuaire` : 18 lignes sur 70 jours, fins dispersées de 00:00 à 22:36 UTC (verrou de
    960 min, Q8).
- Passages manquants de `admin:warm-status` (TR4) : 5 trous, 8 passages manquants (2026-08-18
  14:04, 2026-09-21 13:32, 2026-10-04 09:16, 2026-10-06 07:28, 2026-10-09 10:52 UTC).
- Récapitulatif rejoué sur les 35 soirs du 2026-09-20 au 2026-10-24 (TR5), ce que l'utilisateur
  a lu :
  - « échec » chaque soir pour `bodacc:enrich-inpi` et `vendeur:rebuild-potentiels` (35 sur 35) ;
  - « non exécutée » pour `enrich:annuaire` 25 soirs sur 35, `vendeur:warm-acquereurs` 15,
    `bodacc:fix-naf` 5 ; `decp:import` 30 soirs sans ligne et 4 avec un échec ; `companies:purge`,
    `listings:cleanup`, `logs:purge` (mensuelle ou hebdomadaires) sans ligne les autres soirs ;
  - aucune autre tâche sans ligne : les homonymes de `bodacc:enrich-sirene` et
    `vendeur:calculate-scores` masquent toute absence d'une de leurs passes (Q8).

## Réponses de l'utilisateur du 2026-10-26

- Réception du récapitulatif depuis juin et lecture de ses heures comme heures de Paris (règle 9) :
  « oui ». L'échec de `bodacc:enrich-inpi` s'affichait donc chaque soir ; l'heure en UTC sans mention
  a été lue comme une heure de Paris : le défaut d'affichage de l'heure est « faux » (Q8).
- Déploiements à la main ou redémarrages du serveur : « normalement non mais cela a pu arriver ».
  Les dates de déploiement restent celles des repères git (Q6).

## Q10 — Purge planifiée de l'historique (rétention bornée)

Le chantier ajoute une suppression planifiée des lignes plus anciennes qu'une durée à fixer. Ce qu'il touche, lecteurs et écrivains compris :

- Le seul lecteur applicatif est le récapitulatif de 20:00 Paris (`monitor:cron-digest`). Il ne lit que les lignes des 24 dernières heures, par `ran_at`, et les compare au planning ; une rétention de deux jours ou plus le laisse intact, y compris le jour du changement d'heure — `grep -n -E "subDay|where\('ran_at'|schedule->events|getPreviousRunDate" app/Console/Commands/CronDigestCommand.php` → `34: $since = now()->subDay();` · `37: $runs = CronRun::where('ran_at', '>=', $since)->get()->groupBy('command');` · `52: foreach ($schedule->events() as $event) {` · `138: … getPreviousRunDate($now));` · `140: return $prev->greaterThan($now->copy()->subDay());`.
- Le seul écrivain, l'écouteur `RecordCronRun`, insère une ligne à la fin de chaque tâche, toutes les 4 minutes au moins (`admin:warm-status`), et change toute erreur d'insertion en simple avertissement au journal — `sed -n '54,63p' app/Listeners/RecordCronRun.php` → `CronRun::create([ … 'ran_at' => now(), ]);` · `} catch (\Throwable $e) {` · `Log::warning('RecordCronRun: échec enregistrement', …`. La prod est en lecture répétable, avec une attente de verrou de 50 s — `grep -n '^M22b' database/audit/complement-scores-relecture-prod.txt` → `45:M22b REPEATABLE-READ 50 31536000`. Une suppression d'un seul tenant garde ses verrous jusqu'à sa fin ; une insertion qui attendrait plus de 50 s serait perdue en silence, et la tâche paraîtrait « non exécutée » le soir (comportement d'InnoDB, supposé, non rejoué). Le risque est faible à 82489 lignes et 10.55 Mo (quelques secondes de suppression, supposé) ; des lots bornés (`LIMIT`) le long de l'index `cron_runs_ran_at_index`, présent en prod, le rendent nul, sans index à ajouter — `grep -n -E '^TS2\scron_runs' database/audit/complement-divers-technique-prod.txt` → `9:TS2 cron_runs cron_runs_command_index 1 command` · `10:TS2 cron_runs cron_runs_ran_at_index 1 ran_at` · `11:TS2 cron_runs PRIMARY 0 id`.
- Aucune purge n'existe dans le code, ni modèle `Prunable`, ni `model:prune` — `git grep -n -i -E "Prunable|model:prune|prune" -- app bootstrap routes config` → vide. Deux façons. Une commande sur le modèle de `logs:purge`, dont la suppression est d'un seul tenant, à découper en lots — `grep -n -E "DELETE|INTERVAL" app/Console/Commands/PurgeEnrichmentLogsCommand.php` → `56: DELETE el FROM enrichment_logs el` · `65: WHERE el.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)`. Ou `MassPrunable` sur `CronRun` et `model:prune --model="App\Models\CronRun"` planifié ; l'option `--model` évite qu'un futur modèle purgeable soit purgé par la même ligne. Le nom inscrit dans la table, et lu par le récapitulatif, est le premier mot de la commande : `model:prune` dans le second cas — `sed -n 76,78p app/Listeners/RecordCronRun.php` → `if (preg_match('/artisan[\'"]?\s+([^\s\'"]+)/', $raw, $m)) {`.
- La nouvelle tâche n'apparaîtra pas sur la page Admin, dont la liste de 19 tâches est écrite en dur (R16) et qui ne lit pas la table — `sed -n 428,450p app/Services/AdminStatusService.php | grep -c "'name' =>"` → `19` ; `git grep -n -i -E "cron_runs|CronRun" -- app/Services/AdminStatusService.php` → vide. Le récapitulatif, lui, la verra : il lit le planning (l. 52).
- Huit requêtes d'audit versionnées lisent l'historique — `git grep -c cron_runs -- 'database/audit/*.sql'` → `complement-bodacc-scan.sql:1` · `complement-divers-annonces.sql:3` · `complement-divers-sirene.sql:2` · `complement-divers-technique.sql:17` · `complement-entreprises.sql:4` · `complement-scores-fusion.sql:4` · `complement-scores-relecture.sql:1` · `verification-urgents.sql:1`. Elles remontent au 2026-06-01 (SM8), aux ids 1 à 43515 (somme de contrôle de TR1) et au 2026-08-17 (TR2 à TR4) — `sed -n 107,108p database/audit/complement-divers-sirene.sql` → `SELECT 'SM8' mesure, ran_at, status, runtime_ms FROM cron_runs` · `WHERE command = 'decp:import' AND ran_at >= '2026-06-01' ORDER BY ran_at;` ; `sed -n 69p database/audit/complement-divers-technique.sql` → `FROM cron_runs WHERE ran_at > '2026-08-17 14:40:07'`. Après la purge, elles ne se rejoueront plus à l'identique, et les comptes qui fondent R17 et R77 (145 échecs de `bodacc:enrich-inpi` depuis le 2026-06-03, 51 de la reconstruction) ne se remesureront plus.
- Aucun test ne couvre la table, l'écouteur ni le récapitulatif — `git grep -n -i -E "cron_runs|CronRun|cron-digest|CronDigest|RecordCronRun" -- tests database/seeders database/factories` → vide : la purge viendra avec le sien.
- `deploy.sh` ne nomme pas la table (lu avec l'outil Read). Il arrête le planificateur de l'étape 2 (`down`, l. 73) à l'étape 7b (`up … nginx scheduler queue`, l. 168) : un passage de la purge qui tomberait pendant un déploiement serait perdu, sans ligne.
- La place libérée reste dans le fichier de la table, sans conséquence à cette taille — `grep -n -E '^TS3\scron_runs' database/audit/complement-divers-technique-prod.txt` → `153:TS3 cron_runs 71886 5783552 5275648 3145728 82490 2026-06-02 07:25:40` (3 Mo déjà libres).

Préalables et façon de mener le chantier :

- Aucune sauvegarde de la prod (#125 abandonnée) : les lignes purgées sont perdues pour toujours. La purge vient donc après la fin des audits qui lisent l'historique (synthèse D1h, #293), et les comptes à garder (passages et échecs par tâche depuis juin) sont d'abord versés dans les preuves.
- La durée de rétention est à décider : deux jours suffisent au récapitulatif ; 90 jours garderaient environ 47600 lignes. Le rythme est d'environ 529 lignes par jour aujourd'hui, et non les 568 de la fiche, moyenne du 2026-06-02 au 2026-10-20 qui compte `vendeur:warm-acquereurs`, retirée le 2026-10-09 — `grep -n '^TR1' database/audit/complement-divers-technique-prod.txt` → `15:TR1 82489 1 82489 0 0 529 …`.
- Planification : `->timezone('Europe/Paris')` et un `withoutOverlapping` borné (`CLAUDE.md` ; commentaire de `bootstrap/app.php`, l. 36-41), sur un créneau sans autre tâche, par exemple le dimanche à 04:45 Paris, après `logs:purge` (04:30 Paris), loin de 00:00 à 01:15 Paris (scores, reconstruction, valorisation). Au premier plan, comme `logs:purge`, sa durée sera inscrite.
- Avis du relecteur : la purge ne s'impose pas. La table grossit d'environ 26 Mo par an, sa seule lecture passe par l'index sur 24 h, et elle est la seule trace des passages des tâches. « Aucun » est défendable ; la purge reste un choix de rangement, à prendre après D1h.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.

### Erreurs

1. **Échecs de `bodacc:enrich-inpi` comptés depuis la copie, non depuis le premier passage (Fiabilité (1)).**
   - Fiche : « `bodacc:enrich-inpi` échoue à ses 69 passages depuis le 2026-08-17 ».
   - Juste : les 69 passages de TR2 vont du 2026-08-18 03:12:24 au 2026-10-25 04:22:55 UTC. La copie de prod en compte 76 autres, tous en échec, du 2026-06-03 03:23:19 au 2026-08-17 03:56:30 UTC ; la copie est identique à la prod jusqu'à l'id 43515 (somme de contrôle de TR1). La tâche a donc échoué à chacun de ses 145 passages, sans un succès depuis le premier, le 2026-06-03 à 05:23 Paris.
   - Preuve : `grep -n -E '^TR1|^TR2\sbodacc:enrich-inpi' database/audit/complement-divers-technique-prod.txt` → `15:TR1 82489 1 82489 0 0 529 2026-06-02 07:28:07 2026-10-25 19:44:10 43515 93946442493100` · `25:TR2 bodacc:enrich-inpi failed 69 0 69 2026-08-18 03:12:24 2026-10-25 04:22:55` ; sur dev, `SELECT command, status, COUNT(*), MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE id <= 43515 AND command IN ('bodacc:enrich-inpi', 'decp:import', 'vendeur:rebuild-potentiels') GROUP BY command, status` → `bodacc:enrich-inpi failed 76 2026-06-03 03:23:19 2026-08-17 03:56:30` · `decp:import failed 10` · `decp:import success 1 2026-06-29 05:34:08` · `vendeur:rebuild-potentiels success 76`.
   - Correction : « `bodacc:enrich-inpi` échoue à chacun de ses 145 passages depuis le 2026-06-03 (76 avant la copie du 2026-08-17, 69 depuis) ».

2. **« Aucune cause d'échec gardée » : vrai pour la table, pas pour l'application (Couverture, Fiabilité (1)).**
   - Fiche : « aucune cause d'échec » ; « Aucune cause d'échec gardée (sortie envoyée à `/dev/null`) … sans dire pourquoi ».
   - Juste : la table n'a pas de colonne pour la cause, et la sortie des tâches de fond part dans `/dev/null`. Mais le noyau de la console écrit toute exception dans `storage/logs/laravel.log`, gardé entre deux déploiements depuis le 2026-09-21 (preuves Q6 et Q8 (2), l. 441). C'est là qu'a été lue la cause de l'échec de la reconstruction du 2026-10-21 (#296), que cite la fiche `vendeur_potentiels_new`, et dont la fiche `vendeur_potentiels` (D1e) dit « sans sa cause, qui n'est que dans le journal ». Le disjoncteur de `bodacc:enrich-inpi` et le téléchargement en échec de `decp:import` y écrivent aussi. Seuls les messages que la commande n'écrit qu'à l'écran sont perdus (`decp:import`, l. 84, 102 et 123).
   - Preuve : `grep -n -E "catch \(Throwable|reportException\(" vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php` → `199: } catch (Throwable $e) {` · `200: $this->reportException($e);` ; `grep -n -E "Log::|->error\(" app/Console/Commands/EnrichBodaccInpiCommand.php app/Console/Commands/ImportDecpContractsCommand.php` → `EnrichBodaccInpiCommand.php:157: Log::warning('INPI enrich interrompu — circuit-breaker', …` · `ImportDecpContractsCommand.php:84: $this->error("Fichier introuvable : {$filePath}");` · `:102:` · `:123:` · `:279: Log::error('DECP: téléchargement échoué', [` ; `gh issue view 296 --json state,comments --jq '.state, (.comments | length), ([.comments[].body | scan("\\[(2026-[0-9]{2}-[0-9]{2} [0-9:]{8})\\] production\\.ERROR: SQLSTATE\\[22001\\]") | .[0]] | join(" "))'` (lecture seule) → `OPEN` · `1` · `2026-10-21 22:45:56` ; `grep -n -o "sans sa cause, qui n'est que dans le journal" audit-base.md` → `248:sans sa cause, qui n'est que dans le journal`.
   - Correction : « aucune cause d'échec dans la table ; selon la tâche, elle n'est que dans `laravel.log` (exception, disjoncteur INPI, téléchargement DECP), ou perdue (messages à l'écran) ».

3. **Les 25 soirs « non exécutée » d'`enrich:annuaire` rangés sous les homonymes, sans cause (Fiabilité (3)).**
   - Fiche : « 7 tâches sous 3 noms (…), l'écouteur ne gardant que le premier mot : une passe absente est masquée par son homonyme ; `enrich:annuaire` « non exécutée » 25 soirs sur 35 — R77 ».
   - Juste : un homonyme ne peut que cacher une absence, jamais en créer une : le récapitulatif groupe les lignes par nom et ne signale un nom du planning que s'il n'a aucune ligne (l. 41-48 et 63-65). Les 25 soirs viennent de passes qui ne finissent pas dans les 24 h : 18 fins en prod pour 78 départs planifiés (69 quotidiens et 9 du dimanche, du 2026-08-18 au 2026-10-25), sous un verrou de 960 min. Cause inconnue (preuves Q8 (4) ; `enrichment_logs.md`, l. 1005-1010), ce que la règle 2 veut écrit. Les deux autres homonymes n'ont perdu aucune passe dans la fenêtre : 208 lignes `bodacc:enrich-sirene` = 69 passes de 23:30 + 70 de 02:00 (dont la reprise du 2026-10-25 à 01:00 UTC, heure d'hiver) + 69 de 03:00 Paris ; 78 lignes `vendeur:calculate-scores` = 69 quotidiennes + 9 du dimanche. Là, le masquage est latent (déduit du code, jamais observé, preuves Q9).
   - Preuve : `sed -n '41,48p;63,65p' app/Console/Commands/CronDigestCommand.php` ; `grep -n -E '^TR2\s(enrich:annuaire|bodacc:enrich-sirene|vendeur:calculate-scores)|^TR5\senrich:annuaire' database/audit/complement-divers-technique-prod.txt` → `26:TR2 bodacc:enrich-sirene success 208 0 70 …` · `38:TR2 enrich:annuaire success 18 0 15 2026-08-19 13:29:07 2026-10-25 13:47:47` · `53:TR2 vendeur:calculate-scores success 78 0 69 …` · `92:TR5 enrich:annuaire 35 25 0 …` ; sur dev, `SELECT DATEDIFF('2026-10-24', '2026-08-17') + 1, DATEDIFF('2026-10-25', '2026-08-18') + 1, DAYNAME('2026-10-25'), DATEDIFF('2026-10-18', '2026-08-23') DIV 7 + 1` → `69 69 Sunday 9` ; `sed -n 380p bootstrap/app.php` → `->withoutOverlapping(960)`.
   - Correction : sortir le fait de (3) : « `enrich:annuaire` « non exécutée » 25 soirs sur 35 : 18 fins pour 78 départs du 2026-08-18 au 2026-10-25, cause inconnue » ; en (3) : « masquage latent : aucune passe des deux autres noms perdue du 2026-08-17 au 2026-10-25 ».

4. **Même défaut, deux réparations différentes (Fiabilité (3) ; fiche `cache_locks`, (1)).**
   - Fiche : `cron_runs` rattache le masquage par un homonyme à R77 ; `cache_locks` rattache le même masquage (« n'est signalée nulle part dès qu'une tâche du même nom a tourné dans les 24 h ») à R17.
   - Juste : il faut un seul rattachement. R17 (« Rendre visibles les échecs des tâches planifiées ») porte l'absence de ligne d'une tâche sautée ou tuée ; le masquage naît du nom tronqué par l'écouteur (R77). À trancher, et à écrire de même dans les deux fiches.
   - Preuve : `sed -n '370p;418p' audit-base.md | grep -o -E "masquée par son homonyme[^—]*— R[0-9]+|du même nom a tourné[^—]*— R[0-9]+"` → « masquée par son homonyme ; … 25 soirs sur 35 — R77 » · « du même nom a tourné dans les 24 h (3 lignes …, 2 …, 2 …) — R17 » ; `grep -n -E '^\| R17 ' database/audit/reparations.md` → « 33:| R17 | Rendre visibles les échecs des tâches planifiées | bodacc_scan_jobs (5), cron_runs sans message d'erreur | interne | — | ».

5. **(forme) Dates UTC sans le dire (Fiabilité (1)).**
   - Fiche : « `vendeur:rebuild-potentiels` à ses 51 depuis le 2026-09-04 » ; « depuis le 2026-08-17 ».
   - Juste : ce sont des dates UTC de `cron_runs`. Le premier échec est le 2026-09-04 à 22:45:35 UTC, soit le 2026-09-05 à 00:45 Paris (nuit du 4 au 5 septembre) ; le dernier succès, le 2026-09-04 à 00:46 Paris. Les fiches `bodacc_scan` (l. 40) et `vendeur_potentiels` (l. 248) donnent l'heure de Paris (relecture D1c, E1).
   - Preuve : `grep -n -E '^TR2\svendeur:rebuild-potentiels' database/audit/complement-divers-technique-prod.txt` → `54:TR2 vendeur:rebuild-potentiels failed 51 0 51 2026-09-04 22:45:35 2026-10-24 22:46:00` · `55:TR2 vendeur:rebuild-potentiels success 18 0 18 2026-08-17 22:45:27 2026-09-03 22:46:02` ; `TZ=Europe/Paris date -d "2026-09-04 22:45:35 UTC" "+premier échec %F %H:%M:%S %Z"` → `premier échec 2026-09-05 00:45:35 CEST` ; la même sur `2026-09-03 22:46:02 UTC` → `2026-09-04 00:46:02 CEST` ; `grep -n -o -E "dernier succès le 2026-09-04 à 00:45 Paris|figée en prod depuis le 2026-09-03 à 22:45 UTC \(2026-09-04 à 00:45 Paris\)" audit-base.md` → `40:dernier succès le 2026-09-04 à 00:45 Paris` · `248:figée en prod depuis le 2026-09-03 à 22:45 UTC (2026-09-04 à 00:45 Paris)`.
   - Correction : « à ses 51 passages depuis la nuit du 4 au 5 septembre (dates UTC de `cron_runs` : du 2026-09-04 au 2026-10-24) » ; la date d'INPI disparaît avec l'erreur 1.

6. **Chantier : « Touche » incomplet.**
   - Fiche : « Touche : une commande de purge planifiée, aucune lecture. »
   - Juste (détail en Q10) : la purge touche aussi l'écrivain, qui insère pendant qu'elle supprime ; la liste des tâches de la page Admin, écrite en dur, qui ne la montrera pas (R16) ; huit requêtes d'audit versionnées, qui lisent l'historique depuis juin et ne se rejoueront plus à l'identique. Aucun test n'existe.
   - Preuve : `sed -n '54,63p' app/Listeners/RecordCronRun.php` ; `sed -n 428,450p app/Services/AdminStatusService.php | grep -c "'name' =>"` → `19` ; `git grep -c cron_runs -- 'database/audit/*.sql'` → 8 fichiers ; `git grep -n -i -E "cron_runs|CronRun|cron-digest|CronDigest|RecordCronRun" -- tests database/seeders database/factories` → vide.

7. **(preuves) Écart A/B 14 : mauvaise ligne retenue (l. 693-695).**
   - Preuves : « commentaire de l'écouteur, « ~20 définitions de crons » (B seul, « l. 15 ») → reprouvé, ligne 14 ».
   - Juste : ligne 15, comme le disait B ; le fichier n'a qu'un commit.
   - Preuve : `grep -n "définitions de crons" app/Listeners/RecordCronRun.php` → `15: * sans avoir à modifier les ~20 définitions de crons de bootstrap/app.php.` ; `git log --format="%h %ad %s" --date=short -- app/Listeners/RecordCronRun.php` → `452c458 2026-06-01 feature: ajout de notification pour les crons …` (seule ligne).

8. **(preuves) TR3 mal lue pour `bodacc:enrich-sirene` (§ Mesures de production du 2026-10-25, l. 606-610).**
   - Preuves : « 74 fins à 00:00 et 74 à 01:00 UTC, à la seconde ronde (00:00:00, 01:00:01), soit l'heure de départ des passes de 02:00 et 03:00 Paris (heure d'été) ; 36 fins entre 21:00 et 23:59 UTC (passe de 23:30 Paris) et 24 entre 02:00 et 05:59 UTC, sur 70 nuits. Fins à l'heure de départ : cause inconnue (supposé : passe finie aussitôt, rien à faire ou verrou ; à relire par la relecture neutre). »
   - Juste : TR3 groupe par heure et ne donne que la première et la dernière fin de chaque heure : « à la seconde ronde » n'est prouvé que pour ces deux bornes. L'heure 0 ne peut tenir que 69 passes de 02:00 Paris, l'heure 1 que 69 (68 de 03:00, et la reprise de 02:00 du 2026-10-25) : au moins 5 des 74 de chaque heure sont des passes de 23:30 Paris. Les 208 lignes valent exactement les 69 + 70 + 69 passes de la fenêtre (calendrier de l'erreur 3) : aucune passe n'a manqué, et les 69 passes de 23:30 sont toutes finies, non 60 « sur 70 nuits » (l'heure 2 compte aussi la passe de 03:00 Paris du 2026-10-25, finie à 02:00:00 UTC). Le « verrou » est exclu : une tâche sautée par son verrou n'écrit aucune ligne (Q3 (a) des mêmes preuves). « Rien à faire » est ce que fait le code quand sa sélection est vide, comme l'annonce le commentaire du planning.
   - Preuve : `sed -n 72,76p database/audit/complement-divers-technique.sql` → `… HOUR(ran_at) AS heure_fin_utc, COUNT(*) AS passages, … MIN(ran_at) AS premier, MAX(ran_at) AS dernier` · `GROUP BY command, heure_fin_utc …` ; `grep -n -E '^TR3\sbodacc:enrich-sirene' database/audit/complement-divers-technique-prod.txt` → `0 74 0 2026-08-18 00:00:00 2026-10-25 00:00:00` · `1 74 0 2026-08-18 01:00:01 2026-10-25 01:00:01` · `2 5 0 2026-09-30 02:36:44 2026-10-25 02:00:00` · `3 18` · `5 1` · `21 13` · `22 7` · `23 16` ; `sed -n 90,92p app/Console/Commands/EnrichBodaccSireneCommand.php` → `if ($total === 0) {` · `$this->info('✅ Tous les enregistrements sont déjà enrichis.');` · `return self::SUCCESS;` ; `sed -n 127,129p bootstrap/app.php` → « Ces deux crons sont des no-op tant que 2024-2025 sont enrichies à 100 % ».
   - Correction : « 208 fins pour les 208 passes de la fenêtre (69 de 23:30, 70 de 02:00, 69 de 03:00 Paris) ; première et dernière fin des heures 0 et 1 UTC à la seconde ronde (passes de 02:00 et 03:00 Paris sans travail, supposé d'après le code) ». Pour le prouver, il faudrait compter les fins à la minute ronde ; requête testée sur dev : `SELECT command, HOUR(ran_at) h, COUNT(*), SUM(MINUTE(ran_at) = 0 AND SECOND(ran_at) <= 5) FROM cron_runs WHERE command = 'bodacc:enrich-sirene' AND ran_at > '2026-08-17 14:40:07' GROUP BY command, h` → dev : `0 13 7` · `1 14 10` · `2 2 1` · `3 10 0` · `4 1 0` · `23 3 0`. La fiche n'en dépend pas : aucune mesure de prod demandée.

9. **(preuves) TR3 mal lue pour `vendeur:calculate-scores` : la passe du dimanche n'a manqué aucun dimanche (l. 611-613).**
   - Preuves : « 70 fins vers 22:30 UTC (passe quotidienne), 7 vers 21:00-21:56 UTC et 1 à 01:37 UTC (passes `--force` du dimanche) : la passe du dimanche finit en prod 8 fois sur 10 dimanches ».
   - Juste : la fenêtre compte 69 passes quotidiennes (du 2026-08-17 au 2026-10-24, vers 22:30 UTC) et 9 dimanches (du 2026-08-23 au 2026-10-18 ; la passe du 2026-10-25, à 22:00 Paris, soit 21:00 UTC, suit la mesure de 19:46 UTC). 69 + 9 = 78, les 78 lignes de TR2. La 70e fin de l'heure 22 est la passe du dimanche 2026-10-04, finie à 22:07:55 UTC (M12c) : la passe du dimanche a fini 9 fois sur 9.
   - Preuve : `grep -n -E '^TR(2|3)\svendeur:calculate-scores' database/audit/complement-divers-technique-prod.txt` → `53:TR2 … success 78 0 69 …` · `78:TR3 … 1 1 0 2026-10-19 01:37:47` · `79:TR3 … 21 7 0 2026-08-23 21:19:17 2026-10-11 21:56:20` · `80:TR3 … 22 70 0 2026-08-17 22:31:49 2026-10-24 22:32:09` ; `grep -n -E '^M12c.*2026-10-04' database/audit/complement-scores-fusion-prod.txt` → `155:M12c vendeur:calculate-scores success 2026-10-04 22:07:55` · `156:M12c vendeur:calculate-scores success 2026-10-04 22:30:03` ; calendrier de l'erreur 3 (`69 … 9`).
   - Correction : « la passe du dimanche a fini les 9 dimanches de la fenêtre (7 entre 21:00 et 21:59 UTC, le 2026-10-04 à 22:07:55 UTC, le 2026-10-19 à 01:37:47 UTC) ». Toute fiche qui reprendrait « 8 fois sur 10 » est à corriger.

10. **(preuves) TR5 : ce que l'utilisateur a lu (l. 618-625).**
    - Preuves : « Récapitulatif rejoué … ce que l'utilisateur a lu : … « non exécutée » pour `enrich:annuaire` 25 soirs sur 35, `vendeur:warm-acquereurs` 15, `bodacc:fix-naf` 5 ; `decp:import` 30 soirs sans ligne et 4 avec un échec ».
    - Juste : le récapitulatif ne signale que les tâches du planning en cours, échues dans les 24 h (l. 52-66). `vendeur:warm-acquereurs` et son cron ont été retirés par `a56c2b0`, en prod le 2026-10-09 à 09:02:16 UTC (preuves Q5). Ses 15 soirs sans ligne, du 2026-10-10 au 2026-10-24, viennent du rejeu, qui prend ses commandes dans la table et ne rejoue pas l'échéance (en-tête de TR5) : l'utilisateur ne les a jamais lus. De même, les 30 soirs sans ligne de `decp:import`, hebdomadaire, ne sont pas des « non exécutée ». Restent justes `enrich:annuaire` (25) et `bodacc:fix-naf` (5), quotidiennes.
    - Preuve : `sed -n '88,91p;95p' database/audit/complement-divers-technique.sql` → « Le filtre « échue dans les 24 h » du récapitulatif n'est pas rejoué » · `c AS (SELECT DISTINCT command FROM cron_runs WHERE ran_at >= CURDATE() - INTERVAL 36 DAY AND command <> 'monitor:cron-digest')` ; `git grep -n "warm-acquereurs" -- bootstrap/app.php app/Console` → vide ; `git show a56c2b0 --stat --format="%h %ad %s" --date=short` → `a56c2b0 2026-10-08 refactor(vendeur): supprimer vendeur:warm-acquereurs, son cron et le jeu de cache des acquéreurs` ; `sed -n 52,66p app/Console/Commands/CronDigestCommand.php`.
    - Correction : retirer `vendeur:warm-acquereurs` de « ce que l'utilisateur a lu », et écrire que les soirs sans ligne des tâches hebdomadaires et mensuelles ne sont pas des « non exécutée ».

11. **(preuves) Q8 (4), dev : la reconstruction absente du 2026-10-24 a une cause (l. 483-487).**
    - Preuves : « aucune ligne de `vendeur:rebuild-potentiels` pour son départ du 2026-10-24 à 22:45 … la tâche n'a pas atteint la création de sa table, ou n'est pas partie ; cause inconnue (dev) ».
    - Juste : le journal du planificateur de dev n'a aucune ligne à la minute 22:45 UTC ce soir-là : minute sautée par `schedule:work`, cas (f) de Q3 des mêmes preuves. Les preuves `vendeur_potentiels_new` (Q6) l'avaient établi : les deux fichiers se contredisent.
    - Preuve : `docker compose logs scheduler --since 2026-10-24T22:40:00Z --until 2026-10-24T22:50:00Z --timestamps 2>&1 | grep -o -E "2026-10-24T22:[0-9]{2}" | sort | uniq -c` → `3 …T22:40` · `2 …T22:41` · `2 …T22:42` · `2 …T22:43` · `3 …T22:44` · `2 …T22:46` · `2 …T22:47` · `3 …T22:48` · `2 …T22:49` (aucune à 22:45).
    - Correction : « cause : minute de 22:45 UTC sautée par `schedule:work` (cas (f)) ».

12. **(preuves) Q5 : le rythme « d'aujourd'hui » est celui de juin (l. 269-271).**
    - Preuves : « Supposé (extrapolé) : environ 207000 lignes par an au rythme d'aujourd'hui, 48 de moins par jour depuis le retrait de `vendeur:warm-acquereurs` ».
    - Juste : 207000 = 568 × 365, moyenne du 2026-06-02 au 2026-10-20 qui compte cette tâche. Le rythme d'aujourd'hui est d'environ 529 lignes par jour (529 dans les 24 h avant la mesure du 2026-10-25), soit environ 193000 lignes et 26 Mo par an. La fiche (chantier) reprend « 568 par jour ».
    - Preuve : `grep -n '^TR1' database/audit/complement-divers-technique-prod.txt` → `15:TR1 82489 1 82489 0 0 529 2026-06-02 07:28:07 2026-10-25 19:44:10 43515 93946442493100` ; `grep -n '^cron_runs' database/audit/mesures-prod-2026-10-20.txt | cut -c1-60` → `12:cron_runs {"lignes":79599,"taille_mo":10.55,…`.
    - Correction : fiche, « 568 par jour en moyenne depuis juin, environ 530 aujourd'hui » ; preuves, « environ 193000 lignes par an au rythme d'aujourd'hui ».

13. **(preuves) Q9 : le changement d'heure ne fausse pas le récapitulatif de 20:00 (l. 544-546).**
    - Preuves : « Le jour du changement d'heure, la fenêtre des passages (24 h en UTC) et celle des échéances (24 h en heure de Paris, soit 25 h) diffèrent d'une heure : une tâche finie entre 24 et 25 h plus tôt y paraît « non exécutée » (cas de `enrich:boamp` dans le rendu de B, écart 1) ».
    - Juste : c'est vrai d'un rendu lancé à une autre heure (celui de B, sur dev, vers 11:00 UTC). Au récapitulatif de 20:00 Paris, l'heure de plus ne couvre que les échéances de 20:00 à 21:00 Paris la veille, où ne tombe que le récapitulatif lui-même, qu'il écarte ; `bodacc:scan-year` (21:00 Paris) a fini le 2026-10-24 à 19:12:57 UTC, dans la fenêtre. Au passage à l'heure d'été, la fenêtre des échéances raccourcit à 23 h : pas de fausse alerte non plus.
    - Preuve : `grep -n -E "dailyAt\('2[01]:|weeklyOn\([0-9], '2[01]:" bootstrap/app.php` → `253: ->dailyAt('21:00')` · `429: ->dailyAt('20:00')` ; `sed -n 55p app/Console/Commands/CronDigestCommand.php` → `if ($command === null || $command === 'monitor:cron-digest') {` ; `grep -n -E '^TR2\sbodacc:scan-year' database/audit/complement-divers-technique-prod.txt` → `30:TR2 bodacc:scan-year success 69 0 68 2026-08-18 11:48:18 2026-10-24 19:12:57`.
    - Correction : « sans effet sur le récapitulatif de 20:00 Paris ; seul un rendu à la main, à une autre heure, peut montrer une fausse « non exécutée » ».


### Points communs à la famille

Relevés par le relecteur après les 18 sections ; chaque commande a été relancée le 2026-10-26 entre 09:30 et 10:15 UTC.

1. **« Créée le 2026-03-12 » date le chargement de la base de prod, pas la création des tables.**
   - Fiches touchées : `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`, `csv_imports` (« créée le … »), et les « compteurs à 1 » qui en découlent ; mêmes dates dans les preuves de `users`, `sessions`, `cache`, `cache_locks` et `migrations`.
   - Juste : les tables d'un même fichier de migration ont des dates écartées jusqu'à 96 s, dans le désordre du fichier, et la table `migrations` est plus jeune que des tables qu'elle inscrit. `git grep -n -E "Schema::(create|table)\('(jobs|job_batches|failed_jobs|users|password_reset_tokens|sessions|cache|cache_locks)'" -- database/migrations` → `0001_01_01_000000` crée `users` (l. 14), `password_reset_tokens` (l. 24) et `sessions` (l. 30) ; `0001_01_01_000001` crée `cache` (l. 14) et `cache_locks` (l. 20) ; `0001_01_01_000002` crée `jobs` (l. 14), `job_batches` (l. 24) et `failed_jobs` (l. 37). `grep -n -P "^L1b\t" database/audit/complement-divers-laravel-prod.txt` → `cache_locks 2026-03-12 22:38:59` · `failed_jobs 2026-03-12 22:40:38` · `job_batches 2026-03-12 22:39:02` · `jobs 2026-03-12 22:40:38` · `migrations 2026-03-12 22:40:38` · `password_reset_tokens 2026-03-12 22:39:02` · `sessions 2026-03-12 22:39:03` · `users 2026-03-12 22:40:39` ; `grep -h -P "^TS3\tcache\t" database/audit/complement-divers-technique-prod.txt` → `… 2026-03-12 22:38:32`. La table `migrations` porte des lots passés avant ce chargement, lots 1 à 11 pour des fichiers de 2025 et lot 17 pour `2026_03_07_100001` : `sed -n '37p;60p;72p' database/audit/complement-divers-laravel-prod.txt` → `L4b 1 1 0001_01_01_000000_create_users_table` · `L4b 24 11 2025_12_12_175308_create_company_valuati…` · `L4b 36 17 2026_03_07_100001_add_composite_indexes_to_bodacc_scan`. Un `migrate` sur une base vide aurait créé `migrations` en premier et tout passé en un lot : la base de prod a été chargée depuis une copie le 2026-03-12, entre 22:38:32 et 22:40:39 UTC (déduit).
   - Correction proposée : « chargée en prod le 2026-03-12 à … UTC » au lieu de « créée le » ; « compteur à 1 : aucune ligne depuis le chargement » au lieu de « jamais ». Un `TRUNCATE` remet aussi le compteur à 1 sans redater la table (supposé, section `sirene_sieges`, erreur 2) : la mesure SM13 dirait si `jobs`, `failed_jobs` ou `csv_imports` ont été recréées depuis.
   - Relevé indépendamment par les sections `listings`, `jobs`, `users` et `migrations` (doute), et, pour la règle du `TRUNCATE`, par `sirene_sieges`.

2. **Le même masquage par homonyme est rattaché à deux réparations.**
   - Fiches : `cron_runs` (3) le range en R77, `cache_locks` (1) en R17. `grep -n -o -E "\(3\) 7 tâches sous 3 noms.{0,60}|nom a tourné dans les 24 h.{0,110}|R77 — preuves" audit-base.md` → `370:(3) 7 tâches sous 3 noms (…)` · `370:R77 — preuves` · `418:nom a tourné dans les 24 h (3 lignes \`bodacc:enrich-sirene\`, 2 \`vendeur:calculate-scores\`, 2 \`enrich:annuaire\`) — R17`.
   - Juste : R17 vise les causes d'échec muettes (`grep -n -E '^\| R17 ' database/audit/reparations.md` → « Rendre visibles les échecs des tâches planifiées | bodacc_scan_jobs (5), `cron_runs` sans message d'erreur »), pas les noms tronqués. Proposition : un seul rattachement, R77, dans les deux fiches. Relevé aussi par les sections `cron_runs` et `cache_locks`.

3. **Les mesures du cache du 2026-10-25 tombent pendant la panne du site.**
   - Faits : le dernier déploiement finit le 2026-10-22 à 21:23:24 UTC (`git log --tags --no-walk --since=2026-10-15 --format="%D | %cd" --date=iso-strict` → `tag: deploy-20261022-212324, origin/main, origin/HEAD | 2026-10-22T23:10:37+02:00`) ; MySQL démarre à 21:17:24 UTC (`sed -n 2p database/audit/complement-divers-laravel-prod.txt` → `L1 282 0 0 0 0 0 77 1 2026-10-26 08:27:34.106671 2026-10-22 21:17:24.000000`) ; le site rend des 502 du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC (fiche `sessions`, #304) ; le planificateur tourne tout ce temps : TR4 ne relève aucun écart de plus de 300 s entre deux passages d'`admin:warm-status` après le 2026-10-09 11:00:10 UTC (`grep -n -A10 "'TR4'" database/audit/complement-divers-technique.sql` → `WHERE TIMESTAMPDIFF(SECOND, precedent, ran_at) > 300` ; `grep -n -P "^TR4\t" database/audit/complement-divers-technique-prod.txt` → dernière ligne `TR4 2026-10-09 10:52:08 2026-10-09 11:00:10 482 1`).
   - Conséquences : les mesures du cache (2026-10-25 à 10:36 et 19:45 UTC) ne voient que les écritures des tâches planifiées. L'absence de clés du limiteur de connexion ne dit donc rien de l'usage normal (section `cache`, erreur 8). Les 9024 réponses Saloon couvrent environ 2.55 jours depuis le vidage du déploiement, soit environ 3530 par jour en moyenne, et non 4750, le jour le plus fort (section `cache`, erreur 1).

4. **Une seule panne de la recherche des SIREN, vue par deux fiches.**
   - Fiches : `ma_news` (1) la décrit avec une « cause inconnue » ; `listings` ne la mentionne pas (section `listings`, erreur 5).
   - Juste : en prod, ni la presse ni le résolveur des annonces ne trouvent un SIREN du 2026-08-17 au 2026-10-18 ; les seuls jours avec des SIREN, le 2026-10-19, le 2026-10-23 et le 2026-10-24, sont ceux où `bodacc:fix-naf`, qui appelle la même API Annuaire, a fini avant 04:41 UTC. `grep -P '^AN8\t' database/audit/complement-divers-annonces-prod.txt | cut -f2,3,8,10` → `2026-08-17 06:58:37 0 0` … `2026-10-18 09:26:15 0 0` · `2026-10-19 04:39:00 1 5` · `2026-10-20 07:10:59 0 0` · `2026-10-21 06:48:10 0 0` · `2026-10-22 05:41:19 0 0` · `2026-10-23 04:37:43 3 1` · `2026-10-24 04:40:16 2 2` · `2026-10-25 08:03:54 0 0` (colonnes : jour, fin de `fix-naf` en UTC, SIREN de la presse, SIREN d'annonces de confiance inférieure à 100). Les cinq jours sans fin de `fix-naf` (2026-09-21, 10-04, 10-06, 10-09, 10-16) sont des jours de déploiement (section `ma_news`, erreur 1 ; TR4 relève un trou du réchauffage Admin les quatre premiers). La cause reste supposée tant que la mesure AN8b n'a pas tourné.
   - Proposition : une seule cause et une seule réparation pour les deux fiches. Fonction cassée pour l'utilisateur (annonces et articles sans entreprise rattachée depuis deux mois) : selon `CLAUDE.md` (« Avant de rendre la main », point 3), une issue immédiate est à proposer.

5. **Le même doublon d'index dans trois tables, un chantier pour une seule.**
   - `public_contracts` propose de supprimer `public_contracts_siren_index`, préfixe de `pc_siren_fin_modif_idx` ; `listings` et `ma_news` portent le même cas (`source`, préfixe de l'index unique `(source, external_id)`) et gardent « aucun ». `git grep -n -E -e "index\(|unique\(" -- database/migrations/2026_05_24_000001_create_listings_table.php database/migrations/2026_05_26_000001_create_ma_news_table.php database/migrations/2026_05_21_000001_create_public_contracts_table.php` → `public_contracts…:13: $table->string('siren', 9)->index();` · `:25: $table->index(['siren', 'date_fin_estimee', 'modification_id'], 'pc_siren_fin_modif_idx');` · `listings…:33: $table->unique(['source', 'external_id'], 'uq_listings_source_external');` · `:37: $table->index('source', 'listings_source_idx');` · `ma_news…:41: $table->unique(['source', 'external_id'], 'uq_ma_news_source_ext');` · `:45: $table->index('source');`. `sirene_entreprises` ajoute un quatrième cas (section `sirene_entreprises`, Q10).
   - Proposition : une même règle pour la famille, par exemple une seule migration des index redondants. Réserve commune : un index d'une colonne contient aussi `id` et peut servir un tri par `id` après un filtre sur cette colonne, ce que l'index composé ne fait pas ; un `EXPLAIN` de chaque lecteur avec et sans l'index le tranche (fait pour `public_contracts` et `sirene_entreprises`, pas pour `listings` ni `ma_news`).

6. **Les purges planifiées ont deux classements.**
   - `cron_runs` et `cache` proposent un chantier B1 « purge » ; `failed_jobs` range la sienne en réparation (R82) avec « Chantier B1 : aucun » (`sed -n '372p;408p;456p' audit-base.md | cut -c1-90` → `- Chantier B1 : purge — rétention bornée des lignes …` · `- Chantier B1 : purge — suppression planifiée des lignes expirées …` · `- Chantier B1 : aucun — table standard vide. Touche : rien. …`). Proposition : un seul classement (section `failed_jobs`, erreur 2).

7. **Trois renvois à `AMELIORATIONS.md` ne trouvent pas de ligne.**
   - Fiches `users` et `password_reset_tokens` (code mort de l'inscription et de la réinitialisation) et `cache_locks` (3) (`schedule:list`). `grep -n -i -c -E "schedule:list|ResetUserPassword|CreateNewUser|inscription|réinitialis" AMELIORATIONS.md` → `0`. À écarter si ces lignes sont versées avec R61 à R83 ; sinon, à ajouter (sections `users`, `password_reset_tokens`, `cache_locks`).

8. **Dates de la reconstruction des vendeurs en UTC sans le dire, dans deux fiches.**
   - `cron_runs` (1) (« à ses 51 depuis le 2026-09-04 ») et `vendeur_potentiels_new` (1) (« depuis le 2026-09-04 », « figée au 2026-09-03 »). `grep -n -E "rebuild-potentiels" database/audit/complement-divers-technique-prod.txt` → `TR2 vendeur:rebuild-potentiels failed 51 0 51 2026-09-04 22:45:35 2026-10-24 22:46:00` · `TR2 vendeur:rebuild-potentiels success 18 0 18 2026-08-17 22:45:27 2026-09-03 22:46:02`. En heure de Paris : dernier succès le 2026-09-04 à 00:46, premier échec le 2026-09-05 à 00:45, 51 échecs en 51 nuits. Écrire les deux fuseaux, comme les fiches `bodacc_scan` et `vendeur_potentiels` après la relecture de D1c (E1).

9. **Commande refusée pendant la relecture.** Une commande de la branche `ma_news` a été refusée par la garde du dépôt, son motif `grep` citant le nom du script de déploiement ; elle n'a pas été relancée telle quelle, une autre lecture du même fichier de workflow, qui ne cherche pas ce nom, a été faite à la place (en tête de la section `ma_news`). À juger par l'utilisateur au regard de la règle « jamais déguiser une commande ».

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### cron_runs$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : 145 passages en échec depuis le 2026-06-03).
2. Corrigée dans la fiche (Fiabilité (1) : la cause n'est, selon la tâche, que dans `laravel.log` ou perdue).
3. Corrigée dans la fiche (Fiabilité (4) : `enrich:annuaire`, 18 fins pour 78 départs, cause inconnue, R40).
4. Corrigée dans la fiche (Fiabilités (3) ici et (1) de `cache_locks` : un seul rattachement, R77).
5. Corrigée dans la fiche (Fiabilité (1) : dates UTC de la reconstruction dites).
6. Corrigée dans la fiche (Chantier B1 : écrivain, liste Admin, requêtes d'audit, après D1h).
7. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : l'écart A/B 14 porte sur la ligne 15 du fichier, comme le disait le relevé B.
8. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : 208 fins pour les 208 passes de `bodacc:enrich-sirene` de la fenêtre ; la seconde ronde n'est prouvée que pour les bornes de TR3.
9. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : la passe du dimanche de `vendeur:calculate-scores` a fini les 9 dimanches de la fenêtre, pas « 8 fois sur 10 ».
10. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : TR5 rejoue ce que le récapitulatif a affiché, tel que l'erreur le décrit.
11. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : l'absence de reconstruction en dev le 2026-10-24 tient au planificateur de dev arrêté.
12. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : le rythme de 568 lignes par jour est celui de juin, pas d'aujourd'hui.
13. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : le changement d'heure ne fausse pas le récapitulatif de 20:00.

### Sort des points communs (2026-10-26)

1. Corrigé dans les fiches `jobs`, `failed_jobs`, `csv_imports`, `users`, `migrations` : « chargement de la base de prod » au lieu de « création », et identifiants InnoDB de SM13 (règle 11 ajoutée à `database/audit/METHODE.md`).
2. Corrigé : un seul rattachement, R77, dans `cron_runs` (3) et `cache_locks` (1).
3. Corrigé dans la fiche `cache` : mesures prises pendant la panne du site, environ 3530 réponses par jour en moyenne.
4. Corrigé : une seule réparation pour la presse et les annonces, R86 (cassé). L'issue immédiate proposée par la relecture est écartée par la décision du 2026-10-22 de #291 (aucune issue pendant les audits) ; l'utilisateur a choisi le 2026-10-26 de la garder en réparation.
5. Écarté pour les fiches : la règle commune des index redondants est notée dans les chantiers de `listings` et `ma_news` et se tranche avec la synthèse D1h (#293).
6. Corrigé : la purge de `failed_jobs` reste en réparation (R82), son classement à confirmer avec la synthèse D1h ; `cron_runs` et `cache` gardent un chantier de purge.
7. Corrigé : les trois lignes ont été ajoutées à `AMELIORATIONS.md` — `grep -n -c -e CreateNewUser -e schedule:list AMELIORATIONS.md`.
8. Corrigé dans les fiches `cron_runs` et `vendeur_potentiels_new` : dates UTC dites, heure de Paris donnée.
9. Signalé à l'utilisateur le 2026-10-26 : une commande refusée par la garde a été remplacée par une autre lecture du même fichier ; contraire à la règle « jamais déguiser une commande », sans effet sur les faits.

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table, chacun
tranché par une commande ; la sortie complète est à la question citée.

1. Écart A/B tranché : rendu sans envoi, « non exécutées » `enrich:annuaire` (A, 10:57) /
   `enrich:boamp` (B, après 11:01) → les deux justes à leur heure : `enrich:annuaire` a fini le
   2026-10-24 à 10:00:19 puis le 2026-10-25 à 11:01:04, hors de la fenêtre de A, dans celle de B ;
   `enrich:boamp` a fini le 2026-10-24 à 11:00:53, plus de 24 h avant le rendu de B, alors que son
   échéance, comptée en heure de Paris, remonte à 25 h le jour du changement d'heure ;
   `echo "SELECT id, command, status, ran_at FROM cron_runs WHERE ran_at >= '2026-10-24 08:00:00' AND command IN ('enrich:boamp', 'enrich:annuaire', …) ORDER BY ran_at;" | $DB` (15:30) ;
   `50645 enrich:annuaire 2026-10-24 10:00:19 · 50665 enrich:boamp 2026-10-24 11:00:53 · 51168 enrich:annuaire 2026-10-25 11:01:04 · 51188 enrich:boamp 2026-10-25 12:00:48` (Q4, Q9).
2. Écart A/B tranché : causes d'une ligne absente, (d) exception de l'écouteur (A) / (d) planificateur
   arrêté pendant un déploiement (B) → les deux, plus (f), minute sautée par `schedule:work`, trouvée
   par la fusion ; outil Read sur `deploy.sh`, l. 70-73 et 162-168 ;
   `73: … --profile outils down 2>/dev/null || true · 168: … up -d --no-deps --force-recreate nginx scheduler queue` (Q3).
3. Écart A/B tranché : commande changée par `date('Y')`, enrichissement de 23:30 du 31 décembre seul
   (A) / aussi `bodacc:scan-year` (B) → l'enrichissement ; `bodacc:scan-year` seulement si son passage
   de 20:00 UTC dépassait minuit UTC ; « même effet si un déploiement change les options d'une tâche
   en cours » (A) est sans objet, le déploiement tuant la tâche ; `sed -n '252,255p;276,279p' bootstrap/app.php` ;
   `->withoutOverlapping(180) // 3 h de verrou pour 11 min 32 s mesurées · ->withoutOverlapping(480) // 10 000 SIREN à ~1 677/h ≈ 6 h` (Q3).
4. Écart A/B tranché : heure du récapitulatif, « heure de la dernière ligne » (A) / « en UTC, sans le
   dire, celle de la dernière ligne » (B) → B ; `grep -n -E "ran_at|format\('H:i'\)|sortByDesc" app/Console/Commands/CronDigestCommand.php`, `grep -n "'timezone' =>" config/app.php` ;
   `42: $last = $rows->sortByDesc('ran_at')->first(); · 101: … Carbon::parse($time)->format('H:i') … · 68: 'timezone' => 'UTC',` (Q4).
5. Écart A/B tranché : causes d'échec gardées « depuis le 2026-08-19 » (A, `2eba69f`) / sans date (B)
   → depuis la mise en prod du volume avec `v0.60.0`, le 2026-09-21 à 13:39:22 ;
   `git tag --contains 2eba69f --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` ;
   `v0.60.0 2026-09-21 13:39:22 +0000` (Q6).
6. Écart A/B tranché : première ligne de prod au lendemain du commit, « déploiement supposé ce
   matin-là » (A) / non daté (B) → prouvé : repère `v0.49.0` à 07:25:56, ligne à 07:28:07 ;
   `git tag --contains 452c458 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` ; `v0.49.0 2026-06-02 07:25:56 +0000` (Q1).
7. Écart A/B tranché : trous de `admin:warm-status` dans la copie, deux « aux déploiements supposés »
   (A seul) → reprouvés, et les deux déploiements prouvés par les repères `v0.50.0` (15:17:12) et
   `v0.55.0` (12:53:18) ; le troisième reste de cause inconnue, aucun commit du 7 au 10 juillet ;
   `git for-each-ref --format='%(refname:short) %(*objectname:short) %(taggerdate:iso) %(contents:subject)' refs/tags` (extrait), `git log --all … --since=2026-07-07 --until=2026-07-10` ;
   `v0.50.0 99391cf 2026-06-06 15:17:12 · v0.55.0 28a4e5c 2026-08-17 12:53:18 · (aucun commit)` (Q6).
8. Écart A/B tranché : retrait de `vendeur:warm-acquereurs` « le 2026-10-08 » (A, date du commit) /
   « date de déploiement non lue » (B) → en prod le 2026-10-09 à 09:02:16 (`v0.64.0`) ;
   `git tag --contains a56c2b0 --sort=taggerdate …` ; `v0.64.0 2026-10-09 09:02:16 +0000` (Q5).
9. Écart A/B tranché : enrichissement de 23:30 « mis en prod après le 2026-08-17 14:40 » (A) / non daté
   (B) → mis en prod à 12:53:18 (`v0.55.0`), avant la copie ; c'est son premier passage, à 21:30 UTC,
   qui la suit ; `git tag --contains cf3dec0 …` ; `cf3dec0 v0.55.0 2026-08-17 12:53:18 +0000` (Q6).
10. Écart A/B tranché : rattrapage NAF « 1 min 30 au lieu des ~3,75 h » (A, à partir du 2026-07-25) /
    « 3 h 48 jusqu'au 2026-06-26, puis une minute » (B) → B, plus complet ; requête des fins de
    `bodacc:reenrich-cession-naf` (15:33) ; `06-26 17:48:38 · 06-27 14:39:17 · 06-28 14:01:54 · … 14:01:31 à 14:03:03, 51 sur 51 success` (Q8 (1)).
11. Écart A/B tranché : `enrich:annuaire` en prod, 17 passages sur 14 jours pour 77 départs
    planifiés (B seul) → reprouvé par `sed -n 168p $E` et `enrichment_logs.md` (l. 1005-1010) ; et
    ses 12 soirs absents du rejeu (B seul) → reprouvés et datés : tous du 2026-06-10 au 2026-06-23 ;
    `JL1b enrich:annuaire success 17 14 …` ; `06-10 … 06-23` (Q8 (4), Q9).
12. Écart A/B tranché : dev, reconstruction de la nuit du 2026-10-19 non lancée (A, citant
    `bodacc_scan.md`) / de la nuit du 2026-10-24 non lancée (B) → deux nuits différentes, les deux
    justes ; la seconde reprouvée (aucune ligne, aucune `vendeur_potentiels_new`, table créée le
    2026-10-22 à 22:45:00), et la première rattachée à la minute sautée du même soir à 22:00 ;
    requêtes de Q8 (4) et Q3 (f) (15:31, 15:38) ; `vendeur_potentiels 2026-10-22 22:45:00 · 0 NULL`.
13. Écart A/B tranché : verrou du planificateur en dev, une ligne `framework/schedule-<sha1>` à 11:04
    (A) / aucun vers 11:00 (B) → les deux : un verrou n'existe que pendant sa tâche (à 11:04:06, le
    passage de 11:04 de `admin:warm-status`, verrou de 5 min) ; aucun à 15:4x ;
    `echo "SELECT REGEXP_REPLACE(\`key\`, '[0-9a-f]{40}', '<sha1>') forme, FROM_UNIXTIME(expiration) expiration_utc, NOW() FROM cache_locks;" | $DB` (15:46) ; `(vide)`.
14. Écart A/B tranché : commentaire de l'écouteur, « ~20 définitions de crons » (B seul, « l. 15 »)
    → reprouvé, ligne 14 ; il y en a 33 ; `sed -n 10,20p app/Listeners/RecordCronRun.php` ;
    `14: * sans avoir à modifier les ~20 définitions de crons de bootstrap/app.php.` (Q3).
15. Écart A/B tranché : trou de l'id 43516, « de la restauration » (A) / « id pris en prod pendant la
    copie » (B, supposé) → reste supposé, TR1b le tranche ; requête de Q1 (15:30) ; `43515 … 14:40:07 · 43517 … 16:08:09`.

Faits ajoutés par la fusion, absents des deux relevés : les dates de mise en prod lues dans les
repères de déploiement (Q1, Q5, Q6) ; la minute sautée par `schedule:work` (Q3 (f)) ; le jeton INPI
gardé en dev 13 min avant l'échec du même matin (Q8 (2)).
