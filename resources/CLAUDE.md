# CLAUDE.md — Dossier `resources/` : Guide Frontend

> Ce fichier documente l'architecture du frontend de la plateforme M&A.
> Stack : React 19 + TypeScript + Inertia.js + Tailwind CSS v4 + Shadcn/UI

---

## 1. Structure du Dossier

```
resources/
├── css/
│   └── app.css                          # Tailwind v4 + thème OKLch + dark mode
├── views/
│   └── app.blade.php                    # Seul template Blade — point d'entrée Inertia
└── js/
    ├── app.tsx                          # Bootstrap Inertia (résolution dynamique des pages)
    ├── types/
    │   ├── index.ts                     # Toutes les interfaces partagées (source de vérité)
    │   └── vite-env.d.ts               # Types Vite
    ├── lib/
    │   ├── utils.ts                     # cn(), getLevelBadgeClass(), LEVEL_COLORS, formatEuro() (€ compact 1,2 M€/450 k€), formatDateShort() (JJ/MM/AAAA)
    │   │                                # + (août 2026) LEVEL_LABELS / getLevelLabel() — libellés FR des DEUX échelles (score M&A `excellent…low` ET probabilité de cession `tres_probable…faible`), source unique : ne plus redéfinir de table de libellés en local
    │   │                                # + cleanText() — neutralise les valeurs non diffusibles INSEE (`[ND]`, `[NON-DIFFUSIBLE]`) et les chaînes vides
│   │                                # + getAgeZone() / type AgeZone (août 2026) — zone de cession d'un dirigeant selon son âge (> 70 rouge « Transmission tardive », ≥ 60 orange « Zone de cession », ≥ 55 ambre « Approche », sinon neutre). Miroir de `App\Support\AgeDirigeant` (seuils 55/60/70), partagés avec `AgeDirigeantCriterion`. ⚠️ **À n'appliquer QU'AUX vendeurs potentiels** : sur une reprise la vente est déjà déclenchée par la procédure, l'âge n'y prédit rien (l'appelant affiche alors l'âge sans coloration). ⚠️ Ne PAS caler ces seuils sur le panneau « Profil d'âge des repreneurs » du Module Cessions — il mesure les ACHETEURS (41 ans en restauration). Supprime 2 copies de la règle « ≥ 55 = orange » (ModuleVendeur Vendeurs.tsx + Dashboard.tsx)
    │   │                                # + rowCity() / rowLocation() — localisation d'une ligne de la carte d'accueil (« Ville (dept) », à défaut le nom du département). rowCity écarte les valeurs non géocodables : ⚠️ la couche Vendeurs a longtemps eu un code département dans `location`, l'envoyer à la BAN renvoyait un point arbitraire
    │   │                                # + deptFromPostalCode() — code postal → code département (miroir de CarteController::extractDept : DOM 97x/98x sur 3 car., null si non numérique)
    │   │                                # + isDeptLevelLocation() — la position de la ligne vaut-elle pour un DÉPARTEMENT plutôt qu'une commune ? (la « commune » d'une annonce JAL porte le nom du département : « Rhône », « Hauts-de-Seine ») → l'appelant affiche « ~ » + info-bulle. Comparaison insensible à la casse (les portails écrivent « Hauts-de-seine »)
    │   └── departmentCoordinates.ts     # Coordonnées des préfectures des départements 01-95 + Corse "20" + DOM 971-976 — factorisé depuis GeographicMap (qui l'importe désormais)
    ├── hooks/
    │   ├── use-debounce.ts              # Debounce générique
    │   ├── use-paginated-fetch.ts       # Fetch paginé avec gestion race conditions
    │   ├── use-mobile.ts               # Détection viewport < 768px
    │   ├── use-theme.tsx               # Gestion thème clair/sombre
    │   └── useCsrfToken.ts             # Lecture token CSRF (évite la duplication)
    ├── layouts/
    │   └── app-sidebar-layout.tsx       # Layout principal (sidebar dual-module)
    ├── utils/
    │   └── nafUtils.ts                  # Miroir frontend de config/naf.php (19 familles, divisions, couleurs)
    ├── components/
    │   ├── ui/                          # 14 composants Shadcn/UI (button, card, input, badge…)
    │   ├── ErrorBoundary.tsx            # Error Boundary React global (racine de components/)
    │   ├── BodaccAnnouncementDisplay.tsx # Affichage formaté d'une annonce BODACC (racine de components/)
    │   ├── common/                      # SearchBar, StatsCard, StatusBadge, LoadingSpinner, CimeoLogo, ThemeSelector, CitySearchBox
    │   ├── carte/                       # HomeMap (carte d'accueil multi-couches react-leaflet)
    │   ├── analytics/                   # TimelineChart, SectorChart, GeographicMap
    │   ├── company/                     # OpportunityScoreCard, ValuationCard
    │   ├── dashboard/                   # StatsCardsGrid, RecentScansList, CompanySearchWidget
    │   ├── entreprise-details/          # 7 cards : HealthStatusCard, CompanyInfoCard, OfficersListCard, FinancialDataCard, DifficultyReasonsCard, ProcedureTimelineCard, AnnouncementsList
    │   ├── entreprises/                 # FiltersPanel, CompanyTable, CompanyPagination
    │   ├── opportunites/                # OpportunitiesStatsBar, FavoriteNoteModal
    │   ├── module-cessions/             # SecteurLineChart, SecteurBarChart, DepartementMapCessions, SourcesMethodologie
│   └── module-vendeur/              # VendeurSearchWidget (recherche SIREN/nom avec suggestions live + résultats après submit) · VendeurScoreCard (probabilité de cession — niveaux tres_probable/probable/possible/faible) · ListingsMap (carte Leaflet annonces légales — cercles par dept colorés par source dominante, flyTo, popups cliquables, SSR guard)
    └── pages/
        ├── Carte.tsx                   # Page d'accueil cartographique (route `/`) — carte multi-couches + toggle Carte/Tableau
        ├── Dashboard.tsx               # Route `/tableau-de-bord` (déplacé de `/` le 2026-06-02)
        ├── Entreprises.tsx              # Page duale — toggle "Toutes les entreprises" / "Opportunités". Mode par défaut : opportunités. Props : sectors, departments, stats?, initial_mode?
        ├── EntrepriseDetails.tsx
        ├── Analytics.tsx
        ├── Opportunites.tsx             # ⚠️ INUTILISÉE — OpportunitiesController rend Entreprises.tsx depuis mai 2026
        ├── MesDonnees.tsx               # Entreprises suivies + favoris + recherches récentes (3 onglets)
        ├── Admin.tsx                    # Page /admin — vue dev (services, scans, DB, crons)
        ├── Guide.tsx
        ├── Presentation.tsx
        ├── Documentation.tsx
        └── ModuleCessions/              # 7 pages : Dashboard.tsx (Vue d'ensemble), Entreprises.tsx, Comparaison.tsx, AnalyseSectorielle.tsx, Synthese.tsx, CsvImport.tsx, Guide.tsx
└── ModuleVendeur/               # 7 pages : Dashboard.tsx (KPIs + VendeurSearchWidget + top vendeurs), Vendeurs.tsx (liste paginée filtrée), VendeurDetail.tsx (fiche vendeur), Acquereurs.tsx (acheteurs actifs), AcquereurDetail.tsx (fiche acheteur), Analyse.tsx (scoring vendeur), Guide.tsx
```

---

## 2. Comment Inertia.js Fonctionne Ici

**Principe :** Laravel envoie les données directement en props — pas d'API REST séparée.

```
Controller Laravel
    ↓  Inertia::render('Dashboard', ['stats' => $stats])
app.tsx (résolution dynamique)
    ↓  import(`./pages/Dashboard.tsx`)
Dashboard.tsx
    ↓  function Dashboard({ stats }: Props) { ... }
Rendu React
```

**Résolution des pages** dans `app.tsx` :
```typescript
resolve: (name) => pages[`./pages/${name}.{tsx,jsx}`]
// Cherche d'abord .tsx, puis .jsx (legacy)
```

**Exception importante :** `EntrepriseDetails` charge les données d'enrichissement via un fetch client-side (`useEffect` → `/api/companies/{id}/enrichment`), car ces données sont volumineuses et optionnelles.

---

## 3. Pages — Référence Rapide

### Module Reprise (pages principales)

| Page | Fichier | Props Inertia | Description |
|------|---------|--------------|-------------|
| Carte d'accueil | `Carte.tsx` | `layers`, `familles`, `tableData?` | **Route `/` (page d'accueil cross-module)**. Carte interactive multi-couches (`HomeMap`) : reprises (scorées + non scorées) + vendeurs potentiels + annonces officielles, superposées en cercles par département (qui éclatent en **points individuels groupés** au zoom ≥ 8, pour les 3 couches). **Barre de filtres « héro »** (habillage du widget « Rechercher une entreprise ») : toggle **Tableau/Carte** (le **Tableau est la vue par défaut** depuis août 2026 — `viewMode` initialisé à `'tableau'`, et c'est le premier bouton), recherche de ville centrale (`CitySearchBox size="lg"`), couches en **cases à cocher**, et **4 filtres** : secteurs + départements (`react-select` `isMulti`), codes NAF (`react-select/creatable` **alimenté par les 88 divisions INSEE** de `utils/nafUtils.ts` — cherchable par libellé, saisie libre conservée pour un code précis), effectifs (`EFFECTIFS_OPTIONS`, 6 tranches, tranche unique), **âge du dirigeant** (`AGE_OPTIONS`, 5 tranches : −50 / 50-54 / 55-59 « approche » / 60-70 « zone de cession » / 70+, tranche unique, envoyé en `age_min`/`age_max`). **Drill-down carte** : clic sur un cercle → liste détaillée des entités du département (popup, via `tableData`) ; clic sur une ligne → **localisation** sur la carte (précis si géocodé, sinon préfecture du dept) + **carte entreprise** (photo Street View) ; Ctrl/Cmd+clic → fiche en nouvel onglet. Le tableau liste les entités des catégories cochées, filtrées par les mêmes critères, avec une **pagination numérotée** (composant partagé `CompanyPagination`, slot `summary` pour le compteur maison + `disabled` pendant le chargement) et un **sélecteur de taille de page 15/50/100**, une **colonne SIREN**, des **en-têtes cliquables** (composant local `SortableTh` + `SORTABLE_COLS`, miroir de `CarteController::SORTABLE` — les colonnes non triables pour la couche rendent un en-tête inerte ; `aria-sort` porté par le `<th>`, pas par le bouton), un **en-tête de score contextuel** (`SCORE_HEADER` : Score M&A / Prob. cession / Score vendeur — trois échelles différentes), des **niveaux traduits** (`getLevelLabel`), une **localisation lisible** (`rowLocation` : « PARIS (75) », plus jamais « 75 » ni `[ND]`), un **total toujours affiché** (même sur une seule page), les **annonces exclues et le disant** dès qu'un filtre Secteurs, NAF ou Effectifs est actif (elles ne portent ni activité codifiée ni effectif exploitable — les garder mélangerait lignes filtrées et non filtrées), et une **colonne « Valorisation »/« Prix demandé »** (libellé dynamique) + une **ligne secondaire contextuelle** par couche (`rowSubtitle` : reprises → effectifs + `StatusBadge` santé ; vendeurs → nb signaux + âge dirigeant ; annonces → date + motif). Le drill-down (`DrillRow`) et la carte entreprise (`LocatedCard`) affichent aussi valorisation/prix + 1 métrique. Réutilise `StatusBadge`, `formatEuro`, `formatDateShort`. `tableData` chargé via `router.reload({ only: ['tableData'], data: {...} })` (pattern ADR-001, pas de fetch ; `Inertia::optional` côté backend `CarteController`). `layers` agrégées par dept×famille, filtrage couches/secteurs/départements 100 % client. |
| Dashboard | `Dashboard.tsx` | `stats`, `topOpportunities` | KPIs globaux + top 10 — **route `/tableau-de-bord`** (déplacé de `/` le 2026-06-02) |
| Entreprises | `Entreprises.tsx` | `sectors`, `departments`, `stats?`, `initial_mode?` | Page duale — les deux routes (`/entreprise` et `/opportunites`) passent `initial_mode='opportunities'` (mode par défaut). Toggle `viewMode: 'all' \| 'opportunities'` : mode `all` → `/api/companies` (tri nom), mode `opportunities` → `/api/opportunites` (tri score, filtres M&A complets, stats bar, favoris, export). Filtres communs incluent `has_public_contracts` (marchés DECP). |
| Fiche Entreprise | `EntrepriseDetails.tsx` | `company` | Détail + enrichissement async |
| Analytics | `Analytics.tsx` | `stats`, `scoreDistribution`, `topSectors`, `geographicData`, `timelineData`, `timeline_months`, `topNafCodes` | Carte + charts + tableau Top codes NAF. `timeline_months` (6/12/24) envoyé via `router.visit()` → `only: ['timelineData', 'timeline_months']`. `topNafCodes` : top 30 codes NAF des entreprises-cibles scorées (code, label, famille, count, pct, avg_score, excellent_cnt, good_cnt) — tableau filtrable par famille. ⚠️ prop `topOpportunities` et card "Top 10 Meilleures Opportunités" supprimées (mai 2026). |
| Mes Données | `MesDonnees.tsx` | `suivies`, `favoris` | Entreprises suivies + favoris + recherches récentes |
| ~~Opportunités~~ | `Opportunites.tsx` | _(inutilisée)_ | ⚠️ Page rendue obsolète — `OpportunitiesController::index()` rend désormais `Entreprises.tsx` avec `initial_mode='opportunities'`. Le fichier existe toujours mais n'est rendu par aucun contrôleur. |
| Guide | `Guide.tsx` | _(aucune)_ | Documentation 2-onglets |
| Presentation | `Presentation.tsx` | _(aucune)_ | Landing page marketing |
| Administration | `Admin.tsx` | _(aucune — fetch client-side `/api/admin/status`)_ | Vue dev : état services, scans, DB, crons — accessible via bouton Settings |

### Module Cessions (`pages/ModuleCessions/`)

| Page | Description |
|------|-------------|
| `Dashboard.tsx` | Vue d'ensemble — KPIs cross-module (Module Reprise + Module Cessions), Synthèse Marché fusionnée (top secteurs, carte, signaux récents), sélecteur d'année, monitoring scans (auto-refresh 30s) |
| `Entreprises.tsx` | Table entreprises cessions avec filtres |
| `Comparaison.tsx` | Comparaison annuelle (avec références de marché Altares/METI/Bpifrance) |
| `AnalyseSectorielle.tsx` | Analyse sectorielle — **5 panels** : bar chart familles, carte, évolution mensuelle, tableau détail (**prix médian** + capital moyen — la moyenne est affichée en valeur secondaire, écrasée par des outliers à 400 M€), drilldown codes NAF, **profil d'âge des repreneurs** (KPI moyen, tranches, bar chart par famille). ⚠️ Panneau « âge de l'entreprise à la cession » **retiré** (août 2026) : mesurait l'âge de la société acquéreuse. Filtres : année, type d'acte (`vente`/`location_gerance`/`indetermine` — plus d'`apport`), judiciaire/amiable. Filtres « Période (de → à) » retirés (doublon sélecteur d'année + sortie du cache chaud). |
| `Synthese.tsx` | Synthèse Marché — page Inertia avec props `stats`, `carte`, `year`. Changement d'année via `router.visit()` + `only: ['stats', 'carte', 'year']` |
| `CsvImport.tsx` | Import CSV RCS |
| `Guide.tsx` | Documentation module Cessions |

### Module Vendeur (`pages/ModuleVendeur/`)

| Page | Route | Props Inertia principales | Description |
|------|-------|--------------------------|-------------|
| `Dashboard.tsx` | `/module-vendeur` | `stats`, `top_vendeurs` | KPIs signaux + `VendeurSearchWidget` (recherche live SIREN/nom) + top 10 vendeurs potentiels |
| `Vendeurs.tsx` | `/module-vendeur/vendeurs` | `vendeurs`, `filters`, `familles`, `departements` | Liste paginée filtrée — filtre famille/département/âge/nb signaux/has_score |
| `Acquereurs.tsx` | `/module-vendeur/acquereurs` | `acquereurs`, `filters`, `familles`, `year` | Acheteurs actifs BODACC (sélecteur année + famille) |
| `VendeurDetail.tsx` | `/module-vendeur/vendeurs/{siren}` | `vendeur` | Fiche détail vendeur potentiel — dirigeant, capital, VendeurScoreCard, score M&A compact, timeline signaux, boutons enrichissement |
| `AcquereurDetail.tsx` | `/module-vendeur/acquereurs/{siren}` | `acquereur` | Fiche détail acheteur — identité, stats, historique acquisitions, boutons enrichissement + "Voir fiche reprise" |
| `Analyse.tsx` | `/module-vendeur/analyse` | `distribution`, `score_by_famille`, `age_dirigeant`, `top_departements`, `signaux_mensuel`, `carte_data`, `total_scores`, `total_vendeurs`, `avg_score`, `confidence`, `signal_types`, `months`, `familles`, `filters`, `avec_annonce_officielle`, `en_dissolution`, `listings_stats`, `ma_news_stats` | Analytics scoring vendeur — 6 KPIs (dont avec_annonce_officielle + en_dissolution filtrés par famille), distribution niveaux, types signaux, évolution mensuelle (TimelineChart), carte géographique (GeographicMap), score secteur (SectorChart), âge dirigeants, top 10 depts + Card "Annonces de cession" + Card "Presse M&A". |
| `Guide.tsx` | `/module-vendeur/guide` | _(aucune)_ | Documentation module Vendeur |

---

## 4. Types Partagés (`types/index.ts`)

**Source de vérité unique** — toujours importer depuis là.

```typescript
// Types fondamentaux
type HealthStatus = 'liquidation' | 'judicial_recovery' | 'collective_procedure'
                  | 'in_difficulty' | 'healthy' | 'unknown'
type ScoreLevel = 'excellent' | 'good' | 'medium' | 'low'

// Interface principale
interface Company {
  id: number
  siren: string
  name: string
  health_status: HealthStatus
  is_target: boolean
  effectifs?: number
  naf_code?: string
  procedure_date?: string
  opportunity_score?: OpportunityScore   // relation HasOne, peut être null
  valuation?: Valuation                  // relation HasOne, peut être null
  bodacc_announcements?: BodaccAnnouncement[]
  // ...
}

interface OpportunityScore {
  score: number                          // 0-100
  level: ScoreLevel
  confidence: string
  criteria_details: Record<string, { score: number, max: number, label: string }>
  recommendation: string
  calculated_at: string
}

interface Valuation {
  valuation_min: number
  valuation_median: number
  valuation_max: number
  confidence: string
}

interface PaginatedResponse<T> {
  data: T[]
  current_page: number
  last_page: number
  per_page: number
  total: number
}

// Analytics — partagés entre Analytics.tsx, GeographicMap.tsx, TimelineChart.tsx
interface AnalyticsStats { total_companies, total_scored, excellent_count, good_count, medium_count, low_count, avg_score, high_confidence_count }
interface GeographicDataPoint { department: string; count: number; excellent: number; good: number; avg_score: number }
interface TimelineDataPoint { month: string; count: number }

// Dashboard — partagés entre Dashboard.tsx et ses composants
interface DashboardStats { total_companies, total_targets, total_scored, total_valuations, avg_score, excellent_count, good_count, liquidations, recent_scans[] }
interface DashboardOpportunity { id, siren, name, city, effectifs, is_favorite, opportunity_score? }
```

---

## 5. Composants — Responsabilités

### UI (Shadcn — `components/ui/`)

Composants de base, ne pas modifier. Utiliser tel quel :
`button`, `card`, `input`, `select`, `badge`, `accordion`, `table`, `pagination`, `checkbox`, `sheet`, `sidebar`, `tooltip`, `separator`, `skeleton`

### Racine (`components/`)

| Composant | Usage |
|-----------|-------|
| `ErrorBoundary.tsx` | Error Boundary React global — entoure toute l'app |
| `BodaccAnnouncementDisplay.tsx` | Affichage formaté d'une annonce BODACC |

### Common (`components/common/`)

| Composant | Props clés | Usage |
|-----------|-----------|-------|
| `StatsCard` | `icon`, `title`, `value`, `variant` | KPI dans toutes les pages |
| `StatusBadge` | `status: HealthStatus` | Badge coloré selon le statut |
| `SearchBar` | `value`, `onChange`, `placeholder` | Barre de recherche |
| `LoadingSpinner` | — | État de chargement |
| `CimeoLogo` | — | Logo SVG de la plateforme |
| `ThemeSelector` | — | Sélecteur de thème clair/sombre |
| `CompanyPagination` (`components/entreprises/`) | `pagination: PaginationState`, `onPageChange`, `itemNoun?`, `searchQuery?`, **`summary?: ReactNode`**, **`disabled?: boolean`** | Pagination numérotée (ellipses, Préc./Suiv.) — **le composant de pagination du projet**, à réutiliser plutôt que de recâbler les primitives `ui/pagination`. Fonctionne aussi bien avec `usePaginatedFetch` qu'avec une pagination pilotée par Inertia (`ModuleVendeur/Annonces.tsx`, `Carte.tsx`). **`summary`** (août 2026) remplace la phrase « Affichage de la page X sur Y » par un compteur maison quand la page a des précisions que cette phrase ne porte pas — et le compteur reste alors affiché **même sur une seule page** (seule la nav disparaît ; sans `summary`, le composant rend `null` comme avant). **`disabled`** neutralise la nav pendant un chargement. ⚠️ `generatePageNumbers` est encore réimplémentée dans `ModuleVendeur/Vendeurs.tsx` et `ModuleCessions/Entreprises.tsx` (3 copies) — à factoriser sur ce composant |
| `FilterSelect` / `FilterMultiSelect` (`components/common/FilterSelect.tsx`) | `options`, `value`/`values`, `onChange`, `label?`, `icon?`, `placeholder?`, `emptyMessage?`, `disabled?`, `className?` ; multi seul : `creatable?`, `createLabel?`, `labelFor?` | **Le composant de filtre déroulant du projet** — habillage `react-select` unique (août 2026). `FilterSelect` = choix unique, **générique** sur l'option (les tranches d'effectif/âge portent leurs bornes et reviennent typées à `onChange`, sans cast) ; `FilterMultiSelect` = multi, **exposant des `string[]`** et non des options (les 3 appelants refaisaient tous le même aller-retour `options.filter(...)` / `opts.map(o => o.value)`). ⚠️ **Ne jamais réintroduire de `styles={...}` local** : l'objet était recopié **3 fois** — `Carte.tsx` et `ModuleEntreprisesActives/Index.tsx` identiques au caractère près, `FiltersPanel.tsx` divergent (40 px, pas de `backgroundColor`, `menu` z-index 100 au lieu d'un portail) **et recréé à chaque rendu**. Le menu passe systématiquement par un **portail** (`document.body`, garde SSR) : sans lui il est rogné par le conteneur Leaflet de la carte d'accueil, et un `z-index` ne protège pas d'un `overflow: hidden`. Le libellé est **associé au champ** (`htmlFor`/`inputId` via `useId`) — aucun des 3 appelants ne le faisait. ⚠️ Pourquoi pas `ui/select` (Shadcn/Radix) : il ne fait ni la recherche à la frappe ni le multi |
| `CitySearchBox` | `onSelect(lat, lng, label)`, `size?: 'default' \| 'lg'` | Recherche de ville avec autocomplete via l'API Adresse (`api-adresse.data.gouv.fr`, gratuit, sans clé), debounce 300ms. Prop `size='lg'` = variante « héro » (input/bouton/icône agrandis) — non-breaking, défaut compact. Factorisé depuis `GeographicMap`, qui l'**utilise désormais** (retrofit fait en review PR — plus de duplication). Réutilisé par `Carte.tsx` (barre de filtres, taille `lg`) |

### Company (`components/company/`)

| Composant | Description |
|-----------|-------------|
| `OpportunityScoreCard` | Score 0-100 + niveau + critères détaillés avec barres de progression |
| `ValuationCard` | Fourchette de prix + méthodes utilisées + disclaimer |

### Dashboard (`components/dashboard/`)

| Composant | Description |
|-----------|-------------|
| `StatsCardsGrid` | Grille de KPI pour le Dashboard |
| `RecentScansList` | Liste des derniers scans BODACC |
| `CompanySearchWidget` | Moteur de recherche SIREN/SIRET/nom — validation stricte + AbortController + localStorage |

### Entreprise Details (`components/entreprise-details/`)

7 cards pour la fiche entreprise :

| Composant | Données affichées |
|-----------|------------------|
| `HealthStatusCard` | Statut procédure + date + badge "Cible identifiée" |
| `CompanyInfoCard` | SIREN, activité, effectifs, adresse, date création |
| `OfficersListCard` | Tableau des dirigeants (Pappers) — affiche l'âge calculé depuis `birth_date` (format `Y-m-d`, cast date Eloquent) via `calcAge()` local ; âge affiché entre 18 et 110 ans uniquement |
| `FinancialDataCard` | CA, résultat, EBITDA, ratios (Pappers) |
| `DifficultyReasonsCard` | Raisons de difficulté avec score de confiance (Legifrance) |
| `ProcedureTimelineCard` | Timeline événements procédure (source: BODACC local via ProcedureTimelineService) |
| `AnnouncementsList` | Annonces BODACC chronologiques |

### Opportunités (`components/opportunites/`)

| Composant | Description |
|-----------|-------------|
| `OpportunitiesStatsBar` | Barre de statistiques (total, par niveau, export) |
| `FavoriteNoteModal` | Modal d'édition de note sur un favori |

### Module Cessions (`components/module-cessions/`)

| Composant | Bibliothèque | Description |
|-----------|-------------|-------------|
| `SecteurLineChart` | recharts `LineChart` | Évolution par secteur (Module Cessions) |
| `SecteurBarChart` | recharts `BarChart` | Comparaison par secteur NAF |
| `DepartementMapCessions` | react-leaflet | Carte France cessions par département |
| `SourcesMethodologie` | — | Panel explicatif des sources et de la méthodologie |

### Carte d'accueil (`components/carte/`)

| Composant | Bibliothèque | Description |
|-----------|-------------|-------------|
| `HomeMap` | react-leaflet | Carte de la page d'accueil (`Carte.tsx`) — 3 couches superposées de `CircleMarker` par département (reprises / vendeurs / annonces). **Markers individuels au zoom ≥ 8 — toutes les couches (juin 2026)** : chaque couche éclate en points individuels groupés (`MarkerClusterGroup`) ; Reprises/Vendeurs chargés en `fetch` par viewport (`/api/analytics/companies-map` avec `include_unscored=1` + `/api/module-vendeur/companies-map`, départements visibles, debounce 400 ms — même pattern que `GeographicMap`), Annonces via la prop `annonceItems`. `MapWatcher` (ex-`ZoomWatcher`) émet zoom **+ bounds** ; `markersShownFor(layer)` masque les cercles d'une couche dès que ses markers individuels sont affichés ; helpers d'icônes génériques `layerMarkerIcon(color)`/`layerClusterIcon(color)` (Reprises/Vendeurs prennent la couleur de leur couche) ; `companyToRow()` mappe `CompanyMapItem` → `LocatedCard`. **Couche Annonces colorée par source** : markers individuels via `ANNONCE_SOURCE_META` (JAL vert `#059669` / Greffe violet `#7c3aed` / Transentreprise orange `#ea580c` — palette distincte du rouge Reprises et du bleu Vendeurs, ≠ palette de `ListingsMap`) ; les **bulles de cluster prennent la couleur de la source dominante** de leurs enfants (`annonceClusterIcon`, source stockée sur les options d'icône) ; une **sous-légende des sources** s'affiche sous la carte quand la couche Annonces est active. Rayon **normalisé par couche**, léger offset pour distinguer les cercles superposés. Recherche de ville pilotée par la page via la prop `focusCoords` (flyTo). **Drill-down (juin 2026)** : clic sur un cercle → `onDrill(layer, dept)` + zoom (`zoomToDept` place le dept dans le bas du cadre pour ne pas couper le popup) ; popup → liste détaillée (`DrillRow`) ; clic sur une ligne → `localizeRow` (lat/lng précis → BAN commune → **préfecture du dept** via `departmentCoordinates`) + **carte entreprise** `LocatedCard` (photo Street View si `VITE_GOOGLE_MAPS_API_KEY` + géocodage précis, sinon `picsum` ; nom/score/lien fiche), Ctrl/Cmd+clic → fiche nouvel onglet. Couche **Annonces grisée + avertissement** quand un secteur est filtré (`sectorFilterActive` — listings sans NAF). `DrillRow` reçoit une prop `layer` et affiche une **ligne de détail compacte** (valeur monétaire `formatEuro` + 1 métrique selon la couche : signaux / date / effectifs) ; `LocatedCard` affiche la **valorisation/prix demandé**. Props : `layers`, `activeLayers`, `focusCoords?`, `sectorFilterActive?`, `drill?`/`drillRows?`/`drillTotal?`/`drillLoading?`, `onDrill?`, `onOpenInTable?`, `annonceItems?`, `onZoomChange?`, `planCessionByDept?`. |

**HomeMap — Attention SSR :** comme `GeographicMap`, ne monte qu'après hydratation client (state `mounted`). Toujours respecter ce garde.

### Analytics (`components/analytics/`)

| Composant | Bibliothèque | Rendu |
|-----------|-------------|-------|
| `TimelineChart` | recharts `LineChart` | Évolution N derniers mois — props `months` (6/12/24, défaut 6) et `onMonthsChange` (callback → `router.visit()` dans Analytics.tsx). Dropdown `<select>` affiché si `onMonthsChange` fourni |
| `SectorChart` | recharts `BarChart` | Opportunités par code NAF |
| `GeographicMap` | react-leaflet | Carte France avec CircleMarkers par département + markers individuels géolocalisés au zoom ≥ 8 |

**GeographicMap — Attention SSR :** Le composant ne monte qu'après hydratation client. Toujours vérifier `typeof window !== 'undefined'` ou utiliser un state `mounted`.

**GeographicMap — Comportement carte (avr 2026) :**
- **Zoom < 8** : `CircleMarker` par département — positionnés sur la **préfecture** (ville principale, pas centroïde géographique). Clic → `flyTo(lat, lng, zoom=9)` pour zoomer sur le département.
- **Zoom ≥ 8** : markers individuels via `MarkerClusterGroup` (fetch `/api/analytics/companies-map?departments[]`). Les cercles département restent visibles tant que `companies.length === 0` (transition propre sans flash vide lors du passage zoom 7→8).
- **Déplacement** : les cercles département **ne réapparaissent pas** lors du re-fetch au déplacement (`companies.length === 0` est false si des markers existent déjà). Ancienne condition `loadingCompanies` supprimée — elle causait un flash indésirable.
- **Limite départements** : `slice(0, 10)` supprimé — tous les départements visibles (+ padding 1.5°) sont passés à l'API. Indispensable en Île-de-France/Grand Est où > 10 départements peuvent être en vue.
- **Bounds initialisées** au montage via `useEffect([], ...)` dans `MapEvents` — évite le cas `bounds=null` bloquant le premier fetch.

**GeographicMap — Popup entreprise (zoom ≥ 8) :**
- Header avec photo de fond (actuellement `picsum.photos/seed/{SIREN}` — remplaçable par Google Street View Static API)
- Score M&A en badge coloré (haut droite)
- Nom + ville sur l'image (gradient overlay)
- Niveau, statut santé, effectifs dans le corps
- Bouton "Voir la fiche" → `/entreprise/{siren}`
- Fallback si image indisponible (`onError`)

**Pour activer Google Street View (plus cohérent) :**
1. Ajouter `GOOGLE_MAPS_API_KEY` dans `.env` + `config/services.php`
2. Exposer la clé via `window.googleMapsKey` dans `app.blade.php`
3. Remplacer `photoUrl` par : `` `https://maps.googleapis.com/maps/api/streetview?size=320x110&location=${company.latitude},${company.longitude}&key=${window.googleMapsKey}` ``

---

## 6. Hooks Personnalisés

### `useDebounce<T>(value, delay)`
```typescript
const debouncedSearch = useDebounce(searchQuery, 300)
// Retarde la mise à jour de 300ms — utiliser pour les inputs de recherche
```

### `usePaginatedFetch<T>(url, params, options)`
```typescript
const { data, loading, pagination, setPage, refetch } = usePaginatedFetch<Company>(
  '/api/companies',
  { search: debouncedSearch, score_min: filters.scoreMin, sectors: selectedSectors },
  { perPage: 20 }
)
// Gère : URLSearchParams, tableaux, race conditions, reset page auto si params changent
```

**Comportements importants :**
- Remet automatiquement à la page 1 quand les params changent
- Gère les arrays (ex: `sectors=[62,63]`) correctement
- Annule les réponses obsolètes via un `requestId`

### `useIsMobile()`
```typescript
const isMobile = useIsMobile() // true si viewport < 768px
```

### `useTheme()`
```typescript
const { theme, setTheme } = useTheme() // 'light' | 'dark' | 'system'
// Gère la persistance dans localStorage et l'application de la classe CSS
```

### `useCsrfToken()`
```typescript
const csrfToken = useCsrfToken()
// Lit le token CSRF depuis le meta tag — utiliser dans tous les fetch POST/PATCH/DELETE
```

---

## 7. Layout Principal (`layouts/app-sidebar-layout.tsx`)

Deux modules dans la même sidebar :
- **Module Reprise** : Dashboard, Opportunités, Analytics, Guide
- **Module Cession** : Vue d'ensemble, Tableau, Comparaison, Analyse Sectorielle, Import CSV, Guide

Sélection du module active stockée dans `localStorage`. Détection automatique par correspondance d'URL.

```typescript
// Utilisation dans une page
import AppLayout from '@/layouts/app-sidebar-layout'

export default function MaPage() {
  return (
    <AppLayout title="Titre de la page">
      {/* contenu */}
    </AppLayout>
  )
}
```

---

## 8. Styling — Conventions

### Couleurs par Niveau de Score

```typescript
// Mappings dans lib/utils.ts (LEVEL_COLORS)
excellent (≥75) : text-green-600  / bg-green-50  / border-green-200
good      (60-74): text-blue-600   / bg-blue-50   / border-blue-200
medium    (40-59): text-yellow-600 / bg-yellow-50 / border-yellow-200
low       (<40) : text-red-600    / bg-red-50    / border-red-200
```

Toujours utiliser `getLevelBadgeClass(level)` de `lib/utils.ts` — ne pas hardcoder ces classes.

### Couleurs par `health_status`

```typescript
liquidation          → rouge   (red-*)
judicial_recovery    → orange  (orange-*)
collective_procedure → jaune   (yellow-*)
in_difficulty        → ambre   (amber-*)
healthy              → vert    (green-*)
unknown              → gris    (gray-*)
```

### Icônes

Uniquement **lucide-react** : `import { Building2, TrendingUp, AlertCircle } from 'lucide-react'`
Taille standard : `className="h-4 w-4"` (inline) ou `"h-5 w-5"` (cards)

### Utilitaire de classes

```typescript
import { cn } from '@/lib/utils'
// Combine clsx + tailwind-merge (gestion des conflits Tailwind)
className={cn('base-class', isActive && 'active-class', props.className)}
```

---

## 9. Patterns de Données

### Pattern 1 : Page Standard (données via props Inertia)

```typescript
// Laravel Controller
return Inertia::render('Dashboard', ['stats' => $stats]);

// Page React
interface Props { stats: DashboardStats }
export default function Dashboard({ stats }: Props) {
  return <StatsCard value={stats.total_companies} />
}
```

### Pattern 2 : Liste Filtrée + Paginée

```typescript
// Entreprises.tsx — pattern complet
const [filters, setFilters] = useState<Filters>(defaultFilters)
const [searchQuery, setSearchQuery] = useState('')
const debouncedSearch = useDebounce(searchQuery, 300)

const { data: companies, loading, pagination, setPage } = usePaginatedFetch<Company>(
  '/api/companies',
  { search: debouncedSearch, ...filters },
  { perPage: 20 }
)
```

### Pattern 3 : Données Enrichissement (fetch client-side)

```typescript
// EntrepriseDetails.tsx — uniquement pour cette page
const [enrichmentData, setEnrichmentData] = useState(null)

useEffect(() => {
  fetch(`/api/companies/${company.id}/enrichment`)
    .then(res => res.json())
    .then(data => setEnrichmentData(data))
}, [company.id])

// Rendre conditionnellement
{enrichmentData?.difficulty_reasons && <DifficultyReasonsCard ... />}
```

### Pattern 3b : Actions d'enrichissement POST (boutons Annuaire / Pappers / INPI)

Règles obligatoires pour les fetch POST vers les endpoints d'enrichissement :

1. **`Accept: application/json`** — sans ce header, Laravel retourne du HTML pour les erreurs (419 CSRF, 500…). `res.json()` sur du HTML lève une `SyntaxError`, catchée comme "erreur réseau".
2. **`res.text()` + `JSON.parse()`** — lire le corps en texte brut, puis tenter le parse JSON dans un `try/catch`. Permet de gérer les réponses HTML inattendues sans crash.
3. **Cas 419 explicite** — détecter `res.status === 419` avant le catch générique et afficher "Session expirée. Rechargez la page."
4. **`Set` state pour feedback immédiat** — après succès, ajouter le type à un `enrichedTypes: Set<string>` pour afficher `CheckCircle2` instantanément, sans attendre `loadEnrichment()`.

```typescript
// ✅ Pattern complet — EntrepriseDetails.tsx
const [enrichedTypes, setEnrichedTypes] = useState<Set<string>>(new Set())

const enrich = async (type: 'annuaire' | 'pappers' | 'inpi') => {
  setEnriching(type)
  try {
    const res = await fetch(`/api/companies/${company.siren}/enrich/${type}`, {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': csrf(),
        'Content-Type': 'application/json',
        'Accept': 'application/json',   // ← obligatoire, sinon erreur HTML non-parseable
      },
    })
    const text = await res.text()       // ← res.text() pas res.json() — robuste aux réponses HTML
    let data: { message?: string; error?: string } = {}
    try { data = JSON.parse(text) } catch { /* HTML inattendu — data reste {} */ }

    if (res.ok) {
      setEnrichFeedback({ ok: true, msg: data.message ?? 'Enrichissement réussi.' })
      setEnrichedTypes(prev => new Set(prev).add(type))  // ← feedback immédiat sans rechargement
      loadEnrichment()
    } else if (res.status === 419) {
      setEnrichFeedback({ ok: false, msg: 'Session expirée. Rechargez la page.' })
    } else {
      setEnrichFeedback({ ok: false, msg: data.message ?? data.error ?? `Erreur ${res.status}.` })
    }
  } catch {
    setEnrichFeedback({ ok: false, msg: 'Erreur réseau — vérifiez votre connexion.' })
  } finally {
    setEnriching(null)
  }
}

// Indicateurs "déjà enrichi" — combinent le state Inertia (champ BDD) et le state local (session)
const annuaireDone = enrichedTypes.has('annuaire') || !!(company.city || company.postal_code)
const pappersDone  = enrichedTypes.has('pappers')  || !!(enrichmentData?.enrichment_stats.has_financials || enrichmentData?.enrichment_stats.has_officers)
const inpiDone     = enrichedTypes.has('inpi')     || !!(company as any).inpi_enriched_at
```

### Pattern 4 : Loading State

```typescript
// Toujours afficher un skeleton ou spinner pendant le chargement
{loading ? (
  <div className="flex items-center justify-center h-32">
    <LoadingSpinner />
  </div>
) : (
  <CompanyTable companies={companies} />
)}
```

### Pattern 5 : Export PDF (bouton "Exporter PDF")

Implémenté identiquement sur `EntrepriseDetails.tsx`, `CessionDetail.tsx`, `VendeurDetail.tsx`.

```typescript
// ✅ Pattern complet — document.title changé avant print, restauré via afterprint
const handlePrint = () => {
    const filename = `fiche-${company.siren}-${company.name ?? ''}.pdf`;
    const prev = document.title;
    document.title = filename;

    const restore = () => {
        document.title = prev;
        window.removeEventListener('afterprint', restore);
    };
    window.addEventListener('afterprint', restore);  // ← restaure même si l'utilisateur annule l'impression

    window.print();
};
```

**Classes Tailwind print :**
- `print:hidden` — masquer les éléments non-imprimables (boutons, sidebar, filtres)
- `print:flex` / `print:block` — afficher uniquement dans le PDF (header print-only avec logo + SIREN)
- `hidden print:flex` — header dédié PDF (invisible à l'écran, visible dans le PDF)

⚠️ **Ne pas utiliser `window.addEventListener('afterprint', ...)` sans le supprimer** — utiliser `removeEventListener` dans le callback (pattern ci-dessus) pour éviter les fuites mémoire. Commit `16d73bc` : le restore via `afterprint` remplace l'ancien `setTimeout(restore, 100)` qui ne fonctionnait pas si l'utilisateur annulait l'impression.

⚠️ **Ne pas laisser `document.title` modifié en permanence** — sans le restore via `afterprint`, le titre de l'onglet affiche le nom du fichier PDF après impression.

---

## 10. Ajouter une Nouvelle Page

1. Créer `resources/js/pages/MaPage.tsx`
2. Typer les props dans `types/index.ts` si nouvelles interfaces
3. Ajouter le contrôleur Laravel + route
4. Ajouter le lien dans `layouts/app-sidebar-layout.tsx` (menu correspondant)

```typescript
// Template minimal d'une nouvelle page
import AppLayout from '@/layouts/app-sidebar-layout'
import { type Company } from '@/types'

interface Props {
  companies: Company[]
}

export default function MaPage({ companies }: Props) {
  return (
    <AppLayout title="Ma Page">
      {/* contenu */}
    </AppLayout>
  )
}
```

---

## 11. Ajouter un Nouveau Composant

- **Composant UI générique** → `components/ui/` (style Shadcn)
- **Composant transverse** → `components/common/`
- **Composant spécifique à une page** → `components/{nom-page}/`

Convention fichier : `PascalCase.tsx`, export default nommé.

---

## 12. Erreurs Communes à Éviter

| Erreur | Correction |
|--------|-----------|
| `company.opportunity_score.score` sans vérification | `company.opportunity_score?.score ?? 0` |
| Hardcoder les couleurs de niveau | Utiliser `getLevelBadgeClass(level)` |
| `fetch()` dans une page standard | Données via props Inertia (sauf enrichissement) |
| Importer des types localement | Toujours importer depuis `@/types` |
| Oublier `mounted` state pour Leaflet | La carte doit attendre l'hydratation client |
| Classes Tailwind en conflit | Toujours utiliser `cn()` de `lib/utils` |
| État form sans debounce sur la recherche | Toujours `useDebounce(query, 300)` |
| Passer un array sans le gérer dans `usePaginatedFetch` | Le hook gère les arrays automatiquement |

---

## 14. APIs Frontend — Référence

### Recherche entreprise (`CompanySearchWidget`)

| Endpoint | Méthode | Description |
|----------|---------|-------------|
| `/api/lookup?q=` | GET | Recherche SIREN/SIRET/nom. Retourne `{ type, source, results[] }` |
| `/api/lookup/add` | POST | Ajoute une entreprise au suivi (dispatch `SyncCompanyJob`). Body: `{ siren }` |

**Validation client** : `SIREN_RE=/^\d{9}$/`, `SIRET_RE=/^\d{14}$/`, `NAME_RE=/^[a-zA-ZÀ-ÿ0-9\s\-'.&]{2,60}$/`
**Historique** : sauvegardé dans `localStorage('ma_recent_searches')` — tableau `{ query, timestamp, type }[]`

### Enrichissement à la demande (`MesDonnees`)

| Endpoint | Méthode | Coût | Rate limit |
|----------|---------|------|-----------|
| `/api/companies/{siren}/enrich/annuaire` | POST | Gratuit | 20/min/IP |
| `/api/companies/{siren}/enrich/pappers` | POST | ~0.10€ | 5/min/IP |
| `/api/companies/{siren}/enrich/inpi` | POST | Gratuit | 10/min/IP |
| `/api/companies/{siren}/enrich/infogreffe` | POST | Gratuit | 10/min/IP |
| `/api/companies/{siren}/untrack` | DELETE | — | — |

### Colonne `source` sur `companies`

`source = 'bodacc'` (défaut) | `'manual'` (ajout via recherche)
La page Mes Données affiche uniquement `source = 'manual'`.
Untrack : si `is_target=true` → rétrograde vers `'bodacc'` ; sinon → supprime.

---

## 13. Bibliothèques Externes — Référence

| Bibliothèque | Import | Usage |
|-------------|--------|-------|
| recharts | `import { LineChart, BarChart, ... } from 'recharts'` | Graphiques Analytics + ModuleCessions |
| react-leaflet | `import { MapContainer, TileLayer, CircleMarker } from 'react-leaflet'` | Carte géographique |
| react-select | `import Select from 'react-select'` | Multi-select filtres secteurs/départements |
| rc-slider | `import Slider from 'rc-slider'` | Slider plage de score (0-100) |
| lucide-react | `import { Icon } from 'lucide-react'` | Toutes les icônes |
| clsx + twMerge | Via `cn()` de `@/lib/utils` | Combinaison classes Tailwind |

> Dernière mise à jour : 2026-08-14 (v10) — **Un seul composant de filtre déroulant.**
> Nouveau **`components/common/FilterSelect.tsx`** (`FilterSelect` + `FilterMultiSelect`), retrofit des
> (3), `FiltersPanel.tsx` (1). `react-select` n'est plus importé **que dans ce fichier** (contre 3 avant),
> et le bundle n'en produit plus qu'un chunk partagé.
> Supprimé au passage : 3 objets de style (dont un **recréé à chaque rendu**), les 3 dérivations
> `(opts as Opt[])` des appelants (le typage générique les rend inutiles).
> `font-semibold text-foreground` — c'est le style **délibérément** adopté par `Carte.tsx` la veille,
> ce module en portait encore la version d'avant (le label du filtre natif « Taille » a été aligné dans
> la foulée pour ne pas désaccorder la rangée) ; (2) `FiltersPanel` perd 2 px de hauteur (40 → 38),
> **gagne `backgroundColor`** (son champ ne suivait pas le mode sombre) et passe au portail ; (3) son
> libellé reste local en `text-sm font-medium` — tout le panneau est dans ce style, en basculer un
> seul l'aurait désaccordé, d'où la prop `label` **optionnelle**.
> ⚠️ **Correction de comportement sur `FiltersPanel`** : l'ancien code intersectait la sélection avec
> la liste des départements disponibles (`departments.filter(d => filters.departments.includes(d))`) —
> un département filtré mais absent de la liste **disparaissait des puces alors que le filtre restait
> actif** côté serveur. Il s'affiche désormais.
> `tsc` + build Vite + Prettier OK ; ESLint : **1 erreur, préexistante** (`Date.now` dans `Carte.tsx`).
> ⚠️ Non vérifié : le rendu visuel (clair/sombre) — la route `/` est derrière l'authentification.
>
> 2026-08-14 (v9) — **Âge du dirigeant (carte d'accueil).**
> §1 `lib/utils.ts` : **`getAgeZone()`** + type `AgeZone` — factorise la règle « ≥ 55 ans = orange »
> **dupliquée** dans `ModuleVendeur/Vendeurs.tsx` et `ModuleVendeur/Dashboard.tsx`, et l'affine en
> 3 paliers alignés sur le scoring (55 approche / 60 zone de cession / 70 tardif).
> §3 `Carte.tsx` : **5ᵉ filtre** « Âge du dirigeant » (`AGE_OPTIONS`, `UserRound`), intégré à
> `filtersKey` (retour page 1), à l'exclusion des annonces et **au drill-down** ; nouvelle fabrique
> **`dirigeantCol(showZone)`** — la colonne « Dirigeant » existait pour les vendeurs, elle est
> désormais partagée avec les **reprises** (âge en base sur 89 % d'entre elles, jamais affiché
> jusqu'ici) et présente en **vue fusionnée**. Helper `joinFr()` + mémo `offMapFilters` : la mention
> « ne filtrent pas les cercles » se construit par liste, la ternaire imbriquée ne tenait plus à
> 3 filtres.
> ⚠️ **Le badge de zone est décidé LIGNE PAR LIGNE** (`showZone: (row) => boolean`), pas par colonne :
> la vue fusionnée mélange les trois catégories dans une même colonne, et l'âge ne se lit pas pareil
> selon la ligne — **coloré sur un vendeur** (30 des 100 points de son score), **neutre sur une
> reprise** (procédure judiciaire en cours : la vente est déclenchée, l'âge décrit l'interlocuteur et
> ne prédit rien).
> ⚠️ Filtrer sur l'âge écarte les lignes où il est inconnu (**11 % des reprises, 28 % des vendeurs**) —
> mention affichée, même règle que le filtre Effectifs. Annonces exclues (3 lignes sur 501 ont un âge).
>
> 2026-08-14 (v8) — **Revue du diff.** §3 `Carte.tsx` : le drill-down envoie
> désormais les **codes NAF aux vendeurs aussi** (`drill.layer === 'annonces' ? [] : nafCodes`) — il ne
> les envoyait qu'aux reprises, reste de l'époque où le filtre NAF ne s'appliquait qu'à elles : le popup
> d'un cercle Vendeurs montrait **20 701** lignes là où le tableau en comptait **805** pour le même
> département. La fiche de référence §3 est remise en phase (toggle Tableau/Carte et Tableau par défaut,
> 4 filtres dont Effectifs, liste NAF cherchable, pagination `CompanyPagination` + sélecteur 15/50/100,
> annonces **exclues** et non plus « grisées » quand un filtre Secteurs/NAF/Effectifs est actif).
>
> 2026-08-14 (v7) — **Filtre Effectifs + design des libellés (carte d'accueil)**.
> §3 `Carte.tsx` : 4ᵉ filtre **Effectifs** (`EFFECTIFS_OPTIONS` — 6 tranches 1-9 / 10-19 / 20-49 /
> 50-99 / 100-249 / 250+, `react-select` `isClearable`, icône `Users`), envoyé en `eff_min`/`eff_max`,
> intégré à `filtersKey` (retour page 1) **et au drill-down** (le détail suit le tableau, pas le
> cercle — même choix que les codes NAF). Grille des filtres `sm:grid-cols-3` → `sm:grid-cols-2
> lg:grid-cols-4`. Libellés des 4 filtres passés en **`font-semibold text-foreground`** (ils étaient
> `font-medium text-muted-foreground`).
> ⚠️ **Toutes les tranches partent de 1, jamais de 0** : `effectifs = 0` signifie « non renseigné »
> (19 351 reprises, 71 % des vendeurs), pas « aucun salarié ». Le filtre rejoint la règle d'exclusion
> des annonces (`annoncesExcluded`, effectif connu sur **4,2 %** de cette couche) et affiche une
> mention explicite quand il est actif — il n'est renseigné que sur **45 % des reprises et 29 % des
> vendeurs**, filtrer dessus écarte silencieusement le reste. Comme les codes NAF, il **ne filtre pas
> les cercles** (agrégats sans dimension effectifs) : la mention de portée le dit, en une phrase qui
> couvre désormais les deux filtres.
>
> 2026-08-14 (v7) — **Une seule requête par changement de filtre.**
> `Carte.tsx` : les deux **synchronisations d'état par effet** sont remplacées par des valeurs dérivées
> et un ajustement pendant le rendu.
> ⚠️ **Le piège** : `setTablePage(1)` posé dans un `useEffect` s'exécute **après** le rendu, donc après
> que l'effet de chargement a déjà tiré une requête avec l'**ancienne** page. Tout changement de filtre
> depuis une page > 1 partait donc **deux fois**. Invisible à l'écran — Inertia annule la requête en vol
> (`syncRequestStream` : `interruptible`, `maxConcurrent: 1`, `interruptInFlight()` à chaque visite) —
> mais le serveur exécutait pour rien une pagination fusionnée (0,5 à 1,4 s). Comportement
> **préexistant** (identique dans HEAD), qui touchait les 8 critères, pas seulement la taille de page.
> **Correctifs** : (1) `filtersKey` + `setTablePage(1)` appelé **pendant le rendu** — un `setState` en
> phase de rendu re-rend immédiatement, sans commit ni exécution des effets, si bien que le chargement
> ne voit que les valeurs finales (pattern React « adjusting state when props change ») ;
> (2) **`effectiveSort`** dérivé (`sort` filtré par `sortableCols`) remplace l'effet qui appelait
> `setSort(null)` quand une colonne devenait non triable — même cascade rendu → effet → rendu, et le
> tri choisi est désormais **mémorisé** : re-cocher la catégorie qui le rendait valide le réactive, au
> lieu de l'avoir silencieusement perdu. `sortableCols` remonte avant ses deux consommateurs (il était
> déclaré deux fois). ESLint : toujours **1 erreur préexistante** (`Date.now`, `react-hooks/purity`),
> vérifiée à l'identique sur HEAD — aucune règle `rules-of-hooks` / `exhaustive-deps` déclenchée.
>
> 2026-08-14 (v6) — **Filtre Codes NAF : une liste cherchable au lieu d'un
> champ aveugle.** Les 3 filtres de la carte d'accueil étaient déjà `isMulti` et cherchables — sauf
> celui-ci, qui était un `CreatableSelect` **sans `options`** : rien à parcourir, il fallait connaître
> le code par cœur. Il reçoit désormais **`NAF_OPTIONS`** = les 88 divisions INSEE de
> `utils/nafUtils.ts` (`NAF_DIVISIONS`, déjà côté front — 0 donnée, 0 requête, 0 prop ajoutée),
> libellées « 56 — Restauration… » ; la saisie libre reste possible pour un code précis (`62.01Z`),
> le filtre backend étant un LIKE par préfixe qui accepte les deux granularités. Helper
> **`nafChipLabel()`** pour que la puce retenue affiche le libellé et non le code nu.
> ⚠️ **`Object.entries` doit être trié** : JavaScript énumère les clés numériques (« 10 », « 11 »…)
> AVANT celles à zéro initial (« 01 », « 02 »…) — sans tri, la liste s'ouvrait sur la division 10 et
> reléguait l'agriculture en fin. Placeholders des 3 filtres reformulés en « Rechercher un secteur /
> une activité / un département… » : ils annonçaient une valeur par défaut (« Tous les secteurs »),
> ce qui ne laissait pas deviner qu'on pouvait taper dedans.
> Vérifié à l'exécution : `56` → 4 706 reprises, `62` → 580, `56+62` → **5 286 = la somme exacte**
> (le multi combine bien en OR), `62.01Z` → 332 (sous-ensemble de `62`), 3 divisions → 9 269 en 349 ms.
>
> 2026-08-14 (v5) — **Correctif : le tableau plantait quand aucune catégorie
> n'était cochée.** `LAYER_LABEL[tableLayers[0]].toLowerCase()` (compteur sous le tableau) levait une
> `TypeError` sur une sélection vide — `tableLayers[0]` valant `undefined`. État pourtant **atteignable
> et prévu** : décocher les trois cases (que la sentinelle `tabs: ['aucune']` gère explicitement côté
> serveur), ou n'avoir que les Annonces cochées avec un filtre secteur qui les exclut. Remplacé par
> **`summaryNoun`** (mémo unique couvrant les 3 cas : 0 catégorie → « résultat — aucune catégorie »,
> 1 → son nom, plusieurs → « reprises + vendeurs »). ⚠️ **`tsc` ne détecte pas ce genre d'accès** :
> sans `noUncheckedIndexedAccess`, `tableLayers[0]` est typé `CarteLayer` et non `CarteLayer | undefined`
> — les autres accès à `tableLayers[0]` du fichier sont, eux, gardés par `?? 'opportunites'`.
>
> 2026-08-14 (v4) — **Sélecteur de taille de page (carte d'accueil)**.
> §3 `Carte.tsx` : constante **`PER_PAGE_OPTIONS = [15, 50, 100]`** (miroir de
> `CarteController::TABLE_PER_PAGE_OPTIONS`) + state `perPage`, envoyé en `per_page` et **remettant la
> page à 1** — la borne de la fusion se resserre quand la taille de page monte (200 pages à 15, 30 à 100),
> la page courante pourrait sortir des pages restantes. Le contrôle « Par page » est rendu dans le slot
> `summary` de `CompanyPagination`, à côté du compteur (même markup que la liste Vendeurs). L'info-bulle
> de profondeur lit `tableData.last_page` au lieu de coder « 200 » en dur.
>
> 2026-08-14 (v3) — **Fiabilisation du tableau (carte d'accueil)**.
> §1 `lib/utils.ts` : **`isDeptLevelLocation()`** ajouté. §3 `Carte.tsx` : la colonne **Secteur est retirée
> de la couche Annonces** (`secteur_raw` vide sur JAL et Greffe, recopie du titre sur 90/107
> Transentreprise) — helper local `annonceSector()`, qui ne le montre que s'il diffère du titre, réutilisé
> par `SECTOR_COL` en vue fusionnée ; nouveau composant local **`LocationCell`** (marqueur `~` +
> info-bulle quand la position vaut pour un département, pas une commune) ; `tableLayers` dérive
> désormais de `checkedLayers` **moins les annonces** quand un filtre Secteur/NAF est actif — la règle est
> appliquée **avant** la requête, sinon `layersKey` ne correspondrait plus aux `tabs` renvoyés et le
> tableau resterait vide ; mention « Annonces exclues » + état vide dédié ; `nafApplies` couvre maintenant
> **reprises ET vendeurs** (le filtre NAF ne s'appliquait qu'aux reprises) ; **`freshnessLabel`** sous le
> filtre Fraîcheur (« Reprises 07/06/2026 · Vendeurs 30/04/2026 · Annonces 13/08/2026 »).
> ⚠️ Le drill-down d'un cercle **Annonces** n'envoie plus `familles` : les cercles de cette couche ne sont
> pas filtrés par secteur, et les envoyer ouvrait un popup **vide** sur un cercle grisé mais cliquable.
> §5 `HomeMap` : `DrillRow` et `LocatedCard` portent le même marqueur `~`.
>
> 2026-08-14 (v2) — **Compteurs sur les cases à cocher, dans les deux vues**.
> §3 `Carte.tsx` : helper `pillCount(layer)` — en vue carte, les entités localisables déjà en props
> (instantané) ; en vue tableau, `tableData.counts` renvoyé par le serveur (résultats réels pour les filtres
> courants, recherche texte et codes NAF compris). `null` tant que la première réponse n'est pas arrivée :
> pas de nombre plutôt qu'un faux. Le tableau se charge désormais **même sans aucune case cochée** (aucune
> ligne, mais les compteurs indiquent ce que chaque case rendrait) — sentinelle `tabs: ['aucune']`, et
> `counts: 1` envoyé par cette vue seule.
> ⚠️ **Changement de comportement du drill-down** : « Voir tout dans le tableau » (popup d'un cercle)
> `setActiveLayers([layer])` — il **décoche les autres catégories** pour n'ouvrir que celle du cercle
> cliqué, sur son département. Auparavant il basculait `tableTab`, sans effet sur les couches de la carte :
> revenir à la carte affichait donc toujours les trois. Désormais l'état est partagé, il faut recocher.
>
> 2026-08-14 — **Carte d'accueil : le tableau fusionne les catégories cochées**.
> §3 `Carte.tsx` : le state `tableTab` (une catégorie à la fois) est **supprimé** — le tableau lit le même
> `activeLayers` que la carte, donc les chips sont des cases à cocher dans les deux vues, toutes cochées au
> départ. Nouveaux helpers : `buildMergedColumns()` (colonnes communes + colonne **Type** colorée),
> `MERGED_SORTABLE_COLS` / `sortableFor()` (les critères triables changent avec la sélection, un tri devenu
> impossible retombe sur le défaut), `LAYER_COLOR`, `DATE_LABEL`. `SortableTh` reçoit désormais la liste des
> colonnes triables (`sortable`) au lieu d'une couche. `buildColumns` reste utilisé dès qu'une seule
> catégorie est cochée : la vue détaillée d'hier n'est pas perdue, elle devient le cas « une seule case ».
> En fusion, la nature de chaque valeur ambiguë est rappelée sous la donnée — montant « demandé » vs
> « estimée », date « procédure / dernier signal / publiée », score « M&A / cession » (trois échelles) — et
> le compteur nomme les catégories incluses. Cas 0 case cochée : message explicite, aucune requête émise.
>
> 2026-08-13 (v2) — **Carte d'accueil : colonnes propres à chaque couche**.
> §3 `Carte.tsx` : le tableau n'a plus un jeu de colonnes commun aux 3 couches mais un jeu **construit par
> couche** (`buildColumns(tab, nameCell)` + type local `CarteColumn { id, label, sort?, className, render }`) —
> `<thead>`/`<tbody>` deviennent une projection de ce tableau (plus de JSX dupliqué, `colSpan` dérivé de
> `columns.length`). Reprises : Nom · SIREN · Localisation · **Secteur** · **Effectifs** · **CA** ·
> Valorisation · **Procédure** · Score. Vendeurs : … **Secteur** · **Signaux (+ nature)** · **Dirigeant
> (+ âge)** · **Effectifs** · **CA** · **Dernier signal** · Prob. cession — la colonne Valorisation, vide
> à 99,3 %, est **retirée**. Annonces : … **Secteur** · Prix demandé · **CA** (comptable, sinon fourchette
> annoncée par le cédant) · **Publiée le** — la colonne Score, vide à 97 %, est **retirée**.
> Badges d'état sous le nom : `StatusBadge` (affiché sur les vendeurs **seulement** quand le statut est
> informatif — 98,7 % sont « healthy »), Plan de cession, **Dissolution**, **Annonce active**.
> `rowSubtitle` réduit à ce qui n'a pas sa propre colonne (forme juridique / motif) pour ne rien afficher
> deux fois. Helpers ajoutés : `DASH` (une absence s'affiche, jamais une cellule vide), `formatSignalTypes`.
> `SortableTh` accepte `col?` (en-tête inerte). Vérifié : `tsc` OK, build Vite OK, Prettier OK, 1 erreur
> ESLint **préexistante** (`Date.now` ligne 641, hors diff). **Revue du diff (même jour)** : 4 champs
> arrivaient du back sans être rendus — désormais affichés. `dirigeant_role` rejoint l'âge sur la ligne
> secondaire de la colonne Dirigeant (« Gérant · 63 ans ») ; `effectifs` et `valuation` des annonces passent
> dans `rowSubtitle` (13 % et 0,6 % des lignes — trop rares pour une colonne, trop utiles pour être jetés) ;
> **`listing_url`** devient un lien « annonce d'origine » (`stopPropagation`) sur les annonces à SIREN
> résolu — sans lui, la ligne menant à la fiche entreprise, l'annonce du portail devenait inatteignable.
>
> 2026-08-13 — **Carte d'accueil : exploitabilité du tableau**. §1 `lib/utils.ts` :
> 6 exports ajoutés — `LEVEL_LABELS`/`getLevelLabel` (libellés FR des deux échelles ; **supprime 2 doublons**
> locaux dans `ModuleVendeur/Vendeurs.tsx` et `VendeurScoreCard.tsx`), `cleanText`, `rowCity`, `rowLocation`,
> `deptFromPostalCode`. §3 `Carte.tsx` : colonne **SIREN**, **en-têtes triables** (`SortableTh` +
> `SORTABLE_COLS`, `aria-sort` sur le `<th>`), en-tête de score contextuel, niveaux traduits, localisation
> lisible, total toujours affiché, filtres grisés hors portée. §5 `HomeMap` : `DrillRow`/`LocatedCard`
> réutilisent `rowLocation`/`cleanText` ; `localizeRow` géocode via **`rowCity`** (⚠️ il envoyait « 34 » —
> un code département — à la BAN, qui renvoyait un point arbitraire) ; `companyToRow` renseigne `dept` depuis
> `postal_code` (nouveau champ de `CompanyMapItem`). Effectifs `0` (= non renseigné) plus affichés.
>
> 2026-08-12 — **Analyse Sectorielle : fiabilisation**. §3 `AnalyseSectorielle.tsx` : 7 → **5 panels**. Colonne « Prix moy. » → **« Prix médian »** (helper local `formatPrix()`, moyenne en ligne secondaire avec tooltip). Panneau « Âge de l'entreprise à la cession » **supprimé** (mesurait la société acquéreuse) ; « dirigeants cédants » → **« repreneurs »**. `TypeActe` : `'apport'` → `'indetermine'`. Filtres « Période (de → à) » retirés. `SecteurData` (`SecteurBarChart.tsx`) : champ `prix_median` ajouté.
>
> 2026-06-08 — **Carte d'accueil : markers individuels TOUTES couches (zoom ≥ 8)**. §3/§5 `Carte.tsx`/`HomeMap` : les couches **Reprises** (rouge) et **Vendeurs** (bleu) éclatent désormais en markers individuels groupés au zoom ≥ 8 (avant : seules les **Annonces**) — la carte d'accueil affiche enfin les mêmes points que les cartes des modules. Reprises/Vendeurs chargés en `fetch` par viewport sur `/api/analytics/companies-map` (`include_unscored=1`) + `/api/module-vendeur/companies-map` (départements visibles, debounce 400 ms — pattern `GeographicMap`) ; Annonces via la prop `annoncesItems`. `ZoomWatcher`→`MapWatcher` (émet zoom **+ bounds**) ; icônes génériques `layerMarkerIcon(color)`/`layerClusterIcon(color)` (suppression du doublon annonces) ; `markersShownFor(layer)` (masque les cercles d'une couche dès que ses markers sont affichés) ; `companyToRow()`. Nouveau type partagé `CompanyMapItem`. Exception ADR-001 (fetch dépendant du viewport) documentée.
>
> 2026-06-07 — **Carte : markers d'annonces (zoom ≥ 8) + plan de cession**. §3/§5 `Carte.tsx`/`HomeMap` : la couche **Annonces** passe en **markers individuels groupés** (`MarkerClusterGroup` de `react-leaflet-cluster`) au zoom ≥ 8 (cercles dept en dessous) ; popup = `LocatedCard` réutilisé ; position = coords précises (commune géocodée via `listings:geocode`) sinon préfecture + jitter. `annoncesItems` chargé en `Inertia::optional` (lazy au 1er zoom ≥ 8, `router.reload({only:['annoncesItems']})`). Badge ⚖️ **« Plan de cession »** (icône `Gavel`) : `HomeMap` (drill `DrillRow` + popup dept « dont X »), `FiltersPanel`/`CompanyTable` (filtre « Plan de cession ouvert » + badge liste), `Entreprises.tsx` (param + export), `EntrepriseDetails` (badge en-tête).
>
> 2026-06-06 — **Carte d'accueil : filtre de fraîcheur**. §3 `Carte.tsx` : segmented control « Fraîcheur » (Tout / 7j / 30j / 90j / 1an, icône `Clock`) dans la barre héro — state `period` (défaut `'all'`), constantes `PERIOD_OPTIONS`/`PERIOD_DAYS`/`PERIOD_FIELD`. S'applique à la carte (`mapLayers.aggregate` choisit le compteur par tranche pré-calculé `count_7d/30d/90d/365d`) ET au tableau/drill (les 2 `useEffect` envoient `since_days`). `HomeMap` inchangé (reçoit `layers` déjà dimensionnés). Types : `CarteFreshnessCounts` + `CartePeriod` (cf. `types/CLAUDE.md`). Back : `App\Support\Freshness` (source unique des tranches).
>
> 2026-06-05 (v2) — **Carte d'accueil : enrichissement des données affichées**. §1 `lib/utils.ts` : +`formatEuro()` (€ compact) + `formatDateShort()` (helpers partagés). §3 `Carte.tsx` : colonne « Valorisation »/« Prix demandé » (libellé dynamique) + ligne secondaire contextuelle par couche (`rowSubtitle`) + `StatusBadge` santé pour les reprises (réutilise `StatusBadge`/`formatEuro`/`formatDateShort`). §5 `HomeMap` : `DrillRow` reçoit `layer` + ligne de détail compacte (valeur + 1 métrique) ; `LocatedCard` affiche la valorisation/prix. Champs alimentés par `CarteController` (déjà chargés, 0 requête). Type `CarteTableRow` étendu (8 champs optionnels : valuation/effectifs/health_status/signals/age/price/date/motif).
>
> 2026-06-05 — **Carte d'accueil : barre héro + multi-filtres + drill-down**. §3 `Carte.tsx` : barre de filtres « héro » (recherche ville centrale `CitySearchBox size="lg"`, couches en cases à cocher, filtres multi-sélection `react-select` secteurs/départements + `creatable` codes NAF), drill-down (clic cercle → liste, clic ligne → localisation + carte entreprise Street View, Ctrl/Cmd+clic → fiche). §5 `HomeMap` : drill-down complet (`onDrill`/`drill*`, `DrillRow`, `localizeRow` précis→BAN→préfecture, `LocatedCard` Street View), `focusCoords`, `sectorFilterActive` (grise les annonces), `zoomToDept` ; mention « pas de drill-down v1 » retirée. §5 `CitySearchBox` : prop `size`. Type `CarteTableRow` étendu (`lat`/`lng`/`dept`).
>
> 2026-06-02 — Nouvelle page d'accueil cartographique. §1 : ajout `pages/Carte.tsx`, `components/carte/HomeMap.tsx`, `components/common/CitySearchBox.tsx`, `lib/departmentCoordinates.ts`. §3 : ligne `Carte` (route `/`, props `layers`/`familles`/`tableData?`) ; Dashboard déplacé sur `/tableau-de-bord`. §5 : `HomeMap` (`components/carte/`) + `CitySearchBox` (`components/common/`) documentés. Review PR : prop `annoncesItems` retirée (inutilisée) ; `GeographicMap` retrofité pour utiliser `CitySearchBox` (plus de duplication).
>
> 2026-05-28 (v6) — Pattern 5 ajouté : Export PDF (`window.print()` + `document.title` + `afterprint` restore + classes `print:hidden`/`print:flex`). Implémenté sur `EntrepriseDetails.tsx`, `CessionDetail.tsx`, `VendeurDetail.tsx`.
>
> 2026-05-22 (v5) — `ModuleVendeur/` : compteur 5→7 pages (VendeurDetail.tsx + AcquereurDetail.tsx ajoutés dans le listing). `Analyse.tsx` : props corrigées (`score_by_famille`, `age_dirigeant`, `top_departements`) + props manquantes ajoutées (`carte_data`, `total_vendeurs`, `signal_types`, `familles`, `filters`) + description enrichie (sélecteur famille NAF, carte géographique, taux couverture, types signaux).
>
> 2026-05-21 (v4) — `ModuleVendeur/Analyse.tsx` ajoutée (5ème page — analytics scoring vendeur). `VendeurScoreCard` documenté dans `module-vendeur/`. `Analytics.tsx` : prop `topNafCodes` ajoutée, card "Top 10" supprimée, `topOpportunities` retirée. Section 3 : tableau Module Vendeur pages ajouté.
>
> 2026-05-21 (v3) — `Entreprises.tsx` : mode par défaut passé à `'opportunities'` — les deux routes (`/entreprise` et `/opportunites`) ouvrent en mode opportunités. Sidebar : item "Entreprises" renommé "Opportunités" (icône `Target`). Item sidebar "Opportunités M&A" supprimé.
>
> 2026-05-21 (v2) — `Entreprises.tsx` : toggle `viewMode` restauré avec prop `initial_mode` — `CompanyController` et `OpportunitiesController` passent tous deux `'opportunities'`. `Opportunites.tsx` rendue obsolète (aucun contrôleur ne la rend). `FiltersPanel` : `sectors: string[]` → `naf_search: string`. Filtre `has_public_contracts` ajouté (marchés DECP).
>
> 2026-05-21 — `FiltersPanel` (`components/entreprises/`) : interface `Filters` — `sectors: string[]` remplacé par `naf_search: string` (input texte libre, ex: "47.11Z" ou "4711"). Prop `sectors` supprimée du composant. Pages `Entreprises.tsx` et `Opportunites.tsx` mises à jour : `defaultFilters` + `fetchParams` + appel FiltersPanel. `CompanyRepository` : filtre NAF dual LIKE (format avec et sans point).
>
> 2026-05-02 (v2) — `EntrepriseDetails.tsx` : Pattern 3b ajouté — fetch POST enrichissement avec `Accept: application/json` + `res.text()`+`JSON.parse()` + cas 419 explicite + `enrichedTypes` Set state pour checkmark immédiat. `inpiDone` basé sur `company.inpi_enriched_at` (prop Inertia) + `enrichedTypes.has('inpi')`.
---

> Historique des modifications : voir `git log`.
