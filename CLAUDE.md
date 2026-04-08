# CLAUDE.md — Plateforme M&A : Guide d'Onboarding

> Ce fichier est le point d'entrée unique pour comprendre ce projet et continuer son développement.
> Il s'adresse aussi bien à une IA (Claude Code, GPT, etc.) qu'à un développeur humain.

## Patterns
Patterns à respecter sur tout nouveau code : @PATTERNS.md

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
    ├── enrich:boamp       ← Timeline procédures depuis BODACC local (ProcedureTimelineService — pas d'API BOAMP)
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

## Décisions d'architecture

Toutes les décisions techniques structurantes sont documentées dans [`DECISIONS.md`](DECISIONS.md).
**Lire ce fichier avant de proposer un pattern ou une alternative technique.**

| ADR | Sujet | Statut |
|-----|-------|--------|
| ADR-001 | Pattern data frontend : Inertia `router.visit()` vs `fetch` | ✅ Décidé |
| ADR-002 | Authentification multi-utilisateurs (Fortify/Breeze) | ⏳ En attente |
| ADR-003 | BodaccScanner chunking mémoire (scans 50k+) | ✅ Décidé et implémenté |
| ADR-004 | Wayfinder : activer ou désinstaller | ✅ Décidé et implémenté (supprimé) |

---

## 5. Architecture Fichiers Clés

```
app/
├── Console/Commands/           # 19 commandes Artisan (voir section 6 pour la liste complète)
├── Services/
│   ├── Bodacc/BodaccScanner.php       # Scan BODACC + extraction SIREN
│   ├── Company/
│   │   ├── CompanyQualifier.php       # Attribution health_status
│   │   ├── CompanySynchronizer.php    # Sync données SIRENE
│   │   └── CompanyAggregator.php      # Agrégation données
│   ├── Scoring/OpportunityScorer.php  # Calcul score 0-100
│   ├── Valuation/ValuationCalculator.php  # Estimation valorisation
│   └── NafService.php                 # Logique NAF (familles, scores, labels)
├── Http/Controllers/
│   ├── Company/
│   │   ├── CompanyController.php      # CRUD entreprises + routes /entreprise
│   │   └── CompanyLookupController.php # Recherche SIREN/SIRET/nom (/api/lookup)
│   ├── DashboardController.php        # Stats dashboard (cache 1h)
│   ├── AnalyticsController.php        # Données carte/charts (cache 1h)
│   ├── OpportunitiesController.php    # Liste + favoris + export CSV
│   ├── MesDonneesController.php       # Entreprises suivies + enrichissement à la demande
│   └── AdminController.php            # Page /admin — état services, scans, DB, crons
├── Models/
│   ├── Company.php                    # Modèle principal (relations ci-dessous)
│   ├── OpportunityScore.php           # Score M&A
│   ├── CompanyValuation.php           # Valorisation calculée
│   ├── BodaccAnnouncement.php
│   ├── FinancialData.php              # Données Pappers
│   ├── CompanyOfficer.php             # Dirigeants
│   ├── DifficultyReason.php           # Raisons difficulté (Legifrance) — SoftDeletes
│   ├── ProcedureTimeline.php          # Timeline événements procédure (source: BODACC local) — SoftDeletes
│   └── BodaccSyncQueue.php            # File de staging scan BODACC → sync SIRENE (ADR-003)

resources/js/pages/
├── Dashboard.tsx                      # KPIs globaux + top opportunités
├── Entreprises.tsx                    # Liste recherchable
├── EntrepriseDetails.tsx              # Fiche complète entreprise
├── Analytics.tsx                      # Carte France + charts
├── Opportunites.tsx                   # Liste opportunités M&A + favoris + export CSV
├── MesDonnees.tsx                     # Entreprises suivies + favoris + recherches récentes
├── Admin.tsx                          # Page /admin — vue dev (services, scans, DB, crons)
├── Guide.tsx                          # Documentation intégrée (2 onglets)
├── Presentation.tsx                   # Landing page marketing
├── Documentation.tsx                  # Documentation technique
└── ModuleCessions/                    # Module Cession (6 pages)
    ├── Dashboard.tsx                  # Vue d'ensemble — KPIs cross-module + Synthèse Marché fusionnés (auto-refresh)
    ├── Entreprises.tsx                # Table entreprises cessions
    ├── Comparaison.tsx                # Comparaison annuelle
    ├── AnalyseSectorielle.tsx         # Analyse par secteur NAF (acheteurs, signaux pré-cession, âge)
    ├── Synthese.tsx                   # Synthèse Marché — props Inertia : stats, carte, year (sélecteur d'année + router.visit)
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
procedureTimeline()   → HasMany ProcedureTimeline    // Timeline procédures (source BODACC local)
bodaccAnnouncements() → HasMany BodaccAnnouncement   // Annonces brutes
documents()           → HasMany CompanyDocument      // Documents liés
favorites()           → HasMany Favorite             // Favoris utilisateur
enrichmentLogs()      → HasMany EnrichmentLog        // Logs enrichissement
```

**Autres modèles :** `BodaccScan`, `BodaccScan2025`, `ScanHistory`, `DataCoverageStat`, `RcsChange2025`, `CsvImport`, `BodaccSyncQueue`

---

## 6. Documentation Interne

> Chaque dossier important possède son propre `CLAUDE.md` avec les conventions locales.
> Lire le fichier correspondant **avant** de modifier du code dans ce dossier.

| Fichier | Couvre |
|---------|--------|
| [`app/CLAUDE.md`](app/CLAUDE.md) | Architecture `app/` — patterns Repository, DTO, Service, Criteria, Strategy ; conventions globales backend |
| [`app/Services/CLAUDE.md`](app/Services/CLAUDE.md) | 36 services — pipeline scoring/valorisation, NafService singleton, trait `EnrichesCompaniesBatch`, DI partielle |
| [`app/Http/Controllers/CLAUDE.md`](app/Http/Controllers/CLAUDE.md) | 24 contrôleurs — `Inertia::render()` vs `ApiResponds`, cookie visiteur, cache `CacheKeys` |
| [`app/Http/Integrations/CLAUDE.md`](app/Http/Integrations/CLAUDE.md) | 9 connecteurs Saloon — 3 schémas d'auth, `defaultConfig()` obligatoire, pas de rate-limit dans les connecteurs |
| [`app/Models/CLAUDE.md`](app/Models/CLAUDE.md) | 20 modèles — `opportunityScore` est une relation, soft-delete partiel intentionnel, `upsertFromDto()` avec restore |
| [`app/Console/Commands/CLAUDE.md`](app/Console/Commands/CLAUDE.md) | 20 commandes Artisan — 6 catégories, `set_time_limit(0)`, `--resume` Pappers, crons dans `routes/console.php` |
| [`app/Jobs/CLAUDE.md`](app/Jobs/CLAUDE.md) | 3 jobs queue — `ProcessCsvImportJob` streaming CSV, timeout illimité, `$tries = 1` |
| [`routes/CLAUDE.md`](routes/CLAUDE.md) | 7 fichiers de routes — throttle, regex `{siren}`, middleware auth, proxies debug sans throttle |
| [`database/migrations/CLAUDE.md`](database/migrations/CLAUDE.md) | 46+ migrations — `bodacc_scan` multi-année (mar 2026), `valuation_inputs` supprimée, UTF8MB4, `bodacc_sync_queue` (avr 2026) |
| [`config/CLAUDE.md`](config/CLAUDE.md) | `naf.php` (ordre familles = priorité matching), `services.php`, alertes Fortify + SSR Inertia désactivés |
| [`resources/CLAUDE.md`](resources/CLAUDE.md) | Architecture frontend — React 19 + Inertia props, composants Shadcn/UI, Tailwind CSS v4 OKLch |
| [`resources/js/layouts/CLAUDE.md`](resources/js/layouts/CLAUDE.md) | `app-sidebar-layout.tsx` — 4 modules, `MenuItem` interface, Ziggy `route()`, localStorage |
| [`resources/js/pages/ModuleCessions/CLAUDE.md`](resources/js/pages/ModuleCessions/CLAUDE.md) | 7 pages Module Cessions — ✅ pattern Inertia complet (toutes pages), types locaux |
| [`resources/js/utils/CLAUDE.md`](resources/js/utils/CLAUDE.md) | `nafUtils.ts` — miroir frontend de `config/naf.php`, ⚠️ sync manuelle requise |
| [`resources/js/types/CLAUDE.md`](resources/js/types/CLAUDE.md) | `types/index.ts` — source de vérité types partagés, `ApiResponse<T>`, règles d'import |
| [`resources/js/wayfinder/CLAUDE.md`](resources/js/wayfinder/CLAUDE.md) | Wayfinder supprimé (avr 2026) — CLAUDE.md conservé pour historique et instructions de réactivation |

---

## 7. Commandes Artisan

```bash
# Lancer l'app
docker-compose up -d

# Scan BODACC
docker-compose exec app php artisan bodacc:scan              # 7 jours
docker-compose exec app php artisan bodacc:scan --days=14
docker-compose exec app php artisan bodacc:scan --deep       # 30 jours (long)
docker-compose exec app php artisan bodacc:scan-year         # Scan sur une année complète
docker-compose exec app php artisan bodacc:backfill          # Remplissage historique

# Enrichissement (gratuit)
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan enrich:legifrance
docker-compose exec app php artisan enrich:boamp    # Timeline procédures (ProcedureTimelineService, source BODACC local)
docker-compose exec app php artisan enrich:geocode           # Géocodage adresses (API BAN)
docker-compose exec app php artisan enrich:infogreffe        # Enrichissement Infogreffe
docker-compose exec app php artisan bodacc:fix-naf           # Correction codes NAF manquants (4 passes)

# Enrichissement Pappers (payant ~0.10€/appel)
docker-compose exec app php artisan opportunities:enrich --limit=500 --min-score=60 --delay=500 --skip-closed

# Module Cessions
docker-compose exec app php artisan cessions:classify        # Classifie les cessions par famille NAF

# Scoring & Valorisation
docker-compose exec app php artisan scoring:calculate
docker-compose exec app php artisan scoring:calculate --limit=100 --force
docker-compose exec app php artisan valuation:calculate
docker-compose exec app php artisan scores:recalculate-with-financials  # Après enrichissement Pappers

# Debug
docker-compose exec app php artisan tinker
>>> Company::count()
>>> Company::where('is_target', true)->count()
>>> Company::has('opportunityScore')->count()
>>> ScanHistory::latest()->first()

docker-compose exec app php artisan schedule:list        # Vérifier les crons
docker-compose logs -f                                   # Logs Docker
```

### Crons configurés
- **Scan BODACC** : quotidien à 11h
- **Enrichissement Annuaire** : quotidien à 12h
- **Timeline procédures** (`enrich:boamp`) : quotidien à 13h
- **Raisons de difficulté** (`enrich:legifrance`) : quotidien à 14h — lecture locale `bodacc_announcements`, aucun appel API
- **Purge soft-deletes** : mensuel le 1er du mois à 2h (`companies:purge --days=90`)

---

## 8. État Actuel (1 avr 2026 — v1.6.0)

| Métrique | Valeur |
|----------|--------|
| Entreprises en base | 6 889 |
| Scores calculés | 4 588 (66.6%) |
| Valorisations | 2 347 (51.1% des scorées) |
| Opportunités excellentes (≥75) | 430 |
| Opportunités good (60-74) | 1 546 |
| Liquidations | 3 862 |
| Score moyen | 60.4/100 |
| Familles NAF | 14 (dont Restauration & CHR, Immobilier, Autres/Non classé) |
**Taux de valorisation faible (51%) expliqué :** La méthode "multiples effectifs" est la seule toujours disponible. Les méthodes CA et patrimoniale nécessitent des données financières externes (Pappers, service payant — non activé).

---

## 9. Dette Technique & Problèmes Connus (Audit 16 mar 2026 — mis à jour v1.4.0)

> Résultat d'un audit complet du code. Les items ~~barrés~~ ont été résolus.

### Sécurité — Critique / Haute priorité
- **Credentials DB hardcodés** dans `docker-compose.yml` (`root`/`root`) — à déplacer en `.env`
- ~~**Validation manquante sur `{siren}`** dans les routes `/bodacc/{siren}`, `/insee/{siren}` — ajouter `->where('siren', '\d{9}')`~~ ✅ Résolu (T-07)
- ~~**CSV injection** dans l'export CSV~~ ✅ Résolu — `sanitizeCsvField()` ajouté dans `exportCsv()` (T-07)
- ~~**Rate limiting absent** sur tous les endpoints API~~ ✅ Résolu — `throttle:60,1` sur `/api/*`, `throttle:10,1` sur enrichissements (T-07)
- ~~**En-têtes sécurité nginx manquants**~~ ✅ Résolu — `Referrer-Policy`, `Content-Security-Policy` ajoutés dans `nginx.conf` (T-07)
- ~~**Cookie favoris expirant 1 an**~~ ✅ Résolu — réduit à 90 jours (T-08)
- ~~**Notes favoris non validées**~~ ✅ Résolu — `max:1000` + `exists:companies,id` dans `toggleFavorite()` (T-08)
- **Pas de vérification d'autorisation** dans `CompanyEnrichmentController::show()` — n'importe quelle session peut lire les détails d'enrichissement

### Sécurité — Moyenne priorité
- **Paramètre `search` non trimmé** avant LIKE query (espaces parasites, comportement inconsistant)
- **Taille des filtres array non bornée** (`sectors[]`, `departments[]`) — risque de DoS ; ajouter `max:100`

### Performance & Base de Données
- **N+1 potentiel** dans `AnalyticsController::topOpportunities()` si `opportunityScore` n'est pas eager-loadé
- ~~**Index manquants** : colonne `confidence` sur `opportunity_scores`, index composite `(created_at, is_target)` sur `companies`~~ ✅ Résolu — migration `2026_03_16_000000_add_missing_indexes.php` (T-10)
- ~~**Pas de timeout sur les appels Saloon**~~ ✅ Résolu — `defaultConfig()` avec `timeout`/`connect_timeout` dans tous les connecteurs (T-10)
- ~~**Limite BODACC hardcodée** à 10 000~~ ✅ Résolu — `config('services.bodacc.max_records_per_scan', 10000)` + `BODACC_MAX_RECORDS` env (T-10)

### Frontend / React
- ~~**Pas d'Error Boundary**~~ ✅ Résolu — `ErrorBoundary.tsx` créé dans `components/` (T-09)
- ~~**UI d'erreur absente** dans `EntrepriseDetails.tsx`~~ ✅ Résolu — Alert + bouton "Réessayer" (T-09)
- ~~**Pas de feedback utilisateur** si `toggleFavorite`/`saveNote` échoue~~ ✅ Résolu — toast/alert inline (T-09)
- ~~**Token CSRF dupliqué**~~ ✅ Résolu — hook `useCsrfToken.ts` extrait et utilisé (T-09)
- ~~**Modal `FavoriteNoteModal` toujours rendu**~~ ✅ Résolu — conditionné `{noteTarget && <Modal/>}` (T-09)

### Logique Métier
- ~~**Limite pagination BODACC hardcodée** à 10 000~~ ✅ Résolu (T-10, voir ci-dessus)
- **`CompanyQualifier`** ne garantit pas l'ordre chronologique des annonces lors du calcul de priorité (procédure plus récente doit gagner)
- ~~**Soft delete absent** sur `Company`~~ ✅ Résolu — `SoftDeletes` activé + migration + `companies:purge` (T-11)

### Code Quality
- **TODO non résolus** dans `CompanyEnrichmentController` (lignes `court_name`, `case_number` → null)
- ~~**Réponses d'erreur inconsistantes** entre contrôleurs (`{error: '...'}` vs `{success: false, message: '...'}`~~ ✅ Résolu — `ApiResponds` unifié sur `BodaccController`, `AdminController`, `AnalyticsController`, `CompanyController` (P-3)
- **TypeScript strict mode** non vérifié dans `tsconfig.json` — activer `strict: true`, `noImplicitAny`, `strictNullChecks`

---

## 10. Ce Qui Reste à Faire (par priorité)

### Réalisé depuis v1.3.1
- [x] **Module Cessions** — 5 pages (Dashboard/Vue d'ensemble, Entreprises, Comparaison, AnalyseSectorielle, CsvImport, Guide) + Synthèse fusionnée dans Dashboard
- [x] **Migration TypeScript** — toutes les pages en `.tsx`
- [x] **Enrichissement INPI** — brevets et marques (service + commandes + routes)
- [x] **Architecture composants** — refacto complète (analytics/, company/, dashboard/, etc.)
- [x] **Hooks personnalisés** — useDebounce, usePaginatedFetch, useIsMobile
- [x] **Sidebar dual-module** — Module Reprise + Module Cession

### Réalisé depuis v1.4.1
- [x] **Popup carte enrichie** — `GeographicMap` : header photo de fond (picsum seed SIREN), score badge coloré, gradient overlay, nom/ville sur image, fallback `onError`. Remplaçable par Google Street View Static API (lat/lng déjà disponibles, nécessite `GOOGLE_MAPS_API_KEY`).

### Réalisé depuis v1.5.0
- [x] **Vue d'ensemble Module Cessions** — Dashboard refondu : KPIs cross-module (Module Reprise + Cessions), aperçu sectoriel compact (top 5 + lien vers Analyse Sectorielle), signaux récents, scan monitoring. Synthèse Marché fusionnée (sélecteur d'année). Carte et graphique volume déplacés dans Analyse Sectorielle.
- [x] **Comparaison annuelle enrichie** — Section "Références de marché" (Altares expliqué, METI/Bpifrance, BODACC source primaire), tooltips contextuels, badge "data B2B" sur chaque mention Altares.
- [x] **Page Administration** (`/admin`) — Vue dev accessible depuis le bouton Settings : état de tous les services (clés env ✓/✗, dernier appel, erreurs), jobs BODACC avec progression, historique scans Module Reprise, erreurs enrichissement, stats DB, crons, infos système PHP/Laravel.
- [x] **Renommage BoampService → ProcedureTimelineService** — clarification : ce service ne touche pas l'API BOAMP, il parse les annonces BODACC locales. Commande Artisan `enrich:boamp` conservée pour compat cron.
- [x] **Fix `enrich:legifrance`** — le service ne fait plus aucun appel API externe. Il analyse directement le contenu de `bodacc_announcements.content` (déjà en base) pour détecter les raisons de difficulté par correspondance de mots-clés. Le fond `BODACC` n'existe pas sur le endpoint `/search` de Légifrance — BODACC a sa propre API DILA distincte. `source_type` passé de `'dila'` à `'bodacc_local'`. L'API DILA/PISTE (OAuth2, connecteur `DilaConnector`) reste disponible pour `getArticle`, `searchCode`, `searchJurisprudence`, etc.

### Réalisé depuis v1.3.2 (audit sécurité + dette technique)
- [x] **T-07 Sécurité critique** — CSV injection, validation SIREN routes, rate limiting `throttle`, headers nginx (CSP, Referrer-Policy)
- [x] **T-08 Favoris sécurisé** — cookie réduit à 90j, validation `company_id` (exists) + notes (max:1000) dans `toggleFavorite()`
- [x] **T-09 Robustesse frontend** — `ErrorBoundary.tsx`, `useCsrfToken.ts`, Alert erreur dans `EntrepriseDetails`, feedback toast dans `Entreprises`, modal conditionnel
- [x] **T-10 Performance backend** — `defaultConfig()` timeouts sur tous les connecteurs Saloon, index BDD (`confidence`, `[created_at, is_target]`), `BODACC_MAX_RECORDS` configurable
- [x] **T-11 Soft deletes** — `SoftDeletes` sur `Company`, restauration auto dans `CompanyRepository::upsertFromDto()`, `whereNull(deleted_at)` sur toutes les requêtes `DB::table('companies')`, commande `companies:purge {--days=90} {--dry-run}` planifiée mensuellement

### Réalisé depuis v1.6.0 (intelligence Module Cessions)
- [x] **Extension familles NAF** — 5 nouvelles familles (`Tech & Numérique`, `Conseil & Services B2B`, `Commerce & Distribution`, `Industrie & Fabrication`, `Finance & Assurance`) + extension `Transport & Logistique` (50, 51, 53) + bug corrigé (`Santé & Pharmacie` préfixe `4773` déplacé avant `47`). Miroir exact dans `nafUtils.ts`.
- [x] **bodacc:fix-naf** — commande `bodacc:fix-naf` : 4 passes (bodacc_raw, SIRENE 10 périodes, INPI, Annuaire API). 81.6% des codes manquants récupérés (passe B = SIRENE multi-périodes).
- [x] **Acheteurs actifs** — endpoint `GET /api/module-cessions/analyse/acquereurs` extrayant `listepersonnes` (double-JSON BODACC). Top 20 acquéreurs avec SIREN, nb acquisitions, département principal. Panel dans Analyse Sectorielle.
- [x] **Signaux pré-cession** — endpoint `GET /api/module-cessions/analyse/signaux-precession` : % de cessions précédées d'un changement de direction/capital/siège dans les 12 mois. Liste "vendeurs potentiels" (modifications récentes sans cession enregistrée). Panel dans Analyse Sectorielle.
- [x] **Âge à la cession** — endpoint `GET /api/module-cessions/analyse/age-distribution` (100% de couverture via `dateCreationUniteLegale` SIRENE). Histogramme par tranches de 5 ans avec recharts. Panel dans Analyse Sectorielle.
- [x] **Couverture NAF dans Admin** — barres de progression `Code NAF renseigné (2025)` et `Code NAF renseigné (2024)` dans la page `/admin`.
- [x] **VISION2.md** — document de vision alternative créé à la racine : positionnement "Bloomberg du M&A de PME", roadmap en 4 phases, critique de l'UX Tinder, recommandations stratégiques.

### Réalisé depuis v1.6.1 (architecture + mémoire + Wayfinder)
- [x] **ADR-003 : BodaccScanner staging table** — `bodacc_sync_queue` table + modèle `BodaccSyncQueue` + `scanAndQueue()` dans `BodaccScanner`. `ScanBodaccCommand` refactorisé en 2 phases : scan BODACC → staging (mémoire constante), puis sync SIRENE via `chunkById(50)`. Reprise sur erreur native via les entrées `failed`.
- [x] **ADR-004 : Wayfinder supprimé** — `laravel/wayfinder` + `@laravel/vite-plugin-wayfinder` désinstallés. `resources/js/actions/` et `resources/js/routes/` supprimés. `vite.config.ts` nettoyé. `resources/js/wayfinder/CLAUDE.md` conservé pour historique.
- [x] **Cache `AnalyseSectorielleController`** — cache 10 min sur `page()` avec clé dynamique `md5(serialize($filters))` — invalide automatiquement si les filtres changent.
- [x] **Indexes `bodacc_scan`** — migration `2026_04_07_000002` : index `(scan_year, code_naf)`, `enriched_at`, `capital_social`, `nom_dirigeant`.
- [x] **SoftDeletes sur `DifficultyReason` + `ProcedureTimeline`** — migration `2026_04_01` (cascade depuis `Company`).

### Réalisé depuis v1.6.2 (refacto architecture — tickets PATTERNS)
- [x] **P-1 : `Synthese.tsx` migré vers Inertia** — suppression du `useEffect+fetch` sur la carte et les stats. `SyntheseController::index()` injecte `CessionsRepository` et passe `stats`, `carte`, `year` en props. Route `/module-cessions/synthese` restaurée (n'est plus une redirection). Changement d'année via `router.visit()` + `only: ['stats', 'carte', 'year']`.
- [x] **P-2 : `OpportunitiesController` entièrement refactorisé** — 80 lignes de query builder + méthode privée `applyFilters()` déplacées dans `CompanyRepository` (`buildOpportunityQuery`, `getPaginatedOpportunities`, `getOpportunitiesForExport`, `getOpportunitiesStats`). Décoration favoris dupliquée supprimée du controller. Controller réduit à 3 responsabilités : valider, déléguer, répondre.
- [x] **P-3 : `ApiResponds` unifié sur tous les controllers JSON** — `BodaccController`, `AdminController`, `AnalyticsController`, `CompanyController::showApi/sync` migrent vers `apiSuccess()`. `CompanyController::index()` et `OpportunitiesController::list()` documentés comme exceptions paginators légitimes. `GeographicMap.tsx` mis à jour pour lire `json.data`.
- [x] **P-4 : `CompanyLookupController` — violation Service Layer corrigée** — `fetchFromAnnuaire()` n'utilise plus `Http::` directement. `AnnuaireEntreprisesService::getFirstResultBySiren(string $siren): ?array` ajouté ; le controller injecte le service via le constructeur et délègue l'appel HTTP au connecteur Saloon existant (`AnnuaireEntreprisesConnector` + `GetCompanyRequest`).

### Court terme
- [ ] **Watchlist/Favoris** — table `companies_watchlist` + bouton par entreprise (skeleton dans OpportunitiesController déjà présent)
- [ ] **Enrichissement Pappers** des top 500 opportunités (~50€, budget dispo)
- [ ] **Filtres financiers** sur page Opportunités (CA, profitabilité — données Pappers)
- [ ] **Page "Vendeurs potentiels"** dédiée — extraire le panel de signaux pré-cession d'AnalyseSectorielle vers une page autonome (embryon du Module Vendeur selon VISION2.md)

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

## 11. Sources de Données

| Source | Usage | Coût | Statut |
|--------|-------|------|--------|
| BODACC | Procédures collectives | Gratuit | ✅ Production |
| SIRENE (INSEE) | Identité légale (clé `.env: INSEE_API_KEY`) | Gratuit | ✅ Production |
| Annuaire Entreprises | Adresse, effectifs, NAF | Gratuit | ✅ Production |
| Légifrance (enrich:legifrance) | Raisons de difficulté — analyse `bodacc_announcements.content` en base, aucun appel API | Gratuit | ✅ Production |
| API DILA/PISTE (DilaConnector) | getArticle, searchCode, searchJurisprudence… — OAuth2 PISTE | Gratuit | ✅ Disponible (non utilisé en enrichissement) |
| ~~BOAMP~~ | ~~Timeline événements procédure~~ | — | ❌ Non intégré — `ProcedureTimelineService` utilise les annonces BODACC locales (pas l'API BOAMP) |
| INPI | Brevets, marques | Gratuit | ✅ Production |
| Pappers | Financiers + dirigeants (`.env: PAPPERS_API_KEY`) | 0.10€/appel | ⏳ Partiel (482 enrichies) |

**Rate limits à respecter :**
- SIRENE : 500ms entre appels (géré automatiquement, pause 60s si 429)
- Annuaire Entreprises : 300ms entre appels
- Autres : 1s entre appels

---

## 12. Conventions du Projet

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
- Toujours utiliser `withTrashed()->updateOrCreate(...)` dans `CompanyRepository::upsertFromDto()` — suivi de `if ($company->trashed()) { $company->restore(); }` pour gérer les soft-deletes
- Le champ `is_target` est le filtre principal pour les opportunités M&A
- `opportunity_score` est une **relation**, pas une colonne — ne jamais `SELECT companies.opportunity_score`
- Les requêtes `DB::table('companies')` doivent explicitement ajouter `->whereNull('companies.deleted_at')` (les requêtes Eloquent l'excluent automatiquement)

---

## 13. Variables d'Environnement Requises

```env
DB_CONNECTION=mysql
DB_HOST=db
DB_DATABASE=laravel
DB_USERNAME=root
DB_PASSWORD=root

INSEE_API_KEY=           # Clé API SIRENE (gratuit, inscription sur api.insee.fr)
PAPPERS_API_KEY=         # Clé Pappers (payant, pappers.fr/api)
```
