# enrichment_logs

Preuves fusionnées des relevés A et B (#289, étape 3 de `database/audit/METHODE.md`), 2026-10-22.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, MySQL 8.4.11 ; `SELECT`, `SHOW` et `EXPLAIN` seulement, chaque lot précédé de
`SET SESSION TRANSACTION READ ONLY;`), relancée à la fusion le 2026-10-22 entre 15:44 et 17:45 UTC.
Prod = `database/audit/mesures-prod-2026-10-20.txt` (versionné le 2026-10-20 à 10:16 Paris) ;
`$PA` = `database/audit/complement-annonces-prod.txt` (versionné le 2026-10-20 à 21:42 Paris) ;
`$PV` = `database/audit/verification-urgents-prod.txt` (versionné le 2026-10-22 à 10:07 Paris).
`$DEV` = sortie de dev de `database/audit/complement-entreprises.sql` (EN7, EN8), écrite le
2026-10-22 à 14:51 UTC, gardée hors dépôt et recopiée ici ; cette requête n'a pas encore tourné en
prod. Heures de la base en UTC (`config/app.php:68`) ; heures des crons en heure de Paris
(`->timezone('Europe/Paris')`, `bootstrap/app.php`).
La base de dev est une copie de la prod restaurée le 2026-08-17 (`bodacc_scan_jobs.md`, Q7) : ses
lignes antérieures à cette date viennent de la prod, moins ce que les purges de dev ont retiré
depuis (Q5).

## Q1 — Schéma

- Colonnes et index (dev) : `company_id` obligatoire, clé étrangère vers `companies (id)` en
  `ON DELETE CASCADE` (suppression des journaux avec l'entreprise) ; `source_type` texte libre,
  sans ENUM (liste fermée de valeurs) ; `status` ENUM `success`, `failed`, `partial`, défaut
  `success` ; trois compteurs `NOT NULL DEFAULT 0` ; `error_message` texte ; `duration_ms` ;
  `created_at` posé par MySQL, sans `updated_at`. Cinq index secondaires. Schéma de prod non lu
  (supposé identique : la table de dev vient de la restauration du 2026-08-17). (Corrigé par la
  prod : IX1 donne en prod les six mêmes index ; les colonnes n'y sont pas lues, section
  « Mesures de production du 2026-10-24 (relecture) ».)
  `echo "SHOW CREATE TABLE enrichment_logs\G" | $DB`
  ```
  `company_id` bigint unsigned NOT NULL,
  `source_type` varchar(255) NOT NULL,
  `status` enum('success','failed','partial') NOT NULL DEFAULT 'success',
  `records_added` int NOT NULL DEFAULT '0',
  `records_updated` int NOT NULL DEFAULT '0',
  `records_deleted` int NOT NULL DEFAULT '0',
  `error_message` text CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci,
  `duration_ms` int DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY `enrichment_logs_company_id_index` (`company_id`),
  KEY `enrichment_logs_source_type_index` (`source_type`),
  KEY `enrichment_logs_status_index` (`status`),
  KEY `enrichment_logs_created_at_index` (`created_at`),
  KEY `idx_enrichment_company_source` (`company_id`,`source_type`),
  CONSTRAINT `enrichment_logs_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
  ) ENGINE=InnoDB AUTO_INCREMENT=2610659 …
  ```
- Trois migrations : création (`4f5c592`, 2025-12-07) ; `error_message` passé en `utf8mb4`
  (`3d4b81f`, 2026-03-25, commentaire retouché par `2b8626d`) ; index `(company_id, source_type)`
  (`b4be543`, 2026-04-01, commentaire retouché par `1683077`). Aucune ne touche l'ENUM `status`,
  inchangé depuis la création.
  `for f in database/migrations/2025_12_07_120006_create_enrichment_logs_table.php database/migrations/2026_03_25_000000_fix_utf8mb4_text_columns.php database/migrations/2026_04_01_000000_add_index_to_enrichment_logs.php; do git log --follow --format='%h %ad %s' --date=short -- "$f" | cut -c1-62; done` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%enrichment_logs%' OR migration LIKE '%fix_utf8mb4%' ORDER BY id;" | $DB` ;
  `sed -n 22,25p database/migrations/2026_03_25_000000_fix_utf8mb4_text_columns.php`
  ```
  4f5c592 2025-12-07 migration et services
  2b8626d 2026-04-01 fix: apply all PR review comments — pct t
  3d4b81f 2026-03-25 connecion et maj des donnes avec legifrance
  1683077 2026-04-01 fix: apply all review comments — bindings
  b4be543 2026-04-01 correction des tickets
  2025_12_07_120006_create_enrichment_logs_table	4
  2026_03_25_000000_fix_utf8mb4_text_columns	20
  2026_04_01_000000_add_index_to_enrichment_logs	21
  // enrichment_logs.error_message
  DB::statement("ALTER TABLE `enrichment_logs` MODIFY COLUMN `error_message` TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
  ```
- Index plus lourds que les données (dev) : 96,64 Mo contre 70,61 Mo. L'index `company_id` seul
  (25,53 Mo) double le début de l'index `(company_id, source_type)`. Fait de A seul, vérifié.
  (Corrigé par la prod : en prod, les index pèsent moins que les données, 205,31 Mo contre
  326,38 Mo, et l'index `company_id` seul 50,28 Mo, IX1 et IX2.)
  `echo "SELECT ROUND(data_length/1048576,2), ROUND(index_length/1048576,2) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'enrichment_logs'; SELECT index_name, ROUND(stat_value*@@innodb_page_size/1048576,2) FROM mysql.innodb_index_stats WHERE database_name = DATABASE() AND table_name = 'enrichment_logs' AND stat_name = 'size' ORDER BY index_name;" | $DB`
  ```
  70.61	96.64
  PRIMARY 70.61 · enrichment_logs_company_id_index 25.53 · enrichment_logs_created_at_index 11.52
  enrichment_logs_source_type_index 15.55 · enrichment_logs_status_index 11.52 · idx_enrichment_company_source 32.53
  ```
- Seule la date du dernier journal de la fiche entreprise (Q4 L3) prend l'index `company_id` seul ;
  le filtre « déjà fait » des crons (Q4 L2) et la purge (Q3 W3) prennent déjà l'index
  `(company_id, source_type)`. Ajouté le 2026-10-24 (dev, 10:10 UTC), pour le chantier de la fiche.
  `echo "EXPLAIN SELECT created_at FROM enrichment_logs WHERE company_id = 5244 ORDER BY created_at DESC LIMIT 1; EXPLAIN SELECT COUNT(*) FROM companies c WHERE c.deleted_at IS NULL AND c.siren <> '' AND NOT EXISTS (SELECT 1 FROM enrichment_logs l WHERE l.company_id = c.id AND l.source_type = 'annuaire' AND l.status = 'success');" | $DB`
  ```
  1 SIMPLE enrichment_logs ref enrichment_logs_company_id_index,idx_enrichment_company_source enrichment_logs_company_id_index 8 const 24
  1 SIMPLE c ALL companies_siren_unique NULL …
  1 SIMPLE l ref …,idx_enrichment_company_source idx_enrichment_company_source 1030 laravel.c.id,const 1
  ```
- Compteur et identifiants (dev) : compteur 2610659, plus grand id 2610658, 447837 lignes ; 2162821
  numéros manquent sous le plus grand. 2113526 sont antérieurs à la copie (ids jusqu'à 2478953,
  dernière ligne copiée du 2026-08-16 23:42:01 UTC), 39994 postérieurs (ids 2488255 à 2610658, dès
  le 2026-08-18 02:01:08 UTC), et 9301 numéros entre les deux n'ont aucune ligne. Supposé : lignes
  supprimées surtout par la purge (Q3 W3), en prod avant la copie puis en dev ; la cascade de Q3 W4
  n'a aujourd'hui rien à supprimer, et un numéro sauté par un `INSERT` en échec reste rare.
  Écart A/B tranché : B attribuait « plus de 2,1 millions » de suppressions à la purge sans séparer
  la prod de dev ; A ne lisait pas le compteur.
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT table_name, create_time, auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'enrichment_logs'; SELECT COUNT(*), MIN(id), MAX(id) FROM enrichment_logs; SELECT SUM(created_at < '2026-08-17 15:07:48'), MAX(IF(created_at < '2026-08-17 15:07:48', id, NULL)), MIN(IF(created_at >= '2026-08-17 15:07:48', id, NULL)), SUM(created_at >= '2026-08-17 15:07:48'), MAX(IF(created_at < '2026-08-17 15:07:48', created_at, NULL)), MIN(IF(created_at >= '2026-08-17 15:07:48', created_at, NULL)) FROM enrichment_logs;" | $DB`
  ```
  enrichment_logs	2026-08-17 15:07:48	2610659
  447837	94	2610658
  365427	2478953	2488255	82410	2026-08-16 23:42:01	2026-08-18 02:01:08
  ```

## Q2 — Modèle

- `app/Models/EnrichmentLog.php` : pas de `$table` (Eloquent déduit `enrichment_logs`) ;
  `$fillable` = les 8 colonnes écrites ; `$casts` des trois compteurs, de `duration_ms` et de
  `created_at` ; `$timestamps = false`, cohérent avec la table (pas d'`updated_at`, `created_at`
  posé par MySQL) ; ni scope, ni `booted()`, ni `SoftDeletes`. Inverse : `Company::enrichmentLogs()`.
  Aucun écart de nom avec le schéma. Modèle inchangé depuis sa création.
  `grep -n -E "fillable|casts|timestamps|function|SoftDeletes|booted|protected \\\$table" app/Models/EnrichmentLog.php` ;
  `grep -n "function enrichmentLogs" app/Models/Company.php` ;
  `git log --follow --format='%h %ad' --date=short -- app/Models/EnrichmentLog.php`
  ```
  13:    protected $fillable = [
  24:    protected $casts = [
  32:    public $timestamps = false;
  37:    public function company(): BelongsTo
  124:    public function enrichmentLogs()
  4f5c592 2025-12-07
  ```
- La relation `company()` n'est jamais appelée : les seuls journaux chargés le sont par la page
  Admin, qui ne lit ni ne charge `company`. Fait de A seul, vérifié.
  `git grep -n -E "EnrichmentLog::" -- app | cut -c1-90` ;
  `git grep -n -E -- "->company\b|with\('company'|load\('company'" -- app/Services/AdminStatusService.php; echo "rc=$?"`
  ```
  app/Models/Company.php:126:        return $this->hasMany(EnrichmentLog::class);
  app/Services/AdminStatusService.php:33:        $lastEnrichmentIds = EnrichmentLog::select('source_typ
  app/Services/AdminStatusService.php:37:        $lastEnrichments = EnrichmentLog::whereIn('id', $lastE
  app/Services/AdminStatusService.php:41:        $recentErrors = EnrichmentLog::where('status', 'error')
  app/Services/BanGeocoderService.php:216:        EnrichmentLog::create([
  app/Services/Traits/LogsEnrichment.php:36:        EnrichmentLog::create([
  rc=1
  ```
- Statuts : les écrivains ne passent que `success`, `failed` et `partial`, tous dans l'ENUM
  (25 appels littéraux, plus le statut calculé de la chronologie et le `partial` de Légifrance).
  Aucune ligne de dev n'a d'autre valeur. Le mode strict est actif : MySQL refuserait une valeur
  hors liste au lieu de la ranger vide. Le lecteur Admin cherche `error`, que l'ENUM n'a jamais
  eu (Q1, Q4 L1).
  `git grep -h -E "logEnrichment\(\\\$company, '[a-z]+'" -- app | grep -o -E "logEnrichment\(\\\$company, '[a-z]+'" | sort | uniq -c` ;
  `sed -n 67p app/Services/ProcedureTimelineService.php` ; `sed -n 148,149p app/Services/LegifranceService.php` ;
  `echo "SELECT COUNT(*) FROM enrichment_logs WHERE status NOT IN ('success','failed','partial'); SELECT @@sql_mode;" | $DB`
  ```
       20 logEnrichment($company, 'failed'
        5 logEnrichment($company, 'success'
                $added > 0 ? 'success' : 'partial',
                $this->logEnrichment(
                    $company, 'partial', 0, 0, 0,
  0
  ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
  ```
- Sources : `annuaire`, `infogreffe`, `legifrance`, `pappers`, `boamp` (déclarées par chaque
  service du trait) et `ban` (géocodeur) ; rien d'autre en dev (Q7).
  `git grep -n -A3 'function getEnrichmentSourceType' -- app | grep return` ;
  `grep -n "'source_type'" app/Services/BanGeocoderService.php`
  ```
  app/Services/AnnuaireEntreprisesService.php-36-        return 'annuaire';
  app/Services/InfogreffeService.php-38-        return 'infogreffe';
  app/Services/LegifranceService.php-123-        return 'legifrance';
  app/Services/PappersService.php-44-        return 'pappers';
  app/Services/ProcedureTimelineService.php-30-        return 'boamp';
  218:            'source_type'       => 'ban',
  ```

## Q3 — Écrivains

- W1 — Trait `LogsEnrichment::logEnrichment()` : un `EnrichmentLog::create` par appel, toutes les
  colonnes, jamais de mise à jour. Utilisé par les services Annuaire, Infogreffe, Légifrance,
  Pappers et la chronologie BODACC (`ProcedureTimelineService`, source `boamp`, nom gardé « pour
  compatibilité »).
  `sed -n 27,46p app/Services/Traits/LogsEnrichment.php` ; `git grep -n "use LogsEnrichment;" -- app`
  ```
  EnrichmentLog::create([
      'company_id'      => $company->id,
      'source_type'     => $this->getEnrichmentSourceType(),
      'status'          => $status,
      … 'error_message'   => $errorMessage,
      'duration_ms'     => (int) ((microtime(true) - $startTime) * 1000),
  AnnuaireEntreprisesService.php:24 · InfogreffeService.php:27 · LegifranceService.php:27 · PappersService.php:30 · ProcedureTimelineService.php:24
  ```
- W2 — `BanGeocoderService::logEnrichment()` : même création, `source_type = 'ban'`,
  `records_updated = 1` sur un succès.
  `sed -n 212,226p app/Services/BanGeocoderService.php`
  ```
  EnrichmentLog::create([ 'company_id' => $company->id, 'source_type' => 'ban', 'status' => $status,
      'records_added' => 0, 'records_updated' => $status === 'success' ? 1 : 0, … 'error_message' => $error,
  ```
- Statut écrit par chaque service : `success` avec message `null` ; `failed` (SIREN invalide,
  erreur HTTP, aucun résultat, exception) et `partial` (`boamp` sans événement, `legifrance` sans
  annonce à contenu) toujours avec un texte. Le message dit donc, par le code, si le statut n'est
  pas `success`.
  `git grep -n -E "logEnrichment\(" -- app | cut -c1-120`
  ```
  AnnuaireEntreprisesService.php:77 'failed' … 'Invalid or missing SIREN' · :98 'failed' $errorMsg · :105 'failed' "No results found for SIREN {siren}" · :111 'success' … null · :132 'failed' $lastError · :137 'failed' $lastError ?? 'Max retries exceeded'
  BanGeocoderService.php:45 'failed' "API error: …" · :52 'failed' "No geocoding result for {siren}" · :59 'failed' "Invalid coordinates for {siren}" · :68 'success', null · :77 'failed' $e->getMessage()
  InfogreffeService.php:51, 60, 68, 129 'failed' · :120 'success' … null
  LegifranceService.php:137 'failed' · :148 'partial' "Aucune annonce BODACC en base pour {siren}" · :193 'success' … null · :200 'failed'
  PappersService.php:56, 75, 82, 125 'failed' · :104 'success' … null
  ProcedureTimelineService.php:65 $added > 0 ? 'success' : 'partial' … 'No timeline events found in BODACC announcements' : null · :82 'failed'
  ```
- Déclencheurs et filtres de sélection (heure de Paris) :

  | Source | Déclencheur | Filtre de sélection |
  |---|---|---|
  | `boamp` | `enrich:boamp`, chaque jour 13:00 (`bootstrap/app.php:403-406`) | a des annonces, SIREN non vide, sans journal `boamp` à `success` (`EnrichFromBoampCommand.php:38-50`) |
  | `legifrance` | `enrich:legifrance`, chaque jour 14:00 (`:414-417`) | même filtre, source `legifrance` (`EnrichFromLegifranceCommand.php:38-50`) |
  | `annuaire` | `enrich:annuaire`, chaque jour 12:00 (`:377-380`) ; `enrich:annuaire --missing-address --targets-only`, dimanche 23:00 (`:391-394`) ; bouton « Annuaire » de la fiche entreprise et de la fiche vendeur | quotidien : SIREN non vide, sans journal `annuaire` à `success` (`EnrichFromAnnuaireCommand.php:42-43,69-71`) ; hebdomadaire : cibles sans adresse, journal ignoré (`:59-64,81-84`) |
  | `ban` | `enrich:geocode --limit=500`, chaque jour 04:00 (`:166-169`) | adresse et code postal présents, `latitude` nulle, 500 au plus (`EnrichGeocodeCommand.php:26-32,53`) ; ne lit pas le journal |
  | `infogreffe` | `enrich:infogreffe`, jamais planifié ; bouton « Infogreffe » de la fiche vendeur | cibles de score au moins 40 sans comptes Pappers (`EnrichFromInfogreffeCommand.php:28-39`) |
  | `pappers` | `opportunities:enrich`, jamais planifié ; bouton « Pappers » de la fiche entreprise | — |

  Les deux crons de l'Annuaire ne sont planifiés que si `SCHEDULE_ENABLE_ANNUAIRE_TASKS` vaut vrai
  (défaut vrai ; valeur de prod non lue : JL1 le dira). `bodacc:fix-naf` (06:00 Paris, même condition)
  appelle aussi l'API Annuaire, mais n'écrit pas le journal. (Corrigé par la prod : `enrich:annuaire`
  a terminé 17 passages en prod depuis le 2026-08-17, JL1b : les crons de l'Annuaire y sont
  planifiés.)
  `grep -n -E "command\('(enrich:(geocode|annuaire|boamp|legifrance)[^']*|logs:purge[^']*|companies:purge[^']*)'\)|dailyAt|weeklyOn|monthlyOn" bootstrap/app.php | grep -A1 -E "enrich:|purge"` ;
  `grep -n -E "whereDoesntHave\('enrichmentLogs'|source_type', '(annuaire|boamp|legifrance)'|where\('status', 'success'\)|whereHas\('bodaccAnnouncements'\)|where\('siren', '!=', ''\)" app/Console/Commands/EnrichFrom{Annuaire,Boamp,Legifrance}Command.php` ;
  `grep -n -E "whereNull\('latitude'\)|limit\(\\\$limit\)->chunk" app/Console/Commands/EnrichGeocodeCommand.php` ;
  `grep -n -E "enrich:infogreffe|opportunities:enrich" bootstrap/app.php; echo "rc=$?"` ;
  `grep -n -E "enableAnnuaireTasks" bootstrap/app.php` ; `grep -n SCHEDULE_ENABLE_ANNUAIRE_TASKS docker-compose.prod.yml` ;
  `grep -c -E "EnrichmentLog|logEnrichment" app/Console/Commands/FixBodaccNafCommand.php`
  ```
  166: command('enrich:geocode --limit=500') 167: ->dailyAt('04:00')
  377: command('enrich:annuaire') 378: ->dailyAt('12:00')
  391: command('enrich:annuaire --missing-address --targets-only') 392: ->weeklyOn(0, '23:00')
  403: command('enrich:boamp') 404: ->dailyAt('13:00')
  414: command('enrich:legifrance') 415: ->dailyAt('14:00')
  510: command('companies:purge --days=90') 511: ->monthlyOn(1, '03:30')
  519: command('logs:purge --days=30 --execute') 520: ->weeklyOn(0, '04:30')
  EnrichFromBoampCommand.php:38 ->whereHas('bodaccAnnouncements') :40 ->where('siren', '!=', '') :48 ->whereDoesntHave('enrichmentLogs', … :49 'boamp' :50 ->where('status', 'success')
  EnrichFromLegifranceCommand.php : mêmes lignes 38, 40, 48, 49 ('legifrance'), 50
  EnrichFromAnnuaireCommand.php:43 ->where('siren', '!=', '') :69 ->whereDoesntHave('enrichmentLogs', … :70 'annuaire' :71 ->where('status', 'success')
  32: $query->whereNull('latitude');   53: $query->limit($limit)->chunk(100, …
  rc=1
  34: $enableAnnuaireTasks = filter_var(env('SCHEDULE_ENABLE_ANNUAIRE_TASKS', true), FILTER_VALIDATE_BOOLEAN);
  206: if ($enableAnnuaireTasks) {   376: if ($enableAnnuaireTasks) {
  42:      SCHEDULE_ENABLE_ANNUAIRE_TASKS: ${SCHEDULE_ENABLE_ANNUAIRE_TASKS:-true}
  84:      SCHEDULE_ENABLE_ANNUAIRE_TASKS: ${SCHEDULE_ENABLE_ANNUAIRE_TASKS:-true}
  0
  ```
- Boutons : la fiche entreprise propose Annuaire, Pappers et INPI ; la fiche vendeur Annuaire, INPI
  et Infogreffe. La route `POST /api/companies/{siren}/enrich/infogreffe` existe sans appelant
  front. Écart A/B tranché : A plaçait un bouton Infogreffe sur la fiche entreprise ; il n'y est
  pas. B ne disait pas quels boutons.
  `grep -n -E "const enrich = async|/enrich/\\\$\{type\}" resources/js/pages/EntrepriseDetails.tsx` ;
  `grep -n -E "type EnrichType|/enrich/\\\$\{type\}" resources/js/pages/ModuleVendeur/VendeurDetail.tsx` ;
  `git grep -n -E "enrich/(annuaire|pappers|infogreffe)'|enrichVendeur(Annuaire|Infogreffe)'" -- routes | cut -c1-120` ;
  `git grep -n -E "enrichCompany\(" -- app/Http/Controllers | cut -c1-100`
  ```
  180:    const enrich = async (type: 'annuaire' | 'pappers' | 'inpi') => {
  184:            const res = await fetch(`/api/companies/${company.siren}/enrich/${type}`, {
  260:type EnrichType = 'annuaire' | 'inpi' | 'infogreffe';
  285:    const endpoint = url ?? `/api/module-vendeur/vendeurs/${siren}/enrich/${type}`;
  routes/module_vendeur.php:24:    Route::post('/vendeurs/{siren}/enrich/annuaire', [VendeurEnrichmentController
  routes/module_vendeur.php:34:    Route::post('/vendeurs/{siren}/enrich/infogreffe', [VendeurEnrichmentControll
  routes/web.php:50:        Route::post('/api/companies/{siren}/enrich/annuaire', [MesDonneesController::class,
  routes/web.php:51:        Route::post('/api/companies/{siren}/enrich/pappers', [MesDonneesController::class, '
  routes/web.php:53:        Route::post('/api/companies/{siren}/enrich/infogreffe', [MesDonneesController::class
  MesDonneesController.php:80 (Annuaire) · :110 (Pappers) · :139 (INPI, sans journal) · :172 (Infogreffe)
  ModuleVendeur/VendeurEnrichmentController.php:26 (commentaire) · :51 (INPI, sans journal) · :89 (Annuaire) · :124 (Infogreffe)
  ```
- Méthodes de lot `enrichCompanies()` (géocodeur, Infogreffe, Légifrance, Pappers, trait
  `EnrichesCompaniesBatch`) : aucun appelant. Écart A/B tranché : B comptait le filtre de
  `LegifranceService::enrichCompanies()` (`LegifranceService.php:219-222`) parmi les lecteurs ; il
  existe, mais rien ne l'appelle (A).
  `git grep -n -E 'enrichCompanies\(' -- app routes tests bootstrap resources/js | cut -c1-90`
  ```
  app/Services/BanGeocoderService.php:89:    public function enrichCompanies(int $limit = 500, bool $force = false): array
  app/Services/InfogreffeService.php:139:    public function enrichCompanies(int $limit = 500): array
  app/Services/InpiEnrichmentService.php:434:    public function enrichCompanies(iterable $companies, bool $force = false): array
  app/Services/LegifranceService.php:210:    public function enrichCompanies(int $limit = 200): array
  app/Services/PappersService.php:32:    // Pas de EnrichesCompaniesBatch : enrichCompanies() accepte un $delayMs configurable
  app/Services/PappersService.php:355:    public function enrichCompanies(iterable $companies, int $delayMs = 500): array
  app/Services/Traits/EnrichesCompaniesBatch.php:9: * Fournit une méthode enrichCompanies() standard …
  app/Services/Traits/EnrichesCompaniesBatch.php:32:    public function enrichCompanies(iterable $companies): array
  ```
- Une entreprise qui n'aboutit pas est reprise au passage suivant et reçoit un nouveau journal
  (dev, 30 jours avant le 2026-10-22 15:54 UTC) : `boamp` `partial` 6346 entreprises, chacune à
  chacun des 11 passages ; `ban` `failed` 385 entreprises, dont 372 à au moins 5 passages ;
  `annuaire` `failed` 11 entreprises, dont 10 à au moins 5 passages ; `legifrance` 2 entreprises,
  un `failed` et un `partial` à chacun des 11 passages ; `infogreffe` aucune reprise (aucun cron).
  Par passage de géocodage, environ 380 échecs pour 120 succès sur 500. L'Annuaire échoue 10 ou 11
  fois par passage jusqu'au 2026-10-12, 5 fois depuis le 2026-10-13. Écart A/B tranché : B écrivait
  « 10 `annuaire` par jour » ; c'est vrai jusqu'au 2026-10-12 seulement. Chiffres de A (par jour)
  et de B (sur 30 jours) concordants pour `ban` et `boamp`.
  JL2 de « Mesures de prod manquantes » sur dev ;
  `echo "SELECT DATE(created_at) jour, SUM(status='success'), SUM(status='failed'), COUNT(DISTINCT company_id) FROM enrichment_logs WHERE source_type = 'ban' AND created_at >= '2026-09-20' GROUP BY jour ORDER BY jour; SELECT DATE(created_at) jour, SUM(status='success'), SUM(status='failed'), COUNT(DISTINCT IF(status='failed', company_id, NULL)) FROM enrichment_logs WHERE source_type = 'annuaire' AND created_at >= '2026-09-20' GROUP BY jour ORDER BY jour;" | $DB`
  ```
  JL2 annuaire failed 116 11 10 14 · ban failed 1891 385 372 5 · boamp partial 69801 6346 6346 11
  JL2 infogreffe failed 424 423 0 1 · legifrance failed 22 2 2 11 · legifrance partial 22 2 2 11
  ban : 2026-10-04 127 373 500 · 10-09 122 378 500 · 10-10 122 378 500 · 10-20 117 383 500 · 10-21 121 379 500
  annuaire : 2026-09-25 514 10 10 · 09-28 160 10 · 09-29 270 11 · 10-04 … 10-12 : 10 échecs par passage
             10-13 295 5 5 · 10-16 127 5 · 10-19 95 5 · 10-20 92 5 · 10-21 24 5 5
  ```
- W3 — `logs:purge --days=30 --execute`, chaque dimanche 04:30 Paris, au premier plan,
  `withoutOverlapping()` (`bootstrap/app.php:519-523`). Elle compte, puis supprime en une seule
  requête, sans lot ni limite, les journaux de plus de 30 jours qui ne sont pas le plus récent
  (`MAX(id)`) de leur couple (source, entreprise). Créée et planifiée le 2026-04-01 (`b4be543`) ;
  seul changement depuis, le même jour : paramètre lié au lieu d'une valeur interpolée (`1683077`).
  `sed -n '27,39p;55,66p' app/Console/Commands/PurgeEnrichmentLogsCommand.php` ;
  `git log --follow --format='%h %ad %s' --date=short -- app/Console/Commands/PurgeEnrichmentLogsCommand.php | cut -c1-60` ;
  `git log --format='%h %ad %s' --date=short -S'logs:purge' -- bootstrap/app.php app/Console/Kernel.php routes/console.php`
  ```
  SELECT COUNT(*) as cnt FROM enrichment_logs el INNER JOIN ( SELECT source_type, company_id, MAX(id) as max_id
      FROM enrichment_logs GROUP BY source_type, company_id ) latest
      ON el.source_type = latest.source_type AND el.company_id = latest.company_id AND el.id < latest.max_id
  WHERE el.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
  DELETE el FROM enrichment_logs el INNER JOIN ( …même sous-requête… ) latest ON … AND el.id < latest.max_id
  WHERE el.created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
  1683077 2026-04-01 fix: apply all review comments — bindings
  b4be543 2026-04-01 correction des tickets
  b4be543 2026-04-01 correction des tickets
  ```
- Coût d'une requête de la purge (dev) : MySQL parcourt tout l'index `(company_id, source_type)`
  pour la sous-requête, puis relit chaque couple par cet index. La commande le fait deux fois,
  pour le compte puis pour la suppression.
  `echo "EXPLAIN SELECT COUNT(*) FROM enrichment_logs el INNER JOIN (SELECT source_type, company_id, MAX(id) as max_id FROM enrichment_logs GROUP BY source_type, company_id) latest ON el.source_type = latest.source_type AND el.company_id = latest.company_id AND el.id < latest.max_id WHERE el.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY);" | $DB`
  ```
  1 PRIMARY <derived2> ALL … 420594
  1 PRIMARY el ref … idx_enrichment_company_source … latest.company_id,latest.source_type 1
  2 DERIVED enrichment_logs index idx_enrichment_company_source … 420594 Using index; Using temporary
  ```
- W4 — Cascade de la clé étrangère : `companies:purge --days=90` (le 1er du mois, 03:30 Paris) supprime
  définitivement les entreprises retirées depuis plus de 90 jours ; leurs journaux partent avec.
  Aucune entreprise retirée en prod (relevé du 2026-10-20) ni en dev : rien à supprimer aujourd'hui.
  `sed -n '28p;41,42p' app/Console/Commands/PurgeDeletedCompaniesCommand.php` ;
  `grep -E '^companies\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"deleted_at":[0-9]+'` ;
  `echo "SELECT COUNT(*), SUM(deleted_at IS NOT NULL) FROM companies;" | $DB`
  ```
  $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);
  $query->each(function (Company $company) { $company->forceDelete();
  "deleted_at":0
  240136	0
  ```
- Aucun seeder, fabrique ni test ne nomme la table ; aucun test n'appelle ses écrivains (le seul
  `enrichCompany()` des tests est celui de l'INPI, qui n'écrit pas le journal).
  `git grep -l -E 'EnrichmentLog|enrichment_logs' -- tests database/factories database/seeders; echo "rc=$?"` ;
  `git grep -n -E "logs:purge|enrichCompany|enrich:(annuaire|boamp|legifrance|geocode)|LogsEnrichment|AdminStatusService" -- tests | cut -c1-80`
  ```
  rc=1
  tests/Unit/Services/InpiEnrichmentServiceTest.php:234:    // enrichCompany() — dirigeant
  tests/Unit/Services/InpiEnrichmentServiceTest.php:250:        $result = $this->service->en
  ```

## Q4 — Lecteurs

- L1 — Page Admin `/admin` : `Admin.tsx:229` appelle `GET /api/admin/status` (`routes/web.php:59`,
  `AdminController::status()`), qui renvoie `AdminStatusService::getStatus()`.
  - Dernier journal de chaque source, lu sans cache (`AdminStatusService.php:33-39`), affiché en
    « Dernier appel » de quatre services : Annuaire, Pappers, « Raisons de difficulté (BODACC
    local) » (`legifrance`) et « Timeline Procédures (BODACC local) » (`boamp`)
    (`AdminStatusService.php:292,313,324,336,401-408`). `ban` et `infogreffe` n'ont pas de service
    qui lise le journal. L'icône n'est rouge, et le message d'erreur n'est affiché, que si le
    statut vaut `error` (`Admin.tsx:479-485,516-517`) ; le type front annonce
    `'success' | 'error' | 'warning'` (`Admin.tsx:28`).
  - Encart « Erreurs récentes — Enrichissement » : les 10 derniers journaux à `status = 'error'`,
    sans cache (`AdminStatusService.php:41-44`, `Admin.tsx:736-739`).
  - Tuiles « Logs enrichissement » et « Erreurs d'enrichissement » : `COUNT(*)` et
    `COUNT(*) … WHERE status = 'error'` (`AdminStatusService.php:151-152,195-196`), dans le cache
    `admin.status.aggregates` (600 s), recalculé toutes les 4 min par `admin:warm-status`, qui
    refait aussi les lectures sans cache.
  Écart A/B tranché : B écrivait « dernier appel de chaque service » ; seules ces quatre sources en
  ont un (A). Le filtre `error` date de la page (`f540463`, 2026-03-17) et du compte (`343dc10`,
  2026-04-10).
  `sed -n '33,44p;151,152p;195,196p' app/Services/AdminStatusService.php` ;
  `grep -n -E "'log_source'" app/Services/AdminStatusService.php` ;
  `sed -n '28p;479,483p;516,517p;736,739p' resources/js/pages/Admin.tsx` ;
  `sed -n 59p routes/web.php` ; `sed -n 319,320p bootstrap/app.php` ; `sed -n 26,30p app/Console/Commands/WarmAdminStatusCommand.php` ;
  `git log --format='%h %ad %s' --date=short -S"where('status', 'error')" -- app` ;
  `git log --format='%h %ad %s' --date=short -S"WHERE status = 'error'" -- app`
  ```
  $lastEnrichmentIds = EnrichmentLog::select('source_type', DB::raw('MAX(id) as last_id'))->groupBy('source_type')
  $recentErrors = EnrichmentLog::where('status', 'error')->orderByDesc('id')->limit(10)
  UNION ALL SELECT 'enrichment_logs',     COUNT(*) FROM enrichment_logs
  UNION ALL SELECT 'enrichment_errors',   COUNT(*) FROM enrichment_logs WHERE status = 'error'
  ['table' => 'enrichment_logs',    'label' => 'Logs enrichissement',  …
  ['table' => 'enrichment_logs',    'label' => "Erreurs d'enrichissement",    'count' => $tableCounts['enrichment_errors'] ?? 0],
  'log_source' => null (bodacc, sirene, inpi, inpi_open_data, datainfogreffe, decp) · 'annuaire' · 'pappers' · 'legifrance' · 'boamp'
  status: 'success' | 'error' | 'warning';
  className={`flex items-center gap-1 ${svc.last_call.status === 'error' ? 'text-red-600' : 'text-muted-foreground'}`}
  {svc.last_call.status === 'error' ? ( <XCircle …/> ) : ( <CheckCircle2 className="h-3 w-3 text-green-600" /> )}
  {svc.last_call?.status === 'error' && svc.last_call.error_message && (
  {data.recent_errors.length === 0 ? ( … Aucune erreur d'enrichissement récente.
  Route::get('/api/admin/status', [AdminController::class, 'status'])->name('api.admin.status');
  $schedule->command('admin:warm-status') ->everyFourMinutes()
  Cache::forget(CacheKeys::ADMIN_STATUS_AGGREGATES); … $service->getStatus();
  343dc10 2026-04-10 fix: opitmisation des requete dans le service de la page admin
  663fb60 2026-04-01 correction des tickets 2
  f540463 2026-03-17 ajout de la page admin de dash borad de info principale
  343dc10 2026-04-10 fix: opitmisation des requete dans le service de la page admin
  ```
- L2 — Filtres « déjà fait » des crons quotidiens `enrich:annuaire`, `enrich:boamp` et
  `enrich:legifrance` (`EnrichFromAnnuaireCommand.php:69-71`, `EnrichFromBoampCommand.php:48-50`,
  `EnrichFromLegifranceCommand.php:48-50`, Q3) : un journal `success` de la source retire
  l'entreprise du traitement, pour toujours. Aucun cron ne passe `--force`.
  `grep -n -E "command\('[^']*--force" bootstrap/app.php | grep -E "enrich:(annuaire|boamp|legifrance|geocode)"; echo "rc=$?"`
  ```
  rc=1
  ```
- L3 — Fiche entreprise : `CompanyEnrichmentController::show()` (`GET /api/companies/{company}/enrichment`)
  calcule `enrichment_stats.last_enriched`, date du dernier journal de l'entreprise
  (`CompanyEnrichmentController.php:159`). La page déclare le champ sans jamais l'afficher
  (`EntrepriseDetails.tsx:142`, seule occurrence).
  `sed -n 159p app/Http/Controllers/Company/CompanyEnrichmentController.php` ;
  `git grep -n 'last_enriched' -- resources/js`
  ```
  'last_enriched'           => $company->enrichmentLogs()->latest()->value('created_at'),
  resources/js/pages/EntrepriseDetails.tsx:142:        last_enriched: string | null;
  ```
- L4 — `logs:purge` lit toute la table à chaque passage (Q3 W3). Hors de l'application, les
  requêtes d'audit versionnées la lisent : V5 (`verification-urgents.sql`), PM8a et PM8b
  (`complement-annonces.sql`), EN7 et EN8 (`complement-entreprises.sql`).
- Aucun export, score, valorisation, page de module ni autre cache ne lit la table.
  `git grep -n -E 'EnrichmentLog\b|enrichment_logs|enrichmentLogs' -- app routes resources/js | cut -d: -f1 | sort -u`
  ```
  app/Console/Commands/EnrichFromAnnuaireCommand.php
  app/Console/Commands/EnrichFromBoampCommand.php
  app/Console/Commands/EnrichFromLegifranceCommand.php
  app/Console/Commands/PurgeEnrichmentLogsCommand.php
  app/Http/Controllers/Company/CompanyEnrichmentController.php
  app/Models/Company.php
  app/Models/EnrichmentLog.php
  app/Services/AdminStatusService.php
  app/Services/BanGeocoderService.php
  app/Services/LegifranceService.php          (enrichCompanies(), sans appelant)
  app/Services/ProcedureTimelineService.php   (commentaire)
  app/Services/Traits/LogsEnrichment.php
  ```

## Q5 — Fraîcheur

- Crons qui écrivent, chaque jour : 04:00 `ban`, 12:00 `annuaire`, 13:00 `boamp`, 14:00
  `legifrance` ; le dimanche 23:00 `annuaire` (cibles sans adresse). Crons qui suppriment :
  `logs:purge` le dimanche 04:30, `companies:purge` (cascade) le 1er du mois 03:30 (heure de
  Paris, Q3). Une ligne n'est jamais modifiée : chaque passage en ajoute une.
- « Déjà fait » : une entreprise qui a un `success` n'est plus reprise par les crons quotidiens
  `annuaire`, `boamp` et `legifrance` (Q4 L2) ; seules les cibles sans adresse repassent dans
  l'Annuaire chaque dimanche. Les données de ces trois sources restent celles du premier succès.
  Prod, 2026-10-20 (AJ3) : 2234 des 48242 entreprises en `success` `boamp`, et 2167 des 54605 en
  `success` `legifrance`, ont reçu ensuite une annonce, dont 2140 et 2074 une procédure collective.
  `grep -E '^AJ3\s' $PA`
  ```
  AJ3	boamp	48242	2234	2140
  AJ3	legifrance	54605	2167	2074
  ```
- À l'inverse, une entreprise qui n'obtient jamais `success` est reprise à chaque passage et reçoit
  un journal par passage (Q3).
- Ce que `logs:purge` supprime : chaque dimanche, les journaux de plus de 30 jours qui ne sont pas
  le dernier de leur couple (source, entreprise), c'est-à-dire surtout les reprises quotidiennes
  devenues anciennes. Ce qu'elle laisse : (a) tous les journaux des 30 derniers jours, reprises
  comprises ; en prod, au moins les 190368 `partial` de `boamp` des 30 jours avant le 2026-10-20
  (PM8a, Q7) ; (b) le dernier journal de chaque couple, quels que soient son âge et son statut. La
  table ne descend donc jamais sous son nombre de couples : 382592 en dev, pour 447837 lignes.
  (Corrigé par la prod : 559551 couples en prod le 2026-10-24, JL3, pour 1430861 lignes le matin.)
  `echo "SELECT COUNT(*) FROM (SELECT DISTINCT company_id, source_type FROM enrichment_logs) t;" | $DB`
  ```
  382592
  ```
- Effet en dev (EN8, 2026-10-22 14:51 UTC) : 368999 journaux de plus de 30 jours ; 368869
  (99,96 %) sont les derniers de leur couple et restent ; 130 seraient supprimés (127 `annuaire`,
  3 `ban`). Ils datent du 2026-08-16 (127 `annuaire` `failed`, copiés de la prod), du 2026-08-23
  (2 `ban`) et du 2026-03-31 (1 `ban`) : des journaux devenus non derniers après la dernière purge
  de dev, le 2026-10-04. Ce chiffre dit peu de la prod : le planificateur de dev ne tourne pas tous
  les jours. Mesures attendues en prod : EN8 (effet de la purge) et EN7 (âge des lignes), de
  `database/audit/complement-entreprises.sql`. (Corrigé par la prod : mesurées le 2026-10-24,
  dernière section ; six jours après le dernier passage, 216429 journaux sont supprimables et
  371364 restent comme derniers de leur couple.)
  `grep -E '^EN8\s' $DEV` ;
  `echo "SELECT el.source_type, el.status, DATE(el.created_at), COUNT(*) FROM enrichment_logs el JOIN (SELECT source_type, company_id, MAX(id) max_id FROM enrichment_logs GROUP BY source_type, company_id) latest ON el.source_type = latest.source_type AND el.company_id = latest.company_id AND el.id < latest.max_id WHERE el.created_at < DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY 1, 2, 3 ORDER BY 3;" | $DB` (17:25 UTC)
  ```
  EN8	annuaire	237827	127	237700	2025-12-07 18:26:51
  EN8	ban	36985	3	36982	2026-03-17 11:42:23
  EN8	boamp	43160	0	43160	2025-12-07 19:21:27
  EN8	infogreffe	1003	0	1003	2026-04-10 07:41:14
  EN8	legifrance	49522	0	49522	2025-12-08 21:12:17
  EN8	pappers	502	0	502	2025-12-11 18:57:01
  ban	failed	2026-03-31	1
  annuaire	failed	2026-08-16	127
  ban	failed	2026-08-23	2
  ```
- Passages de la purge. En prod, chaque dimanche du 2026-06-07 au 2026-08-16 : 11 passages, tous
  `success`, de 17 à 54 s, à 02:30 UTC (04:30 Paris). En dev depuis la copie : le 2026-08-23 et le
  2026-10-04 seulement. Passages de prod après le 2026-08-16 non lus : JL1. (Corrigé par la prod :
  JL1a donne un passage chaque dimanche jusqu'au 2026-10-18, 20 en tout depuis le 2026-06-07, tous
  `success`, de 17 à 54 s.)
  Écart A/B tranché : A (« 13 passages … de `logs:purge` », lus en dev) et B (« dev : la purge a
  tourné chaque dimanche du 2026-06-07 au 2026-08-23, puis le 2026-10-04 ») prenaient tous ces
  passages pour ceux de dev. Ceux d'avant le 2026-08-17 viennent de la copie de la prod : la table
  `cron_runs` de dev a été recréée le 2026-08-17 à 15:07:47 UTC ; ses ids 1 à 43515 vont jusqu'au
  2026-08-17 14:40:07 UTC ; les suivants commencent à 16:08:09 UTC ; son plus ancien passage
  (2026-06-02 07:28:07 UTC) est celui du relevé de prod, à la seconde. Supposé (mêmes extrêmes ;
  même restauration que `bodacc_scan_jobs`, dont les lignes copiées sont identiques à la prod) :
  ces 11 passages sont ceux de la prod. (Corrigé par la prod : confirmé, JL1a donne les 11 mêmes
  lignes, mêmes heures et mêmes durées.)
  `echo "SELECT command, IF(id <= 43515, 'copie_prod', 'dev'), COUNT(*), SUM(status='success'), MIN(ran_at), MAX(ran_at), MIN(runtime_ms), MAX(runtime_ms) FROM cron_runs WHERE command IN ('logs:purge','companies:purge') GROUP BY 1, 2;" | $DB` ;
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'cron_runs'; SELECT MIN(ran_at), MAX(IF(ran_at < '2026-08-17 15:00:00', ran_at, NULL)), MIN(IF(ran_at >= '2026-08-17 15:00:00', ran_at, NULL)), MAX(IF(ran_at < '2026-08-17 15:00:00', id, NULL)), MIN(IF(ran_at >= '2026-08-17 15:00:00', id, NULL)) FROM cron_runs;" | $DB` ;
  `grep -E '^cron_runs\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"ran_at":\[[^]]*\]'`
  ```
  companies:purge	copie_prod	2	2	2026-07-01 01:30:00	2026-08-01 01:30:00	400	420
  logs:purge	copie_prod	11	11	2026-06-07 02:30:17	2026-08-16 02:30:22	17430	54180
  logs:purge	dev	2	2	2026-08-23 02:30:11	2026-10-04 02:30:23	11350	23120
  2026-08-17 15:07:47
  2026-06-02 07:28:07	2026-08-17 14:40:07	2026-08-17 16:08:09	43515	43517
  "ran_at":["2026-06-02 07:28:07","2026-10-20 08:08:11"]
  ```
- Indice pour la prod après le 2026-08-16 (supposé) : le plus ancien des 66 échecs `legifrance`
  gardés date du 2026-09-18 12:00:04 UTC (PM8b), juste après la limite de 30 jours d'un passage le
  dimanche 2026-10-18 à 02:30 UTC. Cela s'accorde avec un passage ce jour-là, mais le début de ces
  échecs reste inconnu (fiche `difficulty_reasons`, défaut (2)). (Corrigé par la prod : JL1a montre
  ce passage, le 2026-10-18 à 02:30:32 UTC ; la limite de conservation que lit la fiche
  `difficulty_reasons` est donc juste ; le début des échecs reste inconnu.)
  `grep -E '^PM8b\s' $PA`
  ```
  PM8b	66	2	2026-09-18 12:00:04	2026-10-20 12:00:04
  ```
- Caches : seuls les deux comptes de Q4 L1 (`admin.status.aggregates`, 600 s, réchauffé toutes les
  4 min).

## Q6 — Historique

- Arrivée des écrivains : `annuaire` (`4f5c592`, 2025-12-07), `boamp` et `legifrance` (`d833f78`,
  2025-12-07), `pappers` (`3c00450`, 2025-12-11), `infogreffe` et `ban` (`6c2dcc7`, 2026-03-16).
  Chaque service avait sa propre méthode `logEnrichment`, aux mêmes colonnes, regroupée dans le
  trait le 2026-03-10 (`de0ea84`).
  `for f in AnnuaireEntreprisesService PappersService InfogreffeService LegifranceService BoampService BanGeocoderService; do echo "$f: $(git log --all --format='%h %ad' --date=short --diff-filter=A -- app/Services/$f.php | tail -1)"; done` ;
  `git log --follow --format='%h %ad %s' --date=short -- app/Services/Traits/LogsEnrichment.php | cut -c1-40`
  ```
  AnnuaireEntreprisesService: 4f5c592 2025-12-07
  PappersService: 3c00450 2025-12-11
  InfogreffeService: 6c2dcc7 2026-03-16
  LegifranceService: d833f78 2025-12-07
  BoampService: d833f78 2025-12-07
  BanGeocoderService: 6c2dcc7 2026-03-16
  de0ea84 2026-03-10 ajout de la focntion
  ```
- Le `partial` de `boamp` existe depuis le premier jour : `BoampService::enrichCompany()` écrivait
  déjà `success` ou `partial` selon le nombre d'événements, avec « No timeline events found »
  (devenu « … in BODACC announcements » le 2026-03-10). La classe a été renommée
  `ProcedureTimelineService` le 2026-03-17 (`3487639`).
  Écart A/B tranché : B datait le `partial` du 2026-03-17 (`3487639`) ; sa recherche `git log -S`
  sans `--follow` prenait le renommage (`R085`) pour un ajout. A a raison : 2025-12-07.
  `git log --format='%h %ad' --date=short --follow --name-status -- app/Services/ProcedureTimelineService.php | grep -A2 3487639` ;
  `for c in d833f78 de0ea84; do git show "${c}:app/Services/BoampService.php" | grep -n -E "'partial'|No timeline"; done`
  ```
  3487639 2026-03-17

  R085	app/Services/BoampService.php	app/Services/ProcedureTimelineService.php
  56:                $added > 0 ? 'success' : 'partial',          (d833f78)
  60:                $added === 0 ? 'No timeline events found' : null,
  68:                $added > 0 ? 'success' : 'partial',          (de0ea84)
  72:                $added === 0 ? 'No timeline events found in BODACC announcements' : null,
  ```
- `boamp` n'a jamais appelé le site BOAMP : dès le 2025-12-07, la classe extrait la chronologie
  des annonces BODACC en base ; `Http` y est importé mais jamais appelé. Écart A/B tranché (fait de
  A, précisé) : A datait ce sens du 2026-03-17 ; il date du premier jour. `legifrance` lit les
  annonces en base, sauf du 2026-03-16 au 2026-03-25, où il appelait l'API DILA
  (`difficulty_reasons.md`, Q6).
  `git show "d833f78:app/Services/BoampService.php" | grep -n -E "Http|BASE_URL|extractTimelineFromBodacc\(|annonces\(\)"` ;
  `git show "d833f78:app/Services/BoampService.php" | grep -c "Http::"` ;
  `git show "d833f78:app/Models/Company.php" | grep -n -A2 "function annonces"` ;
  `git show "6c2dcc7:app/Services/LegifranceService.php" | grep -n "SearchBodaccRequest("`
  ```
  9:use Illuminate\Support\Facades\Http;
  21:    protected const BASE_URL = 'https://www.boamp.fr';
  33:            $events = $this->extractTimelineFromBodacc($company);
  78:    protected function extractTimelineFromBodacc(Company $company): array
  81:        $annonces = $company->annonces()->orderBy('date')->get();
  0
  40:    public function annonces()   42:        return $this->hasMany(BodaccAnnouncement::class);
  151:                $request  = new SearchBodaccRequest($company->siren);
  ```
- `logs:purge` n'existe que depuis le 2026-04-01 (`b4be543`, Q3 W3) : avant, aucune purge.
- Cron Annuaire réactivé le 2026-06-06, après le blocage de l'IP de prod par l'API
  (`e6893f9`). Les 186932 `success` `annuaire` de juin 2026 viennent de la copie de la prod (EN7) ;
  premier passage copié : 2026-06-07 18:43:08 UTC. (Corrigé par la prod : 186689 en prod le
  2026-10-24, 243 de moins, supprimés depuis la copie : Q8 (4).)
  `sed -n 372p bootstrap/app.php` ; `git log --format='%h %ad' --date=short -S'RÉACTIVÉ le 2026-06-06' -- bootstrap/app.php` ;
  `grep -E '^EN7\s2026-06\sannuaire' $DEV` ;
  `echo "SELECT MIN(ran_at) FROM cron_runs WHERE command = 'enrich:annuaire';" | $DB`
  ```
  // ENRICHISSEMENT ANNUAIRE — 12:00  (RÉACTIVÉ le 2026-06-06 après expiration du ban IP data.gouv)
  e6893f9 2026-06-06
  EN7	2026-06	annuaire	success	186932	0
  2026-06-07 18:43:08
  ```
- Plus anciennes lignes de dev : trois journaux `annuaire` du 2025-12-07 18:26:51 UTC, chacun le
  dernier de son couple, donc gardés. La prod a la même date la plus ancienne, à la seconde (Q7).
  Supposé : ce sont les mêmes lignes, gardées en prod pour la même raison. Écart A/B : aucun, A le
  disait pour la prod, B pour dev.
  `echo "SELECT l.id, l.source_type, l.created_at, l.id = (SELECT MAX(id) FROM enrichment_logs x WHERE x.company_id = l.company_id AND x.source_type = l.source_type) FROM enrichment_logs l WHERE l.created_at = (SELECT MIN(created_at) FROM enrichment_logs);" | $DB`
  ```
  94	annuaire	2025-12-07 18:26:51	1
  95	annuaire	2025-12-07 18:26:51	1
  96	annuaire	2025-12-07 18:26:51	1
  ```
- En dev, les `partial` ne commencent qu'au 2026-09-25 (`legifrance`) et au 2026-09-29 (`boamp`) :
  le planificateur de dev n'a pas tourné du 2026-08-24 au 2026-09-24, et la purge de dev du
  2026-10-04 a retiré les plus anciens, devenus non derniers de leur couple. Ce n'est pas un
  changement d'écrivain.
  `echo "SELECT command, GROUP_CONCAT(DATE_FORMAT(ran_at, '%m-%d') ORDER BY ran_at SEPARATOR ' ') FROM cron_runs WHERE id > 43515 AND command IN ('enrich:legifrance','enrich:boamp','logs:purge') GROUP BY command;" | $DB`
  ```
  enrich:boamp	08-18 08-19 08-20 08-21 08-22 08-23 09-29 10-04 10-06 10-08 10-09 10-10 10-12 10-13 10-16 10-19 10-20
  enrich:legifrance	08-18 08-19 08-20 08-21 08-22 08-23 09-25 10-04 10-06 10-08 10-09 10-10 10-12 10-13 10-16 10-19 10-20
  logs:purge	08-23 10-04
  ```

## Q7 — Mesures de prod

- Relevé du 2026-10-20 : 1347387 lignes, 531,64 Mo (données et index), du 2025-12-07 18:26:51 au
  2026-10-20 08:11:32 UTC ; `error_message` sur 844615 lignes (62,7 %) ; toutes les autres
  colonnes à 100 %.
  `grep -E '^enrichment_logs\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"(lignes|taille_mo|error_message|duration_ms|status)":[0-9.]+|"created_at":\[[^]]*\]'`
  ```
  "lignes":1347387
  "taille_mo":531.64
  "status":1347387
  "error_message":844615
  "duration_ms":1347387
  "created_at":["2025-12-07 18:26:51","2026-10-20 08:11:32"]
  ```
- PM8a, 30 jours avant le 2026-10-20 (mesure du soir) : `boamp` 2732 `success` et 190368 `partial`
  pour 6346 entreprises, à chacun des 30 jours, tous « No timeline events » ; `legifrance` 2751
  `success`, 60 `failed` (tous l'échec d'ENUM de `difficulty_reasons.reason`) et 60 `partial`
  (aucune annonce à contenu), pour 2 entreprises. PM8b : 66 échecs d'ENUM gardés, 2 entreprises,
  du 2026-09-18 12:00:04 au 2026-10-20 12:00:04 UTC. V5, 7 jours avant le 2026-10-22 :
  `legifrance` 14 `partial`, 14 `failed`, 422 `success`.
  `grep -E '^(PM8a|PM8b)\s' $PA` ; `grep -E '^V5\s' $PV`
  ```
  PM8a	boamp	success	2732	2732	30	NULL	NULL	NULL	0	2026-09-21 11:00:43	2026-10-20 11:00:53
  PM8a	boamp	partial	190368	6346	30	0	0	190368	0	2026-09-21 11:00:02	2026-10-20 11:00:52
  PM8a	legifrance	success	2751	2751	30	NULL	NULL	NULL	0	2026-09-21 12:00:03	2026-10-20 12:00:04
  PM8a	legifrance	failed	60	2	30	60	0	0	0	2026-09-21 12:00:03	2026-10-20 12:00:04
  PM8a	legifrance	partial	60	2	30	0	60	0	0	2026-09-21 12:00:03	2026-10-20 12:00:04
  PM8b	66	2	2026-09-18 12:00:04	2026-10-20 12:00:04
  V5	partial	14	2026-10-15 12:00:04	2026-10-21 12:00:04
  V5	failed	14	2026-10-15 12:00:04	2026-10-21 12:00:04
  V5	success	422	2026-10-15 12:00:04	2026-10-21 12:00:04
  ```
- Dev, 2026-10-22 15:44 UTC : 447837 lignes, dont 374370 `success`, 3644 `failed` et 69823
  `partial` ; aucun autre statut ; message renseigné sur toutes les lignes `failed` et `partial`,
  sur aucune `success`. `infogreffe` n'a aucun `success`. A et B concordent (J1 de B, Q2 de A).
  `echo "SELECT source_type, status, COUNT(*), COUNT(DISTINCT company_id), SUM(error_message IS NOT NULL), MIN(created_at), MAX(created_at) FROM enrichment_logs GROUP BY source_type, status ORDER BY source_type, status;" | $DB`
  ```
  annuaire	success	240108	240107	0	2025-12-07 18:26:51	2026-10-21 10:00:31
  annuaire	failed	244	139	244	2025-12-07 19:47:41	2026-10-21 10:00:06
  ban	success	37552	37552	0	2026-03-17 11:42:23	2026-10-21 02:02:36
  ban	failed	1933	425	1933	2026-03-30 02:01:18	2026-10-21 02:01:59
  boamp	success	44915	44915	0	2025-12-07 19:21:27	2026-10-20 11:00:29
  boamp	partial	69801	6346	69801	2026-09-29 11:00:01	2026-10-20 11:00:28
  infogreffe	failed	1427	1426	1427	2026-04-10 07:41:14	2026-09-25 16:19:37
  legifrance	success	51311	51311	0	2025-12-08 21:12:17	2026-10-20 12:00:03
  legifrance	failed	22	2	22	2026-09-25 12:00:04	2026-10-20 12:00:03
  legifrance	partial	22	2	22	2026-09-25 12:00:04	2026-10-20 12:00:03
  pappers	success	484	484	0	2025-12-11 18:57:01	2025-12-11 19:09:58
  pappers	failed	18	18	18	2025-12-11 19:05:13	2025-12-11 19:10:05
  ```
- Motifs des échecs (dev, regroupés par début de message, sans texte des données en sortie) :
  `boamp` « No timeline events » 69801 ; `ban` « API error: 400 » 1343 et « No geocoding result »
  576 ; `infogreffe` connexion refusée 1084 et « API error: 404 » 343 ; `legifrance` « Data
  truncated » 22 et « Aucune annonce BODACC » 22 ; `annuaire` connexion refusée 127 (toutes du
  2026-08-16, copiées de la prod) et « No results found » 115 ; `pappers` « API error: 401 » 13 et
  « Numeric value out of range » 5. Fait de A seul, vérifié. Le SIREN figure dans plusieurs
  messages (Q3) ; fait de B seul, vérifié par le code.
  `echo "SELECT source_type, status, CASE WHEN error_message LIKE 'No timeline events%' THEN … WHEN error_message LIKE '%Connection refused%' OR error_message LIKE '%Failed to connect%' OR error_message LIKE '%cURL error 7%' THEN 'connexion refusee' … ELSE 'autre' END motif, COUNT(*), COUNT(DISTINCT company_id) FROM enrichment_logs WHERE status <> 'success' GROUP BY 1, 2, 3 ORDER BY 1, 4 DESC;" | $DB`
  ```
  annuaire failed connexion refusee 127 127 · No results found 115 10 · API error: 400 1 1 · autre 1 1
  ban failed API error: 400 1343 292 · No geocoding result 576 122 · autre 13 13 · delai depasse 1 1
  boamp partial No timeline events 69801 6346
  infogreffe failed connexion refusee 1084 1083 · API error: 404 343 343
  legifrance failed Data truncated 22 2 · partial Aucune annonce BODACC 22 2
  pappers failed API error: 401 13 13 · Numeric value out of range 5 5
  ```
- Dev, EN7 (extrait) : les reprises d'octobre dominent ; 63455 `partial` `boamp` et 1891 `failed`
  `ban` en 2026-10.
  `grep -E '^EN7\s2026-(09|10)\s' $DEV`
  ```
  EN7	2026-09	annuaire	success	944	0 · annuaire failed 31 31 · boamp success 334 0 · boamp partial 6346 6346
  EN7	2026-09	infogreffe	failed	424	424 · legifrance failed 2 2 · legifrance partial 2 2
  EN7	2026-10	annuaire	success	1465	0 · annuaire failed 85 85 · ban success 609 0 · ban failed 1891 1891
  EN7	2026-10	boamp	success	1421	0 · boamp partial 63455 63455 · legifrance success 1789 0 · failed 20 20 · partial 20 20
  ```
- Un journal porte sur l'entreprise au SIREN vide (dev) : `annuaire` `failed`, du 2025-12-07
  19:47:41 UTC, copié de la prod. Les crons excluent aujourd'hui le SIREN vide (Q3). Fait de B
  seul (J4), vérifié.
  `echo "SELECT l.source_type, l.status, l.created_at FROM enrichment_logs l JOIN companies c ON c.id = l.company_id WHERE c.siren = '';" | $DB`
  ```
  annuaire	failed	2025-12-07 19:47:41
  ```
- Non mesuré en prod : partage par mois, source et statut (EN7), effet de la purge (EN8), passages
  des crons après le 2026-08-16 (JL1), reprises de `annuaire` et `ban` (JL2). (Corrigé par la
  prod : mesurés le 2026-10-24, dernière section.)

## Q8 — Fiabilité

- (1) Échecs invisibles sur la page Admin. Cause : le lecteur cherche `status = 'error'`, valeur
  hors de l'ENUM, qu'aucun écrivain n'a jamais pu écrire (Q1, Q2, Q4 L1) ; les échecs sont
  `failed` et `partial`. Chiffre : en prod, 844615 des 1347387 journaux (62,7 %) portent un message
  le 2026-10-20, dont au moins 190368 `partial` `boamp` et 120 `legifrance` des 30 derniers jours
  (PM8a) ; la page en compte 0. En dev : 73467 journaux `failed` ou `partial`, 0 à la page. Le « Dernier
  appel » s'affiche en vert même sur un échec : en dev, le dernier journal `pappers` est un
  `failed` du 2025-12-11 19:10:05 UTC. Supposé (par le code, un message accompagne tout statut
  autre que `success`, Q3 ; vérifié en dev, Q7 ; versions anciennes des écrivains non relues ligne
  à ligne) : les 844615 lignes à message de prod sont toutes `failed` ou `partial` ; leur partage
  par source et par statut attend EN7. (Corrigé par la prod : EN7 le confirme, mois par mois ; le
  2026-10-24, 882129 des 1430861 journaux, soit 61,6 %, portent un message : 653616 `failed` et
  228513 `partial`, dont 634748 échecs de l'Annuaire.) Déjà relevé en D1c pour les échecs
  `legifrance` (fiche `difficulty_reasons`, défaut (2), réparation R16).
  `echo "SELECT l.source_type, l.status, l.created_at FROM enrichment_logs l JOIN (SELECT source_type, MAX(id) last_id FROM enrichment_logs GROUP BY source_type) m ON m.last_id = l.id ORDER BY l.source_type;" | $DB` ;
  `sed -n 112p audit-base.md | grep -o -E "la page Admin ne compte pas.{0,90}|compte de la page Admin : R16"`
  ```
  annuaire	success	2026-10-21 10:00:31
  ban	success	2026-10-21 02:02:36
  boamp	success	2026-10-20 11:00:29
  infogreffe	failed	2026-09-25 16:19:37
  legifrance	success	2026-10-20 12:00:03
  pappers	failed	2025-12-11 19:10:05
  la page Admin ne compte pas ces échecs, car elle cherche un statut `error` que l'ENUM des journaux n'a pas — PM8a, PM
  compte de la page Admin : R16
  ```
- (2) Un journal par passage pour chaque entreprise qui n'aboutit jamais. Cause : les filtres « déjà
  fait » n'excluent que les `success` (Q4 L2), et le géocodage choisit les `latitude` nulles, que
  l'échec laisse nulles (Q3). Chiffre : en prod, 190368 `partial` `boamp` en 30 jours pour 6346
  entreprises, soit 14,1 % de la table, et 120 journaux `legifrance` pour 2 entreprises (PM8a) ;
  `annuaire` et `ban` non mesurés en prod (EN7, JL2). (Corrigé par la prod : JL2, 30 jours avant le
  2026-10-24 : 458889 échecs `annuaire` pour 63395 entreprises, dont 32715 au moins 5 jours ; 14439
  échecs `ban` pour 639 entreprises, soit 481 des 500 entreprises de chaque passage ; 190365
  `partial` `boamp` pour 6346 ; en tout 663813 journaux d'échec ou `partial`, 46,4 % de la table,
  dont au moins 593429 reprises : le premier journal de chaque entreprise dans la fenêtre n'en est
  pas forcément une.) En dev, environ 380 des 500 entreprises de
  chaque passage de géocodage sont des reprises en échec, et l'Annuaire échoue 5 à 11 fois par
  passage (Q3). En dev, 6345 des 6346 entreprises reprises par `boamp` n'ont que des annonces
  `other` ou sans catégorie, et une seule est une cible : `enrich:boamp` retraite chaque jour des
  entreprises sans procédure (fiche `bodacc_announcements`, défaut (4)). Fait de A seul, vérifié.
  `echo "SELECT COUNT(*), SUM(NOT EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = p.company_id AND a.category IS NOT NULL AND a.category <> 'other')), SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = p.company_id AND a.category IN ('liquidation','judicial_recovery','safeguard'))), SUM(c.is_target = 1) FROM (SELECT DISTINCT company_id FROM enrichment_logs WHERE source_type = 'boamp' AND status = 'partial') p JOIN companies c ON c.id = p.company_id;" | $DB`
  ```
  6346	6345	1	1
  ```
- (3) Ce que la purge laisse. Cause : elle épargne les 30 derniers jours et le dernier journal de
  chaque couple (Q3 W3). Chiffre : la table ne descend pas sous son nombre de couples (382592 en
  dev pour 447837 lignes) (Corrigé par la prod : 559551 couples en prod le 2026-10-24, JL3.) ; en
  dev, 99,96 % des journaux de plus de 30 jours sont gardés (EN8) ; en
  prod, les reprises des 30 derniers jours restent, au moins 190368 `partial` `boamp` (PM8a).
  Supposé (calcul depuis PM8a, si `enrich:boamp` passe chaque jour) : chaque dimanche, la purge
  retire environ 44000 `partial` `boamp` (7 jours de 6346), autant qu'en arrivent. Effet réel en
  prod non mesuré : EN8, et JL1 pour les passages. (Corrigé par la prod : EN8, six jours après le
  passage du 2026-10-18, compte 38076 `partial` `boamp` supprimables, soit 6 jours de 6346 : la
  purge retire bien chaque semaine les reprises qui passent les 30 jours. En tout, 216429 journaux
  supprimables et 371364 gardés ; JL1a montre un passage chaque dimanche.)
- (4) Un `success` effaçable. Cause : si un journal plus récent suit le `success` d'un couple, par
  exemple un échec du bouton Annuaire ou du passage du dimanche, la purge supprime ce `success`
  après 30 jours ; l'entreprise redevient éligible au cron quotidien de sa source. Chiffre : aucun
  couple en dev. Sans effet visible : l'entreprise est seulement réenrichie. Non mesuré en prod,
  et pas nécessaire. Fait de B seul (J3), vérifié. (Corrigé par la prod : en prod, au moins 665
  `success` `annuaire` de décembre 2025 à juillet 2026 ont disparu depuis la copie du 2026-08-17,
  EN7 de prod comparée à celle de dev, dernière section ; supposé : par la purge, la cascade
  n'ayant rien à supprimer ; combien d'entreprises ont ainsi perdu leur seul succès n'est pas
  mesuré.)
  J3 de B, relancée sur dev à 15:50 UTC :
  `echo "SELECT s.source_type, COUNT(*) FROM (SELECT company_id, source_type, MAX(id) AS max_id, MAX(IF(status = 'success', id, NULL)) AS max_success_id, MAX(IF(status = 'success' AND created_at >= NOW() - INTERVAL 30 DAY, id, NULL)) AS success_recent FROM enrichment_logs GROUP BY company_id, source_type) s WHERE s.max_success_id IS NOT NULL AND s.max_success_id < s.max_id AND s.success_recent IS NULL GROUP BY s.source_type;" | $DB`
  ```
  (sortie vide)
  ```
- (5) Noms de sources trompeurs : `boamp` n'a jamais appelé BOAMP et `legifrance` lit les annonces
  en base (Q6). Un lecteur de la table brute se trompe de source ; la page Admin relabellise les
  deux (`AdminStatusService.php:317,329`). Fait de A seul, vérifié.
- (6) Index `company_id` redondant avec `(company_id, source_type)` : 25,53 Mo en dev (Q1). Place
  disque seulement. Fait de A seul, vérifié. (Corrigé par la prod : 50,28 Mo en prod, IX1.)
- Valeurs vides : seule `error_message` est vide, sur les `success`, par construction (Q3, Q7).

## Q9 — Conséquences

- Page Admin : « Erreurs récentes — Enrichissement » affiche toujours « Aucune erreur
  d'enrichissement récente » ; la tuile « Erreurs d'enrichissement » vaut toujours 0 ; le
  « Dernier appel » de chaque service est vert et sans message même quand c'est un échec (Q8 (1)).
  L'administrateur ne voit ni les 190368 `partial` de `boamp`, ni les échecs de l'Annuaire, de
  Pappers ou de Légifrance. Il ne voit jamais le géocodage ni Infogreffe : aucun service n'en lit le
  journal (en dev, Infogreffe n'a jamais réussi : 1427 échecs). (Corrigé par la prod : il ne voit
  pas non plus les 458889 échecs de l'Annuaire des 30 jours avant le 2026-10-24, ni les 14439 du
  géocodage, JL2 ; Infogreffe n'a aucun succès en prod non plus, 1003 échecs, EN7.)
- Volume : 531,64 Mo en prod, dont au moins 14,1 % de reprises `boamp` (Q8 (2)), que la purge ne
  retire qu'après 30 jours (Q8 (3)). Chaque dimanche, la purge fait deux passes sur toute la table
  (Q3 W3) : de 17 à 54 s en prod de juin à août (Q5). (Corrigé par la prod : le 2026-10-24, 1430861
  journaux, dont 663813 journaux d'échec ou `partial` des 30 derniers jours, 46,4 % de la table, et
  parmi eux au moins 593429 reprises ; la purge a pris de 17 à 54 s chaque dimanche jusqu'au
  2026-10-18.)
- Données figées au premier succès : la chronologie des procédures et les raisons de difficulté ne
  lisent pas les annonces arrivées ensuite (AJ3, Q5 ; fiches `procedure_timeline` et
  `difficulty_reasons`, R8) ; adresse, effectifs, NAF et dirigeants de l'Annuaire ne sont plus
  rafraîchis par le cron quotidien (Q4 L2 ; les données concernées sont dans les preuves de
  `companies` et `company_officers`).
  `sed -n 441p app/Services/AdminStatusService.php`
  ```
  ['name' => 'Enrichissement Annuaire',   'schedule' => 'Quotidien à 12h', 'command' => 'enrich:annuaire', 'description' => 'Adresse, effectifs, NAF, dirigeants'],
  ```
- Fiche entreprise : `last_enriched` est calculé à chaque ouverture, puis jamais affiché (Q4 L3).

## Mesures de prod manquantes

Toutes regroupées le 2026-10-22 dans `database/audit/complement-entreprises.sql`, lancée en prod
en une fois (sortie : `database/audit/complement-entreprises-prod.txt`). (Corrigé par la prod : EN7,
EN8, JL1 et JL2 ont tourné en prod le 2026-10-24 : dernière section.)

- EN7 (lignes par mois de création, source et statut) et EN8 (effet de `logs:purge --days=30`
  aujourd'hui) : `database/audit/complement-entreprises.sql`, déjà écrite et testée sur dev
  (`$DEV`, 2026-10-22 14:51 UTC), pas encore lancée en prod.
- JL1 — Passages en prod des deux purges, et des crons qui écrivent le journal (la purge tourne-t-elle
  encore après le 2026-08-16 ? les crons de l'Annuaire sont-ils planifiés en prod ?). Sortie : noms
  de commandes et statuts fixés par l'application, dates, durées. Testée sur dev le 2026-10-22 à
  15:54 UTC ; coût : index `command` de `cron_runs` (79599 lignes en prod), instantané (0,6 s sur
  dev avec JL2).
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  -- JL1a Chaque passage des deux purges.
  SELECT 'JL1a' AS mesure, command, status, ran_at, runtime_ms
  FROM cron_runs
  WHERE command IN ('logs:purge', 'companies:purge')
  ORDER BY ran_at;
  -- JL1b Passages des crons qui écrivent le journal, par commande et statut.
  SELECT 'JL1b' AS mesure, command, status, COUNT(*) AS passages, COUNT(DISTINCT DATE(ran_at)) AS jours,
         MIN(ran_at) AS premier, MAX(ran_at) AS dernier
  FROM cron_runs
  WHERE command IN ('enrich:annuaire', 'enrich:boamp', 'enrich:legifrance', 'enrich:geocode')
    AND ran_at >= '2026-08-17 00:00:00'
  GROUP BY command, status
  ORDER BY command, status;
  ```
  Sortie de dev (2026-10-22 15:54 UTC ; avant le 2026-08-17 15:07 UTC, lignes copiées de la prod) :
  ```
  JL1a	logs:purge	success	2026-06-07 02:30:17	17430
  JL1a	logs:purge	success	2026-06-14 02:30:20	20530
  JL1a	logs:purge	success	2026-06-21 02:30:26	25880
  JL1a	logs:purge	success	2026-06-28 02:30:36	36560
  JL1a	companies:purge	success	2026-07-01 01:30:00	420
  JL1a	logs:purge	success	2026-07-05 02:30:40	39830
  JL1a	logs:purge	success	2026-07-12 02:30:34	33970
  JL1a	logs:purge	success	2026-07-19 02:30:54	54180
  JL1a	logs:purge	success	2026-07-26 02:30:50	50310
  JL1a	companies:purge	success	2026-08-01 01:30:00	400
  JL1a	logs:purge	success	2026-08-02 02:30:20	20100
  JL1a	logs:purge	success	2026-08-09 02:30:20	20210
  JL1a	logs:purge	success	2026-08-16 02:30:22	21980
  JL1a	logs:purge	success	2026-08-23 02:30:11	11350
  JL1a	logs:purge	success	2026-10-04 02:30:23	23120
  JL1b	enrich:annuaire	success	20	20	2026-08-17 00:21:57	2026-10-21 10:00:32
  JL1b	enrich:boamp	success	18	18	2026-08-17 11:00:46	2026-10-20 11:00:29
  JL1b	enrich:geocode	success	12	12	2026-08-17 02:16:37	2026-10-21 02:02:37
  JL1b	enrich:legifrance	success	18	18	2026-08-17 12:00:03	2026-10-20 12:00:03
  ```
- JL2 — Reprises sur 30 jours, toutes sources : journaux, entreprises, entreprises journalisées au
  moins 5 jours, plus grand nombre de jours (PM8a ne couvre que `boamp` et `legifrance`). Sortie :
  comptes, et `source_type` et `status`, codes fixés par l'application. Testée sur dev le
  2026-10-22 à 15:54 UTC ; coût : lecture de toute la table, l'index `created_at` n'étant pas pris
  (`EXPLAIN` : `ALL`, tri en fichier), comme EN7 (532 Mo en prod) ; à lancer dans le même créneau
  que `complement-entreprises.sql`, un jour de semaine autre que le lundi, entre 09:00 et 10:45
  Paris.
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SELECT 'JL2' AS mesure, source_type, status, SUM(n) AS journaux, COUNT(*) AS entreprises,
         SUM(jours >= 5) AS au_moins_5_jours, MAX(jours) AS max_jours
  FROM (SELECT company_id, source_type, status, COUNT(*) AS n, COUNT(DISTINCT DATE(created_at)) AS jours
        FROM enrichment_logs
        WHERE created_at >= NOW() - INTERVAL 30 DAY
        GROUP BY company_id, source_type, status) t
  GROUP BY source_type, status
  ORDER BY source_type, status;
  ```
  Sortie de dev (2026-10-22 15:54 UTC) :
  ```
  JL2	annuaire	success	2409	2408	0	1
  JL2	annuaire	failed	116	11	10	14
  JL2	ban	success	609	609	0	1
  JL2	ban	failed	1891	385	372	5
  JL2	boamp	success	1755	1755	0	1
  JL2	boamp	partial	69801	6346	6346	11
  JL2	infogreffe	failed	424	423	0	1
  JL2	legifrance	success	1789	1789	0	1
  JL2	legifrance	failed	22	2	2	11
  JL2	legifrance	partial	22	2	2	11
  ```
- Écartées : J1 de B (EN7 donne déjà le volume par source et statut), J3 de B (sans effet visible,
  Q8 (4)), J4 de B (statut `error` et journaux orphelins impossibles par l'ENUM et la clé
  étrangère) ; MQ-boucle de A (taille des files de travail des crons, qui relève de `companies`) ;
  le compteur du journal (cumul des suppressions, qui ne dirait pas leur cause, Q1).

## Mesures de production du 2026-10-24

`database/audit/complement-entreprises.sql`, en lecture seule, lancée en prod le 2026-10-24 de
11:52:55 à 11:54:47 Paris, soit de 09:52:55 à 09:54:47 UTC (heures données par l'utilisateur) ;
sortie `database/audit/complement-entreprises-prod.txt` (`$P2`), versionnée à 11:55:04 Paris
(`4f14114`). Les heures de la base de prod sont en UTC : les journaux `boamp` du cron de 13:00 Paris
s'y lisent à 11:00 (PM8a, Q7), et le plus ancien journal y porte la même heure qu'en dev (EN8
ci-dessous). Mesures du journal : EN7, EN8, JL1a, JL1b, JL2 ; les autres portent sur d'autres tables.
`git log -1 --format='%h %ad' --date=iso 4f14114`
```
4f14114 2026-10-24 11:55:04 +0200
```

- EN7, lignes par mois de création, source et statut. 1430861 journaux le 2026-10-24, soit 83474 de
  plus qu'au relevé du 2026-10-20 (1347387), sans purge entre les deux. 548732 `success`, 653616
  `failed`, 228513 `partial`. Le message accompagne exactement les `failed` et les `partial`, chaque
  mois : 882129 lignes, 61,6 %.
  `grep -E '^EN7\s' $P2 | grep -E '\s2026-(09|10)\s'` ;
  `awk -F'\t' '$1=="EN7"{t+=$5; e+=$6; s[$4]+=$5; if($4!="success" && $5!=$6) d++; if($4=="success" && $6!=0) d++} END{print t, e, s["success"], s["failed"], s["partial"], d+0}' $P2` ;
  `awk -F'\t' '$1=="EN7"{k=$3" "$4; n[k]+=$5; if($2>="2026-09") r[k]+=$5} END{for(k in n) print k, n[k], r[k]+0}' $P2 | sort`
  ```
  EN7	2026-09	annuaire	success	287	0
  EN7	2026-09	annuaire	failed	322936	322936
  EN7	2026-09	ban	failed	6290	6290
  EN7	2026-09	boamp	success	3080	0
  EN7	2026-09	boamp	partial	82498	82498
  EN7	2026-09	legifrance	success	3082	0
  EN7	2026-09	legifrance	failed	26	26
  EN7	2026-09	legifrance	partial	26	26
  EN7	2026-10	annuaire	success	173382	0
  EN7	2026-10	annuaire	failed	311811	311811
  EN7	2026-10	ban	success	561	0
  EN7	2026-10	ban	failed	11439	11439
  EN7	2026-10	boamp	success	1796	0
  EN7	2026-10	boamp	partial	145943	145943
  EN7	2026-10	legifrance	success	1796	0
  EN7	2026-10	legifrance	failed	46	46
  EN7	2026-10	legifrance	partial	46	46
  1430861 882129 548732 653616 228513 0
  annuaire failed 634748 634747 · annuaire success 408441 173669
  ban failed 17775 17729 · ban success 36842 561
  boamp partial 228441 228441 · boamp success 48300 4876
  infogreffe failed 1003 0
  legifrance failed 72 72 · legifrance partial 72 72 · legifrance success 54665 4878
  pappers failed 18 0 · pappers success 484 0
  ```
  Lecture :
  - `annuaire` fait 1043189 lignes (72,9 % de la table), dont 634748 échecs (44,4 % de la table) :
    322936 en septembre, 311811 du 1er au 24 octobre, 1 de décembre 2025. Les échecs plus anciens
    ont été purgés, sauf le dernier de chaque couple : EN7 ne date pas le début de la vague (en dev,
    copie de la prod, 127 connexions refusées le 2026-08-16, Q7). En octobre aussi, 173382 succès,
    contre 287 en septembre.
  - `ban` : aucun succès en septembre, 561 en octobre ; 17729 des 17775 échecs datent de ces deux
    mois.
  - `boamp` : les 228441 `partial` datent tous de septembre et d'octobre ; `legifrance` : 72 `failed`
    et 72 `partial` sur les mêmes mois.
  - `infogreffe` : 1003 lignes, toutes des échecs (avril, juin, août) : aucun succès en prod non
    plus. `pappers` : 502 lignes, toutes de décembre 2025 (EN7), la plus ancienne du 2025-12-11
    18:57:01 UTC (EN8) ; toutes du 2025-12-11 en dev, aux mêmes comptes (Q7).
- EN7 de prod comparée à EN7 de dev (sortie du 2026-10-22, `$DEV`) : pour les mois antérieurs à la
  copie du 2026-08-17, les deux bases sont égales pour `boamp`, `legifrance`, `pappers`, `infogreffe`
  et les succès `ban`. Il manque en prod 665 `success` `annuaire` : 4 de décembre 2025, 349 d'avril,
  243 de juin, 69 de juillet. Une ligne ne disparaît que par la purge ou par la cascade, qui n'a rien
  à supprimer (Q3 W4) : supposé, ce sont des `success` que la purge a retirés, devenus non derniers
  de leur couple (Q8 (4)). Les 5 échecs `ban` de plus en prod (2 de mars, 2 d'avril, 1 de juillet)
  sont des lignes que la purge de dev a retirées (supposé). Les mois postérieurs à la copie
  diffèrent, chaque base ayant ses propres passages.
  `join -t$'\t' <(awk -F'\t' '$1=="EN7"{print $2"|"$3"|"$4"\t"$5}' $DEV | sort) <(awk -F'\t' '$1=="EN7"{print $2"|"$3"|"$4"\t"$5}' $P2 | sort) -a2 -e NA -o 0,1.2,2.2 | awk -F'\t' '$2!=$3' | grep -E '^(2025-12|2026-0[3-7])'`
  ```
  2025-12|annuaire|success	383	379
  2026-03|ban|failed	9	11
  2026-04|annuaire|success	44119	43770
  2026-04|ban|failed	31	33
  2026-06|annuaire|success	186932	186689
  2026-07|annuaire|success	3185	3116
  2026-07|ban|failed	NA	1
  ```
- EN8, effet de `logs:purge --days=30` le 2026-10-24. Sur 587793 journaux de plus de 30 jours,
  371364 (63,2 %) sont les derniers de leur couple et restent ; 216429 seraient supprimés :
  175036 `annuaire`, 38076 `boamp`, 3293 `ban`, 24 `legifrance`.
  `grep -E '^EN8\s' $P2` ;
  `awk -F'\t' '$1=="EN8"{a+=$3; b+=$4; c+=$5} END{print a, b, c}' $P2`
  ```
  EN8	annuaire	410672	175036	235636	2025-12-07 18:26:51
  EN8	ban	39617	3293	36324	2026-03-17 11:42:23
  EN8	boamp	83833	38076	45757	2025-12-07 19:21:27
  EN8	infogreffe	1003	0	1003	2026-04-10 07:41:14
  EN8	legifrance	52166	24	52142	2025-12-08 21:12:17
  EN8	pappers	502	0	502	2025-12-11 18:57:01
  587793 216429 371364
  ```
  Lecture :
  - La mesure a été prise 6 jours et 7 heures après le passage du dimanche 2026-10-18 à 02:30:32
    UTC (JL1a). Les supprimables sont les reprises qui ont passé leurs 30 jours depuis : 38076
    `boamp`, soit exactement 6 passages de 6346 (du 2026-09-18 au 2026-09-23), et 24 `legifrance`,
    soit 6 passages de 4. La purge fait donc ce qu'elle dit, chaque semaine.
  - Ce qu'elle laisse : les 371364 derniers journaux de couple de plus de 30 jours, gardés sans
    limite, et les 843068 journaux de moins de 30 jours (1430861 moins 587793), dont 663813
    journaux d'échec ou `partial` (JL2).
  - Le plus ancien journal `annuaire` gardé est du 2025-12-07 18:26:51, comme en dev (Q6).
  - Supposé : le passage du dimanche 2026-10-25 à 04:30 Paris (03:30 UTC, jour du passage à l'heure
    d'hiver) supprimera ces 216429 lignes, et celles qui passeront leurs 30 jours d'ici là.
- JL1a, passages des deux purges. `logs:purge` a tourné chaque dimanche du 2026-06-07 au
  2026-10-18 : 20 passages, tous `success`, de 17430 à 54180 ms. `companies:purge` a tourné le 1er de
  chaque mois, du 2026-07-01 au 2026-10-01, en 400 à 460 ms (supposé : rien à supprimer, aucune
  entreprise n'étant retirée le 2026-10-20, Q3 W4). Les 11 premiers passages de `logs:purge` et les
  2 premiers de `companies:purge` sont identiques aux lignes copiées en dev (Q5) : la copie de prod
  est confirmée ; le 2026-08-23, la prod (18990 ms) et dev (11350 ms) divergent.
  `grep -E '^JL1a\s' $P2 | sed -n '14,24p'`
  ```
  JL1a	logs:purge	success	2026-08-23 02:30:19	18990
  JL1a	logs:purge	success	2026-08-30 02:30:20	19920
  JL1a	companies:purge	success	2026-09-01 01:30:00	460
  JL1a	logs:purge	success	2026-09-06 02:30:25	24700
  JL1a	logs:purge	success	2026-09-13 02:30:25	25600
  JL1a	logs:purge	success	2026-09-20 02:30:32	32440
  JL1a	logs:purge	success	2026-09-27 02:30:37	37590
  JL1a	companies:purge	success	2026-10-01 01:30:00	430
  JL1a	logs:purge	success	2026-10-04 02:30:48	47690
  JL1a	logs:purge	success	2026-10-11 02:30:51	50670
  JL1a	logs:purge	success	2026-10-18 02:30:32	31860
  ```
  (les lignes 1 à 13 sont celles de la sortie de dev, Q5 et « Mesures de prod manquantes »)
- JL1b, passages des crons qui écrivent le journal, depuis le 2026-08-17. `enrich:boamp` et
  `enrich:legifrance` ont tourné chaque jour jusqu'au 2026-10-23 (68 passages sur 68 jours),
  `enrich:geocode` chaque jour jusqu'au 2026-10-24 (69 sur 69). `enrich:annuaire` n'a terminé que 17
  passages, sur 14 jours, pour 77 départs planifiés (68 quotidiens et 9 dimanches) : ses crons sont
  planifiés en prod, mais leurs passages finissent rarement. Une tâche de fond n'est enregistrée qu'à
  sa fin, sans durée : cause inconnue (supposé : des passages de plus d'un jour, ou interrompus).
  `grep -E '^JL1b\s' $P2` ; `sed -n '36,37p;51p' app/Listeners/RecordCronRun.php` ;
  `sed -n 377,381p bootstrap/app.php | grep -E "withoutOverlapping|runInBackground"`
  ```
  JL1b	enrich:annuaire	success	17	14	2026-08-17 00:21:57	2026-10-23 10:33:15
  JL1b	enrich:boamp	success	68	68	2026-08-17 11:00:46	2026-10-23 11:00:53
  JL1b	enrich:geocode	success	69	69	2026-08-17 02:16:37	2026-10-24 02:51:31
  JL1b	enrich:legifrance	success	68	68	2026-08-17 12:00:03	2026-10-23 12:00:04
              // Tâche background : on attend ScheduledBackgroundTaskFinished (fin réelle).
              if ($event instanceof ScheduledTaskFinished && ($task->runInBackground ?? false)) {
                  $runtimeMs = isset($event->runtime) ? (int) round(((float) $event->runtime) * 1000) : null;
                  ->withoutOverlapping(960)
                  ->runInBackground()
  ```
- JL2, reprises sur les 30 jours avant le 2026-10-24. 663813 journaux en échec ou `partial`, soit
  46,4 % de la table : c'est la boucle de Q8 (2). Ils portent sur 70384 groupes (entreprise, source,
  statut) ; le premier journal de chacun dans la fenêtre n'est pas forcément une reprise : au moins
  593429 reprises (663813 moins 70384).
  `awk -F'\t' '$1=="JL2" && $3!="success"{j+=$4; e+=$5} END{print j, e, j-e}' $P2`
  ```
  663813 70384 593429
  ```
  `grep -E '^JL2\s' $P2` ;
  `awk -F'\t' '$1=="JL2" && $3!="success"{s+=$4} END{print s}' $P2`
  ```
  JL2	annuaire	success	173620	173617	0	2
  JL2	annuaire	failed	458889	63395	32715	27
  JL2	ban	success	561	561	0	1
  JL2	ban	failed	14439	639	509	30
  JL2	boamp	success	2543	2543	0	1
  JL2	boamp	partial	190365	6346	6346	30
  JL2	legifrance	success	2523	2523	0	1
  JL2	legifrance	failed	60	2	2	30
  JL2	legifrance	partial	60	2	2	30
  663813
  ```
  Lecture :
  - `annuaire` : 458889 échecs pour 63395 entreprises, dont 32715 au moins 5 jours, jusqu'à 27 jours.
    C'est la plus grosse boucle. La cause de ces échecs est inconnue en prod : le motif n'y est pas
    mesuré (en dev : « No results found » et connexions refusées, Q7).
  - `annuaire` `success` : 173620 pour 173617 entreprises. Ce sont surtout des premiers succès, le
    cron quotidien ne reprenant pas une entreprise déjà en succès (Q4 L2) ; la part du passage du
    dimanche et des boutons n'est pas mesurée.
  - `ban` : 14439 échecs pour 639 entreprises (509 au moins 5 jours, jusqu'à 30) et 561 succès. Sur
    30 passages quotidiens de 500 (JL1b), chaque passage compte en moyenne 481 échecs et 19 succès.
  - `boamp` : 190365 `partial` pour 6346 entreprises, chaque jour ; `legifrance` : 60 `failed` et
    60 `partial` pour 2 entreprises, chaque jour. Comme PM8a au 2026-10-20 (Q7).

## Mesures de production du 2026-10-24 (relecture)

`database/audit/complement-entreprises-relecture.sql` (mesures IX1, IX2 et JL3 pour cette table),
en lecture seule, lancée en prod le 2026-10-24 de 13:17:51 à 13:19:15 Paris, soit de 11:17:51 à
11:19:15 UTC (heures données par l'utilisateur), alors que le passage de `enrich:annuaire` de 12:00
Paris pouvait encore écrire ; sortie `database/audit/complement-entreprises-relecture-prod.txt`
(`$P3`), versionnée à 13:19:22 Paris (`11c9673`). Sortie de dev de la même requête, du 2026-10-24,
gardée hors dépôt (`$D3`).
`git log -1 --format='%h %ad' --date=iso 11c9673`
```
11c9673 2026-10-24 13:19:22 +0200
```

- IX1, taille de chaque index, lue dans les statistiques persistantes de MySQL, mises à jour en prod
  le 2026-10-20 à 15:58:45 UTC. La prod a les six mêmes index que dev ; l'index `company_id` seul y
  pèse 50,28 Mo, l'index composé `(company_id, source_type)` 66,36 Mo.
  `grep -E '^IX1\senrichment_logs' $P3` ; `grep -E '^IX1\senrichment_logs' $D3`
  ```
  IX1	enrichment_logs	PRIMARY	326.38	2026-10-20 15:58:45
  IX1	enrichment_logs	enrichment_logs_company_id_index	50.28	2026-10-20 15:58:45
  IX1	enrichment_logs	enrichment_logs_created_at_index	28.27	2026-10-20 15:58:45
  IX1	enrichment_logs	enrichment_logs_source_type_index	36.19	2026-10-20 15:58:45
  IX1	enrichment_logs	enrichment_logs_status_index	24.22	2026-10-20 15:58:45
  IX1	enrichment_logs	idx_enrichment_company_source	66.36	2026-10-20 15:58:45
  IX1	enrichment_logs	PRIMARY	70.61	2026-10-04 02:30:24   (dev)
  IX1	enrichment_logs	enrichment_logs_company_id_index	25.53	2026-10-04 02:30:24   (dev)
  ```
  Lecture : le chantier B1 (Q10) rendrait 50,28 Mo dans le fichier de la table, 9,5 % de ses
  531,69 Mo de données et d'index (IX2). Taille lue à la dernière mise à jour des statistiques,
  quatre jours avant la mesure ; la table a grandi depuis (supposé : l'index aussi, à peu près
  dans la même proportion).
- IX2, table : 1453266 lignes estimées par InnoDB (le compte exact d'EN7, le matin même, est
  1430861), 326,38 Mo de données, 205,31 Mo d'index (la somme des cinq index secondaires d'IX1, à
  l'arrondi près), 26 Mo libres dans le fichier, et aucune version de ligne laissée par un
  `ALTER … INSTANT` (ajout de colonne sans réécriture, plafonné par MySQL). Date de création en prod : 2026-04-08 à 18:30:41
  (heure du serveur de prod) ; les lignes remontant au 2025-12-07, c'est une reconstruction de la
  table (cause non identifiée).
  `grep -E '^IX2\senrichment_logs' $P3` ; `grep -E '^IX2\senrichment_logs' $D3`
  ```
  IX2	enrichment_logs	1453266	326.38	205.31	26.00	2026-04-08 18:30:41	0
  IX2	enrichment_logs	427008	70.61	96.64	28.00	2026-08-17 15:07:48	0   (dev)
  ```
- JL3, couples (entreprise, source) : 559551 en prod, dont 411227 `annuaire`, 54878 `boamp`, 54669
  `legifrance`, 37272 `ban`, 1003 `infogreffe` et 502 `pappers` ; 382771 en dev le même jour.
  `grep -E '^JL3\s' $P3` ; `awk -F'\t' '$1=="JL3"{s+=$3} END{print s}' $P3` ;
  `awk -F'\t' '$1=="JL3"{s+=$3} END{print s}' $D3` ;
  `awk -F'\t' '$1=="EN1"{s+=$3} END{print s}' $P2`
  ```
  JL3	annuaire	411227
  JL3	ban	37272
  JL3	boamp	54878
  JL3	infogreffe	1003
  JL3	legifrance	54669
  JL3	pappers	502
  559551
  382771
  411576
  ```
  Lecture : c'est le plancher de la table sous la purge actuelle, qui garde sans limite le dernier
  journal de chaque couple : 559551 lignes, 39,1 % des 1430861 du matin (EN7). Il croît avec les
  entreprises, presque toutes journalisées par l'Annuaire : 411227 couples `annuaire` pour 411576
  entreprises non retirées le matin même (EN1). Si les reprises de Q8 (2) cessaient, la table
  tendrait vers ce plancher plus 30 jours de journaux ordinaires (supposé, déduit du code de la
  purge, Q3 W3). La mesure a pu compter quelques couples `annuaire` du passage en cours (supposé).

## Q10 — Suppression de l'index `enrichment_logs_company_id_index`

Relecture neutre du 2026-10-24, au commit `15743f0`. `$DB` = base de dev, en
`SET SESSION TRANSACTION READ ONLY` (`SELECT`, `SHOW`, `EXPLAIN` seulement), heures en UTC.
`$M` = sortie de dev de la requête de relecture (texte des mesures de cette table au dernier
point), lancée le 2026-10-24 de 10:57:09 à 10:57:19 UTC. `$P2` = `database/audit/complement-entreprises-prod.txt`.

- La seule requête qui prend cet index aujourd'hui, la date du dernier journal de la fiche
  (`last_enriched`, `CompanyEnrichmentController.php:159`), passe sans lui sur l'index composé, au
  même nombre de lignes lues : le « supposé, non rejoué » de la fiche se rejoue en lecture seule par
  `IGNORE INDEX` (consigne à l'optimiseur d'ignorer un index, sans rien changer à la table). Plan
  vérifié en dev, pas en prod.
  `echo "EXPLAIN SELECT created_at FROM enrichment_logs WHERE company_id = 5244 ORDER BY created_at DESC LIMIT 1; EXPLAIN SELECT created_at FROM enrichment_logs IGNORE INDEX (enrichment_logs_company_id_index) WHERE company_id = 5244 ORDER BY created_at DESC LIMIT 1;" | $DB` (dev, 2026-10-24 10:34:59 UTC)
  ```
  SIMPLE enrichment_logs ref enrichment_logs_company_id_index,idx_enrichment_company_source  enrichment_logs_company_id_index  8 const 24  Using filesort
  SIMPLE enrichment_logs ref idx_enrichment_company_source                                   idx_enrichment_company_source     8 const 24  Using filesort
  ```
- Les autres lectures n'utilisent pas cet index : la page Admin prend l'index `source_type` (dernier
  journal de chaque source) et l'index `status` (comptes) ; une recherche par entreprise, celle que
  ferait la cascade de `companies:purge`, prend l'index composé sans lire la table ; le filtre « déjà
  fait » des trois crons et `logs:purge` le prennent déjà (preuves Q1, Q3 W3).
  `echo "EXPLAIN SELECT source_type, MAX(id) AS last_id FROM enrichment_logs GROUP BY source_type; EXPLAIN SELECT id FROM enrichment_logs IGNORE INDEX (enrichment_logs_company_id_index) WHERE company_id = 5244; EXPLAIN SELECT COUNT(*) FROM enrichment_logs; EXPLAIN SELECT COUNT(*) FROM enrichment_logs WHERE status = 'error';" | $DB` (dev, 2026-10-24 11:03:18 UTC)
  ```
  range  enrichment_logs_source_type_index  1022  NULL   6      Using index for group-by
  ref    idx_enrichment_company_source      8     const  25     Using index
  index  enrichment_logs_status_index       1     NULL   427008 Using index
  ref    enrichment_logs_status_index       1     const  1      Using index
  ```
- Clé étrangère `enrichment_logs_company_id_foreign` : MySQL exige un index qui commence par
  `company_id` ; l'index composé `(company_id, source_type)` en est un. Supposé (documentation de
  MySQL, non rejouable en lecture seule) : la suppression passe, au lieu de l'erreur 1553 (« index
  nécessaire à une clé étrangère »). Si elle échouait, `deploy.sh` s'arrêterait sur la migration
  (`set -e`) avant de rouvrir le site : la jouer d'abord sur dev, copie de la prod.
  `sed -n '16p;38p' database/migrations/2025_12_07_120006_create_enrichment_logs_table.php` ; `grep -n -E '^set -e|migrate --force|no-deps --force-recreate' deploy.sh`
  ```
  16:            $table->foreignId('company_id')->constrained()->onDelete('cascade');
  38:            $table->index('company_id');
  3:set -e   132:docker exec laravel-inertia-app-prod php artisan migrate --force   168:… up -d --no-deps --force-recreate nginx scheduler queue
  ```
- Retour arrière : le `down()` de la migration qui a créé l'index composé le supprime ; une fois
  l'index simple retiré, l'annuler seul laisserait la clé étrangère sans index (même erreur 1553,
  supposé). Le `down()` de la nouvelle migration recrée donc l'index simple ; l'ordre inverse des
  annulations le joue en premier.
  `sed -n '13p;20p' database/migrations/2026_04_01_000000_add_index_to_enrichment_logs.php`
  ```
  13:            $table->index(['company_id', 'source_type'], 'idx_enrichment_company_source');
  20:            $table->dropIndex('idx_enrichment_company_source');
  ```
- Aucun code ne nomme l'index ni ne force un index ; aucun test, seeder ni fabrique ne nomme la
  table (preuves Q3) ; les requêtes d'audit versionnées (EN7, EN8, JL2, CO1) lisent toute la table
  ou l'index composé.
  `git grep -n -E "enrichment_logs_company_id_index|FORCE INDEX|USE INDEX|forceIndex|useIndex" -- app database tests ':!database/audit'; echo "rc=$?"`
  ```
  rc=1
  ```
- Place disque : supprimer un index ne réécrit pas la table et libère ses pages dans le fichier de
  la table, sans réduire le fichier ; la place sert à la croissance du journal (83474 lignes entre
  les deux relevés de prod, du 2026-10-20 au 2026-10-24). Dev : 25.53 Mo sur 167.25 Mo (données et
  index), 28 Mo déjà libres dans le fichier. Prod : non mesuré (IX1, IX2 plus bas). (Corrigé par
  la prod : 50,28 Mo pour cet index, sur 531,69 Mo de données et d'index, et 26 Mo déjà libres dans
  le fichier, IX1 et IX2, section « Mesures de production du 2026-10-24 (relecture) ».)
  IX1 et IX2 de `$M` (lignes `enrichment_logs`)
  ```
  IX1	enrichment_logs	PRIMARY	70.61 · enrichment_logs_company_id_index 25.53 · enrichment_logs_created_at_index 11.52 · enrichment_logs_source_type_index 15.55 · enrichment_logs_status_index 11.52 · idx_enrichment_company_source 32.53
  IX2	enrichment_logs	420622	70.61	96.64	28.00	2026-08-17 15:07:48	0
  ```
- Exécution : la migration part au merge vers `main` (CI, puis `deploy.yml`, puis `deploy.sh`) ;
  `deploy.sh` arrête tous les conteneurs, `db` compris, et ne rouvre le site qu'après la migration :
  ni requête ni cron ne tourne pendant l'`ALTER`, aucune attente de verrou de métadonnées. Mais
  `down` tue les crons en cours ; créneau du merge : 09:00 à 10:45 Paris, un jour de semaine autre
  que le lundi (détail : relecture de `companies`, Q10).
  `sed -n '5,9p' .github/workflows/deploy.yml` ; `grep -n -E 'outils down|force-recreate app db|tue les tâches' deploy.sh`
  ```
  on:   workflow_run:     workflows: [CI]     types: [completed]     branches: [main]
  73:… --profile outils down 2>/dev/null || true   96:… up -d --force-recreate app db   151:# 1. `down` (étape 2) tue les tâches en cours …
  ```
- Aucune sauvegarde de la prod (#125 fermée) : sans perte, un index se reconstruisant depuis la table.
- « N'en fait pas partie » : `logs:purge`. Que la réparation du défaut (2) suffise reste supposé :
  la purge garde sans limite le dernier journal de chaque couple (entreprise, source), et chaque
  entreprise a un journal `annuaire` ; la table ne descend donc pas sous son nombre de couples, qui
  croît avec les entreprises (dev : 382730, dont 240136 `annuaire` pour 240136 entreprises). En
  prod : 371364 derniers journaux de couple de plus de 30 jours (EN8), nombre total de couples non
  mesuré (JL3). (Corrigé par la prod : 559551 couples le 2026-10-24, dont 411227 `annuaire`, JL3.)
  JL3 de `$M` ; `grep -E '^EN8\s' $P2 | awk -F'\t' '{s+=$5} END{print s}'`
  ```
  JL3	annuaire	240136 · ban	38091 · boamp	51260 · infogreffe	1426 · legifrance	51315 · pappers	502
  371364
  ```
- Mesures de prod qui manquent (lecture seule ; sortie : noms de tables et d'index, tailles,
  dates, comptes, `source_type`). Testées sur dev le 2026-10-24 de 10:57:09 à 10:57:19 UTC avec
  les autres mesures de la relecture (fichier `scratchpad/mesures-relecture-d1d.sql`) ; IX1 et IX2
  sont instantanées (statistiques de MySQL), JL3 lit l'index composé. IX1 et IX2 servent aussi aux
  chantiers de `companies`, `company_officers` et `financial_data`.
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SET SESSION information_schema_stats_expiry = 0;
  SELECT 'IX1' AS mesure, s.table_name, s.index_name,
         ROUND(s.stat_value * @@innodb_page_size / 1048576, 2) AS mo, s.last_update
  FROM mysql.innodb_index_stats s
  WHERE s.database_name = DATABASE()
    AND s.table_name IN ('enrichment_logs', 'financial_data', 'companies', 'company_officers')
    AND s.stat_name = 'size'
  ORDER BY s.table_name, s.index_name;
  SELECT 'IX2' AS mesure, t.table_name, t.table_rows,
         ROUND(t.data_length / 1048576, 2) AS donnees_mo, ROUND(t.index_length / 1048576, 2) AS index_mo,
         ROUND(t.data_free / 1048576, 2) AS libre_mo, t.create_time, i.TOTAL_ROW_VERSIONS AS versions_instant
  FROM information_schema.tables t
  LEFT JOIN information_schema.innodb_tables i ON i.NAME = CONCAT(t.table_schema, '/', t.table_name)
  WHERE t.table_schema = DATABASE()
    AND t.table_name IN ('enrichment_logs', 'financial_data', 'companies', 'company_officers',
                         'company_documents', 'data_coverage_stats')
  ORDER BY t.table_name;
  SELECT 'JL3' AS mesure, source_type, COUNT(DISTINCT company_id) AS couples
  FROM enrichment_logs GROUP BY source_type ORDER BY source_type;
  ```
  Sortie de dev (`$M`) :
  ```
  IX1	companies	PRIMARY	85.59 · companies_listing_detected_idx 4.52 · companies_siren_unique 11.55 · … (11 index)
  IX1	company_officers	PRIMARY	43.58 · co_company_birth_active_idx 18.56 · company_officers_company_id_index 17.55 · company_officers_company_id_role_type_index 17.55 · company_officers_appointment_date_index 6.52
  IX1	enrichment_logs	PRIMARY	70.61 · enrichment_logs_company_id_index 25.53 · idx_enrichment_company_source 32.53 · … (6 index)
  IX1	financial_data	PRIMARY	5.52 · financial_data_company_id_fiscal_year_end_unique 3.52 · financial_data_company_id_index 2.52 · financial_data_fiscal_year_end_index 1.52
  IX2	companies	238834	85.59	61.16	5.00	2026-08-20 09:01:29	0
  IX2	company_documents	0	0.02	0.05	0.00	2026-08-17 15:07:38	0
  IX2	company_officers	416554	43.58	60.17	6.00	2026-08-17 15:07:38	0
  IX2	data_coverage_stats	0	0.02	0.02	0.00	2026-08-17 15:07:47	0
  IX2	enrichment_logs	420622	70.61	96.64	28.00	2026-08-17 15:07:48	0
  IX2	financial_data	52752	5.52	7.55	4.00	2026-08-17 15:07:58	0
  JL3	annuaire	240136 · ban	38091 · boamp	51260 · infogreffe	1426 · legifrance	51315 · pappers	502
  ```

## Relecture neutre du 2026-10-24

Fiche `enrichment_logs` d'`audit-base.md` (lignes 179 à 189) relue contre
`database/audit/preuves/enrichment_logs.md`, `$P2`, `database/audit/mesures-prod-2026-10-20.txt` et le
code au commit `15743f0`. Tous les chiffres de prod se retrouvent dans leur sortie.

1. **Défaut (2) et Hors défaut : tous les journaux d'échec ne sont pas des reprises.**
   - Texte : « soit 663813 reprises, 46.4 % de la table » ; plus loin « dont les 663813 reprises de (2) ».
   - Faux : JL2 compte tous les journaux `failed` ou `partial` des 30 jours ; le premier de chaque entreprise et statut dans la fenêtre n'est pas une reprise. Les preuves l'écrivent juste (« 663813 journaux en échec ou `partial` »).
   - Preuve : `awk -F'\t' '$1=="JL2" && $3!="success"{j+=$4; e+=$5} END{print j, e, j-e}' $P2` → `663813 70384 593429`.
   - Correction : « soit 663813 journaux d'échec ou partiels (46.4 % de la table), dont au moins 593429 reprises » ; et « dont les 663813 journaux d'échec ou partiels de (2) ».
   - → corrigé : fiche (défaut (2) et Hors défaut) ; preuves Q8 (2), Q9, § Mesures du 2026-10-24 (EN8 et JL2), où le compte est refait (`663813 70384 593429`).
2. **Chantier B1 : le plan sans l'index se rejoue en lecture seule.**
   - Texte : « qui passerait sur l'index composé (supposé, non rejoué : il faudrait supprimer l'index) »
   - Faux : `EXPLAIN … IGNORE INDEX (enrichment_logs_company_id_index)` donne le plan sans écrire : en dev, l'index composé, 24 lignes lues, comme aujourd'hui.
   - Preuve : Q10, premier point (dev, 2026-10-24 10:34:59 UTC).
   - Correction : « qui passe sur l'index composé, au même nombre de lignes lues (dev, `EXPLAIN` avec `IGNORE INDEX` ; prod non rejouée) ».
   - → corrigé : fiche (Chantier B1). Rejoué le 2026-10-24 à 11:22:26 UTC sur dev, les deux plans au même instant : avec l'index, `enrichment_logs_company_id_index`, 25 lignes ; avec `IGNORE INDEX`, `idx_enrichment_company_source`, 25 lignes (l'entreprise a 25 journaux) — `echo "EXPLAIN SELECT created_at FROM enrichment_logs WHERE company_id = 5244 ORDER BY created_at DESC LIMIT 1; EXPLAIN SELECT created_at FROM enrichment_logs IGNORE INDEX (enrichment_logs_company_id_index) WHERE company_id = 5244 ORDER BY created_at DESC LIMIT 1; SELECT COUNT(*) FROM enrichment_logs WHERE company_id = 5244;" | $DB`.
3. **Chantier B1 : préalables à compléter.**
   - Texte : « Préalables : aucune sauvegarde de la prod (#125 abandonnée), sans perte ici, un index se reconstruisant ; mesurer d'abord la taille de l'index en prod, connue en dev seulement ; migrer par `deploy.sh`, qui arrête les crons pendant la migration »
   - Faux, par omission : une migration en échec laisse le site fermé (`set -e` avant la réouverture) ; le `down()` de `2026_04_01_000000_add_index_to_enrichment_logs` supprime l'index composé dont la clé étrangère dépendra ; la place libérée reste dans le fichier de la table ; le moment est celui du merge vers `main`.
   - Preuve : Q10 (`deploy.sh` l. 3, 132, 168 ; migration l. 13 et 20 ; `deploy.yml` l. 5-9).
   - Correction : ajouter « jouer la migration sur dev d'abord (une erreur arrête `deploy.sh` site fermé) ; `down()` qui recrée l'index simple ; la place libérée reste dans le fichier de la table, réutilisée par sa croissance ; merger vers `main` entre 09:00 et 10:45 Paris, un jour de semaine autre que le lundi ».
   - → corrigé : fiche (Chantier B1, Préalables), avec la taille de l'index en prod, mesurée depuis (50.28 Mo, IX1) ; `set -e` à la ligne 3 et déclencheur sur `main` (`.github/workflows/deploy.yml`, l. 5 à 9) relus le 2026-10-24.
4. **Rôle : la marque « déjà fait » ne vaut que pour trois sources.**
   - Texte : « Sert aussi de marque « déjà fait » : un `success` retire l'entreprise des crons quotidiens de sa source. »
   - Faux : seuls `enrich:annuaire`, `enrich:boamp` et `enrich:legifrance` lisent le journal ; le géocodage choisit sur `latitude` et ne le lit pas ; Infogreffe et Pappers n'ont pas de cron. La rubrique Lue par le dit juste.
   - Preuve : preuves Q3 (tableau des déclencheurs : `ban` « ne lit pas le journal ») ; `grep -n -A2 "whereDoesntHave('enrichmentLogs'" app/Console/Commands/EnrichFrom*Command.php` → les trois commandes seulement.
   - Correction : « un `success` retire l'entreprise des crons quotidiens de l'Annuaire, de la chronologie et des raisons de difficulté ».
   - → corrigé : fiche (Rôle) ; les preuves (Q3, Q4 L2) le disaient déjà.
5. **Couverture : un chiffre du 2026-10-20 mêlé à ceux du 2026-10-24.**
   - Texte : « Le message d'erreur accompagne exactement les `failed` et `partial` (61.6 %) ; toutes les autres colonnes à 100 %. »
   - Faux : EN7 (2026-10-24) ne mesure que le message ; « toutes les autres colonnes à 100 % » vient du relevé du 2026-10-20.
   - Preuve : `sed -n 127,131p database/audit/complement-entreprises.sql` (EN7 : `COUNT(*)` et `SUM(error_message IS NOT NULL)`) ; preuves Q7 (relevé : `"status":1347387`, `"duration_ms":1347387`).
   - Correction : « … (61.6 %, 2026-10-24) ; toutes les autres colonnes à 100 % au relevé du 2026-10-20 ».
   - → corrigé : fiche (Couverture) ; les preuves (Q7, § Mesures du 2026-10-24) séparaient déjà les deux dates.
6. **Couverture : le jour des journaux Pappers vient de la dev.**
   - Texte : « `pappers` 502 (tous du 2025-12-11) »
   - Faux, par excès : la prod donne le mois (EN7 : décembre 2025) et le plus ancien (EN8 : 2025-12-11 18:57:01 UTC) ; que tous soient du 2025-12-11 se lit en dev, aux mêmes comptes (484 et 18).
   - Preuve : `grep -E '^EN7\s2025-12\spappers|^EN8\spappers' $P2` → `EN7	2025-12	pappers	success	484	0`, `EN7	2025-12	pappers	failed	18	18`, `EN8	pappers	502	0	502	2025-12-11 18:57:01` ; preuves Q7 (dev : `2025-12-11 18:57:01` à `2025-12-11 19:10:05`).
   - Correction : « `pappers` 502 (tous de décembre 2025 ; du 2025-12-11 en dev, aux mêmes comptes) ».
   - → corrigé : fiche (Couverture) et preuves (§ Mesures du 2026-10-24, lecture d'EN7, qui portait la même erreur) ; `grep -E '^EN7\s2025-12\spappers|^EN8\spappers' $P2` relancé le 2026-10-24 : mêmes trois lignes.
7. **Défaut (1) : la fenêtre du chiffre manque.**
   - Texte : « L'administrateur ne voit donc ni l'Annuaire en échec pour 63395 entreprises »
   - Faux, par omission : 63395 est le nombre d'entreprises en échec sur les 30 jours avant le 2026-10-24 (JL2), pas un total.
   - Preuve : `grep -E '^JL2\sannuaire\sfailed' $P2` → `JL2	annuaire	failed	458889	63395	32715	27`.
   - Correction : « ni l'Annuaire en échec pour 63395 entreprises en 30 jours ».
   - → corrigé : fiche (défaut (1)).
8. **Écrite par : un écrivain oublié.**
   - Texte : « boutons Annuaire et Pappers de la fiche entreprise, Annuaire et Infogreffe de la fiche vendeur ; `enrich:infogreffe` et `opportunities:enrich`, jamais planifiés »
   - Faux, par omission : la route `POST /api/companies/{siren}/enrich/infogreffe` (`MesDonneesController::enrichInfogreffe()`) écrit aussi le journal, sans écran qui l'appelle ; les preuves (Q3) la citent.
   - Preuve : `sed -n 53p routes/web.php` → `Route::post('/api/companies/{siren}/enrich/infogreffe', [MesDonneesController::class, 'enrichInfogreffe'])` ; `sed -n 172p app/Http/Controllers/MesDonneesController.php` → `$success = $service->enrichCompany($company);`.
   - Correction : ajouter « et la route `POST /api/companies/{siren}/enrich/infogreffe`, sans écran qui l'appelle ».
   - → corrigé : fiche (Écrite par) ; les preuves (Q3, boutons) la citaient déjà.

Points vérifiés justes : volume et dates du relevé (1347387 lignes, 531.64 Mo, du 2025-12-07 18:26:51 au 2026-10-20 08:11:32 UTC) ; 1430861 journaux et la répartition par source et statut (EN7, sommes refaites) ; 61.6 % ; ENUM sans `error` et lecteurs Admin (`AdminStatusService.php:41`, `:152`, `Admin.tsx:28`, `:479-482`, `:516`) ; 458889, 63395, 32715, 190365, 6346, 14439, 639, 120, 481 et 19 par passage (JL2) ; 561 succès, aucun en septembre (EN7) ; 17 fins pour 77 départs (68 jours et 9 dimanches du 2026-08-17 au 2026-10-23) ; 665 succès disparus (4 + 349 + 243 + 69) ; 20 passages de `logs:purge`, de 17 à 54 s ; 216429, 587793, 38076, 371364, 843068 (EN8) ; texte de la purge (`PurgeEnrichmentLogsCommand.php:55-66`) ; filtres « déjà fait » (`grep -A2` de la rubrique) ; renvois R16 et R4 (`reparations.md`), défaut (4) de `bodacc_announcements` et #199 ; fuseaux et séparateurs de milliers.

## Chantier B1 — retrait de `enrichment_logs_company_id_index` (2026-11-02, #320)

Migration `2026_11_02_000005_drop_duplicate_indexes`, jouée sur la dev par
`docker compose exec -T app php artisan migrate` (35.60 ms). Taille en prod avant retrait :
`grep -P '^RB3\tenrichment_logs\.' database/audit/remesure-b1-prod.txt` →
`RB3	enrichment_logs.enrichment_logs_company_id_index	51.25` (Mo).

Lecteur : la date du dernier enrichissement de la fiche (`CompanyEnrichmentController`,
`enrichmentLogs()->latest()`). Commande, lancée sur la dev avant puis après `migrate` :
`docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "EXPLAIN SELECT created_at FROM enrichment_logs WHERE company_id = 1 ORDER BY created_at DESC LIMIT 1"'`

Avant (2026-11-02 21:37:55 UTC) :
```
type ref · possible_keys enrichment_logs_company_id_index,idx_enrichment_company_source · key enrichment_logs_company_id_index · key_len 8 · ref const · rows 32 · Using filesort
```
Après (2026-11-02 21:39:22 UTC) :
```
type ref · possible_keys idx_enrichment_company_source · key idx_enrichment_company_source · key_len 8 · ref const · rows 32 · Using filesort
```
Même accès (`ref` sur `company_id`, 8 octets), même estimation, même tri : le plan ne perd rien.
La clé étrangère `company_id` garde un index, le composé, qui commence par elle. Pendant les deux
mesures, aucune tâche planifiée n'écrit la table : entre 22:37 et 22:40 Paris, `bootstrap/app.php`
ne lance que les `*:warm` de 30 min, aux créneaux :00 et :30, qui ne font que lire.
