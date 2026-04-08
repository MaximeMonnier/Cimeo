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
└── AdminStatusService.php
```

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

⚠️ **Inconsistance DI** : `SectorCriterion` est injecté dans `OpportunityScorer` (car il a besoin de `NafService`), mais les 4 autres critères sont instanciés avec `new` directement. Si un futur critère a des dépendances, aligner avec SectorCriterion (injection).

### 2. Stratégie de valorisation — `ValuationStrategy`
```php
interface ValuationStrategy {
    public function isApplicable(Company $company): bool;
    public function calculate(Company $company): MethodResult;
    public function getName(): string;
}
```
`ValuationCalculator` n'appelle `calculate()` que si `isApplicable()` retourne `true`.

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
foreach ($query->cursor() as $annonce) {   // ← PAS ->get() : streaming Doctrine
    // ...
}
```

**Règle** : `->get()` sans `->select()` sur une relation `HasMany` est interdit si la collection peut dépasser ~50 enregistrements. Utiliser `->select()` quand on n'a besoin que de certaines colonnes, `->cursor()` quand on n'itère qu'une fois.

### 5. NafService — Singleton
Enregistré comme singleton dans `AppServiceProvider`. Accepte les deux formats NAF :
- `"47.11Z"` (table `companies.naf_code`, source SIRENE)
- `"4711Z"` (table `bodacc_scan.code_naf`)

**Ne jamais dupliquer la logique NAF ailleurs.** Toujours passer par `NafService`.

---

## Règles à respecter

- **Pas d'accès HTTP dans les Services** — utiliser les connecteurs Saloon (`app/Http/Integrations/`)
- **Pas de `Request` Laravel dans les Services** — les données arrivent via DTOs ou Models
- **`LegifranceService` et `ProcedureTimelineService`** ne font aucun appel API — source = `bodacc_announcements` en base
- **Rate limits** : gérer dans le Service avec `usleep()`, pas dans les connecteurs
- **`CompanyQualifier::qualifyFromBodacc()`** trie les annonces par date DESC avant de chercher le premier match — l'annonce la plus récente détermine `health_status`

---

## Ce que Claude NE doit PAS faire ici

- Ajouter de la logique de routing ou de session dans un Service
- Créer un nouveau service d'enrichissement sans implémenter `EnrichesCompaniesBatch`
- Hardcoder des codes NAF ou des familles NAF — utiliser `NafService` ou `config/naf.php`
- Instancier un connecteur Saloon directement dans un Service — l'injecter via le constructeur
- Modifier les coefficients de scoring sans mettre à jour `CLAUDE.md` racine (section 4.2)
- Appeler `->get()` sans `->select()` sur `bodaccAnnouncements()` ou toute relation HasMany volumineuse — utiliser `->select()` ou `->cursor()`

---

## Commandes associées

```bash
php artisan scoring:calculate          # Lance OpportunityScorer sur tous les is_target=true
php artisan valuation:calculate        # Lance ValuationCalculator
php artisan scores:recalculate-with-financials  # Après enrichissement Pappers
php artisan enrich:legifrance          # LegifranceService (BODACC local)
php artisan enrich:boamp               # ProcedureTimelineService (BODACC local)
```

> Dernière mise à jour : 2026-04-08 — Ajout pattern 4 (mémoire relations volumineuses) : `->select()` sur `LegifranceService`, `->cursor()` sur `ProcedureTimelineService`.
