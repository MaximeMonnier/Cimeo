# financial_data

Preuves fusionnées des relevés A et B (#289, étape 3 de `database/audit/METHODE.md`), 2026-10-22.
Commandes relancées le 2026-10-22 entre 15:42 et 17:45 UTC, au commit `cdc30e6`, depuis la racine
du dépôt.

- `$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
  (base de dev, `SELECT` et `SHOW` seulement, chaque lot précédé de
  `SET SESSION TRANSACTION READ ONLY;`). La base de dev tourne en UTC ; l'application écrit ses
  colonnes `timestamp` en UTC (`grep -n "'timezone'" config/app.php` → `68: 'timezone' => 'UTC',`).
- `$P` = `database/audit/mesures-prod-2026-10-20.txt` (relevé de prod du 2026-10-20, versionné à
  10:16 Paris par `a7d840b`).
- `$C` = sortie de dev de `database/audit/complement-entreprises.sql` (EN4, EN5), prise le
  2026-10-22 à 14:51 UTC, gardée hors dépôt, recopiée ici. Cette requête n'a pas encore tourné en
  prod. (Corrigé par la prod : lancée le 2026-10-24, avec FD1 à FD3, dernière section.)
- `FD1` à `FD3` : requête proposée pour la prod, écrite en entier dans la section « Mesures de
  prod manquantes » ; sa sortie de dev du 2026-10-22 à 17:22 UTC sert aussi de preuve plus haut.
- `$PC` = `database/audit/complement-entreprises-prod.txt`, sortie de prod de
  `complement-entreprises.sql` (EN4, EN5, FD1 à FD3 repris tels quels), du 2026-10-24 de 11:52:55
  à 11:54:47 Paris (dernière section).
- La base de dev a été restaurée le 2026-08-17 (voir `bodacc_scan_jobs.md`, Q7) ; aucun import de
  comptes n'y a tourné depuis (Q6). Ses chiffres ne sont pas ceux de la prod.
- Écrivains nommés W1 à W6 (Q3), lecteurs L1 à L15 (Q4).

## Q1 — Schéma

- Colonnes et index (dev) : `company_id` obligatoire, clé étrangère vers `companies (id)` en
  `ON DELETE CASCADE` (les lignes partent avec l'entreprise supprimée) ; `fiscal_year` (`int`) et
  `fiscal_year_end` (`date`), facultatifs ; huit montants `bigint` (`revenue`, `gross_profit`,
  `gross_result`, `ebitda`, `profit`, `total_assets`, `total_liabilities`, `equity`) et
  `employees` (`int`) ; quatre ratios `decimal(5,2)` et deux tendances `decimal(6,2)` ; `source`
  en texte libre, sans liste fermée ; `source_url`. Index unique `(company_id, fiscal_year_end)` ;
  index `company_id` (préfixe de l'unique) et `fiscal_year_end` ; aucun index sur `fiscal_year` ni
  sur `source`. Écart A/B tranché : huit montants `bigint` (A en annonçait dix et en listait huit).
  `echo "SHOW CREATE TABLE financial_data\G" | $DB`
  ```
  `company_id` bigint unsigned NOT NULL, `fiscal_year` int DEFAULT NULL, `fiscal_year_end` date DEFAULT NULL,
  `revenue` bigint DEFAULT NULL, `gross_profit` bigint DEFAULT NULL, `gross_result` bigint DEFAULT NULL,
  `ebitda` bigint DEFAULT NULL, `profit` bigint DEFAULT NULL, `total_assets` bigint DEFAULT NULL,
  `total_liabilities` bigint DEFAULT NULL, `equity` bigint DEFAULT NULL, `employees` int DEFAULT NULL,
  `debt_ratio` … `solvency_ratio` decimal(5,2) DEFAULT NULL, `revenue_trend` `profit_trend` decimal(6,2) DEFAULT NULL,
  `source` varchar(255) … DEFAULT NULL, `source_url` text …,
  UNIQUE KEY `financial_data_company_id_fiscal_year_end_unique` (`company_id`,`fiscal_year_end`),
  KEY `financial_data_company_id_index` (`company_id`),
  KEY `financial_data_fiscal_year_end_index` (`fiscal_year_end`),
  CONSTRAINT `financial_data_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT
  ) ENGINE=InnoDB AUTO_INCREMENT=241557
  ```
- Un index unique MySQL admet plusieurs `NULL` : deux lignes sans date de clôture ne s'y heurtent
  pas. Aucune ligne n'en a, en dev (EN4, colonne `sans_fin_exercice`) comme en prod.
  `grep -E '^EN4\s' $C | cut -f1-6` ;
  `grep -E '^financial_data\s' $P | grep -o -E '"(lignes|fiscal_year_end)":[0-9]+'`
  ```
  EN4	datainfogreffe	8131	3944	0	0
  EN4	inpi	44709	11465	0	0
  "lignes":353037
  "fiscal_year_end":353037
  ```
- Trois migrations, d'un seul commit chacune, aux lots 4, 9 et 10 de dev : création le 2025-12-07
  (`fiscal_year_end` obligatoire, unique avec `company_id`, « Un seul bilan par année ») ;
  `fiscal_year` et `gross_result` le 2025-12-11 ; `fiscal_year_end` rendu facultatif le 2025-12-11.
  `for f in database/migrations/2025_12_07_120000_create_financial_data_table.php database/migrations/2025_12_11_184015_add_pappers_fields_to_officers_and_financial_data.php database/migrations/2025_12_11_185640_make_fiscal_year_end_nullable_in_financial_data.php; do git log --follow --format='%h %ad %s' --date=short -- "$f"; done` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%financial%' ORDER BY id;" | $DB` ;
  `grep -n -E "unique\(|integer\('fiscal_year'\)|bigInteger\('gross_result'\)|nullable\(\)->change" database/migrations/2025_12_07_120000_create_financial_data_table.php database/migrations/2025_12_11_184015_add_pappers_fields_to_officers_and_financial_data.php database/migrations/2025_12_11_185640_make_fiscal_year_end_nullable_in_financial_data.php | sed -E 's#database/migrations/2025_12_[0-9_]+_##'`
  ```
  4f5c592 2025-12-07 migration et services
  3c00450 2025-12-11 ajout de pappers
  34455b7 2025-12-11 ajout de pappers paiment plan
  2025_12_07_120000_create_financial_data_table	4
  2025_12_11_184015_add_pappers_fields_to_officers_and_financial_data	9
  2025_12_11_185640_make_fiscal_year_end_nullable_in_financial_data	10
  add_pappers_fields_to_officers_and_financial_data.php:24:            $table->integer('fiscal_year')->nullable()->after('company_id');
  add_pappers_fields_to_officers_and_financial_data.php:25:            $table->bigInteger('gross_result')->nullable()->after('gross_profit');
  create_financial_data_table.php:47:            $table->unique(['company_id', 'fiscal_year_end']); // Un seul bilan par année
  make_fiscal_year_end_nullable_in_financial_data.php:15:            $table->date('fiscal_year_end')->nullable()->change();
  ```
- Compteur et identifiants (dev) : table recréée par la restauration du 2026-08-17 ; compteur à
  241557 pour 52840 lignes ; plus petit id 1376, plus grand 219780. L'écart entre compteur et
  plus grand id vient des `upsert` : chaque ligne d'un lot réserve un id, même quand elle finit en
  mise à jour (supposé : mode `innodb_autoinc_lock_mode` 2, non rejoué). Les ids 1 à 1375
  manquent (Q6).
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT table_name, create_time, auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('financial_data', 'company_officers'); SELECT 'financial_data' t, COUNT(*), MIN(id), MAX(id) FROM financial_data UNION ALL SELECT 'company_officers', COUNT(*), MIN(id), MAX(id) FROM company_officers; SELECT @@innodb_autoinc_lock_mode;" | $DB`
  ```
  financial_data	2026-08-17 15:07:58	241557
  financial_data	52840	1376	219780
  2
  ```
- L'index `company_id`, redondant avec l'unique, devait partir avec le ticket T24 du 2026-03-07 ;
  il est toujours là (`SHOW CREATE TABLE` plus haut).
  `git show 'adf92ce:TICKETS.md' | sed -n '/^## MOYEN — T24/,/^\*\*Prompt agent/p' | sed -n '1p;10,11p'`
  ```
  ## MOYEN — T24 — Supprimer les index `company_id` redondants
  - `financial_data` : `unique(['company_id', 'fiscal_year_end'])` inclut déjà `company_id` comme préfixe
  ```

## Q2 — Modèle

- `app/Models/FinancialData.php` : `$table` explicite ; `$fillable` = les 20 colonnes de données ;
  `$casts` : montants et `employees` en `integer`, ratios et tendances en `decimal:2`,
  `fiscal_year_end` en `date` ; relation `company()`. Ni scope, ni `booted()`, ni `SoftDeletes`.
  Inverse `Company::financialData()`. Aucun écart de nom avec le schéma. Inchangé depuis le
  2025-12-11.
  `sed -n 13,64p app/Models/FinancialData.php` ; `sed -n 84,87p app/Models/Company.php` ;
  `git log --format='%h %ad %s' --date=short -- app/Models/FinancialData.php`
  ```
  protected $table = 'financial_data';
  protected $fillable = [ 'company_id', 'fiscal_year', 'fiscal_year_end', 'revenue', 'gross_profit', 'gross_result', 'profit',
      'ebitda', 'total_assets', 'total_liabilities', 'equity', 'employees', 'debt_ratio', 'liquidity_ratio',
      'profitability_ratio', 'solvency_ratio', 'revenue_trend', 'profit_trend', 'source', 'source_url', ];
  'fiscal_year_end' => 'date', 'revenue' => 'integer', … 'debt_ratio' => 'decimal:2', …
  return $this->belongsTo(Company::class);
  return $this->hasMany(FinancialData::class);
  3c00450 2025-12-11 ajout de pappers
  4f5c592 2025-12-07 migration et services
  ```
- Le retrait d'une entreprise (suppression douce, `deleted_at`) garde ses comptes ; seule la
  suppression définitive les emporte, par la clé étrangère (Q1).
  `sed -n 16,19p app/Models/Company.php`
  ```
  static::deleting(function (Company $company) {
      // Cascade soft-delete sur les relations liées à la procédure
      // Ne pas cascader : financialData, officers, bodaccAnnouncements (garder pour audit)
      if ($company->isForceDeleting()) {
  ```
- Valeurs de `source` écrites par le code : `inpi`, `datainfogreffe`, `pappers`, `infogreffe`
  (`PappersService.php:249` est l'écriture des dirigeants).
  `git grep -n -E "'source' *=> *'(pappers|inpi|datainfogreffe|infogreffe)'" -- app/Console/Commands/Import*Comptes*.php app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php app/Services/PappersService.php app/Services/InfogreffeService.php`
  ```
  app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php:204:                    'source'          => 'datainfogreffe',
  app/Console/Commands/ImportInpiComptesCommand.php:244:                'source'         => 'inpi',
  app/Services/InfogreffeService.php:98:                            'source'      => 'infogreffe',
  app/Services/PappersService.php:249:                'source'           => 'pappers',
  app/Services/PappersService.php:318:                'source'          => 'pappers',
  ```
- Écart entre clé d'écriture et index unique : W1 et W2 écrivent par `upsert` en déclarant la clé
  `(company_id, fiscal_year, source)`. Sous MySQL, `upsert()` ignore cette clé : c'est l'index
  unique réel `(company_id, fiscal_year_end)` qui décide de la mise à jour (`CLAUDE.md`, § Données).
  Deux sources qui portent la même date de clôture se réécrivent donc l'une l'autre, sans changer
  `source` (Q8 (2)).
  `grep -n "'company_id', 'fiscal_year" app/Console/Commands/Import*.php` ;
  `grep -n 'upsert() ignore' CLAUDE.md`
  ```
  app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php:265:            ['company_id', 'fiscal_year', 'source'],
  app/Console/Commands/ImportInpiComptesCommand.php:270:            ['company_id', 'fiscal_year', 'source'],
  - MySQL : `upsert()` ignore `$uniqueBy`, c'est l'index UNIQUE réel de la table qui décide de l'`UPDATE`.
  ```
- Écart de sens (D2, #193) : W1 range le code de liasse `EE` en chiffre d'affaires, `DL` en total
  de l'actif, `DI` en capitaux propres. Selon D2, `EE` est le total du passif, `DL` les capitaux
  propres, `DI` le résultat ; le chiffre d'affaires est `FL` (liasse complète) ou `210`+`214`+`218`
  (simplifiée). Mesure qui le confirme en Q8 (1).
  `grep -n "private const CODE_" app/Console/Commands/ImportInpiComptesCommand.php`
  ```
  25:    private const CODE_CA           = 'EE'; // Chiffre d'affaires net
  26:    private const CODE_RESULTAT     = 'HN'; // Résultat de l'exercice
  27:    private const CODE_TOTAL_ACTIF  = 'DL'; // Total bilan (actif)
  28:    private const CODE_CAPITAUX     = 'DI'; // Capitaux propres
  ```
- Ratios en `decimal(5,2)` : une valeur au-delà de 999.99 est refusée (mode strict : MySQL rejette
  au lieu de tronquer). Dev : 5 enrichissements Pappers du 2025-12-11 ont échoué sur
  `profitability_ratio` (journaux `enrichment_logs`).
  `echo "SELECT status, LEFT(REGEXP_REPLACE(error_message, '[0-9]{9}', '<siren>'), 110) motif, COUNT(*), MIN(created_at), MAX(created_at) FROM enrichment_logs WHERE source_type = 'pappers' GROUP BY status, motif ORDER BY 3 DESC;" | $DB`
  ```
  success	NULL	484	2025-12-11 18:57:01	2025-12-11 19:09:58
  failed	API error: 401	13	2025-12-11 19:09:59	2025-12-11 19:10:05
  failed	SQLSTATE[22003]: Numeric value out of range: 1264 Out of range value for column 'profitability_ratio' at row 1	5	2025-12-11 19:05:13	2025-12-11 19:09:57
  ```

## Q3 — Écrivains

Recherche : `git grep -n -E "financial_data|FinancialData|financialData" -- app routes bootstrap config resources/js`
(sortie complète au relevé B ; écrivains ci-dessous, lecteurs en Q4). Aucun cron n'écrit la table :
`grep -n -i -E "infogreffe|import-comptes|import-chiffres|opportunities:enrich" bootstrap/app.php routes/console.php`
→ vide (code de retour 1).

- W1 — `inpi:import-comptes` (`ImportInpiComptesCommand`), `source = 'inpi'`, lancé à la main sur
  le stock des comptes du RNE. Sélection : SIREN de `companies` non retirés (`Company::` applique la
  suppression douce), bilans de type C, S, K ou B, clôture de 2010 à 2030, exercice absent des
  lignes `pappers` (sauf `--force`). Écrit `fiscal_year` (année de la date de clôture),
  `fiscal_year_end`, `revenue` ← `EE`, `profit` ← `HN`, `total_assets` ← `DL`, `equity` ← `DI`,
  `created_at` et `updated_at` à `now()` par ligne. `upsert` par lots de 200, qui met à jour
  `revenue`, `profit`, `total_assets`, `equity`, `fiscal_year_end`, `updated_at`.
  `sed -n '49,52p;85,91p;200p;210p;218p;236,247p;268,272p' app/Console/Commands/ImportInpiComptesCommand.php`
  ```
  $sirenMap = Company::whereNotNull('siren') ->where('siren', '!=', '') ->pluck('id', 'siren')
  $pappersKeys = DB::table('financial_data') ->where('source', 'pappers') ->select(['company_id', 'fiscal_year'])
  if (! $bilan || ! in_array($typeBilan, ['C', 'S', 'K', 'B'], true)) {
  if ($fiscalYear < 2010 || $fiscalYear > 2030) {
  if (isset($pappersKeys[$key]) && ! $force) {
  'fiscal_year' => $fiscalYear, 'fiscal_year_end' => $closureDate, 'revenue' => $revenue, 'profit' => $profit,
  'total_assets' => $totalAssets, 'equity' => $equity, 'source' => 'inpi', 'created_at' => now(), 'updated_at' => now(),
  DB::table('financial_data')->upsert( $batch, ['company_id', 'fiscal_year', 'source'],
      ['revenue', 'profit', 'total_assets', 'equity', 'fiscal_year_end', 'updated_at'] );
  ```
- W2 — `datainfogreffe:import-chiffres-cles` (`ImportDatainfogreffeChiffresClesCommand`),
  `source = 'datainfogreffe'`, lancé à la main sur des CSV. Sélection : SIREN de `companies` non
  retirés, trois millésimes par ligne de CSV, de 2010 à 2030, au moins un montant renseigné,
  exercice absent des lignes `pappers` (sauf `--force`). Écrit `fiscal_year` (millésime),
  `fiscal_year_end` (« Date de cloture exercice n », `NULL` si vide), `revenue` ← « CA n »,
  `profit` ← « Résultat n », `employees` ← « Effectif n ». `upsert` par lots de 500, qui met à jour
  `revenue`, `profit`, `employees`, `fiscal_year_end`, `updated_at` : un montant vide du CSV écrit
  `NULL` sur la ligne trouvée. Un seul horodatage `$now` par fichier : toutes les lignes écrites
  par un fichier portent la même valeur de `created_at` (création) ou d'`updated_at` (mise à jour).
  Avec `--update-companies`, écrit aussi `companies.naf_code` et `companies.effectifs`.
  `sed -n '48,52p;148p;176,177p;181,190p;195,206p;263,267p' app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php` ;
  `grep -n "update-companies" app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php`
  ```
  $sirenMap = DB::table('companies') ->whereNull('deleted_at') ->whereNotNull('siren') ->pluck('id', 'siren')
  $now             = now()->toDateTimeString();
  $fiscalYear = (int) $millesime; if ($fiscalYear < 2010 || $fiscalYear > 2030) {
  $revenue = $this->parseAmount($data["CA {$n}"] ?? ''); $profit = …["Résultat {$n}"]…; $employees = …["Effectif {$n}"]…;
  if ($revenue === null && $profit === null && $employees === null) { continue; // Tout confidentiel
  if (isset($pappersKeys[$key]) && ! $force) {
  $closureDate = trim($data["Date de cloture exercice {$n}"] ?? '') ?: null;
  'revenue' => $revenue, 'profit' => $profit, 'employees' => $employees, 'source' => 'datainfogreffe', 'created_at' => $now, 'updated_at' => $now,
  DB::table('financial_data')->upsert( $batch, ['company_id', 'fiscal_year', 'source'],
      ['revenue', 'profit', 'employees', 'fiscal_year_end', 'updated_at'] );
  18:  {--update-companies : Met aussi à jour effectifs et naf_code dans companies}';
  ```
- W3 — Pappers (`PappersService::extractFinancialData()`), `source = 'pappers'` : dans une
  transaction, supprime les lignes `pappers` de l'entreprise puis crée une ligne par exercice
  rendu (toutes les colonnes, ratios d'endettement, de solvabilité et de rentabilité calculés en
  pourcentage). Seul écrivain de `gross_profit`, `gross_result`, `ebitda`, `total_liabilities` et
  des ratios ; aucun écrivain de `liquidity_ratio`, des tendances ni de `source_url`. Une erreur
  annule toute la transaction, dirigeants et données de l'entreprise compris. Déclencheurs :
  `opportunities:enrich` (aucun cron) et le bouton « Pappers » de la fiche entreprise
  (`POST /api/companies/{siren}/enrich/pappers`, `EntrepriseDetails.tsx:184`).
  `sed -n '86,102p;296,298p;320,339p' app/Services/PappersService.php` ;
  `git grep -n -E "liquidity_ratio'? *=>|revenue_trend'? *=>|profit_trend'? *=>|source_url'? *=>" -- app/Services app/Console` → vide (code de retour 1) ;
  `sed -n 51p routes/web.php`
  ```
  DB::beginTransaction(); try { … $stats['added'] += $this->extractFinancialData($company, $data['finances']); DB::commit();
  } catch (\Throwable $e) { DB::rollBack(); throw $e; }
  FinancialData::where('company_id', $company->id) ->where('source', 'pappers') ->delete();
  $financialData['debt_ratio'] = round(($finance['total_passif'] / $totalActif) * 100, 2);
  $financialData['solvency_ratio'] = round(($finance['capitaux_propres'] / $totalActif) * 100, 2);
  $financialData['profitability_ratio'] = round(($finance['resultat'] / $ca) * 100, 2);
  FinancialData::create($financialData);
  Route::post('/api/companies/{siren}/enrich/pappers', [MesDonneesController::class, 'enrichPappers'])->name('api.enrich.pappers');
  ```
- W3, suite : la suppression ne vise que les lignes `pappers`. Un exercice Pappers à la même date
  de clôture qu'une ligne `inpi` ou `datainfogreffe` heurterait l'index unique, et l'erreur
  annulerait tout l'enrichissement (déduit du code ; supposé, non rejoué : il faudrait écrire).
- W4 — Infogreffe (`InfogreffeService::enrichCompany()`), `source = 'infogreffe'` :
  `updateOrCreate` sur `(company_id, fiscal_year, source)` de `revenue`, `profit`, `total_assets`,
  sans `fiscal_year_end` (une ligne créée l'aurait à `NULL`, hors de l'index unique), sauf
  exercice déjà `pappers`. Déclencheurs : `enrich:infogreffe` (aucun cron ; cibles sans ligne
  `pappers`), le bouton « Infogreffe » de la fiche vendeur
  (`POST /api/module-vendeur/vendeurs/{siren}/enrich/infogreffe`, `VendeurDetail.tsx:620-623`), et
  la route `POST /api/companies/{siren}/enrich/infogreffe`, qu'aucune page n'appelle. N'a jamais
  écrit de ligne (Q8 (6)). Écart A/B tranché : la fiche entreprise n'a pas de bouton Infogreffe (A
  en citait un) ; ses boutons sont Annuaire, Pappers et INPI.
  `sed -n '85,104p' app/Services/InfogreffeService.php` ; `sed -n '28p;37,38p' app/Console/Commands/EnrichFromInfogreffeCommand.php` ;
  `sed -n 180p resources/js/pages/EntrepriseDetails.tsx` ; `sed -n '260p;620,623p' resources/js/pages/ModuleVendeur/VendeurDetail.tsx` ;
  `git grep -n -E "enrich/\\\$\{|/enrich/" -- resources/js`
  ```
  $pappersExists = FinancialData::where('company_id', $company->id) ->where('fiscal_year', (int) $fiscalYear) ->where('source', 'pappers') ->exists();
  $result = FinancialData::updateOrCreate( [ 'company_id' => $company->id, 'fiscal_year' => (int) $fiscalYear, 'source' => 'infogreffe', ],
      [ 'revenue' => …, 'profit' => …, 'total_assets' => …, ] );
  ->where('is_target', true)
  $query->whereDoesntHave('financialData', function ($q) { $q->where('source', 'pappers');
  const enrich = async (type: 'annuaire' | 'pappers' | 'inpi') => {
  type EnrichType = 'annuaire' | 'inpi' | 'infogreffe';
  type="infogreffe" … done={hasInfogreffeData} label="Infogreffe"
  resources/js/pages/EntrepriseDetails.tsx:184:            const res = await fetch(`/api/companies/${company.siren}/enrich/${type}`, {
  resources/js/pages/ModuleCessions/CessionDetail.tsx:361:            const res = await fetch(`/api/module-cessions/cessions/${cession.siren}/enrich/${type}`, {
  resources/js/pages/ModuleVendeur/VendeurDetail.tsx:277:    /** URL optionnelle — remplace le pattern par défaut /enrich/{type} */
  resources/js/pages/ModuleVendeur/VendeurDetail.tsx:285:    const endpoint = url ?? `/api/module-vendeur/vendeurs/${siren}/enrich/${type}`;
  ```
- W5 — Cascade : `companies:purge --days=90` (le 1er du mois à 03:30 Paris) supprime
  définitivement les entreprises retirées depuis 90 jours, et leurs comptes avec (Q1). Prod : aucune
  entreprise retirée le 2026-10-20.
  `sed -n 510,511p bootstrap/app.php` ; `sed -n '28p;42p' app/Console/Commands/PurgeDeletedCompaniesCommand.php` ;
  `grep -E '^companies\s' $P | grep -o -E '"deleted_at":[0-9]+'`
  ```
  $schedule->command('companies:purge --days=90') ->monthlyOn(1, '03:30')
  $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);
  $company->forceDelete();
  "deleted_at":0
  ```
- W6 — `DevDataSeeder::attachFinancials()` (fabrique `FinancialDataFactory`), qui refuse de
  tourner hors des environnements `local` et `testing`.
  `sed -n '27,28p;162p;174p' database/seeders/DevDataSeeder.php`
  ```
  if (!app()->environment('local', 'testing')) { $this->command->error('DevDataSeeder must only run in local or testing environments. Aborting.');
  private function attachFinancials($companies): void
  $factory = FinancialData::factory()->for($company)->forYear($year);
  ```
- Dev, par source : seules `inpi` et `datainfogreffe` existent, créées du 2026-04-24 au
  2026-05-01 ; aucune ligne `pappers` ni `infogreffe` ; aucune colonne propre à Pappers renseignée
  (dev, 2026-10-22). (Corrigé par la prod : de même en prod, EN4 du 2026-10-24 ; lignes créées
  jusqu'au 2026-08-20, dernière section.)
  `grep -E '^EN4\s' $C` ;
  `echo "SELECT COUNT(*), SUM(gross_profit IS NOT NULL)+SUM(gross_result IS NOT NULL)+SUM(ebitda IS NOT NULL)+SUM(total_liabilities IS NOT NULL)+SUM(debt_ratio IS NOT NULL)+SUM(liquidity_ratio IS NOT NULL)+SUM(profitability_ratio IS NOT NULL)+SUM(solvency_ratio IS NOT NULL)+SUM(revenue_trend IS NOT NULL)+SUM(profit_trend IS NOT NULL)+SUM(NULLIF(source_url,'') IS NOT NULL) colonnes_pappers FROM financial_data;" | $DB`
  ```
  EN4	datainfogreffe	8131	3944	0	0	2018	2024	578	7513	7516	23	2026-04-27 14:46:23	2026-05-01 11:41:17
  EN4	inpi	44709	11465	0	0	2012	2025	1195	24	396	13606	2026-04-24 14:59:47	2026-05-01 11:41:17
  52840	0
  ```

## Q4 — Lecteurs

Pages et exports :

- L1 — Fiche entreprise `/entreprise/{siren}` : `fetch` de `GET /api/companies/{company}/enrichment`
  (`EntrepriseDetails.tsx:160`), `CompanyEnrichmentController::show()`
  (`CompanyEnrichmentController.php:61-77`) : les 3 dernières lignes par `fiscal_year_end`, toutes
  sources ; année affichée = année de `fiscal_year_end`. `FinancialDataCard` affiche « Chiffre
  d'affaires » (`revenue`), « Résultat net » (`profit`), EBITDA, dette (`total_liabilities`),
  ratios et tendances (`FinancialDataCard.tsx:55,72,86,101`). Ni `total_assets` ni `equity`.
  `has_financials` met une coche verte au bouton « Pappers » (`EntrepriseDetails.tsx:247`). Aucun
  cache.
  `sed -n '61,77p;155p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ;
  `sed -n '247p;432p' resources/js/pages/EntrepriseDetails.tsx`
  ```
  $financialData = $company->financialData() ->orderBy('fiscal_year_end', 'desc') ->limit(3)
      'fiscal_year' => $data->fiscal_year_end ? date('Y', strtotime($data->fiscal_year_end)) : null, 'revenue' => $data->revenue, 'profit' => $data->profit,
      'ebitda' => $data->ebitda, 'debt' => $data->total_liabilities, 'debt_ratio' => …, 'liquidity_ratio' => …, 'profitability_margin' => …,
  'has_financials'          => $financialData->isNotEmpty(),
  const pappersDone  = enrichedTypes.has('pappers')  || !!(enrichmentData?.enrichment_stats.has_financials || enrichmentData?.enrichment_stats.has_officers);
  <FinancialDataCard data={enrichmentData.financial_data} />
  ```
- L2 — Carte d'accueil `/` et son export `/export.csv` : colonne « CA » et son exercice, sur les
  trois couches (reprises, vendeurs, annonces). `CompanyRepository::getLatestFinancialsBySirens()`
  (`CompanyRepository.php:737-755`) garde, par SIREN, la ligne au plus grand `fiscal_year` dont le
  CA est renseigné ; deux lignes de même année sont départagées par l'ordre de lecture, qu'aucun
  `ORDER BY` ne fixe. Attaché après la pagination (`CarteController::attachFinancials()`,
  `CarteController.php:1364-1376`, appelée par `enrichRows()` l. 1260, elle-même appelée par
  l'export, l. 286 à 391). Aucun cache.
  `sed -n '743,754p' app/Repository/CompanyRepository.php` ; `sed -n '1262,1263p;1373,1375p;390,391p;76p' app/Http/Controllers/CarteController.php`
  ```
  ->join('financial_data', 'financial_data.company_id', '=', 'companies.id') ->whereIn('companies.siren', $sirens)
  ->whereNull('companies.deleted_at') ->whereNotNull('financial_data.revenue') ->get([ 'companies.siren', 'financial_data.revenue', 'financial_data.fiscal_year', ])
  ->groupBy('siren') ->map(fn ($rows) => $rows->sortByDesc('fiscal_year')->first());
  return $this->attachDirigeants( $this->attachFinancials($this->attachCoords($rows)),
  $r['revenue'] = $f?->revenue !== null ? (float) $f->revenue : null; $r['fiscal_year'] = …
  $row['revenue'] ?? '', $row['fiscal_year'] ?? '',
  'Date', 'CA (€)', 'Exercice', 'Score', 'Lien fiche', 'Fiche Pappers',
  ```
- L3 — Fiche cession `/module-cessions/cessions/{siren}` : prop `financial_data`, 3 lignes par
  `fiscal_year` décroissant (`CessionsDetailController.php:68-82,124`) ; tableau « Chiffre
  d'affaires » (`revenue`), « Résultat », « Total bilan » (`total_assets`), « Capitaux propres »
  (`equity`), « Effectif », et la mention « source : » de la première ligne
  (`CessionDetail.tsx:650,660-663`). Les lignes ont pour clé React l'année (l. 669). Aucun cache.
  `sed -n '70,74p' app/Http/Controllers/ModuleCessions/CessionsDetailController.php` ;
  `sed -n '650p;660p;662,663p;669p' resources/js/pages/ModuleCessions/CessionDetail.tsx`
  ```
  $financialData = DB::table('financial_data') ->where('company_id', $primary->company_id) ->orderByDesc('fiscal_year') ->limit(3)
      ->get(['fiscal_year', 'revenue', 'profit', 'total_assets', 'equity', 'employees', 'source'])
  source : {financial_data[0].source}
  <th …>Chiffre d'affaires</th>  <th …>Total bilan</th>  <th …>Capitaux propres</th>
  <tr key={row.fiscal_year} className="border-b last:border-0">
  ```
- L4 — Liste et export des entreprises du module Cessions : `CessionsRepository::attachFinancialData()`
  (`CessionsRepository.php:1638-1690`), CA, résultat et année de la ligne au plus grand
  `fiscal_year` ; `keyBy('company_id')` garde la dernière lue quand deux lignes ont cette année.
  Appelé par `EntreprisesController.php:120` (prop `entreprises`) et `:163` (export CSV).
  `sed -n '1668,1680p' app/Repository/CessionsRepository.php` ; `sed -n '120p;163p' app/Http/Controllers/ModuleCessions/EntreprisesController.php`
  ```
  $financialMap = DB::table('financial_data as fd') ->joinSub( DB::table('financial_data') ->selectRaw('company_id, MAX(fiscal_year) as max_year')
      … ->select(['fd.company_id', 'fd.revenue', 'fd.profit', 'fd.fiscal_year']) ->get() ->keyBy('company_id');
  $rows = $this->repository->attachFinancialData($rows);
  $rows = $this->repository->attachFinancialData($rows);
  ```
- L5 — Fiche vendeur : `VendeurRepository::getVendeurDetail()` et `buildFallbackDetail()` lisent
  `MAX(fiscal_year)` (« dernier exercice », l. 402-403 et 550-551) ; `getFinancialHistory()`
  (l. 777-798) les 3 lignes par `fiscal_year` décroissant, avec leur source (« INPI » par défaut,
  `VendeurDetail.tsx:183-188`).
  `sed -n '402,403p;783,793p' app/Repository/VendeurRepository.php` ; `sed -n '183,188p' resources/js/pages/ModuleVendeur/VendeurDetail.tsx`
  ```
  DB::table('financial_data') ->select(['company_id', DB::raw('MAX(fiscal_year) AS dernier_exercice')])
  return DB::table('financial_data') ->where('company_id', $companyId) ->orderByDesc('fiscal_year') ->limit(3) ->select(['fiscal_year', 'revenue', 'profit', 'source'])
      'source' => $row->source ?? 'inpi',
  function sourceLabel(source: string): string { if (source === 'datainfogreffe') return 'DataInfogreffe'; … return 'INPI';
  ```
- L6 — Pages `/opportunites` et `/entreprise` (`Entreprises.tsx`) : `withCount('financialData')`
  (`CompanyRepository.php:249`) ; filtre `has_financial_data`, toutes sources
  (`CompanyRepository.php:381-383`), libellé « Données financières (Pappers) »
  (`FiltersPanel.tsx:267-274`) ; pastille « Pappers » pour toute source (`CompanyTable.tsx:189-195`) ;
  colonne « Données Pappers » de l'export `GET /api/opportunites/export`, « Oui » pour toute source
  (`OpportunitiesController.php:151,177`). Tuile « Données Pappers » du bandeau = entreprises
  scorées ayant une ligne `pappers` (`CompanyRepository.php:552-566`, `OpportunitiesStatsBar.tsx:49-52`),
  cache `opportunities.stats` de 1800 s, sans réchauffage, vidé après un recalcul de scores
  (`OpportunitiesController.php:194`, `CompanyController.php:61`, `CacheKeys.php:43,237,245`).
  Écart A/B tranché : la colonne d'export s'intitule « Données Pappers » (B ; A écrivait « Données
  financières ») ; la tuile s'intitule « Données Pappers » (A ; B écrivait « avec données
  financières »).
  `sed -n 151p app/Http/Controllers/OpportunitiesController.php` ; `sed -n 177p app/Http/Controllers/OpportunitiesController.php` ;
  `sed -n '191,195p' resources/js/components/entreprises/CompanyTable.tsx` ; `sed -n 274p resources/js/components/entreprises/FiltersPanel.tsx` ;
  `sed -n 565p app/Repository/CompanyRepository.php` ; `sed -n 49p resources/js/components/opportunites/OpportunitiesStatsBar.tsx`
  ```
  'Données Pappers',
  $company->financial_data_count > 0 ? 'Oui' : 'Non',
  title="Données financières Pappers disponibles" … Pappers
  Données financières (Pappers)
  LEFT JOIN (SELECT DISTINCT company_id FROM financial_data WHERE source = 'pappers') fd ON fd.company_id = c.id
  <p className="text-xs text-muted-foreground">Données Pappers</p>
  ```
- L7 — Page Admin : tuile « Données financières (Pappers) » = cibles ayant au moins une ligne, toutes
  sources (`AdminStatusService.php:85,90,225`), cache `admin.status.aggregates` de 600 s, réchauffé
  toutes les 4 min par `admin:warm-status` (`bootstrap/app.php:319-320`).
  `sed -n '85p;90p;225p' app/Services/AdminStatusService.php`
  ```
  SUM(c.deleted_at IS NULL AND c.is_target = 1 AND fd.company_id IS NOT NULL)         AS with_pappers,
  LEFT JOIN (SELECT DISTINCT company_id FROM financial_data)                              fd ON fd.company_id = c.id
  ['label' => 'Données financières (Pappers)',       'value' => (int) $c->with_pappers,
  ```
- L8 — Page « Mes données » (`/mes-donnees`, prop `favoris`) : compte les lignes, les lignes
  `pappers` et `infogreffe` (`MesDonneesController.php:41-47,211-221`) et les range dans une clé
  `enrichments` qu'aucun composant ne lit. Écart A/B tranché : aucune pastille « Pappers » ou
  « Infogreffe » ne s'affiche (B en citait), la page ne lit pas cette clé.
  `sed -n '234,239p' app/Http/Controllers/MesDonneesController.php` ; `git grep -n "enrichments" -- resources/js` → vide
  ```
  'enrichments'   => [ 'annuaire' => (bool) $company->city, 'pappers' => $hasPappersFinancials || $hasPappersOfficers,
      'inpi' => $hasInpi, 'infogreffe' => $hasInfogreffe, ],
  ```

Scores, valorisations et population vendeur :

- L9 — Valorisation (`valuation:calculate --only-targets --force --no-interaction`, chaque jour à
  01:00 Paris, `bootstrap/app.php:112-113`) : `ValuationCalculator` fait la moyenne des méthodes
  applicables. Toutes lisent la ligne à la plus grande `fiscal_year_end`.
  `RevenueMultipleMethod` : CA entre 10000 et 1000000000, ajusté par la marge (`profit / revenue`)
  et la croissance entre les deux derniers exercices. `PatrimonialMethod` : exige `total_assets` et
  `total_liabilities`. `EmployeeMultipleMethod` : bonus selon `profit / revenue`, malus si
  `debt_ratio > 0.7` ou `liquidity_ratio < 1.0`. L'explication stockée cite le CA et le signe du
  résultat. Une cible que plus aucune méthode ne valorise garde sa valorisation précédente
  (`canCalculate()` faux : la ligne n'est pas réécrite).
  `sed -n '29,33p' app/Services/Valuation/ValuationCalculator.php` ; `sed -n '22,23p;45p;50p' app/Services/Valuation/Strategies/RevenueMultipleMethod.php` ;
  `sed -n 51p app/Services/Valuation/Strategies/PatrimonialMethod.php` ; `sed -n '166p;178p;183p' app/Services/Valuation/Strategies/EmployeeMultipleMethod.php` ;
  `sed -n '160,165p' app/Services/Valuation/ValuationCalculator.php` ; `sed -n '178,190p' app/Console/Commands/CalculateValuationsCommand.php`
  ```
  new RevenueMultipleMethod($naf), new PatrimonialMethod($naf), new EmployeeMultipleMethod($naf),
  protected const MAX_REVENUE = 1000000000; protected const MIN_REVENUE = 10000;
  if (!$latestFinancial->revenue || $latestFinancial->revenue < self::MIN_REVENUE) {
  if ($latestFinancial->revenue > self::MAX_REVENUE) {
  if (empty($latestFinancial->total_assets) || $latestFinancial->total_liabilities === null) {
  $profitabilityRatio = ($latestFinancial->profit / max($latestFinancial->revenue, 1)) * 100;
  if ($latestFinancial->debt_ratio > 0.7) {
  if ($latestFinancial->liquidity_ratio < 1.0) {
  : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first(); if ($latestFinancial && $latestFinancial->revenue > 0) {
      $explanation .= "Chiffre d'affaires : {$ca}. ";
  if (!$this->calculator->canCalculate($company)) { $stats['skipped']++; … continue; }
  ```
- L10 — Score vendeur, critère `RetardDepotCriterion` (15 points) : mois écoulés depuis le
  31 décembre du plus grand `fiscal_year`, moins 12 ; 5, 10 ou 15 points à partir de 12, 18 et
  24 mois de retard. Score calculé chaque jour à 00:30 Paris et recalculé en entier le dimanche
  à 22:00 Paris (`bootstrap/app.php:69-70,78-79`).
  `sed -n '24,33p;35,46p' app/Services/Scoring/Criteria/Vendeur/RetardDepotCriterion.php`
  ```
  $lastFiscalYear = DB::table('financial_data') ->where('company_id', $companyId) ->max('fiscal_year');
  $monthsSinceEnd = max(0, ($currentYear - (int) $lastFiscalYear) * 12 + $currentMonth - 12);
  $delayMonths = max(0, $monthsSinceEnd - 12);
  if ($delayMonths >= 24) { return ['score' => 15, … if ($delayMonths >= 18) { … 10 … if ($delayMonths >= 12) { … 5
  ```
- L11 — Population vendeur (`vendeur:rebuild-potentiels`, chaque nuit à 00:45 Paris) :
  `dernier_ca = MAX(revenue)` de tous les exercices, entrée de `SocietePatrimoniale::sqlFlag()`,
  qui marque patrimoniale une société de détention sans effectif ni CA (ADR-006 : la population
  vendeur filtre `is_patrimonial = 0`).
  `sed -n '48,53p;173,175p' app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; `sed -n '76,79p' app/Support/SocietePatrimoniale.php`
  ```
  $patrimonialSql = SocietePatrimoniale::sqlFlag( 'agg.forme_juridique', 'agg.code_naf', 'agg.effectifs', 'agg.dernier_ca', );
  SELECT company_id, MAX(revenue) AS dernier_ca FROM financial_data GROUP BY company_id
  return "CASE WHEN {$objet} AND COALESCE({$effectifs}, 0) = 0 AND COALESCE({$ca}, 0) = 0 THEN 1 ELSE 0 END";
  ```
- L12 — Score Reprise (`OpportunityScorer`, `scoring:calculate` chaque jour à 00:00 Paris, sur les
  seules entreprises sans score) : la présence d'une ligne retire le conseil « Analyse financière
  recommandée ».
  `sed -n '148,153p' app/Services/Scoring/OpportunityScorer.php` ; `sed -n '54,56p' app/Console/Commands/CalculateOpportunityScoresCommand.php`
  ```
  $hasFinancial = … : $company->financialData()->exists();
  if (!$hasFinancial && $score >= NiveauOpportunite::SEUIL_GOOD) { $recommendations[] = "💡 Analyse financière recommandée pour confirmer viabilité.";
  // Si pas --force, exclure celles déjà calculées
  if (!$this->option('force')) { $query->doesntHave('opportunityScore');
  ```

Sélections et commandes manuelles :

- L13 — W1, W2 et W4 lisent les exercices `pappers` pour ne pas les écraser (Q3) ;
  `enrich:infogreffe` ne prend que les cibles sans ligne `pappers` (Q3, W4). Deux commandes
  manuelles, sans cron, lisent la colonne `ratio_endettement`, qui n'existe pas (valeur `null`) :
  `analyze:financial-patterns` et `scores:recalculate-with-financials`.
  `git grep -n 'ratio_endettement' -- app/Console`
  ```
  app/Console/Commands/AnalyzeFinancialPatterns.php:61:            return $c->financialData->first()?->ratio_endettement;
  app/Console/Commands/RecalculateScoresWithFinancials.php:161:            if ($latest->ratio_endettement > 0.7) {
  ```
- L14 — Tests qui figent le comportement d'aujourd'hui, marqués « Défaut corrigé par D2 (#193) » :
  CA lu dans `EE`, écrasement entre sources, `dernier_ca` d'une SCI ; la valorisation et les scores
  ont des tests de référence.
  `git grep -n "Défaut corrigé par D2" -- tests` ; `git grep -l -E "financial_data|FinancialData" -- tests`
  ```
  tests/Feature/ImportDatainfogreffeTest.php:133:        // Défaut corrigé par D2 (#193). L'index unique `(company_id, fiscal_year_end)` fait d'un
  tests/Feature/ImportInpiComptesTest.php:89:        // Défaut corrigé par D2 (#193).
  tests/Feature/RebuildVendeurPotentielsTest.php:75:        // Défaut corrigé par D2 (#193) : le dernier CA connu est nul, la SCI est patrim…
  tests/Feature/ImportDatainfogreffeTest.php  tests/Feature/ImportInpiComptesTest.php  tests/Feature/RebuildVendeurPotentielsTest.php
  tests/Feature/Scoring/ScorersGoldenTest.php  tests/Unit/Services/Valuation/ValuationGoldenTest.php
  ```
- L15 — Lecteurs des quatre colonnes qu'aucun code n'écrit (Q3 W3), relevé le 2026-10-24 :
  `liquidity_ratio`, `revenue_trend` et `profit_trend` sont lus par la clé de la fiche (L1), sa
  carte et son type front, le malus de `EmployeeMultipleMethod` (L9), le modèle et la fabrique ;
  `source_url` seulement par le `$fillable` du modèle. Aucun test ne les nomme, aucun index forcé ;
  la fabrique, qui remplit les trois premières, sert à `DevDataSeeder` et à un seul test,
  `RebuildVendeurPotentielsTest`
  (`git grep -n -E "FinancialData::factory" -- tests database/seeders` → `DevDataSeeder.php:174`,
  `tests/Feature/RebuildVendeurPotentielsTest.php:63`).
  `git grep -n -E "liquidity_ratio|revenue_trend|profit_trend" -- app resources/js database tests ':!database/audit' | cut -c1-110` ;
  `git grep -n "source_url" -- app/Models/FinancialData.php database/factories/FinancialDataFactory.php database/seeders/DevDataSeeder.php resources/js/components/entreprise-details resources/js/pages/EntrepriseDetails.tsx app/Http/Controllers/Company/CompanyEnrichmentController.php` ;
  `git grep -n -E "liquidity_ratio|revenue_trend|profit_trend|source_url" -- tests` → vide ;
  `git grep -n -i -E "(force|use) index|financial_data_company_id_index" -- app database ':!database/audit' ':!database/migrations'` → vide
  ```
  app/Http/Controllers/Company/CompanyEnrichmentController.php:73 'liquidity_ratio' · :75 'revenue_trend' · :76 'profit_trend'
  app/Models/FinancialData.php:29, 32, 33 ($fillable) · :51, 54, 55 ($casts)
  app/Services/Valuation/Strategies/EmployeeMultipleMethod.php:183: if ($latestFinancial->liquidity_ratio < 1.0) {
  database/factories/FinancialDataFactory.php:40 'liquidity_ratio' · :43 'revenue_trend' · :44 'profit_trend'
  database/migrations/2025_12_07_120000_create_financial_data_table.php:31, 36, 37
  resources/js/components/entreprise-details/FinancialDataCard.tsx:13, 15, 16 (type) · :75-78, 89-92 (badges de tendance)
  resources/js/pages/EntrepriseDetails.tsx:50, 52, 53 (type)
  app/Models/FinancialData.php:35:        'source_url',
  ```

## Q5 — Fraîcheur

- Aucun cron n'écrit la table (Q3) : elle ne change qu'aux imports lancés à la main, ou par les
  boutons Pappers et Infogreffe. Dernière écriture : dev le 2026-05-01 à 11:41:17 UTC, prod le
  2026-08-20 à 11:17:23 UTC (Q6, Q7).
- Les imports ne rattachent que les SIREN déjà dans `companies` (`CLAUDE.md`, § Pièges) : une
  entreprise créée après le dernier import n'a pas de comptes jusqu'au suivant.
- Lecteurs recalculés chaque nuit sur ces données figées : valorisation des cibles (01:00 Paris,
  `--force`), population vendeur (00:45 Paris), score vendeur (00:30 Paris, et `--force` le dimanche
  à 22:00 Paris). Le score Reprise ne l'est pas (00:00 Paris, entreprises sans score seulement, Q4
  L12). `RetardDepotCriterion` mesure l'âge du dernier exercice à la date du jour : sans import, son
  retard croît d'un mois chaque mois (déduit du code, Q4 L10).
- Caches qui contiennent ces données : `opportunities.stats` (1800 s, sans réchauffage, L6) et
  `admin.status.aggregates` (600 s, réchauffé toutes les 4 min, L7). La valorisation est stockée
  dans `company_valuations` (famille D1e). Ni la carte, ni les fiches, ni les listes ne mettent ces
  données en cache : `git grep -n "Cache::remember" -- app/Http/Controllers/CarteController.php`
  ne rend que le compte de la couche Marché (l. 614).

## Q6 — Historique

- 2025-12-11 : seul passage Pappers, de 18:57:01 à 19:10:05 UTC (journaux, Q2). Chacune des
  484 entreprises enrichies l'a été une fois ; leurs journaux de succès comptent 2064 ajouts,
  dirigeants et exercices confondus (`$stats['added']`, Q3 W3). Les 695 dirigeants `pappers`
  existent encore : 1369 lignes de comptes `pappers` ont donc été écrites ce jour-là, dans
  257 entreprises (dev, déduit du code).
  `echo "SELECT COUNT(*) logs, COUNT(DISTINCT company_id) entreprises, SUM(records_added) ajouts FROM enrichment_logs WHERE source_type = 'pappers' AND status = 'success'; SELECT SUM(ajouts), SUM(dirigeants), SUM(ajouts - dirigeants), SUM(ajouts > dirigeants), SUM(nlogs > 1) FROM (SELECT l.company_id, SUM(l.records_added) ajouts, COUNT(*) nlogs, (SELECT COUNT(*) FROM company_officers o WHERE o.company_id = l.company_id AND o.source = 'pappers') dirigeants FROM enrichment_logs l WHERE l.source_type = 'pappers' AND l.status = 'success' GROUP BY l.company_id) t;" | $DB`
  ```
  484	484	2064
  2064	695	1369	257	0
  ```
- Il n'en reste aucune en dev (EN4). En prod, aucune ligne n'est antérieure au 2026-04-24 et aucune
  colonne propre à Pappers n'est renseignée (Q7) ; supposé : aucune ligne `pappers` (EN4 le dira).
  (Corrigé par la prod : vérifié, EN4 ne compte en prod que `datainfogreffe` et `inpi`.)
  Les ids 1 à 1375 manquent en dev : la première ligne
  gardée, id 1376, est la première de l'import INPI du 2026-04-24 à 14:59:47 UTC. Le compteur n'a
  donc pas été remis à zéro : pas de `TRUNCATE`. Les 257 entreprises existent encore, non retirées :
  pas de cascade. Aucun code de l'historique ne supprime ces lignes, hors W3 lui-même sur un nouvel
  enrichissement (aucun). Cause inconnue (supposé : suppression à la main entre le 2025-12-11 et le
  2026-04-24).
  `echo "SELECT source, MIN(id), MAX(id), COUNT(*), MIN(created_at) FROM financial_data GROUP BY source;" | $DB` ;
  `echo "SELECT COUNT(*), SUM(c.id IS NOT NULL), SUM(c.deleted_at IS NOT NULL) FROM (SELECT l.company_id FROM enrichment_logs l WHERE l.source_type = 'pappers' AND l.status = 'success' GROUP BY l.company_id HAVING SUM(l.records_added) > (SELECT COUNT(*) FROM company_officers o WHERE o.company_id = l.company_id AND o.source = 'pappers')) t LEFT JOIN companies c ON c.id = t.company_id;" | $DB` ;
  `git log --all -p --format='=== %h %ad %s' --date=short -G'(FinancialData|financial_data|financialData)' -- app database routes bootstrap config ':!database/audit' ':!*.md' | grep -E "^=== |^[-+].*(truncate|TRUNCATE|->delete\(|DELETE FROM|forceDelete|dropIfExists)" | grep -B1 -E "^[-+]"`
  ```
  inpi	1376	188996	44709	2026-04-24 14:59:47
  datainfogreffe	100833	219780	8131	2026-04-27 14:46:23
  257	257	0
  === 663fb60 2026-04-01 correction des tickets 2
  +            $company->difficultyReasons()->delete();
  +            $company->procedureTimeline()->delete();
  === 6950d49 2026-03-10 ajout de la page mes données
  +            $company->delete();
  === 3c00450 2025-12-11 ajout de pappers
  +            ->delete();
  +            ->delete();
  === 4f5c592 2025-12-07 migration et services
  +        Schema::dropIfExists('financial_data');
  ```
  Lecture : `663fb60` supprime raisons et chronologie, `6950d49` retire une entreprise (suppression
  douce, comptes gardés, Q2), `3c00450` est W3 (dirigeants puis comptes `pappers` de l'entreprise
  enrichie), `4f5c592` le `down()` de la migration.
- 2026-04-24 : création de W1 (`2b69423`), avec les quatre codes de liasse d'aujourd'hui, jamais
  changés depuis ; le 2026-05-01, `4c8d7bf` répare seulement la lecture des fichiers INPI
  tronqués. 2026-04-27 : création de W2 (`855373a`) ; le 2026-08-19, `48687b8` plafonne
  l'effectif écrit dans `companies` par `--update-companies`.
  `git log -p --format='=== %h %ad %s' --date=short -- app/Console/Commands/ImportInpiComptesCommand.php | grep -E "^=== |^[-+].*(CODE_|tronqu)"` ;
  `git log --format='%h %ad %s' --date=iso -- app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php`
  ```
  === 7d3426f 2026-08-14 chore(comments): nettoyage et condensation des commentaires
  === 4c8d7bf 2026-05-01 affichage data fiannciere
  +        // Certains fichiers INPI sont tronqués (téléchargement partiel) et se terminent
  === 2b69423 2026-04-24 featues; ajout des donnees inpi open data, dysplay des nouvelles data
  +    private const CODE_CA           = 'EE'; // Chiffre d'affaires net
  +    private const CODE_RESULTAT     = 'HN'; // Résultat de l'exercice
  +    private const CODE_TOTAL_ACTIF  = 'DL'; // Total bilan (actif)
  +    private const CODE_CAPITAUX     = 'DI'; // Capitaux propres
  (+ les quatre lectures `liasseValue($liasses, self::CODE_…)`)
  48687b8 2026-08-19 18:27:11 +0200 fix(effectifs): le plafond de plausibilite passe du seul affichage au tri et au filtre
  0c48bcd 2026-08-17 15:24:54 +0200 refactor(naf): format canonique pointe + slug stable — le libelle ne circule plus
  7d3426f 2026-08-14 17:20:22 +0200 chore(comments): nettoyage et condensation des commentaires
  855373a 2026-04-27 16:27:01 +0200 features: ajout des commandes pour importer fichier datainforgreffe
  ```
- Passages des imports en dev, lus sur les dates de création (FD2) et sur les horodatages des
  fichiers DataInfogreffe (`$now`, un par fichier, Q3 W2) : W1 le 2026-04-24 (43510 lignes) et le
  2026-04-25 (29) ; W2 le 2026-04-27, cinq fichiers de 14:46:23 à 14:51:39 UTC (8129 lignes
  créées) ; second passage de W1 le 2026-05-01 (1170 lignes créées) ; second passage de W2 le
  2026-05-01, cinq fichiers de 11:36:51 à 11:41:17 UTC, qui réécrit les 8129 lignes
  `datainfogreffe` du 2026-04-27 et en crée 2 (dev).
  FD2 (section « Mesures de prod manquantes ») ;
  `echo "SELECT 'creation' k, created_at t, COUNT(*) FROM financial_data WHERE source = 'datainfogreffe' GROUP BY created_at UNION ALL SELECT 'maj', updated_at, COUNT(*) FROM financial_data WHERE source = 'datainfogreffe' GROUP BY updated_at ORDER BY 1, 2;" | $DB`
  ```
  creation 2026-04-27 14:46:23 3544 · 14:47:37 1159 · 14:48:42 1525 · 14:50:03 1043 · 14:51:39 858
  creation 2026-05-01 11:36:51 1 · 11:38:47 1
  maj 2026-05-01 11:36:51 1696 · 11:37:52 1392 · 11:38:47 1557 · 11:39:55 1776 · 11:41:17 1710
  ```
- Prod : lignes créées jusqu'au 2026-08-20 à 11:17:23 UTC, après la restauration de dev du
  2026-08-17 et après `48687b8`. Supposé : un import W2 a tourné en prod le 2026-08-20 (Q7 : les
  lignes de plus qu'en dev n'ont ni `total_assets` ni `equity`, que seul W1 écrit, mais portent
  108848 effectifs de plus, que seul W2 écrit). FD2 le dira. (Corrigé par la prod : vérifié, FD2
  compte 300197 lignes `datainfogreffe` créées le 2026-08-20, pour 81997 entreprises ; elles
  n'existent pas en dev. Cet import n'a réécrit aucune autre ligne `inpi` (FD1), dernière section.)
- Infogreffe : service, commande et connecteur créés le 2026-03-16 (`6c2dcc7`), dernière
  modification du service le 2026-04-01 (`b4be543`) ; jamais une ligne écrite (Q8 (6)).
  `git log --format='%h %ad %s' --date=short -- app/Services/InfogreffeService.php | sed -n '1p;$p'`
  ```
  b4be543 2026-04-01 correction des tickets
  6c2dcc7 2026-03-16 dernier tickets fait
  ```
- 2026-10-19 : tests qui figent le CA lu dans `EE` et l'écrasement entre sources (`24635ab`,
  `a4247ff`, Q4 L14).
  `git log --format='%h %ad %s' --date=short -- tests/Feature/ImportInpiComptesTest.php tests/Feature/ImportDatainfogreffeTest.php | sed -n '2p;4p'`
  ```
  a4247ff 2026-10-19 test(comptes): figer l'import DataInfogreffe et le partage d'un exercice entre sources (#269)
  24635ab 2026-10-19 test(comptes): figer l'import des comptes annuels INPI (#268)
  ```

## Q7 — Mesures de prod

- Prod, relevé du 2026-10-20 : 353037 lignes, 70.19 Mo ; renseignés : `fiscal_year` et
  `fiscal_year_end` 353037, `revenue` 327737, `profit` 338672, `employees` 115686,
  `total_assets` 45303, `equity` 44928 ; à 0 : `gross_profit`, `gross_result`, `ebitda`,
  `total_liabilities`, les quatre ratios, les deux tendances, `source_url`. `fiscal_year_end` du
  2012-03-31 au 2025-12-31 ; `created_at` du 2026-04-24 14:59:47 au 2026-08-20 11:17:23 UTC,
  `updated_at` du 2026-04-24 15:07:44 au 2026-08-20 11:17:23 UTC.
  `grep -E '^financial_data\s' $P`
  ```
  financial_data	{"lignes":353037,"taille_mo":70.19,"colonnes":{…"fiscal_year":353037,"fiscal_year_end":353037,"revenue":327737,
  "gross_profit":0,"gross_result":0,"ebitda":0,"profit":338672,"total_assets":45303,"total_liabilities":0,"equity":44928,"employees":115686,
  "debt_ratio":0,"liquidity_ratio":0,"profitability_ratio":0,"solvency_ratio":0,"revenue_trend":0,"profit_trend":0,"source":353037,"source_url":0,…},
  "dates":{"fiscal_year_end":["2012-03-31","2025-12-31"],"created_at":["2026-04-24 14:59:47","2026-08-20 11:17:23"],"updated_at":["2026-04-24 15:07:44","2026-08-20 11:17:23"]}}
  ```
- Dev, même lecture le 2026-10-22 : 52840 lignes ; `total_assets` 45303 et `equity` 44928, comme
  la prod ; mêmes extrêmes de `fiscal_year_end` ; même première création et même première mise à
  jour. Supposé : les lignes de W1 sont les mêmes dans les deux bases (la dev vient de la prod,
  restaurée le 2026-08-17). La prod a 300197 lignes de plus, 276670 CA, 299461 résultats et
  108848 effectifs de plus, aucun total d'actif ni capitaux de plus (Q6). (Corrigé par la prod :
  les comptes `inpi` de prod égalent ceux de dev colonne par colonne, EN4 et FD1 ; l'identité ligne
  à ligne reste supposée. Les 300197 lignes de plus sont l'import DataInfogreffe du 2026-08-20, FD2.)
  `echo "SELECT COUNT(*), SUM(revenue IS NOT NULL), SUM(profit IS NOT NULL), SUM(total_assets IS NOT NULL), SUM(equity IS NOT NULL), SUM(employees IS NOT NULL), MIN(fiscal_year_end), MAX(fiscal_year_end), MIN(created_at), MIN(updated_at) FROM financial_data;" | $DB`
  ```
  52840	51067	39211	45303	44928	6838	2012-03-31	2025-12-31	2026-04-24 14:59:47	2026-04-24 15:07:44
  ```
- Dev, par source et doublons (EN4, EN5, 2026-10-22 14:51 UTC) : `inpi` 44709 lignes pour
  11465 entreprises, `datainfogreffe` 8131 pour 3944 ; 78 exercices portés par les deux sources,
  1422 entreprises qui ont les deux, 521 exercices `(entreprise, année)` à plusieurs lignes. Prod :
  non mesuré (EN4, EN5 pas encore lancées). (Corrigé par la prod : EN4 compte 308328 lignes
  `datainfogreffe` pour 85941 entreprises et 44709 `inpi` pour 11465 ; EN5, 78 exercices et 1422
  entreprises à deux sources, comme en dev, et 1376 exercices à plusieurs lignes ; dernière section.)
  `sed -n 11,15p $C`
  ```
  mesure	source	lignes	entreprises	sans_exercice	sans_fin_exercice	exercice_min	exercice_max	sans_ca	sans_total_actif	sans_capitaux	sans_resultat	premiere_creation	derniere_maj
  EN4	datainfogreffe	8131	3944	0	0	2018	2024	578	7513	7516	23	2026-04-27 14:46:23	2026-05-01 11:41:17
  EN4	inpi	44709	11465	0	0	2012	2025	1195	24	396	13606	2026-04-24 14:59:47	2026-05-01 11:41:17
  mesure	exercices_multi_sources	entreprises_multi_sources	exercices_en_double
  EN5	78	1422	521
  ```
- D2 (#193) compte, le 2026-09-28, 43514 lignes `inpi` au faux CA pour 11324 sociétés, sans dire
  sur quelle base ; la dev en a 44709 pour 11465, dont 28829 non réécrites (Q8 (1)). Écart non
  expliqué ; FD1 donnera le chiffre de prod. (Corrigé par la prod : écart expliqué. 43514 est le
  nombre de lignes `inpi` qui ont un CA, 44709 moins 1195 sans CA, en prod comme en dev (EN4),
  dans 11324 entreprises (dev). D2 compte donc aussi les 14697 lignes `inpi` qui portent le CA de
  DataInfogreffe ; le CA du code `EE` est sur 28817 lignes, en prod comme en dev (FD1) ; dernière
  section.)
  `grep -n -o "[0-9  ]* lignes \`financial_data\`" BACKLOG.md` ;
  `grep -n -o "lignes \`financial_data\` (source \`inpi\`, [0-9  ]* sociétés)" BACKLOG.md`
  ```
  104: 43 514 lignes `financial_data`
  104:lignes `financial_data` (source `inpi`, 11 324 sociétés)
  ```
- Dev, couverture des cibles : 10568 des 44822 cibles ont une ligne, 10446 un CA (23 %), contre
  « couverture 30,6 % des reprises » écrit dans `CarteController` (dev, 2026-10-22). (Corrigé par
  la prod : 12689 des 48506 cibles ont une ligne, 12499 un CA, soit 26 %, FD3.)
  `echo "SELECT COUNT(*), SUM(EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id AND f.revenue IS NOT NULL)), SUM(EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id)) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL;" | $DB` ;
  `git grep -n "30,6 %" -- app`
  ```
  44822	10446	10568
  app/Http/Controllers/CarteController.php:1357:     * Source : `financial_data` (INPI + DataInfogreffe), couverture 30,6 % des reprises et
  ```

## Q8 — Fiabilité

- (1) Montants INPI rangés dans les mauvaises colonnes. Cause : codes de liasse de W1 (Q2, D2
  #193). Les 28829 lignes `inpi` dont la dernière écriture vient d'INPI, et non d'un fichier
  DataInfogreffe (dites plus bas « non réécrites »), portent le total du passif en `revenue`, les
  capitaux propres en `total_assets`, le résultat en `equity` (dev, 2026-10-22).
  Signature : `revenue` (`EE`) ≥ `total_assets` (`DL`) sur 28799 des 28800 lignes qui ont les deux ;
  `equity` (`DI`) = `profit` (`HN`, résultat) sur 15078 des 15246. Contre-épreuve sur les 15880
  lignes `inpi` réécrites par DataInfogreffe : leur `equity` (`DI`, INPI) égale le résultat de
  DataInfogreffe dans 15037 cas sur 15737, donc `DI` est bien le résultat. Écart A/B tranché : B
  attribuait ces décalages à « toute ligne `inpi` » ; ils ne valent que pour les 28829 lignes non
  réécrites. Prod : non mesuré (FD1). (Corrigé par la prod : mêmes comptes en prod, FD1 : 28829
  lignes non réécrites, 28799 sur 28800, 15078 sur 15246, contre-épreuve 15037 sur 15737.)
  FD1 (section « Mesures de prod manquantes »), dev, 17:22 UTC
  ```
  source  derniere_ecriture_dig  lignes  avec_effectif  avec_bilan_inpi  sans_ca  capitaux_et_resultat  capitaux_egal_resultat  ca_et_total_actif  ca_sup_ou_egal_total_actif
  datainfogreffe  1  8131   2130  618    578   615    606    513    435
  inpi            0  28829  0     28812  12    15246  15078  28800  28799
  inpi            1  15880  4708  15876  1183  15737  15037  14692  12334
  ```
- (2) Lignes qui mêlent deux sources sous une seule étiquette. Cause : `upsert` sur une clé que
  MySQL ignore, l'index unique `(company_id, fiscal_year_end)` décidant (Q2) ; W2 met à jour
  `revenue`, `profit` et `employees`, W1 `revenue`, `profit`, `total_assets` et `equity`. Dev :
  15880 lignes `inpi` ont pour dernière écriture un fichier DataInfogreffe ; elles portent le CA, le
  résultat et l'effectif de DataInfogreffe, avec le total d'actif et les capitaux d'INPI. Parmi
  elles, 4708 ont un effectif, et 1183 n'ont plus de CA : un CA vide du CSV a écrit `NULL` par-dessus
  (12 lignes `inpi` non réécrites sur 28829 sont sans CA). En sens inverse, 618 lignes
  `datainfogreffe` portent un total d'actif ou des capitaux INPI, écrits par le second passage de W1.
  Aucune ligne `inpi` hors de ces 15880 n'a d'effectif. La « source » affichée (L3, L5) est fausse
  pour une partie des montants de ces 16498 lignes. Écart A/B tranché : 15880 lignes `inpi` portent
  des chiffres DataInfogreffe (A, par la fenêtre de 11:36 à 11:42 UTC ; toutes y sont) ; les 4708
  de B sont celles d'entre elles qui ont un effectif, seul signe visible sans les horodatages ;
  les 618 lignes en sens inverse (B) sont confirmées. Prod : non mesuré (FD1). (Corrigé par la
  prod : mêmes comptes en prod, FD1 : 15880 lignes `inpi` réécrites, dont 4708 avec un effectif et
  1183 sans CA, et 618 lignes `datainfogreffe` au bilan INPI ; l'import du 2026-08-20 n'a réécrit
  aucune autre ligne `inpi`.)
  `echo "SELECT f.source, (h.t IS NOT NULL) AS derniere_ecriture_dig, COUNT(*), SUM(f.employees IS NOT NULL), SUM(f.total_assets IS NOT NULL OR f.equity IS NOT NULL), SUM(f.revenue IS NULL), SUM(f.updated_at BETWEEN '2026-05-01 11:36:00' AND '2026-05-01 11:42:00') AS fenetre_A FROM financial_data f LEFT JOIN (SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe' UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe') h ON h.t = f.updated_at GROUP BY f.source, derniere_ecriture_dig ORDER BY 1, 2;" | $DB` (17:34 UTC)
  ```
  datainfogreffe	1	8131	2130	618	578	8131
  inpi	0	28829	0	28812	12	0
  inpi	1	15880	4708	15876	1183	15880
  ```
- (3) Deux lignes pour une même année. Dev : 521 couples `(entreprise, fiscal_year)` ont deux
  lignes (441 seulement `inpi`, 78 `inpi` et `datainfogreffe`, 2 seulement `datainfogreffe`), dont
  419 de cibles et 56 sur le dernier exercice de l'entreprise. Leurs dates de clôture diffèrent de 1
  à 335 jours : deux exercices clos la même année civile (supposé : changement de date de clôture).
  (Corrigé par la prod : 1376 en prod, EN5 ; 78 mêlent les deux sources, comme en dev ; les 855 de
  plus sont des lignes `datainfogreffe` seules, déduit : les lignes `inpi` n'ont pas changé, FD1.)
  `fiscal_year` vaut partout l'année de `fiscal_year_end`. Les lecteurs par `fiscal_year` (L2, L3,
  L4, L5, L10) en gardent une selon l'ordre de lecture (L2, L4) ou les affichent toutes deux sous la
  même année (L3, L5) ; ceux par `fiscal_year_end` (L1, L9) les distinguent. Cause : aucune règle ne
  ramène un exercice à une ligne par année.
  `echo "SELECT source, COUNT(*), SUM(YEAR(fiscal_year_end) <> fiscal_year) FROM financial_data GROUP BY source; SELECT sources, COUNT(*), SUM(n), MIN(ecart_jours), MAX(ecart_jours), SUM(cible), SUM(dernier) FROM (SELECT f.company_id, f.fiscal_year, COUNT(*) n, GROUP_CONCAT(DISTINCT f.source ORDER BY f.source) sources, DATEDIFF(MAX(f.fiscal_year_end), MIN(f.fiscal_year_end)) ecart_jours, MAX(c.is_target = 1 AND c.deleted_at IS NULL) cible, f.fiscal_year = (SELECT MAX(f3.fiscal_year) FROM financial_data f3 WHERE f3.company_id = f.company_id) dernier FROM financial_data f JOIN companies c ON c.id = f.company_id GROUP BY f.company_id, f.fiscal_year HAVING COUNT(*) > 1) t GROUP BY sources ORDER BY 2 DESC;" | $DB`
  ```
  inpi	44709	0
  datainfogreffe	8131	0
  inpi	441	884	1	335	363	37
  datainfogreffe,inpi	78	156	1	335	54	17
  datainfogreffe	2	4	303	306	2	2
  ```
- (4) Colonnes jamais remplies : `gross_profit`, `gross_result`, `ebitda`, `total_liabilities`, les
  quatre ratios, les deux tendances et `source_url`, à 0 sur 353037 lignes en prod et sur 52840 en
  dev (Q3, Q7). Cause : seul Pappers les écrit (W3), et aucune ligne `pappers` n'existe (5) ;
  `liquidity_ratio`, les tendances et `source_url` n'ont aucun écrivain, Pappers compris.
- (5) Les 1369 lignes de comptes Pappers du 2025-12-11 ont disparu (Q6). Cause inconnue.
- (6) Infogreffe n'écrit jamais : dev, 1427 journaux `infogreffe`, tous en échec : 1000 « cURL
  error 7 » (hôte `data.infogreffe.fr` injoignable) le 2026-04-10, 3 autres les 2026-06-07,
  2026-06-30 et 2026-08-12 ; puis, le 2026-09-25, 343 « API error: 404 » et 81 « cURL error 7 ».
  Aucune ligne `infogreffe`. Cause : l'API v1 `data.infogreffe.fr` interrogée par le connecteur ne
  répond plus (D2). Écart A/B : sans désaccord, détail complété. (Corrigé par la prod : 1003
  échecs `infogreffe` en prod, 1000 en avril, 2 en juin, 1 en août 2026, aucun en septembre (EN7 du
  2026-10-24) ; les 424 appels du 2026-09-25, que cite D2, n'ont eu lieu qu'en dev ; dernière section.)
  `echo "SELECT status, IF(error_message LIKE 'cURL error 7%', 'cURL error 7', LEFT(error_message, 20)) motif, DATE(created_at) jour, COUNT(*) FROM enrichment_logs WHERE source_type = 'infogreffe' GROUP BY status, motif, jour ORDER BY jour, motif; SELECT COUNT(*), SUM(status = 'failed') FROM enrichment_logs WHERE source_type = 'infogreffe'; SELECT COUNT(*) FROM financial_data WHERE source = 'infogreffe';" | $DB` ;
  `grep -n "return '" app/Http/Integrations/Infogreffe/InfogreffeConnector.php app/Http/Integrations/Infogreffe/Requests/GetComptesAnnuelsRequest.php`
  ```
  failed	cURL error 7	2026-04-10	1000
  failed	cURL error 7	2026-06-07	1
  failed	cURL error 7	2026-06-30	1
  failed	cURL error 7	2026-08-12	1
  failed	API error: 404	2026-09-25	343
  failed	cURL error 7	2026-09-25	81
  1427	1427
  0
  app/Http/Integrations/Infogreffe/InfogreffeConnector.php:20:        return 'https://data.infogreffe.fr';
  app/Http/Integrations/Infogreffe/Requests/GetComptesAnnuelsRequest.php:23:        return '/api/records/1.0/search/';
  ```
- (7) Données figées à la date du dernier import : dev le 2026-05-01, prod le 2026-08-20 ; aucun
  cron (Q5).
- (8) « Dernier CA » des vendeurs : `MAX(revenue)` de tous les exercices (L11, D2), total du passif
  INPI compris. Dev : 24 sociétés de détention sans effectif de la population vendeur ne sont pas
  marquées patrimoniales parce que leur seul CA positif vient d'une ligne `inpi` non réécrite
  (dev, 2026-10-22 ; forme juridique prise sur toutes les annonces du SIREN, approximation de la
  fenêtre du rebuild ; leur vrai CA n'est pas connu, l'effet est donc un maximum).
  `echo "SELECT COUNT(*), SUM(ca.dernier_ca > 0 AND COALESCE(ca.ca_hors_ee, 0) = 0), SUM(ca.dernier_ca > 0 AND COALESCE(ca.ca_hors_ee, 0) = 0 AND (LEFT(v.code_naf, 5) IN ('64.20', '66.30') OR LEFT(v.code_naf, 4) IN ('6420', '6630') OR (SELECT MAX(b.forme_juridique) FROM bodacc_scan b WHERE b.siren = v.siren) IN ('6521', '6534', '6536', '6539', '6540', '6541', '6542', '6599'))) FROM vendeur_potentiels v JOIN (SELECT f.company_id, MAX(f.revenue) AS dernier_ca, MAX(IF(f.source = 'inpi' AND h.t IS NULL, NULL, f.revenue)) AS ca_hors_ee FROM financial_data f LEFT JOIN (SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe' UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe') h ON h.t = f.updated_at GROUP BY f.company_id) ca ON ca.company_id = v.company_id WHERE v.is_patrimonial = 0 AND COALESCE(v.effectifs, 0) = 0;" | $DB`
  ```
  426	158	24
  ```
- (9) Libellés « Pappers » sur des comptes INPI ou DataInfogreffe : pastille « Pappers », filtre
  « Données financières (Pappers) », colonne « Données Pappers » de l'export Opportunités, tuile
  Admin « Données financières (Pappers) » (L6, L7). La seule mesure réservée à Pappers, la tuile
  « Données Pappers » du bandeau, vaut toujours 0 (aucune ligne `pappers`, L6).
- (10) Unités des ratios Pappers (latent, aucune ligne `pappers`) : W3 les écrit en pourcentage
  (× 100), `EmployeeMultipleMethod` compare `debt_ratio` à 0.7 et `PatrimonialMethod` le multiplie
  par 100 pour l'afficher ; un ratio au-delà de 999.99 fait échouer l'enrichissement (Q2).
  `sed -n 135p app/Services/Valuation/Strategies/PatrimonialMethod.php`
  ```
  'ratio_endettement' => isset($latestFinancial->debt_ratio) ? round($latestFinancial->debt_ratio * 100, 1) . '%' : 'N/A',
  ```
- (11) `liquidity_ratio` n'a jamais de valeur (4) ; en PHP, `null < 1.0` vaut vrai : le malus
  « liquidité faible » (−5 %) de `EmployeeMultipleMethod` frappe toute entreprise qui a une ligne
  de comptes. Dev : 6697 valorisations de cibles par les effectifs ont des comptes (dev, 2026-10-22).
  (Corrigé par la prod : 8304 valorisations de cibles en prod, refaites chaque nuit, et 1267 de
  non-cibles, figées depuis le 2026-06-01 au plus tard, VA1, section « relecture ».)
  `docker compose exec -T app php -r 'var_dump(null < 1.0, null > 0.7, null > 0);'` ;
  `echo "SELECT SUM(f.id IS NOT NULL AND c.effectifs > 0 AND JSON_CONTAINS(v.methods_used, '\"Multiples d''effectifs\"')) FROM companies c JOIN company_valuations v ON v.company_id = c.id LEFT JOIN financial_data f ON f.id = (SELECT f2.id FROM financial_data f2 WHERE f2.company_id = c.id ORDER BY f2.fiscal_year_end DESC LIMIT 1) WHERE c.is_target = 1 AND c.deleted_at IS NULL;" | $DB`
  ```
  bool(true)
  bool(false)
  bool(false)
  6697
  ```

## Q9 — Conséquences

- Valorisation des cibles (L9). Dev, 2026-10-22 : 5676 cibles sont valorisées par un multiple de
  leur « CA » INPI, qui est le total du passif (Q8 (1)) ; 5790 cibles ont ce montant pour dernier
  exercice, 5676 dans les bornes de la méthode, et toutes ont « Multiples de chiffre d'affaires »
  parmi leurs méthodes. L'explication stockée affiche ce montant comme « Chiffre d'affaires ».
  La méthode patrimoniale ne s'applique jamais : aucune valorisation de dev ne la cite. Le malus
  de liquidité frappe 6697 valorisations (Q8 (11) ; corrigé par la prod : 8304 de cibles et 1267 de
  non-cibles, VA1). Écart A/B tranché : 5676 cibles (A), par la
  règle du code (dernier exercice par `fiscal_year_end`). Les 9474 valorisations de B comptent les
  entreprises dont toutes les lignes sont étiquetées `inpi` : 1872 ne sont pas des cibles
  (valorisations anciennes, que le cron des cibles ne recalcule pas), et pour 2814 le dernier
  exercice a été réécrit par DataInfogreffe. Prod : non mesuré (FD3). (Corrigé par la prod :
  mêmes 5790 et 5676 cibles en prod, toutes valorisées par un multiple de ce montant, sur 48506
  cibles dont 12689 ont des comptes, FD3.)
  FD3 (section « Mesures de prod manquantes »), dev, 17:22 UTC ;
  `echo "SELECT methods_used, COUNT(*) FROM company_valuations GROUP BY methods_used ORDER BY 2 DESC;" | $DB` ;
  `echo "WITH dig AS (SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe' UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe'), seul_inpi AS (SELECT company_id FROM financial_data GROUP BY company_id HAVING SUM(source <> 'inpi') = 0), dernier AS (SELECT f.company_id, (dig.t IS NOT NULL) AS reecrit FROM financial_data f JOIN (SELECT company_id, MAX(fiscal_year_end) AS fin FROM financial_data GROUP BY company_id) m ON m.company_id = f.company_id AND m.fin = f.fiscal_year_end LEFT JOIN dig ON dig.t = f.updated_at) SELECT COUNT(*), SUM(c.is_target = 1 AND c.deleted_at IS NULL), SUM(d.reecrit = 1) FROM company_valuations v JOIN seul_inpi s ON s.company_id = v.company_id JOIN companies c ON c.id = v.company_id JOIN dernier d ON d.company_id = v.company_id WHERE JSON_CONTAINS(v.methods_used, '\"Multiples de chiffre d''affaires\"');" | $DB`
  ```
  cibles 44822 · avec_comptes 10568 · avec_ca_carte 10446 · ca_carte_inpi_ee 5833 · ca_carte_inpi_ee_selon_ordre 21
  dernier_exercice_inpi_ee 5790 · dans_bornes 5676 · dont_valorisees_par_multiple_de_ca 5676
  ["Multiples d'effectifs"]	16665
  ["Multiples de chiffre d'affaires", "Multiples d'effectifs"]	7372
  ["Multiples de chiffre d'affaires"]	5444
  9474	7602	2814
  ```
- Affichages faux. Carte d'accueil et son export (L2) : le « CA » de 5833 cibles est le total du
  passif INPI, et de 21 autres selon l'ordre de lecture (dev, FD3 ; corrigé par la prod : mêmes
  5833 et 21 en prod, sur 12499 cibles qui ont un CA, FD3). Fiche entreprise (L1) :
  « Chiffre d'affaires » au total du passif sur les lignes `inpi` non réécrites. Fiche cession
  (L3) : « Chiffre d'affaires » au total du passif, « Total bilan » aux capitaux propres, « Capitaux
  propres » au résultat, et « source : inpi » sur des lignes qui portent le CA de DataInfogreffe ;
  une même année peut y figurer deux fois. Liste et export Cessions (L4), historique de la fiche
  vendeur (L5) : même CA, même source. Pages Opportunités et Admin : libellés « Pappers » sur des
  comptes INPI ou DataInfogreffe (Q8 (9)).
- Population vendeur (L11) : 24 sociétés de détention restent dans la population faute d'être
  marquées patrimoniales (dev, Q8 (8)). Score vendeur (L10) : retard de dépôt qui croît sans
  import (Q5).
- Fiche entreprise : le bouton « Pappers » porte une coche verte dès qu'il existe une ligne de
  comptes ou un dirigeant, de toute source (L1) ; aucune donnée Pappers n'existe (Q8 (5)).
- Fiche vendeur : le bouton « Infogreffe » échoue (Q8 (6)) ; dernier essai en prod en août 2026,
  en échec, l'échec de tout appel se déduisant de l'adresse qui ne répond plus (dev : 424 échecs le
  2026-09-25). (Corrigé après la relecture : « à chaque clic » dépassait la mesure.)

## Mesures de prod manquantes

Toutes regroupées le 2026-10-22 dans `database/audit/complement-entreprises.sql`, lancée en prod
en une fois (sortie : `database/audit/complement-entreprises-prod.txt`).

Le relevé du 2026-10-20 et EN4, EN5 de `complement-entreprises.sql` (pas encore lancées en prod ;
corrigé par la prod : lancées le 2026-10-24 avec FD1 à FD3, section suivante) donnent le volume,
la couverture et les lignes par source. Il manque, pour la fiche : le nombre de
lignes au faux CA et de lignes mêlées en prod, que les horodatages des fichiers DataInfogreffe
départagent (FD1) ; les dates des imports de prod, dont celui du 2026-08-20, supposé W2 (FD2) ; les
cibles exposées au faux CA sur la carte et dans la valorisation (FD3). Aucune valeur de texte des
données ne sort : comptes, dates, `source` (valeurs fixées par l'application). Testée sur dev le
2026-10-22 à 17:22 UTC : 0,9 s pour les trois mesures (52840 lignes, 44822 cibles). En prod, la table
fait 353037 lignes et 70 Mo : FD1 la lit deux fois, FD2 une fois, FD3 quatre fois, plus les cibles
et leurs valorisations ; aucune écriture. Aucun cron n'écrit la table ; la lancer, comme
`complement-entreprises.sql`, un jour de semaine autre que le lundi, entre 09:00 et 10:45 Paris.

```sql
SET SESSION TRANSACTION READ ONLY;

-- FD1 Par source : lignes dont la dernière écriture est un fichier DataInfogreffe (updated_at égal à
-- l'horodatage d'un fichier, `$now` unique par fichier, lu sur les lignes datainfogreffe), et
-- signature des codes de liasse INPI (equity = profit ; revenue >= total_assets).
SELECT 'FD1' AS mesure, f.source, (h.t IS NOT NULL) AS derniere_ecriture_dig,
       COUNT(*) AS lignes,
       SUM(f.employees IS NOT NULL) AS avec_effectif,
       SUM(f.total_assets IS NOT NULL OR f.equity IS NOT NULL) AS avec_bilan_inpi,
       SUM(f.revenue IS NULL) AS sans_ca,
       SUM(f.equity IS NOT NULL AND f.profit IS NOT NULL) AS capitaux_et_resultat,
       SUM(f.equity = f.profit) AS capitaux_egal_resultat,
       SUM(f.revenue IS NOT NULL AND f.total_assets IS NOT NULL) AS ca_et_total_actif,
       SUM(f.revenue >= f.total_assets) AS ca_sup_ou_egal_total_actif
FROM financial_data f
LEFT JOIN (SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe'
           UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe') h
       ON h.t = f.updated_at
GROUP BY f.source, derniere_ecriture_dig
ORDER BY f.source, derniere_ecriture_dig;

-- FD2 Jours d'import : lignes et entreprises par source et jour de création (UTC).
SELECT 'FD2' AS mesure, source, DATE(created_at) AS jour, COUNT(*) AS lignes,
       COUNT(DISTINCT company_id) AS entreprises
FROM financial_data
GROUP BY source, jour
ORDER BY jour, source;

-- FD3 Cibles exposées au CA INPI (code EE : ligne inpi dont la dernière écriture n'est pas un fichier DataInfogreffe) :
-- CA de la carte et des listes (plus grand fiscal_year au CA renseigné) ; dernier exercice des
-- valorisations (plus grande fiscal_year_end) et méthode « Multiples de chiffre d'affaires ».
WITH dig AS (
    SELECT DISTINCT created_at AS t FROM financial_data WHERE source = 'datainfogreffe'
    UNION SELECT DISTINCT updated_at FROM financial_data WHERE source = 'datainfogreffe'
), fe AS (
    SELECT f.id, f.company_id, f.fiscal_year, f.fiscal_year_end, f.revenue,
           (f.source = 'inpi' AND dig.t IS NULL) AS ee
    FROM financial_data f LEFT JOIN dig ON dig.t = f.updated_at
), carte AS (
    SELECT fe.company_id, COUNT(*) AS lignes, SUM(fe.ee) AS lignes_ee
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year) AS an FROM financial_data
          WHERE revenue IS NOT NULL GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.an = fe.fiscal_year
    WHERE fe.revenue IS NOT NULL
    GROUP BY fe.company_id
), dernier AS (
    SELECT fe.company_id, fe.ee, fe.revenue
    FROM fe
    JOIN (SELECT company_id, MAX(fiscal_year_end) AS fin FROM financial_data GROUP BY company_id) m
      ON m.company_id = fe.company_id AND m.fin = fe.fiscal_year_end
)
SELECT 'FD3' AS mesure, COUNT(*) AS cibles,
       SUM(d.company_id IS NOT NULL) AS avec_comptes,
       SUM(k.company_id IS NOT NULL) AS avec_ca_carte,
       SUM(k.lignes_ee = k.lignes) AS ca_carte_inpi_ee,
       SUM(k.lignes_ee > 0 AND k.lignes_ee < k.lignes) AS ca_carte_inpi_ee_selon_ordre,
       SUM(d.ee = 1) AS dernier_exercice_inpi_ee,
       SUM(d.ee = 1 AND d.revenue BETWEEN 10000 AND 1000000000) AS dernier_exercice_inpi_ee_dans_bornes,
       SUM(d.ee = 1 AND d.revenue BETWEEN 10000 AND 1000000000
           AND JSON_CONTAINS(v.methods_used, '"Multiples de chiffre d''affaires"')) AS dont_valorisees_par_multiple_de_ca
FROM companies c
LEFT JOIN carte k ON k.company_id = c.id
LEFT JOIN dernier d ON d.company_id = c.id
LEFT JOIN company_valuations v ON v.company_id = c.id
WHERE c.is_target = 1 AND c.deleted_at IS NULL;
```

Sortie de dev, 2026-10-22 à 17:22 UTC :

```
mesure	source	derniere_ecriture_dig	lignes	avec_effectif	avec_bilan_inpi	sans_ca	capitaux_et_resultat	capitaux_egal_resultat	ca_et_total_actif	ca_sup_ou_egal_total_actif
FD1	datainfogreffe	1	8131	2130	618	578	615	606	513	435
FD1	inpi	0	28829	0	28812	12	15246	15078	28800	28799
FD1	inpi	1	15880	4708	15876	1183	15737	15037	14692	12334
mesure	source	jour	lignes	entreprises
FD2	inpi	2026-04-24	43510	11284
FD2	inpi	2026-04-25	29	6
FD2	datainfogreffe	2026-04-27	8129	3942
FD2	datainfogreffe	2026-05-01	2	2
FD2	inpi	2026-05-01	1170	1007
mesure	cibles	avec_comptes	avec_ca_carte	ca_carte_inpi_ee	ca_carte_inpi_ee_selon_ordre	dernier_exercice_inpi_ee	dernier_exercice_inpi_ee_dans_bornes	dont_valorisees_par_multiple_de_ca
FD3	44822	10568	10446	5833	21	5790	5676	5676
```

## Mesures de production du 2026-10-24

Requête `database/audit/complement-entreprises.sql` (EN4, EN5, et FD1 à FD3 repris tels quels de la
section précédente), lancée en prod le 2026-10-24 de 11:52:55 à 11:54:47 Paris, en lecture seule,
avec l'accord de l'utilisateur ; sortie versionnée `database/audit/complement-entreprises-prod.txt`
(`$PC`, commit `4f14114`). Les dates de la table sont en UTC. Chaque fait de plus haut que la prod
change porte la mention « (Corrigé par la prod : …) ».

- EN4, lignes par source. Prod : `datainfogreffe` 308328 lignes pour 85941 entreprises, `inpi`
  44709 pour 11465 ; aucune autre source. Lecture : aucune ligne `pappers` ni `infogreffe` en prod
  non plus (Q6, Q8 (4), (6)). Les lignes `inpi` ont, colonne par colonne, les comptes de dev
  (lignes, entreprises, exercices, CA, total d'actif, capitaux et résultat vides, première
  création) ; leur dernière mise à jour, le 2026-08-20 à 11:17:23 UTC, dit qu'au moins une a été
  réécrite par l'import DataInfogreffe de ce jour-là, sans changer les comptes de FD1. Les lignes
  `inpi` qui ont un CA sont 44709 moins 1195, soit 43514, dans 11324 entreprises en dev : c'est le
  compte de D2 (#193), qui y range à tort les 14697 lignes au CA de DataInfogreffe (Q7, FD1).
  `datainfogreffe` : 24105 lignes sans CA (7.8 %), 759 sans résultat, 618 seulement avec un total
  d'actif ou des capitaux (ceux d'INPI, Q8 (2)).
  `sed -n 12,14p $PC` ;
  `echo "SELECT COUNT(*), COUNT(DISTINCT company_id) FROM financial_data WHERE source = 'inpi' AND revenue IS NOT NULL;" | $DB` (dev, 2026-10-24 09:58 UTC)
  ```
  mesure	source	lignes	entreprises	sans_exercice	sans_fin_exercice	exercice_min	exercice_max	sans_ca	sans_total_actif	sans_capitaux	sans_resultat	premiere_creation	derniere_maj
  EN4	datainfogreffe	308328	85941	0	0	2018	2024	24105	307710	307713	759	2026-04-27 14:46:23	2026-08-20 11:17:23
  EN4	inpi	44709	11465	0	0	2012	2025	1195	24	396	13606	2026-04-24 14:59:47	2026-08-20 11:17:23
  43514	11324
  ```
- EN5, exercices partagés et en double. Prod : 78 exercices et 1422 entreprises à deux sources,
  comme en dev ; 1376 exercices `(entreprise, année)` à plusieurs lignes (dev : 521). Lecture :
  l'import du 2026-08-20 n'a créé aucun exercice partagé avec INPI. Les lignes `inpi` n'ayant pas
  changé (FD1), les 441 doublons `inpi` seuls et les 78 mêlés restent ; les 857 autres sont des
  doublons de lignes `datainfogreffe` seules (dev : 2), déduit. Ils touchent les lecteurs par année
  (Q8 (3)).
  `sed -n 15,16p $PC`
  ```
  mesure	exercices_multi_sources	entreprises_multi_sources	exercices_en_double
  EN5	78	1422	1376
  ```
- FD1, dernière écriture et signature des codes de liasse. Prod : les trois lignes `inpi` et la
  ligne `datainfogreffe` du bilan INPI ont les comptes de dev, à l'unité. Lecture : en prod aussi,
  28829 lignes `inpi` non réécrites portent le total du passif en CA (28817 avec un CA), les
  capitaux propres en total d'actif et le résultat en capitaux (28799 sur 28800 ; 15078 sur 15246) ;
  15880 lignes `inpi` portent CA, résultat et effectif de DataInfogreffe (1183 sans CA), 618 lignes
  `datainfogreffe` un bilan INPI. Les 308328 lignes `datainfogreffe` ont toutes un fichier
  DataInfogreffe pour dernière écriture ; 110978 ont un effectif. Q8 (1) et (2) valent pour la prod.
  `grep -E '^FD1\s' $PC`
  ```
  FD1	datainfogreffe	1	308328	110978	618	24105	615	606	513	435
  FD1	inpi	0	28829	0	28812	12	15246	15078	28800	28799
  FD1	inpi	1	15880	4708	15876	1183	15737	15037	14692	12334
  ```
- FD2, jours d'import. Prod : les cinq passages de dev, du 2026-04-24 au 2026-05-01, aux mêmes
  comptes, puis un import DataInfogreffe le 2026-08-20 : 300197 lignes pour 81997 entreprises.
  Lecture : le supposé de Q6 est vérifié. Ces 81997 entreprises n'avaient aucune ligne
  `datainfogreffe` (3944 + 81997 = 85941, EN4), et aucune ligne `inpi` du même exercice (EN5 : 78
  inchangé). Aucun import depuis : en prod, les comptes sont figés au 2026-08-20 (Q8 (7)).
  `grep -E '^FD2\s' $PC`
  ```
  FD2	inpi	2026-04-24	43510	11284
  FD2	inpi	2026-04-25	29	6
  FD2	datainfogreffe	2026-04-27	8129	3942
  FD2	datainfogreffe	2026-05-01	2	2
  FD2	inpi	2026-05-01	1170	1007
  FD2	datainfogreffe	2026-08-20	300197	81997
  ```
- FD3, cibles exposées au CA INPI faux. Prod : 48506 cibles, dont 12689 avec des comptes et 12499
  avec un CA sur la carte. Pour 5833 d'entre elles (47 %), la carte affiche le total du passif INPI
  comme CA, et pour 21 autres selon l'ordre de lecture ; 5790 ont ce montant pour dernier exercice,
  5676 dans les bornes de la méthode CA, toutes valorisées par un multiple de ce montant. Lecture :
  les comptes d'exposition sont ceux de dev, les lignes `inpi` étant les mêmes ; l'import du
  2026-08-20 n'en a corrigé aucun (FD1). Les 12689 cibles avec comptes (dev : 10568) mêlent cet
  import et les cibles propres à la prod, que la mesure ne sépare pas (Q9).
  `grep -E '^FD3\s' $PC`
  ```
  FD3	48506	12689	12499	5833	21	5790	5676	5676
  ```
- EN7, journal d'enrichissement (mesure de `enrichment_logs`), pour Q8 (6) : en prod, 1003 échecs
  `infogreffe`, 1000 en avril, 2 en juin et 1 en août 2026, aucun en septembre ni en octobre. Les
  424 appels du 2026-09-25 que cite D2 n'ont eu lieu qu'en dev (déduit : `logs:purge`, passé le
  2026-10-18, ne supprime que les journaux de plus de 30 jours, JL1a).
  `grep -E '^EN7\s.*infogreffe' $PC` ; `grep -E '^JL1a\s.*logs:purge' $PC | tail -1`
  ```
  EN7	2026-04	infogreffe	failed	1000	1000
  EN7	2026-06	infogreffe	failed	2	2
  EN7	2026-08	infogreffe	failed	1	1
  JL1a	logs:purge	success	2026-10-18 02:30:32	31860
  ```

## Mesures de production du 2026-10-24 (relecture)

Requête `database/audit/complement-entreprises-relecture.sql` (mesures demandées par la relecture
neutre ; pour cette table VA1, IX1 et IX2), lancée en prod le 2026-10-24 de 13:17:51 à 13:19:15
Paris, en lecture seule, avec l'accord de l'utilisateur ; sortie versionnée
`database/audit/complement-entreprises-relecture-prod.txt` (`$PR`, commit `11c9673`). `$MR` = sortie
de dev de la même requête, prise le 2026-10-24 à 11:13 UTC, gardée hors dépôt. Aucun cron n'écrit la
table : le passage d'`enrich:annuaire` qui pouvait tourner ne la touche pas. Chaque fait de plus haut
que cette mesure change porte la mention « (Corrigé par la prod : …) ».

- VA1, valorisations par les effectifs d'entreprises qui ont des comptes, celles que frappe le
  malus de liquidité (Q8 (11), Q10). Prod : 27335 valorisations de cibles, dont 23277 par les
  effectifs, et 8304 de celles-ci pour une entreprise qui a des comptes ; les plus récentes du
  2026-10-23 à 23:02:27 UTC, passage de 01:00 Paris du 2026-10-24. Non-cibles : 4465 valorisations,
  2685 par les effectifs, 1267 avec comptes, la plus récente du 2026-06-01 à 11:03:06 UTC : le cron,
  limité aux cibles, ne les refait pas. Lecture : le malus frappe en prod 8304 valorisations de
  cibles (dev : 6698), refaites chaque nuit, et 1267 de non-cibles, figées.
  `sed -n 51,53p $PR` ; `grep -E '^VA1\s' $MR`
  ```
  mesure	cible	valorisations	par_effectifs	par_effectifs_avec_comptes	plus_ancienne_maj	plus_recente_maj
  VA1	0	4465	2685	1267	2025-12-12 18:12:33	2026-06-01 11:03:06
  VA1	1	27335	23277	8304	2025-12-13 11:43:24	2026-10-23 23:02:27
  VA1	0	4465	2685	1266	2025-12-12 18:12:33	2026-06-01 11:03:06   (dev)
  VA1	1	25044	21380	6698	2025-12-13 11:43:24	2026-10-22 23:01:40   (dev)
  ```
- IX1, taille de chaque index (pages allouées, statistiques du 2026-08-20 à 11:17:13, heure du
  serveur). Prod : clé primaire 34.58 Mo, index unique `(company_id, fiscal_year_end)` 14.55 Mo,
  index `company_id` 12.55 Mo, index `fiscal_year_end` 8.52 Mo. Lecture : retirer l'index
  `company_id` rend 12.55 Mo ; les lectures par entreprise passent sur l'index unique, plus gros de
  2 Mo (dev : 2.52 et 3.52 Mo, Q10).
  `sed -n '17p;40,43p' $PR`
  ```
  mesure	table_name	index_name	mo	last_update
  IX1	financial_data	PRIMARY	34.58	2026-08-20 11:17:13
  IX1	financial_data	financial_data_company_id_fiscal_year_end_unique	14.55	2026-08-20 11:17:13
  IX1	financial_data	financial_data_company_id_index	12.55	2026-08-20 11:17:13
  IX1	financial_data	financial_data_fiscal_year_end_index	8.52	2026-08-20 11:17:13
  ```
- IX2, taille de la table et versions de ligne laissées par les `ALTER … INSTANT` (MySQL en admet
  64). Prod : environ 310967 lignes (estimation du serveur ; 353037 comptées au relevé), 34.58 Mo
  de données et 35.61 Mo d'index, soit les 70.19 Mo du relevé, 6 Mo libres, aucune version
  INSTANT ; table créée le 2026-04-24 à 17:36:52 (heure du serveur, fuseau non lu). Lecture : rien
  ne s'oppose à retirer les colonnes en INSTANT (supposé, documentation MySQL). Si le serveur est à
  l'heure UTC ou à celle de Paris, la création suit les premières lignes de l'import INPI (14:59:47
  UTC le même jour) : la table aurait été reconstruite ou rechargée ce jour-là (supposé, cause
  inconnue) ; cela ne dit rien des ids 1 à 1375 (Q6).
  `sed -n '44p;50p' $PR`
  ```
  mesure	TABLE_NAME	TABLE_ROWS	donnees_mo	index_mo	libre_mo	CREATE_TIME	versions_instant
  IX2	financial_data	310967	34.58	35.61	6.00	2026-04-24 17:36:52	0
  ```

## Q10 — Suppression de `liquidity_ratio`, `revenue_trend`, `profit_trend`, `source_url` et de l'index `financial_data_company_id_index`

Relecture neutre du 2026-10-24, au commit `15743f0`. `$DB` = base de dev, en
`SET SESSION TRANSACTION READ ONLY` (`SELECT`, `SHOW`, `EXPLAIN` seulement), heures en UTC.
`$M` = sortie de dev de la requête de relecture (texte de VA1 au dernier point ; IX1 et IX2 dans
la relecture d'`enrichment_logs`), lancée le 2026-10-24 de 10:57:09 à 10:57:19 UTC.

- Aucun écrivain des quatre colonnes dans l'application (preuves Q3 W3, recherche vide). La
  fabrique (générateur de données d'essai) écrit les trois premières : avec les colonnes supprimées,
  `FinancialData::factory()->create()` échouerait (colonne inconnue) dans `DevDataSeeder` et dans
  `RebuildVendeurPotentielsTest`, tant qu'elle n'est pas changée dans la même livraison.
  `sed -n '39,44p' database/factories/FinancialDataFactory.php` ; `git grep -n -E "FinancialData::factory" -- tests database/seeders`
  ```
  'debt_ratio' => …, 'liquidity_ratio' => round($this->faker->randomFloat(2, 0.5, 2.5), 2), 'profitability_ratio' => …, 'solvency_ratio' => …,
  'revenue_trend' => round($this->faker->randomFloat(2, -30.0, 30.0), 2), 'profit_trend' => round($this->faker->randomFloat(2, -50.0, 50.0), 2),
  database/seeders/DevDataSeeder.php:174:                    $factory = FinancialData::factory()->for($company)->forYear($year);
  tests/Feature/RebuildVendeurPotentielsTest.php:63:            FinancialData::factory()->create([
  ```
- Lecteurs : la clé de l'API de la fiche (`CompanyEnrichmentController.php:73`, `:75`, `:76`), la carte
  des comptes (type et badges de tendance) et le type de la page, le malus de la valorisation par
  les effectifs. Eloquent rend `null` pour une colonne absente, sans erreur (`CLAUDE.md`, Données) :
  la seule suppression ne casse aucun de ces lecteurs ; c'est leur retrait qui demande de l'ordre
  (deux points suivants).
  `sed -n '73,76p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ; preuves Q4 L15
  ```
  'liquidity_ratio' => $data->liquidity_ratio,   'profitability_margin' => $data->profitability_ratio,
  'revenue_trend' => $data->revenue_trend,   'profit_trend' => $data->profit_trend,
  ```
- Piège d'ordre sur la fiche entreprise : la carte des comptes affiche un badge quand la tendance
  vaut autre chose que `null` ; une clé retirée de l'API arrive `undefined`, qui passe ce test. Tant
  que le front n'est pas changé, chaque fiche qui a des comptes afficherait un badge rouge « N/A »
  à côté du chiffre d'affaires et du résultat (déduit du code, non rejoué). Retirer badges, type et
  clé dans la même livraison ; `docker compose exec -T node npm run types` ne le voit qu'une fois le
  type retiré.
  `sed -n '35,48p;75,80p' resources/js/components/entreprise-details/FinancialDataCard.tsx`
  ```
  35 const formatPercent = (value: string | number | null): string => { if (value === null || value === undefined) return "N/A"; …
  42 const TrendIcon = ({ value }: { value: string | null }) => { if (value === null) return <Minus …/>; const num = parseFloat(value); … return <Minus …/>;
  75 {latest.revenue_trend !== null && (   76 <Badge variant={parseFloat(latest.revenue_trend) > 0 ? "default" : "destructive"}>
  77 <TrendIcon value={latest.revenue_trend} />   78 {formatPercent(latest.revenue_trend)}
  ```
- Retirer le malus de liquidité change des valorisations, ce que la fiche ne dit pas. Aujourd'hui
  `null < 1.0` est vrai : toute valorisation `Multiples d'effectifs` d'une entreprise qui a une
  ligne de comptes perd 0.05 sur son ajustement financier (borné de 0.7 à 1.3). Sans le malus, ces
  valeurs montent d'environ 5 %. Dev : 6698 valorisations de cibles, réécrites la nuit suivante par
  `valuation:calculate --only-targets --force` (01:00 Paris) ; 1266 de non-cibles, que ce cron ne
  refait pas, garderaient l'ancien calcul. L'effet se voit sur la fiche, la carte, les Opportunités,
  les exports et les cumuls de valeur de la synthèse Cessions (`CessionsRepository.php:915-924`, cache
  de 93600 s). C'est un changement de règle, à décider avec la réparation du défaut (8), pas une
  suite de la suppression. Prod : VA1 à lancer. (Corrigé par la prod : VA1 compte 8304
  valorisations de cibles concernées et 1267 de non-cibles, § prod relecture.)
  `sed -n '182,186p' app/Services/Valuation/Strategies/EmployeeMultipleMethod.php` ; `sed -n 112,113p bootstrap/app.php` ; VA1 de `$M`
  ```
  // Malus si liquidité faible   if ($latestFinancial->liquidity_ratio < 1.0) {   $adjustment -= 0.05; // -5% si liquidité < 1
  $schedule->command('valuation:calculate --only-targets --force --no-interaction')   ->dailyAt('01:00')
  mesure	cible	valorisations	par_effectifs	par_effectifs_avec_comptes	plus_ancienne_maj	plus_recente_maj
  VA1	0	4465	2685	1266	2025-12-12 18:12:33	2026-06-01 11:03:06
  VA1	1	25044	21380	6698	2025-12-13 11:43:24	2026-10-22 23:01:40
  ```
- Un test dépend du malus sans nommer la colonne : `ValuationGoldenTest` construit des comptes sans
  `liquidity_ratio`, et ses 204 cas figent `"ajustement_financier": 1` (+0.05 pour un résultat de
  5 % du CA, −0.05 de liquidité). Sans le malus, les 204 passent à 1.05 : le test échoue jusqu'à ce
  que son instantané soit refait. « Aucun test ne nomme ces colonnes » est juste à la lettre, pas
  dans l'effet.
  `sed -n '235,246p' tests/Unit/Services/Valuation/ValuationGoldenTest.php` ;
  `grep -o '"ajustement_financier": [0-9.]*' tests/Unit/Services/Valuation/snapshots/valuation_golden.json | sort | uniq -c` ;
  `sed -n '164,174p' app/Services/Valuation/Strategies/EmployeeMultipleMethod.php`
  ```
  return (new FinancialData())->forceFill([ 'fiscal_year' => …, 'fiscal_year_end' => $fiscalYearEnd, 'revenue' => $revenue, 'profit' => $profit,
      'total_assets' => 800_000, 'total_liabilities' => 300_000, 'equity' => 500_000, 'debt_ratio' => 0.375, 'source' => 'golden', ]);
      204 "ajustement_financier": 1
  if ($latestFinancial->profit > 0) { $profitabilityRatio = …; if ($profitabilityRatio > 10) { += 0.15 } elseif ($profitabilityRatio > 5) { += 0.10 } else { $adjustment += 0.05; }
  ```
- Index : la clé étrangère peut s'appuyer sur l'index unique `(company_id, fiscal_year_end)`, qui
  commence par `company_id` (supposé, documentation MySQL, non rejouable en lecture seule). Sans
  l'index simple, les lectures par entreprise prennent l'index unique, et les deux parcours
  complets par entreprise (`vendeur:rebuild-potentiels` et `attachFinancialData()` du module Cessions)
  passent d'un index de 2.52 Mo à l'unique de 3.52 Mo, même type de lecture, mêmes lignes (dev).
  (Corrigé par la prod : 12.55 Mo et 14.55 Mo en prod, IX1, § prod relecture.)
  `echo "EXPLAIN SELECT fiscal_year_end, revenue FROM financial_data IGNORE INDEX (financial_data_company_id_index) WHERE company_id = 30929 ORDER BY fiscal_year_end DESC LIMIT 3; EXPLAIN SELECT fiscal_year, revenue, profit, source FROM financial_data IGNORE INDEX (financial_data_company_id_index) WHERE company_id = 30929 ORDER BY fiscal_year DESC LIMIT 3; EXPLAIN SELECT company_id, MAX(revenue) FROM financial_data GROUP BY company_id; EXPLAIN SELECT company_id, MAX(revenue) FROM financial_data IGNORE INDEX (financial_data_company_id_index) GROUP BY company_id;" | $DB` (dev, 2026-10-24 11:06:53 UTC ; 30929 est l'entreprise qui a le plus de lignes)
  ```
  ref    financial_data_company_id_fiscal_year_end_unique  8   const  20     Backward index scan     (fiche entreprise)
  ref    financial_data_company_id_fiscal_year_end_unique  8   const  20     Using filesort          (fiche vendeur, fiche cession)
  index  financial_data_company_id_index                   8   NULL   52752  (aujourd'hui)
  index  financial_data_company_id_fiscal_year_end_unique  12  NULL   52752  (sans l'index simple)
  ```
- Façon de faire : aucun cron n'écrit la table, mais trois la lisent la nuit (score vendeur 00:30,
  population vendeur 00:45, valorisation 01:00 Paris), que le `down` de `deploy.sh` tuerait en
  cours ; la migration part au merge vers `main`, site fermé et `db` relancée, sans attente de
  verrou (détail : relecture de `companies`, Q10) ; créneau du merge : 09:00 à 10:45 Paris, un jour
  de semaine autre que le lundi. Une même instruction qui retire l'index et les colonnes reconstruit
  la table (supposé, documentation : un `DROP INDEX` n'est pas INSTANT) : 70.19 Mo en prod au
  relevé, quelques secondes ; en deux instructions, les colonnes partent en INSTANT. Les colonnes
  étant vides, aucune place notable n'est à rendre.
  `grep -n -E "command\('(vendeur:calculate-scores|vendeur:rebuild-potentiels|valuation:calculate)" -A1 bootstrap/app.php | grep dailyAt` ; IX2 de `$M` (ligne `financial_data`)
  ```
  70-            ->dailyAt('00:30')   93-            ->dailyAt('00:45')   113-            ->dailyAt('01:00')
  IX2	financial_data	52752	5.52	7.55	4.00	2026-08-17 15:07:58	0
  ```
- Aucune sauvegarde de la prod (#125 fermée) : sans perte, les quatre colonnes étant vides (0 sur
  353037 au relevé du 2026-10-20, aucun écrivain depuis).
- Requêtes d'audit versionnées : aucune ne lit ces colonnes ; `mesures-base.sql` les retirera
  seulement de son relevé. Les commandes de dev des preuves qui les nomment (Q3, mesure des
  colonnes propres à Pappers) échoueraient à une relance : documentation seulement.
  `grep -n -E "liquidity_ratio|revenue_trend|profit_trend|source_url" database/audit/*.sql; echo "rc=$?"`
  ```
  rc=1
  ```
- Hors de cause : `analyze:financial-patterns` et `scores:recalculate-with-financials` lisent
  `ratio_endettement`, colonne qui n'existe pas (preuves Q4 L13), pas `liquidity_ratio`.
- Mesure de prod qui manque (lecture seule ; comptes et dates). Testée sur dev le 2026-10-24 de
  10:57:09 à 10:57:19 UTC avec les autres mesures de la relecture (fichier
  `scratchpad/mesures-relecture-d1d.sql`) ; coût : les valorisations, et pour chacune un `EXISTS`
  par l'index `company_id` des comptes.
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SELECT 'VA1' AS mesure, (c.is_target = 1 AND c.deleted_at IS NULL) AS cible, COUNT(*) AS valorisations,
         SUM(JSON_CONTAINS(v.methods_used, '"Multiples d''effectifs"')) AS par_effectifs,
         SUM(JSON_CONTAINS(v.methods_used, '"Multiples d''effectifs"')
             AND EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id)) AS par_effectifs_avec_comptes,
         MIN(v.updated_at) AS plus_ancienne_maj, MAX(v.updated_at) AS plus_recente_maj
  FROM company_valuations v JOIN companies c ON c.id = v.company_id
  GROUP BY cible ORDER BY cible;
  ```
  Sortie de dev : ci-dessus (VA1).

## Relecture neutre du 2026-10-24

Fiche `financial_data` d'`audit-base.md` (lignes 155 à 165) relue contre
`database/audit/preuves/financial_data.md`, `database/audit/complement-entreprises-prod.txt`,
`database/audit/mesures-prod-2026-10-20.txt` et le code au commit `15743f0`. Les chiffres de prod
(EN4, EN5, FD1 à FD3, EN7) sont justes ; les erreurs portent sur le chantier et sur trois détails.

1. **Chantier B1 : un test et des valorisations dépendent du malus retiré.**
   - Texte : « et le malus d'`EmployeeMultipleMethod.php:183`, à retirer avec la colonne (défaut (8)) ; aucun test ne nomme ces colonnes, aucune requête ne force l'index (preuves Q4 L15) »
   - Faux, par omission : sans le malus, chaque valorisation par les effectifs d'une entreprise qui a des comptes monte d'environ 5 % (dev : 6698 cibles, recalculées la nuit suivante ; 1266 non-cibles qui gardent l'ancien calcul), et `ValuationGoldenTest` échoue sur ses 204 cas (`"ajustement_financier": 1` devient 1.05).
   - Preuve : Q10 (VA1 ; `grep -o '"ajustement_financier": [0-9.]*' … | uniq -c` → `204 "ajustement_financier": 1` ; `EmployeeMultipleMethod.php:164-185`).
   - Correction : ajouter à « Touche » : « le retrait du malus relève d'abord la valeur `Multiples d'effectifs` de toute entreprise qui a des comptes (dev : 6698 cibles, à la valorisation de 01:00 Paris suivante ; 1266 non-cibles inchangées) et fait échouer `ValuationGoldenTest`, dont l'instantané est à refaire ; aucun test ne nomme ces colonnes, aucune requête ne force l'index » ; et à « Préalables » : « décider le retrait du malus avec la réparation du défaut (8) ».
   - → corrigé : « Touche » et « Préalables » du chantier disent l'effet du retrait du malus et l'échec de `ValuationGoldenTest`, chiffrés par la prod (VA1 : 8304 valorisations de cibles, 1267 de non-cibles, § prod relecture) ; Q8 (11) et Q9 corrigés par VA1. Vérifié : `grep -o '"ajustement_financier": [0-9.]*' tests/Unit/Services/Valuation/snapshots/valuation_golden.json | sort | uniq -c` → `204 "ajustement_financier": 1`.
2. **Chantier B1 : l'ordre de retrait sur la fiche entreprise.**
   - Texte : « la clé de la fiche entreprise (`CompanyEnrichmentController.php:73-76`), le type et les badges de tendance de `FinancialDataCard.tsx`, le type d'`EntrepriseDetails.tsx` »
   - Faux, par omission : retirer la clé avant les badges fait afficher un badge rouge « N/A » sur chaque fiche qui a des comptes (`latest.revenue_trend !== null` est vrai pour une clé absente).
   - Preuve : Q10 (`FinancialDataCard.tsx:35-48`, `:75-80`).
   - Correction : ajouter « clé, type et badges dans la même livraison, contrôle par `docker compose exec -T node npm run types` ».
   - → corrigé : « Touche » dit l'ordre (badges et type du front d'abord, puis la clé de l'API, ou tout dans la même livraison) et le contrôle par `docker compose exec -T node npm run types`. Vérifié : `sed -n '35,37p;75,80p' resources/js/components/entreprise-details/FinancialDataCard.tsx` → `if (value === null || value === undefined) return "N/A";` et `{latest.revenue_trend !== null && (` (une clé absente arrive `undefined`, qui passe ce test).
3. **Chantier B1 : la fabrique ne remplit pas « trois ratios ».**
   - Texte : « la fabrique `FinancialDataFactory` (générateur de données d'essai), qui remplit les trois ratios et tendances »
   - Faux : elle remplit les quatre ratios et les deux tendances ; parmi les colonnes à supprimer, `liquidity_ratio`, `revenue_trend` et `profit_trend`.
   - Preuve : `sed -n '39,44p' database/factories/FinancialDataFactory.php`.
   - Correction : « qui remplit `liquidity_ratio`, `revenue_trend` et `profit_trend` (avec les autres ratios) ».
   - → corrigé : la fiche dit « qui remplit les quatre ratios et les deux tendances, dont `liquidity_ratio`, `revenue_trend` et `profit_trend` ». Vérifié : `sed -n '39,44p' database/factories/FinancialDataFactory.php` (`debt_ratio`, `liquidity_ratio`, `profitability_ratio`, `solvency_ratio`, `revenue_trend`, `profit_trend`). Les preuves (Q4 L15 : « les trois premières » des quatre colonnes) étaient justes.
4. **Chantier B1 : le créneau ne dépend pas que des écrivains.**
   - Texte : « un changement de structure sur 70 Mo, hors d'un import de comptes (aucun cron n'écrit la table) »
   - Faux, par omission : la migration part au merge vers `main`, et `deploy.sh` tue les tâches en cours, dont les trois lecteurs de la nuit (00:30, 00:45 et 01:00 Paris) ; une instruction qui mêle `DROP INDEX` et `DROP COLUMN` reconstruit la table (supposé).
   - Preuve : Q10 (`bootstrap/app.php:70, 93, 113` ; `deploy.sh` l. 73, 151 ; `deploy.yml` l. 5-9).
   - Correction : « un changement de structure sur 70 Mo, mergé vers `main` entre 09:00 et 10:45 Paris un jour de semaine autre que le lundi, hors des lecteurs de la nuit (00:30 à 01:00 Paris) ; index retiré à part pour éviter de reconstruire la table ».
   - → corrigé : « Préalables » donne le créneau du merge vers `main`, hors des lecteurs de la nuit, la migration faite site fermé, et l'index retiré à part. Vérifié : `sed -n 5,9p .github/workflows/deploy.yml` (déploiement après la CI de `main`) ; `deploy.sh` lu (l. 73 `down`, l. 132 `migrate --force`, l. 151 « `down` (étape 2) tue les tâches en cours », l. 168 scheduler relancé après les migrations).
5. **Défaut (3) : la fiche vendeur aussi affiche les deux lignes.**
   - Texte : « la fiche cession les affiche toutes deux sous la même année »
   - Faux, par omission : l'historique de la fiche vendeur lit aussi 3 lignes par `fiscal_year` décroissant et les affiche sous la même année ; les preuves (Q8 (3)) disent « (L3, L5) ».
   - Preuve : preuves Q4 L5 (`VendeurRepository::getFinancialHistory()`, `->orderByDesc('fiscal_year') ->limit(3)`).
   - Correction : « la fiche cession et l'historique de la fiche vendeur les affichent toutes deux sous la même année ».
   - → corrigé : la fiche dit « la fiche cession et l'historique de la fiche vendeur les affichent toutes deux sous la même année » ; les preuves (Q8 (3) : « (L3, L5) ») le disaient.
6. **Défaut (5) : « à chaque clic » dépasse la mesure.**
   - Texte : « Le bouton « Infogreffe » de la fiche vendeur échoue à chaque clic »
   - Faux, par excès : en prod, le dernier appel date d'août 2026 (1 échec) ; l'échec de tout appel se déduit de l'adresse qui ne répond plus (dev, 2026-09-25 : 343 erreurs 404 et 81 connexions impossibles).
   - Preuve : `grep -E '^EN7\s.*infogreffe' database/audit/complement-entreprises-prod.txt` → avril 1000, juin 2, août 1 ; preuves Q8 (6).
   - Correction : « Le bouton « Infogreffe » de la fiche vendeur échoue (dernier essai en prod en août 2026 ; en dev, 424 échecs le 2026-09-25) ».
   - → corrigé : dans la fiche et dans les preuves (Q9), « échoue (dernier essai en prod en août 2026 ; en dev, 424 échecs le 2026-09-25) ».
7. **Défaut (2) : ce qui est « perdu » est le faux CA.**
   - Texte : « dont 1183 ont perdu leur CA »
   - Faux, en partie : ces lignes `inpi` portaient le montant du code `EE`, total du passif (défaut (1)), que le CA vide du CSV a remplacé par `NULL` ; la perte est déduite (12 lignes `inpi` non réécrites sur 28829 sont sans CA).
   - Preuve : preuves Q8 (2) ; FD1 de prod (`FD1	inpi	1	15880	4708	15876	1183	…`).
   - Correction : « dont 1183 n'ont plus de CA (un CA vide du CSV a écrit `NULL` sur le montant INPI, déduit) ».
   - → corrigé : la fiche dit « dont 1183 n'ont plus de CA (un CA vide du CSV a écrit `NULL` sur le montant INPI, déduit) » ; les preuves (Q8 (2)) le disaient.
8. **Écrite par : une route oubliée.**
   - Texte : « Infogreffe (`InfogreffeService`, par `enrich:infogreffe` ou le bouton de la fiche vendeur), qui n'a jamais écrit une ligne »
   - Faux, par omission : `POST /api/companies/{siren}/enrich/infogreffe` appelle aussi ce service, sans écran qui l'appelle (preuves Q3 W4).
   - Preuve : `sed -n 53p routes/web.php` → `Route::post('/api/companies/{siren}/enrich/infogreffe', [MesDonneesController::class, 'enrichInfogreffe'])`.
   - Correction : « (`InfogreffeService`, par `enrich:infogreffe`, le bouton de la fiche vendeur ou la route `POST /api/companies/{siren}/enrich/infogreffe`, sans écran qui l'appelle) ».
   - → corrigé : la fiche cite la route, sans écran qui l'appelle (preuves Q3 W4). Vérifié : `sed -n 53p routes/web.php` → `Route::post('/api/companies/{siren}/enrich/infogreffe', [MesDonneesController::class, 'enrichInfogreffe'])->name('api.enrich.infogreffe');`.

Points vérifiés justes : volume et couverture du relevé (pourcentages recalculés) ; onze colonnes vides ; 308328, 85941, 44709, 11465 (EN4) ; 12689, 12499 et 26 % ; codes `EE`, `DL`, `DI` (`ImportInpiComptesCommand.php:25-28`) et signature 28799 sur 28800, 15078 sur 15246 ; 28829 et 28817 ; 5833 (47 %), 5676 (FD3) ; 43514 et 14697 (= 15880 − 1183) ; `upsert` sur une clé que MySQL ignore (`Import*.php:265`, `:270`) ; 15880, 618 ; 1376, 857 (EN5) ; dernier import du 2026-08-20, 300197 lignes pour 81997 entreprises (FD2) ; 1003 échecs Infogreffe ; `MAX(revenue)` de la population vendeur ; libellés « Pappers » (`AdminStatusService.php:85,90,225`, `CompanyRepository.php:565`) ; `null < 1.0` vrai ; 1369 lignes Pappers disparues, cause inconnue ; renvois #193 et R16 ; lignes citées par le chantier (`CompanyEnrichmentController.php:73-76`, `EmployeeMultipleMethod.php:183`) ; fuseaux et séparateurs de milliers.
