# rcs_changes_2025

Preuves fusionnées des relevés A et B (#288, étape 3 de `database/audit/METHODE.md`), 2026-10-20.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT` et `SHOW` seulement). Prod = `database/audit/mesures-prod-2026-10-20.txt`.
Table vide en dev comme en prod : les faits portent sur le schéma et le code.

## Q1 — Schéma

- Colonnes et index (dev) : `siren`, `type_changement` et `date_changement` obligatoires ; index
  unique `(siren, date_changement, type_changement)` ; index `siren`, `date_changement`,
  `import_batch_id` ; clé étrangère `import_batch_id` → `csv_imports (id)`, sans `ON DELETE`.
  `SHOW CREATE TABLE` n'affiche pas de compteur `AUTO_INCREMENT`.
  `echo "SHOW CREATE TABLE rcs_changes_2025\G" | $DB`
  ```
  `siren` char(9) … NOT NULL,
  `type_changement` varchar(100) … NOT NULL,
  `date_changement` date NOT NULL,
  `date_depot_greffe` date DEFAULT NULL,
  `raw_data` json DEFAULT NULL,
  `import_batch_id` bigint unsigned NOT NULL,
  UNIQUE KEY `rcs_changes_2025_siren_date_changement_type_changement_unique` (`siren`,`date_changement`,`type_changement`),
  KEY `rcs_changes_2025_import_batch_id_foreign` (`import_batch_id`),
  KEY `rcs_changes_2025_siren_index` (`siren`),
  KEY `rcs_changes_2025_date_changement_index` (`date_changement`),
  CONSTRAINT `rcs_changes_2025_import_batch_id_foreign` FOREIGN KEY (`import_batch_id`) REFERENCES `csv_imports` (`id`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ```
- Compteurs à 1 pour `rcs_changes_2025` et `csv_imports` : aucune ligne insérée depuis leur
  recréation par la restauration du 2026-08-17 (voir `bodacc_scan_jobs.md`, Q7). (Précisé le
  soir : le compteur vaut `NULL` tant que la table n'a pas été ouverte depuis le démarrage du
  serveur, d'où le 0 de la mesure de dev à 20:18 Paris ; dernière section.)
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT table_name, auto_increment, create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('rcs_changes_2025', 'csv_imports');" | $DB`
  ```
  csv_imports	1	2026-08-17 15:07:47
  rcs_changes_2025	1	2026-08-17 15:08:12
  ```
- Une seule migration, jamais modifiée, inscrite au lot 12 en dev.
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2026_03_03_100003_create_rcs_changes_2025_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%rcs_changes%';" | $DB`
  ```
  2e51152 2026-03-03
  2026_03_03_100003_create_rcs_changes_2025_table	12
  ```

## Q2 — Modèle

- `app/Models/RcsChange2025.php` : `$table` explicite ; `$fillable` = 10 colonnes, dont
  `date_depot_greffe` ; `$casts` : `date_changement` et `date_depot_greffe` en `date`, `raw_data`
  en `array` ; relation `csvImport()`, et son inverse `CsvImport::rcsChanges()`. Aucune des deux
  n'est appelée. Pas d'ENUM, aucun écart de nom avec le schéma.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/RcsChange2025.php` ;
  `grep -n rcsChanges app/Models/CsvImport.php` ;
  `git grep -n -e '->rcsChanges' -e '->csvImport' -e "'rcsChanges'" -e "'csvImport'" -- app resources routes`
  ```
  'date_changement' => 'date',
  'date_depot_greffe' => 'date',
  'raw_data' => 'array',
  return $this->belongsTo(CsvImport::class, 'import_batch_id');
  30:    public function rcsChanges()
  (vide)
  ```

## Q3 — Écrivains

- Aucun écrivain aujourd'hui : aucune création, mise à jour ni suppression dans le code, les
  routes, les crons ou les seeders ; ne nomment la table que des lecteurs, les deux modèles, un
  libellé d'Admin et un commentaire.
  `git grep -n -E "RcsChange2025::|rcs_changes_2025" -- app routes bootstrap database/seeders database/factories | cut -c1-110`
  ```
  app/Http/Controllers/ModuleCessions/CessionsDetailController.php:48:        $rcsChanges = DB::table('rcs_chang
  app/Http/Controllers/ModuleCessions/EntreprisesController.php:38:     * Fusionne bodacc_scan_2025 (BODACC A+B)
  app/Http/Controllers/ModuleCessions/StatsController.php:48:            $rcsTotal = $year === 2025 ? RcsChange2
  app/Models/CsvImport.php:32:        return $this->hasMany(RcsChange2025::class, 'import_batch_id');
  app/Models/RcsChange2025.php:9:    protected $table = 'rcs_changes_2025';
  app/Repository/CessionsRepository.php:1547:            $rcsQuery = DB::table('rcs_changes_2025')
  app/Repository/CessionsRepository.php:1739:        $rcsRows = DB::table('rcs_changes_2025')
  app/Services/AdminStatusService.php:153:            UNION ALL SELECT 'rcs_changes_2025',    COUNT(*) FROM rcs_
  app/Services/AdminStatusService.php:197:            ['table' => 'rcs_changes_2025',   'label' => 'Changements
  ```
- Historique de l'écrivain : `RcsChange2025::` apparaît dans `2e51152` (modèle `CsvImport`),
  `d395c4a` (compte de `StatsController`) et `599cfc3` (contrôleur et job d'import), le
  2026-03-03 ; `64e8bef` (2026-10-08) retire le contrôleur, le job, la page, six routes et
  l'entrée de menu.
  `git log --format='%h %ad %s' --date=short -S'RcsChange2025::'` ;
  `git show --stat --format='%h %ad' --date=short 64e8bef | tail -6` ;
  `git show '64e8bef^:routes/module_cessions.php' | grep -n -E "csv|CsvImport'\)|module-cessions/import"`
  ```
  64e8bef 2026-10-08 refactor(cessions): supprimer la page d'import CSV RCS, son contrôleur, son job, ses routes et son entrée de menu
  599cfc3 2026-03-03 creation de la page de linfogref avec back pour gestion du fichier pas encor tester
  d395c4a 2026-03-03 Ajout du dashboard module et mise à jour des routes
  2e51152 2026-03-03 migration pour le scan des ventre entrperise
  .../ModuleCessions/CsvImportController.php | 392 ---------
  app/Jobs/ProcessCsvImportJob.php           | 251 ------
  resources/js/layouts/app-sidebar-layout.tsx |  6 -
  resources/js/pages/ModuleCessions/CsvImport.tsx | 923 -----
  routes/module_cessions.php                 |  13 -
  5 files changed, 1585 deletions(-)
  21:Route::get('/module-cessions/import', function () {
  60:    Route::post('/csv/analyze', [CsvImportController::class, 'analyze'])->name('module-cessions.csv.analyze');
  61:    Route::post('/csv/import', [CsvImportController::class, 'import'])->name('module-cessions.csv.import');
  62:    Route::get('/csv/import/{id}/status', [CsvImportController::class, 'status'])->name('module-cessions.csv.status');
  63:    Route::delete('/csv/import/{id}', [CsvImportController::class, 'rollback'])->name('module-cessions.csv.rollback');
  64:    Route::get('/csv/history', [CsvImportController::class, 'history'])->name('module-cessions.csv.history');
  ```
- Jusqu'au 2026-10-08, `ProcessCsvImportJob::flushBatch()` écrivait par `updateOrCreate` sur la
  clé `(siren, date_changement, type_changement)` les colonnes `raison_sociale`,
  `ancien_dirigeant`, `nouveau_dirigeant`, `greffe`, `raw_data`, `import_batch_id` ; jamais
  `date_depot_greffe`. Le job partait de `CsvImportController::import()`
  (`POST /api/module-cessions/csv/import`, page `/module-cessions/import`, envoi manuel d'un
  fichier), qui créait d'abord une ligne `CsvImport`.
  `git show '64e8bef^:app/Jobs/ProcessCsvImportJob.php' | grep -n -E "RcsChange2025::|'siren' +=>|'date_changement'|'type_changement'|raison_sociale|ancien_dirigeant|nouveau_dirigeant|'greffe'|raw_data|import_batch_id|date_depot_greffe"` ;
  `git show '64e8bef^:app/Http/Controllers/ModuleCessions/CsvImportController.php' | grep -n -E "function import|CsvImport::create|ProcessCsvImportJob::dispatch"`
  ```
  204:  RcsChange2025::updateOrCreate(
  206:      'siren'           => $data['siren'],
  207:      'date_changement' => $date->format('Y-m-d'),
  208:      'type_changement' => $data['type_changement'],
  211:      'raison_sociale'    => $data['raison_sociale'] ?: null,
  212:      'ancien_dirigeant'  => $data['ancien_dirigeant'] ?: null,
  213:      'nouveau_dirigeant' => $data['nouveau_dirigeant'] ?: null,
  214:      'greffe'            => $data['greffe'] ?: null,
  215:      'raw_data'          => $data,
  216:      'import_batch_id'   => $importId,
  155:    public function import(Request $request): JsonResponse
  168:        $csvImport = CsvImport::create([
  178:        ProcessCsvImportJob::dispatch(
  ```
- L'annulation (`DELETE /api/module-cessions/csv/import/{id}`) supprimait les lignes de l'import
  et passait l'import à `rolled_back` : la ligne `csv_imports` restait. Aucun code, alors ou
  aujourd'hui, ne supprime de ligne de `csv_imports`.
  `git show '64e8bef^:app/Http/Controllers/ModuleCessions/CsvImportController.php' | sed -n '216p;225,226p'` ;
  `git show '64e8bef^:app/Http/Controllers/ModuleCessions/CsvImportController.php' | grep -c -E "delete\(|destroy\(|forceDelete|truncate"` (1 : la ligne 225 ci-dessous) ;
  `git show '64e8bef^:app/Jobs/ProcessCsvImportJob.php' | grep -n -E "delete\(|destroy\(|forceDelete|truncate"` (`70: Storage::disk('local')->delete($this->filePath);`, le fichier envoyé) ;
  `git grep -n -E "CsvImport::(where|destroy|query|truncate)|csv_imports" '64e8bef^' -- app routes | grep -v Models/CsvImport.php | cut -c1-120` ;
  `git grep -n -E "CsvImport::|csv_imports" -- app routes bootstrap | cut -c1-110`
  ```
  public function rollback(int $id): JsonResponse
      RcsChange2025::where('import_batch_id', $import->id)->delete();
      $import->update(['status' => 'rolled_back']);
  64e8bef^:…/CsvImportController.php:166: $path = $file->store('csv_imports', 'local');
  64e8bef^:app/Services/AdminStatusService.php:154: UNION ALL SELECT 'csv_imports', COUNT(*) FROM csv_imports
  64e8bef^:app/Services/AdminStatusService.php:198: ['table' => 'csv_imports', 'label' => 'Imports CSV', …
  app/Models/RcsChange2025.php:32: return $this->belongsTo(CsvImport::class, 'import_batch_id');
  app/Services/AdminStatusService.php:154: UNION ALL SELECT 'csv_imports', COUNT(*) FROM csv_imports
  app/Services/AdminStatusService.php:198: ['table' => 'csv_imports', 'label' => 'Imports CSV', …
  ```

## Q4 — Lecteurs

- R1 — `CessionsDetailController::show()` lit les changements du SIREN pour la prop
  `rcs_changes` de `/module-cessions/cessions/{siren}` ; la carte « Changements RCS » ne s'affiche
  que si la liste n'est pas vide.
  `sed -n 48,51p app/Http/Controllers/ModuleCessions/CessionsDetailController.php` ;
  `sed -n '843p;848p' resources/js/pages/ModuleCessions/CessionDetail.tsx`
  ```
  $rcsChanges = DB::table('rcs_changes_2025') ->where('siren', $siren) ->orderByDesc('date_changement')
      ->get(['type_changement', 'ancien_dirigeant', 'nouveau_dirigeant', 'date_changement', 'greffe']);
  {rcs_changes.length > 0 && (
  Changements RCS ({rcs_changes.length})
  ```
- R2 — `CessionsRepository::getSignauxParSiren()` lit les changements des 24 mois précédant la
  cession, pour la prop `signaux` (partie `rcs`), affichée par `SignauxSection`.
  `sed -n '1704p;1739,1742p' app/Repository/CessionsRepository.php` ;
  `sed -n 66p app/Http/Controllers/ModuleCessions/CessionsDetailController.php` ;
  `sed -n '224p;227p;305p' resources/js/pages/ModuleCessions/CessionDetail.tsx`
  ```
  $lookback   = $dateRef->copy()->subMonths(24)->toDateString();
  $rcsRows = DB::table('rcs_changes_2025') ->where('siren', $siren) ->where('date_changement', '>=', $lookback)
  $signaux = $this->repository->getSignauxParSiren($siren, $primary->date_publication);
  function SignauxSection({ signaux }: { signaux: SignauxData }) {
      ...signaux.rcs,
  {s.source === 'rcs' && (s.ancien_dirigeant || s.nouveau_dirigeant) && (
  ```
- R3 — `CessionsRepository::buildFilteredQuery()` ajoute la table si l'année vaut 0 ou 2025, sans
  filtre de type ou avec le type `rcs`, et sans filtre code postal, NAF, effectif, sous-type ni
  INPI. Débouchés : la prop `entreprises` de `/module-cessions/entreprises` (rechargée par
  `only: ['entreprises']`), `GET /api/module-cessions/entreprises` (sans appelant front) et
  l'export CSV (`unionAll`, appelé par la page). La page propose l'option « Changement RCS » pour
  2025 et « toutes années », et un badge `DataInfogreffe`.
  `sed -n '1438,1448p;1546,1547p' app/Repository/CessionsRepository.php` ;
  `sed -n '32p;59p;140p;142,144p' app/Http/Controllers/ModuleCessions/EntreprisesController.php` ;
  `sed -n '112p;281p;355p;432p;562p' resources/js/pages/ModuleCessions/Entreprises.tsx`
  ```
  $hasRcsType    = in_array('rcs', $types, true);
  $includeBodacc = !$typesFiltered || $hasBodacTypes;
  $includeRcs    = ($year === 0 || $year === 2025) && (!$typesFiltered || $hasRcsType);
  if (!empty($cp) || !empty($naf) || !empty($effectif) || !empty($sousTypes) || $hasInpi) { $includeRcs = false;
  if ($includeRcs) { $rcsQuery = DB::table('rcs_changes_2025')
  'entreprises' => $this->buildPageData($request),
  [$bodaccQuery, $rcsQuery] = $this->repository->buildFilteredQuery($request);
  ? ($rcsQuery !== null ? $bodaccQuery->unionAll($rcsQuery) : $bodaccQuery)
  { value: 'rcs',           label: 'Changement RCS' },
  if (source === 'DataInfogreffe') {
  only: ['entreprises'],
  const exportUrl = '/api/module-cessions/entreprises/export?' + filtersToParams(filters, 1).toString();
  .filter(opt => opt.value !== 'rcs' || filters.scan_year === 0 || filters.scan_year === 2025)
  ```
- R4 — `StatsController::index()` compte la table pour l'année 2025, dans le cache
  `module_cessions_stats_{year}` (3600 s, sans réchauffage), servi par
  `GET /api/module-cessions/stats`, sans appelant front (voir `bodacc_scan_jobs.md`, Q4 R4).
  `sed -n '33,35p;48p;54p' app/Http/Controllers/ModuleCessions/StatsController.php` ;
  `grep -n "TTL_MEDIUM" app/Support/CacheKeys.php`
  ```
  $cacheKey = CacheKeys::cessionsStats($year);
  $data = Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, function () use ($year) {
  $rcsTotal = $year === 2025 ? RcsChange2025::count() : 0;
  'total_detected' => $bodaccTotal + $rcsTotal,
  247:    const TTL_MEDIUM = 3600;       // 1h
  ```
- R5 — Admin compte la table et `csv_imports` (cache `admin.status.aggregates`, 600 s, réchauffé
  toutes les 4 min) pour les tuiles « Changements RCS 2025 » et « Imports CSV ».
  `sed -n '153,154p;197,198p' app/Services/AdminStatusService.php`
  ```
  UNION ALL SELECT 'rcs_changes_2025',    COUNT(*) FROM rcs_changes_2025
  UNION ALL SELECT 'csv_imports',         COUNT(*) FROM csv_imports
  ['table' => 'rcs_changes_2025',   'label' => 'Changements RCS 2025', …
  ['table' => 'csv_imports',        'label' => 'Imports CSV', …
  ```
- R1 à R3 n'ont aucun cache, et aucun test ne couvre ces lecteurs.
  `grep -c 'Cache::' app/Http/Controllers/ModuleCessions/CessionsDetailController.php app/Http/Controllers/ModuleCessions/EntreprisesController.php` ;
  `awk '(NR>=1400 && NR<=1600 || NR>=1700 && NR<=1800) && /Cache::/' app/Repository/CessionsRepository.php` ;
  `git grep -l -E "rcs_changes|RcsChange|getSignauxParSiren|buildFilteredQuery|module-cessions/entreprises|module-cessions/cessions" -- tests`
  ```
  CessionsDetailController.php:0
  EntreprisesController.php:0
  (vide)
  (vide)
  ```

## Q5 — Fraîcheur

- Aucun écrivain ni cron depuis le 2026-10-08 (Q3) : la table reste vide. Caches : R4 (3600 s,
  sans réchauffage) et R5 (600 s, réchauffé toutes les 4 min), des comptes seulement.

## Q6 — Historique

- Seul écrivain connu : l'import manuel d'un CSV DataInfogreffe, présent du 2026-03-03 (`599cfc3`)
  au 2026-10-08 (`64e8bef`) (Q3). Le message de `7154607` (2026-03-04) le dit « pas pertinent pour
  le moment ». Aucune migration de données.
  `git log -1 --format='%h %ad %s' --date=short 7154607`
  ```
  7154607 2026-03-04 modification csv import de fichier, mais pour le moment pas pertinent
  ```

## Q7 — Mesures de prod

- Prod : 0 ligne, 0,08 Mo, toutes les colonnes à 0 ; `csv_imports` : 0 ligne.
  `grep -n -E '^(rcs_changes_2025|csv_imports)' database/audit/mesures-prod-2026-10-20.txt | cut -c1-120`
  ```
  13:csv_imports	{"lignes":0,"taille_mo":0.05,"colonnes":{"id":0,"filename":0,"source":0,"status":0,…
  29:rcs_changes_2025	{"lignes":0,"taille_mo":0.08,"colonnes":{"id":0,"siren":0,"raison_sociale":0,…
  ```
- Dev : 0 et 0.
  `echo "SELECT (SELECT COUNT(*) FROM rcs_changes_2025), (SELECT COUNT(*) FROM csv_imports);" | $DB`
  ```
  0	0
  ```

## Q8 — Fiabilité

- La table est vide parce qu'aucun écrivain n'existe depuis le 2026-10-08 ; avant, le seul était
  l'import manuel, qui créait d'abord une ligne `csv_imports`, jamais supprimée par le code, et
  `import_batch_id` exige cette ligne (clé étrangère). Supposé (déduit : `csv_imports` vide en
  prod ; une suppression à la main, sans trace, reste possible) : aucun import n'a jamais été
  lancé en prod, et la table n'a jamais eu de ligne. Preuves : Q1, Q3, Q7. (Renforcé le soir :
  compteurs à 1 en prod pour les deux tables ; une ligne supprimée l'aurait laissé à 2 au moins,
  seul un `TRUNCATE` à la main reste possible ; dernière section.)
- `date_depot_greffe` serait restée vide même avec des imports : l'ancien écrivain ne l'écrivait
  pas (Q3).

## Q9 — Conséquences

- Page Entreprises : avec le seul type « Changement RCS » coché, `includeBodacc` vaut faux et
  seule la requête de la table vide s'exécute : la liste est toujours vide. La source
  `DataInfogreffe` n'apparaît jamais, et l'export n'a jamais de ligne RCS. Sans filtre de type, en
  2025 ou « toutes années », chaque chargement interroge aussi la table vide (Q4 R3).
- Fiche cession : la carte « Changements RCS » ne s'affiche jamais, et les signaux pré-cession
  ne contiennent jamais de source RCS (Q4 R1, R2).
- Admin affiche « Changements RCS 2025 : 0 » et « Imports CSV : 0 » ; `/api/module-cessions/stats`
  renvoie un compte RCS à 0 (Q4 R4, R5).
- Le commentaire d'`EntreprisesController` annonce encore une fusion avec `rcs_changes_2025`.
  `sed -n 37,38p app/Http/Controllers/ModuleCessions/EntreprisesController.php`
  ```
  * Liste paginée des entreprises détectées.
  * Fusionne bodacc_scan_2025 (BODACC A+B) et rcs_changes_2025 (DataInfogreffe).
  ```

## Mesures de production du 2026-10-20 (soir)

Mesure M6 (compteurs) de `database/audit/complement-scan.sql`, en lecture seule. Prod :
`database/audit/complement-scan-prod.txt` (`$P`), écrit à 21:34 Paris. Dev : mêmes requêtes,
sortie `complement-scan-dev.txt` gardée hors dépôt (`$D`), recopiée ici. Les autres mesures ne
lisent pas cette table, vide (0 ligne en prod, mesure générale du matin, Q7).

- M6, compteurs `AUTO_INCREMENT` de la table et de `csv_imports` : 1 et 1 en prod ; 0 et 0 en dev
  à 20:18 Paris, alors que la même lecture donnait 1 et 1 cet après-midi (Q1) et redonne 1 et 1
  à 21:51 Paris.
  `sed -n 38,39p $P` ; `sed -n 39p $D` ;
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT table_name, auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('rcs_changes_2025', 'csv_imports');" | $DB`
  ```
  compteur_file compteur_historique compteur_jobs compteur_rcs compteur_csv_imports
  175086 267 16 1 1   (prod)
  127945 220 16 0 0   (dev, 20:18 Paris)
  csv_imports	1
  rcs_changes_2025	1   (dev, 21:51 Paris)
  ```
- Cause de l'écart, vérifiée en dev. La mesure de dev a été prise 12 s après le démarrage du
  serveur MySQL de dev, avant que rien n'ouvre ces deux tables vides : serveur démarré à
  18:18:09 UTC, fichier écrit à 18:18:21 UTC, premier `admin:warm-status` (qui compte les deux
  tables, `AdminStatusService.php:153-154`) à 18:20:13 UTC. Tant qu'une table InnoDB n'a pas été
  ouverte depuis le démarrage, `information_schema.tables.auto_increment` vaut `NULL`, et la somme
  de M6 (`SUM(IF(table_name = …, auto_increment, 0))`) le compte 0. Reproduit sans écrire sur une
  autre table vide de dev, `failed_jobs` : `NULL` (0 à la façon de M6) avant un `SELECT COUNT(*)`,
  1 et 1 après.
  `echo "SELECT NOW(), DATE_SUB(NOW(), INTERVAL (SELECT VARIABLE_VALUE FROM performance_schema.global_status WHERE VARIABLE_NAME = 'Uptime') SECOND);" | $DB` ;
  `stat -c '%y' complement-scan-dev.txt` ;
  `echo "SELECT command, ran_at FROM cron_runs WHERE created_at >= '2026-10-20 18:00:00' AND command LIKE '%admin:warm-status%' ORDER BY id LIMIT 1;" | $DB` ;
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT (SELECT auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'failed_jobs') compteur, (SELECT SUM(IF(table_name = 'failed_jobs', auto_increment, 0)) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('failed_jobs', 'bodacc_scan_jobs')) facon_M6; SELECT COUNT(*) FROM failed_jobs; SELECT …même lecture…;" | $DB`
  ```
  2026-10-20 19:51:13	2026-10-20 18:18:09
  2026-10-20 20:18:21.275203552 +0200
  admin:warm-status	2026-10-20 18:20:13
  avant : compteur NULL, facon_M6 0 ; COUNT(*) 0 ; après : compteur 1, facon_M6 1
  ```
- Le 1 de prod : la table a été ouverte depuis le dernier démarrage du serveur de prod (supposé :
  `admin:warm-status` la compte toutes les 4 min ; heure de démarrage de prod non lue). Ni le 1 ni
  le 0 ne disent qu'une ligne existe.
- Ce que dit ce 1, une fois la table ouverte. Sous MySQL 8.0 et plus (prod en 8.0 dès le
  2025-12-21, avant la création de la table le 2026-03-03, puis en 8.4), le compteur survit au
  redémarrage : vu ce soir en dev, `bodacc_sync_queue` repart à 127945, au-dessus de son plus
  grand id (127863), au lieu de `MAX(id) + 1`. Il survit aussi à la suppression des lignes, selon
  la documentation de MySQL 8.0 (non rejoué : il faudrait écrire). Seul un `TRUNCATE`, qu'aucun
  code ne fait (Q3), le remettrait à 1. Supposé, donc : aucune ligne n'a jamais été écrite en prod
  dans `rcs_changes_2025` ni dans `csv_imports`. L'import créait d'abord une ligne `csv_imports`
  (Q3), dont le compteur serait au moins à 2. Le supposé de Q8 (aucun import lancé en prod) en
  sort renforcé : seule une remise à zéro à la main reste possible.
  `for c in $(git log --format='%h' -G'image: mysql' -- docker-compose.prod.yml); do echo "$c $(git log -1 --format=%ad --date=short $c) $(git show $c:docker-compose.prod.yml | grep -o -E 'image: mysql:[0-9.]+' | head -1)"; done`
  ```
  ef773c6 2026-10-16 image: mysql:8.4
  685b7c7 2025-12-21 image: mysql:8.0
  ```
- Précisé dans le corps : Q1 (un compteur à 1 ne se lit qu'après la première ouverture de la
  table depuis le démarrage du serveur) et Q8 (supposé renforcé). Rien n'est infirmé.
