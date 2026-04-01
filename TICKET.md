# TICKET.md — Backlog Technique Cimeo

> Généré le 2026-04-01 après audit complet de la codebase.
> Organisé par priorité : **P0 = Bug actif**, **P1 = Sécurité/Critique**, **P2 = Qualité/Duplication**, **P3 = Architecture/Refactoring**.

---

## P0 — Bugs Actifs

---

### T-P0-01 · Cache stale : clé `dashboard.top_opportunities` obsolète

**Fichiers :** `app/Console/Commands/CalculateOpportunityScoresCommand.php:131-133`, `CalculateValuationsCommand.php:71-73`
**Symptôme :** Après un recalcul de scores ou valorisations, le dashboard et la page analytics continuent d'afficher les anciennes données jusqu'à l'expiration du cache (1h).

**Cause :** Les deux commandes invalident `dashboard.top_opportunities` (ancienne clé) mais les controllers utilisent désormais `dashboard.top_opportunities_v2` :
- `DashboardController.php:66` → `Cache::remember('dashboard.top_opportunities_v2', ...)`
- `AnalyticsController.php:164` → `Cache::remember('analytics.top_opportunities_v2', ...)`

La clé `opportunities.stats` (OpportunitiesController:276) n'est également jamais invalidée par les commandes.

**Prompt de résolution :**
```
Dans app/Console/Commands/CalculateOpportunityScoresCommand.php et CalculateValuationsCommand.php,
mets à jour la liste des clés de cache à invalider pour inclure :
- 'dashboard.top_opportunities_v2'
- 'analytics.top_opportunities_v2'
- 'opportunities.stats'
en plus des clés déjà présentes. Supprime la clé obsolète 'dashboard.top_opportunities'.
Idéalement, centralise ces clés dans une constante ou un tableau partagé pour éviter
que ce bug se reproduise.
```

---

### T-P0-02 · Bug opérateur `??` dans `MesDonneesController::formatCompany`

**Fichier :** `app/Http/Controllers/MesDonneesController.php:196-199`

**Code actuel :**
```php
$hasFinancials = $company->financial_data_count > 0
    ?? $company->financialData()->exists();
$hasOfficers   = $company->officers_count > 0
    ?? $company->officers()->exists();
```

**Problème :** L'opérateur `??` vérifie la nullité, pas la fausseté. `$company->financial_data_count > 0` retourne `true` ou `false` (jamais `null`). Le fallback `.exists()` n'est **jamais exécuté**. Quand `formatCompany` est appelé sans `withCount` dans la requête (lignes 86, 112, 165), `financial_data_count` est `null`, donc `null > 0 = false`, et le fallback est ignoré → `hasFinancials` vaut toujours `false` dans ces cas.

**Prompt de résolution :**
```
Dans app/Http/Controllers/MesDonneesController.php, méthode formatCompany() lignes 196-199,
corrige le bug de l'opérateur ?? :
- $company->financial_data_count > 0 retourne bool, pas null, donc ?? ne déclenche jamais le fallback
- La correction est d'utiliser l'opérateur ternaire ou vérifier la nullité explicitement :
  $hasFinancials = isset($company->financial_data_count)
      ? $company->financial_data_count > 0
      : $company->financialData()->exists();
  $hasOfficers = isset($company->officers_count)
      ? $company->officers_count > 0
      : $company->officers()->exists();
```

---

### T-P0-03 · Double requête SQL redondante dans `MesDonneesController::index`

**Fichier :** `app/Http/Controllers/MesDonneesController.php:36-42`

**Code actuel :**
```php
$favoriteIds = Favorite::where('session_id', $visitorId)->pluck('company_id');
$favoritesMap = Favorite::where('session_id', $visitorId)
    ->whereIn('company_id', $favoriteIds)  // redondant : déjà filtré par session_id
    ->get()
    ->keyBy('company_id');
```

**Problème :** Deux requêtes SQL identiques (même `WHERE session_id = ?`), la deuxième avec un `whereIn` inutile car le `pluck` précédent récupère déjà TOUS les `company_id` de ce visiteur.

**Prompt de résolution :**
```
Dans app/Http/Controllers/MesDonneesController.php méthode index(), remplace les lignes 36-42
par une seule requête :
  $favoritesMap = Favorite::where('session_id', $visitorId)
      ->get()
      ->keyBy('company_id');
  $favoriteIds = $favoritesMap->keys();

Supprime les deux requêtes actuelles et remplace-les par celles-ci.
```

---

### T-P0-04 · Anti-pattern `useEffect` copie d'état dans `Opportunites.tsx`

**Fichier :** `resources/js/pages/Opportunites.tsx:78-81`

**Code actuel :**
```typescript
const [companies, setCompanies] = useState<Company[]>([]);
useEffect(() => {
    setCompanies(pagedData);
}, [pagedData]);
```

**Problème :** `pagedData` est déjà un state réactif retourné par `usePaginatedFetch`. Le copier dans un second state provoque un double render inutile à chaque changement. Les mutations locales (toggle favori, save note) modifient `companies` mais pas `pagedData`, créant une désynchronisation à la prochaine pagination.

**Prompt de résolution :**
```
Dans resources/js/pages/Opportunites.tsx :
1. Supprime le useState<Company[]> 'companies' et le useEffect qui le synchronise (lignes 78-81).
2. Pour les mutations optimistes (toggleFavorite, saveNote), utilise un state séparé :
   const [favoriteOverrides, setFavoriteOverrides] = useState<Map<number, { is_favorite: boolean; favorite_note: string | null }>>(new Map());
3. Dans le rendu, merge pagedData avec favoriteOverrides :
   const companies = pagedData.map(c => ({ ...c, ...favoriteOverrides.get(c.id) }));
4. Dans toggleFavorite et saveNote (success), mettre à jour favoriteOverrides au lieu de companies.
5. Réinitialiser favoriteOverrides quand la page change (useEffect sur pagination.currentPage).
```

---

## P1 — Sécurité & Critique

---

### T-P1-01 · Page `/admin` accessible à tout utilisateur authentifié

**Fichier :** `routes/web.php:54-55`

**Problème :** Les routes `/admin` et `/api/admin/status` sont protégées uniquement par `middleware('auth')`. Tout utilisateur ayant un compte peut accéder aux informations système sensibles : état des clés API (présence/absence), logs d'erreur avec messages techniques, stats BDD, historique des scans, état des crons.

**Prompt de résolution :**
```
1. Créer un middleware app/Http/Middleware/EnsureIsAdmin.php qui vérifie
   que l'utilisateur connecté a un email présent dans env('ADMIN_EMAILS')
   (liste séparée par virgules). Si non, abort(403).
2. Enregistrer ce middleware dans bootstrap/app.php sous l'alias 'admin'.
3. Appliquer le middleware sur les routes admin dans routes/web.php :
   Route::middleware(['auth', 'admin'])->group(function () {
       Route::get('/admin', [AdminController::class, 'index'])->name('admin');
       Route::get('/api/admin/status', [AdminController::class, 'status'])->name('api.admin.status');
   });
4. Ajouter ADMIN_EMAILS=ton@email.com dans .env et dans .env.example avec commentaire.
```

---

### T-P1-02 · Pas de feedback utilisateur sur erreur `toggleFavorite` / `saveNote`

**Fichier :** `resources/js/pages/Opportunites.tsx:102-104`, `125-127`

**Problème :** Les blocs `catch` ne font que `console.error`. Si l'API retourne 429, 500 ou une erreur réseau, l'utilisateur ne voit rien. Le bouton favori semble inactif, et les notes semblent sauvegardées alors qu'elles ne le sont pas.

**Prompt de résolution :**
```
Dans resources/js/pages/Opportunites.tsx :
1. Ajouter : const [actionError, setActionError] = useState<string | null>(null)
2. Dans le catch de toggleFavorite, appeler :
   setActionError('Impossible de modifier le favori. Réessayez.');
   setTimeout(() => setActionError(null), 4000);
3. Dans le catch de saveNote, message adapté.
4. Avant le tableau, afficher conditionnellement :
   {actionError && <Alert variant="destructive">...</Alert>}
5. Vérifier aussi response.ok avant JSON.parse pour capturer les erreurs HTTP (ex: 429 JSON invalide).
```

---

### T-P1-03 · Wildcards LIKE non échappés dans les recherches

**Fichiers :**
- `app/Http/Controllers/OpportunitiesController.php:413-417` (méthode `applyFilters`)
- `app/Http/Controllers/ModuleCessions/EntreprisesController.php:253-256`, `303-306` (méthode `buildQueries`)

**Problème :** Les caractères `%` et `_` dans `$search` sont interprétés comme wildcards MySQL. Un utilisateur entrant `%` comme terme ferait correspondre toutes les lignes. Le `search` est trimé et limité à 100 chars mais les wildcards ne sont pas échappés.

**Prompt de résolution :**
```
Dans app/Http/Controllers/OpportunitiesController.php, méthode applyFilters(), après la ligne 411
(trim du search), ajouter l'échappement :
  $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

Dans app/Http/Controllers/ModuleCessions/EntreprisesController.php, méthode buildQueries(),
ligne 177, après le trim de $search, même échappement.

Important : échapper '\' en premier pour ne pas doubler les échappements suivants.
```

---

### T-P1-04 · Cookie `ma_visitor_id` sans flags `Secure` et `httpOnly` explicites

**Fichiers :** `app/Http/Controllers/OpportunitiesController.php:267`, `app/Http/Controllers/MesDonneesController.php:238`

**Problème :** Le cookie est créé sans spécifier les flags de sécurité. En production sans HTTPS configuré, ce cookie peut être transmis en clair.

**Prompt de résolution :**
```
Dans les deux méthodes getVisitorId() (OpportunitiesController.php:267 et MesDonneesController.php:238),
remplacer cookie()->queue($cookieName, $visitorId, 60 * 24 * 90) par :
  cookie()->queue(
      $cookieName, $visitorId, 60 * 24 * 90,
      '/', null,
      config('session.secure', false),
      true,    // httpOnly
      false,
      'lax'    // sameSite
  );

Vérifier config/session.php : 'http_only' => true, 'same_site' => 'lax'.
```

---

## P2 — Duplication & Code Quality

---

### T-P2-01 · Méthodes `getVisitorId` et `sanitizeCsvField` dupliquées

**Fichiers :**
- `getVisitorId` : `OpportunitiesController.php:258-269` et `MesDonneesController.php:231-240` (code identique)
- `sanitizeCsvField` : `OpportunitiesController.php:246-252` et `ModuleCessions/EntreprisesController.php:158-164` (code identique)

**Prompt de résolution :**
```
1. Créer app/Http/Controllers/Concerns/HandlesVisitorCookie.php (trait PHP) avec
   la méthode getVisitorId(Request $request): string extraite de MesDonneesController
   (version avec Request en paramètre, plus testable que la version qui utilise request()).
   Mettre à jour OpportunitiesController::getVisitorId() pour accepter Request en param
   ou utiliser request() en interne selon ce qui est le plus cohérent.

2. Créer app/Http/Controllers/Concerns/SanitizesCsvOutput.php (trait PHP) avec
   sanitizeCsvField(string $value): string.

3. Dans OpportunitiesController, MesDonneesController et ModuleCessions/EntreprisesController,
   ajouter `use HandlesVisitorCookie;` et `use SanitizesCsvOutput;` et supprimer
   les méthodes dupliquées.
```

---

### T-P2-02 · `buildQueries` trop longue dans `EntreprisesController` (148 lignes)

**Fichier :** `app/Http/Controllers/ModuleCessions/EntreprisesController.php:170-317`

**Problème :** La méthode `buildQueries` (148 lignes) et `enrichWithOpportunity` contiennent toute la logique de requête SQL dans le controller, violant le pattern Controller → Repository.

**Prompt de résolution :**
```
1. Créer app/Repository/CessionsRepository.php.
2. Y déplacer buildQueries() (renommée buildFilteredQuery(Request $request): array)
   et enrichWithOpportunity() (renommée attachOpportunityData(Collection $rows): Collection).
3. Injecter CessionsRepository dans EntreprisesController via le constructeur.
4. Dans index() et export(), appeler :
   [$bodaccQuery, $rcsQuery] = $this->repository->buildFilteredQuery($request);
   puis $this->repository->attachOpportunityData($rows) pour l'enrichissement.
5. Le controller ne doit plus contenir de DB::table() ni de logique de construction SQL.
```

---

### T-P2-03 · `AdminController` : méthodes privées de 100+ lignes à extraire dans un service

**Fichier :** `app/Http/Controllers/AdminController.php`

**Problème :** 5 méthodes privées très longues (`buildServices`, `buildServiceCoverage`, `buildCoverage`, `buildDbStats`, `buildSystem`, `buildCrons`) avec des appels DB directs dans un controller.

**Prompt de résolution :**
```
1. Créer app/Services/AdminStatusService.php.
2. Déplacer toutes les méthodes privées de AdminController dans ce service :
   buildServices(), buildServiceCoverage(), buildCoverage(), buildDbStats(),
   buildSystem(), buildCrons().
3. La méthode publique principale sera getStatus(): array qui assemble et retourne
   le tableau actuellement construit dans AdminController::status().
4. AdminController::status() devient :
   public function status(AdminStatusService $service): JsonResponse {
       return response()->json($service->getStatus());
   }
```

---

### T-P2-04 · TypeScript strict mode à activer

**Fichier :** `tsconfig.json`

**Problème :** Sans `"strict": true`, TypeScript ne vérifie pas les nullables implicites ni les `any` implicites. De nouveaux bugs de type peuvent passer silencieusement.

**Prompt de résolution :**
```
1. Lire tsconfig.json.
2. Dans compilerOptions, ajouter ou s'assurer que ces options sont présentes :
   "strict": true,
   "noImplicitAny": true,
   "strictNullChecks": true
3. Lancer `npx tsc --noEmit` pour lister toutes les erreurs.
4. Corriger les erreurs dans cet ordre de priorité :
   a. resources/js/types/index.ts (source de vérité des types)
   b. resources/js/hooks/*.ts
   c. resources/js/pages/*.tsx (pages principales en priorité)
5. Ne pas utiliser `as any` pour contourner — corriger le typage réel.
```

---

### T-P2-05 · Clés de cache non centralisées — risque de désynchronisation

**Fichiers :** Controllers + `CalculateOpportunityScoresCommand.php`, `CalculateValuationsCommand.php`

**Problème :** Les clés de cache sont des chaînes hardcodées dispersées dans plusieurs fichiers, ce qui a causé le bug T-P0-01 (clé renommée mais invalidation non mise à jour).

**Prompt de résolution :**
```
1. Créer app/Support/CacheKeys.php :
   final class CacheKeys {
       const DASHBOARD_STATS              = 'dashboard.stats';
       const DASHBOARD_TOP_OPPORTUNITIES  = 'dashboard.top_opportunities_v2';
       const ANALYTICS_INDEX              = 'analytics.index';
       const ANALYTICS_TOP_OPPORTUNITIES  = 'analytics.top_opportunities_v2';
       const OPPORTUNITIES_STATS          = 'opportunities.stats';

       const ALL_SCORE_DEPENDENT = [
           self::DASHBOARD_STATS,
           self::DASHBOARD_TOP_OPPORTUNITIES,
           self::ANALYTICS_INDEX,
           self::ANALYTICS_TOP_OPPORTUNITIES,
           self::OPPORTUNITIES_STATS,
       ];
   }

2. Remplacer toutes les chaînes de cache dans les controllers et commands
   par les constantes CacheKeys::*.

3. Dans les commands Artisan, utiliser :
   foreach (CacheKeys::ALL_SCORE_DEPENDENT as $key) {
       Cache::forget($key);
   }
```

---

### T-P2-06 · Constantes magiques à extraire (TTL cache, durée cookie)

**Fichiers :**
- `OpportunitiesController.php:267` : `60 * 24 * 90` (cookie 90 jours)
- `MesDonneesController.php:238` : `60 * 24 * 90` (même valeur dupliquée)
- `DashboardController.php:22` : `1800` (30 min)
- `AnalyticsController.php:29` : `3600` (1 h)

**Prompt de résolution :**
```
Après avoir créé CacheKeys.php dans T-P2-05, y ajouter aussi les TTL :
  const TTL_SHORT  = 1800;   // 30 min
  const TTL_MEDIUM = 3600;   // 1h
  const VISITOR_COOKIE_TTL_MINUTES = 60 * 24 * 90;  // 90 jours

Remplacer les valeurs hardcodées dans DashboardController, AnalyticsController,
OpportunitiesController, MesDonneesController par ces constantes.
```

---

## P3 — Architecture & Refactoring

---

### T-P3-01 · `CompanyQualifier` n'ordonne pas les annonces chronologiquement

**Fichier :** `app/Services/Company/CompanyQualifier.php`

**Problème :** Mentionné dans CLAUDE.md section 8 : le qualificateur ne garantit pas l'ordre chronologique. Une liquidation ancienne peut écraser un redressement plus récent si les annonces ne sont pas triées par date avant d'appliquer la priorité Liquidation > Redressement > Sauvegarde.

**Prompt de résolution :**
```
Dans app/Services/Company/CompanyQualifier.php :
1. Localiser la méthode qui détermine le health_status à partir des annonces BODACC.
2. Avant d'appliquer la logique de priorité, trier les annonces par date décroissante
   (la plus récente en premier) :
   $announcements = $announcements->sortByDesc('date_parution');
3. Appliquer ensuite la priorité uniquement sur l'annonce la plus récente :
   le premier match dans la liste triée gagne (état le plus récent = état actuel).
4. Tester le cas : Entreprise avec liquidation (2022) puis redressement (2024)
   → doit avoir health_status = 'judicial_recovery'.
   Via tinker : Company::find($id)->bodaccAnnouncements()->orderByDesc('date_parution')->get()
```

---

### T-P3-02 · Soft delete cascade manquant sur les relations de `Company`

**Fichier :** `app/Models/Company.php`

**Problème :** Quand une `Company` est soft-deleted, ses relations (`DifficultyReason`, `ProcedureTimeline`, etc.) restent orphelines dans la BDD. Les requêtes DB directes sans jointure sur companies peuvent retourner des données sans parent actif.

**Prompt de résolution :**
```
Dans app/Models/Company.php, ajouter un boot() ou booted() pour cascader :

protected static function booted(): void {
    static::deleting(function (Company $company) {
        // Relations à cascader (soft delete si le modèle a SoftDeletes, delete sinon)
        $company->difficultyReasons()->delete();
        $company->procedureTimeline()->delete();
        // NE PAS cascader : financialData, officers, bodaccAnnouncements (garder pour audit)
    });
    static::restoring(function (Company $company) {
        $company->difficultyReasons()->withTrashed()->restore();
        $company->procedureTimeline()->withTrashed()->restore();
    });
}

Vérifier que DifficultyReason et ProcedureTimeline ont le trait SoftDeletes et une
colonne deleted_at (créer la migration si absente).
```

---

### T-P3-03 · `TODO` non résolus dans `CompanyEnrichmentController`

**Fichier :** `app/Http/Controllers/Company/CompanyEnrichmentController.php`

**Problème :** Des TODO sur `court_name` et `case_number` qui retournent `null` alors que ces données pourraient être extraites des annonces BODACC locales.

**Prompt de résolution :**
```
1. Ouvrir app/Http/Controllers/Company/CompanyEnrichmentController.php.
2. Localiser les TODO sur court_name et case_number.
3. Vérifier dans la table bodacc_announcements (colonnes ou JSON content) si ces données
   sont disponibles :
   - court_name : chercher dans bodacc_raw ou content les champs 'tribunal', 'juridiction'
   - case_number : chercher 'numero_rg', 'numero_affaire', 'numeroidentification'
4. Si disponibles : extraire via JSON_UNQUOTE(JSON_EXTRACT(...)) ou en PHP avec json_decode.
5. Si non disponibles : remplacer le TODO par un commentaire // Non disponible dans BODACC,
   source Pappers/Infogreffe requise et documenter dans CLAUDE.md.
```

---

### T-P3-04 · Enrichissement batch bloquant (`usleep` en boucle synchrone)

**Fichier :** `app/Services/PappersService.php` (et services similaires)

**Problème :** Les commandes batch comme `opportunities:enrich` utilisent `usleep()` en boucle synchrone. 500 entreprises × 500ms = ~4 minutes de processus bloqué. Si le process est tué, aucune reprise possible.

**Prompt de résolution :**
```
Court terme (sans refonte Queue) :
1. Dans app/Console/Commands/EnrichTopOpportunities.php :
   a. Vérifier que DB::reconnect() est appelé entre chaque chunk de 200
   b. Ajouter un mécanisme de reprise : avant chaque entreprise traitée, écrire son SIREN
      dans storage/app/enrich_progress.txt ; au démarrage, lire ce fichier pour skip
      les SIRENs déjà traités (option --resume)
   c. Ajouter --resume flag à la signature de la commande

Long terme (option recommandée) :
1. Créer app/Jobs/EnrichCompanyPappersJob.php qui traite une seule entreprise
2. Utiliser le Queue worker avec rate limiting natif Laravel (RateLimited middleware)
3. Dans EnrichTopOpportunities command, dispatchier les jobs au lieu de boucler en synchrone
```

---

### T-P3-05 · Réponses d'erreur API inconsistantes entre controllers

**Problème :** Mix de formats `['error' => '...']` et `['success' => false, 'message' => '...']` selon les controllers. Le frontend doit gérer les deux formats.

**Prompt de résolution :**
```
1. Créer app/Http/Controllers/Concerns/ApiResponds.php (trait) :
   trait ApiResponds {
       protected function apiSuccess(array $data = [], string $message = ''): JsonResponse {
           return response()->json(['success' => true, 'message' => $message] + $data);
       }
       protected function apiError(string $message, int $status = 400, ?string $code = null): JsonResponse {
           return response()->json(['success' => false, 'message' => $message, 'code' => $code], $status);
       }
   }

2. Appliquer ce trait dans MesDonneesController et OpportunitiesController en premier.
3. Remplacer les réponses existantes pour qu'elles utilisent apiSuccess() / apiError().
4. Mettre à jour types/index.ts avec l'interface ApiResponse<T> standardisée.
```

---

## Notes Transversales

Ces points ne méritent pas de ticket isolé mais sont à garder en tête :

| Point | Détail | Action |
|-------|--------|--------|
| `.gitignore` | Vérifier que `.env` est listé et non versionné — les credentials INSEE/PAPPERS/INPI/DILA sont sensibles | `git check-ignore -v .env` |
| `tsconfig.json` | Activer `strict: true` (voir T-P2-04) | Prioritaire avant toute nouvelle feature TS |
| Tests | Aucun test automatisé — PHPUnit pour `ValuationCalculator` et `OpportunityScorer` en priorité | Créer `tests/Unit/ValuationCalculatorTest.php` |
| `config/naf.php` ↔ `nafUtils.ts` | Synchronisation manuelle — risque de divergence à chaque ajout de famille NAF | Envisager génération automatique via commande Artisan |
| Route `inpi.php` commentée | `web.php:64` : `// require __DIR__ . '/inpi.php';` — intentionnel ? | Clarifier et documenter ou supprimer |
| `level` filter dans `OpportunityFilterRequest` | `'level' => 'sometimes|array'` sans `max:10` — ajouter une borne max pour cohérence avec `sectors` et `departments` | Petite correction dans `OpportunityFilterRequest.php` |
