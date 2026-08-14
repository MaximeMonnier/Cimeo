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
type CartePeriod            = 'all' | '7' | '30' | '90' | '365'                // tranche de fraîcheur (segmented control)
interface CarteFreshnessCounts  // { count, count_7d, count_30d, count_90d, count_365d } — compteurs par tranche pré-calculés backend
interface CarteDeptFamillePoint // extends CarteFreshnessCounts + { department, famille } — couche opportunités/vendeurs
interface CarteAnnoncePoint     // extends CarteFreshnessCounts + { department, jal, greffe, transentreprise } — couche annonces
interface CarteListingItem      // ligne d'une annonce officielle (source JAL/Greffe/Transentreprise, lien externe)
interface CompanyMapItem        // point géocodé d'une entreprise (markers zoom ≥ 8 Reprises/Vendeurs) — réponse des endpoints /api/analytics/companies-map + /api/module-vendeur/companies-map. +`postal_code` (août 2026) : repli de localisation quand `city` est absente
type CarteSortColumn          = 'name' | 'location' | 'sector' | 'staff' | 'value' | 'signals' | 'date' | 'score'  // miroir de CarteController::SORTABLE (table PAR COUCHE : une clé n'est pas triable partout)
interface CarteTableRow         // ligne du tableau (vue Tableau) pour la couche active — + champs d'enrichissement optionnels : valuation/effectifs/health_status/signals/age/price/motif, sector/naf_code, revenue/fiscal_year (CA, non triable), legal_form, signal_types, dirigeant(_role), en_dissolution, has_listing, ca_min/ca_max, listing_url, et `date` = date de référence DE LA COUCHE (procédure / dernier signal / publication)
interface CarteTableData        // payload `tableData` (Inertia::optional) — `tabs` (catégories incluses : une seule → colonnes propres à la couche, plusieurs → liste FUSIONNÉE, chaque ligne portant son `layer`) + lignes + `sort`/`dir` (tri appliqué ; `null` = défaut de la couche) + `depth_capped` (pagination bornée en fusion)
interface CartePageProps        // props Inertia de Carte.tsx (layers, familles, tableData?)
```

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

---

## Ce que Claude NE doit PAS faire ici

- Créer un fichier `types/cessions.ts` séparé — tout dans `index.ts` ou local au composant
- Supprimer `ziggy.d.ts` — ce fichier est indispensable pour typer le global `route()` de Ziggy
- Mettre les déclarations globales Ziggy dans `vite-env.d.ts` — utiliser `ziggy.d.ts` dédié
- Définir `HealthStatus` ou `ScoreLevel` ailleurs — importer depuis `@/types`
- Redéfinir inline `Array<{ department: string; count: number; ... }>` dans `GeographicMap.tsx` ou `TimelineChart.tsx` — utiliser les types partagés



```typescript
```

« 20 à 49 salariés ». Ne jamais l'afficher tel quel ni le caster — utiliser `effectif_label`,
calculé côté serveur par `App\Support\TrancheEffectif`. `effectif_approx` existe pour le tri
et le filtrage, pas pour l'affichage.

signal…). Ce module décrit le marché tel que l'INSEE le publie ; il ne qualifie rien. Un
besoin de qualification relève d'un autre module.

---

> Dernière mise à jour : 2026-08-14 (v4) — **Âge du dirigeant**.
> `CarteTableRow.age` n'est plus propre aux vendeurs : il est désormais renseigné sur les **reprises**
> aussi (dérivé de `company_officers.birth_date` par `CarteController::attachDirigeants()`, couverture
> **89 %**), là où il vient de `vendeur_potentiels.age_dirigeant` pour les vendeurs (figé au rebuild
> nocturne). Quasi toujours `null` sur les annonces (3 lignes sur 501). `dirigeant`/`dirigeant_role`
> suivent la même règle. Commentaire du champ mis à jour — aucun changement de type.
>
> 2026-08-14 (v3) — **Fraîcheur par couche**. `CartePageProps` gagne
> **`freshness?: Record<CarteLayer, string | null>`** — date (`YYYY-MM-DD`) de la donnée la plus récente
> de chaque couche, ou `null` si la couche est vide. Affichée sous le filtre « Fraîcheur » : les trois
> couches n'avancent pas au même rythme (annonces scrapées quotidiennement, reprises tributaires du scan
> BODACC, vendeurs reconstruits chaque nuit), donc « 7 derniers jours » peut légitimement ne rien
> renvoyer sur l'une d'elles — sans cette date, l'écran se lit comme un bug.
>
> 2026-08-14 (v2) — **Compteurs par catégorie**. `CarteTableData` gagne
> **`counts?: Record<CarteLayer, number>`** — nombre de résultats de CHAQUE catégorie pour les filtres
> courants, y compris les décochées (affiché sur les cases à cocher). Présent uniquement quand la requête
> porte `counts=1` (vue Tableau ; le drill-down de la carte s'en passe). ⚠️ À ne pas confondre avec les
> compteurs des chips en vue carte : ceux-là ne comptent que les entités localisables et ignorent la
> recherche texte et les codes NAF.
>
> 2026-08-14 — **Tableau fusionné (carte d'accueil)**. `CarteTableData.tab:
> CarteLayer` devient **`tabs: CarteLayer[]`** (catégories incluses ; une seule → vue détaillée, plusieurs
> → liste fusionnée) et gagne **`depth_capped?: boolean`** (pagination bornée par le budget de lignes
> `CarteController::MERGE_MAX_ROWS`). `CarteTableRow` gagne **`layer?: CarteLayer`** — la catégorie de la
> ligne, renseignée uniquement en fusion (colonne « Type », et clé du rendu contextuel des badges).
> ⚠️ Changement **breaking** côté front : tout code comparant `tableData.tab` à une couche doit passer par
> `tabs`.
>
> 2026-08-13 (v2) — **Colonnes propres à chaque couche (carte d'accueil)**.
> `CarteSortColumn` passe de 4 à **8 valeurs** (`+ 'sector' | 'staff' | 'signals' | 'date'`) — miroir de
> `CarteController::SORTABLE`, qui est désormais une table **par couche** (une même clé n'est pas triable
> partout : `value` ne l'est pas sur les vendeurs, `score` pas sur les annonces). `CarteTableRow` gagne
> 13 champs optionnels : `sector`/`naf_code`, `revenue`/`fiscal_year` (CA du dernier exercice déposé —
> **non triable**, attaché par page côté back), `legal_form`, `signal_types`, `dirigeant`/`dirigeant_role`,
> `en_dissolution`, `has_listing`, `ca_min`/`ca_max`, `listing_url`. ⚠️ `date` n'est plus propre aux
> annonces : c'est la **date de référence de la couche** (procédure / dernier signal / publication),
> alignée sur ce que filtre le sélecteur « Fraîcheur ».
>
> 2026-08-13 — **Tri du tableau de la carte d'accueil**. Nouveau type
> `CarteSortColumn = 'name' | 'location' | 'value' | 'score'` (miroir de `CarteController::SORTABLE` —
> garder les deux alignés). `CarteTableData` : +`sort: CarteSortColumn | null` et +`dir: 'asc' | 'desc'`
> (tri effectivement appliqué ; `null` = tri par défaut de la couche). `CompanyMapItem` : +`postal_code`
> (repli de localisation des markers quand `city` est absente — le champ était déjà renvoyé par
> `/api/analytics/companies-map` mais absent du type, et pas renvoyé du tout côté Module Vendeur).
>
> 2026-06-08 — **Carte : markers individuels Reprises/Vendeurs (zoom ≥ 8)**. Nouveau type partagé `CompanyMapItem` (`siren, name, city, health_status, effectifs, score, level, latitude, longitude`) — réponse des endpoints `/api/analytics/companies-map` (`getCompaniesMap`) + `/api/module-vendeur/companies-map` (`getVendeurCompaniesMap`), consommé par `HomeMap` (markers groupés au zoom ≥ 8) via `companyToRow()` → `CarteTableRow`/`LocatedCard`. ⚠️ `GeographicMap.tsx` garde encore son type local `CompanyMapData` (entorse préexistante — pourra adopter `CompanyMapItem` en cleanup futur).
>
> 2026-06-07 — **Carte : markers d'annonces + plan de cession**. `CarteListingItem` **réactivé et étendu** (+`prix_demande`/`motif_cession`/`date_publication`/`lat`/`lng`) et **re-câblé** via la prop `annoncesItems?` de `CartePageProps` (markers individuels au zoom ≥ 8 — annule la note du 2026-06-02 « plus câblé »). `CartePageProps` : +`planCessionByDept?` (`Record<string, number>`). `CarteTableRow` : +`has_plan_cession?`. `Company` : +`has_plan_cession?` (plan de cession judiciaire ouvert — badge fiche/liste/carte). Backend : `CarteController`/`CompanyController`/`OpportunitiesController` + `VendeurRepository::getPlanCessionSirens/ByDept`.
>
> 2026-06-06 — **Filtre de fraîcheur carte d'accueil**. Nouvelle interface `CarteFreshnessCounts` (`count` + `count_7d/30d/90d/365d`, compteurs par tranche pré-calculés backend) ; `CarteDeptFamillePoint` et `CarteAnnoncePoint` l'**étendent** désormais (au lieu de redéclarer `count`). Nouveau type `CartePeriod = 'all'|'7'|'30'|'90'|'365'` (segmented control « Fraîcheur » de `Carte.tsx`). Alimentés par les 3 agrégations carte (`AnalyticsRepository::getCarteOpportunites` / `VendeurRepository::getVendeursByDeptFamille` / `getCarteAnnonces`).
>
> 2026-06-05 (v2) — `CarteTableRow` étendu de 8 champs d'enrichissement optionnels : `valuation?`/`effectifs?`/`health_status?` (`HealthStatus`) — reprises ; `signals?`/`age?` — vendeurs ; `price?`/`date?`/`motif?` — annonces. Alimentés par `CarteController` (données déjà chargées, 0 requête en plus). Rendus par `Carte.tsx` (colonne Valorisation/Prix + sous-titre) et `HomeMap` (`DrillRow`/`LocatedCard`).
>
> 2026-06-05 — `CarteTableRow` étendu avec `lat?`/`lng?` (coordonnées géocodées → clic « localiser » sur la carte) et `dept?` (code département → fallback préfecture quand non géocodé). Alimentés par `CarteController::attachCoords()` + le champ `dept` des lignes. Utilisés par `HomeMap` (drill-down : `localizeRow` + `LocatedCard`).
>
> 2026-06-02 — 7 types Carte d'accueil ajoutés à `index.ts` (`CarteLayer`, `CarteDeptFamillePoint`, `CarteAnnoncePoint`, `CarteListingItem`, `CarteTableRow`, `CarteTableData`, `CartePageProps`), partagés entre `Carte.tsx` (route `/`) et `components/carte/HomeMap.tsx`. Correspondance backend `CarteController` ajoutée au tableau (`layers`/`familles`/`tableData?` ; `tableData` = `Inertia::optional`). ⚠️ La prop `annoncesItems` (+ le type `CarteListingItem` associé) a été retirée en review PR (inutilisée par la page v1) — `CarteListingItem` reste défini mais n'est plus câblé.
>
> 2026-05-26 — `ziggy.d.ts` ajouté (déclaration globale `route()` Ziggy — corrige `Cannot find name 'route'` sur tsc --noEmit dans PresseMA.tsx, Comparaison.tsx, Analytics.tsx). Section "Fichiers du dossier" ajoutée. Règle `vite-env.d.ts` corrigée (n'est pas auto-générée par Vite).
>
> 2026-04-17 — Ajout des types partagés Analytics (`AnalyticsStats`, `GeographicDataPoint`, `TimelineDataPoint`) et Dashboard (`DashboardStats`, `DashboardOpportunity`) suite à la revue des pages Module Opportunités.
---

> Historique des modifications : voir `git log`.
