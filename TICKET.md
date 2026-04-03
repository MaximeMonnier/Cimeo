# TICKET.md — Plan de Refactoring Cimeo

> Issu de la review d'architecture du 2 avr 2026.
> Chaque ticket contient un prompt prêt à coller dans Claude Code pour l'exécuter.
> Ne pas modifier l'ordre des Quick Wins — ils sont indépendants et sans risque de régression.

---

## Quick Wins — < 1h, sans risque

---

### QW-1 · Autorisation `CompanyEnrichmentController::show()`

**Priorité** : 🔴 Sécurité critique  
**Effort estimé** : 15 min  
**Statut** : `[ ]` À faire

**Contexte** : N'importe quel visiteur non authentifié peut appeler
`/api/companies/{company}/enrichment` et lire les données d'enrichissement complètes
(financiers, dirigeants, etc.). Aucune vérification d'identité dans
`CompanyEnrichmentController::show()`.

**Prompt d'exécution** :
```
Lis app/Http/Controllers/Company/CompanyEnrichmentController.php.
Dans la méthode show(), ajoute une vérification d'autorisation en tête de méthode :
abort_unless(auth()->check(), 403)
Vérifie que la route correspondante dans routes/ est bien sous le middleware auth.
Si ce n'est pas le cas, déplace-la dans le groupe auth.
Ne touche à rien d'autre dans ce fichier.
```

---

### QW-2 · Trim du paramètre `search` dans `CompanyController`

**Priorité** : 🟡 Bug UX  
**Effort estimé** : 5 min  
**Statut** : `[ ]` À faire

**Contexte** : Un espace parasite dans la recherche (`" Carrefour"`) produit zéro
résultat. Le paramètre `search` n'est pas trimmé avant d'être passé dans la clause LIKE.

**Prompt d'exécution** :
```
Lis app/Http/Controllers/Company/CompanyController.php.
Dans la méthode index(), trouve la ligne où $request->input('search') est lu.
Remplace-la par : $search = trim($request->input('search', ''));
Assure-toi que toutes les utilisations de la variable search dans cette méthode
utilisent bien $search (variable trimmée), pas $request->input('search') directement.
Ne touche à rien d'autre.
```

---

### QW-3 · Borner les arrays de filtres dans `AnalyseSectorielleController`

**Priorité** : 🟠 Risque DoS  
**Effort estimé** : 20 min  
**Statut** : `[ ]` À faire

**Contexte** : Les paramètres `sectors[]` et `departments[]` sont acceptés sans limite
de taille. Un array de 10 000 valeurs peut provoquer une requête SQL dégénérée ou
une saturation mémoire.

**Prompt d'exécution** :
```
Lis app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php.
Au début de chaque méthode publique qui accepte des paramètres de filtre (sectors, 
departments, famille, ou tout paramètre qui peut être un array), ajoute une validation :
$request->validate([
    'sectors'     => ['array', 'max:100'],
    'departments' => ['array', 'max:100'],
    'famille'     => ['nullable', 'string', 'max:100'],
    'year'        => ['nullable', 'integer', 'in:2024,2025'],
]);
Si une méthode a déjà un validate(), ajoute les règles manquantes dedans.
Ne change pas la logique métier, uniquement la validation.
```

---

### QW-4 · Error handling visible dans `AnalyseSectorielle.tsx`

**Priorité** : 🔴 UX production  
**Effort estimé** : 45 min  
**Statut** : `[ ]` À faire

**Contexte** : Les 7 `fetchXxx` dans `AnalyseSectorielle.tsx` utilisent tous
`.catch(console.error)` — les erreurs sont invisibles pour l'utilisateur. Si un
endpoint est en erreur, le panel reste vide sans explication.

**Prompt d'exécution** :
```
Lis resources/js/pages/ModuleCessions/AnalyseSectorielle.tsx en entier.
Pour chacun des 7 appels fetch (fetchSecteurs, fetchMensuel, fetchCarte, fetchNafCodes,
fetchAcquereurs, fetchSignaux, fetchAgeDistribution) :
1. Ajoute un état d'erreur dédié : const [errorXxx, setErrorXxx] = useState<string|null>(null)
2. Dans le .catch(), appelle setErrorXxx('Impossible de charger les données') au lieu de console.error
3. Remets l'erreur à null au début de chaque fetch (setErrorXxx(null))
4. Dans le JSX du panel correspondant, affiche une Alert destructive si errorXxx !== null
   (utilise le composant Alert de @/components/ui/alert déjà utilisé dans le projet)
Ne change pas la logique des filtres, des états de loading, ou la structure des panels.
```

---

### QW-5 · Unifier les formats de réponse JSON dans `CompanyController`

**Priorité** : 🟠 Cohérence DX  
**Effort estimé** : 45 min  
**Statut** : `[ ]` À faire

**Contexte** : `CompanyController` utilise 3 formats JSON différents dans le même fichier.
`CompanyLookupController` en utilise 2 autres. Le trait `ApiResponds` (déjà utilisé dans
`OpportunitiesController` et `MesDonneesController`) doit devenir le standard.

**Prompt d'exécution** :
```
Lis app/Http/Controllers/Company/CompanyController.php et
app/Http/Controllers/Company/CompanyLookupController.php.
Lis aussi app/Http/Controllers/OpportunitiesController.php pour voir comment
ApiResponds est utilisé correctement (méthodes apiSuccess() et apiError()).

Dans CompanyController et CompanyLookupController :
1. Ajoute le trait ApiResponds si absent : use App\Traits\ApiResponds;
2. Remplace chaque return response()->json(['error' => ...]) par return $this->apiError(...)
3. Remplace chaque return response()->json(['success' => false, ...]) par return $this->apiError(...)
4. Remplace chaque return response()->json([données brutes]) par return $this->apiSuccess(données)
Ne change pas la logique métier ni les données retournées, uniquement le format d'enveloppe.
Vérifie que les codes HTTP (200, 404, 422...) sont conservés.
```

---

## Moyen terme — 1 à 2 sprints

---

### MT-1 · Créer `AnalyticsRepository` et `CessionsRepository`

**Priorité** : 🟠 Maintenabilité  
**Effort estimé** : 2–3 jours  
**Statut** : `[ ]` À faire

**Contexte** : `AnalyticsController` contient 9 requêtes SQL complexes (`selectRaw`,
`groupBy`, `join`) inlinées dans le controller. `AnalyseSectorielleController` idem.
Il n'existe pas de repository pour ces deux domaines, contrairement au pattern établi
par `CompanyRepository`.

**Prompt d'exécution** :
```
Lis app/Http/Controllers/AnalyticsController.php en entier.
Lis app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php en entier.
Lis app/Repositories/CompanyRepository.php pour comprendre le pattern existant.

Étape 1 — Crée app/Repositories/AnalyticsRepository.php :
- Extrais chaque bloc de requête SQL de AnalyticsController dans une méthode nommée
  (ex: getTopOpportunities(), getCompaniesMap(), getSectorStats(), etc.)
- Les méthodes reçoivent les filtres en paramètres typés
- Retournent des Collections ou arrays selon le cas existant

Étape 2 — Crée app/Repositories/CessionsRepository.php :
- Même démarche pour AnalyseSectorielleController
- Une méthode par endpoint : getSecteurs(), getMensuel(), getCarte(), getNafCodes(),
  getAcquereurs(), getSignaux(), getAgeDistribution()
- Chaque méthode reçoit un array $filters avec les clés : year, type_acte, famille,
  departement, date_min, date_max

Étape 3 — Injecte les repositories dans les controllers via le constructeur.
Remplace les requêtes SQL inlinées par les appels aux méthodes du repository.
Vérifie que les réponses retournées sont identiques (même structure de données).
Ne change pas les routes ni les tests.
```

---

### MT-2 · FormRequests pour les controllers Cessions

**Priorité** : 🟡 Fiabilité  
**Effort estimé** : 1 jour  
**Statut** : `[ ]` À faire

**Contexte** : `OpportunityFilterRequest` est le seul FormRequest du projet — bien fait,
avec `max:50` sur les arrays. Les controllers Cessions valident inline de façon
inconsistante. L'année (`2024|2025`) est vérifiée manuellement à plusieurs endroits.

**Prompt d'exécution** :
```
Lis app/Http/Requests/OpportunityFilterRequest.php pour comprendre le pattern.
Lis app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php et
app/Http/Controllers/ModuleCessions/EntreprisesController.php.

Crée app/Http/Requests/CessionAnalyseRequest.php :
- Valide les 6 filtres communs : year (integer, in:2024,2025), type_acte (nullable,
  string, in:vente,location_gerance,apport,''), famille (nullable, string, max:100),
  departement (nullable, string, max:3), date_min (nullable, date), date_max (nullable,
  date, after_or_equal:date_min)
- authorize() retourne true (auth géré par middleware route)

Crée app/Http/Requests/CessionEntreprisesRequest.php :
- Valide : search (nullable, string, max:255), page (integer, min:1), per_page
  (integer, in:15,25,50,100), sort_by (nullable, string, in:...), sort_dir (in:asc,desc)

Injecte ces FormRequests dans les méthodes correspondantes des controllers.
Supprime les validate() inline remplacés.
```

---

### MT-3 · AbortController sur les fetch de `AnalyseSectorielle.tsx`

**Priorité** : 🟠 Fiabilité  
**Effort estimé** : 4h  
**Statut** : `[ ]` À faire

**Contexte** : Si l'utilisateur change un filtre pendant qu'une requête est en vol,
les deux requêtes arrivent dans un ordre indéterminé. Le dernier à répondre écrase
le bon résultat (race condition). Aucun des 7 fetch n'utilise `AbortController`.

**Prompt d'exécution** :
```
Lis resources/js/pages/ModuleCessions/AnalyseSectorielle.tsx en entier.
Lis resources/js/hooks/usePaginatedFetch.ts pour voir comment les race conditions
sont déjà gérées dans le projet.

Pour chacun des 7 useEffect qui appellent fetchXxx :
1. Crée un AbortController en tête du useEffect : const controller = new AbortController()
2. Passe { signal: controller.signal } dans le fetch()
3. Dans le .catch(), ignore les AbortError :
   .catch(e => { if (e.name !== 'AbortError') setErrorXxx('...') })
4. Retourne la fonction de cleanup : return () => controller.abort()

Ne change pas la logique des filtres ni la structure des états.
Vérifie que les erreurs QW-4 (états d'erreur) sont bien conservées.
```

---

### MT-4 · Invalidation du cache après commandes de scoring

**Priorité** : 🟡 Cohérence données  
**Effort estimé** : 4h  
**Statut** : `[ ]` À faire

**Contexte** : Après `php artisan scoring:calculate` ou `valuation:calculate`, le
dashboard affiche des données périmées pendant 1h (durée du cache). Il n'y a pas
d'invalidation automatique.

**Prompt d'exécution** :
```
Lis app/Support/CacheKeys.php pour voir toutes les clés définies.
Lis app/Http/Controllers/DashboardController.php et AnalyticsController.php
pour identifier quelles clés de cache chacun utilise.
Lis app/Console/Commands/ScoringCalculateCommand.php et ValuationCalculateCommand.php.

Dans chaque commande (scoring:calculate, valuation:calculate, scores:recalculate-with-financials) :
Ajoute en fin de handle(), après le log de succès, l'invalidation des clés concernées :
  Cache::forget(CacheKeys::DASHBOARD_STATS);
  Cache::forget(CacheKeys::TOP_OPPORTUNITIES);
  // ajouter toutes les clés analytics affectées par un recalcul de score

Si CacheKeys ne couvre pas toutes les clés utilisées dans les controllers,
ajoute les constantes manquantes dans CacheKeys.php d'abord.
Ne change pas la logique de scoring.
```

---

### MT-5 · Adopter `ApiResponds` dans tous les controllers Cessions

**Priorité** : 🟡 Cohérence DX  
**Effort estimé** : 1 jour  
**Statut** : `[ ]` À faire

**Contexte** : `AnalyseSectorielleController`, `EntreprisesController`,
`ImportController`, `StatsController` retournent des structures JSON ad-hoc.
Le frontend consomme `response` directement au lieu de `response.data`.
À faire **après MT-1** (les repositories auront simplifié les méthodes).

**Prompt d'exécution** :
```
Lis app/Http/Controllers/ModuleCessions/AnalyseSectorielleController.php,
EntreprisesController.php, ImportController.php, StatsController.php.
Lis app/Http/Controllers/OpportunitiesController.php pour voir le pattern ApiResponds.

Pour chaque controller Cessions :
1. Ajoute use App\Traits\ApiResponds;
2. Remplace les return response()->json(données) par return $this->apiSuccess(données)
3. Remplace les retours d'erreur par return $this->apiError(message, code_http)

Ensuite, identifie dans resources/js/pages/ModuleCessions/ tous les endroits
où le fetch consomme directement la réponse (ex: .then(data => setXxx(data)))
et mets à jour pour lire data.data (ex: .then(resp => setXxx(resp.data))).
Vérifie page par page que la structure de données consommée ne change pas.
```

---

## Long terme — Décisions d'architecture

> Ces tickets ne peuvent pas être exécutés sans une décision préalable.
> Chaque prompt est un prompt de **discussion** pour aligner sur l'approche avant de coder.

---

### LT-1 · Décider du pattern data frontend : fetch client-side vs Inertia props

**Priorité** : 🔵 Décision architecture  
**Statut** : `[ ]` Discussion requise

**Contexte** : Module Reprise = props Inertia au chargement. Module Cessions = fetch
client-side. Deux patterns dans le même projet. Justifié pour `AnalyseSectorielle`
(7 panels dynamiques), moins évident pour `Dashboard` et `Entreprises` Cessions.

**Prompt de discussion** :
```
Lis resources/js/pages/ModuleCessions/Dashboard.tsx,
resources/js/pages/ModuleCessions/Entreprises.tsx,
resources/js/pages/Dashboard.tsx (Module Reprise),
resources/js/pages/Entreprises.tsx (Module Reprise).

Analyse pour chaque page Cessions : est-ce que les données sont filtrables dynamiquement
côté client, ou est-ce un chargement one-shot ?
Propose un tableau : pour chaque page Cessions, recommande "Inertia props" ou
"fetch client-side" en justifiant par le comportement réel de la page.
Ne code rien — c'est une aide à la décision.
```

---

### LT-2 · Activer l'authentification multi-utilisateurs (Fortify/Breeze)

**Priorité** : 🔵 Décision produit  
**Statut** : `[ ]` Discussion requise

**Contexte** : Fortify installé mais toutes les features commentées (inscription, reset,
2FA). Les favoris tournent sur un cookie anonyme 90j. Dès qu'un 2ème utilisateur
veut accéder à la plateforme, le système actuel ne tient plus.

**Prompt de discussion** :
```
Lis config/fortify.php, routes/web.php, resources/js/pages/auth/,
app/Http/Controllers/OpportunitiesController.php (section favoris),
app/Http/Middleware/HandleInertiaRequests.php.

Produis une checklist de migration vers auth multi-users :
1. Quelles features Fortify activer et dans quel ordre ?
2. Quelles pages React auth existent déjà vs à créer ?
3. Comment migrer les favoris cookie vers une table user_favorites ?
4. Quels controllers ont des données "par visiteur" à isoler par user ?
5. Quelles routes sont actuellement publiques et doivent rester publiques ?
Ne code rien.
```

---

### LT-3 · BodaccScanner : chunking mémoire pour les scans volumétriques

**Priorité** : 🔵 Décision scaling  
**Statut** : `[ ]` Discussion requise

**Contexte** : Le scanner accumule les SIRENs en mémoire. Sur 10k annonces ça passe.
Pour un backfill annuel ou un passage à 50k+ records, c'est un risque OOM.
Trois approches possibles (chunking, table staging, queue-based).

**Prompt de discussion** :
```
Lis app/Services/Bodacc/BodaccScanner.php en entier.
Lis app/Console/Commands/BodaccScanCommand.php.
Lis app/Jobs/ProcessCsvImportJob.php pour voir comment le streaming est fait pour CSV.

Analyse la structure actuelle du scanner :
1. À quel moment les SIRENs s'accumulent-ils en mémoire ?
2. Quel est le pic mémoire estimé pour 10k, 30k, 50k annonces ?
3. Propose les 3 options de refactoring (chunking yield, table staging, queue jobs)
   avec pour chacune : complexité d'implémentation, changements nécessaires,
   impact sur les crons existants.
Ne code rien.
```

---

### LT-4 · Wayfinder : activer ou désinstaller

**Priorité** : 🔵 Décision DX  
**Effort si activation** : 2–3h | **Effort si suppression** : 30 min  
**Statut** : `[ ]` Décision requise

**Contexte** : Package `laravel/wayfinder` installé, plugin Vite commenté dans
`vite.config.ts`, ~50 fichiers générés stales dans `resources/js/wayfinder/`,
zéro usage dans le codebase. Crée de la confusion pour tout nouveau développeur.

**Prompt si activation** :
```
Lis vite.config.ts, resources/js/wayfinder/ (structure), resources/js/app.tsx.
Lis la doc Wayfinder dans composer.json / package.json pour la version installée.

1. Décommente le plugin Wayfinder dans vite.config.ts
2. Lance php artisan wayfinder:generate --with-form (ne pas exécuter toi-même,
   donne la commande à lancer)
3. Choisis 2 pages (une Module Reprise, une Module Cessions) et montre comment
   migrer leurs fetch/route() vers les bindings Wayfinder générés
4. Liste les controllers non encore couverts par les fichiers générés stales
```

**Prompt si suppression** :
```
1. Supprime resources/js/wayfinder/ (dossier entier)
2. Dans vite.config.ts, supprime le bloc commenté du plugin wayfinder (pas juste
   le décommenter — le supprimer complètement)
3. Dans package.json, supprime @laravel/vite-plugin-wayfinder
4. Dans composer.json, supprime laravel/wayfinder
5. Vérifie qu'aucun fichier dans resources/js/ n'importe depuis '@/wayfinder' ou
   'js/wayfinder'
6. Mets à jour resources/js/wayfinder/CLAUDE.md en conséquence
```

---

## Suivi

| Ticket | Statut | Sprint | Notes |
|--------|--------|--------|-------|
| QW-1 | `[x]` | Immédiat | Sécurité — `abort_unless(auth()->check(), 403)` ajouté |
| QW-2 | `[x]` | Immédiat | `trim(...) ?: null` sur `$request->query('search')` |
| QW-3 | `[x]` | Immédiat | `validateFilters()` centralisé sur 6 méthodes publiques |
| QW-4 | `[x]` | Immédiat | 7 états d'erreur + affichage `text-red-500` dans chaque panel |
| QW-5 | `[x]` | Immédiat | `ApiResponds` sur 2 controllers, frontend lit `json.message` |
| MT-1 | `[x]` | Sprint 1 | `AnalyticsRepository` créé + 7 méthodes AnalyseSectorielle dans `CessionsRepository` (avec NafService injecté) ; `AnalyseSectorielleController` et `AnalyticsController` refactorisés |
| MT-2 | `[x]` | Sprint 1 | `CessionAnalyseRequest` (7 filtres + familles/top) + `CessionEntreprisesRequest` (pagination, filtres) ; injectés dans `AnalyseSectorielleController` et `EntreprisesController.index()` |
| MT-3 | `[x]` | Sprint 1 | `AbortController` sur les 7 `fetchXxx` (signal passé en paramètre, cleanup `useEffect`, AbortError ignoré) |
| MT-4 | `[x]` | Sprint 2 | `CacheKeys::ALL_SCORE_DEPENDENT` invalidé dans `RecalculateScoresWithFinancials` (manquait, les 2 autres commandes l'avaient déjà) |
| MT-5 | `[x]` | Sprint 2 | `ApiResponds` sur `AnalyseSectorielleController`, `StatsController`, `EntreprisesController`, `CsvImportController` ; frontend `AnalyseSectorielle.tsx` lit `r.data` pour les 6 endpoints array (signaux conserve ses clés nommées) |
| LT-1 | `[ ]` | Discussion | |
| LT-2 | `[ ]` | Discussion | |
| LT-3 | `[ ]` | Discussion | |
| LT-4 | `[ ]` | Décision | 30 min si suppression |
