# bodacc_scan_jobs

Preuves fusionnées des relevés A et B (#288, étape 3 de `database/audit/METHODE.md`), 2026-10-20.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT` et `SHOW` seulement). Prod = `database/audit/mesures-prod-2026-10-20.txt`.
Heures en UTC, sauf « Paris ». Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- Colonnes (dev) : `status` est un ENUM de quatre valeurs, `pending` par défaut ;
  `last_page_processed` vaut 0 par défaut ; `total_records_found` et `total_pages` sont des
  entiers nullables sans défaut ; les quatre dates sont des `timestamp NULL`.
  `echo "SHOW CREATE TABLE bodacc_scan_jobs\G" | $DB`
  ```
  `scan_year` int NOT NULL,
  `type_annonce` varchar(50) … NOT NULL,
  `status` enum('pending','running','done','failed') … NOT NULL DEFAULT 'pending',
  `last_page_processed` int NOT NULL DEFAULT '0',
  `total_records_found` int DEFAULT NULL,
  `total_pages` int DEFAULT NULL,
  `started_at` timestamp NULL DEFAULT NULL,
  `completed_at` timestamp NULL DEFAULT NULL,
  `error_message` text …,
  ```
- Index (dev) : clé primaire, `status`, et `(scan_year, type_annonce)` en index simple, pas
  UNIQUE. Aucune clé étrangère. Compteur `AUTO_INCREMENT=16`.
  Même commande.
  ```
  PRIMARY KEY (`id`),
  KEY `bodacc_scan_jobs_status_index` (`status`),
  KEY `bodacc_scan_jobs_scan_year_type_annonce_index` (`scan_year`,`type_annonce`)
  ) ENGINE=InnoDB AUTO_INCREMENT=16
  ```
- Une seule migration, jamais modifiée, inscrite au lot 12 dans la table `migrations` de dev ;
  aucune autre migration ne nomme la table.
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2026_03_03_100004_create_bodacc_scan_jobs_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%scan_jobs%';" | $DB` ;
  `git grep -l bodacc_scan_jobs -- database/migrations`
  ```
  2e51152 2026-03-03
  2026_03_03_100004_create_bodacc_scan_jobs_table	12
  database/migrations/2026_03_03_100004_create_bodacc_scan_jobs_table.php
  ```
- Schéma de prod non lu (supposé identique : la table de dev vient d'une restauration, Q7).

## Q2 — Modèle

- `app/Models/BodaccScanJob.php` : `$table = 'bodacc_scan_jobs'` ; `$fillable` = les 9 colonnes
  métier ; `$casts` : `scan_year`, `last_page_processed`, `total_records_found`, `total_pages` en
  `integer`, `started_at` et `completed_at` en `datetime`. Ni relation, ni scope, ni
  `SoftDeletes`, ni `booted()`.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/BodaccScanJob.php`
  ```
  'total_pages' => 'integer',
  'started_at' => 'datetime',
  'completed_at' => 'datetime',
  ```
- Le code n'écrit que des valeurs de l'ENUM ; `type_annonce` ne prend que les clés de
  `BodaccScanService::SCAN_TYPES`.
  `grep -n -E "'status' +=> '[a-z]+'" app/Services/BodaccScanService.php app/Console/Commands/BodaccScanYearCommand.php` ;
  `sed -n 29,33p app/Services/BodaccScanService.php`
  ```
  BodaccScanYearCommand.php:201: ->update(['status' => 'pending', …
  BodaccScanService.php:117: 'status' => 'running',
  BodaccScanService.php:203: $job->update(['status' => 'done', …
  BodaccScanService.php:211: 'status' => 'failed',
  BodaccScanService.php:560: ['status' => 'pending', 'last_page_processed' => 0]
  'bodacc_a' => 'vente', 'bodacc_b_modif' => 'modification', 'bodacc_b_rad' => 'radiation',
  ```
- `increment()` sur une colonne `NULL` laisse `NULL` en base (`col = col + n`), alors que le
  modèle en mémoire passe à `n` et marque la valeur comme enregistrée : aucune sauvegarde
  ultérieure du modèle ne la réécrit.
  `sed -n 4044p vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` ;
  `sed -n '1054,1056p;1073p' vendor/laravel/framework/src/Illuminate/Database/Eloquent/Model.php` ;
  `echo "SELECT NULL + 5, COALESCE(NULL, 0) + 5;" | $DB`
  ```
  $columns[$column] = $this->raw("{$this->grammar->wrap($column)} + $amount");
  : $this->{$column} + ($method === 'increment' ? $amount : $amount * -1);
  $this->syncOriginalAttribute($column);
  NULL	5
  ```
- La paire `(scan_year, type_annonce)` sert de clé sans contrainte UNIQUE : `firstOrCreate`,
  `resumeFrom` et `saveCheckpoint` la lisent ou l'écrivent, ce dernier sur toutes les lignes de
  la paire. Aucun doublon en dev (15 lignes = 5 années × 3 types).
  `sed -n '500,502p;556,561p' app/Services/BodaccScanService.php` ;
  `echo "SELECT scan_year, type_annonce, COUNT(*) FROM bodacc_scan_jobs GROUP BY 1, 2 HAVING COUNT(*) > 1;" | $DB`
  ```
  BodaccScanJob::where('scan_year', $this->currentYear)
      ->where('type_annonce', $type)
      ->update(['last_page_processed' => $month * 1000 + $page]);
  return BodaccScanJob::firstOrCreate(
      ['scan_year' => $this->currentYear, 'type_annonce' => $scanType],
  (aucune ligne)
  ```
- `last_page_processed` porte un point de reprise `mois × 1000 + page` (13000 : année
  parcourue), pas un numéro de page ; Admin le divise pourtant par `total_pages` pour sa barre.
  `sed -n 498,502p app/Services/BodaccScanService.php` ; `sed -n 199,204p resources/js/pages/Admin.tsx`
  ```
  ->update(['last_page_processed' => $month * 1000 + $page]);
  if (!job.total_pages || job.total_pages === 0) return null;
  Math.round(((job.last_page_processed ?? 0) / job.total_pages) * 100),
  ```

## Q3 — Écrivains

- Le code lu est celui de la prod : la branche ne touche aucun fichier de code, le repère de
  déploiement local est `origin/main`, et `origin/preprod` n'a rien changé depuis aux fichiers
  cités ici (supposé : références locales à jour, rien n'a été rapatrié du dépôt distant).
  `git log --format=%h origin/preprod..HEAD -- app database/migrations database/seeders bootstrap routes resources config tests composer.lock` ;
  `git rev-parse --short 'deploy-20261016-124839^{commit}'` ; `git rev-parse --short origin/main` ;
  `git log deploy-20261016-124839..origin/preprod -- app/Services/BodaccScanService.php app/Console/Commands app/Models app/Services/AdminStatusService.php app/Http/Controllers/ModuleCessions app/Repository bootstrap/app.php resources/js/pages database/migrations`
  ```
  (vide)
  19cd09a
  19cd09a
  (vide)
  ```
- W1 — `ensureJobRecord()` crée la ligne au premier passage d'un type, avec `pending` et 0 :
  `total_records_found` et `total_pages` naissent `NULL`.
  `sed -n 556,561p app/Services/BodaccScanService.php`
  ```
  return BodaccScanJob::firstOrCreate(
      ['scan_year' => $this->currentYear, 'type_annonce' => $scanType],
      ['status' => 'pending', 'last_page_processed' => 0]
  ```
- W2 — chaque passe, y compris `--dry-run` et passe d'un mois, pose `running` et, la première
  fois seulement, `started_at`.
  `sed -n 116,119p app/Services/BodaccScanService.php`
  ```
  $job->update([
      'status'     => 'running',
      'started_at' => $job->started_at ?? now(),
  ```
- W3 — à la page 1 de chaque mois, y compris `--dry-run`, deux `increment()` (sans effet en base
  sur `NULL`, Q2).
  `sed -n 136,139p app/Services/BodaccScanService.php`
  ```
  if ($page === 1) {
      $job->increment('total_records_found', $result['nhits']);
      $job->increment('total_pages', $totalPages);
  ```
- W4 — `saveCheckpoint()` écrit le point de reprise après chaque page (l. 176) et en fin de mois
  (l. 192, `mois + 1, 0`), sans garde `--dry-run` ; le builder Eloquent ajoute `updated_at`.
  `grep -n -E 'this->saveCheckpoint\(|function saveCheckpoint' app/Services/BodaccScanService.php` ;
  `sed -n 1264,1266p vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php`
  ```
  176:  $this->saveCheckpoint($scanType, $month, $page);
  192:  $this->saveCheckpoint($scanType, $month + 1, 0);
  498:  public function saveCheckpoint(string $type, int $month, int $page): void
  return $this->toBase()->update($this->addUpdatedAtColumn($values));
  ```
- W5 — `done`, `completed_at`, `error_message = null`, seulement sur une passe complète hors
  `--dry-run`.
  `sed -n 202,204p app/Services/BodaccScanService.php`
  ```
  if (!$dryRun && $onlyMonth === null) {
      $job->update(['status' => 'done', 'completed_at' => now(), 'error_message' => null]);
  ```
- W6 — `failed` et `error_message`, seulement sur une passe complète.
  `sed -n 209,213p app/Services/BodaccScanService.php`
  ```
  if ($onlyMonth === null) {
      $job->update([
          'status'        => 'failed',
          'error_message' => $e->getMessage(),
  ```
- W7 — après toute passe d'un mois, le `finally` rétablit la photo prise avant la passe (statut,
  point de reprise, totaux, dates, erreur) et avance `updated_at`. Les passes d'un mois viennent
  de `--month`, de `--refresh` et de `bodacc:backfill`, qui appelle `scanYear()` mois par mois.
  `sed -n '100,108p;226,228p' app/Services/BodaccScanService.php` ;
  `sed -n 122p app/Console/Commands/BodaccBackfillCommand.php`
  ```
  $snapshot = $onlyMonth === null ? null : [ 'status' => $job->status, 'last_page_processed' => …
  if ($snapshot !== null) {
      BodaccScanJob::whereKey($job->getKey())->update($snapshot);
  $service->scanYear($year, $scanType, $dryRun, $onProgress, $month);
  ```
- W8 — `--force` (passe complète seulement) remet les lignes `done` de l'année à `pending`, 0,
  `total_pages` `NULL`, `total_records_found` 0.
  `sed -n 196,201p app/Console/Commands/BodaccScanYearCommand.php`
  ```
  if ($force && $onlyMonth === null) {
      …->where('status', 'done')
      ->update(['status' => 'pending', 'last_page_processed' => 0, 'total_pages' => null, 'total_records_found' => 0]);
  ```
- W9 — un test crée des lignes, en base de test seulement.
  `sed -n 419p tests/Unit/Services/BodaccScanServiceTest.php`
  ```
  BodaccScanJob::create([
  ```
- Ordre de parcours : une passe complète `scanYear($year, 'all')` traite chaque type sur les mois
  1 à 12 avant le type suivant ; `bodacc:backfill` parcourt année, puis type, puis mois, et
  n'appelle `scanYear()` que pour un mois à la fois.
  `sed -n '76p;82p;113,114p;122p' app/Services/BodaccScanService.php` ;
  `sed -n '66p;86p;90p' app/Console/Commands/BodaccBackfillCommand.php`
  ```
  $scanTypes = $type === 'all' ? array_keys(self::SCAN_TYPES) : [$type];
  foreach ($scanTypes as $scanType) {
  $loopStart = $onlyMonth ?? $startMonth;
  $loopEnd   = $onlyMonth ?? 12;
  for ($month = $loopStart; $month <= $loopEnd; $month++) {
  foreach ($years as $year) {
  foreach ($scanTypes as $scanType) {
  for ($month = 1; $month <= 12; $month++) {
  ```
- Déclencheurs : un cron à 21:00 Paris sur l'année courante (`date('Y')`) ; à la main
  `bodacc:scan-year` et `bodacc:backfill` (défaut `--from=2022`), ce dernier sans cron.
  `docker compose exec -T app php artisan schedule:list | grep scan-year` ;
  `sed -n 252,256p bootstrap/app.php` ; `grep -c backfill bootstrap/app.php` ;
  `sed -n 16p app/Console/Commands/BodaccBackfillCommand.php`
  ```
  0    21 * * *  php artisan bodacc:scan-year 2026 --resume --refresh=2
  $schedule->command('bodacc:scan-year '.date('Y').' --resume --refresh=2')
      ->dailyAt('21:00') ->timezone('Europe/Paris') ->withoutOverlapping(180) ->runInBackground()
  0
  {--from=2022         : Année de début du backfill (incluse)}
  ```
- Aucun autre écrivain : pas de SQL brut sur la table (seul le `COUNT` d'Admin), pas de seeder,
  factory, observateur ni purge ; les autres utilisateurs du service n'appellent que
  `enrichWithSirene()`.
  `git grep -n -i -E "(insert into|update|delete from|replace into|truncate( table)?|join|from)\s+\`?bodacc_scan_jobs" -- app bootstrap routes database config` ;
  `git grep -n -i -E "BodaccScanJob|scan_jobs" -- database/seeders database/factories` ;
  `git grep -n -E "Prunable|MassPrunable|model:prune" -- app bootstrap config routes` ;
  `git grep -l BodaccScanService -- app` puis, par fichier, `grep -o -E '\->(scanYear|saveCheckpoint|resumeFrom|isYearComplete|enrichWithSirene)\('`
  ```
  app/Services/AdminStatusService.php:155: UNION ALL SELECT 'bodacc_scan_jobs', COUNT(*) FROM bodacc_scan_jobs
  (vide)
  (vide)
  BodaccBackfillCommand.php : ->isYearComplete( ->scanYear(
  BodaccScanYearCommand.php : ->enrichWithSirene( ->scanYear(
  EnrichBodaccSireneCommand.php : ->enrichWithSirene(
  ReenrichCessionNafCommand.php : ->enrichWithSirene(
  CessionsEnrichmentController.php : ->enrichWithSirene(
  ```

## Q4 — Lecteurs

- R1 — le service lit le statut (saut d'un type `done` sur une passe complète), la photo d'une
  passe d'un mois, le point de reprise d'une ligne non `done`, et le statut des trois types pour
  `bodacc:backfill --skip-existing`.
  `sed -n '86p;513,516p;542,546p' app/Services/BodaccScanService.php` ;
  `sed -n 68p app/Console/Commands/BodaccBackfillCommand.php`
  ```
  if ($job->status === 'done' && $onlyMonth === null) {
  $job = BodaccScanJob::where('scan_year', $this->currentYear) ->where('type_annonce', $type) ->whereNotIn('status', ['done'])
  $job = BodaccScanJob::where('scan_year', $year) ->where('type_annonce', $scanType) ->first();
  if (!$job || $job->status !== 'done') {
  if ($skipExist && $service->isYearComplete($year)) {
  ```
- R2 — `showExistingCheckpoints()` lit six colonnes, dont `total_pages`, qu'il n'affiche pas ;
  appelé à chaque cron (`--resume`). Un `NULL` de `total_records_found` y sort en 0.
  `sed -n '210,211p;376p;385,391p' app/Console/Commands/BodaccScanYearCommand.php`
  ```
  if ($this->option('resume')) { $this->showExistingCheckpoints($year, $type);
  ->get(['type_annonce', 'status', 'last_page_processed', 'total_pages', 'total_records_found', 'started_at'])
  $j->type_annonce, $j->status, $position, number_format((int) $j->total_records_found), $j->started_at?->format('d/m H:i') ?? '—',
  ```
- R3 — `StatsController::buildVueEnsembleData()` met cinq colonnes sous `scan_status`, dans le
  cache `module_cessions_vue_ensemble_{year}` (600 s), servi en prop `vue_ensemble` de
  `GET /module-cessions` et en JSON par `GET /api/module-cessions/vue-ensemble`. La page déclare
  `scan_status` mais ne lit que deux autres champs de `vue_ensemble`.
  `sed -n '142p;165p;251,255p' app/Http/Controllers/ModuleCessions/StatsController.php` ;
  `grep -n -o -E "vue_ensemble\.[a-z_]+(\.[a-z_]+)?" resources/js/pages/ModuleCessions/Dashboard.tsx` ;
  `grep -n "scan_status" resources/js/pages/ModuleCessions/Dashboard.tsx`
  ```
  'vue_ensemble' => $this->buildVueEnsembleData($year),
  return Cache::remember(CacheKeys::cessionsVueEnsemble($year), 600, function () use ($year) {
  $scanStatus = $statusQuery->get(['type_annonce', 'status', 'scan_year', 'total_records_found', 'completed_at']);
  168:vue_ensemble.signaux_recents
  246:vue_ensemble.intersection.pct_cessions
  249:vue_ensemble.intersection.pct_cessions
  52:    scan_status: Array<{
  ```
- R4 — `StatsController::scanJobs()` sert toutes les colonnes affichables en JSON
  (`GET /api/module-cessions/scan-jobs`) ; aucun appelant front des deux API ci-dessus.
  `sed -n 303,311p app/Http/Controllers/ModuleCessions/StatsController.php` ;
  `git grep -n -o -E "api/module-cessions/[A-Za-z0-9_/\${}.-]*" -- resources/js` ;
  `git grep -n -E "route\('module-cessions\.(vue-ensemble|stats|scan-jobs)" -- resources app tests`
  ```
  $jobs = BodaccScanJob::orderBy('scan_year', 'desc') ->orderBy('type_annonce') ->get([ 'id', 'scan_year', … 'updated_at', ]);
  CessionDetail.tsx:361:api/module-cessions/cessions/${cession.siren}/enrich/${type}
  Entreprises.tsx:432:api/module-cessions/entreprises/export
  (vide)
  ```
- R5 — `AdminStatusService::getStatus()` lit toutes les lignes en direct, sans cache, pour
  `GET /api/admin/status` (groupe `auth`), chargé par `fetch` dans `Admin.tsx`, carte « Jobs de
  scan BODACC ».
  `sed -n 46,52p app/Services/AdminStatusService.php` ; `sed -n '14p;59p' routes/web.php` ;
  `sed -n '229p;537p' resources/js/pages/Admin.tsx`
  ```
  $scanJobs = BodaccScanJob::orderByDesc('scan_year') ->orderBy('type_annonce') ->get([ … ]);
  Route::middleware('auth')->group(function () {
  Route::get('/api/admin/status', [AdminController::class, 'status'])->name('api.admin.status');
  fetch('/api/admin/status')
  Jobs de scan BODACC
  ```
- Ce que la carte affiche : badge (`running` « En cours… », `done` « Terminé ») ; « N annonces » si
  `total_records_found` n'est pas nul ; « p. x/y » si `total_pages` n'est pas nul ; la date
  `completed_at ?? updated_at` ; la barre seulement si `total_pages` est non nul et différent de 0 ;
  `error_message` dans un encadré rouge.
  `sed -n '185,186p;568,569p;577,578p;590,592p;597,600p' resources/js/pages/Admin.tsx`
  ```
  running: { cls: 'bg-blue-100 text-blue-700', label: 'En cours…' },
  done: { cls: 'bg-green-100 text-green-700', label: 'Terminé' },
  {job.total_records_found !== null && (
  {job.total_pages !== null && (
  {formatDate( job.completed_at ?? job.updated_at,
  <ScanProgress job={job} />
  {job.error_message && ( <div className="mt-2 rounded border border-red-200 bg-red-50 …
  ```
- R6 — `fetchTableCounts()` compte les lignes, dans le cache `admin.status.aggregates` (600 s,
  réchauffé toutes les 4 min), pour la tuile « Jobs de scan BODACC ».
  `sed -n '19p;26p;155p;199p' app/Services/AdminStatusService.php` ;
  `docker compose exec -T app php artisan schedule:list | grep admin:warm`
  ```
  const AGGREGATES_TTL = 600;
  [$companies, $bodacc, $tableCounts] = Cache::remember(CacheKeys::ADMIN_STATUS_AGGREGATES, self::AGGREGATES_TTL, fn () => [
  UNION ALL SELECT 'bodacc_scan_jobs',    COUNT(*) FROM bodacc_scan_jobs
  ['table' => 'bodacc_scan_jobs',   'label' => 'Jobs de scan BODACC', …
  */4  *  * * *  php artisan admin:warm-status
  ```
- Aucun export, score ni valorisation ne lit la table ; seul `BodaccScanServiceTest` la teste.
  `git grep -n -E "BodaccScanJob|bodacc_scan_jobs" -- app | cut -d: -f1 | sort -u` ;
  `git grep -l -E "BodaccScanJob|bodacc_scan_jobs|scan-jobs" -- tests`
  ```
  app/Console/Commands/BodaccScanYearCommand.php
  app/Http/Controllers/ModuleCessions/StatsController.php
  app/Models/BodaccScanJob.php
  app/Services/AdminStatusService.php
  app/Services/BodaccScanService.php
  tests/Unit/Services/BodaccScanServiceTest.php
  ```

## Q5 — Fraîcheur

- Le cron de 21:00 Paris ne touche que l'année courante : `refreshMonths()` rend une liste vide
  pour une autre année, et l'année du cron suit `date('Y')`. Les lignes des années passées ne sont
  plus écrites par aucun cron.
  `sed -n 165,174p app/Console/Commands/BodaccScanYearCommand.php`
  ```
  private function refreshMonths(int $year, int $count): array
  {
      if ($year !== (int) date('Y')) {
          return [];
      }
      $end = (int) date('n');
      return range(max(1, $end - $count + 1), $end);
  ```
- `--resume` saute une ligne `done` (Q4 R1) ; aucune passe `--force` n'est planifiée ; les deux
  passes `--refresh` rétablissent ensuite la photo : seul `updated_at` change. Journal de dev du
  2026-10-19 :
  `grep -E "^\[2026-10-19 19:" storage/logs/laravel.log | grep -E "déjà complété|terminé pour|scan-year COMPLETED"`
  ```
  [2026-10-19 19:00:00] BodaccScan: type bodacc_a/2026 déjà complété, ignoré.
  [2026-10-19 19:00:35] BodaccScan: type bodacc_b_modif/2026 déjà complété, ignoré.
  [2026-10-19 19:01:10] BodaccScan: type bodacc_b_rad/2026 déjà complété, ignoré.
  [2026-10-19 19:02:39] BodaccScan: mois 9/2026 terminé pour bodacc_a …
  [2026-10-19 19:08:07] BodaccScan: mois 10/2026 terminé pour bodacc_a …
  [2026-10-19 19:10:35] BodaccScan: mois 10/2026 terminé pour bodacc_b_modif …
  [2026-10-19 19:13:13] BodaccScan: mois 10/2026 terminé pour bodacc_b_rad …
  [2026-10-19 19:13:13] ✅ bodacc:scan-year COMPLETED at 2026-10-19 19:13:13
  ```
- Les `updated_at` des lignes 2026 sont ceux de ces fins de passe (dev) ; en prod, le maximum de
  `updated_at` est du même soir, celui de `completed_at` du 2026-08-18.
  `echo "SELECT id, completed_at, updated_at FROM bodacc_scan_jobs WHERE scan_year = 2026;" | $DB` ;
  `grep -n '^bodacc_scan_jobs' database/audit/mesures-prod-2026-10-20.txt`
  ```
  13	2026-08-17 21:22:35	2026-10-19 19:08:07
  14	2026-08-18 04:25:39	2026-10-19 19:10:35
  15	2026-08-18 11:40:18	2026-10-19 19:13:13
  prod : "completed_at":["2026-03-04 00:18:57","2026-08-18 19:10:03"] … "updated_at":["2026-03-04 00:18:57","2026-10-19 19:11:45"]
  ```
- Dev : lignes 2024-2025 inchangées depuis le 2026-03-06, lignes 2022-2023 depuis le 2026-04-28.
  `echo "SELECT scan_year, MAX(updated_at) FROM bodacc_scan_jobs GROUP BY scan_year ORDER BY scan_year;" | $DB`
  ```
  2022	2026-04-27 20:58:57
  2023	2026-04-28 08:55:59
  2024	2026-03-06 00:44:18
  2025	2026-03-04 08:36:19
  2026	2026-10-19 19:13:13
  ```
- Une passe complète demande les mois 1 à 12 quelle que soit la date (Q3, ordre de parcours) : la
  passe complète de 2026 des 17-18/08 a donc demandé septembre à décembre avant leur publication
  (supposé : réponses vides ; le journal de dev commence le 2026-08-24).
  `head -c 22 storage/logs/laravel.log`
  ```
  [2026-08-24 10:02:46]
  ```
- Caches : `module_cessions_vue_ensemble_{year}` (600 s) n'a aucune commande de réchauffage et se
  calcule dans la requête HTTP ; `admin.status.aggregates` (600 s) est réchauffé toutes les
  4 min ; R4 et R5 sont lus en direct.
  `git grep -n -E "cessionsVueEnsemble|buildVueEnsembleData|vue_ensemble" -- app/Console bootstrap`
  ```
  (vide)
  ```

## Q6 — Historique

- `b7d7a35` (2026-03-03 13:22 +0100) : premier écrivain ; les totaux sont posés par `update()` à
  la première page, donc non nuls ; `done` n'efface pas `error_message`.
  `git show b7d7a35:app/Services/BodaccScanService.php | grep -n -E "total_records_found|'total_pages'|'done'"`
  ```
  115:  'total_records_found' => $result['nhits'],
  116:  'total_pages'         => $totalPages,
  162:  $job->update(['status' => 'done', 'completed_at' => now()]);
  ```
- `685606f` (2026-03-03 22:19 +0100) : totaux par `increment()`, aussi sur le mois de reprise ;
  `--force` remet `total_pages` à `NULL` et `total_records_found` à 0.
  `git show 685606f -- app/Services/BodaccScanService.php app/Console/Commands/BodaccScanYearCommand.php | grep -E "^\+.*(increment\(|'total_pages' => null|\\\$page === 1)"`
  ```
  +  ->update(['status' => 'pending', 'last_page_processed' => 0, 'total_pages' => null, 'total_records_found' => 0]);
  +  if ($page === 1 || ($month === $startMonth && $page === $startPage)) {
  +      $job->increment('total_records_found', $result['nhits']);
  +      $job->increment('total_pages', $totalPages);
  ```
- `6c2dcc7` (2026-03-16) : passes d'un mois (`$onlyMonth`), qui sautent la garde `done` et ne
  posent jamais `done` ; condition réduite à `$page === 1` ; création de `bodacc:backfill`.
  `git show 6c2dcc7 -- app/Services/BodaccScanService.php | grep -E "^[+-].*(status === 'done'|if \(\\\$page === 1|!\\\$dryRun && \\\$onlyMonth)"` ;
  `git log --format='%h %ad' --date=short --diff-filter=A -- app/Console/Commands/BodaccBackfillCommand.php`
  ```
  -            if ($job->status === 'done') {
  +            if ($job->status === 'done' && $onlyMonth === null) {
  +                        if ($page === 1) {
  +                if (!$dryRun && $onlyMonth === null) {
  6c2dcc7 2026-03-16
  ```
- `6455110` (2026-03-31) : `done` efface désormais `error_message`.
  `git show 6455110 -- app/Services/BodaccScanService.php | grep -E "^[+-].*'done'"`
  ```
  -  $job->update(['status' => 'done', 'completed_at' => now()]);
  +  $job->update(['status' => 'done', 'completed_at' => now(), 'error_message' => null]);
  ```
- Code en vigueur le 2026-04-27 : `2b69423`, dernier commit du service avant cette date, au même
  contenu que `96af87f`, dernier commit de `preprod` avant cette date. Une passe d'un mois y
  pose `running`, avance le point de reprise, ne pose jamais `done`, et `failed` n'y est pas gardé ;
  aucune photo.
  `git log -1 --format='%h %ad' --date=iso --before='2026-04-27 15:00' origin/preprod -- app/Services/BodaccScanService.php` ;
  `git rev-list -n1 --before='2026-04-27 15:00' origin/preprod` ;
  `git diff --stat 2b69423 96af87f -- app/Services/BodaccScanService.php app/Console/Commands/BodaccScanYearCommand.php app/Console/Commands/BodaccBackfillCommand.php` ;
  `git show 2b69423:app/Services/BodaccScanService.php | grep -n -E "status === 'done'|'running'|saveCheckpoint\(\\\$|!\\\$dryRun && |'failed'|snapshot"`
  ```
  2b69423 2026-04-24 18:46:25 +0200
  96af87f
  (vide)
  103:  if ($job->status === 'done' && $onlyMonth === null) {
  118:  'status'     => 'running',
  177:  $this->saveCheckpoint($scanType, $month, $page);
  193:  $this->saveCheckpoint($scanType, $month + 1, 0);
  203:  if (!$dryRun && $onlyMonth === null) {
  209:  'status'        => 'failed',
  (aucune ligne « snapshot »)
  ```
- `cf3dec0` (2026-08-12) ajoute le cron annuel ; il n'arrive sur `main` que le 2026-08-17 à
  14:48 +0200 (`28a4e5c`), avec `8aa96b2` ; la fusion précédente vers `main` (`6d3584b`,
  2026-06-08) ne le contient pas. La prod se déploie depuis `main` (`DEPLOY.md:92-95`).
  `git log --format='%h %ad' --date=iso -S"bodacc:scan-year" -- bootstrap/app.php` ;
  `git merge-base --is-ancestor cf3dec0 28a4e5c && echo oui` ; `git merge-base --is-ancestor cf3dec0 '28a4e5c^1' || echo non` ;
  `git log -1 --format='%h %ad' --date=iso 28a4e5c` ; `git log -1 --format='%h %ad' --date=short '28a4e5c^1'`
  ```
  cf3dec0 2026-08-12 16:43:49 +0200
  oui
  non
  28a4e5c 2026-08-17 14:48:44 +0200
  6d3584b 2026-06-08
  ```
- `8aa96b2` (2026-08-17) : photo et rétablissement des passes d'un mois, `failed` et `--force`
  neutralisés sur ces passes, `--refresh=2` au cron.
  `git show --stat --format='%h %ad %s' --date=short 8aa96b2 -- app bootstrap` ;
  `git show 2b69423:app/Services/BodaccScanService.php | sed -n 207,211p`
  ```
  8aa96b2 2026-08-17 fix(bodacc): scan-year ne ramenait plus rien dès que l'année était marquée « done »
  } catch (\Throwable $e) {
      $job->update([
          'status'        => 'failed',
  ```
- Le commentaire du cron date du 17/08 des lignes 2026 « passées `done` le 14/08 à 10h31 ».
  `sed -n 244p bootstrap/app.php`
  ```
  // Constaté le 17/08/2026 : les jobs 2026 sont passés `done` le 14/08 à 10h31, et les runs
  ```

## Q7 — Mesures de prod

- Prod : 15 lignes, 0,05 Mo ; renseignées : `total_records_found` 3, `total_pages` 0,
  `completed_at` 9, `error_message` 3 ; `started_at` du 2026-03-03 18:02:18 au 2026-08-18 04:44:12.
  `grep -n '^bodacc_scan_jobs' database/audit/mesures-prod-2026-10-20.txt`
  ```
  4:bodacc_scan_jobs {"lignes":15,"taille_mo":0.05,"colonnes":{… "last_page_processed":15,"total_records_found":3,"total_pages":0,"started_at":15,"completed_at":9,"error_message":3 …},
  "dates":{"started_at":["2026-03-03 18:02:18","2026-08-18 04:44:12"],"completed_at":["2026-03-04 00:18:57","2026-08-18 19:10:03"],
  "created_at":["2026-03-03 18:02:18","2026-08-18 04:44:12"],"updated_at":["2026-03-04 00:18:57","2026-10-19 19:11:45"]}
  ```
- La base de dev a été restaurée le 2026-08-17 : 34 de ses 37 tables ont été recréées entre
  15:00:03 et 15:12:09, dans l'ordre alphabétique (`bodacc_scan_jobs` à 15:07:22) ; les 3 autres
  l'ont été plus tard. Les 12 lignes de 2022 à 2025 sont antérieures ; les 3 lignes 2026 ont été
  créées après, par le cron du soir même.
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT DATE(create_time) jour, COUNT(*), MIN(create_time), MAX(create_time) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' GROUP BY jour ORDER BY jour;" | $DB` ;
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT table_name, create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan_jobs';" | $DB` ;
  `echo "SELECT SUM(created_at < '2026-08-17 15:00'), MIN(IF(scan_year = 2026, created_at, NULL)), MAX(created_at) FROM bodacc_scan_jobs;" | $DB`
  ```
  2026-08-17	34	2026-08-17 15:00:03	2026-08-17 15:12:09
  2026-08-18	1	2026-08-18 14:40:07	2026-08-18 14:40:07
  2026-08-20	1	2026-08-20 09:01:29	2026-08-20 09:01:29
  2026-10-09	1	2026-10-09 22:45:00	2026-10-09 22:45:00
  bodacc_scan_jobs	2026-08-17 15:07:22
  12	2026-08-17 19:00:00	2026-08-18 04:25:39
  ```
- Supposé : les 12 lignes antérieures sont celles de la prod (mêmes extrêmes à la seconde :
  `started_at` et `created_at` minimaux 2026-03-03 18:02:18, `completed_at` minimal
  2026-03-04 00:18:57 ; mêmes comptes 3, 0 et 3 ; aucune comparaison ligne à ligne). Les 3 lignes
  2026 diffèrent : en prod, la dernière est créée à 04:44:12 le 2026-08-18, en dev à 04:25:39.
  (Levé le soir : les 12 lignes sont identiques ligne à ligne, M4 et M9, dernière section.)
- Dev, ligne par ligne :
  `echo "SELECT id, scan_year, type_annonce, status, last_page_processed, total_records_found, total_pages, started_at, completed_at, error_message IS NOT NULL, updated_at FROM bodacc_scan_jobs ORDER BY id;" | $DB`
  ```
  1  2025 bodacc_a       done    13000 56688  NULL 2026-03-03 18:02:18 2026-03-04 00:18:57 0 2026-03-04 00:18:57
  2  2025 bodacc_b_modif done    13000 682967 NULL 2026-03-03 18:02:19 2026-03-04 08:35:47 1 2026-03-04 08:35:47
  3  2025 bodacc_b_rad   done    13000 561166 NULL 2026-03-03 18:02:19 2026-03-04 08:36:19 1 2026-03-04 08:36:19
  4  2024 bodacc_a       done    13000 NULL   NULL 2026-03-04 15:14:14 2026-03-04 19:04:31 0 2026-03-04 19:04:31
  5  2024 bodacc_b_modif done    13000 NULL   NULL 2026-03-04 19:04:31 2026-03-05 04:23:29 0 2026-03-05 04:23:29
  6  2024 bodacc_b_rad   done    13000 NULL   NULL 2026-03-05 04:23:29 2026-03-06 00:44:18 1 2026-03-06 00:44:18
  7  2022 bodacc_a       running 13000 NULL   NULL 2026-04-27 15:41:42 NULL                0 2026-04-27 20:01:17
  8  2022 bodacc_b_modif running 13000 NULL   NULL 2026-04-27 15:52:20 NULL                0 2026-04-27 20:31:24
  9  2022 bodacc_b_rad   running 13000 NULL   NULL 2026-04-27 16:18:06 NULL                0 2026-04-27 20:58:57
  10 2023 bodacc_a       running 13000 NULL   NULL 2026-04-27 16:42:00 NULL                0 2026-04-28 07:58:46
  11 2023 bodacc_b_modif running 13000 NULL   NULL 2026-04-27 16:51:51 NULL                0 2026-04-28 08:27:56
  12 2023 bodacc_b_rad   running 13000 NULL   NULL 2026-04-27 17:15:26 NULL                0 2026-04-28 08:55:59
  13 2026 bodacc_a       done    13000 NULL   NULL 2026-08-17 19:00:00 2026-08-17 21:22:35 0 2026-10-19 19:08:07
  14 2026 bodacc_b_modif done    13000 NULL   NULL 2026-08-17 21:22:35 2026-08-18 04:25:39 0 2026-10-19 19:10:35
  15 2026 bodacc_b_rad   done    13000 NULL   NULL 2026-08-18 04:25:39 2026-08-18 11:40:18 0 2026-10-19 19:13:13
  ```
- Non mesuré en prod : statut, point de reprise et totaux ligne par ligne, doublons de la paire
  `(scan_year, type_annonce)`. (Corrigé le soir : mesurés par M4, aucun doublon ; dernière
  section.)

## Q8 — Fiabilité

- `total_pages` est nul sur toutes les lignes (prod : 0 renseignée sur 15), `total_records_found`
  sur 12 (prod : 3 sur 15). Cause : création à `NULL` (W1), `increment()` sur `NULL` (Q2), remise
  de `total_pages` à `NULL` par `--force` (W8). Preuves : Q2, Q3, Q7.
- Les 3 `total_records_found` renseignés sont les lignes 2025 (dev) et additionnent les `nhits`
  annoncés par l'API, pas des lignes stockées : `bodacc_scan` n'a pour 2025 que 45204 cessions,
  116815 modifications et 117554 radiations, en dev comme en prod.
  `echo "SELECT type_annonce, COUNT(*) FROM bodacc_scan WHERE scan_year = 2025 GROUP BY type_annonce;" | $DB` ;
  `grep -E "^(cession_fonds|modification|radiation)	2025" database/audit/complement-bodacc-prod.txt`
  ```
  cession_fonds	45204   modification	116815   radiation	117554   (dev)
  cession_fonds	2025	45204   modification	2025	116815   radiation	2025	117554   (prod)
  ```
- Supposé (déduit du code versionné, sans journal) : `total_records_found` renseigné avec
  `total_pages` nul ne sort, dans le code versionné, que d'un `--force` (685606f et suivants) suivi
  d'`increment()` ; et un mois repris entre le 03/03 et le 16/03/2026 a pu être compté deux fois
  (condition de `685606f`, Q6). Non chiffrable.
- `done` ne veut pas dire complet : au-delà de 10000 résultats, l'API répond HTTP 400, que
  `fetchBodaccPage()` lit comme une page vide (aucun test de `successful()`), puis le code passe
  au mois suivant. Journal de dev du 2026-10-19 (septembre puis octobre 2026) :
  `sed -n 270,275p app/Services/BodaccScanService.php` ;
  `grep -E "^\[2026-10-19 19:" storage/logs/laravel.log | grep 'BodaccScan API' | grep -E '"page":(1|101),' | grep -v bodacc_a`
  ```
  $response = $this->bodaccConnector->send($request);
  $data     = $response->json();
  "type":"bodacc_b_modif",…,"page":1,"start":0,"nhits":47303,…,"http_status":200
  "type":"bodacc_b_modif",…,"page":101,"start":10000,"nhits":0,…,"records":0,"http_status":400
  "type":"bodacc_b_rad",…,"page":1,"start":0,"nhits":62156,…,"http_status":200
  "type":"bodacc_b_rad",…,"page":101,"start":10000,"nhits":0,…,"http_status":400
  "type":"bodacc_b_modif",…,"page":1,"start":0,"nhits":30128,…  puis page 101 : http_status 400
  "type":"bodacc_b_rad",…,"page":1,"start":0,"nhits":23359,…    puis page 101 : http_status 400
  ```
- Les annonces stockées plafonnent près de 10000 par mois et par type, et les lignes 2025 sont
  pourtant `done` avec 13000 (dev) : modifications de 9260 à 9910 par mois, radiations de 9485 à
  10000 (juillet : 10000 pile).
  `echo "SELECT DATE_FORMAT(date_publication,'%m') m, SUM(type_annonce='modification'), SUM(type_annonce='radiation') FROM bodacc_scan WHERE scan_year = 2025 GROUP BY m ORDER BY m;" | $DB`
  ```
  01 9812 9932 | 02 9869 9989 | 03 9756 9697 | 04 9859 9784 | 05 9861 9787 | 06 9840 9717
  07 9910 10000 | 08 9648 9943 | 09 9900 9968 | 10 9260 9485 | 11 9591 9631 | 12 9509 9621
  ```
- 3 lignes `done` portent un `error_message` (prod : 3 sur 15 ; dev : lignes 2, 3, 6). Elles sont
  passées `done` les 04/03 et 06/03/2026, avant `6455110` (31/03) qui efface l'erreur, et leur
  `updated_at` égale leur `completed_at` : la mise à `done` est leur dernière écriture.
  `echo "SELECT id, LEFT(error_message, 60) FROM bodacc_scan_jobs WHERE error_message IS NOT NULL; SELECT SUM(updated_at = completed_at) FROM bodacc_scan_jobs WHERE scan_year IN (2024, 2025);" | $DB`
  ```
  2	API BODACC inaccessible après 3 tentatives : Syntax error
  3	API BODACC inaccessible après 3 tentatives : Syntax error
  6	API BODACC inaccessible après 3 tentatives : cURL error 6: Could not resolve host: …
  6
  ```
- 6 lignes sans `completed_at` (prod : 6 sur 15 ; dev : lignes 7 à 12, 2022 et 2023, `running`,
  13000). Les annonces de ces années ont été écrites le 27-28/04 en trois passages séparés
  (15:30-18:00, 19:00-22:05, puis 06:30-09:00 le 28/04), pas en parallèle ; le premier, qui crée
  98 % des lignes, suit l'ordre année → type → mois : 2022 cessions mois 1 à 12, puis
  modifications 1 à 12, puis radiations, puis 2023. Cet ordre, des écritures réelles (donc pas
  une passe à blanc) et l'absence de `done` correspondent à `bodacc:backfill` dans le code du
  27/04 (Q3, Q6). Supposé : ligne de commande exacte inconnue, aucun journal d'avril ; une boucle
  manuelle de `bodacc:scan-year --type=… --month=…` produirait le même état.
  `echo "SELECT DATE_FORMAT(created_at, '%m-%d %H') h, FLOOR(MINUTE(created_at)/30)*30 mn, COUNT(*) FROM bodacc_scan WHERE created_at BETWEEN '2026-04-27 15:00' AND '2026-04-28 10:00' GROUP BY h, mn ORDER BY h, mn;" | $DB` ;
  `echo "SELECT scan_year, MONTH(date_publication) m, type_annonce, MIN(created_at) premier FROM bodacc_scan WHERE created_at BETWEEN '2026-04-27 15:00' AND '2026-04-28 10:00' GROUP BY 1, 2, 3 ORDER BY premier;" | $DB`
  ```
  04-27 15:30 81702 | 16:00 136339 | 16:30 141280 | 17:00 148971 | 17:30 43851
  04-27 19:00 133 | 19:30 514 | 20:00 2646 | 20:30 3025 | 21:00 1732 | 21:30 2405 | 22:00 101
  04-28 06:30 13 | 07:00 362 | 07:30 464 | 08:00 60 | 08:30 163
  2022 1 cession_fonds 15:41:43 | 2022 2 cession_fonds 15:42:25 | … | 2022 12 cession_fonds 15:51:35
  2022 1 modification 15:52:21 | … | 2022 12 modification 16:16:03
  2022 1 radiation 16:18:07 | … | 2022 12 radiation 16:40:05
  2023 1 cession_fonds 16:42:00 | … | 2023 12 radiation 17:36:39
  ```
- `updated_at` des lignes 2026 change chaque soir (W2, W4, W7) alors que leur état ne bouge plus :
  ce n'est pas la date du dernier changement d'état (Q5).
- Supposé : les lignes 2026 « passées `done` le 14/08 » (commentaire du cron) étaient dans la
  base de dev remplacée le 17/08 par la restauration ; la prod n'a pas eu de ligne 2026 avant le
  premier cron du 2026-08-17 à 21:00 Paris, le cron annuel n'étant sur `main` que depuis 14:48 ce
  jour-là (Q6). Les ids 13 à 15 suivent directement les 12 lignes restaurées (Q1 : compteur 16).
  (Confirmé le soir pour la prod : ligne 13 créée le 2026-08-17 à 19:00:00 UTC, compteur 16 ;
  M4 et M6, dernière section.)
- Risques du code, aucune ligne actuelle n'en provient : une passe complète en `--dry-run` écrit
  `running`, `started_at` et le point de reprise (W2 à W4) sans poser `done` ; aucun index unique
  n'empêche deux `firstOrCreate` simultanés de créer un doublon (aucun en dev, Q2).

## Q9 — Conséquences

- Page Admin, carte « Jobs de scan BODACC » (état de dev ; supposé identique en prod pour
  2022-2025, lignes communes ; lignes 2026 de prod non mesurées ; corrigé le soir : mesuré en prod
  par M4, même affichage, dernière section) :
  - 2022 et 2023 s'affichent « En cours… », datés du 27-28/04/2026 (`updated_at`) ;
  - 2025 modifications et radiations, et 2024 radiations, s'affichent « Terminé » avec un encadré
    rouge d'erreur de mars 2026 ;
  - aucune ligne n'affiche « p. x/y » ni de barre (`total_pages` toujours nul) ;
  - « N annonces » n'apparaît que pour 2025, avec les totaux de l'API (682967 modifications)
    et non les lignes stockées (116815) ;
  - 2026 s'affiche « Terminé », daté d'août (`completed_at`), alors que la ligne est réécrite
    chaque soir.
  Preuves : Q4 (affichage), Q7 (lignes).
- La troncature à 10000 annonces par mois est masquée : 2025 est `done` alors que `bodacc_scan`
  n'a que 116815 des 682967 modifications annoncées (17 %) et 117554 des 561166 radiations (21 %)
  (supposé : totaux de l'API non gonflés, Q8).
- `bodacc:backfill --skip-existing` juge 2022 et 2023 incomplètes (`isYearComplete()` exige
  `done`) et les rescannerait ; `bodacc:scan-year 2022`, avec ou sans `--resume`, lirait 13000,
  reprendrait au mois 13, ne scannerait rien et poserait `done`.
  `sed -n '110p;113,114p;122p;202,203p;522,532p' app/Services/BodaccScanService.php`
  ```
  ['month' => $startMonth, 'page' => $startPage] = $this->resumeFrom($scanType);
  $loopStart = $onlyMonth ?? $startMonth;
  $loopEnd   = $onlyMonth ?? 12;
  for ($month = $loopStart; $month <= $loopEnd; $month++) {
  if (!$dryRun && $onlyMonth === null) {
  $month = intdiv($encoded, 1000); … if ($lastPage === 0) { return ['month' => $month, 'page' => 1];
  ```
- Tableau de bord Cessions (`scan_status`) et `/api/module-cessions/scan-jobs` : données
  calculées et envoyées, jamais affichées (Q4 R3, R4).

## Mesures de production du 2026-10-20 (soir)

Mesures M4, M6 et M9 de `database/audit/complement-scan.sql`, en lecture seule. Prod :
`database/audit/complement-scan-prod.txt` (`$P`), fichier écrit à 21:34 Paris, après le cron
`bodacc:scan-year` de 21:00. Dev : mêmes requêtes à 20:18 Paris, sortie `complement-scan-dev.txt`
gardée hors dépôt (`$D`), recopiée ici quand elle diffère. Le MySQL de dev avait redémarré 12 s
avant cette mesure (voir `rcs_changes_2025.md`, dernière section) : seuls les compteurs
`AUTO_INCREMENT` en dépendent, pas les lignes.

- M4, lignes 1 à 12 (2022 à 2025) : identiques en prod et en dev, colonne par colonne. Le
  « supposé » de Q7 (lignes communes) est levé pour cette table, et Q8 est confirmé en prod :
  lignes 7 à 12 `running` à 13000 sans `completed_at` ; lignes 2, 3 et 6 `done` avec une erreur ;
  `total_records_found` sur les trois lignes 2025 seulement ; `total_pages` nul partout.
  `diff <(sed -n 17,29p $P) <(sed -n 17,29p $D)` ; `sed -n 17,29p $P` (type : 1 `bodacc_a`,
  2 `bodacc_b_modif`, 3 `bodacc_b_rad` ; statut : 2 `running`, 3 `done`)
  ```
  (vide)
  id scan_year type_num statut_num last_page_processed total_records_found total_pages started_at completed_at a_erreur created_at updated_at
  1  2025 1 3 13000 56688  NULL 2026-03-03 18:02:18 2026-03-04 00:18:57 0 2026-03-03 18:02:18 2026-03-04 00:18:57
  2  2025 2 3 13000 682967 NULL 2026-03-03 18:02:19 2026-03-04 08:35:47 1 2026-03-03 18:02:19 2026-03-04 08:35:47
  3  2025 3 3 13000 561166 NULL 2026-03-03 18:02:19 2026-03-04 08:36:19 1 2026-03-03 18:02:19 2026-03-04 08:36:19
  4  2024 1 3 13000 NULL   NULL 2026-03-04 15:14:14 2026-03-04 19:04:31 0 2026-03-04 15:14:14 2026-03-04 19:04:31
  5  2024 2 3 13000 NULL   NULL 2026-03-04 19:04:31 2026-03-05 04:23:29 0 2026-03-04 19:04:31 2026-03-05 04:23:29
  6  2024 3 3 13000 NULL   NULL 2026-03-05 04:23:29 2026-03-06 00:44:18 1 2026-03-05 04:23:29 2026-03-06 00:44:18
  7  2022 1 2 13000 NULL   NULL 2026-04-27 15:41:42 NULL                0 2026-04-27 15:41:42 2026-04-27 20:01:17
  8  2022 2 2 13000 NULL   NULL 2026-04-27 15:52:20 NULL                0 2026-04-27 15:52:20 2026-04-27 20:31:24
  9  2022 3 2 13000 NULL   NULL 2026-04-27 16:18:06 NULL                0 2026-04-27 16:18:06 2026-04-27 20:58:57
  10 2023 1 2 13000 NULL   NULL 2026-04-27 16:42:00 NULL                0 2026-04-27 16:42:00 2026-04-28 07:58:46
  11 2023 2 2 13000 NULL   NULL 2026-04-27 16:51:51 NULL                0 2026-04-27 16:51:51 2026-04-28 08:27:56
  12 2023 3 2 13000 NULL   NULL 2026-04-27 17:15:26 NULL                0 2026-04-27 17:15:26 2026-04-28 08:55:59
  ```
- M4, lignes 13 à 15 (2026) : `done`, 13000, totaux nuls, sans erreur dans les deux bases ; les
  dates diffèrent, car chaque base a fait sa propre passe complète après la restauration.
  `sed -n 30,32p $P` ; `sed -n 30,32p $D`
  ```
  prod 13 2026 1 3 13000 NULL NULL 2026-08-17 19:00:00 2026-08-17 21:15:14 0 2026-08-17 19:00:00 2026-10-20 19:07:17
  prod 14 2026 2 3 13000 NULL NULL 2026-08-17 21:15:14 2026-08-18 04:44:12 0 2026-08-17 21:15:14 2026-10-20 19:09:32
  prod 15 2026 3 3 13000 NULL NULL 2026-08-18 04:44:12 2026-08-18 19:10:03 0 2026-08-18 04:44:12 2026-10-20 19:11:40
  dev  13 2026 1 3 13000 NULL NULL 2026-08-17 19:00:00 2026-08-17 21:22:35 0 2026-08-17 19:00:00 2026-10-19 19:08:07
  dev  14 2026 2 3 13000 NULL NULL 2026-08-17 21:22:35 2026-08-18 04:25:39 0 2026-08-17 21:22:35 2026-10-19 19:10:35
  dev  15 2026 3 3 13000 NULL NULL 2026-08-18 04:25:39 2026-08-18 11:40:18 0 2026-08-18 04:25:39 2026-10-19 19:13:13
  ```
  - Q8 (supposé : aucune ligne 2026 en prod avant le cron du 2026-08-17 à 21:00 Paris) :
    confirmé. La ligne 13 naît à 19:00:00 UTC ce jour-là, les ids 13 à 15 suivent la ligne 12,
    et le compteur vaut 16 (M6 ci-dessous).
  - Q5 (`updated_at` = fin des passes du soir) : confirmé en prod, 19:07:17, 19:09:32 et
    19:11:40 UTC le 2026-10-20, passes `--refresh` du cron de 21:00 Paris ; l'état ne bouge pas.
  - Q9 (carte Admin, état de dev) : vaut aussi pour la prod. 2022 et 2023 « En cours… », trois
    encadrés d'erreur, « N annonces » pour 2025 seulement, aucune barre, 2026 « Terminé » daté du
    17 ou du 18/08.
  - Q7 (non mesuré : doublons de la paire) : mesuré. 15 paires année × type distinctes, aucun
    doublon.
  - Ajout, supposé (journal de prod non lu) : la passe complète de 2026 a duré en prod du
    2026-08-17 19:00:00 au 2026-08-18 19:10:03 UTC, soit 24 h 10 min (16 h 40 min en dev), plus que
    le verrou de 3 h du cron. Le cron du 2026-08-18 à 21:00 Paris a donc pu démarrer dix minutes
    avant la fin de la première passe et reprendre `bodacc_b_rad` en même temps qu'elle. Aucune
    valeur fausse n'en reste dans la table.
    `sed -n 255p bootstrap/app.php`
    ```
    ->withoutOverlapping(180) // 3 h de verrou pour 11 min 32 s mesurées
    ```
- M6, compteur de la table : 16 en prod comme en dev. Aucun identifiant au-delà de 15 n'a servi ;
  supposé (comportement documenté de MySQL 8.0, sous lequel la prod tourne depuis le 2025-12-21,
  avant la création de la table) : le compteur survit à la suppression d'une ligne, donc aucune
  ligne n'a été créée puis supprimée.
  `sed -n 38,39p $P` ; `sed -n 38,39p $D`
  ```
  compteur_file compteur_historique compteur_jobs compteur_rcs compteur_csv_imports
  175086 267 16 1 1   (prod)
  127945 220 16 0 0   (dev)
  ```
- M9, empreinte des 12 lignes antérieures à la restauration : identique (nombre de lignes, sommes
  des id, des totaux, des points de reprise et des trois dates).
  `diff <(sed -n 111,112p $P) <(sed -n 64,65p $D)` ; `sed -n 112p $P`
  ```
  (vide)
  12 78 1300821 156000 21299499035 21299499035 21299963860
  ```
- Rien n'est infirmé. Corrigé dans le corps : Q7 (« supposé : lignes communes », « non mesuré en
  prod »), Q8 (lignes 2026 de prod) et Q9 (« lignes 2026 de prod non mesurées »).
