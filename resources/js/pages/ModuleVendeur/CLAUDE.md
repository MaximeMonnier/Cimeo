# CLAUDE.md — `js/pages/ModuleVendeur/` : Pages Module Vendeur

> Pattern identique aux autres modules : données via props Inertia + `router.visit()` pour les recharges partielles.
> Backend : `VendeurController` + `VendeurRepository`.

## Les 9 pages

| Fichier | Route | Description |
|---------|-------|-------------|
| `Dashboard.tsx` | `/module-vendeur` | KPIs signaux (total vendeurs potentiels, % direction/capital/siège) + **`VendeurSearchWidget`** (recherche live SIREN/nom avec suggestions dropdown) + top 10 vendeurs par nb de signaux (card-list, style Module Reprise) |
| `Vendeurs.tsx` | `/module-vendeur/vendeurs` | Liste paginée filtrée — filtres famille NAF, département, âge dirigeant (min/max), nb signaux min, has_score, recherche texte |
| `VendeurDetail.tsx` | `/module-vendeur/vendeurs/{siren}` | Fiche détail d'un vendeur potentiel — dirigeant, capital, **`VendeurScoreCard`** (probabilité de cession — toujours affiché), score M&A compact (si disponible), timeline signaux BODACC + boutons **Annuaire + INPI + Infogreffe + Recalcul score** + **badge "Repreneur recherché"** (si plan de cession BODACC détecté). Cartes : **Annonce de cession officielle** (rouge, si `listing_detected`), **Dissolution amiable** (orange, si `dissolution_detail`), **Données financières** (CA + résultat net sur 3 ans, si `financial_history.length > 0`), **Couverture presse M&A** (violet, si `ma_news_mentions.length > 0` — articles presse où ce SIREN apparaît, max 5, lien → PresseMA **pré-filtré** `?search={raison_sociale}`). Section **Vérification manuelle** en bas (4 liens externes JAL/Greffe/BODACC/Transentreprise, uniquement si `listing_detected === null`). |
| `Acquereurs.tsx` | `/module-vendeur/acquereurs` | Acheteurs actifs identifiés dans les annonces BODACC cession_fonds — sélecteur année + filtre famille |
| `AcquereurDetail.tsx` | `/module-vendeur/acquereurs/{siren}` | Fiche détail d'un acheteur — identité, stats, historique acquisitions + boutons **Annuaire + INPI + "Voir fiche reprise"** + carte "Informations entreprise" (raison sociale DB, effectifs, NAF) |
| `Analyse.tsx` | `/module-vendeur/analyse` | Page d'analyse agrégée — **sélecteur famille NAF** (filtre toute la page), **6 KPIs** (scorés, très probables, score moyen, taux de couverture, **avec annonce officielle**, **en dissolution amiable**), distribution niveaux, répartition types de signaux, évolution mensuelle (TimelineChart, sélecteur 6/12/24 mois), carte géographique (GeographicMap — clic barre dept → flyTo), score moyen par secteur (SectorChart), âge dirigeants, top 10 départements + **Card "Annonces de cession officielles"** (sources JAL/Greffe/Transentreprise, SIREN résolus, top 5 depts BarChart, lien CTA) + **Card "Presse M&A"** (total pertinents, SIREN résolus, aujourd'hui). |
| `Annonces.tsx` | `/module-vendeur/annonces` | Feed d'annonces de cession — **2 sources via toggle tabs** : BODACC plans de cession + Annonces légales (JAL/Greffe/Transentreprise). En vue annonces légales : **toggle liste/carte** (`view: 'liste' | 'carte'`). Vue carte : composant `ListingsMap` (cercles par département colorés par source dominante, flyTo au clic, popup jusqu'à 4 annonces cliquables → fiche vendeur). Recherche filtrée **côté client** via `useMemo` (333 items en mémoire). Props : `annonces`, `listings`, `listings_map: DeptPoint[]`, `listings_map_items: ListingMapItem[]`, `filters`, `departements`, `familles`. |
| `PresseMA.tsx` | `/module-vendeur/presse-ma` | **Veille Presse** (titre affiché ; route/fichier conservés `presse-ma`/`PresseMA.tsx`) — Feed paginé des grandes opérations extraites de **5 flux RSS**. Sources : La Tribune + Google News M&A + Google News OPA + Google News PME + Maddyness (noms de sources RSS conservés). Extraction d'entités via Claude Haiku 4.5. Filtres : source / type / recherche / **secteur** (dropdown) / **PME/ETI** (checkbox). Cards enrichies : badge "PME" vert, badge secteur slate, indicateur 🌍 achat étranger. **Pagination** : composant partagé `CompanyPagination` (`itemNoun="opération"`), même style que `/entreprise`. Props : `ma_news` (paginé), `filters` (incl. secteur + is_pme), `stats`, `secteurs` (valeurs distinctes DB). |
| `Guide.tsx` | `/module-vendeur/guide` | Documentation module Vendeur |

---

## Props Inertia par page

### `Dashboard.tsx`
```typescript
interface VendeurStats {
    // Signaux BODACC
    total_vendeurs: number;
    avec_changement_direction: number;
    avec_changement_capital: number;
    avec_changement_siege: number;
    nb_acquereurs: number;
    pct_direction: number; pct_capital: number; pct_siege: number;
    nb_scores: number;
    nb_tres_probable: number;
    // Signaux de cession explicites (mai 2026)
    nb_annonces_actives: number;  // listings actifs (JAL + Greffe + Transentreprise)
    nb_en_vente: number;          // listings avec SIREN résolu
    nb_presse_ma: number;         // articles ma_news is_relevant=true
}

interface PageProps {
    stats: VendeurStats;
    top_vendeurs: VendeurRow[]; // Top 10 par nb de signaux, chargé synchroniquement (cache 30 min)
}
```

**Section "Signaux de cession explicites"** (mai 2026) — 3 KPI cards clickables :
- Annonces de cession (`nb_annonces_actives`) — rouge, icône `FileText` → `router.visit(route('module-vendeur.annonces'))`
- Avec SIREN identifié (`nb_en_vente`) — rouge-foncé, badge dans la card précédente
- Presse M&A (`nb_presse_ma`) — violet, icône `Newspaper` → `router.visit(route('module-vendeur.presse-ma'))`
⚠️ `top_vendeurs` est toujours `VendeurRow[]` (jamais null/undefined) — données synchrones, `Inertia::defer()` non utilisé dans ce projet.
Le widget `VendeurSearchWidget` (`components/module-vendeur/VendeurSearchWidget.tsx`) gère sa propre recherche via fetch vers `/api/module-vendeur/search` — exception documentée ADR-001 (action ponctuelle, pas données de page).

### `Vendeurs.tsx`
```typescript
interface PageProps {
    vendeurs: {
        data: VendeurRow[];
        total: number; per_page: number; current_page: number; last_page: number;
    };
    filters: Filters; // famille, departement, age_min, age_max, nb_signaux_min, has_score,
                      // has_listing, search, page, sort_by, sort_dir, per_page
    familles: string[];
    departements: string[];
    listing_count: number;   // comptage listings actifs avec SIREN résolu — affiché entre parenthèses dans le toggle "Annonces officielles". Cache 30 min (clé 'vendeur.listing_active_siren_count.v1').
}
```

Changement de filtre → `router.visit(route('module-vendeur.vendeurs'), { data: filters, only: ['vendeurs', 'filters'], preserveState: true })`.

**Filtre `has_listing`** — toggle "Annonces officielles" (checkbox, après `has_score`). Filtre sur `has_active_listing === true` côté backend (`whereExists listings` dans `buildVendeurAggregation()`). Cache key `v5` (ajout `has_listing` dans `$sqlFilters` invalide automatiquement les v4).

**Badge "En vente"** — affiché dans la colonne "Entreprise" si `row.has_active_listing === true` : `<span className="bg-red-100 text-red-700 border-red-200">En vente</span>`.

**Compteur `listing_count`** — affiché à côté du label "Annonces officielles" dans le toggle `has_listing` : `{listing_count > 0 && <span className="text-xs text-muted-foreground">({listing_count})</span>}`. Représente le nombre d'entreprises ayant une annonce de cession officielle résolue (JAL ou Greffe).

### `Analyse.tsx`
```typescript
interface ListingsStats {
    total: number;
    jal_total: number;
    greffe_total: number;
    transentreprise_total: number;
    siren_resolved: number;
    top_depts: Array<{ dept: string; count: number }>;
}

interface MaNewsStats {
    total: number;      // articles pertinents (is_relevant=true)
    resolves: number;   // pertinents avec SIREN résolu
    today: number;      // pertinents publiés aujourd'hui
    pending: number;    // non encore traités par Claude
}

interface PageProps {
    distribution: { level: string; label: string; count: number; pct: number }[];
    score_by_famille: { famille: string; avg_score: number; count: number }[];
    age_dirigeant: { tranche: number; label: string; count: number }[];
    top_departements: { dept: string; count: number }[];
    signaux_mensuel: TimelineDataPoint[];   // hors cache — dépend de months + famille
    carte_data: GeographicDataPoint[];      // agrégation par département, filtrée par famille
    total_scores: number;
    total_vendeurs: number;                 // pour le taux de couverture (total_scores / total_vendeurs)
    avg_score: number;
    confidence: { high: number; medium: number; low: number };
    signal_types: { direction: number; capital: number; siege: number };
    months: number;   // 6 | 12 | 24
    familles: string[];                     // liste des familles NAF disponibles
    filters: { famille: string; months: number };  // filtres actifs (pour préserver l'état)
    // Nouvelles props (mai 2026) — filtrées par famille (sauf listings_stats + ma_news_stats)
    avec_annonce_officielle: number;        // vendeurs croisés JAL/Greffe — filtré par famille
    en_dissolution: number;                 // vendeurs avec dissolution amiable BODACC — filtré par famille
    listings_stats: ListingsStats;          // stats globales listings — non filtré par famille
    ma_news_stats: MaNewsStats;             // stats globales ma_news — non filtré par famille
}
```

**Filtre famille** — sélecteur `<select>` en haut à droite de l'en-tête. Déclenche `handleFamilleChange(famille)` → `router.visit()` avec `only:` sur tous les panels sauf `familles` (liste statique).

**6 KPIs** — grille `lg:grid-cols-3 xl:grid-cols-6` :
1. Vendeurs scorés
2. Très probables (≥70)
3. Score moyen
4. Taux de couverture : `Math.round(total_scores / total_vendeurs * 100)%`
5. Avec annonce officielle (rouge, icône `FileText`) — filtrée par famille
6. En dissolution amiable (orange, icône `AlertTriangle`) — filtrée par famille

**Card "Annonces de cession officielles"** — hors filtre famille. Contenu : 3 pills sources (JAL bleu / Greffe violet / Transentreprise vert), barre SIREN résolus (bg-emerald-500), top 5 depts `BarChart` (layout vertical, `tickFormatter` → `DEPT_NAMES`). ⚠️ Pas de `onClick` flyTo sur ce chart — les listings ne sont pas des vendeurs.

**Card "Presse M&A"** — hors filtre famille. 3 métriques en ligne : pertinents / SIREN résolus / aujourd'hui. Lien CTA `/module-vendeur/presse-ma`.

**Carte géographique** — `<GeographicMap ref={geoMapRef} apiEndpoint="/api/module-vendeur/companies-map" detailUrlPrefix="/module-vendeur/vendeurs/" />`. Clic sur une barre du top-départements → `geoMapRef.current?.flyToDepartment(dept, 9)`.

**`handleMonthsChange`** préserve le filtre famille actif (`filters.famille`) — passe `{ months: m, famille }` dans `data`.

`score_by_famille` est adapté pour `SectorChart` : `Record<string, { count, avg_score, label? }>` — réduction via `.reduce()` avant passage au composant.

### `Acquereurs.tsx`
```typescript
interface PageProps {
    acquereurs: {
        data: AcquereurRow[];
        total: number; per_page: number; current_page: number; last_page: number;
    };
    filters: Filters; // year, famille, type_personne, departement, min_count,
                      // sort_by, sort_dir, per_page, page
    familles: string[];
    year: number;
}
```

Changement de filtre → `router.visit(route('module-vendeur.acquereurs'), { data: filters, only: ['acquereurs', 'filters', 'year'], preserveState: true })`.

---

## Types locaux

```typescript
interface VendeurRow {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    date_naissance_dirigeant: string | null;   // format INPI "YYYY-MM"
    nom_dirigeant: string | null;
    fonction_dirigeant: string | null;
    code_postal: string | null;                 // 2 premiers chiffres (département)
    nb_signaux: number;
    dernier_signal: string | null;
    types_signaux: string | null;               // CSV "direction,capital,autre"
    opportunity_score: number | null;
    opportunity_level: string | null;
    company_id: number | null;
    // Depuis JOIN companies + relations
    health_status: string | null;               // badge statut procédure
    effectifs: number | null;
    valuation_median: number | null;
    // Depuis JOIN vendeur_scores
    vendeur_score: number | null;               // 0-100 probabilité de cession
    vendeur_level: string | null;               // tres_probable|probable|possible|faible
    vendeur_confidence: string | null;          // high|medium|low
}

interface AcquereurRow {
    nom: string;
    siren: string;
    type_personne: 'pm' | 'pi' | 'pp' | string;  // pm=entreprise, pi/pp=particulier
    count: number;
    top_departement: string | null;
    nb_departements: number;
    in_db: boolean;
    premiere_acquisition: string | null;
    derniere_acquisition: string | null;
}
```

```typescript
interface VendeurDetailData {
    siren: string;
    raison_sociale: string | null;
    code_naf: string | null;
    health_status: string | null;
    effectifs: number | null;
    code_postal: string | null;
    nom_dirigeant: string | null;
    fonction_dirigeant: string | null;
    date_naissance_dirigeant: string | null;
    capital_social: number | null;
    forme_juridique: string | null;
    inpi_enriched_at: string | null;
    annuaire_enriched: boolean;   // true si companies.city renseignée (Annuaire enrichi)
    company_id: number | null;
    opportunity_score: number | null;
    opportunity_level: string | null;
    // Score vendeur (probabilité de cession)
    vendeur_score: number | null;
    vendeur_level: string | null;
    vendeur_confidence: string | null;
    vendeur_details: Record<string, { score: number; max: number; label: string; details: string }> | null;
    vendeur_recommendation: string | null;
    valuation_median: number | null;
    signaux: SignalItem[];
    // Nouvelles données (mai 2026)
    listing_detected: {
        id: number; source: string; titre: string; prix_demande: number | null;
        date_publication: string | null; url: string; siren_confidence: number | null;
    } | null;
    dissolution_detail: { date_publication: string; descriptif: string | null } | null;
    financial_history: Array<{ fiscal_year: number; revenue: number | null; profit: number | null; source: string }>;
    ma_news_mentions: Array<{
        id: number; source: string; titre: string; url: string; date_publication: string;
        type_operation: string | null; montant_euros: number | null; acheteur: string | null;
        secteur: string | null; is_pme: boolean | null;
    }>;  // Phase C — articles ma_news où siren = ce SIREN (max 5, is_relevant=true)
}

interface AcquereurIdentity {
    nom: string;
    siren: string;
    type_personne: string;
    in_db: boolean;
    inpi_enriched_at: string | null;   // depuis companies.inpi_enriched_at
    annuaire_enriched: boolean;         // true si companies.city renseignée
    raison_sociale_db: string | null;   // depuis companies.name
    effectifs: number | null;           // depuis companies.effectifs
    naf_code: string | null;            // depuis companies.naf_code
}
```

**`calcAge(dateStr)`** — même helper que `Entreprises.tsx` et `CessionDetail.tsx` : calcule l'âge depuis format INPI `"YYYY-MM"`, retourne `null` si < 18 ou > 110.

**`types_signaux`** — chaîne CSV `"direction,capital,autre"` retournée par `GROUP_CONCAT` dans `VendeurRepository::getVendeursPotentiels()`. Parser côté React : `types.split(',').filter(Boolean)`.

Couleurs des badges signaux (cohérentes avec `CessionDetail.tsx`) :
```typescript
const SIGNAL_BADGE = {
    direction: 'bg-blue-100 text-blue-700 border-blue-200',
    capital:   'bg-yellow-100 text-yellow-700 border-yellow-200',
    siege:     'bg-orange-100 text-orange-700 border-orange-200',
    activite:  'bg-purple-100 text-purple-700 border-purple-200',
    autre:     'bg-gray-100 text-gray-600 border-gray-200',
};
```

---

## Définition "vendeur potentiel"

Un SIREN est considéré **vendeur potentiel** s'il apparaît dans `bodacc_scan` avec `type_annonce = 'modification'` dans les 24 derniers mois, **ET** n'apparaît pas en `cession_fonds` pour 2024–2025.

Le nombre de signaux (`nb_signaux`) est le COUNT des annonces de modification pour ce SIREN sur 24 mois.

---

## Partial reloads

| Page | Déclencheur | `only:` |
|------|-------------|---------|
| Vendeurs | Tout filtre/pagination/tri | `['vendeurs', 'filters']` |
| Acquereurs | Tout filtre/pagination/tri | `['acquereurs', 'filters', 'year']` |
| Analyse | Sélecteur famille NAF | `['distribution', 'score_by_famille', 'age_dirigeant', 'top_departements', 'signaux_mensuel', 'carte_data', 'total_scores', 'total_vendeurs', 'avg_score', 'confidence', 'signal_types', 'avec_annonce_officielle', 'en_dissolution', 'filters', 'months']` |
| Analyse | Sélecteur mois (6/12/24) | `['signaux_mensuel', 'months', 'filters']` |

Toujours passer `preserveState: true`.

---

## Liens vers Module Reprise

Les lignes avec `opportunity_score != null` affichent un badge coloré lié à `/entreprise/{siren}`.
Les SIRENs sans score dans `companies` peuvent être visités via `/entreprise/{siren}` grâce à l'auto-sync de `CompanyController::show()`.

---

## Export PDF (VendeurDetail)

`VendeurDetail.tsx` expose un bouton **"Exporter PDF"** (`FileDown` lucide-react) dans la barre d'actions, à côté des boutons d'enrichissement.

**Handler `handleExportPdf`** — même pattern que `EntrepriseDetails.tsx` et `CessionDetail.tsx` (voir `resources/CLAUDE.md` §9 Pattern 5) :
- Titre document = `Cimeo_{siren}_{SLUG_RAISON_SOCIALE}_{YYYY-MM-DD}`
- Restaure `document.title` via `afterprint` event + fallback `setTimeout(30 000 ms)` + guard `done`
- `window.print()` ouvre le dialogue d'impression natif

**Classes print** :
- Fil d'Ariane (div breadcrumb) → `print:hidden`
- Barre boutons enrichissement (Annuaire / INPI / Infogreffe / Recalcul) → `print:hidden`
- Div feedback enrichissement → `print:hidden`
- Header print-only : `<div className="hidden print:flex items-center gap-3 pb-4 border-b">` avec raison sociale + SIREN

---

## Enrichissement à la demande (VendeurDetail + AcquereurDetail)

Chaque page expose un composant local `EnrichBtn` / `EnrichButton` (non partagé — défini dans le fichier `.tsx`). Il appelle le bon endpoint via `fetch()` puis `router.reload({ only: ['vendeur'] })` ou `router.reload({ only: ['acquereur'] })`.

**Pattern auto-create** : les endpoints Annuaire et INPI créent automatiquement la company dans la table `companies` via `CompanySynchronizer::sync()` si elle est absente — le bouton s'affiche donc **toujours**, même si `company_id === null`. C'est une exception documentée au pattern "fetch interdit" : l'enrichissement est une action ponctuelle, pas un chargement de données de page.

| Endpoint | Throttle | Crée company si absente |
|----------|----------|------------------------|
| `POST /api/module-vendeur/vendeurs/{siren}/enrich/annuaire` | 20/min | ✅ oui |
| `POST /api/module-vendeur/vendeurs/{siren}/enrich/inpi` | 10/min | ❌ non (enrichit bodacc_scan + companies si existante) |
| `POST /api/module-vendeur/vendeurs/{siren}/enrich/infogreffe` | 20/min | ✅ oui (via `CompanySynchronizer::sync()`) |
| `POST /api/module-vendeur/vendeurs/{siren}/recalculate-score` | 10/min | ❌ non — recalcule `vendeur_scores` uniquement (URL surchargée via prop `url` d'`EnrichBtn`) |
| `POST /api/module-vendeur/acquereurs/{siren}/enrich/annuaire` | 20/min | ✅ oui |
| `POST /api/module-vendeur/acquereurs/{siren}/enrich/inpi` | 10/min | ✅ oui |

---

## VendeurScoreCard — Composant probabilité de cession

`components/module-vendeur/VendeurScoreCard.tsx` — clone adapté de `OpportunityScoreCard` avec palette verte/bleue/jaune/grise et niveaux FR.

| Prop | Type | Description |
|------|------|-------------|
| `vendeurScore` | `VendeurScoreData \| null` | null → carte "non calculé" (border-dashed) |

Niveaux : `tres_probable` (≥70) → vert / `probable` (50-69) → bleu / `possible` (30-49) → jaune / `faible` (<30) → gris.

Calculé par `vendeur:calculate-scores` (cron 00h30). Score basé sur **8 critères** répartis en deux catégories :

**6 critères de base** (normalisés ensemble sur 115 pts) : âge dirigeant (30pts), intensité signaux (25pts), types signaux (20pts), ancienneté (15pts), retard dépôt comptable (15pts), secteur cession (10pts).

**2 critères bonus** (ajoutés directement, `isBonus(): true`, hors normalisation) : annonce de cession officielle/`ListingDetectedCriterion` (+20pts), dissolution amiable/`DissolutionAmiableCriterion` (+12pts).

**Formule** : `min(100, round(baseScore/115 × 100) + bonusRaw)`. Les bonus ne gonflent pas le dénominateur — sans cette séparation, les 184k entreprises sans annonce officielle voient leur score baisser de ~22% mécaniquement.

**`VendeurDetail.tsx` :** `VendeurScoreCard` est **toujours** affiché (même si score = null → message "pas encore calculé"). Ne jamais le conditionner à `vendeur_score !== null`.

---

### `Annonces.tsx`

**Toggle de source** — 2 onglets (`source=bodacc` défaut | `source=annonces-legales`). Changement de source via `switchSource()` → `router.visit()` avec `preserveState: false` (reset complet des filtres + `setView('liste')`).

**Filtre sous-source** — visible uniquement sur l'onglet "Annonces légales" : pills "Toutes" / "JAL" / "Greffe" / "Transentreprise". Type : `'all' | 'jal' | 'greffe' | 'transentreprise'`. Changement via `switchSubSource()` → `only: ['listings', 'departements', 'filters']`.

**Toggle liste/carte** — visible uniquement sur l'onglet "Annonces légales" (droite des pills sous-source). State : `view: 'liste' | 'carte'`, défaut `'liste'`. Boutons inline `<List>` / `<Map>` (lucide-react).

**Vue carte** — render conditionnel : `source === 'annonces-legales' && view === 'carte'` → `<ListingsMap>`, sinon liste de cards + pagination. La recherche (`search`) filtre la carte **côté client** — pas de `router.visit()`.

**Pagination** — composant partagé `CompanyPagination` (`components/entreprises/CompanyPagination.tsx`), **même style que la page `/entreprise`** : texte "Affichage de la page X sur Y (N annonces au total)" + Précédent/Suivant + numéros avec première/dernière page toujours visibles et ellipses. Mappe le paginator snake_case (`current_page`/`last_page`/`per_page`) vers le type `PaginationState` camelCase, `onPageChange={goToPage}`, et passe `itemNoun="annonce"` (prop optionnelle ajoutée au composant pour personnaliser le nom — défaut `'entreprise'`/`'résultat'`). Navigation via `goToPage()` → `router.visit()` (`only: ['annonces', 'listings', 'filters']`, conserve tous les filtres via `{ ...filters, page }`). Wrappée dans `<div className="border-t pt-4">` conditionnée à `last_page > 1` (`CompanyPagination` renvoie déjà `null` si `lastPage <= 1`).

**Filtrage client-side en vue carte :**
```typescript
// useMemo — recompute depuis les items en mémoire (333 max)
const filteredMapItems = useMemo<ListingMapItem[]>(() => {
    const q = search.trim().toLowerCase();
    if (!q) return listings_map_items;
    return listings_map_items.filter(item =>
        item.titre.toLowerCase().includes(q) ||
        (item.commune?.toLowerCase().includes(q) ?? false)
    );
}, [listings_map_items, search]);

const filteredMapData = useMemo<DeptPoint[]>(() => {
    if (!search.trim()) return listings_map;
    // Recompute dept aggregates from filtered items
    const acc: Record<string, DeptPoint> = {};
    for (const item of filteredMapItems) { ... }
    return Object.values(acc);
}, [filteredMapItems, search, listings_map]);
```

⚠️ `switchSource()` doit inclure `'listings_map_items'` dans `only:[]` — sinon si la page s'ouvre sur `source=bodacc` (qui retourne `[]`), le switch vers annonces-légales laisse `listings_map_items` vide (popup vide).

```typescript
interface PageProps {
    annonces: PaginatedResult<AnnonceRow>;    // BODACC plans de cession
    listings: PaginatedResult<ListingRow>;    // JAL + Greffe + Transentreprise combinés
    listings_map: DeptPoint[];               // agrégats par département pour vue carte
    listings_map_items: ListingMapItem[];    // items individuels pour popups carte (tous actifs, dédupliqués par SIREN depuis cache v4 — greffe>jal>transentreprise)
    filters: { search: string; departement: string; famille: string; page: number; per_page: number; source: string; sub_source: string };
    departements: string[];   // dépend de la source active (BODACC ou listings)
    familles: string[];       // NAF familles — affiché uniquement sur l'onglet BODACC
}

interface AnnonceRow {  // onglet BODACC
    id: number; date: string | null; siren: string | null; raison_sociale: string | null;
    code_naf: string | null; departement: string | null; city: string | null;
    nature: string; category: string | null;       // liquidation | judicial_recovery | safeguard | other
    vendeur_score: number | null; vendeur_level: string | null;
}

interface ListingRow {  // onglet Annonces légales (JAL + Transentreprise)
    id: number; source: string; titre: string; secteur_raw: string | null; departement: string | null;
    commune: string | null; prix_demande: number | null; ca_min: number | null; ca_max: number | null;
    motif_cession: string | null; date_publication: string | null; siren: string | null; url: string;
    // Enrichissement depuis companies + vendeur_scores + company_valuations (si siren résolu)
    vendeur_score: number | null; vendeur_level: string | null;
    effectifs: number | null; valuation_median: number | null;
}
```

Changement de filtre → `router.visit(route('module-vendeur.annonces'), { data: filters, only: ['annonces', 'listings', 'listings_map', 'listings_map_items', 'departements', 'filters'], preserveState: true })`.

**Source BODACC :** `bodacc_announcements.content LIKE '%plan de cession%'` — LEFT JOIN companies. ~486 annonces (mai 2026).

**Source "Annonces légales" :** table `listings` (`is_active=true`), sources JAL + Greffe + Transentreprise combinées. 100 annonces JAL (81 SIREN résolus) + 149 annonces Greffe (145 SIREN résolus, 97%) + 84 annonces Transentreprise (0 SIREN résolu) — mai 2026.

**`AnnonceCard`** — badge couleur procédure, lien "Voir la fiche vendeur" si `siren !== null`.
**`ListingCard`** — badge dynamique selon `row.source` (bleu "JAL" / violet "Greffe" / vert "Transentreprise"), prix/CA en badges bleu/violet, lien fiche vendeur si siren résolu sinon lien externe. Quand `row.siren` est résolu : badge score coloré dans le header (si `vendeur_score != null`) + bloc effectifs + valorisation médiane en bas de card (si disponibles).

**`SOURCE_BADGE`** — constante dans `Annonces.tsx` : `jal` → bleu / `greffe` → violet / `transentreprise` → vert.

**Condition d'affichage du titre dans `ListingCard`** — JAL et Greffe publient le vrai nom du cédant dans `titre` → affiché directement. Transentreprise met le secteur dans `titre` → afficher `secteur_raw ?? titre`. Pattern : `(['jal', 'greffe'] as string[]).includes(row.source) ? row.titre : (row.secteur_raw ?? row.titre)`. ⚠️ Ne pas tester `row.source === 'jal'` seul — Greffe serait traité comme Transentreprise et afficherait `secteur_raw` (null pour Greffe → `undefined`).

---

## Composant `ListingsMap` (`components/module-vendeur/ListingsMap.tsx`)

Carte Leaflet interactive pour la page Annonces (vue annonces légales).

```typescript
export interface DeptPoint {
    dept: string;         // code département 2 ou 3 chars (DOM : "971"…)
    total: number;
    jal: number; greffe: number; transentreprise: number;
}

export interface ListingMapItem {
    id: number; siren: string | null; titre: string; source: string;
    commune: string | null; departement: string | null; url: string;
}

interface Props {
    data: DeptPoint[];               // agrégats par département (filtrés ou non)
    items: ListingMapItem[];         // items individuels pour popups
    subSource: 'all' | 'jal' | 'greffe' | 'transentreprise';
    searchActive?: boolean;          // affiche badge "Filtre actif" si true
}
```

**Couleur du cercle** — déterminée par la source dominante (`max(jal, greffe, transentreprise)`) :
- Majorité JAL → bleu (`#3b82f6`)
- Majorité Greffe → violet (`#8b5cf6`)
- Majorité Transentreprise → vert (`#10b981`)
- Égalité → gris (`#6b7280`)

**`FlyToController`** — composant enfant utilisant `useMap()` qui réagit à l'état `flyTarget`. Incontournable car `useMap()` doit être à l'intérieur d'un `MapContainer`.

**Popup** — jusqu'à 4 items du département (`.slice(0, 4)`), filtrés par `subSource`. Chaque item : lien vers `/module-vendeur/vendeurs/{siren}` (si SIREN résolu) ou `item.url` (lien externe `_blank`).

**SSR guard** — `useState(false)` + `useEffect(() => setMounted(true), [])` : render uniquement côté client.

⚠️ **Imports Leaflet** — utiliser des imports ESM statiques (`import { MapContainer } from 'react-leaflet'`). Ne jamais utiliser `require()` (CommonJS non supporté par Vite).

---

## Ce que Claude NE doit PAS faire ici

- Utiliser `fetch()` pour charger des données de page — toutes les données viennent via props Inertia
- Créer une 7ème page sans l'ajouter dans `app-sidebar-layout.tsx` (tableau `vendeurItems`)
- Hardcoder les types de signaux — utiliser `SIGNAL_BADGE` ou la constante équivalente
- Appeler `router.visit()` sans `preserveState: true` — sinon le composant est remounté
- Oublier `e.stopPropagation()` sur les liens enfants dans les lignes cliquables
- Hardcoder la logique "vendeur potentiel" dans la page — elle est dans `VendeurRepository`
- Conditionner l'affichage des boutons Annuaire/INPI à `canEnrich` — les endpoints créent la company automatiquement
- Conditionner l'affichage de `VendeurScoreCard` — il doit toujours être rendu (gère lui-même l'état null)
- Oublier la prop `url` sur `EnrichBtn` pour "Recalcul score" — ce bouton utilise `/api/module-vendeur/vendeurs/{siren}/recalculate-score`, pas le pattern `/enrich/{type}`. La prop `url` (optionnelle) surcharge l'URL de l'appel POST.
- Supposer que `VendeurController::show()` retourne 404 pour les SIRENs sans `type_annonce='modification'` (ex : SIRENs issus de JAL/Greffe/PresseMA/BODACC non-modification) — `VendeurRepository::getVendeurDetail()` appelle `buildFallbackDetail()` qui couvre 3 niveaux : (1) bodacc_scan any type, (2) companies uniquement, (3) stub minimal si SIREN totalement inconnu. Le bouton "Voir la fiche vendeur" peut donc pointer vers **n'importe quel SIREN valide** sans risque de 404.
- Passer `string | null` à `getLevelBadgeClass()` sans fallback — la fonction attend `string`. Toujours utiliser `getLevelBadgeClass(row.vendeur_level ?? '')`, et appliquer une classe neutre explicite (gris) quand un niveau est inconnu (`null`/`''`) pour éviter un badge jaune (`medium`) trompeur.
- Typer le `onClick` d'un `<Bar>` Recharts avec un type métier custom — Recharts définit `BarMouseEvent` qui est incompatible avec les types locaux. Toujours caster : `onClick={(data: unknown) => { const d = data as MonType; ... }}`. Exemple dans `Analyse.tsx` : `onClick={(data: unknown) => { const d = data as DepartementItem; geoMapRef.current?.flyToDepartment(d.dept, 9); }}`.
- Oublier `'listings_map_items'` dans le `only:[]` de `switchSource()` — si la page s'ouvre sur `source=bodacc` (qui retourne `[]`), le switch laisse `listings_map_items` vide → popup vide dans la vue carte.
- Utiliser `require()` dans `ListingsMap.tsx` — Vite/ESM n'accepte pas CommonJS. Toujours des imports ESM statiques.
- Ajouter un `onClick flyTo` sur le BarChart de `listings_stats.top_depts` dans la Card "Annonces de cession" — les listings ne sont pas des vendeurs, pas de `GeographicMap` à contrôler depuis ce chart.

---

> Dernière mise à jour : 2026-06-07 — `Annonces.tsx` (vue carte) : `listings_map_items` est désormais **dédupliqué par SIREN** côté backend (`VendeurRepository::getListingsMapItems` cache v3→v4, `ROW_NUMBER` greffe>jal>transentreprise — annonces sans SIREN toujours incluses). Les popups carte n'affichent plus de doublon JAL/Greffe pour un même SIREN (cohérent avec le feed `listings` déjà dédupliqué). Commentaire du `PageProps` mis à jour.
>
> 2026-06-01 (v14) — `PresseMA.tsx` : (1) pagination remplacée par le composant partagé `CompanyPagination` (`itemNoun="opération"`), même style que `/entreprise` ; (2) titre affiché renommé **"Presse M&A" → "Veille Presse"** (page, sidebar, cards Dashboard + Analyse, heading Guide). Route `module-vendeur.presse-ma` et fichier `PresseMA.tsx` **inchangés**. Les noms de sources RSS ("Google News M&A") restent.
>
> 2026-06-01 (v13) — `Annonces.tsx` : pagination remplacée par le composant partagé `CompanyPagination` (même style que `/entreprise` : "Affichage de la page X sur Y", numéros avec première/dernière page + ellipses). `CompanyPagination` étendu d'une prop optionnelle `itemNoun` (rétro-compatible) pour afficher "annonce" au lieu de "entreprise". Imports `ChevronLeft`/`ChevronRight` retirés.
>
> 2026-05-28 (v12) — `VendeurDetail.tsx` : export PDF ajouté — bouton "Exporter PDF" (`FileDown`), `handleExportPdf` avec `afterprint`+guard, classes `print:hidden` sur breadcrumb/barre enrichissement/feedback, header `hidden print:flex`.
>
> 2026-05-28 (v11) — `Dashboard.tsx` : `VendeurStats` interface complétée — 3 nouveaux champs `nb_annonces_actives`, `nb_en_vente`, `nb_presse_ma` + section "Signaux de cession explicites" (3 KPI cards clickables vers annonces et presse-ma).
>
> 2026-05-26 (v10) — `Annonces.tsx` : toggle liste/carte, vue carte `ListingsMap`, `listings_map`/`listings_map_items` dans `PageProps`, useMemo filtrage client, piège `only:[]`. `Analyse.tsx` : 6 KPIs (avec_annonce_officielle + en_dissolution), interfaces `ListingsStats`/`MaNewsStats`, Card "Annonces de cession"/"Presse M&A" (hors filtre famille). Composant `ListingsMap` documenté. Partial reload Analyse mis à jour.
>
> 2026-05-26 (v9) — `VendeurScoreCard` : formule corrigée (pattern bonus `isBonus()` — 6 critères de base normalisés sur 115 pts + 2 bonus additifs). Explication de la séparation Base/Bonus et impact sur la distribution des niveaux.
>
> 2026-05-26 (v8) — "Ce que Claude NE doit PAS faire" : 2 pièges TypeScript ajoutés — `getLevelBadgeClass(null)` (`?? ''` requis) + `Bar onClick` Recharts (`data: unknown` + cast).
>
> 2026-05-26 (v7) — `Vendeurs.tsx` `PageProps` : `listing_count: number` ajouté + note compteur. `Annonces.tsx` : condition source condition fix documentée (`['jal','greffe'].includes(source)` → `titre` direct, sinon `secteur_raw ?? titre`). `VendeurDetail.tsx` : lien PresseMA pré-filtré `?search={raison_sociale}` documenté. `bodacc:sync-vendeurs` : voir `Commands/CLAUDE.md`.
>
> 2026-05-26 (v6) — Phase C implémentée. C.1 : `ReprocessMaEnrichmentCommand` (`ma:reprocess-enrichment --limit=100 --dry-run`) — ré-enrichit les articles `ma_news` pré-Phase B (`secteur IS NULL`, `is_relevant=1`). 68 articles traités, 66 avec secteur (97%), 0 erreur. `MaNewsRepository` : +`getProcessedWithoutEnrichment()` + `updateEnrichmentOnly()`. C.2 : `VendeurDetail.tsx` : interface étendue (`ma_news_mentions`), `SOURCE_LABELS` + `TYPE_OPERATION_LABELS` + `formatMontant()` helpers locaux, card violette "Couverture presse M&A" (conditionnel, max 5 articles, footer lien PresseMA). `VendeurRepository::getMaNewsMentions()` (private) + `getVendeurDetail()` + `buildFallbackDetail()` étendus. C.3 (FranceLegal.fr) : no-go — domaine non résolu DNS depuis l'environnement WSL2 (curl exit 6, DNS NXDOMAIN).
>
> 2026-05-26 (v5) — Phase B implémentée. `PresseMA.tsx` : 5 sources (google_news_pme lime + maddyness fuchsia). Interface `MaNewsRow` étendue (`secteur`, `is_pme`, `pays_acheteur`). Props `PageProps` : +`secteurs: string[]` + `filters.secteur` + `filters.is_pme`. `MaNewsCard` : badge "PME" vert + badge secteur slate + 🌍 indicateur achat étranger. Filtres : dropdown secteur + checkbox PME/ETI uniquement. `applyFilters()` + `goToPage()` + `handleSourceChange()` + `handleTypeChange()` propagent `secteur`+`is_pme`. `only: ['ma_news', 'filters', 'secteurs']`.
>
> 2026-05-26 (v4) — Phase A UX implémentée. `Vendeurs.tsx` : `has_active_listing` dans `VendeurRow`, badge "En vente" (rouge), filtre toggle "Annonces officielles" (`has_listing`), cache v4→v5. `Annonces.tsx` : `ListingRow` étendu (`vendeur_score`, `vendeur_level`, `effectifs`, `valuation_median`), `ListingCard` enrichie (score badge + effectifs + valorisation quand SIREN résolu). `ResolveListingSirensCommand` : `VendeurScorer` injecté, recalcul auto en fin de `handle()` pour les SIRENs nouvellement résolus (max 200/run).
>
> 2026-05-26 (v3) — "Ce que Claude NE doit PAS faire" : piège `buildFallbackDetail` ajouté — `getVendeurDetail()` ne retourne jamais 404 pour un SIREN valide (fallback 3 niveaux : bodacc_scan any type → companies → stub minimal). Le lien "Voir la fiche vendeur" est sûr pour tout SIREN.
>
> 2026-05-26 (v2) — `PresseMA.tsx` : sources étendues à 4 flux RSS (La Tribune + **Google News M&A** + **Google News OPA/Bourse** + Fusions & Acquisitions). SOURCE_LABELS/COLORS/BAR_COLORS mis à jour. `MaNewsWatcherService::SOURCES` corrigé. **Corrections critiques backend** : `ExtractMaEntitiesRequest` manquait `HasJsonBody` (body vide → HTTP 400) ; `MaNewsExtractor::extractBatch()` : strip markdown backticks (Claude entoure parfois le JSON de \`\`\`json\`\`\`). `MaNewsRepository::getPaginated()` : validSources + validTypes corrigés. Résultats post-fix : 140 articles, 68 pertinents (49%), 52 SIREN résolus.
>
> 2026-05-26 (v1) — `PresseMA.tsx` implémenté (remplace le placeholder). Backend : `MaNews` model + `MaNewsRepository` + `MaNewsWatcherService` + `MaNewsExtractor` (Claude Haiku 4.5, batch 10) + `WatchMaRssCommand` (`ma:watch-rss`) + cron 06h30.
>
> 2026-05-25 (v2) — `VendeurDetail.tsx` : interface `VendeurDetailData` étendue (`listing_detected`, `dissolution_detail`, `financial_history`). 3 nouvelles cartes : "Annonce de cession officielle" (rouge, conditionnel), "Dissolution amiable déclarée" (orange, conditionnel), "Données financières" (CA + résultat net 3 ans, tendance, source label). 4 boutons enrichissement (était 2) : +Infogreffe (✓ si données Infogreffe existantes) + Recalcul score (toujours actif, prop `url` surchargée). Section "Vérification manuelle" (4 liens JAL/Greffe/BODACC/Transentreprise, si pas de `listing_detected`). `EnrichBtn` : prop `url?: string` optionnelle. `VendeurScorer` 6→8 critères, 115→147 pts (`ListingDetectedCriterion` +20, `DissolutionAmiableCriterion` +12). Table endpoints enrichissement : 4→6 lignes.
>
> 2026-05-25 (v1) — `Annonces.tsx` : source `greffe` ajoutée (pill violet, `SOURCE_BADGE greffe→violet`, `sub_source` type étendu `'all'|'jal'|'greffe'|'transentreprise'`). Métriques listings mises à jour (333 total : JAL 100 + Greffe 149 + Transentreprise 84). `ListingCard` : badge violet Greffe.
>
> 2026-05-24 — `Annonces.tsx` : toggle BODACC/Transentreprise RSS, props `listings` + `source` dans filters, `ListingCard` (prix/CA/motif/url), `switchSource()`. Section `Annonces.tsx` dans ce CLAUDE.md mise à jour (types complets, comportement toggle, limitations Transentreprise).
>
> 2026-05-22 — `Analyse.tsx` enrichie : sélecteur famille NAF (filtre toute la page via partial reload), 4e KPI "Taux de couverture" (`total_scores / total_vendeurs`), carte géographique `GeographicMap` (apiEndpoint `/api/module-vendeur/companies-map`, detailUrlPrefix `/module-vendeur/vendeurs/`), card "Types de signaux" (direction/capital/siège — barres de progression), clic barre département → `flyToDepartment()`. Props ajoutées : `carte_data`, `total_vendeurs`, `signal_types`, `familles`, `filters`. `handleMonthsChange` préserve le filtre famille.
>
> 2026-05-21 (v3) — `Analyse.tsx` ajoutée (page `/module-vendeur/analyse`) : distribution niveaux, score moyen par secteur (SectorChart), évolution signaux (TimelineChart, sélecteur 6/12/24 mois), âge dirigeants, top 10 départements très probables. `VendeurRepository` : `getAnalyseAggregates()` (cached 1800s, Pattern 6 agrégation en une passe) + `getSignauxMensuel()` (hors cache, dépend du paramètre months). `VendeurController::analyse()` ajouté. Partial reload : `only: ['signaux_mensuel', 'months']`.
>
> 2026-05-21 (v2) — Système de scoring vendeur implémenté : table `vendeur_scores`, `VendeurScorer` (5 critères : âge dirigeant 30pts, intensité signaux 25pts, types signaux 20pts, ancienneté 15pts, secteur cession 10pts), commande `vendeur:calculate-scores` (cron 00h30), `VendeurScoreCard.tsx` composant. `VendeurDetail.tsx` : `VendeurScoreCard` intégré (toujours affiché). `Vendeurs.tsx` : colonne "Prob. cession" + tri `vendeur_score`. `Dashboard.tsx` : badge score vendeur en priorité sur le badge M&A dans la card-list top 10. `VendeurRepository` : `buildVendeurAggregation()` + `getVendeurDetail()` + `getTopVendeurs()` + `attachVendeurScoreData()` — cache key v3→v4.
>
> 2026-05-21 — `Dashboard.tsx` : `VendeurSearchWidget` ajouté (recherche live SIREN/nom, suggestions dropdown debounced 300ms, résultats après submit) ; top 10 redesigné en card-list (style Module Reprise : rang + nom + SIREN mono + NAF + département + âge dirigeant + badge niveau + nb_signaux) ; `top_vendeurs` chargé synchroniquement (`Inertia::defer()` retiré).
>
> 2026-04-20 (v2) — Enrichissement à la demande ajouté sur les deux fiches détail : `VendeurDetail.tsx` : boutons Annuaire + INPI (toujours affichés — endpoints créent la company automatiquement) ; `AcquereurDetail.tsx` : idem + "Voir fiche reprise" + carte "Informations entreprise" (raison_sociale_db, effectifs, naf_code depuis companies). 3 nouveaux endpoints backend : `enrichVendeurAnnuaire`, `enrichAcquereurAnnuaire`, `enrichAcquereurInpi`.
>
> 2026-04-20 — `VendeurDetail.tsx` (nouveau) : fiche détail vendeur potentiel — dirigeant+âge, capital+forme juridique, score M&A+valorisation, timeline signaux BODACC classifiés, enrichissement INPI à la demande (POST `/api/module-vendeur/vendeurs/{siren}/enrich/inpi` → `router.reload({ only: ['vendeur'] })`). `AcquereurDetail.tsx` (nouveau) : fiche détail acheteur — identité, KPIs stats (total, dates, nb départements), top secteur, table historique acquisitions (avec liens `/entreprise/{siren}` sur les cédants). `Vendeurs.tsx` + `Acquereurs.tsx` + `Dashboard.tsx` : clicks redirectent vers les nouvelles pages détail (route nommée `module-vendeur.vendeur-detail` / `module-vendeur.acquereur-detail`).
>
> 2026-04-19 (v2) — Vendeurs : colonnes triables (raison_sociale, nb_signaux, dernier_signal, age_dirigeant, score), sélecteur per_page (25/50/100), 3 nouvelles colonnes (health_status badge, effectifs, valuation_median) via LEFT JOIN companies/company_valuations/opportunity_scores dans VendeurRepository. Acquereurs : pagination complète, 5 nouveaux filtres (type_personne, departement, min_count, sort_by, per_page), 2 nouvelles colonnes (premiere_acquisition, derniere_acquisition), tri sur nom/count/derniere_acquisition.
