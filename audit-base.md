# Audit de la base

État des lieux de chaque table de la base de production : rôle, commandes qui l'écrivent, pages
qui la lisent, volume, couverture des colonnes utiles, fiabilité et verdict. Il nourrit la refonte
de la base (B1, `BACKLOG.md`). Les volumes viennent de la mesure de la production du 2026-10-20
([`database/audit/mesures-prod-2026-10-20.txt`](database/audit/mesures-prod-2026-10-20.txt)),
faite par la requête en lecture seule
[`database/audit/mesures-base.sql`](database/audit/mesures-base.sql).

Chaque table a une section, sous sa famille ; les tickets D1c à D1f la remplissent sur ce gabarit :

    ### <table>
    - Famille : <D1c|D1d|D1e|D1f>
    - Volume (prod, AAAA-MM-JJ) : <n> lignes, <m> Mo
    - Rôle : …
    - Écrite par : <commandes, services> — `git grep …`
    - Lue par : <pages, commandes> — `git grep …`
    - Couverture : <colonnes utiles, % renseigné en prod>
    - Fiabilité : <ce qui est faux ou douteux, avec la mesure>
    - Verdict : garder | fusionner avec <table> | supprimer — <raison> (validé le AAAA-MM-JJ)
    - Chantier B1 : aucun | fusion | suppression | rétention du JSON brut | purge — <précision>

Règles d'écriture, que lisent les critères des tickets suivants :

1. Nombres sans séparateur de milliers : `15430`, pas `15 430`.
2. Seules les sections de table commencent par `### `.
3. Le gabarit ci-dessus reste en bloc indenté de 4 espaces : aucune de ses lignes ne commence donc
   par `### ` ni par `- `.

## Annonces BODACC (D1c)

### bodacc_scan
- Famille : D1c
- Volume (prod, 2026-10-20) : 1497024 lignes, 14163.52 Mo
- Rôle : annonces BODACC A (ventes et cessions de fonds) et B (modifications, radiations) depuis 2022, une ligne par SIREN, type et jour, enrichies de SIRENE et de l'INPI ; base des modules Cessions et Vendeur. Sur une `cession_fonds`, `siren` est celui de l'acquéreur.
- Écrite par : `bodacc:scan-year` (création, `BodaccScanService`), `bodacc:enrich-sirene`, `bodacc:enrich-inpi` (`InpiEnrichmentService`), `bodacc:fix-naf`, `bodacc:reenrich-cession-naf`, `bodacc:backfill-fields`, `cessions:classify` (`cession_type`), `inpi:import-formalites`, `bodacc:backfill` (non planifié, par `scanYear()`), et l'enrichissement à la demande des pages Cessions (`CessionsEnrichmentController`, `sirene_raw` et `inpi_raw`) et Vendeur (`VendeurEnrichmentController`, `inpi_raw` seul) — `git grep -n -E "BodaccScan::updateOrCreate|table\('bodacc_scan'\)->where|UPDATE bodacc_scan|enrichWithSirene\(|enrichSiren\(|->scanYear\(" -- app`
- Lue par : module Cessions (`CessionsRepository`, `StatsController`, `EntreprisesController`, `ComparaisonController`, `CessionsDetailController`, `cessions:warm-marche`), module Vendeur (`VendeurRepository`, `vendeur:rebuild-potentiels`, calcul des scores vendeur dont `DissolutionAmiableCriterion`, `bodacc:sync-vendeurs`), `listings:resolve-sirens`, `companies:backfill-effectifs`, page Admin — `git grep -l -w -E "bodacc_scan|BodaccScan" -- app resources/js`
- Couverture : `raison_sociale` 35.2 %, `code_naf` 78.4 %, `code_postal` 91.8 %, `tranche_effectif` 58.8 %, `date_creation_entreprise` 59.0 %, `capital_social` 59.3 %, `nom_dirigeant` 68.3 %, `sirene_raw` 100 %, `inpi_raw` 2.2 % ; sur les 215530 cessions, `categorie_vente` 99.6 %, `siren_acheteur` 96.5 %, `prix_cession` 75.3 %
- Fiabilité : JSON brut de 7.47 Go en texte (7.15 Go stockés) sur 14163.52 Mo de table, pas 9 Go : `bodacc_raw` 2568.16 Mo, `sirene_raw` 4538.64 Mo, `inpi_raw` 544.23 Mo ; recouvrement de même SIREN et de même jour avec `bodacc_announcements` faible en volume : 8056 lignes sur 1497024 (0.54 %), dont 1258 `cession_fonds`, et côté `bodacc_announcements` 8340 annonces sur 343052 (2.43 %) : 7049 (2.05 %) hors cessions, plus 1291 par une seule `cession_fonds` ; la requête ne compare que SIREN et jour et ne dit pas si deux lignes sont la même annonce ; modifications et radiations des années closes tronquées par le plafond de 10000 résultats par requête de l'API, appelée mois par mois (au plus 120000 par an et par type) : en 2024, 114714 modifications gardées sur 538683 publiées (21 %), 116948 radiations sur 289589 (40 %), 45219 cessions sur 47700, l'écart mêlant aussi le regroupement par SIREN, type et jour et les annonces sans SIREN ; l'année en cours dépasse le plafond par le rafraîchissement quotidien (175893 modifications en 2026) ; `date_creation_entreprise` va de 1900-01-01 à 2026-12-15 — `database/audit/complement-bodacc-prod.txt`, totaux publiés par `records/1.0/search/` avec `rows=0`
- Verdict : garder — seule source des cessions, modifications et radiations des modules Cessions et Vendeur (validé le 2026-10-20)
- Chantier B1 : rétention du JSON brut — vider ou sortir de la table `sirene_raw` (4538.64 Mo) et `bodacc_raw` (2568.16 Mo), après trois préalables, faute de quoi les modules Cessions et Vendeur cassent : extraire en colonnes les clés lues (`modificationsgenerales`, `commercant`, `denomination`, `nomprenom`, `acte`, `listepersonnes`, `typeavis`, `typeavis_lib`, `familleavis_lib`, `registre`, `listeetablissements`, `activiteprincipaleetablissement` ; côté SIRENE `denominationUniteLegale`, `nomUniteLegale`, `activitePrincipaleUniteLegale` et celle de chaque `periodesUniteLegale`, `trancheEffectifsUniteLegale`, `http_status_code`), `raison_sociale` n'étant renseignée qu'à 35.2 % ; remplacer les recherches sur tout le texte (`LOWER(bodacc_raw) LIKE`) de `DissolutionAmiableCriterion`, `VendeurRepository` et `VendeurEnrichmentController` par une colonne extraite ; arrêter l'écriture de `bodacc_raw` par le scan, qui la réécrit à chaque passage — `git grep -n -E "bodacc_raw|sirene_raw" -- app` ; la troncature du scan relève de #297

### bodacc_announcements
- Famille : D1c
- Volume (prod, 2026-10-20) : 342953 lignes, 224.86 Mo
- Rôle : annonces BODACC rattachées à une entreprise de `companies`, depuis 2008 : procédures collectives (liquidation, redressement, sauvegarde) seulement depuis le 2026-03-17 (commit `991fffb`), toutes familles d'annonces avant ; source de la fiche entreprise, des raisons de difficulté et de la chronologie des procédures.
- Écrite par : `bodacc:scan` et toute synchronisation d'une entreprise (fiche, enrichissement vendeur, `SyncCompanyJob`), par `CompanyRepository::upsertFromDto()`, qui ne garde que les procédures collectives — `git grep -n -E "bodaccAnnouncements\(\)->updateOrCreate|CompanySynchronizer|->upsertFromDto\(" -- app`
- Lue par : fiche entreprise (`CompanyController`, `CompanyEnrichmentController`), `enrich:legifrance` (vers `difficulty_reasons`) et `enrich:boamp` (vers `procedure_timeline`), qui y choisissent aussi leurs entreprises, `AnalyticsRepository`, `VendeurRepository` — `git grep -n -w -E "bodacc_announcements|bodaccAnnouncements|BodaccAnnouncement" -- app resources/js`
- Couverture : `date` 100 % (2008-01-02 à 2026-10-18), `content`, `category`, `journal` 99.99 % ; aucune annonce sans entreprise
- Fiabilité : 343052 lignes au complément du 2026-10-20 à 11:05, lancé pendant `bodacc:scan` (342953 à la mesure générale) ; 221179 annonces sur 343052 (64.5 %) en catégorie `other`, hors procédure collective : `CompanyQualifier` ne range en `other` que ce qui n'en est pas une, et l'écriture les écarte depuis `991fffb` ; ce sont donc des lignes d'avant le 2026-03-17 (déduit du code et de git, `created_at` par catégorie non mesuré) ; le mot-clé `liquidation` range aussi en procédure une « liquidation amiable » ou une « clôture de liquidation » ; `external_id` est une empreinte md5 du type, de la date et du texte, sans lien avec `bodacc_scan.numero_annonce` ; 7049 annonces (2.05 %) ont le même jour une ligne `bodacc_scan` hors cession du même SIREN, et 1291 de plus une seule `cession_fonds`, sans que la requête puisse dire si c'est la même annonce — `database/audit/complement-bodacc-prod.txt`, `git show 991fffb -- app/Repository/CompanyRepository.php`
- Verdict : garder — seule table des procédures collectives, lue par la fiche et deux enrichissements, et par le score à travers `difficulty_reasons` et `procedure_timeline` (validé le 2026-10-20)
- Chantier B1 : purge — des 221179 lignes `other`, hors procédure collective, en mesurant d'abord ce qu'elles ont produit dans `procedure_timeline` et `difficulty_reasons` ; pas de fusion avec `bodacc_scan`

### bodacc_scan_jobs
- Famille : D1c
- Volume (prod, 2026-10-20) : 15 lignes, 0.05 Mo
- Rôle : une ligne par année (2022 à 2026) et type de scan annuel : statut et point de reprise `last_page_processed` (`mois × 1000 + page`).
- Écrite par : `bodacc:scan-year` (`BodaccScanService`, `BodaccScanYearCommand`) — `git grep -n "BodaccScanJob::" -- app`
- Lue par : `bodacc:scan-year --resume`, Statistiques du module Cessions (`StatsController`), page Admin (`AdminStatusService`) — `git grep -n "BodaccScanJob::" -- app`
- Couverture : `status`, `last_page_processed`, `started_at` 100 % ; `completed_at` 9 lignes sur 15, `total_records_found` 3 sur 15, `total_pages` 0 sur 15
- Fiabilité : `total_pages` et `total_records_found` restent `NULL` : le scan les incrémente, mais `increment()` sur une colonne `NULL` laisse `NULL` ; seules les 3 lignes remises à 0 par `--force` comptent ; 3 lignes portent un `error_message` — `git grep -n -E "increment\('total_|total_records_found' => 0" -- app`
- Verdict : garder — porte la reprise du scan annuel (validé le 2026-10-20)
- Chantier B1 : aucun — 15 lignes

### bodacc_sync_queue
- Famille : D1c
- Volume (prod, 2026-10-20) : 96278 lignes, 17.55 Mo
- Rôle : file des SIREN repérés par `bodacc:scan` dans les annonces des 7 derniers jours (`--days=7` par défaut), par mot-clé de procédure, en attente de synchronisation vers `companies`, un lot par `scan_history_id` ; un même SIREN revient donc à plusieurs passages.
- Écrite par : `bodacc:scan` (`BodaccScanner`, `upsert`) — `git grep -n -w -E "bodacc_sync_queue|BodaccSyncQueue" -- app`
- Lue par : `bodacc:scan` (`ScanBodaccCommand`), page Admin (compte des lignes) — `git grep -n -w -E "bodacc_sync_queue|BodaccSyncQueue" -- app`
- Couverture : `siren`, `keyword`, `status`, `processed_at` 100 % ; `error_message` 55 lignes ; du 2026-04-09 au 2026-10-19
- Fiabilité : rien de faux relevé ; aucune ligne n'est jamais retirée : 96278 lignes en six mois, toutes avec `processed_at`
- Verdict : garder — file de travail du scan quotidien (validé le 2026-10-20)
- Chantier B1 : purge — retirer les lignes `status = 'processed'` après un délai à fixer ; les `failed` restent pour analyse (ADR-003, `DECISIONS.md`)

### scan_histories
- Famille : D1c
- Volume (prod, 2026-10-20) : 265 lignes, 0.05 Mo
- Rôle : journal des passages de `bodacc:scan` : jours scannés, SIREN repérés, entreprises synchronisées, cibles, erreurs, durée.
- Écrite par : `bodacc:scan` (`ScanHistory::create`) — `git grep -n "ScanHistory::" -- app`
- Lue par : page Admin (`AdminStatusService`), Statistiques du module Cessions (`StatsController`, date du dernier scan), `CompanyRepository` (scans récents) — `git grep -n "ScanHistory::" -- app`
- Couverture : toutes les colonnes à 100 %, sauf `completed_at` (227 lignes sur 265, 85.7 %) et `error_message` (0) ; du 2025-12-04 au 2026-10-19
- Fiabilité : 38 passages sans `completed_at` ni `error_message` : leur fin n'est pas enregistrée, sans trace d'erreur
- Verdict : garder — petit journal lu par l'Admin et les Statistiques (validé le 2026-10-20)
- Chantier B1 : aucun — 265 lignes en dix mois

### procedure_timeline
- Famille : D1c
- Volume (prod, 2026-10-20) : 109470 lignes, 16.58 Mo
- Rôle : chronologie des événements de procédure collective par entreprise, reconstruite depuis `bodacc_announcements`.
- Écrite par : `enrich:boamp` (nom historique, `ProcedureTimelineService::enrichCompany()`, sans appel externe) — `git grep -n -E "ProcedureTimeline::updateOrCreate|handle\(ProcedureTimelineService" -- app`
- Lue par : fiche entreprise, critère `TimelineCriterion` du score d'opportunité, page Admin — `git grep -n -E "procedureTimeline|procedure_timeline" -- app`
- Couverture : `event_type`, `event_date`, `details`, `source` 100 % (événements du 2008-01-06 au 2026-10-18) ; `procedure_type`, `related_officer_id`, `source_url` 0 %
- Fiabilité : donnée figée au premier passage réussi : `enrich:boamp` ne retient que les entreprises sans journal `success` et tourne sans `--force`, donc une annonce arrivée ensuite (liquidation après redressement) n'entre jamais dans la chronologie ni dans `TimelineCriterion` ; construite sur toutes les annonces de l'entreprise, `other` compris ; trois colonnes jamais écrites — `grep -n -A3 whereDoesntHave app/Console/Commands/EnrichFromBoampCommand.php`
- Verdict : garder — lue par la fiche et le score, recalculable depuis `bodacc_announcements` une fois le recalcul planifié (validé le 2026-10-20)
- Chantier B1 : suppression — des colonnes vides `procedure_type`, `related_officer_id` et `source_url`, pas de la table

### difficulty_reasons
- Famille : D1c
- Volume (prod, 2026-10-20) : 47639 lignes, 10.06 Mo
- Rôle : raisons de difficulté détectées par mots-clés dans le texte des annonces de `bodacc_announcements` (`LegifranceService::DIFFICULTY_KEYWORDS` : `insolvency`, `liquidity_crisis`, `debt_burden`, `operational_failure`, `market_loss`, `fraud`), avec confiance et extrait.
- Écrite par : `enrich:legifrance` (nom historique, `LegifranceService`, sans appel externe) — `git grep -n "DifficultyReason::" -- app`
- Lue par : fiche entreprise, critère `DifficultyCriterion` du score d'opportunité, valorisations (`EmployeeMultipleMethod`, `RevenueMultipleMethod`), page Mes données, page Admin — `git grep -n -E "difficultyReasons|difficulty_reasons" -- app`
- Couverture : `reason`, `confidence`, `source_type`, `source_excerpt` 100 % ; `source_url` et `detected_date` 0 %
- Fiabilité : donnée figée comme `procedure_timeline` (`enrich:legifrance` ne retient que les entreprises sans journal `success`, sans `--force` planifié) ; `operational_failure` et `fraud`, absents de l'ENUM `reason`, font échouer l'écriture en mode strict : l'entreprise passe en échec à chaque passage, et `market_loss`, traité après, n'est jamais écrit pour elle — `grep -n -A10 "enum('reason'" database/migrations/2025_12_07_120002_create_difficulty_reasons_table.php` ; `detected_date` reste vide par un défaut : `LegifranceService` l'écrit, mais `DifficultyReason::$fillable` déclare `detected_at`, colonne absente, et Eloquent ignore la valeur sans erreur ; la fiche entreprise n'affiche donc jamais « Détecté le » — `grep -n -e detected_at -e detected_date app/Models/DifficultyReason.php app/Services/LegifranceService.php`
- Verdict : garder — lue par la fiche, le score et la valorisation (validé le 2026-10-20)
- Chantier B1 : suppression — de la colonne vide `source_url`, pas de la table ; `detected_date` se garde et se remplit une fois le `$fillable` corrigé (#298)

### rcs_changes_2025
- Famille : D1c
- Volume (prod, 2026-10-20) : 0 lignes, 0.08 Mo
- Rôle : changements RCS de 2025 venus d'un fichier DataInfogreffe (`import_batch_id` vers `csv_imports`), prévus pour compléter les cessions.
- Écrite par : rien — aucun écrivain dans le dépôt, la page d'import a été retirée (`64e8bef`) — `git grep -n -i -E "rcs_changes_2025|RcsChange2025" -- app resources/js`
- Lue par : détail d'une cession (`CessionsDetailController`, `CessionDetail.tsx`), liste des entreprises du module Cessions (`CessionsRepository`), Statistiques (`StatsController`), page Admin (`AdminStatusService`, compte des tables), relation `CsvImport::rcsChanges()` — `git grep -n -i -E "rcs_changes_2025|RcsChange2025|rcs_changes" -- app resources/js`
- Couverture : aucune ligne en prod
- Fiabilité : vide en prod ; les lectures du module Cessions rendent toujours zéro ligne
- Verdict : supprimer — vide en prod et sans écrivain (validé le 2026-10-20)
- Chantier B1 : suppression — la table, son modèle `RcsChange2025`, la relation de `CsvImport`, ses lectures du module Cessions (`CessionsRepository`, `CessionsDetailController`, `StatsController`, `CessionDetail.tsx`) et sa ligne du `UNION` d'`AdminStatusService`, sans laquelle la page Admin échouerait

## Entreprises (D1d)

### companies
- Famille : D1d
- Volume (prod, 2026-10-20) : 411143 lignes, 260.28 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### company_officers
- Famille : D1d
- Volume (prod, 2026-10-20) : 576772 lignes, 138.98 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### financial_data
- Famille : D1d
- Volume (prod, 2026-10-20) : 353037 lignes, 70.19 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### company_documents
- Famille : D1d
- Volume (prod, 2026-10-20) : 0 lignes, 0.06 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### enrichment_logs
- Famille : D1d
- Volume (prod, 2026-10-20) : 1347387 lignes, 531.64 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### data_coverage_stats
- Famille : D1d
- Volume (prod, 2026-10-20) : 0 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

## Scores et utilisateurs (D1e)

### opportunity_scores
- Famille : D1e
- Volume (prod, 2026-10-20) : 48044 lignes, 54.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### company_valuations
- Famille : D1e
- Volume (prod, 2026-10-20) : 31718 lignes, 46.84 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### vendeur_scores
- Famille : D1e
- Volume (prod, 2026-10-20) : 331331 lignes, 568.89 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### vendeur_potentiels
- Famille : D1e
- Volume (prod, 2026-10-20) : 236758 lignes, 133.34 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### favorites
- Famille : D1e
- Volume (prod, 2026-10-20) : 3 lignes, 0.06 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### saved_searches
- Famille : D1e
- Volume (prod, 2026-10-20) : 2 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

## Sources externes et technique (D1f)

### sirene_entreprises
- Famille : D1f
- Volume (prod, 2026-10-20) : 4318205 lignes, 2246.77 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### sirene_sieges
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### sirene_unites_stage
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### public_contracts
- Famille : D1f
- Volume (prod, 2026-10-20) : 791306 lignes, 382.00 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### listings
- Famille : D1f
- Volume (prod, 2026-10-20) : 2553 lignes, 2.05 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### ma_news
- Famille : D1f
- Volume (prod, 2026-10-20) : 1535 lignes, 1.88 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### csv_imports
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.05 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### cron_runs
- Famille : D1f
- Volume (prod, 2026-10-20) : 79599 lignes, 10.55 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### users
- Famille : D1f
- Volume (prod, 2026-10-20) : 1 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### sessions
- Famille : D1f
- Volume (prod, 2026-10-20) : 292 lignes, 0.20 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### cache
- Famille : D1f
- Volume (prod, 2026-10-20) : 10447 lignes, 149.44 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### cache_locks
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### jobs
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### job_batches
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### failed_jobs
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.03 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### password_reset_tokens
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### migrations
- Famille : D1f
- Volume (prod, 2026-10-20) : 77 lignes, 0.02 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.

### vendeur_potentiels_new
- Famille : D1f
- Volume (prod, 2026-10-20) : 0 lignes, 0.25 Mo
- À remplir : rôle, écrivains, lecteurs, couverture, fiabilité, verdict, chantier.
