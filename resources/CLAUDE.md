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
    │   │                                # + (août 2026) SCORE_LEVELS (ordre d'affichage, miroir de NiveauOpportunite::NIVEAUX) / getLevelRange() (plage affichable, ex. « 65-74 » — le SEUL endroit où une borne s'écrit)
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
    │   ├── nafUtils.ts                  # Fonctions NAF (divisions, libellés, couleurs) + réexports de nafData
    │   └── nafData.ts                   # Lit resources/naf/familles.json — fichier PARTAGÉ avec config/naf.php.
    │                                    # ⚠️ Plus de synchro manuelle : la dérive PHP/TS est impossible par construction.
    │                                    # Le backend n'envoie que des SLUGS ; le libellé se résout via familleLabel()
    ├── components/
    │   ├── ui/                          # 15 composants Shadcn/UI (button, card, input, badge…, toast)
    │   ├── ErrorBoundary.tsx            # Error Boundary React global (racine de components/)
    │   ├── BodaccAnnouncementDisplay.tsx # Affichage formaté d'une annonce BODACC (racine de components/)
    │   ├── common/                      # SearchBar, StatsCard, StatusBadge, LoadingSpinner, CimeoLogo, ThemeSelector, CitySearchBox, SortIcon, FilterSelect, ScoreLevelLegend, ExportCsvButton, SegmentedControl
    │   ├── carte/                       # HomeMap (carte multi-couches react-leaflet) + SavedSearches (recherches enregistrées)
    │   ├── analytics/                   # TimelineChart, SectorChart, GeographicMap
    │   ├── company/                     # OpportunityScoreCard, ValuationCard
    │   ├── dashboard/                   # StatsCardsGrid, RecentScansList, CompanySearchWidget
    │   ├── entreprise-details/          # 7 cards : HealthStatusCard, CompanyInfoCard, OfficersListCard, FinancialDataCard, DifficultyReasonsCard, ProcedureTimelineCard, AnnouncementsList
    │   ├── entreprises/                 # FiltersPanel, CompanyTable, CompanyPagination
    │   ├── opportunites/                # OpportunitiesStatsBar, FavoriteNoteModal
    │   ├── module-cessions/             # SecteurLineChart, SecteurBarChart, DepartementMapCessions, SourcesMethodologie
│   └── module-vendeur/              # VendeurSearchWidget (recherche SIREN/nom avec suggestions live + résultats après submit) · VendeurScoreCard (probabilité de cession — niveaux tres_probable/probable/possible/faible) · ListingsMap (carte Leaflet annonces légales — cercles par dept colorés par source dominante, flyTo, popups cliquables, SSR guard)
    └── pages/
        ├── ModuleEntreprisesActives/   # Module « Entreprises actives » (2 pages) — marché INSEE
        │   ├── Index.tsx               # Liste filtrable des sociétés commerciales actives — aucun score, aucune couleur de santé.
        │   │                           # Pagination via `CompanyPagination`, bornée à `MAX_PAGE` (2 000) — miroir de la règle `page` de EntreprisesActivesRequest
        │   │                           # Lignes cliquables → Detail.tsx (le nom porte un vrai `<Link>`, le reste de la ligne un handler qui s'efface si la cible est déjà un lien)
        │   └── Detail.tsx              # Fiche d'une entreprise active — 6 sections (identité, statut légal, activité, effectif, création, siège) + source/fraîcheur.
        │                               # 100 % `sirene_entreprises` : ni CA, ni dirigeants, ni capital (SIRENE est un registre d'identité). Passerelle vers les modules qui qualifient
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
| Carte d'accueil | `Carte.tsx` | `layers`, `familles`, `tableData?` | **Route `/` (page d'accueil cross-module)**. **Sélecteur « Je regarde : Opportunités \| Le marché » (août 2026)** — rendu en vue **Tableau uniquement**, il bascule le tableau sur le stock SIRENE (4,3 M de sociétés actives). ⚠️ Un sélecteur à part, PAS une 4ᵉ case à cocher : les cases pilotent la carte ET le tableau (« ce qui est coché s'affiche dans les deux vues »), or le marché n'a pas de cercles — une 4ᵉ case apparaîtrait en vue Carte sans rien y représenter. ⚠️ État `tableSource` **séparé** d'`activeLayers` : passer sur le marché puis revenir retrouve les cases exactement comme on les avait laissées. La source voyage dans le paramètre **`tabs` existant** (`tabs[]=actives`) — donc mémorisée par une recherche enregistrée sans aucune règle à ajouter, ni ici ni dans `SavedSearchRequest`. Colonnes propres (Entreprise · SIREN · Localisation · Secteur · Effectif · Forme · Catégorie · Créée le), **sans score ni valorisation** ; filtre Âge du dirigeant neutralisé (« Non publié par l'INSEE ») ; mentions de couverture affichées (78 % de sièges rattachés, 27 % d'effectifs, fraîcheur = date de **création**). Carte interactive multi-couches (`HomeMap`) : reprises (scorées + non scorées) + vendeurs potentiels + annonces officielles, superposées en cercles par département (qui éclatent en **points individuels groupés** au zoom ≥ 8, pour les 3 couches). **Barre de filtres « héro »** (habillage du widget « Rechercher une entreprise ») : toggle **Tableau/Carte** (le **Tableau est la vue par défaut** depuis août 2026 — `viewMode` initialisé à `'tableau'`, et c'est le premier bouton), recherche de ville centrale (`CitySearchBox size="lg"`), couches en **cases à cocher**, et **4 filtres** : secteurs + départements (`react-select` `isMulti`), codes NAF (`react-select/creatable` **alimenté par les 88 divisions INSEE** de `utils/nafUtils.ts` — cherchable par libellé, saisie libre conservée pour un code précis), effectifs (`EFFECTIFS_OPTIONS`, 6 tranches, tranche unique), **âge du dirigeant** (`AGE_OPTIONS`, 5 tranches : −50 / 50-54 / 55-59 « approche » / 60-70 « zone de cession » / 70+, tranche unique, envoyé en `age_min`/`age_max`). **Drill-down carte** : clic sur un cercle → liste détaillée des entités du département (popup, via `tableData`) ; clic sur une ligne → **localisation** sur la carte (précis si géocodé, sinon préfecture du dept) + **carte entreprise** (photo Street View) ; Ctrl/Cmd+clic → fiche en nouvel onglet. Le tableau liste les entités des catégories cochées, filtrées par les mêmes critères, avec une **pagination numérotée** (composant partagé `CompanyPagination`, slot `summary` pour le compteur maison + `disabled` pendant le chargement) et un **sélecteur de taille de page 15/50/100**, une **colonne SIREN**, des **en-têtes cliquables** (composant local `SortableTh` + `SORTABLE_COLS`, miroir de `CarteController::SORTABLE` — les colonnes non triables pour la couche rendent un en-tête inerte ; `aria-sort` porté par le `<th>`, pas par le bouton), un **en-tête de score contextuel** (`SCORE_HEADER` : Score M&A / Prob. cession / Score vendeur — trois échelles différentes), des **niveaux traduits** (`getLevelLabel`), une **localisation lisible** (`rowLocation` : « PARIS (75) », plus jamais « 75 » ni `[ND]`), un **total toujours affiché** (même sur une seule page), les **annonces exclues et le disant** dès qu'un filtre Secteurs, NAF ou Effectifs est actif (elles ne portent ni activité codifiée ni effectif exploitable — les garder mélangerait lignes filtrées et non filtrées), et une **colonne « Valorisation »/« Prix demandé »** (libellé dynamique) + une **ligne secondaire contextuelle** par couche (`rowSubtitle` : reprises → effectifs + `StatusBadge` santé ; vendeurs → nb signaux + âge dirigeant ; annonces → date + motif). Le drill-down (`DrillRow`) et la carte entreprise (`LocatedCard`) affichent aussi valorisation/prix + 1 métrique. Réutilise `StatusBadge`, `formatEuro`, `formatDateShort`. **Export CSV** (`ExportCsvButton`, août 2026) : posé en bas à droite de la carte de filtres, sur la même ligne que « Enregistrer cette recherche », précédé d'un **`SegmentedControl` « Ma sélection / + Le marché »**. ⚠️ Un sélecteur VISIBLE, et non une case discrète ni un menu replié : il change le CONTENU du fichier, il doit se lire sans qu'on le cherche (une case à cocher `text-xs` y est passée quelques heures — invisible). ⚠️ Ce réglage n'est PAS un filtre : elle ne part ni dans l'URL ni dans une recherche enregistrée (état local `withMarket` → `exportParams`), parce qu'elle décrit ce qu'on emporte, pas ce qu'on regarde. Elle se désactive sous filtre d'âge (`marketExcluded`, miroir d'`excludesActives()` : SIRENE ne contient aucun dirigeant). Au-delà de 25 000 lignes le serveur REFUSE et le bouton affiche un toast — il n'y a plus d'étiquette passive annonçant le plafond. ⚠️ **Sa place n'est pas décorative** — il vit avec les filtres parce que c'est eux qu'il emporte (il construit son URL depuis `filterParams`, la source unique), et il reste donc utilisable **dans les deux vues**, pas seulement dans le Tableau. Il rend la sélection ENTIÈRE, plafonnée côté serveur — pas la page affichée. Désactivé pendant un chargement, quand aucune couche n'est cochée, et (vue Tableau seulement, où le total est connu) quand la sélection est vide. **Sociétés de détention (ADR-006)** : la couche Vendeurs les écarte. ⚠️ La mention qui le disait sous les cases a été **retirée** (août 2026) : l'exclusion demeure côté serveur, mais elle n'est plus expliquée à l'écran — chercher une SCI qu'on sait exister ne donne donc plus d'indice. ⚠️ **Pas de bascule ici**, contrairement au Module Vendeur : les cercles sont un agrégat précalculé `dept × famille × 4 tranches de fraîcheur` — la rendre optionnelle doublerait ce cube et rendrait les compteurs de période ambigus. La carte découvre, le Module Vendeur prospecte. `tableData` chargé via `router.reload({ only: ['tableData'], data: {...} })` (pattern ADR-001, pas de fetch ; `Inertia::optional` côté backend `CarteController`). `layers` agrégées par dept×famille, filtrage couches/secteurs/départements 100 % client. |
| Dashboard | `Dashboard.tsx` | `stats`, `topOpportunities` | KPIs globaux + top 10 — **route `/tableau-de-bord`** (déplacé de `/` le 2026-06-02) |
| Entreprises | `Entreprises.tsx` | `sectors`, `departments`, `stats?`, `initial_mode?` | Page duale — les deux routes (`/entreprise` et `/opportunites`) passent `initial_mode='opportunities'` (mode par défaut). Toggle `viewMode: 'all' \| 'opportunities'` : mode `all` → `/api/companies` (tri nom), mode `opportunities` → `/api/opportunites` (tri score, filtres M&A complets, stats bar, favoris, export). Filtres communs incluent `has_public_contracts` (marchés DECP). **Hydratation depuis la query string (août 2026)** : `naf_search`, `level`, `health_status`, `procedure_freshness`, `departments[]` et `search` sont relus **au montage**, par un initialiseur paresseux — un lien entrant ouvre donc la page déjà filtrée (c'est ce qui rend enfin actif le lien « voir les reprises du secteur » de l'Analyse Sectorielle, inerte jusque-là). ⚠️ **Jamais dans un `useEffect`** : lu après le rendu, il partirait d'abord une requête avec les filtres par défaut (même piège que `Carte.tsx`, cf. §12). ⚠️ **Hydratation SEULEMENT** — la page ne réécrit pas l'URL ensuite : la query string y est un point d'**entrée**, pas l'état canonique des filtres comme sur `/` (cf. « État d'une page dans l'URL », `CLAUDE.md` racine). |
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

### Module Entreprises actives (`pages/ModuleEntreprisesActives/`)

| Page | Route | Props Inertia | Description |
|------|-------|--------------|-------------|
| `Index.tsx` | `/entreprises-actives` | `entreprises`, `filters`, `familles`, `departements`, `derniere_maj` | Liste filtrable du marché actif INSEE. Lignes cliquables → fiche |
| `Detail.tsx` | `/entreprises-actives/{siren}` | `entreprise`, `presence`, `back_url` | Fiche d'une entreprise active — identité, statut légal, activité, effectif, création, siège, source/fraîcheur |

⚠️ **Ce module ne qualifie rien** : ni score, ni niveau, ni `health_status`, ni couleur de santé —
sur aucune des deux pages. Ne pas y importer `StatusBadge` ni `getLevelBadgeClass`.

**Filtres de `Index.tsx` — deux pièges de couverture, corrigés en août 2026 :**

⚠️ **La tranche « Sans salarié » (`min = max = 0`) est indispensable, pas décorative.**
`effectif_approx = 0` porte **73,3 % de la table** (tranches INSEE `NN` non employeur + `00`).
Sans elle, choisir « 1 à 9 » faisait disparaître 3,16 M d'entreprises sans le dire. Les 5 tranches
forment une **partition exacte** de la table — ne pas en ajouter une qui chevauche.

⚠️ **`hasBound()` et non `!!` / `||` sur les bornes d'effectif : `0` est falsy en JS.** Un
`initialFilters.effectif_min || undefined` effaçait la tranche « Sans salarié » dès qu'un AUTRE
filtre changeait, et masquait le bouton « Réinitialiser ». Même piège que `hasValidNumericFilter`
côté backend (`CompanyRepository`).

⚠️ **L'option catégorie « Non renseignée » (`NC`) se traduit en `IS NULL` côté serveur.**
`categorie_entreprise` manque sur **37,9 %** de la table, très inégalement selon la forme juridique
(32 % des SAS, 74 % des SA) : cocher « PME » retirait 1,6 M d'entreprises. La page affiche
l'avertissement de couverture (`categorieAmpute`) dès que le filtre est actif sans `NC` — même
principe que la mention « Annonces exclues » de la carte d'accueil. Miroir de
`SireneRepository::CATEGORIE_NON_RENSEIGNEE`.

**Retour à la liste (`?back=`)** — `Index.tsx` accroche `window.location.search` au lien de chaque
ligne ; `Detail.tsx` rend le `back_url` que le serveur en a reconstruit. C'est la query string qui
porte l'état de la liste (tout passe par `router.visit({ data })`), donc rien à recopier à la main.
Retenu plutôt que l'historique du navigateur : marche aussi sur un lien partagé, un onglet ouvert
par Ctrl+clic ou un rechargement. ⚠️ Côté serveur, `back` n'est **jamais** rejoué tel quel —
cf. `EntreprisesActivesController::backUrl()` (redirection ouverte).

**Ligne cliquable** — le nom porte un vrai `<Link>` (focus clavier, Ctrl/⌘+clic et clic milieu
natifs) ; le `<tr>` ne fait que rattraper le clic sur le reste de la ligne, et **s'efface quand la
cible est déjà un lien** (`event.target.closest('a')`), sinon la navigation partirait deux fois.

⚠️ **La passerelle vers les autres modules ne s'affiche que sur `presence.in_companies`** pour le
lien `/entreprise/{siren}` — pas sur `is_known`. Cette route synchronise via l'API SIRENE tout SIREN
absent de `companies` : un SIREN connu par la seule annonce de cession n'a pas de ligne `companies`,
et le lien la ferait créer.

⚠️ **Le libellé NAF affiché est celui de la DIVISION** (`NAF_DIVISIONS[nafDivision(code)]`), signalé
comme tel. SIRENE ne publie pas le libellé du code exact — l'inventer serait pire que de s'en passer.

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

### Notifications (`components/ui/toast.tsx`)

`ToastProvider` + `useToast()` — notifications transitoires en bas à droite.

```tsx
const toast = useToast();
toast({ title: 'Export impossible', description: '…', variant: 'destructive' });
```

Monté **à la racine** (`app.tsx`, dans `ThemeProvider`) et non dans un layout : une page qui ne
passe pas par `app-sidebar-layout` doit pouvoir notifier elle aussi.

⚠️ **Écrit à la main, et c'est délibéré.** Ni Radix ni Headless UI ne fournissent de toast dans ce
projet : `@radix-ui/react-toast` n'est PAS dans les 16 paquets Radix installés, et Headless UI n'a
pas ce composant. Un toast n'ayant besoin d'aucune primitive (pas de focus à piéger, pas de portail
obligatoire), la règle du projet s'applique — un wrapper dans `components/ui/`, pas une dépendance
de plus. **Ne pas installer `sonner`** sans ADR.

⚠️ `role="alert"` sur `destructive`, `role="status"` sinon : une erreur qui bloque une action
justifie d'interrompre un lecteur d'écran, pas une simple information.

⚠️ `useToast()` hors provider renvoie un **no-op** au lieu de lever — un bouton d'export ne doit pas
faire tomber la page parce que sa notification n'a nulle part où s'afficher.

⚠️ L'identifiant vient d'un compteur en `ref` incrémenté **dans le handler** : une clé tirée pendant
le rendu (`Date.now()`, `Math.random()`) est proscrite côté front (§12).

⚠️ `z-[2000]` : les contrôles Leaflet montent à 1000, un toast au-dessus de la carte d'accueil
passerait dessous avec un z-index plus bas.

### Common (`components/common/`)

| Composant | Props clés | Usage |
|-----------|-----------|-------|
| `StatsCard` | `icon`, `title`, `value`, `variant` | KPI dans toutes les pages |
| `StatusBadge` | `status: HealthStatus` | Badge coloré selon le statut |
| `SearchBar` | `value`, `onChange`, `placeholder` | Barre de recherche |
| `LoadingSpinner` | — | État de chargement |
| `CimeoLogo` | — | Logo SVG de la plateforme |
| `ThemeSelector` | — | Sélecteur de thème clair/sombre |
| `ScoreLevelLegend` | `layout?: 'row' \| 'grid'`, `className?` | Légende des niveaux de score, **bornes dérivées** de `LEVEL_THRESHOLDS` via `getLevelRange()`. ⚠️ Trois écrans recopiaient ces bornes en dur et **deux affichaient encore 60-74 / 40-59** après le passage à 75/65/55 : la carte peignait un département en jaune sous une légende qui annonçait autre chose. Ne jamais réécrire une plage de score dans une page. ⚠️ `GeographicMap` la rend derrière `showLevelLegend` — la même carte sert AUSSI l'échelle vendeur (`tres_probable`…`faible`), à laquelle cette légende ne s'applique pas. `Documentation.tsx` garde volontairement sa propre forme (cartes avec description) : même information, mise en page différente — pas de sur-factorisation |
| `CompanyPagination` (`components/entreprises/`) | `pagination: PaginationState`, `onPageChange`, `itemNoun?`, `searchQuery?`, **`summary?: ReactNode`**, **`disabled?: boolean`** | Pagination numérotée (ellipses, Préc./Suiv.) — **le composant de pagination du projet**, à réutiliser plutôt que de recâbler les primitives `ui/pagination`. Fonctionne aussi bien avec `usePaginatedFetch` qu'avec une pagination pilotée par Inertia (`ModuleVendeur/Annonces.tsx`, `Carte.tsx`). **`summary`** (août 2026) remplace la phrase « Affichage de la page X sur Y » par un compteur maison quand la page a des précisions que cette phrase ne porte pas — et le compteur reste alors affiché **même sur une seule page** (seule la nav disparaît ; sans `summary`, le composant rend `null` comme avant). **`disabled`** neutralise la nav pendant un chargement. ⚠️ `generatePageNumbers` est encore réimplémentée dans `ModuleVendeur/Vendeurs.tsx` et `ModuleCessions/Entreprises.tsx` (3 copies) — à factoriser sur ce composant |
| `FilterSelect` / `FilterMultiSelect` (`components/common/FilterSelect.tsx`) | `options`, `value`/`values`, `onChange`, `label?`, `icon?`, `placeholder?`, `emptyMessage?`, `disabled?`, `className?` ; multi seul : `creatable?`, `createLabel?`, `labelFor?` | **Le composant de filtre déroulant du projet** — habillage `react-select` unique (août 2026). `FilterSelect` = choix unique, **générique** sur l'option (les tranches d'effectif/âge portent leurs bornes et reviennent typées à `onChange`, sans cast) ; `FilterMultiSelect` = multi, **exposant des `string[]`** et non des options (les 3 appelants refaisaient tous le même aller-retour `options.filter(...)` / `opts.map(o => o.value)`). ⚠️ **Ne jamais réintroduire de `styles={...}` local** : l'objet était recopié **3 fois** — `Carte.tsx` et `ModuleEntreprisesActives/Index.tsx` identiques au caractère près, `FiltersPanel.tsx` divergent (40 px, pas de `backgroundColor`, `menu` z-index 100 au lieu d'un portail) **et recréé à chaque rendu**. Le menu passe systématiquement par un **portail** (`document.body`, garde SSR) : sans lui il est rogné par le conteneur Leaflet de la carte d'accueil, et un `z-index` ne protège pas d'un `overflow: hidden`. Le libellé est **associé au champ** (`htmlFor`/`inputId` via `useId`) — aucun des 3 appelants ne le faisait. ⚠️ Pourquoi pas `ui/select` (Shadcn/Radix) : il ne fait ni la recherche à la frappe ni le multi |
| `ExportCsvButton` | `href`, `label?`, `disabled?`, `variant?`, `size?`, `className?` | **Le bouton de téléchargement CSV du projet** — `Button` Shadcn + icône `Download`, état occupé (`Loader2`), et **`fetch` + blob** plutôt qu'une navigation. ⚠️ **Pourquoi `fetch` et non `window.location.href`** (l'idiome d'origine) : un export peut être REFUSÉ par le serveur (plafond de lignes, sélection vide) et une navigation afficherait alors une page d'erreur brute à la place du tableau. La réponse est donc inspectée — `text/csv` se télécharge via un blob, `application/json` devient un toast. Corrige au passage le bouton mort de `Entreprises.tsx` (route inexistante) : il affiche un message au lieu d'un 404 plein écran. ⚠️ Toujours pas Inertia : la réponse est un FICHIER, pas une page — un `router.visit()` attendrait une réponse Inertia qui n'arrivera jamais. Exception assumée à ADR-001. Factorisé en août 2026 depuis **4 copies** du même bloc (`Opportunites`, `Entreprises`, `ModuleCessions/Entreprises`, + la carte d'accueil). `variant`/`size` existent uniquement pour que les 3 appelants historiques gardent leur apparence — ne pas en ajouter d'autres sans raison visuelle |
| `SegmentedControl` | `options: SegmentedOption<T>[]`, `value: T`, `onChange`, `ariaLabel` (**requis**), `size?: 'sm' \| 'default'`, `className?` | **Le sélecteur segmenté du projet** — pilules dans un cadre. Générique sur l'identifiant : `onChange` rend la valeur typée, sans cast. Factorisé en août 2026 depuis **4 copies** de la seule `Carte.tsx` (mode d'affichage, fraîcheur, source du tableau, périmètre de l'export) — 121 lignes remplacées par 92. ⚠️ Les copies avaient déjà divergé en accessibilité : `aria-pressed` présent sur deux, absent sur les autres, et **`type="button"` sur aucune** (dans un formulaire, un bouton sans type soumet). D'où `ariaLabel` obligatoire : le groupe n'a pas toujours d'intitulé visible. `count` accepte `null` pour dire « valeur inconnue » plutôt que d'afficher un zéro faux |
| `SortIcon` | `col`, `sortBy`, `sortDir` | Indicateur de tri d'un en-tête de tableau. Factorisé depuis `ModuleVendeur/Vendeurs.tsx` et `ModuleVendeur/Acquereurs.tsx`, qui en portaient **deux copies identiques**. ⚠️ `ModuleCessions/Entreprises.tsx` garde sa propre variante (autre jeu d'icônes) — la fusionner changerait son apparence, c'est une décision visuelle et non un nettoyage |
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
| `SecteurLineChart` | recharts `LineChart` | Évolution par secteur (Module Cessions). **Plafonné à 8 séries + un agrégat** (août 2026) : au-delà, la couleur cesse d'identifier — aucune palette ne sépare 25 teintes, vérifié au calcul. ⚠️ L'agrégat s'appelle « N autres secteurs », **jamais « Autres »** : `autres_non_classe` est une vraie famille NAF (2ᵉ par volume en cessions), deux « Autres » dans la même légende seraient indéchiffrables — d'où aussi un gris plus sombre (`#475569`) que le sien. ⚠️ Une famille **sélectionnée depuis le tableau** prime sur le plafond : sans cette garde, cliquer un secteur hors du top 8 affichait une courbe **vide**. ⚠️ L'état local mémorise ce qui est **MASQUÉ**, pas ce qui est visible : le visible reste ainsi **dérivé** des séries à chaque rendu. Deux bugs viennent de là — un défaut resté à `top5` alors que la légende en proposait 9 (le graphe s'ouvrait amputé, agrégat compris), et un `useState` qui ne se réinitialise pas au changement d'année (une famille entrée dans le top 8 restait invisible). |
| `SecteurBarChart` | recharts `BarChart` | Comparaison par secteur NAF |
| `DepartementMapCessions` | react-leaflet | Carte France cessions par département |
| `SourcesMethodologie` | — | Panel explicatif des sources et de la méthodologie |

### Carte d'accueil (`components/carte/`)

| Composant | Bibliothèque | Description |
|-----------|-------------|-------------|
| `HomeMap` | react-leaflet | Carte de la page d'accueil (`Carte.tsx`) — 3 couches superposées de `CircleMarker` par département (reprises / vendeurs / annonces). **Markers individuels au zoom ≥ 8 — toutes les couches (juin 2026)** : chaque couche éclate en points individuels groupés (`MarkerClusterGroup`) ; Reprises/Vendeurs chargés en `fetch` par viewport (`/api/analytics/companies-map` avec `include_unscored=1` + `/api/module-vendeur/companies-map`, départements visibles, debounce 400 ms — même pattern que `GeographicMap`), Annonces via la prop `annonceItems`. `MapWatcher` (ex-`ZoomWatcher`) émet zoom **+ bounds** ; `markersShownFor(layer)` masque les cercles d'une couche dès que ses markers individuels sont affichés ; helpers d'icônes génériques `layerMarkerIcon(color)`/`layerClusterIcon(color)` (Reprises/Vendeurs prennent la couleur de leur couche) ; `companyToRow()` mappe `CompanyMapItem` → `LocatedCard`. **Couche Annonces colorée par source** : markers individuels via `ANNONCE_SOURCE_META` (JAL vert `#059669` / Greffe violet `#7c3aed` / Transentreprise orange `#ea580c` — palette distincte du rouge Reprises et du bleu Vendeurs, ≠ palette de `ListingsMap`) ; les **bulles de cluster prennent la couleur de la source dominante** de leurs enfants (`annonceClusterIcon`, source stockée sur les options d'icône) ; une **sous-légende des sources** s'affiche sous la carte quand la couche Annonces est active. Rayon **normalisé par couche**, léger offset pour distinguer les cercles superposés. Recherche de ville pilotée par la page via la prop `focusCoords` (flyTo). **Drill-down (juin 2026)** : clic sur un cercle → `onDrill(layer, dept)` + zoom (`zoomToDept` place le dept dans le bas du cadre pour ne pas couper le popup) ; popup → liste détaillée (`DrillRow`) ; clic sur une ligne → `localizeRow` (lat/lng précis → BAN commune → **préfecture du dept** via `departmentCoordinates`) + **carte entreprise** `LocatedCard` (photo Street View si `VITE_GOOGLE_MAPS_API_KEY` + géocodage précis, sinon `picsum` ; nom/score/lien fiche), Ctrl/Cmd+clic → fiche nouvel onglet. Couche **Annonces grisée + avertissement** quand un secteur est filtré (`sectorFilterActive` — listings sans NAF). `DrillRow` reçoit une prop `layer` et affiche une **ligne de détail compacte** (valeur monétaire `formatEuro` + 1 métrique selon la couche : signaux / date / effectifs) ; `LocatedCard` affiche la **valorisation/prix demandé**. Props : `layers`, `activeLayers`, `focusCoords?`, `sectorFilterActive?`, `drill?`/`drillRows?`/`drillTotal?`/`drillLoading?`, `onDrill?`, `onOpenInTable?`, `annonceItems?`, `onZoomChange?`, `planCessionByDept?`. |

| `SavedSearches` | — | Recherches enregistrées de la carte d'accueil : enregistrer, rejouer, **renommer et supprimer**. Props : `searches`, `currentQuery`, `hasActiveFilters`, `suggestedName`. ⚠️ **Ne connaît AUCUN filtre** — il reçoit une query string et la rejoue (`route('home') + '?' + query`) : ajouter un 6ᵉ filtre à `Carte.tsx` ne le touche pas. Ne pas « améliorer » en lui passant les critères un par un. ⚠️ **Renommer/supprimer vivent dans un PANNEAU, pas dans le menu** : un `menuitem` ne doit pas contenir de boutons imbriqués (le clavier ne sait plus quoi cibler), et une suppression définitive n'a pas sa place derrière un survol — le menu applique, le panneau gère. Suppression **en deux temps** (un clic arme, le second confirme). ⚠️ L'avertissement d'écrasement compare les noms **sans tenir compte de la casse** : la colonne est en `utf8mb4_unicode_ci`, donc `updateOrCreate` l'est aussi — un test sensible à la casse ne préviendrait pas du cas le plus courant. Écritures via `router`/`useForm`, jamais `fetch` (ADR-001) : le backend répond `back()`, la prop `savedSearches` est rafraîchie, et Inertia porte le CSRF (pas de 419 à gérer) |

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
| Importer `react-select` directement | Passer par `components/common/FilterSelect.tsx` (`FilterSelect` / `FilterMultiSelect`) |
| `Object.entries()` sur un dictionnaire à clés numériques, sans tri | Toujours trier — JS énumère « 10 », « 11 »… **avant** « 01 », « 02 » |
| Réinitialiser la pagination dans un `useEffect` | L'ajuster **pendant le rendu** (voir ci-dessous) |

⚠️ **Réinitialiser une page dans un `useEffect` tire une requête de trop.** `setTablePage(1)` posé
dans un effet s'exécute **après** le rendu — donc après que l'effet de chargement a déjà tiré une
requête avec l'**ancienne** page. Tout changement de filtre depuis une page > 1 partait deux fois.
Invisible à l'écran (Inertia annule la requête en vol : `interruptible`, `maxConcurrent: 1`), mais le
serveur exécutait pour rien une pagination fusionnée de 0,5 à 1,4 s. Correctif : clé de filtres
dérivée + `setTablePage(1)` appelé **pendant le rendu**.

⚠️ **`tsc` ne rattrape pas les accès par index.** Sans `noUncheckedIndexedAccess`, `layers[0]` est
typé `CarteLayer` et non `CarteLayer | undefined` — un tableau vide passe la compilation et casse à
l'exécution. Garder les `?? valeurDefaut` explicites sur ces accès.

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
| react-select | ⚠️ **jamais en direct** — via `@/components/common/FilterSelect` | Filtres cherchables / multi-sélection (encapsulé : styles + tokens dark) |
| rc-slider | `import Slider from 'rc-slider'` | Slider plage de score (0-100) |
| lucide-react | `import { Icon } from 'lucide-react'` | Toutes les icônes |
| clsx + twMerge | Via `cn()` de `@/lib/utils` | Combinaison classes Tailwind |
---

> Historique des modifications : voir `git log`. Aucun changelog dans ce fichier —
> un piège front durable va dans « 12. Erreurs Communes à Éviter », un composant dans son tableau.

> Dernière mise à jour : 2026-08-19
