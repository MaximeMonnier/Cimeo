# CLAUDE.md — `js/pages/ModuleCessions/` : Pages Module Cessions

> ✅ Pattern identique au Module Reprise : données via props Inertia + `router.visit()` pour les recharges partielles.

## Les 7 pages

| Fichier | Route | Description |
|---------|-------|-------------|
| `Dashboard.tsx` | `/module-cessions` | KPIs cross-module + Synthèse Marché (sélecteur d'année, partial reload `only: ['synthese']`) |
| `Entreprises.tsx` | `/module-cessions/entreprises` | Table des cessions avec filtres (partial reload `only: ['entreprises']`) |
| `Comparaison.tsx` | `/module-cessions/comparaison` | Comparaison annuelle N vs N-1 (lazy props pour le mode compare) |
| `AnalyseSectorielle.tsx` | `/module-cessions/analyse-sectorielle` | Page la plus complexe — 7 panels, props Inertia, `only: [tous les panels]` |
| `Synthese.tsx` | `/module-cessions/synthese` | Redirige vers Dashboard (301) — page fusionnée |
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
            only: ['synthese'],      // ← recharge uniquement la synthèse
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

### `Entreprises.tsx`
```typescript
interface EntreprisesPageProps {
    entreprises: {
        data: EntrepriseRow[];
        total: number; per_page: number; current_page: number; last_page: number;
    };
}
// Filtres en local state → router.visit avec only: ['entreprises']
```

### `Comparaison.tsx`
```typescript
interface ComparaisonPageProps {
    sous_types:       SousTypeItem[];         // Pour l'année courante
    stats:            StatsData | null;        // Stats réconciliation
    kpis?:            KpisData | null;         // Lazy — chargé en mode compare
    mensuel_compare?: MensuelRow[] | null;     // Lazy
    secteurs_compare?: SecteurRow[] | null;    // Lazy
    year:             number;
}
```
- Changement d'année → `only: ['sous_types', 'stats']`
- Changement de filtres → `only: ['stats']` (débounce 300ms)
- Mode compare → `only: ['kpis', 'mensuel_compare', 'secteurs_compare']`

### `AnalyseSectorielle.tsx`
```typescript
interface AnalyseSectoriellePage {
    secteurs:   { data: SecteurData[] };
    mensuel:    { data: MensuelData[] };
    carte:      { data: CarteData[] };
    naf_codes:  { data: NafCodeRow[] };
    acquereurs: { data: AcquereurRow[] };
    signaux:    { stats: SignauxStats | null; signaux_actifs: SignalActif[] };
    age:        { data: AgeBucket[] };
    filters: { year: number; type_acte: TypeActe; famille: string | null; departement: string | null; date_min: string; date_max: string };
}
// Tout changement de filtre → router.visit avec only: [tous les 7 panels + 'filters']
```

---

## Partial reloads — règles

| Page | Déclencheur | `only:` |
|------|-------------|---------|
| Dashboard | Changement d'année | `['synthese']` |
| Entreprises | Tout filtre/pagination | `['entreprises']` |
| Comparaison (réconciliation) | Filtre (débounce 300ms) | `['stats']` |
| Comparaison (année) | Changement année | `['sous_types', 'stats']` |
| Comparaison (compare) | Activation mode compare | `['kpis', 'mensuel_compare', 'secteurs_compare']` |
| AnalyseSectorielle | Tout filtre | `['secteurs', 'mensuel', 'carte', 'naf_codes', 'acquereurs', 'signaux', 'age', 'filters']` |

Toujours passer `preserveState: true` pour ne pas remounter le composant React.

---

## Types locaux vs types partagés

⚠️ Les pages Module Cessions définissent leurs types **localement** (pas dans `types/index.ts`).
C'est intentionnel : les structures de données cessions sont distinctes des structures M&A.
Ne pas déplacer ces types dans `types/index.ts` sans raison forte.

---

## Ce que Claude NE doit PAS faire ici

- Utiliser `fetch()` dans ces pages — toutes les données viennent via props Inertia
- Ajouter des props Inertia à `CsvImport.tsx` (le polling de job garde son `fetch`)
- Oublier `preserveState: true` sur les `router.visit` — sinon le composant est remounté
- Oublier le sélecteur d'année `2024 | 2025` — toutes les requêtes doivent l'inclure
- Créer une 8ème page sans l'ajouter dans `layouts/app-sidebar-layout.tsx` (menu `analyseItems`)
