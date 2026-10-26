# csv_imports

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevés A et B du 2026-10-25 (mesures de dev de 10:39 à 13:55 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:23 à 18:57 UTC, heure donnée avec les
extraits qui en dépendent. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; chaque requête commence par
`SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`
(et `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`) et sa
sortie passe par `2>&1 | grep -v Warning` : préfixe et suffixe omis ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`,
2026-10-20 08:16 UTC ; colonnes = nombre de valeurs non nulles) ; `$S` =
`database/audit/complement-scan-prod.txt` (M6, écrit le 2026-10-20 à 21:34 Paris). Heures en UTC,
sauf « Paris » ; l'application tourne en UTC (`config/app.php`). Un chiffre de dev est marqué
« dev ». La table de dev vient de la restauration du 2026-08-17 vers 15:00 UTC (Q1), supposée
copie de la prod (`bodacc_scan_jobs.md`, Q7). Table vide en dev comme en prod : les faits portent
sur le schéma et le code. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 12 colonnes (dev) : `filename` varchar(255) et `source` varchar(100) obligatoires ; `status`
  ENUM à 5 valeurs, défaut `pending` ; quatre compteurs `int NOT NULL DEFAULT 0` ; `error_details`
  json ; `imported_at`, `created_at`, `updated_at` nullables ; index `status` et `source` ; aucune
  clé étrangère sortante.
  `echo "SHOW CREATE TABLE csv_imports\G" | $DB`
  ```
  `filename` varchar(255) … NOT NULL,
  `source` varchar(100) … NOT NULL,
  `status` enum('pending','processing','done','failed','rolled_back') … NOT NULL DEFAULT 'pending',
  `total_rows` int NOT NULL DEFAULT '0',   (idem processed_rows, skipped_rows, error_rows)
  `error_details` json DEFAULT NULL,
  `imported_at` timestamp NULL DEFAULT NULL,   (idem created_at, updated_at)
  PRIMARY KEY (`id`), KEY `csv_imports_status_index` (`status`), KEY `csv_imports_source_index` (`source`)
  ```
- Une seule table la vise : `rcs_changes_2025.import_batch_id`, clé étrangère sans `ON DELETE`
  (`NO ACTION`) ; ni `listings` ni `ma_news` n'ont de clé (dev, 15:55).
  `echo "SELECT constraint_name, table_name, referenced_table_name, delete_rule, update_rule FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND (referenced_table_name IN ('csv_imports', 'listings', 'ma_news') OR table_name IN ('csv_imports', 'listings', 'ma_news'));" | $DB`
  ```
  rcs_changes_2025_import_batch_id_foreign	rcs_changes_2025	csv_imports	NO ACTION	NO ACTION
  ```
- Deux migrations d'un seul commit chacune, jamais modifiées, du 2026-03-03 : création avec un
  ENUM à 4 valeurs (`2e51152`), puis `error_details` et la valeur `rolled_back` (`599cfc3`) ;
  lots 12 et 13 en dev.
  `git log --format='%h %ad %s' --date=short --name-only -- database/migrations/2026_03_03_100001_create_csv_imports_table.php database/migrations/2026_03_03_100005_update_csv_imports_add_error_details.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration REGEXP 'csv_imports|rcs_changes' ORDER BY id;" | $DB`
  ```
  599cfc3 2026-03-03 creation de la page de linfogref avec back pour gestion du fichier pas encor tester
  database/migrations/2026_03_03_100005_update_csv_imports_add_error_details.php
  2e51152 2026-03-03 migration pour le scan des ventre entrperise
  database/migrations/2026_03_03_100001_create_csv_imports_table.php
  2026_03_03_100001_create_csv_imports_table	12
  2026_03_03_100003_create_rcs_changes_2025_table	12
  2026_03_03_100005_update_csv_imports_add_error_details	13
  ```
- Dev : table recréée par la restauration le 2026-08-17 à 15:07:47, 0 ligne, compteur
  `AUTO_INCREMENT` à 1 ; 0.05 Mo, soit 3 pages de 16 Kio, une par index : toute table InnoDB vide
  de dev occupe une page par index (9 tables vides lues, 15:25).
  `echo "SELECT COUNT(*) FROM csv_imports; SELECT table_name, auto_increment, create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('csv_imports', 'rcs_changes_2025');" | $DB` ;
  `echo "SELECT t.table_name, t.data_length, t.index_length, ROUND((t.data_length + t.index_length) / 1048576, 2) mo, (SELECT COUNT(DISTINCT s.index_name) FROM information_schema.statistics s WHERE s.table_schema = t.table_schema AND s.table_name = t.table_name) nb_index, (t.data_length + t.index_length) / 16384 pages FROM information_schema.tables t WHERE t.table_schema = DATABASE() AND t.table_name IN ('csv_imports', 'rcs_changes_2025', 'failed_jobs', 'password_reset_tokens', 'job_batches', 'cache_locks', 'jobs', 'sirene_sieges', 'sirene_unites_stage') ORDER BY t.table_name;" | $DB`
  ```
  0
  csv_imports	1	2026-08-17 15:07:47
  rcs_changes_2025	1	2026-08-17 15:08:12
  csv_imports	16384	32768	0.05	3	3.0000
  rcs_changes_2025	16384	65536	0.08	5	5.0000
  failed_jobs 2 index, 2 pages · jobs 2, 2 · cache_locks, job_batches, password_reset_tokens, sirene_sieges, sirene_unites_stage 1, 1
  ```
- Prod : les mêmes 12 colonnes, toutes à 0 valeur, dont `error_details` : la migration du lot 13
  est donc passée en prod, valeur `rolled_back` comprise (déduit : les deux changements sont dans
  la même migration, `2026_03_03_100005`). ENUM, clé et date de création de prod non mesurés
  (AN1b, AN3a, AN3b).
  `awk -F'\t' 'NR==13 { s = $2; sub(/.*"colonnes":\{/, "", s); sub(/\}.*/, "", s); n = split(s, a, ","); print $1, n }' $R` ;
  `sed -n 13p $R | cut -c1-200`
  ```
  csv_imports 12
  13:csv_imports	{"lignes":0,"taille_mo":0.05,"colonnes":{"id":0,"filename":0,"source":0,"status":0,"total_rows":0,"processed_rows":0,"skipped_rows":0,"error_rows":0,"error_details":0,…
  ```

## Q2 — Modèle

- `app/Models/CsvImport.php` : pas de `$table` (Laravel en déduit `csv_imports`, le nom du
  schéma) ; `$fillable` = les 9 colonnes hors `id` et horodatages, toutes au schéma ; `$casts` :
  `imported_at` datetime, les quatre compteurs integer, `error_details` array ; relation
  `rcsChanges()` (`hasMany` vers `RcsChange2025` par `import_batch_id`) ; ni `SoftDeletes`, ni
  `booted()`, ni fabrique. Aucun écart avec le schéma.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/CsvImport.php` ; `ls database/factories`
  ```
  'filename', 'source', 'status', 'total_rows', 'processed_rows', 'skipped_rows', 'error_rows', 'error_details', 'imported_at',
  'imported_at' => 'datetime', 'total_rows' => 'integer', … 'error_details' => 'array',
  public function rcsChanges() { return $this->hasMany(RcsChange2025::class, 'import_batch_id'); }
  BodaccScanFactory.php CompanyFactory.php CompanyOfficerFactory.php CompanyValuationFactory.php FinancialDataFactory.php OpportunityScoreFactory.php UserFactory.php
  ```
- Le modèle n'est appelé nulle part : seule la relation inverse `RcsChange2025::csvImport()` le
  nomme, elle-même sans appelant (preuves `rcs_changes_2025.md`, Q2). Deux commits, du 2026-03-03.
  `git grep -n -e '->rcsChanges' -e "'rcsChanges'" -e '->csvImport' -e "'csvImport'" -e 'CsvImport::' -e 'new CsvImport' -- app resources routes tests database/seeders database/factories` ;
  `git log --follow --format='%h %ad %s' --date=short -- app/Models/CsvImport.php`
  ```
  app/Models/RcsChange2025.php:32:        return $this->belongsTo(CsvImport::class, 'import_batch_id');
  599cfc3 2026-03-03 creation de la page de linfogref avec back pour gestion du fichier pas encor tester
  2e51152 2026-03-03 migration pour le scan des ventre entrperise
  ```

## Q3 — Écrivains

- Inventaire des écrivains et des lecteurs, dans tout le code, les routes, les crons, la
  configuration, la base (migrations, seeders, fabriques), le front et les tests : le modèle, la
  relation inverse, deux lignes de la page Admin et trois migrations. Aucun écrivain aujourd'hui :
  ni création, ni mise à jour, ni suppression, ni seeder, ni cron, ni job, ni route.
  `git grep -n -E "csv_imports|CsvImport" -- app routes bootstrap config database resources/js tests ':!database/audit' | cut -c1-140`
  ```
  app/Models/CsvImport.php:7:class CsvImport extends Model
  app/Models/RcsChange2025.php:32:        return $this->belongsTo(CsvImport::class, 'import_batch_id');
  app/Services/AdminStatusService.php:154:            UNION ALL SELECT 'csv_imports',         COUNT(*) FROM csv_imports
  app/Services/AdminStatusService.php:198:            ['table' => 'csv_imports',        'label' => 'Imports CSV',                 'count' => $
  database/migrations/2026_03_03_100001_create_csv_imports_table.php:11:        Schema::create('csv_imports', function (Blueprint $table) {
  database/migrations/2026_03_03_100001_create_csv_imports_table.php:30:        Schema::dropIfExists('csv_imports');
  database/migrations/2026_03_03_100003_create_rcs_changes_2025_table.php:22:            $table->foreignId('import_batch_id')->constrained('cs
  database/migrations/2026_03_03_100005_update_csv_imports_add_error_details.php:12, :17, :22, :24 (Schema::table, ALTER TABLE … MODIFY COLUMN status)
  ```
- Jusqu'au 2026-10-08 (`64e8bef`), trois écrivains, tous partis de la page `/module-cessions/import`
  (envoi manuel d'un fichier) : W1 `CsvImportController::import()`
  (`POST /api/module-cessions/csv/import`) range le fichier sur le disque local (dossier
  `csv_imports`), puis crée la ligne (`filename`, `source = 'dataInfogreffe'`, `status = 'pending'`,
  compteurs à 0) et lance `ProcessCsvImportJob` ; W2 le job passe `status` à `processing`, puis
  `failed` ou `done`, écrit `total_rows`, les trois autres compteurs (par lot), `error_details` et
  `imported_at`, et supprime le fichier dans son `finally` ; W3 `rollback()`
  (`DELETE /api/module-cessions/csv/import/{id}`) supprime les lignes `rcs_changes_2025` de
  l'import et passe `status` à `rolled_back`, sa ligne restant. Aucun code n'a jamais supprimé de
  ligne `csv_imports` (preuves `rcs_changes_2025.md`, Q3). Statuts écrits : tous dans l'ENUM.
  `git show '64e8bef^:app/Http/Controllers/ModuleCessions/CsvImportController.php' | grep -n -E "public function|->store\(|storeAs|Storage::|CsvImport::create|ProcessCsvImportJob::dispatch|->delete\(|unlink|getRealPath|move\("` ;
  `git show '64e8bef^:app/Http/Controllers/ModuleCessions/CsvImportController.php' | grep -n -E "CsvImport::create|'source' +=> 'dataInfogreffe'|'status' +=> 'pending'|ProcessCsvImportJob::dispatch|'rolled_back'"` (relevé A) ;
  `git show '64e8bef^:app/Jobs/ProcessCsvImportJob.php' | grep -n -E "try \{|finally|catch|Storage::disk\('local'\)->delete|public function handle|->update\("`
  ```
  50:    public function analyze(Request $request): JsonResponse
  57:        $handle = fopen($file->getRealPath(), 'r');
  155:    public function import(Request $request): JsonResponse
  166:        $path = $file->store('csv_imports', 'local');
  168:        $csvImport = CsvImport::create([
  178:        ProcessCsvImportJob::dispatch(
  216:    public function rollback(int $id): JsonResponse
  225:            RcsChange2025::where('import_batch_id', $import->id)->delete();
  170:            'source'         => 'dataInfogreffe',   171: 'status' => 'pending',   226: $import->update(['status' => 'rolled_back']);
  38: public function handle(): void   41: $import->update(['status' => 'processing']);   46: … ['status' => 'failed']   51: try {   56: … ['total_rows' => …]
  61: } catch (\Throwable $e) {   62: … ['status' => 'failed']   68: } finally {   70: Storage::disk('local')->delete($this->filePath);
  158: $import->update([ (compteurs)   175: $import->update([ (done, error_details, imported_at)
  ```
- Un fichier envoyé ne restait sur le disque que si la création de la ligne ou le lancement du
  job échouait après son rangement (l. 166 puis 168), ou si le job s'arrêtait avant son `try`
  (fichier introuvable, l. 45-49) ; `analyze()` lit le fichier envoyé sans le ranger (déduit du
  code). En prod, le dossier du disque local (`storage/app/private`) n'est un volume que depuis le
  2026-09-21 (`58a0696`) : avant, il vivait dans le conteneur, recréé à chaque déploiement.
  `git show '64e8bef^:app/Jobs/ProcessCsvImportJob.php' | sed -n '43,49p'` ;
  `grep -n -A3 "'local' => \[" config/filesystems.php` ; `grep -n -E "volumes:|storage|app_public|- \./|:/var/www" docker-compose.prod.yml` ;
  `git log --format='%h %ad %s' --date=short -S'app_private' -- docker-compose.prod.yml`
  ```
  $fullPath = Storage::disk('local')->path($this->filePath);
  if (!file_exists($fullPath)) { $import->update(['status' => 'failed']); Log::error(…); return; }
  35:            'root' => storage_path('app/private'),
  50:      - app_private:/var/www/storage/app/private
  feb1ad8 2026-10-09 chore(docker): justifier le worker unique par SIRENE et retirer app_private de queue
  58a0696 2026-09-21 fix(queue): aucun conteneur n'executait les jobs de la table jobs
  ```

## Q4 — Lecteurs

- L1 — Page Admin : `AdminStatusService::fetchTableCounts()` compte la table (l. 154) dans le
  cache `admin.status.aggregates` (600 s), réchauffé toutes les 4 minutes par `admin:warm-status` ;
  la tuile « Imports CSV » (l. 198) est rendue par la section « Base de données » d'`Admin.tsx`,
  chargée par `fetch('/api/admin/status')`. Aucun autre lecteur : ni page, ni export, ni score, ni
  test ; la page `CsvImport.tsx` et les lectures `status()` et `history()` sont retirées depuis
  `64e8bef`.
  `sed -n '19p;26p;154p;198p' app/Services/AdminStatusService.php | cut -c1-120` ; `sed -n 319,323p bootstrap/app.php` ;
  `grep -n -E "data.db_stats.map|fetch\('/api/admin/status'\)" resources/js/pages/Admin.tsx` ;
  `git grep -l -i -E "csv_import|CsvImport" -- tests resources/js` (vide)
  ```
  const AGGREGATES_TTL = 600;
  [$companies, $bodacc, $tableCounts] = Cache::remember(CacheKeys::ADMIN_STATUS_AGGREGATES, self::AGGREGATES_TTL, fn () => [
  UNION ALL SELECT 'csv_imports',         COUNT(*) FROM csv_imports
  ['table' => 'csv_imports',        'label' => 'Imports CSV',                 'count' => $tableCounts['csv_imports'] ?? 0],
  $schedule->command('admin:warm-status') ->everyFourMinutes() ->timezone('Europe/Paris') ->withoutOverlapping(5) ->runInBackground()
  229:        fetch('/api/admin/status')
  791:                                    {data.db_stats.map((stat) => (
  ```
- En prod, le 2026-10-25 de 10:32 à 10:36 UTC, la clé `admin.status.aggregates` était en cache
  (forme `laravel-cache-admin.status`, 1 ligne), seule à porter une donnée de la table.
  `grep -n 'admin.status' database/audit/complement-divers-prod.txt` ; `grep -n 'ADMIN_STATUS_AGGREGATES =' app/Support/CacheKeys.php`
  ```
  14:laravel-cache-admin.status	1	1123	0
  46:    const ADMIN_STATUS_AGGREGATES = 'admin.status.aggregates';
  ```

## Q5 — Fraîcheur

- Aucun cron ni écrivain ; seul `admin:warm-status` recompte la table, toutes les 4 minutes
  (cache 600 s, Q4).
  `grep -n -i -E "csv" bootstrap/app.php` (vide)

## Q6 — Historique

- Créée le 2026-03-03 avec l'import DataInfogreffe (Q1). Le 2026-03-04, `7154607`, dont le message
  dit l'import « pas pertinent pour le moment », change dans le contrôleur la taille admise du
  fichier (50 à 200 Mo), les noms de colonnes de date reconnus et les messages d'erreur, sans
  aucune écriture de table. Page, contrôleur, job et routes retirés le 2026-10-08 (`64e8bef`,
  #170, fermée le 2026-10-08 à 08:38:54 UTC), qui a gardé tables, modèles, migrations et Admin, et
  laissé sur le disque « les fichiers déjà importés ». Aucune migration de données.
  `git show --stat --format='%h %ad %s' --date=short 7154607 | sed -n '1p;4p'` ;
  `git show 7154607 -- app/Http/Controllers/ModuleCessions/CsvImportController.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | cut -c1-110` ;
  `git show 7154607 -- app/Http/Controllers/ModuleCessions/CsvImportController.php app/Jobs/ProcessCsvImportJob.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -c -E "CsvImport::|->update\(|RcsChange2025::"` ;
  `gh issue view 170 --json title,state,closedAt,body --jq '.title, .state, .closedAt, (.body | split("\n") | map(select(test("csv_imports|CsvImport|fichiers|disque"; "i"))) | .[] | .[0:220])'`
  ```
  7154607 2026-03-04 modification csv import de fichier, mais pour le moment pas pertinent
   .../ModuleCessions/CsvImportController.php         |  12 +-
  -        'date_changement'   => ['date', 'date_effet', 'date_changement'],
  +        'date_changement'   => ['date', 'date_effet', 'date_changement', 'date_acte', 'date_depot', …
  -            'file' => 'required|file|mimes:csv,txt|max:51200', // max 50 MB
  +            'file' => 'required|file|mimes:csv,txt|max:204800', // max 200 MB
  (messages « Colonne SIREN introuvable », « Colonne date introuvable » réécrits)
  0
  S2 — Supprimer la page d'import CSV RCS
  CLOSED
  2026-10-08T08:38:54Z
  - Ne pas toucher : `app/Models/CsvImport.php`, `app/Models/RcsChange2025.php`, les migrations, `AdminStatusService`
  - Les fichiers déjà importés dans `storage/app/csv_imports/` : laissés sur disque (R3 décide de leur purge en prod).
  ```
  Le « R3 » de #170 est le lot R3 du plan de refonte (« Revue complète de Docker, dev et prod »),
  non la réparation R3 de `database/audit/reparations.md`, fichier créé le 2026-10-22.
  `grep -n -E '^\| R3 \|' BACKLOG.md` ; `git log --diff-filter=A --format='%h %ad' --date=short -- database/audit/reparations.md`
  ```
  41:| R3 | Revue complète de Docker, dev et prod | ☐ | |
  d8f7a8e 2026-10-22
  ```

## Q7 — Mesures de prod

- Prod : 0 ligne, 0.05 Mo, toutes les colonnes à 0 (relevé du 2026-10-20) ; compteur
  `AUTO_INCREMENT` à 1 le 2026-10-20 au soir (M6, lu par `information_schema` ; un compteur ne se lit
  qu'après la première ouverture de la table depuis le démarrage du serveur, preuves
  `rcs_changes_2025.md`, dernière section). Date de création en prod non mesurée (AN1b).
  `grep -n '^csv_imports' $R | cut -c1-110` ; `sed -n 38,39p $S`
  ```
  13:csv_imports	{"lignes":0,"taille_mo":0.05,"colonnes":{"id":0,"filename":0,"source":0,"status":0,…
  compteur_file	compteur_historique	compteur_jobs	compteur_rcs	compteur_csv_imports
  175086	267	16	1	1
  ```
- Dev : 0 ligne, compteur à 1 (Q1) ; aucun fichier sous le disque local de dev.
  `ls -la storage/app/ storage/app/private/`
  ```
  storage/app/ : .gitignore private public   ·   storage/app/private/ : .gitignore   (aucun dossier csv_imports)
  ```

## Q8 — Fiabilité

- Toutes les colonnes sont vides parce que la table n'a aucune ligne : aucun écrivain depuis le
  2026-10-08 (Q3) ; avant, le seul était l'import manuel. Supposé (déduit du compteur à 1 en prod
  et du comportement de MySQL 8.0 et plus, preuves `rcs_changes_2025.md`, dernière section) :
  aucune ligne n'a jamais été insérée en prod, donc aucun import lancé ; seule une remise à zéro à
  la main (`TRUNCATE`), qu'aucun code ne fait, reste possible. La date de création de prod (AN1b)
  bornerait ce « jamais ». Aucune valeur fausse n'est possible : aucune ligne. (Corrigé par la
  prod : table créée le 2026-03-12 22:40:35 UTC, compteur à 1 le 2026-10-25 : aucune ligne insérée
  depuis sa création, sauf `TRUNCATE` à la main, qui l'aurait redatée ; section « Mesures de
  production du 2026-10-25 ».)
- Fichiers d'import restés sur le disque de prod : supposé aucun (déduit : sans ligne créée, seul un
  échec juste après le rangement du fichier en laisserait un, Q3 ; et avant le 2026-09-21 le dossier
  disparaissait à chaque déploiement). Fait hors base : question à l'utilisateur (règle 9).

## Q9 — Conséquences

- La page Admin affiche une tuile « Imports CSV : 0 » pour une fonction retirée le 2026-10-08, et
  `admin:warm-status` compte toutes les 4 minutes une table vide (coût négligeable, supposé : table
  de 0.05 Mo). Aucun lecteur métier (Q4).
- Ce qui reste de la table sans `rcs_changes_2025`. Le chantier B1 de la fiche `rcs_changes_2025`
  d'`audit-base.md` (suppression de la table, du modèle `RcsChange2025` et de la relation
  `CsvImport::rcsChanges()`, avec leurs lecteurs, dont sa propre ligne d'Admin, l. 153 et 197)
  laisse `csv_imports` hors de son périmètre (« sa seule table parente, qui perd sa raison
  d'être ») ; il en reste alors : la table, vide, sans écrivain et sans aucune clé qui la vise (la
  seule part avec `rcs_changes_2025`) ; ses deux migrations ; le modèle `CsvImport` réduit à
  `$fillable` et `$casts` ; la ligne du `UNION` et la tuile de l'Admin (l. 154 et 198) ; et les
  éventuels fichiers du disque de prod (Q8). Rien d'autre ne la lit ni ne l'écrit (inventaire de
  Q3). Tant que `rcs_changes_2025` existe, MySQL refuse de supprimer `csv_imports`, table parente
  d'une clé étrangère (supposé : comportement documenté, non rejoué, il faudrait écrire) ; retirer
  la table sans la ligne l. 154 ferait échouer `admin:warm-status` et `/api/admin/status` (déduit
  du code, comme pour `rcs_changes_2025`).
  `sed -n 126p audit-base.md | grep -o -E "N'en fait pas partie[^—]*"` ;
  `sed -n '153,154p;197,198p' app/Services/AdminStatusService.php | cut -c1-100`
  ```
  N'en fait pas partie : `csv_imports`, sa seule table parente, qui perd sa raison d'être et relève de sa fiche D1f (#291)
  UNION ALL SELECT 'rcs_changes_2025',    COUNT(*) FROM rcs_changes_2025
  UNION ALL SELECT 'csv_imports',         COUNT(*) FROM csv_imports
  ['table' => 'rcs_changes_2025',   'label' => 'Changements RCS 2025',       'count' => $tableCounts['rcs_changes_2025'] ?? 0],
  ['table' => 'csv_imports',        'label' => 'Imports CSV',                 'count' => $tableCounts['csv_imports'] ?? 0],
  ```

## Mesures de prod manquantes

Mesure regroupée du groupe (identifiants AN0 à AN99, SQL gardé dans le fichier de travail de la
fusion, hors dépôt, jusqu'à son versement sous `database/audit/`) ; pour cette table :

- **AN1a, AN1b** — lignes, plus grand id, date de création et compteur de prod, le compteur lu
  après un `COUNT(*)` qui ouvre la table : depuis quand la table existe-t-elle en prod, et son
  compteur dit-il toujours qu'aucune ligne n'a été insérée ?
- **AN3a, AN3b** — clé étrangère de `rcs_changes_2025` et ENUM du statut en prod : la clé est-elle
  là (préalable de l'ordre de suppression), l'ENUM a-t-il ses 5 valeurs ?
- **AN4a, AN4b** — empreinte des colonnes et index de prod : schéma identique à la dev ?
- Hors base (règle 9) : reste-t-il des fichiers sous `storage/app/private/csv_imports/` dans le
  volume `app_private` de prod ? Question à l'utilisateur.

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-annonces.sql`, sortie
`database/audit/complement-divers-annonces-prod.txt`, lancée le 2026-10-25 de 19:44:58 à 19:45:33
UTC (20:44 Paris), en lecture seule. Règle 8 : aucun écrivain (Q3).

- Vide (AN1a) : 0 ligne. Création et compteur (AN1b) : créée le 2026-03-12 22:40:35 UTC, compteur
  à 1, 3 index : aucune ligne insérée depuis la création (Q8, corrigé).
- Clé étrangère (AN3a) : `rcs_changes_2025_import_batch_id_foreign`, de `rcs_changes_2025` vers
  `csv_imports`, `NO ACTION` à la suppression et à la mise à jour : la table ne peut être supprimée
  qu'après `rcs_changes_2025`, ou avec elle.
- Statut (AN3b) : ENUM `pending`, `processing`, `done`, `failed`, `rolled_back`. Schéma (AN4a,
  AN4b) : 12 colonnes, index `source`, `status` et clé primaire, égaux à la dev.

## Vérification du 2026-10-26

- Fichiers d'import restés sur le disque de prod, lancée avec l'accord de l'utilisateur, en lecture
  seule : `ssh <serveur> "docker exec laravel-inertia-app-prod sh -c 'find /var/www/storage/app/private/csv_imports -type f 2>/dev/null | wc -l; du -sh /var/www/storage/app/private/csv_imports 2>&1'"`
  → `0` et `No such file or directory` : le dossier n'existe pas, aucun fichier ne reste (Q8, prouvé).

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : aucun écrivain.

- Identifiant InnoDB (SM13) : 1213, parmi ceux des tables du chargement du 2026-03-12 (1184 à 1226) :
  la table n'a jamais été recréée par `TRUNCATE` depuis ; avec le compteur à 1, aucune ligne n'y a
  été écrite depuis le chargement de la base de prod.

## Q10 — Suppression de la table et du modèle `CsvImport`

1. Dépendance. La clé étrangère `rcs_changes_2025_import_batch_id_foreign` est en `NO ACTION` en prod : `grep -n '^AN3a' database/audit/complement-divers-annonces-prod.txt` → `AN3a rcs_changes_2025_import_batch_id_foreign rcs_changes_2025 csv_imports NO ACTION NO ACTION`. `csv_imports` ne se supprime donc qu'avec `rcs_changes_2025` ou après elle. Or la conduite du chantier de `rcs_changes_2025` reste ouverte : `sed -n 126p audit-base.md | grep -o -E "décidé le 2026-10-22[^)]*"` → `décidé le 2026-10-22 : à trancher avec la synthèse D1h, #293`. Ce chantier en dépend : c'est un préalable, que la fiche ne dit pas.
2. Code touché. Inventaire complet : `git grep -n -i -e csv_imports -e CsvImport -e "Imports CSV" -e "module-cessions/import" -- app routes bootstrap resources config database tests ':!database/audit'` → les deux modèles, `AdminStatusService.php:154` et `:198`, trois migrations.
   - `app/Models/CsvImport.php` : le fichier entier ; sa relation `rcsChanges()` (l. 30-33) part avec le chantier de `rcs_changes_2025`.
   - `app/Models/RcsChange2025.php:30-33` (`csvImport()`) : supprimé avec ce modèle par le chantier de `rcs_changes_2025` ; rien à faire ici.
   - `app/Services/AdminStatusService.php:154` (ligne du `UNION` de `fetchTableCounts()`) et `:198` (tuile « Imports CSV ») : dans la même livraison que la migration. `deploy.sh` migre avec le code neuf (étape 5, l. 132), après le `down` (l. 73) : aucun ancien code ne lit la table supprimée. Si la ligne 154 restait, `fetchTableCounts()` lèverait une erreur SQL : `admin:warm-status` (toutes les 4 min, `bootstrap/app.php` l. 319-324) échouerait, et `/api/admin/status` (`routes/web.php:59`) rendrait une erreur 500 au premier appel sans cache.
   - Cache `admin.status.aggregates` (`app/Support/CacheKeys.php:46` ; 600 s, `AdminStatusService.php:19` et `:26`) : il garde un tableau qui porte la clé `csv_imports`. `deploy.sh` vide le cache à l'étape 7 (l. 143, `optimize:clear`, qui lance `cache:clear` : `grep -n "'cache' =>" vendor/laravel/framework/src/Illuminate/Foundation/Console/OptimizeClearCommand.php` → `63: 'cache' => 'cache:clear',`), et le code neuf ne lit plus la clé : sans effet.
   - Front : rien. `resources/js/pages/Admin.tsx` rend les tuiles sans les nommer (`interface DbStat { table: string; label: string; count: number }`, l. 92-95 ; `data.db_stats.map`, l. 791) : la tuile disparaît sans changement du front.
   - Routes, configuration, crons, jobs, seeders, fabriques, tests : rien (inventaire ci-dessus ; `git grep -n -i -E "AdminStatusService|db_stats|admin/status" -- tests` → vide).
3. Migration. Il en faut une nouvelle, qui supprime `rcs_changes_2025` puis `csv_imports`, ou une migration datée après celle de `rcs_changes_2025`. Les trois d'origine restent ; elles sont passées en prod aux lots 12 et 13 : `grep -n -E "csv_imports|rcs_changes" database/audit/complement-divers-laravel-prod.txt` → `L4b 25 12 …create_csv_imports_table` · `L4b 27 12 …create_rcs_changes_2025_table` · `L4b 29 13 …update_csv_imports_add_error_details`. Dans le mauvais ordre, MySQL refuse de supprimer une table parente d'une clé étrangère (supposé : comportement documenté, non rejoué, base de dev en lecture seule) : `deploy.sh` s'arrête alors à l'étape 5 (`set -e`, l. 3), après le `down`, et le site reste fermé, nginx, scheduler et worker ne repartant qu'à la ligne 168, jusqu'à la reprise à la main (`sed -n 187,189p DEPLOY.md`). `composer test` rejoue toutes les migrations sur la base de test (`RefreshDatabase`) et attrape cet ordre avant le déploiement.
4. Requêtes d'audit versionnées. `database/audit/complement-divers-annonces.sql:51` (AN1a, `FROM csv_imports`) échouerait si on la relançait après la suppression. Les lignes 66, 72, 74, 81 et 85 du même fichier et `database/audit/complement-scan.sql:113-116` lisent `information_schema` et rendraient un vide (`grep -n "csv_imports" database/audit/complement-scan.sql database/audit/complement-divers-annonces.sql`). `database/audit/mesures-base.sql` construit sa liste depuis `information_schema` (l. 7, 73, 81-82) : rien à y changer.
5. Données, disque, exécution. 0 ligne et compteur à 1 en prod : `grep -n -E "^AN1(a|b)\s+csv_imports" database/audit/complement-divers-annonces-prod.txt` → `AN1a csv_imports 0 NULL` · `AN1b csv_imports 2026-03-12 22:40:35 1 0 0.05 3` ; aucun fichier dans le volume (vérification du 2026-10-26, preuves). Rien n'est perdu ; l'absence de sauvegarde (#125 abandonnée) est sans objet. Une table de 0.05 Mo se supprime à l'instant et son fichier rend sa place au disque. Aucun cron ne l'écrit : aucun créneau à éviter, le scheduler étant de toute façon arrêté pendant la migration.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Périmètre du chantier en contradiction avec celui de `rcs_changes_2025` (D1c).**
   - Fiche, Chantier B1 : « suppression — de la table, du modèle `CsvImport` et de sa relation … Touche : `RcsChange2025::csvImport()`, … ». `sed -n 360p audit-base.md | grep -o -E "du modèle .CsvImport. et de sa relation|Touche : .RcsChange2025::csvImport\(\)."` → les deux passages.
   - Juste : le chantier de `rcs_changes_2025` supprime déjà le modèle `RcsChange2025`, donc `csvImport()` (`app/Models/RcsChange2025.php:30-33`), et la relation `CsvImport::rcsChanges()` (`app/Models/CsvImport.php:30-33`) : `sed -n 126p audit-base.md | grep -o -E "du modèle .RcsChange2025. et de la relation .CsvImport::rcsChanges\(\)."` → `du modèle \`RcsChange2025\` et de la relation \`CsvImport::rcsChanges()\``. La clé étrangère impose de supprimer `csv_imports` avec `rcs_changes_2025` ou après elle : quand ce chantier passe, les deux méthodes ont déjà disparu. Il ne lui reste que le fichier `CsvImport.php`, sans relation, les lignes 154 et 198 d'`AdminStatusService.php` et une migration.
   - Correction proposée : « Touche : le modèle `CsvImport` (sa relation `rcsChanges()` part avec le chantier de `rcs_changes_2025`), la ligne 154 du `UNION` et la tuile l. 198 d'`AdminStatusService`, dans la même livraison que la migration ; une migration nouvelle, après celle qui supprime `rcs_changes_2025` ; les trois migrations d'origine restent ».

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### csv_imports$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Chantier B1 : la relation `rcsChanges()` part avec le chantier de `rcs_changes_2025`, suppression conditionnée à sa décision).

## Écarts A/B tranchés par la fusion (2026-10-25)

- Écart A/B tranché : A ne disait pas ce que devenait le fichier envoyé / B : le job le supprimait
  dans son `finally` → retenu, avec la réserve d'un fichier rangé puis non traité (Q3),
  `git show '64e8bef^:app/Jobs/ProcessCsvImportJob.php' | grep -n -E "try \{|finally|Storage::disk\('local'\)->delete"`,
  `51: try { · 68: } finally { · 70: Storage::disk('local')->delete($this->filePath);`.
- Écart A/B tranché : A, ce qui reste sans `rcs_changes_2025` : table, migrations, modèle, deux
  lignes d'Admin / B : la même liste et les fichiers éventuels du disque de prod → les deux, plus le
  volume `app_private`, présent seulement depuis le 2026-09-21 (Q3, Q9),
  `git log --format='%h %ad %s' --date=short -S'app_private' -- docker-compose.prod.yml`,
  `58a0696 2026-09-21 fix(queue): …`.
- Écart A/B tranché : A, rien sur la taille / B : 0.05 Mo = 3 pages, une par index → retenu, et
  vérifié sur 9 tables vides de dev (Q1), requête des pages de Q1, `csv_imports 16384 32768 0.05 3 3.0000`.
- Écart A/B tranché : A, rien / B : `error_details` en prod, donc migration du lot 13 passée →
  retenu (Q1), `awk … $R` (12 colonnes) et `sed -n 13p $R`, `"error_details":0`.
- Écart A/B tranché : A, `7154607` ne change « que des libellés et la taille admise » / B : jugé
  « pas pertinent », sans détail → il change aussi les noms de colonnes de date reconnus ; aucune
  écriture de table (Q6), `git show 7154607 -- …CsvImportController.php | grep -E '^[-+]'`,
  `'date_changement' => ['date', 'date_effet', 'date_changement', 'date_acte', …`.
- Écart A/B tranché : questions à l'utilisateur, A : un import a-t-il été lancé en prod ? / B :
  reste-t-il des fichiers sur le disque de prod ? → une seule question gardée, celle des fichiers ;
  la première a sa réponse supposée par le compteur (Q8) et sera bornée par AN1b,
  `sed -n 38,39p $S`, `175086 267 16 1 1`.
