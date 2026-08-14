# CLAUDE.md — Dossier `app/` : Guide Développeur

> Ce fichier documente l'architecture du dossier `app/` de la plateforme M&A.
> Il complète le `CLAUDE.md` racine en se concentrant sur les conventions et patterns internes.

---

## 1. Structure du Dossier

```
app/
├── Console/Commands/           # Commandes Artisan CLI (19 commandes)
├── DTO/                        # Data Transfer Objects (transport entre services)
│   ├── Bodacc/                 # BodaccDto, BodaccAnnouncementDto
│   ├── INSEE/                  # InseeDto
│   └── Listing/                # ScrapedListingDto (annonces RSS → table listings)
│   └── Company/                # CompanyDto
├── Exceptions/                 # Exceptions métier (ex: InpiAuthException)
├── Http/
│   ├── Controllers/            # Entrée HTTP — délègue aux Services
│   │   ├── Company/            # CompanyController, CompanyEnrichmentController
│   │   ├── Bodacc/             # BodaccController
│   │   ├── INSEE/              # InseeController
│   │   ├── Inpi/               # InpiController
│   │   │   ├── ModuleCessions/     # CsvImportController, ComparaisonController, AnalyseSectorielleController (secteurs, mensuel, carte, nafCodes, age, ageDirigeants), StatsController, EntreprisesController, SyntheseController, CessionsDetailController, CessionsEnrichmentController
│   │   ├── ModuleVendeur/      # VendeurController — 7 pages Inertia (page, vendeurs, acquereurs, vendeurDetail, acquereurDetail, analyse, annonces, presseMA) + route Guide + 2 JSON + VendeurEnrichmentController
│   │   └── AdminController.php # Page /admin — état services, scans, DB, crons (vue dev)
│   │   └── CarteController.php # Carte d'accueil `/` (name `home`) — 3 couches dept×famille, tableData en Inertia::optional()
│   │   └── Settings/           # ProfileController, PasswordController, TwoFactorAuthenticationController
│   ├── Integrations/           # Connecteurs Saloon (un par API externe)
│   ├── Middleware/             # Inertia + apparence
│   └── Requests/               # Validation des formulaires/filtres
├── Jobs/                       # Jobs asynchrones (Queue)
├── Listeners/                  # RecordCronRun (écoute les events scheduler → table cron_runs)
├── Models/                     # Modèles Eloquent (22 modèles)
├── Providers/                  # AppServiceProvider (enregistre le listener cron), FortifyServiceProvider
├── Repository/                 # Requêtes BDD complexes (5 repositories)
│   ├── CompanyRepository.php   # Entreprises M&A — pipeline BODACC, opportunités filtrées, stats
│   ├── AnalyticsRepository.php # Données Analytics — scores, carte géo, timeline BODACC
│   ├── CessionsRepository.php  # Module Cessions — secteurs NAF, mensuel, carte, âge dirigeants
│   ├── VendeurRepository.php   # Module Vendeur — vendeurs potentiels, acquereurs, stats signaux
│   ├── ListingRepository.php   # Annonces de cession — persistence partagée JAL/Greffe/Transentreprise
│   └── MaNewsRepository.php    # Presse M&A — upsert(source,ext_id) + getPaginated(filters+is_pme+secteur) + markProcessed() + getProcessedWithoutEnrichment() + updateEnrichmentOnly() + getDistinctSecteurs() + getStats()
├── Services/                   # Logique métier pure
│   ├── Bodacc/                 # BodaccScanner, BodaccService, BodaccDataParser
│   ├── Company/                # CompanySynchronizer, CompanyQualifier, CompanyAggregator
│   ├── INSEE/                  # InseeService
│   ├── Enrichment/             # Services d'enrichissement (AnnuaireEntreprises, Legifrance, ProcedureTimeline, Pappers, INPI)
│   ├── MaNews/                 # MaNewsWatcherService (fetch RSS 5 sources + orchestration) + MaNewsExtractor (Claude Haiku 4.5 — batch 10, Phase B : secteur/is_pme/pays_acheteur)
│   ├── Scoring/                # OpportunityScorer + 5 critères (Criteria/)
│   ├── Valuation/              # ValuationCalculator + 3 stratégies (Strategies/)
│   ├── Traits/                 # EnrichesCompaniesBatch, HandlesNetworkErrors, LogsEnrichment
│   ├── NafService.php          # Logique NAF centralisée (familles, scores, labels) — lit config/naf.php
│   ├── BanGeocoderService.php  # Géocodage adresses via API BAN (adresse.data.gouv.fr)
│   ├── InfogreffeService.php   # Enrichissement données judiciaires Infogreffe
│   ├── BodaccScanService.php   # Scan BODACC (stratégie alternative)
│   ├── RssWatcherService.php   # Scraping flux RSS Transentreprise → table listings
│   ├── JalScraperService.php   # Scraping annonces-legales.fr → table listings (SIREN ~81%)
│   ├── GreffeScraperService.php # Scraping lelegaliste.fr → table listings (SIREN ~97%)
│   └── SirenResolverService.php # Résolution nom+commune → SIREN via Annuaire Entreprises
└── Actions/                    # Actions Fortify (auth — CreateNewUser, ResetUserPassword)
```

---

## 2. Flux de Données (Pipeline Complet)

```
CLI / Cron
    ↓
Console\Command          ← Point d'entrée, orchestre, affiche progression
    ↓
Service (métier)         ← Logique pure, sans dépendance HTTP
    ↓
Connector (Saloon)       ← Appel API externe avec rate limit
    ↓
DTO                      ← Normalisation de la réponse (typage fort)
    ↓
Repository               ← Persistance (updateOrCreate sur siren)
    ↓
Model (Eloquent)         ← Accès BDD
```

**Règle absolue :** La logique métier ne touche jamais les Controllers. Les Controllers ne font que recevoir, déléguer à un Service/Repository, et retourner une réponse Inertia.

---

## 3. Modèles — Relations & Conventions

### Hub Central : `Company`

```php
// Toutes les relations partent de Company
opportunityScore()    → HasOne OpportunityScore     // score 0-100 (relation, PAS colonne!)
valuation()           → HasOne CompanyValuation      // fourchette prix
financialData()       → HasMany FinancialData        // données Pappers
officers()            → HasMany CompanyOfficer       // dirigeants
bodaccAnnouncements() → HasMany BodaccAnnouncement   // annonces brutes
difficultyReasons()   → HasMany DifficultyReason     // raisons difficulté (Legifrance)
procedureTimeline()   → HasMany ProcedureTimeline    // timeline procédures (source: BODACC local, ProcedureTimelineService)
documents()           → HasMany CompanyDocument      // documents liés
enrichmentLogs()      → HasMany EnrichmentLog        // logs enrichissement
favorites()           → HasMany Favorite             // favoris utilisateur
publicContracts()     → HasMany PublicContract       // marchés publics DECP (FK via siren)
```

**Autres modèles existants (hors relations Company) :**
- `MaNews` — presse M&A (`ma_news`). Clé unique `(source, external_id)`. Champs : source, url, titre, resume, date_publication, type_operation, montant_euros, acheteur, cible, ville, is_relevant, siren, siren_confidence, claude_processed + **Phase B** : `secteur VARCHAR(100)`, `is_pme BOOLEAN`, `pays_acheteur VARCHAR(50)`. Sources actives : `'latribune'`, `'google_news_ma'`, `'google_news_opa'`, `'google_news_pme'`, `'maddyness'`.
- `PublicContract` — marchés publics DECP (`public_contracts`). Jointure via `siren` (pas `id`). uid unique.
- `Listing` — annonces de cession (`listings`). Clé unique `(source, external_id)`. Champs : titre, secteur_raw, commune, departement, prix_demande, ca_min, ca_max, motif_cession, date_publication, siren (nullable), siren_confidence, url, is_active. Sources actives : `'jal'` (annonces-legales.fr, ~81% SIREN), `'greffe'` (lelegaliste.fr, ~97% SIREN), `'transentreprise'` (RSS CCI/CMA, 0% SIREN). Total : 333 annonces (mai 2026).
- `BodaccScan` / `BodaccScan2025` / `BodaccScanJob` — suivi des scans BODACC
- `ScanHistory` — historique des scans
- `DataCoverageStat` — statistiques de couverture données
- `RcsChange2025` — changements RCS 2025 (Module Cessions)
- `CsvImport` — imports CSV (Module Cessions)
- `User` — utilisateur Laravel (auth Fortify)

**Pièges fréquents :**
- `opportunity_score` est une **relation HasOne**, jamais une colonne. Toujours : `$company->opportunityScore->score`
- Utiliser `with(['opportunityScore', 'valuation'])` pour éviter les N+1
- `updateOrCreate(['siren' => $siren], [...])` — le SIREN est la clé d'unicité

### Champs Clés de `Company`

| Champ | Type | Description |
|-------|------|-------------|
| `siren` | string(9) | Clé unique — identifiant légal |
| `health_status` | enum | `liquidation / judicial_recovery / collective_procedure / in_difficulty / healthy / unknown` |
| `is_target` | boolean | `true` si procédure collective détectée → eligible au scoring |
| `procedure_date` | date | Date de la procédure (fraîcheur pour score) |
| `effectifs` | integer | Nombre d'employés (source : Annuaire Entreprises) |
| `naf_code` | string | Code NAF (secteur activité) |

---

## 4. Services — Responsabilités & Interfaces

### 4.1 Pipeline BODACC → Company

```
BodaccScanner          Parcourt BODACC par pagination (200ms/appel), extrait SIRENs
    ↓
CompanyAggregator      Appelle INSEE + BODACC, fusionne dans CompanyDto
    ↓
CompanySynchronizer    Orchestre : fetch → aggregate → upsert
    ↓
CompanyRepository      upsertFromDto() → persistance + qualification
    ↓
CompanyQualifier       Analyse annonces → attribue health_status + is_target
```

### 4.2 Moteur de Score (`Services/Scoring/`)

`OpportunityScorer` agrège 5 critères (tous implémentent `CriterionInterface::evaluate()`):

| Critère | Fichier | Points | Logique principale |
|---------|---------|--------|--------------------|
| Secteur NAF | `SectorCriterion.php` | 30 | Tech (62-63) = 28-30pts, Commerce = 18-20pts |
| Santé | `HealthCriterion.php` | 25 | Redressement = 25, Liquidation = 12 |
| Taille effectifs | `SizeCriterion.php` | 20 | Sweet spot 10-20 employés = 20pts |
| Fraîcheur | `TimelineCriterion.php` | 15 | < 3 mois = 15pts, > 3 ans = 4pts |
| Difficultés | `DifficultyCriterion.php` | 10 | 0 raison = 10pts, pénalité insolvabilité/fraude |

**Pour ajouter un critère :** implémenter `CriterionInterface`, l'injecter dans `OpportunityScorer`.

### 4.3 Moteur de Valorisation (`Services/Valuation/`)

`ValuationCalculator` applique jusqu'à 3 méthodes (toutes implémentent `ValuationStrategy`):

| Méthode | Fichier | Condition | Coefficient santé |
|---------|---------|-----------|------------------|
| Multiples effectifs | `EmployeeMultipleMethod.php` | Toujours (si effectifs > 0) | Liquidation: 0.20 / Redressement: 0.50 |
| Multiples CA | `RevenueMultipleMethod.php` | Si `FinancialData` dispo (Pappers) | idem |
| Patrimoniale | `PatrimonialMethod.php` | Si bilan complet (Pappers) | Liquidation: 0.30 / Saine: 1.0 |

Résultat = moyenne pondérée → `ValuationResult` (min/médiane/max + confiance).

**Bonus marchés publics** — `computePublicContractsBonus()` appliqué en post-calcul si des contrats DECP actifs existent (table `public_contracts`, `date_fin_estimee >= today`, FK via `siren`) :

| Montant contrats actifs | Multiplicateur |
|------------------------|---------------|
| < 100k€ | ×1.05 |
| 100k–500k€ | ×1.10 |
| 500k–2M€ | ×1.20 |
| > 2M€ | ×1.30 |

Guards de sécurité : `MAX_VALUATION = 500M€`, `MAX_EMPLOYEES = 10 000`.

### 4.4 Services d'Enrichissement

Services racine (`Services/`) et sous-dossier (`Services/Enrichment/`) :

| Service | Fichier | Source API | Coût | Données |
|---------|---------|-----------|------|---------|
| `AnnuaireEntreprisesService` | Services/ | Annuaire Entreprises | Gratuit | Adresse, effectifs, NAF |
| `LegifranceService` | Services/ | Legifrance | Gratuit | Raisons difficulté (texte) |
| `ProcedureTimelineService` | Services/ | BODACC local | Gratuit | Reconstitue la timeline procédure depuis les annonces BODACC en base — aucun appel API BOAMP |
| `PappersService` | Services/ | Pappers | 0.10€/appel | Financiers + dirigeants |
| `InpiEnrichmentService` | Services/ | INPI | Gratuit | Capital social, forme juridique, dirigeant principal, bilans PDF — `enrichCompany()` (table companies) et `enrichSiren()` (table bodacc_scan) |
| `InfogreffeService` | Services/ | Infogreffe | Gratuit | Données judiciaires complémentaires |
| `BanGeocoderService` | Services/ | API BAN (adresse.data.gouv.fr) | Gratuit | Géocodage lat/lng des adresses |
| `NafService` | Services/ | config/naf.php | — | Labels NAF, familles M&A, scores sectoriels |
| `BodaccScanService` | Services/ | BODACC | Gratuit | Scan annonces (racine) |
| `InseeService` | Services/INSEE/ | SIRENE (INSEE) | Gratuit | Identité légale |

---

## 5. DTOs — Convention de Nommage & Usage

```php
CompanyDto               // Agrège InseeDto + BodaccDto
InseeDto                 // Réponse normalisée INSEE/SIRENE
BodaccDto                // Réponse normalisée BODACC (collection d'annonces)
BodaccAnnouncementDto    // Une seule annonce BODACC
OpportunityScoreDto      // Résultat scoring (score, level, confidence, criteria)
ValuationResult          // Résultat valorisation (min, median, max, methods)
MethodResult             // Résultat d'une seule méthode de valorisation
```

**Règle :** Ne jamais passer de tableaux bruts (`array`) entre Services. Toujours utiliser un DTO.

---

## 6. Connecteurs Saloon (`Http/Integrations/`)

Un connecteur par source externe. Chaque connecteur contient :
- `{Source}Connector.php` — URL de base, headers, auth
- `Requests/{Verb}{Resource}.php` — Un fichier par endpoint

| Connecteur | Dossier | Requests principales | Rate Limit |
|-----------|---------|---------------------|-----------|
| `InseeConnector` | `Integrations/Insee/` | `GetInseeSirene` | 500ms + pause 60s si 429 |
| `BodaccConnector` | `Integrations/Bodacc/` | `GetBodaccAnnouncements`, `GetBodaccScanPage` | 200ms |
| `BodaccScanConnector` | `Integrations/Bodacc/` | Scan alternatif (stratégie différente) | 200ms |
| `AnnuaireEntreprisesConnector` | `Integrations/AnnuaireEntreprises/` | `GetCompanyRequest`, `SearchByNameRequest` (ajouté 2026-05-24 — recherche par nom + département pour `SirenResolverService`) | 300ms |
| `PappersConnector` | `Integrations/Pappers/` | `GetCompanyRequest` | 1s |
| `InpiConnector` | `Integrations/Inpi/` | `GetComptesAnnuelsRequest` | 1s |
| `DilaConnector` | `Integrations/Dila/` | `ConsultArticleRequest`, `SearchLegifranceRequest`, `SearchBodaccRequest` | 1s |
| `BanConnector` | `Integrations/Ban/` | `GetGeocodeRequest` | 300ms |
| `InfogreffeConnector` | `Integrations/Infogreffe/` | — | 1s |
| `ClaudeConnector` | `Integrations/Claude/` | `ExtractMaEntitiesRequest` (POST /v1/messages) | 500ms entre batches (dans MaNewsExtractor) |
| `NtfyConnector` | `Integrations/Ntfy/` | `PublishMessageRequest` (POST /{topic}, body string) | — (1 notif/jour, via `NtfyService`) |

Les rate limits sont gérés dans les Services (pas dans les Connectors).

⚠️ **`ClaudeConnector` — `HasJsonBody` obligatoire sur les Requests POST** : sans le trait `HasJsonBody` + `implements HasBody`, Saloon ignore silencieusement `defaultBody()` et envoie un body vide → HTTP 400 côté Anthropic. `ExtractMaEntitiesRequest` utilise les deux.

> **Note :** Deux connecteurs BODACC existent (`BodaccConnector` et `BodaccScanConnector`) pour des stratégies de scan différentes. `DilaConnector` est disponible (OAuth2 PISTE) mais non utilisé dans les enrichissements automatiques — `enrich:legifrance` analyse les annonces BODACC déjà en base.

---

## 7. Controllers — Conventions

```php
// CORRECT : Controller délègue
public function index(CompanyRepository $repo, Request $request): Response
{
    $data = $repo->getTopOpportunities(10);
    return Inertia::render('Opportunites', ['companies' => $data]);
}

// INCORRECT : logique dans le Controller
public function index(Request $request): Response
{
    $data = Company::where('is_target', true)->where('health_status', 'liquidation')...
    // ← déplacer dans le Repository
}
```

**Route → Controller → Service/Repository → View (Inertia)**

Les données pour les pages Inertia arrivent **uniquement via les props** (pas d'API fetch côté client, sauf `/api/companies/{id}/enrichment`).

---

## 8. Commands Artisan — Pattern Standard

```php
// Structure standard d'une Command
public function handle(Service $service): int
{
    $this->info('Démarrage...');
    $bar = $this->output->createProgressBar($total);

    foreach ($items->chunk(200) as $chunk) {
        // reconnect BDD si longue durée
        DB::reconnect();

        foreach ($chunk as $item) {
            try {
                $service->process($item);
                $bar->advance();
            } catch (Exception $e) {
                $this->error("Erreur sur {$item->siren}: {$e->getMessage()}");
            }
        }
    }

    $bar->finish();
    $this->info('Terminé.');
    return Command::SUCCESS;
}
```

Toutes les commandes batch utilisent `chunk(200)` + reconnexion BDD + gestion d'erreur par item.

---

## 9. Repository — 3 Repositories

Toute requête complexe (multi-join, sous-requête, tri par relation) doit être dans le Repository correspondant, jamais dans les Controllers.

### `CompanyRepository` — pipeline BODACC + opportunités M&A

```php
// Pipeline BODACC
upsertFromDto(CompanyDto $dto): Company

// Filtres UI
getTopOpportunities(int $limit = 10): Collection
getDistinctSectors(bool $onlyScoredCompanies): Collection
getDistinctDepartments(bool $onlyScoredCompanies): Collection

// Dashboard (/) — OPT-R1 (OPTIMISATION.md §16) : agrégation déplacée du controller vers le repository.
getDashboardStats(): array               // KPIs Dashboard (total companies/targets/scored/valuations + stats score + recent_scans). Cache::remember interne (CacheKeys::DASHBOARD_STATS, TTL DASHBOARD_TTL=90min). Agrégation companies 230k + 2 LEFT JOIN DISTINCT (PATTERNS.md §6).
getDashboardTopOpportunities(): array    // Top 10 opportunités (sans is_favorite — injecté par le controller). Cache::remember interne (CacheKeys::DASHBOARD_TOP_OPPORTUNITIES, TTL 90min).
// ⚡ Réchauffées hors requête HTTP par la commande `dashboard:warm` (cron 30 min). Cold ~1,4 s → ~26 ms warm.

// Liste entreprises (page Entreprises) — filtres search/health_status/is_target/sectors/departments/effectifs
getPaginatedCompanies(array $filters, string $sortBy = 'name', string $sortOrder = 'asc', int $perPage = 20): LengthAwarePaginator
// ⚠️ Tri : les noms non-diffusables ([ND], [NON-DIFFUSIBLE], tout [xxx], vide/null) sont toujours
//          poussés en fin de liste via orderByRaw CASE WHEN, quel que soit le sort_by demandé.
// ⚠️ sort_buffer_size : le CASE WHEN empêche MySQL d'utiliser l'index `name`, forçant un filesort.
//    Sur 33k+ lignes avec sort_buffer_size=256KB (défaut MySQL 5.7), cela provoque HY001 (Out of sort memory).
//    Solution : if (DB::getDriverName() === 'mysql') { DB::statement('SET SESSION sort_buffer_size = 33554432'); }
//    Guard obligatoire — ce SET échoue sur SQLite (tests). Scoped à la connexion courante.

// Opportunités filtrées (P-2) — $filters extrait depuis OpportunityFilterRequest
getPaginatedOpportunities(array $filters, string $sortBy, string $sortOrder, int $perPage): LengthAwarePaginator
// ⚠️ Tri `name`/`city` (août 2026) : les valeurs inexploitables (NULL, vide, `[ND]`, `[NON-DIFFUSIBLE]`)
//    sont poussées EN FIN dans les DEUX sens via `orderByRaw("(col IS NULL OR col = '' OR col LIKE '[%') asc")`.
//    Sans ça, un tri ascendant ouvrait sur 243 lignes affichées « — » (`[` précède `A` en ASCII).
//    Même convention que `getPaginatedCompanies()` et `applyVendeurSort()`. Partagé avec la page Opportunités.
//    ⚠️ Cette expression de tête rend tout index sur `name`/`city` inutilisable — cf. `PATTERNS.md` §6 Technique 6.
// ⚠️ Tris `valuation` et `effectifs` (août 2026) : même garde, étendue à ces deux branches. `valuation`
//    est absente sur 44 % des reprises (15 671/35 253) et `effectifs = 0` vaut « non renseigné »
//    (19 327 lignes, la colonne est NOT NULL DEFAULT 0) — un tri croissant ouvrait sur 15 lignes « — ».
//    Garde `(companies.effectifs IS NULL OR companies.effectifs = 0) asc` / `valuation_median IS NULL asc`.
//    ⚠️ Affecte aussi la page Opportunités (`OpportunityFilterRequest` accepte ces deux `sort_by`) —
//    dans le sens de la convention déjà appliquée à `name`/`city` sur cette même méthode.
//    ⚠️ INVARIANT : les 3 repositories poussent les manquants EN FIN dans les deux sens. La fusion
//    multi-couches de la carte d'accueil (`CarteController::sortValue`) reproduit cette règle en PHP ;
//    y déroger (ex. `COALESCE(col, -1)`) fait réapparaître des doublons entre pages.
// ⚠️ Tri `famille` (août 2026, colonne « Secteur » du tableau de la carte d'accueil) : `orderByRaw`
//    sur `NafService::buildFamilleSQL('companies.naf_code', withDot: true)` — le tri porte sur le
//    LIBELLÉ de famille affiché, pas sur `naf_code` (qui classerait « 01.11Z » avant « 62.01Z »).
//    Expression non indexable (filesort ~35k lignes, mesuré ~180 ms) — acceptable car déclenchée par
//    un clic explicite sur l'en-tête. Cf. PATTERNS.md §6 Technique 6.
getOpportunitiesForExport(array $filters): Builder   // prêt pour ->chunk(500)
getActiveOfficersBySirens(array $sirens): Collection
// Dirigeants actifs datés (name, role, birth_date) GROUPÉS PAR SIREN — une requête pour toute une
// page. Source : `company_officers` (import INPI RNE : 42 851 des 43 391 dates de naissance).
// Couverture : **89 % des reprises** (31 404/35 253), 3 annonces sur 501. Mesuré 4 ms / 15 SIREN,
// 12 ms / 100. Alimente la colonne « Dirigeant » du tableau de la carte d'accueil
// (`CarteController::attachDirigeants`).
// ⚠️ Renvoie TOUS les dirigeants datés d'un SIREN, pas un seul : le choix de celui à afficher dépend
//    de la tranche d'âge filtrée (1,4 % des reprises en ont plusieurs) — il appartient à l'appelant.
// ⚠️ Attaché APRÈS la pagination → colonne non triable (absente de `CarteController::SORTABLE`).
getLatestFinancialsBySirens(array $sirens): Collection
// Dernier exercice déposé (revenue + fiscal_year) indexé par SIREN — une requête pour toute une page
// (≤ 15 SIREN), mesurée < 3 ms. Alimente la colonne « CA » du tableau de la carte d'accueil
// (`CarteController::attachFinancials`, appelée dans `wrapTable` pour les 3 couches).
// `financial_data` portant un exercice par ligne, le millésime max est retenu côté PHP : un `MAX()`
// SQL ne permettrait pas de rapporter l'année ET le CA du MÊME exercice.
// ⚠️ Attaché APRÈS la pagination → la colonne n'est pas triable (absente de `CarteController::SORTABLE`).
getOpportunitiesStats(): array                       // KPIs — Pattern 6 : LEFT JOIN DISTINCT (1 requête au lieu de 6)
```

Clés reconnues dans `$filters` : `score_min`, `score_max`, `level[]`, `naf_search`, `departments[]`,
`effectifs_min`, `effectifs_max`, `health_status[]`, `valuation_min`, `valuation_max`,
`has_valuation`, `has_financial_data`, `procedure_freshness`, `favorites_only`, `search`, `_visitor_id`, `famille`, `include_unscored`, `since_days`, `plan_cession_only`, `plan_cession_sirens`.

**Filtre `since_days` (juin 2026, carte d'accueil — fraîcheur)** : entier `7/30/90/365` (validé via `App\Support\Freshness`). `buildOpportunityQuery()` applique `where('procedure_date', '>=', Freshness::cutoffFor($period))`. ⚠️ Distinct de `procedure_freshness` (qui est 3/6/12 mois) — ne pas confondre. Opt-in (null = pas de filtre), activé par `CarteController` (segmented control « Fraîcheur »). Même logique dans `VendeurRepository::getVendeursPotentiels` (sur `dernier_signal`) et `getListings` (sur `date_publication`) — cohérent avec les compteurs par tranche des cercles carte.

**Filtre `age_min` / `age_max` (août 2026, carte d'accueil — âge du dirigeant)** : opt-in, source `company_officers.birth_date`. `buildOpportunityQuery()` pose un `whereExists` sur les dirigeants **actifs** dont la date de naissance tombe dans la fenêtre calculée par `App\Support\AgeDirigeant::birthDateWindow()`.

⚠️ **Le filtre porte sur la COLONNE convertie en fenêtre de dates, jamais sur `YEAR(CURDATE()) - YEAR(birth_date)`** — une fonction appliquée à la colonne rendrait l'index `co_company_birth_active_idx` inutilisable (`PATTERNS.md` §6 Technique 5). Mesuré sur la tranche 60-70 : **313 ms sans index → 116 ms avec**, `EXPLAIN` en `Using index`.

⚠️ **Sémantique d'absence identique aux effectifs** : un dirigeant sans date de naissance est **exclu** dès qu'une borne est posée — on ne mélange pas lignes conformes au filtre et lignes inconnues. Couverture : **89 % des reprises, 72 % des vendeurs** (deux fois mieux que l'effectif). Même filtre côté `VendeurRepository::getVendeursPotentiels` (colonne `age_dirigeant` déjà indexée, il n'a rien fallu ajouter).

⚠️ Sémantique **« au moins un dirigeant dans la tranche »** : la somme des 5 tranches vaut 31 450 pour 31 394 reprises datées — **56 entreprises ont deux dirigeants dans des tranches différentes** et comptent dans les deux. Sans effet sur l'UI (tranche unique), mais à savoir avant d'additionner des compteurs. L'alternative (filtrer sur `MIN(birth_date)`, donc sur le seul dirigeant affiché) a été mesurée : **937 ms contre 116 ms pour 6 lignes d'écart sur 5 195** → écartée, la cohérence d'affichage est réglée côté `attachDirigeants()`.

**Flag `include_unscored` (juin 2026, carte d'accueil — couche « Reprises » exhaustive)** : opt-in (bool). Si présent, `buildOpportunityQuery()` remplace `whereHas('opportunityScore')` par `where('is_target', true)` → renvoie **TOUTES les reprises**, scorées OU non (score `null`). `getPaginatedOpportunities()` bascule alors le tri `score` sur un **LEFT JOIN** `opportunity_scores` + `orderByRaw('opportunity_scores.score IS NULL')` (non scorées en fin). **Non-breaking** : activé uniquement par `CarteController::opportunitesTable()` ; la page Opportunités, l'export CSV et `getOpportunitiesStats()` gardent le comportement par défaut (scorées seules, INNER JOIN). Cohérence cercles ↔ tableau vérifiée (dept 75 × « Conseil & Services B2B » = 363 des deux côtés).

**Injection `NafService` (constructeur, en plus de `CompanyQualifier`) + filtre `famille` (juin 2026, page d'accueil Carte)** : `buildOpportunityQuery()` applique un `whereRaw` sur `NafService::buildFamilleSQL('companies.naf_code', withDot: true)` **uniquement si la clé `famille` est présente** dans `$filters` (non-breaking — aucune requête existante n'est affectée). Garantit que la table du tableau de la page Carte reste cohérente avec les cercles agrégés par famille de la carte (vérifié : dept 75 × « Tech & Numérique » = 188 des deux côtés).

**Multi-sélection `famille` + `naf_search` (juin 2026, filtres multi-valeurs Carte)** : `famille` et `naf_search` acceptent désormais **une valeur unique (string) OU plusieurs (array)** — `(array) $filters[...]`. `famille` → `whereRaw("({$familleSql}) IN (?,?,…)", $familles)` ; `naf_search` → un seul `where(closure)` qui **OR** un dual-LIKE (`naf_code` + `REPLACE(.,'')`) par code. `departments[]` était déjà un tableau. Rétro-compatible (string = tableau d'un élément).

**`hasValidNumericFilter(array $filters, string $key): bool`** — helper privé utilisé pour tester les filtres numériques. Contrairement à `empty()`, retourne `true` pour la valeur `0` (cas : score_min=0, effectifs_min=0). Toujours utiliser ce helper à la place de `!empty()` sur les filtres numériques.

**Favoris scopés à la page courante** — dans `getPaginatedOpportunities()`, les favoris sont chargés avec un `whereIn('company_id', $currentPageCompanyIds)` avant le `keyBy`. Évite de charger tous les favoris du visiteur en mémoire quand la collection est grande.

### `AnalyticsRepository` — données page Analytics

Injecte `NafService` **et** `CompanyRepository` via constructeur (OPT-R2 — `getTopOpportunitiesData` réutilise `CompanyRepository::getTopOpportunities`).

```php
// Page Analytics — cache + calcul centralisés (OPT-R2, OPTIMISATION.md §17) : déplacés du controller vers le repository.
getAnalyticsIndexData(): array          // Cache::remember(CacheKeys::ANALYTICS_INDEX, ANALYTICS_TTL=90min) du bloc agrégé : stats + scoreDistribution/Ranges + confidence + topSectors/Regions + geographicData + topNafCodes. Lu par AnalyticsController::index() ET la commande analytics:warm.
getTopOpportunitiesData(): array        // Cache::remember(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES, 90min) — top 10 (sans is_favorite, injecté par le controller). Délègue à CompanyRepository::getTopOpportunities(10).

getScoreDistribution(): Collection      // Répartition par niveau
getScoreRanges(): array                 // Histogramme par tranches de 10 pts
getConfidenceDistribution(): Collection
getTopSectors(): Collection             // Top 10 secteurs (score ≥ 60)
getTopRegions(): Collection             // Top 10 départements (score ≥ 60)
getGeographicData(): Collection         // Données carte par département. ⚠️ ~850 ms (35k probes PK companies pour postal_code) — non indexable, absorbé par le warming (pas de cache propre, lu dans getAnalyticsIndexData)
getTimelineData(int $months = 6): Collection  // Évolution N derniers mois (6/12/24 — paramètre dynamique). ⚡ OPT-R2 : caché PAR VALEUR de months (clé analytics.timeline.v1.{months}, TTL 90min), les 3 vues préchauffées par analytics:warm. S'appuie sur l'index bodacc_announcements.date (range scan index-only, 780ms → 47ms).
getCompaniesMap(array $departments, bool $includeUnscored = false, ?array $bounds = null): array  // Entreprises géocodées — endpoint JSON à la demande (carte). **Payload +`postal_code` (août 2026)** : la colonne était SELECTionnée mais supprimée par le mapping final → repli de localisation côté carte quand `city` est absente (le front en dérive le département via `deptFromPostalCode`). ⚠️ Payload caché modifié → clé controller `analytics.companies_map` bumpée en **`v2`**. Sans `bounds` : filtre département, cache controller 1h, plafond 300. Avec `bounds` (cadre visible north/south/east/west, carte d'accueil zoom ≥ 8 via `App\Support\MapBounds::fromRequest`) : `whereBetween` lat/lng → renvoie les points RÉELLEMENT en vue (couverture locale complète, plafond 1000, NON caché) ; corrige le piège « département + padding 1,5° » (~9 départements ramenés) qui saturait le plafond de 300 et évinçait les points locaux (ex. Saint-Vit : 3/4 → 4/4). `includeUnscored` (opt-in, juin 2026) : si true → `where is_target=true` + LEFT JOIN opportunity_scores (TOUTES les reprises géocodées, scorées ou non, scorées d'abord via `orderByRaw('score IS NULL')` + `score DESC`) ; si false (défaut, page Analytics via GeographicMap) → `whereHas('opportunityScore')` (scorées seules, inchangé). Colonnes SELECT qualifiées `companies.` (compat leftJoin). Alimente AUSSI les markers individuels de la couche Reprises de la carte d'accueil (HomeMap, zoom ≥ 8, appelé avec include_unscored=1 pour rester cohérent avec ses cercles exhaustifs). ⚠️ Aujourd'hui aucun point ajouté par include_unscored (0 reprise géocodée non scorée au national, 19704=19704) — anticipe le futur géocodage des non scorées.
getTopNafCodes(int $limit = 30): Collection // Top codes NAF détaillés (is_target + scorés) — code, label, famille, count, pct, avg_score, excellent_cnt, good_cnt. Cache 1h interne (analytics.top_naf_codes.v1), appelé dans getAnalyticsIndexData
getCarteOpportunitesMaxDate(): ?string      // Carte d'accueil — MAX(procedure_date) des reprises, affichée sous le filtre « Fraîcheur » : sans elle, impossible de distinguer « aucune reprise récente » de « données en retard ». ~30 ms (pas d'index sur `procedure_date`, filtre `is_target` sur 374k lignes) → sortie de la requête HTTP par le cache `CacheKeys::CARTE_FRESHNESS_REPRISES` (TTL CARTE_TTL), réchauffé par `carte:warm`.
getCarteOpportunites(): Collection          // Carte d'accueil — couche « Reprises » : TOUTES les reprises (where is_target=true), scorées OU NON (vision générale, pas classement). Avant juin 2026 : INNER JOIN opportunity_scores (scorées seules ~34k) → ~1/3 des reprises invisibles. Plus de JOIN. Garde DOM-TOM, famille via NafService::buildFamilleSQL('companies.naf_code', withDot:true). **+ compteurs par tranche de fraîcheur** `count_7d/30d/90d/365d` = SUM(procedure_date >= cutoff) via `App\Support\Freshness::cutoffs()` (filtre période côté front, 0 requête en plus). Cache CacheKeys::CARTE_OPPORTUNITES (**v3**, TTL CARTE_TTL=90min), réchauffé par `carte:warm`. Cold ~213 ms.
```

⚡ **OPT-R2 (OPTIMISATION.md §17)** : la page `/analytics` était lente car (1) `getTimelineData` (~780 ms) tournait HORS cache à chaque requête (full scan `bodacc_announcements`, dépend de `?timeline_months`), (2) le bloc caché (~1,5 s, dominé par `getGeographicData` 850 ms) s'exécutait dans la requête HTTP à l'expiration du cache. Fix : index `bodacc_announcements.date` (migration `2026_06_01_000004`) + Stratégie A — calcul/cache déplacés dans le repository, `getTimelineData` caché par months, commande `analytics:warm` (cron 30 min) réchauffe les 5 clés, TTL 1 h → 90 min. Cold ~2,3 s → ~3–17 ms warm. Fingerprint identique.

### `VendeurRepository` — données Module Vendeur

```php
getStats(): array                              // KPIs dashboard. ⚡ OPT-V3 (OPTIMISATION.md §18) : les 4 agrégats lourds (total_vendeurs + signaux direction/capital/siège) lus sur `vendeur_potentiels` (COUNT/SUM(signal_*) ~320 ms) au lieu de l'agrégation `bodacc_scan` 24 mois (~16,7 s) — byte-identique. nb_acquereurs/nb_scores/nb_tres_probable/listings/presse inchangés (légers). Cache `vendeur.stats.v5` TTL 26h, réchauffé par `vendeur:rebuild-potentiels`.
getTopVendeurs(int $limit = 10): Collection    // Top N par nb de signaux (dashboard). ⚡ OPT-V3 : `ORDER BY nb_signaux DESC, siren DESC LIMIT N` sur `vendeur_potentiels` (index `(nb_signaux, siren)`, backward scan, `Using index`, 19 ms) — remplace l'agrégation `bodacc_scan` GROUP BY + attachOpportunityData/attachVendeurScoreData (~18,3 s, méthodes supprimées). Tous les champs déjà figés au rebuild. Tie-break `siren DESC` déterministe. Cache `vendeur.top_{n}.v3` TTL 26h, réchauffé par `vendeur:rebuild-potentiels`.
getVendeursPotentiels(array $filters, int $perPage): LengthAwarePaginator
                                               // ⚡ OPT-V1 (OPTIMISATION.md §10) : lecture directe de la table précalculée `vendeur_potentiels` (1 ligne/SIREN, 169 374). Filtres (famille/departement/has_score/has_listing/search/nb_signaux_min/age_min/age_max) + tri + pagination 100% SQL-level via `applyVendeurSort()` (privé). ~60 s cold → 26–46 ms. Plus de cache file 177k, memory_limit 1024M, tri/post-query PHP. `through()` normalise la shape (mêmes clés que l'ancien : booléens, valuation float). **+`age_dirigeant`** (juin 2026, carte d'accueil) — colonne déjà présente dans `vendeur_potentiels`, exposée au front. **+`ville` et `departement_carte`** (août 2026) — `code_postal` est un `char(2)` (code **département**) : sans `ville`, le tableau de la carte d'accueil affichait « 34 » en guise de localisation. `sort_by` accepte en plus **`ville`**.
                                               // ⚠️ **Filtre `departement` — deux formats acceptés (août 2026)** : la carte d'accueil envoie le code CANONIQUE (DOM sur 3 car., ses cercles étant agrégés sur `departement_carte`), le dropdown du Module Vendeur envoie 2 car. Le filtre aiguille par longueur (`3 → whereIn(departement_carte)`, `≤2 → whereIn(code_postal)`). Avant, la troncature systématique à 2 car. faisait renvoyer **tous les DOM (6 126)** au clic sur le cercle Guadeloupe (**1 236**) → tableau ≠ carte. Vérifié sur 971/972/974/976 + non-régression `'97'` = 6 126.
getAcquereurs(array $filters): array           // Acheteurs actifs — retourne shape paginée {data, total, per_page, current_page, last_page}. ⚡ OPT-V4 (OPTIMISATION.md §19) : jeu de base agrégé caché via driver **`database`** (était `file` — blob 9,57 Mo tient en MEDIUMTEXT 16 Mo), clé `acquereursCacheKey()` `vendeur.acquereurs_all_v3_{year}_{md5(famille.cessionType)}`, TTL 90 min (`ACQUEREURS_TTL`). Cold ~12 s/an (scan JSON `bodacc_raw` ~44k `cession_fonds` + `json_decode` PHP, non-indexable) → warm ~150–220 ms. Réchauffé hors requête HTTP par `vendeur:warm-acquereurs` (cron 30 min, vues par défaut `famille=''` 2024+2025).
warmAcquereurs(): array                         // ⚡ OPT-V4 : Cache::forget + recalcul des vues par défaut (famille='', 2024+2025). Appelée par la commande `vendeur:warm-acquereurs`. Helper privé `acquereursCacheKey()` = clé partagée lecture/warm.
getVendeurDetail(string $siren): ?array        // Fiche détail vendeur : données bodacc_scan + LEFT JOIN companies (city → annuaire_enriched, capital_social, forme_juridique, inpi_enriched_at, company_id, opportunity_score, valuation_median) + LEFT JOIN financial_data (dernier_exercice) + signaux classifiés + has_plan_cession (bodacc_announcements LIKE '%plan de cession%') + listing_detected (Listing depuis table `listings` si SIREN résolu) + dissolution_detail (via getDissolutionDetail() — double JSON decode bodacc_raw.fields.modificationsgenerales) + financial_history (via getFinancialHistory() — 3 derniers exercices financial_data : fiscal_year, revenue, profit, source) + ma_news_mentions (via getMaNewsMentions() — jusqu'à 5 articles ma_news pertinents avec ce SIREN, triés date DESC)
// Méthodes privées : getDissolutionDetail(string $siren): ?array / getFinancialHistory(?int $companyId): array / getMaNewsMentions(string $siren): array
getAnnonces(array $filters, int $perPage = 25): array
                                               // Feed paginé des plans de cession BODACC. ⚡ Perf (mai 2026) : le scan `content LIKE '%plan de cession%'` (non-indexable, 1,12M lignes, ~10s) ne tourne plus à chaque requête. `buildAnnoncesBaseSet()` (privé) met en cache le jeu de base complet (≈486 lignes enrichies : company + vendeur_scores + nature parsée + **famille calculée en SQL**), clé `vendeur.annonces_base.v1` TTL 1800s. getAnnonces filtre (search/departement/famille) + pagine en PHP. Shape paginée {data, total, per_page, current_page, last_page}. ~10s/requête → 5ms warm / 3s cold.
getAnnoncesDepartements(): array               // Départements distincts ayant des annonces plans de cession (dérivé du même cache `vendeur.annonces_base.v1` — plus de 2e scan LIKE).
getListings(array $filters, int $perPage = 25): array
                                               // Feed paginé des annonces de cession — source table `listings` (JAL + Greffe + Transentreprise combinés). Filtres : search (titre/secteur_raw/commune), `departement` (**`whereIn` — mono ou multi-valeurs** depuis juin 2026, page Carte), sub_source (jal|greffe|transentreprise|all), page. Shape paginée {data, total, per_page, current_page, last_page}.
                                               // ⚠️ Déduplication JAL/Greffe (2026-05-26) : `ROW_NUMBER() OVER (PARTITION BY siren ORDER BY CASE source WHEN 'greffe' THEN 1 WHEN 'jal' THEN 2 ELSE 3 END, date_publication DESC)` — pour un SIREN résolu présent dans plusieurs sources, seule la meilleure est affichée (Greffe > JAL > Transentreprise). Les annonces sans SIREN (Transentreprise) sont toujours incluses via `WHERE listings.siren IS NULL OR dedup.rn = 1`.
                                               // ⚠️ **Recherche (août 2026)** : `search` couvre titre / secteur_raw / commune **+ `listings.siren` (prefix) + `c.name`** (la jointure `companies AS c` existait déjà → 0 requête en plus). Avant, chercher un SIREN sur la couche Annonces renvoyait **toujours 0** alors que l'UI l'annonçait. Wildcards SQL échappés (`\ % _`).
                                               // ⚠️ **Tri (août 2026)** : `sort_by` (`titre|commune|prix_demande|vendeur_score|date_publication`, défaut `date_publication`) + `sort_dir`, whitelistés puis appliqués par `applyListingSort()` (privé) — l'`orderBy` était figé en dur. Appliqué APRÈS le `count()` (le total n'a pas à être trié).
                                               // ⚠️ Département CANONIQUE (juin 2026, carte d'accueil) : le filtre `departement` porte sur l'expression `listingDeptSql()` (Corse `2a`/`2b`→`20`, DOM 3 car.), PAS sur la colonne brute — les valeurs passées sont donc canoniques (cohérent avec les cercles carte + `getListingsDepartements`). SELECT enrichi d'un alias `dept_canonical` (consommé par `CarteController` pour la localisation drill-down).
getListingsDepartements(): array               // Départements distincts CANONIQUES (`SELECT DISTINCT listingDeptSql(departement)` — Corse `2a`/`2b`→`20`, juin 2026) dans la table `listings` (filtres onglet Annonces légales + carte d'accueil). ⚠️ Le dropdown affiche désormais `20` (et plus `2a`/`2b`).
getAcquereurDetail(string $siren): ?array      // Fiche détail acheteur : identité + stats + historique acquisitions avec cédants. ⚠️ listepersonnes dans bodacc_raw est un JSON-string encodé — JSON_EXTRACT MySQL ne traverse pas ce double-encodage. Utiliser LIKE '%{siren}%' pré-filtre + vérification PHP niveau sur json_decode($row->lp_str)
getDistinctFamilles(): array                   // ⚡ OPT-V1 : SELECT DISTINCT famille sur `vendeur_potentiels` (colonne précalculée) → <10ms (était ~13s scan bodacc_scan). Cache vendeur.familles.v2 (3600s)
getDistinctDepartements(): array               // ⚡ OPT-V1 : SELECT DISTINCT code_postal (2 ch.) sur `vendeur_potentiels` → <40ms. Cache vendeur.departements.v2 (3600s)
searchVendeurs(string $q, int $limit = 8): array
                                               // ⚡ OPT-V1 : lecture directe table indexée `vendeur_potentiels` (SIREN prefix ou raison_sociale LIKE, tri nb_signaux) → <50ms. Plus de stratégie cache-first.
getAnalyseAggregates(string $famille = ''): array
                                               // ⚡ OPT-V2 (OPTIMISATION.md §11) : GROUP BY/SUM triviaux sur `vendeur_potentiels` (plus de JSON_EXTRACT/REGEXP sur bodacc_scan). distribution/confidence/total_scores/avg_score lus sur `vendeur_scores` (GLOBAL, inchangé) ; le reste sur la table. total+signal_types+en_dissolution+avec_annonce_officielle en UNE passe. Cache vendeur.analyse.v4.{md5($famille)} TTL 26h, réchauffé par vendeur:rebuild-potentiels. ~96s cold → 2ms warm.
                                               // Retour : [..., 'signal_types' => ['direction','capital','siege'], 'avec_annonce_officielle' => int, 'en_dissolution' => int]
                                               // ⚠️ Écarts assumés vs ancien (consistance accrue, OPTIMISATION.md §11) : 1 famille/SIREN (MAX code_naf, plus de double-comptage multi-NAF) + fenêtre 24 mois stricte (au lieu de scan_year). Figures de tête (totaux, distribution, niveaux, avec_annonce) identiques.
getSignauxMensuel(int $months = 12, string $famille = ''): array
                                               // Évolution mensuelle signaux BODACC (6/12/24 mois) — SEULE méthode Analyse restée sur bodacc_scan (granularité mensuelle hors table). ⚡ OPT-V2 Stratégie A : cache vendeur.signaux_mensuel.v2.{months}.{md5($famille)} TTL 26h, vues par défaut (famille='') réchauffées par vendeur:rebuild-potentiels.
getVendeurGeographicData(string $famille = ''): Collection
                                               // ⚡ OPT-V2 : GROUP BY departement_carte (DOM-TOM précalculé) sur `vendeur_potentiels` → <30ms (était ~28s). Cache vendeur.carte_geo.v3.{md5($famille)} TTL 26h, réchauffé par le rebuild.
getVendeurCompaniesMap(array $departments, ?array $bounds = null): array
                                               // Vendeurs géolocalisés pour markers individuels (zoom ≥ 8). JOIN companies + vendeur_scores, filtre lat/lng + postal_code, triés score DESC. **Payload +`postal_code` (août 2026)** — repli de localisation côté carte quand `city` est absente (le front en dérive le département via `deptFromPostalCode`) ; la colonne n'était ni sélectionnée ni mappée. ⚠️ Le payload caché change → clé **`v1` → `v2`**. Sans `bounds` : plafond 300, cache 1h (vendeur.companies_map.**v2**.{md5(depts)}) — chemin du Module Vendeur (page Analyse via GeographicMap), inchangé. Avec `bounds` (cadre visible, carte d'accueil via `App\Support\MapBounds::fromRequest`) : `whereBetween` lat/lng → points réellement en vue (couverture locale complète, plafond 1000, NON caché — clés par viewport infinies). ⚠️ Les vendeurs ne sont aujourd'hui jamais tronqués par le plafond (~78 dans une zone régionale < 300, contrairement aux reprises ~938) — le bounds est un garde-fou + cohérence.
getListingsStats(): array                      // Stats globales listings — totaux par source (jal/greffe/transentreprise), SIREN résolus, top 5 départements. Cache 1h (vendeur.listings_stats.v1). Non filtrable par famille.
                                               // Retour : { total, jal_total, greffe_total, transentreprise_total, siren_resolved, top_depts: [{dept, count}] }
getListingsMapData(): array                    // Agrégats par département pour vue carte Annonces (cercles). Cache 1h (**`vendeur.listings_map.v3`** — v3: + compteurs par tranche de fraîcheur). Colonnes : dept (canonique via `listingDeptSql()`, Corse `2a`/`2b`→`20`), total, jal, greffe, transentreprise, **count_7d/30d/90d/365d** (SUM(date_publication >= cutoff) via `Freshness::cutoffs()`). ⚡ Comptage sur le jeu **dédupliqué par SIREN** (même `ROW_NUMBER` que `getListings` : greffe>jal>transentreprise ; annonces sans SIREN toujours comptées) → le compteur du cercle = total du tableau/drill (fix cohérence). Bénéficie aussi à la carte de la page Annonces (Module Vendeur).
getListingsMapItems(): array                   // Items individuels d'annonces — popups vue carte Annonces (Module Vendeur) ET markers individuels carte d'accueil (zoom ≥ 8). Cache 1h (**vendeur.listings_map_items.v4** — v4 : **dédupliqué par SIREN** via le même `ROW_NUMBER` que getListings/getListingsMapData (greffe>jal>transentreprise, annonces sans SIREN toujours incluses) → le nombre de markers zoom ≥ 8 = le compteur du cercle dédupliqué). Colonnes : id, siren, titre, source, commune, departement (canonique listingDeptSql), prix_demande, motif_cession, date_publication, url, **lat/lng = COALESCE(companies via SIREN, listings.latitude — commune géocodée par `listings:geocode`)**. titre/commune/motif `html_entity_decode`.
getPlanCessionSirens(): array                  // SIRENs « plan de cession ouvert » (vente judiciaire active) — distincts, dérivés de buildAnnoncesBaseSet. Cache 30 min (vendeur.plan_cession_sirens.v1). Réutilisé comme filtre/flag carte/Opportunités/fiche (set passé par les controllers — pas de couplage CompanyRepository→VendeurRepository).
getPlanCessionByDept(): array                  // [dept => count] plans de cession ouverts (popup dept carte d'accueil « dont X »). Cache 30 min (**vendeur.plan_cession_by_dept.v2** — v2 : **dédupliqué par SIREN** (`unique('siren')`) avant le comptage → 1 entreprise = 1 plan, cohérent avec getPlanCessionSirens + le badge ; sans ça les rectificatifs « plan de cession » surcomptaient).
getVendeursByDeptFamille(): Collection         // Carte d'accueil — vendeurs potentiels agrégés GROUP BY departement_carte + famille sur `vendeur_potentiels`. **+ compteurs par tranche** count_7d/30d/90d/365d = SUM(dernier_signal >= cutoff). Cache CacheKeys::CARTE_VENDEURS (**v2**, TTL CARTE_TTL=90min), réchauffé par `carte:warm`. Cold ~133 ms.
getCarteAnnonces(): array                      // Carte d'accueil — annonces officielles par département (réutilise getListingsMapData(), normalise en {department, count, jal, greffe, transentreprise, count_7d/30d/90d/365d} — PAS de dimension famille).
getCarteMaxDates(): array                      // Carte d'accueil — {vendeurs: ?string, annonces: ?string} : MAX(dernier_signal) + MAX(date_publication). Affichées sous le filtre « Fraîcheur » (les couches n'avancent pas au même rythme ; la couche Vendeurs a en plus un décalage structurel — elle est servie par `vendeur_potentiels`, reconstruite chaque nuit à 00h45, donc les signaux BODACC arrivés depuis n'y sont pas encore). < 1 ms (index `dernier_signal`), mais caché comme le reste de la page : `CacheKeys::CARTE_FRESHNESS_VENDEUR`, TTL CARTE_TTL, réchauffé par `carte:warm`.
// Méthodes privées : getDissolutionDetail(string $siren): ?array / getFinancialHistory(?int $companyId): array / getMaNewsMentions(string $siren): array / buildFallbackDetail(string $siren): array / buildAnnoncesBaseSet(): array (jeu de base caché des annonces plans de cession BODACC — alimente getAnnonces + getAnnoncesDepartements) / listingDeptSql(string $column='departement'): string (expression SQL canonique du code dept depuis `listings.departement` — Corse `2a`/`2b`→`20` insensible casse, DOM `97x`/`98x`→3 car., métropole→2 car. ; réutilisée par getListingsMapData/getListings/getListingsDepartements pour aligner la couche annonces sur `departmentCoordinates` et les autres couches)
```

**Logique centrale :** détecte comme vendeur potentiel tout SIREN ayant des annonces `type_annonce = 'modification'` dans les 24 derniers mois, **excluant** les SIRENs déjà apparus en `cession_fonds` (2024–2025).

**Exclusion des cédants — `LEFT JOIN IS NULL`** (avr 2026) : toutes les méthodes utilisent un `LEFT JOIN (SELECT DISTINCT siren … WHERE type_annonce='cession_fonds') cessed ON … IS NULL` à la place d'un `NOT IN(subquery)` corrélé. Le `NOT IN` corrélé était O(n²) ; le LEFT JOIN matérialise la sous-requête une seule fois.

**Filtre `scan_year IN (…)`** : `getModificationScanYears()` calcule dynamiquement les années couvertes par la fenêtre 24 mois (ex: `[2024, 2025, 2026]`) et les injecte dans le `WHERE`. Sans ce filtre, l'index `bodacc_scan_year_type_idx` ne peut pas être utilisé.

**Types de signaux classifiés** (via `GROUP_CONCAT CASE WHEN` sur `bodacc_raw.fields.modificationsgenerales`) : `direction`, `capital`, `siege`, `activite`, `autre`.

**Filtres `getVendeursPotentiels()` (tous SQL-level sur `vendeur_potentiels`)** : `famille` (= colonne précalculée, **`whereIn` — mono ou multi-valeurs** depuis juin 2026), **`naf_search`** (août 2026 — préfixe de code accepté **avec ou sans point** (« 62.01 » et « 6201 » matchent), mono ou multi via un OR de dual-LIKE ; même sémantique que `CompanyRepository::buildOpportunityQuery`. ⚠️ Motif : le filtre NAF de la carte d'accueil ne s'appliquait qu'aux reprises — « 62.01 » filtrait 332 reprises et laissait passer **181 542 vendeurs non filtrés** dans la même liste fusionnée. Couverture `code_naf` : 84 %. Mesuré 56–114 ms — `code_naf` n'est **pas indexé** et un index ne servirait pas : la branche `REPLACE(code_naf,'.','')` du OR n'est pas indexable, MySQL scanne de toute façon (`EXPLAIN` : `type=ALL`)), `departement` (= `code_postal` 2 ch., **`whereIn` — mono ou multi** ; chaque valeur tronquée à 2 ch.), `age_min`/`age_max` (colonne `age_dirigeant` indexée — NULL exclut les SIRENs sans date dès qu'un filtre d'âge est posé, sémantique identique à l'ancien filtre PHP), `nb_signaux_min`, `has_score` (`whereNotNull('opportunity_score')`), `has_listing` (`has_active_listing = 1`), `search` (LIKE raison_sociale/siren), `sort_by` (raison_sociale|nb_signaux|age_dirigeant|score|vendeur_score|dernier_signal|ville|famille|effectifs|valuation) via `applyVendeurSort()` (nulls poussés en fin, tie-break déterministe), `sort_dir`, `per_page` (25/50/100).

⚠️ **`applyVendeurSort` — branches `score` et `vendeur_score` (août 2026)** : passées de `COALESCE(col, -1)` à la garde `col IS NULL asc` en tête. Le `COALESCE` plaçait les non-scorés en **TÊTE** du tri croissant : un clic « score croissant » ouvrait sur 15 lignes « — » (15 102 vendeurs sans score de cession sur 181 542, et 8 % sans score M&A). La convention est maintenant **identique sur les trois repositories** — c'est l'invariant dont dépend la fusion multi-couches de la carte d'accueil (`CarteController::sortValue`). Affecte aussi la page **Module Vendeur > Vendeurs**, dans le même sens.

⚠️ **`applyListingSort` — branche `vendeur_score`** : même correction (score connu sur 3 % des annonces).

**`getAcquereurs()` — pagination PHP** : agrège sans LIMIT en cache (`vendeur.acquereurs_all_v3_*`, driver **`database`** depuis OPT-V4 — était `file`), applique les filtres `type_personne`, `departement`, `min_count` en PHP après cache, puis `array_multisort` + `array_slice`. `in_db` lookup uniquement sur la page courante. Cache pré-trié `count DESC` → tri par défaut = 0ms (direct array_slice). ⚡ Cold path (~12 s/an, build du blob) sorti de la requête HTTP par `vendeur:warm-acquereurs` (OPT-V4, OPTIMISATION.md §19).

Cache keys : `vendeur.stats.v5` (TTL **26h** — OPT-V3, réchauffé par `vendeur:rebuild-potentiels`), `vendeur.top_{n}.v3` (TTL **26h** — idem), `vendeur.familles.v2` / `vendeur.departements.v2` (3600s — lues sur `vendeur_potentiels`), `vendeur.acquereurs_all_v3_*` (TTL **90 min** — `VendeurRepository::ACQUEREURS_TTL`, driver **`database`** depuis OPT-V4, réchauffé par `vendeur:warm-acquereurs` cron 30 min), `vendeur.analyse.v4.{md5($famille)}` (TTL 26h), `vendeur.carte_geo.v3.{md5($famille)}` (TTL 26h), `vendeur.companies_map.**v2**.{md5(depts)}` (3600s — v2 août 2026 : payload +`postal_code`), `vendeur.signaux_mensuel.v2.{months}.{md5($famille)}` (TTL 26h), `vendeur.annonces_base.v1` (1800s), **`carte.freshness_vendeur.v1`** (`CacheKeys::CARTE_FRESHNESS_VENDEUR`, TTL `CARTE_TTL` 90 min, réchauffé par `carte:warm`). **`getVendeursPotentiels` n'est plus caché** (lecture directe de la table indexée). Les clés `vendeur.stats.v5`/`top_10.v3` (OPT-V3) + `vendeur.analyse.v4`/`carte_geo.v3`/`signaux_mensuel.v2` + `familles.v2`/`departements.v2` sont **réchauffées** par `vendeur:rebuild-potentiels` (cron 00:45).

### Table `vendeur_potentiels` (OPT-V1/V2 — juin 2026)

Table de stats précalculées **1 ligne par vendeur potentiel** (169 374 lignes = population `modification` 24 mois hors cédants, tous scorés). Reconstruite quotidiennement par `vendeur:rebuild-potentiels` (cron 00:45, **après** `vendeur:calculate-scores` 00:30) via un `INSERT … SELECT` server-side dans une table jumelle `_new` puis **swap atomique** (`RENAME TABLE`). Colonnes figées au rebuild : `siren` (unique), `raison_sociale`, `code_naf`, `famille` (NafService), `code_postal` (2 ch. — **`COALESCE(CP annonces modification BODACC, companies.postal_code)`** depuis juin 2026 : repli sur l'adresse de la company quand les annonces `modification` n'ont pas de CP → ~27,7k vendeurs en plus localisables sur la carte d'accueil, écart carte↔Module 28k→356), **`ville`** (août 2026 — `companies.city`, couverture 99,4 % ; migration `2026_08_13_000001`, **sans index volontairement** cf. `PATTERNS.md` §6 Technique 6), `departement_carte` (DOM-TOM), `date_naissance_dirigeant`, `age_dirigeant` (entier dérivé indexable), `nom_dirigeant`, `fonction_dirigeant`, `nb_signaux`, `dernier_signal`, `types_signaux`, `signal_direction`/`signal_capital`/`signal_siege`/`en_dissolution` (booléens), `company_id`, `health_status`, `effectifs`, `opportunity_score`/`opportunity_level`, `vendeur_score`/`vendeur_level`/`vendeur_confidence`, `valuation_median`, `has_active_listing` (toute source), `has_official_listing` (jal/greffe). Migrations `2026_06_01_000002` (table + 10 index) + `2026_06_01_000003` (index composite `(nb_signaux, siren)` pour le tri par défaut). Lue par `getStats` + `getTopVendeurs` (Dashboard — OPT-V3), `getVendeursPotentiels`, `getDistinctFamilles`, `getDistinctDepartements`, `searchVendeurs`, `getAnalyseAggregates`, `getVendeurGeographicData`. ⚠️ N'est PAS un modèle Eloquent — table de stats accédée via `DB::table`.

**Phase A — enrichissement UX (2026-05-26) :**
- `buildVendeurAggregation()` : `EXISTS (SELECT 1 FROM listings l WHERE l.siren = m.siren AND l.is_active = 1) AS has_active_listing` ajouté dans le SELECT.
- `getVendeursPotentiels()` : `has_listing` dans `$sqlFilters` (bool) → `whereExists(listings AS l_filter)` si actif. Cache v4 → **v5**.
- `getListings()` : LEFT JOINs `companies AS c` + `vendeur_scores AS vs` + `leftJoinSub(company_valuations, cv)`. Colonnes ajoutées : `c.effectifs`, `vs.score AS vendeur_score`, `vs.level AS vendeur_level`, `cv.valuation_median`. Préfixes `listings.` obligatoires sur tous les filtres après les JOINs.

**`getVendeursPotentiels()` — table précalculée (juin 2026, OPT-V1)** : ⚠️ l'ancien pattern « cache file 177k + filtres/tri PHP + memory_limit 1024M » a été **supprimé**. La méthode lit désormais `DB::table('vendeur_potentiels')` avec filtres/tri/pagination 100% SQL-level. La méthode privée `buildVendeurAggregation()` a été **supprimée** (l'agrégation est faite par la commande `vendeur:rebuild-potentiels`, pas en requête HTTP).

**Contraintes techniques (acquéreurs uniquement)** :
- Cache **`database`** (défaut) depuis **OPT-V4** (§19) : le blob acquéreurs (9,57 Mo) tient dans `cache.value` (MEDIUMTEXT 16 Mo) et sous `max_allowed_packet` (64 Mo) — l'ancienne contrainte « driver `file` obligatoire » était **inexacte** (9,57 < 16 < 64). Le store `database` partagé scheduler↔web rend le réchauffage par cron (`vendeur:warm-acquereurs`) sûr — le driver `file` réintroduirait le piège permissions `root`/`www-data` (dette §9 Infra). Les vendeurs n'utilisent plus de cache (lecture directe de `vendeur_potentiels`).
- `array_multisort` sur clés pré-extraites au lieu de `usort` closure : 6× plus rapide sur `nom`, 2.8× sur `derniere_acquisition` (37k lignes) — `getAcquereurs()` uniquement.

Injecte `NafService` en constructeur — `buildFamilleSQL('code_naf', withDot: true)` pour les filtres famille. Ne jamais hardcoder les familles NAF.

**⚠️ Piège DOM-TOM — extraction code département depuis `postal_code`** : `LEFT(postal_code, 2)` échoue pour les DOM (Guadeloupe=971, Martinique=972, Guyane=973, Réunion=974, Mayotte=976 — codes à 3 chiffres).
Toujours utiliser une expression SQL portable, par exemple : `CASE WHEN SUBSTR(postal_code, 1, 2) IN ('97', '98') THEN SUBSTR(postal_code, 1, 3) ELSE SUBSTR(postal_code, 1, 2) END AS departement`
Appliqué dans `getListings()` et `getListingsDepartements()` — à reproduire sur toute requête SQL extrayant un code département depuis `postal_code`.

### `CessionsRepository` — données Module Cessions

```php
// Page AnalyseSectorielle — cache global des 6 panels (OPT-C1, OPTIMISATION.md §14)
getAnalyseData(array $filters): array            // Cache::remember des 5 panels (secteurs, carte, mensuel, naf_codes, age_dirigeants). Clé analyse_sectorielle.v8.{md5}, TTL 26h (ANALYSE_CACHE_TTL=93600). Lu par AnalyseSectorielleController::page() ET la commande cessions:warm-analyse.
normalizeAnalyseFilters(array $raw): array       // Forme canonique des filtres (clés/ordre fixes) — source de vérité unique de la clé md5, partagée controller + warm. extractFilters() du controller délègue ici.
analyseCacheKey(array $filters): string          // 'analyse_sectorielle.v8.' . md5(serialize($filters))

getSecteurs(array $filters): Collection
getMensuel(array $filters, array $options): Collection
getCarte(array $filters): array
getNafCodes(array $filters): Collection
getAcquereurs(array $filters): Collection
getSignaux(array $filters): array
getAgeDirigeants(array $filters): array       // Distribution âges — {global: {tranches, moyenne, mediane}, par_famille: [...], couverture_pct: float}. ⚠️ Ce sont les âges des REPRENEURS, pas des cédants (le SIREN de l'annonce est celui de l'acheteur — cf. « Périmètre marché » ci-dessous).

// ── Périmètre « marché » de la page Analyse Sectorielle (juin 2026) ──────────
// applyMarketScope($query)   (privé) — appliqué par buildBaseQuery ET par les 3 panneaux qui
//   reconstruisent leur propre requête (getNafCodes/getAgeDistribution supprimée/getAgeDirigeants).
//   Sans ça, les panneaux d'une même page se contredisent. Fait 2 choses :
//   1. exclut apports (`Apport%`) et attributions (`Attribution%` — donation/partage/licitation) :
//      ce ne sont pas des ventes → fausseraient volumes ET prix ;
//   2. applyDedup() — LEFT JOIN sur table dérivée `MIN(id) GROUP BY (siren, prix_cession)`
//      (PATTERNS.md §6 Technique 2, PAS de whereExists corrélé). Une opération republiée
//      (« insertion provisoire » puis définitive, parfois l'année suivante) était comptée 2 fois :
//      8 969 lignes en trop sur 2022-2025 (~7 % des lignes avec prix). Lignes SANS prix jamais
//      dédupliquées (rien ne distingue un doublon d'une opération distincte).
//   Colonnes de la dérivée aliasées `d_siren`/`d_prix` → aucune ambiguïté avec les colonnes de
//   `bodacc_scan` référencées sans qualificateur par les appelants (prix_cession, code_naf…).
//   Volume : 175 854 → 165 581 (2022-2025).
// applyTypeActe($query, ?string) (privé) — classement du type d'acte sur la colonne STRUCTURÉE
//   `categorie_vente` (indexée `bodacc_scan_categorie_vente_idx`, via const CATEGORIE_VENTE_COL
//   = `CONVERT(categorie_vente USING utf8)` — colonne stockée en latin1, motifs ASCII).
//   ⚠️ Remplace l'ancien `LIKE '%pport%'` sur le JSON `bodacc_raw.fields.acte`, qui était FAUX :
//   il capturait la catégorie fourre-tout « Autre achat, apport, attribution » ET toute mention
//   d'« apport » dans le texte libre des annonces d'achat → 78 286 lignes classées « apport »
//   pour ~1 256 apports réels, et symétriquement ~77 000 vraies ventes exclues du filtre « vente »
//   (défini par exclusion). Valeurs : 'vente' | 'location_gerance' | 'indetermine' (= « Autre achat,
//   apport, attribution », 13 619 lignes en 2025 — la source ne tranche pas, catégorie explicite).
//   ⚠️ 'apport' n'est plus une valeur acceptée (exclu du périmètre). Mesuré 2025 : filtre « vente »
//   23 979 → 27 707 (+15,5 %).
// getPrixMedianByFamille($base): Collection (privé) — prix MÉDIAN par famille, via ROW_NUMBER +
//   COUNT en window sur la partition famille (MySQL 8), moyenne des 1-2 valeurs centrales.
//   La moyenne est inexploitable : distribution très asymétrique (masse à 50-150 k€, outliers à
//   280-400 M€) → la moyenne « bondit » de 232 k€ (2022) à 340 k€ (2023) alors que la distribution
//   par tranche est immobile. `getSecteurs` expose `prix_median` (référence) ET `prix_moyen`
//   (conservé pour repérer les outliers).

// Top acquéreurs par volume déclaré BODACC — utilise les colonnes dédiées (pas JSON parsing)
getTopAcquereursByVolume(int $year, int $top = 10): array   // SUM(prix_cession) GROUP BY siren_acheteur. Cache 1h.

// Pages Synthèse Marché + Comparaison — calcul+cache déplacés des contrôleurs (OPT-C2, OPTIMISATION.md §20)
getSyntheseData(int $year): array               // Compose stats+carte+acquereurs. Lu par SyntheseController::index() + cessions:warm-marche.
getSyntheseStats(int $year): array              // ex-SyntheseController::computeStats. Cache module_cessions_synthese_{year} (clé inchangée, partagée avec StatsController::page/vueEnsemble), TTL 26h (MARCHE_CACHE_TTL=93600). Utilise familleSqlNoDot/familleSqlJoinNoDot (withDot:false — quirk préexistant préservé pour l'identité).
getSyntheseCarte(int $year): Collection         // Enveloppe getCarte(['year'=>…]) (non caché, ~12s/req year=0) dans Cache::remember module_cessions_synthese_carte.v1.{year}, TTL 26h.
getComparaisonAvailableYears(): array           // Années cession_fonds distinctes. Cache module_cessions_comparaison_years.v1 (TTL 26h).
getComparaisonAllYearsData(array $availableYears): array  // Vue globale (all_years_kpis+mensuel) INDÉPENDANTE de la paire → cache propre module_cessions_comparaison_allyears.v1 (TTL 26h), réutilisé pour toute paire.
getComparaisonPairData(int $yearA, int $yearB): array     // Paire (kpis+mensuel_compare+secteurs_compare). Cache PAR PAIRE module_cessions_comparaison_pair.v1.{a}_{b} (TTL 26h). Lu par ComparaisonController::page() + endpoints JSON kpis()/mensuel()/secteurs(). computeKpis/Mensuel/Secteurs/AllYears*/isPartialYear déplacées ici depuis le controller (privées).

// Fiche individuelle — signaux pré-cession sur 24 mois avant la date de cession
getSignauxParSiren(string $siren, ?string $cessionDate): array
// Retourne : { bodacc: Signal[], rcs: Signal[], total: int, par_type: [...] }
// Sources : bodacc_scan (type_annonce='modification') + rcs_changes_2025
// Méthodes de classification (public static — réutilisables par VendeurRepository) :
//   classifierModifBodacc(?string $sousType, string $modifGenerales): array
//   classifierChangementRcs(string $typeChangement): array
// Types classifiés : direction(blue), capital(yellow), siege(orange), activite(purple), autre(gray)

// Liste filtrée — buildFilteredQuery() inclut date_naissance_dirigeant (VARCHAR 10, "YYYY-MM")
// depuis bodacc_scan + NULL pour la branche rcs_changes_2025
attachOpportunityData(Collection $rows): Collection
// Lookup direct SIREN→company_id (sans filtre is_target) → joinSub latest fiscal_year
// Ajoute latest_revenue, latest_profit, latest_fiscal_year sur chaque ligne
// Utilisé par EntreprisesController (liste + CSV) pour afficher le CA dans la table
attachFinancialData(Collection $rows): Collection
```

Injecte `NafService` en constructeur — utilise `buildFamilleSQL('code_naf', withDot: true)` pour
générer les `CASE WHEN` SQL dynamiquement. Ne jamais hardcoder les familles NAF dans ce repository.

**`classifierModifBodacc` et `classifierChangementRcs` sont `public static`** — appelés directement par `VendeurRepository::getVendeursPotentiels()` sans instancier `CessionsRepository`.

> 2026-08-14 (v9) — **Revue du diff : 3 correctifs.** (1) `CarteController::attachDirigeants()`
> **écrasait l'âge des 814 vendeurs** dont `age_dirigeant` est NULL alors qu'un dirigeant daté existe
> dans `company_officers` : la garde `($r['age'] ?? null) === null` ne distingue pas « clé absente »
> de « clé à null ». Extraite dans **`layerKnowsAge()`** = `array_key_exists('age', $row)`, avec le
> contrat explicite « une couche qui connaît l'âge pose la clé, même à `null` ». La ligne affichait un
> âge + un badge de zone de cession pour une entreprise dont le critère d'âge vaut **0/30**, et
> disparaissait dès qu'on filtrait sur cette tranche. (2) Une date de naissance implausible ne fait
> plus perdre le **nom** du dirigeant (10 reprises). (3) Nouveau **`App\Support\RoleDirigeant`** —
> la table code INPI → libellé sort d'`InpiEnrichmentService` (qui construit un connecteur Saloon) ;
> `mapRoleCode()` délègue, contrat inchangé. ⚠️ Motif : **couplage, pas performance** (0,004 ms).
>
> 2026-08-14 (v8) — **Âge du dirigeant (carte d'accueil)**. Nouveau
> **`App\Support\AgeDirigeant`** — source unique des seuils de la « zone de cession » (55 / 60 / 70),
> des bornes de plausibilité (18-110) et de la conversion tranche d'âge → fenêtre de dates de
> naissance (`birthDateWindow()`). `AgeDirigeantCriterion` consomme ces constantes (barème inchangé),
> le filtre et l'affichage de la carte aussi.
> ⚠️ **Ne PAS caler ces seuils sur le panneau « Profil d'âge des repreneurs » du Module Cessions** :
> celui-ci mesure l'âge des **ACHETEURS** (`siren = siren_acheteur` sur 100 % des lignes, cf. §8.3 du
> CLAUDE.md racine) — 41 ans de moyenne en restauration, 43 en commerce de détail. S'en servir comme
> référence « âge de vente » inverserait le signal. Le seul modèle du projet qui décrit un **cédant**
> est `AgeDirigeantCriterion`, critère le plus lourd du score vendeur (30 pts sur 100).
> `CompanyRepository` : filtre `age_min`/`age_max` + **`getActiveOfficersBySirens()`**.
>
> 2026-08-14 (v7) — **Filtre effectifs (carte d'accueil)**. `VendeurRepository::getVendeursPotentiels`
> accepte **`effectifs_min` / `effectifs_max`** (la colonne `effectifs` existait déjà dans
> `vendeur_potentiels`, elle n'était que triable). ⚠️ Garde `> 0` sur le filtre par maximum :
> `effectifs = 0` signifie « non renseigné » sur **71 %** des lignes — sans elle, la tranche basse
> ramènerait 129 000 entreprises dont on ne sait rien. `CompanyRepository` inchangé (ses filtres
> `effectifs_min`/`max` couvraient déjà le besoin dans `buildOpportunityQuery`).
>
> Dernière mise à jour : 2026-08-14 (v2) — **Compteurs par catégorie (carte d'accueil)**.
> `CompanyRepository::countOpportunities(array $filters): int` — comptage des opportunités **sans tri ni
> pagination** (`buildOpportunityQuery()->count()`). Alimente les compteurs des cases à cocher du tableau,
> qui totalisent aussi les catégories décochées. ⚠️ Ne PAS compter via `getPaginatedOpportunities(perPage: 1)` :
> cela paie le tri complet (LEFT JOIN `opportunity_scores` + filesort sur 35 000 lignes) pour un simple
> total — mesuré **327 ms contre 26 ms**.
>
> 2026-08-14 — **Carte d'accueil : tableau fusionné (catégories cochées)**.
> `CompanyRepository::getPaginatedOpportunities` : **tie-break `companies.siren` ajouté sur TOUTES les
> branches de tri**. Sans lui, MySQL rendait les ex-aequo dans un ordre non garanti, variable selon la taille
> de page — la même entreprise pouvait apparaître sur deux pages consécutives (visible dès qu'un critère a
> beaucoup d'ex-aequo : ~15 700 reprises sans valorisation). ⚠️ Bug latent qui touchait **aussi la page
> Opportunités**, révélé par la fusion multi-couches de la carte d'accueil.
> `VendeurRepository::getVendeursPotentiels` : tri **`valuation`** accepté (`applyVendeurSort`, nulls en
> fin) — inutile en vue « Vendeurs » seule (la colonne n'y est plus affichée, 0,7 % de couverture) mais
> nécessaire à la colonne **Montant** de la liste fusionnée, qui mélange valorisations et prix demandés.
>
> 2026-08-13 (v2) — **Carte d'accueil : le tableau expose toutes les données
> disponibles**. `CompanyRepository` : **`getLatestFinancialsBySirens()`** (CA du dernier exercice par
> SIREN, une requête/page, < 3 ms → colonne « CA ») + branche de tri **`famille`** dans
> `getPaginatedOpportunities()`. `VendeurRepository` : `getVendeursPotentiels()` expose **`famille`** et
> **`en_dissolution`** dans son `through()` (les colonnes existaient dans `vendeur_potentiels`, elles
> n'étaient simplement pas remontées) et accepte les tris **`famille`** / **`effectifs`**
> (`applyVendeurSort` — effectifs `0` traité comme « non renseigné », poussé en fin dans les deux sens
> comme les NULL, sinon un tri croissant ouvre sur 100k lignes vides) ; `getListings()` accepte le tri
> **`secteur_raw`** (`applyListingSort`). Motif : mesuré en base, la colonne « Valorisation » des vendeurs
> était renseignée sur **0,7 %** des lignes et le « Score » des annonces sur **3 %**, tandis que le
> **secteur (100 % des lignes sur les 3 couches)** n'était affiché nulle part. **Revue du diff (même jour)** :
> `getListings()` sélectionne aussi **`listings.latitude`/`longitude`** (la commune géocodée par
> `listings:geocode` couvre **223/326** annonces contre **2** via `companies`) — sans elles, le tableau de la
> carte d'accueil ne pouvait localiser presque aucune annonce ; la branche de tri `famille` de
> `getPaginatedOpportunities()` **normalise la direction** avant interpolation (`orderByRaw` — les autres
> branches passent par `orderBy()`, que Laravel valide).
>
> 2026-08-13 — **Carte d'accueil : exploitabilité du tableau (lots A→D)**.
> `VendeurRepository` : `getListings` — recherche étendue à **`listings.siren` + `c.name`** (chercher un SIREN
> sur la couche Annonces renvoyait **toujours 0**) + **tri** `applyListingSort()` (`titre|commune|prix_demande|vendeur_score|date_publication`,
> l'`orderBy` était figé) ; `getVendeursPotentiels` — expose **`ville`** + **`departement_carte`**, tri `ville`,
> et **filtre `departement` aiguillé par longueur** (3 car. → `departement_carte`, ≤2 → `code_postal`) : la
> troncature systématique faisait renvoyer **tous les DOM (6 126)** au clic sur le cercle Guadeloupe (**1 236**) ;
> `applyVendeurSort` — la garde du tri par nom pousse aussi les **`[ND]`** en fin (901 lignes remontaient en tête
> en ASC) ; `getVendeurCompaniesMap` — payload **+`postal_code`**, cache **v1→v2**.
> `CompanyRepository::getPaginatedOpportunities` — tri `name`/`city` : vides **et** non diffusibles en fin, dans
> les deux sens (partagé avec la page Opportunités). `AnalyticsRepository::getCompaniesMap` — payload
> **+`postal_code`** (il était SELECTionné puis jeté au mapping), cache controller **v2**.
> Table `vendeur_potentiels` : colonne **`ville`** (migration `2026_08_13_000001`, couverture 99,4 %,
> **sans index volontairement** — `PATTERNS.md` §6 **Technique 6**, nouvelle : une expression de tête dans
> `ORDER BY` annule tout index sur la colonne triée ; index testé puis supprimé, gain nul).
> Mesuré : 27 combinaisons de tri (3 couches × colonnes × 2 sens) toutes < ~310 ms, 0 requête ajoutée au
> chargement de page.
>
> 2026-08-12 (v2) — **Années de scan dynamiques (Module Cessions)**. `CessionsRepository` : `private const VALID_YEARS = [2022…2025]` et `public const MARCHE_WARM_YEARS` **supprimées**, remplacées par une source de vérité unique — `FIRST_SCAN_YEAR = 2022` + **`scanYears()`** (range jusqu'à `date('Y')`) / **`selectableYears()`** (+ 0 = toutes) / **`warmYears()`**. ⚠️ Motif : le cron `bodacc:scan-year <année courante>` (ajouté août 2026, 21:00) alimente `bodacc_scan` sur l'année en cours ; les listes figées rendaient ces lignes **invisibles partout**, y compris dans la vue « Toutes années » (qui filtre `whereIn('scan_year', …)`). Constaté : 2 473 cessions 2026 en base, affichées nulle part. 10 emplacements alignés (repository, `SyntheseController`, `StatsController` ×2, `WarmAnalyseSectorielleCommand`, `WarmMarcheCommand`, `CessionAnalyseRequest`, `CessionEntreprisesRequest`, + 2 côté React via la prop `available_years`). **Ne jamais recopier un `in_array($year, [0, 2022, …])`** — passer par ces méthodes.
>
> 2026-08-12 — **Analyse Sectorielle (Module Cessions) : fiabilisation du périmètre**. `CessionsRepository` : 4 helpers privés ajoutés — `applyMarketScope()` (exclusion apports/attributions + dédoublonnage, appliqué par `buildBaseQuery` ET les 3 panneaux autonomes), `applyDedup()` (LEFT JOIN dérivé `MIN(id) GROUP BY (siren, prix_cession)` — 8 969 annonces republiées comptées 2 fois), `applyTypeActe()` (classement sur `categorie_vente` indexée au lieu du `LIKE '%pport%'` sur le JSON `acte`, qui retournait 78 286 « apports » pour ~1 256 réels et excluait ~77 000 vraies ventes), `getPrixMedianByFamille()` (médiane par window function — la moyenne est écrasée par des outliers à 400 M€). `getSecteurs` expose `prix_median` + `prix_moyen`. **`getAgeDistribution()` SUPPRIMÉE** (panneau « Âge de l'entreprise à la cession » retiré : mesurait l'âge de la société ACQUÉREUSE, créée pour l'opération dans la majorité des cas — artefact du mode de publication BODACC). Cache `analyse_sectorielle` **v7→v8** (structure : clé `age` retirée ; **et valeurs** : le périmètre change). Volume 2022-2025 : 175 854 → **165 581** ; filtre « vente » 2025 : 23 979 → **27 707**. Warm `cessions:warm-analyse` 227 s (5 jeux), lecture chaude < 11 ms.
>
> 2026-06-08 — **Carte d'accueil : markers individuels TOUTES couches (zoom ≥ 8)**. `AnalyticsRepository::getCompaniesMap()` : 2e param opt-in `includeUnscored` (LEFT JOIN `opportunity_scores` + `where is_target=true`, scorées d'abord via `orderByRaw('score IS NULL')`+`score DESC`) → alimente les markers de la couche **Reprises** de la carte d'accueil (`HomeMap`, appelé avec `include_unscored=1`), en plus de la page Analytics (défaut = scorées seules, **inchangé**). `AnalyticsController::companiesMap` lit `$request->boolean('include_unscored')` (clé cache distincte `analytics.companies_map.all.*`). Front (`HomeMap`) : les couches Reprises/Vendeurs éclatent désormais en markers groupés au zoom ≥ 8 (fetch par viewport, réutilise `/api/analytics/companies-map` + `/api/module-vendeur/companies-map`). ⚠️ 0 reprise géocodée non scorée au national (19704=19704) → `includeUnscored` sans effet visible immédiat (anticipe le futur géocodage). Exception ADR-001 documentée (PATTERNS.md §5 / DECISIONS.md). **Raffinement (même jour) — filtrage par cadre visible (bounds)** : 3e param `?array $bounds` sur `getCompaniesMap` + `getVendeurCompaniesMap`, nouveau helper `App\Support\MapBounds::fromRequest(Request): ?array` (parse/valide north/south/east/west), lu par `AnalyticsController`/`VendeurController` (bypass cache si bounds). `HomeMap` envoie le cadre courant → `whereBetween` lat/lng, plafond 1000, points réellement en vue. Corrige le piège « département + padding 1,5° » (~9 départements, 938 reprises géocodées > plafond 300 → points locaux évincés ; ex. Saint-Vit reprises 3/4 → 4/4). Cartes des modules inchangées (appel sans bounds : Analytics 114 / Vendeur 10 sur dept 25).
>
> 2026-06-07 — **Carte : markers d'annonces géocodés (zoom ≥ 8) + plan de cession (Point 1)**. `VendeurRepository` : `getListingsMapItems` v1→**v4** (+`lat/lng` `COALESCE(companies via SIREN, listings.latitude)`, +prix/motif/date, dept canonique, html decode, **dédup SIREN** `ROW_NUMBER` greffe>jal>transentreprise depuis v4 — markers zoom ≥ 8 = compteur du cercle dédupliqué) + nouvelles **`getPlanCessionSirens()`** / **`getPlanCessionByDept()`** (set SIREN « plan de cession ouvert » dérivé de `buildAnnoncesBaseSet`, caché 30 min — réutilisé carte/liste/fiche ; `getPlanCessionByDept` **dédupliqué par SIREN** = 1 entreprise/1 plan). `CompanyRepository::buildOpportunityQuery` : filtre opt-in `plan_cession_only` (`whereIn(siren, plan_cession_sirens)`) ; `getPaginatedOpportunities` : flag `has_plan_cession` par ligne (lookup O(1), **set passé par les controllers** — pas de couplage CompanyRepository→VendeurRepository). `BanGeocoderService::geocodeCommune()` + commande `listings:geocode` (cron 08h30) + migration `add_geocoding_to_listings_table`. Vérifié : typecheck OK, php-lint OK, filtre = 341 reprises.
>
> 2026-06-06 (v2) — **Carte d'accueil : filtre de fraîcheur (presets Tout/7/30/90/365j)**. Nouveau `App\Support\Freshness` (source unique des tranches : `PERIODS`, `cutoffs()`, `daysFor()`/`cutoffFor()`). CARTE — compteurs par tranche **pré-calculés** dans les 3 agrégations cachées (0 requête en plus, bascule front instantanée) : `getCarteOpportunites` (SUM procedure_date, cache `CARTE_OPPORTUNITES` v2→**v3**), `getVendeursByDeptFamille` (dernier_signal, `CARTE_VENDEURS` v1→**v2**), `getListingsMapData`/`getCarteAnnonces` (date_publication, `vendeur.listings_map.v2`→**v3**). TABLEAU — filtre serveur opt-in `since_days` (7/30/90/365) dans `buildOpportunityQuery` (procedure_date), `getVendeursPotentiels` (dernier_signal), `getListings` (date_publication) — **non-breaking**, distinct de `procedure_freshness`. `CarteController::buildTableData` lit/valide `since_days` (via `Freshness::daysFor`) → 3 table-builders. Cohérence cercle bucket ↔ tableau filtré vérifiée (dept 75 × « Conseil & Services B2B » : 30j=2 / 90j=140 / 365j=265 des deux côtés) ; buckets monotones ; typecheck + carte:warm OK.
>
> 2026-06-06 — **Carte d'accueil : couche « Reprises » exhaustive**. `AnalyticsRepository::getCarteOpportunites()` : `INNER JOIN opportunity_scores` (scorées ~34k) → `where is_target=true` (TOUTES les reprises, scorées ou non — la carte = vision générale, le classement reste sur la page Module Reprise). Plus de JOIN, cold ~357 ms → **~213 ms**. Cache `CARTE_OPPORTUNITES` v1→**v2**. `CompanyRepository` : flag opt-in `include_unscored` dans `buildOpportunityQuery()` (→ `where is_target=true` au lieu de `whereHas('opportunityScore')`) + `getPaginatedOpportunities()` tri `score` en **LEFT JOIN** + `orderByRaw('score IS NULL')` (non scorées en fin) quand le flag est posé ; `match()` → `if/elseif`. **Non-breaking** (page Opportunités/export/stats inchangés). `CarteController::opportunitesTable()` passe `include_unscored=true`. Cohérence cercles ↔ tableau vérifiée (dept 75 × « Conseil & Services B2B » = 363 des deux côtés). Front inchangé (déjà null-safe). Voir CLAUDE.md racine.
>
> Dernière mise à jour : 2026-06-05 (v2) — **Carte d'accueil : enrichissement données + cohérence annonces**. `VendeurRepository` : nouveau helper privé `listingDeptSql()` (code dept canonique depuis `listings.departement` — Corse `2a`/`2b`→`20`, DOM 3 car.) réutilisé par `getListingsMapData` / `getListings` / `getListingsDepartements`. `getListingsMapData` : cache `v1`→**`v2`**, comptage sur le jeu **dédupliqué par SIREN** (cercle = total tableau) + dept canonique (corrige les annonces corses qui disparaissaient + le mismatch de filtre). `getListings` : filtre `departement` sur l'expression canonique (plus la colonne brute) + alias SELECT `dept_canonical`. `getListingsDepartements` : DISTINCT canonique (dropdown `20` au lieu de `2a`/`2b`). `getVendeursPotentiels` through() : +`age_dirigeant`. `CarteController` : les 3 table-builders mappent des champs **déjà chargés** (0 requête en plus) — reprises `valuation`/`effectifs`/`health_status`, vendeurs `valuation`/`effectifs`/`signals`/`age`, annonces `price`/`date`/`motif` + `dept`=`dept_canonical`. (Filtre secteur sur annonces : limitation assumée conservée — listings sans NAF.)
>
> 2026-06-05 — **Carte d'accueil : multi-filtres + drill-down**. `CompanyRepository::buildOpportunityQuery` : `famille` → `IN()`, `naf_search` → multi-OR (acceptent string OU array). `VendeurRepository::getVendeursPotentiels` (`famille`/`departement`) + `getListings` (`departement`) → `whereIn` (mono ou multi). `CarteController` : `buildTableData` lit `familles[]`/`departements[]`/`naf[]` (helper `cleanArray`), helper `attachCoords()` (lat/lng par SIREN → drill-down « localiser au clic »), champ `dept` + `html_entity_decode` annonces. Tous rétro-compatibles (string = tableau d'un élément).
>
> 2026-06-02 — **Page d'accueil cartographique** (route `/` = `CarteController`, name `home` ; Dashboard déplacé sur `/tableau-de-bord`). `AnalyticsRepository::getCarteOpportunites()` (opportunités scorées agrégées dept×famille, NafService `withDot:true`, garde DOM-TOM, cache `CARTE_OPPORTUNITES`, cold ~357 ms). `VendeurRepository::getVendeursByDeptFamille()` (GROUP BY departement_carte+famille sur `vendeur_potentiels`, cache `CARTE_VENDEURS`, cold ~133 ms) + `getCarteAnnonces()` (réutilise `getListingsMapData()`, normalise {department,count,jal,greffe,transentreprise}, sans dimension famille). `CompanyRepository` : injecte désormais `NafService` (en plus de `CompanyQualifier`) + filtre `famille` non-breaking dans `buildOpportunityQuery()` (whereRaw `buildFamilleSQL('companies.naf_code', withDot:true)`, déclenché seulement si clé présente → table tableData cohérente avec les cercles carte). `CacheKeys` : `CARTE_OPPORTUNITES`/`CARTE_VENDEURS`/`CARTE_TTL=5400`. Commande `carte:warm` (`WarmCarteCommand`) + cron `everyThirtyMinutes()` (catalogue 10b + section Cache). `CarteController` (3 couches, prop `tableData` en `Inertia::optional()` — calculée seulement lors d'un partial reload `only:['tableData']`) ajouté à la structure Controllers (section 1). Chargement warm de la page ~16 ms.
>
> 2026-06-01 (OPT-C2) — `CessionsRepository` : ⚡ perf pages **Synthèse Marché** + **Comparaison**. Calcul + `Cache::remember` déplacés des contrôleurs vers le repo (PATTERNS.md §1/§2). Synthèse : `getSyntheseData`/`getSyntheseStats` (= ex-`computeStats`, clé `module_cessions_synthese_{year}` inchangée + partagée `StatsController`, TTL 3600 s → 26 h)/`getSyntheseCarte` (enveloppe `getCarte` non caché ~12 s/req year=0). Comparaison : `getComparaisonAvailableYears`/`getComparaisonAllYearsData` (vue globale indépendante de la paire)/`getComparaisonPairData` (cache/paire) ; `computeKpis/Mensuel/Secteurs/AllYears*`/`isPartialYear` déplacées depuis `ComparaisonController` (privées). Constantes `MARCHE_CACHE_TTL=93600`, `MARCHE_WARM_YEARS`, `ALTARES_REF` (dupliquée). Variantes `familleSqlNoDot`/`familleSqlJoinNoDot` (withDot:false — quirk préexistant des contrôleurs préservé pour l'identité, ≠ `familleSql` withDot:true). Index couvrant `(type_annonce,code_postal,code_naf)` testé sur `getCarte` → index-only mais 0 gain → rejeté. Commande `cessions:warm-marche` (cron 11:50). Synthèse cold ~26 s → ~4–80 ms warm ; Comparaison ~13 s/req → ~2 ms warm. Fingerprint byte-identique. Voir OPTIMISATION.md §20.
>
> 2026-06-01 (OPT-V4) — `VendeurRepository::getAcquereurs()` : ⚡ perf page **Acquereurs**. Cache du jeu de base migré du driver **`file` → `database`** (blob 9,57 Mo tient en MEDIUMTEXT 16 Mo < `max_allowed_packet` 64 Mo — l'ancienne contrainte « `file` obligatoire » était inexacte). Helper privé `acquereursCacheKey()` (clé `v2→v3` partagée lecture/warm) + méthode publique `warmAcquereurs()` (forget + recalcul vues par défaut `famille=''` 2024+2025). Constante `ACQUEREURS_TTL = 5400` (90 min, TTL 1800 s → 90 min). Commande `vendeur:warm-acquereurs` (`WarmAcquereursCommand`) + cron `everyThirtyMinutes()` dans `bootstrap/app.php`. Cold ~12 s/an (scan JSON `bodacc_raw` non-indexable) → warm ~150–220 ms. Driver `database` partagé scheduler↔web → élimine le piège permissions `root`/`www-data` du driver `file` (dette §9 Infra) qui rendait le warming non trivial. Fingerprint byte-identique (2024+2025, 3 tris). Voir OPTIMISATION.md §19.
>
> 2026-06-01 (OPT-V3) — `VendeurRepository` : ⚡ perf page **Dashboard** (`getStats` + `getTopVendeurs`). Les deux lisent désormais la table précalculée `vendeur_potentiels` (Stratégie B — réutilise OPT-V1/V2, aucune nouvelle table). `getStats` : 4 agrégats lourds → `COUNT(*)`/`SUM(signal_*)` (byte-identique) ; `getTopVendeurs` : `ORDER BY nb_signaux DESC, siren DESC LIMIT N` via index `(nb_signaux, siren)` (backward scan). Méthodes privées `attachOpportunityData`/`attachVendeurScoreData` **supprimées** (devenues mortes). Caches `vendeur.stats.v4→v5` + `top_{n}.v2→v3`, TTL 1800 s → **26 h**, réchauffés par `vendeur:rebuild-potentiels` (cron 00:45). Cold ~37 s → ~25 ms warm. Voir OPTIMISATION.md §18.
>
> 2026-06-01 (OPT-R2) — `AnalyticsRepository` : injecte désormais `CompanyRepository` ; 2 méthodes ajoutées — `getAnalyticsIndexData()` (bloc agrégé + `Cache::remember(ANALYTICS_INDEX)`, déplacé depuis `AnalyticsController`) + `getTopOpportunitiesData()` (top 10 caché, délègue à `CompanyRepository::getTopOpportunities`). `getTimelineData()` enveloppé dans `Cache::remember('analytics.timeline.v1.'.$months)` (caché par valeur de `timeline_months`). `CacheKeys::ANALYTICS_TTL = 5400` (90 min) + `ANALYTICS_TIMELINE_PREFIX`. Commande `analytics:warm` (`WarmAnalyticsCommand`, cron 30 min). Index `bodacc_announcements.date` (migration `2026_06_01_000004`). `AnalyticsController` allégé (n'injecte plus `CompanyRepository`). Cold ~2,3 s → ~3–17 ms warm. Voir OPTIMISATION.md §17.
>
> 2026-06-01 (OPT-R1) — `CompanyRepository` : 2 méthodes ajoutées — `getDashboardStats()` + `getDashboardTopOpportunities()` (calcul + `Cache::remember` du Dashboard `/` déplacés depuis `DashboardController`, qui délègue désormais en 2 lignes — PATTERNS.md §1/§6). `CacheKeys::DASHBOARD_TTL = 5400` (90 min). Commande `dashboard:warm` (`WarmDashboardCommand`, cron 30 min). Cold ~1,4 s → ~26 ms warm. Voir OPTIMISATION.md §16.
>
> 2026-06-01 (OPT-A1) — `AdminStatusService` : constante `AGGREGATES_TTL = 600` (TTL agrégats 300 s → 600 s). Commande `admin:warm-status` (`WarmAdminStatusCommand`) ajoutée (catalogue 10b) + cron `everyFourMinutes()` dans `bootstrap/app.php`. Section Cache : `admin.status.aggregates` TTL 600 s + réchauffage 4 min documenté. Cold `getStatus()` 9 504 ms → ~10–39 ms warm (fingerprint identique). Voir OPTIMISATION.md §15.
>
> 2026-06-01 — `CessionsRepository` (OPT-C1) : 3 méthodes ajoutées — `getAnalyseData()` (Cache::remember des 6 panels page AnalyseSectorielle, déplacé depuis le controller), `normalizeAnalyseFilters()` (forme canonique des filtres = clé md5 partagée avec le warm), `analyseCacheKey()`. Constantes `ANALYSE_CACHE_VERSION='v7'`, `ANALYSE_CACHE_TTL=93600` (26 h). Commande `cessions:warm-analyse` (cron 11:45) ajoutée. Cold ~97 s → warm ~2–37 ms. Voir OPTIMISATION.md §14.
>
> 2026-05-04 — `CessionsRepository` + `VendeurRepository` : `buildFamilleSQL('code_naf', withDot: false)` corrigé en `withDot: true` — les codes NAF de `bodacc_scan` contiennent un point (`56.10A`), `withDot: false` empêchait le matching des préfixes 3-4 chars (`471`, `4773`…), causant ~80k cessions classées "Autres / Non classé".
>
> 2026-04-30 — `CessionsRepository` : `attachFinancialData()` ajouté — lookup SIREN→company_id sans filtre `is_target`, joinSub latest fiscal_year, alimente `latest_revenue`/`latest_profit`/`latest_fiscal_year` sur chaque ligne. Utilisé par `EntreprisesController` (liste + CSV export).
>
> 2026-05-20 — `VendeurRepository::getStats()` : `whereRaw("JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes') IS NOT NULL")` supprimé du comptage `nb_acquereurs` — résultat identique (79015), 18× plus rapide (1646ms → 90ms). Temps froid total : 6559ms → 5345ms.
>
> 2026-05-20 — `VendeurRepository::getTopVendeurs()` : JSON fallback `commercant`/`denomination` retiré de la requête GROUP BY principale (économise ~1900ms) — rechargé en post-query `whereIn(siren, N)` sur les N lignes résultantes (≤ 10ms). Temps froid : 5730ms → 3587ms.
>
> 2026-05-20 — `VendeurRepository::getAcquereurs()` : migration cache `database` → `file` (cohérence avec le pattern etabli, sécurité croissance dataset) ; `usort` → `array_multisort` pour sorts `nom` et `derniere_acquisition` (6× plus rapide, 20ms vs 126ms sur 37k lignes). Cache chaud : 182ms → 57–103ms selon le tri.
>
> 2026-05-20 — `VendeurRepository::getVendeursPotentiels()` : refactoring complet perf (9.6s → 262ms cache chaud). Bug count=1 corrigé (count() sur GROUP BY retournait 1). Pattern cache complet adopté : agrégation SQL sans GROUP_CONCAT/JSON dans `buildVendeurAggregation()` (helper privé), cache **file** (db dépassait max_allowed_packet 64MB), memory_limit 1024M temporaire, pré-tri nb_signaux DESC, `array_multisort` sur clés extraites (400ms vs 1100ms usort), post-query valuation+types_signaux sur 25 lignes (≤ 5ms).

> 2026-04-20 (v2) — `VendeurRepository` : optimisation perf — `NOT IN(subquery)` corrélé → `LEFT JOIN IS NULL` dans `getVendeursPotentiels` + `getStats` ; `whereIn scan_year` pour activer `bodacc_scan_year_type_idx` ; `getStats` cache key `v1→v2` TTL 900→1800s ; `getModificationScanYears()` helper privé ajouté. 2 nouveaux index migration : `bodacc_scan_year_type_siren_idx` + `bodacc_scan_year_type_date_idx`.

> 2026-04-20 — `VendeurRepository::getVendeursPotentiels()` : LEFT JOINs companies/company_valuations/opportunity_scores pour tri SQL-level + 3 nouvelles colonnes ; `getAcquereurs()` : pagination PHP complète + shape paginée + nouveaux filtres (type_personne, departement, min_count, sort_by, sort_dir, per_page) + cache key `vendeur.acquereurs_all_v2_*`. `CessionsRepository::getAgeDirigeants()` ajouté (panel âges dirigeants AnalyseSectorielle).

> 2026-05-22 — `VendeurRepository` : `getVendeurDetail()` enrichi — LEFT JOIN `financial_data` (`dernier_exercice`), `has_plan_cession` (via `checkHasPlanCession()` privée — bodacc_announcements LIKE `%plan de cession%`). Nouvelles méthodes : `getAnnonces()` (feed plans de cession paginé, source bodacc_announcements) + `getAnnoncesDepartements()`. `CalculateVendeurScoresCommand` : LEFT JOIN companies sub-query pour inclure `company_id` dans `$data` (requis par `RetardDepotCriterion`).
>
> 2026-05-21 — `CompanyRepository` : filtre `sectors[]` remplacé par `naf_search` (texte libre, dual LIKE `naf_code LIKE '{naf}%' OR REPLACE(naf_code, '.', '') LIKE '{naf}%'`). `Company` : relation `publicContracts()` ajoutée (HasMany PublicContract via siren). `ValuationCalculator` : bonus marchés publics (`computePublicContractsBonus()`, ×1.05–×1.30 selon montant contrats DECP actifs).
>
> 2026-04-17 — `getPaginatedCompanies()` ajouté à `CompanyRepository` (page Entreprises). `getOpportunitiesStats()` optimisé Pattern 6 (LEFT JOIN DISTINCT, 1 requête au lieu de 6).

---

> Historique des modifications : voir `git log`.
