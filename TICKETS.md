# TICKETS — Plan d'amélioration de la codebase M&A

> Généré après analyse complète du projet (mars 2026).
> Chaque ticket contient un prompt prêt à l'emploi pour une IA (Claude Code, Cursor, etc.).
> Ordre de priorité : 🔴 Critique → 🟠 Important → 🟡 Moyen → 🟢 Mineur

---

## Sommaire

| # | Ticket | Priorité | Fichier(s) |
|---|--------|----------|------------|
| T-01 | AnalyticsController : remplacer les groupBy PHP par du SQL + ajouter le cache 1h | 🔴 | `AnalyticsController.php` |
| T-02 | CalculateOpportunityScoresCommand : remplacer `->get()` par `chunk()` | 🔴 | `CalculateOpportunityScoresCommand.php` |
| T-03 | OpportunityScorer : éliminer les N+1 dans `calculateConfidence()` | 🔴 | `OpportunityScorer.php` |
| T-04 | Dashboard.tsx : migrer les fetch() vers des props Inertia | 🟠 | `Dashboard.tsx`, `CompanyController.php` |
| T-05 | OpportunitiesController : extraire `applyFilters()` pour éviter la duplication | 🟠 | `OpportunitiesController.php` |
| T-06 | Ajouter les index BDD manquants sur les colonnes filtrées | 🟡 | migrations |
| T-07 | Company model : fusionner `annonces()` et `bodaccAnnouncements()` | 🟡 | `Company.php`, tous les fichiers consommateurs |
| T-08 | Auditer et supprimer les modèles/colonnes morts (`ValuationInput`, `employees_count`) | 🟡 | `Company.php`, migrations |
| T-09 | CompanyController : remplacer les FQCN par des imports | 🟢 | `CompanyController.php` |
| T-10 | CompanyQualifier : rendre la logique de priorité explicite et robuste | 🟢 | `CompanyQualifier.php` |

---

## T-01 — AnalyticsController : SQL GROUP BY + cache 1h

**Priorité :** 🔴 Critique
**Fichiers :** `app/Http/Controllers/AnalyticsController.php`

**Problème :**
Les blocs `$topSectors`, `$topRegions` et `$geographicData` chargent TOUTES les entreprises en mémoire (4 500+ objets avec leur relation `opportunityScore`), puis font les groupements en PHP. Le cache annoncé dans CLAUDE.md n'est pas implémenté.

**Impact :** La page `/analytics` est probablement la plus lente de l'application (~300-800ms de temps DB, fort usage RAM).

**Prompt IA :**
```
Contexte : fichier `app/Http/Controllers/AnalyticsController.php` dans un projet Laravel 12.

Problème 1 — Performance :
Les variables `$topSectors` (ligne ~70), `$topRegions` (ligne ~85) et `$geographicData` (ligne ~101)
chargent toutes les entreprises via `->get()` puis font le groupement en PHP avec `groupBy()`.
Remplace chacune par une requête SQL native utilisant `DB::table()` avec `GROUP BY`, `COUNT(*)` et `AVG()`
pour ne ramener que les données agrégées nécessaires, sans charger les objets Eloquent.

Problème 2 — Cache manquant :
Enveloppe tout le contenu de la méthode `index()` dans un `Cache::remember('analytics.index', 3600, function() { ... })`
afin de mettre en cache le résultat 1 heure.
Ajoute un import `use Illuminate\Support\Facades\Cache;` en haut du fichier.

Contraintes :
- Ne pas toucher au reste de la méthode (scoreRanges, scoreDistribution, timelineData, topOpportunities)
- Conserver exactement les mêmes clés dans le tableau retourné à Inertia
- Utiliser uniquement la facade DB pour les trois requêtes optimisées
```

---

## T-02 — CalculateOpportunityScoresCommand : chunk() au lieu de get()

**Priorité :** 🔴 Critique
**Fichiers :** `app/Console/Commands/CalculateOpportunityScoresCommand.php`

**Problème :**
La commande `scoring:calculate` charge toutes les entreprises cibles en mémoire d'un coup avec `->get()` (ligne ~61). Avec 5 000 entreprises et leurs relations (`difficultyReasons`, `procedureTimeline`, `financialData`), cela peut saturer la RAM du container PHP.

**Prompt IA :**
```
Contexte : fichier `app/Console/Commands/CalculateOpportunityScoresCommand.php` dans un projet Laravel 12.

Problème :
La ligne `$companies = $query->get();` charge toutes les entreprises en mémoire.
La boucle `foreach ($companies as $company)` qui suit traite chaque entreprise.

Modifications à faire :
1. Supprimer `$companies = $query->get();` et `$total = $companies->count();`
2. Avant le chunk, faire un `$total = (clone $query)->count();` pour connaître le nombre total
   à afficher dans la barre de progression.
3. Remplacer la boucle foreach par `$query->chunk(200, function($companies) use ($scorer, &$stats, $bar) { foreach ($companies as $company) { ... } });`
4. La variable `$stats` doit être passée par référence (&$stats) dans le closure du chunk.
5. La barre de progression `$bar->advance()` doit rester dans la boucle interne.

Contraintes :
- Conserver exactement le même affichage (table de stats, top 5 à la fin)
- Conserver les options --limit, --force, --min-id
- Ne pas modifier la logique de scoring, seulement le mécanisme d'itération
```

---

## T-03 — OpportunityScorer : éliminer les N+1 dans calculateConfidence()

**Priorité :** 🔴 Critique
**Fichiers :** `app/Services/Scoring/OpportunityScorer.php`, `app/Console/Commands/CalculateOpportunityScoresCommand.php`

**Problème :**
Dans `calculateConfidence()`, les appels `$company->procedureTimeline()->count()` et `$company->difficultyReasons()->count()` lancent une requête SQL **par entreprise**. En scoring batch sur 5 000 entreprises = 10 000 requêtes supplémentaires.

**Prompt IA :**
```
Contexte : fichier `app/Services/Scoring/OpportunityScorer.php` dans un projet Laravel 12.

Problème :
Dans la méthode `calculateConfidence()`, ces deux lignes font une query SQL par appel :
  if ($company->procedureTimeline()->count() > 0) $dataPoints++;
  if ($company->difficultyReasons()->count() > 0) $dataPoints++;

Correction :
Remplace ces deux lignes par des vérifications sur les relations déjà chargées en mémoire :
  if ($company->relationLoaded('procedureTimeline') && $company->procedureTimeline->isNotEmpty()) $dataPoints++;
  if ($company->relationLoaded('difficultyReasons') && $company->difficultyReasons->isNotEmpty()) $dataPoints++;

Ensuite, dans `app/Console/Commands/CalculateOpportunityScoresCommand.php`,
vérifie que le `->with([...])` de la requête inclut bien 'procedureTimeline' et 'difficultyReasons'
(ils sont déjà là normalement, juste confirmer qu'ils sont présents).

Contraintes :
- Ne modifier que ces deux lignes dans calculateConfidence()
- Ne pas changer la logique de comptage des dataPoints
- Ne pas changer les seuils de confiance (>= 4 → high, >= 3 → medium)
```

---

## T-04 — Dashboard.tsx : migrer les fetch() vers des props Inertia

**Priorité :** 🟠 Important
**Fichiers :** `resources/js/pages/Dashboard.tsx`, `app/Http/Controllers/Company/CompanyController.php` (ou nouvelle route)

**Problème :**
`Dashboard.tsx` fait deux `fetch()` dans un `useEffect` au chargement de la page alors qu'Inertia est fait exactement pour éviter ça. Cela cause un double round-trip HTTP (page HTML + 2 requêtes AJAX) et un état `loading` inutile.

**Prompt IA :**
```
Contexte : projet Laravel 12 + React 19 + Inertia.js. Fichiers concernés :
- `resources/js/pages/Dashboard.tsx`
- `app/Http/Controllers/Company/CompanyController.php`
- `routes/web.php`

Problème :
Dashboard.tsx charge ses données via deux fetch() dans un useEffect :
  fetch('/api/companies/stats') → statsData
  fetch('/api/opportunites?per_page=10&sort_by=score') → topOpportunities

C'est contraire au pattern Inertia où les données arrivent en props au rendu initial.

Étapes :
1. Dans `routes/web.php`, la route GET '/' pointe vers un closure qui fait `Inertia::render('Dashboard')`.
   La remplacer par un Controller dédié. Créer `app/Http/Controllers/DashboardController.php`
   avec une méthode `index()` qui :
   - Récupère les stats (reprendre la logique de CompanyController::stats() — ou l'appeler)
   - Récupère les top 10 opportunités (reprendre la logique du tri par score)
   - Retourne Inertia::render('Dashboard', ['stats' => ..., 'topOpportunities' => ...])

2. Dans `resources/js/pages/Dashboard.tsx` :
   - Ajouter les props en paramètre de la fonction : `function Dashboard({ stats, topOpportunities }: DashboardProps)`
   - Supprimer entièrement le useEffect et les fetch()
   - Supprimer les useState pour stats, topOpportunities et loading
   - Supprimer le bloc if (loading) { return ... }
   - Adapter les interfaces TypeScript DashboardProps en conséquence

3. Mettre à jour la route dans web.php pour pointer sur DashboardController@index

Contraintes :
- Conserver le même rendu visuel
- Ne pas modifier les autres routes existantes
- Conserver les interfaces TypeScript existantes (DashboardStats, TopOpportunity)
```

---

## T-05 — OpportunitiesController : extraire applyFilters()

**Priorité :** 🟠 Important
**Fichiers :** `app/Http/Controllers/OpportunitiesController.php`

**Problème :**
`exportCsv()` copie-colle exactement les mêmes filtres que `list()`. Si un nouveau filtre est ajouté dans `list()`, il faut penser à le dupliquer dans `exportCsv()` — oubli garanti à terme.

**Prompt IA :**
```
Contexte : fichier `app/Http/Controllers/OpportunitiesController.php` dans un projet Laravel 12.

Problème :
Les méthodes `list()` et `exportCsv()` contiennent des blocs de filtres identiques
(score_min, score_max, level, sectors, departments, effectifs_min, effectifs_max,
health_status, valuation_min, valuation_max, has_valuation, favorites_only, search).

Refactoring :
1. Créer une méthode privée `applyFilters(Builder $query, Request $request): Builder`
   qui regroupe tous ces filtres et retourne le query builder modifié.
   Ajouter l'import `use Illuminate\Database\Eloquent\Builder;` en haut du fichier.

2. Dans `list()`, remplacer les blocs de filtres par un appel `$query = $this->applyFilters($query, $request);`

3. Dans `exportCsv()`, faire de même.

4. Dans `list()`, conserver uniquement la logique de tri et de pagination après l'appel à applyFilters.
   Dans `exportCsv()`, conserver uniquement le `->get()` et la génération CSV après applyFilters.

Contraintes :
- Ne pas changer le comportement des filtres
- Ne pas changer les réponses HTTP retournées
- Ne pas déplacer la logique de tri (sort_by, sort_order) dans applyFilters — elle reste dans list()
```

---

## T-06 — Ajouter les index BDD sur les colonnes filtrées

**Priorité :** 🟡 Moyen
**Fichiers :** nouvelle migration

**Problème :**
Les colonnes `is_target`, `health_status`, `naf_code`, `postal_code` sont utilisées dans presque toutes les requêtes filtrées mais n'ont pas d'index. À 7k lignes c'est encore acceptable, à 50k+ ce sera lent.

**Prompt IA :**
```
Contexte : projet Laravel 12, MySQL 5.7. La table principale s'appelle `companies`.

Créer une nouvelle migration avec la commande :
  php artisan make:migration add_performance_indexes_to_companies_table

Dans cette migration, ajouter les index suivants sur la table `companies` :
- Index simple sur `is_target` (booléen, très filtré)
- Index simple sur `health_status` (enum-like string, très filtré)
- Index composite sur `(is_target, health_status)` (combinaison la plus fréquente)
- Index simple sur `naf_code` (filtres secteur)
- Index simple sur `postal_code` (filtres géographiques)

Sur la table `opportunity_scores` :
- Index simple sur `score` (tri par score)
- Index simple sur `level` (filtre par niveau)
- Index composite sur `(company_id, score)` (join + tri combinés)

Utiliser la syntaxe Laravel Blueprint :
  $table->index('colonne');
  $table->index(['col1', 'col2']);

Implémenter aussi la méthode `down()` qui drop ces index.

Contraintes :
- Ne pas toucher aux colonnes existantes
- Ne pas créer d'index qui existent déjà (siren a déjà un unique index)
```

---

## T-07 — Company model : fusionner annonces() et bodaccAnnouncements()

**Priorité :** 🟡 Moyen
**Fichiers :** `app/Models/Company.php`, `app/Repository/CompanyRepository.php`, `app/Http/Controllers/Company/CompanyController.php`

**Problème :**
`Company` a deux relations identiques pointant vers `BodaccAnnouncement::class` : `annonces()` et `bodaccAnnouncements()`. C'est une source de confusion et les deux sont utilisées à des endroits différents.

**Prompt IA :**
```
Contexte : projet Laravel 12. Fichiers concernés :
- `app/Models/Company.php`
- `app/Repository/CompanyRepository.php`
- `app/Http/Controllers/Company/CompanyController.php`
- Tous les fichiers PHP qui référencent 'annonces' ou 'bodaccAnnouncements'

Problème :
Dans Company.php, deux méthodes font exactement la même chose :
  public function annonces() { return $this->hasMany(BodaccAnnouncement::class); }
  public function bodaccAnnouncements() { return $this->hasMany(BodaccAnnouncement::class); }

Étapes :
1. Utiliser grep pour trouver tous les usages de 'annonces' et 'bodaccAnnouncements'
   dans les fichiers PHP et TSX du projet.

2. Choisir `bodaccAnnouncements` comme nom canonique (plus explicite).

3. Dans tous les fichiers PHP qui utilisent ->annonces, ->with('annonces'), ->has('annonces'),
   ->load('annonces'), ->withCount('annonces') : remplacer par bodaccAnnouncements.

4. Dans Company.php : supprimer la méthode `annonces()`.

5. Dans les fichiers TypeScript/JSX, si la relation est sérialisée en JSON sous la clé 'annonces',
   la clé changera en 'bodacc_announcements' (snake_case automatique d'Eloquent).
   Mettre à jour les interfaces TypeScript dans `resources/js/types/index.ts` et les composants
   qui utilisent `company.annonces`.

Contraintes :
- Faire un grep exhaustif avant de modifier quoi que ce soit
- Tester que la page EntrepriseDetails affiche toujours les annonces
```

---

## T-08 — Auditer et supprimer les modèles/colonnes morts

**Priorité :** 🟡 Moyen
**Fichiers :** `app/Models/ValuationInput.php`, `app/Models/Company.php`, migrations

**Problème :**
- `ValuationInput` model et sa table semblent être des vestiges remplacés par `CompanyValuation`. La relation `valuationInputs()` sur Company semble inutilisée.
- `employees_count` est dans `$fillable` de `Company` en plus de `effectifs` — l'un des deux est probablement un alias mort.

**Prompt IA :**
```
Contexte : projet Laravel 12. Tu dois auditer deux éléments suspects avant de les supprimer.

Audit 1 — ValuationInput :
1. Faire un grep de 'ValuationInput', 'valuation_inputs', 'valuationInputs' dans tout le projet (PHP + TSX).
2. Si aucun résultat en dehors de la définition du modèle et de la migration :
   - Supprimer la méthode `valuationInputs()` dans Company.php
   - Supprimer le fichier `app/Models/ValuationInput.php`
   - Créer une migration `drop_valuation_inputs_table` qui drop la table
3. Si des usages existent, lister les fichiers et ne pas supprimer.

Audit 2 — employees_count vs effectifs :
1. Faire un grep de 'employees_count' dans tout le projet.
2. Vérifier si une colonne `employees_count` existe réellement en BDD (chercher dans les migrations).
3. Si la colonne n'existe pas en migration : supprimer 'employees_count' du $fillable de Company.php.
4. Si la colonne existe mais n'est jamais lue : créer une migration pour la dropper.

Contraintes :
- Ne rien supprimer sans avoir fait le grep exhaustif d'abord
- Documenter brièvement ce qui a été supprimé dans ce fichier TICKETS.md (section résultats)
```

**Résultats (2026-03-06) :**

Audit 1 — ValuationInput → **supprimé** (aucun usage hors définitions) :
- Supprimé `valuationInputs()` de `Company.php`
- Supprimé `app/Models/ValuationInput.php`
- Migration créée : `2026_03_06_000001_drop_valuation_inputs_table`

Audit 2 — employees_count → **colonne droppée** (colonne écrite mais jamais lue) :
- Supprimé `employees_count` du `$fillable` de `Company.php`
- Supprimé les 4 assignments `$company->employees_count = ...` dans `AnnuaireEntreprisesService` et `PappersService`
- Migration créée : `2026_03_06_000002_drop_employees_count_from_companies_table`
- La colonne `effectifs` reste la référence unique pour les effectifs.

---

## T-09 — CompanyController : remplacer les FQCN par des imports

**Priorité :** 🟢 Mineur
**Fichiers :** `app/Http/Controllers/Company/CompanyController.php`

**Problème :**
Le controller utilise des FQCN partout (`\App\Models\Company::`, `\App\Models\OpportunityScore::`, `\App\Models\BodaccAnnouncement::`, `\DB::`) au lieu de `use` en haut du fichier. C'est illisible et non conventionnel.

**Prompt IA :**
```
Contexte : fichier `app/Http/Controllers/Company/CompanyController.php` dans un projet Laravel 12.

Le fichier utilise des FQCN (noms de classes complets avec namespace) directement dans le code,
par exemple : \App\Models\Company::, \App\Models\OpportunityScore::, \DB::

Refactoring :
1. En haut du fichier, après le namespace et les imports existants, ajouter les imports manquants :
   use App\Models\Company;
   use App\Models\OpportunityScore;
   use App\Models\BodaccAnnouncement;
   use Illuminate\Support\Facades\DB;

2. Dans tout le fichier, remplacer chaque FQCN par le nom court correspondant :
   \App\Models\Company:: → Company::
   \App\Models\OpportunityScore:: → OpportunityScore::
   \App\Models\BodaccAnnouncement:: → BodaccAnnouncement::
   \DB:: → DB::

3. Ne modifier aucune logique, seulement les références de classes.

Contraintes :
- Ne pas modifier les méthodes, leur logique ou leurs retours
- Vérifier qu'il n'y a pas de conflit de noms avec les imports déjà existants en haut du fichier
```

---

## T-10 — CompanyQualifier : rendre la logique de priorité explicite

**Priorité :** 🟢 Mineur
**Fichiers :** `app/Services/Company/CompanyQualifier.php`

**Problème :**
La logique de priorité (Liquidation > Redressement > Sauvegarde) fonctionne actuellement grâce à l'ordre des `if`/`break`/`continue`, mais est fragile : elle dépend de l'ordre des annonces dans la liste et le `continue` après judicial_recovery n'est pas intuitif. Si quelqu'un ajoute un type de procédure, la priorité pourrait être cassée silencieusement.

**Prompt IA :**
```
Contexte : fichier `app/Services/Company/CompanyQualifier.php` dans un projet Laravel 12.
Méthode à refactorer : `qualifyFromBodacc()`.

Problème :
La logique actuelle utilise break/continue pour gérer la priorité entre types de procédures.
C'est fragile et difficile à lire. La règle métier est : Liquidation > Redressement > Sauvegarde.
Une liquidation doit toujours "gagner" quelle que soit l'ordre des annonces.

Refactoring :
1. Définir un tableau de priorité numérique :
   private const PRIORITY = ['liquidation' => 3, 'judicial_recovery' => 2, 'collective_procedure' => 1, 'unknown' => 0];

2. Parcourir TOUTES les annonces sans break ni continue.
   Pour chaque annonce, déterminer le type détecté (liquidation / judicial_recovery / collective_procedure / null).
   Si la priorité du type détecté est supérieure à la priorité du statut actuel, mettre à jour la qualification.

3. Supprimer les break et continue dans la boucle foreach.

4. La logique de `is_target = true` suit automatiquement si health_status != 'healthy' et != 'unknown'.

Contraintes :
- Le résultat final doit être identique au comportement actuel pour tous les cas
- Ne pas modifier les constantes LIQUIDATION_KEYWORDS, JUDICIAL_RECOVERY_KEYWORDS, SAFEGUARD_KEYWORDS
- Ne pas modifier la méthode `qualifyAnnouncement()` (elle est séparée)
- Ne pas modifier la méthode `updateCompanyStatus()`
```

---

## Résultats des tickets (à remplir au fur et à mesure)

| Ticket | Statut | Date | Notes |
|--------|--------|------|-------|
| T-01 | Terminé | 2026-03-06 | SQL GROUP BY natif + Cache::remember 1h |
| T-02 | Terminé | 2026-03-06 | chunk(200) + gestion limite manuelle via return false |
| T-03 | Terminé | 2026-03-06 | relationLoaded() au lieu de ->count() — 10 000 queries éliminées |
| T-04 | Terminé | 2026-03-06 | DashboardController + props Inertia, suppression fetch/useState/useEffect |
| T-05 | Terminé | 2026-03-06 | applyFilters() privée + export CSV bénéficie désormais de tous les filtres |
| T-06 | Terminé | 2026-03-06 | Migration 2026_03_06_100003 — 5 index companies + 1 composite opportunity_scores |
| T-07 | En attente | — | — |
| T-08 | En attente | — | — |
| T-09 | En attente | — | — |
| T-10 | En attente | — | — |
