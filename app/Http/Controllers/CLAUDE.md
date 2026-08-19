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
│                      CessionsDetailController  ← fiche individuelle /cessions/{siren}
│                      CessionsEnrichmentController ← POST enrich/sirene + enrich/inpi (bodacc_scan)
│                      ⚠️ SyntheseController : double rôle — index() page Inertia + stats() JSON API
├── ModuleVendeur/     VendeurController ← trait ApiResponds + 6 méthodes Inertia + 2 JSON + extractVendeurFilters() + extractAcquereurFilters()
│                      page()            → 'ModuleVendeur/Dashboard'      (stats, top_vendeurs synchrones — cache 26 h lu sur `vendeur_potentiels`, réchauffé par `vendeur:rebuild-potentiels` cron 00:45 — OPT-V3, ⚠️ pas de Inertia::defer())
│                      vendeurs()        → 'ModuleVendeur/Vendeurs'        (vendeurs paginés, filters, familles, departements, listing_count — comptage listings actifs avec SIREN, Cache::remember 30 min, clé 'vendeur.listing_active_siren_count.v1')
│                      acquereurs()      → 'ModuleVendeur/Acquereurs'      (acquereurs, filters, familles, year — jeu de base caché 90 min via driver `database`, réchauffé par `vendeur:warm-acquereurs` cron 30 min, OPT-V4 §19 ; cold ~12 s/an → warm ~150–220 ms)
│                      vendeurDetail()   → 'ModuleVendeur/VendeurDetail'   (fiche détail vendeur — vendeur prop)
│                      acquereurDetail() → 'ModuleVendeur/AcquereurDetail' (fiche détail acheteur — acquereur prop)
│                      analyse()         → 'ModuleVendeur/Analyse'          (analytics — valide $famille via getDistinctFamilles(), passe aux 3 méthodes repo, props: distribution, score_by_famille, age_dirigeant, top_departements, signaux_mensuel, carte_data, total_scores, total_vendeurs, avg_score, confidence, signal_types, months, familles, filters + **listings_stats** (getListingsStats()) + **ma_news_stats** (maNewsRepository->getStats()) — ces 2 props sont globales, non filtrées par famille)
│                      annonces()        → 'ModuleVendeur/Annonces'         (source: 'bodacc'|'annonces-legales', sub_source: 'jal'|'greffe'|'transentreprise'|'all'. Annonces-légales passe en plus : **listings_map** (getListingsMapData()) + **listings_map_items** (getListingsMapItems()) pour la vue carte. Source bodacc → listings_map=[] et listings_map_items=[])
│                      presseMA()        → 'ModuleVendeur/PresseMA'          (ma_news paginé {source,type_operation,search,page,per_page=20,secteur,is_pme}, stats cache 30 min, secteurs distincts — injecte MaNewsRepository. Sources valides : latribune|google_news_ma|google_news_opa|google_news_pme|maddyness|all)
│                      search()          → JSON GET /api/module-vendeur/search?q= (throttle:60,1 — stratégie cache-first via VendeurRepository::searchVendeurs())
│                      companiesMap()    → JSON GET /api/module-vendeur/companies-map?departments[] (throttle:60,1 — markers individuels zoom ≥ 8)
│                      VendeurEnrichmentController ← 6 endpoints enrichissement : POST enrich/annuaire (throttle:20,1 — crée company auto) + POST enrich/inpi (throttle:10,1) pour vendeurs ET acquereurs + POST enrich/infogreffe (throttle:20,1 — crée company via CompanySynchronizer si absente, appelle InfogreffeService::enrichCompany()) + POST recalculate-score (throttle:10,1 — recharge bodacc_scan + LEFT JOIN companies, appelle VendeurScorer::score(), updateOrInsert vendeur_scores)
├── Settings/          Profile, Password, TwoFactorAuth (Fortify)
├── Concerns/          3 traits réutilisables (voir ci-dessous)
├── CarteController.php       ← carte d'accueil `/` — page Inertia `Carte` (assemble 3 couches dept × famille + `tableData` en `Inertia::optional()`, + source « Marché » SIRENE dans le tableau seul)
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
| `ApiResponds` | `apiSuccess()` / `apiError()` — format JSON standardisé | CarteController (refus d'export en 422), OpportunitiesController, CompanyEnrichmentController, InseeController, ComparaisonController, StatsController, SyntheseController, MesDonneesController, VendeurController, ModuleCessions/* |
| `HandlesVisitorCookie` | Cookie visiteur `ma_visitor_id` (90j) pour les favoris (sans auth) | OpportunitiesController, MesDonneesController |
| `SanitizesCsvOutput` | `sanitizeCsvField()` — prévient l'injection de formule Excel (`=`, `+`, `-`, `@`, TAB, CR) | consommé par `StreamsCsv`, plus appelé directement |
| `StreamsCsv` | `streamCsv($basename, $header, $writer)` — enveloppe commune des exports : nom horodaté, en-têtes HTTP, BOM UTF-8, séparateur `;`, assainissement automatique des champs **texte**. Le `$writer` reçoit un `emit(array $row)` et produit au fil de l'eau (mémoire plate) | CarteController, OpportunitiesController, ModuleCessions/{Entreprises,Comparaison}Controller |

⚠️ **`streamCsv` n'assainit que les `string`** — un nombre passe intact, donc `-42` reste `-42`.
Passer un montant en `(string)` le ferait préfixer d'une apostrophe. Les colonnes numériques
s'émettent **brutes**.

⚠️ **L'échappement est explicitement VIDE** (`fputcsv(..., ';', '"', '')`) : c'est le CSV de la
RFC 4180 — un `"` se double, rien ne s'échappe par `\`. Le défaut historique de PHP est l'antislash,
déprécié en 8.4, et il fait ressortir des `\"` que le tableur affiche tels quels.

⚠️ **Deux des trois exports migrés font un `->get()` sans chunk ni limite**
(`ModuleCessions/EntreprisesController::export` et `ComparaisonController::export`) : exporter toute
l'année 2025 épuise la mémoire — constaté en test. `OpportunitiesController` chunke par 500,
`CarteController` par 1 000. Dette préexistante, non traitée.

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

**⚠️ Données dépendant d'un paramètre dynamique — cacher PAR VALEUR :**
`AnalyticsController::index()` lit `?timeline_months=6|12|24`. ⚡ **OPT-R2 (OPTIMISATION.md §17) — calcul + cache déplacés du controller vers `AnalyticsRepository`** (PATTERNS.md §1/§6). Le controller est mince : il délègue et n'injecte plus que `AnalyticsRepository`.
```php
// ✅ Pattern correct (OPT-R2) — bloc agrégé caché dans le repo, timeline caché PAR VALEUR de months
$data = $this->analyticsRepository->getAnalyticsIndexData();          // Cache::remember(ANALYTICS_INDEX) interne
$data['timelineData']    = $this->analyticsRepository->getTimelineData($timelineMonths); // cache analytics.timeline.v1.{months}
$data['timeline_months'] = $timelineMonths;
$topOpportunities        = $this->analyticsRepository->getTopOpportunitiesData();         // Cache::remember(ANALYTICS_TOP_OPPORTUNITIES)
// puis injection is_favorite per-visiteur (hors cache — donnée per-user)
```
Le paramètre dynamique `timeline_months` (3 valeurs) est géré en **cachant chaque vue séparément** (`analytics.timeline.v1.6|12|24`) — les 3 vues sont préchauffées par `analytics:warm` (cron 30 min, TTL 90 min `CacheKeys::ANALYTICS_TTL`). Pattern identique à OPT-V2 (`getSignauxMensuel`). Le cold path (~2,3 s : `getGeographicData` 850 ms + `getTimelineData` 780 ms hors cache + bloc) ne s'exécute jamais dans une requête utilisateur. Index `bodacc_announcements.date` (migration `2026_06_01_000004`) rend `getTimelineData` index-only (780 ms → 47 ms).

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

**Détection Infogreffe dans `MesDonneesController::formatCompany()` :**
Infogreffe n'a pas de colonne dédiée dans `companies` (pas d'`infogreffe_enriched_at`). La détection passe par un `withCount` scopé sur `financial_data` :
```php
// Dans index() — sur les deux queries (suivies + favoris)
->withCount([
    'financialData as infogreffe_data_count' => fn ($q) => $q->where('source', 'infogreffe'),
])

// Dans formatCompany()
$hasInfogreffe = isset($company->infogreffe_data_count)
    ? $company->infogreffe_data_count > 0
    : $company->financialData()->where('source', 'infogreffe')->exists();

'enrichments' => [
    'annuaire'   => (bool) $company->city,
    'pappers'    => $hasFinancials || $hasOfficers,
    'inpi'       => $hasInpi,
    'infogreffe' => $hasInfogreffe,
],
```
Ne pas ajouter de colonne `infogreffe_enriched_at` sur `companies` — le `withCount` scopé est suffisant et évite une migration.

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
$this->familleSql     = $nafService->buildFamilleSQL('code_naf');             // bodacc_scan (non qualifié)
$this->familleSqlJoin = $nafService->buildFamilleSQL('bodacc_scan.code_naf'); // bodacc_scan (qualifié, JOIN)
$this->companyFamilleSql = $nafService->buildFamilleSQL('naf_code');          // companies (AnalyseSectorielle uniquement)
```
Ne jamais hardcoder les familles NAF dans un controller — toujours passer par `NafService`.

⚠️ **Une famille venue de l'URL se normalise par un helper `familleFiltre()`, jamais par un
`(string) resolveFamille(...)`.** `resolveFamille()` rend `null` sur une valeur inconnue, et
`(string) null` vaut `''` — donc un filtre **retiré**, donc TOUT affiché là où l'utilisateur
demandait quelque chose de précis. Le contrat, écrit sur la méthode du service, est l'inverse :
conserver la valeur telle quelle pour qu'elle ne matche rien. Le helper vit dans
`VendeurController` et `AnalyseSectorielleController` (4 + 2 sites).

ℹ️ **Une seule exception, `VendeurController::analyse()`** : une famille inconnue y retombe
volontairement sur « toutes ». La valeur est réémise dans un `<select>`, et afficher « Toutes
familles » au-dessus de zéro résultat ferait mentir l'écran. Commentée sur place.

⚠️ **Mais le repli ne doit pas être SILENCIEUX** — prop `famille_ignoree` (`familleIgnoree()`).
Un signet sur `?famille=tech_numerique` affichait le périmètre entier avec « Tous les secteurs »
sélectionné : « montre-moi la tech » devenait « montre-moi tout », sans rien à l'écran pour le dire.
Le bandeau nomme le secteur abandonné, et son champ **`raison`** distingue les **deux** causes de
repli : `scindee` propose les filles en un clic, `inconnue` se contente de prévenir. ⚠️ La seconde
manquait — un slug inconnu ne s'étendant qu'en lui-même, il sortait en `null` et repliait donc en
silence, le travers exact que le bandeau existe pour signaler. Ne rien avoir à proposer n'est pas
une raison de ne rien dire. ⚠️ À inclure dans le `only[]` du rechargement partiel, sinon il survit
au changement de secteur.

⚠️ **`AnalyseSectorielleController::page()` expose `famille_slugs`** — la liste RÉSOLUE du filtre
famille. Sans elle, la courbe mensuelle traçait un `dataKey` portant le slug parent, absent des
données : **courbe vide sous trois panneaux corrects**. L'expansion reste côté serveur, le front
traite les slugs comme opaques.

## `SyntheseController` + `ComparaisonController` — délégation au repository (OPT-C2, OPTIMISATION.md §20)

⚡ **OPT-C2 (juin 2026) — calcul + `Cache::remember` déplacés des contrôleurs vers `CessionsRepository`** (PATTERNS.md §1/§2 — zéro agrégation dans le controller). Les deux contrôleurs sont désormais minces : valider l'année/la paire, déléguer.

**`SyntheseController`** injecte uniquement `CessionsRepository` (plus de `NafService`). `index()` délègue à `getSyntheseData($year)` (props `stats`/`carte`/`acquereurs`/`year`) ; `stats()` (JSON) à `getSyntheseStats($year)`. `computeStats()` **supprimé du controller** → `CessionsRepository::getSyntheseStats()` (clé `module_cessions_synthese_{year}` inchangée, TTL 3600 s → 26 h). `getCarte` (non caché, ~12 s/req year=0) enveloppé dans `getSyntheseCarte()`.

**`StatsController::page()`** appelle désormais `$repository->getSyntheseStats($year)` (injection `CessionsRepository`) au lieu de `app(SyntheseController::class)->computeStats($year)` — clé/valeur inchangées, donc la Vue d'ensemble (OPT-CV §13) bénéficie aussi du warm.

**`ComparaisonController`** injecte `CessionsRepository` (plus de `NafService`/`$familleSql`). `page()` délègue à `getComparaisonAvailableYears()` + `getComparaisonAllYearsData()` (vue globale, indépendante de la paire) + `getComparaisonPairData($a,$b)` (cache par paire). `resolveYearPair()`/`resolveYear()` (validation d'entrée) **restent** dans le controller. Les endpoints JSON `kpis()`/`mensuel()`/`secteurs()` délèguent à `getComparaisonPairData()` (gagnent le cache au passage). Les méthodes `computeKpis/Mensuel/Secteurs/AllYearsKpis/AllYearsMensuel/isPartialYear/getAvailableYears` ont été **déplacées dans le repo** (privées). Les endpoints de réconciliation (`stats()`/`sousTypes()`/`export()` + `buildFilteredQuery()` + `ALTARES_REF`/`FORME_MAP`/`TRANCHE_MAP`) **restent** dans le controller (interactifs, filtrés, hors chargement de page). `ApiResponds` conservé.

> ✅ **Quirk `withDot:false` supprimé (août 2026).** Ces deux contrôleurs classaient une partie des codes en « Autres » parce que `withDot: false` échoue sur une colonne pointée. `buildFamilleSQL()` n'a plus de mode : chaque préfixe est émis dans ses deux formes. **10 463 cessions ont changé de famille** (Commerce non alimentaire → Commerce alimentaire / Santé & Pharmacie) — caches bumpés en `.v2`.

> ⚠️ Index couvrant `(type_annonce, code_postal, code_naf)` testé sur `getCarte` → index-only (`Using index`) mais **0 gain** (CASE WHEN famille non-indexable + temporary GROUP BY sur 289k lignes) → **pas ajouté** (comme OPT-R1/R2/V4).

Réchauffés hors requête HTTP par `cessions:warm-marche` (cron 11:50, TTL 26 h). Synthèse cold ~26 s / getCarte ~12 s/req → ~4–80 ms warm ; Comparaison ~13 s/req → ~2 ms warm. Vues filtrées interactives (autre année / autre paire) gardent leur cold (limite assumée, cf. OPT-C1).

**`StatsController` + `SyntheseController` — year=0 (mai 2026) :**
Les méthodes `page()`, `vueEnsemble()` (`StatsController`) et `index()`, `stats()` (`SyntheseController`) acceptent désormais `year=0` comme valeur par défaut ("toutes les années confondues"). Validation : `in_array($year, [0, 2022, 2023, 2024, 2025])`.
- `buildVueEnsembleData(int $year = 0)` : branche `$allYears = $year === 0` — agrégation `SUM(type_annonce = ...)` en une passe pour year=0 (évite le full scan × 5) ; UNION ALL index-optimisé pour year > 0
- `computeStats(int $year)` (depuis OPT-C2 : `CessionsRepository::getSyntheseStats()`) : même pattern `$allYears` — requêtes sans `scan_year` pour year=0, `COUNT(DISTINCT c.id)` pour l'intersection (évite le double-comptage multi-années)
- **Cache keys** : `module_cessions_vue_ensemble_0` et `module_cessions_synthese_0` pour la vue toutes années
- ⚡ **Perf year=0 — index couvrants (juin 2026)** : les agrégations year=0 n'ont pas de filtre `scan_year`, or tous les index composites de `bodacc_scan` commencent par `scan_year` → MySQL faisait un **full table scan** (1,12M lignes avec le JSON `bodacc_raw`) à chaque reconstruction de cache. Migration `2026_06_01_000001_add_vue_ensemble_covering_indexes_to_bodacc_scan` ajoute 3 index couvrants **menés par `type_annonce`** — `(type_annonce, cession_type)` (agrégat `buildVueEnsembleData`), `(type_annonce, sous_type, siren)` (COUNT + DISTINCT siren `computeStats`), `(type_annonce, prix_cession)` (COUNT/SUM prix `computeStats`) → scan index-only (`Using index`). Page cold **~74 s → ~12 s** (warm ~3 ms inchangé). Détail : OPTIMISATION.md §13.

**`CessionsRepository::buildFilteredQuery()` — year=0 (mai 2026) :**
`scan_year` validé contre `[0, 2022, 2023, 2024, 2025]`, défaut `0`. Le filtre `->where('scan_year', $year)` n'est appliqué à la query BODACC que si `$year > 0`. RCS inclus pour `year=0` et `year=2025`.

---

## Cache — `AnalyseSectorielleController` (OPT-C1, voir OPTIMISATION.md §14)

⚡ **Cache + calcul des 5 panels déplacés dans `CessionsRepository` (juin 2026).** `page()` ne contient
plus de `Cache::remember` ni de closure inline — il délègue tout à `CessionsRepository::getAnalyseData($filters)` :
```php
$filters = $this->extractFilters($request);          // → CessionsRepository::normalizeAnalyseFilters()
$data    = $this->repository->getAnalyseData($filters); // Cache::remember interne, clé dynamique par filtres
// $data = ['secteurs','carte','mensuel','naf_codes','age_dirigeants'] (tableau ASSOCIATIF)
```
- **Clé dynamique par filtres** (pas `CacheKeys`) : `analyse_sectorielle.v8.{md5(serialize($filters))}` — construite par `CessionsRepository::analyseCacheKey()`.
- **Préfixe `v8`** — à incrémenter si la structure du tableau caché change (évite un crash de destructuration sur cache stale). Historique : v1→v2 (ajout `age`), v2→v3 (`cession_type`), v3→v4 (acquereurs/signaux migrés Vendeur), v4→v5 (`age_dirigeants`), v5→v6 (avr 2026), v6→v7 (juin 2026 — valeur cachée : liste positionnelle → tableau **associatif** + cache déplacé dans le repository), **v7→v8** (août 2026 — clé `age` retirée + `prix_median` ajouté aux secteurs ; ⚠️ ici ce ne sont pas seulement la structure mais les **VALEURS** qui changent : dédoublonnage + exclusion apports/attributions + reclassement du type d'acte sur `categorie_vente`).
- **TTL = 26 h** (`CessionsRepository::ANALYSE_CACHE_TTL = 93600`) — porté de 1800 s à ≥ 2× l'intervalle du réchauffage quotidien, pour que le cold path (~97 s) ne réapparaisse jamais entre deux warms.
- **`extractFilters()` délègue à `CessionsRepository::normalizeAnalyseFilters()`** — source de vérité unique de la forme canonique des filtres (donc de la clé md5), partagée avec la commande de warm. Sans ça, le md5 divergerait et le warm préchaufferait une autre clé que celle lue par le visiteur.
- **Réchauffage hors requête : commande `cessions:warm-analyse`** (cron 11:45) — `Cache::forget(analyseCacheKey)` + `getAnalyseData()` pour `year=0` + `2022..2025`. Mesuré août 2026 : **227 s** pour les 5 jeux (year=0 seul ~74 s), lecture chaude **< 11 ms**. La vue par défaut + chaque année ne sont **jamais à froid**. Limite assumée : vues filtrées interactivement (famille/dépt) gardent leur cold ~97 s (Étape B / table de stats non faite — voir fiche §14).
- Les endpoints JSON individuels (`secteurs()`, `carte()`, etc.) n'ont pas de cache propre — `getSecteurs`/`getCarte`/`getMensuel` n'ont pas de cache interne (ils ne bénéficient que du cache de `getAnalyseData`).

⚠️ **Ne pas appliquer le pattern `CacheKeys` ici** — la clé dynamique est intentionnelle.

**Panneaux et endpoints supprimés (août 2026, fiabilisation) :**
- Panneau **« Âge de l'entreprise au moment de la cession »** + méthode `ageDistribution()` + route
  `GET /api/module-cessions/analyse/age-distribution` + `CessionsRepository::getAgeDistribution()` :
  l'indicateur calculait `date_publication − dateCreationUniteLegale` sur le SIREN de l'annonce — or
  **ce SIREN est celui de l'ACQUÉREUR** (`siren_acheteur = siren` sur 169 594/169 594 annonces où
  l'acheteur est renseigné), société le plus souvent créée POUR l'opération (« Mise en activité d'une
  société suite à achat », « immatriculation »). La tranche 0-4 ans dominante était un artefact du
  mode de publication BODACC, pas une réalité de marché.
- **Filtres « Période (de → à) »** retirés côté page : doublon avec le sélecteur d'année ET sortie du
  cache préchauffé (toute plage libre = clé md5 inédite → cold ~97 s). `date_min`/`date_max` restent
  supportés par `normalizeAnalyseFilters()` + `buildBaseQuery()` (endpoints JSON), simplement plus
  émis par l'UI.

⚠️ Le panneau **« Profil d'âge des repreneurs »** (ex-« dirigeants cédants ») mesure l'âge du dirigeant
de la société **acheteuse** — libellé corrigé en conséquence. La source BODACC ne donne aucune
information sur le cédant (présent uniquement en texte libre : « Adresse de l'ancien propriétaire »).

⚠️ **`Inertia::lazy()` est deprecated en v2** — ne pas l'utiliser sur du nouveau code. `Inertia::defer()` = auto-fetché par le client Inertia v2 après rendu initial ; `optional()` = manuel sur partial reload explicite. Les panels `acquereurs` et `signaux` de `AnalyseSectorielle` ont été migrés vers Module Vendeur (avr 2026) — plus aucune prop différée dans ce controller actuellement.

---

## `CarteController` — Carte d'accueil (`/`)

Route : `GET /` → `Inertia::render('Carte', [...])`. Injecte `AnalyticsRepository` + `VendeurRepository` + `CompanyRepository`.

Assemble **3 couches** agrégées par `(département × famille)` lues sur des **caches déjà chauds** (passées en props Inertia au chargement initial) :
- **reprises** (toutes les `is_target`, scorées ou non) — `AnalyticsRepository::getCarteOpportunites()` (cache `CARTE_OPPORTUNITES` **v2**, ~213 ms cold) ;
- **vendeurs** — `VendeurRepository::getVendeursByDeptFamille()` (cache `CARTE_VENDEURS` ~133 ms cold) ;
- **annonces** — couche légère (~9 ms), non réchauffée.

⚡ **Couche « Reprises » exhaustive (juin 2026)** : la couche affiche **toutes** les entreprises en procédure (`is_target`), plus seulement les ~34k scorées — la carte donne la vision GÉNÉRALE (le scoring/la valorisation = page de détail du Module Reprise). Côté tableau, `opportunitesTable()` passe `include_unscored => true` à `getPaginatedOpportunities()` (LEFT JOIN, non scorées avec score `null` triées en fin) → cohérent avec les cercles (vérifié 363=363 sur dept 75 × « Conseil & Services B2B »). Le front (`Carte.tsx`/`HomeMap`) était déjà null-safe (score/valorisation → « — »).

⚡ **Prop `tableData` via `Inertia::optional()`** (toggle « Tableau » + drill-down carte) : calculée **uniquement** lors d'un partial reload explicite `only:['tableData']` — déclenché côté React quand l'utilisateur ouvre le tableau, change de couche, filtre, pagine **ou clique un cercle (drill-down)**. **Jamais au chargement initial.** Cohérent avec la note ci-dessus (`Inertia::lazy()` deprecated → `Inertia::optional()` = manuel sur partial reload, ≠ `Inertia::defer()` auto-fetché). Selon la couche active, `tableData` réutilise `CompanyRepository::getPaginatedOpportunities()` / `VendeurRepository::getVendeursPotentiels()` / `VendeurRepository::getListings()`, puis mappe chaque ligne dans une shape uniforme `{siren, name, location, dept, score, level, url, external?, badge?, lat, lng}` **+ champs d'enrichissement optionnels selon la couche (juin 2026)** — tous **déjà chargés** par les méthodes repo, donc **aucune requête supplémentaire** (reprises : `valuation` eager-loaded par `buildOpportunityQuery`, `effectifs`, `health_status` ; vendeurs : `valuation`, `effectifs`, `signals`=nb_signaux, `age`=age_dirigeant ; annonces : `price`=prix_demande, `date`=date_publication, `motif`=motif_cession, `dept`=`dept_canonical`).

**Colonnes propres à chaque couche (août 2026)** : les 3 table-builders exposent désormais tout ce que leur requête ramène déjà, au lieu d'une shape commune tronquée. Ajouts (**aucune requête supplémentaire** — champs déjà en mémoire) :

| Couche | Champs ajoutés | Origine |
|---|---|---|
| reprises | `sector` (famille via `NafService::famille`), `naf_code`, `date` (= `procedure_date`), `legal_form` | colonnes de `companies` (`SELECT companies.*`) |
| vendeurs | `sector` (= `famille`), `naf_code`, `signal_types`, `date` (= `dernier_signal`), `dirigeant`, `dirigeant_role`, `en_dissolution`, `has_listing`, `health_status` | ligne `vendeur_potentiels` (`getVendeursPotentiels` — `famille`/`en_dissolution` ajoutés à son `through()`) |
| annonces | `sector` (= `secteur_raw`), `effectifs`, `valuation`, `ca_min`/`ca_max`, `listing_url` | déjà `SELECT`ionnés par `getListings()`, **jetés au mapping** jusqu'ici |

⚠️ `legal_form` est filtré : la colonne contient tantôt un libellé (« SAS, société par actions simplifiée », via l'Annuaire) tantôt un **code catégorie juridique INSEE nu** (« 5710 », via SIRENE) — un code seul n'apprend rien, il est remplacé par `null`.

**Colonne « CA » — `attachFinancials()` (août 2026)** : helper privé appelé dans `wrapTable()`, en parallèle d'`attachCoords()`. Attache `revenue` + `fiscal_year` (dernier exercice déposé) via **une seule requête** `CompanyRepository::getLatestFinancialsBySirens()` sur les ≤ 15 SIREN de la page. Mesuré **< 3 ms**. Couverture : 30,6 % des reprises (10 781/35 254), marginale sur vendeurs et annonces — affiché « — » plutôt que masqué, l'absence de comptes déposés étant elle-même une information. ⚠️ Attaché après pagination → colonne **non triable** (absente de `SORTABLE`).

**Catégories cochées = filtre du tableau, liste fusionnée (août 2026)** : les chips « Reprises / Vendeurs / Annonces » sont des **cases à cocher dans les deux vues** (elles ne sélectionnaient qu'une couche à la fois côté tableau) et pilotent le même état que la carte. Paramètre **`tabs[]`** (l'ancien `tab` reste accepté) ; aucune valeur → les trois, comme au chargement.

- **Une seule catégorie** → `layerRows()` : colonnes propres à la couche, tri et pagination servis par son repository (chemin historique, le plus riche).
- **Plusieurs** → `mergedRows()` : une liste unique, colonnes communes, chaque ligne portant son `layer`. Total = somme des totaux par couche (vérifié sur les 7 combinaisons).

**Pagination par fusion** — même stratégie que `ModuleCessions\EntreprisesController` : chaque couche remonte ses `page × 15` premières lignes **déjà triées par son index**, puis fusion en mémoire. Trois pièges rencontrés, tous corrigés et vérifiés à l'exécution :

| Piège | Symptôme | Correctif |
|---|---|---|
| `paginate()` résout la page depuis la **requête HTTP**, pas depuis nos paramètres | à la page 4, la couche Reprises remontait ses lignes **180-240** au lieu des 60 premières | `Paginator::currentPageResolver()` dans `opportunitesTable()` |
| Un `usort` global **ne reproduit pas l'ORDER BY de MySQL** (collation `utf8mb4` sur ponctuation/accents, gardes de valeurs manquantes propres à chaque repo) | **49 lignes en double** sur 8 pages, tri par nom croissant | `mergeSorted()` = **k-way merge** de listes déjà triées : chaque couche est consommée dans son ordre SQL, donc ajouter des lignes en fin ne change aucune décision antérieure |
| Branches de tri **sans tie-break** dans `getPaginatedOpportunities` | ordre des ex-aequo non garanti, variable selon la taille de page (bug latent **aussi sur la page Opportunités**) | `->orderBy('companies.siren')` sur toutes les branches |

**Compteurs des cases à cocher (`counts`)** : chaque catégorie affiche son nombre de résultats **pour les filtres courants**, y compris celles qui sont décochées — pour que l'utilisateur voie ce que cocher lui apporterait. Calculés par `layerCounts()` uniquement quand le paramètre **`counts=1`** est présent (envoyé par la vue Tableau seule) : le drill-down de la carte passe par le même endpoint mais affiche les compteurs déjà en props, deux requêtes y seraient perdues. Les totaux des catégories déjà rendues sont réutilisés ; les autres passent par `layerCount()`.

⚠️ **Les reprises comptent via `CompanyRepository::countOpportunities()`**, pas via une pagination sur une ligne : `getPaginatedOpportunities(perPage: 1)` paierait le tri complet (LEFT JOIN `opportunity_scores` + filesort sur 35 000 lignes) pour un simple total — **327 ms contre 26 ms**. Mesuré après correctif : une seule catégorie cochée = **120 ms** compteurs compris (contre 463 ms avant).

⚠️ **Ces compteurs diffèrent de ceux des chips en vue carte, et c'est voulu** : la carte ne compte que les entités **localisables** (celles qui ont un département) et n'applique ni la recherche texte ni les codes NAF — d'où 33 299 reprises sur la carte contre 35 253 dans le tableau.

**Exclusion de la couche Annonces — `excludesAnnonces()` est la SOURCE UNIQUE de la règle.** Un filtre secteur, code NAF, effectifs **ou âge du dirigeant** retire les annonces (`listings` n'a pas de code d'activité — 57 sur 501 en ont un atteignable — son effectif n'est connu que sur 21 lignes et l'âge de son dirigeant sur 3) : elles sortent de `tabs` (`buildTableData`) **et** leur compteur tombe à 0 (`layerCounts`).

⚠️ Ces deux endroits ont d'abord porté chacun leur copie de la condition, et elles ont divergé : le filtre effectifs manquait côté compteurs, si bien que la case « Annonces » annonçait **488 résultats sur une catégorie déjà retirée de la liste**. Ne pas réintroduire de test local — appeler `excludesAnnonces($filters)`.

**Pagination du tableau** : le payload porte `current_page`, `last_page`, **`per_page`** (exposé août 2026 pour que le front alimente `PaginationState` sans recopier la constante) et `depth_capped`. Sauts de page non consécutifs (1, 3, 7, 12, 20) vérifiés **sans aucun doublon** — le k-way merge est déterministe par page, il ne dépend pas d'une navigation séquentielle.

**Taille de page (`per_page`, août 2026)** — sélecteur **15 / 50 / 100**, whitelisté par `TABLE_PER_PAGE_OPTIONS` (la valeur finit dans un `LIMIT` et dimensionne le travail de la fusion ; toute autre valeur retombe sur 15).

⚠️ **La borne de profondeur de la fusion s'exprime en LIGNES, pas en pages** (`MERGE_MAX_ROWS = 3000` — remplace `MERGE_MAX_DEPTH = 200`). À la page P chaque couche remonte `P × perPage` lignes : un plafond en pages donnerait trois budgets de travail différents selon le sélecteur — à 100/page, 200 pages vaudraient **20 000 lignes par couche**. En lignes le budget est constant, `last_page` vaut 200 à 15/page, **60 à 50, 30 à 100**. Une page demandée au-delà retombe sur la dernière atteignable (jamais une liste vide).

Mesuré (fusion des 3 couches, 217 283 lignes) : page 1 ~620–780 ms, **dernière page atteignable ~1,5 s dans les trois tailles** — c'est exactement ce que garantit le budget en lignes. Mono-couche : 480 ms (15/page) à 578 ms (100/page), sans borne (`last_page` suit `total / per_page`). 15 combinaisons taille × tri vérifiées sans doublon.

⚠️ **Piège de vérification** : ne pas dédupliquer sur `(layer, siren, name)` pour tester la pagination. Les annonces Transentreprise n'ont pas de SIREN et leurs titres se répètent (« SALON DE COIFFURE MIXTE » ×3, communes et dates différentes) → **faux doublons**, qui font croire à une régression du merge. Utiliser `url`, qui identifie réellement la ligne.

**Filtre effectifs (`eff_min` / `eff_max`, août 2026)** — deux bornes libres (le front propose des tranches, le contrôleur n'en dépend pas), validées par `positiveIntOrNull()` : non numérique, vide, `0` ou négatif → **pas de borne** (et non « borne à 0 », qui ne renverrait plus rien) ; plafonnées à `TrancheEffectif::maxPlausible()`. Propagées à `opportunitesTable` (→ `CompanyRepository`, filtres `effectifs_min`/`max` déjà supportés) et `vendeursTable` (→ `VendeurRepository`, filtres **ajoutés**), ainsi qu'au comptage dédié `countOpportunities()`.

⚠️ **`effectifs = 0` signifie « non renseigné », pas « aucun salarié »** — 19 351 reprises (55 %) et 71 % des vendeurs. Les tranches du front partent donc toutes de 1 ; `VendeurRepository` ajoute en plus une garde `> 0` sur un filtre qui ne poserait qu'un maximum. Couverture réelle : **reprises 45,1 %, vendeurs 29,0 %, annonces 4,2 %** — d'où l'exclusion des annonces (le filtre rejoint `$sectorFiltered`, même règle que secteur/NAF : pas de mélange entre lignes filtrées et non filtrées) et l'avertissement affiché côté front.

⚠️ **Ne filtre pas les cercles de la carte** : les agrégats cachés sont par (département × famille), sans dimension effectifs. Comme les codes NAF, il porte sur le tableau **et sur le drill-down** (le détail suit le tableau, pas le cercle).

Vérifié à l'exécution : la somme des 6 tranches vaut **exactement 15 902** = les reprises à effectif connu (ni trou ni recouvrement) ; combiné à secteur / NAF / département / fraîcheur, 242–484 ms ; total fusionné = somme des couches (1 730 + 7 393 = 9 123) ; pagination filtrée sans doublon.

**Filtre âge du dirigeant (`age_min` / `age_max`, août 2026)** — deux bornes libres validées par `ageBoundOrNull()` : non numérique ou vide → **pas de borne** ; une valeur hors [18, 110] est **ramenée dans l'intervalle** plutôt que rejetée (un `age_max=200` bricolé dans l'URL doit rendre la même liste qu'une absence de borne, pas une liste vide). Propagées à `opportunitesTable` (→ `CompanyRepository`, filtre **ajouté**), `vendeursTable` (→ `VendeurRepository`, `age_min`/`age_max` déjà supportés sur la colonne indexée `age_dirigeant`) et au comptage `countOpportunities()`.

⚠️ Rejoint `excludesAnnonces()` : l'âge du dirigeant d'une annonce n'est atteignable que sur **3 lignes sur 501** (0,6 %). Comme les codes NAF et les effectifs, il **ne filtre pas les cercles** de la carte (agrégats par département × famille) mais porte sur le tableau **et sur le drill-down**.

⚠️ Couverture : **89 % des reprises, 72 % des vendeurs** — deux fois mieux que l'effectif (45 % / 29 %). Le front l'affiche quand le filtre est actif.

**Colonne « Dirigeant » — `attachDirigeants()` (août 2026)** : helper privé appelé par `enrichRows()`, en parallèle d'`attachCoords()` et `attachFinancials()`. Attache `dirigeant`, `dirigeant_role` et `age` via **une seule requête** `CompanyRepository::getActiveOfficersBySirens()` — mesurée **4 ms** pour une page de 15, 12 ms à 100. Comble un trou d'affichage : la date de naissance des dirigeants est en base depuis l'import INPI RNE et couvre **89 % des reprises**, mais la couche Reprises ne la lisait pas (seuls les vendeurs affichaient un âge, servi par `vendeur_potentiels`).

⚠️ **N'écrase jamais une valeur déjà posée par la couche** (même règle qu'`attachCoords()` depuis août 2026). Les vendeurs portent l'âge figé au rebuild nocturne ; le recalculer depuis `company_officers` ferait diverger la valeur affichée de celle sur laquelle le filtre **et le score** ont porté.

⚠️ **Le test est `layerKnowsAge()` = `array_key_exists('age', $row)`, PAS une garde sur la valeur.** Contrat : *une couche qui connaît l'âge pose la clé, même à `null`* — `vendeursTable` la pose toujours, `opportunitesTable` et `annoncesTable` jamais. Une garde `($r['age'] ?? null) === null` ne distingue pas « clé absente » de « clé à null » et écrasait l'âge des **814 vendeurs** dont `age_dirigeant` est NULL alors qu'un dirigeant daté existe dans `company_officers`. Conséquence mesurée sur le SIREN 844082917 : la ligne affichait **« 55 ans » + badge « Approche de la zone de cession »** pour une entreprise dont `AgeDirigeantCriterion` a renvoyé **0/30 « Âge dirigeant inconnu »** — le badge contredisait le score de la même ligne — et filtrer sur 55-59 la faisait disparaître, `VendeurRepository` filtrant sur `age_dirigeant`.

⚠️ **Une date implausible ne fait pas perdre le NOM.** Les candidats dont `AgeDirigeant::fromBirthDate()` renvoie `null` ne sont pas écartés mais poussés en fin de tri (`sortByDesc($o['age'] ?? -1)`) : 10 reprises n'ont que des dirigeants à date aberrante (1900, 2023) et affichaient « — » alors que leur nom est connu.

⚠️ **Choix du dirigeant quand il y en a plusieurs** (1,4 % des reprises, jusqu'à 7) : **celui qui tombe dans la tranche filtrée s'il en existe un, sinon le plus âgé**. Sans cette règle, une ligne retenue par le filtre (`EXISTS` : *au moins un* dirigeant dans la tranche) pouvait afficher l'âge d'un **autre** dirigeant, hors tranche — une ligne qui contredit son propre filtre. Vérifié à l'exécution sur un SIREN à 3 dirigeants (60/40/40 ans) : sans filtre → 60 ans, filtre 18-49 → 40 ans, filtre 60-70 → 60 ans, et **0 ligne hors tranche sur les 15 d'une page filtrée**.

⚠️ **Le libellé de fonction passe par `App\Support\RoleDirigeant::label()`**, pas par `InpiEnrichmentService::mapRoleCode()`. La table de correspondance y était enfermée dans un service qui **construit un connecteur Saloon vers l'API INPI** : coupler le contrôleur de la page d'accueil à un service d'enrichissement pour traduire 6 codes n'avait pas de sens. ⚠️ **Ce n'était pas un problème de perf** — mesuré à 0,004 ms par instanciation — mais de couplage. `mapRoleCode()` subsiste et délègue (contrat « jamais `null` » préservé, `parseCompanyData()` l'appelle toujours). Même mouvement que `TrancheEffectif`, sorti d'`AnnuaireEntreprisesService`.

⚠️ **Les clés `dirigeant`/`dirigeant_role`/`age` sont posées même quand il n'y a rien à attacher** : une ligne dont la clé manque et une ligne dont l'âge est inconnu doivent se lire pareil côté front (les annonces sans SIREN tombaient dans le premier cas). ⚠️ Attaché après pagination → colonne **non triable** (absente de `SORTABLE`), comme le CA.

**Signatures des 3 constructeurs de table (août 2026)** — `opportunitesTable()` / `vendeursTable()` / `annoncesTable()` prennent désormais **le tableau `$o`** que `layerRows()` reçoit déjà (filtres + `page`/`perPage`/`sortKey`/`sortDir`), au lieu de paramètres positionnels. Elles en atteignaient **11**, et chaque nouveau filtre en ajoutait deux (`eff_min`/`eff_max`, puis `age_min`/`age_max`) sur trois méthodes et autant d'appels — illisible et propice aux arguments décalés. Aucun autre appelant que `layerRows()`.

**Recherches enregistrées (`savedSearches`, août 2026)** — jeux de filtres nommés, rejouables en un
clic. Prop **per-visiteur, hors cache** (comme l'injection `is_favorite` d'`AnalyticsController`) :
la mettre dans les agrégats réchauffés par `carte:warm` la partagerait entre tous. Écritures par
`SavedSearchController` (`POST`/`PATCH`/`DELETE` → `back()`, pas d'endpoint JSON — Inertia rafraîchit
la prop et porte le CSRF). Propriété vérifiée **par ligne** (`session_id`), 404 et non 403.

⚠️ **`peekVisitorId()` et non `getVisitorId()` en lecture** : ce dernier POSE un cookie. L'appeler au
chargement de `/` en poserait un à tout visiteur, y compris à qui n'enregistrera jamais rien — le
cookie n'est créé qu'au premier écrit.

⚠️ **C'est la QUERY STRING qui est stockée, jamais une URL** : une URL fournie par le client puis
re-naviguée est un open-redirect. La page est reconstruite comme `route('home') + '?' + query`.
Les VALEURS ne sont pas revalidées au stockage mais **au rejeu**, par ce contrôleur (whitelists
`LAYERS` / `TABLE_PER_PAGE_OPTIONS` / `SORTABLE`, bornes `positiveIntOrNull()` / `ageBoundOrNull()`) —
une recherche rejouée traverse exactement le chemin d'un filtre posé à la main. Recopier ces règles
dans `SavedSearchRequest` créerait la deuxième source de vérité qui a déjà fait annoncer
« 488 résultats » sur une catégorie retirée de la liste (cf. `excludesAnnonces()`).

⚠️ **Le front envoie les cases RÉELLEMENT COCHÉES dans `tabs`, pas les catégories effectivement
listées.** L'exclusion des annonces sous filtre secteur/NAF/effectif/âge est appliquée **ici**
(`excludesAnnonces()`, dans `buildTableData` ET `layerCounts`) : le front n'a pas à la pré-appliquer
à la requête. Il l'a fait jusqu'en août 2026, et comme ce `tabs` finit dans l'URL puis dans une
recherche enregistrée, la case « Annonces » revenait **décochée** au rejeu — une conséquence
d'affichage transformée en choix de l'utilisateur.

⚠️ **Le paramètre `view` (`carte` | `tableau`) est ignoré par ce contrôleur** — c'est un réglage
d'affichage porté par l'URL pour que `Carte.tsx` rouvre la bonne vue. Il est dans `ALLOWED_PARAMS`
de `SavedSearchRequest` : sans lui, une recherche enregistrée depuis la carte se rouvrait dans le
tableau.

### Export CSV de la sélection — `GET /export.csv` (name `home.export`, août 2026)

`exportCsv()` rend la **sélection entière** du tableau, pas la page affichée : mêmes couches cochées,
mêmes filtres, même tri. Sous `throttle:10,1` — la route `/` n'en a pas, mais un export vaut jusqu'à
80 requêtes SQL.

⚠️ **`tableOptions()` est la SOURCE UNIQUE de lecture des filtres**, extraite de `buildTableData()` et
partagée avec lui. Miroir de `filterParams` côté front, qui joue le même rôle. Ne pas relire les
paramètres HTTP ailleurs : c'est exactement le doublon qui a fait diverger `excludesAnnonces()`.

⚠️ **Les couches sont écrites l'une APRÈS l'autre, pas entrelacées comme à l'écran.** Reproduire le
k-way merge imposerait de tenir `EXPORT_MAX_ROWS × nb_couches` lignes en mémoire, alors que php-fpm
tourne à **128 Mo en prod** (dette §9 Infra du `CLAUDE.md` racine). La colonne « Catégorie » rend le
groupement lisible, et un CSV se retrie dans le tableur. Conséquence assumée : le fichier n'est pas
ligne-à-ligne identique à l'écran en vue fusionnée.

⚠️ **`EXPORT_CHUNK = 1000` arbitre entre mémoire et `OFFSET` profonds, et les deux comptent.**
Mesuré sur 10 000 lignes : un lot de **500** met le Marché à **15,3 s** (offsets cumulés = 95 000
lignes lues) ; un lot de **2 000** fait grimper les reprises à **48 Mo** (modèles Eloquent hydratés).
1 000 tient les deux — Marché 2,5 s, reprises +26 Mo. Ne pas « arrondir » cette valeur sans re-mesurer
les deux côtés.

`EXPORT_MAX_ROWS = 25000` est un plafond **global, toutes couches confondues** — distinct de
`MERGE_MAX_ROWS` (profondeur de fusion, par couche).

⚠️ **C'est une borne de TEMPS, pas de mémoire.** Le streaming tient 45 Mo quel que soit le volume ;
c'est l'`OFFSET` profond qui coûte, et il croît plus vite que le volume. Mesuré sur le Marché :
**10 000 → 4,2 s · 25 000 → 10,7 s · 50 000 → 30,6 s**. Relever le plafond suppose de traiter la
pagination profonde d'abord, sinon on échange un refus explicite contre un timeout php-fpm/nginx —
c'est-à-dire une erreur serveur à la place d'un fichier.

⚠️ **Au-delà du plafond l'export est REFUSÉ, il n'est plus tronqué** (`422` + `apiError`). Le total
est donc compté **avant** de streamer : une fois les en-têtes HTTP partis, on ne peut plus refuser,
le navigateur aurait déjà un fichier tronqué en main. Le coût (~1 requête par couche) est assumé —
l'export est une action ponctuelle et explicite, contrairement aux compteurs de la vue Tableau que
`skipsCount()` protège de la frappe au clavier.

⚠️ **Le garde-fou `$written >= EXPORT_MAX_ROWS` de la boucle tronque encore en SILENCE** — il ne
sert que si le comptage préalable sous-estime, ce qui n'est atteignable que par le cache 24 h du
compteur Marché (le stock SIRENE ne bouge qu'à l'import mensuel, donc l'écart est borné et rare).
Le retirer exposerait à un export non borné ; le rendre bavard supposerait de pouvoir refuser après
le premier octet, ce que HTTP ne permet pas. Laissé tel quel, en connaissance de cause.

⚠️ **Le plafond a été choisi sur les chiffres du MARCHÉ ; les reprises coûtent deux fois plus.**
Mesuré à 25 000 lignes, la limite exactement : **reprises 18,9 s · Marché 10,7 s · vendeurs 1,9 s**
(mémoire plate, 67 Mo). Les reprises hydratent des modèles Eloquent avec leurs relations là où les
deux autres lisent des lignes plates. 18,9 s passe sous le `max_execution_time` par défaut de
php-fpm (30 s), mais sans marge confortable : **re-mesurer les reprises** avant tout relèvement du
plafond, pas seulement le Marché.

⚠️ **Le plafond n'est PAS annoncé passivement à l'écran.** Une mention « Export limité aux 10 000
premières lignes » a existé quelques heures puis a été retirée : elle s'affichait en permanence sur
la source Marché (613 617 lignes sur le seul département 75), pour un cas qui ne concerne pas la
recherche ciblée que l'export sert. C'est le refus au clic qui informe, pas une étiquette. Ne pas
la réintroduire sans demander.

⚠️ **`with_market=1` AJOUTE le Marché aux couches cochées — c'est la seule entorse à son
exclusivité, et elle ne vaut QUE pour l'export.** Elle est possible parce que l'export écrit les
couches l'une après l'autre : il n'y a ni fusion ni tri commun où son volume (23× les autres
réunies) et sa date de création fausseraient l'ordre. `MARKET_LAYER` reste hors de `LAYERS`, donc le
tableau, `mergedRows()` et les agrégats de la carte ne peuvent toujours pas le voir. Le paramètre
respecte `excludesActives()` : un filtre d'âge écarte le Marché même si la case est cochée.

⚠️ **Le Marché n'est pas enrichi ici non plus** — même raison qu'à l'écran. Ses colonnes Dirigeant,
Âge, CA et Exercice sortent donc vides, et c'est correct : SIRENE ne porte aucun dirigeant.

⚠️ **La colonne « Fiche Pappers » est CALCULÉE, pas stockée** — `App\Support\PappersUrl::forSiren()`.
La fiche publique Pappers est indexée par **SIREN** (9 chiffres), jamais par SIRET (qui désigne un
établissement) : `/entreprise/305147498` répond 301 vers `/entreprise/acecor-cotep-305147498` puis
200, donc le slug n'a pas à être calculé. Rien à voir avec `PappersConnector` (API payante jamais
activée, §11) — c'est le site public, gratuit et sans clé. Vide quand le SIREN manque : mesuré
**1 314 annonces sur 1 645** (Transentreprise n'en résout aucun), contre 0 sur les reprises.

⚠️ **Téléphone et Email sont deux colonnes RÉSERVÉES, vides partout.** Aucune source branchée ne
publie de coordonnées de contact — vérifié sur les 70 migrations et les 23 modèles. Elles existent
pour que le gabarit de colonnes ne bouge pas le jour où une source arrivera. Ne pas les retirer en
croyant à un oubli.

⚠️ **`postal_code` a dû être ajouté au payload de deux couches seulement.** `opportunitesTable()`
n'exposait que `dept` (dérivé), et `activesTable()` ne mappait pas la colonne pourtant SELECTionnée
par `SireneRepository`. Les deux autres couches n'ont PAS de code postal :
`vendeur_potentiels.code_postal` est un code **département** (`char(2)`, §8.5) et `listings` n'a
qu'un `departement`. D'où **deux colonnes distinctes** dans l'export, `Code postal` et `Département`.

Mesuré (10 000 lignes, plafond atteint) : vendeurs 0,75 s / 44 requêtes · Marché 2,5 s / 22 requêtes ·
reprises 8 s / 88 requêtes (modèles Eloquent). Sélection étroite (dept 25 + secteur) : 84 ms.

### Source « Marché » — le stock SIRENE dans le tableau (août 2026)

Quatrième source **du tableau seulement** : `sirene_entreprises` (4,3 M de sociétés actives), servie
par `SireneRepository`. Elle répond à « qui occupe ce marché », pas à « quoi reprendre ».

⚠️ **`MARKET_LAYER = 'actives'` est volontairement HORS de `LAYERS`, et EXCLUSIVE.** Demandée dans
`tabs[]`, elle est la seule listée (`buildTableData`). Trois raisons mesurées, et la constante
`LAYERS` reste à 3 pour que ce soit **structurel** — ni `mergedRows()`, ni `mergeSorted()`, ni les
agrégats de la carte ne peuvent la voir, même par accident :

| | |
|---|---|
| **Volume** | 4,3 M contre 188 k pour les trois autres réunies : sur tout tri partagé elle occupe la totalité des premières pages |
| **Doublons** | une société active peut être simultanément vendeur potentiel — les 3 couches historiques, elles, ne se recoupent pas |
| **Date** | sa seule date est la **création** de l'entreprise ; les autres datent un **événement** (procédure, dernier signal, publication). Les trier ensemble sur `date` compare deux choses différentes |

⚠️ **Tri par défaut : `effectif_approx DESC`**, et non `date_creation desc` comme sur
`/entreprises-actives`. Les deux autres candidats ont été mesurés puis écartés — chacun ouvre sur des
dizaines de pages illisibles, pour une raison propre au stock INSEE :
`date_creation desc` → **617 dates de création dans le FUTUR** (max 24/07/2027), ~40 pages
d'entreprises qui n'existent pas encore ; `raison_sociale asc` → **972 raisons sociales commencent
par une ponctuation** (« - = 3D SIS = - »), ~65 pages avant « A ». L'effectif décroissant répond en
plus à la question de la vue : filtré sur Tech & Numérique × Paris, la page 1 donne Accenture,
Altran, France Télévisions, SFR. Aucune ligne n'est masquée, les deux autres tris restent à un clic.
Il n'exige **aucune garde** « valeurs manquantes en fin » (en décroissant, les 73 % de lignes à 0 se
rangent d'elles-mêmes en queue) → l'index reste utilisable, mesuré **20 ms**.

⚠️ **Le Marché n'est PAS enrichi** : `buildTableData` saute `enrichRows()` sur cette source. CA,
dirigeant et coordonnées n'y sont ni affichés (colonnes propres au stock) ni exploités (pas de couche
carte, donc pas de drill-down). Mesuré au `QueryLog` : **2 requêtes par page au lieu de 5**.

⚠️ **`excludesAnnonces()` a été généralisée en `excludedLayers()`** — toujours la SOURCE UNIQUE de la
règle, appliquée par `buildTableData` ET `layerCounts`. Le Marché en sort dès qu'un filtre **d'âge du
dirigeant** est posé (`excludesActives()`) : SIRENE ne contient aucun dirigeant. Les autres filtres
s'y appliquent tous — secteur et NAF à 100 %, département à 78,1 %, effectif à 26,7 %, recherche à 100 %.

⚠️ **`skipsCount()` — une catégorie trop coûteuse à compter n'est pas renvoyée du tout.** Le compteur
du Marché est un `COUNT(*) … LIKE '%…%'` sur 4,3 M de lignes (~1,2 s) et **chaque préfixe frappé est
une clé de cache inédite** : le cache ne protège de rien pendant la saisie. Mesuré avant correctif :
**2 426 / 2 259 / 2 315 / 2 281 ms** par frappe débouncée contre 519 ms une fois la clé chaude — la
vue par défaut de la page 4,4× plus lente tant qu'on tape. La clé est donc **absente** de `counts`
sous recherche texte (le front n'affiche alors aucun nombre), et le type est `Partial<Record<…>>`.
Ce n'est pas qu'un arbitrage de perf : « la taille du marché » a un sens pour un périmètre
(secteur × département), pas pour le mot « boulangerie ». ⚠️ La catégorie **affichée** tire son total
du rendu (`$known`) : chercher un nom DANS le Marché affiche bien son total.

Compteurs de périmètre (secteur / dept / NAF / effectif) : 150-350 ms, puis **cachés 24 h**
(`CacheKeys::CARTE_ACTIVES_COUNT_PREFIX` + md5 des filtres, TTL `ENTREPRISES_ACTIVES_TTL` — le stock
ne bouge qu'à l'import mensuel).

**Filtre « Fraîcheur » → `creee_apres`**, donc la date de **création** : « 30 jours » signifie ici
« immatriculée dans les 30 derniers jours ». Sémantique différente des trois autres couches, assumée
et étiquetée côté front (« créée »). C'est la seule date que le stock porte.

**Colonnes** : Entreprise · SIREN · Localisation · Secteur · Effectif (libellé de tranche INSEE) ·
Forme · Catégorie · Créée le. ⚠️ **Ni score, ni valorisation, ni CA, ni dirigeant** — SIRENE est un
registre d'IDENTITÉ, il ne les contient pas. Même doctrine que le module `/entreprises-actives`.

⚠️ **`canonicalDept()`** convertit `2A`/`2B` (écriture INSEE) en `20` (code canonique de la carte et
de `departmentCoordinates`) : sans lui, une ligne corse n'a pas de centroïde côté front. Réciproque
de `SireneRepository::expandDepartements()`, qui fait la conversion sur le filtre.

Mesuré : vue par défaut **140 ms**, filtrée 113-137 ms, page 20 **11 ms**, 100 lignes/page 65 ms.
Non-régression des 3 couches historiques vérifiée **byte-identique** sur 19 cas (totaux, `last_page`,
tri appliqué, SIREN de la page, compteurs).

**Sentinelle « aucune case cochée »** : un tableau vide disparaît de la requête HTTP, et le backend le lirait comme « paramètre absent » → les trois catégories. Le front envoie donc `tabs: ['aucune']` ; côté serveur, un paramètre **présent mais sans couche valide** donne une liste vide (`$tabs = []`) tandis qu'un paramètre **absent** garde le repli sur les trois. Les compteurs restent calculés dans les deux cas.

`MERGED_SORTABLE` ne retient que les critères présents dans les **trois** couches (`staff` et `signals` en sont exclus — pas d'équivalent sur les annonces). Tri par défaut : **`date`** — seul critère renseigné à 100 % partout. `MERGE_MAX_ROWS = 3000` borne la profondeur en **lignes remontées par couche** (le coût croît avec la page ET avec la taille de page) ; au-delà, `depth_capped` invite à affiner les filtres.

⚠️ **Invariant « valeurs manquantes en fin », documenté sur `sortValue()`** (août 2026). Les **trois** repositories poussent désormais les valeurs manquantes en fin de liste **dans les deux sens de tri**, via une garde `(col IS NULL …) asc` en tête d'`ORDER BY` : valeur absente, chaîne vide, non diffusible (`[ND]`) et effectif `0` sont traités de la même façon. `sortValue()` reproduit cette règle en PHP, et c'est ce qui garde le k-way merge aligné sur l'ordre SQL.

> La constante `MERGED_MISSING` (qui décrivait les divergences par couche, `'end'` vs `'lowest'`) a été **supprimée** : elle n'avait plus lieu d'être une fois la convention unifiée, et une table à maintenir en parallèle des repositories était précisément le risque qu'elle documentait. ⚠️ Toute nouvelle branche de tri doit suivre l'invariant — un `COALESCE(col, -1)` (manquant en TÊTE du tri croissant) désynchroniserait la fusion et ferait réapparaître des doublons entre pages (mesuré : 49 sur `name` asc avant correction).

Mesuré : **13/13 combinaisons de tri sans aucun doublon** sur 8 pages, ordre intra-couche identique au repository, page 1 en **~450 ms** (3 requêtes de couche), ~2,1 s à la page 200 (cas extrême).

⚠️ Les trois couches n'ont pas la même fraîcheur (annonces scrapées quotidiennement, reprises arrêtées au 07/06, vendeurs au 30/04) : **le tri par date remplit les premières pages d'annonces**. Ce n'est pas un défaut de la fusion mais l'état réel des données — le compteur nomme les catégories incluses pour que la composition soit lisible.

**Filtres multi-valeurs (juin 2026)** : `buildTableData()` lit des **tableaux** `familles[]`, `departements[]`, `naf[]` (helper privé `cleanArray()` — normalise en tableau de chaînes non vides), passés tels quels aux méthodes repo (`getPaginatedOpportunities` `famille`/`naf_search`/`departments` en `IN`/`OR` ; `getVendeursPotentiels`/`getListings` `famille`/`departement` en `whereIn`). Rétro-compatible (une valeur unique = tableau d'un élément).

**Tri du tableau (août 2026)** : `buildTableData()` lit `sort` (colonne **générique** : `name`/`location`/`sector`/`staff`/`value`/`signals`/`date`/`score`) + `dir`, et les traduit en clé de tri propre à la couche via la constante **`SORTABLE`** — whitelist stricte, ces valeurs finissant dans un `orderBy`/`orderByRaw`. Colonne refusée → retour **intégral** au tri par défaut de la couche, **direction comprise** (sinon un `dir=asc` isolé inverserait silencieusement le tri par défaut). Le tri effectivement appliqué est renvoyé au front (`tableData.sort`/`dir`) pour l'indicateur ▲▼. Le front rend un en-tête inerte pour toute colonne absente de la table d'une couche (cf. `SORTABLE_COLS` dans `Carte.tsx`, miroir de cette constante).

Non triables **par mesure, pas par oubli** — chaque absence correspond à une colonne qui ne produirait qu'une page de « — », ou à un tri qui mentirait :

| Couche / colonne | Raison |
|---|---|
| vendeurs / `value` | `valuation_median` renseignée sur **0,7 %** (1 341/181 542) — la colonne n'est même plus affichée |
| annonces / `score` | `vendeur_score` renseigné sur **3 %** (15/501) — idem |
| annonces / `staff` | effectifs connus sur **22/501** |
| **annonces / `sector`** | `secteur_raw` est **NULL sur 100 % des annonces JAL (200) et Greffe (194)** ; seul Transentreprise le renseigne (107), et sur **90 d'entre elles la valeur recopie le titre**. Colonne retirée de cette couche (août 2026) — elle affichait « — » 4 fois sur 5 et le nom de l'annonce le reste du temps. ⚠️ La clé reste dans `MERGED_SORTABLE` et le payload continue de porter la valeur brute : en vue fusionnée les annonces doivent bien s'ordonner sur *quelque chose*, et c'est ce qui garde le k-way merge aligné sur l'`ORDER BY` SQL |
| **les 3 couches / `revenue`** | le CA est attaché **après** la pagination (`attachFinancials`) : un tri ne porterait que sur les 15 lignes affichées |

Mesuré : 24 combinaisons de tri (3 couches × colonnes × 2 sens) toutes **< ~310 ms**. Le tri `sector` des reprises passe par un `orderByRaw` sur l'expression famille (`CompanyRepository`, branche `famille`) et non sur `naf_code` : trier sur le code classerait « 01.11Z » avant « 62.01Z », sans rapport avec l'ordre alphabétique des libellés affichés.

**Localisation des lignes (août 2026)** : couche vendeurs — `location` = **`ville`** (et non plus `code_postal`, qui est un code *département* en `char(2)` : le tableau affichait « 34 ») et `dept` = **`departement_carte`** (code canonique précalculé ; `extractDept(code_postal)` aurait renvoyé « 97 » pour tous les DOM, donc aucun centroïde côté front). `extractDept()` renvoie désormais **`?string`** : `null` si le code postal n'est pas numérique (`[ND]`, `[NON-DIFFUSIBLE]` — 285 reprises), au lieu de fabriquer un pseudo-département `[N` absent de `departmentCoordinates`.

**Un filtre secteur/NAF EXCLUT la couche annonces (août 2026)** — au lieu de la laisser passer non filtrée. `listings` ne porte pas de code d'activité : seules **58 annonces sur 501** ont un NAF atteignable (via la `companies` du SIREN résolu). Les garder mélangerait, dans un même tableau, des lignes conformes au filtre et des lignes qui ne le sont pas. `buildTableData()` retire donc `annonces` de `$tabs` dès que `familles` ou `naf` est renseigné, et `layerCounts()` force son compteur à **0** (afficher « 488 » sur une case qui ne rendrait rien de conforme décrédibilise le tableau). Le front applique la **même règle avant d'émettre la requête** — il doit connaître les catégories attendues pour valider la réponse (`layersKey`) — et affiche la mention « Annonces exclues ». Pas de drapeau dédié dans le payload : `tabs` porte déjà les catégories réellement listées.

⚠️ **Le drill-down d'un cercle Annonces n'envoie jamais `familles`** ([Carte.tsx](../../resources/js/pages/Carte.tsx)) : les cercles Annonces de la carte ne sont pas filtrés par secteur (leur agrégat n'a pas de dimension famille), donc la liste du popup doit correspondre au cercle cliqué — et les envoyer ferait retirer la couche côté serveur, ouvrant un popup vide sur un cercle pourtant cliquable (le cercle est grisé quand un secteur est filtré, mais reste actif). Même conditionnement que `naf`, déjà restreint aux reprises.

**Plafond d'effectifs — `App\Support\TrancheEffectif::maxPlausible()`** : l'effectif n'est jamais un décompte réel, il est dérivé de la **tranche INSEE**, dont la valeur maximale est 10 000. Toute valeur au-dessus est corrompue — mesuré : **24 reprises portaient `250 001`** (une boulangerie, un éco-lodge, un cabinet de conseil ; l'une déclare 2 salariés dans ses comptes). Helper `plausibleEffectifs()` appliqué au mapping des 3 couches. `0` et non `NULL` : la colonne est `NOT NULL DEFAULT 0`, et sur elle `0` **est** la valeur « non renseigné » (d'où la garde `IS NULL OR = 0` des tris).

⚠️ **Le plafond ne suffit pas au seul affichage** (août 2026). Tant qu'il n'était lu que par `plausibleEffectifs()`, le SQL continuait de classer et de filtrer sur la valeur brute : le tri par effectif décroissant ouvrait sur **15 lignes de « — »** (24 au total, soit une page et demie), et la tranche haute du sélecteur — **ouverte** (`250+` → `eff_min=250`, sans maximum) — ramenait la boulangerie dans une liste où son effectif n'était pas affichable. La constante a donc quitté ce contrôleur pour `TrancheEffectif`, lue désormais par les **trois** bouts : affichage, tri (`CompanyRepository`, dans la garde existante à côté de `NULL` et `0`) et filtre (exclusion dès qu'une borne est posée, même sémantique que pour l'âge du dirigeant). Le nettoyage en base (`UPDATE companies SET effectifs = 0 WHERE effectifs > 10000`) reste une opération ponctuelle ; l'écrivain fautif (`datainfogreffe:import-chiffres-cles --update-companies`, champ libre `Effectif 1`) est garde depuis.

**Prop `freshness` (août 2026)** : date de la donnée la plus récente de chaque couche (`AnalyticsRepository::getCarteOpportunitesMaxDate()` + `VendeurRepository::getCarteMaxDates()`), affichée sous le filtre « Fraîcheur ». Les trois couches n'avancent pas au même rythme — annonces scrapées quotidiennement, reprises tributaires du scan BODACC, vendeurs reconstruits chaque nuit par `vendeur:rebuild-potentiels` — si bien qu'un « 30 derniers jours » peut légitimement ne renvoyer aucune reprise. Sans cette date, impossible de distinguer « rien de récent » de « données en retard ». Caché (`CacheKeys::CARTE_FRESHNESS_REPRISES` + `CARTE_FRESHNESS_VENDEUR`, TTL `CARTE_TTL`) et réchauffé par `carte:warm` → **0 requête au chargement warm** (~31 ms à froid, dominés par le `MAX(procedure_date)` non indexé).

**Filtre de fraîcheur `since_days` (juin 2026)** : `buildTableData()` lit le param `since_days` (segmented control « Fraîcheur » : 7/30/90/365 jours), validé via `App\Support\Freshness::daysFor()` (null = « Tout »), et le passe aux 3 table-builders (`opportunitesTable`/`vendeursTable`/`annoncesTable` → param `$sinceDays`) → filtre serveur sur `procedure_date` / `dernier_signal` / `date_publication`. Cohérent avec les compteurs par tranche des cercles de la carte (mêmes cutoffs `Freshness`).

**Markers individuels au zoom ≥ 8 — toutes les couches (juin 2026)** : la carte (`HomeMap`) n'affichait des points individuels que pour la couche **Annonces** (prop `annoncesItems`, `Inertia::optional`). Désormais les couches **Reprises** et **Vendeurs** éclatent aussi en markers individuels groupés au zoom ≥ 8 — comme les cartes des modules. ⚠️ Ces points ne sont **pas** servis par `CarteController` : `HomeMap` les charge en `fetch` par **cadre visible** (départements visibles **+ bounds** `north/south/east/west` via `App\Support\MapBounds::fromRequest` → `whereBetween` lat/lng, plafond 1000, **non caché** — renvoie les points réellement en vue, couverture locale complète ; corrige le plafond de 300 qui évinçait les points locaux au zoom) sur les endpoints existants `GET /api/analytics/companies-map` (avec **`include_unscored=1`** → `AnalyticsController::companiesMap` lit `$request->boolean('include_unscored')`, clé de cache distincte `analytics.companies_map.all.*`) et `GET /api/module-vendeur/companies-map`. Exception ADR-001 documentée (donnée dépendante du viewport, cf. PATTERNS.md §5 / DECISIONS.md). La couche Annonces reste page-managée (jeu complet ~320 via Inertia, filtré client-side) — asymétrie assumée (volumes Reprises/Vendeurs 33k/141k → fetch par viewport obligatoire).

**`attachCoords()` (juin 2026, drill-down « localiser au clic »)** : helper privé appelé dans `wrapTable()` — attache `lat`/`lng` à chaque ligne via **une seule requête** `DB::table('companies')->whereIn('siren', …)->whereNotNull('latitude')` (lat/lng `null` si non géocodée). ⚠️ **Ne comble que les lignes sans coordonnées (août 2026)** : il ÉCRASAIT auparavant celles déjà posées par la couche. Or la couche **annonces** porte les coordonnées de sa commune, géocodée par `listings:geocode` (`listings.latitude`) — **223 annonces sur 326**, contre **2** ayant une `companies.latitude`. Résultat : le tableau ne localisait précisément que 2 annonces au lieu de 224, et le clic retombait sur la préfecture alors que la donnée existait. `getListings()` sélectionne désormais `listings.latitude`/`longitude` et `annoncesTable()` les mappe. Permet au front de zoomer sur l'emplacement précis. Chaque ligne porte aussi `dept` (code département, fallback préfecture côté front quand non géocodé) ; les annonces ont `titre`/`commune` **`html_entity_decode`** (le scraper JAL/Greffe stocke des entités HTML + un nom de département dans `commune`).

Réchauffé hors requête HTTP par `carte:warm` (cron 30 min, TTL 90 min `CacheKeys::CARTE_TTL`). Chargement warm de la page ~16 ms (cold ~500 ms). Stratégie A — voir OPTIMISATION.md §21.

---

## Dettes connues à ne pas reproduire

⚠️ **`CompanyEnrichmentController::show()`** : vérifie l'authentification (`abort_unless(auth()->check(), 403)`) mais pas l'**autorisation par ressource** — tout utilisateur connecté peut lire l'enrichissement de n'importe quelle entreprise. À corriger lors de la migration multi-users (ADR-002).

---

## `EntreprisesController` (Module Cessions) — Stratégie pagination par fusion PHP

`EntreprisesController` pagine sur **deux sources hétérogènes** (`bodacc_scan` + `rcs_changes_2025`) sans SQL UNION sur la derived table, pour éviter la matérialisation d'une table dérivée de 279k lignes (~4s).

**Stratégie :**
1. `CessionsRepository::buildFilteredQuery()` retourne `[$bodaccQuery, $rcsQuery]` — deux Builders distincts
2. **COUNT séparés** par source (pas `UNION ALL` pour le total) — chaque COUNT bénéficie de ses propres index
3. **ORDER BY + LIMIT sur chaque source** — MySQL utilise les index de partition (`bodacc_scan_year_date_idx` → backward scan ~1ms) plutôt de trier 280k lignes
4. **Merge PHP** — fusion, tri et slice finaux en mémoire (au plus `2 × (offset + perPage)` lignes — négligeable)
5. **`attachOpportunityData()`** — une seule requête SQL pour enrichir les SIRENs de la page avec les données M&A

```php
// ✅ Pattern correct — deux COUNTs séparés + ORDER BY par source + merge PHP
$total = ($bodaccQuery ? (clone $bodaccQuery)->count() : 0)
       + ($rcsQuery   ? (clone $rcsQuery)->count()    : 0);

$bodaccRows = (clone $bodaccQuery)->orderByRaw("{$bodaccSortRaw} {$sortDir}")->limit($need)->get();
$rcsRows    = (clone $rcsQuery)->orderBy($rcsSortCol, $sortDir)->limit($need)->get();

$rows = $bodaccRows->concat($rcsRows)
    ->sortBy($sortBy, SORT_REGULAR, $sortDir === 'desc')
    ->slice($offset, $perPage)
    ->values();

$rows = $this->repository->attachOpportunityData($rows);
$rows = $this->repository->attachFinancialData($rows); // latest_revenue/profit/fiscal_year — lookup direct SIREN→company_id, sans filtre is_target
```

**`attachFinancialData()`** — appelée après `attachOpportunityData()` dans `buildPageData()` et `export()`. Alimente `latest_revenue`, `latest_profit`, `latest_fiscal_year` sur chaque ligne. Le CSV export inclut 3 colonnes supplémentaires : "CA dernier exercice (€)", "Résultat dernier exercice (€)", "Année exercice". Important : utilise un lookup SIREN→company_id **sans** filtre `is_target` (contrairement à `attachOpportunityData` qui filtre sur `companies.is_target = true`) — couverture élargie aux cessions non qualifiées M&A.

⚠️ **Alias `raison_sociale`** — le SELECT utilise `COALESCE(...) AS raison_sociale`. Pour ORDER BY et le tri PHP, toujours utiliser l'alias (pas la colonne brute `bodacc_scan.raison_sociale`) — sinon les lignes où la colonne brute est NULL mais le COALESCE produit une valeur seraient mal classées.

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

## `CompanyController::show()` — Auto-sync pour SIRENs hors base

`show(string $siren)` ne fait plus `firstOrFail()`. Si le SIREN n'existe pas dans `companies` (cas typique : acquéreur ou vendeur potentiel du Module Cessions, issus de `bodacc_scan`), il synchronise l'entreprise à la volée via `CompanySynchronizer::sync()` :

```php
$company = Company::where('siren', $siren)->with([...])->first();

if (! $company) {
    try {
        $company = app(CompanySynchronizer::class)->sync($siren);
        $company->load([...]);
    } catch (\Exception) {
        abort(404);
    }
}
```

- **Première visite** : sync SIRENE (~1s) — l'entreprise est créée dans `companies` et la fiche s'affiche normalement
- **Visites suivantes** : instantané depuis la DB
- **SIREN invalide / API KO** : `abort(404)` — comportement identique à l'ancien `firstOrFail()`
- Tous les liens `/entreprise/{siren}` du Module Cessions (acquereurs, signaux) pointent vers cette route sans condition — plus de redirection externe

---

## `CessionsDetailController` — Fiche cession individuelle (avr 2026)

Route : `GET /module-cessions/cessions/{siren}` → `Inertia::render('ModuleCessions/CessionDetail', [...])`

Particularités :
- **`extractDateNaissance(string $inpiRaw)`** — méthode privée qui lit `inpi_raw` JSON pour extraire `personneMorale.composition.pouvoirs[].individu.descriptionPersonne.dateDeNaissance` (premier dirigeant physique avec date) + fallback `personnePhysique`. Retourne `"YYYY-MM"` ou `null`. Ce pattern est justifié : la donnée est dans le JSON brut, pas dans une colonne dédiée sur `bodacc_scan` (la colonne `date_naissance_dirigeant` est renseignée lors du prochain enrichissement INPI, pas rétroactivement).
- Appelle `CessionsRepository::getSignauxParSiren(siren, date_publication)` pour les signaux pré-cession.
- Appelle `CessionsRepository::attachOpportunityData()` pour le croisement avec `opportunity_scores`.
- **Prop `financial_data`** — `DB::table('financial_data')->where('company_id', $primary->company_id)->orderByDesc('fiscal_year')->limit(3)` — retourne les 3 derniers exercices (CA, résultat, total bilan, capitaux propres, effectifs, source). Retourné vide `[]` si `company_id` est null. Exception intentionnelle au Repository pattern : requête simple sans join ni logique réutilisable. Sources possibles : `datainfogreffe`, `pappers`, `inpi`. Colonnes retournées : `fiscal_year`, `revenue`, `profit`, `total_assets`, `equity`, `employees`, `source`.

## `CessionsEnrichmentController` — Enrichissement bodacc_scan (avr 2026)

Routes POST (throttle:10,1) :
- `/api/module-cessions/cessions/{siren}/enrich/sirene` → `BodaccScanService::enrichWithSirene($siren, allYears: true)`
- `/api/module-cessions/cessions/{siren}/enrich/inpi` → `InpiEnrichmentService::enrichSiren($siren, force: true)`

⚠️ **Différent de `CompanyEnrichmentController`** : cible la table `bodacc_scan`, pas `companies`.
Les deux services ont des méthodes dédiées : `enrichWithSirene()` (BodaccScanService) et `enrichSiren()` (InpiEnrichmentService) sont conçus pour `bodacc_scan`. Ne pas utiliser `enrichCompany()` (InpiEnrichmentService) ici — c'est pour la table `companies`.

## Ce que Claude NE doit PAS faire ici

- Écrire des requêtes Eloquent complexes dans un controller — les déplacer dans `CompanyRepository`
- Utiliser `response()->json(['error' => '...'])` — utiliser `ApiResponds::apiError()`
- Accéder à `$company->opportunity_score` comme colonne — c'est une relation (`opportunityScore`)
- Oublier `with(['opportunityScore', 'valuation'])` sur les requêtes Company (N+1)
- Créer un nouveau controller ModuleCessions sans l'enregistrer dans `routes/module_cessions.php`
- Créer un nouveau controller ModuleVendeur sans l'enregistrer dans `routes/module_vendeur.php`
- Passer `$search` brut dans un LIKE sans escaper les wildcards SQL — toujours : `str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search)`
- Accéder à `$company->opportunityScore->score` sans `?->` dans une closure `Cache::remember`
- Passer `source=transentreprise` à `VendeurController::annonces()` — la valeur acceptée est désormais `annonces-legales` (JAL + Transentreprise combinés). `transentreprise` retourne la source `bodacc` par défaut (fallback).
- Compter des résultats via `getPaginatedOpportunities(perPage: 1)` — utiliser `CompanyRepository::countOpportunities()`, qui compte sans tri ni pagination (**327 ms → 26 ms**)
- Relire les paramètres du tableau de la carte d'accueil ailleurs que dans **`tableOptions()`** — l'affichage et l'export lisent la même méthode, et c'est ce qui garantit qu'un export correspond à ce qui est à l'écran
- Réécrire la règle d'exclusion d'une catégorie (`CarteController`) ailleurs que dans **`excludedLayers()`** (qui compose `excludesAnnonces()` et `excludesActives()`) — elle a déjà existé en double dans `buildTableData()` et `layerCounts()`, les deux copies ont divergé et un compteur annonçait 488 résultats sur une catégorie retirée de la liste
- Ajouter `MARKET_LAYER` à `LAYERS` (`CarteController`) — c'est ce qui garantit **structurellement** que le stock SIRENE (4,3 M de lignes) n'entre jamais dans la fusion multi-couches ni dans les agrégats de la carte
- Envoyer un filtre à une couche du drill-down mais pas à une autre — drill-down et tableau doivent recevoir **les mêmes filtres**, sinon le popup et le tableau donnent deux nombres différents pour le même département
- Confondre les trois controllers d'enrichissement : `CompanyEnrichmentController` cible `companies`, `CessionsEnrichmentController` cible **`bodacc_scan` uniquement**, `VendeurEnrichmentController` fait les deux. ⚠️ Dans ce dernier, `enrichVendeurInpi()` **n'auto-crée pas** la company, contrairement à `enrichVendeurAnnuaire()` / `enrichAcquereur*()` qui appellent `CompanySynchronizer::sync()` d'abord

---



## Module « Entreprises actives » — `ModuleEntreprisesActives/EntreprisesActivesController`

Deux actions :

| Action | Rend | Props |
|--------|------|-------|
| `index()` | `ModuleEntreprisesActives/Index` | `entreprises` (paginateur), `filters`, `familles`, `departements`, `derniere_maj` |
| `show()` | `ModuleEntreprisesActives/Detail` | `entreprise`, `presence`, `back_url` |

Le contrôleur ne fait **que** valider et déléguer (`PATTERNS.md` §2) : les filtres sont
normalisés par `EntreprisesActivesRequest::filters()`, toute la lecture vit dans
`SireneRepository` (identité SIRENE) et `CompanyRepository` (passerelle). Aucun query builder ici.

**`show()` — deux lectures, toutes deux sur clé unique/indexée, aucun cache** :
`SireneRepository::getEntrepriseActive()` (~0,4 ms) et `CompanyRepository::getPlatformPresence()`
(3 sondes, sous la ms). `abort(404)` si le SIREN est absent de `sirene_entreprises`. Mesuré bout en
bout, requête Inertia authentifiée comprise : **~25 ms**.

⚠️ **La prop `presence` ne porte que des booléens et un nom.** Ne pas y ajouter de score, de niveau
ni de `health_status` : la fiche signale qu'une qualification existe **ailleurs** et y renvoie, elle
ne la reproduit pas. Et le lien vers `/entreprise/{siren}` se conditionne à **`in_companies`**, pas
à `is_known` — cette route synchronise via l'API SIRENE tout SIREN absent de `companies`
(cf. `CompanyRepository::getPlatformPresence()` dans `app/CLAUDE.md`).

**`backUrl()` — le retour à la liste emporte filtres, tri et page.** La fiche reçoit l'état de la
liste dans `?back=<query string>` (posé par `Index.tsx` depuis `window.location.search`, qui EST
l'état de la liste puisque tout passe par `router.visit({ data })`). Retenu plutôt que l'historique
du navigateur : marche aussi sur un lien partagé, un onglet ouvert par Ctrl+clic ou un rechargement.

⚠️ **La valeur reçue n'est jamais rejouée telle quelle.** On n'en garde que les clés de `BACK_KEYS`
(miroir des règles d'`EntreprisesActivesRequest`), on écarte les valeurs non scalaires, et l'URL est
reconstruite avec `route()` — qui ne peut désigner que notre propre liste. Sans cela, `back` serait
une **redirection ouverte**. Vérifié : `https://evil.tld/phishing` → retour à la liste nue,
`page=2&redirect=…` → `?page=2` seul.

⚠️ **Ce module ne qualifie rien.** Pas de score, pas de `health_status`, pas de signal de
détection, pas de code couleur. Il expose le marché actif tel que l'INSEE le publie. Ne pas
y ajouter de champ dérivé du scoring : ce serait un autre module, avec une autre sémantique.

⚠️ **`derniere_maj` n'est pas décoratif.** La donnée est un *stock mensuel*, pas un flux :
sans cette date affichée en clair, l'utilisateur ne peut pas distinguer « aucune entreprise
récente » de « fichier pas réimporté depuis trois mois ». Même raisonnement que les dates de
fraîcheur de la carte d'accueil.

---

> Historique des modifications : voir `git log`. Aucun changelog dans ce fichier —
> un enseignement durable va dans « Ce que Claude NE doit PAS faire ici » ou dans la section
> du controller concerné, pas dans une entrée datée.

> Dernière mise à jour : 2026-08-19
