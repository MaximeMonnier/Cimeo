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
| **Secteur** (NAF) | 30 | Indexé par **préfixe**, pas par division : `5829` (édition de logiciels) = 30, `4773` (pharmacies) = 25, `58` (presse) = 16. Défaut 15 |
| **Santé** | 25 | Redressement/Saine = 25 pts ; Liquidation = 12 pts |
| **Taille** (effectifs) | 20 | Sweet spot 10-20 employés = 20 pts |
| **Fraîcheur** (procédure) | 15 | < 3 mois = 15 pts ; > 3 ans = 4 pts |
| **Difficultés** | 10 | 0 raison = 10 pts ; pénalité si `insolvency` (seule raison grave réellement stockable — §8.5) |

Niveaux : `excellent` ≥ 75 / `good` 65-74 / `medium` 55-64 / `low` < 55 — bornes dans
`App\Support\NiveauOpportunite` (miroir front : `lib/utils.ts`).

⚠️ **Le scorer produit du 36-100, jamais du 0-100** : sur une entreprise déjà en procédure,
chaque critère a un minimum non nul (santé ≥ 12, secteur ≥ 12, taille ≥ 5, fraîcheur ≥ 4,
difficultés ≥ 3). Les bornes d'origine, écrites pour une note sur 100, laissaient `low` à
**5 entreprises sur 42 752** — inatteignable par construction, pas par manque de données.
Recalibré le 18/08/2026 : 16,8 / 25,6 / 37,1 / 20,5 %.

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
| ADR-005 | Table `naf_ref` vs `CASE WHEN` généré pour le classement NAF | ❌ Écarté (mesuré : le JOIN est plus lent) |
| ADR-006 | Qualification patrimoniale — drapeau réversible vs exclusion dure du scope vendeur | ✅ Décidé et implémenté |
| ADR-007 | Enum PHP + type union TS générés pour les slugs de familles | ❌ Écarté (0 slug en dur côté front, garde-fou existant élargi) |
| ADR-008 | Expansion d'un filtre secteur : slug disparu seulement, ou tout slug éclaté | ✅ Décidé et implémenté |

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
│   ├── CarteController.php            # Carte d'accueil `/` (name `home`) — 3 couches dept×famille (opportunités/vendeurs/annonces), tableData en Inertia::optional(), prop savedSearches
│   ├── SavedSearchController.php      # Recherches enregistrées de la carte d'accueil — store/update/destroy, réponses `back()` (pas de JSON, pas d'ApiResponds)
│   ├── DashboardController.php        # Stats dashboard (déplacé sur `/tableau-de-bord`, name `dashboard`, cache 1h)
│   ├── AnalyticsController.php        # Données carte/charts (cache 1h)
│   ├── OpportunitiesController.php    # Liste + favoris + export CSV
│   ├── MesDonneesController.php       # Entreprises suivies + enrichissement à la demande
│   ├── AdminController.php            # Page /admin — état services, scans, DB, crons
│   ├── ModuleVendeur/
│   │   └── VendeurController.php      # Module Vendeur — Dashboard + Vendeurs + Acquereurs + Analyse + Annonces + PresseMA
│   └── ModuleEntreprisesActives/
│       └── EntreprisesActivesController.php  # Module Entreprises actives — liste `/entreprises-actives` + fiche `/entreprises-actives/{siren}` (marché INSEE, sans scoring)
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
│   ├── SavedSearch.php                # Recherches enregistrées de la carte d'accueil (table `saved_searches`) — `query` est une QUERY STRING, jamais une URL
│   └── BodaccSyncQueue.php            # File de staging scan BODACC → sync SIRENE (ADR-003)
├── Repository/
│   └── SireneRepository.php           # Module Entreprises actives — lecture de `sirene_entreprises` (4,3 M lignes, pas de modèle Eloquent)
├── Support/
│   └── TrancheEffectif.php            # Tranches d'effectif INSEE — code ≠ nombre de salariés (« 12 » = 20 à 49)

resources/js/pages/
├── Carte.tsx                          # Page d'accueil `/` — carte interactive multi-couches (opportunités / vendeurs potentiels / annonces officielles, agrégées par département × famille) + toggle Tableau (partial reload only:['tableData']). Le tableau porte en plus un sélecteur « Mes opportunités / Le marché » (stock SIRENE, exclusif, tableau seul)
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
├── ModuleEntreprisesActives/         # Module Entreprises actives (2 pages)
│   ├── Index.tsx                     # Marché actif INSEE — filtres secteur/département/taille/catégorie, tri, pagination. Aucun score, aucune couleur de santé. Lignes cliquables → Detail.tsx
│   └── Detail.tsx                    # Fiche d'une entreprise active — identité, statut légal, activité, effectif, création, siège, fraîcheur. 100 % SIRENE + passerelle vers les modules qui qualifient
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
├── module_vendeur.php                 # Routes Module Vendeur (dashboard, vendeurs, acquereurs, analyse, annonces, presse-ma, guide)
└── module_entreprises_actives.php     # Routes Module Entreprises actives (`/entreprises-actives` + fiche `/{siren}`)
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
| [`app/Services/CLAUDE.md`](app/Services/CLAUDE.md) | 55 fichiers (33 services + 22 critères/stratégies/traits) — pipeline scoring/valorisation, NafService singleton, trait `EnrichesCompaniesBatch`, DI partielle |
| [`app/Http/Controllers/CLAUDE.md`](app/Http/Controllers/CLAUDE.md) | 27 contrôleurs (24 hors Settings/Auth) — `Inertia::render()` vs `ApiResponds`, cookie visiteur, cache `CacheKeys` |
| [`app/Http/Integrations/CLAUDE.md`](app/Http/Integrations/CLAUDE.md) | 11 connecteurs Saloon — 3 schémas d'auth, `defaultConfig()` obligatoire, pas de rate-limit dans les connecteurs |
| [`app/Models/CLAUDE.md`](app/Models/CLAUDE.md) | 23 modèles — `opportunityScore` est une relation, soft-delete partiel intentionnel, `upsertFromDto()` avec restore |
| [`app/Console/Commands/CLAUDE.md`](app/Console/Commands/CLAUDE.md) | 49 commandes Artisan — `set_time_limit(0)`, `--resume` Pappers, circuit-breaker `bodacc:enrich-inpi`, crons dans `bootstrap/app.php`, **procédure d'import SIRENE + ses pièges** |
| [`app/Jobs/CLAUDE.md`](app/Jobs/CLAUDE.md) | 3 jobs queue — `ProcessCsvImportJob` streaming CSV, timeout illimité, `$tries = 1` |
| [`routes/CLAUDE.md`](routes/CLAUDE.md) | 9 fichiers de routes — throttle, regex `{siren}`, middleware auth, proxies debug sans throttle |
| [`database/migrations/CLAUDE.md`](database/migrations/CLAUDE.md) | 70 migrations — `bodacc_scan` multi-année (mar 2026), `valuation_inputs` supprimée, UTF8MB4, `bodacc_sync_queue` (avr 2026) |
| [`config/CLAUDE.md`](config/CLAUDE.md) | `naf.php` (ordre familles = priorité matching), `formes_juridiques.php` (254 codes INSEE), `services.php`, alertes Fortify + SSR Inertia désactivés |
| [`tests/CLAUDE.md`](tests/CLAUDE.md) | ⚠️ **Lancer les tests sans casser la base** — le piège `phpunit.xml`, l'état réel de la suite, le golden NAF |
| [`resources/CLAUDE.md`](resources/CLAUDE.md) | Architecture frontend — React 19 + Inertia props, composants Shadcn/UI, Tailwind CSS v4 OKLch |
| [`resources/js/layouts/CLAUDE.md`](resources/js/layouts/CLAUDE.md) | `app-sidebar-layout.tsx` — 4 modules, `MenuItem` interface, Ziggy `route()`, localStorage |
| [`resources/js/pages/ModuleCessions/CLAUDE.md`](resources/js/pages/ModuleCessions/CLAUDE.md) | 8 pages Module Cessions — ✅ pattern Inertia complet (toutes pages), types locaux |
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
| `tester-navigateur` | « vérifie que ça marche à l'écran », comportement non prouvable par `tsc` (hydratation URL, F5, retour arrière, clic de menu, état React après navigation Inertia) | Lance l'app dans un **vrai navigateur** (Playwright + Chromium, installés **hors dépôt** dans `/opt/pw`) et la pilote. Porte la recette : URL interne `http://nginx`, connexion Inertia (XHR — `waitForNavigation` se résout trop tôt), contournement CORS/CSP du mode dev Vite **côté navigateur de test uniquement**, nettoyage obligatoire |
| `update-claude-docs` | « mets à jour les CLAUDE.md » | Synchronise la doc avec le code modifié (3 phases) |
| `redaction` | « simplifie / raccourcis ces commentaires », « allège ce CLAUDE.md », ou tout commentaire de plus de 2 lignes sur du nouveau code | **Un fait, un seul endroit** : le commentaire dit ce que le code ne dit pas et *renvoie* à la doc au lieu de la recopier. Budgets de lignes (classe ≤ 8, méthode ≤ 4, inline ≤ 2), liste de ce qui se supprime (raisonnement dupliqué, historique, paraphrase de signature) et de ce qui se garde toujours (chiffre mesuré, piège de donnée, invariant, contrainte externe). Traite la **forme** ; `update-claude-docs` traite le **contenu** |

---

## 7. Commandes Artisan

> **Référence complète des 49 commandes** (options, pièges, procédures d'import pas à pas) :
> [`app/Console/Commands/CLAUDE.md`](app/Console/Commands/CLAUDE.md). Ci-dessous, l'usage courant seulement.

```bash
docker-compose up -d                                         # lancer l'app

# Pipeline quotidien (tourne en cron, voir plus bas)
docker-compose exec app php artisan bodacc:scan              # 7 jours (--days=14, --deep=30j)
docker-compose exec app php artisan scoring:calculate        # --limit= --force
docker-compose exec app php artisan valuation:calculate --force --no-interaction
docker-compose exec app php artisan vendeur:calculate-scores # --limit= --force

# Après TOUT changement de la règle de classement (split de famille, millésime NAF)
# ⚠️ En PROD, cette commande n'est qu'une étape sur cinq — procédure complète (sauvegarde, ordre,
#    reprise après échec, retour arrière) : DEPLOY.md § « Déploiement avec changement de classement NAF »
docker-compose exec app php artisan naf:recompute-familles   # --dry-run --table=

# Enrichissement (gratuit)
docker-compose exec app php artisan enrich:annuaire          # adresse, effectifs, NAF
docker-compose exec app php artisan enrich:legifrance        # raisons de difficulté (lecture locale)
docker-compose exec app php artisan enrich:boamp             # timeline procédures (BODACC local)
docker-compose exec app php artisan enrich:geocode           # adresses → lat/lng (BAN)

# Données de dev local (BODACC 2022-2025 + INPI + DataInfogreffe simulés)
docker-compose exec app php artisan db:seed --class=DevDataSeeder
# ⚠️ Guard env intégré — abort si APP_ENV n'est ni local ni testing

# Debug
docker-compose exec app php artisan tinker
>>> Company::where('is_target', true)->count()
>>> Company::has('opportunityScore')->count()
docker-compose exec app php artisan schedule:list
```

### ⚠️ Trois pièges qui ont déjà coûté des semaines de données

**1. `bodacc:scan` et `bodacc:scan-year` n'alimentent PAS la même table.**

| Commande | Table | Modules servis |
|----------|-------|----------------|
| `bodacc:scan` | `companies` + `bodacc_announcements` | **Reprise** |
| `bodacc:scan-year <année> --resume --refresh=2` | `bodacc_scan` | **Vendeur + Cessions** |

Faute de cron sur la seconde, `bodacc_scan` est restée figée au 31/12/2025 — l'année 2026 n'avait
jamais été scannée, gelant la couche Vendeurs de la carte et tout le Module Cessions. Cron ajouté (21h).

⚠️ **Ce même gel s'est reproduit le 14/08/2026, cron en place et « success » chaque nuit.** `--resume`
saute tout job `bodacc_scan_jobs` en `status = 'done'` : une fois l'année courante terminée une
première fois, le cron scannait **zéro page**. `bodacc_scan` figée au 13/08 → couche Vendeurs de la
carte et Module Cessions gelés, pendant que le Module Reprise (servi par `bodacc:scan`) restait à
jour. D'où **`--refresh=2`**, qui repasse sur les deux derniers mois après la passe normale. Détail
et pièges d'implémentation : [`app/Console/Commands/CLAUDE.md`](app/Console/Commands/CLAUDE.md).

> Un cron vert ne prouve pas qu'il produit quelque chose. Les deux gels ont duré parce que rien ne
> comparait la **fraîcheur des données** à la date du jour — c'est la ligne « Données jusqu'au… » de
> la carte d'accueil qui a fini par les rendre visibles.

**2. L'import SIRENE se fait dans un ordre imposé** — les sièges d'abord, les entreprises ensuite :

```bash
docker-compose exec app php artisan sirene:import-etablissements   # → sirene_sieges
docker-compose exec app php artisan sirene:import-unites-legales   # → sirene_entreprises
```

**3. `datainfogreffe:import-chiffres-cles` doit passer APRÈS `bodacc:sync-vendeurs`** — il construit
sa correspondance SIREN → `company_id` **depuis `companies`** et ignore silencieusement les SIREN
absents. Importer avant de créer les lignes ne ramène rien (§8.3).

### Crons configurés

Déclarés dans `bootstrap/app.php`. Les gains de performance des tâches de réchauffage sont
documentés dans [`OPTIMISATION.md`](OPTIMISATION.md) (fiches `OPT-*`), pas ici.

| Heure | Commande | Rôle |
|-------|----------|------|
| 00h00 | `scoring:calculate` | Score M&A 0-100 |
| 00h30 | `vendeur:calculate-scores` | Probabilité de cession → `vendeur_scores`. ⚠️ **Incrémental** : sans `--force`, ne traite que les SIREN *dépourvus* de score — il n'entretient rien |
| 00h45 | `vendeur:rebuild-potentiels` | Table précalculée `vendeur_potentiels` + réchauffage Dashboard/Vendeurs/Analyse. **Chaîné après 00h30** — OPT-V1/V2/V3 |
| 01h00 | `valuation:calculate --only-targets --force --no-interaction` | Valorisations. ⚠️ **`--force` obligatoire** : sans lui, `doesntHave('valuation')` ne valorise que les cibles neuves — ni un marché public importé, ni un bilan déposé n'atteignait une valorisation existante. **1 min 40** pour 42 944 cibles |
| 02h00 | `bodacc:enrich-sirene --year=2025 --limit=10000 --delay=2000` | Enrichissement SIRENE |
| 03h00 | `bodacc:enrich-sirene --year=2024 --limit=10000 --delay=2000` | Enrichissement SIRENE |
| 03h30 | `companies:purge --days=90` | Purge soft-deletes — **mensuel**, le 1er |
| 04h00 | `enrich:geocode --limit=500` | Géocodage adresses (BAN) |
| 04h30 | `logs:purge --days=30 --execute` | Purge logs — **hebdo**, dimanche |
| 05h00 | `bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600` | Quota INPI 10k appels/j = **5k SIRENs max**. ⚠️ **Ne produit plus rien depuis le 13/08/2026** : l'INPI bannit l'IP après 45 SIREN, bien avant la pause de la 200ᵉ (§9 Logique Métier) |
| 06h00 | `bodacc:fix-naf --api-limit=5000` | Passes SQL A/B/C + passe D API Annuaire — **2 h 58** mesurées |
| 06h30 | `ma:watch-rss` | 5 flux RSS → `ma_news` + extraction Claude Haiku. ~2 €/mois. Requiert `ANTHROPIC_API_KEY` |
| 07h00 | `listings:scrape --source=all` | JAL + Greffe + Transentreprise → `listings`. ⚠️ **CGU Transentreprise : usage personnel uniquement** |
| 07h30 | `decp:import --force` | Marchés publics DECP — **hebdo**, lundi |
| 08h00 | `listings:resolve-sirens --source=all` | SIREN manquants (max 200/run) + **recalcul du score vendeur** des SIREN résolus |
| 08h30 | `listings:geocode --limit=300` | Commune des annonces → lat/lng. ⚠️ **Tape la BAN — surveiller le ban IP** |
| 09h00 | `listings:cleanup --source=all` | Vérif 404 des URLs actives — **hebdo**, dimanche |
| 11h00 | `bodacc:scan` | → `companies` (**Module Reprise**) |
| 11h45 | `cessions:warm-analyse` | Réchauffage Analyse Sectorielle — OPT-C1 |
| 11h50 | `cessions:warm-marche` | Réchauffage Synthèse Marché + Comparaison — OPT-C2 |
| 12h00 | `enrich:annuaire` | Adresse, effectifs, NAF — **14 h 21** mesurées |
| 13h00 | `enrich:boamp` | Timeline procédures (BODACC local) |
| 14h00 | `enrich:legifrance` | Raisons de difficulté (lecture locale, aucun appel API) |
| 16h00 | `bodacc:reenrich-cession-naf --limit=3000 --delay=4500` | Cessions sans `code_naf`. `delay=4500` = 2 appels INSEE/SIREN sous la limite 30 req/min |
| 20h00 | `monitor:cron-digest` | Récap ntfy (lit `cron_runs`). No-op si `NTFY_TOPIC` vide |
| 21h00 | `bodacc:scan-year <année> --resume --refresh=2` | → `bodacc_scan` (**Vendeur + Cessions**). Année résolue par `date('Y')`, ré-évalué à chaque minute (`schedule:work` relance `schedule:run` en sous-processus) → bascule d'année automatique. ⚠️ `--refresh=2` obligatoire : sans lui le cron devient un no-op silencieux dès que l'année est marquée `done` |
| 22h00 | `vendeur:calculate-scores --force` | Recalcul **complet** des scores — **hebdo, dimanche**. C'est lui qui fait suivre le score à sa donnée : sans lui, une annonce `listings` (+20 pts), un bilan déposé ou un changement de barème n'atteint jamais une ligne existante. **~1 h 07 mesurées en prod** (226 155 SIREN, ~56/s) — très au-delà de la fenêtre 00h30 → 00h45, d'où le créneau du dimanche soir. ⚠️ Démarré à 22h, il finit vers **23h07** et chevauche donc le cron de 23h00, lui aussi dominical |
| 23h00 | `enrich:annuaire --missing-address --targets-only` | Reprises sans adresse — **hebdo**, dimanche. Garde `SCHEDULE_ENABLE_ANNUAIRE_TASKS` |
| 23h30 | `bodacc:enrich-sirene --year=<courante> --limit=10000 --delay=2000` | En amont du scoring vendeur (00h30) et du rebuild (00h45). `--delay` **mesuré**, voir §11 |
| **/4 min** | `admin:warm-status` | Réchauffage `/admin` — OPT-A1 |
| **/30 min** | `dashboard:warm` · `analytics:warm` · `vendeur:warm-acquereurs` · `carte:warm` | Réchauffages — OPT-R1 / R2 / V4 / Stratégie A |

**Désactivé** : `companies:enrich-inpi` (commenté dans `bootstrap/app.php`) — quota INPI basculé sur
le Module Cessions.

⚠️ Le TTL d'un cache réchauffé doit valoir **≥ 3× l'intervalle du cron** (≥ 2× pour `admin:warm-status`),
sinon il expire entre deux passages et un utilisateur paie le calcul à froid.

⚠️ `withoutOverlapping(n)` compte en **minutes**, pas en secondes — règle de dimensionnement en tête
de `bootstrap/app.php`, gel constaté en §9 Infra.

**Lire `cron_runs`** (table du récap `monitor:cron-digest`) :
- `ran_at` est en **UTC**, le planning en `Europe/Paris` — 2 h d'écart en été : un cron de 00h00 s'y
  lit `22:00` la veille. Sans cette clé, tous les horaires semblent décalés
- `ran_at` marque la **FIN** du run (`runInBackground()` écrit à `schedule:finish`) : `ran_at` − heure
  planifiée = durée réelle. C'est ainsi qu'ont été mesurées les durées ci-dessus, qui dimensionnent
  les verrous
- Une tâche bloquée par son verrou n'y écrit **rien** (`RecordCronRun` attend
  `ScheduledBackgroundTaskFinished`, qui ne vient jamais) : le récap la classe « non exécutée »,
  sans dire pourquoi

---

## 8. État Actuel (mesuré en base le 20 août 2026)

> ⚠️ **Les chiffres ci-dessous sont issus de requêtes SQL directes**, pas d'une estimation.
> **Re-mesurer avant de citer** — ce tableau a été périmé sur presque toutes ses lignes en huit jours.
> Les valeurs du 12/08 (374 058 `companies`, 35 254 `is_target`, 12 890 marchés publics) ne décrivaient
> déjà plus la base le 20/08.

| Métrique | Valeur |
|----------|--------|
| **Module Reprise** — Entreprises en procédure judiciaire | **42 944** (`is_target=true`, soft-deletes inclus) |
| **Module Vendeur** — Entreprises avec signaux pré-cession | **243 359** scores (`vendeur_scores`) / **227 832** lignes précalculées (`vendeur_potentiels` — reconstruite chaque nuit sur une fenêtre glissante de 24 mois), dont **35 608 sociétés de détention écartées du scope** (15,6 %) → **192 224** vendeurs réellement listés. ⚠️ C'est l'**absolu** des patrimoniales qui est stable, pas le ratio de périmètre : voir ADR-006 |
| Scores M&A calculés | **42 916** (99,9 % des `is_target`) |
| Valorisations | **28 438** (66,2 % des scorées) |
| Annonces BODACC (`bodacc_scan`) | **1 312 614** — dont **192 562 pour 2026, enrichies à 3,1 % seulement** (§8.1) |
| Entreprises (`companies`) | **237 925** — 182 267 `bodacc_sync` (passe vendeur du 26/05) + 55 658 `bodacc` |
| Données financières (`financial_data`) | **13 987 sociétés** (5,9 % de `companies`) · 52 840 lignes — INPI 44 709 + DataInfogreffe 8 131 · **0 ligne Pappers** |
| Dirigeants (`company_officers`) | 420 353 |
| Marchés publics (`public_contracts`) | **487 899** (155 860 actifs sur 7 118 SIREN) |
| **Annonces légales** (`listings`) | **1 702** (1 295 Transentreprise + 212 JAL + 195 Greffe) / 348 SIREN résolus (Greffe 188 + JAL 156 ; Transentreprise 4) |
| **Presse M&A** (`ma_news`) | **1 039 articles**, 30 SIREN résolus (2,9 % — la résolution n'a pas suivi le volume) |
| Familles NAF | **25** — définies dans `resources/naf/familles.json` (partagé PHP/TS). Août 2026 : 5 éclatements métier (hôtellerie/restauration, automobile sorti du gros, logiciel_it/médias, vétérinaires→santé), puis la division 56 en trois (traditionnelle 56.10A / rapide 56.10C / débits de boissons 56.30Z). Le critère est « ce qui se valorise et s'achète de la même façon », pas le rangement INSEE |
| Formalités INPI | Import stock RNE effectué (avr 2026) : date_naissance_dirigeant + capital → bodacc_scan + companies + company_officers |

**Taux de valorisation (67,9 %) expliqué :** la méthode « multiples effectifs » est la seule toujours
disponible. Les méthodes CA et patrimoniale exigent des données financières rattachées à `companies` —
voir le trou de jointure ci-dessous.

### 8.1 ⚠️ Couverture d'enrichissement par année — piège majeur

`bodacc_scan` n'est **pas homogène dans le temps**. Le backfill historique 2022-2023 n'a jamais reçu
l'enrichissement SIRENE, contrairement à 2024-2025 :

| Année | NAF | Effectifs | Date création | Capital | Enrichi |
|-------|-----|-----------|---------------|---------|---------|
| **2026** | **3,1 %** | 1,4 % | 1,4 % | 0,5 % | **3,1 %** |
| 2025 | 99,9 % | 98,8 % | 99,7 % | 76,3 % | 100 % |
| 2024 | 99,9 % | 99,9 % | 99,8 % | 78,9 % | 100 % |
| 2023 | 40,7 % | 27,5 % | 27,5 % | 80,1 % | 100 % |
| 2022 | 42,3 % | 27,7 % | 27,7 % | 79,0 % | 100 % |

> ⚠️ **2026 est le trou du moment, et il est neuf.** L'année n'a été scannée que les 17–19/08/2026
> (189 k lignes d'un coup) ; le cron d'enrichissement de 23h30 ne peut absorber qu'environ
> 1 700 SIREN/h (§11). Conséquences mesurées le 20/08 : **93,9 %** des vendeurs dont le dernier
> signal est en 2026 tombent en `autres_non_classe` (contre 0,5 % en 2024-2025), et **64,6 %** des
> cessions 2026 n'ont pas de code NAF. Tout filtre secteur exclut donc 2026 en pratique.
> Rattrapage : `bodacc:enrich-sirene --year=2026 --priority --delay=2000`, en continu hors cron —
> 111 176 SIREN prioritaires sur 188 751.
>
> ℹ️ 2022-2023 progressent (16,6 % → ~41 % de NAF au 20/08) mais leur `enriched_at` est à 100 % :
> les lignes restantes ont reçu une réponse SIRENE sans `uniteLegale` exploitable, elles ne
> repasseront pas d'elles-mêmes.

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

Concentration sectorielle : la division 56 pesait **26 % des cessions** à elle seule — au-delà du
seuil où une famille cesse de discriminer. Éclatée en trois métiers (août 2026), la tête de
distribution retombe à **restauration traditionnelle 11,3 % · rapide 8,0 % · débits de boissons
6,3 %**, au niveau du commerce de détail (8,3 %). Ce périmètre **n'est pas représentatif de la PME
française** et ne couvre que les **fonds de commerce** (les cessions de parts et d'actions sont
absentes du BODACC).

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
   (`health_status='unknown'`, `source='bodacc_sync_cession'` — identifiable et réversible
   **depuis le 20/08/2026 seulement** : l'ENUM refusait cette valeur, cf. §8.5)
2. `datainfogreffe:import-chiffres-cles` relancé → **663 359 exercices importés** (les CSV
   `storage/app/datainfogreffe/` étaient toujours sur le disque)

| Métrique | Avant | Après (12/08) | **Aujourd'hui (20/08)** |
|----------|-------|---------------|-------------------------|
| `companies` | 229 996 | 374 058 | **237 925** |
| Sociétés avec financiers | 13 987 (6,1 %) | 90 780 (24,3 %) | **13 987 (5,9 %)** |
| **Acquéreurs avec CA** | 528 (0,3 %) | 33 581 (21,6 %) | **jointure retombée à 7,4 %** |

> 🔴 **Ce correctif n'est PLUS en base — vérifié en local ET en prod le 20/08/2026.** La jointure
> acquéreurs → `companies` est revenue à **7,4 %** (13 332 / 178 982 en prod) et `financial_data`
> source `datainfogreffe` à **8 131 lignes** au lieu de 663 359. La colonne « Après » ci-dessus
> décrit un état atteint puis perdu, pas l'état courant. Les CSV sont toujours sur le disque : la
> passe est rejouable telle quelle — voir §9, « Actions PROD en attente ».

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

### 8.5 ⚠️ Champs à ne pas lire naïvement

Pièges vérifiés en base. Chacun a déjà produit un bug ou une analyse fausse — les relire avant
d'écrire un filtre, un tri ou un indicateur.

| Champ | Le piège | Règle |
|-------|----------|-------|
| `public_contracts.uid` (source DECP) | La source publie une poignée d'identifiants où `1.7976931348623157` (`DBL_MAX`) est déroulé en entier, jusqu'à **332 caractères** pour une colonne en `varchar(100)`. Mesuré le 20/08/2026 : **20 lignes sur 3 240 022**, la première à **83,11 %** du fichier — l'upsert levait `1406 Data too long` et les 17 % restants n'étaient jamais lus | Ne pas élargir la colonne : ce ne sont pas des identifiants longs, ce sont des identifiants cassés. `decp:import` les écarte et les compte. ⚠️ Le bilan annonce **2** écartées, pas 20 : la garde est en aval du filtre SIREN |
| `companies.source` | ENUM à 4 valeurs. **Toute comparaison à un littéral ABSENT de l'énumération matche la valeur d'erreur `''`** — MySQL convertit le littéral inconnu en index 0. Jusqu'au 20/08/2026 la colonne valait `enum('bodacc','manual')` alors que `bodacc:sync-vendeurs` y écrivait `bodacc_sync` / `bodacc_sync_cession` via `INSERT IGNORE` : 182 267 lignes portaient `''`, et `source='xxxxx'` rendait **exactement le même compte** que `source='bodacc_sync_cession'`. C'est ce piège qui a rendu faux un contrôle de production lors du check du 20/08 | Après un `1265 Data truncated` silencieux, **compter aussi une valeur bidon** : si elle rend le même nombre, la colonne stocke la valeur d'erreur. `CompaniesSourceEnumTest` garde l'écart entre l'ENUM et ce que la commande écrit |
| `companies.effectifs` | `0` **ne veut pas dire « aucun salarié »** mais « non renseigné » — 55 % des reprises, 71 % des vendeurs | Ne jamais filtrer `>= 0` ; les tranches partent de **1**. Masquer « 0 sal. » à l'affichage |
| `companies.effectifs` (haut) | Dérivé d'une **tranche INSEE**, dont le maximum est 10 000 : des valeurs à 250 001 sont apparues sur des boulangeries | `TrancheEffectif::maxPlausible()`, lu par l'**affichage, le tri ET le filtre** — un plafond connu du seul affichage laissait la page 1 du tri décroissant entièrement vide, et la tranche ouverte « 250+ » ramenait une boulangerie à 250 001 salariés |
| Âge du dirigeant | Les stats d'âge du **Module Cessions** décrivent les **REPRENEURS** (~41 ans), pas les cédants — le SIREN d'une cession est celui de l'acheteur (§8.3) | Le repère « en âge de vendre » est `AgeDirigeantCriterion` : **zone de cession 60-70 ans**, critère le plus lourd du score vendeur (**30 pts / 100**). Seuils centralisés dans `App\Support\AgeDirigeant` (55/60/70, plausibilité 18-110) |
| Âge du dirigeant (affichage) | Pas de badge de zone sur les **reprises** — l'entreprise est déjà en procédure, l'âge n'y prédit plus rien (`OpportunityScorer` n'a aucun critère d'âge) | Badge sur les **vendeurs seulement** |
| `difficulty_reasons.reason` | L'enum de la colonne (9 valeurs) et `LegifranceService::DIFFICULTY_KEYWORDS` (le seul qui écrit) ne coïncident pas : `fraud` et `operational_failure` sont détectés mais **refusés par MySQL** (`1265 Data truncated`). En base : 3 valeurs seulement — `insolvency`, `liquidity_crisis`, `debt_burden` | Ne pas déduire le vocabulaire réel de l'enum ni du service — le lire en base. `CriteresVocabulaireTest` ne garde que les listes de `app/Services/Scoring/` : `DIFFICULTY_KEYWORDS` reste hors périmètre tant que l'écart n'est pas tranché (§9) |
| `listings.secteur_raw` | NULL sur 100 % des JAL et Greffe, **recopie le titre** sur 90/107 Transentreprise | Inexploitable comme secteur — ne pas l'afficher en colonne |
| Commune des annonces JAL | Non publiée (le champ porte « Rhône », « Hauts-de-Seine ») → position **départementale** | Marqueur `~` à l'affichage : c'est un département, pas une adresse |
| `[ND]` / `[NON-DIFFUSIBLE]` | Valeurs INSEE littérales dans les noms et adresses ; remontent en tête d'un tri ascendant | `cleanText` à l'affichage + garde « valeurs manquantes en fin » au tri |
| `code_postal` de `vendeur_potentiels` | `char(2)` — c'est un code **département**, pas un code postal | Ville figée au rebuild dans la colonne `ville` |
| **Tout chiffre lu dans `vendeur_potentiels`** | La table est un **instantané**, pas une vue : elle ne reflète `bodacc_scan` que jusqu'au dernier `vendeur:rebuild-potentiels`. Mesuré le 18/08/2026 : 58 459 annonces `modification` (mars→août) étaient arrivées **après** le rebuild de la nuit → la table accusait **5 mois de retard**, 166 830 lignes contre 225 936 au recalcul (+33,7 %), et le ratio patrimonial affichait 21,3 % au lieu de 15,7 %. Le cron n'était pas en faute : la donnée est arrivée après lui | Avant de citer un chiffre, comparer `MAX(dernier_signal)` de `vendeur_potentiels` à `MAX(date_publication)` de `bodacc_scan` (`type_annonce='modification'`). Deux ADR ont publié des ratios faux faute de ce contrôle |
| `sirene_entreprises.date_creation` | **617 dates dans le FUTUR** (max mesuré 24/07/2027). Le tri par défaut de la page « Entreprises actives » étant `date_creation DESC`, elles occupent les ~40 premières pages : le module s'ouvre sur des entreprises « créées » l'an prochain | Ne pas conclure à un bug d'affichage : une immatriculation à date d'effet future existe réellement chez l'INSEE, et **aucune ligne n'est exclue** (ce serait une décision produit). La source « Marché » de la carte d'accueil contourne le problème **par son tri**, `effectif_approx DESC` — voir la ligne ci-dessous. `/entreprises-actives` garde `date_creation DESC` |
| `sirene_entreprises.date_creation` | **4 dates nulles** sur 4,3 M — assez pour occuper la tête d'un tri croissant, pas assez pour justifier la garde « valeurs manquantes en fin » : posée en tête d'`ORDER BY`, elle rendrait l'index inutilisable sur toute la table (`PATTERNS.md` §6 Technique 6) | Arbitrage **délibéré** : `date_creation` reste hors de `SireneRepository::NEEDS_MISSING_LAST`. 4 lignes « — » en tête du tri croissant sont le prix de l'index — ne pas « corriger » sans remesurer les deux |
| `sirene_entreprises.raison_sociale` | **972 raisons sociales commencent par une ponctuation** (« - = 3D SIS = - », « - 82C », « & … »). Un tri alphabétique croissant ouvre donc sur ~65 pages avant d'atteindre « A » — le même défaut que le tri par date, pour une autre raison | Ne pas choisir `raison_sociale asc` comme tri **par défaut** d'une liste. Sur la source « Marché » de la carte d'accueil, le défaut est **`effectif_approx DESC`** : il évite les deux pièges d'un coup, répond à la question de la vue (« qui occupe ce marché » → les plus gros employeurs du périmètre), et n'exige aucune garde « valeurs manquantes en fin » (en décroissant, les 73 % de lignes à 0 se rangent d'elles-mêmes en queue) → l'index reste utilisable, 20 ms |
| `sirene_entreprises.effectif_approx` | `0` recouvre **deux** tranches INSEE distinctes — `NN` (non employeur) et `00` (0 salarié) — soit 73,3 % de la table | Les sélectionner par la tranche « Sans salarié » (`min = max = 0`). ⚠️ En JS, `0` est falsy : tester les bornes avec `hasBound()`, jamais `\|\|` |
| `sirene_entreprises.categorie_entreprise` | NULL sur **37,9 %**, très inégalement : 32 % des SAS, 42 % des SARL, **74 % des SA** | Filtrer sur PME/ETI/GE **exclut** ces lignes. Option « Non renseignée » (sentinelle `NC` → `IS NULL`) + avertissement de couverture affiché |
| `sirene_entreprises.categorie_juridique` | La table est importée en périmètre `commerciales` : elle ne contient **aucune société civile** (0 code `65xx`), et ne couvre que **11,5 %** des SIREN en NAF 68.20B. Y chercher les SCI ne ramène rien — sans erreur | La catégorie juridique du périmètre vendeur se lit sur **`bodacc_scan.forme_juridique`** (100 % de couverture). Élargir SIRENE à `--perimetre=morales` ajouterait 1,9 M de SCI et 1,2 M d'associations au Module « Entreprises actives » — décision produit, pas un correctif |
| `bodacc_scan.raison_sociale` | **Vide sur 99,8 % des lignes** — `parseAnnonce()` lit `denomination` / `nomprenom`, or l'API BODACC envoie **`commercant`**. Mesuré sur `scan_year=2025` : 0 payload porte `denomination`, 279 573 portent `commercant` | Le nom se lit sur `bodacc_raw.fields.commercant`, comme le fait déjà `RebuildVendeurPotentielsCommand`. Écart non corrigé (§9) |
| `bodacc_scan.bodacc_raw` | Colonne de type **JSON** : MySQL la collationne en binaire, donc tout `LIKE` dessus est **SENSIBLE À LA CASSE**, contrairement au reste de la base. Mesuré sur la fenêtre de `DissolutionAmiableCriterion` : `LIKE '%dissolution%'` ramène 38 082 lignes sur les 55 632 qui contiennent le mot | Comparer sur `LOWER(bodacc_raw)` — appliqué depuis août 2026 dans `DissolutionAmiableCriterion` et `VendeurRepository::getDissolutionDetail()`. ⚠️ `JSON_UNQUOTE(JSON_EXTRACT(...))` est **aussi** collationné en binaire : même garde requise. Mesuré sur les mots de `getSignaux()` (`administrat`, `capital`, `siège`) : 1, 2 et 0 lignes d'écart — négligeable, laissé tel quel |
| `bodacc_scan.forme_juridique` | Contient le **code INSEE à 4 chiffres** (`6540`, `5710`), pas un libellé — le nom de la colonne suggère l'inverse | Traduire via `config/formes_juridiques.php` (254 codes). ⚠️ Le préfixe `65` (sociétés civiles) n'est **pas** homogène : il contient aussi des SCP de notaires (13,9 salariés de moyenne), des SCP d'avocats et des exploitations agricoles EARL/SCEA — de vraies cibles. Passer par `App\Support\SocietePatrimoniale`, jamais par un `LIKE '65%'` |

**Couverture par couche** (carte d'accueil) — un filtre dont une couche n'a pas la donnée **exclut
cette couche**, il ne la laisse pas passer non filtrée :

| Filtre | Reprises | Vendeurs | Annonces | Marché (tableau seul) |
|--------|----------|----------|----------|----------------------|
| Code NAF / secteur | 100 % | 84 % | **non classables** (58 codes atteignables sur 501) → exclues | **100 %** |
| Effectifs | 45 % | 29 % | 4 % → exclues | 27 % |
| Âge du dirigeant | 89 % | 72 % | 0,6 % → exclues | **0 %** → exclu |
| Département | — | — | — | 78 % (944 k lignes sans siège rattaché) |

⚠️ La source **Marché** (stock SIRENE, 4,3 M de lignes) n'est pas une 4ᵉ couche : elle n'existe que
dans le **tableau**, et elle est **exclusive** des trois autres — 23× leur volume réuni, recoupement
possible avec les vendeurs, et sa seule date est la **création** de l'entreprise là où les autres
datent un événement. Voir `app/Http/Controllers/CLAUDE.md`.

⚠️ **Les 3 couches n'ont pas la même fraîcheur** (annonces scrapées quotidiennement, reprises et
vendeurs par lots) : un tri par date remplit donc les premières pages d'annonces. État réel des
données, pas défaut de la fusion — la date la plus récente de chaque couche est affichée sous les
filtres.

⚠️ **Écart carte ↔ tableau, connu et assumé** : les cercles ne somment que les entités **localisables**
(code postal exploitable). Le tableau des reprises annonce ~35 254 là où les cercles somment ~33 014.

---

## 9. Dette Technique Ouverte

> Items non encore résolus. Historique des dettes résolues → `git log`

### Sécurité — Critique / Haute priorité
- **Credentials DB hardcodés** dans `docker-compose.yml` (`root`/`root`) — à déplacer en `.env`
- **Pas de vérification d'autorisation** dans `CompanyEnrichmentController::show()` — n'importe quelle session peut lire les détails d'enrichissement

### Logique Métier
- **`CompanyQualifier` : la priorité de gravité ne joue qu'à l'intérieur d'une annonce.** Les
  annonces SONT triées par date décroissante et la plus récente gagne — la formulation précédente
  de cette dette était fausse. Ce qui manque : entre deux annonces, seule la date compte, si bien
  qu'une sauvegarde récente écrase une liquidation antérieure. La constante `PRIORITY`, qui décrit
  l'autre règle, n'est appelée **nulle part**. Comportement figé par `CompanyQualifierTest`
  - ⚠️ Corollaire : une annonce **sans date valide** reçoit le timestamp 0, donc se range en
    dernier — elle décide encore si elle est seule, jamais face à une annonce datée
- **`CompanyQualifier::analyzeJsonContent()` ne sert à rien** — ses deux appelants concatènent
  déjà `content` **brut** dans le texte cherché avant de l'appeler ; elle ne fait qu'en
  ré-extraire des morceaux. Mesuré : la neutraliser (`return ''`) laisse **les 108 tests verts**.
  ~45 lignes à supprimer, mais c'est une modification de service : à faire à part
- **`LegifranceService` écrit deux raisons que l'enum refuse** (`fraud`, `operational_failure`) →
  `1265 Data truncated`, l'`updateOrCreate` lève, la boucle s'interrompt et **les raisons restantes
  de cette entreprise sont perdues** (l'ordre de détection place `market_loss` après
  `operational_failure`). Mesuré : **64 enrichissements marqués `failed`** pour 49 283 réussis.
  Deux issues, aucune neutre : élargir l'enum par migration (les raisons apparaissent → le score
  `DifficultyCriterion` de ces entreprises baisse) ou retirer les deux clés du service (les autres
  raisons cessent d'être perdues). **Décision produit.**
- **`parseAnnonce()` ne remplit jamais `raison_sociale`** — il cherche `denomination`, l'API
  envoie `commercant` (§8.5). 99,8 % des 1,3 M de lignes sont concernées ; le contournement vit
  déjà en aval (`COALESCE(…, commercant)` dans `RebuildVendeurPotentielsCommand`). Corriger
  réécrirait la colonne sur toute la table → décision produit. Comportement figé par
  `BodaccScanServiceTest`
- ✅ **`scoring:recompute-levels` a été passé.** Contrôlé le 20/08/2026 : les quatre niveaux sont
  peuplés (`low` **8 801**, `medium` 15 969, `good` 10 951, `excellent` 7 195) — le filtre « Faible »
  rendait 5 entreprises avant la passe. À relancer après tout déplacement de borne dans
  `App\Support\NiveauOpportunite`, le niveau étant DÉRIVÉ du score mais STOCKÉ
- ✅ **Le bonus « dissolution amiable » ratait 31,5 % des cas — corrigé (août 2026).** Le
  `LIKE '%dissolution%'` portait sur une colonne JSON, donc en casse sensible (§8.5) : 38 082 lignes
  matchées sur 55 632. Passé à `LOWER()`, dans le critère **et** dans
  `VendeurRepository::getDissolutionDetail()` — sans ce second, le score aurait accordé ses 12 points
  pendant que la fiche n'affichait aucune dissolution. Figé par `ScorersGoldenTest`
  (cas `dissolution|majuscule`).
  ⏳ **Reste le rattrapage en prod** : les scores ne bougeront qu'à la passe
  `vendeur:calculate-scores --force` du dimanche 22h. **11 569 SIREN déjà scorés** gagneront
  12 points — le classement de la page Vendeurs en sera rebattu
- **Deux défauts mineurs du scoring, figés au golden plutôt que corrigés** : `TimelineCriterion`
  affiche un flottant brut (« il y a 24.016129032258 mois ») dans un `details` rendu à l'écran ; et
  `OpportunityScorer::calculateConfidence()` compte les relations via `relationLoaded()`, si bien
  que la **confiance dépend de l'eager loading de l'appelant** — `high` depuis
  `scoring:calculate` (qui précharge), `medium` pour la même entreprise en appel direct
- ✅ **`SecteurCessionCriterion` — barème dérivé des volumes le 18/08/2026.** Les deux listes en
  opt-in sont devenues une carte **exhaustive** des 25 familles, et `CriteresVocabulaireTest`
  vérifie l'égalité avec `config('naf.familles')` dans les deux sens : une famille non classée fait
  désormais échouer un test au lieu de tomber au plancher en silence.
  ⏳ **Reste le rattrapage en prod**, à faire **seul, hors déploiement** — il change le classement
  de la page Vendeurs. Mesuré sur les 225 996 SIRENs, ancien et nouveau barème dans la même passe :
  **79 230 scores secteur changent (35,1 %)**, **17 864 changent de niveau (7,90 %)**, et
  `tres_probable` passe de **2 001 à 575 (−71 %)**. `immobilier` pèse 35 769 des 79 230 affectés :
  c'est lui, à 10/10, qui poussait les SCI en tête de liste — cohérent avec ADR-006, qui avait
  mesuré 76,6 % de patrimoniales parmi les « très probables ».
  ⚠️ Le chiffre de **39 221** qui figurait ici comptait les vendeurs des 4 secteurs de l'ancienne
  hypothèse (restaurer les 5 libellés de division) : le périmètre réellement touché est **le
  double**, parce que `immobilier`, `services_entreprises` et `transport_logistique` **perdent**
  des points en plus des quatre qui en gagnent.
- **Les scores vendeurs ne reflètent plus les critères : 84,6 % datent du 28/05/2026.** Mesuré le
  18/08 : **183 738 des 217 238 lignes de `vendeur_scores`** n'ont pas bougé depuis, alors que
  `vendeur:calculate-scores` tourne chaque nuit (00h30). Le symptôme le plus net est
  le critère secteur. ⚠️ **Le dimensionnement qui figurait ici (7 327 scores faux, 842 changements
  de niveau) reposait sur une prémisse fausse** — il affirmait que `services_entreprises` « vaut
  6 pts dans l'ancienne comme dans la nouvelle version », alors que le barème lui donne **3**.
  Re-mesuré le 18/08/2026 en comparant le `secteur_cession.score` STOCKÉ dans `vendeur_scores.details`
  au barème actuel, sur les 157 609 scores joignables à `vendeur_potentiels` (hors patrimoniales) :
  **45 317 composantes secteur fausses (28,8 %)** — 28 521 qui gagneront des points, 16 796 qui en
  perdront, pour un delta cumulé quasi neutre (+9 189 pts). Six fois plus que l'estimation d'origine.
  ⚠️ **Cause établie le 18/08/2026, et ce n'est pas un cron cassé.** Sans `--force`,
  `CalculateVendeurScoresCommand` pose `leftJoin('vendeur_scores')->whereNull('vs.siren')` : elle ne
  traite **que les SIREN dépourvus de score**. Le cron de 00h30 la lance sans `--force`, donc un
  SIREN déjà scoré n'est **jamais** repris. Mesuré : **217 237 des 217 238 lignes ont
  `created_at` = `calculated_at`** — une seule a été recalculée depuis sa création. La table est
  **append-only en pratique**, et le score est un instantané pris à la découverte du SIREN.
  ⚠️ La portée dépasse donc le critère secteur : **aucun** changement de barème, de seuil
  (`AgeDirigeant`), de classement NAF, ni **aucune donnée arrivée depuis** (annonce `listings`
  = +20 pts, bilan déposé, dissolution) n'atteint un score existant. La table des crons (§7) laisse
  croire l'inverse. Décider si le score doit **suivre** sa donnée (passe `--force` périodique, ou
  invalidation ciblée quand une source bouge) ou rester un instantané **assumé et daté à l'écran**.
  ✅ **Tranché et implémenté le 18/08/2026** : le score doit SUIVRE sa donnée → passe `--force`
  **hebdomadaire, dimanche 22h** (`bootstrap/app.php`), **~1 h 07 mesurées en prod**. Le créneau du dimanche soir
  évite de comprimer la fenêtre 00h30 → 00h45.
  ⏳ **Reste le rattrapage du stock en prod** — un `--force` ponctuel, à faire **seul**, hors
  déploiement : il change le classement de la page Vendeurs. Mesuré sur 1 000 lignes réellement
  recalculées : **13 changements de niveau, 70 de score, dont 29 seulement imputables au critère
  secteur** — les 41 autres viennent de données arrivées depuis (âge du dirigeant, signaux, annonces,
  bilans). ⚠️ L'estimation de 842 ci-dessus n'isolait que le critère secteur : **le volume réel est
  plus élevé**
- ⚠️ **Le défaut est de FAMILLE, pas propre au score vendeur : un calcul périodique écrit en
  `doesntHave(...)` / `whereNull(...)` ne suit jamais sa donnée.** Il ne traite que les entités
  *dépourvues* de résultat, si bien qu'un changement de barème, de seuil ou de source n'atteint
  jamais une ligne déjà écrite — et la table des crons (§7) laisse croire l'inverse, puisqu'elle
  tourne « avec succès » chaque nuit. Trois occurrences trouvées, toutes tranchées :

  | Calcul | Sélection | Décision |
  |---|---|---|
  | `vendeur:calculate-scores` | `leftJoin` + `whereNull('vs.siren')` | passe `--force` **hebdomadaire** (1 h 07) |
  | `valuation:calculate` | `doesntHave('valuation')` | passe `--force` **quotidienne** (1 min 40) — 652 valorisations privées du bonus marchés publics, dont 303 au palier ×1,30 |
  | `scoring:calculate` | saute les entreprises déjà scorées | assumé : le score est juste, seul le **niveau** dérivait → `scoring:recompute-levels` |

  **Règle** : avant d'ajouter un calcul périodique, décider explicitement s'il doit suivre sa donnée
  (passe `--force` dimensionnée et planifiée) ou rester un instantané — et, dans ce second cas, le
  **dater à l'écran**. Le coût réel se mesure sur une passe qui ÉCRIT : `--dry-run` saute les
  écritures et sous-estime d'un facteur 15 (mesuré sur `valuation:calculate`)
- **Gravité des difficultés réduite à `insolvency`** — `fraud` et `management_failure` étaient des
  branches mortes (§8.5). Les seules autres raisons présentes en base sont `liquidity_crisis`
  (6 401) et `debt_burden` (685) ; les y étendre est une décision produit, pas un correctif
- ⏳ **`bodacc:enrich-inpi` ne produit plus rien — cadence à trancher.** L'INPI bannit l'IP après
  **45 SIREN (~90 requêtes)**, mesuré le 19/08/2026, là où `--session-size=200` suppose un seuil de
  230 : le run est coupé avant d'atteindre sa pause, 7 jours de `failed` consécutifs. L'API elle-même
  est saine (3 SIREN enrichis sans erreur hors fenêtre de blocage). La durée du bannissement n'est pas
  mesurée, et à ce rythme l'objectif de 5 000 SIREN/jour est **hors d'atteinte** — quelques centaines
  au mieux, sur 1,1 M à enrichir. Décision produit : accepter un enrichissement partiel priorisé,
  changer de source, ou demander un accès applicatif à l'INPI. Le plancher de `--session-size` est
  descendu à 5 pour que toute cadence sûre reste exprimable
- **`bodacc:enrich-inpi` retient des SIREN qu'il va sauter** — `bodacc_scan` porte plusieurs lignes
  par SIREN : la commande sélectionne dès qu'**une** ligne a `inpi_enriched_at IS NULL`, puis
  `InpiEnrichmentService::enrichSiren()` rejette si **une autre** est enrichie. Mesuré le 19/08/2026 :
  **250 SIREN sur 5 000 (5 %)**. Le correctif (`GROUP BY siren HAVING COUNT(inpi_enriched_at) = 0`)
  coûte 333 ms contre 185 ms, mais impose de réécrire le comptage en sous-requête sur 1,3 M de lignes.
  ⚠️ Ne **pas** tenter le `NOT EXISTS` corrélé : mesuré à **14,5 s** (`PATTERNS.md` §6). Laissé en
  l'état — 5 % d'un budget que le bannissement ci-dessus plafonne de toute façon
- **`decp:import` injoignable depuis la prod** — `www.data.gouv.fr` répondait `Connection refused` sur
  ses trois IP, depuis le VPS **comme depuis l'hôte** (19/08/2026) ; les autres sorties HTTPS du
  serveur fonctionnent. Même signature que le bannissement INPI. À revérifier depuis un autre réseau
  avant de conclure à un blocage d'IP — un échec affiche désormais l'erreur curl au lieu de « HTTP 0 »

> ✅ **Effectifs aberrants — nettoyés en prod le 18/08/2026.** L'`UPDATE companies SET effectifs = 0
> WHERE effectifs > 10000` a été rejoué ; contrôle après coup : **0 ligne restante**. Le plafond
> `TrancheEffectif::maxPlausible()` (§8.5) garde le code contre une réapparition, et depuis le
> 19/08/2026 **l'écrivain aussi** : `datainfogreffe:import-chiffres-cles --update-companies` lisait
> `Effectif 1`, un champ libre du CSV, sans aucune borne — c'est l'origine mesurée des 24 lignes.

### ⏳ Actions PROD en attente (check du 20/08/2026)

Le code est déployable ; ces trois opérations touchent la **donnée** et se font une par une, hors
déploiement. Ordre imposé — chacune conditionne le rendement de la suivante.

| # | Opération | Attendu |
|---|-----------|---------|
| ① | `bodacc:sync-vendeurs --type=cession_fonds --months=0` **puis** `datainfogreffe:import-chiffres-cles --update-companies` | La jointure acquéreurs → `companies` passe de **7,4 %** (13 332 / 178 982, mesuré en prod) à ~21,6 %, et `financial_data` source `datainfogreffe` de **8 131** à ~663 000 lignes (§8.3). ⚠️ Vérifier d'abord que les 3,4 Go de CSV sont sur le VPS |
| ② | `decp:import --force` | Dépend de ① — l'import ne garde que les titulaires présents dans `companies`. En local après correctif : 3 240 020 lignes lues, **487 899** contrats. ⚠️ data.gouv.fr refusait les connexions du VPS le 19/08/2026 (§9 Logique Métier) |
| ③ | `bodacc:enrich-sirene --year=2026 --priority --delay=2000`, en continu (`nohup`), hors cron | Dépoisonne 2026 : **111 176 SIREN prioritaires** sur 188 751. La fenêtre nocturne de 1 h 30 ne peut structurellement pas absorber 180 000 SIREN à 1 700/h |

Le rattrapage `valuation:calculate --only-targets --force` n'est **plus** une action manuelle : le
cron quotidien de 01:00 le fait désormais (§7). Joué en local après ② : 657 valorisations privées du
bonus → **0**.

### Infra
- ✅ **`memory_limit` — résolu en prod, l'était moins en local.** `docker/Dockerfile.prod:57` **copie**
  `docker/php/uploads.ini` dans l'image, et `app` comme `scheduler` tournent sur cette même image :
  vérifié en ligne le 20/08/2026, **512M des deux côtés**, `uploads.ini` bien présent dans
  `conf.d/` (donc dans l'image, pas un drop-in à chaud perdu au prochain `up`).
  ⚠️ **C'est le LOCAL qui divergeait** : `docker-compose.yml` ne montait le fichier que sur `app`,
  et `docker/Dockerfile` (local) ne le copie toujours pas. Le scheduler local tournait à 128M —
  `vendeur:warm-acquereurs` y échouait **48 fois par jour** alors qu'il passe en 18 s en prod.
  Corrigé le 20/08 par un montage sur le service `scheduler`.
  ⚠️ **Leçon** : trois « bugs de production » de ce check n'existaient qu'en local. Un
  environnement local qui diverge de la prod ne fait pas que rater des bugs — il en **invente**.
- ✅ **Cron en `root` vs web en `www-data` — corrigé.** Le `scheduler` tourne en `www-data`
  (`docker-compose.prod.yml`), et `deploy.sh` normalise la propriété du volume de logs à chaque
  déploiement — le conteneur `app` reste en `root` pour php-fpm, donc un `docker exec … php artisan`
  lancé à la main recréerait sinon le problème en sens inverse.
- ✅ **Logs de prod effacés à chaque déploiement — corrigé.** `storage/logs` vivait dans le
  conteneur : le `docker compose down` de `deploy.sh` le recréait à vide. Volume `app_logs` partagé
  `app` ↔ `scheduler`. ⚠️ Les tâches tournent en `runInBackground()`, donc leur sortie part dans
  `/dev/null` : **`docker logs` ne montrera jamais l'erreur d'un cron**, seul `storage/logs/laravel.log` l'a.
- ⚠️ **`withoutOverlapping()` compte en MINUTES** (Laravel : `expiresAt * 60`), et le verrou survit
  au process. Les valeurs de `bootstrap/app.php` avaient été écrites comme des secondes : `3600`
  valait **60 h**, `18000` 12,5 jours, `10800` (sur `bodacc:scan-year`) 7,5 jours. Un run tué
  (déploiement, OOM, SSH coupé) gelait donc sa commande pendant des jours, **sans jamais apparaître
  en échec** (§7, « Lire `cron_runs` »). Mesuré en août 2026 : `enrich:annuaire` gelée 2 jours,
  `bodacc:reenrich-cession-naf` jusqu'à 14 jours.
  Corrigé : chaque verrou borné au-dessus de la durée mesurée et sous l'intervalle entre deux
  passages ; les tâches plus fréquentes que quotidiennes portent une valeur explicite (5 min pour
  `admin:warm-status`, 10 min pour les 4 réchauffages `*/30`). Le défaut nu (1 440 min) reste
  accepté sur les tâches quotidiennes, où un gel coûte exactement un passage. `deploy.sh` libère
  tous les verrous à chaque déploiement (`schedule:clear-cache`, scheduler arrêté).
  ⏳ Le contrôle manque encore à `monitor:cron-digest` : `schedule:list | grep Mutex`, ou
  `SELECT \`key\`, FROM_UNIXTIME(expiration) FROM cache_locks` (cf. `DEPLOY.md`)

### Tests — ✅ suite verte, dette résiduelle nulle
- ✅ **La suite tourne sans risque** : connexion `testing` dont le nom de base est un LITTÉRAL
  (`laravel_testing`), donc hors de portée du `DB_DATABASE=laravel` du conteneur — qui battait
  `.env`, `.env.testing` **et** les `<env>` non forcés de `phpunit.xml`. Garde-fou dans
  `Tests\TestCase` : tout test `RefreshDatabase` **refuse de démarrer** si la base connectée n'est
  pas une base de test. ⚠️ `force="true"` reste proscrit (c'est lui qui a vidé 37 tables le
  17/08/2026), et `.env.testing` **ne marche pas ici** — mesuré. Détail : [`tests/CLAUDE.md`](tests/CLAUDE.md) §1.
- ✅ **139 tests verts, 0 échec, 28 ignorés** (départ : 79 passés / 38 échoués). Les 28 ignorés
  portent sur des fonctionnalités Fortify **désactivées volontairement**, et leur ignorance est
  conditionnée à l'**absence réelle** d'une route ou d'une liaison : réactiver une fonctionnalité
  fait reprendre ses tests toute seule.
- ⚠️ **Ce que ce chantier a appris sur la doc elle-même** : `tests/CLAUDE.md` portait DEUX
  diagnostics faux, qui concluaient tous deux « ces tests sont périmés, laissez-les rouges ». Les
  13 échecs `BodaccScanServiceTest` avaient **quatre** causes, pas une ; les 4 échecs INPI ne
  tenaient pas à des identifiants manquants mais à un `Http::fake()` posé sur un connecteur Saloon.
  Un test rouge ancien n'a pas une cause — lire les messages un par un avant de résumer.

### NAF — millésime 2025
- **`sirene:recompute-familles` reste à écrire** : basculer au millésime 2025 suppose de relire
  `code_naf_25` et de **reclasser**. La migration d'août 2026 ne faisait que *traduire* 19 libellés
  en slugs — autre problème. Point d'entrée : `ImportSireneUnitesLegalesCommand`. Cf. ADR-005.

### Code Quality
- **TODO non résolus** dans `CompanyEnrichmentController` (lignes `court_name`, `case_number` → null)
- **Idiomes de filtre côté front** — `react-select` est désormais encapsulé dans le seul
  `components/common/FilterSelect.tsx` (`FilterSelect` + `FilterMultiSelect`). Restent **11 fichiers**
  en `<select>` natif et **1** en `ui/select` Shadcn : ces champs n'ont besoin ni de recherche ni de
  multi-sélection, la convergence n'est pas prioritaire (cf. skill `front`)
- **Codes postaux non diffusibles** — normalisation globale jamais faite ; déborde sur Analytics et le
  Module Vendeur

---

## 10. Ce Qui Reste à Faire

> Historique des features réalisées → `git log`

### Court terme
- [x] **Export CSV du tableau de la carte d'accueil** — fait (août 2026), `GET /export.csv`.
      ⚠️ Un mode « charger plus » avait été **écarté après analyse** : en vue fusionnée il n'existe pas
      de « suite » — produire la tranche N impose de redemander à chaque couche ses `N × 30` premières
      lignes et de refaire la fusion (dix clics = 1 650 lignes lues, le dernier étant le plus lent).
      L'export règle le besoin autrement : il rend la sélection entière, plafonnée à 10 000 lignes
      — voir `app/Http/Controllers/CLAUDE.md`
- [ ] **Contacts d'entreprise (téléphone, email)** — les deux colonnes de l'export existent mais sont
      **vides** : aucune des sources branchées (BODACC, SIRENE, INPI, Annuaire, DECP, DataInfogreffe)
      ne publie de coordonnées. Vérifié sur les 70 migrations et les 23 modèles. Brancher une source
      est une décision produit (Pappers payant, annuaires pro, scraping)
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
| **SIRENE Open Data — stocks mensuels** | **Module « Entreprises actives »** : le marché actif, indépendamment de tout signal BODACC. `StockUniteLegale` (identité) + `StockEtablissement` (adresse du siège) → table `sirene_entreprises` via `sirene:import-etablissements` puis `sirene:import-unites-legales`. Licence Ouverte 2.0 (mention de source obligatoire). Aucune clé API, aucun quota — ce sont des fichiers. ⚠️ Ne contient **ni CA, ni dirigeants, ni capital** : SIRENE est un registre d'identité, pas de comptes | Gratuit | ✅ Production |
| Anthropic (Claude Haiku 4.5) | Extraction entités M&A depuis articles de presse — `ma:watch-rss` → table `ma_news`. Batch 10 articles, ~1 500 tokens/batch. Clé `.env: ANTHROPIC_API_KEY` | ~0.001€/article (~1.50€/mois) | ✅ Production |
| Google News RSS | Agrégateur presse française gratuit (Les Échos, Le Figaro, L'Informé…) — 2 flux : M&A général + OPA/Bourse. Aucune clé API requise. | Gratuit | ✅ Production |

**Rate limits à respecter :**
- SIRENE : **2 000 ms entre SIREN**, pas 500. `enrichWithSirene()` fait **deux** appels par SIREN,
  dont le second est le plus souvent servi par le cache 24 h d'`InseeService` — le débit réel est
  donc proche d'un appel par SIREN, soit 30/min à 2 000 ms. Calibré le 20/08/2026 sur des lots réels :

  | `--delay` | Échantillon | Rejets 429 | Succès | Débit utile |
  |---|---|---|---|---|
  | 500 | 300 SIREN / 172 s | **239** | 92 | 1 926/h — **69 % gaspillés** |
  | **2 000** | 150 SIREN / 322 s | **0** | 150 | **1 677/h — 0 %** |
  | 4 500 | 100 SIREN / 476 s | 4 | 96 | 726/h |

  2 000 garde 87 % du débit du réglage agressif sans rejeter un seul appel. ⚠️ Descendre sous
  2 000 ne fait pas gagner de temps : cela consomme 8× les appels pour 15 % de débit en plus, et
  expose l'IP à un blocage — déjà subi sur l'API INPI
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

### Listes, tris et pagination (invariants)

Quatre règles issues de bugs réels sur le tableau multi-couches de la carte d'accueil. Elles valent
pour toute liste fusionnant plusieurs sources.

- **Valeurs manquantes toujours en fin, dans les deux sens** — invariant uniforme aux 3 repositories
  (`CompanyRepository`, `VendeurRepository`, listings). Sans cela, un tri ascendant ouvre sur une page
  de « — ». ⚠️ Cette garde s'écrit en tête d'`ORDER BY` et **annule tout index sur la colonne triée** :
  ne pas en ajouter un (`PATTERNS.md` §6 Technique 6)
- **Tie-break obligatoire, dans le sens du tri principal** — sans lui, deux pages successives peuvent
  renvoyer la même ligne (`PATTERNS.md` §6 Technique 7)
- **Jamais de `usort` global pour fusionner des couches** — il ne reproduit pas la collation MySQL
  (ponctuation, accents, gardes propres à chaque repository) et produit des doublons entre pages.
  Utiliser un **k-way merge** qui consomme chaque couche dans son ordre SQL
- ⚠️ **`paginate()` résout la page depuis la requête HTTP** — en vue fusionnée, chaque couche doit
  recevoir la page **explicitement**, sinon la couche N remonte ses lignes 180-240 au lieu des 60 premières
- **Une couche qui connaît un champ pose la clé, même à `null`** — tester avec `array_key_exists`, pas
  `?? null` : la garde `($r['x'] ?? null) === null` ne distingue pas « clé absente » de « clé à null »
  et fait écraser la valeur d'une couche par une source différente de celle du score et du filtre
- **Borner la profondeur en nombre de LIGNES, pas en pages** (`MERGE_MAX_ROWS`) — sinon le coût de la
  dernière page dépend de la taille de page choisie par l'utilisateur
- Pour dédupliquer des annonces en vérification, comparer sur **`url`** : `(couche, siren, nom)` produit
  de faux doublons (les annonces Transentreprise n'ont pas de SIREN et leurs titres se répètent)

### État d'une page dans l'URL (invariants)

Issus du chantier « recherches enregistrées » de la carte d'accueil.

- **La query string est l'état canonique des filtres de `/`** — elle est relue au montage
  (initialiseur paresseux, jamais un `useEffect`), ce qui donne F5, bouton retour et lien partageable.
  Une recherche enregistrée n'est alors qu'**un nom + une query string** : le composant qui l'affiche
  ne connaît aucun filtre, en ajouter un ne le touche pas
- ⚠️ **Deux formes de crochets circulent, il faut lire les deux.** Le front émet `familles[]=x` ;
  Laravel renvoie **`familles[0]=x`** dans `page.url` (`fullUrl()` → `http_build_query`, qui indexe),
  et c'est cette URL qu'Inertia écrit dans la barre d'adresse. Un parseur qui ne lit que `[]` marche
  sur l'URL qu'on vient de construire et échoue sur celle que le navigateur affiche : les filtres
  scalaires reviennent, les **multi-valeurs sont silencieusement perdus**
- ⚠️ **`router.reload()` FUSIONNE le `data` par-dessus la query string existante** — un filtre qui
  redevient vide ne s'écrit pas, donc l'ancienne valeur reste dans l'URL. Pour une URL canonique :
  `router.visit(route('home'), { data, replace: true })`, qui repart d'une base sans query
- **Une visite qui ne décrit pas l'état de la page ne doit pas toucher l'URL** — `preserveUrl: true`
  (drill-down d'un cercle : ses paramètres décrivent un clic, pas les filtres)
- **Une vue sans requête doit écrire l'URL elle-même** — la vue Carte filtre côté client, donc rien
  n'écrit l'adresse ; un `history.replaceState(window.history.state, '', url)` s'en charge.
  ⚠️ Repasser `history.state` **tel quel** : Inertia y stocke l'état de la page, l'écraser casse la
  restauration au retour arrière
- **Ne jamais stocker une URL fournie par le client pour la re-naviguer** — stocker la query string
  seule et reconstruire `route('home') + '?' + query` (sinon open-redirect)

### Base de Données
- Toujours utiliser `withTrashed()->updateOrCreate(...)` dans `CompanyRepository::upsertFromDto()` — suivi de `if ($company->trashed()) { $company->restore(); }` pour gérer les soft-deletes
- Le champ `is_target` est le filtre principal pour les opportunités M&A
- `opportunity_score` est une **relation**, pas une colonne — ne jamais `SELECT companies.opportunity_score`
- Les requêtes `DB::table('companies')` doivent explicitement ajouter `->whereNull('companies.deleted_at')` (les requêtes Eloquent l'excluent automatiquement)
- **Le code NAF est stocké au format CANONIQUE POINTÉ** (`47.11Z`) dans les 4 tables depuis août
  2026 — `companies.naf_code` comme `bodacc_scan.code_naf`. On normalise la **saisie**, jamais la
  colonne : un `REPLACE(col,'.','')` dans un `OR` suffit à faire renoncer MySQL à l'index
  (mesuré 2 034 ms → 16 ms). Passer par `NafService::toCanonical()`
- **Un filtre secteur ne s'étend QUE si son slug a disparu** (ADR-008). `restauration` et
  `commerce_distribution` ont survécu à leur propre éclatement avec un sens rétréci : les étendre
  servait la famille mère à qui demandait la fille. Un signet antérieur se traduit une fois pour
  toutes par `saved-searches:expand-familles`, jamais à chaque lecture
- **La famille NAF est un SLUG** (`commerce_alimentaire`), jamais un libellé. Le slug est stocké,
  filtré et mis en URL ; le libellé ne sert qu'à l'affichage (`NafService::familleLabel()`,
  `familleLabel()` côté TS). Les 25 familles vivent dans `resources/naf/familles.json`, lu par PHP
  **et** TypeScript

### Commentaires et documentation

**Un fait, un seul endroit.** Le commentaire dit ce que le code ne dit pas, puis **renvoie** à la doc
(`PATTERNS.md`, `OPTIMISATION.md`, §8.5, `DECISIONS.md`) au lieu de recopier le raisonnement — un fait
écrit deux fois est un fait qui divergera.

- Budgets : en-tête de classe **≤ 8 lignes**, docblock de méthode **≤ 4**, inline **≤ 2**.
  Dépassement = signal que le surplus appartient à la doc, pas au fichier
- Se gardent toujours, quelle que soit la longueur : un **chiffre mesuré**, un **piège de donnée**,
  un **invariant non déductible**, un **choix délibéré qui ressemble à un oubli**, une **contrainte
  externe** (quota, CGU, ordre d'exécution imposé)
- Se suppriment : le raisonnement déjà écrit dans la doc, deux `⚠️` qui disent le même risque, la
  paraphrase de la signature, l'historique (« ajouté le 12/08 », « anciennement ») → `git log`,
  les séparateurs décoratifs (tranché, commit `55a5556`)

Méthode complète, gabarits et passe de nettoyage : skill `/redaction`.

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

---

## 14. Journal des modifications

**Il n'y a pas de changelog dans ce fichier — l'historique vit dans `git log`.**

```bash
git log --oneline                    # historique des chantiers
git log -p --follow CLAUDE.md        # évolution de cette doc
git log --grep="carte"               # rechercher un chantier
```

Ce que le journal doit contenir : **rien**. Un enseignement durable (piège de données, invariant de
code, décision technique) ne se range pas dans une entrée datée mais dans la section qui le concerne :

| Nature de l'enseignement | Où l'écrire |
|--------------------------|-------------|
| Un champ trompeur, une couverture partielle | §8.5 « Champs à ne pas lire naïvement » |
| Un invariant de code (tri, pagination, cache) | §12 Conventions, ou `PATTERNS.md` |
| Une alternative écartée et pourquoi | `DECISIONS.md` (ADR) |
| Une mesure de performance | `OPTIMISATION.md` |
| Une dette ouverte, une action prod en attente | §9 |
| « Ce qui a été fait le 14 août » | **nulle part** — c'est `git log` |
