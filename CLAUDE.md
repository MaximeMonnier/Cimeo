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

**Bonus marchés publics actifs** (`computePublicContractsBonus`) — appliqué après la moyenne pondérée si `public_contracts` contient des contrats actifs (`modification_id=0`, `date_fin_estimee >= today`) :

| Montant total contrats actifs | Multiplicateur |
|-------------------------------|---------------|
| ≥ 1 000 000 € | ×1.30 (+30 %) |
| ≥ 500 000 € | ×1.20 (+20 %) |
| ≥ 100 000 € | ×1.10 (+10 %) |
| > 0 € | ×1.05 (+5 %) |
| 0 € / aucun | ×1.0 (pas de bonus) |

---

## Décisions d'architecture

Toutes les décisions techniques structurantes sont documentées dans [`DECISIONS.md`](DECISIONS.md).
Ce fichier n'est **pas** chargé en permanence (c'est un *historique de décisions* + leur justification,
pas des règles à appliquer — les règles vivent dans `@PATTERNS.md`). La table ci-dessous reste, elle,
toujours en contexte : elle suffit à savoir quels sujets sont **tranchés**.

**Décisions figées : ne pas reproposer les alternatives écartées. Lire `DECISIONS.md` avant de
proposer un pattern ou une alternative sur l'un des sujets ci-dessous.**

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
├── Console/Commands/           # 25 commandes Artisan (voir section 6 pour la liste complète)
├── Services/
│   ├── Bodacc/BodaccScanner.php       # Scan BODACC + extraction SIREN
│   ├── Company/
│   │   ├── CompanyQualifier.php       # Attribution health_status
│   │   ├── CompanySynchronizer.php    # Sync données SIRENE
│   │   └── CompanyAggregator.php      # Agrégation données
│   ├── MaNews/
│   │   ├── MaNewsWatcherService.php   # Fetch RSS 3 sources + orchestration (persist + Claude + SIREN)
│   │   └── MaNewsExtractor.php        # Wrapper Claude Haiku 4.5 — extraction entités M&A (batch 10)
│   ├── Scoring/OpportunityScorer.php  # Calcul score 0-100
│   ├── Valuation/ValuationCalculator.php  # Estimation valorisation
│   └── NafService.php                 # Logique NAF (familles, scores, labels)
├── Http/Controllers/
│   ├── Company/
│   │   ├── CompanyController.php      # CRUD entreprises + routes /entreprise
│   │   └── CompanyLookupController.php # Recherche SIREN/SIRET/nom (/api/lookup)
│   ├── CarteController.php            # Carte d'accueil `/` (name `home`) — 3 couches dept×famille (opportunités/vendeurs/annonces), tableData en Inertia::optional()
│   ├── DashboardController.php        # Stats dashboard (déplacé sur `/tableau-de-bord`, name `dashboard`, cache 1h)
│   ├── AnalyticsController.php        # Données carte/charts (cache 1h)
│   ├── OpportunitiesController.php    # Liste + favoris + export CSV
│   ├── MesDonneesController.php       # Entreprises suivies + enrichissement à la demande
│   ├── AdminController.php            # Page /admin — état services, scans, DB, crons
│   └── ModuleVendeur/
│       └── VendeurController.php      # Module Vendeur — Dashboard + Vendeurs + Acquereurs + Analyse + Annonces + PresseMA
├── Http/Integrations/
│   └── Claude/ClaudeConnector.php     # Connecteur Saloon Anthropic API (clé statique x-api-key, timeout 60s)
├── Models/
│   ├── Company.php                    # Modèle principal (relations ci-dessous)
│   ├── MaNews.php                     # Presse M&A — table `ma_news`, clé unique (source, external_id)
│   ├── OpportunityScore.php           # Score M&A
│   ├── CompanyValuation.php           # Valorisation calculée
│   ├── BodaccAnnouncement.php
│   ├── FinancialData.php              # Données Pappers
│   ├── CompanyOfficer.php             # Dirigeants
│   ├── DifficultyReason.php           # Raisons difficulté (Legifrance) — SoftDeletes
│   ├── ProcedureTimeline.php          # Timeline événements procédure (source: BODACC local) — SoftDeletes
│   ├── PublicContract.php             # Marchés publics DECP (jointure siren→siren)
│   └── BodaccSyncQueue.php            # File de staging scan BODACC → sync SIRENE (ADR-003)

resources/js/pages/
├── Carte.tsx                          # Page d'accueil `/` — carte interactive multi-couches (opportunités / vendeurs potentiels / annonces officielles, agrégées par département × famille) + toggle Tableau (partial reload only:['tableData'])
├── Dashboard.tsx                      # KPIs globaux + top opportunités (déplacé sur `/tableau-de-bord`)
├── Entreprises.tsx                    # Page duale — toggle "Toutes les entreprises" / "Opportunités" (défaut). Props : sectors, departments, stats?, initial_mode?
├── EntrepriseDetails.tsx              # Fiche complète entreprise
├── Analytics.tsx                      # Carte France + charts + tableau Top codes NAF (topNafCodes prop)
├── Opportunites.tsx                   # ⚠️ INUTILISÉE depuis mai 2026 — OpportunitiesController rend Entreprises.tsx avec initial_mode='opportunities'
├── MesDonnees.tsx                     # Entreprises suivies + favoris + recherches récentes
├── Admin.tsx                          # Page /admin — vue dev (services, scans, DB, crons)
├── Guide.tsx                          # Documentation intégrée (2 onglets)
├── Presentation.tsx                   # Landing page marketing
├── Documentation.tsx                  # Documentation technique
└── ModuleCessions/                    # Module Cessions (7 pages)
    ├── Dashboard.tsx                  # Vue d'ensemble — KPIs cross-module + Synthèse Marché fusionnés (auto-refresh)
    ├── Entreprises.tsx                # Table entreprises cessions (lignes cliquables → CessionDetail)
    ├── Comparaison.tsx                # Comparaison annuelle
    ├── AnalyseSectorielle.tsx         # Analyse sectorielle (secteurs + prix médian, carte, mensuel, NAF, âge des repreneurs)
    ├── CessionDetail.tsx              # Fiche individuelle cession (signaux pré-cession, âge dirigeant, enrichissement)
    ├── Synthese.tsx                   # Synthèse Marché — props Inertia : stats, carte, year (sélecteur d'année + router.visit)
    ├── CsvImport.tsx                  # Import CSV RCS
    └── Guide.tsx                      # Documentation module Cessions
└── ModuleVendeur/                     # Module Vendeur (177 849 SIRENs scorés, 9 pages)
    ├── Dashboard.tsx                  # KPIs signaux + VendeurSearchWidget + top vendeurs potentiels
    ├── Vendeurs.tsx                   # Liste paginée filtrée (famille, département, âge, nb signaux, score)
    ├── VendeurDetail.tsx              # Fiche détail vendeur potentiel — dirigeant, signaux, VendeurScoreCard, enrichissement à la demande
    ├── Acquereurs.tsx                 # Acheteurs actifs BODACC (sélecteur année + famille)
    ├── AcquereurDetail.tsx            # Fiche détail acheteur — identité, historique acquisitions, lien "Voir fiche reprise"
    ├── Analyse.tsx                    # Analytics scoring vendeur — distribution niveaux, score/famille, âge dirigeants, évolution mensuelle
    ├── Annonces.tsx                   # Feed annonces de cession — BODACC plans de cession + Annonces légales (JAL/Greffe/Transentreprise)
    ├── PresseMA.tsx                   # Presse M&A — feed RSS La Tribune + Google News M&A/OPA, extraction Claude Haiku 4.5
    └── Guide.tsx                      # Documentation module Vendeur (2 onglets : Fonctionnement + Référence Technique)

resources/js/components/
├── carte/HomeMap.tsx                  # Carte interactive multi-couches de la page d'accueil Carte.tsx
└── common/CitySearchBox.tsx          # Autocomplete ville (API BAN) factorisé — utilisé par HomeMap ET GeographicMap (retrofité en review PR, plus de duplication)

resources/js/lib/
└── departmentCoordinates.ts          # Coordonnées des préfectures des départements (Corse "20" + DOM 971-976) — factorisé depuis GeographicMap (qui l'importe désormais)

> Note : `/` rend désormais la page **Carte** (`CarteController`, name `home`) ; le **Dashboard** est déplacé sur `/tableau-de-bord` (name `dashboard`, code inchangé).

routes/
├── web.php                            # Routes principales
├── company.php                        # Routes /entreprise + /api/companies
├── bodacc.php                         # Route /bodacc/{siren}
├── insee.php                          # Route /insee/{siren}
├── inpi.php                           # Route /inpi/{siren}
├── module_cessions.php                # Routes Module Cessions
└── module_vendeur.php                 # Routes Module Vendeur (dashboard, vendeurs, acquereurs, analyse, annonces, presse-ma, guide)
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
publicContracts()     → HasMany PublicContract       // Marchés publics DECP (clé : siren→siren)
```

**Autres modèles :** `MaNews`, `BodaccScan`, `BodaccScan2025`, `ScanHistory`, `DataCoverageStat`, `RcsChange2025`, `CsvImport`, `BodaccSyncQueue`

---

## 6. Documentation Interne

> Chaque dossier important possède son propre `CLAUDE.md` avec les conventions locales.
> Lire le fichier correspondant **avant** de modifier du code dans ce dossier.

| Fichier | Couvre |
|---------|--------|
| [`app/CLAUDE.md`](app/CLAUDE.md) | Architecture `app/` — patterns Repository, DTO, Service, Criteria, Strategy ; conventions globales backend |
| [`app/Services/CLAUDE.md`](app/Services/CLAUDE.md) | 36 services — pipeline scoring/valorisation, NafService singleton, trait `EnrichesCompaniesBatch`, DI partielle |
| [`app/Http/Controllers/CLAUDE.md`](app/Http/Controllers/CLAUDE.md) | 24 contrôleurs — `Inertia::render()` vs `ApiResponds`, cookie visiteur, cache `CacheKeys` |
| [`app/Http/Integrations/CLAUDE.md`](app/Http/Integrations/CLAUDE.md) | 10 connecteurs Saloon — 3 schémas d'auth, `defaultConfig()` obligatoire, pas de rate-limit dans les connecteurs |
| [`app/Models/CLAUDE.md`](app/Models/CLAUDE.md) | 21 modèles — `opportunityScore` est une relation, soft-delete partiel intentionnel, `upsertFromDto()` avec restore |
| [`app/Console/Commands/CLAUDE.md`](app/Console/Commands/CLAUDE.md) | 25 commandes Artisan — `set_time_limit(0)`, `--resume` Pappers, circuit-breaker `bodacc:enrich-inpi`, crons dans `bootstrap/app.php` |
| [`app/Jobs/CLAUDE.md`](app/Jobs/CLAUDE.md) | 3 jobs queue — `ProcessCsvImportJob` streaming CSV, timeout illimité, `$tries = 1` |
| [`routes/CLAUDE.md`](routes/CLAUDE.md) | 7 fichiers de routes — throttle, regex `{siren}`, middleware auth, proxies debug sans throttle |
| [`database/migrations/CLAUDE.md`](database/migrations/CLAUDE.md) | 51 migrations — `bodacc_scan` multi-année (mar 2026), `valuation_inputs` supprimée, UTF8MB4, `bodacc_sync_queue` (avr 2026) |
| [`config/CLAUDE.md`](config/CLAUDE.md) | `naf.php` (ordre familles = priorité matching), `services.php`, alertes Fortify + SSR Inertia désactivés |
| [`resources/CLAUDE.md`](resources/CLAUDE.md) | Architecture frontend — React 19 + Inertia props, composants Shadcn/UI, Tailwind CSS v4 OKLch |
| [`resources/js/layouts/CLAUDE.md`](resources/js/layouts/CLAUDE.md) | `app-sidebar-layout.tsx` — 4 modules, `MenuItem` interface, Ziggy `route()`, localStorage |
| [`resources/js/pages/ModuleCessions/CLAUDE.md`](resources/js/pages/ModuleCessions/CLAUDE.md) | 7 pages Module Cessions — ✅ pattern Inertia complet (toutes pages), types locaux |
| [`resources/js/pages/ModuleVendeur/CLAUDE.md`](resources/js/pages/ModuleVendeur/CLAUDE.md) | 9 pages Module Vendeur (177 849 SIRENs scorés) — Dashboard, Vendeurs, VendeurDetail, Acquereurs, AcquereurDetail, Analyse, Annonces, PresseMA, Guide |
| [`resources/js/utils/CLAUDE.md`](resources/js/utils/CLAUDE.md) | `nafUtils.ts` — miroir frontend de `config/naf.php`, ⚠️ sync manuelle requise |
| [`resources/js/types/CLAUDE.md`](resources/js/types/CLAUDE.md) | `types/index.ts` — source de vérité types partagés, `ApiResponse<T>`, règles d'import |
| [`REPRISE.md`](REPRISE.md) | Feuille de route enrichissement **Module Reprise** (47k entreprises judiciaires) — Nantissements, RNCS, ESANE, ICPE |
| [`VENTE.md`](VENTE.md) | Feuille de route enrichissement **Module Vendeur** (177 849 SIRENs scorés) — JO DILA, RNCS, JAL listings, RSS presse |
| [`SCRAPPING.md`](SCRAPPING.md) | État des lieux + plan d'enrichissement du **scraping des annonces de cession** (table `listings`) — sources actuelles (JAL/Greffe/Transentreprise), pipeline, 13 bonnes pratiques code, recette d'ajout de source, backlog de portails candidats |
| [`OPTIMISATION.md`](OPTIMISATION.md) | Méthode d'optimisation des temps de chargement — mesurer → indexer → sortir le calcul de la requête HTTP (cache/réchauffage ou table de stats précalculées). Inventaire priorisé des pages lentes + journal. Prolonge `PATTERNS.md §6`. |

### Skills Claude Code (`.claude/skills/`)

Workflows réutilisables, invocables via `/<nom>` (ou auto-déclenchés selon leur `description`) :

| Skill | Déclenche sur | Rôle |
|-------|---------------|------|
| `nouvelle-feature` | « ajoute / crée une feature, page, endpoint… » | Audit de réutilisation (anti-doublon) → plan d'implémentation + stratégie perf → implémentation conforme `PATTERNS.md` → maj doc auto |
| `front` | toute modif de `resources/js/**` : page, composant, tableau, filtre, graphique, style | Audit anti-doublon front (composants/hooks/utils/types) → factorisation dès la 3ᵉ répétition → **une seule lib UI : Shadcn/UI (Radix)**, jamais Headless UI → bonnes pratiques (props Inertia, dérivé > effet, tokens sémantiques + dark, a11y, 4 états de page) → `tsc`/ESLint/Prettier |
| `optimiser-page` | « page X lente », « optimise les requêtes de… » | Méthode `OPTIMISATION.md` : mesurer → indexer → sortir le calcul de la requête HTTP → vérifier |
| `revue-modifications` | « revois mes modifs », « vérifie ce qui a été fait », « relire le diff avant de commit » | Auto-review **scopée au diff git** (working tree) : cadrage du diff → vérif fonctionnelle (php -l + tsc) + patterns + cohérence → rapport priorisé → corrections pertinentes + doc |
| `codebase-review` | « revue de code / audit » | Analyse bugs / perf / sécurité / patterns en 4 phases (toute la codebase) |
| `update-claude-docs` | « mets à jour les CLAUDE.md » | Synchronise la doc avec le code modifié (3 phases) |

---

## 7. Commandes Artisan

```bash
# Lancer l'app
docker-compose up -d

# Scan BODACC
docker-compose exec app php artisan bodacc:scan              # 7 jours
docker-compose exec app php artisan bodacc:scan --days=14
docker-compose exec app php artisan bodacc:scan --deep       # 30 jours (long)
docker-compose exec app php artisan bodacc:scan-year 2026 --resume   # → table bodacc_scan (Vendeur + Cessions), cron 21h
docker-compose exec app php artisan bodacc:backfill          # Remplissage historique
# ⚠️ bodacc:scan → companies + bodacc_announcements (Reprise) | bodacc:scan-year → bodacc_scan (Vendeur + Cessions)

# Enrichissement SIRENE de bodacc_scan
docker-compose exec app php artisan bodacc:enrich-sirene --year=2026 --limit=10000 --delay=500
docker-compose exec app php artisan bodacc:enrich-sirene --year=2022 --reset-errors --dry-run  # compte les lignes empoisonnées (429 stockés)
docker-compose exec app php artisan bodacc:enrich-sirene --year=2022 --reset-errors            # les remet en file d'enrichissement

# Enrichissement (gratuit)
docker-compose exec app php artisan enrich:annuaire
docker-compose exec app php artisan enrich:legifrance
docker-compose exec app php artisan enrich:boamp    # Timeline procédures (ProcedureTimelineService, source BODACC local)
docker-compose exec app php artisan enrich:geocode           # Géocodage adresses (API BAN)
docker-compose exec app php artisan enrich:infogreffe        # Enrichissement Infogreffe
docker-compose exec app php artisan bodacc:fix-naf           # Correction codes NAF manquants (4 passes)
docker-compose exec app php artisan bodacc:reenrich-cession-naf --dry-run   # Rattrapage SIRENE des cessions sans code_naf (stock empoisonné 429)
docker-compose exec app php artisan bodacc:reenrich-cession-naf --limit=3000 --delay=4500

# Enrichissement Pappers (payant ~0.10€/appel)
docker-compose exec app php artisan opportunities:enrich --limit=500 --min-score=60 --delay=500 --skip-closed

# Annonces de cession (JAL annonces-legales.fr + Greffes lelegaliste.fr + Transentreprise → table listings)
docker-compose exec app php artisan listings:scrape --source=all --dry-run      # Simulation (toutes sources)
docker-compose exec app php artisan listings:scrape --source=all                # Import complet JAL + Greffe + Transentreprise
docker-compose exec app php artisan listings:scrape --source=jal                # JAL uniquement (annonces-legales.fr)
docker-compose exec app php artisan listings:scrape --source=greffe             # Greffe uniquement (lelegaliste.fr)
docker-compose exec app php artisan listings:scrape --source=transentreprise    # Transentreprise uniquement
docker-compose exec app php artisan listings:resolve-sirens --source=all --dry-run  # Résolution SIREN différée
docker-compose exec app php artisan listings:cleanup --source=all --dry-run     # Vérification 404 URLs actives
docker-compose exec app php artisan listings:geocode --limit=300                # Géocode la commune des annonces (BAN) → lat/lng (markers carte d'accueil)
# ⚠️ CGU Transentreprise : usage strictement personnel et privé

# Marchés publics DECP (data.gouv.fr → public_contracts)
docker-compose exec app php artisan decp:import --dry-run    # Simulation
docker-compose exec app php artisan decp:import              # Import complet (téléchargement auto CSV)
docker-compose exec app php artisan decp:import --file=/path/to/file.csv  # CSV local
docker-compose exec app php artisan decp:import --force      # Écrase les enregistrements existants (uid unique)
# Le CSV est téléchargé depuis data.gouv.fr si --file non spécifié

# Module Cessions
docker-compose exec app php artisan cessions:classify        # Classifie les cessions par famille NAF
docker-compose exec app php artisan bodacc:backfill-fields   # Extrait prix_cession, siren_acheteur, etc. depuis JSON
docker-compose exec app php artisan cessions:warm-analyse    # Réchauffe le cache page AnalyseSectorielle (5 panels, year=0 + 2022..2025) — ~227s le run complet, lecture chaude <11ms (OPT-C1, cron 11:45)
docker-compose exec app php artisan cessions:warm-marche     # Réchauffe les caches pages Synthèse Marché (year=0 + 2022..2025) + Comparaison (mode global + paire récente) hors requête HTTP — Synthèse getCarte ~12s/req + cold ~26s → ~4-80ms warm, Comparaison ~13s/req → ~2ms warm (OPT-C2, calcul+cache controller→repository, cron 11:50)
docker-compose exec app php artisan admin:warm-status        # Réchauffe le cache des stats /admin (getStatus) hors requête HTTP — cold ~9,5s → ~10-39ms warm (OPT-A1, cron toutes les 4 min)
docker-compose exec app php artisan dashboard:warm           # Réchauffe le cache du Dashboard /tableau-de-bord (getDashboardStats + top opps) hors requête HTTP — cold ~1,4s → ~26ms warm (OPT-R1, cron toutes les 30 min)
docker-compose exec app php artisan analytics:warm          # Réchauffe le cache de la page Analytics (bloc agrégé + top opps + timeline 6/12/24) hors requête HTTP — cold ~2,3s → ~3-17ms warm (OPT-R2, cron toutes les 30 min)
docker-compose exec app php artisan vendeur:warm-acquereurs # Réchauffe le cache du jeu de base de la page Acquereurs (Module Vendeur, vues par défaut 2024+2025) hors requête HTTP — cold ~12s/an → ~150-220ms warm (OPT-V4, cache file→database, cron toutes les 30 min)
docker-compose exec app php artisan carte:warm              # Réchauffe le cache de la page d'accueil Carte / (CARTE_OPPORTUNITES + CARTE_VENDEURS agrégats dept×famille, + CARTE_FRESHNESS_REPRISES/VENDEUR dates de fraîcheur) hors requête HTTP — warm ~16ms (Stratégie A, cron toutes les 30 min)

# INPI Open Data — Comptes annuels (source locale, aucun quota API)
docker-compose exec app php artisan inpi:import-comptes --dry-run  # Vérifier avant import
docker-compose exec app php artisan inpi:import-comptes --resume   # Reprendre si interrompu
# Fichiers JSON à placer dans storage/app/inpi_comptes/stock_*.json

# INPI Open Data — Formalités RNE (dirigeants/capital, source locale, aucun quota API)
docker-compose exec app php artisan inpi:import-formalites --dry-run           # Vérifier avant import
docker-compose exec app php artisan inpi:import-formalites --limit=500 --dry-run  # Test sur 500 entrées
docker-compose exec app php artisan inpi:import-formalites                     # Import complet (auto-resume)
docker-compose exec app php artisan inpi:import-formalites --sample=2          # Inspecter la structure JSON
# ZIP (~15 Go) à placer dans storage/app/inpi_formalites/stock_RNE_formalites_*.zip
# ⚠️ Ne JAMAIS extraire le ZIP entier (117 Go décompressé) — la commande gère l'extraction à la volée
# Auto-resume : supprimez storage/app/inpi_formalites_progress.txt pour repartir de zéro
# Après import : relancer bodacc:enrich-sirene --year=XXXX pour couvrir les nouveaux SIRENs

# DataInfogreffe — Chiffres Clés (source locale, gratuit après inscription opendata.datainfogreffe.fr)
docker-compose exec app php artisan datainfogreffe:import-chiffres-cles --dry-run           # Vérifier avant import
docker-compose exec app php artisan datainfogreffe:import-chiffres-cles                     # Import CA/résultat/effectifs → financial_data
docker-compose exec app php artisan datainfogreffe:import-chiffres-cles --update-companies  # + met à jour naf_code + effectifs sur companies
# Fichiers CSV à placer dans storage/app/datainfogreffe/ puis supprimer après import
# Procédure annuelle : télécharger "Chiffres Clés N-1" sur opendata.datainfogreffe.fr chaque début d'année
# Après import : relancer scoring:calculate + valuation:calculate --no-interaction pour recalculer

# Données de développement local (simule les données prod : BODACC 2022-2025, INPI, DataInfogreffe)
docker-compose exec app php artisan db:seed --class=DevDataSeeder
# Crée ~1 200 entrées bodacc_scan (2022-2025) + ~250 companies avec relations complètes
# ⚠️ Guard env intégré — refuse de s'exécuter si APP_ENV n'est pas local ou testing (abort immédiat)

# Scoring & Valorisation
docker-compose exec app php artisan scoring:calculate
docker-compose exec app php artisan scoring:calculate --limit=100 --force
docker-compose exec app php artisan valuation:calculate --no-interaction
docker-compose exec app php artisan scores:recalculate-with-financials  # Après enrichissement Pappers

# Module Vendeur — Scoring probabilité de cession
docker-compose exec app php artisan bodacc:sync-vendeurs --dry-run         # Vérifie les vendeurs manquants dans companies
docker-compose exec app php artisan bodacc:sync-vendeurs                   # Sync bodacc_scan → companies (sans API) + auto-calcul score vendeur (max 500 nouveaux SIRENs/run)
# Acquéreurs : crée les companies manquantes des SIREN de cession (= acheteurs), pour rendre le CA joignable (voir §8.3)
docker-compose exec app php artisan bodacc:sync-vendeurs --type=cession_fonds --months=0 --dry-run
docker-compose exec app php artisan bodacc:sync-vendeurs --type=cession_fonds --months=0
docker-compose exec app php artisan datainfogreffe:import-chiffres-cles     # ⚠️ À relancer APRÈS le sync (mappe SIREN → company_id depuis companies)
docker-compose exec app php artisan vendeur:calculate-scores               # Tous les vendeurs potentiels
docker-compose exec app php artisan vendeur:calculate-scores --limit=500
docker-compose exec app php artisan vendeur:calculate-scores --force       # Recalcul même si score existant
docker-compose exec app php artisan vendeur:rebuild-potentiels             # Reconstruit la table vendeur_potentiels (pages Vendeurs + Analyse — OPT-V1/V2, cron 00h45)
docker-compose exec app php artisan vendeur:rebuild-potentiels --dry-run   # Compte les lignes sans remplacer la table

# Presse M&A — Veille RSS + extraction Claude Haiku 4.5 (→ table ma_news)
docker-compose exec app php artisan ma:watch-rss --dry-run --skip-claude   # Simulation (ni BDD ni Claude)
docker-compose exec app php artisan ma:watch-rss --skip-claude             # Fetch + persist sans appeler Claude
docker-compose exec app php artisan ma:watch-rss --source=latribune --limit=5   # Tester une source + limite
docker-compose exec app php artisan ma:watch-rss --source=all              # Toutes les sources + extraction Claude
# Sources : latribune | google_news_ma | google_news_opa | google_news_pme | maddyness | all (défaut)
# Nécessite ANTHROPIC_API_KEY dans .env
docker-compose exec app php artisan ma:reprocess-enrichment --dry-run      # One-shot : ré-enrichit les articles pré-Phase B (secteur/is_pme/pays_acheteur manquants)
docker-compose exec app php artisan ma:reprocess-enrichment --limit=100    # Exécution réelle (déjà lancé mai 2026 — 66/68 articles couverts)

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
- **Scoring Vendeur** (`vendeur:calculate-scores`) : quotidien à 00h30 — calcule les scores de probabilité de cession (table `vendeur_scores`). Options : `--limit=`, `--force`
- **Table Vendeurs potentiels** (`vendeur:rebuild-potentiels`) : quotidien à 00h45 — reconstruit la table précalculée `vendeur_potentiels` (169 374 lignes) qui alimente les pages **Dashboard + Vendeurs + Analyse**, chaînée **après** le scoring vendeur. INSERT…SELECT server-side + swap atomique + réchauffage caches (Dashboard `vendeur.stats.v5`/`top_10.v3` — OPT-V3, + Vendeurs/Analyse). Pages : Dashboard ~37 s cold → ~25 ms warm ; Vendeurs ~60 s cold → 26–46 ms ; Analyse ~158 s cold → ~2 ms warm. OPT-V1/V2/V3 (OPTIMISATION.md §10/§11/§18)
- **Scoring M&A** (`scoring:calculate`) : quotidien à 00h
- **Valorisation** (`valuation:calculate --only-targets --no-interaction`) : quotidien à 01h
- **Enrichissement SIRENE BODACC 2025** (`bodacc:enrich-sirene --year=2025`) : quotidien à 02h
- **Enrichissement SIRENE BODACC 2024** (`bodacc:enrich-sirene --year=2024`) : quotidien à 03h
- **Enrichissement SIRENE BODACC 2023** (`bodacc:enrich-sirene --year=2023 --limit=10000 --delay=500`) : **quotidien à 15h** (ajouté août 2026) — rattrapage du stock dépoisonné par `--reset-errors` (240 477 lignes). Voir §8.1
- **Enrichissement SIRENE BODACC 2022** (`bodacc:enrich-sirene --year=2022 --limit=10000 --delay=500`) : **quotidien à 17h** (ajouté août 2026) — idem (239 599 lignes). Les deux années couvertes en ~44 jours
- **Géocodage adresses** (`enrich:geocode --limit=500`) : quotidien à 04h
- **Enrichissement INPI bodacc_scan** (`bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600`) : quotidien à 05h — quota 10k appels/jour = 5k SIRENs max. Durée ~4h35 (pauses anti-blocage IP INPI toutes les 200 requêtes)
- **Enrichissement INPI companies** (`companies:enrich-inpi`) : désactivé (commenté dans `bootstrap/app.php`) — quota basculé sur Module Cessions
- **Correction NAF manquants** (`bodacc:fix-naf --api-limit=5000`) : quotidien à 06h — passes SQL A/B/C (instantanées) + passe D API Annuaire (300ms/req, ~25 min). ~5 000 SIRENs/jour. 480k sans NAF au départ (mai 2026) → stock couvert en ~96 jours
- **Rattrapage NAF cessions** (`bodacc:reenrich-cession-naf --limit=3000 --delay=4500`) : quotidien à **16h** (fenêtre libre, hors crons SIRENE 02h/03h) — re-enrichit via SIRENE les annonces `cession_fonds` restées sans `code_naf` (stock empoisonné par l'ancien bug 429 d'`enrichWithSirene`, corrigé juin 2026). Auto-borné (reset `enriched_at` + enrich par SIREN → pas d'exposition de masse aux crons de nuit). `delay=4500` = 2 appels INSEE/SIREN sous la limite 30 req/min. ~3 000 SIREN/run (~3,75h), stock ~62k vidé en ~21 nuits. Sans ce rattrapage, ces cessions restaient en famille « Autres / Non classé » sur l'Analyse Sectorielle
- **Presse M&A** (`ma:watch-rss`) : quotidien à 06h30 — La Tribune + Google News M&A + Google News OPA + Google News PME + Maddyness → table `ma_news`. Extraction entités via Claude Haiku 4.5 (batch 10, ~0.001€/article, max_tokens 1300 — +3 champs Phase B : secteur/is_pme/pays_acheteur). ~150 articles/jour estimé (5 sources), résolution SIREN auto. ~2€/mois. Nécessite `ANTHROPIC_API_KEY`.
- **Annonces de cession** (`listings:scrape --source=all`) : quotidien à 07h00 — JAL annonces-legales.fr + Greffes lelegaliste.fr + Transentreprise RSS → table `listings`. JAL : SIREN direct ~81% (100 annonces). Greffe : SIREN direct ~97% (149 annonces — mai 2026). Transentreprise : 0% SIREN (titre RSS = secteur, pas nom). ⚠️ CGU Transentreprise : usage personnel uniquement
- **Résolution SIREN listings** (`listings:resolve-sirens --source=all`) : quotidien à 08h00 — traite les listings sans SIREN via Annuaire Entreprises (300ms/appel, max 200/run) + **recalcul automatique du score vendeur** pour les SIRENs nouvellement résolus (critère `ListingDetectedCriterion` +20 pts)
- **Géocodage annonces** (`listings:geocode --limit=300`) : quotidien à **08h30** (après la résolution SIREN de 08h00) — géocode la commune des annonces via la BAN → `latitude`/`longitude` sur `listings` (markers individuels de la carte d'accueil au zoom ≥ 8 ; coords précises sinon fallback préfecture côté front). 300 ms/appel, max 300/run. ⚠️ Tape data.gouv (BAN) — surveiller le ban IP
- **Cleanup listings** (`listings:cleanup --source=all`) : hebdomadaire dimanche à 09h00 — vérification HTTP 404 des URLs actives → marquage inactif
- **Import marchés publics DECP** (`decp:import --force`) : lundi à 07h30 — téléchargement CSV data.gouv.fr + upsert `public_contracts` (uid unique). Alimente le bonus valorisation (+5% à +30% selon montant contrats actifs)
- **Scan BODACC** (`bodacc:scan`) : quotidien à 11h — alimente `companies` + `bodacc_announcements` (**Module Reprise**)
- **Scan BODACC année courante** (`bodacc:scan-year <année> --resume`) : **quotidien à 21h** (ajouté août 2026) — alimente `bodacc_scan` (**Modules Vendeur + Cessions**). ⚠️ Table **différente** de `bodacc:scan` : faute de cron, `bodacc_scan` était figée au 31/12/2025 (2026 jamais scannée), gelant la couche Vendeurs de la carte et tout le Module Cessions. L'année est résolue par `date('Y')` au boot du scheduler (bascule automatique au 1er janvier). `--resume` reprend sur les checkpoints `bodacc_scan_jobs`
- **Enrichissement SIRENE année courante** (`bodacc:enrich-sirene --year=<année> --limit=10000 --delay=500`) : **quotidien à 23h30** (ajouté août 2026) — donne NAF/effectifs/date de création aux lignes fraîchement scannées, avant le scoring vendeur (00h30) et le rebuild (00h45)
- **Réchauffage cache Analyse Sectorielle** (`cessions:warm-analyse`) : quotidien à 11h45 — recalcule hors requête HTTP les **5 panels** de la page AnalyseSectorielle (Module Cessions) pour `year=0` + `2022..2025`. Run complet ~227 s (year=0 ~74 s), lecture chaude **< 11 ms**. TTL cache 26 h. Cache `analyse_sectorielle` **v8** (août 2026). OPT-C1 (OPTIMISATION.md §14)
- **Réchauffage cache Synthèse Marché + Comparaison** (`cessions:warm-marche`) : quotidien à 11h50 (après `cessions:warm-analyse` 11:45, `bodacc:scan` 11:00, `valuation` 01:00) — recalcule hors requête HTTP les caches des pages **Synthèse Marché** (`getSyntheseData` : stats + carte + acquéreurs, `year=0` + `2022..2025`) et **Comparaison** (`getComparaisonAllYearsData` vue globale + `getComparaisonPairData` paire des 2 années récentes). Calcul + `Cache::remember` déplacés des contrôleurs vers `CessionsRepository` (PATTERNS.md §1/§2). `getCarte` (non caché, ~12 s/req year=0) enveloppé dans `getSyntheseCarte`. TTL caches 26 h (`CessionsRepository::MARCHE_CACHE_TTL`). Synthèse cold ~26 s → ~4–80 ms warm ; Comparaison ~13 s/req → ~2 ms warm. OPT-C2 (OPTIMISATION.md §20)
- **Réchauffage cache /admin** (`admin:warm-status`) : **toutes les 4 min** — recalcule hors requête HTTP les agrégats de la page `/admin` (`AdminStatusService::getStatus`) et réécrit le cache `admin.status.aggregates` (TTL 600 s ≥ 2× l'intervalle). Cold ~9,5 s → ~10–39 ms warm. OPT-A1 (OPTIMISATION.md §15)
- **Réchauffage cache Dashboard** (`dashboard:warm`) : **toutes les 30 min** — recalcule hors requête HTTP les agrégats du Dashboard `/tableau-de-bord` (`CompanyRepository::getDashboardStats` + `getDashboardTopOpportunities`) et réécrit les caches `dashboard.stats` + `dashboard.top_opportunities_v2` (TTL 90 min ≥ 3× l'intervalle). Cold ~1,4 s → ~26 ms warm. OPT-R1 (OPTIMISATION.md §16)
- **Réchauffage cache Analytics** (`analytics:warm`) : **toutes les 30 min** — recalcule hors requête HTTP le bloc agrégé de la page `/analytics` (`AnalyticsRepository::getAnalyticsIndexData` + `getTopOpportunitiesData` + les 3 vues `getTimelineData` 6/12/24) et réécrit les caches `analytics.index` + `analytics.top_opportunities_v2` + `analytics.timeline.v1.{months}` (TTL 90 min ≥ 3× l'intervalle). S'appuie sur l'index `bodacc_announcements.date` (migration `2026_06_01_000004`) qui rend `getTimelineData` index-only (780 ms → 47 ms). Cold ~2,3 s → ~3–17 ms warm. OPT-R2 (OPTIMISATION.md §17)
- **Réchauffage cache Acquereurs Module Vendeur** (`vendeur:warm-acquereurs`) : **toutes les 30 min** — recalcule hors requête HTTP le jeu de base agrégé de la page Acquereurs (`VendeurRepository::warmAcquereurs()` — vues par défaut `famille=''` pour 2024 + 2025) et réécrit le cache `vendeur.acquereurs_all_v3_*` (TTL 90 min ≥ 3× l'intervalle, `VendeurRepository::ACQUEREURS_TTL`). Cache migré du driver `file` → `database` (blob 9,57 Mo < MEDIUMTEXT 16 Mo) → store partagé scheduler↔web, élimine le piège permissions `root`/`www-data` (§9 Infra). Cold ~12 s/an (scan JSON `bodacc_raw` ~44k `cession_fonds` + `json_decode` PHP, non-indexable) → ~150–220 ms warm. OPT-V4 (OPTIMISATION.md §19)
- **Réchauffage cache Carte d'accueil** (`carte:warm`) : **toutes les 30 min** — recalcule hors requête HTTP les agrégats dept×famille de la page d'accueil `/` (`AnalyticsRepository::getCarteOpportunites()` + `VendeurRepository::getVendeursByDeptFamille()`) **et les dates de fraîcheur par couche** (`getCarteOpportunitesMaxDate()` + `getCarteMaxDates()`, août 2026), puis réécrit les caches `carte.opportunites_dept_famille.v3` + `carte.vendeurs_dept_famille.v2` + `carte.freshness_reprises.v1` + `carte.freshness_vendeur.v1` (TTL `CacheKeys::CARTE_TTL` 90 min ≥ 3× l'intervalle). Chargement warm de la page ~16 ms. Stratégie A (réchauffage de cache)
- **Enrichissement Annuaire** (`enrich:annuaire`) : quotidien à 12h
- **Récupération reprises non localisées** (`enrich:annuaire --missing-address --targets-only`) : hebdomadaire dimanche 23h — retente l'Annuaire pour les `is_target` sans adresse (donc sans code postal → absentes de la carte d'accueil). Sous le garde `SCHEDULE_ENABLE_ANNUAIRE_TASKS`. Hebdo (pas quotidien) pour ne pas re-taper chaque jour les SIREN définitivement sans adresse publique. `enrich:geocode` (04h) + `carte:warm` (30 min) propagent ensuite lat/lng + cache
- **Timeline procédures** (`enrich:boamp`) : quotidien à 13h
- **Raisons de difficulté** (`enrich:legifrance`) : quotidien à 14h — lecture locale `bodacc_announcements`, aucun appel API
- **Purge soft-deletes** : mensuel le 1er du mois à 03h30 (`companies:purge --days=90`)
- **Purge logs enrichissement** : hebdomadaire dimanche à 04h30 (`logs:purge --days=30 --execute`)
- **Récap crons (monitoring)** (`monitor:cron-digest`) : quotidien à 20h — envoie un récap ntfy de l'état des crons (réussis ✅ / échoués 🔴 / non exécutés ⚠️). Lit la table `cron_runs` alimentée par le listener `RecordCronRun`. No-op si `NTFY_TOPIC` non défini

---

## 8. État Actuel (mesuré en base le 12 août 2026 — snapshot du 8 juin 2026)

> ⚠️ **Les chiffres ci-dessous sont issus de requêtes SQL directes**, pas d'une estimation.
> Les valeurs précédentes (47 119 `is_target`, 184 583 vendeurs, 482 enrichissements Pappers) étaient
> périmées ou jamais vérifiées — voir « Écarts corrigés » plus bas. **Re-mesurer avant de citer.**

| Métrique | Valeur |
|----------|--------|
| **Module Reprise** — Entreprises en procédure judiciaire | **35 254** (`is_target=true`, soft-deletes inclus) |
| **Module Vendeur** — Entreprises avec signaux pré-cession | **177 849** scores (`vendeur_scores`) / **152 555** lignes précalculées (`vendeur_potentiels` — remesuré au rebuild du 13/08/2026 ; la table est reconstruite chaque nuit sur une fenêtre glissante de 24 mois, le total varie donc dans le temps) |
| Scores M&A calculés | **35 049** (99,4 % des `is_target`) |
| Valorisations | **23 795** (67,9 % des scorées) |
| Annonces BODACC (`bodacc_scan`) | **1 120 215** |
| Entreprises (`companies`) | **374 058** (dont 144 062 acquéreurs de fonds créés le 12/08/2026 — voir §8.3) |
| Données financières (`financial_data`) | **90 780 sociétés** (24,3 % de `companies`) · 333 663 lignes — INPI + DataInfogreffe · **0 ligne Pappers** |
| Dirigeants (`company_officers`) | 409 077 |
| Marchés publics (`public_contracts`) | 12 890 |
| **Annonces légales** (`listings`) | 333 (149 Greffe + 100 JAL + 84 Transentreprise) / 226 SIREN résolus (Greffe 145 + JAL 81 ; Transentreprise 0) |
| **Presse M&A** (`ma_news`) | **145 articles**, 53 SIREN résolus |
| Familles NAF | **19** (vérifié dans `config/naf.php` — 5 ajoutées juin/août 2026 : Services aux entreprises, Enseignement & Formation, Arts/Sport/Loisirs, Agriculture & Sylviculture, Énergie & Environnement, pour réduire le « Non classé ») |
| Formalités INPI | Import stock RNE effectué (avr 2026) : date_naissance_dirigeant + capital → bodacc_scan + companies + company_officers |

**Taux de valorisation (67,9 %) expliqué :** la méthode « multiples effectifs » est la seule toujours
disponible. Les méthodes CA et patrimoniale exigent des données financières rattachées à `companies` —
voir le trou de jointure ci-dessous.

### 8.1 ⚠️ Couverture d'enrichissement par année — piège majeur

`bodacc_scan` n'est **pas homogène dans le temps**. Le backfill historique 2022-2023 n'a jamais reçu
l'enrichissement SIRENE, contrairement à 2024-2025 :

| Année | NAF | Effectifs | Date création | Capital |
|-------|-----|-----------|---------------|---------|
| 2025 | **100 %** | 93,5 % | 100 % | 93,5 % |
| 2024 | **100 %** | 100 % | 100 % | 92,9 % |
| 2023 | **16,6 %** | 14,9 % | 14,9 % | 93,2 % |
| 2022 | **16,6 %** | 14,9 % | 14,9 % | 92,9 % |

> **Conséquence : toute analyse pluriannuelle par secteur, effectif ou âge d'entreprise est invalide
> tant que le rattrapage n'est pas terminé** — l'effondrement apparent de 2024 vers 2023 est un
> artefact d'enrichissement, pas un phénomène de marché.

**Cause racine identifiée le 12/08/2026 — ce n'était pas un retard, c'était un bug.** L'enrichissement
avait bien tourné, mais l'API répondait **429** et `BodaccScanService::enrichWithSirene()` écrivait le
payload d'erreur dans `sirene_raw` **en posant `enriched_at` quand même** → les SIREN étaient marqués
« faits » et n'étaient plus jamais retentés (100 % d'`enriched_at` pour 16,6 % de NAF).

| Année | Lignes | Réponses d'erreur stockées |
|-------|--------|----------------------------|
| 2022 | 281 149 | **239 599 (85,2 %)** |
| 2023 | 282 612 | **240 477 (85,1 %)** |
| 2024 / 2025 | — | 0 |

**Correctif appliqué :**
1. Garde-fou dans `BodaccScanService::enrichWithSirene()` — sortie avant tout write si
   `$rawResponse->failed()` ou si `uniteLegale` est absent (empêche d'en recréer)
2. `bodacc:enrich-sirene --year=2022|2023 --reset-errors` → **480 076 lignes** remises en file
   (**433 672 SIREN** à rejouer)
3. Crons quotidiens `--year=2023` (15:00) et `--year=2022` (17:00), 10 000 SIREN/jour
   → **rattrapage complet en ~44 jours**, sans intervention

### 8.2 Périmètre cessions (`type_annonce='cession_fonds'`, hors rectificatif/annulation)

| Métrique | 2025 | 2022-2025 |
|----------|------|-----------|
| Cessions | 43 972 | **175 854** (155 446 SIREN distincts) |
| Prix de cession renseigné | 72,7 % | 75,4 % — **médiane 105 000 €**, moyenne 309 770 € |
| SIREN acheteur identifié | 96,7 % | 96,4 % |
| Âge du dirigeant **repreneur** disponible | 84,7 % | **85,9 %** |
| Cessions **amiables** | 99,1 % | 99,2 % (seulement 1 373 judiciaires sur 4 ans) |

Concentration sectorielle 2025 : restauration (NAF 56) 26 %, commerce de détail (NAF 47) 18 % — ce
périmètre **n'est pas représentatif de la PME française** et ne couvre que les **fonds de commerce**
(les cessions de parts et d'actions sont absentes du BODACC).

> ⚠️ Le dirigeant rattaché à une cession est celui de la société **acquéreuse** (cf. §8.3) : ces
> 85,9 % décrivent les **repreneurs**, pas les vendeurs. Deux conséquences comptées à part :
> le panneau « Âge de l'entreprise au moment de la cession » a été **supprimé** (il mesurait l'âge
> de la société acheteuse, souvent créée pour l'opération → artefact), et le panneau d'âge des
> dirigeants est intitulé « **Profil d'âge des repreneurs** ».
>
> ⚠️ **Périmètre « marché » (page Analyse Sectorielle uniquement)** : depuis juin 2026,
> `CessionsRepository::applyMarketScope()` déduplique les annonces republiées et exclut les
> apports/attributions → **2025 : 41 754** au lieu de 43 972 (−5,0 %). Les pages **Synthèse Marché**
> et **Comparaison** conservent l'ancien périmètre : les totaux d'une même année **diffèrent entre
> ces pages**. Écart connu et assumé — à trancher si les deux vues doivent converger.

### 8.3 ✅ Trou de jointure SIREN de cession ↔ `companies` — corrigé le 12/08/2026

> ⚠️ **Le SIREN d'une annonce de cession est celui de l'ACHETEUR, jamais du vendeur.** Mesuré :
> `siren = siren_acheteur` sur **171 360 / 171 360 annonces (100 %)**. Le BODACC publie l'annonce
> au nom de l'acquéreur ; le cédant n'apparaît que dans le texte libre (`origineFonds`) et n'est
> **pas exploitable de façon structurée**. Conséquence : **le « profil des dirigeants vendeurs »
> n'est PAS disponible** — tout indicateur bâti sur ce SIREN décrit les **repreneurs**
> (c'est pourquoi le panneau d'âge s'intitule « Profil d'âge des repreneurs »).

**Diagnostic initial** : seuls 11 612 des 155 446 SIREN d'acquéreurs (7,5 %) existaient dans `companies`.
Comme `financial_data` est rattachée à `companies` via `company_id`, le CA n'était disponible que sur
**528 cessions (0,3 %)** — alors que la donnée existait déjà en base. Problème de **rattachement**,
pas de volume.

**Correction appliquée**, sans aucun achat de données :

1. `bodacc:sync-vendeurs --type=cession_fonds --months=0` → **144 062 companies créées**
   (`health_status='unknown'`, `source='bodacc_sync_cession'` — passe identifiable et réversible)
2. `datainfogreffe:import-chiffres-cles` relancé → **663 359 exercices importés** (les CSV
   `storage/app/datainfogreffe/` étaient toujours sur le disque)

| Métrique | Avant | Après |
|----------|-------|-------|
| `companies` | 229 996 | **374 058** |
| Sociétés avec financiers | 13 987 (6,1 %) | **90 780 (24,3 %)** |
| **Acquéreurs avec CA** | **528 (0,3 %)** | **33 581 (21,6 %)** |

> ⚠️ **L'ordre est obligatoire** : `datainfogreffe:import-chiffres-cles` construit sa table de
> correspondance SIREN → `company_id` **depuis `companies`** et ignore les SIREN absents. Importer
> avant de créer les lignes `companies` ne ramène rien.
>
> Le rendement réel (21,6 %) est inférieur à l'estimation par échantillon (51 %) : la présence d'un
> SIREN dans le CSV ne garantit pas un CA exploitable (valeurs « Confidentiel », millésimes vides).

### 8.4 Écarts corrigés le 12 août 2026

| Indicateur | Doc précédente | Mesuré en base |
|------------|----------------|----------------|
| `is_target` | 47 119 | **35 254** (−25 %) |
| Module Vendeur | 184 583 | **177 849** scores (le 184 583 n'est pas reproductible) |
| Sociétés avec financiers | 482 (1,3 %) | **13 987 (6,1 %)** |
| Enrichissements Pappers | 482 | **0** — `financial_data` ne contient que INPI + DataInfogreffe |
| Couverture âge dirigeant | 24 % (`companies`) | **85,9 %** sur le périmètre cessions |

---

## 9. Dette Technique Ouverte

> Items non encore résolus. Historique des dettes résolues → `git log`

### Sécurité — Critique / Haute priorité
- **Credentials DB hardcodés** dans `docker-compose.yml` (`root`/`root`) — à déplacer en `.env`
- **Pas de vérification d'autorisation** dans `CompanyEnrichmentController::show()` — n'importe quelle session peut lire les détails d'enrichissement

### Logique Métier
- **`CompanyQualifier`** ne garantit pas l'ordre chronologique des annonces lors du calcul de priorité (procédure plus récente doit gagner)

### Infra
- **`memory_limit` PHP non appliqué en prod** — `docker/php/uploads.ini` (qui fixe `memory_limit = 512M`) n'est monté **qu'en local** via un volume dans `docker-compose.yml`. La prod ne le charge **ni** par `docker-compose.prod.yml` **ni** par `Dockerfile.prod` → php-fpm prod tourne au défaut `128M`. Conséquence observée (1er juin 2026) : la page **Module Vendeur > Vendeurs** (`getVendeursPotentiels()` charge ~378M) renvoyait un **500** (fatal mémoire). Hotfix appliqué à chaud (drop-in `conf.d/zz-memory.ini` + restart) ; correctif durable = copier `docker/php/uploads.ini` dans `conf.d` au build du `Dockerfile.prod`.
- **Cron en `root` vs web en `www-data`** — le conteneur `scheduler` exécute Artisan en `root` et crée `storage/logs/laravel.log` + des dossiers de cache fichier en `root:root` non-inscriptibles par le web (`www-data`). Symptôme : log web figé (les erreurs HTTP ne s'écrivent plus) et 500 silencieux si le cache fichier tombe sur un dossier root. Correctif durable = faire tourner le `scheduler` en `www-data`.

### Code Quality
- **TODO non résolus** dans `CompanyEnrichmentController` (lignes `court_name`, `case_number` → null)
- **Trois idiomes de filtre coexistent côté front** — `react-select`, `<select>` natif (11 fichiers), `ui/select` Shadcn (1 fichier) : même contrôle, trois rendus et trois comportements clavier. Converger vers un composant commun (cf. skill `front`)

---

## 10. Ce Qui Reste à Faire

> Historique des features réalisées → `git log`

### Court terme
- [ ] **Watchlist/Favoris** — table `companies_watchlist` + bouton par entreprise (skeleton dans OpportunitiesController déjà présent)
- [ ] **Enrichissement Pappers** des top 500 opportunités (~50€, budget dispo)
- [ ] **Filtres financiers** sur page Opportunités (CA, profitabilité — données Pappers)

### Moyen terme
- [ ] **Export PDF** fiche entreprise
- [ ] **Alertes email** sur nouvelles opportunités correspondant à des critères
- [ ] **Tests automatisés** — PHPUnit pour ValuationCalculator + OpportunityScorer, Jest pour composants React *(partiellement amorcé : `InpiEnrichmentServiceTest.php` créé avr 2026)*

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
| INPI (API) | Capital social, dirigeant, forme juridique, bilans PDF — `companies:enrich-inpi` (table companies) + `bodacc:enrich-inpi` (table bodacc_scan) | Gratuit | ✅ Production |
| INPI Open Data — Comptes annuels (stock RNE) | Données comptables en masse — fichiers JSON locaux `stock_*.json` importés via `inpi:import-comptes` → `financial_data`. Codes liasse fiscale : CA=EE / Résultat=HN / Total actif=DL / Capitaux=DI | Gratuit | ✅ Disponible |
| INPI Open Data — Formalités RNE | Dirigeants + capital en masse — ZIP `stock_RNE_formalites_*.zip` (~15 Go) importé via `inpi:import-formalites` → `bodacc_scan` (nom_dirigeant, date_naissance_dirigeant, capital_social…) + `companies` + `company_officers`. Technique : `proc_open` + `timeout unzip -p` avec stdin `/dev/null` (`ZipArchive::getFromIndex()` bloque sur certaines entrées). Auto-resume via progress file. | Gratuit | ✅ Importé (avr 2026) |
| Pappers | Financiers + dirigeants (`.env: PAPPERS_API_KEY`) | 0.10€/appel | ❌ **Jamais activé** — 0 ligne `source='pappers'` dans `financial_data` (mesuré 12/08/2026). Le pipeline existe (`opportunities:enrich`), les financiers actuels viennent d'INPI + DataInfogreffe |
| DECP (data.gouv.fr) | Marchés publics actifs — `decp:import` → table `public_contracts`. Alimente le bonus valorisation (+5% à +30% selon montant contrats actifs) | Gratuit | ✅ Production |
| Anthropic (Claude Haiku 4.5) | Extraction entités M&A depuis articles de presse — `ma:watch-rss` → table `ma_news`. Batch 10 articles, ~1 500 tokens/batch. Clé `.env: ANTHROPIC_API_KEY` | ~0.001€/article (~1.50€/mois) | ✅ Production |
| Google News RSS | Agrégateur presse française gratuit (Les Échos, Le Figaro, L'Informé…) — 2 flux : M&A général + OPA/Bourse. Aucune clé API requise. | Gratuit | ✅ Production |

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
ANTHROPIC_API_KEY=       # Clé Anthropic (claude Haiku 4.5 — extraction entités Presse M&A, ~1.50€/mois)

# Monitoring crons (notification push gratuite via ntfy) — optionnel
NTFY_URL=https://ntfy.sh # Serveur ntfy (public ou auto-hébergé). Défaut : https://ntfy.sh
NTFY_TOPIC=              # Topic ntfy destinataire du récap monitor:cron-digest. Vide = aucune notif (no-op)

# Optionnel — dev/staging uniquement (ne pas activer en prod)
# MA_NEWS_DISABLE_SSL_VERIFY=true  # Désactive la vérification SSL pour les flux RSS (ex: certificat auto-signé en local)
```
> ⚠️ En prod, `NTFY_URL` + `NTFY_TOPIC` doivent aussi être déclarées dans `docker-compose.prod.yml` (`environment:` des services `app` **et** `scheduler`) — déjà fait.

> Dernière mise à jour : 2026-08-14 (v9) — **Carte d'accueil : âge du dirigeant — filtre + colonne.**
> Demande initiale : afficher l'âge du dirigeant dans le tableau « quand c'est pertinent », en le
> rapprochant des statistiques d'âge du Module Cessions.
> ⚠️ **La prémisse était fausse et il fallait le dire avant de coder.** Le panneau d'âge du Module
> Cessions mesure les **REPRENEURS**, pas les cédants : le SIREN d'une annonce `cession_fonds` est
> celui de l'acquéreur (§8.3, 100 % des lignes). Mesuré : **41 ans de moyenne en restauration**, 43 en
> commerce de détail — l'âge auquel on **achète** un fonds. Un badge « en âge de vendre » calé
> là-dessus aurait inversé le signal. Le bon repère existait déjà dans le code : `AgeDirigeantCriterion`
> — **zone de cession 60-70 ans**, et **critère le plus lourd du score vendeur (30 points sur 100**,
> devant l'intensité des signaux à 25). L'intuition de départ était donc juste, sa justification non.
> **Ce qui manquait vraiment n'était pas l'affichage mais le filtre.** Afficher l'âge sur les vendeurs
> n'apporte rien (il est déjà là, et déjà compté dans « Prob. cession ») ; pouvoir demander « la
> restauration en Gironde, dirigeant de 60 à 70 ans » produit une **liste de prospection**. Le filtre
> existait dans le Module Vendeur, il n'avait jamais été remonté sur l'accueil.
> **Livré** : 5ᵉ filtre « Âge du dirigeant » (5 tranches) appliqué au tableau, aux compteurs de
> catégorie **et au drill-down** ; colonne « Dirigeant » ajoutée aux **reprises** ; badge de zone sur
> les **vendeurs seulement**.
> ⚠️ **Pas de badge sur les reprises, volontairement** : l'entreprise est en procédure judiciaire, la
> vente est déjà déclenchée — l'âge y renseigne sur l'interlocuteur, il ne prédit plus rien
> (`OpportunityScorer` n'a d'ailleurs aucun critère d'âge). Le colorer vendrait un signal que la
> plateforme ne calcule pas.
> ⚠️ **Aucun enrichissement, aucun appel API, coût nul** : les dates de naissance sont en base depuis
> l'import INPI RNE (avr 2026) et couvrent **89 % des reprises** (31 404/35 253) — le tableau ne les
> lisait simplement pas. Couverture vendeurs 72 %, annonces 0,6 % (couche **exclue** dès que le filtre
> est actif, même règle que secteur/NAF/effectifs). ⚠️ **Deux fois mieux couvert que l'effectif**
> (45 % / 29 %), dont le filtre est en ligne depuis la veille — c'est ce qui a tranché la question
> « la couverture est-elle suffisante ? ».
> **Nouveau `App\Support\AgeDirigeant`** : source unique des seuils (55/60/70), de la plausibilité
> (18-110) et de la conversion tranche → fenêtre de dates de naissance. `AgeDirigeantCriterion`
> consomme les constantes (barème inchangé) ; miroir front `getAgeZone()` dans `lib/utils`, qui
> **supprime 2 copies** de la règle « ≥ 55 = orange » dans le Module Vendeur.
> **Perf** : migration d'index couvrant `(company_id, birth_date, is_active)` → **313 ms → 116 ms**,
> `EXPLAIN` en `Using index` (`PATTERNS.md` §6 Technique 5 — le filtre porte sur une **fenêtre de
> dates**, jamais sur `YEAR(CURDATE()) - YEAR(birth_date)`, qui annulerait l'index). La colonne coûte
> **une requête par page** (`attachDirigeants`) : 4 ms à 15 lignes, 12 ms à 100.
> ⚠️ **Piège réglé** : le filtre retient « au moins un dirigeant dans la tranche » (`EXISTS`), or 1,4 %
> des reprises ont plusieurs dirigeants datés — la colonne pouvait donc afficher un âge **hors de la
> tranche filtrée**. L'affichage retient désormais celui qui tombe dans la tranche, à défaut le plus
> âgé. L'alternative (filtrer sur `MIN(birth_date)`) a été mesurée : **937 ms contre 116 ms pour
> 6 lignes d'écart sur 5 195** → écartée. Effet de bord connu : la somme des 5 tranches vaut 31 450
> pour 31 394 reprises datées (56 comptées deux fois) — sans impact UI, la tranche étant unique.
> Vérifié : 12 combinaisons tri × filtre sur 6 pages **sans doublon**, totaux fusionnés = somme des
> couches, 0 ligne hors tranche affichée, `php -l` + `tsc` + build Vite + Prettier OK (ESLint : 8
> erreurs, **toutes préexistantes**, vérifiées contre HEAD). Une migration, aucune nouvelle table,
> aucune clé de cache touchée.
> **Revue du diff — 3 correctifs, dont un défaut réel introduit par ce chantier.**
> ⚠️ **`attachDirigeants()` écrasait l'âge de 814 vendeurs.** La garde `($r['age'] ?? null) === null`
> ne distingue pas « clé absente » de « clé présente à null » — or la couche Vendeurs pose toujours
> la clé. Ces 814 lignes (âge inconnu dans `vendeur_potentiels`, mais dirigeant daté atteignable via
> `company_officers`) recevaient donc un âge issu d'une **source autre** que celle du score et du
> filtre. Vérifié sur le SIREN 844082917 : la ligne affichait **« 55 ans » + badge « Approche de la
> zone de cession »** pour une entreprise dont `AgeDirigeantCriterion` renvoie **0/30, « Âge dirigeant
> inconnu »** — le badge contredisait le score de la même ligne — et filtrer sur 55-59 la faisait
> disparaître. Même famille que le défaut corrigé côté reprises. Extrait dans **`layerKnowsAge()`**
> (`array_key_exists`), avec le contrat écrit : *une couche qui connaît l'âge pose la clé, même à null*.
> (2) Une date de naissance aberrante (1900, 2023) ne fait plus perdre le **nom** du dirigeant —
> 10 reprises affichaient « — » alors que le nom est connu. (3) Nouveau **`App\Support\RoleDirigeant`** :
> la table code INPI → libellé sort d'`InpiEnrichmentService`, dont le constructeur monte un connecteur
> Saloon vers l'API INPI. ⚠️ Motif **couplage, pas perf** — mesuré à **0,004 ms** par instanciation,
> l'argument performance ne tenait pas. `mapRoleCode()` subsiste et délègue (contrat « jamais null »
> préservé pour `parseCompanyData()`).
> Re-vérifié : 6 combinaisons tri × filtre sur 5 pages **sans doublon**, `php -l` + `tsc` OK.
> ⚠️ **Chiffres de perf à relire avec précaution** : les mesures de ce chantier (313 → 116 ms sur le
> filtre) ont été prises machine au repos. Sous charge (load average 5, mes propres builds), la même
> requête monte à 4,14 s sans index / 1,11 s avec — **le rapport ~3× tient, les valeurs absolues non**.
>
> ✅ **Dette traitée dans la foulée** (même jour) : nouveau **`components/common/FilterSelect.tsx`**
> (`FilterSelect` + `FilterMultiSelect`) — `react-select` n'est plus importé **que là** (contre 3
> fichiers), les 3 objets de style sont supprimés (dont un recréé à chaque rendu), et le bundle n'en
> (3) et `FiltersPanel` (1). ⚠️ Reste ouvert : **11 fichiers** utilisent encore un `<select>` natif et
> **1 seul** le `ui/select` de Shadcn — hors périmètre, ces champs n'ont besoin ni de recherche ni de
> multi-sélection.
>
> 2026-08-14 (v8) — **Revue du diff : 3 correctifs de cohérence.**
> Aucune régression fonctionnelle trouvée (totaux, tris et pagination justes, vérifiés à l'exécution) —
> les trois points sont des **incohérences internes** entre morceaux du même chantier.
> **(1) La règle d'exclusion des annonces était écrite deux fois** — dans `buildTableData()` (retrait de
> la couche) et dans `layerCounts()` (compteur à 0) — et les deux copies avaient **divergé** : le filtre
> effectifs manquait côté compteurs, si bien que la case « Annonces » annonçait **488 résultats sur une
> catégorie déjà retirée de la liste**. Extraite dans **`excludesAnnonces()`**, source unique appelée par
> les deux. Vérifié : compteur à 0 sur les 4 filtres qui excluent, 488 quand la couche est bien listée.
> **(2) Le drill-down d'un cercle Vendeurs ignorait le filtre par code NAF** (`naf` n'était envoyé qu'aux
> reprises, reste de l'époque où le filtre ne s'appliquait qu'à elles) : le popup montrait **20 701**
> lignes là où le tableau en comptait **805** pour le même département. Aligné sur le tableau.
> **(3)** Alignement des `=>` rétabli dans `vendeursTable()`.
> `php -l` + `tsc` + build Vite + Prettier OK ; 1 erreur ESLint sur `Carte.tsx`, **préexistante**
> (`Date.now` en rendu, hors chantier). Aucune migration, aucune clé de cache touchée (le `tableData`
> n'est pas caché).
>
> 2026-08-14 (v7) — **Carte d'accueil : filtre Effectifs + libellés en gras.**
> 4ᵉ filtre dans la barre héro — 6 tranches (1-9 / 10-19 / 20-49 / 50-99 / 100-249 / 250+), envoyées
> en `eff_min`/`eff_max`. Appliqué au tableau, aux compteurs de catégorie **et au drill-down**.
> ⚠️ **`effectifs = 0` ne veut pas dire « aucun salarié » mais « non renseigné »** — 19 351 reprises
> (55 %) et 71 % des vendeurs. Toutes les tranches partent donc de 1, et `VendeurRepository` reçoit
> une garde `> 0` sur le filtre par maximum. Couverture mesurée avant de coder : **reprises 45,1 %,
> vendeurs 29,0 %, annonces 4,2 %** → les annonces sont **exclues** dès que le filtre est actif (même
> règle que secteur/NAF : jamais de mélange entre lignes filtrées et non filtrées), et une mention
> prévient que filtrer sur l'effectif écarte les entreprises dont il est inconnu. Comme les codes NAF,
> il **ne filtre pas les cercles** de la carte (agrégats par département × famille, sans dimension
> effectifs). Backend : `CompanyRepository` supportait déjà `effectifs_min`/`max` ; ajoutés à
> `VendeurRepository` ; helper `positiveIntOrNull()` (non numérique / `0` / négatif → pas de borne,
> et non « borne à 0 » qui ne renverrait plus rien).
> Vérifié : la somme des 6 tranches vaut **exactement 15 902** = les reprises à effectif connu (ni
> trou ni recouvrement), combiné aux 4 autres filtres 242–484 ms, total fusionné = somme des couches,
> pagination filtrée sans doublon. Aucune migration, aucune nouvelle table.
>
> 2026-08-14 (v6) — **Filtres de la carte d'accueil : le seul qui n'était pas
> cherchable.** Demande initiale : rendre les 3 filtres (Secteurs / Codes NAF / Départements)
> multi-sélection et cherchables. Audit du code avant d'écrire quoi que ce soit — **2 sur 3 l'étaient
> déjà** (`react-select` `isMulti`, filtrage à la frappe, départements libellés « 33 — Gironde » donc
> trouvables par nom autant que par code) : rien à refaire de ce côté. Le manque réel était le filtre
> **Codes NAF**, un `CreatableSelect` **sans liste d'options** — il n'y avait littéralement rien à
> chercher, il fallait connaître le code par cœur. Il reçoit les **88 divisions INSEE** déjà présentes
> côté front (`utils/nafUtils.ts`), libellées « 56 — Restauration… », la saisie libre restant possible
> pour un code précis (`62.01Z`) — le filtre backend est un LIKE par préfixe, il accepte les deux.
> Les placeholders des trois filtres annonçaient une valeur par défaut (« Tous les secteurs »), ce qui
> ne laissait pas deviner qu'on pouvait taper dedans → « Rechercher un secteur… ».
> Vérifié à l'exécution : `56` → 4 706 reprises, `62` → 580, `56+62` → **5 286, la somme exacte**
> (le multi combine bien en OR), `62.01Z` → 332 (sous-ensemble de `62`). Aucune donnée, aucune requête,
> aucune prop Inertia ajoutée — que du câblage d'existant.
>
> 2026-08-14 (v5) — **Tableau d'accueil : sélecteur de taille de page
> (15 / 50 / 100).** Contrôle « Par page » à côté du compteur, aligné sur celui de la liste Vendeurs
> (Module Vendeur), whitelisté côté serveur (`TABLE_PER_PAGE_OPTIONS` — la valeur finit dans un `LIMIT`).
> ⚠️ **Ce qu'il a fallu corriger en même temps** : la borne de profondeur de la vue fusionnée était
> exprimée **en pages** (`MERGE_MAX_DEPTH = 200`), ce qui suppose 15 lignes. À 100/page, la page 200
> aurait demandé **20 000 lignes par catégorie** au lieu de 3 000 — plusieurs secondes. Elle devient un
> **budget de lignes** (`MERGE_MAX_ROWS = 3000`) : le travail au pire cas est constant, seul le nombre de
> pages atteignables varie (200 à 15/page, 60 à 50, 30 à 100). Mesuré : dernière page **~1,5 s dans les
> trois tailles**, page 1 ~620–780 ms, mono-couche 480→578 ms de 15 à 100. Valeur hors whitelist → repli
> sur 15. 15 combinaisons taille × tri vérifiées **sans doublon**.
> ⚠️ **Piège de vérification noté** : dédupliquer sur `(couche, siren, nom)` produit de **faux doublons**
> — les annonces Transentreprise n'ont pas de SIREN et leurs titres se répètent (« SALON DE COIFFURE
> MIXTE » ×3, communes et dates différentes). Comparer sur `url`.
> **Écarté après discussion** : un mode « tout afficher » à chargement progressif (30 + « charger plus »).
> En vue fusionnée il n'existe pas de « suite » — produire la tranche N impose de redemander à chaque
> couche ses `N × 30` premières lignes et de refaire la fusion : dix clics lisent 1 650 lignes, pas 300,
> et le dernier est le plus lent. Il faudrait aussi maintenir un second chemin de données (empiler au
> lieu de remplacer) à réinitialiser à chaque tri/filtre. Le vrai besoin « je veux tout » est l'**export
> CSV du tableau**, toujours à faire. Aucune migration, aucune requête SQL ajoutée.
>
> 2026-08-14 (v4) — **Tableau d'accueil : ce qui est affiché, trié et filtré
> doit être vrai.** Vérification ligne à ligne du tableau contre la base (pas contre la doc), puis
> 7 correctifs. Les totaux, les valeurs et les jointures étaient justes ; ce qui ne l'était pas :
> **(1) Tris** — la garde « valeurs manquantes en fin » manquait sur 4 branches (reprises `valuation`
> 44 % de NULL et `effectifs` `0` sur 19 327 lignes, vendeurs `score`/`vendeur_score` 15 102 sans score,
> annonces `vendeur_score` 97 % vides) : un tri croissant y ouvrait sur **15 lignes de « — »**. La
> convention devient **uniforme sur les 3 repositories**, ce qui a permis de **supprimer la constante
> `MERGED_MISSING`** (qui décrivait les divergences) au profit d'un invariant unique. ⚠️ Corrige aussi
> les tris de la page **Opportunités** et du **Module Vendeur**.
> **(2) Filtres** — le code NAF ne filtrait **que les reprises** : « 62.01 » renvoyait 332 reprises
> filtrées **mélangées à 181 542 vendeurs et 488 annonces non filtrés**. Filtre ajouté aux vendeurs
> (84 % de couverture, 56–114 ms) ; les annonces, non classables (**58 codes NAF atteignables sur 501**),
> sont **exclues et le disent** — le tableau ne contient plus que des lignes conformes au filtre.
> **(3) Colonne Secteur des annonces retirée** : `secteur_raw` est NULL sur 100 % des JAL et Greffe, et
> **recopie le titre sur 90/107** Transentreprise — elle affichait un tiret 4 fois sur 5, le nom sinon.
> **(4) Effectifs** : 24 reprises portaient **250 001 salariés** (boulangerie, éco-lodge, cabinet de
> conseil) et occupaient la 1ʳᵉ page du tri décroissant — l'effectif est dérivé d'une **tranche INSEE**
> plafonnée à 10 000. Garde `MAX_PLAUSIBLE_EFFECTIFS` + nettoyage (⚠️ **à rejouer en prod** :
> `UPDATE companies SET effectifs = 0 WHERE effectifs > 10000`).
> **(5) Localisation** : marqueur `~` quand la position vaut pour un département et non une commune —
> les annonces JAL ne publient pas de commune (leur champ porte « Rhône », « Hauts-de-Seine »), d'où
> **163 annonces pour 40 positions distinctes**. Comportement voulu (c'est ce qui permet de les placer
> sur la carte), désormais explicite au lieu de se lire comme une adresse exacte.
> **(6) Fraîcheur** : les 3 couches n'avancent pas au même rythme (annonces 13/08, reprises 07/06,
> vendeurs 30/04) — leur date la plus récente est affichée sous le filtre. 2 clés de cache réchauffées
> par `carte:warm`, **0 requête ajoutée au chargement warm**.
> **Bug attrapé par la revue du diff** : l'exclusion des annonces cassait le drill-down d'un cercle
> Annonces (grisé mais cliquable) → popup vide ; le drill ne leur envoie plus le filtre secteur.
> Vérifié : 12/12 combinaisons de tri **sans doublon** sur 8 pages, 36 tris sans page vide (pire temps
> 377 ms), totaux = somme des couches sur les 7 combinaisons, drill-down cohérent avec les cercles sur
> les 3 couches, `php -l` + `tsc` + build Vite + Prettier OK. Aucune migration.
>
> 2026-08-14 (v3) — **Page d'accueil : le Tableau devient la vue par défaut, avec
> une vraie pagination.** (1) Le toggle ouvre désormais sur **Tableau** (premier bouton, `viewMode`
> initialisé à `'tableau'`) — la vue Carte est inchangée, elle n'a rien de paginé. ⚠️ `tableData` étant en
> `Inertia::optional()`, il n'est jamais envoyé au chargement initial : la première ouverture de `/` fait
> donc un aller-retour de partial reload avant d'afficher les lignes.
> (2) Les deux boutons « Précédent / Suivant » écrits à la main sont remplacés par le composant partagé
> **`CompanyPagination`** (numéros de page, ellipses, saut direct à la première/dernière) — déjà utilisé par
> 6 pages, dont `ModuleVendeur/Annonces.tsx` en pagination pilotée par Inertia. Deux props optionnelles
> ajoutées, **non-breaking** : `summary` (le compteur maison de la carte nomme les catégories incluses et
> signale la borne de profondeur — la phrase par défaut du composant ne porte pas ça ; avec `summary`, le
> compteur reste affiché même sur une seule page) et `disabled` (neutralise la nav pendant le partial
> reload — sinon trois clics rapides empilent trois visites Inertia). `CarteController` expose `per_page`.
> Changement de page → `scrollTo(top)`, comme la page Entreprises.
> ⚠️ **Effet de bord assumé** : la pagination numérotée rend la page 200 atteignable **en un clic**, là où
> Préc./Suiv. l'interdisait en pratique. En vue fusionnée le coût croît avec la profondeur — mesuré
> **~1,5 s à la page 200** contre ~690 ms page 1. `last_page` reste plafonné par le budget de lignes
> `MERGE_MAX_ROWS` et une page demandée au-delà retombe dessus. Sauts non consécutifs (1, 3, 7, 12, 20) vérifiés **sans doublon**
> sur 3 tris. `tsc` + build Vite + Prettier OK ; 1 erreur ESLint préexistante (`Date.now`), hors diff.
> Aucune migration, aucune requête SQL ajoutée.
>
> 2026-08-14 (v2) — **Compteurs par catégorie sur les cases à cocher du tableau.**
> Chaque case annonce son nombre de résultats **pour les filtres courants**, catégories décochées comprises,
> comme le faisaient déjà les chips de la carte. Calculés côté serveur car ceux de la carte ne comptent que
> les entités **localisables** et ignorent la recherche texte et les codes NAF (33 299 contre 35 253 sur les
> reprises). Le tableau se charge même sans aucune case cochée, pour que les compteurs restent lisibles.
> Perf : `CompanyRepository::countOpportunities()` compte sans tri ni pagination (**327 ms → 26 ms**), et le
> paramètre `counts=1` n'est émis que par la vue Tableau — le drill-down de la carte y perdait deux requêtes
> par clic sur un cercle. Une catégorie seule : **463 ms → 120 ms** compteurs compris.
>
> 2026-08-14 — **Carte d'accueil : le tableau fusionne les catégories cochées.**
> Les chips « Reprises / Vendeurs / Annonces » se comportaient différemment selon la vue : cases à cocher
> sur la carte, sélecteur exclusif sur le tableau. Elles pilotent désormais **le même état dans les deux
> vues** — toutes cochées par défaut, l'utilisateur décoche ce qu'il ne veut pas — et le tableau **fusionne**
> les catégories restantes en **une liste unique** triée et paginée (chaque ligne porte son type). Choix
> guidé par l'objectif annoncé : permettre à terme de constituer **une** grande liste exportable ou
> sauvegardable, ce que des sections séparées n'auraient pas permis. Une seule case cochée → on retombe sur
> la vue détaillée aux colonnes propres à la catégorie (le travail de la veille reste intact).
> **Trois bugs trouvés par le test, invisibles à la relecture** : (1) `paginate()` résout la page depuis la
> **requête HTTP** — à la page 4, la couche Reprises remontait ses lignes 180-240 au lieu des 60 premières ;
> (2) un `usort` global **ne reproduit pas la collation MySQL** (ponctuation, accents, gardes de valeurs
> manquantes propres à chaque repository) → **49 lignes en double** sur 8 pages en tri par nom, corrigé par
> un **k-way merge** consommant chaque couche dans son ordre SQL ; (3) branches de tri **sans tie-break**
> dans `getPaginatedOpportunities`, bug latent qui affectait **aussi la page Opportunités**.
> Vérifié : **13/13 combinaisons de tri sans doublon** sur 8 pages, ordre intra-couche identique au
> repository, totaux = somme des couches sur les 7 combinaisons de cases, page 1 ~450 ms. Aucune migration.
> ⚠️ Les trois couches n'ont pas la même fraîcheur (annonces scrapées chaque jour, reprises arrêtées au
> 07/06, vendeurs au 30/04) : le tri par date — le défaut, seul critère renseigné à 100 % partout — remplit
> donc les premières pages d'annonces. État réel des données, pas défaut de la fusion ; le compteur nomme
> les catégories incluses pour rendre la composition lisible.
>
> 2026-08-13 (v2) — **Carte d'accueil : le tableau expose toutes les données
> disponibles (colonnes propres à chaque couche).** Vérification en base préalable, sans se fier à la doc :
> 2 des 5 colonnes étaient **quasi vides** (Valorisation sur les vendeurs **1 021/152 555 = 0,7 %**, Score
> sur les annonces **10/326 = 3 %**), pendant que des champs **déjà chargés en mémoire** étaient jetés au
> mapping du controller — dont le **secteur d'activité, renseigné à 100 % sur les 3 couches**, invisible
> alors qu'il sert de filtre à la page. Le tableau passe donc d'un jeu de colonnes commun à **un jeu par
> couche** : reprises → Nom · SIREN · Localisation · **Secteur** · **Effectifs** · **CA** · Valorisation ·
> **Procédure** · Score ; vendeurs → … **Secteur** · **Signaux + leur nature** · **Dirigeant + âge** ·
> **Effectifs** · **CA** · **Dernier signal** · Prob. cession (Valorisation retirée) ; annonces → …
> **Secteur** · Prix · **CA** · **Publiée le** (Score retiré). Nouveaux badges : Dissolution, Annonce
> active, et statut de procédure sur un vendeur (817 lignes concernées). Seule donnée payée d'une requête :
> le **CA du dernier exercice déposé** (`attachFinancials` → `CompanyRepository::getLatestFinancialsBySirens`),
> **une requête par page, < 3 ms**, couverture 30,6 % sur les reprises ; non triable par construction
> (attachée après pagination). Tri étendu à 8 colonnes génériques, whitelistées **par couche** ; le tri
> « Secteur » des reprises porte sur le **libellé de famille**, pas sur `naf_code`. Aucune migration.
> **Revue du diff (même jour)** — 3 correctifs : les annonces localisables précisément au clic passent de
> **2 à 224 / 326** (`attachCoords()` écrasait les coordonnées de la couche et ne connaissait que
> `companies`, alors que `listings:geocode` géocode la commune de 223 annonces) ; la branche de tri
> `famille` normalise sa direction avant interpolation SQL ; 4 champs envoyés au front sans être rendus
> sont désormais affichés (dont `listing_url`, sans lequel l'annonce d'origine devenait inatteignable
> depuis une ligne à SIREN résolu). Payload vérifié **complet sur les 3 couches** (19/24/22 champs).
> Mesuré : 24 combinaisons de tri < ~310 ms, `tsc` + build Vite + Prettier OK. ⚠️ Écart carte ↔ tableau
> constaté et non corrigé : le tableau des reprises annonce **35 254** là où les cercles somment **33 014**
> (2 240 sans code postal exploitable — non localisables ; vendeurs : 152 555 vs 152 327).
>
> 2026-08-13 — **Carte d'accueil : exploitabilité du tableau (lots A→D).** Le tableau
> de `/` est la vue qui sera la plus utilisée ; il était complet mais peu exploitable. Une migration
> (`add_ville_to_vendeur_potentiels`), **zéro requête SQL ajoutée au chargement de la page**.
> **(A) Lisibilité** — colonne SIREN ; en-tête de score contextuel (« Score M&A » / « Prob. cession » /
> « Score vendeur » : trois échelles étaient confondues sous un seul libellé) ; niveaux traduits
> (`tres_probable` → « Très probable ») via `LEVEL_LABELS`/`getLevelLabel` **factorisés dans `lib/utils`**
> (supprime 2 doublons dans le Module Vendeur) ; `« 0 sal. »` masqué (0 = non renseigné, ~100k lignes) ;
> total toujours affiché ; filtres Secteurs/NAF grisés là où ils ne s'appliquent pas ; valeurs
> `[ND]`/`[NON-DIFFUSIBLE]` neutralisées (`cleanText`).
> **(B) Recherche** — `getListings` cherche désormais aussi sur **`listings.siren` et la raison sociale** :
> chercher un SIREN sur la couche Annonces renvoyait **toujours 0** alors que l'UI l'annonçait.
> **(C) Tri** — les 4 colonnes deviennent triables sur les 3 couches (`CarteController::SORTABLE` whitelisté →
> `applyListingSort` nouveau, `applyVendeurSort` et `getPaginatedOpportunities` étendus). Les valeurs
> inexploitables sont poussées en fin **dans les deux sens** (901 vendeurs et 243 reprises `[ND]` remontaient
> en tête en ordre ascendant). 27 combinaisons mesurées, toutes < ~310 ms.
> **(D) Localisation des vendeurs** — colonne **`ville`** sur `vendeur_potentiels` (figée au rebuild depuis
> `companies.city`, couverture **99,4 %**) : la colonne affichait « 34 », `code_postal` étant un `char(2)`
> de code *département*. Rebuild mesuré : 152 555 lignes en 12,9 s.
> **2 bugs corrigés en chemin** — (1) le filtre département tronquait à 2 caractères : un clic sur le cercle
> **Guadeloupe (1 236)** ouvrait un tableau de **6 126 lignes** (tous les DOM) ; (2) le drill-down envoyait
> « 34 » à l'API BAN pour géolocaliser, qui renvoyait un point arbitraire — repli sur la préfecture désormais.
> **`PATTERNS.md` §6 Technique 6 (nouvelle)** : une expression de tête dans `ORDER BY` (garde « valeurs
> manquantes en fin ») rend **tout index sur la colonne triée inutilisable** — index testé sur
> `raison_sociale` puis supprimé, `EXPLAIN` `key=NULL`. Ne pas re-tenter.
> Caches bumpés : `analytics.companies_map` **v2** + `vendeur.companies_map` **v2** (payload +`postal_code`).
> ⚠️ **Traités à part, non faits ici** : export CSV du tableau ; normalisation globale des codes postaux non
> diffusibles (déborde sur Analytics et le Module Vendeur).
>
> 2026-08-12 (v2) — **Fraîcheur & complétude des données : 3 correctifs (lots A/B/C).** Aucune nouvelle table, aucune migration — extension de l'existant uniquement. **(A) Bug d'enrichissement SIRENE** : `BodaccScanService::enrichWithSirene()` écrivait le corps d'une réponse en échec dans `sirene_raw` **en posant `enriched_at`** → sur un 429, la ligne était marquée « faite » sans données et n'était plus jamais retentée (**480 076 lignes** empoisonnées sur 2022-2023, 85 % des deux années, d'où NAF 16,6 % pour 100 % d'`enriched_at`). Garde-fou ajouté (`$rawResponse->failed()` + contrôle `uniteLegale`) + option **`--reset-errors`** sur `bodacc:enrich-sirene` (dépoisonnage par lots de 5 000, combinable `--dry-run`) → exécutée sur 2022+2023, **433 672 SIREN** remis en file + 2 crons de rattrapage (15h/17h, ~44 jours). **(B) `bodacc_scan` figée au 31/12/2025** : `bodacc:scan-year` (qui alimente `bodacc_scan` → Modules Vendeur + Cessions, ≠ `bodacc:scan` qui alimente `companies` → Module Reprise) n'était **planifié nulle part** ; l'année 2026 n'avait jamais été scannée. Crons ajoutés : `bodacc:scan-year <date('Y')> --resume` (21h) + `bodacc:enrich-sirene --year=<courante>` (23h30), en amont de la chaîne vendeur 00h30/00h45. **(C) Trou de jointure SIREN de cession ↔ `companies`** (§8.3) : option **`--type=modification|cession_fonds`** sur `bodacc:sync-vendeurs` (+ `--months=0` = sans borne de date ; `health_status='unknown'`, `source='bodacc_sync_cession'`, scoring vendeur désactivé) → **144 062 companies créées**, puis `datainfogreffe:import-chiffres-cles` relancé (**663 359 exercices**) → **entreprises de cession avec CA : 528 → 33 581**, sociétés avec financiers **13 987 → 90 780**, `companies` 229 996 → **374 058**. Coût : 0 €. ⚠️ **Correction de terminologie** : ces SIREN sont ceux des **acheteurs** (`siren = siren_acheteur` à 100 %), pas des cédants — le profil des vendeurs n'est pas disponible dans le BODACC. Doc alignée : `app/Console/Commands/CLAUDE.md`, `app/Services/CLAUDE.md`.
>
> 2026-08-12 — **§8 remesurée en SQL : la doc était fausse sur 5 indicateurs.** Aucun code modifié — seules les métriques documentées étaient périmées ou jamais vérifiées. Corrigés : `is_target` 47 119 → **35 254** (−25 %), Module Vendeur 184 583 → **177 849** scores (l'ancien chiffre n'est pas reproductible), scores M&A 34 453 → **35 049**, valorisations 23 559 → **23 795**, et surtout **Pappers n'a jamais été activé** (0 ligne `source='pappers'` — les 482 « enrichies » n'existent pas ; les financiers viennent d'INPI 44 709 + DataInfogreffe 8 131, soit **13 987 sociétés / 6,1 %**, et non 1,3 %). Trois blocs ajoutés : **§8.1 couverture par année** (2024-2025 à 100 % vs 2022-2023 à **16,6 %** sur NAF/effectifs/date création → *toute analyse pluriannuelle est invalide* tant que `bodacc:enrich-sirene --year=2022/2023` n'a pas tourné) ; **§8.2 périmètre cessions** (175 854 cessions 2022-2025, prix 75,4 % médiane 105 000 €, acheteur 96,4 %, âge dirigeant 85,9 %, 99,2 % amiables — mais fonds de commerce uniquement, restauration + commerce = 44 %) ; **§8.3 trou de jointure** (7,5 % seulement des SIREN cédants sont dans `companies` → CA à 0,3 % sur les cessions malgré 13 987 sociétés enrichies : problème de rattachement, pas de volume). Mesures faites sur la base dev (snapshot 8 juin 2026). Doc alignée : `ÉTUDE.md`, `VENTE.md`.
>
> 2026-06-08 (v2) — **Carte d'accueil : cohérence compteurs Module ↔ carte + récupération auto des adresses.** (1) Merge de `Module` (annonces colorées par source jal/greffe/transentreprise). (2) **Reprises non localisées** : option `enrich:annuaire --targets-only` (filtre `is_target`) + cron **hebdo dimanche 23h** (`--missing-address --targets-only`) → récupère le code postal des reprises sans adresse (~65 % succès Annuaire) sans traiter les ~184k vendeurs ; `enrich:geocode` (4h) + `carte:warm` (30 min) propagent. L'écart Module↔carte des reprises = entreprises **sans code postal** (non localisables sur une carte). (3) **Vendeurs non localisés** : `vendeur:rebuild-potentiels` lit désormais le CP en `COALESCE(annonces modification BODACC, companies.postal_code)` → carte vendeurs **141 326 → 169 018** (écart 28k → 356), **sans enrichissement** (les CP étaient déjà dans `companies`, juste inutilisés). Appliqué auto par le rebuild quotidien (00h45) + `carte:warm`. Vérifié en local. Détails : `app/Console/Commands/CLAUDE.md`, `app/CLAUDE.md`.
>
> 2026-06-08 — **Carte d'accueil : points individuels de TOUTES les couches (zoom ≥ 8)**. La carte `/` n'affichait des points individuels que pour la couche **Annonces** ; désormais les couches **Reprises** (rouge) et **Vendeurs** (bleu) éclatent elles aussi en markers individuels groupés au zoom ≥ 8 (`HomeMap`) → la carte d'accueil regroupe enfin ce que montrent les cartes des modules (parité avec la carte Analytics « Carte Géographique des Reprises », d'où on voyait des points absents de la page d'accueil). Réutilise les endpoints existants `GET /api/analytics/companies-map` (nouveau param opt-in `include_unscored` sur `AnalyticsRepository::getCompaniesMap` — LEFT JOIN `opportunity_scores`, TOUTES les reprises géocodées scorées ou non) + `GET /api/module-vendeur/companies-map`, en `fetch` par viewport (départements visibles, debounce 400 ms — pattern `GeographicMap`). Nouveau type partagé `CompanyMapItem` ; helpers d'icônes génériques par couche dans `HomeMap` (suppression d'un doublon annonces). Exception ADR-001 documentée (`DECISIONS.md`, `PATTERNS.md §5`). ⚠️ Limite inhérente à une carte : seules les entités **géocodées** apparaissent (couverture `enrich:geocode`) ; et aujourd'hui `include_unscored` n'ajoute aucun point (0 reprise géocodée non scorée, 19704=19704 — anticipateur). Vérifié : `tsc` OK, ESLint 0 nouvelle erreur, Prettier OK, données repo OK (dept 25 : 114 reprises + 10 vendeurs). CLAUDE.md mis à jour : racine, `app/`, `app/Http/Controllers/`, `resources/`, `resources/js/types/`.
>
> 2026-06-07 (v2) — **Revue post-implémentation + skill `revue-modifications`.** Correctifs de cohérence (revue du diff) : `VendeurRepository::getPlanCessionByDept()` **dédupliqué par SIREN** (cache v1→v2 — 1 entreprise = 1 plan ; les rectificatifs « plan de cession » surcomptaient le « dont X » du popup dept), `getListingsMapItems()` **dédupliqué par SIREN** (cache v3→v4, même `ROW_NUMBER` greffe>jal>transentreprise — au zoom ≥ 8 le nombre de markers = le compteur du cercle, déjà dédupliqué), `CompanyController::show` lookup `has_plan_cession` en O(1) (`array_flip`). Nouvelle skill **`revue-modifications`** (`.claude/skills/`) : auto-review **scopée au diff git** (working tree) avant commit/PR — cadrage du diff → vérif fonctionnelle (php -l + tsc) + patterns + cohérence → rapport priorisé → corrections pertinentes + doc (≠ `codebase-review` qui audite toute la codebase). Vérifié : php-lint OK, typecheck OK.
>
> 2026-06-07 — **Carte d'accueil : markers d'annonces géocodés (zoom ≥ 8) + « Plan de cession ouvert » partout.** (1) La couche **Annonces** passe en **markers individuels groupés** (`react-leaflet-cluster`) au zoom ≥ 8 (popup prix/motif/source ; cercles dept en dessous). Nouvelle commande `listings:geocode` (cron 08h30) + migration géocodent la **commune** des annonces via la BAN → coords précises (sinon fallback préfecture). `VendeurRepository::getListingsMapItems` v1→v4 (dédup SIREN), prop `annoncesItems` (`Inertia::optional`, lazy au 1er zoom). (2) **Point 1** — le **plan de cession judiciaire ouvert** (vente active d'une reprise) devient un **sous-signal des Reprises** (≠ vente volontaire = couche Annonces, pas de double-comptage) : badge ⚖️ + filtre « Plan de cession ouvert » sur la **carte** (tableau + popup dept « dont X »), la page **Opportunités** (filtre + export CSV) et la **fiche entreprise**. Fondation `VendeurRepository::getPlanCessionSirens()`/`getPlanCessionByDept()` (set caché 30 min) ; filtre opt-in `plan_cession_only` + flag `has_plan_cession` (`CompanyRepository`). (3) Nouveau **SCRAPPING.md** (plan d'enrichissement du scraping). Vérifié : typecheck OK, php-lint OK, filtre = 341 reprises, géocodage coords 2→258. CLAUDE.md mis à jour : racine, `app/`, `app/Http/Controllers/`, `app/Services/`, `app/Http/Integrations/`, `app/Console/Commands/`, `database/migrations/`, `resources/`, `resources/js/types/`.
>
> 2026-06-06 (v2) — **Carte d'accueil : filtre de fraîcheur (Tout / 7j / 30j / 90j / 1an).** Un segmented control « Fraîcheur » dans la barre héro filtre les 3 couches ET le tableau par ancienneté (reprises → `procedure_date`, vendeurs → `dernier_signal`, annonces → `date_publication`). **100 % warm** : la carte utilise des **compteurs par tranche pré-calculés** (`count_7d/30d/90d/365d` = `SUM(date >= cutoff)`) ajoutés aux 3 agrégations cachées (`getCarteOpportunites`/`getVendeursByDeptFamille`/`getListingsMapData`) → bascule instantanée, 0 requête en plus ; le tableau applique un filtre serveur opt-in `since_days`. Nouveau helper `App\Support\Freshness` (source unique des tranches). Caches bumpés : `CARTE_OPPORTUNITES` v2→v3, `CARTE_VENDEURS` v1→v2, `vendeur.listings_map` v2→v3. Non-breaking (modules Opportunités/Vendeur inchangés). Vérifié : typecheck OK, buckets monotones, cohérence cercle bucket ↔ tableau filtré (dept 75 × « Conseil & Services B2B » : 30j=2 / 90j=140 / 365j=265), `carte:warm` OK. CLAUDE.md mis à jour : `app/`, `app/Http/Controllers/`, `resources/`, `resources/js/types/`.
>
> 2026-06-06 — **Carte d'accueil : couche « Reprises » exhaustive.** La couche/le tableau « Reprises » affichent désormais **TOUTES les entreprises en procédure** (`is_target`, ~47k), plus seulement les ~34k déjà scorées — la carte donne la vision **générale** (géographie + volume) ; le scoring/la valorisation restent le rôle de la page de détail du Module Reprise. Les reprises non scorées apparaissent avec score « — » (triées en fin de tableau). `AnalyticsRepository::getCarteOpportunites` passe d'un `JOIN opportunity_scores` à `where is_target=true` (plus de JOIN, cold ~357 ms → ~213 ms, cache `CARTE_OPPORTUNITES` v1→**v2**). `CompanyRepository` : flag opt-in **`include_unscored`** (`buildOpportunityQuery` → `where is_target=true` ; `getPaginatedOpportunities` tri score en **LEFT JOIN** + NULLs en fin) — **non-breaking** (page Opportunités/export/stats inchangés), activé uniquement par `CarteController::opportunitesTable`. Cohérence cercles ↔ tableau vérifiée à l'exécution (dept 75 × « Conseil & Services B2B » = **363** des deux côtés) ; `carte:warm` OK ; front inchangé (déjà null-safe). CLAUDE.md mis à jour : `app/`, `app/Http/Controllers/`.
>
> 2026-06-05 (v2) — **Carte d'accueil : enrichissement des données affichées + cohérence des annonces.** Le tableau et le drill-down exposent désormais des données **déjà récupérées** (aucune requête en plus) : reprises → valorisation médiane + effectifs + statut santé ; vendeurs → valorisation + nb signaux + âge dirigeant ; annonces → prix demandé + date + motif. Nouvelle colonne « Valorisation »/« Prix demandé » + ligne secondaire contextuelle (`Carte.tsx`/`HomeMap.tsx`). Helpers partagés `formatEuro()`/`formatDateShort()` (`lib/utils`). **Cohérence annonces** : `VendeurRepository::getListingsMapData` recalculé sur le jeu **dédupliqué par SIREN** (le compteur du cercle = total du tableau) et helper `listingDeptSql()` (Corse `2a`/`2b`→`20`, DOM 3 car.) appliqué dans `getListingsMapData`/`getListings`/`getListingsDepartements` (les annonces corses s'affichent enfin + filtres alignés ; cache `vendeur.listings_map.v1`→`v2`). Filtre secteur sur annonces : limitation assumée conservée (listings sans code NAF). Typecheck (`docker compose exec -T node sh -lc 'npm run types'`) OK, fix A/B vérifiés à l'exécution. CLAUDE.md mis à jour : `app/`, `app/Http/Controllers/`, `resources/`, `resources/js/types/`.
>
> 2026-06-05 — **Carte d'accueil v2 : barre héro, multi-filtres, drill-down.** Barre de filtres réhabillée (style widget « Rechercher une entreprise ») : recherche de ville centrale (`CitySearchBox size="lg"`), couches en cases à cocher, **filtres multi-sélection** secteurs/départements (`react-select`) + codes NAF (`react-select/creatable`). Backend rendu multi-valeurs (rétro-compatible) : `CompanyRepository::buildOpportunityQuery` (`famille` → `IN`, `naf_search` → multi-OR), `VendeurRepository::getVendeursPotentiels`/`getListings` (`whereIn`), `CarteController::buildTableData` (`familles[]`/`departements[]`/`naf[]`). **Drill-down carte** : clic cercle → liste détaillée des entités du dept (popup) ; clic ligne → **localisation** (précis si géocodé via `CarteController::attachCoords()` lat/lng ; sinon BAN commune ; sinon **préfecture du département**) + **carte entreprise** (photo Google Street View — `VITE_GOOGLE_MAPS_API_KEY`) ; Ctrl/Cmd+clic → fiche nouvel onglet. Annonces grisées + avertissement quand un secteur est filtré (listings sans NAF). `CarteTableRow` étendu (`lat`/`lng`/`dept`). CLAUDE.md mis à jour : `app/Http/Controllers/`, `app/`, `resources/`, `resources/js/types/`.
>
> 2026-06-02 — **Page d'accueil cartographique**. La route `/` rend désormais la page **Carte** (`CarteController@index`, name `home`, rend `Carte.tsx`) ; le **Dashboard** est déplacé sur `/tableau-de-bord` (name `dashboard`, code inchangé). §5 : `CarteController.php` (3 couches dept×famille — opportunités scorées / vendeurs potentiels / annonces officielles ; prop `tableData` en `Inertia::optional()`, calculée seulement lors d'un partial reload `only:['tableData']`) + `Carte.tsx` + composants `components/carte/HomeMap.tsx` + `components/common/CitySearchBox.tsx` + `lib/departmentCoordinates.ts` (coordonnées de préfectures factorisées depuis `GeographicMap`). Repositories : `AnalyticsRepository::getCarteOpportunites()`, `VendeurRepository::getVendeursByDeptFamille()` + `getCarteAnnonces()` ; `CompanyRepository` injecte désormais `NafService` + filtre `famille` non-breaking dans `buildOpportunityQuery()` (table tableData cohérente avec les cercles carte). §7 : commande `carte:warm` + cron toutes les 30 min (caches `CARTE_OPPORTUNITES`/`CARTE_VENDEURS`, TTL `CARTE_TTL` 90 min, warm ~16 ms). Review PR (commit `3e6ff63`) : prop `annoncesItems` retirée (inutilisée par la page v1) ; `GeographicMap.tsx` retrofité pour utiliser `CitySearchBox` (plus de duplication) ; `type="button"` ajouté aux boutons de `CitySearchBox`.
>
> 2026-06-01 (v2) — Monitoring crons via **ntfy** : §7 Crons — cron `monitor:cron-digest` (20h, récap réussis/échoués/non-exécutés, lit `cron_runs` alimentée par le listener `RecordCronRun`). §13 — variables `NTFY_URL` + `NTFY_TOPIC` (no-op si topic vide ; à déclarer aussi dans `docker-compose.prod.yml`).
>
> 2026-06-01 (OPT-C2) — §7 : commande `cessions:warm-marche` + cron quotidien 11:50 ajoutés (réchauffage des caches pages **Synthèse Marché** + **Comparaison** Module Cessions hors requête HTTP). Calcul + `Cache::remember` déplacés des contrôleurs `SyntheseController`/`ComparaisonController` vers `CessionsRepository` (PATTERNS.md §1/§2 — `getSyntheseData`/`getSyntheseStats`/`getSyntheseCarte` + `getComparaisonAllYearsData`/`getComparaisonPairData`/`getComparaisonAvailableYears`). `getCarte` (non caché, ~12 s/req pour year=0) enveloppé dans `getSyntheseCarte` ; Comparaison était entièrement non cachée (~13 s/req). `StatsController::page` appelle désormais `getSyntheseStats` (clé `module_cessions_synthese_{year}` inchangée, partagée). Index couvrant `(type_annonce, code_postal, code_naf)` testé sur `getCarte` → index-only mais 0 gain (CASE WHEN famille non-indexable + temporary GROUP BY) → rejeté. TTL caches 3600 s → 26 h. Quirk `withDot:false` du CASE WHEN famille (préexistant, ≠ AnalyseSectorielle) préservé pour l'identité. Synthèse cold ~26 s → ~4–80 ms warm ; Comparaison ~13 s/req → ~2 ms warm. Fingerprint byte-identique. Voir OPTIMISATION.md §20.
>
> 2026-06-01 (OPT-V4) — §7 : commande `vendeur:warm-acquereurs` + cron toutes les 30 min ajoutés (réchauffage du cache de la page **Acquereurs** Module Vendeur hors requête HTTP). `VendeurRepository::getAcquereurs()` : cache du jeu de base migré du driver **`file` → `database`** (blob 9,57 Mo tient en MEDIUMTEXT 16 Mo < `max_allowed_packet` 64 Mo — l'ancienne contrainte « `file` obligatoire » était inexacte), clé `v2→v3`, TTL 1800 s → 90 min (`ACQUEREURS_TTL`). Helper `acquereursCacheKey()` + méthode `warmAcquereurs()`. Le store `database` partagé scheduler↔web élimine le piège permissions `root`/`www-data` (§9 Infra) qui rendait le warming d'un cache `file` non trivial. Cold ~12 s/an (scan JSON `bodacc_raw` non-indexable) → warm ~150–220 ms. Fingerprint byte-identique (2024+2025, 3 tris). Voir OPTIMISATION.md §19.
>
> 2026-06-01 (OPT-V3) — §7 : cron `vendeur:rebuild-potentiels` (00h45) réchauffe désormais aussi les 2 caches du **Dashboard** Module Vendeur. `VendeurRepository::getStats()` + `getTopVendeurs()` lisent la table précalculée `vendeur_potentiels` (Stratégie B — réutilise OPT-V1/V2, aucune nouvelle table/commande/cron) : `getStats` 4 agrégats → `COUNT(*)`/`SUM(signal_*)` (byte-identique), `getTopVendeurs` → `ORDER BY nb_signaux DESC, siren DESC LIMIT N` via index `(nb_signaux, siren)`. Caches `vendeur.stats.v4→v5` + `top_{n}.v2→v3`, TTL 1800 s → 26 h. Méthodes `attachOpportunityData`/`attachVendeurScoreData` supprimées (devenues mortes). Page Dashboard cold ~37 s → ~25 ms warm. Voir OPTIMISATION.md §18.
>
> 2026-06-01 (OPT-R2) — §7 : commande `analytics:warm` + cron toutes les 30 min ajoutés (réchauffage cache page `/analytics` hors requête HTTP, TTL caches 1 h → 90 min `CacheKeys::ANALYTICS_TTL`). Calcul + cache déplacés de `AnalyticsController` vers `AnalyticsRepository::getAnalyticsIndexData()` / `getTopOpportunitiesData()` ; `getTimelineData` caché par valeur de `timeline_months` (6/12/24). Index `bodacc_announcements.date` ajouté (migration `2026_06_01_000004`) → `getTimelineData` 780 ms → 47 ms (index-only). Cold ~2,3 s → ~3–17 ms warm. Voir OPTIMISATION.md §17.
>
> 2026-06-01 (OPT-R1) — §7 : commande `dashboard:warm` + cron toutes les 30 min ajoutés (réchauffage cache Dashboard `/` hors requête HTTP, TTL caches 1800 s → 90 min `CacheKeys::DASHBOARD_TTL`). Calcul + cache déplacés de `DashboardController` vers `CompanyRepository::getDashboardStats()` / `getDashboardTopOpportunities()`. Cold ~1,4 s → ~26 ms warm. Voir OPTIMISATION.md §16.
>
> 2026-06-01 (OPT-A1) — §7 : commande `admin:warm-status` + cron toutes les 4 min ajoutés (réchauffage cache `/admin` hors requête HTTP, TTL agrégats 300 s → 600 s). Cold `getStatus()` 9 504 ms → ~10–39 ms warm. Voir OPTIMISATION.md §15.
>
> 2026-06-01 — §9 Dette Technique : section **Infra** ajoutée — `memory_limit` PHP non appliqué en prod (`docker/php/uploads.ini` monté en local uniquement → php-fpm prod à 128M → 500 Module Vendeur) + conflit cron `root` / web `www-data` sur `storage`.
>
> 2026-05-26 (v10) — §5 : `Guide.tsx` Module Vendeur — mention des 2 onglets (Fonctionnement + Référence Technique). §7 : `bodacc:sync-vendeurs` — auto-calcul score vendeur ajouté. `ma:reprocess-enrichment` ajouté (one-shot Phase B, déjà exécuté). §7 Crons : `listings:resolve-sirens` — recalcul auto score vendeur documenté.
>
> 2026-05-26 (v9) — §13 : `MA_NEWS_DISABLE_SSL_VERIFY` ajoutée (optionnelle, dev uniquement). `config/CLAUDE.md` : `services.ma_news.disable_ssl_verify` documenté. `ModuleVendeur/CLAUDE.md` : piège `buildFallbackDetail` documenté.
>
> 2026-05-26 (v9) — Phase B Presse M&A. §7 : sources `ma:watch-rss` étendues à 5 (google_news_pme + maddyness). §7 Crons : description presse M&A mise à jour (5 sources, max_tokens 1300, ~2€/mois). Phase B 3.2 : migration `add_enrichment_fields_to_ma_news` (+secteur, is_pme, pays_acheteur), prompt étendu, `MaNewsExtractor` + `MaNewsRepository` + `VendeurController` + `PresseMA.tsx` mis à jour.
>
> 2026-05-26 (v8) — Implémentation Presse M&A complète. §5 : `MaNews` modèle + `MaNewsRepository` + `MaNews/` services + `Claude/ClaudeConnector` intégration + `PresseMA.tsx` + `Annonces.tsx` (9 pages Module Vendeur). §6 : compteurs connecteurs/modèles/commandes mis à jour. §7 : commande `ma:watch-rss` + cron 06h30 ajoutés. §8 : métriques `ma_news` (140 articles, 68 pertinents, 52 SIREN). §11 : Anthropic + Google News RSS ajoutés. §13 : `ANTHROPIC_API_KEY` ajoutée.
>
> 2026-05-25 (v7) — Implémentation 2.2 Greffes complète. `GreffeScraperService` (scraping lelegaliste.fr, 149 annonces, 97% SIREN résolus — fix `\xc2\xa0` espaces insécables). `ScrapeListingsCommand` étendu (`--source=greffe`). `Annonces.tsx` : badge violet Greffe + pill filtre. Total `listings` : 333 (JAL 100 + Greffe 149 + Transentreprise 84) / 226 SIREN résolus. Section 7 : commande `--source=greffe` ajoutée. Section 7 Crons : description 07h00 mise à jour. Section 8 : métriques listings mises à jour.
>
> 2026-05-24 (v6) — Implémentation 2.1 JAL complète. `ListingRepository` (persistence partagée), `JalScraperService` (scraping annonces-legales.fr, extraction SIREN directe depuis texte, 81% résolution), `listings:resolve-sirens` + `listings:cleanup` commandes + crons. `ScrapeListingsCommand` étendu (`--source=jal|transentreprise|all`). `Annonces.tsx` : onglet "Transentreprise" → "Annonces légales", badge source dynamique (JAL=bleu, Transentreprise=vert), filtre sous-source pills. 100 annonces JAL importées (81 SIREN résolus).
>
> 2026-05-24 (v5) — Section 7 : commande `listings:scrape` + cron 07h00. Section 8 : table `listings` (84 annonces Transentreprise). Section 7 Crons : `listings:scrape` ajouté. Infrastructure RSS : `RssWatcherService`, `SirenResolverService`, `ScrapedListingDto`, table `listings`, toggle BODACC/Transentreprise dans `Annonces.tsx`.
>
> 2026-05-22 (v4) — Section 5 : Module Vendeur 5→7 pages (VendeurDetail.tsx + AcquereurDetail.tsx ajoutés). Section 6 : REPRISE.md + VENTE.md ajoutés, ModuleVendeur CLAUDE.md 7 pages + ~200k. Section 8 : distinction Module Reprise (47k) / Module Vendeur (~200k) clarifiée. SCRAPPER.md + ENRICHISSEMENT.md supprimés (remplacés par REPRISE.md + VENTE.md).
>
> 2026-05-21 (v3) — Section 10 : item "Page Vendeurs potentiels dédiée" retiré (✅ livré — `Analyse.tsx` + `Vendeurs.tsx` + `VendeurDetail.tsx`).
>
> 2026-05-21 (v2) — Section 5 : `Analyse.tsx` ajouté (Module Vendeur, 5ème page), `Analytics.tsx` mis à jour (prop `topNafCodes`, top 10 retiré), routes `module_vendeur.php`. Section 6 : compteur commandes 21→22, ModuleVendeur CLAUDE.md 5 pages. Section 7 : commande `vendeur:calculate-scores` + cron 00h30 (`vendeur_scores`). `AnalyticsRepository` : constructeur `NafService` + `getTopNafCodes()`.
>
> 2026-05-21 — Section 11 : DECP ajouté (marchés publics data.gouv.fr, `public_contracts`). Section 4.3 : bonus valorisation marchés publics (×1.05–×1.30). Section 5 : `PublicContract` + `publicContracts()` relation. Section 7 : commandes `decp:import` + cron 07h30.
---

> Historique des modifications : voir `git log`.
