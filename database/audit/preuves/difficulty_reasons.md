# difficulty_reasons

Preuves de l'étape 3 (fusion des relevés A et B) de `database/audit/METHODE.md`, commandes relancées le
2026-10-20 entre 12:50 et 13:45 UTC, au commit `b19208b`, depuis la racine du dépôt.

- `DEV` : `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`, en `SELECT` seulement ; sans l'option, un littéral accentué ne trouve rien (preuve dans `bodacc_announcements.md`). `TINKER` : `docker compose exec -T app php artisan tinker --execute '…'`, sans écriture.
- Base : **dev**, **prod** (`database/audit/mesures-prod-2026-10-20.txt`, vers 08:10 UTC) ou **code**. Le passage de `enrich:legifrance` du 2026-10-20 à 12:00 UTC a ajouté 16 raisons en dev après les relevés A et B : leurs chiffres se retrouvent en bornant à `created_at < '2026-10-20 12:00:00'` (« avant le passage »).

## Q1 — Schéma

- Colonnes, ENUM et index (dev) ; clé étrangère `company_id` en cascade ; aucun index unique hors la clé primaire, ni sur `(company_id, reason)`, la clé de l'écrivain.
  `echo "SELECT column_name, column_type, is_nullable, column_default FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'difficulty_reasons' ORDER BY ordinal_position; SELECT index_name, GROUP_CONCAT(column_name), MAX(non_unique) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'difficulty_reasons' GROUP BY 1; SHOW CREATE TABLE difficulty_reasons\G" | DEV`
  ```
  reason enum('insolvency','liquidity_crisis','market_loss','competition','mismanagement','debt_burden','structural','external_shock','other') NO
  confidence decimal(3,2) NO 1.00 · source_type varchar(255) YES · source_url text YES · source_excerpt text YES · detected_date date YES · created_at, updated_at, deleted_at timestamp YES
  difficulty_reasons_company_id_index company_id 1 · difficulty_reasons_detected_date_index detected_date 1 · difficulty_reasons_reason_index reason 1 · PRIMARY id 0
  CONSTRAINT `difficulty_reasons_company_id_foreign` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
  ```
- Aucun doublon réel sur `(company_id, reason)` (dev).
  `echo "SELECT COUNT(*) FROM (SELECT company_id, reason, COUNT(*) n FROM difficulty_reasons GROUP BY 1, 2 HAVING n > 1) t;" | DEV`
  ```
  0
  ```
- Trois migrations (code) : la création (ENUM à 9 valeurs, index `company_id`, `reason`, `detected_date`), le passage de `source_excerpt` en utf8mb4, l'ajout de `deleted_at`.
  `git log --follow --format='%h %ad %s' --date=iso -- <migration>` ; `grep -n -E "enum\(|->index" database/migrations/2025_12_07_120002_create_difficulty_reasons_table.php` ; `grep -n -A1 'ALTER TABLE `difficulty_reasons`' database/migrations/2026_03_25_000000_fix_utf8mb4_text_columns.php`
  ```
  2025_12_07_120002_create_difficulty_reasons_table   4f5c592 2025-12-07 19:17:57 +0100
  2026_03_25_000000_fix_utf8mb4_text_columns           3d4b81f 2026-03-25, 2b8626d 2026-04-01
  2026_04_01_000000_add_soft_deletes_…                 663fb60 2026-04-01 23:13:18 +0200
  19 $table->enum('reason', [   45 $table->index('company_id');   46 $table->index('reason');   47 $table->index('detected_date');
  18 ALTER TABLE `difficulty_reasons`   19 MODIFY COLUMN `source_excerpt` TEXT
  ```
- En prod, mêmes colonnes dans le même ordre (prod) ; types et index identiques à la dev (supposé : `information_schema` de prod non lu).
  `grep '^difficulty_reasons' database/audit/mesures-prod-2026-10-20.txt`
  ```
  "colonnes":{"id","company_id","reason","confidence","source_type","source_url","source_excerpt","detected_date","created_at","updated_at","deleted_at"}
  ```

## Q2 — Modèle

- `App\Models\DifficultyReason` : table par convention (juste) ; `$fillable` contient `description` et `detected_at`, qui ne sont pas des colonnes, et ne contient ni `detected_date` ni `source_url` ; `$casts` porte `detected_at => datetime` (colonne absente) et `confidence => decimal:2` ; `SoftDeletes`, `HasFactory` sans factory, `company()` (code). Liste inchangée depuis la création, 663fb60 n'ayant ajouté que `SoftDeletes`.
  `cat -n app/Models/DifficultyReason.php` ; `git log --format='%h %ad %s' --date=iso -- app/Models/DifficultyReason.php` ; `git show 4f5c592:app/Models/DifficultyReason.php | grep -n -E "'(description|detected_at|detected_date|source_url)'"` ; `git show 663fb60 -- app/Models/DifficultyReason.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)'`
  ```
  14 $fillable = ['company_id','reason','description','confidence','source_type','source_excerpt','detected_at'];
  24 $casts = ['confidence' => 'decimal:2', 'detected_at' => 'datetime'];   12 use HasFactory, SoftDeletes;
  663fb60 2026-04-01 23:13:18 +0200 correction des tickets 2
  4f5c592 2025-12-07 19:17:57 +0100 migration et services
  16: 'description',   20: 'detected_at',   25: 'detected_at' => 'datetime',   (ni detected_date ni source_url)
  +use Illuminate\Database\Eloquent\SoftDeletes;   -    use HasFactory;   +    use HasFactory, SoftDeletes;
  ```
- **`detected_date` est écarté sans erreur** : l'écrivain le passe, mais l'`INSERT` que reçoit MySQL ne le contient pas ; la liste de colonnes se lit dans les messages d'erreur rangés dans `enrichment_logs` (code, dev).
  `sed -n '186p' app/Services/LegifranceService.php` ; `echo "SELECT DISTINCT REGEXP_SUBSTR(error_message, 'insert into \`difficulty_reasons\` \\\\([^)]*\\\\)') FROM enrichment_logs WHERE source_type = 'legifrance' AND status = 'failed';" | DEV`
  ```
  186 'detected_date' => now()->format('Y-m-d'),
  insert into `difficulty_reasons` (`company_id`, `reason`, `confidence`, `source_type`, `source_excerpt`, `updated_at`, `created_at`)
  ```
- **Valeurs hors ENUM écrites par le code** : les mots-clés proposent `operational_failure` et `fraud`, absents de l'ENUM ; la connexion `mysql` est stricte et le `sql_mode` contient `STRICT_TRANS_TABLES` : l'écriture échoue (code, dev).
  `grep -n -E "^\s+'(insolvency|liquidity_crisis|debt_burden|operational_failure|market_loss|fraud)' => \[" app/Services/LegifranceService.php` ; `sed -n '69p;82p' config/database.php` ; `echo "SELECT @@session.sql_mode;" | DEV`
  ```
  39 'insolvency' · 50 'liquidity_crisis' · 63 'debt_burden' · 76 'operational_failure' · 89 'market_loss' · 101 'fraud'
  69 'mysql' => [   82 'strict' => true,
  ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
  ```
- Trace (dev) : les entreprises 5244 et 11231 ont chacune 11 journaux `failed`, du 2026-09-25 au 2026-10-20, tous en `Data truncated for column 'reason'` sur la valeur `fraud` ; elles n'ont aucune raison en base et aucun `success`. Écart A/B tranché : 11 journaux chacune depuis le 2026-09-25 en comptant le passage du 2026-10-20 (A en comptait 10, B citait seulement trois passages).
  `echo "SELECT company_id, COUNT(*), MIN(created_at), MAX(created_at), SUM(error_message LIKE '%Data truncated for column ''reason''%'), SUM(error_message LIKE '%values (%, fraud, %') FROM enrichment_logs WHERE source_type = 'legifrance' AND status = 'failed' GROUP BY 1; SELECT COUNT(*) FROM difficulty_reasons WHERE company_id IN (5244, 11231); SELECT COUNT(*) FROM enrichment_logs WHERE source_type = 'legifrance' AND status = 'success' AND company_id IN (5244, 11231);" | DEV`
  ```
  5244   11  2026-09-25 12:00:04  2026-10-20 12:00:03  11  11
  11231  11  2026-09-25 12:00:04  2026-10-20 12:00:03  11  11
  0
  0
  ```
- Autres valeurs écrites (code, dev) : `confidence` 0.95 (phrase exacte) ou 0.75 (mot-clé), admis par decimal(3,2) ; `source_type` `bodacc_local` ; `source_excerpt` de 206 caractères au plus, passé par `mb_convert_encoding`.
  `sed -n '262p;275p;184p;460p' app/Services/LegifranceService.php` ; `echo "SELECT MAX(CHAR_LENGTH(source_excerpt)) FROM difficulty_reasons;" | DEV`
  ```
  262 'confidence' => 0.95,   275 'confidence' => 0.75,   184 'source_type' => 'bodacc_local',   460 $text = mb_convert_encoding($text, 'UTF-8', 'UTF-8');
  206
  ```
- `Company::booted()` supprime en douceur, purge ou restaure les raisons avec l'entreprise (code).
  `sed -n '21p;25p;31p' app/Models/Company.php`
  ```
  21 $company->difficultyReasons()->withTrashed()->forceDelete();   25 $company->difficultyReasons()->delete();   31 $company->difficultyReasons()->withTrashed()->restore();
  ```

## Q3 — Écrivains

- **W1, `LegifranceService::enrichCompany()`**, sans appel externe : SIREN invalide → `failed` ; aucune annonce à `content` non NULL → `partial` ; sinon concaténation de `content` et `title` de toutes ces annonces, `other` compris, recherche des mots-clés, puis `updateOrCreate` sur `(company_id, reason)` ; journal `success` même sans raison trouvée, `failed` sur exception (code).
  `sed -n '136,153p;156,167p;177,188p;193p;196,201p' app/Services/LegifranceService.php`
  ```
  136 if (empty($company->siren) || strlen($company->siren) !== 9) {   137 … 'failed' … 'SIREN invalide ou manquant'
  142 $announcements = $company->bodaccAnnouncements()->whereNotNull('content')->select(['content', 'title'])->get();   150 "Aucune annonce BODACC en base pour {$company->siren}"
  167 $reasons = $this->extractReasonsFromText($fullText . ' ' . $titleText);
  177 DifficultyReason::updateOrCreate(['company_id' => $company->id, 'reason' => …], ['confidence' => …, 'source_type' => 'bodacc_local', 'source_excerpt' => …, 'detected_date' => now()->format('Y-m-d')]);
  193 $this->logEnrichment($company, 'success', $added, $updated, 0, null, $startTime);   200 … 'failed', 0, 0, 0, $e->getMessage() …
  ```
- Recherche : `strtolower` du texte, puis `str_contains`, phrase exacte (0.95) avant mot-clé (0.75), une ligne par raison, dans l'ordre `insolvency`, `liquidity_crisis`, `debt_burden`, `operational_failure`, `market_loss`, `fraud` ; aucune transaction (code). `strtolower` ne met pas en minuscules une lettre accentuée majuscule (code, PHP 8.4.26).
  `sed -n '253,280p' app/Services/LegifranceService.php` ; `grep -n -i transaction app/Services/LegifranceService.php; echo "rc=$?"` ; `docker compose exec -T app php -r 'echo strtolower("CLÔTURE État"), " ", PHP_VERSION;'`
  ```
  253 $lowerText = strtolower($text);   259 if (str_contains($lowerText, $phrase)) {   262 'confidence' => 0.95,   272 if (str_contains($lowerText, $keyword)) {   275 'confidence' => 0.75,
  rc=1
  clÔture État 8.4.26
  ```
- **Déclencheur** : `enrich:legifrance`, tous les jours à 14:00 Europe/Paris, `withoutOverlapping()` (code).
  `sed -n '414,417p' bootstrap/app.php` ; `docker compose exec -T app php artisan schedule:list | grep enrich:legifrance`
  ```
  414 $schedule->command('enrich:legifrance') ->dailyAt('14:00') ->timezone('Europe/Paris') ->withoutOverlapping()
  0 14 * * * php artisan enrich:legifrance
  ```
- **Sélection** : le même code que `enrich:boamp` (voir `procedure_timeline.md` Q3), avec la source `legifrance` : entreprises qui ont des annonces et un SIREN non vide, sans journal `legifrance` en `success`, parcourues par `chunk(100)` (code).
  `diff <(sed 's/boamp/X/gi; s/Legifrance/X/g; s/ProcedureTimeline/X/g' app/Console/Commands/EnrichFromBoampCommand.php) <(sed 's/legifrance/X/gi; s/boamp/X/gi; s/ProcedureTimeline/X/g' app/Console/Commands/EnrichFromLegifranceCommand.php)`
  ```
  27c27 (description) · 34c34 (message de démarrage) · 102,103d101 (commentaire) — aucune autre différence
  ```
- **W2** : suppression douce, purge et restauration par `Company::booted()`, avec les mêmes déclencheurs que la timeline ; en prod, `deleted_at` vaut 0 dans `companies` et dans la table (code, prod).
  `grep -E '^(companies|difficulty_reasons)' database/audit/mesures-prod-2026-10-20.txt | grep -o '"deleted_at":[0-9]*'`
  ```
  "deleted_at":0   "deleted_at":0
  ```
- Rien d'autre n'écrit la table hors des tests ; `LegifranceService::enrichCompanies()` (cibles seulement) n'a aucun appelant (code).
  `git grep -n -E "difficulty_reasons|DifficultyReason" -- tests database/seeders database/factories` ; `git grep -n -E "enrichCompanies\(" -- app routes bootstrap tests | grep -v 'function enrichCompanies'`
  ```
  tests/Feature/Scoring/ScorersGoldenTest.php:196, 356 · tests/Unit/Services/Scoring/CriteresVocabulaireTest.php:222 (lecture de l'ENUM)
  app/Services/PappersService.php:32 (commentaire) · app/Services/Traits/EnrichesCompaniesBatch.php:9 (commentaire)
  ```

## Q4 — Lecteurs

- **D1, fiche** : `CompanyEnrichmentController::show` rend les raisons non supprimées par confiance décroissante (`reason`, `confidence`, `source_type`, `source_excerpt`, `detected_date`) → `EntrepriseDetails.tsx` → `DifficultyReasonsCard` (libellés des 9 valeurs de l'ENUM, « x % confiance », `source_type` brut, « Détecté le » seulement si `detected_date`) ; `has_difficulty_reasons` (code).
  `sed -n '34,44p;153p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ; `sed -n '420,421p' resources/js/pages/EntrepriseDetails.tsx` ; `sed -n '145p;148p;157,159p' resources/js/components/entreprise-details/DifficultyReasonsCard.tsx`
  ```
  34 $difficultyReasons = $company->difficultyReasons()->orderBy('confidence', 'desc')->get()   43 'detected_date' => $reason->detected_date,
  153 'has_difficulty_reasons' => $difficultyReasons->isNotEmpty(),
  420 {enrichmentData.difficulty_reasons.length > 0 && (   421 <DifficultyReasonsCard reasons={enrichmentData.difficulty_reasons} />
  145 {Math.round(reason.confidence * 100)}% confiance   148 {reason.source_type}   157 {reason.detected_date && (   159 Détecté le …
  ```
- **D2, critère « Gravité des difficultés »** (10 points) : moins de raisons vaut mieux (10, 9, 7, 5, 3, 2), moins 2 points s'il y a une `insolvency` (au plus une par entreprise), plancher 2 (code).
  `sed -n '16,26p;33,38p' app/Services/Scoring/Criteria/DifficultyCriterion.php`
  ```
  16 $reasonsCount = $company->difficultyReasons()->count();   20 0 => 10 · 21 1 => 9 · 22 2 => 7 · 23 3 => 5 · 24 4-5 => 3 · 25 default => 2
  33 $highSeverityReasons = $company->difficultyReasons()->whereIn('reason', ['insolvency'])->count();   38 $score = max(2, $score - ($highSeverityReasons * 2));
  ```
- **D3, confiance du score** : un point de donnée de plus si la relation chargée n'est pas vide (code).
  `sed -n '87p' app/Services/Scoring/OpportunityScorer.php`
  ```
  87 if ($company->relationLoaded('difficultyReasons') && $company->difficultyReasons->isNotEmpty()) $dataPoints++;
  ```
- **D4, valorisation** : `valuation:calculate --only-targets --force`, tous les jours à 01:00, charge les raisons de toutes les cibles ; chaque méthode retire 5 % par raison, au plus 25 %, et la méthode par effectif ajoute un point de confiance ; sortie `company_valuations`, lue au moins par la fiche, la carte, les Opportunités, le Module Cessions, Mes données et `vendeur_potentiels.valuation_median` (code).
  `sed -n '112,114p' bootstrap/app.php` ; `sed -n '97,98p;114,115p;119p' app/Console/Commands/CalculateValuationsCommand.php` ; `sed -n '143,144p;222,224p' app/Services/Valuation/Strategies/EmployeeMultipleMethod.php` ; `sed -n '232p' app/Services/Valuation/Strategies/RevenueMultipleMethod.php` ; `git grep -n -l -E "valuation\b|valuation_median|company_valuations|->valuation\(" -- app/Http/Controllers app/Repository app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  ```
  112 $schedule->command('valuation:calculate --only-targets --force --no-interaction') ->dailyAt('01:00')
  97 if ($this->option('only-targets')) {   98 $query->where('is_target', true);   114 if (!$this->option('force')) {   115 $query->doesntHave('valuation');   119 $query->with(['financialData', 'difficultyReasons', 'opportunityScore']);
  143 // -5% par raison de difficulté identifiée (max -25%)   144 $penalty = min($reasonsCount * 0.05, 0.25);   222 $hasDifficultyReasons = …
  232 $penalty = min($reasonsCount * 0.05, 0.25);
  RebuildVendeurPotentielsCommand.php · CarteController.php · CompanyEnrichmentController.php · CompanyLookupController.php · MesDonneesController.php · ModuleCessions/StatsController.php · OpportunitiesController.php · CessionsRepository.php · CompanyRepository.php · VendeurRepository.php
  ```
- **D5, Mes données** : `withCount('difficultyReasons')` est calculé mais `formatCompany()` ne le renvoie pas et le front ne lit aucun `difficulty_reasons_count` (code).
  `sed -n '41,45p' app/Http/Controllers/MesDonneesController.php` ; `sed -n '209,240p' app/Http/Controllers/MesDonneesController.php | grep -c difficulty` ; `git grep -n -E "difficulty_reasons_count|difficultyReasonsCount" -- resources/js app; echo "rc=$?"`
  ```
  41 ->withCount([   44 'difficultyReasons',
  0
  rc=1
  ```
- **D6, admin** : `with_legifrance` compte les cibles qui ont au moins une raison non supprimée, sous le libellé « cibles analysées (raisons de difficulté) » ; cache de 600 s recalculé toutes les 4 min (code).
  `sed -n '83p;88p;180p' app/Services/AdminStatusService.php`
  ```
  83 SUM(c.deleted_at IS NULL AND c.is_target = 1 AND dr.company_id IS NOT NULL) AS with_legifrance,   88 LEFT JOIN (SELECT DISTINCT company_id FROM difficulty_reasons WHERE deleted_at IS NULL) dr
  180 'legifrance' => ['label' => 'cibles analysées (raisons de difficulté)', 'value' => (int) $c->with_legifrance, …]
  ```
- Aucun export ne lit la table (code).
  `git grep -n -E "difficulty_reasons|difficultyReasons|DifficultyReason" -- app | awk -F: '{print $1}' | sort -u`
  ```
  CompanyEnrichmentController.php · MesDonneesController.php · CalculateOpportunityScoresCommand.php · CalculateValuationsCommand.php · Company.php · DifficultyReason.php · AdminStatusService.php · LegifranceService.php · OpportunityScorer.php · DifficultyCriterion.php · EmployeeMultipleMethod.php · RevenueMultipleMethod.php
  ```

## Q5 — Fraîcheur

- Une entreprise passée en `success` n'est plus reprise, même sans raison trouvée : 10299 entreprises ont un `success` et aucune raison avant le passage du 2026-10-20 (10378 après) (dev).
  `echo "SELECT COUNT(*) FROM (SELECT DISTINCT company_id FROM enrichment_logs WHERE source_type='legifrance' AND status='success' AND created_at < '2026-10-20 12:00:00') l LEFT JOIN difficulty_reasons dr ON dr.company_id = l.company_id WHERE dr.id IS NULL;" | DEV`
  ```
  10299   (sans la borne : 10378)
  ```
- Annonces arrivées après le premier `success` : 1876 annonces dans 1701 entreprises (toutes catégories, hors entreprise 7), dont 1608 entreprises qui ont reçu une procédure collective (dev). Écart A/B : aucun, A compte les procédures collectives (1608), B toutes les annonces (1701).
  `DEV < q9.sql` (2e requête, bornée à 12:00 UTC) ; `DEV < q_stale.sql` (ligne `legifrance`)
  ```
  1876  1701
  legifrance  51216  1701  1608   (borné à 11:00 UTC ; actuel : 51311  1701  1608)
  ```
- Les échecs se répètent à chaque passage : 2 journaux `failed` par jour de passage, sur 11 jours du 2026-09-25 au 2026-10-20 ; les entreprises 1 et 2, sans annonce à contenu, reçoivent un `partial` à chaque passage (dev).
  `echo "SELECT DATE(created_at), COUNT(*) FROM enrichment_logs WHERE source_type = 'legifrance' AND status = 'failed' GROUP BY 1;" | DEV`
  ```
  2026-09-25 2 · 10-04 2 · 10-06 2 · 10-08 2 · 10-09 2 · 10-10 2 · 10-12 2 · 10-13 2 · 10-16 2 · 10-19 2 · 10-20 2
  ```
- Une raison écrite n'est plus réécrite : 4546 lignes ont `updated_at > created_at`, toutes du 2025-12-08 entre 21:12:02 et 21:12:45 ; aucun des 51355 journaux `legifrance` n'a `records_updated > 0` (dev). Écart A/B : A le disait des journaux de la quinzaine, c'est vrai de tous.
  `echo "SELECT source_type, COUNT(*), MIN(updated_at), MAX(updated_at) FROM difficulty_reasons WHERE updated_at > created_at GROUP BY 1; SELECT SUM(records_updated > 0), COUNT(*) FROM enrichment_logs WHERE source_type = 'legifrance';" | DEV`
  ```
  bodacc  4546  2025-12-08 21:12:02  2025-12-08 21:12:45
  0  51355
  ```
- Délai de traitement des 373 entreprises apparues le 2026-10-13 : premier journal `legifrance` le jour même pour 216, au passage suivant pour 61, au troisième pour 96 (dev).
  `DEV < q17.sql`
  ```
  2026-10-13 216 · 2026-10-16 61 · 2026-10-19 96
  ```
- Lecteurs : la valorisation relit les raisons chaque nuit (`--force`) ; le score ne les lit qu'au premier calcul de la cible (voir `procedure_timeline.md` Q5) ; l'admin toutes les 4 min (code).
- En prod, la dernière raison date du 2026-10-18 12:00:04 alors que la timeline de prod a des lignes du 2026-10-19 11:00:50 : aucune raison n'a été créée en prod le 2026-10-19 ; la dev en a créé 94 ce jour-là (prod, dev). La cause n'est pas connue (supposé : journaux de prod non lus).
  `grep -E '^(difficulty_reasons|procedure_timeline)' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"created_at":\[[^]]*\]'` ; `echo "SELECT DATE(created_at), COUNT(*) FROM difficulty_reasons WHERE created_at >= '2026-10-17' GROUP BY 1;" | DEV`
  ```
  difficulty_reasons "created_at":["2025-12-07 18:25:22","2026-10-18 12:00:04"]
  procedure_timeline "created_at":["2025-12-07 19:21:17","2026-10-19 11:00:50"]
  2026-10-19 94 · 2026-10-20 16
  ```

## Q6 — Historique

- **Génération 1, `source_type = 'bodacc'`** (d833f78, 2025-12-07, jusqu'à 6c2dcc7) : raison déduite de la catégorie de l'annonce, `liquidation` → `insolvency` 0.95, `judicial_recovery` → `liquidity_crisis` 0.90, `safeguard` ou « sauvegarde » → `debt_burden` 0.85, « cessation » sans autre raison → `insolvency` 0.80, montant supérieur à 100000 → `debt_burden` 0.75 (code).
  `git show d833f78:app/Services/LegifranceService.php | grep -n -E "source_type|'(insolvency|liquidity_crisis|debt_burden)'|0\.(95|90|85|80|75)|category ===|cessation|100000"`
  ```
  46 'source_type' => 'bodacc',   95 if ($category === 'liquidation') { 97 'reason' => 'insolvency', 98 'confidence' => 0.95,
  104 if ($category === 'judicial_recovery') { 106 'liquidity_crisis' 107 0.90   113 if ($category === 'safeguard' || str_contains($content, 'sauvegarde')) { 115 'debt_burden' 116 0.85
  122 if (str_contains($content, 'cessation') && empty($reasons)) { 124 'insolvency' 125 0.80   133 if ($montant > 100000) { 135 'debt_burden' 136 0.75
  ```
- **Génération 2, `source_type = 'dila'`** (6c2dcc7, 2026-03-16, jusqu'à 3d4b81f, 2026-03-25) : appel de l'API DILA `SearchBodaccRequest`, et ajout de `operational_failure` et `fraud` (code) ; aucune ligne `dila` en dev. Que rien n'ait été écrit est supposé : le commentaire actuel dit que l'API ne sert pas le fonds BODACC.
  `git show 6c2dcc7:app/Services/LegifranceService.php | grep -n -E "SearchBodaccRequest\(|'dila'|'operational_failure' =>|'fraud' =>"` ; `sed -n '20,22p' app/Services/LegifranceService.php`
  ```
  76 'operational_failure' => [   101 'fraud' => [   151 $request = new SearchBodaccRequest($company->siren);   210 'source_type' => 'dila',
  20 ⚠️ `enrichCompany()` n'utilise PAS l'API DILA Legifrance : le fonds BODACC n'existe pas sur   21 son endpoint `/search` …
  ```
- **Génération 3, `source_type = 'bodacc_local'`** (3d4b81f, 2026-03-25) : mots-clés sur le texte des annonces en base (Q3) ; première ligne le 2026-04-01 12:00:17 (code, dev).
  `git show 3d4b81f:app/Services/LegifranceService.php | grep -n "bodacc_local"`
  ```
  184 'source_type' => 'bodacc_local',
  ```
- Lignes par génération, raison et confiance (dev) : génération 1, 20828 lignes pour 16751 entreprises, du 2025-12-07 18:25:22 au 2026-03-15 13:00:23 ; génération 3, 24191 lignes pour 24182 entreprises (24175 avant le passage du 2026-10-20) ; aucune ligne `dila` ; `market_loss` et les cinq autres valeurs de l'ENUM n'apparaissent jamais.
  `echo "SELECT source_type, reason, confidence, COUNT(*), MIN(created_at), MAX(created_at) FROM difficulty_reasons GROUP BY 1, 2, 3 ORDER BY 1, 4 DESC; SELECT source_type, COUNT(*), COUNT(DISTINCT company_id) FROM difficulty_reasons GROUP BY 1; SELECT SUM(reason = 'market_loss'), SUM(reason IN ('competition','mismanagement','structural','external_shock','other')) FROM difficulty_reasons;" | DEV`
  ```
  bodacc insolvency 0.95 13678 · liquidity_crisis 0.90 6401 · debt_burden 0.85 654 · insolvency 0.80 89 · debt_burden 0.75 6
  bodacc_local insolvency 0.95 23831 · insolvency 0.75 335 · debt_burden 0.75 14 · debt_burden 0.95 11
  bodacc 20828 16751 · bodacc_local 24191 24182
  0  0
  ```
- Aucune entreprise ne passe d'une génération à l'autre ; une entreprise de génération 1 a 1 à 3 raisons, une de génération 3 presque toujours une (dev). Cause : le filtre `success` empêche toute reprise (Q5).
  `echo "SELECT CASE WHEN g1 > 0 AND g3 > 0 THEN 'les_deux' WHEN g1 > 0 THEN 'bodacc_seul' ELSE 'bodacc_local_seul' END, COUNT(*) FROM (SELECT company_id, SUM(source_type='bodacc') g1, SUM(source_type='bodacc_local') g3 FROM difficulty_reasons GROUP BY 1) t GROUP BY 1; SELECT gen, nb, COUNT(*) FROM (SELECT company_id, MIN(source_type) gen, COUNT(*) nb FROM difficulty_reasons WHERE deleted_at IS NULL GROUP BY 1) t GROUP BY 1, 2;" | DEV`
  ```
  bodacc_seul 16751 · bodacc_local_seul 24182
  bodacc 1 12787 · bodacc 2 3851 · bodacc 3 113 · bodacc_local 1 24173 · bodacc_local 2 9
  ```
- `detected_date` est NULL dans les trois générations, le `$fillable` fautif datant de la création du modèle (Q2) (dev, code).
  `echo "SELECT SUM(detected_date IS NOT NULL), SUM(source_url IS NOT NULL), COUNT(*) FROM difficulty_reasons;" | DEV`
  ```
  0  0  45019
  ```

## Q7 — Mesures de prod

- 47639 lignes, 10,06 Mo ; `source_url`, `detected_date` et `deleted_at` à 0 ; `reason`, `confidence`, `source_type` et `source_excerpt` sur les 47639 ; `created_at` du 2025-12-07 18:25:22 au 2026-10-18 12:00:04 ; `updated_at` à partir du 2025-12-08 21:12:02 (prod).
  `grep '^difficulty_reasons' database/audit/mesures-prod-2026-10-20.txt`
  ```
  {"lignes":47639,"taille_mo":10.06,"colonnes":{…"reason":47639,"confidence":47639,"source_type":47639,"source_url":0,"source_excerpt":47639,"detected_date":0,…"deleted_at":0},"dates":{"detected_date":[null,null],"created_at":["2025-12-07 18:25:22","2026-10-18 12:00:04"],"updated_at":["2025-12-08 21:12:02","2026-10-18 12:00:04"],…}}
  ```
- Dev à la mesure : 45019 lignes pour 40933 entreprises, dont 43465 créées avant le 2026-08-17 14:08:05 (dev).
  `echo "SELECT COUNT(*), COUNT(DISTINCT company_id), SUM(created_at < '2026-08-17 14:08:05') FROM difficulty_reasons;" | DEV`
  ```
  45019  40933  43465
  ```
- Ne sont pas mesurés en prod : la répartition par génération et par raison, le nombre de raisons par entreprise, les entreprises en échec (supposé : seulement connus en dev ; requêtes proposées à la fusion). Que la prod contienne au moins les 20828 lignes de génération 1 est supposé (copie de prod, aucune suppression : `deleted_at` à 0).

## Q8 — Fiabilité

- **`detected_date` vide à 100 %** (0 sur 47639 en prod) ; cause : `$fillable` porte `detected_at` et non `detected_date` (Q2) (prod, code).
- **`source_url` vide à 100 %** (0 sur 47639 en prod) ; cause : aucun écrivain ne la remplit (prod, code).
- **Échecs d'ENUM** : `fraud` et `operational_failure` font échouer l'écriture ; l'entreprise reste en `failed` et repart chaque jour ; une raison cherchée après la valeur refusée n'est pas écrite (Q3) (code, dev). En dev, 2 entreprises, dont la seule raison détectée est `fraud` (aucune ligne en base). Le mot « fraude » y fait partie, pour 5244, d'un mot plus long autre que « fraudes », pour 11231, du mot « fraudes » (dev ; texte non sorti). En prod, non mesuré.
  `echo "SELECT company_id, SUM(error_message REGEXP 'fraudes[^a-z]'), SUM(error_message REGEXP 'fraude[a-rt-z]'), COUNT(*) FROM enrichment_logs WHERE source_type = 'legifrance' AND status = 'failed' GROUP BY 1;" | DEV`
  ```
  5244   0  11  11
  11231 11   0  11
  ```
- **Deux sens pour une même colonne** : en génération 1, `liquidity_crisis` veut dire « a eu une annonce de redressement » et `debt_burden` « a eu une sauvegarde » ; en génération 3, c'est une détection de mots-clés, à 99,9 % `insolvency` (24166 sur 24191) (Q6) (code, dev).
- **`insolvency` suit presque la catégorie** : hors entreprise 7, 37833 des 43794 entreprises qui ont une annonce `liquidation` ou `judicial_recovery` ont « cessation des paiements » dans au moins une annonce, phrase qui donne `insolvency` à 0.95 ; `insolvency` fait 37933 des 45019 lignes (84 %) (dev). Écart A/B tranché : les 43794 / 37833 de B excluent l'entreprise 7 (43795 / 37834 avec elle).
  `echo "SELECT COUNT(DISTINCT a.company_id), COUNT(DISTINCT IF(a.content LIKE '%cessation des paiements%', a.company_id, NULL)) FROM bodacc_announcements a WHERE a.category IN ('liquidation','judicial_recovery') AND a.company_id <> 7; SELECT SUM(reason = 'insolvency'), COUNT(*) FROM difficulty_reasons;" | DEV`
  ```
  43794  37833
  37933  45019
  ```
- **Raisons figées à la première analyse réussie** (Q5) et absentes pour les annonces rangées chez l'entreprise au SIREN vide, que la sélection exclut (voir `procedure_timeline.md` Q3) (dev, code).
- **Cibles sans raison** : 3869 des 44780 cibles de dev (3885 avant le passage du 2026-10-20) (dev).
  `echo "SELECT SUM(dr.company_id IS NULL), SUM(dr.company_id IS NOT NULL) FROM companies c LEFT JOIN (SELECT DISTINCT company_id FROM difficulty_reasons WHERE deleted_at IS NULL) dr ON dr.company_id = c.id WHERE c.is_target = 1 AND c.deleted_at IS NULL;" | DEV`
  ```
  3869  40911
  ```

## Q9 — Conséquences

- **Carte « Raisons des difficultés » de la fiche** : « Détecté le » ne s'affiche jamais (D1) ; « Insolvabilité » à 95 % de confiance s'affiche pour la plupart des entreprises en liquidation ou en redressement ; une entreprise de génération 1 affiche « Crise de trésorerie » à 90 % ou « Endettement excessif » à 85 % pour un redressement ou une sauvegarde ; la source s'affiche brute, `bodacc` ou `bodacc_local` (Q4 D1, Q8) (code, dev).
  `sed -n '69p;74p;94p' resources/js/components/entreprise-details/DifficultyReasonsCard.tsx`
  ```
  69 label: "Insolvabilité",   74 label: "Crise de trésorerie",   94 label: "Endettement excessif",
  ```
- **Valorisation**, recalculée chaque nuit : moins 5 % par raison ; 3964 entreprises de génération 1 (3851 + 113) ont 2 ou 3 raisons et perdent 10 à 15 %, une entreprise de génération 3 perd 5 % (Q4 D4, Q6) (code, dev). Que des entreprises de même situation soient concernées des deux côtés est supposé (non mesuré).
- **Score Reprise, critère « Gravité des difficultés »** (10 points), calculé une fois : la note dépend du nombre de raisons, donc de la génération, et retire 2 points dès qu'il y a `insolvency` (Q4 D2) (code).
- **Admin** : « cibles analysées (raisons de difficulté) » compte les cibles qui ont au moins une raison, pas celles analysées sans résultat (10378 entreprises en `success` sans raison) ; les journaux `failed` ne sont pas comptés comme erreurs (voir la trouvaille `status = 'error'` de la fusion) (code, dev).
- **Mes données** : la page calcule un comptage des raisons que rien n'affiche (Q4 D5) (code).
- **Cron** : `enrich:legifrance` produit chaque jour les mêmes 2 `failed` et les mêmes 2 `partial` (Q5) (dev).

## Q10 — Ce que casse le chantier (suppression de `source_url`, réparation de `detected_date`)

Relevé du 2026-10-20 vers 20:00 UTC, au commit `19a0fee` (code inchangé depuis `b19208b`).

- `source_url` n'a ni écrivain ni lecteur : absente du `$fillable` (Q2), du contrôleur de la fiche, de la carte, des types front et des tests ; les tests n'insèrent que `company_id` et `reason` ; aucun cache ni cron ne la lit (code).
  `git grep -n source_url -- app/Models/DifficultyReason.php app/Services/LegifranceService.php app/Http/Controllers/Company/CompanyEnrichmentController.php resources/js/components/entreprise-details/DifficultyReasonsCard.tsx resources/js/pages/EntrepriseDetails.tsx tests; echo "rc=$?"` ; `grep -n -E "DB::table\('difficulty_reasons'\)->insert" tests/Feature/Scoring/ScorersGoldenTest.php`
  ```
  rc=1
  196 ['company_id' => $companyId, 'reason' => $raison]   356 ['company_id' => $companyId, 'reason' => 'insolvency']
  ```
- `detected_date` n'est lue que par la fiche (« Détecté le ») ; aucune requête ne la filtre ni ne la trie, l'index `difficulty_reasons_detected_date_index` ne sert donc pas ; ni score ni valorisation ne la lisent ; l'écrivain la passe déjà (code). La réparation (#298) ne touche que le modèle ; les lignes existantes restent vides, sauf à les dater, par exemple depuis `created_at` : une raison n'est presque jamais réécrite (4546 lignes de dev réécrites, toutes le 2025-12-08 vers 21:12, Q5 ; en prod, aucun journal `legifrance` des 30 derniers jours n'a de mise à jour, PM8a), et `created_at` comme `now()` de l'écrivain sont en UTC, fuseau de l'app (code).
  `git grep -n detected_date -- app resources/js` ; `grep -n "'timezone'" config/app.php`
  ```
  config/app.php:68 'timezone' => 'UTC',
  app/Http/Controllers/Company/CompanyEnrichmentController.php:43 · app/Services/LegifranceService.php:186
  resources/js/components/entreprise-details/DifficultyReasonsCard.tsx:11, 157, 159 · resources/js/pages/EntrepriseDetails.tsx:30
  ```
- Préalable : aucun pour `source_url`, vide en prod (0 sur 47639 le matin, Q7).
- Purge restreinte de `bodacc_announcements` (son fichier, Q10) : 6 raisons, dont 4 chez des cibles, perdraient toute annonce source ; la valorisation de ces cibles gagnerait 5 % par raison retirée, si on les retire (dev).

## Mesures de production du 2026-10-20 (soir)

Sources prod et dev, et borne de la copie : en-tête de la même section dans `bodacc_announcements.md`. Les mentions « non mesuré en prod » des sections précédentes datent du matin : les mesures ci-dessous les remplacent.

- **PM6, raisons par génération, raison et confiance** : la génération par catégorie (`bodacc`) est identique en prod et en dev, 20828 lignes aux mêmes dates : ce qui était supposé en Q7 est confirmé. Génération par mots-clés (`bodacc_local`) : prod 26814 lignes (`insolvency` 0,95 26399, 0,75 387, `debt_burden` 0,75 15, 0,95 13), dev 24191. Aucune ligne `dila`, aucune `market_loss` ni aucune des cinq autres valeurs de l'ENUM en prod non plus. `insolvency` fait 40553 des 47642 lignes (85,1 % ; dev 84,3 %) et 99,9 % de la génération par mots-clés. 47642 lignes, 3 de plus que le matin, créées par le passage du 2026-10-20 (dernière à 12:00:04).
  `grep -h '^PM6' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
  ```
  prod  bodacc insolvency 0.95 13678 · liquidity_crisis 0.90 6401 · debt_burden 0.85 654 · insolvency 0.80 89 · debt_burden 0.75 6
  prod  bodacc_local insolvency 0.95 26399 (… 2026-10-20 12:00:04) · insolvency 0.75 387 · debt_burden 0.75 15 · debt_burden 0.95 13
  dev   bodacc : identique · bodacc_local insolvency 0.95 23831 · insolvency 0.75 335 · debt_burden 0.75 14 · debt_burden 0.95 11
  ```
- **PM8a, journaux `legifrance` des 30 derniers jours** : prod `success 2751 journaux, 2751 entreprises, 30 jours · failed 60, 2 entreprises, 30 jours, tous en échec d'ENUM sur reason · partial 60, 2 entreprises, 30 jours, tous « Aucune annonce BODACC en base »` ; dev `success 1789 sur 10 jours · failed 22, 2 entreprises, 11 jours · partial 22, 2 entreprises`. Confirmé en prod (Q8 : « non mesuré ») : chaque jour, 2 entreprises échouent sur l'ENUM et 2 autres repassent sans annonce à contenu (en dev, les entreprises 5244 et 11231, puis 1 et 2 ; les mêmes en prod est supposé, la mesure ne sort pas les identifiants). Le passage a tourné et réussi chacun des 30 jours, le 2026-10-19 compris : ce jour-là il n'a créé aucune raison (Q5), cause toujours inconnue (comptes par jour non mesurés).
  `grep -h '^PM8a' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt | grep legifrance`
  ```
  prod  legifrance success 2751 2751 30 · failed 60 2 30 60 0 0 0 · partial 60 2 30 0 60 0 0   (du 2026-09-21 12:00:03 au 2026-10-20 12:00:04)
  dev   legifrance success 1789 1789 10 · failed 22 2 11 22 0 0 0 · partial 22 2 11 0 22 0 0
  ```
- La page Admin ne compte pas ces échecs : elle cherche `status = 'error'`, valeur absente de l'ENUM `success`, `failed`, `partial` des journaux (code).
  `grep -n "'error'" app/Services/AdminStatusService.php` ; `grep -n "enum('status'" database/migrations/2025_12_07_120006_create_enrichment_logs_table.php`
  ```
  41 $recentErrors = EnrichmentLog::where('status', 'error')   152 … FROM enrichment_logs WHERE status = 'error'
  22 $table->enum('status', ['success', 'failed', 'partial'])->default('success');
  ```
- **PM8b, échecs d'ENUM, toutes dates** : prod `66 journaux, 2 entreprises, du 2026-09-18 12:00:04 au 2026-10-20 12:00:04` ; dev `22, 2, du 2026-09-25 au 2026-10-20`. Le début est borné par `logs:purge` (Q5 de `procedure_timeline.md`), qui ne garde que le dernier journal par entreprise et par source au-delà de 30 jours : que les échecs soient plus anciens est supposé.
  `grep -h '^PM8b' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
  ```
  prod  PM8b 66 2 2026-09-18 12:00:04 2026-10-20 12:00:04
  dev   PM8b 22 2 2026-09-25 12:00:04 2026-10-20 12:00:03
  ```
- **AJ2, raisons par entreprise et par génération** : prod `bodacc 1 → 12787, 2 → 3851, 3 → 113 · bodacc_local 1 → 26792, 2 → 11` ; dev `identique pour bodacc · bodacc_local 24173 et 9`. Confirmé : en prod, 3964 entreprises de la génération par catégorie ont 2 ou 3 raisons et perdent 10 à 15 % de valorisation, contre 11 de la génération par mots-clés (Q9).
  `grep -h '^AJ2' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
- Complément de dev, le soir : les 3869 cibles sans raison (Q8) ont toutes un journal `legifrance` en `success` : la page Admin, qui ne compte que les cibles à raison (Q9), en oublie autant parmi les 44780 analysées (dev).
  `echo "SELECT COUNT(*), SUM(EXISTS (SELECT 1 FROM enrichment_logs l WHERE l.company_id = c.id AND l.source_type = 'legifrance' AND l.status = 'success')) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL AND NOT EXISTS (SELECT 1 FROM difficulty_reasons d WHERE d.company_id = c.id AND d.deleted_at IS NULL);" | DEV`
  ```
  3869  3869
  ```
- **AJ3, entreprises jamais reprises** : prod `legifrance : 54605 entreprises analysées, 2167 ont reçu une annonce après leur premier succès, 2074 une procédure collective` ; dev `51311 · 1701 · 1608` (Q5). Confirmé et aggravé : en prod, 2074 entreprises (3,8 % des analysées) ont une procédure que leurs raisons n'ont jamais lue.
  `grep -h '^AJ3' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt | grep legifrance`
  ```
  prod  AJ3 legifrance 54605 2167 2074
  dev   AJ3 legifrance 51311 1701 1608
  ```
