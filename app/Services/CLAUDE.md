# CLAUDE.md — `app/Services/` : Logique Métier

> Toute la logique métier du pipeline M&A vit ici. Les Controllers ne font que déléguer.

## Structure

```
Services/
├── Bodacc/          BodaccScanner, BodaccService, BodaccDataParser
├── Company/         CompanySynchronizer, CompanyQualifier, CompanyAggregator
├── Scoring/
│   ├── Criteria/    5 critères (CriterionInterface) + CriterionInterface.php
│   ├── DTOs/        OpportunityScore (résultat scoring)
│   └── OpportunityScorer.php
├── Valuation/
│   ├── Contracts/   ValuationStrategy (interface)
│   ├── DTOs/        MethodResult, ValuationResult
│   ├── Strategies/  EmployeeMultiple, RevenueMultiple, PatrimonialMethod
│   ├── HealthCoefficients.php
│   └── ValuationCalculator.php
├── Traits/          EnrichesCompaniesBatch, HandlesNetworkErrors, LogsEnrichment
├── NafService.php          ← Singleton — source de vérité NAF (via AppServiceProvider)
├── InseeService.php        ← Appels SIRENE
├── AnnuaireEntreprisesService.php
├── LegifranceService.php   ← Analyse bodacc_announcements.content en base (0 appel API)
├── ProcedureTimelineService.php  ← Idem — source BODACC local, pas API BOAMP
├── PappersService.php      ← Financiers + dirigeants (0.10€/appel)
├── InpiEnrichmentService.php
├── InfogreffeService.php
├── BanGeocoderService.php
├── BodaccScanService.php
├── RssWatcherService.php
├── JalScraperService.php
├── GreffeScraperService.php
├── SirenResolverService.php
├── MaNews/
│   ├── MaNewsWatcherService.php  ← Fetch RSS 5 sources + persist + orchestration Claude + SIREN
│   └── MaNewsExtractor.php       ← Wrapper Claude Haiku 4.5 — batch 10 articles, strip markdown
├── NtfyService.php          ← Notifications push ntfy (récap crons). No-op si NTFY_TOPIC vide
└── AdminStatusService.php
```

> **`NtfyService`** — envoie une notification via le connecteur `Ntfy` (Saloon). Utilisé par la
> commande `monitor:cron-digest` (récap quotidien de l'état des crons). Topic via `NTFY_TOPIC` ;
> si vide, `send()` retourne `false` sans rien envoyer (no-op). Ne lève jamais — log en cas d'échec.

---

## Patterns utilisés

### 1. Critère de scoring — `CriterionInterface`
```php
interface CriterionInterface {
    public function getName(): string;
    public function evaluate(Company $company): array; // {score: int, max: int, details: string}
}
```
Pour ajouter un critère : implémenter l'interface, injecter dans `OpportunityScorer`.

⚠️ **Inconsistance DI** : `SectorCriterion` est injecté dans `OpportunityScorer` (car il a besoin de `NafService`), mais les 4 autres critères sont instanciés avec `new` directement. Si un futur critère a des dépendances, aligner avec SectorCriterion (injection). Les 3 stratégies de valorisation suivent désormais ce modèle : `ValuationCalculator` reçoit `NafService` du conteneur et le passe à chacune.

### 10. `VendeurScorer` — Probabilité de cession

Situé dans `Services/Scoring/VendeurScorer.php`. Différent de `OpportunityScorer` : évalue la probabilité qu'une entreprise soit mise en vente, pas son attractivité M&A.

**Interface :** `VendeurCriterionInterface` (dans `Criteria/Vendeur/`) — méthodes `getName(): string`, `evaluate(array $data): array{score, max, details}`, **`isBonus(): bool`**. Input = array de données brutes bodacc_scan (pas un objet `Company`).

**Trait `IsBaseCriterion`** (`Criteria/Vendeur/IsBaseCriterion.php`) — implémente `isBonus(): false`. Utilisé par les 6 critères de base pour éviter de dupliquer l'implémentation. `ListingDetectedCriterion` et `DissolutionAmiableCriterion` n'utilisent pas ce trait et implémentent directement `isBonus(): true`.

**8 critères — 2 catégories :**

| Critère | Fichier | Points max | Catégorie | Logique |
|---------|---------|------------|-----------|---------|
| Âge dirigeant | `AgeDirigeantCriterion.php` | 30 | Base | 60-70 ans = 30pts (zone optimale) — **seuils dans `App\Support\AgeDirigeant`** |
| Intensité signaux | `IntensiteSignauxCriterion.php` | 25 | Base | ≥5 signaux = 25pts |
| Types signaux | `TypeSignauxCriterion.php` | 20 | Base | direction=12, capital=8, siège=4, activité=3 |
| Ancienneté | `AncienneteCriterion.php` | 15 | Base | ≥20 ans = 15pts |
| Retard dépôt comptable | `RetardDepotCriterion.php` | 15 | Base | retard ≥24 mois=15pts / ≥18=10pts / ≥12=5pts |
| Secteur cession | `SecteurCessionCriterion.php` | 10 | Base | Taux de cession du parc : ≥ 2× la moyenne = 10 · ≥ 1× = 6 · en dessous = 3. Carte **exhaustive** des 25 familles |
| Annonce de cession officielle | `ListingDetectedCriterion.php` | 20 | **Bonus** | SIREN présent dans table `listings` (JAL/Greffe) = 20pts |
| Dissolution amiable déclarée | `DissolutionAmiableCriterion.php` | 12 | **Bonus** | annonce BODACC `type_annonce='modification'` avec `modificationsgenerales` contenant "dissolution" = 12pts |

**Formule de score (mai 2026) :**
- **6 critères de base** (115 pts max) → normalisés : `baseNormalized = round((baseScore / baseMax) * 100)`
- **2 critères bonus** (`isBonus(): true`) → ajoutés directement sans gonfler le dénominateur : `bonusRaw += result.score`
- **Score final** : `min(100, baseNormalized + bonusRaw)`

Pourquoi des bonus ? Listing et dissolution sont des événements rares (~500 entreprises sur 184k). Les traiter comme critères de base divise le dénominateur par 147 au lieu de 115 — ce qui abaissait mécaniquement tous les scores de ~22% et ramenait "très probables" de ~6% à 1 seul cas sur 177k.

Niveaux : `tres_probable` ≥70 / `probable` 50-69 / `possible` 30-49 / `faible` <30.
Persisté dans table `vendeur_scores` via `vendeur:calculate-scores` (cron 00h30).

⚠️ **Le barème secteur est DÉRIVÉ, pas choisi** : 175 854 cessions 2022-2025 (`bodacc_scan`,
`sous_type='annonce'`) rapportées au parc `sirene_entreprises`, soit 40,7 cessions / 1 000
entreprises en moyenne. Les coupures sont des multiples de cette moyenne — elles se re-dérivent.
⚠️ Le dénominateur d'`immobilier` est **tronqué** (SIRENE est importée en périmètre `commerciales`,
sans sociétés civiles) : son taux réel est plus bas encore que les 27,0 mesurés.

⚠️ **La carte `CESSIBILITE` est exhaustive et `CriteresVocabulaireTest` le vérifie dans les deux
sens.** Une famille ajoutée à `familles.json` sans classement fait échouer le test au lieu de tomber
au plancher en silence — c'est le seul contrôle qui attrape un OUBLI, là où `NafSlugsReferencesTest`
n'attrape qu'un slug inexistant.

⚠️ **Modifier un critère ne change AUCUN score tant que `vendeur:calculate-scores --force` n'a pas
tourné** — et le cron nocturne ne suffit pas à le garantir : mesuré le 18/08/2026, la majorité des
lignes de `vendeur_scores` datait encore de mai et contredisait le barème du code. Un critère se
vérifie donc **sur `details` en base**, jamais sur sa seule lecture. Ampleur et action en attente :
`CLAUDE.md` racine §9.

⚠️ **3 critères font des requêtes SQL** :
- `RetardDepotCriterion` : `MAX(fiscal_year)` sur `financial_data` via `company_id`
- `ListingDetectedCriterion` : recherche d'annonce active dans `listings` par SIREN
- `DissolutionAmiableCriterion` : recherche BODACC `type_annonce='modification'` + lecture `bodacc_raw`
Les 5 autres critères travaillent purement sur le tableau `$data` passé en argument. Pour que `RetardDepotCriterion` fonctionne, `company_id` doit être présent dans `$data` — `CalculateVendeurScoresCommand` l'inclut via un LEFT JOIN companies.

⚠️ **`ListingDetectedCriterion`** fait également une requête SQL : `SELECT 1 FROM listings WHERE siren = ? AND is_active = 1 LIMIT 1`. Source : table `listings` (JAL annonces-legales.fr + Greffe lelegaliste.fr). Signal fort — une annonce officielle publiée augmente massivement le score.

⚠️ **`DissolutionAmiableCriterion`** analyse le champ `bodacc_raw` (JSON) : cherche `modificationsgenerales.descriptif` contenant "dissolution" ou "dissout". Double-décodage JSON requis (voir `VendeurRepository::getDissolutionDetail()`).

⚠️ **`AgeDirigeantCriterion` — seuils partagés (août 2026)** : les bornes structurantes (approche **55**, zone de cession **60**, tardif **70**, plausibilité **18-110**) vivent dans **`App\Support\AgeDirigeant`**, qui les partage avec le filtre et l'affichage de la carte d'accueil. Le barème est **inchangé** — seules les valeurs littérales ont été remplacées par les constantes. Les paliers intermédiaires (78, 50, 40 ans) restent locaux : ils relèvent de la granularité du barème, pas de la lecture.

⚠️ **Ne pas caler ces seuils sur `CessionsRepository::getAgeDirigeants()`** (panneau « Profil d'âge des repreneurs », Module Cessions) : il mesure l'âge des **ACHETEURS** — le SIREN d'une annonce `cession_fonds` est celui de l'acquéreur (100 % des lignes, cf. CLAUDE.md racine §8.3). Mesuré : **41 ans de moyenne en restauration, 43 en commerce de détail** — c'est l'âge auquel on ACHÈTE un fonds. `AgeDirigeantCriterion` est le seul modèle du projet qui décrit un **cédant**.

⚠️ **`InpiEnrichmentService::mapRoleCode()` délègue désormais à `App\Support\RoleDirigeant::fromCode()`** (août 2026). La table code → libellé était enfermée dans ce service, qui **construit un connecteur Saloon vers l'API INPI dans son constructeur** : la carte d'accueil, qui n'en a besoin que pour un affichage, devait donc injecter un service d'enrichissement complet. ⚠️ Le motif est le **couplage**, pas la performance (mesuré : 0,004 ms par instanciation). La méthode publique et son contrat (**jamais `null`**, valeur persistée dans `bodacc_scan.fonction_dirigeant` par `parseCompanyData()`) sont inchangés. Même mouvement que `TrancheEffectif`, sorti d'`AnnuaireEntreprisesService`. `RoleDirigeant::label()` ajoute la règle d'**affichage** (code inconnu → `null` plutôt que le fourre-tout « Dirigeant »), volontairement absente de `fromCode()`.

ℹ️ Format de `date_naissance_dirigeant` : **`YYYY-MM` sur 100 % des 1 009 782 lignes** de `bodacc_scan` (vérifié août 2026) — le `preg_match('/^\d{4}-\d{2}$/')` strict du critère ne perd donc rien.

**Ne pas confondre** `VendeurScorer` et `OpportunityScorer` — ils ont des interfaces, des critères, des niveaux et des cas d'usage totalement différents. En particulier, **`OpportunityScorer` n'a aucun critère d'âge** : sur une entreprise en procédure judiciaire la vente est déjà déclenchée, l'âge du dirigeant ne prédit plus rien.

### 2. Stratégie de valorisation — `ValuationStrategy`
```php
interface ValuationStrategy {
    public function isApplicable(Company $company): bool;
    public function calculate(Company $company): MethodResult;
    public function getName(): string;
}
```
`ValuationCalculator` n'appelle `calculate()` que si `isApplicable()` retourne `true`.
Il reçoit `NafService` en constructeur et le passe aux 3 stratégies — leurs barèmes sectoriels
sont dans `config/naf.php` (§7).

### 3. Trait d'enrichissement batch — `EnrichesCompaniesBatch`
Tout service qui enrichit en lot doit utiliser ce trait :
```php
abstract public function enrichCompany(Company $company): bool;
abstract protected function getRateDelayMs(): int; // ex: 300 pour 300ms
```
Le trait gère : comptage succès/échecs, rate limit (`usleep`), reconnexion MySQL toutes les 100 entrées.

### 4. Patterns mémoire sur les relations volumineuses

Quand un service charge `bodaccAnnouncements` (ou toute relation potentiellement large) pour itération ou extraction de texte :

```php
// ✅ Extraction de texte — ne charger que les colonnes nécessaires
$announcements = $company->bodaccAnnouncements()
    ->whereNotNull('content')
    ->select(['content', 'title'])   // ← PAS ->get() sans select : charge ~15 colonnes inutiles
    ->get();

// ✅ Itération simple — cursor() pour ne jamais tout charger en mémoire
$query = $company->bodaccAnnouncements()->orderBy('date');
if (! $query->exists()) {
    return [];
}
foreach ($query->cursor() as $annonce) {   // ← PAS ->get() : itération lazy Eloquent via cursor()
    // ...
}
```

**Règle** : `->get()` sans `->select()` sur une relation `HasMany` est interdit si la collection peut dépasser ~50 enregistrements. Utiliser `->select()` quand on n'a besoin que de certaines colonnes, `->cursor()` quand on n'itère qu'une fois.

### 4bis. Tranches d'effectif INSEE — `App\Support\TrancheEffectif`

La correspondance « code de tranche INSEE → nombre de salariés » vivait en `protected` dans
`AnnuaireEntreprisesService::mapEffectifTranche()`, donc inaccessible au reste de
l'application. Elle est désormais dans `App\Support\TrancheEffectif` ; le service l'appelle,
**valeurs inchangées** (aucun impact sur `companies.effectifs`).

```php
TrancheEffectif::approxHeadcount('12');  // 35  — pour TRIER et FILTRER
TrancheEffectif::label('12');            // '20 à 49 salariés' — pour AFFICHER
TrancheEffectif::hasDeclaredStaff('NN'); // false
TrancheEffectif::maxPlausible();         // 10000 — plafond DÉRIVÉ de la tranche la plus haute
```

⚠️ **`maxPlausible()` doit être lu par les TROIS bouts d'une donnée : l'affichage, le tri et le
filtre.** Il n'était connu que de l'affichage (`CarteController::plausibleEffectifs()`) : les
24 reprises à 250 001 salariés — dont une boulangerie — trustaient la première page du tri
décroissant, toutes rendues « — », et la tranche ouverte « 250 et plus » les ramenait dans une liste
où leur effectif n'était pas affichable. Ce qui est invisible ne doit ni classer ni filtrer.
Écrivain à garder aussi : `datainfogreffe:import-chiffres-cles --update-companies` lit `Effectif 1`,
un champ **libre** du CSV — c'est l'origine mesurée des 24 lignes.

⚠️ **Le code de tranche n'est PAS un nombre de salariés.** « 12 » signifie « 20 à 49 ».
`App\DTO\Insee\InseeDto` fait encore le cast brut (`(int) $u['trancheEffectifsUniteLegale']`),
ce qui écrit un code de tranche dans `companies.effectifs` via `CompanyDto::from()` —
**240 lignes concernées**, mesurées. Correctif volontairement laissé de côté : il relève d'un
autre passage (il touche le scoring et la valorisation, qui lisent cette colonne).

⚠️ Les valeurs de `approxHeadcount()` ne sont pas toutes le centre exact de leur tranche
(le code 31 = « 200 à 249 » renvoie 300), mais la suite reste **strictement croissante** :
l'ordre de tri est correct. Ne pas les « corriger » sans mesurer l'impact sur
`OpportunityScorer` (critère taille) et `ValuationCalculator` (méthode multiples d'effectifs),
qui lisent tous deux `companies.effectifs`.

### 5. Timeout per-request Saloon — `AnnuaireEntreprisesService`

`getFirstResultBySiren()` surcharge le timeout du connecteur pour cet appel unique (8s au lieu du défaut) via l'API de config Saloon :

```php
$request = new GetCompanyRequest($siren);
$request->config()->merge(['timeout' => 8]);
$response = $this->connector->send($request);
```

À utiliser quand un endpoint spécifique nécessite un timeout différent du connecteur global, sans modifier `defaultConfig()`. Ne pas l'utiliser pour tous les appels — réserver aux cas où la latence est variable et justifiée.

### 6. `relationLoaded()` avant requête supplémentaire — `ValuationCalculator`

Dans `buildExplanation()`, avant de charger `financialData` pour l'explication textuelle :

```php
$latestFinancial = $company->relationLoaded('financialData')
    ? $company->financialData->sortByDesc('fiscal_year_end')->first()
    : $company->financialData()->orderBy('fiscal_year_end', 'desc')->first();
```

Pattern à appliquer dès qu'un Service accède à une relation qui peut déjà être eager-loadée par le caller. Évite une requête SQL inutile sans forcer le caller à toujours charger la relation.

### 7. NafService — Singleton

Enregistré comme singleton dans `AppServiceProvider`. **Ne jamais dupliquer la logique NAF
ailleurs** — familles, libellés, scores, **barèmes de valorisation** et normalisation passent tous
par lui.

⚠️ Les 3 stratégies de `Valuation/` extrayaient leur division avec un `substr($naf, 0, 2)` et
portaient chacune sa propre table sectorielle en constante de classe. Elles reçoivent désormais
`NafService` en constructeur (`ValuationCalculator` le leur passe) et lisent
`prixParEmploye()` / `multipleCa()` / `qualiteActifs()`. Un `substr` non normalisé renvoyait le
barème par défaut dès qu'un espace précédait le code — 0 ligne concernée en base, mais le piège
était armé.

Trois notions à ne pas confondre :

| Méthode | Rend | Sert à |
|---|---|---|
| `familleSlug($code)` | `commerce_alimentaire` | stocker, filtrer, mettre en URL |
| `familleLabel($slug)` | `Commerce alimentaire` | afficher, et **rien d'autre** |
| `resolveFamille($valeur)` | slug ou `null` | normaliser ce qui vient de l'extérieur (URL, recherche enregistrée) |

⚠️ **Le format des codes est CANONIQUE POINTÉ partout en base** (`47.11Z`) depuis août 2026 —
`companies.naf_code` comme `bodacc_scan.code_naf`. `normalize()` (qui retire le point) reste utile
pour comparer une saisie ; `toCanonical()` est la forme qui se stocke et s'affiche.

⚠️ **Une valeur de famille non résolue se CONSERVE telle quelle**, jamais ne se retire du filtre :
la retirer ferait passer un écran de 0 résultat à TOUS.

⚠️ Les préfixes sont indexés par **millésime** de nomenclature (`'2008'` aujourd'hui) — la NAF 2025
renumérote les codes, pas nos familles.

⚠️ **`expandFamille()` n'étend qu'un slug DISPARU** (ADR-008). Un slug encore déclaré vaut exactement
ce qu'il dit : étendre `restauration`, qui a survécu à son éclatement sous le sens rétréci
« collective & traiteur », servait la division 56 entière à qui cochait cette case — 8 585 vendeurs
pour 548. Un signet posé avant l'éclatement est traduit une fois pour toutes par
`saved-searches:expand-familles`, pas réinterprété à chaque lecture.

⚠️ **`descendantsDe()` porte la filiation COMPLÈTE** — c'est elle que lit la commande de migration,
jamais un filtre. Elle est TRANSITIVE : une famille déclare son parent **direct** dans
`expands_from`, jamais toute sa lignée (`restauration_chr` → `restauration` → `restauration_rapide`
remonte jusqu'aux feuilles en une passe, à travers un maillon vivant qui n'est pas lui-même un point
d'entrée). Ne vaut que pour les FILTRES et les valeurs stockées **de filtre** — une LIGNE se
recalcule depuis son code NAF (`naf:recompute-familles`).

---

## Règles à respecter

- **Pas d'accès HTTP dans les Services** — utiliser les connecteurs Saloon (`app/Http/Integrations/`)
- **Pas de `Request` Laravel dans les Services** — les données arrivent via DTOs ou Models
- **`LegifranceService` et `ProcedureTimelineService`** ne font aucun appel API — source = `bodacc_announcements` en base
- **Rate limits** : gérer dans le Service avec `usleep()`, pas dans les connecteurs
- **`CompanyQualifier::qualifyFromBodacc()`** trie les annonces par date DESC avant de chercher le premier match — l'annonce la plus récente détermine `health_status`

### 8. `parseCompanyData()` — Champ `date_naissance_dirigeant` (avr 2026)

`parseCompanyData()` extrait désormais `date_naissance_dirigeant` depuis la réponse INPI.

| Chemin INPI | Source | Format |
|-------------|--------|--------|
| `personneMorale.composition.pouvoirs[].individu.descriptionPersonne.dateDeNaissance` | Premier dirigeant physique avec date | `"YYYY-MM"` |
| `personnePhysique.identite.entrepreneur.descriptionPersonne.dateDeNaissance` | Fallback EI | `"YYYY-MM"` |

**Important :** L'API INPI retourne `"YYYY-MM"` (année + mois), jamais le jour exact — confidentialité réglementaire française. L'âge calculé est donc exact à ±1 an.

**Différence `enrichSiren()` vs `enrichCompany()` :**
- `enrichSiren(siren)` → table `bodacc_scan` — persiste `date_naissance_dirigeant` ✅
- `enrichCompany(Company)` → table `companies` — **ne persiste pas** `date_naissance_dirigeant` (pas de colonne sur `companies`)

Ne pas ajouter de colonne `date_naissance_dirigeant` sur `companies` sans ADR — l'information est déjà disponible via `inpi_raw` JSON sur la table `companies`.

### 9. `extractContent()` — Détection de version API INPI

L'API INPI a changé sa structure de réponse entre versions :

| Version | Chemin vers content | `nb_etablissements` / `nb_representants` |
|---------|--------------------|-----------------------------------------|
| v3 | `$raw['content']` | dans `content` |
| v4 (actuelle) | `$raw['formality']['content']` | à la racine de `$raw` |

`InpiEnrichmentService::extractContent(array $raw): ?array` résout ce chemin dynamiquement :

```php
// Essaie v4 en premier, fallback v4, log si structure inconnue
private function extractContent(array $raw): ?array
{
    $content = data_get($raw, 'formality.content'); // v4
    if (is_array($content) && !empty($content)) return $content;

    $content = data_get($raw, 'content');           // v3 fallback
    if (is_array($content) && !empty($content)) {
        Log::warning('INPI: structure v3 détectée — vérifier si l\'API a changé', [...]);
        return $content;
    }

    Log::error('INPI: structure inconnue — root_keys loggués', [...]);
    return null;
}
```

**Règle :** Toujours passer par `extractContent()` dans `InpiEnrichmentService` — ne jamais hardcoder `formality.content` ou `content` directement. Si l'API change encore, un `Log::error` apparaîtra immédiatement dans `/admin` (Erreurs récentes) sans attendre des 0 silencieux.

---

## Ce que Claude NE doit PAS faire ici

- Ajouter de la logique de routing ou de session dans un Service
- Créer un nouveau service d'enrichissement sans implémenter `EnrichesCompaniesBatch`
- Hardcoder des codes NAF ou des familles NAF — utiliser `NafService` ou `config/naf.php`
- Instancier un connecteur Saloon directement dans un Service — l'injecter via le constructeur
- Modifier les coefficients de scoring sans mettre à jour `CLAUDE.md` racine (section 4.2)
- Appeler `->get()` sans `->select()` sur `bodaccAnnouncements()` ou toute relation HasMany volumineuse — utiliser `->select()` ou `->cursor()`
- Hardcoder `formality.content` ou `content` dans `InpiEnrichmentService` — utiliser `extractContent()`
- **Écrire N requêtes COUNT séquentielles sur la même table** — utiliser l'agrégation conditionnelle (`SUM(condition)`) en une seule passe. Voir **PATTERNS.md section 6** pour les 4 techniques (agrégation, LEFT JOIN DISTINCT, UNION ALL, COUNT DISTINCT conditionnel)

---

### 11. `RssWatcherService` — Flux RSS annonces de cession (Transentreprise)

`Services/RssWatcherService.php` — consomme le flux RSS Transentreprise et insère dans la table `listings`.

- `SOURCES` : constante array `['transentreprise' => '...']`
- `watch(string $source, bool $dryRun): array` — retourne stats (insérées, mises à jour, résolues, erreurs)
- Extraction depuis l'URL (région, département slug → code INSEE) et la description HTML (commune, CA, prix, motif via regex)
- Délègue la persistence à `ListingRepository` (`upsertListing()`, `tryResolveSiren()`) — refactorisé (2026-05-24)
- ⚠️ **CGU Transentreprise** : flux RSS pour usage personnel uniquement — pas de redistribution. Documenté dans `Guide.tsx`

### 13. `JalScraperService` — Scraping JAL annonces-legales.fr

`Services/JalScraperService.php` — scrape les annonces de cession depuis annonces-legales.fr (~70 JAL agrégés).

- `watch(bool $dryRun): array` — scrape les 2 types (`cession-de-fonds-de-commerce`, `dissolution-amiable`)
- URL liste : `https://www.annonces-legales.fr/consultation/{type}` — ~100 annonces, pas de pagination
- URL détail : `/consultation/{region}/{dept-{code}}/{slug}-{numericId}`
- **SIREN extrait directement** depuis le texte détail : `"sous le numéro 843674185"` → confiance 100%
- Fallback : `ListingRepository::tryResolveSiren()` via Annuaire Entreprises si regex échoue
- Délai HTTP : 800ms entre pages ; délai SIREN : 300ms entre résolutions
- Résultats observés (2026-05-24) : 100 annonces, 81 SIREN résolus (68 à 100%, 13 à 70%)
- Données publiques — JAL légaux publiés dans des journaux habilités par l'État

**Différence avec `RssWatcherService` :**
- RSS (Transentreprise) : titre = secteur + région → 0% SIREN résolu
- JAL : titre = nom réel de l'entreprise, SIREN dans le texte → ~81% résolu

### 14. `GreffeScraperService` — Scraping actes de greffe lelegaliste.fr

`Services/GreffeScraperService.php` — scrape les actes de cession depuis lelegaliste.fr (JAL habilité par l'État).

- `watch(bool $dryRun): array` — scrape le type `cession-de-fonds-de-commerce` (seul disponible — `dissolution-amiable` retourne 404 sur lelegaliste.fr)
- URL liste : `https://www.lelegaliste.fr/annonces-publiees/{type}` — pagination path-based (`/2`, `/3`, …)
- URL détail : `/annonce/autres/{type}/{numericId}` — `external_id` = la partie numérique finale
- **SIREN extrait directement** depuis le texte du cédant — deux formats :
  - Société : `"900 824 178 au RCS de PARIS"` → pattern `(\d{3}[\s.]\d{3}[\s.]\d{3})\s+au\s+RCS\b`
  - EI : `"SIREN 927 946 145"` → pattern `\bSIREN\s+(\d[\d\s]{6,10}\d)`
- ⚠️ **Fix critique** : lelegaliste.fr utilise des espaces insécables (`\xc2\xa0` en UTF-8) dans le texte. Sans `str_replace("\xc2\xa0", ' ', $text)` avant les regex, le SIREN est 0% résolu (les digits semblent séparés par `\xa0`, pas l'espace ASCII). Ce fix est dans `parseDetailPage()` juste après `html_entity_decode`.
- Extrait aussi : nom du cédant (`cedant_nom`), commune, département, prix de cession, activité du fonds
- Fallback : `ListingRepository::tryResolveSiren()` via Annuaire Entreprises si SIREN absent
- Délai HTTP : 1s entre pages (plus prudent) ; délai SIREN : 300ms entre résolutions
- Source dans `listings.source` : `'greffe'`
- **Taux résolution SIREN mesuré : 97%** (149 annonces, 145 SIREN — premier run 2026-05-25)
- Données publiques — obligation légale de publication (art. L141-12 Code de commerce)

⚠️ **Investigation préalable (2026-05-25)** : `annonces.greffes-business.fr` (URL dans VENTE.md original) n'existe pas (DNS NXDOMAIN). `lelegaliste.fr` est la source de remplacement retenue — même données, même statut légal.

**Différence avec `JalScraperService` :**
- JAL (annonces-legales.fr) : tableau HTML simple, ~100 annonces/page, pas de pagination
- Greffe (lelegaliste.fr) : liste avec pagination path-based, SIREN du **cédant** spécifiquement (plus précis)

### 15. `MaNewsWatcherService` — Veille presse M&A (RSS)

`Services/MaNews/MaNewsWatcherService.php` — orchestre le fetch RSS, la persistence, l'extraction Claude et la résolution SIREN pour la veille presse M&A.

**Sources configurées** (`SOURCES` constante) — 5 sources actives :
```php
'latribune'       => 'https://www.latribune.fr/rss/rubriques/entreprises.html',
'google_news_ma'  => 'https://news.google.com/rss/search?q=acquisition+fusion+cession+rachat+entreprise+france&hl=fr&gl=FR&ceid=FR:fr',
'google_news_opa' => 'https://news.google.com/rss/search?q=OPA+offre+publique+achat+bourse+france&hl=fr&gl=FR&ceid=FR:fr',
'google_news_pme' => 'https://news.google.com/rss/search?q=reprise+cession+acquisition+PME+ETI+france&hl=fr&gl=FR&ceid=FR:fr',
'maddyness'       => 'https://www.maddyness.com/feed/',
```
Sources retirées (testées, inutilisables) : `bfmbusiness` (HTML ~892 ko), `usinenouvelle` (Cloudflare anti-bot), `lesechos` (block user-agent), `challenges` (0% M&A), `fusions_acquisitions` (0% M&A pertinent).

**Méthode principale** `watch(string $source = 'all', bool $dryRun = false, bool $skipClaude = false): array`

Flux d'exécution :
1. `fetchRss(string $url): array` — SimpleXML, timeout 15s. Pour Google News : `<link>` = URL redirect stable (→ `external_id = md5($link)`), `<source>` tag = nom publication (fallback `resume` si description vide)
2. `$repository->upsert()` sur `(source, external_id)` — retourne `true` si inséré
3. Si `!$skipClaude` : `MaNewsExtractor::extractBatch()` sur les articles `claude_processed=false`
4. Si `is_relevant=true` et `cible` non null : `SirenResolverService::resolve($cible, $ville)` — persiste si confiance ≥ 70
5. Retourne stats : `[inserted, claude_processed, siren_resolved, errors]`

⚠️ **Google News RSS — spécificités techniques** :
- `<link>` = URL redirect Google (ex: `https://news.google.com/rss/articles/...`) — stable mais non affichable. Utiliser comme `external_id = md5($link)` mais stocker l'URL du redirect final si possible.
- `<description>` contient HTML avec nom de la publication en double — `strip_tags()` + trim avant extraction
- `<source>` tag (sous-élément `<item>`) = nom de la publication (`"Les Échos"`, `"Le Figaro"`…) — fallback `resume` si `strlen($description) < 20`

**Signal qualité des sources (mai 2026) :**
- `google_news_opa` : 43/58 pertinents (74%) — meilleur signal (OPA, rachats cotés)
- `latribune` : données insuffisantes (RSS limité)
- `google_news_ma` : 22/52 pertinents (42%) — signal modéré
- `google_news_pme` : segment PME/ETI régionales (cessions, reprises) — même infra Google News
- `maddyness` : RSS WordPress standard (RSS 2.0) — levées de fonds + acquisitions scale-ups françaises

### 16. `MaNewsExtractor` — Extraction entités M&A via Claude Haiku 4.5

`Services/MaNews/MaNewsExtractor.php` — wrapper Claude Haiku 4.5 pour l'extraction structurée d'entités M&A depuis les articles de presse.

**Interface** : `extractBatch(array $articles): array` — `$articles` = `[['titre' => ..., 'resume' => ...], ...]`

**Pattern batch** :
- Traitement par chunks de 10 articles (`BATCH_SIZE = 10`)
- 500ms entre chaque batch (`usleep(500_000)`)
- En cas d'erreur : `neutralResults(count($chunk))` pour ne pas désynchroniser les index

**Piège markdown** — Claude entoure parfois le JSON de balises markdown (` ```json...``` `) :
```php
$text = trim($text);
if (str_starts_with($text, '```')) {
    $text = preg_replace('/^```[\w]*\n?/', '', $text);
    $text = preg_replace('/\n?```$/', '', trim($text));
}
$parsed = json_decode($text, true);
```
⚠️ Ce strip **est obligatoire** avant tout `json_decode` sur la réponse Claude — sans lui, 100% des parses retournent null.

**Résultats normalisés** (par `normalizeItem()`) — Phase B ajouté :
```php
['is_relevant' => bool, 'type_operation' => string|null, 'montant_euros' => int|null,
 'acheteur' => string|null, 'cible' => string|null, 'ville' => string|null,
 'secteur' => string|null, 'is_pme' => bool|null, 'pays_acheteur' => string|null]
```
Types operation valides : `acquisition|fusion|cession|rachat|prise_participation|reprise|levee_fonds`

**Phase B — 3 champs supplémentaires** (même fenêtre de tokens, coût nul) :
- `secteur` : secteur d'activité de la cible (ex: `"technologie"`, `"immobilier"`) — `VARCHAR(100)`
- `is_pme` : `true` si PME/ETI française, `false` si grand groupe ou étranger — `BOOLEAN`
- `pays_acheteur` : pays de l'acheteur (ex: `"France"`, `"États-Unis"`) — `VARCHAR(50)`
- `max_tokens` porté de 1024 à 1300 pour accommoder les 3 champs supplémentaires.
- `neutralResults()` retourne `null` pour les 3 nouveaux champs en cas d'erreur API.

**Log tokens** : `input_tokens` + `output_tokens` loggués par batch via `Log::info('[MaNewsExtractor] Batch traité', ...)`.

### 12. `SirenResolverService` — Résolution nom → SIREN

`Services/SirenResolverService.php` — résout un nom d'entreprise + localisation géographique en SIREN via l'Annuaire Entreprises.

- `resolve(string $nom, ?string $commune, ?string $departement): ?array` — retourne le match ou `null` si confiance < 70
- `resolveWithScore(...)` — retourne même si confiance < 70 (pour analyse/dry-run)
- Score de confiance 0–100 : 60 pts similarité nom (`similar_text`), 30 pts commune, 10 pts statut actif
- Rate limit : `usleep(300_000)` entre appels — timeout 8s par requête
- Utilise `SearchByNameRequest` (nouveau dans `AnnuaireEntreprises` integration)
- ⚠️ **Limitation Transentreprise** : le titre RSS contient le secteur + région, pas le nom de l'entreprise → résolution SIREN 0%. Fonctionne correctement sur les sources JAL (nom réel + commune disponibles)

### 17. ⚠️ Ne jamais persister une réponse API en échec — `BodaccScanService::enrichWithSirene()`

Un enrichissement doit distinguer **« appelé »** de **« réussi »**. Écrire le corps d'une réponse
sans vérifier son statut, puis poser le marqueur `enriched_at`, rend l'échec **définitif** : la ligne
est considérée comme traitée et ne sera plus jamais reprise.

```php
// ❌ Ce qui a cassé 2022-2023 — le payload d'erreur était écrit et enriched_at posé
$rawResponse = $this->inseeConnector->send(new GetInseeSirene($siren));
$raw         = $rawResponse->json();          // {"message":"Rate limit exceeded!","http_status_code":429}
$updateQuery->update([... 'sirene_raw' => json_encode($raw), 'enriched_at' => now()]);

// ✅ Garde-fou — sortir AVANT tout write, la ligne reste retentable
if ($rawResponse->failed()) {
    Log::warning("… réponse INSEE en échec pour {$siren}", ['status' => $rawResponse->status()]);
    return;
}
$raw = $rawResponse->json();
if (! is_array($raw) || ! isset($raw['uniteLegale'])) {   // 200 avec corps d'erreur
    return;
}
```

**Impact mesuré** : 480 076 lignes (85 % de 2022 et 2023) marquées enrichies sans données →
NAF à 16,6 % sur ces années contre 100 % en 2024-2025, invalidant toute analyse pluriannuelle.
Correction du stock via `bodacc:enrich-sirene --reset-errors`.

**Règle générale** : dans tout service d'enrichissement, le marqueur de traitement
(`enriched_at`, `claude_processed`, `siren_resolved_at`…) ne doit être posé **que** sur un succès
vérifié. Un `try/catch` ne suffit pas — une réponse HTTP 4xx/5xx ne lève pas d'exception avec Saloon.

⚠️ Piège associé : `enrichWithSirene()` appelle `$this->inseeConnector->send()` **directement**
pour récupérer `sirene_raw`, ce qui court-circuite la gestion du 429 d'`InseeService` (pause 60 s).
Les deux appels coexistent (`InseeService::fetch()` pour le DTO + le connecteur pour le brut).

### 17bis. `toCanonical()` ne borne pas la longueur — garder `truncate()` par-dessus

`bodacc_scan.code_naf` est un `varchar(6)` et MySQL tourne en `STRICT_TRANS_TABLES` : une valeur
trop longue est **rejetée**, pas tronquée. Or `NafService::toCanonical()` rend **inchangée** toute
chaîne qui n'est pas un code NAF — `'NON RENSEIGNÉ'` ressort à 13 caractères.

```php
// ❌ Le scan de la nuit échoue sur la première valeur non-code renvoyée par le BODACC
'code_naf' => $this->naf->toCanonical($fields['activiteprincipaleetablissement'] ?? null),

// ✅ La canonicalisation ne dispense pas de la borne
'code_naf' => $this->truncate($this->naf->toCanonical(...), 6),
```

Aucune valeur de ce type en base aujourd'hui (longueurs mesurées : 5 et 6 uniquement) — c'est un
piège armé, pas un incident. Les deux sites concernés : `parseAnnonce()` et `enrichWithSirene()`.

### 18. Un scan ciblé sur un mois ne laisse RIEN dans le job — `BodaccScanService::scanYear()`

`scanYear($year, $type, $dryRun, $onProgress, $onlyMonth)` sert **deux usages qui n'ont pas la même
autorité sur `bodacc_scan_jobs`** :

| Appel | Rôle du job | Écrit dans le job ? |
|-------|-------------|---------------------|
| `$onlyMonth === null` | décrit l'avancement du scan **intégral** de l'année | oui : `running` → `done`, checkpoints, compteurs |
| `$onlyMonth !== null` | passe **ciblée** (`--month` / `--refresh`) | **non** — état photographié puis restauré en `finally` |

Sans cette séparation, rafraîchir août rembobinait le checkpoint de l'ANNÉE à septembre
(`saveCheckpoint()` écrit `mois+1` en fin de mois) et laissait le job en `running`. Mesuré :
`done`/13000 → `running`/9000. C'est ce qui permet au cron quotidien de repasser sur les derniers
mois d'une année déjà `done` sans détruire son état de reprise — voir
[`app/Console/Commands/CLAUDE.md`](../Console/Commands/CLAUDE.md), option `--refresh`.

Corollaires appliqués dans la même méthode :

- **Un mois ciblé qui échoue ne fait pas passer l'ANNÉE en `failed`** — l'erreur est loggée avec son
  mois. Le job décrit le scan intégral, pas une passe de rafraîchissement.
- **La restauration passe par le QUERY BUILDER**, jamais par `$job->update()` — voir le piège
  générique dans [`app/Models/CLAUDE.md`](../Models/CLAUDE.md) (« Pièges critiques », n°6).

---

## Commandes associées

```bash
php artisan scoring:calculate          # Lance OpportunityScorer sur tous les is_target=true
php artisan vendeur:calculate-scores   # Lance VendeurScorer sur tous les vendeurs potentiels (cron 00h30)
php artisan valuation:calculate        # Lance ValuationCalculator
php artisan scores:recalculate-with-financials  # Après enrichissement Pappers
php artisan enrich:legifrance          # LegifranceService (BODACC local)
php artisan enrich:boamp               # ProcedureTimelineService (BODACC local)
php artisan listings:scrape --source=all     # JAL + Greffe + Transentreprise → table listings (cron 07h00)
php artisan listings:scrape --source=jal     # JAL seul (annonces-legales.fr)
php artisan listings:scrape --source=greffe  # Greffe seul (lelegaliste.fr)
php artisan listings:resolve-sirens          # Résolution différée SIREN (cron 08h00)
php artisan listings:cleanup                 # Vérification 404 URLs actives (cron dim. 09h00)
php artisan ma:watch-rss --source=all        # Presse M&A : fetch RSS + Claude + SIREN (cron 06h30)
php artisan ma:watch-rss --dry-run --skip-claude  # Test sans BDD ni Claude
```

---

> Historique des modifications : voir `git log`.

> Dernière mise à jour : 2026-08-19
