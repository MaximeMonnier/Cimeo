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

### Anti-pattern

> ✅ Corrigé (P-2, 2026-04-08) : `OpportunitiesController` ne contient plus aucun query builder.
> Tout (`buildOpportunityQuery`, `getPaginatedOpportunities`, `getOpportunitiesForExport`,
> `getOpportunitiesStats`) vit dans `CompanyRepository` ; le controller injecte et délègue.

À ne PAS reproduire : un `Company::query()->join('opportunity_scores'…)->orderBy('…score', …)`
suivi de ~80 lignes de filtres inline dans le controller (et dupliqué dans `exportCsv()`).
Toute requête à `join` / tri par relation → repository.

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

### Anti-pattern

> ✅ Corrigé (P-4, 2026-04-08) : `CompanyLookupController::fetchFromAnnuaire()` n'appelle plus
> `Http::` en direct — il délègue à `AnnuaireEntreprisesService::getFirstResultBySiren()`
> (connecteur Saloon `GetCompanyRequest`).

À ne PAS reproduire : un `Http::timeout()->get('https://recherche-entreprises.api.gouv.fr/search', …)`
brut dans le controller. Tout appel HTTP (hors auth initiale) → Service → Connecteur Saloon.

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

> ✅ **P-3 terminé (2026-04-08) :** les 5 violations ci-dessous sont corrigées.
> Conservées comme référence de ce qu'il ne faut pas reproduire.

```php
// ❌ Ancien — BodaccController.php
return response()->json($dto);         // DTO brut sans wrapper success/message
// ✅ Remplacé par
return $this->apiSuccess(['data' => $dto]);

// ❌ Ancien — AdminController.php
return response()->json($service->getStatus());  // tableau brut
// ✅ Remplacé par (transparent : apiSuccess spread à la racine, frontend lit d.services etc.)
return $this->apiSuccess($service->getStatus());

// ❌ Ancien — AnalyticsController.php
return response()->json($companies);   // tableau brut
// ✅ Remplacé par (GeographicMap.tsx mis à jour : setCompanies(json.data ?? []))
return $this->apiSuccess(['data' => $companies]);

// ❌ Ancien — CompanyController.php (showApi / sync)
return response()->json($company);
return response()->json(['message' => 'Synchronisation lancée']);
// ✅ Remplacés par
return $this->apiSuccess(['company' => $company]);
return $this->apiSuccess([], 'Synchronisation lancée');
```

### Exceptions

Les réponses de pages Inertia (`Inertia::render()`) n'utilisent pas le trait —
elles ne sont pas des réponses JSON.

Les exports CSV passent par le trait **`Concerns\StreamsCsv`** (`streamCsv()`), qui porte
l'enveloppe commune : nom horodaté, en-têtes HTTP, BOM UTF-8, séparateur `;`, assainissement des
champs texte. Ne pas réécrire un `response()->stream()` + `fputcsv` à la main — les ~25 lignes
avaient déjà été recopiées dans 3 contrôleurs, et l'une des copies avait perdu l'assainissement.

`OpportunitiesController::list()` et `CompanyController::index()` retournent
`response()->json($paginator)` (paginator brut) — exception intentionnelle : le hook frontend
`usePaginatedFetch` attend le shape natif Laravel `{ data, current_page, last_page, per_page, total }`
directement à la racine. Wrapper dans `apiSuccess` casserait le contrat du hook.
Même logique que `response()->stream()` pour `exportCsv()`.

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
| `ExportCsvButton.tsx` | Téléchargement d'un fichier, avec erreur serveur à restituer | La réponse est un CSV, pas une page — Inertia attendrait une réponse qu'il ne recevra jamais. `fetch` plutôt qu'une navigation `window.location.href` parce qu'un export peut être **refusé** (plafond de lignes) : la navigation afficherait une page d'erreur brute, le `fetch` permet d'inspecter le type de réponse et d'afficher un toast |
| `GeographicMap.tsx` / `HomeMap.tsx` | Markers individuels au zoom ≥ 8 (`/api/analytics/companies-map`, `/api/module-vendeur/companies-map`) | Donnée dépendante du viewport (recalculée au déplacement/zoom) — non transposable en prop Inertia. `HomeMap` filtre par cadre visible (bounds → `MapBounds`, `whereBetween` lat/lng, plafond 1000, non caché) ; `GeographicMap` filtre par département (cache 1h, plafond 300). Debounce 400 ms, lazy zoom ≥ 8 |

Tout autre usage de `fetch()` requiert un nouvel ADR dans DECISIONS.md avant implémentation.

---

## 6. Optimisation des Requêtes SQL — Agrégation en une passe

### Règle

Tout Service ou Repository qui doit calculer **plusieurs comptages sur la même table** (ou plusieurs tables en une seule réponse) doit le faire en **une seule requête SQL** par domaine, pas en N requêtes séquentielles.

L'agrégation conditionnelle (`SUM(condition)`) et les `LEFT JOIN` avec sous-requêtes `DISTINCT` sont les deux outils principaux. Les comptages sur tables différentes se consolident avec `UNION ALL`.

Les résultats de ces requêtes lourdes doivent **toujours** être mis en cache (`Cache::remember`).

**Pourquoi c'est critique :** chaque requête SQL séquentielle ajoute une latence réseau + temps d'exécution. 30 requêtes séquentielles à 500 ms chacune = 15 s de chargement. Une seule requête bien construite sur le même périmètre = 1-2 s.

### Fichier de référence

- [`app/Services/AdminStatusService.php`](app/Services/AdminStatusService.php) — `fetchCompaniesAggregates()`, `fetchBodaccScanAggregates()`, `fetchTableCounts()`

### Technique 1 — Agrégation conditionnelle (même table, conditions multiples)

Remplace N `SELECT COUNT(*) FROM t WHERE condition_x` par une seule passe.

```php
// ❌ Anti-pattern — 5 requêtes séquentielles sur la même table
$total    = DB::table('companies')->whereNull('deleted_at')->count();
$targets  = DB::table('companies')->whereNull('deleted_at')->where('is_target', true)->count();
$withAddr = DB::table('companies')->whereNull('deleted_at')->whereNotNull('address')->count();
$withInpi = DB::table('companies')->whereNull('deleted_at')->whereNotNull('inpi_enriched_at')->count();
// ...

// ✅ Pattern — une seule passe, MySQL lit la table une fois
$row = DB::selectOne("
    SELECT
        SUM(deleted_at IS NULL)                                          AS active,
        SUM(deleted_at IS NULL AND is_target = 1)                        AS targets,
        SUM(deleted_at IS NULL AND address IS NOT NULL AND address != '') AS with_address,
        SUM(deleted_at IS NULL AND inpi_enriched_at IS NOT NULL)         AS with_inpi
    FROM companies
");
$total   = (int) $row->active;
$targets = (int) $row->targets;
```

> En MySQL, `SUM(boolean_expression)` est équivalent à `SUM(CASE WHEN ... THEN 1 ELSE 0 END)` — plus concis.

### Technique 2 — LEFT JOIN avec DISTINCT pour les tests d'existence (relations)

Remplace les `whereExists` corrélés (un sous-SELECT par ligne) par un JOIN fait une seule fois.

```php
// ❌ Anti-pattern — whereExists corrélé = sous-SELECT par ligne de companies
$withLegi = DB::table('companies')
    ->whereNull('deleted_at')->where('is_target', true)
    ->whereExists(fn ($q) => $q->from('difficulty_reasons')
        ->whereColumn('difficulty_reasons.company_id', 'companies.id')
        ->whereNull('difficulty_reasons.deleted_at'))
    ->count();

// ✅ Pattern — JOIN fait une fois, SUM conditionnel sur le résultat
$row = DB::selectOne("
    SELECT
        SUM(c.deleted_at IS NULL AND c.is_target = 1 AND dr.company_id IS NOT NULL) AS with_legifrance,
        SUM(c.deleted_at IS NULL AND c.is_target = 1 AND pt.company_id IS NOT NULL) AS with_timeline,
        SUM(c.deleted_at IS NULL AND c.is_target = 1 AND fd.company_id IS NOT NULL) AS with_pappers
    FROM companies c
    LEFT JOIN (SELECT DISTINCT company_id FROM difficulty_reasons WHERE deleted_at IS NULL) dr ON dr.company_id = c.id
    LEFT JOIN (SELECT DISTINCT company_id FROM procedure_timeline  WHERE deleted_at IS NULL) pt ON pt.company_id = c.id
    LEFT JOIN (SELECT DISTINCT company_id FROM financial_data)                              fd ON fd.company_id = c.id
");
```

> Le `SELECT DISTINCT company_id` dans chaque sous-requête garantit qu'une entreprise n'apparaît qu'une seule fois dans le JOIN — condition indispensable pour que les `SUM` soient exacts.

### Technique 3 — UNION ALL pour comptages multi-tables

Remplace N `COUNT(*)` sur des tables différentes par un seul aller-retour MySQL.

```php
// ❌ Anti-pattern — 8 requêtes séquentielles sur 8 tables différentes
$bodaccCount      = DB::table('bodacc_scan')->count();
$scoresCount      = DB::table('opportunity_scores')->count();
$valuationsCount  = DB::table('company_valuations')->count();
// ...

// ✅ Pattern — un seul UNION ALL
$rows = DB::select("
    SELECT 'bodacc_scan'       AS tbl, COUNT(*) AS cnt FROM bodacc_scan
    UNION ALL SELECT 'opportunity_scores', COUNT(*) FROM opportunity_scores
    UNION ALL SELECT 'company_valuations',  COUNT(*) FROM company_valuations
    UNION ALL SELECT 'enrichment_logs',     COUNT(*) FROM enrichment_logs
    UNION ALL SELECT 'enrichment_errors',   COUNT(*) FROM enrichment_logs WHERE status = 'error'
");
$counts = collect($rows)->pluck('cnt', 'tbl')->map(fn ($v) => (int) $v)->all();

$bodaccCount     = $counts['bodacc_scan'] ?? 0;
$scoresCount     = $counts['opportunity_scores'] ?? 0;
```

### Technique 4 — Agrégation DISTINCT conditionnelle (COUNT DISTINCT par condition)

Pour les tables avec des doublons à dédupliquer selon une condition :

```php
// ❌ Anti-pattern — 4 COUNT(DISTINCT) séparés sur la même grande table
$totalSirens    = DB::table('bodacc_scan')->distinct()->count('siren');
$enrichedSirene = DB::table('bodacc_scan')->whereNotNull('enriched_at')->distinct()->count('siren');
$enrichedInpi   = DB::table('bodacc_scan')->whereNotNull('inpi_enriched_at')->distinct()->count('siren');

// ✅ Pattern — une seule passe sur la table
$row = DB::selectOne("
    SELECT
        COUNT(DISTINCT siren)                                             AS total_sirens,
        COUNT(DISTINCT IF(enriched_at      IS NOT NULL, siren, NULL))    AS enriched_sirene,
        COUNT(DISTINCT IF(inpi_enriched_at IS NOT NULL, siren, NULL))    AS enriched_inpi,
        COUNT(DISTINCT IF(capital_social   IS NOT NULL, siren, NULL))    AS with_capital
    FROM bodacc_scan
");
```

> `COUNT(DISTINCT IF(condition, siren, NULL))` : MySQL ignore les `NULL` dans `COUNT DISTINCT` — le `IF` retourne `NULL` quand la condition est fausse, ce qui exclut la ligne du comptage.

### Règle de cache — obligatoire après agrégation lourde

Toute agrégation coûteuse doit être mise en cache. Utiliser `CacheKeys` pour la clé.

```php
// ✅ Cache obligatoire — les agrégats lourds ne tournent pas à chaque requête
[$companies, $bodacc, $tableCounts] = Cache::remember(CacheKeys::ADMIN_STATUS_AGGREGATES, 300, fn () => [
    $this->fetchCompaniesAggregates(),   // 1 requête JOIN — remplace 9 COUNT séparés
    $this->fetchBodaccScanAggregates(),  // 1 requête agrégation — remplace 6 COUNT séparés
    $this->fetchTableCounts(),           // 1 UNION ALL — remplace 8 COUNT séparés
]);
```

### Technique 5 — Index COUVRANT obligatoire pour `COUNT(DISTINCT col_b) WHERE col_a …`

Réduire le nombre de requêtes (techniques 1–4) ne suffit pas si une requête reste intrinsèquement lente.
`COUNT(DISTINCT siren) WHERE col IS NOT NULL` sur une grosse table exige un index **couvrant** `(col, siren)` :
sinon MySQL filtre via l'index de `col` mais doit faire un **lookup PK aléatoire** vers la ligne pour lire
`siren` à chaque ligne matchée — catastrophique sur des centaines de milliers de lignes.

```sql
-- ❌ index sur (capital_social) seul → lookup PK par ligne → 263 s sur 750k lignes matchées
SELECT COUNT(DISTINCT siren) FROM bodacc_scan WHERE capital_social IS NOT NULL;

-- ✅ index couvrant (capital_social, siren) → scan index-only (EXPLAIN : "Using index") → 2,1 s
ALTER TABLE bodacc_scan ADD INDEX bodacc_scan_capital_siren_idx (capital_social, siren);
```

> Toujours `EXPLAIN` : viser `Using index` (index-only). Le composite `(col, x)` rend l'index mono-colonne
> `(col)` redondant (préfixe gauche) → le supprimer pour ne pas alourdir les écritures. Cf. `OPTIMISATION.md` §6.

### Technique 6 — Une expression de TÊTE dans `ORDER BY` annule tout index sur la colonne triée

Pendant négatif de la Technique 5. Le projet pousse systématiquement les valeurs inexploitables
(NULL, vide, `[ND]`, `[NON-DIFFUSIBLE]`) **en fin de tri, dans les deux sens** — sinon un tri
ascendant sur un nom ouvre sur une page de « — ». Cette garde s'écrit comme une expression placée
**en premier** dans le `ORDER BY` : MySQL doit alors la calculer pour chaque ligne, donc **aucun
index sur la colonne triée ne peut être utilisé**, même un index couvrant.

```sql
-- Garde « valeurs manquantes en fin » — comportement voulu, mais NON indexable
SELECT * FROM vendeur_potentiels
ORDER BY (raison_sociale IS NULL OR raison_sociale = '' OR raison_sociale LIKE '[%') ASC,
         raison_sociale DESC, siren
LIMIT 15;
-- EXPLAIN : key=NULL, rows=150927, Extra=Using filesort  ← l'index (raison_sociale, siren) est ignoré
```

**Conséquence pratique : ne pas ajouter d'index « pour accélérer ce tri » — il ne servira jamais.**
Vérifié à l'exécution (août 2026) : index `(raison_sociale, siren)` créé sur `vendeur_potentiels`
→ `EXPLAIN` toujours `key=NULL`, gain nul → index supprimé.

Les trois arbitrages possibles, dans l'ordre de préférence :

| Situation | Décision |
|-----------|----------|
| Le tri est déclenché par une **action explicite** (clic sur un en-tête) et le filesort tient la cible | **Garder la garde**, accepter le filesort. Mesuré : ~250–310 ms sur 152 555 lignes |
| Le tri est le tri **par défaut** d'une page (subi à chaque chargement) | Supprimer la garde et trier sur la colonne nue pour retrouver l'index — ou précalculer un booléen `is_sortable` **stocké et indexé**, placé en tête |
| Le volume rend le filesort inacceptable | Colonne dérivée précalculée au rebuild + index composite `(flag, colonne)` |

⚠️ Toujours `EXPLAIN` **avant** d'ajouter un index destiné à un `ORDER BY` : viser `Using index` /
`Using index condition`. Un `Using filesort` avec `key=NULL` signifie que l'index proposé est mort-né.

### Technique 7 — Le tie-break doit suivre le SENS du tri principal

Corollaire de la Technique 6, et bien plus discret : un index composite `(a, b)` est ascendant
sur ses **deux** colonnes. MySQL sait le parcourir à l'envers (`Backward index scan`), mais
seulement si **tous** les sens concordent. Un tie-break de sens opposé le rend inutilisable —
et rien dans le code ne le laisse deviner.

```sql
-- ❌ tie-break ASC sur un tri DESC → l'index (date_creation, siren) est ignoré
SELECT … FROM sirene_entreprises ORDER BY date_creation DESC, siren ASC LIMIT 25;
-- EXPLAIN : type=ALL, key=NULL, rows=86836, Extra=Using filesort

-- ✅ les deux sens concordent → parcours arrière de l'index
SELECT … FROM sirene_entreprises ORDER BY date_creation DESC, siren DESC LIMIT 25;
-- EXPLAIN : type=index, key=sirene_ent_creation_siren_idx, rows=25, Extra=Backward index scan
```

**Règle pratique :** écrire `orderBy($colonne, $dir)->orderBy($cleUnique, $dir)` — le tie-break
prend la direction du tri principal. Il ne sert qu'à rendre l'ordre déterministe entre ex-aequo,
sa direction propre n'a aucune signification métier, autant qu'elle serve l'index.

⚠️ Ce piège est d'autant plus coûteux qu'il frappe le tri **par défaut**, celui que personne ne
teste parce qu'il « marche ». Vérifié sur `sirene_entreprises` (4,3 M de lignes) : **86 836 lignes
parcourues contre 25** après correction. À 88 000 lignes cela se voyait à peine (104 ms) ; à
l'échelle de la table complète, c'était plusieurs secondes à chaque affichage de page.

ℹ️ MySQL 8 sait aussi créer des index **descendants** (`INDEX (a DESC, b ASC)`) — utile si les
deux sens sont réellement imposés par le métier. À réserver au cas où le tie-break ne peut pas
suivre : un index descendant ne sert qu'un seul sens de tri, là où l'alignement des directions
en sert deux avec un seul index.

### Technique 8 — Départager sur la CLÉ PRIMAIRE, pas sur une autre colonne unique

Le tie-break sert uniquement à rendre l'ordre déterministe entre ex-aequo : sa colonne n'a aucune
signification métier. Ce choix, en apparence anodin, décide pourtant si les index de la table
servent à quelque chose.

InnoDB **glisse la clé primaire dans chaque index secondaire**. Un `ORDER BY col, id` est donc
satisfait par le simple index `(col)`. Un `ORDER BY col, autre_colonne_unique` ne l'est pas :
cette colonne n'est pas dans l'index, MySQL abandonne et trie toute la table à la main.

```sql
-- ❌ tie-break sur `siren` (clé UNIQUE, mais pas la clé primaire)
SELECT … FROM sirene_entreprises ORDER BY effectif_approx DESC, siren DESC LIMIT 25;
-- EXPLAIN : type=ALL, key=NULL, rows=4270244, Using filesort  → 2 793 ms

-- ✅ tie-break sur `id` (la clé primaire)
SELECT … FROM sirene_entreprises ORDER BY effectif_approx DESC, id DESC LIMIT 25;
-- EXPLAIN : type=index, key=sirene_ent_effectif_idx, rows=25, Backward index scan → 1 ms
```

**Règle pratique :** `orderBy($colonne, $dir)->orderBy('id', $dir)`. L'index reste utile sans
avoir à l'élargir — et un index `(col)` suffit là où un `(col, siren)` aurait été nécessaire.

⚠️ Corollaire : sur une table dont la clé primaire est composite ou métier, cette technique ne
s'applique pas telle quelle — vérifier ce qu'InnoDB ajoute réellement à l'index.

⚠️ Mesuré sur la page « Entreprises actives » (4,3 M de lignes) : quatre tris passaient de
**4,5–6,2 s à 1–2 ms** en combinant cette technique avec le retrait des gardes inutiles
(Technique 6) et les index correspondants. Voir `OPTIMISATION.md` §22.

### Exceptions

Les `COUNT(*)` simples sans `WHERE` sur des petites tables (< 10 000 lignes) sont acceptables en dehors du cache — MySQL les résout en O(1) via les statistiques InnoDB. La règle s'applique dès qu'il y a un `WHERE`, un `JOIN`, ou plus de 3 comptages sur la même table.

> Dernière mise à jour : 2026-08-13 — **Technique 6 ajoutée** : une expression de TÊTE dans `ORDER BY`
> (garde « valeurs manquantes en fin » : `(col IS NULL OR col = '' OR col LIKE '[%') ASC, col`) rend
> **tout index sur `col` inutilisable** (`EXPLAIN` : `key=NULL`, `Using filesort`). Vérifié à l'exécution
> sur `vendeur_potentiels.raison_sociale` — index `(raison_sociale, siren)` créé puis **supprimé**, gain nul.
> Ne pas re-tenter. Arbitrages documentés (tri explicite → garder la garde ; tri par défaut → colonne nue
> ou flag précalculé indexé). Contexte : tri des colonnes du tableau de la carte d'accueil.
>
> 2026-05-29 — Technique 5 ajoutée : index couvrant `(col, siren)` obligatoire pour `COUNT(DISTINCT siren) WHERE col …` (sinon lookup PK par ligne). Cas `AdminStatusService::fetchBodaccScanAggregates()` : 701 s → 8,3 s (migration `2026_05_29_000001`). Méthode complète : `OPTIMISATION.md`.
>
> 2026-04-10 — Pattern 6 ajouté suite à l'optimisation de `AdminStatusService` (31 requêtes → 8, temps de chargement 15s → ~3s).
