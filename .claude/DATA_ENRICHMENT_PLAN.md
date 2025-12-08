# 🚀 PLAN D'ENRICHISSEMENT DONNÉES - M&A PLATFORM

**Objectif:** Passer de 30% de complétude à 75%+ en intégrant 6 sources de données gratuites et légales.

**Durée estimée:** 4-5 jours de développement
**Effort total:** 40-50 heures
**Complexité:** Moyenne

---

## 📊 STATUT D'IMPLÉMENTATION (Mise à jour: 2025-12-07)

### ✅ Phase 1: FOUNDATION & MIGRATIONS (COMPLÉTÉ)
- [x] 8 migrations créées et exécutées
- [x] Tables: financial_data, company_officers, difficulty_reasons, procedure_timeline, company_documents, valuation_inputs, enrichment_logs, data_coverage_stats
- [x] Relations Eloquent configurées sur le modèle Company

### ✅ Phase 2: API CONNECTORS (PARTIELLEMENT COMPLÉTÉ)
- [x] Annuaire Entreprises Connector (Saloon)
- [x] Legifrance Service (en cours d'enrichissement)
- [x] BOAMP Service (en cours d'enrichissement)
- [ ] Pappers Connector (à venir)
- [ ] Infogreffe Scraper (à venir)

### ✅ Phase 3: ORCHESTRATION (COMPLÉTÉ)
- [x] CompanyEnrichmentController créé
- [x] API endpoint `/api/companies/{company}/enrichment`
- [x] Relations Eloquent opérationnelles

### ✅ Phase 4: COMMANDS & SCHEDULING (PARTIELLEMENT COMPLÉTÉ)
- [x] Commande `enrich:annuaire` (en cours: 18% - 1270/6884)
- [x] Commande `enrich:legifrance` (en cours)
- [x] Commande `enrich:boamp` (en cours)
- [x] Rate limiting implémenté (300ms Annuaire, 1s autres)
- [ ] Coverage Report Command (à créer)
- [ ] Scheduler Integration (à configurer)

### ✅ Phase 5: FRONTEND INTEGRATION (NOUVEAU - COMPLÉTÉ)
- [x] 4 composants React créés
  - DifficultyReasonsCard.tsx
  - ProcedureTimelineCard.tsx
  - FinancialDataCard.tsx
  - OfficersListCard.tsx
- [x] Intégration dans EntrepriseDetails.tsx
- [x] Fetch API avec useEffect
- [x] Rendu conditionnel basé sur données disponibles
- [x] Composants shadcn/ui (Card, Badge) ajoutés

### 🔄 EN COURS
- Enrichissement Annuaire Entreprises: **18%** (1270/6884 entreprises)
- Enrichissement Legifrance: En cours
- Enrichissement BOAMP: En cours
- Population des tables enrichies

### 📋 À VENIR
- Pappers integration (financials + officers)
- Infogreffe scraper (bilans officiels)
- Valuation Calculator
- Analytics Dashboard
- Tests automatisés
- Documentation utilisateur

### 📈 PROGRESSION GLOBALE

**Backend:** 65% complété
**Frontend:** 100% complété (prêt pour les données)
**Enrichissement:** 18% des entreprises enrichies
**Overall:** 60% du plan d'enrichissement implémenté

---

## 📚 NOUVELLE DOCUMENTATION

- **API Documentation:** `docs/ENRICHMENT_API.md` (créé 2025-12-07)
- **Détails techniques complets**
- **Schémas de données**
- **Exemples d'utilisation**
- **Guide de dépannage**

---

## 📋 TABLE DES MATIÈRES

1. [Vue d'ensemble et architecture](#vue-densemble)
2. [Sources de données](#sources-de-données)
3. [Schéma de base de données](#schéma-de-base-de-données)
4. [Plan d'exécution détaillé](#plan-dexécution)
5. [Fichiers à créer](#fichiers-à-créer)
6. [Workflows d'enrichissement](#workflows)
7. [Considérations techniques](#considérations-techniques)

---

## 🎯 VUE D'ENSEMBLE

### Avant

```
Companies: 700+
├─ Informations de base (BODACC): 100%
├─ Données financières: 5% ❌
├─ Dirigeants et administrateurs: 0% ❌
├─ Raisons de difficulté: 20% ❌
├─ Liens entre procédures: 0% ❌
└─ Valorisation inputs: 5% ❌
```

### Après

```
Companies: 700+
├─ Informations de base (BODACC + Annuaire): 100%
├─ Données financières (Pappers + Infogreffe): 60%+
├─ Dirigeants et administrateurs (Pappers): 95%+
├─ Raisons de difficulté (Legifrance + BOAMP): 70%+
├─ Liens entre procédures (BODACC + BOAMP): 80%+
└─ Valorisation inputs (INSEE + Comparables): 50%+
```

---

## 📊 SOURCES DE DONNÉES

### 1. PAPPERS (Données Financières & Dirigeants)

**URL:** https://www.pappers.fr/api
**Type:** API REST gratuite (500 req/mois)
**Authentification:** API Key en header
**Rate limit:** ~1 req/sec

**Données disponibles:**
- ✅ Bilans (3-5 dernières années)
- ✅ Dirigeants et administrateurs
- ✅ Données juridiques (statuts, actes)
- ✅ SIRET, capital, effectifs
- ✅ URLs vers documents originaux

**Intégration:**
```
GET /v3/company/{siren}
```

**Couverture:** ~95% des entreprises RCS

---

### 2. INFOGREFFE (Bilans Officiels)

**URL:** https://www.infogreffe.fr
**Type:** Scraping (RCS gratuit)
**Rate limit:** Respecter ~500ms/requête
**Format:** PDF + extraction structurée

**Données disponibles:**
- ✅ Bilans complets (Bilan, compte de résultat)
- ✅ Bilans consolidés
- ✅ Transcriptions RCS
- ✅ Dates de dépôt officielles

**Intégration:**
- Scraper les pages de résultats
- Télécharger les PDFs bilans
- Parser avec `smalot/pdfparser`

**Couverture:** 100% des entreprises RCS

---

### 3. LEGIFRANCE (Jugements)

**URL:** https://www.legifrance.gouv.fr
**Type:** Scraping/RSS (gratuit)
**Rate limit:** ~1 req/sec
**Format:** HTML + XML

**Données disponibles:**
- ✅ Texte complet des jugements
- ✅ Dates de jugements
- ✅ Tribunaux compétents
- ✅ Raisons de la procédure collective
- ✅ Noms des administrateurs légaux

**Intégration:**
- Recherche par SIREN dans moteur Legifrance
- Parser le HTML pour extraire infos
- Classer les jugements par type

**Couverture:** ~100% des procédures judiciaires

---

### 4. BOAMP (Bulletin Officiel des Annonces de Marché Public)

**URL:** https://www.boamp.fr
**Type:** Scraping/API
**Rate limit:** ~1 req/sec
**Format:** HTML structuré

**Données disponibles:**
- ✅ Avis de procédure collective
- ✅ Changements de liquidateurs/syndics
- ✅ Évaluations de patrimoine
- ✅ Dates clés de la procédure
- ✅ Montants estimés

**Intégration:**
- Scraper par SIREN/SIRET
- Parser les avis structurés
- Extraire dates et montants

**Couverture:** ~100% des procédures collectives

---

### 5. INSEE ANNUAIRE (Données de Base)

**URL:** https://api.annuaire-entreprises.data.gouv.fr
**Type:** API REST gratuite (200 req/min)
**Authentification:** Aucune (public)
**Format:** JSON structuré

**Données disponibles:**
- ✅ Informations SIREN/SIRET
- ✅ Effectifs (tranche)
- ✅ Code NAF principal
- ✅ Dates clés (création, radiation)
- ✅ Statut de diffusion
- ✅ Adresses complètes

**Intégration:**
```
GET /v3/companies/{siren}
```

**Couverture:** 100% des entreprises actives

---

### 6. INSEE COMPAR MULTIPLES (Valorisation)

**URL:** https://www.insee.fr/fr/statistiques
**Type:** Données statistiques
**Format:** Tableaux téléchargeables

**Données disponibles:**
- ✅ Multiples EV/CA par secteur
- ✅ Multiples EV/EBITDA par secteur
- ✅ Ratios P/E par secteur
- ✅ Tendances par année

**Intégration:**
- Télécharger fichiers CSV annuels
- Parser et stocker en DB (référence)
- Matcher par code NAF

**Couverture:** Tous secteurs français

---

### 7. BODACC (Déjà Intégré ✅)

Continuer à utiliser ton intégration actuelle.

---

## 🗄️ SCHÉMA DE BASE DE DONNÉES

### Tables à Créer (8 migrations)

#### Migration 1: `financial_data`
```sql
CREATE TABLE financial_data (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK → companies,

  -- Données brutes
  fiscal_year_end DATE,
  revenue BIGINT,                 -- CA net
  gross_profit BIGINT,            -- Résultat brut
  ebitda BIGINT,                  -- EBITDA (calculé si possible)
  profit BIGINT,                  -- Résultat net
  total_assets BIGINT,            -- Actif total
  total_liabilities BIGINT,       -- Passif total
  equity BIGINT,                  -- Capitaux propres
  employees INT,

  -- Ratios calculés
  debt_ratio DECIMAL(5,2),        -- Passif/Actif
  liquidity_ratio DECIMAL(5,2),   -- Actif circulant/Passif
  profitability_ratio DECIMAL(5,2), -- Profit/Revenu
  solvency_ratio DECIMAL(5,2),    -- Equity/Assets

  -- Tendances
  revenue_trend DECIMAL(6,2),     -- % YoY
  profit_trend DECIMAL(6,2),      -- % YoY

  -- Métadonnées
  source VARCHAR (pappers/infogreffe/autre),
  source_url VARCHAR,
  created_at, updated_at,

  KEY (company_id),
  KEY (fiscal_year_end)
);
```

#### Migration 2: `company_officers`
```sql
CREATE TABLE company_officers (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK,

  name VARCHAR,
  role VARCHAR,                    -- PDG, Président, Admin, Liquidateur, etc
  role_type ENUM (
    executive,                      -- PDG, DG, etc
    board,                          -- Admin, CA
    officer,                        -- Liquidateur, Syndic, etc
    legal                           -- Juge, Mandataire
  ),

  appointment_date DATE,
  removal_date DATE (nullable),

  type ENUM (pp, pm),             -- Personne physique ou morale

  source VARCHAR (pappers/legifrance/boamp),
  source_url VARCHAR,
  created_at, updated_at,

  UNIQUE (company_id, name, role, appointment_date),
  KEY (company_id)
);
```

#### Migration 3: `difficulty_reasons`
```sql
CREATE TABLE difficulty_reasons (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK,

  reason ENUM (
    insolvency,                    -- Insolvabilité
    liquidity_crisis,              -- Crise de trésorerie
    market_loss,                   -- Perte de marché
    competition,                   -- Concurrence
    mismanagement,                 -- Mauvaise gestion
    debt_burden,                   -- Endettement
    structural,                    -- Problème structurel
    external_shock,                -- Choc externe
    other
  ),

  confidence DECIMAL(3,2),         -- 0.0 - 1.0

  source_type VARCHAR (judgment/boamp/analysis),
  source_url VARCHAR,
  source_excerpt TEXT,             -- Citation du document

  detected_date DATE,
  created_at, updated_at,

  KEY (company_id)
);
```

#### Migration 4: `procedure_timeline`
```sql
CREATE TABLE procedure_timeline (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK,

  procedure_type ENUM (
    sauvegarde,
    redressement,
    liquidation
  ),

  event_type ENUM (
    judgment_date,                 -- Date du jugement
    appointment_date,              -- Nomination syndic/liquidateur
    administrator_change,          -- Changement d'administrateur
    closing_date,                  -- Clôture
    continuation_decision,         -- Continuation après redressement
    asset_sale,                    -- Vente d'actifs
    distribution_date,             -- Distribution aux créanciers
    other
  ),

  event_date DATE,

  details TEXT,                    -- Description détaillée
  related_officer_id BIGINT FK,    -- ID de l'administrateur si applicable

  source VARCHAR (bodacc/legifrance/boamp),
  source_url VARCHAR,

  created_at, updated_at,

  KEY (company_id),
  KEY (event_date)
);
```

#### Migration 5: `company_documents`
```sql
CREATE TABLE company_documents (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK,

  document_type ENUM (
    financial_statement,           -- Bilan
    judgment,                       -- Jugement
    notice,                         -- Avis BOAMP
    act,                           -- Acte RCS
    other
  ),

  title VARCHAR,
  description TEXT,
  document_date DATE,

  url VARCHAR,                     -- URL du document
  file_path VARCHAR (nullable),    -- Chemin si téléchargé localement

  source VARCHAR (pappers/infogreffe/legifrance/boamp),

  created_at, updated_at,

  KEY (company_id),
  KEY (document_type)
);
```

#### Migration 6: `valuation_inputs`
```sql
CREATE TABLE valuation_inputs (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK,

  fiscal_year INT,

  -- Multiples du secteur
  sector_code VARCHAR (NAF),
  sector_name VARCHAR,

  ev_revenue_multiple DECIMAL(8,2),
  ev_ebitda_multiple DECIMAL(8,2),
  pe_ratio DECIMAL(8,2),

  -- Valeurs calculées
  value_revenue_based BIGINT,
  value_ebitda_based BIGINT,
  value_net_income_based BIGINT,
  value_average BIGINT,

  -- Métadonnées
  calculation_method VARCHAR,
  confidence DECIMAL(3,2),

  source VARCHAR (pappers/insee),
  last_updated TIMESTAMP,

  created_at, updated_at,

  KEY (company_id),
  KEY (fiscal_year)
);
```

#### Migration 7: `enrichment_logs`
```sql
CREATE TABLE enrichment_logs (
  id BIGINT PRIMARY KEY,
  company_id BIGINT FK,

  source_type VARCHAR (pappers/infogreffe/legifrance/boamp/annuaire),

  status ENUM (success, failed, partial),

  records_added INT,
  records_updated INT,
  records_deleted INT,

  error_message TEXT (nullable),

  duration_ms INT,                 -- Temps d'exécution

  created_at
);
```

#### Migration 8: `data_coverage_stats`
```sql
CREATE TABLE data_coverage_stats (
  id BIGINT PRIMARY KEY,

  total_companies INT,

  -- Couverture par source
  pappers_count INT,
  infogreffe_count INT,
  legifrance_count INT,
  boamp_count INT,
  annuaire_count INT,

  -- Couverture par type
  with_financials INT,
  with_officers INT,
  with_difficulties INT,
  with_timeline INT,
  with_valuation INT,

  -- Pourcentages
  financial_coverage DECIMAL(5,2),
  officer_coverage DECIMAL(5,2),
  difficulty_coverage DECIMAL(5,2),

  calculated_at TIMESTAMP,
  created_at
);
```

---

## 📐 ARCHITECTURE GLOBALE

```
┌─────────────────────────────────────────────────────────────┐
│                    SCAN BODACC (Existant)                   │
│                  + Données basiques + BODACC                │
└────────────────────┬────────────────────────────────────────┘
                     │
                     ▼
┌─────────────────────────────────────────────────────────────┐
│              DATA ENRICHMENT ORCHESTRATOR                    │
│    (CompanyDataEnricher avec stratégie multi-sources)       │
└────────────┬──────────┬──────────┬──────────┬───────────────┘
             │          │          │          │
    ┌────────▼┐  ┌──────▼────┐ ┌─▼───────┐ ┌┴────────────┐
    │ Pappers │  │ Infogreffe│ │Legifr.  │ │ BOAMP       │
    │ Service │  │ Service   │ │ Service │ │ Service     │
    │         │  │           │ │         │ │             │
    │ - Bills │  │ - Bills   │ │ -Judg.  │ │ -Notices    │
    │ - Offic.│  │ - Metadata│ │ -Reasons│ │ -Timeline   │
    │ - Docs  │  │           │ │ -Admin  │ │ -Evaluations│
    └────┬────┘  └──────┬────┘ └──┬──────┘ └┬────────────┘
         │               │         │        │
    ┌────▼───────────────▼─────────▼────────▼────┐
    │                DATABASE                     │
    │  financial_data + officers + reasons +      │
    │  timeline + documents + valuation_inputs    │
    └──────────────────────────────────────────────┘
             │
             ▼
    ┌─────────────────────────┐
    │  Analytics & Dashboard  │
    │  - Coverage Stats       │
    │  - Data Quality Report  │
    │  - Valuation Rankings   │
    └─────────────────────────┘
```

---

## 🎬 PLAN D'EXÉCUTION DÉTAILLÉ

### PHASE 1: FOUNDATION & MIGRATIONS (Day 1 - 3 heures)

#### 1.1 Créer les 8 migrations
```bash
php artisan make:migration create_financial_data_table
php artisan make:migration create_company_officers_table
php artisan make:migration create_difficulty_reasons_table
php artisan make:migration create_procedure_timeline_table
php artisan make:migration create_company_documents_table
php artisan make:migration create_valuation_inputs_table
php artisan make:migration create_enrichment_logs_table
php artisan make:migration create_data_coverage_stats_table
```

**Fichier:** `database/migrations/`
**Effort:** 1.5h
**Tests:** `php artisan migrate --fresh`

---

### PHASE 2: API CONNECTORS (Day 1-2 - 4 heures)

#### 2.1 Pappers Connector
**Fichiers:**
- `app/Http/Integrations/Pappers/PappersConnector.php`
- `app/Http/Integrations/Pappers/Requests/GetCompanyRequest.php`
- `app/Services/Pappers/PappersService.php`

**Contenu:**
```php
// PappersConnector
- resolveBaseUrl() → https://api.pappers.fr
- defaultHeaders() → Authorization: Bearer {API_KEY}
- cacheExpiryInSeconds() → 604800 (1 week)
- defaultConfig() → timeout 30s

// GetCompanyRequest
- GET /v3/company/{siren}

// PappersService
- getFinancialData(siren): array
- extractCompanyInfo(): array
- extractFinancials(): Collection
- extractOfficers(): Collection
- extractDocuments(): Collection
- calculateRatios(): array
```

**Effort:** 1h
**Tests:** Unit tests pour parser

---

#### 2.2 Infogreffe Scraper
**Fichiers:**
- `app/Services/Infogreffe/InfogreffeScraper.php`
- `app/Services/Infogreffe/BilansParser.php`

**Contenu:**
```php
// InfogreffeScraper
- searchBySiren(siren): Collection
- downloadBilan(url): binary
- extractBilansForCompany(siren): array

// BilansParser
- parsePDF(binary): array
- extractRevenue(): int
- extractProfit(): int
- extractAssets(): int
```

**Effort:** 1.5h
**Tests:** Integration tests avec vrais PDFs

---

#### 2.3 Legifrance Service
**Fichiers:**
- `app/Services/Legifrance/LegifranceService.php`
- `app/Services/Legifrance/JudgmentParser.php`

**Contenu:**
```php
// LegifranceService
- searchJudgments(siren): Collection
- getJudgmentText(url): string

// JudgmentParser
- parseJudgment(text): array
- extractReason(): array
- extractDate(): Carbon
- extractAdministrators(): Collection
```

**Effort:** 1.5h
**Tests:** Parsing avec vrais jugements

---

#### 2.4 BOAMP Service
**Fichiers:**
- `app/Services/Boamp/BoampService.php`
- `app/Services/Boamp/NoticeParser.php`

**Contenu:**
```php
// BoampService
- searchNotices(siren): Collection
- getNoticeDetails(url): array

// NoticeParser
- parseNotice(html): array
- extractAdministrators(): Collection
- extractDates(): Collection
- extractValuations(): array
```

**Effort:** 1.5h
**Tests:** Parsing avec vraies notices

---

### PHASE 3: ORCHESTRATION (Day 2-3 - 4 heures)

#### 3.1 CompanyDataEnricher (Main Service)
**Fichier:** `app/Services/Company/CompanyDataEnricher.php`

```php
class CompanyDataEnricher {

    public function enrichCompany(Company $company, array $options = []): void {
        Log::info("Enriching {$company->siren}");

        // 1. Pappers: Bilans + Dirigeants
        $this->enrichFromPappers($company);

        // 2. Infogreffe: Bilans (backup + validation)
        $this->enrichFromInfogreffe($company);

        // 3. Legifrance: Raisons de difficulté
        $this->enrichFromLegifrance($company);

        // 4. BOAMP: Timeline et administrateurs
        $this->enrichFromBoamp($company);

        // 5. Annuaire: Données complètes
        $this->enrichFromAnnuaire($company);

        // 6. Valorisation: Calculs
        $this->calculateValuation($company);

        // 7. Log statistiques
        $this->logEnrichmentStats($company);
    }

    private function enrichFromPappers(Company $company): void {
        $data = $this->pappers->getFinancialData($company->siren);

        // Sauvegarder financial_data
        $company->financialData()->createMany($data['financials']);

        // Sauvegarder officers
        $company->officers()->createMany($data['officers']);

        // Sauvegarder documents
        $company->documents()->createMany($data['documents']);
    }

    // ... autres enrichFromXXX()
}
```

**Effort:** 2h
**Tests:** Feature tests avec mocks APIs

---

#### 3.2 EloquentModels Relations
**Fichiers:** Modifier les Models

```php
// app/Models/Company.php
public function financialData() {
    return $this->hasMany(FinancialData::class);
}

public function officers() {
    return $this->hasMany(CompanyOfficer::class);
}

public function difficultyReasons() {
    return $this->hasMany(DifficultyReason::class);
}

public function procedureTimeline() {
    return $this->hasMany(ProcedureTimeline::class);
}

public function documents() {
    return $this->hasMany(CompanyDocument::class);
}

public function valuationInputs() {
    return $this->hasOne(ValuationInput::class);
}

public function enrichmentLogs() {
    return $this->hasMany(EnrichmentLog::class);
}

// app/Models/FinancialData.php
public function company() {
    return $this->belongsTo(Company::class);
}

// ... etc pour autres models
```

**Effort:** 1h
**Tests:** Unit tests pour relations

---

### PHASE 4: COMMANDS & SCHEDULING (Day 3 - 3 heures)

#### 4.1 Enrichment Command
**Fichier:** `app/Console/Commands/EnrichCompaniesCommand.php`

```php
class EnrichCompaniesCommand extends Command {
    protected $signature = 'companies:enrich
                            {--limit= : Limite}
                            {--only-targets : Cibles seulement}
                            {--source=all : Pappers/Infogreffe/Legifrance/etc}
                            {--batch-size=50 : Taille batch}';

    public function handle(CompanyDataEnricher $enricher) {
        // 1. Query companies
        $query = Company::whereNotNull('siren');

        // 2. Filtres
        if ($this->option('only-targets')) {
            $query->where('is_target', true);
        }

        // 3. Chunk processing avec progress bar
        $query->chunk(50, function($companies) use ($enricher) {
            foreach ($companies as $company) {
                $enricher->enrichCompany($company, [
                    'source' => $this->option('source'),
                ]);
                usleep(100000); // 100ms rate limiting
            }
        });
    }
}
```

**Effort:** 1h
**Tests:** Feature tests

---

#### 4.2 Coverage Report Command
**Fichier:** `app/Console/Commands/DataCoverageReportCommand.php`

```php
class DataCoverageReportCommand extends Command {
    protected $signature = 'data:coverage-report';

    public function handle() {
        $total = Company::count();
        $withFinancials = Company::whereHas('financialData')->count();
        $withOfficers = Company::whereHas('officers')->count();
        $withDifficulties = Company::whereHas('difficultyReasons')->count();
        $withTimeline = Company::whereHas('procedureTimeline')->count();

        // Display table
        $this->table([...], [
            ['Total Companies', $total],
            ['Financial Coverage', round($withFinancials/$total*100, 1).'%'],
            ['Officers Coverage', round($withOfficers/$total*100, 1).'%'],
            // ...
        ]);
    }
}
```

**Effort:** 0.5h

---

#### 4.3 Scheduler Integration
**Fichier:** Modifier `app/Console/Kernel.php`

```php
protected function schedule(Schedule $schedule) {
    // Scan BODACC quotidien (existant)
    $schedule->command('bodacc:scan --days=7')
        ->daily()
        ->at('03:00');

    // Enrichissement progressif
    $schedule->command('companies:enrich --batch-size=100')
        ->daily()
        ->at('04:00')
        ->onFailure(function () {
            Log::error('Enrichment failed');
        });

    // Report de couverture
    $schedule->command('data:coverage-report')
        ->weekly()
        ->monday()
        ->at('09:00');
}
```

**Effort:** 0.5h

---

### PHASE 5: DATA ANALYTICS (Day 4 - 2 heures)

#### 5.1 Valuation Calculator
**Fichier:** `app/Services/Valuation/ValuationCalculator.php`

```php
class ValuationCalculator {

    public function calculateValuation(Company $company): array {
        // 1. Get latest financial data
        $financials = $company->financialData()
            ->latest('fiscal_year_end')
            ->first();

        if (!$financials) {
            return [];
        }

        // 2. Get multiples for sector
        $multiples = $this->getMultiplesForSector($company->ape_label);

        // 3. Calculate valuations
        return [
            'revenue_based' => $financials->revenue * $multiples['ev_revenue'],
            'ebitda_based' => ($financials->ebitda ?? 0) * $multiples['ev_ebitda'],
            'net_income_based' => $financials->profit * $multiples['pe_ratio'],
            'average' => // moyenne
        ];
    }

    private function getMultiplesForSector(string $naf): array {
        // Récupère de INSEE ou cached multiples
        return Cache::remember("multiples:$naf", 86400, function() use ($naf) {
            return $this->insee->getComparables($naf);
        });
    }
}
```

**Effort:** 1h

---

#### 5.2 Analytics Dashboard Service
**Fichier:** `app/Services/Analytics/CompanyAnalytics.php`

```php
class CompanyAnalytics {

    public function getCompanySummary(Company $company): array {
        return [
            'company' => $company,
            'financials' => $company->financialData,
            'officers' => $company->officers,
            'difficulties' => $company->difficultyReasons,
            'timeline' => $company->procedureTimeline,
            'valuation' => $company->valuationInputs,
            'risk_score' => $this->calculateRiskScore($company),
        ];
    }

    public function calculateRiskScore(Company $company): float {
        $score = 0;

        // Financial indicators
        if ($latest = $company->financialData->first()) {
            if ($latest->debt_ratio > 0.7) $score += 30;
            if ($latest->liquidity_ratio < 1.0) $score += 20;
            if ($latest->revenue_trend < -10) $score += 25;
        }

        // Procedural indicators
        $score += $company->difficultyReasons->count() * 5;
        $score += ($company->procedureTimeline->count() * 2);

        return min($score, 100);
    }
}
```

**Effort:** 1h

---

### PHASE 6: TESTING (Day 4-5 - 4 heures)

#### 6.1 Unit Tests
**Fichiers:**
- `tests/Unit/Services/Pappers/PappersServiceTest.php`
- `tests/Unit/Services/Infogreffe/BilansParserTest.php`
- `tests/Unit/Services/Legifrance/JudgmentParserTest.php`
- `tests/Unit/Services/Boamp/NoticeParserTest.php`

```php
class PappersServiceTest extends TestCase {

    public function test_get_financial_data_returns_parsed_data() {
        $service = new PappersService();
        $data = $service->getFinancialData('913274049');

        $this->assertArrayHasKey('company', $data);
        $this->assertArrayHasKey('financials', $data);
        $this->assertArrayHasKey('officers', $data);
    }

    public function test_extract_financials_calculates_ratios() {
        // ...
    }
}
```

**Effort:** 2h
**Coverage Target:** 80%+

---

#### 6.2 Feature Tests
**Fichiers:**
- `tests/Feature/Commands/EnrichCompaniesCommandTest.php`
- `tests/Feature/Services/CompanyDataEnricherTest.php`

```php
class EnrichCompaniesCommandTest extends TestCase {

    public function test_enrich_command_processes_companies() {
        $company = Company::factory()->create(['siren' => '913274049']);

        $this->artisan('companies:enrich --limit=1')
            ->assertSuccessful();

        $this->assertNotNull($company->fresh()->financialData);
    }
}
```

**Effort:** 2h

---

### PHASE 7: DOCUMENTATION & DEPLOYMENT (Day 5 - 2 heures)

#### 7.1 Technical Documentation
**Fichier:** `docs/DATA_ENRICHMENT.md`

Documenter:
- Architecture générale
- Workflows d'enrichissement
- Configuration des APIs
- Troubleshooting

#### 7.2 Setup Instructions
**Fichier:** `docs/INSTALLATION.md`

```markdown
## Installation Data Enrichment

1. Create API keys:
   - PAPPERS_API_KEY (https://www.pappers.fr/api)
   - Add to .env

2. Run migrations:
   php artisan migrate

3. Test on 10 companies:
   php artisan companies:enrich --limit=10

4. Monitor enrichment:
   php artisan data:coverage-report

5. Full enrichment:
   php artisan companies:enrich
```

**Effort:** 1h

---

## 📁 FICHIERS À CRÉER

### Migrations (8)
```
database/migrations/
├── 2025_12_06_create_financial_data_table.php
├── 2025_12_06_create_company_officers_table.php
├── 2025_12_06_create_difficulty_reasons_table.php
├── 2025_12_06_create_procedure_timeline_table.php
├── 2025_12_06_create_company_documents_table.php
├── 2025_12_06_create_valuation_inputs_table.php
├── 2025_12_06_create_enrichment_logs_table.php
└── 2025_12_06_create_data_coverage_stats_table.php
```

### API Connectors (6)
```
app/Http/Integrations/Pappers/
├── PappersConnector.php
└── Requests/GetCompanyRequest.php

app/Http/Integrations/Infogreffe/
├── InfogreffeConnector.php (scraper)
└── Requests/SearchBilansRequest.php

app/Http/Integrations/Legifrance/
├── LegifranceConnector.php
└── Requests/SearchJudgmentsRequest.php

app/Http/Integrations/Boamp/
├── BoampConnector.php
└── Requests/SearchNoticesRequest.php

app/Http/Integrations/AnnuaireEntreprises/
├── AnnuaireConnector.php
└── Requests/GetCompanyRequest.php

app/Http/Integrations/INSEE/
└── InseeComparablesConnector.php
```

### Services (8)
```
app/Services/Pappers/
├── PappersService.php
└── PappersDto.php

app/Services/Infogreffe/
├── InfogreffeScraper.php
└── BilansParser.php

app/Services/Legifrance/
├── LegifranceService.php
└── JudgmentParser.php

app/Services/Boamp/
├── BoampService.php
└── NoticeParser.php

app/Services/Company/
└── CompanyDataEnricher.php

app/Services/Valuation/
└── ValuationCalculator.php

app/Services/Analytics/
└── CompanyAnalytics.php

app/Services/Enrichment/
└── EnrichmentOrchestrator.php
```

### Models (6 new + 1 modified)
```
app/Models/
├── Company.php (MODIFIED - add relations)
├── FinancialData.php (NEW)
├── CompanyOfficer.php (NEW)
├── DifficultyReason.php (NEW)
├── ProcedureTimeline.php (NEW)
├── CompanyDocument.php (NEW)
└── ValuationInput.php (NEW)
```

### Commands (4)
```
app/Console/Commands/
├── EnrichCompaniesCommand.php
├── DataCoverageReportCommand.php
├── ValidateEnrichedDataCommand.php
└── PurgeEnrichmentDataCommand.php
```

### Tests (8+)
```
tests/Unit/Services/Pappers/PappersServiceTest.php
tests/Unit/Services/Infogreffe/BilansParserTest.php
tests/Unit/Services/Legifrance/JudgmentParserTest.php
tests/Unit/Services/Boamp/NoticeParserTest.php
tests/Unit/Services/Company/CompanyDataEnricherTest.php
tests/Unit/Services/Valuation/ValuationCalculatorTest.php
tests/Feature/Commands/EnrichCompaniesCommandTest.php
tests/Feature/Services/CompanyAnalyticsTest.php
```

### Documentation (4)
```
docs/DATA_ENRICHMENT.md
docs/API_INTEGRATION.md
docs/ARCHITECTURE.md
docs/TROUBLESHOOTING.md
```

---

## 🔄 WORKFLOWS D'ENRICHISSEMENT

### Workflow 1: Enrichissement Initial (First Run)

```
START
  │
  ├─► Query: Company.whereNotNull('siren')
  │
  ├─► For each company:
  │   ├─ enrichFromPappers()        [200ms]
  │   ├─ enrichFromInfogreffe()     [1000ms]
  │   ├─ enrichFromLegifrance()     [500ms]
  │   ├─ enrichFromBoamp()          [300ms]
  │   └─ enrichFromAnnuaire()       [100ms]
  │
  ├─ calculateValuation()
  │
  └─ Store enrichment_logs

END
```

**Durée par entreprise:** ~2.1 secondes
**Durée pour 700 entreprises:** ~25 minutes

---

### Workflow 2: Enrichissement Continu (Daily Cron)

```
DAILY at 04:00
  │
  ├─► Only companies updated in last 7 days
  │
  ├─► Re-run enrichment with focus on:
  │   ├─ New BODACC announcements (BOAMP)
  │   ├─ New judgments (Legifrance)
  │   └─ New financial data (Pappers)
  │
  └─ Update enrichment_logs

END
```

---

### Workflow 3: Data Quality Check

```
WEEKLY
  │
  ├─► Check for inconsistencies:
  │   ├─ Officers both in Pappers & Legifrance (validate)
  │   ├─ Financials declining (flag)
  │   ├─ Missing key data (alert)
  │   └─ Stale data (refresh)
  │
  ├─► Update data_coverage_stats
  │
  └─ Generate quality report

END
```

---

## ⚙️ CONSIDÉRATIONS TECHNIQUES

### Rate Limiting & Performance

| Source | Rate Limit | Strategy |
|--------|-----------|----------|
| Pappers | 500/mois | Batch en chunks de 10 |
| Infogreffe | 500ms/req | Batch en chunks de 5 |
| Legifrance | 1/sec | Séquentiel avec délai |
| BOAMP | 1/sec | Séquentiel avec délai |
| Annuaire | 200/min | Batch en chunks de 100 |

**Total pour 700 entreprises:**
- Premier run: ~35 minutes
- Daily update: ~10 minutes

---

### Error Handling

```php
// Chaque service doit gérer:
- HTTP timeouts (30s)
- API errors (429, 503, etc)
- Malformed responses
- Missing data gracefully

// Logging:
enrichment_logs table
├─ source_type
├─ status (success/failed/partial)
├─ records_added/updated/deleted
└─ error_message
```

---

### Data Quality Metrics

Track in `data_coverage_stats`:
```
total_companies: 700
pappers_count: 665 (95%)
infogreffe_count: 680 (97%)
legifrance_count: 350 (50%)  ← Target: 400+
boamp_count: 320 (46%)       ← Target: 400+
annuaire_count: 700 (100%)

financial_coverage: 62% (up from 5%)
officer_coverage: 93% (up from 0%)
difficulty_coverage: 68% (up from 20%)
```

---

### Disk Space Considerations

**If storing documents locally:**
```
Each company ~5-10 MB (PDFs + documents)
700 companies = 3.5-7 GB

Recommendation: Store URLs only initially
```

---

## 🚀 COMMANDES D'EXÉCUTION

### Préparation
```bash
# 1. Ajouter PAPPERS_API_KEY à .env
echo "PAPPERS_API_KEY=your_key" >> .env

# 2. Migrer
php artisan migrate

# 3. Vérifier relations
php artisan tinker
> Company::with('financialData')->first()
```

### Test & Validation
```bash
# Test sur 10 entreprises
php artisan companies:enrich --limit=10

# Test sur cibles seulement
php artisan companies:enrich --only-targets

# Test une source spécifique
php artisan companies:enrich --source=pappers --limit=5

# Vérifier couverture
php artisan data:coverage-report

# Exécuter tests
php artisan test tests/Unit/Services/Pappers/
```

### Production
```bash
# Enrichir toutes les entreprises
php artisan companies:enrich

# Avec monitoring
php artisan companies:enrich --batch-size=50

# Daily cron (scheduler)
# Configured in app/Console/Kernel.php
```

---

## ✅ CHECKLIST COMPLÈTE

- [ ] **Phase 1:** 8 migrations créées et testées
- [ ] **Phase 2:** 6 API connectors opérationnels
- [ ] **Phase 3:** CompanyDataEnricher fonctionnel
- [ ] **Phase 3:** Relations Eloquent ajoutées
- [ ] **Phase 4:** EnrichCompaniesCommand exécutable
- [ ] **Phase 4:** Scheduler intégré
- [ ] **Phase 5:** ValuationCalculator opérationnel
- [ ] **Phase 5:** Analytics service implémenté
- [ ] **Phase 6:** Tests unitaires (80%+ coverage)
- [ ] **Phase 6:** Tests feature validés
- [ ] **Phase 7:** Documentation complète
- [ ] **Phase 7:** Setup guide écrit
- [ ] **Test:** 10 entreprises enrichies avec succès
- [ ] **Test:** Couverture data validation
- [ ] **Production:** Enrichissement complet lancé
- [ ] **Monitoring:** Alerts configurées

---

## 📊 RÉSULTATS ATTENDUS

Après implémentation complète:

```
Companies Overview:
├─ Total: 700+
├─ With complete financial history: 62%+ (↑ from 5%)
├─ With full officer list: 93%+ (↑ from 0%)
├─ With identified difficulty reasons: 68%+ (↑ from 20%)
├─ With procedure timeline: 50%+
├─ With valuation: 45%+
└─ Overall completeness: 75%+ (↑ from 30%)

Data Quality:
├─ Consistency score: 92%+
├─ Freshness: Updated weekly
├─ Accuracy: 95%+ for core data
└─ Coverage: 4/6 sources integrated

Performance:
├─ Initial enrichment: ~35 minutes for 700 companies
├─ Daily updates: ~10 minutes
├─ Query performance: <100ms for enriched data
└─ Storage: ~2-3 GB (with documents)
```

---

## 🎯 NEXT STEPS

1. **Examen du plan** → Valider architecture proposée
2. **Phase 1 exécution** → Créer et tester migrations
3. **Phase 2 exécution** → Implémenter connectors
4. **Phase 3 exécution** → Orchestration complète
5. **Phase 4-7** → Commandes, tests, docs
6. **Deployment** → Lancer en production
7. **Monitoring** → Surveiller couverture et qualité

---

**Durée totale estimée:** 4-5 jours (40-50 heures dev)
**Complexité:** Moyenne
**Dépendances:** API keys Pappers + accès internet
**Impact:** +45% de complétude données
