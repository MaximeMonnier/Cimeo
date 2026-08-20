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
│   ├── SireneRepository.php    # Module Entreprises actives — lecture de `sirene_entreprises` (marché INSEE, 4,3 M lignes). Pas de modèle Eloquent (table de référence, comme `vendeur_potentiels`)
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
| Difficultés | `DifficultyCriterion.php` | 10 | 0 raison = 10pts, pénalité si `insolvency` (`fraud` était une branche morte, cf. CLAUDE.md §9) |

**Pour ajouter un critère :** implémenter `CriterionInterface`, l'injecter dans `OpportunityScorer`.

### 4.3 Moteur de Valorisation (`Services/Valuation/`)

`ValuationCalculator` applique jusqu'à 3 méthodes (toutes implémentent `ValuationStrategy`):

| Méthode | Fichier | Condition | Coefficient santé |
|---------|---------|-----------|------------------|
| Multiples effectifs | `EmployeeMultipleMethod.php` | Toujours (si effectifs > 0) | Liquidation: 0.20 / Redressement: 0.50 |
| Multiples CA | `RevenueMultipleMethod.php` | Si `FinancialData` dispo (Pappers) | idem |
| Patrimoniale | `PatrimonialMethod.php` | Si bilan complet (Pappers) | Liquidation: 0.30 / Saine: 1.0 |

Résultat = moyenne pondérée → `ValuationResult` (min/médiane/max + confiance).

⚠️ **Les 3 barèmes sectoriels vivent dans `config/naf.php` (clé `valorisation`), pas dans les
stratégies** — lus via `NafService::prixParEmploye()` / `multipleCa()` / `qualiteActifs()`, qui
extraient la division par `divisionCode()` (donc normalisée). Toute modification est couverte par
`ValuationGoldenTest` : 204 cas figés, régénération explicite.

**Bonus marchés publics** — `computePublicContractsBonus()` appliqué en post-calcul si des contrats DECP actifs existent (table `public_contracts`, `modification_id = 0`, `date_fin_estimee` nulle ou `>= today`, FK via `siren`) :

| Montant contrats actifs | Multiplicateur |
|------------------------|---------------|
| ≥ 1 000 000 € | ×1.30 |
| ≥ 500 000 € | ×1.20 |
| ≥ 100 000 € | ×1.10 |
| > 0 € | ×1.05 |

⚠️ **Ce barème a été FAUX ici pendant des mois** (« 500k–2M ×1.20 », « > 2M ×1.30 ») : une doc qui
contredit le code sur un calcul de prix. Le seuil du palier maximum est **1 M€**, pas 2 M€. Relire
`ValuationCalculator::computePublicContractsBonus()` avant de citer ces chiffres.

⚠️ **Une valorisation n'intègre ce bonus que si elle est RECALCULÉE.** `valuation:calculate`
tournait sans `--force`, donc sous `doesntHave('valuation')` : 652 cibles portaient une valorisation
antérieure à leurs marchés publics, dont 303 au palier ×1,30. Corrigé le 20/08/2026 — le cron
quotidien de 01:00 passe désormais `--force` (1 min 40 pour 42 944 cibles).

⚠️ **`date_fin_estimee IS NULL` compte comme ACTIF.** La colonne est nulle quand `duree_mois` manque :
3 775 des 155 860 contrats actifs sont dans ce cas et le resteront indéfiniment.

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
// ⚠️ Tri `effectifs` : la garde inclut aussi le PLAFOND de plausibilité
//    (`TrancheEffectif::maxPlausible()`), et le filtre exclut les valeurs corrompues dès qu'une
//    borne est posée — sans quoi la tranche OUVERTE « 250 et plus » ramenait une boulangerie à
//    250 001 salariés, affichée « — ». Affichage, tri et filtre doivent lire la même donnée.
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
//    sur `NafService::buildFamilleSQL('companies.naf_code')` — le tri porte sur le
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
getPlatformPresence(string $siren): array
// Ce SIREN est-il déjà connu de la plateforme, et à quel titre ? Trois sondes indexées
// (`companies`, `vendeur_potentiels`, `listings` actives), sans cache — sous la milliseconde.
// Alimente la SEULE passerelle du Module « Entreprises actives » vers les modules qui qualifient.
// Retour : {is_known, in_companies, name, is_target, is_vendeur, has_active_listing}.
// ⚠️ Des booléens et un nom, JAMAIS un score, un niveau ni un `health_status` : la fiche du marché
//    actif signale qu'une qualification existe ailleurs et y renvoie, elle ne la reproduit pas.
// ⚠️ `in_companies` ≠ `is_known`, et c'est LUI seul qui autorise un lien vers `/entreprise/{siren}`.
//    Un SIREN peut n'être connu que par une annonce de cession ou par `vendeur_potentiels`, sans
//    ligne `companies` — or `CompanyController::show()` SYNCHRONISE via l'API SIRENE tout SIREN
//    qu'il ne trouve pas. Un lien posé sur `is_known` (a fortiori un lien inconditionnel depuis les
//    4,3 M de lignes de `sirene_entreprises`) créerait des lignes `companies` et saturerait le quota
//    INSEE (30 req/min). Mesuré : 228 410 des 4 318 205 SIREN du marché actif (5,3 %) sont dans
//    `companies`, dont 18 726 `is_target` et 96 418 vendeurs potentiels.
getOpportunitiesStats(): array                       // KPIs — Pattern 6 : LEFT JOIN DISTINCT (1 requête au lieu de 6)
countOpportunities(array $filters): int
// Comptage seul — `buildOpportunityQuery()->count()`, sans tri ni pagination. Alimente les compteurs
// des cases à cocher du tableau de la carte d'accueil (qui totalisent aussi les catégories décochées).
// ⚠️ Ne PAS compter via `getPaginatedOpportunities(perPage: 1)` : cela paie le tri complet
//    (LEFT JOIN `opportunity_scores` + filesort sur 35 000 lignes) pour un simple total —
//    mesuré **327 ms contre 26 ms**.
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

**Injection `NafService` (constructeur, en plus de `CompanyQualifier`) + filtre `famille` (juin 2026, page d'accueil Carte)** : `buildOpportunityQuery()` applique un `whereRaw` sur `NafService::buildFamilleSQL('companies.naf_code')` **uniquement si la clé `famille` est présente** dans `$filters` (non-breaking — aucune requête existante n'est affectée). Garantit que la table du tableau de la page Carte reste cohérente avec les cercles agrégés par famille de la carte (vérifié : dept 75 × « Tech & Numérique » = 188 des deux côtés).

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
getTopNafCodes(int $limit = 30): Collection // Top codes NAF détaillés (is_target + scorés) — code, label, famille, count, pct, avg_score, excellent_cnt, good_cnt. Cache 1h interne (`CacheKeys::ANALYTICS_TOP_NAF_CODES`), appelé dans getAnalyticsIndexData
getCarteOpportunitesMaxDate(): ?string      // Carte d'accueil — MAX(procedure_date) des reprises, affichée sous le filtre « Fraîcheur » : sans elle, impossible de distinguer « aucune reprise récente » de « données en retard ». ~30 ms (pas d'index sur `procedure_date`, filtre `is_target` sur 374k lignes) → sortie de la requête HTTP par le cache `CacheKeys::CARTE_FRESHNESS_REPRISES` (TTL CARTE_TTL), réchauffé par `carte:warm`.
getCarteOpportunites(): Collection          // Carte d'accueil — couche « Reprises » : TOUTES les reprises (where is_target=true), scorées OU NON (vision générale, pas classement). Avant juin 2026 : INNER JOIN opportunity_scores (scorées seules ~34k) → ~1/3 des reprises invisibles. Plus de JOIN. Garde DOM-TOM, famille via NafService::buildFamilleSQL('companies.naf_code'). **+ compteurs par tranche de fraîcheur** `count_7d/30d/90d/365d` = SUM(procedure_date >= cutoff) via `App\Support\Freshness::cutoffs()` (filtre période côté front, 0 requête en plus). Cache CacheKeys::CARTE_OPPORTUNITES (**v3**, TTL CARTE_TTL=90min), réchauffé par `carte:warm`. Cold ~213 ms.
```

⚡ **OPT-R2 (OPTIMISATION.md §17)** : la page `/analytics` était lente car (1) `getTimelineData` (~780 ms) tournait HORS cache à chaque requête (full scan `bodacc_announcements`, dépend de `?timeline_months`), (2) le bloc caché (~1,5 s, dominé par `getGeographicData` 850 ms) s'exécutait dans la requête HTTP à l'expiration du cache. Fix : index `bodacc_announcements.date` (migration `2026_06_01_000004`) + Stratégie A — calcul/cache déplacés dans le repository, `getTimelineData` caché par months, commande `analytics:warm` (cron 30 min) réchauffe les 5 clés, TTL 1 h → 90 min. Cold ~2,3 s → ~3–17 ms warm. Fingerprint identique.

### `VendeurRepository` — données Module Vendeur

```php
getStats(): array                              // KPIs dashboard. ⚡ OPT-V3 (OPTIMISATION.md §18) : les 4 agrégats lourds (total_vendeurs + signaux direction/capital/siège) lus sur `vendeur_potentiels` (COUNT/SUM(signal_*) ~320 ms) au lieu de l'agrégation `bodacc_scan` 24 mois (~16,7 s) — byte-identique. nb_acquereurs/nb_scores/nb_tres_probable/listings/presse inchangés (légers). Cache `CacheKeys::VENDEUR_STATS` TTL 26h, réchauffé par `vendeur:rebuild-potentiels`.
getTopVendeurs(int $limit = 10): Collection    // Top N par nb de signaux (dashboard). ⚡ OPT-V3 : `ORDER BY nb_signaux DESC, siren DESC LIMIT N` sur `vendeur_potentiels` (index `(nb_signaux, siren)`, backward scan, `Using index`, 19 ms) — remplace l'agrégation `bodacc_scan` GROUP BY + attachOpportunityData/attachVendeurScoreData (~18,3 s, méthodes supprimées). Tous les champs déjà figés au rebuild. Tie-break `siren DESC` déterministe. Cache `CacheKeys::vendeurTop($n)` TTL 26h, réchauffé par `vendeur:rebuild-potentiels`.
getVendeursPotentiels(array $filters, int $perPage): LengthAwarePaginator
                                               // ⚠️ **Sociétés de détention exclues PAR DÉFAUT** (ADR-006) — `where('is_patrimonial', 0)` sauf si le filtre `include_patrimonial` est posé. **77 % des « très probables »** — c'est CE ratio qui porte la décision, il est stable. Celui du périmètre ne l'est pas (21,3 % puis 15,7 % de part et d'autre d'un rebuild) : la table est reconstruite chaque nuit sur une fenêtre glissante, donc son dénominateur bouge. Mesuré le 18/08/2026 après rebuild : 35 583 sur 225 936. Cf. ADR-006 et `CLAUDE.md` §8.5. Règle dans `App\Support\SocietePatrimoniale`, drapeau figé au rebuild nocturne.
                                               // ⚡ OPT-V1 (OPTIMISATION.md §10) : lecture directe de la table précalculée `vendeur_potentiels` (1 ligne/SIREN, 169 374). Filtres (famille/departement/has_score/has_listing/search/nb_signaux_min/age_min/age_max) + tri + pagination 100% SQL-level via `applyVendeurSort()` (privé). ~60 s cold → 26–46 ms. Plus de cache file 177k, memory_limit 1024M, tri/post-query PHP. `through()` normalise la shape (mêmes clés que l'ancien : booléens, valuation float). **+`age_dirigeant`** (juin 2026, carte d'accueil) — colonne déjà présente dans `vendeur_potentiels`, exposée au front. **+`ville` et `departement_carte`** (août 2026) — `code_postal` est un `char(2)` (code **département**) : sans `ville`, le tableau de la carte d'accueil affichait « 34 » en guise de localisation. `sort_by` accepte en plus **`ville`**.
                                               // ⚠️ **Filtre `departement` — deux formats acceptés (août 2026)** : la carte d'accueil envoie le code CANONIQUE (DOM sur 3 car., ses cercles étant agrégés sur `departement_carte`), le dropdown du Module Vendeur envoie 2 car. Le filtre aiguille par longueur (`3 → whereIn(departement_carte)`, `≤2 → whereIn(code_postal)`). Avant, la troncature systématique à 2 car. faisait renvoyer **tous les DOM (6 126)** au clic sur le cercle Guadeloupe (**1 236**) → tableau ≠ carte. Vérifié sur 971/972/974/976 + non-régression `'97'` = 6 126.
getAcquereurs(array $filters): array           // Acheteurs actifs — retourne shape paginée {data, total, per_page, current_page, last_page}. ⚡ OPT-V4 (OPTIMISATION.md §19) : jeu de base agrégé caché via driver **`database`** (était `file` — blob 9,57 Mo tient en MEDIUMTEXT 16 Mo), clé `CacheKeys::vendeurAcquereurs($year, $famille, $cessionType)`, TTL 90 min (`ACQUEREURS_TTL`). Cold ~12 s/an (scan JSON `bodacc_raw` ~44k `cession_fonds` + `json_decode` PHP, non-indexable) → warm ~150–220 ms. Réchauffé hors requête HTTP par `vendeur:warm-acquereurs` (cron 30 min, vues par défaut `famille=''` 2024+2025).
warmAcquereurs(): array                         // ⚡ OPT-V4 : Cache::forget + recalcul des vues par défaut (famille='', 2024+2025). Appelée par la commande `vendeur:warm-acquereurs`. Clé partagée lecture/warm : `CacheKeys::vendeurAcquereurs()`.
getVendeurDetail(string $siren): ?array        // Fiche détail vendeur : données bodacc_scan + LEFT JOIN companies (city → annuaire_enriched, capital_social, forme_juridique, inpi_enriched_at, company_id, opportunity_score, valuation_median) + LEFT JOIN financial_data (dernier_exercice) + signaux classifiés + has_plan_cession (bodacc_announcements LIKE '%plan de cession%') + listing_detected (Listing depuis table `listings` si SIREN résolu) + dissolution_detail (via getDissolutionDetail() — double JSON decode bodacc_raw.fields.modificationsgenerales) + financial_history (via getFinancialHistory() — 3 derniers exercices financial_data : fiscal_year, revenue, profit, source) + ma_news_mentions (via getMaNewsMentions() — jusqu'à 5 articles ma_news pertinents avec ce SIREN, triés date DESC)
// Méthodes privées : getDissolutionDetail(string $siren): ?array / getFinancialHistory(?int $companyId): array / getMaNewsMentions(string $siren): array
getAnnonces(array $filters, int $perPage = 25): array
                                               // Feed paginé des plans de cession BODACC. ⚡ Perf (mai 2026) : le scan `content LIKE '%plan de cession%'` (non-indexable, 1,12M lignes, ~10s) ne tourne plus à chaque requête. `buildAnnoncesBaseSet()` (privé) met en cache le jeu de base complet (≈486 lignes enrichies : company + vendeur_scores + nature parsée + **famille calculée en SQL**), clé `vendeur.annonces_base.v2` TTL 1800s. getAnnonces filtre (search/departement/famille) + pagine en PHP. Shape paginée {data, total, per_page, current_page, last_page}. ~10s/requête → 5ms warm / 3s cold.
getAnnoncesDepartements(): array               // Départements distincts ayant des annonces plans de cession (dérivé du même cache `vendeur.annonces_base.v2` — plus de 2e scan LIKE).
getListings(array $filters, int $perPage = 25): array
                                               // Feed paginé des annonces de cession — source table `listings` (JAL + Greffe + Transentreprise combinés). Filtres : search (titre/secteur_raw/commune), `departement` (**`whereIn` — mono ou multi-valeurs** depuis juin 2026, page Carte), sub_source (jal|greffe|transentreprise|all), page. Shape paginée {data, total, per_page, current_page, last_page}.
                                               // ⚠️ Déduplication JAL/Greffe (2026-05-26) : `ROW_NUMBER() OVER (PARTITION BY siren ORDER BY CASE source WHEN 'greffe' THEN 1 WHEN 'jal' THEN 2 ELSE 3 END, date_publication DESC)` — pour un SIREN résolu présent dans plusieurs sources, seule la meilleure est affichée (Greffe > JAL > Transentreprise). Les annonces sans SIREN (Transentreprise) sont toujours incluses via `WHERE listings.siren IS NULL OR dedup.rn = 1`.
                                               // ⚠️ **Recherche (août 2026)** : `search` couvre titre / secteur_raw / commune **+ `listings.siren` (prefix) + `c.name`** (la jointure `companies AS c` existait déjà → 0 requête en plus). Avant, chercher un SIREN sur la couche Annonces renvoyait **toujours 0** alors que l'UI l'annonçait. Wildcards SQL échappés (`\ % _`).
                                               // ⚠️ **Tri (août 2026)** : `sort_by` (`titre|commune|prix_demande|vendeur_score|date_publication`, défaut `date_publication`) + `sort_dir`, whitelistés puis appliqués par `applyListingSort()` (privé) — l'`orderBy` était figé en dur. Appliqué APRÈS le `count()` (le total n'a pas à être trié).
                                               // ⚠️ Département CANONIQUE (juin 2026, carte d'accueil) : le filtre `departement` porte sur l'expression `listingDeptSql()` (Corse `2a`/`2b`→`20`, DOM 3 car.), PAS sur la colonne brute — les valeurs passées sont donc canoniques (cohérent avec les cercles carte + `getListingsDepartements`). SELECT enrichi d'un alias `dept_canonical` (consommé par `CarteController` pour la localisation drill-down).
getListingsDepartements(): array               // Départements distincts CANONIQUES (`SELECT DISTINCT listingDeptSql(departement)` — Corse `2a`/`2b`→`20`, juin 2026) dans la table `listings` (filtres onglet Annonces légales + carte d'accueil). ⚠️ Le dropdown affiche désormais `20` (et plus `2a`/`2b`).
getAcquereurDetail(string $siren): ?array      // Fiche détail acheteur : identité + stats + historique acquisitions avec cédants. ⚠️ listepersonnes dans bodacc_raw est un JSON-string encodé — JSON_EXTRACT MySQL ne traverse pas ce double-encodage. Utiliser LIKE '%{siren}%' pré-filtre + vérification PHP niveau sur json_decode($row->lp_str)
getDistinctFamilles(): array                   // ⚡ OPT-V1 : SELECT DISTINCT famille sur `vendeur_potentiels` (colonne précalculée) → <10ms (était ~13s scan bodacc_scan). Cache `CacheKeys::VENDEUR_FAMILLES` (3600s)
getDistinctDepartements(): array               // ⚡ OPT-V1 : SELECT DISTINCT code_postal (2 ch.) sur `vendeur_potentiels` → <40ms. Cache `CacheKeys::VENDEUR_DEPARTEMENTS` (3600s)
                                               // ⚠️ Garde `REGEXP '^(0[1-9]|[1-8][0-9]|9[0-5]|97|98)$'` — `code_postal` est un `LEFT(cp, 2)` : sans elle le dropdown proposait « Dép. [N » (825 lignes d'adresses `[NON-DIFFUSIBLE]`), « Dép. 99 » (étranger, 17) et des codes postaux de Londres ou Dublin (EC, WC, W1, N1, D0). 108 entrées → 96. Filtre d'AFFICHAGE : ces entreprises restent dans la liste.
searchVendeurs(string $q, int $limit = 8): array
                                               // ⚡ OPT-V1 : lecture directe table indexée `vendeur_potentiels` (SIREN prefix ou raison_sociale LIKE, tri nb_signaux) → <50ms. Plus de stratégie cache-first.
getAnalyseAggregates(string $famille = ''): array
                                               // ⚡ OPT-V2 (OPTIMISATION.md §11) : GROUP BY/SUM triviaux sur `vendeur_potentiels` (plus de JSON_EXTRACT/REGEXP sur bodacc_scan). distribution/confidence/total_scores/avg_score lus sur `vendeur_scores` JOINT à `vendeur_potentiels` (qui porte le drapeau patrimonial ET la famille) ; le reste sur la table. total+signal_types+en_dissolution+avec_annonce_officielle en UNE passe. Cache `CacheKeys::vendeurAnalyse($famille)` TTL 26h, réchauffé par vendeur:rebuild-potentiels. ~96s cold → 2ms warm.
                                               // ⚠️ **La jointure reprend le filtre famille**, comme tous les autres panneaux. `total_scores` est le NUMÉRATEUR du « Taux de couverture » dont `total_vendeurs`, lui filtré, est le dénominateur : rester global affichait « 123 140 scorés / 9 809 vendeurs » = **1 255 %** dès qu'un secteur était sélectionné. Mesuré après correctif : toutes familles 94 %, `btp_construction` 100 %, `autres_non_classe` 45 % (les 8 145 vendeurs sans score y sont tous).
                                               // Retour : [..., 'signal_types' => ['direction','capital','siege'], 'avec_annonce_officielle' => int, 'en_dissolution' => int]
                                               // ⚠️ Écarts assumés vs ancien (consistance accrue, OPTIMISATION.md §11) : 1 famille/SIREN (MAX code_naf, plus de double-comptage multi-NAF) + fenêtre 24 mois stricte (au lieu de scan_year). Figures de tête (totaux, distribution, niveaux, avec_annonce) identiques.
getSignauxMensuel(int $months = 12, string $famille = ''): array
                                               // Évolution mensuelle signaux BODACC (6/12/24 mois) — SEULE méthode Analyse restée sur bodacc_scan (granularité mensuelle hors table). ⚡ OPT-V2 Stratégie A : cache `CacheKeys::vendeurSignauxMensuel($months, $famille)` TTL 26h, vues par défaut (famille='') réchauffées par vendeur:rebuild-potentiels.
getVendeurGeographicData(string $famille = ''): Collection
                                               // ⚡ OPT-V2 : GROUP BY departement_carte (DOM-TOM précalculé) sur `vendeur_potentiels` → <30ms (était ~28s). Cache `CacheKeys::vendeurCarteGeo($famille)` TTL 26h, réchauffé par le rebuild.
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

**Filtres `getVendeursPotentiels()` (tous SQL-level sur `vendeur_potentiels`)** : `famille` (= colonne précalculée, **`whereIn` — mono ou multi-valeurs** depuis juin 2026, **passée par `NafService::resolveFamilles()`** depuis août 2026 : un lien posé avant un éclatement porte le slug PARENT (`tech_numerique`, `restauration_chr`), que plus aucune ligne ne porte — le filtre rendait **0 résultat** sans rien signaler. L'expansion le traduit vers ses filles — **uniquement si le slug a DISPARU** (ADR-008) ; vérifié à l'exécution : `tech_numerique` → 6 212 = logiciel_it 4 466 + medias_communication 1 746, `restauration_chr` → 10 452 = la somme exacte de ses cinq filles. Idempotente sur une valeur déjà résolue — la carte d'accueil, qui expose déjà, n'est pas affectée. Une valeur inconnue est **conservée**, donc rend 0 et non tout), **`naf_search`** (août 2026 — préfixe de code accepté **avec ou sans point** (« 62.01 » et « 6201 » matchent), mono ou multi via un OR de dual-LIKE ; même sémantique que `CompanyRepository::buildOpportunityQuery`. ⚠️ Motif : le filtre NAF de la carte d'accueil ne s'appliquait qu'aux reprises — « 62.01 » filtrait 332 reprises et laissait passer **181 542 vendeurs non filtrés** dans la même liste fusionnée. Couverture `code_naf` : 84 %. ⚡ Depuis la canonicalisation (août 2026) c'est la **saisie** qui est normalisée, plus la colonne : la branche `REPLACE()` a disparu et l'index `vendeur_potentiels_code_naf_idx` est utilisé (`EXPLAIN` : `type=range`, 1 993 lignes au lieu d'un full scan)), `departement` (= `code_postal` 2 ch., **`whereIn` — mono ou multi** ; chaque valeur tronquée à 2 ch.), `age_min`/`age_max` (colonne `age_dirigeant` indexée — NULL exclut les SIRENs sans date dès qu'un filtre d'âge est posé, sémantique identique à l'ancien filtre PHP), `nb_signaux_min`, `has_score` (`whereNotNull('opportunity_score')`), `has_listing` (`has_active_listing = 1`), `search` (LIKE raison_sociale/siren), `sort_by` (raison_sociale|nb_signaux|age_dirigeant|score|vendeur_score|dernier_signal|ville|famille|effectifs|valuation) via `applyVendeurSort()` (nulls poussés en fin, tie-break déterministe), `sort_dir`, `per_page` (25/50/100).

⚠️ **`applyVendeurSort` — branches `score` et `vendeur_score` (août 2026)** : passées de `COALESCE(col, -1)` à la garde `col IS NULL asc` en tête. Le `COALESCE` plaçait les non-scorés en **TÊTE** du tri croissant : un clic « score croissant » ouvrait sur 15 lignes « — » (15 102 vendeurs sans score de cession sur 181 542, et 8 % sans score M&A). La convention est maintenant **identique sur les trois repositories** — c'est l'invariant dont dépend la fusion multi-couches de la carte d'accueil (`CarteController::sortValue`). Affecte aussi la page **Module Vendeur > Vendeurs**, dans le même sens.

⚠️ **`applyListingSort` — branche `vendeur_score`** : même correction (score connu sur 3 % des annonces).

**`getAcquereurs()` — pagination PHP** : agrège sans LIMIT en cache (`vendeur.acquereurs_all_v3_*`, driver **`database`** depuis OPT-V4 — était `file`), applique les filtres `type_personne`, `departement`, `min_count` en PHP après cache, puis `array_multisort` + `array_slice`. `in_db` lookup uniquement sur la page courante. Cache pré-trié `count DESC` → tri par défaut = 0ms (direct array_slice). ⚡ Cold path (~12 s/an, build du blob) sorti de la requête HTTP par `vendeur:warm-acquereurs` (OPT-V4, OPTIMISATION.md §19).

**Clés de cache : toutes dans `App\Support\CacheKeys`** (préfixe `VENDEUR_*` / `vendeur*()`), avec
leur version et le cron qui les réchauffe. Ne pas les recopier ici — c'est ce doublon qui a laissé
trois `Cache::forget` pointer des versions mortes. TTL : **26 h** pour ce que réchauffe
`vendeur:rebuild-potentiels` (00h45), **90 min** pour les acquéreurs (`ACQUEREURS_TTL`, driver
`database` depuis OPT-V4, cron 30 min), **1 h / 30 min** pour le reste.
**`getVendeursPotentiels` n'est plus caché** (lecture directe de la table indexée).

### Table `vendeur_potentiels` (OPT-V1/V2 — juin 2026)

Table de stats précalculées **1 ligne par vendeur potentiel** (169 374 lignes = population `modification` 24 mois hors cédants, tous scorés). Reconstruite quotidiennement par `vendeur:rebuild-potentiels` (cron 00:45, **après** `vendeur:calculate-scores` 00:30) via un `INSERT … SELECT` server-side dans une table jumelle `_new` puis **swap atomique** (`RENAME TABLE`). Colonnes figées au rebuild : `siren` (unique), `raison_sociale`, `code_naf`, `famille` (NafService), `code_postal` (2 ch. — **`COALESCE(CP annonces modification BODACC, companies.postal_code)`** depuis juin 2026 : repli sur l'adresse de la company quand les annonces `modification` n'ont pas de CP → ~27,7k vendeurs en plus localisables sur la carte d'accueil, écart carte↔Module 28k→356), **`ville`** (août 2026 — `companies.city`, couverture 99,4 % ; migration `2026_08_13_000001`, **sans index volontairement** cf. `PATTERNS.md` §6 Technique 6), `departement_carte` (DOM-TOM), `date_naissance_dirigeant`, `age_dirigeant` (entier dérivé indexable), `nom_dirigeant`, `fonction_dirigeant`, `nb_signaux`, `dernier_signal`, `types_signaux`, `signal_direction`/`signal_capital`/`signal_siege`/`en_dissolution` (booléens), `company_id`, `health_status`, `effectifs`, `opportunity_score`/`opportunity_level`, `vendeur_score`/`vendeur_level`/`vendeur_confidence`, `valuation_median`, `has_active_listing` (toute source), `has_official_listing` (jal/greffe), **`is_patrimonial`**
(août 2026, ADR-006 — société de détention sans substance ; migration `2026_08_17_000003`, index
composite `(is_patrimonial, nb_signaux, siren)`, **drapeau en tête** : un index mono-colonne aurait
fait retomber le tri par défaut en filesort, cf. `PATTERNS.md` §6). Migrations `2026_06_01_000002` (table + 10 index) + `2026_06_01_000003` (index composite `(nb_signaux, siren)` pour le tri par défaut). Lue par `getStats` + `getTopVendeurs` (Dashboard — OPT-V3), `getVendeursPotentiels`, `getDistinctFamilles`, `getDistinctDepartements`, `searchVendeurs`, `getAnalyseAggregates`, `getVendeurGeographicData`. ⚠️ N'est PAS un modèle Eloquent — table de stats accédée via `DB::table`.

**Phase A — enrichissement UX (2026-05-26) :**
- `buildVendeurAggregation()` : `EXISTS (SELECT 1 FROM listings l WHERE l.siren = m.siren AND l.is_active = 1) AS has_active_listing` ajouté dans le SELECT.
- `getVendeursPotentiels()` : `has_listing` dans `$sqlFilters` (bool) → `whereExists(listings AS l_filter)` si actif. Cache v4 → **v5**.
- `getListings()` : LEFT JOINs `companies AS c` + `vendeur_scores AS vs` + `leftJoinSub(company_valuations, cv)`. Colonnes ajoutées : `c.effectifs`, `vs.score AS vendeur_score`, `vs.level AS vendeur_level`, `cv.valuation_median`. Préfixes `listings.` obligatoires sur tous les filtres après les JOINs.

**`getVendeursPotentiels()` — table précalculée (juin 2026, OPT-V1)** : ⚠️ l'ancien pattern « cache file 177k + filtres/tri PHP + memory_limit 1024M » a été **supprimé**. La méthode lit désormais `DB::table('vendeur_potentiels')` avec filtres/tri/pagination 100% SQL-level. La méthode privée `buildVendeurAggregation()` a été **supprimée** (l'agrégation est faite par la commande `vendeur:rebuild-potentiels`, pas en requête HTTP).

**Contraintes techniques (acquéreurs uniquement)** :
- Cache **`database`** (défaut) depuis **OPT-V4** (§19) : le blob acquéreurs (9,57 Mo) tient dans `cache.value` (MEDIUMTEXT 16 Mo) et sous `max_allowed_packet` (64 Mo) — l'ancienne contrainte « driver `file` obligatoire » était **inexacte** (9,57 < 16 < 64). Le store `database` partagé scheduler↔web rend le réchauffage par cron (`vendeur:warm-acquereurs`) sûr — le driver `file` réintroduirait le piège permissions `root`/`www-data` (dette §9 Infra). Les vendeurs n'utilisent plus de cache (lecture directe de `vendeur_potentiels`).
- `array_multisort` sur clés pré-extraites au lieu de `usort` closure : 6× plus rapide sur `nom`, 2.8× sur `derniere_acquisition` (37k lignes) — `getAcquereurs()` uniquement.

Injecte `NafService` en constructeur — `buildFamilleSQL('code_naf')` pour les filtres famille. Ne jamais hardcoder les familles NAF.

**⚠️ Piège DOM-TOM — extraction code département depuis `postal_code`** : `LEFT(postal_code, 2)` échoue pour les DOM (Guadeloupe=971, Martinique=972, Guyane=973, Réunion=974, Mayotte=976 — codes à 3 chiffres).
Toujours utiliser une expression SQL portable, par exemple : `CASE WHEN SUBSTR(postal_code, 1, 2) IN ('97', '98') THEN SUBSTR(postal_code, 1, 3) ELSE SUBSTR(postal_code, 1, 2) END AS departement`
Appliqué dans `getListings()` et `getListingsDepartements()` — à reproduire sur toute requête SQL extrayant un code département depuis `postal_code`.

**Drapeau `is_patrimonial` — les 13 lectures qui le suivent (ADR-006)** : `getStats`,
`getTopVendeurs`, `getVendeursPotentiels`, `getDistinctFamilles`, `getDistinctDepartements`,
`getAnalyseAggregates` (× 3 requêtes), `getSignauxMensuel`, `getCarteMaxDates`,
`getVendeurGeographicData`, `getVendeursByDeptFamille`, `getVendeurCompaniesMap`.

⚠️ **`searchVendeurs` est la SEULE exception, et c'est volontaire** — une recherche explicite doit
trouver ce qu'on lui demande. Ne pas « aligner » cette méthode : le commentaire sur place l'explique.

⚠️ **Deux méthodes ont dû être JOINTES à `vendeur_potentiels` pour suivre le drapeau**, faute de le
porter elles-mêmes :
- `getVendeurCompaniesMap` (points individuels au zoom ≥ 8) lisait `companies` + `vendeur_scores` —
  sans la jointure, les SCI réapparaissaient en zoomant alors que les cercles les excluent.
  ⚠️ **Effet de bord assumé** : la jointure retire aussi **25 183 SIREN** qui ont un score mais sont
  sortis de la fenêtre de 24 mois. Ils n'étaient dans **aucun cercle** — c'est une incohérence
  préexistante corrigée, pas une perte.
- `getSignauxMensuel` (courbe de la page Analyse) lit `bodacc_scan` — sans la jointure, la courbe
  contredisait les KPI affichés au-dessus d'elle.
  ⚠️ **Cette jointure a rendu `code_naf` AMBIGU** (les deux tables portent cette colonne) : le
  `CASE WHEN` de `buildFamilleSQL('code_naf')` faisait renvoyer un **500** à la page filtrée par
  famille — invisible tant qu'on ne teste que la vue par défaut, la seule que le réchauffage
  exerce. Le filtre lit désormais **`vp.famille`**, précalculée : plus d'ambiguïté, **0,42 s →
  0,05 s**, et surtout la même population que les KPI (2 805 annonces contre 3 032 — la famille
  d'une ANNONCE n'est pas celle du SIREN). Fiche `OPT-V5`.

⚠️ **`getStats` : `nb_scores` et `nb_tres_probable` sont JOINTS eux aussi.** `vendeur_scores` ignore
le drapeau ET déborde de la fenêtre 24 mois (217 238 scores pour 225 936 potentiels au 18/08/2026) :
sans la jointure, le même encart annonçait deux populations différentes — et un nombre de « très
probables » en contradiction avec la page Analyse.

⚠️ **Un compteur JOINT n'est pas encore un compteur COMPARABLE.** La jointure corrige le périmètre
patrimonial, pas le périmètre **famille** : `getAnalyseAggregates` a gardé six mois un
`total_scores` global face à un `total_vendeurs` filtré, si bien que le « Taux de couverture »
affichait **1 255 %** sur `?famille=btp_construction`. Règle : **deux nombres affichés dans le même
encart doivent porter les MÊMES filtres** — les tester ensemble, pas séparément.

### `SireneRepository` — Module « Entreprises actives »

Lecture de la table de référence `sirene_entreprises` (4,3 M de sociétés commerciales
actives, reconstruite à chaque import mensuel du stock SIRENE). Aucune jointure avec
`companies`, aucun score : ce repository décrit le marché, il ne le qualifie pas.

**Deux consommateurs** : la page `/entreprises-actives` (module dédié) et, depuis août 2026, la
source « Marché » du tableau de la carte d'accueil (`CarteController::activesTable()`).

```php
getEntreprisesActives(array $filters, int $perPage = 25, int $page = 1): LengthAwarePaginator
getEntrepriseActive(string $siren): ?array   // fiche de détail — 1 lecture sur l'index unique `siren`, ~0,4 ms, pas de cache
getDistinctFamilles(): array         // dropdown secteur — caché 24 h
getDistinctDepartements(): array     // dropdown département — caché 24 h
getDerniereMiseAJour(): ?string      // date du dernier import (stock mensuel)
forgetCaches(): void                 // appelé par la commande d'import, à l'ouverture ET à la fermeture
```

Filtres : `famille[]`, `departement[]`, `naf[]`, `categorie_entreprise[]`, `effectif_min`,
`effectif_max`, `creee_apres`, `search`, `sort_by`, `sort_dir`.

Tris autorisés (`SORTABLE`) : `raison_sociale`, `date_creation`, `effectif_approx`, `ville`,
`famille`, `forme_juridique`. ⚠️ **Cette liste doit rester le miroir exact des colonnes réellement
affichées** (`COLUMNS` dans `ModuleEntreprisesActives/Index.tsx`) et de la règle `sort_by` de
`EntreprisesActivesRequest` : un tri accepté par le back mais qu'aucun en-tête ne déclenche est
une capacité morte (`departement` était dans ce cas, retiré à la revue).

⚠️ **`getDerniereMiseAJour()` lit UNE ligne, pas un `MAX()`.** `imported_at` n'est pas indexée :
un `MAX()` impose un parcours des 4,3 M de lignes, à chaque chargement de page. L'import
reconstruit la table en une passe, donc toutes les lignes portent le même horodatage.

⚠️ **Le paginateur est construit à la main, pas via `paginate()`.** `paginate()` compte les
lignes à chaque appel : sans filtre, c'est un parcours de 4,3 M de lignes à **chaque
chargement**. Le total est donc mis en cache quand aucun filtre n'est posé (il ne change
qu'à l'import) et compté normalement sinon, le filtre rendant le comptage sélectif.

⚠️ **Le tie-break du tri obéit à DEUX règles cumulées** (`orderBy($col, $dir)->orderBy('id', $dir)`),
et s'écarter de l'une ou l'autre annule tout index — vérifier à l'`EXPLAIN` avant d'y toucher :
1. **Sur la clé primaire `id`, pas sur `siren`.** InnoDB glisse la PK dans chaque index secondaire ;
   `siren` n'y est pas. Mesuré (tri par effectif) : `siren` → `type=ALL`, 4 270 244 lignes, **2 793 ms** ·
   `id` → `type=index`, 25 lignes, `Backward index scan`, **1 ms**. Cf. `PATTERNS.md` §6 **Technique 8**.
2. **Dans le même sens que le tri principal.** Un index composite est ascendant sur toutes ses
   colonnes ; un `col DESC, id ASC` retombe en filesort. Cf. Technique 7.

⚠️ **Filtre département : la Corse a DEUX vocabulaires** (`expandDepartements()`, août 2026).
L'INSEE stocke `2A` et `2B` (13 244 + 12 194 lignes) ; le reste de la plateforme ne connaît que
**`20`** — code canonique des cercles de la carte d'accueil, de `departmentCoordinates` (front) et de
`VendeurRepository::listingDeptSql()`, qui fait la même conversion dans l'autre sens. Sans
l'expansion, un filtre venu de la carte sur « 20 » renvoie **0** alors que 25 438 sociétés corses
sont en base. Les autres codes traversent inchangés (métropole 2 car., DOM 3 car., et le dropdown du
module envoie `2A`/`2B` tels quels). Réciproque côté sortie : `CarteController::canonicalDept()`.

⚠️ **Deux consommateurs, deux tris par défaut.** La page `/entreprises-actives` ouvre sur
`date_creation DESC` ; la source « Marché » du tableau de la carte d'accueil impose
`effectif_approx DESC` (`CarteController::activesTable()`) — les 617 dates de création dans le futur
et les 972 raisons sociales commençant par une ponctuation rendent les deux autres tris illisibles en
tête de liste. Ce n'est pas une divergence à « corriger » : le tri est un paramètre de `$filters`,
chaque appelant choisit le sien.

⚠️ **Filtre NAF : on normalise la SAISIE, jamais la colonne.** `normalizeNaf()` délègue à
`NafService::toCanonical()` (`6201` → `62.01`) — même règle dans les trois repositories depuis la
canonicalisation d'août 2026. Une branche `REPLACE(code_naf, '.', '') LIKE ?` dans le `OR` n'est pas
indexable et suffit à faire renoncer MySQL à l'index : mesuré **2 034 ms → 16 ms** en la retirant.

⚠️ **Le tri par défaut n'a PAS de garde « valeurs manquantes en fin »** — contrairement aux
trois autres repositories. C'est possible parce que `date_creation` est renseignée à **100 %**
(vérifié : 0 valeur nulle). Une garde en tête d'`ORDER BY` rendrait l'index inutilisable
(`PATTERNS.md` §6 Technique 6) sur un tri subi à chaque chargement. Les tris déclenchés au
clic (nom, ville, secteur…) gardent la garde et acceptent le filesort.

⚠️ **Garde `> 0` sur le filtre par effectif maximum — appliquée SEULEMENT si aucun minimum n'est
posé.** Elle protège le cas « maximum seul » (`effectif_max=7` via l'API), qui ramènerait sinon les
millions de lignes à 0 ; dès qu'un minimum existe, il s'en charge déjà. La conserver inconditionnellement
rendait la tranche « Sans salarié » contradictoire (`<= 0 AND > 0`), donc **toujours vide**.

⚠️ **`effectif_approx = 0` couvre DEUX tranches INSEE** — `NN` (non employeur, 3 113 038 lignes) et
`00` (0 salarié, 50 915) — soit **3 163 953 lignes, 73,3 % de la table**. Sélectionnables par la
tranche « Sans salarié » (`min = max = 0`). Avant août 2026, aucune option ne les atteignait : choisir
« 1 à 9 » les faisait toutes disparaître sans le dire. Les 5 tranches du front forment désormais une
**partition exacte** (vérifié : leur somme vaut 4 318 205, le total de la table).

⚠️ **Filtre catégorie : la sentinelle `CATEGORIE_NON_RENSEIGNEE` (`'NC'`) se traduit en `IS NULL`.**
Ce n'est pas un raffinement : `categorie_entreprise` est NULL sur **1 637 063 lignes (37,9 %)**, et
très inégalement selon la forme juridique — **32 % des SAS, 42 % des SARL, 74 % des SA**. Cocher
« PME » amputait donc la liste de 1,6 M d'entreprises (dont 580 737 SAS) sans jamais le dire. Le
front affiche l'avertissement de couverture quand le filtre est actif sans `NC` (même principe que
la mention « Annonces exclues » de la carte d'accueil). Miroir : règle `categorie_entreprise.*` d'
`EntreprisesActivesRequest` (`in:PME,ETI,GE,NC`) et `CATEGORIES` d'`ModuleEntreprisesActives/Index.tsx`.

⚠️ **Coût des vues filtrées : 400 ms – 2 s, dominées par le `COUNT(*)`**, pas par la page de 25 lignes.
Mesuré à chaud : « Sans salarié » 442 ms · « Sans salarié + dépt 75 » 623 ms · « PME » 408 ms.
Deux causes distinctes, à ne pas confondre :
1. le `COUNT(*)` d'un filtre large parcourt des centaines de milliers de lignes (602 ms pour
   `effectif 0 + dépt 75`) — inhérent à `countFor()`, qui ne cache que le total non filtré ;
2. sur une tranche **rare**, c'est l'`ORDER BY date_creation DESC LIMIT 25` qui coûte : MySQL
   parcourt l'index de date à l'envers en filtrant ligne à ligne (`EXPLAIN` : `filtered: 0.27 %`),
   donc marche d'autant plus longtemps que la tranche est étroite — 1,37 s pour « 250 et plus »
   (6 399 lignes sur 4,3 M) contre 0,7 ms pour « Sans salarié » (73 % des lignes).
   ⚠️ L'index `(effectif_approx, date_creation)` qui corrigerait ce point a déjà été **testé puis
   rejeté** (migration `2026_08_14_000004` : l'optimiseur garde l'index de date) — **ne pas le
   recréer**. Une mesure à froid peut afficher 6,5 s : c'est le buffer pool InnoDB, pas la requête.

⚠️ **`getEntrepriseActive()` ne joint rien.** Elle renvoie les colonnes que la liste n'affiche pas
(adresse complète, `siret`, `code_naf_25`, `annee_effectif`, `categorie_juridique`, `nic_siege`,
`date_derniere_maj`) — elles sont déjà sur la ligne, les lire ne coûte rien. La passerelle vers les
modules qui qualifient vit dans **`CompanyRepository::getPlatformPresence()`**, appelée séparément
par le contrôleur : la doctrine « aucune jointure avec `companies` » de ce repository reste vraie.

⚠️ **`annee_effectif` accompagne toujours l'effectif** dans le retour, et l'UI l'affiche : la
tranche est millésimée par l'INSEE, un effectif déclaré au titre de 2023 lu sur une fiche de 2026
doit dire de quelle année il parle.

Caches : `CacheKeys::ENTREPRISES_ACTIVES_TOTAL` / `_FAMILLES` / `_DEPARTEMENTS`, TTL 24 h —
le contenu ne bouge qu'à l'import mensuel. ⚠️ Purgés par la commande d'import **à l'ouverture
et à la fermeture** : une lecture de la page pendant un import fige sinon des valeurs
partielles pour 24 h (constaté au test : 20 000 entreprises et 0 département affichés alors
que la table en contenait 88 000 et 107).

⚠️ **Une clé de cache se déclare dans `App\Support\CacheKeys`, jamais en littéral.** Le repository
qui écrit et la commande de warm qui purge ont porté leur propre copie pendant des mois : trois
`Cache::forget` pointaient des versions mortes (`vendeur.analyse.v1` contre `v4` en lecture,
`vendeur.stats.v3` contre `v5`) et purgeaient des clés que plus personne ne lisait, **sans jamais
rien signaler** — le motif exact des deux gels de cron documentés au `CLAUDE.md` racine. Un bump
touche désormais un seul endroit, et `CacheKeysCentralisationTest` échoue si un littéral réapparaît
(exemptés : les constantes de token OAuth des connecteurs INPI/DILA).

### `CessionsRepository` — données Module Cessions

```php
// Page AnalyseSectorielle — cache global des 6 panels (OPT-C1, OPTIMISATION.md §14)
getAnalyseData(array $filters): array            // Cache::remember des 5 panels (secteurs, carte, mensuel, naf_codes, age_dirigeants). Clé `CacheKeys::cessionsAnalyse($filters)`, TTL 26h (ANALYSE_CACHE_TTL=93600). Lu par AnalyseSectorielleController::page() ET la commande cessions:warm-analyse.
// ⚠️ DEUX caches, pas un (OPT-C3, août 2026) : `secteurs` est enveloppé dans un `Cache::remember`
//    IMBRIQUÉ sur `CacheKeys::cessionsSecteurs()`, dont la clé est privée de `famille`.
//    Motif : `getSecteurs()` passe par `buildBaseQuery()`, qui ne lit PAS `famille` — son résultat
//    est identique pour les 25 secteurs (vérifié par md5), et il pesait **30,9 s des 46,9 s** de la
//    page. Il était recalculé 25 fois par année pour le même tableau. Partagé, le réchauffage (qui
//    ne couvre que les vues SANS filtre) sert désormais aussi les vues filtrées. ⚠️ Toute commande
//    de warm doit purger les DEUX clés — n'en oublier une fait servir un « Top secteurs » périmé
//    26 h durant en disant « OK ». Mesures : fiche OPT-C3, `OPTIMISATION.md` §24.
normalizeAnalyseFilters(array $raw): array       // Forme canonique des filtres (clés/ordre fixes) — source de vérité unique de la clé md5, partagée controller + warm. extractFilters() du controller délègue ici.
analyseCacheKey(array $filters): string          // Délègue à `CacheKeys::cessionsAnalyse()` (filtres déjà normalisés)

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
getSyntheseStats(int $year): array              // ex-SyntheseController::computeStats. Cache `CacheKeys::cessionsSynthese($year)`, TTL 26h (MARCHE_CACHE_TTL=93600). Une seule clé pour SyntheseController ET StatsController::page().
getSyntheseCarte(int $year): Collection         // Enveloppe getCarte(['year'=>…]) (non caché, ~12s/req year=0) dans Cache::remember `CacheKeys::cessionsSyntheseCarte($year)`, TTL 26h.
getComparaisonAvailableYears(): array           // Années cession_fonds distinctes. Cache `CacheKeys::CESSIONS_COMPARAISON_YEARS` (TTL 26h).
getComparaisonAllYearsData(array $availableYears): array  // Vue globale (all_years_kpis+mensuel) INDÉPENDANTE de la paire → cache propre `CacheKeys::CESSIONS_COMPARAISON_ALLYEARS` (TTL 26h), réutilisé pour toute paire.
getComparaisonPairData(int $yearA, int $yearB): array     // Paire (kpis+mensuel_compare+secteurs_compare). Cache PAR PAIRE `CacheKeys::cessionsComparaisonPair($a, $b)` (TTL 26h). Lu par ComparaisonController::page() + endpoints JSON kpis()/mensuel()/secteurs(). computeKpis/Mensuel/Secteurs/AllYears*/isPartialYear déplacées ici depuis le controller (privées).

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

Injecte `NafService` en constructeur — utilise `buildFamilleSQL('code_naf')` pour
générer les `CASE WHEN` SQL dynamiquement. Ne jamais hardcoder les familles NAF dans ce repository.

⚠️ **Le filtre famille passe par `applyFamille()`, jamais par un `whereRaw($familleSql . ' = ?')`.**
Ses **5 sites** (`getCarte`, `getNafCodes`, `getAgeDirigeants`, `getSignaux`, `getAcquereurs`)
comparaient la valeur brute : un lien posé avant un éclatement porte le slug PARENT
(`tech_numerique`), que plus aucune ligne ne porte depuis le reclassement → **0 résultat, sans rien
signaler**. Pire, les panneaux ne tombaient pas ensemble — le graphe à barres et la courbe mensuelle
affichaient les 191 187 cessions du marché entier pendant que la carte et le tableau NAF rendaient 0.
Le helper délègue à `NafService::resolveFamilles()` puis pose un `IN (…)`. ⚠️ Depuis ADR-008,
seul un slug **disparu** s'étend : `restauration` et `commerce_distribution` ont survécu à leur
éclatement avec un sens rétréci et valent désormais exactement eux-mêmes. Mesuré :
`tech_numerique` → 3 776 cessions (contre 0), `zzz_inconnu` → 0 (et non tout).

⚠️ Une liste vide en sortie de `resolveFamilles()` signifie une saisie **vide**, pas un slug inconnu
— celui-ci est CONSERVÉ et rend donc 0. Ne pas « corriger » l'early return en filtre bloquant.

**`classifierModifBodacc` et `classifierChangementRcs` sont `public static`** — appelés directement par `VendeurRepository::getVendeursPotentiels()` sans instancier `CessionsRepository`.

⚠️ **Les années de scan sont calculées, jamais écrites en dur.** Source de vérité unique :
`FIRST_SCAN_YEAR = 2022` + **`scanYears()`** (range jusqu'à `date('Y')`) / **`selectableYears()`**
(+ `0` = toutes années) / **`warmYears()`**.

**Ne jamais recopier un `in_array($year, [0, 2022, 2023, …])`** — passer par ces méthodes. Le cron
`bodacc:scan-year <année courante>` (21h) alimente `bodacc_scan` sur l'année en cours ; avec des
listes figées, ces lignes deviennent **invisibles partout**, y compris dans la vue « Toutes années »
(qui filtre `whereIn('scan_year', …)`). Constaté : 2 473 cessions 2026 en base, affichées nulle part.
10 emplacements dépendent de ces helpers (repository, `SyntheseController`, `StatsController` ×2, les
2 commandes de warm, `CessionAnalyseRequest`, `CessionEntreprisesRequest`, + 2 côté React via la prop
`available_years`).
---

> Historique des modifications : voir `git log`. Aucun changelog dans ce fichier —
> les enseignements durables sont documentés en ligne, à côté de la méthode concernée.

> Dernière mise à jour : 2026-08-20
