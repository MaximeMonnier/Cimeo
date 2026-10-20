# procedure_timeline

Preuves de l'étape 3 (fusion des relevés A et B) de `database/audit/METHODE.md`, commandes relancées le
2026-10-20 entre 12:50 et 13:45 UTC, au commit `b19208b`, depuis la racine du dépôt.

- `DEV` : `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`, en `SELECT` seulement ; sans l'option, un littéral accentué ne trouve rien (preuve dans `bodacc_announcements.md`). `TINKER` : `docker compose exec -T app php artisan tinker --execute '…'`, sans écriture.
- Base : **dev**, **prod** (`database/audit/mesures-prod-2026-10-20.txt`, vers 08:10 UTC) ou **code**. Le passage de `enrich:boamp` du 2026-10-20 à 11:00 UTC a ajouté 246 événements en dev après les relevés A et B : leurs chiffres se retrouvent en bornant à `created_at < '2026-10-20 11:00:00'` (« avant le passage »).

## Q1 — Schéma

- Colonnes, ENUM, clés étrangères et index (dev) : `company_id` en cascade, `related_officer_id` en `SET NULL` vers `company_officers` ; aucun index unique hors la clé primaire, ni sur `(company_id, event_type, event_date)`, la clé de l'écrivain.
  `echo "SHOW CREATE TABLE procedure_timeline\G" | DEV`
  ```
  `procedure_type` enum('sauvegarde','redressement','liquidation') DEFAULT NULL,
  `event_type` enum('liquidation_judgment','recovery_judgment','safeguard_judgment','procedure_opening','procedure_closure','procedure_conversion','plan_adoption','plan_termination','judgment_date','appointment_date','administrator_change','closing_date','continuation_decision','asset_sale','distribution_date','other') NOT NULL,
  `event_date` date NOT NULL, `details` text, `related_officer_id` bigint unsigned DEFAULT NULL, `source` varchar(255) DEFAULT NULL, `source_url` text,
  `created_at`, `updated_at`, `deleted_at` timestamp NULL DEFAULT NULL,
  KEY procedure_timeline_related_officer_id_foreign · KEY procedure_timeline_company_id_index · KEY procedure_timeline_event_date_index · KEY procedure_timeline_event_type_index
  FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE · FOREIGN KEY (`related_officer_id`) REFERENCES `company_officers` (`id`) ON DELETE SET NULL
  ```
- Aucun doublon réel sur `(company_id, event_type, event_date)` (dev).
  `echo "SELECT COUNT(*) FROM (SELECT company_id, event_type, event_date, COUNT(*) n FROM procedure_timeline GROUP BY 1, 2, 3 HAVING n > 1) t;" | DEV`
  ```
  0
  ```
- Trois migrations (code) : la création, dont l'ENUM `event_type` à 8 valeurs ne contient aucun des 8 types que le code écrit aujourd'hui ; son extension à 16 valeurs ; l'ajout de `deleted_at`. Aucune n'a été modifiée après coup.
  `git log --follow --format='%h %ad %s' --date=iso -- <migration>` ; `sed -n '26,36p' database/migrations/2025_12_07_120003_create_procedure_timeline_table.php | tr -d ' \n'` ; `grep -n -E "index\(|foreign" database/migrations/2025_12_07_120003_create_procedure_timeline_table.php`
  ```
  2025_12_07_120003_create_procedure_timeline_table          4f5c592 2025-12-07 19:17:57 +0100
  2025_12_07_192058_update_procedure_timeline_event_types    77e5053 2025-12-08 22:26:27 +0100
  2026_04_01_000000_add_soft_deletes_to_difficulty_reasons_and_procedure_timeline   663fb60 2026-04-01 23:13:18 +0200
  $table->enum('event_type',['judgment_date','appointment_date','administrator_change','closing_date','continuation_decision','asset_sale','distribution_date','other']);
  16 foreignId('company_id')…onDelete('cascade') · 44 foreignId('related_officer_id')…constrained('company_officers')->onDelete('set null') · 53-55 index company_id, event_date, event_type
  ```
- En prod, mêmes colonnes dans le même ordre (prod) ; types et index identiques à la dev (supposé : `information_schema` de prod non lu).
  `grep '^procedure_timeline' database/audit/mesures-prod-2026-10-20.txt`
  ```
  "colonnes":{"id","company_id","procedure_type","event_type","event_date","details","related_officer_id","source","source_url","created_at","updated_at","deleted_at"}
  ```

## Q2 — Modèle

- `App\Models\ProcedureTimeline` : `$table = 'procedure_timeline'` (la convention donnerait `procedure_timelines`), `$fillable` des 8 colonnes de données, `$casts` `event_date`, `SoftDeletes`, `HasFactory` sans factory, relation `company()` ; aucune relation pour `related_officer_id` (code).
  `cat -n app/Models/ProcedureTimeline.php` ; `ls database/factories | grep -i -c timeline`
  ```
  14 protected $table = 'procedure_timeline';
  16 $fillable = ['company_id','procedure_type','event_type','event_date','details','related_officer_id','source','source_url'];
  27 $casts = ['event_date' => 'date'];   12 use HasFactory, SoftDeletes;   34 public function company(): BelongsTo
  0
  ```
- `Company::booted()` : la suppression douce d'une entreprise supprime en douceur ses événements, sa purge les supprime pour de bon, sa restauration les restaure (code).
  `sed -n '16,33p' app/Models/Company.php`
  ```
  19 if ($company->isForceDeleting()) {   22 $company->procedureTimeline()->withTrashed()->forceDelete();
  26 $company->procedureTimeline()->delete();   32 $company->procedureTimeline()->withTrashed()->restore();
  ```
- Valeurs écrites et schéma (code) : les 8 types produits sont dans l'ENUM ; `event_date` vaut la date de l'annonce, ou `now()` si elle manque ; `procedure_type`, `related_officer_id` et `source_url` ne sont écrits par aucune version (seul 77e5053 mentionne `related_officer_id`, dans `$fillable`).
  `sed -n '102p;119,121p;156,169p' app/Services/ProcedureTimelineService.php` ; `git log --format='%h %ad' --date=short -S"related_officer_id" -- app`
  ```
  102 $dateAnnonce = $annonce->date ? Carbon::parse($annonce->date) : now();
  156 'liquidation' => 'liquidation_judgment', 157 'judicial_recovery' => 'recovery_judgment', 158 'safeguard' => 'safeguard_judgment'
  165-169 liquidation_judgment, recovery_judgment, safeguard_judgment, procedure_conversion, plan_termination (+ procedure_opening l.127, procedure_closure l.135, plan_adoption l.143)
  77e5053 2025-12-08
  ```
- Premières versions : à d833f78 (2025-12-07), `$fillable` portait `description`, `court_name` et `case_number`, colonnes absentes, et pas `details` ; 77e5053 l'a corrigé (code). Les 8913 événements créés avant le 2025-12-10 ont pourtant tous un `details`, et ils ont été créés avant le commit 77e5053 (21:26:27 UTC le 2025-12-08) : le code exécuté n'était pas celui des commits (dev, code ; cause supposée). Écart A/B : aucun, A compte les 8913 lignes, B les 3 du 2025-12-07.
  `git show d833f78:app/Models/ProcedureTimeline.php | grep -n -E "'(description|court_name|case_number|details)'"` ; `git show 77e5053:app/Models/ProcedureTimeline.php | grep -n "'details'"` ; `echo "SELECT DATE(created_at), COUNT(*), SUM(details IS NULL OR details = ''), MIN(created_at), MAX(created_at) FROM procedure_timeline WHERE created_at < '2025-12-10' GROUP BY 1;" | DEV`
  ```
  19: 'description',  20: 'court_name',  21: 'case_number',
  20: 'details',
  2025-12-07  3     0  2025-12-07 19:21:17  2025-12-07 19:21:27
  2025-12-08  8910  0  2025-12-08 18:20:13  2025-12-08 20:40:50
  ```

## Q3 — Écrivains

- **W1, `ProcedureTimelineService::enrichCompany()`** : `updateOrCreate` sur `(company_id, event_type, event_date)`, avec `details` et `source = 'bodacc'` ; journal `success` si au moins un événement, `partial` sinon, `failed` sur exception (code).
  `sed -n '50,61p;65,73p;82p' app/Services/ProcedureTimelineService.php`
  ```
  51 ProcedureTimeline::updateOrCreate(['company_id' => $company->id, 'event_type' => …, 'event_date' => …], ['details' => $eventData['description'], 'source' => 'bodacc']);
  67 $added > 0 ? 'success' : 'partial',   71 $added === 0 ? 'No timeline events found in BODACC announcements' : null,
  82 $this->logEnrichment($company, 'failed', 0, 0, 0, $e->getMessage(), $startTime);
  ```
- Règles d'extraction, sur **toutes** les annonces de l'entreprise triées par date (code) : la catégorie donne le jugement, à défaut le texte (`liquidation`, `redressement`, `sauvegarde`, `conversion`, `résolution`) ; « ouverture » donne `procedure_opening` seulement sans autre type ; « clôture » donne `procedure_closure` ; « plan de » **ou** la sous-chaîne « plan » donne `plan_adoption`, décrit « Adoption d'un plan de redressement » ; dédoublonnage sur type et date ; `details` = libellé, plus « - Tribunal: … » et « - RG: … » tirés du texte en minuscules.
  `sed -n '93,147p;221,231p' app/Services/ProcedureTimelineService.php`
  ```
  93 $query = $company->bodaccAnnouncements()->orderBy('date');   101 $content = strtolower($annonce->content ?? '');
  107 $description = $this->buildEventDescription($eventType, $annonce);   108 $courtName = $this->extractCourtName($content);   112 $description .= " - Tribunal: {$courtName}";   115 $description .= " - RG: {$caseNumber}";
  125 if (str_contains($content, 'ouverture') && !$eventType) {   133 if (str_contains($content, 'clôture')) {
  141 if (str_contains($content, 'plan de') || str_contains($content, 'plan')) {   145 'description' => "Adoption d'un plan de redressement",
  227 $key = $event['event_type'] . '_' . $event['event_date'];
  ```
- **Déclencheur** : `enrich:boamp`, tous les jours à 13:00 Europe/Paris, `withoutOverlapping(120)` (code).
  `sed -n '403,406p' bootstrap/app.php` ; `docker compose exec -T app php artisan schedule:list | grep enrich:boamp`
  ```
  403 $schedule->command('enrich:boamp') ->dailyAt('13:00') ->timezone('Europe/Paris') ->withoutOverlapping(120)
  0 13 * * * php artisan enrich:boamp
  ```
- **Sélection** : entreprises non supprimées qui ont au moins une annonce et un SIREN non vide (l'entreprise au SIREN vide est exclue), sans journal `boamp` en `success` ; `--force` et `--siren` lèvent ce filtre, aucun cron ne les passe ; parcours par `chunk(100)` (code).
  `sed -n '37,52p;89p' app/Console/Commands/EnrichFromBoampCommand.php`
  ```
  38 ->whereHas('bodaccAnnouncements')   39 ->whereNotNull('siren')   40 ->where('siren', '!=', '');
  42 if ($siren = $this->option('siren')) {   46 if (!$this->option('force')) {   48 $query->whereDoesntHave('enrichmentLogs', fn … ->where('source_type', 'boamp')->where('status', 'success'));
  89 $query->chunk(100, function ($companies) use (…) {
  ```
- `chunk()` pagine par `offset` et relance la requête à chaque page ; ici, chaque `success` fait sortir l'entreprise de l'ensemble filtré, donc la page suivante saute des entreprises non traitées (code). Écart A/B tranché : le mécanisme est lu dans le code (A) ; l'effet mesuré est le délai de Q5 ; que tout ce délai vienne de là est supposé (B : non tracé passage par passage).
  `sed -n '38,56p;74,75p' vendor/laravel/framework/src/Illuminate/Database/Concerns/BuildsQueries.php`
  ```
  48 $offset = (($page - 1) * $count) + intval($skip);   56 $results = $this->offset($offset)->limit($limit)->get();   75 } while ($countResults == $count);
  ```
- **W2, suppression et restauration** par `Company::booted()` : `DELETE /api/companies/{siren}/untrack` (entreprise `manual` non cible), `companies:purge --days=90` (le 1er du mois à 03:30), restauration par `upsertFromDto()` d'une entreprise en corbeille. En prod, `deleted_at` vaut 0 dans `companies` et dans la table (code, prod).
  `sed -n '194,203p' app/Http/Controllers/MesDonneesController.php` ; `sed -n '620,621p' app/Repository/CompanyRepository.php` ; `grep -E '^(companies|procedure_timeline)' database/audit/mesures-prod-2026-10-20.txt | grep -o '"deleted_at":[0-9]*'`
  ```
  194 $company = Company::where('siren', $siren)->where('source', 'manual')->firstOrFail();   197 if ($company->is_target) {   199 $company->update(['source' => 'bodacc']);   201 $company->delete();
  620 if ($company->trashed()) {   621 $company->restore();
  "deleted_at":0   "deleted_at":0
  ```
- **W3** : la clé étrangère `SET NULL` jouerait aux suppressions de `company_officers` par l'annuaire et Pappers ; `related_officer_id` est NULL partout (code, prod).
  `sed -n '276,278p' app/Services/AnnuaireEntreprisesService.php` ; `sed -n '226,228p' app/Services/PappersService.php`
  ```
  276 CompanyOfficer::where('company_id', $company->id)  277 ->where('source', 'annuaire')  278 ->delete();
  226 CompanyOfficer::where('company_id', $company->id)  227 ->where('source', 'pappers')  228 ->delete();
  ```
- Rien d'autre n'écrit la table hors des tests (`ScorersGoldenTest`, base de test) ; `enrichCompanies()` du trait `EnrichesCompaniesBatch` n'a aucun appelant ; ancien écrivain : `BoampService`, de d833f78 à son renommage par 3487639 (code).
  `git grep -n -E "procedure_timeline|ProcedureTimeline" -- tests database/seeders database/factories` ; `git grep -n -E "enrichCompanies\(" -- app routes bootstrap tests | grep -v 'function enrichCompanies'` ; `git log --follow --format='%h %ad %s' --date=short -- app/Services/ProcedureTimelineService.php | tail -2`
  ```
  tests/Feature/Scoring/ScorersGoldenTest.php:238, 244, 357 (DB::table('procedure_timeline')->insert)
  app/Services/PappersService.php:32 (commentaire) · app/Services/Traits/EnrichesCompaniesBatch.php:9 (commentaire)
  77e5053 2025-12-08 … · d833f78 2025-12-07 service legigrance et boamp affichage front donne enrichie
  ```

## Q4 — Lecteurs

- **L1, fiche** : `CompanyEnrichmentController::show` rend les événements non supprimés par date décroissante, `description` = `details`, et le même `court_name` / `case_number` (tirés de la dernière annonce non vide, voir `bodacc_announcements.md` R3) sur chaque événement ; route `GET /api/companies/{company}/enrichment` → `EntrepriseDetails.tsx` → `ProcedureTimelineCard` (8 libellés ; tribunal et « RG » affichés s'ils existent) ; `enrichment_stats.has_timeline` (code).
  `sed -n '49,59p;154p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ; `sed -n '424,425p' resources/js/pages/EntrepriseDetails.tsx` ; `grep -n -E "court_name|case_number" resources/js/components/entreprise-details/ProcedureTimelineCard.tsx` ; `grep -c -E "^\s+(liquidation_judgment|recovery_judgment|safeguard_judgment|procedure_opening|procedure_closure|procedure_conversion|plan_adoption|plan_termination|judgment_date|appointment_date|other)\s*:" resources/js/components/entreprise-details/ProcedureTimelineCard.tsx`
  ```
  49 $procedureTimeline = $company->procedureTimeline()->orderBy('event_date', 'desc')->get()   56 'description' => $event->details,   57 'court_name' => $courtName,   58 'case_number' => $caseNumber,
  154 'has_timeline' => $procedureTimeline->isNotEmpty(),
  424 {enrichmentData.procedure_timeline.length > 0 && (   425 <ProcedureTimelineCard events={enrichmentData.procedure_timeline} />
  71 {event.court_name && (   77 {event.case_number && (   80 RG {event.case_number}
  8
  ```
- **L2, confiance du score** : `scoring:calculate` charge `procedureTimeline` ; une timeline non vide ajoute un point de donnée (code).
  `sed -n '43,47p' app/Console/Commands/CalculateOpportunityScoresCommand.php` ; `sed -n '86p' app/Services/Scoring/OpportunityScorer.php`
  ```
  43 ->with(['difficultyReasons', 'procedureTimeline', 'financialData']);
  86 if ($company->relationLoaded('procedureTimeline') && $company->procedureTimeline->isNotEmpty()) $dataPoints++;
  ```
- **L3, critère « Fraîcheur de la procédure »** : date du dernier événement, quel que soit son type, ou `companies.procedure_date` sans timeline ; 15 points sur les 100 du score Reprise, écrit dans `opportunity_scores` (code).
  `sed -n '18,25p;35p;48,55p' app/Services/Scoring/Criteria/TimelineCriterion.php` ; `sed -n '20,27p' app/Services/Scoring/OpportunityScorer.php`
  ```
  18 $latestEvent = $company->procedureTimeline()->orderBy('event_date', 'desc')->first();   24 if ($company->procedure_date) {   35 return $this->scoreByDate($latestEvent->event_date);
  49 $monthsSince < 3 => [15, …] · 50 < 6 => 14 · 51 < 12 => 12 · 52 < 18 => 10 · 53 < 24 => 8 · 54 < 36 => 6 · 55 default => 4
  21 SectorCriterion 30 · 22 SizeCriterion 20 · 23 HealthCriterion 25 · 24 TimelineCriterion 15 · 25 DifficultyCriterion 10 · 27 Total max : 100 points
  ```
- **L4, admin** : `with_timeline` compte les cibles qui ont au moins un événement non supprimé, libellé « cibles avec timeline procédure » ; cache `admin.status.aggregates` de 600 s, recalculé toutes les 4 min par `admin:warm-status` (code).
  `sed -n '84p;89p;181p' app/Services/AdminStatusService.php` ; `sed -n '19p;26p' app/Services/AdminStatusService.php` ; `sed -n '319,320p' bootstrap/app.php`
  ```
  84 SUM(c.deleted_at IS NULL AND c.is_target = 1 AND pt.company_id IS NOT NULL) AS with_timeline,   89 LEFT JOIN (SELECT DISTINCT company_id FROM procedure_timeline WHERE deleted_at IS NULL) pt
  181 'procedure_timeline' => ['label' => 'cibles avec timeline procédure', …]
  19 const AGGREGATES_TTL = 600;   26 Cache::remember(CacheKeys::ADMIN_STATUS_AGGREGATES, self::AGGREGATES_TTL, …
  319 $schedule->command('admin:warm-status')   320 ->everyFourMinutes()
  ```
- Aucun export, aucune valorisation, aucun autre cache ne lit la table (code).
  `git grep -n -E "procedure_timeline|procedureTimeline|ProcedureTimeline" -- app | awk -F: '{print $1}' | sort -u`
  ```
  CompanyEnrichmentController.php · CalculateOpportunityScoresCommand.php · EnrichFromBoampCommand.php · Company.php · ProcedureTimeline.php · AdminStatusService.php · OpportunityScorer.php · TimelineCriterion.php · ProcedureTimelineService.php
  ```

## Q5 — Fraîcheur

- Une entreprise passée en `success` n'est plus jamais reprise : avant le passage du 2026-10-20, sur 44820 entreprises traitées, 1769 ont reçu une annonce après leur premier succès, dont 1675 une procédure collective (dev).
  `DEV < q_stale.sql` (borné à 11:00 UTC) : `SELECT l.source_type, COUNT(*), SUM(a.derniere_annonce > l.premier_succes), SUM(a.derniere_collective > l.premier_succes) FROM (SELECT company_id, source_type, MIN(created_at) premier_succes FROM enrichment_logs WHERE source_type IN ('boamp','legifrance') AND status = 'success' AND created_at < @t GROUP BY 1, 2) l JOIN (SELECT company_id, MAX(created_at) derniere_annonce, MAX(IF(is_collective_procedure = 1, created_at, NULL)) derniere_collective FROM bodacc_announcements WHERE created_at < @t GROUP BY 1) a ON a.company_id = l.company_id JOIN companies c ON c.id = l.company_id AND c.deleted_at IS NULL GROUP BY 1;`
  ```
  boamp  44820  1769  1675     (actuel : 44915  1769  1675)
  ```
- Vu par annonce : 1812 procédures collectives n'ont pas l'événement que produit leur catégorie et appartiennent à une entreprise déjà en `success` avant leur arrivée (1237 `liquidation` dans 1142 entreprises, 533 `judicial_recovery` dans 525, 42 `safeguard` dans 40) ; 260 autres n'avaient pas encore de `success` avant le passage, 79 après (dev). Écart A/B : aucun, A compte des entreprises, B des annonces.
  `DEV < q8.sql` et `q9.sql` (bornés à 11:00 UTC ; hors entreprise 7 ; événement attendu : `liquidation_judgment`, `recovery_judgment` ou `safeguard_judgment` à la date de l'annonce)
  ```
  success_avant_annonce 1812 · pas_de_log_success 260   (actuel : 1812 · 79)
  liquidation 1237 1142 · judicial_recovery 533 525 · safeguard 42 40
  ```
- Les entreprises sans aucun événement sont reprises à chaque passage : 6344 à 6346 journaux `partial` par passage depuis le 2026-10-04 ; ce sont des entreprises qui n'ont que des annonces `other` (6344) ou sans catégorie (1) (dev).
  `echo "SELECT DATE(created_at), status, COUNT(*), COUNT(DISTINCT company_id) FROM enrichment_logs WHERE source_type='boamp' AND created_at >= '2026-10-01' GROUP BY 1, 2;" | DEV` ; `DEV < q13.sql` (entreprises en `partial` depuis le 2026-10-19, avant 11:00 UTC le 2026-10-20)
  ```
  2026-10-04 partial 6346 · 10-06 6346 · 10-08 6346 · 10-09 6346 · 10-10 6346 · 10-12 6346 · 10-13 6344 · 10-16 6345 · 10-19 6345 · 10-20 6345
  other 6344 · NULL 1
  ```
- Délai de traitement des 373 entreprises apparues le 2026-10-13 : premier journal `boamp` le jour même pour 173, au passage suivant pour 100, au troisième pour 65, au quatrième pour 27 ; 8 n'en ont toujours pas (dev). B, avant le passage du 2026-10-20, en comptait 35 sans journal.
  `DEV < q16.sql`
  ```
  2026-10-13 173 · 2026-10-16 100 · 2026-10-19 65 · 2026-10-20 27 · NULL 8
  ```
- Le planificateur de dev ne tourne pas tous les jours : `enrich:boamp` a tourné les 9, 10, 12, 13, 16, 19 et 20 octobre (dev).
  `echo "SELECT command, DATE(ran_at), status, COUNT(*) FROM cron_runs WHERE command LIKE '%enrich:boamp%' AND ran_at >= '2026-10-09' GROUP BY 1, 2, 3;" | DEV`
  ```
  enrich:boamp 2026-10-09 success 1 · 10-10 · 10-12 · 10-13 · 10-16 · 10-19 · 10-20
  ```
- `logs:purge --days=30 --execute` (dimanche 04:30) garde le dernier journal par entreprise et par source : le journal `success` d'une entreprise, jamais reprise, reste son dernier (code ; déduction).
  `sed -n '14p;31,37p' app/Console/Commands/PurgeEnrichmentLogsCommand.php`
  ```
  14 'Purge les enrichment_logs anciens en gardant le dernier log par (company_id, source_type)'
  31 SELECT source_type, company_id, MAX(id) as max_id … 37 AND el.id < latest.max_id
  ```
- Aucun événement n'est supprimé ni recalculé quand les annonces changent : le service ne supprime rien (code).
  `grep -n -E "delete|forceDelete|truncate" app/Services/ProcedureTimelineService.php; echo "rc=$?"`
  ```
  rc=1
  ```
- Le score ne lit la timeline qu'une fois : `scoring:calculate` (00:00) ne prend que les cibles sans score, aucun cron ne passe `--force` (code). En prod, `opportunity_scores.calculated_at` commence le 2026-08-20 13:16:19 (prod) ; qu'un recalcul complet ait eu lieu ce jour-là, hors cron, est supposé (dev : premier calcul le 2025-12-10 15:10:02).
  `sed -n '54,57p;92p' app/Console/Commands/CalculateOpportunityScoresCommand.php` ; `grep '^opportunity_scores' database/audit/mesures-prod-2026-10-20.txt | grep -o '"calculated_at":\[[^]]*\]'` ; `echo "SELECT MIN(calculated_at) FROM opportunity_scores;" | DEV`
  ```
  55 if (!$this->option('force')) {   56 $query->doesntHave('opportunityScore');   92 $query->chunk(200, …
  "calculated_at":["2026-08-20 13:16:19","2026-10-19 22:00:01"]
  2025-12-10 15:10:02
  ```

## Q6 — Historique

- **2025-12-07, d833f78** (`BoampService`) : « ouverture » ajoutait `procedure_opening` même quand un autre type était détecté ; **2025-12-08, 77e5053** : seulement sans autre type ; **2026-03-10, de0ea84** : réécriture de la détection en `match`, même ordre (catégorie, puis texte) ; **2026-03-17, 3487639** : renommage en `ProcedureTimelineService` ; **2026-04-08, f113c9b** : `cursor()` au lieu de `get()` (code). Écart A/B : aucun sur le comportement ; de0ea84, cité par aucun des deux, ne le change pas.
  `git log --follow -p --format='COMMIT %h %ad' --date=short -- app/Services/ProcedureTimelineService.php | grep -E "^COMMIT|^[-+].*str_contains\(\\\$content, 'ouverture'\)"` ; `git show de0ea84^:app/Services/BoampService.php | sed -n '147,169p'` ; `git show f113c9b -- app/Services/ProcedureTimelineService.php | grep -E '^[-+].*(cursor\(\)|->get\(\))'`
  ```
  COMMIT 77e5053 2025-12-08   - if (str_contains($content, 'ouverture')) {   + if (str_contains($content, 'ouverture') && !$eventType) {
  COMMIT d833f78 2025-12-07   + if (str_contains($content, 'ouverture')) {
  150 if ($category === 'liquidation') { return 'liquidation_judgment'; } … 162 // Fallback via contenu texte   163 if (str_contains($content, 'liquidation')) {
  - $annonces = $company->bodaccAnnouncements()->orderBy('date')->get();   + foreach ($query->cursor() as $annonce) {
  ```
- L'entrée a changé le 2026-03-17 (991fffb, voir `bodacc_announcements.md`) : avant, l'entreprise avait toutes ses annonces, `other` compris ; après, seulement ses procédures collectives, dont la catégorie donne toujours un jugement. Plus aucun `procedure_opening` n'est créé après le 2026-03-15 14:00:22 (dev).
  `echo "SELECT event_type, COUNT(*), COUNT(DISTINCT company_id), MIN(created_at), MAX(created_at) FROM procedure_timeline GROUP BY 1 ORDER BY 2 DESC;" | DEV`
  ```
  liquidation_judgment 44837 29380 2025-12-07 19:21:17 2026-10-20 11:00:29
  recovery_judgment    29907 22716 2025-12-08 18:20:27 2026-10-20 11:00:29
  plan_adoption        12435  7204 2025-12-08 18:20:27 2026-10-20 11:00:29
  procedure_closure    10336 10023 2025-12-08 18:20:27 2026-10-16 11:00:26
  safeguard_judgment    3501  2085 2025-12-08 18:20:28 2026-10-20 11:00:29
  procedure_opening      709   287 2025-12-07 19:21:27 2026-03-15 14:00:22
  plan_termination         4     4 2025-12-20 14:00:10 2026-03-14 14:00:22
  procedure_conversion     3     2 2025-12-08 18:20:54 2025-12-14 14:00:09
  ```
- Répartition avant le passage du 2026-10-20 (chiffres de A et B, reproduits) : 101486 événements pour 44833 entreprises ; `liquidation_judgment` 44813, `recovery_judgment` 29848, `plan_adoption` 12370, `procedure_closure` 10336, `safeguard_judgment` 3403, `procedure_opening` 709, `plan_termination` 4, `procedure_conversion` 3 (dev).
  `echo "SELECT event_type, COUNT(*) FROM procedure_timeline WHERE created_at < '2026-10-20 11:00:00' GROUP BY 1; SELECT COUNT(*), COUNT(DISTINCT company_id) FROM procedure_timeline WHERE created_at < '2026-10-20 11:00:00';" | DEV`
  ```
  liquidation_judgment 44813 · recovery_judgment 29848 · plan_adoption 12370 · procedure_closure 10336 · safeguard_judgment 3403 · procedure_opening 709 · plan_termination 4 · procedure_conversion 3
  101486  44833
  ```

## Q7 — Mesures de prod

- 109470 lignes, 16,58 Mo ; `procedure_type`, `related_officer_id`, `source_url` et `deleted_at` à 0 ; `details` et `source` sur les 109470 ; `event_date` du 2008-01-06 au 2026-10-18 ; `created_at` du 2025-12-07 19:21:17 au 2026-10-19 11:00:50, soit le passage de 13:00 à Paris (prod).
  `grep '^procedure_timeline' database/audit/mesures-prod-2026-10-20.txt`
  ```
  {"lignes":109470,"taille_mo":16.58,"colonnes":{…"procedure_type":0,"event_type":109470,"event_date":109470,"details":109470,"related_officer_id":0,"source":109470,"source_url":0,…"deleted_at":0},"dates":{"event_date":["2008-01-06","2026-10-18"],"created_at":["2025-12-07 19:21:17","2026-10-19 11:00:50"],…}}
  ```
- Dev à la mesure : 101732 événements pour 44928 entreprises, dont 97406 créés avant le 2026-08-17 14:08:05 ; tous `source = 'bodacc'`, `details` jamais vide, les quatre autres colonnes NULL partout (dev).
  `echo "SELECT COUNT(*), COUNT(DISTINCT company_id), SUM(deleted_at IS NOT NULL), SUM(procedure_type IS NOT NULL), SUM(related_officer_id IS NOT NULL), SUM(source_url IS NOT NULL), SUM(source <> 'bodacc' OR source IS NULL), SUM(details IS NULL OR details = ''), SUM(created_at < '2026-08-17 14:08:05') FROM procedure_timeline;" | DEV`
  ```
  101732  44928  0  0  0  0  0  0  97406
  ```
- Ne sont pas mesurés en prod : la répartition par type, l'origine des événements, les entreprises jamais reprises (supposé : seulement connus en dev ; requêtes proposées à la fusion). Que leur ordre de grandeur soit le même en prod est supposé (96 % des lignes de dev ont été créées avant la copie supposée).

## Q8 — Fiabilité

- **`procedure_type`, `related_officer_id` et `source_url` vides à 100 %** (0 sur 109470 en prod) ; cause : aucun écrivain ne les a jamais remplis (Q2) (prod, code).
- **Un « Jugement de … » par annonce, quelle que soit sa nature** : la catégorie de chaque annonce donne un jugement ; avant le passage du 2026-10-20, 44813 `liquidation_judgment` pour 29360 entreprises, dont 12636 en ont plusieurs (jusqu'à 19) ; `recovery_judgment` : 5488 entreprises en ont plusieurs ; `safeguard_judgment` : 815 (jusqu'à 49) (dev, code). Qu'au moins 15453 de ces événements (44813 − 29360) ne soient pas un jugement est supposé : une entreprise peut avoir plusieurs procédures.
  `echo "SELECT event_type, COUNT(*), SUM(n), SUM(n > 1), MAX(n) FROM (SELECT company_id, event_type, COUNT(*) n FROM procedure_timeline WHERE created_at < '2026-10-20 11:00:00' GROUP BY 1, 2) t WHERE event_type LIKE '%judgment' GROUP BY 1;" | DEV`
  ```
  liquidation_judgment 29360 44813 12636 19 · recovery_judgment 22671 29848 5488 10 · safeguard_judgment 2022 3403 815 49
  ```
- **« Adoption d'un plan de redressement » sur toute sous-chaîne « plan »** : des 12370 `plan_adoption` d'avant le passage, l'annonce du jour mentionne un plan de redressement, de sauvegarde ou de continuation pour 9232 (sans preuve qu'il s'agisse d'une adoption), un plan de cession pour 353, un autre « plan de » pour 150, et seulement la suite de lettres « plan » pour 2635 (dev, code).
  `DEV < q14.sql` (2e requête : motif selon `content LIKE '%plan de redressement%' OR … '%plan de cession%' … '%plan de%' … '%plan%'` des annonces de même entreprise et même date, bornée à 11:00 UTC)
  ```
  1_plan_redressement_sauvegarde_continuation 9232 · 2_plan_de_cession 353 · 3_autre_plan_de 150 · 4_mot_plan_seul 2635
  ```
- Mots qui portent « plan » dans ces annonces sans « plan de » : « … au plan qui … » 264, « esplanade » 117, « plantes » 114, « plan-de-cuques » 76, « plans admi… » 36, « planche » 26 (dev ; extrait de 16 caractères autour du mot).
  `DEV < q_plan_mots.sql`
  ```
  is au plan qui e 264 · ": "esplanade",  117 · eurs, plantes, g 114 · le": "plan-de-cu 76 · r les plans admi 36 · de la planche",  26
  ```
- **Événements tirés d'annonces hors procédure** : avant le passage, 6131 des 101486 événements (6 %) n'ont, à leur date, que des annonces d'une autre famille que « Procédures collectives », dont 3764 `liquidation_judgment` et 519 `procedure_opening` (dev). Cause : stock `other` et collectives hors famille (voir `bodacc_announcements.md` Q8).
  `DEV < q_events_famille.sql` (famille = 2e segment de `content` des annonces de même entreprise et même date ; résultat découpé avant et après le passage)
  ```
  avant : autre_famille_seulement 6131 (liquidation_judgment 3764, procedure_opening 519) · Procédures collectives 95355
  après : autre_famille_seulement 23 · Procédures collectives 223
  ```
- `procedure_closure` : 10295 des 10336 viennent d'une annonce « Procédures collectives » qui contient « clôture » ; 41 d'annonces d'autres familles, Modifications diverses 25, Radiations 9, Procédures de rétablissement professionnel 8 (un événement compte dans deux familles) (dev).
  `DEV < q15.sql`
  ```
  1_annonce_pc_avec_cloture 10295 · 2_annonce_non_pc_avec_cloture 41
  Modifications diverses 25 · Radiations 9 · Procédures de rétablissement professionnel 8
  ```
- **Événements manquants** pour les entreprises déjà traitées : 1812 procédures collectives dans 1675 entreprises (Q5) (dev).
- **Tribunal et numéro RG** : la fiche recopie sous chaque événement le tribunal et le RG de la dernière annonce (Q4) ; sur les 3000 premières entreprises qui ont une timeline, `extractCourtName()` ne trouve rien 2928 fois, rend 40 fois plus de quatre mots (texte d'activité), et `extractCaseNumber()` ne trouve aucun RG ; dans `details`, 1568 lignes portent « Tribunal: » avant le passage (1575 après), 48 « RG: », aucune « (Annonce » (dev, code).
  `TINKER "$(cat court.php)"` (pour chaque entreprise : `content` non NULL le plus récent, puis `extractCourtName` et `extractCaseNumber` du service, sans écriture) ; `echo "SELECT SUM(details LIKE '%Tribunal:%'), SUM(details LIKE '%RG:%'), SUM(details LIKE '%(Annonce %') FROM procedure_timeline; SELECT SUM(details LIKE '%Tribunal:%') FROM procedure_timeline WHERE created_at < '2026-10-20 11:00:00';" | DEV`
  ```
  {"stats":{"entreprises":3000,"tribunal_null":2928,"tribunal_long":40,"rg":0}}
  1575  48  0
  1568
  ```
- **Entreprises touchées par l'entreprise au SIREN vide** : les annonces rangées chez elle ne produisent d'événement pour personne, la sélection excluant le SIREN vide (Q3) (code).
- **Reprises quotidiennes sans effet** : 6345 journaux `partial` par passage en dev (Q5) ; `enrichment_logs` fait 1347387 lignes et 531,64 Mo en prod, la part de ces reprises n'y est pas mesurée (prod).
  `grep '^enrichment_logs' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"lignes":[0-9]+,"taille_mo":[0-9.]+'`
  ```
  "lignes":1347387,"taille_mo":531.64
  ```

## Q9 — Conséquences

- **Carte « Timeline des procédures » de la fiche** : plusieurs « Jugement de liquidation judiciaire » à des dates différentes chez 12636 entreprises ; « Adoption d'un plan de redressement » tirée de la seule suite de lettres « plan » pour 2635 événements ; 6131 événements tirés d'annonces hors procédure ; pas d'événement pour les annonces arrivées après le premier passage ; le même tribunal sous chaque ligne, absent dans 97,6 % de l'échantillon, et jamais de RG (Q8) (dev).
- **Score Reprise, critère « Fraîcheur de la procédure »** (15 points) : il note la date du dernier événement, quel que soit son type ; chez 2796 des 44780 cibles de dev, aucune annonce de la famille « Procédures collectives » ne porte cette date (dev). Écart A/B tranché : B a raison sur le fait que cette date est celle d'une annonce réelle, A sur le fait qu'elle peut venir d'une annonce hors procédure. Le score n'est calculé qu'une fois par cible (Q5) ; il est affiché et exporté partout où se lit `opportunity_scores` (supposé pour la liste exhaustive des pages : non relevée ici).
  `echo "SELECT CASE WHEN m.maxd IS NULL THEN 'sans_timeline' WHEN EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = m.company_id AND a.date = m.maxd AND a.content LIKE '% | Procédures collectives | %') THEN 'annonce_pc_ce_jour' ELSE 'aucune_annonce_pc_ce_jour' END cas, COUNT(*) FROM (SELECT c.id company_id, (SELECT MAX(p.event_date) FROM procedure_timeline p WHERE p.company_id = c.id AND p.deleted_at IS NULL) maxd FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL) m GROUP BY cas;" | DEV`
  ```
  aucune_annonce_pc_ce_jour 2796 · annonce_pc_ce_jour 41942 · sans_timeline 42
  ```
- **Confiance du score** : un point de donnée de plus dès qu'une timeline existe, juste ou non (Q4 L2) (code).
- **Admin** : « cibles avec timeline procédure » compte les cibles qui ont au moins un événement, quels qu'ils soient (Q4 L4) (code).

## Q10 — Ce que casse la suppression des trois colonnes vides

Relevé du 2026-10-20 vers 20:00 UTC, au commit `19a0fee` (code inchangé depuis `b19208b`).

- Aucun lecteur ni écrivain hors du `$fillable` : pour cette table, seul `ProcedureTimeline.php` nomme `procedure_type`, `related_officer_id` et `source_url` ; les autres occurrences sont des colonnes homonymes de `companies`, `company_officers` et `financial_data` ; la fiche ne renvoie aucune des trois ; les tests n'insèrent que `company_id`, `event_type` et `event_date` (code).
  `git grep -n -E "procedure_type|related_officer_id|source_url" -- app resources/js tests` ; `sed -n '49,59p' app/Http/Controllers/Company/CompanyEnrichmentController.php` ; `grep -n -E "DB::table\('procedure_timeline'\)->insert" tests/Feature/Scoring/ScorersGoldenTest.php`
  ```
  app/Models/ProcedureTimeline.php:18 'procedure_type' · :22 'related_officer_id' · :24 'source_url'
  autres : Company.php, CompanyOfficer.php, FinancialData.php, CompanyQualifier.php, PappersService.php, HealthStatusCard.tsx, types/index.ts, CompanyQualifierTest.php (colonnes d'autres tables)
  49-59 : id, event_type, event_date, description (= details), court_name, case_number
  238, 244, 357 : company_id, event_type, event_date
  ```
- `related_officer_id` porte la clé étrangère `procedure_timeline_related_officer_id_foreign` vers `company_officers` (`ON DELETE SET NULL`, Q1), à retirer avant la colonne ; les suppressions de dirigeants par l'annuaire et Pappers (Q3 W3) la déclenchent aujourd'hui sans effet, la colonne étant vide. Aucun cache ni cron ne lit ces colonnes (code).
- Préalable : aucun ; les trois colonnes sont vides en prod, 0 sur 109470 le matin (prod, Q7).
- Purge restreinte de `bodacc_announcements` (son fichier, Q10) : 1861 événements de 509 entreprises n'auraient plus d'annonce à leur date ; ni la fiche, ni le score, ni la page Admin ne vérifient qu'un événement a une annonce source ; aucune cible n'en perdrait toute sa chronologie (dev).

## Mesures de production du 2026-10-20 (soir)

Sources prod et dev, et borne de la copie : en-tête de la même section dans `bodacc_announcements.md`. Les mentions « non mesuré en prod » des sections précédentes datent du matin : les mesures ci-dessous les remplacent.

- **PM7, événements par type** : confirmé ; même répartition qu'en dev, et 71 événements de plus que le matin, créés par le passage du 2026-10-20. `procedure_opening` : 709 pour 287 entreprises des deux côtés, le dernier le 2026-03-15 14:00:22 : plus aucune ouverture depuis, en prod aussi (Q6). `liquidation_judgment` : 47306 pour 30839 entreprises, soit 16467 événements de plus que d'entreprises (dev : 15457). `plan_adoption` : 13570, 12,4 % des 109541. Tribunal dans 1720 libellés, RG dans 59 (dev : 1575 et 48, Q8).
  `grep -h '^PM7' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt`
  ```
  prod  liquidation_judgment 47306 30839 951 25 · recovery_judgment 32805 24904 693 27 · plan_adoption 13570 7916 0 0 · procedure_closure 11088 10765 0 0
  prod  safeguard_judgment 4056 2375 75 7 · procedure_opening 709 287 0 0 (… 2026-03-15 14:00:22) · plan_termination 4 4 1 0 · procedure_conversion 3 2 0 0
  dev   liquidation_judgment 44837 29380 910 21 · recovery_judgment 29907 22716 607 22 · plan_adoption 12435 7204 0 0 · procedure_closure 10336 10023 0 0
  dev   safeguard_judgment 3501 2085 57 5 · procedure_opening 709 287 0 0 · plan_termination 4 4 1 0 · procedure_conversion 3 2 0 0
  ```
- **PM8a, journaux `boamp` des 30 derniers jours** : prod `success 2732 journaux, 2732 entreprises, 30 jours · partial 190368 journaux, 6346 entreprises, 30 jours, tous « No timeline events… », aucun avec mise à jour` ; dev `success 1755 sur 11 jours · partial 69801, 6346 entreprises, 11 jours`. Confirmé et aggravé : en prod, `enrich:boamp` tourne chaque jour et reprend chaque jour les mêmes 6346 entreprises sans événement (en dev, celles qui n'ont que des annonces `other` ou sans catégorie, Q5) ; ces 190368 journaux font 14 % des 1347387 lignes d'`enrichment_logs` mesurées le matin (Q8, la part y était « non mesurée »).
  `grep -h '^PM8a' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt | grep boamp`
  ```
  prod  boamp success 2732 2732 30 · boamp partial 190368 6346 30 0 0 190368 0 2026-09-21 11:00:02 2026-10-20 11:00:52
  dev   boamp success 1755 1755 11 · boamp partial 69801 6346 11 0 0 69801 0 2026-09-29 11:00:01 2026-10-20 11:00:28
  ```
- **AJ3, entreprises jamais reprises** : prod `boamp : 48242 entreprises traitées, 2234 ont reçu une annonce après leur premier succès, 2140 une procédure collective` ; dev `44915 · 1769 · 1675` (Q5). Confirmé et aggravé : en prod, 2140 entreprises (4,4 % des traitées) ont une procédure que leur chronologie n'a jamais lue.
  `grep -h '^AJ3' database/audit/complement-annonces-prod.txt <scratchpad>/complement-annonces-dev.txt | grep boamp`
  ```
  prod  AJ3 boamp 48242 2234 2140
  dev   AJ3 boamp 44915 1769 1675
  ```
