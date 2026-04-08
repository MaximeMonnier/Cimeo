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
| `ApiResponds` | `apiSuccess()` / `apiError()` — format JSON standardisé | OpportunitiesController, ModuleCessions/* |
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

---

## Module Cessions — Pattern SQL dynamique

`AnalyseSectorielleController` génère les `CASE WHEN` SQL via `NafService::buildFamilleSQL()` :
```php
// Dans __construct() :
$this->familleSql        = $nafService->buildFamilleSQL('code_naf',  withDot: false); // bodacc_scan
$this->companyFamilleSql = $nafService->buildFamilleSQL('naf_code',  withDot: true);  // companies
```
Ne jamais hardcoder les familles NAF dans un controller — toujours passer par `NafService`.

## `SyntheseController` — props Inertia + CessionsRepository

`SyntheseController::index()` passe désormais 3 props Inertia (migration P-1, avr 2026) :
```php
return Inertia::render('ModuleCessions/Synthese', [
    'stats' => $this->computeStats($year),          // agrégations cessions/procédures/valeur
    'carte' => $this->repository->getCarte([...]),  // délégué à CessionsRepository
    'year'  => $year,
]);
```
Le controller injecte `CessionsRepository` en constructeur pour accéder à `getCarte()`.

⚠️ **Dette** : `SyntheseController` contient deux constantes `FAMILLE_SQL` et `FAMILLE_SQL_JOIN` hardcodées, qui dupliquent la logique de `NafService::buildFamilleSQL()` utilisée dans `AnalyseSectorielleController`. Toute modification des familles NAF dans `config/naf.php` doit aussi être répercutée manuellement dans `SyntheseController`.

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

⚠️ **`CompanyEnrichmentController::show()`** : aucune vérification d'autorisation — n'importe quelle session peut lire les détails d'enrichissement d'une entreprise (audit sécurité, non corrigé).

⚠️ **`CompanyController::index()`** : le paramètre `search` n'est pas `trim()`é avant le LIKE — peut produire des résultats incohérents avec des espaces parasites.

⚠️ **Taille des filtres array non bornée** (`sectors[]`, `departments[]`) dans les filtres — risque DoS.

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

---

> Dernière mise à jour : 2026-04-08 — P-4 terminé : `CompanyLookupController` injecte `AnnuaireEntreprisesService` via constructeur, `Http::` supprimé, appel HTTP délégué au connecteur Saloon.
