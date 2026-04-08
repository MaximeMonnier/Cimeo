# PATTERNS.md — Conventions d'architecture Cimeo

> Référence des patterns architecturaux à respecter sur tout nouveau code.
> Chaque section décrit la règle, le fichier modèle, la structure correcte,
> les anti-patterns existants, et les exceptions légitimes.

---

## 1. Repository Pattern

### Règle

Toute requête Eloquent comportant un `join`, un `whereHas` complexe, un tri par relation,
ou réutilisée dans plusieurs méthodes doit être dans `CompanyRepository` ou le repository
de son domaine. Les Controllers ne contiennent jamais de query builder.

### Fichier de référence

- Modèle : [`app/Repository/CompanyRepository.php`](app/Repository/CompanyRepository.php)
- Consommateur : [`app/Http/Controllers/DashboardController.php`](app/Http/Controllers/DashboardController.php)

### Structure correcte

```php
// ✅ Repository — encapsule la requête complexe
class CompanyRepository
{
    public function getTopOpportunities(int $limit = 10): Collection
    {
        return Company::query()
            ->whereHas('opportunityScore')
            ->with(['opportunityScore', 'valuation'])
            ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
            ->orderByDesc('opportunity_scores.score')
            ->limit($limit)
            ->select('companies.*')
            ->get();
    }
}

// ✅ Controller — injecte et délègue
class DashboardController extends Controller
{
    public function __construct(protected CompanyRepository $repository) {}

    public function index(): Response
    {
        $top = $this->repository->getTopOpportunities(10);
        return Inertia::render('Dashboard', ['topOpportunities' => $top]);
    }
}
```

### Anti-patterns (exemples réels)

> ✅ **P-2 session 1 (2026-04-08) :** `getPaginatedOpportunities()`, `getOpportunitiesForExport()`,
> `getOpportunitiesStats()` et le helper privé `buildOpportunityQuery()` ont été créés dans
> `CompanyRepository`. **Le Controller n'a pas encore été refactorisé** (P-2 session 2 à faire) —
> les violations ci-dessous existent toujours dans `OpportunitiesController.php`.

**`OpportunitiesController::list()` (lignes 51–96)** — query builder directement dans le controller, avec join manuel sur `opportunity_scores` et tri conditionnel. La même logique est dupliquée dans `exportCsv()` (lignes 163–233).

```php
// ❌ Toujours présent — sera supprimé en P-2 session 2
public function list(OpportunityFilterRequest $request)
{
    $query = Company::query()
        ->whereHas('opportunityScore')
        ->with(['opportunityScore', 'valuation'])
        ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
        ->orderBy('opportunity_scores.score', $sortOrder)
        ->select('companies.*');
    // ...
    return response()->json($query->paginate(20));
}
```

**`OpportunitiesController::computeStats()` (lignes 244–284)** — `DB::table('opportunity_scores')` appelé directement dans le controller. À remplacer par `$this->repository->getOpportunitiesStats()`.

### Exceptions

Requêtes simples (`Company::count()`, `Company::where('is_target', true)->count()`) sans join ni tri par relation sont acceptables dans un controller, notamment dans un bloc `Cache::remember`.

---

## 2. Service Layer

### Règle

Les Controllers font exactement trois choses : valider l'entrée, appeler un Service ou Repository,
retourner une réponse (Inertia ou JSON). Zéro logique métier, zéro appel HTTP, zéro transformation
de données non triviale dans un Controller.

### Fichier de référence

- [`app/Http/Controllers/MesDonneesController.php`](app/Http/Controllers/MesDonneesController.php)

### Structure correcte

```php
// ✅ Controller délègue à un Service injecté
class MesDonneesController extends Controller
{
    use ApiResponds;

    // Enrichissement Annuaire — délègue entièrement au Service
    public function enrichAnnuaire(
        Request $request,
        string $siren,
        AnnuaireEntreprisesService $service   // ← injection via paramètre de méthode
    ): JsonResponse {
        if (! preg_match('/^\d{9}$/', $siren)) {
            return $this->apiError('SIREN invalide.', 422);
        }
        // ... rate limiting ...
        $result = $service->enrichCompany($siren);  // ← délégation totale
        return $this->apiSuccess(['company' => $result]);
    }
}
```

### Anti-patterns (exemples réels)

**`CompanyLookupController::fetchFromAnnuaire()` (lignes 172–213)** — appel HTTP brut via le facade `Http::` directement dans le Controller, au lieu de passer par `AnnuaireEntreprisesConnector`.

```php
// ❌ À ne pas reproduire (CompanyLookupController.php, l.172)
private function fetchFromAnnuaire(string $siren): ?array
{
    $response = Http::timeout(8)
        ->get('https://recherche-entreprises.api.gouv.fr/search', [...]);
    // logique HTTP dans le Controller
}
```

Ce code devrait être dans `AnnuaireEntreprisesService` ou une méthode dédiée du connecteur.

### Exceptions

Aucune. Tout appel HTTP hors auth initiale passe par un Service → Connecteur Saloon.

---

## 3. Connecteurs Saloon

### Règle

Un connecteur par API externe. Chaque connecteur doit implémenter `resolveBaseUrl()`,
`defaultHeaders()` (si auth), et **obligatoirement** `defaultConfig()` avec `timeout`
et `connect_timeout`. Les Services appellent les connecteurs — jamais les Controllers.
La logique métier et le rate limiting restent dans le Service, pas dans le connecteur.

### Fichier de référence

- Exemple sans auth : [`app/Http/Integrations/Ban/BanConnector.php`](app/Http/Integrations/Ban/BanConnector.php)
- Exemple avec JWT : [`app/Http/Integrations/Inpi/InpiConnector.php`](app/Http/Integrations/Inpi/InpiConnector.php)

### Structure correcte

```php
// ✅ Connecteur — sans authentification (modèle BanConnector)
class BanConnector extends Connector
{
    use AcceptsJson;

    public function resolveBaseUrl(): string
    {
        return 'https://api-adresse.data.gouv.fr';
    }

    protected function defaultHeaders(): array
    {
        return [
            'Accept'     => 'application/json',
            'User-Agent' => 'M&A-Platform/1.0 (Laravel)',
        ];
    }

    // OBLIGATOIRE sur tout nouveau connecteur
    protected function defaultConfig(): array
    {
        return [
            'timeout'         => 30,
            'connect_timeout' => 10,
        ];
    }
}

// ✅ Request — un fichier par endpoint
class GetGeocodeRequest extends Request
{
    protected Method $method = Method::GET;

    public function __construct(private string $address) {}

    public function resolveEndpoint(): string
    {
        return '/search';
    }

    protected function defaultQuery(): array
    {
        return ['q' => $this->address, 'limit' => 1];
    }
}
```

**Auth JWT (pattern InpiConnector) :** `Http::` est autorisé uniquement dans `getToken()` pour
le login initial — c'est un appel d'authentification hors pipeline Saloon. Tous les appels
aux endpoints de données passent par le connecteur.

**Auth OAuth2 (pattern DilaConnector) :** même principe — `Http::` uniquement dans
`getAccessToken()`, token mis en cache 55 min (TTL réel 1h).

### Anti-patterns

```php
// ❌ defaultConfig() absent — le connecteur peut bloquer indéfiniment
class MonConnecteur extends Connector
{
    public function resolveBaseUrl(): string { return 'https://...'; }
    // Pas de defaultConfig() → timeout Guzzle par défaut (illimité)
}

// ❌ Logique métier dans le connecteur
class MonConnecteur extends Connector
{
    public function sendWithRetry(string $siren): array
    {
        // Le retry, le rate limit, la transformation → dans le Service
    }
}

// ❌ Appel depuis un Controller
class MonController extends Controller
{
    public function show(string $siren)
    {
        $connector = new AnnuaireEntreprisesConnector();
        $response  = $connector->send(new GetCompanyRequest($siren));
        // → doit passer par AnnuaireEntreprisesService
    }
}
```

### Exceptions

`Http::` est autorisé dans les méthodes `getToken()` / `getAccessToken()` des connecteurs
nécessitant une authentification préalable (INPI, DILA). C'est le seul cas.

---

## 4. Trait `ApiResponds`

### Règle

Tout retour JSON dans un Controller passe par le trait `ApiResponds`.
Jamais de `response()->json([...])` direct. Cela garantit une shape uniforme
`{ success: bool, message: string, ...data }` sur tous les endpoints.

### Fichier de référence

- Trait : [`app/Http/Controllers/Concerns/ApiResponds.php`](app/Http/Controllers/Concerns/ApiResponds.php)
- Modèle d'usage : [`app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php`](app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php)

### Structure correcte

```php
// ✅ Déclarer le trait
class AnalyseSectorielleController extends Controller
{
    use ApiResponds;

    // ✅ Succès — données dans le tableau passé à apiSuccess()
    public function secteurs(CessionAnalyseRequest $request): JsonResponse
    {
        $data = $this->repository->getSecteurs($this->extractFilters($request));
        return $this->apiSuccess(['data' => $data]);
        // Shape : { "success": true, "message": "", "data": [...] }
    }

    // ✅ Erreur — message lisible + code HTTP adapté
    public function secteurs(CessionAnalyseRequest $request): JsonResponse
    {
        if (! $request->has('year')) {
            return $this->apiError('Paramètre year requis.', 422);
            // Shape : { "success": false, "message": "...", "code": null }
        }
    }
}
```

### Anti-patterns (exemples réels à ne pas reproduire)

```php
// ❌ response()->json() direct — shape incohérente avec le reste de l'API
// OpportunitiesController.php, l.96
return response()->json($companies);   // Paginator brut Laravel

// ❌ BodaccController.php, l.14
return response()->json($dto);         // DTO brut sans wrapper success/message

// ❌ AdminController.php, l.19
return response()->json([...]);        // Tableau brut

// ❌ AnalyticsController.php, l.118 et 127
return response()->json([...]);        // Tableaux bruts
```

Ces 7 occurrences (dans 5 fichiers) produisent des shapes différentes selon l'endpoint
— c'est la source d'incohérence documentée dans l'audit.

### Exceptions

Les réponses de pages Inertia (`Inertia::render()`) n'utilisent pas le trait —
elles ne sont pas des réponses JSON.

---

## 5. Props Inertia vs fetch client-side

### Règle (ADR-001 — décidé le 2026-04-06)

Toutes les données de page arrivent via les props Inertia au chargement initial.
Les changements de filtre ou d'année déclenchent `router.visit()` avec `only: ['prop_concernée']`
et `preserveState: true` — jamais un `useEffect` + `fetch()`.

`fetch()` est interdit sans justification explicite ajoutée dans [`DECISIONS.md`](DECISIONS.md).

### Fichier de référence

- ADR : [`DECISIONS.md`](DECISIONS.md) — section ADR-001
- Modèle backend : [`app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php`](app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php) — méthode `page()` + `Inertia::lazy()`
- Modèle frontend : [`resources/js/pages/ModuleCessions/Comparaison.tsx`](resources/js/pages/ModuleCessions/Comparaison.tsx)

### Structure correcte

```php
// ✅ Backend — toutes les données passées comme props, lazy pour les données lourdes
class AnalyseSectorielleController extends Controller
{
    public function page(CessionAnalyseRequest $request): Response
    {
        $filters = $this->extractFilters($request);

        return Inertia::render('ModuleCessions/AnalyseSectorielle', [
            'secteurs'   => ['data' => $this->repository->getSecteurs($filters)],
            'mensuel'    => ['data' => $this->repository->getMensuel($filters, [])],
            'carte'      => ['data' => $this->repository->getCarte($filters)],
            'naf_codes'  => ['data' => $this->repository->getNafCodes(...)],
            'acquereurs' => ['data' => $this->repository->getAcquereurs(...)],
            'signaux'    => $this->repository->getSignaux($filters),
            'age'        => ['data' => $this->repository->getAgeDistribution($filters)],
            'filters'    => $filters,
        ]);
    }
}
```

```tsx
// ✅ Frontend — changement de filtre via router.visit(), pas de fetch
import { router } from '@inertiajs/react'

function handleYearChange(year: number) {
    router.visit(route('module-cessions.analyse-sectorielle'), {
        data: { year },
        only: ['secteurs', 'mensuel', 'carte', 'naf_codes', 'acquereurs', 'signaux', 'age', 'filters'],
        preserveState: true,
        preserveScroll: true,
    })
}
```

### Anti-patterns (exemples réels)

> ✅ **Résolu (2026-04-08) :** `Synthese.tsx` a été migré vers le pattern Inertia. Les deux blocs
> ci-dessous n'existent plus dans le fichier — conservés ici comme référence de ce qu'il ne faut
> pas reproduire.

```tsx
// ❌ Ancien anti-pattern supprimé — ne pas reproduire
useEffect(() => {
    fetch(`/api/module-cessions/analyse/carte?year=${year}`)
        .then(r => r.json())
        .then(d => setCarteData(d))
}, [year])

// ❌ Remplacé par router.visit() avec only: ['stats', 'carte', 'year']
const fetchStats = useCallback(async (year: number) => {
    const res = await fetch(`/api/module-cessions/synthese?year=${year}`)
    if (res.ok) setStats(await res.json())
}, [])
```

### Exceptions documentées (ADR-001)

| Page | Raison | Justification |
|------|--------|---------------|
| `CsvImport.tsx` | Polling progression job toutes les 2s | Pas d'équivalent Inertia pour du polling continu |
| `Guide.tsx` | Widget stats sidebar autonome | Impact négligeable, pas de state complexe |
| `EntrepriseDetails.tsx` | Données d'enrichissement chargées à la demande | Documenté dans CLAUDE.md racine — `/api/companies/{id}/enrichment` |

Tout autre usage de `fetch()` requiert un nouvel ADR dans DECISIONS.md avant implémentation.

> Dernière mise à jour : 2026-04-08
