# CLAUDE.md — `app/Http/Controllers/` : Couche HTTP

> Les controllers reçoivent la requête, délèguent au Service/Repository, retournent la réponse.
> Zéro logique métier ici.

## Structure

```
Controllers/
├── Company/           CompanyController (Inertia CRUD), CompanyEnrichmentController (JSON),
│                      CompanyLookupController (API recherche SIREN/nom)
├── Bodacc/            BodaccController    ← proxy API BODACC (debug)
├── Inpi/              InpiController      ← proxy API INPI
├── Insee/             InseeController     ← proxy API SIRENE
├── ModuleCessions/    Analyse, Comparaison, CsvImport, Entreprises, Stats, Synthese
│                      ⚠️ SyntheseController : double rôle — index() page Inertia + stats() JSON API
├── Settings/          Profile, Password, TwoFactorAuth (Fortify)
├── Concerns/          3 traits réutilisables (voir ci-dessous)
├── DashboardController.php
├── OpportunitiesController.php
├── AnalyticsController.php
├── MesDonneesController.php
└── AdminController.php
```

---

## Deux types de réponses

### 1. Page Inertia (Module Reprise + pages principales)
```php
return Inertia::render('NomDePage', ['prop' => $data]);
// Les données arrivent au composant React via les props au chargement initial.
// Pas d'appel API supplémentaire côté client (sauf /api/companies/{id}/enrichment).
```

### 2. JSON API (Module Cessions + enrichissement)
```php
// Utiliser toujours le trait ApiResponds :
use App\Http\Controllers\Concerns\ApiResponds;
return $this->apiSuccess(['data' => $rows]);
return $this->apiError('Message erreur', 404);
// Format : {success: bool, message: string, ...data}
```

**Exception — paginator brut :** `OpportunitiesController::list()` et `CompanyController::index()` retournent `response()->json($paginator)` sans passer par `ApiResponds`. C'est intentionnel : le hook `usePaginatedFetch` attend le shape natif Laravel `{ data, current_page, last_page, per_page, total }` directement à la racine. Wrapper dans `apiSuccess` casserait le hook. Même logique que `response()->stream()` pour `exportCsv()`. Voir PATTERNS.md section 4 pour la justification complète.

⚠️ **Dette** : certains controllers anciens retournent `{error: '...'}` au lieu de passer par `ApiResponds`. Ne pas reproduire ce pattern — toujours utiliser le trait.

---

## Traits `Concerns/`

| Trait | Usage | Utilisé dans |
|-------|-------|-------------|
| `ApiResponds` | `apiSuccess()` / `apiError()` — format JSON standardisé | OpportunitiesController, CompanyEnrichmentController, InseeController, ComparaisonController, StatsController, SyntheseController, MesDonneesController, ModuleCessions/* |
| `HandlesVisitorCookie` | Cookie visiteur `ma_visitor_id` (90j) pour les favoris (sans auth) | OpportunitiesController, MesDonneesController |
| `SanitizesCsvOutput` | `sanitizeCsvField()` — prévient l'injection CSV sur export | OpportunitiesController |

⚠️ **`HandlesVisitorCookie`** : système temporaire en attendant l'auth multi-utilisateurs (Phase 3). Ne pas étendre ce système — migrer vers `Auth::user()` quand Breeze sera activé.

---

## Cache

Les controllers de stats utilisent `App\Support\CacheKeys` (classe de constantes) :
```php
Cache::remember(CacheKeys::DASHBOARD_STATS, CacheKeys::TTL_SHORT, fn() => [...]);
Cache::remember(CacheKeys::ANALYTICS_INDEX, CacheKeys::TTL_SHORT, fn() => [...]);
```
Après un `scoring:calculate` ou `valuation:calculate`, invalider manuellement :
```php
Cache::forget(CacheKeys::DASHBOARD_STATS);
```

**Invalidation après enrichissement à la demande (`MesDonneesController`) :**
Après chaque enrichissement réussi (annuaire, Pappers, INPI, Infogreffe), invalider les caches top opportunités via un helper privé :
```php
private function forgetCompanyCache(): void
{
    Cache::forget(CacheKeys::DASHBOARD_TOP_OPPORTUNITIES);
    Cache::forget(CacheKeys::ANALYTICS_TOP_OPPORTUNITIES);
}
```
Appeler `$this->forgetCompanyCache()` dans chaque méthode d'enrichissement après `$success === true`.

**Accès relation dans `Cache::remember` — toujours utiliser `?->` :**
Dans une closure `Cache::remember`, un crash null n'est pas immédiatement visible. Même si `getTopOpportunities` filtre avec `whereHas`, toujours utiliser l'opérateur null-safe :
```php
// ✅ Défensif — ne crashe pas en cache si la relation manque
'score' => $company->opportunityScore?->score,
// ❌ Crash silencieux dans le cache si opportunityScore est null
'score' => $company->opportunityScore->score,
```

---

## Module Cessions — Pattern SQL dynamique

`AnalyseSectorielleController` et `SyntheseController` génèrent les `CASE WHEN` SQL via `NafService::buildFamilleSQL()` :
```php
// Dans __construct() — pattern commun aux deux controllers :
$this->familleSql     = $nafService->buildFamilleSQL('code_naf',             withDot: false); // bodacc_scan (non qualifié)
$this->familleSqlJoin = $nafService->buildFamilleSQL('bodacc_scan.code_naf', withDot: false); // bodacc_scan (qualifié, JOIN)
$this->companyFamilleSql = $nafService->buildFamilleSQL('naf_code',          withDot: true);  // companies (AnalyseSectorielle uniquement)
```
Ne jamais hardcoder les familles NAF dans un controller — toujours passer par `NafService`.

## `SyntheseController` — props Inertia + CessionsRepository + NafService

`SyntheseController::index()` passe 3 props Inertia (migration P-1, avr 2026) :
```php
return Inertia::render('ModuleCessions/Synthese', [
    'stats' => $this->computeStats($year),          // agrégations cessions/procédures/valeur
    'carte' => $this->repository->getCarte([...]),  // délégué à CessionsRepository
    'year'  => $year,
]);
```
Le controller injecte `CessionsRepository` **et** `NafService` en constructeur. `NafService` génère `$familleSql` et `$familleSqlJoin` — les constantes hardcodées ont été supprimées (avr 2026).

`ComparaisonController` injecte `NafService` en constructeur et génère `$familleSql = buildFamilleSQL('code_naf', withDot: false)` — utilisé dans `computeSecteurs()`. La constante `FAMILLE_CASE` hardcodée a été supprimée (avr 2026). Le trait `ApiResponds` a également été ajouté — tous les `response()->json()` (`stats()`, `sousTypes()`, `kpis()`, `mensuel()`, `secteurs()`) migrent vers `apiSuccess()` / `apiSuccess(['data' => ...])` selon le shape retourné.

---

## Cache — `AnalyseSectorielleController`

`page()` (la route Inertia) utilise un cache avec **clé dynamique par filtres** plutôt que `CacheKeys` :
```php
$cacheKey = 'analyse_sectorielle.' . md5(serialize($filters));
[$secteurs, $carte] = Cache::remember($cacheKey, 600, fn() => [...]);
```
- TTL : 600s (10 min) — plus court que les autres pages (3 600s) car les données changent avec l'année et les filtres
- Invalidation automatique : chaque combinaison de filtres a sa propre clé — pas besoin de `Cache::forget()` manuel
- Les endpoints JSON individuels (`secteurs()`, `carte()`, etc.) n'ont pas de cache propre — ils bénéficient du cache de `page()` si la page Inertia est appelée en premier

⚠️ **Ne pas appliquer le pattern `CacheKeys` ici** — la clé dynamique est intentionnelle.

---

## Dettes connues à ne pas reproduire

⚠️ **`CompanyEnrichmentController::show()`** : vérifie l'authentification (`abort_unless(auth()->check(), 403)`) mais pas l'**autorisation par ressource** — tout utilisateur connecté peut lire l'enrichissement de n'importe quelle entreprise. À corriger lors de la migration multi-users (ADR-002).

---

## `OpportunitiesController` — P-2 terminé (2026-04-08)

`OpportunitiesController` est désormais un controller conforme : zéro query builder, zéro `applyFilters()`. Toute la logique de filtrage et de tri des opportunités est dans `CompanyRepository` (`buildOpportunityQuery`, `getPaginatedOpportunities`, `getOpportunitiesForExport`, `getOpportunitiesStats`). Voir PATTERNS.md section 1 pour le détail du refactoring.

---

## `CompanyLookupController` — P-4 terminé (2026-04-08)

`CompanyLookupController` n'utilise plus `Http::` directement. La méthode privée `fetchFromAnnuaire()` délègue désormais à `AnnuaireEntreprisesService::getFirstResultBySiren()`, qui passe par `AnnuaireEntreprisesConnector` + `GetCompanyRequest`.

Le controller injecte le service via le constructeur :
```php
public function __construct(protected AnnuaireEntreprisesService $annuaireService) {}
```

`fetchFromAnnuaire()` se limite au formatage du résultat — zéro HTTP. Voir PATTERNS.md section 2 pour le détail.

---

## Ce que Claude NE doit PAS faire ici

- Écrire des requêtes Eloquent complexes dans un controller — les déplacer dans `CompanyRepository`
- Utiliser `response()->json(['error' => '...'])` — utiliser `ApiResponds::apiError()`
- Accéder à `$company->opportunity_score` comme colonne — c'est une relation (`opportunityScore`)
- Oublier `with(['opportunityScore', 'valuation'])` sur les requêtes Company (N+1)
- Créer un nouveau controller ModuleCessions sans l'enregistrer dans `routes/module_cessions.php`
- Passer `$search` brut dans un LIKE sans escaper les wildcards SQL — toujours : `str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search)`
- Accéder à `$company->opportunityScore->score` sans `?->` dans une closure `Cache::remember`

---

> Dernière mise à jour : 2026-04-08 — Codebase review : `SyntheseController` migré vers `NafService::buildFamilleSQL()` ; `ApiResponds` sur tous les controllers JSON. Codebase review (session 2) : cache invalidation après enrichissement (`forgetCompanyCache`), LIKE escaping dans `CompanyController`, `?->` obligatoire dans `Cache::remember`, dette `search non trimmé` résolue. Codebase review (session 3) : `ComparaisonController::FAMILLE_CASE` migré vers `NafService::buildFamilleSQL()` ; `enrichInpi` `forgetCompanyCache()` conditionné aux données reçues ; `ApiResponds` ajouté sur `ComparaisonController` (tous les endpoints JSON migrés).
