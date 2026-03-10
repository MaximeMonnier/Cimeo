# CLAUDE.md — Plateforme M&A : Guide d'Onboarding

> Ce fichier est le point d'entrée unique pour comprendre ce projet et continuer son développement.
> Il s'adresse aussi bien à une IA (Claude Code, GPT, etc.) qu'à un développeur humain.

---

## 1. Vision & Problème Résolu

### Le problème
Chaque année, des milliers de PME françaises entrent en procédure collective (liquidation, redressement). Ces entreprises représentent des opportunités M&A à fort potentiel, mais elles sont **dispersées dans des sources publiques difficiles à exploiter manuellement** (BODACC, SIRENE, Legifrance…).

### La solution
Une plateforme qui **automatise la veille, qualifie et score les opportunités M&A** sur les entreprises en difficulté :

1. Scan automatique quotidien du BODACC (annonces légales officielles)
2. Enrichissement des données via APIs publiques et Pappers
3. Scoring M&A de chaque entreprise (0-100)
4. Estimation de valorisation automatique
5. Interface de recherche, filtrage et export

### Utilisateurs cibles
- **Investisseurs M&A** : cherchent des cibles à racheter/reprendre
- **Associés internes** : suivent l'état du marché et les opportunités
- **Développeurs** : maintiennent et étendent la plateforme

---

## 2. Stack Technique

| Couche | Technologie |
|--------|-------------|
| Backend | Laravel 12, PHP 8.3, Saloon (HTTP client) |
| Frontend | React 19, TypeScript, Inertia.js (SPA sans API séparée) |
| UI | Shadcn/UI + Tailwind CSS |
| BDD | MySQL 5.7 |
| Charts | Recharts + React-Leaflet |
| Filtres | react-select + rc-slider |
| Infra | Docker + Docker Compose + Nginx |

**Ports locaux :**
- `http://localhost:8080` → application
- `http://localhost:8081` → phpMyAdmin
- `http://localhost:5173` → Vite dev server (HMR)

---

## 3. Flux de Données End-to-End

```
BODACC API
    │
    ▼
BodaccScanner.php          ← Parcourt les annonces (liquidation, redressement, sauvegarde)
    │  Extrait les SIREN
    ▼
CompanySynchronizer.php    ← Appelle API SIRENE (INSEE) pour enrichir identité légale
    │
    ▼
CompanyQualifier.php       ← Attribue health_status + is_target=true si procédure collective
    │
    ▼
companies (table)          ← Entreprise créée/mise à jour en BDD
    │
    ├── enrich:annuaire    ← Adresse, effectifs, NAF (Annuaire Entreprises, gratuit)
    ├── enrich:legifrance  ← Raisons de difficulté (difficulty_reasons table)
    ├── enrich:boamp       ← Timeline événements procédure (procedure_timeline table)
    └── enrich:pappers     ← Financiers + dirigeants (payant, ~0.10€/appel)
    │
    ▼
scoring:calculate          ← Calcule OpportunityScore (0-100) pour chaque is_target=true
    │
    ▼
valuation:calculate        ← Estime fourchette de prix (CompanyValuation)
    │
    ▼
Interface utilisateur      ← Dashboard / Entreprises / Analytics / Module Cessions
```

---

## 4. Logique Métier

### 4.1 Qualification (`CompanyQualifier.php`)

Analyse les annonces BODACC pour déterminer le `health_status` :

| `health_status` | Signification | `is_target` |
|----------------|---------------|-------------|
| `liquidation` | Liquidation judiciaire | `true` |
| `judicial_recovery` | Redressement judiciaire | `true` |
| `collective_procedure` | Sauvegarde / procédure générique | `true` |
| `in_difficulty` | Difficultés détectées | `true` |
| `healthy` | Pas de procédure | `false` |
| `unknown` | Données insuffisantes | `false` |

Priorité de détection : Liquidation > Redressement > Sauvegarde (premier match gagne).

### 4.2 Scoring M&A (`OpportunityScorer.php`)

Score total sur 100 points, calculé sur 5 critères :

| Critère | Points | Logique clé |
|---------|--------|-------------|
| **Secteur** (NAF) | 30 | Tech/IT (62-63) = 28-30 pts ; Commerce = 18-20 pts |
| **Santé** | 25 | Redressement/Saine = 25 pts ; Liquidation = 12 pts |
| **Taille** (effectifs) | 20 | Sweet spot 10-20 employés = 20 pts |
| **Fraîcheur** (procédure) | 15 | < 3 mois = 15 pts ; > 3 ans = 4 pts |
| **Difficultés** | 10 | 0 raison = 10 pts ; pénalité si insolvabilité/fraude |

Niveaux : `excellent` ≥ 75 / `good` 60-74 / `medium` 40-59 / `low` < 40

**Important :** `opportunity_score` est une **relation HasOne** (table `opportunity_scores`), pas une colonne de `companies`. Toujours accéder via `company.opportunity_score?.score`.

### 4.3 Valorisation (`ValuationCalculator.php`)

3 méthodes appliquées selon les données disponibles :

| Méthode | Condition | Coefficient santé |
|---------|-----------|------------------|
| Multiples effectifs | `effectifs > 0` (toujours dispo) | liquidation: 0.20 / redressement: 0.50 |
| Multiples CA | Données Pappers disponibles | idem |
| Patrimoniale | Bilan complet (Pappers) | liquidation: 0.30 / saine: 1.0 |

Résultat = moyenne pondérée des méthodes applicables → fourchette Min/Médiane/Max + niveau de confiance.

---

## 5. Architecture Fichiers Clés

```
app/
├── Console/Commands/
│   ├── ScanBodaccCommand.php          # bodacc:scan
│   └── scoring/                       # scoring:calculate
├── Services/
│   ├── Bodacc/BodaccScanner.php       # Scan BODACC + extraction SIREN
│   ├── Company/
│   │   ├── CompanyQualifier.php       # Attribution health_status
│   │   ├── CompanySynchronizer.php    # Sync données SIRENE
│   │   └── CompanyAggregator.php      # Agrégation données
│   ├── Scoring/OpportunityScorer.php  # Calcul score 0-100
│   └── Valuation/ValuationCalculator.php  # Estimation valorisation
├── Http/Controllers/
│   ├── Company/CompanyController.php  # CRUD + stats dashboard
│   ├── AnalyticsController.php        # Données carte/charts (cache 1h)
│   └── OpportunitiesController.php    # Liste + favoris + export CSV
├── Models/
│   ├── Company.php                    # Modèle principal (relations ci-dessous)
│   ├── OpportunityScore.php           # Score M&A
│   ├── CompanyValuation.php           # Valorisation calculée
│   ├── BodaccAnnouncement.php
│   ├── FinancialData.php              # Données Pappers
│   ├── CompanyOfficer.php             # Dirigeants
│   ├── DifficultyReason.php           # Raisons difficulté (Legifrance)
│   └── ProcedureTimeline.php          # Timeline événements (BOAMP)

resources/js/pages/
├── Dashboard.tsx                      # KPIs globaux + top opportunités
├── Entreprises.tsx                    # Liste recherchable (migré JSX→TSX)
├── EntrepriseDetails.tsx              # Fiche complète entreprise (migré JSX→TSX)
├── Analytics.tsx                      # Carte France + charts
├── Guide.tsx                          # Documentation intégrée (2 onglets)
├── Presentation.tsx                   # Landing page marketing
├── Documentation.tsx                  # Documentation technique
└── ModuleCessions/                    # Module Cession (6 pages)
    ├── Dashboard.tsx                  # Monitoring scans + auto-refresh 30s
    ├── Entreprises.tsx                # Table entreprises cessions
    ├── Comparaison.tsx                # Comparaison annuelle
    ├── AnalyseSectorielle.tsx         # Analyse par secteur NAF
    ├── CsvImport.tsx                  # Import CSV RCS
    └── Guide.tsx                      # Documentation module Cessions

routes/
├── web.php                            # Routes principales
├── company.php                        # Routes /entreprise + /api/companies
├── bodacc.php                         # Route /bodacc/{siren}
├── insee.php                          # Route /insee/{siren}
├── inpi.php                           # Route /inpi/{siren}
└── module_cessions.php               # Routes Module Cessions
```

### Relations du modèle `Company`

```php
opportunityScore()    → HasOne OpportunityScore     // Score M&A
valuation()           → HasOne CompanyValuation      // Valorisation
financialData()       → HasMany FinancialData        // Données Pappers
officers()            → HasMany CompanyOfficer       // Dirigeants
difficultyReasons()   → HasMany DifficultyReason     // Raisons difficulté
procedureTimeline()   → HasMany ProcedureTimeline    // Timeline BOAMP
bodaccAnnouncements() → HasMany BodaccAnnouncement   // Annonces brutes
documents()           → HasMany CompanyDocument      // Documents liés
favorites()           → HasMany Favorite             // Favoris utilisateur
enrichmentLogs()      → HasMany EnrichmentLog        // Logs enrichissement
```

**Autres modèles :** `BodaccScan`, `BodaccScan2025`, `ScanHistory`, `DataCoverageStat`, `RcsChange2025`, `CsvImport`

---

## 6. Commandes Artisan

```bash
# Lancer l'app
docker-compose up -d

# Scan BODACC
docker-compose exec app php artisan bodacc:scan              # 7 jours
docker-compose exec app php artisan bodacc:scan --days=14
docker-compose exec app php artisan bodacc:scan --deep       # 30 jours (long)

# Enrichissement (gratuit)
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan enrich:legifrance
docker-compose exec app php artisan enrich:boamp

# Enrichissement Pappers (payant ~0.10€/appel)
docker-compose exec app php artisan opportunities:enrich --limit=500 --min-score=60 --delay=500 --skip-closed

# Scoring & Valorisation
docker-compose exec app php artisan scoring:calculate
docker-compose exec app php artisan scoring:calculate --limit=100 --force
docker-compose exec app php artisan valuation:calculate
docker-compose exec app php artisan scores:recalculate-with-financials  # Après enrichissement Pappers

# Debug
docker-compose exec app php artisan tinker
>>> Company::count()                                    # 6 889
>>> Company::where('is_target', true)->count()          # ~5 000
>>> Company::has('opportunityScore')->count()            # 4 588
>>> ScanHistory::latest()->first()

docker-compose exec app php artisan schedule:list        # Vérifier les crons
docker-compose logs -f                                   # Logs Docker
```

### Crons configurés
- **Scan BODACC** : quotidien à 11h
- **Enrichissement** : toutes les 4h (Annuaire Entreprises)
- **Autres enrichissements** : quotidien

---

## 7. État Actuel (13 déc 2025 — v1.3.1)

| Métrique | Valeur |
|----------|--------|
| Entreprises en base | 6 889 |
| Scores calculés | 4 588 (66.6%) |
| Valorisations | 2 347 (51.1% des scorées) |
| Opportunités excellentes (≥75) | 430 |
| Opportunités good (60-74) | 1 546 |
| Liquidations | 3 862 |
| Score moyen | 60.4/100 |
| Budget Pappers restant | ~552€ |

**Taux de valorisation faible (51%) expliqué :** La méthode "multiples effectifs" est la seule toujours disponible. Les méthodes CA et patrimoniale nécessitent des données Pappers (financials). Enrichir les top opportunités avec Pappers augmenterait ce taux à 80%+.

---

## 8. Ce Qui Reste à Faire (par priorité)

### Réalisé depuis v1.3.1
- [x] **Module Cessions** — 6 pages (Dashboard, Entreprises, Comparaison, AnalyseSectorielle, CsvImport, Guide)
- [x] **Migration TypeScript** — toutes les pages en `.tsx`
- [x] **Enrichissement INPI** — brevets et marques (service + commandes + routes)
- [x] **Architecture composants** — refacto complète (analytics/, company/, dashboard/, etc.)
- [x] **Hooks personnalisés** — useDebounce, usePaginatedFetch, useIsMobile
- [x] **Sidebar dual-module** — Module Reprise + Module Cession

### Court terme
- [ ] **Watchlist/Favoris** — table `companies_watchlist` + bouton par entreprise (skeleton dans OpportunitiesController déjà présent)
- [ ] **Enrichissement Pappers** des top 500 opportunités (~50€, budget dispo)
- [ ] **Filtres financiers** sur page Opportunités (CA, profitabilité — données Pappers)

### Moyen terme
- [ ] **Export PDF** fiche entreprise
- [ ] **Alertes email** sur nouvelles opportunités correspondant à des critères
- [ ] **Tests automatisés** — PHPUnit pour ValuationCalculator + OpportunityScorer, Jest pour composants React

### Long terme (Phase 3 — Marketplace)
- [ ] Authentification multi-utilisateurs (Laravel Breeze déjà installé, Fortify configuré)
- [ ] Système d'abonnements (freemium)
- [ ] Messagerie + NDA entre vendeur et acheteur
- [ ] Data room sécurisée
- [ ] API publique pour cabinets M&A

---

## 9. Sources de Données

| Source | Usage | Coût | Statut |
|--------|-------|------|--------|
| BODACC | Procédures collectives | Gratuit | ✅ Production |
| SIRENE (INSEE) | Identité légale (clé `.env: INSEE_API_KEY`) | Gratuit | ✅ Production |
| Annuaire Entreprises | Adresse, effectifs, NAF | Gratuit | ✅ Production |
| Legifrance | Raisons de difficulté | Gratuit | ✅ Production |
| BOAMP | Timeline événements procédure | Gratuit | ✅ Production |
| INPI | Brevets, marques | Gratuit | ✅ Production |
| Pappers | Financiers + dirigeants (`.env: PAPPERS_API_KEY`) | 0.10€/appel | ⏳ Partiel (482 enrichies) |

**Rate limits à respecter :**
- SIRENE : 500ms entre appels (géré automatiquement, pause 60s si 429)
- Annuaire Entreprises : 300ms entre appels
- Autres : 1s entre appels

---

## 10. Conventions du Projet

### Backend (Laravel)
- **Pattern Repository** : `CompanyRepository` pour les requêtes complexes
- **DTOs** : Données structurées entre services (`app/DTO/`)
- **Services** : Logique métier dans `app/Services/`, jamais dans les Controllers
- **Connectors Saloon** : Pour chaque API externe (`app/Http/Integrations/`)
- **Cache** : Analytics mis en cache 1h (`Cache::remember('analytics.*', 3600, ...)`)

### Frontend (React + Inertia)
- **Pages** dans `resources/js/pages/` — rendues par Inertia, props passées depuis Controller
- **Composants** dans `resources/js/components/` — réutilisables
- **Pas d'appels API séparés** : les données arrivent via les props Inertia au chargement de page
- **Exception** : les données d'enrichissement se chargent en `useEffect` via `/api/companies/{company}/enrichment`
- **TypeScript complet** : toutes les pages sont désormais en `.tsx` (migration JSX→TSX terminée)

### Base de Données
- Toujours utiliser `updateOrCreate` pour éviter les doublons sur `siren`
- Le champ `is_target` est le filtre principal pour les opportunités M&A
- `opportunity_score` est une **relation**, pas une colonne — ne jamais `SELECT companies.opportunity_score`

---

## 11. Variables d'Environnement Requises

```env
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

INSEE_API_KEY=           # Clé API SIRENE (gratuit, inscription sur api.insee.fr)
PAPPERS_API_KEY=         # Clé Pappers (payant, pappers.fr/api)
```
