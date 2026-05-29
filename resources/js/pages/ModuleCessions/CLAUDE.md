# CLAUDE.md — `js/pages/ModuleCessions/` : Pages Module Cessions

> ✅ Pattern identique au Module Reprise : données via props Inertia + `router.visit()` pour les recharges partielles.

## Les 8 pages

| Fichier | Route | Description |
|---------|-------|-------------|
| `Dashboard.tsx` | `/module-cessions` | 4 KPIs marché + signaux récents (7 jours) + top 5 secteurs + accordéon méthodologie (sections 2–8 supprimées avr 2026) |
| `Entreprises.tsx` | `/module-cessions/entreprises` | Table des cessions avec filtres (partial reload `only: ['entreprises']`) — lignes cliquables → fiche cession |
| `CessionDetail.tsx` | `/module-cessions/cessions/{siren}` | Fiche individuelle par SIREN — infos légales, dirigeant + âge, enrichissement SIRENE/INPI, signaux pré-cession, croisement Module Reprise |
| `Comparaison.tsx` | `/module-cessions/comparaison` | Comparaison 2024 vs 2025 — 3 KPIs + graphique mensuel + tableau sectoriel (mode réconciliation/filtres/sélecteur d'année supprimés avr 2026) |
| `AnalyseSectorielle.tsx` | `/module-cessions/analyse-sectorielle` | Analyse sectorielle — 7 panels : bar chart familles, carte, évolution mensuelle, tableau détail, drilldown NAF, histogramme âge entreprise, **âge des dirigeants** (KPI moyen, tranches, bar chart par secteur) |
| `Synthese.tsx` | `/module-cessions/synthese` | Synthèse Marché — page Inertia complète (stats KPIs, carte, top secteurs, valeur marché) avec sélecteur d'année |
| `CsvImport.tsx` | `/module-cessions/import` | Import CSV DataInfogreffe (drag & drop, progress polling) |
| `Guide.tsx` | `/module-cessions/guide` | Documentation module Cessions |

---

## Pattern de données : props Inertia + `router.visit()` pour les recharges

```typescript
// ✅ Module Cessions : données via props Inertia (comme Module Reprise)
export default function Dashboard({ vue_ensemble, synthese, year: initialYear }: DashboardPageProps) {
    const [selectedYear, setSelectedYear] = useState(initialYear);

    const handleYearChange = (newYear: number) => {
        setSelectedYear(newYear);
        router.visit('/module-cessions?year=' + newYear, {
            only: ['synthese', 'vue_ensemble'],      // ← recharge KPIs + synthèse
            preserveState: true,
        });
    };
}
```

---

## Props Inertia par page

### `Dashboard.tsx`
```typescript
interface DashboardPageProps {
    vue_ensemble: VueEnsembleData;   // KPIs cross-module, scan_status
    synthese: SyntheseData;          // Synthèse Marché (rechargeable via year)
    year: number;
}
```
- **Simplifié avr 2026** : recharts supprimé (plus de bar chart inline), `FunnelBar` + `ScoreBlock` + `ScoreData` supprimés, `pct()` supprimé — affichage textuel uniquement

### `Entreprises.tsx`
```typescript
interface EntreprisesPageProps {
    entreprises: {
        data: EntrepriseRow[];
        total: number; per_page: number; current_page: number; last_page: number;
    };
}
// Filtres en local state → router.visit avec only: ['entreprises']
// Filtre cession_type : 'judiciaire' | 'amiable' | '' (vide = toutes)
// Filtres prix_min / prix_max (string, en €) — backend CessionsRepository::buildFilteredQuery()
// Chaque ligne affiche des badges d'enrichissement (SIR=SIRENE, RNE=INPI, PDF=bilans) via EnrichmentBadge
// Colonne "Prix" affiche prix_cession en vert si disponible
// Colonne "CA" affiche latest_revenue (formatCapital) + année sous-titre — alimentée par attachFinancialData()
// CSV export inclut cession_type + score M&A + level + CA/Résultat/Année exercice (3 colonnes ajoutées avr 2026)
// EntrepriseRow inclut : latest_revenue: number|null, latest_profit: number|null, latest_fiscal_year: number|null
```

### `Comparaison.tsx`
```typescript
interface ComparaisonPageProps {
    // Vue comparaison (paire d'années)
    kpis:              KpisData | null;          // { years: Record<number, YearKpi>; evolution: number|null; year_a; year_b; note_partiel }
    mensuel_compare:   MensuelRow[] | null;      // Évolution mensuelle — clés numériques dynamiques [year_a] et [year_b]
    secteurs_compare:  SecteurRow[] | null;      // Volumes par secteur NAF + variation
    year_a:            number;                   // Année de référence (la plus ancienne)
    year_b:            number;                   // Année courante (la plus récente)
    // Vue globale (toutes les années)
    all_years_kpis:    AllYearsKpiRow[];         // { year, total, ref_altares, ecart_pct, is_partial }[] — ordre chronologique croissant
    all_years_mensuel: MensuelRow[];             // 12 mois × toutes les années (clés numériques par année)
    // Commun
    available_years:   number[];                 // Années disponibles dans bodacc_scan pour les cessions
    view_mode:         'global' | 'compare';     // Mode actif — 'global' par défaut
}
```
- **Deux modes** via toggle en header : `'global'` (défaut, toutes les années) et `'compare'` (paire year_a/year_b)
- **Vue globale** : KPI cards par année avec référence Altares + badge écart signé, graphique `<LineChart>` multi-lignes (une `<Line>` par année, couleur par `YEAR_PALETTE`), tableau comparaison Cimeo vs Altares
- **Vue comparaison** : sélecteur `<YearSelect>` dynamique, graphique 2 lignes, tableau sectoriel — identique à l'ancien comportement
- Changement de mode : `router.visit('/module-cessions/comparaison', { data: { mode }, only: ['view_mode'], preserveState: true })`
- Changement de paire : `router.visit('/module-cessions/comparaison', { data: { mode: 'compare', year_a, year_b }, only: ['kpis', 'mensuel_compare', 'secteurs_compare', 'year_a', 'year_b', 'view_mode'], preserveState: true })`
- Les deux datasets (global + compare) sont **toujours calculés** côté backend — pas de reload lors du toggle de mode
- Recharts : `dataKey={year_a}` / `dataKey={year_b}` en mode compare ; `dataKey={year}` dynamique en mode global
- `YEAR_PALETTE` : `['#94a3b8', '#64748b', '#3b82f6', '#10b981', ...]` — index = position dans `available_years` trié croissant
- ⚠️ Navigation via URL hardcodée `/module-cessions/comparaison` (pas `route()` Ziggy) — cohérent avec les autres pages ModuleCessions
- Supprimés : `SousTypeItem`, `StatsData`, `ViewMode`, `ALTARES_REF`, `EcartAltaresBadge`, `ReferencesMarche`, `SourcesMethodologie`, sélecteur de mode (réconciliation/année/compare), panel de filtres, debounce timer, `CATEGORIES`/`FORMES_OPTIONS`/`TRANCHES_OPTIONS`

### `Synthese.tsx`
```typescript
interface PageProps {
    stats: SyntheseStats;            // KPIs cessions, procédures, intersection, valeur marché, top secteurs, volume réel (volume_reel, volume_reel_nb, prix_moyen_reel, tranches_prix)
    carte: CarteData[];              // Volume par département (via CessionsRepository::getCarte)
    acquereurs: AcquereurVolume[];   // Top 10 acquéreurs par volume déclaré BODACC (via CessionsRepository::getTopAcquereursByVolume)
    year: number;                    // Année sélectionnée (2024 | 2025)
}
```
- Changement d'année → `only: ['stats', 'carte', 'acquereurs', 'year']`
- `CarteSection` est props-driven — ne fait plus de fetch interne
- Backend : `SyntheseController::index()` injecte `CessionsRepository` pour la carte et les acquéreurs
- `SyntheseStats.volume_reel` : SUM(prix_cession) depuis bodacc_scan — distinct des estimations M&A (company_valuations)
- `SyntheseStats.tranches_prix` : distribution des prix en 4 tranches (< 100k, 100k-500k, 500k-2M, > 2M)
- `AcquereurVolume` utilise les colonnes `siren_acheteur` + `prix_cession` — plus efficace que JSON parsing

### `CessionDetail.tsx`
```typescript
interface FinancialRow {
    fiscal_year: number;
    revenue: number | null;      // Chiffre d'affaires
    profit: number | null;       // Résultat net (rouge si négatif, vert si positif)
    total_assets: number | null; // Total bilan
    equity: number | null;       // Capitaux propres (rouge si négatif)
    employees: number | null;
    source: string;              // 'datainfogreffe' | 'pappers' | 'inpi'
}

interface PageProps {
    cession: Cession;           // infos légales, dirigeant, enrichissement, score M&A
    annonces: Annonce[];        // historique BODACC (si > 1 annonce)
    rcs_changes: RcsChange[];   // changements RCS 2025
    signaux: SignauxData;       // signaux pré-cession (24 mois avant la cession)
    financial_data: FinancialRow[]; // 3 derniers exercices (vide si company_id null)
}
```
- `financial_data` — affichée dans une card "Données financières" (masquée si `length === 0`). Colonnes : Année / CA / Résultat / Total bilan / Capitaux propres / Effectif. Résultat rouge si négatif, vert si positif. Capitaux propres rouge si négatifs. `formatMontant()` helper local (M€ / k€ selon ordre de grandeur).
- Placée entre la card "Dirigeant & Capital" et la card "Signal BODACC".
- Props `cession` inclut `date_naissance_dirigeant: string | null` (format INPI `"YYYY-MM"`)
- Âge calculé côté React via `calcAge(dateStr)` — affiché en texte (`{age} ans`) lorsque disponible
- Enrichissement inline : boutons `SIRENE` + `INPI` → POST `/api/module-cessions/cessions/{siren}/enrich/{type}` — après succès : `router.reload({ only: ['cession'] })`
- **Export PDF** : bouton "Exporter PDF" (`FileDown`) dans la barre d'actions (après les boutons enrichissement). Utilise `handleExportPdf()` — nom de fichier `Cimeo_{siren}_{NOM}_{date}` via `document.title` temporaire, restauré par `afterprint` event. Breadcrumb + barre enrichissement + feedback : `print:hidden`. Header print-only : `hidden print:flex` avec nom + SIREN. Voir pattern complet dans `resources/CLAUDE.md` §9 Pattern 5.
- `SignauxData` : `{ bodacc: Signal[], rcs: Signal[], total: number, par_type: [...] }` — timeline colorée par type (blue=direction, yellow=capital, orange=siège, purple=activité, gray=autre)
- Croisement Module Reprise : carte amber si `opportunity_score` non null → lien `/entreprise/{siren}`
- Source de données `inpi_raw` : `extractDateNaissance()` dans `CessionsDetailController` — cherche `personneMorale.composition.pouvoirs[].individu.descriptionPersonne.dateDeNaissance` puis fallback `personnePhysique`

### `Entreprises.tsx` — changements avr 2026
- Colonnes réordonnées : Raison sociale en premier, SIREN en second
- Lignes entièrement cliquables → `/module-cessions/cessions/{siren}` (pas de lien sur la cellule, `onClick` sur `TableRow`)
- `date_naissance_dirigeant` dans le type `EntrepriseRow` + affiché sous nom/fonction comme `{age} ans`
- `calcAge(dateStr)` : calcule l'âge depuis format INPI `"YYYY-MM"` — retourne `null` si < 18 ou > 110
- `OpportunityBadge` : `e.stopPropagation()` pour éviter le déclenchement du `onClick` de ligne

### `AnalyseSectorielle.tsx`
```typescript
interface AnalyseSectoriellePage {
    secteurs:       { data: SecteurData[] };
    mensuel:        { data: MensuelData[] };
    carte:          { data: CarteData[] };
    naf_codes:      { data: NafCodeRow[] };
    age:            { data: AgeBucket[] };
    age_dirigeants: {
        global: { age_moyen: number | null; age_moins_45: number; age_45_54: number; age_55_64: number; age_65_plus: number; avec_age: number };
        par_famille: { famille: string; age_moyen: number; age_senior: number; avec_age: number; pct_senior: number }[];
        couverture_pct: number;
    };
    filters: {
        year: number; type_acte: TypeActe; famille: string | null;
        departement: string | null; date_min: string; date_max: string;
        cession_type: 'judiciaire' | 'amiable' | null;
    };
}
```

**Navigation sur les lignes de tableau** — helper `navigateToCompany(siren)` : `window.location.href = /entreprise/${siren}`. Ne pas remplacer par `router.visit` (sortirait du contexte Inertia de la page cessions).

**`age_dirigeants`** — prop synchrone (pas de defer). Retournée par `CessionsRepository::getAgeDirigeants()`, cachée 30 min par combinaison de filtres. Données calculées depuis `bodacc_scan.date_naissance_dirigeant` (VARCHAR 10, format INPI `"YYYY-MM"`). Couverture : ~40% des cessions enrichies INPI (12 572 / 30 719 au backfill initial avr 2026).

---

## Module Vendeur (`pages/ModuleVendeur/`)

Les panels **Acheteurs actifs** et **Signaux pré-cession** ont été migrés depuis `AnalyseSectorielle.tsx` vers un module dédié en avr 2026. Ne pas les rajouter dans Module Cessions.

| Page | Route | Props Inertia |
|------|-------|---------------|
| `Dashboard.tsx` | `/module-vendeur` | `stats: VendeurStats`, `top_vendeurs: VendeurRow[] \| null` (différé via `Inertia::defer()` — skeleton affiché pendant le chargement) |
| `Vendeurs.tsx` | `/module-vendeur/vendeurs` | `vendeurs: LengthAwarePaginator`, `filters`, `familles`, `departements` |
| `Acquereurs.tsx` | `/module-vendeur/acquereurs` | `acquereurs: { data: AcquereurRow[], total: number, per_page: number, current_page: number, last_page: number }`, `filters`, `familles`, `year` |
| `Guide.tsx` | `/module-vendeur/guide` | _(aucune)_ |

Filtres `Vendeurs.tsx` → `router.visit` avec `only: ['vendeurs', 'filters']`. Filtres `Acquereurs.tsx` → `only: ['acquereurs', 'filters', 'year']`.

---

## Partial reloads — règles

| Page | Déclencheur | `only:` |
|------|-------------|---------|
| Dashboard | Changement d'année | `['synthese', 'vue_ensemble']` |
| Entreprises | Tout filtre/pagination | `['entreprises']` |
| CessionDetail | Après enrichissement SIRENE/INPI | `['cession']` (via `router.reload`) |
| AnalyseSectorielle | Tout filtre | `['secteurs', 'mensuel', 'carte', 'naf_codes', 'age', 'age_dirigeants', 'filters']` |
| Comparaison | Toggle mode global/compare | `['view_mode']` — pas de reload données (tout est déjà chargé) |
| Comparaison | Changement paire year_a/year_b | `['kpis', 'mensuel_compare', 'secteurs_compare', 'year_a', 'year_b', 'view_mode']` |
| Synthese | Changement d'année | `['stats', 'carte', 'acquereurs', 'year']` |

Toujours passer `preserveState: true` pour ne pas remounter le composant React.

---

## Types locaux vs types partagés

⚠️ Les pages Module Cessions définissent leurs types **localement** (pas dans `types/index.ts`).
C'est intentionnel : les structures de données cessions sont distinctes des structures M&A.
Ne pas déplacer ces types dans `types/index.ts` sans raison forte.

---

## Ce que Claude NE doit PAS faire ici

- Utiliser `fetch()` dans ces pages — toutes les données viennent via props Inertia (y compris `Synthese.tsx` depuis la migration P-1)
- Exception autorisée : `CessionDetail.tsx` utilise `fetch` pour les POST d'enrichissement (pas de données de page, juste une action)
- Ajouter des props Inertia à `CsvImport.tsx` (le polling de job garde son `fetch`)
- Oublier `preserveState: true` sur les `router.visit` — sinon le composant est remounté
- Oublier le sélecteur d'année — toutes les requêtes doivent l'inclure (désormais `0 | 2022 | 2023 | 2024 | 2025`, défaut `0` = toutes années)
- Créer une 9ème page sans l'ajouter dans `layouts/app-sidebar-layout.tsx` (menu `analyseItems`)
- Hardcoder la date de naissance INPI — toujours passer par `calcAge(dateStr)` (format `"YYYY-MM"`, pas `"YYYY-MM-DD"`)

---

> Dernière mise à jour : 2026-04-30 — `CessionDetail.tsx` : `FinancialRow` étendu avec `total_assets` et `equity` (Total bilan + Capitaux propres — rouge si négatifs). Card "Données financières" : 2 colonnes supplémentaires. `Entreprises.tsx` : `EntrepriseRow` étendu avec `latest_revenue`/`latest_profit`/`latest_fiscal_year`, colonne "CA" ajoutée dans la table, 3 nouvelles colonnes CSV (CA/Résultat/Année exercice via `attachFinancialData()`).
>
> 2026-04-27 — `CessionDetail.tsx` : prop `financial_data: FinancialRow[]` ajoutée (3 derniers exercices CA/résultat/effectifs depuis `financial_data` — sources datainfogreffe/pappers/inpi). Card "Données financières" masquée si vide. `formatMontant()` helper local (M€/k€).

> 2026-04-24 — `Synthese.tsx` : prop `acquereurs: AcquereurVolume[]` ajoutée (top 10 acquéreurs par volume déclaré BODACC via `CessionsRepository::getTopAcquereursByVolume`) + `SyntheseStats.volume_reel/tranches_prix` (SUM prix_cession). `Entreprises.tsx` : filtres `prix_min`/`prix_max` ajoutés (inputs numériques). Partial reload Synthese mis à jour : `only: ['stats', 'carte', 'acquereurs', 'year']`. Nouvelle commande `bodacc:backfill-fields` (extraits prix/acheteur/catégorie depuis JSON existant). Migration `categorie_vente` + colonnes `prix_cession`/`siren_acheteur`/`nom_acheteur` sur `bodacc_scan`.

> 2026-04-20 — `Comparaison.tsx` : props `sous_types`/`stats`/`year` supprimées, `Inertia::lazy()` retiré — `kpis`/`mensuel_compare`/`secteurs_compare` maintenant synchrones. `Dashboard.tsx` simplifié : recharts + `FunnelBar` + `ScoreBlock` + `pct()` supprimés.

> 2026-04-19 (session 2) — Module Vendeur (`pages/ModuleVendeur/`) documenté : 4 pages, props Inertia, partial reloads. Classifieurs `CessionsRepository` passés `public static`. Historique nettoyé (références `AcquereurRow`/`doVisit 2-step` supprimées — panneaux migrés).

> 2026-04-19 — `AnalyseSectorielle.tsx` : section "Âge des dirigeants" ajoutée (prop `age_dirigeants` synchrone — KPI global, répartition par tranche, bar chart horizontal par famille). `acquereurs`/`signaux` supprimés (panels migrés vers Module Vendeur). Cache key `v5`. Nouvelle page `CessionDetail.tsx` (fiche individuelle SIREN) : enrichissement inline SIRENE/INPI, signaux pré-cession timeline, croisement Module Reprise, âge dirigeant. `Entreprises.tsx` : lignes cliquables, colonnes réordonnées, `date_naissance_dirigeant` + `calcAge()`. `CessionsRepository::getSignauxParSiren()` + classifieurs `classifierModifBodacc` / `classifierChangementRcs`. Migration `date_naissance_dirigeant VARCHAR(10)` sur `bodacc_scan`. `InpiEnrichmentService::parseCompanyData()` retourne `date_naissance_dirigeant`.

> 2026-04-19 (antérieur) — `AnalyseSectorielle.tsx` : `navigateToCompany()` helper. `CompanyController::show()` auto-sync via SIRENE pour SIRENs hors base.

> 2026-04-18 — `AnalyseSectorielle.tsx` : filtre `cession_type` ajouté aux props et à l'UI. `Entreprises.tsx` : filtre `cession_type` + badges `EnrichmentBadge` (SIR/RNE/PDF) dans la table, `cession_type`+score/level dans le CSV.
