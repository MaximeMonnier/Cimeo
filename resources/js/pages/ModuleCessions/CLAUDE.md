# CLAUDE.md — `js/pages/ModuleCessions/` : Pages Module Cessions

> ⚠️ Pattern différent du Module Reprise : aucune prop Inertia — tout est fetché côté client.

## Les 7 pages

| Fichier | Route | Description |
|---------|-------|-------------|
| `Dashboard.tsx` | `/module-cessions` | KPIs cross-module + Synthèse Marché (sélecteur d'année, auto-refresh 30s) |
| `Entreprises.tsx` | `/module-cessions/entreprises` | Table des cessions avec filtres |
| `Comparaison.tsx` | `/module-cessions/comparaison` | Comparaison annuelle N vs N-1 (avec refs marché Altares/METI) |
| `AnalyseSectorielle.tsx` | `/module-cessions/analyse-sectorielle` | Page la plus complexe — 7 panels, 7 endpoints |
| `Synthese.tsx` | `/module-cessions/synthese` | Redirige vers Dashboard (301) — page fusionnée |
| `CsvImport.tsx` | `/module-cessions/import` | Import CSV DataInfogreffe (drag & drop, progress polling) |
| `Guide.tsx` | `/module-cessions/guide` | Documentation module Cessions |

---

## Pattern de données : tout via fetch (pas de props Inertia)

```typescript
// ❌ Module Reprise : données en props
export default function Dashboard({ stats, topOpportunities }: Props) { ... }

// ✅ Module Cessions : données via fetch client-side
export default function AnalyseSectorielle() {
    const [secteursData, setSecteursData] = useState<SecteurData[]>([]);
    const [loading, setLoading] = useState(false);

    const fetchSecteurs = useCallback(() => {
        const params = new URLSearchParams({ year: String(year), ... });
        fetch(`/api/module-cessions/analyse/secteurs?${params}`)
            .then(r => r.json())
            .then(data => setSecteursData(data));
    }, [year, typeActe, ...]);

    useEffect(() => { fetchSecteurs(); }, [fetchSecteurs]);
}
```

---

## Endpoints API appelés par page

### `Dashboard.tsx`
- `GET /api/module-cessions/stats/vue-ensemble?year=` — KPIs cross-module

### `AnalyseSectorielle.tsx` (7 endpoints, tous avec `?year=&type_acte=&famille=&departement=&date_min=&date_max=`)
| Endpoint | Panel |
|---------|-------|
| `/api/module-cessions/analyse/secteurs` | Répartition par famille NAF |
| `/api/module-cessions/analyse/mensuel` | Évolution mensuelle |
| `/api/module-cessions/analyse/carte` | Carte France par département |
| `/api/module-cessions/analyse/naf-codes` | Drilldown codes NAF |
| `/api/module-cessions/analyse/acquereurs` | Top acquéreurs BODACC |
| `/api/module-cessions/analyse/signaux-precession` | Signaux pré-cession |
| `/api/module-cessions/analyse/age-distribution` | Âge à la cession |

### `Entreprises.tsx`
- `GET /api/module-cessions/entreprises` — liste paginée avec filtres

### `CsvImport.tsx`
- `POST /api/module-cessions/import/upload` — upload CSV
- `GET /api/module-cessions/import/status/{id}` — polling progression du job

---

## Filtres communs dans AnalyseSectorielle

```typescript
const [year, setYear] = useState<2024 | 2025>(2025);
const [typeActe, setTypeActe] = useState<TypeActe>('');   // '' | 'vente' | 'location_gerance' | 'apport'
const [selectedFamille, setSelectedFamille] = useState<string | null>(null);
const [selectedDept, setSelectedDept] = useState<string | null>(null);
const [dateMin, setDateMin] = useState('');
const [dateMax, setDateMax] = useState('');
```

Tous les 7 `fetchXxx` dépendent de ces 6 états — un changement de filtre déclenche refetch de tous les panels.

---

## Types locaux vs types partagés

⚠️ Les pages Module Cessions définissent leurs types **localement** (pas dans `types/index.ts`).
C'est intentionnel : les structures de données cessions sont distinctes des structures M&A.
Ne pas déplacer ces types dans `types/index.ts` sans raison forte.

Exemple :
```typescript
// Défini localement dans AnalyseSectorielle.tsx :
type AcquereurRow = { nom, siren, type_personne, count, top_departement, nb_departements }
type NafCodeRow = { code, label, famille, count, pct }
```

---

## Ce que Claude NE doit PAS faire ici

- Ajouter des props Inertia à ces pages — le pattern est fetch client-side
- Importer les types cessions dans `types/index.ts` (sauf si utilisés dans plusieurs pages)
- Oublier le sélecteur d'année `2024 | 2025` — toutes les requêtes doivent l'inclure
- Créer une 8ème page sans l'ajouter dans `layouts/app-sidebar-layout.tsx` (menu `analyseItems`)
