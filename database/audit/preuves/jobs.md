# jobs

Preuves du relevé unique (méthode allégée choisie le 2026-10-25, #291), revérifiées par la fusion,
2026-10-25. Relevé : un seul agent, mesures de dev de 10:40 à 11:15 UTC, gardé hors dépôt ; fusion :
chaque commande du relevé qui porte un chiffre, un numéro de ligne ou une cause rejouée de 15:19 à
16:10 UTC, heure donnée avec chaque extrait de base ; ce qui a été vérifié, corrigé ou précisé est
listé dans la dernière section. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' 2>/dev/null`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "$S …" | $DB`, avec `$S` = `SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`,
puis `$I` = `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`.
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le mardi 2026-10-20 à
08:16:43 UTC ; photo commune de toutes les tables prise entre 08:08:11 et 08:16:43 UTC,
`sessions.md` Q7) ; `$E` = `database/audit/complement-entreprises-prod.txt` (2026-10-24,
`companies.md`, dernière section). `$FW` = `vendor/laravel/framework/src/Illuminate` (Laravel
12.70.1 en dev ; la prod tournait en 12.39.0 quand `$R` a été pris, comportement cité supposé
identique). Heures en UTC, sauf « Paris ». Chiffre de dev marqué « dev » ; serveur MySQL de dev
démarré le 2026-10-24 à 09:17:58 UTC ; table de dev recréée par la restauration du 2026-08-17
(`bodacc_scan_jobs.md`, Q7), supposée copie de la prod. Aucun `payload` ne sort : comptes, dates,
noms de file. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 7 colonnes (dev, 15:20) : `id bigint unsigned` auto-incrémenté, `queue varchar(255)` indexée,
  `payload longtext`, `attempts tinyint unsigned`, `reserved_at`, `available_at`, `created_at`
  (`int unsigned`, `reserved_at` seul nullable). Migration `0001_01_01_000002_create_jobs_table`
  (l. 14, avec `job_batches` et `failed_jobs`), du premier commit, jamais modifiée ; recréée en dev
  le 2026-08-17 à 15:07:59 ; compteur de dev 2. Prod : mêmes noms ($R l. 20) ; types non mesurés
  (`complement-divers-laravel` L1c).
  Requêtes de `sessions.md` Q1 (15:20) ; `git log --follow --format='%h %ad %s' --date=iso -- database/migrations/0001_01_01_000002_create_jobs_table.php` ; `grep -n '^jobs' $R`
  ```
  jobs	id bigint unsigned NN auto_increment | queue varchar(255) NN | payload longtext NN | attempts tinyint unsigned NN | reserved_at int unsigned | available_at int unsigned NN | created_at int unsigned NN
  jobs	jobs_queue_index		queue
  jobs	PRIMARY	unique	id
  jobs	InnoDB	utf8mb4_unicode_ci	2	2026-08-17 15:07:59	NULL
  7de3b2a 2025-11-25 10:11:16 +0100 first
  20:jobs	{"lignes":0,"taille_mo":0.03,"colonnes":{"id":0,"queue":0,"payload":0,"attempts":0,"reserved_at":0,"available_at":0,"created_at":0},"dates":{}}
  ```

## Q2 — Modèle

- Aucun modèle. `DatabaseQueue` écrit toutes les colonnes (`queue`, `payload`, `attempts`,
  `reserved_at` nul, `available_at`, `created_at`). `config/queue.php` : connexion par défaut
  `env('QUEUE_CONNECTION', 'database')`, table `jobs`, file `default`, `retry_after` 90 s. Dev
  résolu : `database`. Prod : non déclarée (`sessions.md` Q2), donc `database` (supposé, règle 9 :
  question 1 du fichier de travail de la fusion, gardé hors dépôt ; la page `/admin` affiche
  « Queue driver »).
  `grep -n -E "'default' =>|'table' =>|'queue' =>|'retry_after' =>|'driver' =>|'database' =>|'batching'|'failed'" config/queue.php` (lignes utiles) ;
  `docker compose exec -T app php artisan config:show queue.default` ;
  `grep -n -E 'insertGetId|function (pushToDatabase|buildDatabaseRecord|release|deleteReserved|deleteAndRelease|pop|marshalJob)\(|SKIP LOCKED|attempts|reserved_at' $FW/Queue/DatabaseQueue.php` ;
  `sed -n '418,422p' app/Services/AdminStatusService.php` ; `grep -n -E 'queue_driver|Queue driver' resources/js/pages/Admin.tsx`
  ```
  16:    'default' => env('QUEUE_CONNECTION', 'database'),
  41:            'table' => env('DB_QUEUE_TABLE', 'jobs'),
  42:            'queue' => env('DB_QUEUE', 'default'),
  43:            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 90),
  queue.default ......... database
  248:        return $this->database->table($this->table)->insertGetId($this->buildDatabaseRecord(
  265:    protected function buildDatabaseRecord($queue, $payload, $availableAt, $attempts = 0)
  269:            'attempts' => $attempts,
  270:            'reserved_at' => null,
              'queue_driver'       => config('queue.default'),
  325:                                            label: 'Queue driver',
  326:                                            value: data.system.queue_driver,
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -E 'implements .*ShouldQueue|ShouldBeUnique|use Queueable|use Batchable|Bus::(batch|chain|dispatch)|::dispatch(Sync|AfterResponse|If|Unless)?\(|dispatch\(new|->dispatch\(|Queue::(push|later|connection)|->onQueue\(|->onConnection\(|Mail::.*->queue\(|->later\(' -- app routes bootstrap config database ':!database/audit'`
et `git grep -n -E "dispatch\(|defer\(|afterResponse|->queue\(|ShouldQueue" -- app routes bootstrap` :
un seul job, `SyncCompanyJob`, deux envois ; ni courriel, ni notification, ni fonction anonyme, ni
lot, ni écouteur mis en file (`app/Mail`, `app/Notifications`, `app/Events` n'existent pas ;
`RecordCronRun` n'implémente pas `ShouldQueue` ; le seul autre `->queue(` est un cookie).
`ls -d app/Mail app/Notifications app/Events app/Jobs app/Listeners` ; `grep -n -E 'class |implements|ShouldQueue' app/Listeners/RecordCronRun.php`
```
app/Http/Controllers/Company/CompanyController.php:133:        dispatch(new SyncCompanyJob($siren));
app/Http/Controllers/Company/CompanyLookupController.php:115:        SyncCompanyJob::dispatch($siren);
app/Http/Controllers/Concerns/HandlesVisitorCookie.php:38:        cookie()->queue(
app/Jobs/SyncCompanyJob.php:13:class SyncCompanyJob implements ShouldQueue
ls: cannot access 'app/Mail' · 'app/Notifications' · 'app/Events': No such file or directory   (app/Jobs et app/Listeners existent)
26:class RecordCronRun
```

- W1 — **Ajout d'une entreprise par le widget du tableau de bord** (`POST /api/lookup/add`,
  `CompanyLookupController::add`, appelé par `CompanySearchWidget.tsx:183`, affiché par
  `Dashboard.tsx:64`) : le job part seulement si le SIREN (9 chiffres) est absent de `companies`
  hors lignes retirées, après la création d'une ligne provisoire « SIREN … (synchronisation en
  cours…) », `source = 'manual'`, non cible ; `throttle:60,1` sur la route et 10 ajouts par minute
  par adresse. Un SIREN déjà présent passe seulement en `source = 'manual'`, sans job ; un SIREN
  présent seulement parmi les lignes retirées heurte l'index unique (erreur 500, `companies.md` W4,
  #192).
  `sed -n '76,121p' app/Http/Controllers/Company/CompanyLookupController.php` (lu) ;
  `git grep -n -E "/api/lookup/add" -- resources/js` ; `git grep -n CompanySearchWidget -- resources/js/pages` ;
  `docker compose exec -T app php artisan route:list --path=up -v` (rend aussi `api/lookup/add`)
  ```
  78:            'siren.regex'    => 'Le SIREN doit contenir exactement 9 chiffres.',
  82:        $key = 'lookup_add:' . $request->ip();   83:        if (RateLimiter::tooManyAttempts($key, 10)) {   87:        RateLimiter::hit($key, 60);
  92:        $existing = Company::where('siren', $siren)->first();
  96:                $existing->update(['source' => 'manual']);
  106:        $company = Company::create([ 'siren' => $siren, 'name' => 'SIREN ' . $siren . ' (synchronisation en cours…)', 'source' => 'manual', 'health_status' => 'unknown', 'is_target' => false,
  115:        SyncCompanyJob::dispatch($siren);
  resources/js/components/dashboard/CompanySearchWidget.tsx:183:            const res = await fetch('/api/lookup/add', {
  resources/js/pages/Dashboard.tsx:64:                <CompanySearchWidget />
  POST       api/lookup/add api.lookup.add › Company\CompanyLookupController@add   ⇂ web ⇂ auth ⇂ throttle:60,1
  ```
- W2 — **`POST /companies/{siren}/sync`** (`CompanyController::sync`) : sans validation du SIREN,
  sans limite de débit, sans appelant front, aujourd'hui ni dans l'historique. Défaut de sécurité
  déjà connu : `companies` (16), rattaché à #202 (`reparations.md` l. 89).
  `docker compose exec -T app php artisan route:list --path=companies -v` ;
  `git grep -n -i -E 'companies/.*sync|/sync\b|syncCompany' -- resources/js app/Console tests` (vide) ;
  `git log --format='%h %ad %s' --date=short -G'companies/.*/sync|/sync[`'"'"'"]' -- resources/js` (vide, relevé) ;
  `grep -n -E '^- companies \(16\)' database/audit/reparations.md`
  ```
  POST       companies/{siren}/sync ........... Company\CompanyController@sync
             ⇂ web
             ⇂ auth
  89:- companies (16), `POST /companies/{siren}/sync` sans validation ni limite (défaut de sécurité, procédures rangées chez l'entreprise au SIREN vide) : #202.
  ```
- W3 — **Le worker** (conteneur `queue` : `queue:work --tries=3 --backoff=60 --max-time=3600`, file
  `default`) : prend une ligne (`FOR UPDATE SKIP LOCKED`, `reserved_at`, `attempts` + 1) ; la
  supprime au succès ; sur exception, la supprime et la réinsère sous un nouvel id, 60 s plus tard ;
  au troisième échec, l'écrit dans `failed_jobs` et la supprime.
  `grep -n -E 'DB_CONNECTION|worker-env|command: php artisan queue:work' docker-compose.prod.yml docker-compose.yml` ;
  `sed -n '440,466p' $FW/Queue/DatabaseQueue.php` (lu) ; `grep -n` de Q2 sur `DatabaseQueue.php`
  ```
  docker-compose.prod.yml:105:    command: php artisan queue:work --tries=3 --backoff=60 --max-time=3600
  docker-compose.yml:75:    command: php artisan queue:work --tries=3 --backoff=60 --max-time=3600
  232:    public function release($queue, $job, $delay)   234:        return $this->pushToDatabase($queue, $job->payload, $delay, $job->attempts);
  357:            return 'FOR UPDATE SKIP LOCKED';
  423:            'reserved_at' => $job->touch(),   424:            'attempts' => $job->increment(),
  439:    public function deleteReserved($queue, $id)
  456:    public function deleteAndRelease($queue, $job, $delay)
  460:                $this->database->table($this->table)->where('id', $job->getJobId())->delete();
  463:            $this->release($queue, $job->getJobRecord(), $delay);
  ```
- Jobs disparus : `ScanBodaccProceduresJob` (2025-12-04 → 2026-10-08) n'a jamais été envoyé par le
  code, à aucune date (la documentation `app/CLAUDE.md` le disait lancé par une tâche planifiée) ;
  `ProcessCsvImportJob` (2026-03-03 → 2026-10-08), envoyé par l'import CSV manuel, n'a jamais tourné
  en prod : aucun worker avant octobre (Q6), et `csv_imports` n'a jamais eu de ligne (supposé :
  compteur à 1, `rcs_changes_2025.md`, dernière section).
  `git log --diff-filter=AD --name-status --format='%h %ad %s' --date=short -- app/Jobs` ;
  `git log --format='%h %ad %s' --date=short -S'ScanBodaccProceduresJob' -- app routes bootstrap ':!app/CLAUDE.md' ':!app/Jobs/CLAUDE.md'` ;
  `git grep -n ScanBodaccProceduresJob '1682026' -- app routes bootstrap` ; `git grep -n ScanBodaccProceduresJob 'd3c0788' -- app routes bootstrap` ;
  `git grep -n ScanBodaccProceduresJob '8382b40^' -- app routes bootstrap resources/js`
  ```
  8382b40 2026-10-08 … D	app/Jobs/ScanBodaccProceduresJob.php
  64e8bef 2026-10-08 … D	app/Jobs/ProcessCsvImportJob.php
  599cfc3 2026-03-03 … A	app/Jobs/ProcessCsvImportJob.php
  1682026 2025-12-04 … A	app/Jobs/ScanBodaccProceduresJob.php
  dc61a2e 2025-11-30 job pour enregistrer les donnes automatiquement   A	app/Jobs/SyncCompanyJob.php
  8382b40 2026-10-08 refactor(bodacc): supprimer l'ancien scan en mémoire, son job et ses quatre méthodes
  1682026 2025-12-04 scan des entreprise identification et affichage detaille dans le dashboard
  1682026:app/Jobs/ScanBodaccProceduresJob.php:11:class ScanBodaccProceduresJob implements ShouldQueue
  d3c0788:app/CLAUDE.md:275:| `ScanBodaccProceduresJob` | Cron | Scan BODACC async |
  d3c0788:app/Jobs/ScanBodaccProceduresJob.php:11:class ScanBodaccProceduresJob implements ShouldQueue
  8382b40^:app/Jobs/ScanBodaccProceduresJob.php:11:class ScanBodaccProceduresJob implements ShouldQueue
  ```

## Q4 — Lecteurs

- Le worker seul (`pop()`). La page Admin n'affiche que le pilote (`config('queue.default')`, Q2),
  aucun compte. Aucun test ne passe par la table : `QUEUE_CONNECTION=sync` dans `phpunit.xml`, et
  `IdentiteInseeTest` simule la file (`Queue::fake()`).
  `git grep -n -E "'jobs'|failed_jobs|FROM jobs|queue_driver|Queue::size|queue:monitor" -- app/Services/AdminStatusService.php resources/js/pages/Admin.tsx app/Http/Controllers/AdminController.php` ;
  `grep -n -E 'QUEUE_CONNECTION|SESSION_DRIVER|CACHE_STORE|MAIL_MAILER' phpunit.xml` ; `grep -n 'Queue::fake' tests/Feature/IdentiteInseeTest.php`
  ```
  app/Services/AdminStatusService.php:420:            'queue_driver'       => config('queue.default'),
  resources/js/pages/Admin.tsx:103:    queue_driver: string;
  resources/js/pages/Admin.tsx:326:                                            value: data.system.queue_driver,
  32:        <env name="QUEUE_CONNECTION" value="sync"/>
  89:        Queue::fake();
  ```

## Q5 — Fraîcheur

- Le worker interroge la table en continu ; il s'arrête après une heure de marche
  (`--max-time=3600`) et Docker le relance (`restart: unless-stopped`, en prod comme en dev). Dev :
  démarré à 15:11:56, 27 relances depuis la création du conteneur (photo de 15:3x). Aucune tâche ne
  purge la table ; aucun cache.
  `grep -n -E 'hasExceededMaxTime|maxTime|function stopIfNecessary' $FW/Queue/Worker.php` ; `sed -n '97,114p' docker-compose.prod.yml` (lu) ;
  `docker inspect --format '{{.State.StartedAt}} restarts={{.RestartCount}} policy={{.HostConfig.RestartPolicy.Name}}' laravel-inertia-queue`
  ```
  367:            $options->maxTime && $this->currentTime() - $startTime >= $options->maxTime => [static::EXIT_SUCCESS, WorkerStopReason::MaxTimeExceeded],
  101:    restart: unless-stopped
  2026-10-25T15:11:56.259330776Z restarts=27 policy=unless-stopped
  ```

## Q6 — Historique

- Aucun worker en prod de la première configuration (`685b7c7`, 2025-12-21) à `58a0696`
  (2026-09-21, « aucun conteneur n'executait les jobs de la table jobs »), arrivé sur `main` par
  `039ec22` le 2026-10-04 à 09:16:35 UTC ; date de mise en prod inconnue (question 5 du fichier de
  travail). Jusque-là, tout job envoyé en prod restait dans `jobs`. En dev, le scheduler existe depuis
  `feca9be` (2025-12-05), le worker depuis le même `58a0696`.
  `git log --format='%h %ad %s' --date=iso -G'queue:work|schedule:work' -- docker-compose.prod.yml docker-compose.yml` ;
  `git show 685b7c7:docker-compose.prod.yml | grep -n -E 'container_name|command:'` ;
  `git log origin/main --first-parent --format='%h %ad %s' --date=iso --since=2026-09-20 --until=2026-10-06` ;
  `git show 5cd585c:docker-compose.prod.yml | grep -c 'queue:work'` ; `git show 039ec22:docker-compose.prod.yml | grep -c 'queue:work'` ;
  `git branch -r --contains 58a0696` ; `git show feca9be --format= -- docker-compose.prod.yml docker-compose.yml | grep -E '^(\+\+\+|[-+].*(queue:work|schedule:work))'` ;
  `git show 58a0696 --format= -- docker-compose.yml | grep -E '^(\+\+\+|[-+].*(queue:work|container_name))'`
  ```
  58a0696 2026-09-21 15:51:45 +0200 fix(queue): aucun conteneur n'executait les jobs de la table jobs
  685b7c7 2025-12-21 22:15:34 +0100 docker de prodution
  feca9be 2025-12-05 19:19:45 +0100 ajout de pagination et bar de recherceh datable
  7: container_name: laravel-inertia-app-prod · 31: …scheduler-prod · 34: command: php artisan schedule:work · 53: …db-prod · 66: …phpmyadmin-prod · 82: …nginx-prod   (aucun queue:work)
  80533ac 2026-10-06 09:28:23 +0200 Merge pull request #166 from MaximeMonnier/preprod
  039ec22 2026-10-04 11:16:35 +0200 Merge pull request #147 from MaximeMonnier/preprod
  5cd585c 2026-09-21 15:34:25 +0200 Merge pull request #124 from MaximeMonnier/preprod
  0   (5cd585c)
  1   (039ec22)
  origin/288-auditer-tables-bodacc · origin/HEAD -> origin/main · origin/main · origin/preprod
  +++ b/docker-compose.yml   +    command: php artisan schedule:work   (feca9be)
  +++ b/docker-compose.yml   +    container_name: laravel-inertia-queue   +    command: php artisan queue:work --tries=3 --backoff=60 --max-time=3600   (58a0696)
  ```
- Envois : `CompanyController::sync` depuis `dc61a2e` (2025-11-30), le widget depuis `c54ca29`
  (2026-03-10, 13:13:59 UTC).
  `git log --format='%h %ad %s' --date=short -S'SyncCompanyJob' -- app routes bootstrap ':!app/CLAUDE.md' ':!app/Jobs/CLAUDE.md'` ;
  `git grep -n SyncCompanyJob 'dc61a2e' -- app routes` ;
  `git show c54ca29 --format='%h %ad' --date=iso -- app/Http/Controllers | grep -E '^[0-9a-f]{7} |^\+.*SyncCompanyJob|^\+\+\+ '`
  ```
  131544b 2026-04-08 refacto: code refacto avec aide des nouveau fichiers
  c54ca29 2026-03-10 implementation de abr de rechreche
  dc61a2e 2025-11-30 job pour enregistrer les donnes automatiquement
  dc61a2e:app/Http/Controllers/Company/CompanyController.php:20:        dispatch(new SyncCompanyJob($siren));
  c54ca29 2026-03-10 14:13:59 +0100   +++ b/app/Http/Controllers/Company/CompanyLookupController.php   +        SyncCompanyJob::dispatch($siren);
  ```

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 0 ligne ($R l. 20). Aucune trace d'un ajout par le widget : aucune entreprise
  `manual` non retirée le 2026-10-24 (EN2, `companies.md` l. 884-886) et aucune entreprise retirée le
  2026-10-20 ($R, `deleted_at` 0). Une entreprise ajoutée reste `manual` après sa synchronisation :
  `upsertFromDto()` n'écrit pas `source`. Supposé : une trace se perd seulement si la ligne a été
  retirée du suivi (`companies.md` W5) : une cible repasse alors `source = 'bodacc'`, une non-cible est
  retirée, puis effacée par `companies:purge` 90 jours après (`companies.md` W13).
  `sed -n '1,12p' $E | cut -f1-3` ; `grep -n -A10 -E '^-- EN2' database/audit/complement-entreprises.sql` ;
  `grep -E '^companies\s' $R | grep -o -E '"(lignes|deleted_at)":(\[[^]]*\]|[0-9]+)'` ;
  `sed -n '599,660p' app/Repository/CompanyRepository.php | grep -n -E 'source|updateOrCreate|firstOrNew|fill\(|save\(|siren'` ;
  `sed -n '192,203p' app/Http/Controllers/MesDonneesController.php` (lu) ;
  `grep -n -E 'onlyTrashed|forceDelete|subDays|days' app/Console/Commands/PurgeDeletedCompaniesCommand.php` ; `sed -n '510,511p' bootstrap/app.php`
  ```
  mesure	source	lignes   EN2 bodacc 63663 · EN2 bodacc_sync 182267 · EN2 bodacc_sync_cession 165646   (aucune ligne manual)
  67-WHERE deleted_at IS NULL
  "lignes":411143
  "deleted_at":0
  4:        $company = Company::withTrashed()->updateOrCreate(   5:            ['siren' => $dto->siren],   (aucun « source »)
  194 $company = Company::where('siren', $siren)->where('source', 'manual')->firstOrFail();   197 if ($company->is_target) {   199 $company->update(['source' => 'bodacc']);   201 $company->delete();
  28:        $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);   42:            $company->forceDelete();
          $schedule->command('companies:purge --days=90')   ->monthlyOn(1, '03:30')
  ```
- Dev : 0 ligne ; compteur 2, soit une insertion depuis la recréation de la table (2026-08-17
  15:07:59), soit un compteur porté par la copie de la prod : cause inconnue (aucun fichier de
  restauration sur le disque, `DB/` ne garde que `00-create-testing-database.sql` ; pas de journal
  binaire en dev). Aucune écriture depuis le démarrage du serveur de dev (`update_time` `NULL`, Q1).
  Dev sans entreprise `manual` non plus (`companies.md` l. 346).
  `ls -la DB/` ; `grep -n skip-log-bin docker-compose.yml` ;
  `echo "$S SELECT 'jobs', COUNT(*), MIN(id), MAX(id) FROM jobs; SELECT @@log_bin;" | $DB` (15:26)
  ```
  00-create-testing-database.sql
  130:      --skip-log-bin
  jobs	0	NULL	NULL
  @@log_bin	0
  ```
- Manque : le compteur de prod (`complement-divers-laravel` L1b) : 1, aucun job jamais inséré ; n,
  n − 1 insertions (envois et nouvelles tentatives).

## Q8 — Fiabilité

- (1) **Table vide : normal au repos**, chaque job réussi étant supprimé ; et les envois sont rares :
  W1 seulement pour un SIREN neuf, W2 jamais appelé par le front ; aucune trace d'envoi en prod (Q7).
  Supposé : peu ou pas de job jamais envoyé en prod ; L1b tranche. Rattachement : aucun défaut.
- (2) **Jobs sans worker jusqu'au premier déploiement après le 2026-10-04** (Q6) : un ajout par le
  widget avant cette date aurait gardé sa ligne provisoire « synchronisation en cours… » jusqu'à
  l'arrivée du worker, qui aurait alors traité le job resté en file. Aucune entreprise `manual` en
  prod (Q7), donc aucun ajout trouvé (supposé). Rattachement : réparé par `58a0696`.
- (3) **Un job en échec réel passe pour un succès.** `CompanySynchronizer::sync()` ne teste pas la
  réponse de l'INSEE : sur un 429, 404 ou 403, il écrit l'entreprise au SIREN vide (id 7) au lieu de
  lever une erreur, et le job est supprimé comme réussi, sans ligne dans `failed_jobs` (`companies.md`
  W1, l. 226-232 ; `IdentiteInseeTest`, lu, non lancé). Rattachement : companies (1), R1, et #192,
  #202.
  `sed -n '17,24p' app/Services/Company/CompanySynchronizer.php` ;
  `sed -n '70,100p' tests/Feature/IdentiteInseeTest.php | grep -n -E 'function|assertDatabase|Queue::fake|siren'` ;
  `sed -n '224,233p' database/audit/preuves/companies.md` (lu) ; `grep -n -E '^\| R1 |^- companies \(1\)' database/audit/reparations.md`
  ```
      public function sync(string $siren): Company   …   $dto = $this->aggregator->fetch($siren);   …   return $this->repository->upsertFromDto($dto);
  7:    public function test_une_reponse_insee_hors_2xx_cree_aujourd_hui_une_ligne_sans_siren(): void
  14:        $this->assertDatabaseHas('companies', ['siren' => '']);
  15:        $this->assertDatabaseMissing('companies', ['siren' => '552100554']);
  17:| R1 | Rendre à leur entreprise les annonces d'un SIREN dont l'appel INSEE échoue, …
  81:- companies (1), entreprise au SIREN vide, cible `judicial_recovery` au score 70 : R1.
  ```

## Q9 — Conséquences

- Un SIREN ajouté par le widget reste « SIREN … (synchronisation en cours…) » tant que le worker ne
  l'a pas traité ; si l'INSEE refuse, il le reste, et l'entreprise au SIREN vide reçoit ses annonces
  (`companies.md`). Avant l'arrivée du worker en prod, la ligne provisoire restait jusqu'à cette
  arrivée (supposé ; aucun ajout vu, Q7).

## Mesures de prod manquantes

- `complement-divers-laravel` L1b — compteur `AUTO_INCREMENT` et dernière écriture : combien de jobs
  ont été insérés en prod depuis la création de la table (Q7, Q8 (1)).
- `complement-divers-laravel` L5, L5b — lignes présentes, réservées, essais, dates et files :
  confirme la file vide (attendu : 0).
- `complement-divers-laravel` L1c — empreintes des colonnes et des index (Q1).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris), avec l'accord de l'utilisateur. Règle 8 : seuls l'ajout d'une entreprise et le worker
écrivent la table (Q3) ; rien pendant la mesure.

- Schéma (L1c) : 7 colonnes, empreintes égales à la dev.
- Vide (L1, L5) : 0 ligne ; table créée le 2026-03-12 22:40:38 UTC, compteur à 1, jamais écrite
  depuis le démarrage du serveur (`update_time` nul) : aucun job n'a jamais été inséré dans cette
  table depuis sa création (Q8, prouvé ; la suppression de base évoquée par l'utilisateur, non datée,
  est antérieure ou n'a pas recréé la table).

## Réponses de l'utilisateur du 2026-10-26

- Vidage manuel de la file ou des tâches en échec (règle 9) : « non, mais la base a déjà été
  supprimée une fois par erreur, je crois » (date non dite) : une table vide ne prouve pas que
  rien n'y a été écrit avant cette suppression.
- Ajout d'une entreprise par le bouton du tableau de bord : « pas sûr ».
- Réglage `QUEUE_CONNECTION` du serveur : « c'est possible ».

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : aucun job envoyé pendant la mesure.

- Identifiant InnoDB (SM13) : 1220, parmi ceux des tables du chargement du 2026-03-12 : jamais
  recréée depuis ; avec le compteur à 1, aucun job inséré depuis le chargement.

## Q10 — Aucun chantier

Aucun chantier ne s'impose. `jobs` est la file standard de Laravel (`0001_01_01_000002_create_jobs_table.php:14`), 0.03 Mo, vide au repos puisque le worker supprime chaque job fini, et jamais écrite en prod (compteur à 1, L1b). Ses défauts sont dans la synchronisation d'une entreprise (R1, #192) et dans la route sans validation (#202), pas dans la table. Ses écrivains sont les deux envois de `SyncCompanyJob` et le worker : `git grep -n -e "::dispatch" -e "dispatch(" -- app routes` → `app/Http/Controllers/Company/CompanyController.php:133` · `app/Http/Controllers/Company/CompanyLookupController.php:115` ; `grep -n "queue:work" docker-compose.prod.yml` → `105: command: php artisan queue:work --tries=3 --backoff=60 --max-time=3600`. Son seul lecteur est le worker ; la page Admin ne lit que le nom du pilote (`AdminStatusService.php:420`, `config('queue.default')`) ; aucun cache ni aucune tâche planifiée ne la lisent ; les tests tournent en `sync` (`grep -n QUEUE_CONNECTION phpunit.xml` → `32: <env name="QUEUE_CONNECTION" value="sync"/>`). `deploy.sh` arrête le worker à l'étape 2 (l. 73) et ne le relance qu'après les migrations, à l'étape 7b (l. 168) : un job en cours quand le `down` tue le worker serait repris par le worker relancé 90 s après sa réservation (`config/queue.php:43`, `retry_after`), avec un essai de plus sur les trois permis.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **(2) Le pilote de prod se lit dans le code : `database`, quel que soit le `.env` du serveur.**
   - Fiche, Fiabilité (2) : « Réglage `QUEUE_CONNECTION` du serveur non confirmé (« c'est possible », réponse du 2026-10-26) ».
   - Juste : une variable du `.env` du serveur n'entre dans un conteneur que si `docker-compose.prod.yml` la déclare (invariant « Prod » de `CLAUDE.md`). Ce fichier ne déclare `QUEUE_CONNECTION` ni pour `app` ni dans l'ancre `&worker-env` du scheduler et du worker, ne charge aucun `env_file`, et `.env` est exclu de l'image. Le pilote est donc celui de `config/queue.php:16`, `database`, pour l'application comme pour le worker. `grep -c -E "env_file|QUEUE" docker-compose.prod.yml` → `0` ; `grep -n -E "^\.env" .dockerignore` → `6:.env` · `7:.env.example` ; `git grep -n -E "QUEUE_CONNECTION|^ENV |env_file" -- "Dockerfile*" "docker/*" docker-compose.prod.yml docker-compose.yml ".github/*" config/queue.php` → `config/queue.php:16: 'default' => env('QUEUE_CONNECTION', 'database'),`, plus `DB_QUEUE_CONNECTION` (l. 40), `REDIS_QUEUE_CONNECTION` (l. 69) et une variable de build du front (`docker/Dockerfile.prod:18`). La page Admin de prod l'affiche (« Queue driver », `AdminStatusService.php:420`).
   - Conséquence : le compteur à 1 de L1b veut bien dire « aucun job jamais envoyé en prod », et non « jobs passés en `sync`, sans toucher la table ».
   - Correction proposée : « Pilote `database` en prod : `docker-compose.prod.yml` ne transmet pas `QUEUE_CONNECTION` aux conteneurs, et `.env` est hors de l'image. »

2. **(1) Défaut latent en prod, et rattachements à préciser.**
   - Fiche : « Un échec de `SyncCompanyJob` (INSEE en 429, 404 ou 403) passe pour un succès, sans ligne dans `failed_jobs` : `CompanySynchronizer::sync()` ne teste pas la réponse et écrit l'entreprise au SIREN vide — R1, #192, #202 ».
   - Juste : le mécanisme est vrai (`sed -n 16,24p app/Services/Insee/InseeService.php` → `$response = $this->connector->send($request);` · `$data = $response->json();` · `return InseeDto::fromApi($data);`, sans test du statut). Mais il n'a jamais joué par la file en prod : aucun job n'y a été inséré depuis la création de la table. La fiche le donne au présent, sans « latent ». `grep -P '^L1b\t(jobs|failed_jobs)\t' database/audit/complement-divers-laravel-prod.txt` → `L1b failed_jobs 2026-03-12 22:40:38 NULL 1` · `L1b jobs 2026-03-12 22:40:38 NULL 1`.
   - Rattachements : R1 et #192 portent bien la cause (`gh issue view 192 --json body --jq .body | grep -n "hors 2xx"` → `7:- Une réponse INSEE hors 2xx crée une ligne companies à siren='' …`). Mais R1 ne parle que des annonces (`grep -n -E '^\| R1 ' database/audit/reparations.md` → « Rendre à leur entreprise les annonces d'un SIREN dont l'appel INSEE échoue, et reprendre les 102058 annonces de l'entreprise au SIREN vide (à découper de #192) »), pas de la ligne provisoire « SIREN … (synchronisation en cours…) » que le widget laisserait (`CompanyLookupController.php:106`) : à ajouter à R1 ou à #192. #202 vise la route `POST /companies/{siren}/sync` sans validation ni limite, l'autre envoi du job, pas l'échec pris pour un succès (`gh issue view 202 --json body --jq .body | grep -n -i sync` → `11:- POST /companies/{siren}/sync et GET /api/companies/{siren} ne valident pas le SIREN ; sync n'a ni throttle ni écran qui l'appelle …`) : à citer avec ce défaut, ou à retirer de (1).
   - Correction proposée : « (1) Latent (aucun job jamais envoyé en prod) : un échec de `SyncCompanyJob` (INSEE hors 2xx) passerait pour un succès, sans ligne dans `failed_jobs` ; l'entreprise ajoutée resterait « synchronisation en cours… » et ses données iraient à l'entreprise au SIREN vide — R1 (à étendre à la ligne provisoire), #192. La route `POST /companies/{siren}/sync`, sans validation ni limite, est un défaut de sécurité connu — #202. »

3. **(2) La date d'arrivée du worker en prod est connue : le 2026-10-04 à 09:24 UTC.**
   - Fiche : « Aucun worker en prod jusqu'au premier déploiement après le 2026-10-04 » ; preuves Q6 : « date de mise en prod inconnue (question 5 du fichier de travail) ».
   - Juste : l'étiquette `v0.61.0`, que `deploy.yml` pose à la fin d'un déploiement réussi, date ce déploiement du 2026-10-04 à 09:24:31 UTC (11:24 Paris). Il porte `039ec22`, premier commit de `main` à lancer `queue:work` ; le déploiement précédent, `5cd585c`, n'en avait pas. `git show v0.61.0 --no-patch --date=iso-strict | grep -E "^tag |^Date:"` → `tag v0.61.0` · `Date: 2026-10-04T09:24:31+00:00` (étiquette) · `Date: 2026-10-04T11:16:35+02:00` (commit) ; `git show c5c6153 -- .github/workflows/deploy.yml | grep -n "Chaque déploiement réussi pose un tag v0"` → `19:-      # Chaque déploiement réussi pose un tag v0.N.0 : le dernier est le commit en prod. Un commit` ; `git show 039ec22:docker-compose.prod.yml | grep -c "queue:work"` → `1` ; `git show 5cd585c:docker-compose.prod.yml | grep -c "queue:work"` → `0`.
   - Correction proposée : « Aucun worker en prod jusqu'au déploiement du 2026-10-04 à 09:24 UTC (étiquette `v0.61.0`) : réparé, sans effet, aucun job n'ayant jamais été envoyé ».


### Doutes

1. **« Table créée le » n'est pas la date de la migration.** La même migration crée `jobs` (l. 14), puis `job_batches` (l. 24), puis `failed_jobs` (l. 37) ; en prod, `job_batches` date de 22:39:02 et `jobs` et `failed_jobs` de 22:40:38, 96 s plus tard ; `cache_locks` (22:38:59) précède `password_reset_tokens` (22:39:02), et `migrations` (22:40:38) et `users` (22:40:39) viennent en dernier, à l'inverse d'un `migrate`. `CREATE_TIME` donne la création ou la dernière reconstruction par MySQL, ici dans un ordre qu'aucune migration ne produit (supposé : restauration d'une copie le 2026-03-12). `grep -P '^L1b\t' database/audit/complement-divers-laravel-prod.txt | cut -f2,3` → `cache_locks 2026-03-12 22:38:59` · `failed_jobs 2026-03-12 22:40:38` · `job_batches 2026-03-12 22:39:02` · `jobs 2026-03-12 22:40:38` · `migrations 2026-03-12 22:40:38` · `password_reset_tokens 2026-03-12 22:39:02` · `sessions 2026-03-12 22:39:03` · `users 2026-03-12 22:40:39` ; `grep -n -E "Schema::create" database/migrations/0001_01_01_000002_create_jobs_table.php` → `14: … 'jobs'` · `24: … 'job_batches'` · `37: … 'failed_jobs'`. Sans effet sur la conclusion : aucun job inséré depuis le 2026-03-12 à 22:40:38 UTC, `TRUNCATE` à la main exclu par l'utilisateur (preuves, § Réponses du 2026-10-26).
2. **(preuves Q7) Le compteur de dev à 2 ne vient pas de la copie de la prod.** Preuves : « compteur 2, soit une insertion depuis la recréation de la table (2026-08-17 15:07:59), soit un compteur porté par la copie de la prod : cause inconnue ». La prod était à 1 le 2026-10-26, sur une table de 2026-03-12 ; un compteur InnoDB ne recule pas sans `TRUNCATE` ni reconstruction (supposé : comportement documenté de MySQL 8) : il valait 1 le 2026-08-17, et la copie ne pouvait pas porter 2. Reste une insertion en dev après la restauration. `grep -P '^L1b\tjobs\t' database/audit/complement-divers-laravel-prod.txt` → `L1b jobs 2026-03-12 22:40:38 NULL 1` ; dev : `SELECT auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'jobs'` (avec `information_schema_stats_expiry = 0`) → `2`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### jobs$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Couverture : pilote `database`, `QUEUE_CONNECTION` non transmis aux conteneurs).
2. Corrigée dans la fiche (Fiabilité (1) : latent, aucun job jamais envoyé ; R1, #192, #202).
3. Corrigée dans la fiche (Fiabilité (2) : worker en prod depuis le 2026-10-04 à 09:24 UTC).

## Vérifications de la fusion (2026-10-25)

1. Q1 — colonnes, index `queue`, date de recréation (2026-08-17 15:07:59), compteur de dev 2,
   migration du premier commit, `$R` l. 20 : identiques à 15:20.
2. Q2 — `config/queue.php` l. 16, 41-43, `queue.default` de dev, lignes de `DatabaseQueue` (232-234,
   246-270, 357, 423-424, 439-465), `AdminStatusService` l. 420, `Admin.tsx` l. 325-326 :
   identiques.
3. Q3 — inventaire : un job, deux envois (l. 133 et 115) ; dossiers `app/Mail`, `app/Notifications`,
   `app/Events` absents ; `RecordCronRun` hors file : identiques. **Précisé** : le widget passe aussi
   en `manual` un SIREN déjà présent, sans job, et un SIREN seulement retiré donne une erreur 500
   (déjà dans `companies.md` W4, #192).
4. Q3 — route de synchronisation sans appelant ni limite, `reparations.md` l. 89 : identiques.
   Commandes du worker en prod (l. 105) et en dev (l. 75) : identiques.
5. Q3 — jobs disparus : identiques. **Précisé** : « jamais tourné en prod » pour
   `ProcessCsvImportJob` repose sur un supposé (compteur de `csv_imports` à 1) et sur l'absence de
   worker avant octobre.
6. Q5 — **corrigé** : le relevé disait le worker « redémarre chaque heure » ; il s'arrête après une
   heure de marche (`Worker.php` l. 367) et Docker le relance (`restart: unless-stopped`) ; la photo
   « Up 9 minutes vers 10:51 » n'est pas rejouable (démarré à 15:11:56 lors de la fusion).
7. Q6 — `58a0696`, `685b7c7`, fusions sur `main` (`5cd585c` sans worker, `039ec22` avec) : identiques ;
   **précisé** : `feca9be` (2025-12-05) n'ajoute que le scheduler de dev, `58a0696` ajoute aussi le
   worker de dev.
8. Q7 — EN2, `companies.md` l. 884-886 et 346, `deleted_at` 0 au 2026-10-20 : identiques.
   **Corrigé** : le relevé disait « seule une cible retirée du suivi, repassée `bodacc`, aurait perdu
   la trace » ; une non-cible retirée du suivi puis effacée par `companies:purge` 90 jours après la
   perdrait aussi. **Précisé** : la synchronisation ne touche pas `source` (`upsertFromDto()`), ce qui
   fonde la lecture des lignes `manual`.
9. Q7 — `DB/`, `--skip-log-bin` (l. 130), `@@log_bin` à 0, 0 ligne en dev : identiques.
10. Q8 (3) — `CompanySynchronizer` l. 17-24, `IdentiteInseeTest`, `companies.md` l. 226-232,
    `reparations.md` l. 17 et 81 : identiques.
