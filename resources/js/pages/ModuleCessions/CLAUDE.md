# CLAUDE.md — `js/pages/ModuleCessions/` : Pages Module Cessions

> ✅ Pattern identique au Module Reprise : données via props Inertia + `router.visit()` pour les recharges partielles.

## Les 8 pages

| Fichier | Route | Description |
|---------|-------|-------------|
| `Dashboard.tsx` | `/module-cessions` | KPIs cross-module + Synthèse Marché (sélecteur d'année, partial reload `only: ['synthese']`) |
| `Entreprises.tsx` | `/module-cessions/entreprises` | Table des cessions avec filtres (partial reload `only: ['entreprises']`) — lignes cliquables → fiche cession |
| `CessionDetail.tsx` | `/module-cessions/cessions/{siren}` | Fiche individuelle par SIREN — infos légales, dirigeant + âge, enrichissement SIRENE/INPI, signaux pré-cession, croisement Module Reprise |
| `Comparaison.tsx` | `/module-cessions/comparaison` | Comparaison annuelle N vs N-1 (lazy props pour le mode compare) |
| `AnalyseSectorielle.tsx` | `/module-cessions/analyse-sectorielle` | Analyse sectorielle — 7 panels (secteurs, carte, mensuel, NAF drilldown, acquereurs, signaux, âge entreprise) |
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
// Filtre cession_type : 'judiciaire' | 'amiable' | '' (vide = toutes)
// Chaque ligne affiche des badges d'enrichissement (SIR=SIRENE, RNE=INPI, PDF=bilans) via EnrichmentBadge
// CSV export inclut cession_type + score M&A + level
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

### `Synthese.tsx`
```typescript
interface PageProps {
    stats: SyntheseStats;   // KPIs cessions, procédures, intersection, valeur marché, top secteurs
    carte: CarteData[];     // Volume par département (via CessionsRepository::getCarte)
    year: number;           // Année sélectionnée (2024 | 2025)
}
```
- Changement d'année → `only: ['stats', 'carte', 'year']`
- `CarteSection` est props-driven — ne fait plus de fetch interne
- Backend : `SyntheseController::index()` injecte `CessionsRepository` pour la carte

### `CessionDetail.tsx`
```typescript
interface PageProps {
    cession: Cession;       // infos légales, dirigeant, enrichissement, score M&A
    annonces: Annonce[];    // historique BODACC (si > 1 annonce)
    rcs_changes: RcsChange[]; // changements RCS 2025
    signaux: SignauxData;   // signaux pré-cession (24 mois avant la cession)
}
```
- Props `cession` inclut `date_naissance_dirigeant: string | null` (format INPI `"YYYY-MM"`)
- Âge calculé côté React via `calcAge(dateStr)` — affiché en texte (`{age} ans`) lorsque disponible
- Enrichissement inline : boutons `SIRENE` + `INPI` → POST `/api/module-cessions/cessions/{siren}/enrich/{type}` — après succès : `router.reload({ only: ['cession'] })`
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
    secteurs:   { data: SecteurData[] };
    mensuel:    { data: MensuelData[] };
    carte:      { data: CarteData[] };
    naf_codes:  { data: NafCodeRow[] };
    acquereurs?: { data: AcquereurRow[] } | null;  // defer — undefined au chargement initial
    signaux?:    { stats: SignauxStats | null; signaux_actifs: SignalActif[] } | null;  // defer
    age:        { data: AgeBucket[] };
    filters: {
        year: number; type_acte: TypeActe; famille: string | null;
        departement: string | null; date_min: string; date_max: string;
        cession_type: 'judiciaire' | 'amiable' | null;  // filtre ajouté avr 2026
    };
}
```

⚠️ **Props différées (`acquereurs`, `signaux`)** — déclarées via `Inertia::defer()` côté backend.
Au chargement initial, ces props sont `undefined`. Inertia v2 les fetche **automatiquement** après le swap via `loadDeferredProps()` — **aucun `useEffect` côté React n'est nécessaire** pour le cas normal.

Un `useEffect` de secours est présent pour couvrir les rares annulations (navigation concurrente, React Strict Mode double-mount en dev) :
```typescript
useEffect(() => {
    if (acquereurs == null || signaux == null) {
        router.reload({ only: ['acquereurs', 'signaux'] });
    }
// eslint-disable-next-line react-hooks/exhaustive-deps
}, []);
```

Lors d'un changement de filtre, `doVisit` recharge les panels en **deux temps** via `onFinish` pour ne pas bloquer l'affichage des panels rapides pendant que les lents calculent :
```typescript
router.visit(url, {
    only: ['secteurs', 'mensuel', 'carte', 'naf_codes', 'age', 'filters'],
    preserveState: true,
    preserveScroll: true,
    onFinish: () => {
        router.visit(url, { only: ['acquereurs', 'signaux'], preserveState: true, preserveScroll: true });
    },
});
```

**Piège :** utiliser `== null` (loose) et non `=== null` (strict) — Inertia retourne `undefined`, pas `null`.

**Champ `in_db` sur `AcquereurRow` et `SignalActif`** — booléen indiquant si le SIREN existe dans `companies`. Présent dans les données mais non utilisé côté React depuis avr 2026 : `CompanyController::show()` auto-synchronise tout SIREN via SIRENE, les liens `/entreprise/{siren}` fonctionnent toujours.

**Source du nom entreprise BODACC B (modifications)** — les annonces de type `modification` stockent le nom dans `$.fields.commercant`, pas `$.fields.denomination` (champ de BODACC A / cessions). Toujours utiliser `COALESCE(raison_sociale, $.fields.commercant, $.fields.denomination)` dans `getSignaux()`.

**Navigation sur les lignes de tableau** — helper `navigateToCompany(siren)` : `window.location.href = /entreprise/${siren}`. Ne pas remplacer par `router.visit` (sortirait du contexte Inertia de la page cessions).

---

## Partial reloads — règles

| Page | Déclencheur | `only:` |
|------|-------------|---------|
| Dashboard | Changement d'année | `['synthese']` |
| Entreprises | Tout filtre/pagination | `['entreprises']` |
| CessionDetail | Après enrichissement SIRENE/INPI | `['cession']` (via `router.reload`) |
| Comparaison (réconciliation) | Filtre (débounce 300ms) | `['stats']` |
| Comparaison (année) | Changement année | `['sous_types', 'stats']` |
| Comparaison (compare) | Activation mode compare | `['kpis', 'mensuel_compare', 'secteurs_compare']` |
| AnalyseSectorielle | Tout filtre (étape 1) | `['secteurs', 'mensuel', 'carte', 'naf_codes', 'age', 'filters']` |
| AnalyseSectorielle | Tout filtre (étape 2, dans `onFinish`) | `['acquereurs', 'signaux']` |
| AnalyseSectorielle | Chargement initial différé | automatique via `Inertia::defer()` — pas de partial reload explicite |
| Synthese | Changement d'année | `['stats', 'carte', 'year']` |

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
- Oublier le sélecteur d'année `2024 | 2025` — toutes les requêtes doivent l'inclure
- Créer une 9ème page sans l'ajouter dans `layouts/app-sidebar-layout.tsx` (menu `analyseItems`)
- Hardcoder la date de naissance INPI — toujours passer par `calcAge(dateStr)` (format `"YYYY-MM"`, pas `"YYYY-MM-DD"`)

---

> Dernière mise à jour : 2026-04-19 — Nouvelle page `CessionDetail.tsx` (fiche individuelle SIREN) : enrichissement inline SIRENE/INPI, signaux pré-cession timeline, croisement Module Reprise, âge dirigeant. `Entreprises.tsx` : lignes cliquables, colonnes réordonnées, `date_naissance_dirigeant` + `calcAge()`. `CessionsRepository::getSignauxParSiren()` + classifieurs `classifierModifBodacc` / `classifierChangementRcs`. Migration `date_naissance_dirigeant VARCHAR(10)` sur `bodacc_scan`. `InpiEnrichmentService::parseCompanyData()` retourne `date_naissance_dirigeant`.

> 2026-04-19 (antérieur) — `AnalyseSectorielle.tsx` : `Inertia::lazy()` → `Inertia::defer()` (chargement auto par client v2) ; `useEffect` fallback de secours ; `navigateToCompany()` helper ; champ `in_db` sur `AcquereurRow`/`SignalActif` ; nom BODACC B via `$.fields.commercant`. `CompanyController::show()` auto-sync via SIRENE pour SIRENs hors base.

> 2026-04-18 — `AnalyseSectorielle.tsx` : `doVisit` 2-step (panels rapides → panels différés dans `onFinish`) ; filtre `cession_type` ajouté aux props et à l'UI. `Entreprises.tsx` : filtre `cession_type` + badges `EnrichmentBadge` (SIR/RNE/PDF) dans la table, `cession_type`+score/level dans le CSV.
