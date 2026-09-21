# CLAUDE.md — `js/types/` : Types TypeScript Partagés

> `index.ts` est la source de vérité unique pour les types partagés entre pages et composants.

## Fichiers du dossier

| Fichier | Rôle |
|---------|------|
| `index.ts` | Types partagés entre pages et composants (source de vérité) |
| `vite-env.d.ts` | Déclarations Vite (`ImportMetaEnv`, `ImportMeta.glob`) — à modifier uniquement pour ajouter des variables `VITE_*` |
| `ziggy.d.ts` | Déclaration globale `route()` de Ziggy — injectée par Laravel via `app.blade.php`, reconnue par TypeScript grâce à ce fichier |

**`ziggy.d.ts` (ajouté 2026-05-26)** — Ziggy expose `route()` en global via le Blade mais TypeScript ne le connaît pas nativement. Ce fichier contient :
```typescript
declare global {
    function route(): Router;
    function route(name: string, params?: Record<string, unknown> | unknown, absolute?: boolean): string;
}
```
**Ne jamais supprimer ce fichier** — sans lui, `tsc --noEmit` génère des erreurs `Cannot find name 'route'` dans toutes les pages qui utilisent `router.visit(route('...'))` (PresseMA.tsx, Comparaison.tsx, Analytics.tsx…).

## Ce que contient `index.ts`

```typescript
// Augmentation Inertia — prop auth globale (depuis HandleInertiaRequests middleware)
declare module '@inertiajs/core' {
    interface PageProps { auth: { user: { name, email } | null } }
}

// Réponses API (format du trait ApiResponds PHP)
interface ApiResponse<T> { success: boolean; message: string; code?: string | null }

// Types fondamentaux
type ScoreLevel   = 'excellent' | 'good' | 'medium' | 'low'
type HealthStatus = 'liquidation' | 'judicial_recovery' | 'collective_procedure'
                  | 'in_difficulty' | 'healthy' | 'unknown'

// Entités principales
interface Company          // Hub — toutes les relations optionnelles
interface OpportunityScore // score, level, confidence, criteria_details, recommendation
interface Valuation        // valuation_min/median/max + confidence
interface BodaccAnnouncement
interface PaginatedResponse<T>
interface OpportunityStats // Compteurs par niveau (total, by_level, avg_score…)

// Analytics — partagés entre Analytics.tsx, GeographicMap.tsx, TimelineChart.tsx
interface AnalyticsStats       // KPIs page Analytics (total_companies, avg_score, par niveau…)
interface GeographicDataPoint  // { department, count, excellent, good, avg_score }
interface TimelineDataPoint    // { month, count }

// Dashboard — partagés entre Dashboard.tsx et ses composants
interface DashboardStats       // KPIs globaux (total_companies, total_targets, liquidations, recent_scans…)
interface DashboardOpportunity // Entrée du top 10 (id, siren, name, effectifs, is_favorite, opportunity_score?)

// Carte d'accueil — partagés entre Carte.tsx (route `/`) et components/carte/HomeMap.tsx (backend : CarteController)
type CarteLayer              = 'opportunites' | 'vendeurs' | 'annonces'         // les 3 couches superposables
type CarteTableSource       = CarteLayer | 'actives'                           // + le marché (stock SIRENE) — TABLEAU uniquement
type CartePeriod            = 'all' | '7' | '30' | '90' | '365'                // tranche de fraîcheur (segmented control)
interface CarteFreshnessCounts  // { count, count_7d, count_30d, count_90d, count_365d } — compteurs par tranche pré-calculés backend
interface CarteDeptFamillePoint // extends CarteFreshnessCounts + { department, famille } — couche opportunités/vendeurs
interface CarteAnnoncePoint     // extends CarteFreshnessCounts + { department, jal, greffe, transentreprise } — couche annonces
interface CarteListingItem      // ligne d'une annonce officielle (source JAL/Greffe/Transentreprise, lien externe)
interface CompanyMapItem        // point géocodé d'une entreprise (markers zoom ≥ 8 Reprises/Vendeurs) — réponse des endpoints /api/analytics/companies-map + /api/module-vendeur/companies-map. +`postal_code` (août 2026) : repli de localisation quand `city` est absente
type CarteSortColumn          = 'name' | 'location' | 'sector' | 'staff' | 'value' | 'signals' | 'date' | 'score'  // miroir de CarteController::SORTABLE (table PAR COUCHE : une clé n'est pas triable partout)
interface CarteTableRow         // ligne du tableau (vue Tableau) pour la couche active — + champs d'enrichissement optionnels : valuation/effectifs/health_status/signals/age/price/motif, sector/naf_code, revenue/fiscal_year (CA, non triable), legal_form, signal_types, dirigeant(_role), en_dissolution, has_listing, ca_min/ca_max, listing_url, et `date` = date de référence DE LA COUCHE (procédure / dernier signal / publication). ⚠️ **`postal_code` (août 2026) : reprises et Marché SEULEMENT** — `vendeur_potentiels.code_postal` est un code DÉPARTEMENT (`char(2)`) et `listings` n'a pas de CP. Sert à l'export CSV, jamais à l'affichage (la localisation passe par `rowLocation`)
interface CarteTableData        // payload `tableData` (Inertia::optional) — `tabs` (catégories incluses : une seule → colonnes propres à la couche, plusieurs → liste FUSIONNÉE, chaque ligne portant son `layer`) + lignes + `sort`/`dir` (tri appliqué ; `null` = défaut de la couche) + `depth_capped` (pagination bornée en fusion)
interface SavedSearch           // recherche enregistrée — { id, name, query, updated_at }. `query` est une QUERY STRING (`tabs[]=…&familles[]=…`), jamais une URL : rejouée en `route('home') + '?' + query`
interface CartePageProps        // props Inertia de Carte.tsx (layers, familles, tableData?, savedSearches?)
```

⚠️ **`'actives'` n'est PAS une `CarteLayer`, et ce n'est pas un oubli.** Cette source n'a ni cercles,
ni agrégat par département, ni date de fraîcheur : elle n'existe que dans le tableau. L'ajouter à
`CarteLayer` obligerait `layers`, `freshness` et `LAYER_PILLS` — tous typés `Record<CarteLayer, …>` —
à porter une entrée qui n'a aucun sens côté carte. D'où `CarteTableSource`, utilisé par les seuls
`CarteTableData.tabs` et `.counts`. Elle est **exclusive** des trois autres côté serveur
(`CarteController::MARKET_LAYER`).

⚠️ **`CarteTableData.counts` est `Partial`** : une catégorie dont le comptage coûterait trop cher est
**absente** plutôt que fausse — aujourd'hui le Marché sous recherche texte (`COUNT … LIKE '%…%'` sur
4,3 M de lignes, ~1,2 s, et un cache inutile puisque chaque préfixe frappé est une clé neuve : 2 426 ms
par frappe mesurés avant correctif, 559 ms après). Le front n'affiche alors aucun nombre, exactement
comme avant la première réponse du serveur — d'où le `?? null` de `pillCount`, à conserver.

⚠️ **`SavedSearch.query` ne porte aucun filtre typé, et c'est voulu.** Le composant qui l'affiche
n'a à connaître aucun critère : ajouter un 6ᵉ filtre à `Carte.tsx` ne le touche pas. Ne pas
« améliorer » ce type en dépliant les filtres en champs — ce serait une troisième copie de la
liste des critères (après `Carte.tsx` et `CarteController`), à resynchroniser à chaque ajout.

⚠️ **`savedSearches` est optionnel parce qu'il est per-visiteur** : la prop n'existe que si le
cookie `ma_visitor_id` est présent. Une simple lecture de `/` n'en pose pas — le cookie n'est
créé qu'au premier enregistrement (`peekVisitorId()` côté back).

⚠️ **Deux formes de crochets circulent dans l'URL, il faut lire les deux.** Le front émet
`familles[]=x` ; Laravel renvoie `familles[0]=x` dans `page.url` (`fullUrl()` passe par
`http_build_query`, qui indexe), et c'est **cette** URL qu'Inertia écrit dans la barre d'adresse.
Un parseur qui ne lit que `[]` marche sur l'URL qu'on vient de construire et échoue sur celle que
le navigateur affiche : les filtres scalaires reviennent, les **multi-valeurs sont silencieusement
perdus**. Bug réel, corrigé dans `readFiltersFromUrl` (`Carte.tsx`).

---

## Règles d'import

```typescript
// ✅ Toujours importer depuis @/types
import type { Company, HealthStatus, ScoreLevel } from '@/types'

// ❌ Ne jamais redéfinir localement ce qui existe déjà dans index.ts
```

**Exception** : les types spécifiques aux pages Module Cessions restent locaux à leur fichier
(structures distinctes, non réutilisées ailleurs — voir `js/pages/ModuleCessions/CLAUDE.md`).

---

## Ajouter un nouveau type partagé

1. L'ajouter dans `index.ts` s'il est utilisé dans **2+ pages ou composants**
2. Le garder local sinon (dans le fichier de la page ou du composant)
3. Toujours typer les relations optionnelles avec `?` (Company peut ne pas avoir de score)

```typescript
// Exemple — nouvelle entité
export interface MonNouveauType {
    id: number
    siren: string
    created_at: string
    optional_relation?: RelationType   // ← toujours optionnel si HasOne/HasMany
}
```

---

## Correspondance avec le backend

| TypeScript | PHP / BDD |
|-----------|----------|
| `HealthStatus` | `companies.health_status` (enum string) |
| `ScoreLevel` | `opportunity_scores.level` (enum string) |
| `Company.opportunity_score?` | relation `HasOne OpportunityScore` |
| `ApiResponse<T>` | trait `ApiResponds::apiSuccess()` / `apiError()` |
| `GeographicDataPoint` | `AnalyticsRepository::getGeographicData()` — prop `geographicData` d'`Analytics.tsx` |
| `TimelineDataPoint` | `AnalyticsRepository::getTimelineData()` — prop `timelineData` d'`Analytics.tsx` |
| `DashboardStats` | `DashboardController` — prop `stats` de `Dashboard.tsx` |
| `DashboardOpportunity` | `CompanyRepository::getTopOpportunities()` — prop `topOpportunities` de `Dashboard.tsx` |
| `CarteLayer` / `CartePageProps` | `CarteController@index` — props `layers`/`familles`/`tableData?` de `Carte.tsx` (route `/`) |
| `CarteTableData` | `CarteController` — prop `tableData` (`Inertia::optional`, rechargée via `router.reload`) |
| `SavedSearch` | table `saved_searches` / `SavedSearchController` — prop `savedSearches` de `Carte.tsx` |

---

## Ce que Claude NE doit PAS faire ici

- Créer un fichier `types/cessions.ts` séparé — tout dans `index.ts` ou local au composant
- Supprimer `ziggy.d.ts` — ce fichier est indispensable pour typer le global `route()` de Ziggy
- Mettre les déclarations globales Ziggy dans `vite-env.d.ts` — utiliser `ziggy.d.ts` dédié
- Définir `HealthStatus` ou `ScoreLevel` ailleurs — importer depuis `@/types`
- Redéfinir inline `Array<{ department: string; count: number; ... }>` dans `GeographicMap.tsx` ou `TimelineChart.tsx` — utiliser les types partagés


## Module « Entreprises actives »

```typescript
EntrepriseActive           // une ligne du tableau — marché INSEE
EntreprisesActivesFilters  // filtres de la page
EntrepriseActiveSortColumn // colonnes triables (miroir de SireneRepository::SORTABLE)
EntrepriseActiveDetail     // extends EntrepriseActive — colonnes que la liste n'affiche pas
EntrepriseActivePresence   // ce SIREN est-il déjà connu des modules qui qualifient ?
```

⚠️ **`EntrepriseActiveDetail` étend `EntrepriseActive`** et n'ajoute que des colonnes de
`sirene_entreprises` : `categorie_juridique`, `code_naf_25`, `annee_effectif`, `est_employeur`,
`siret`, `nic_siege`, `code_commune`, `date_derniere_maj`, `imported_at`. Elles sont déjà sur la
ligne lue — la fiche ne coûte qu'une lecture sur clé unique.

⚠️ **`annee_effectif` s'affiche AVEC l'effectif, jamais sans.** La tranche est millésimée par
l'INSEE : un effectif déclaré au titre de 2023 lu sur une fiche de 2026 doit dire de quelle année
il parle.

⚠️ **`EntrepriseActivePresence` ne porte que des booléens et un nom** — jamais un score, un niveau
ni un `health_status`. La fiche du marché actif signale qu'une qualification existe **ailleurs** et
y renvoie ; elle ne la reproduit pas.

⚠️ **`in_companies` ≠ `is_known`.** Seul `in_companies` autorise un lien vers `/entreprise/{siren}` :
cette route synchronise via l'API SIRENE tout SIREN absent de `companies`, or un SIREN peut n'être
connu que par une annonce de cession ou par `vendeur_potentiels`. Un lien posé sur `is_known`
créerait des lignes `companies`.

⚠️ **`tranche_effectif` est un CODE INSEE, pas un nombre de salariés** : « 12 » signifie
« 20 à 49 salariés ». Ne jamais l'afficher tel quel ni le caster — utiliser `effectif_label`,
calculé côté serveur par `App\Support\TrancheEffectif`. `effectif_approx` existe pour le tri
et le filtrage, pas pour l'affichage.

⚠️ **Ne pas ajouter de champ de scoring à `EntrepriseActive`** (score, niveau, `health_status`,
signal…). Ce module décrit le marché tel que l'INSEE le publie ; il ne qualifie rien. Un
besoin de qualification relève d'un autre module.

---

> Historique des modifications : voir `git log`.

> Dernière mise à jour : 2026-08-19
