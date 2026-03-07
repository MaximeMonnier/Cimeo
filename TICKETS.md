# TICKETS — Audit Codebase M&A Platform

> Tickets générés suite à l'audit complet du 07/03/2026.
> Chaque ticket contient un prompt prêt à l'emploi pour un agent IA.

---

## Légende
- Criticité : CRITIQUE | MAJEUR | MOYEN | AMELIORATION
- Statut : `[ ]` À faire | `[x]` Terminé

---

## CRITIQUE — T1 — Export CSV sans pagination (crash mémoire)

**Fichier :** `app/Http/Controllers/OpportunitiesController.php` ligne 143
**Problème :** `$query->get()` charge potentiellement 5 000+ entreprises en RAM d'un coup lors de l'export CSV.

**Prompt agent :**
```
Dans le fichier app/Http/Controllers/OpportunitiesController.php, la méthode exportCsv() appelle ->get() sur une requête
qui peut retourner plusieurs milliers de résultats, ce qui peut provoquer un crash mémoire.

Modifie cette méthode pour utiliser ->chunk(500, ...) afin de streamer les données par blocs.
Le fichier CSV doit toujours être retourné comme une réponse streamée (response()->stream(...)) avec les mêmes
en-têtes et le même BOM UTF-8.
Le callback de stream doit ouvrir le fichier php://output, écrire les en-têtes CSV, puis itérer par chunk de 500
entreprises en appelant fputcsv() pour chaque ligne.
Ne change pas les colonnes exportées ni les séparateurs.
```

**Statut :** [ ]

---

## CRITIQUE — T2 — N+1 dans OpportunityScorer::generateRecommendation()

**Fichier :** `app/Services/Scoring/OpportunityScorer.php` ligne 148
**Problème :** `$company->financialData()->exists()` exécute une requête SQL pour chaque entreprise lors d'un batch de
scoring. Sur 5 000 entreprises = 5 000 requêtes supplémentaires.

**Prompt agent :**
```
Dans app/Services/Scoring/OpportunityScorer.php, la méthode generateRecommendation() contient cette ligne :
    $hasFinancial = $company->financialData()->exists();

Cette ligne exécute une requête SQL à chaque appel, ce qui est catastrophique en mode batch (scoreBatch).
La relation financialData est déjà eager-loadée par la commande CalculateOpportunityScoresCommand avant d'appeler
le scorer.

Remplace cette ligne par :
    $hasFinancial = $company->relationLoaded('financialData')
        ? $company->financialData->isNotEmpty()
        : $company->financialData()->exists();

Cela utilise la relation déjà chargée en mémoire si disponible, et ne fait une requête SQL que si la relation
n'est pas chargée.
```

**Statut :** [ ]

---

## CRITIQUE — T3 — Bug dateMax avec '-31' dans EntreprisesController

**Fichier :** `app/Http/Controllers/ModuleCessions/EntreprisesController.php` lignes 224 et 274
**Problème :** Le code ajoute `-31` au mois max pour filtrer les dates, mais tous les mois n'ont pas 31 jours
(février = bug silencieux).

**Prompt agent :**
```
Dans app/Http/Controllers/ModuleCessions/EntreprisesController.php, la méthode buildQueries() filtre les dates
avec ce pattern :
    $bodaccQuery->where('date_publication', '<=', $dateMax . '-31');
    $rcsQuery->where('date_changement', '<=', $dateMax . '-31');

Le problème : $dateMax est au format 'YYYY-MM' et ajouter '-31' est incorrect pour les mois courts
(février n'a pas de 31ème jour).

Remplace ces deux lignes par :
    use Carbon\Carbon;
    // Pour bodacc :
    $bodaccQuery->where('date_publication', '<=', Carbon::parse($dateMax . '-01')->endOfMonth()->toDateString());
    // Pour rcs :
    $rcsQuery->where('date_changement', '<=', Carbon::parse($dateMax . '-01')->endOfMonth()->toDateString());

Assure-toi que Carbon est importé en haut du fichier si ce n'est pas déjà le cas.
```

**Statut :** [ ]

---

## CRITIQUE — T4 — N+1 dans CompanyEnrichmentController::show()

**Fichier :** `app/Http/Controllers/Company/CompanyEnrichmentController.php` lignes 90-96
**Problème :** Les `enrichment_stats` font 6 requêtes SQL séparées (`exists()` x5 + `latest()->first()`) pour chaque
chargement de fiche entreprise.

**Prompt agent :**
```
Dans app/Http/Controllers/Company/CompanyEnrichmentController.php, la méthode show() calcule les enrichment_stats
avec 6 appels SQL séparés :
    'has_difficulty_reasons' => $company->difficultyReasons()->exists(),
    'has_timeline' => $company->procedureTimeline()->exists(),
    'has_financials' => $company->financialData()->exists(),
    'has_officers' => $company->officers()->exists(),
    'has_valuation' => $company->valuation()->exists(),
    'last_enriched' => $company->enrichmentLogs()->latest()->first()?->created_at,

Remplace ces appels par des vérifications sur les relations déjà chargées plus haut dans la même méthode.
Stocke les résultats des requêtes existantes dans des variables locales, puis réutilise ces variables dans
enrichment_stats :

    $difficultyReasons = $company->difficultyReasons()->orderBy('confidence', 'desc')->get()->map(...);
    $procedureTimeline = $company->procedureTimeline()->orderBy('event_date', 'desc')->get()->map(...);
    $financialData = $company->financialData()->orderBy('fiscal_year_end', 'desc')->limit(3)->get()->map(...);
    $officers = $company->officers()->whereNull('removal_date')->orderBy('appointment_date', 'desc')->get()->map(...);

Puis dans enrichment_stats :
    'has_difficulty_reasons' => $difficultyReasons->isNotEmpty(),
    'has_timeline' => $procedureTimeline->isNotEmpty(),
    'has_financials' => $financialData->isNotEmpty(),
    'has_officers' => $officers->isNotEmpty(),
    'has_valuation' => $company->valuation !== null,
    'last_enriched' => $company->enrichmentLogs()->latest()->value('created_at'),

Ne change pas la structure de la réponse JSON retournée.
```

**Statut :** [ ]

---

## MAJEUR — T5 — Supprimer le dead code CompanyController::stats()

**Fichiers :**
- `app/Http/Controllers/Company/CompanyController.php` lignes 163-245
- `routes/company.php` ligne 8

**Problème :** La méthode `stats()` et la route `/api/companies/stats` dupliquent exactement ce que fait
`DashboardController::index()`. Le Dashboard est maintenant rendu via Inertia SSR, cette route API n'est
plus appelée par le frontend.

**Prompt agent :**
```
Effectue les actions suivantes pour nettoyer le dead code de CompanyController :

1. Dans app/Http/Controllers/Company/CompanyController.php :
   - Supprime entièrement la méthode stats() (lignes ~163 à 245).
   - Supprime les imports inutilisés après suppression si besoin (BodaccAnnouncement, OpportunityScore).

2. Dans routes/company.php :
   - Supprime la ligne : Route::get('/api/companies/stats', [CompanyController::class, 'stats'])
     ->name('companies.stats');

3. Vérifie qu'aucun fichier frontend (resources/js/**) n'appelle '/api/companies/stats' avec grep.
   Si des appels existent, liste-les et ne supprime pas la route avant de les avoir migrés vers les
   données Inertia du DashboardController.

Ne touche pas aux autres méthodes de CompanyController.
```

**Statut :** [ ]

---

## MAJEUR — T6 — Centraliser la query "Top opportunités" dans CompanyRepository

**Fichiers :**
- `app/Http/Controllers/DashboardController.php` lignes 57-64
- `app/Http/Controllers/AnalyticsController.php` lignes 41-62
- `app/Console/Commands/CalculateOpportunityScoresCommand.php` lignes 156-163

**Problème :** La même jointure SQL `JOIN opportunity_scores ORDER BY score DESC LIMIT N` est copiée dans
3 endroits différents.

**Prompt agent :**
```
La requête pour récupérer les top opportunités par score est dupliquée dans 3 fichiers :
- DashboardController::index()
- AnalyticsController::index() (dans le cache)
- CalculateOpportunityScoresCommand::handle()

Voici la requête commune :
    Company::query()
        ->whereHas('opportunityScore')
        ->with('opportunityScore')
        ->join('opportunity_scores', 'companies.id', '=', 'opportunity_scores.company_id')
        ->orderByDesc('opportunity_scores.score')
        ->limit($n)
        ->select('companies.*')
        ->get();

1. Dans app/Repository/CompanyRepository.php, ajoute une méthode publique :
    public function getTopOpportunities(int $limit = 10): \Illuminate\Database\Eloquent\Collection

   Cette méthode doit exécuter la requête ci-dessus et retourner la collection.

2. Dans DashboardController, injecte CompanyRepository dans le constructeur et remplace la requête
   dupliquée par $this->repository->getTopOpportunities(10).

3. Dans AnalyticsController, fais de même à l'intérieur du Cache::remember().

4. Dans CalculateOpportunityScoresCommand::handle(), résous CompanyRepository via
   app(CompanyRepository::class)->getTopOpportunities(5).

Ne change pas la structure des données retournées ni le rendu Inertia.
```

**Statut :** [ ]

---

## MAJEUR — T7 — Centraliser les interfaces TypeScript dupliquées

**Fichiers :**
- `resources/js/pages/Opportunites.tsx` lignes 28-56
- `resources/js/pages/Entreprises.tsx` lignes 30-59
- `resources/js/types/index.ts`

**Problème :** Les interfaces `Company` (locale), `Valuation`, et `PaginatedResponse` sont copiées-collées
à l'identique dans les deux pages.

**Prompt agent :**
```
Dans resources/js/types/index.ts, ajoute les interfaces manquantes suivantes (vérifie d'abord qu'elles
n'existent pas déjà pour éviter les doublons) :

interface Valuation {
    valuation_min: number;
    valuation_median: number;
    valuation_max: number;
    confidence: string;
}

interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
}

Enrichis également l'interface Company existante dans types/index.ts avec les champs manquants :
    city: string;
    postal_code: string;
    naf_code: string;
    is_favorite?: boolean;
    valuation?: Valuation;

Puis dans resources/js/pages/Opportunites.tsx :
- Supprime les interfaces locales Company, Valuation, PaginatedResponse
- Ajoute l'import : import type { Company, Valuation, PaginatedResponse } from '@/types';

Puis dans resources/js/pages/Entreprises.tsx :
- Supprime les interfaces locales Company, Valuation, PaginatedResponse
- Ajoute l'import : import type { Company, Valuation, PaginatedResponse } from '@/types';

Adapte les usages si le typing change légèrement (ex: is_favorite devient optionnel).
```

**Statut :** [ ]

---

## MAJEUR — T8 — Supprimer le ValuationCard doublon

**Fichiers :**
- `resources/js/components/ValuationCard.tsx` (orphelin à la racine)
- `resources/js/components/company/ValuationCard.tsx` (celui utilisé)

**Problème :** Deux fichiers ValuationCard coexistent. Seul `company/ValuationCard.tsx` est importé dans
`EntrepriseDetails.tsx`.

**Prompt agent :**
```
1. Lis les deux fichiers suivants et compare leur contenu :
   - resources/js/components/ValuationCard.tsx
   - resources/js/components/company/ValuationCard.tsx

2. Vérifie avec grep dans tout resources/js/ lequel des deux est importé et où.

3. Si resources/js/components/ValuationCard.tsx n'est importé nulle part (ou seulement dans des fichiers
   eux-mêmes inutilisés), supprime-le.

4. Si resources/js/components/ValuationCard.tsx contient du code utile absent de l'autre, fusionne le code
   manquant dans resources/js/components/company/ValuationCard.tsx, puis supprime le fichier racine.

5. Vérifie qu'aucune erreur de compilation TypeScript ne subsiste après la suppression.
```

**Statut :** [ ]

---

## MAJEUR — T9 — Extraire getLevelBadge en utilitaire partagé

**Fichiers :**
- `resources/js/pages/Dashboard.tsx` lignes 53-61
- `resources/js/pages/Opportunites.tsx`
- `resources/js/pages/Analytics.tsx`

**Problème :** La même map de couleurs pour les niveaux de score est redéfinie dans plusieurs composants.

**Prompt agent :**
```
La fonction getLevelBadge et la map de couleurs associée aux niveaux de score M&A sont dupliquées dans
plusieurs pages.

1. Dans resources/js/lib/utils.ts (ou crée resources/js/lib/score-utils.ts si le fichier utils.ts ne
   convient pas), ajoute :

    export type ScoreLevel = 'excellent' | 'good' | 'medium' | 'low';

    export const LEVEL_COLORS: Record<ScoreLevel, string> = {
        excellent: 'bg-green-100 text-green-800 border-green-200',
        good: 'bg-blue-100 text-blue-800 border-blue-200',
        medium: 'bg-yellow-100 text-yellow-800 border-yellow-200',
        low: 'bg-red-100 text-red-800 border-red-200',
    };

    export function getLevelBadgeClass(level: string): string {
        return LEVEL_COLORS[level as ScoreLevel] ?? LEVEL_COLORS.medium;
    }

2. Dans resources/js/pages/Dashboard.tsx :
   - Supprime la fonction getLevelBadge locale
   - Importe getLevelBadgeClass depuis le fichier utils
   - Remplace les appels getLevelBadge(...) par getLevelBadgeClass(...)

3. Fais de même dans resources/js/pages/Opportunites.tsx et Analytics.tsx.

Ne change pas le rendu visuel.
```

**Statut :** [ ]

---

## MAJEUR — T10 — Centraliser la query secteurs/départements dans CompanyRepository

**Fichiers :**
- `app/Http/Controllers/Company/CompanyController.php` lignes 66-94
- `app/Http/Controllers/OpportunitiesController.php` lignes 20-49

**Problème :** Les deux méthodes `showEntreprises()` et `index()` (OpportunitiesController) font exactement
les mêmes requêtes pour récupérer les secteurs NAF distincts et les départements.

**Prompt agent :**
```
Dans app/Repository/CompanyRepository.php, ajoute deux méthodes :

1. public function getDistinctSectors(bool $onlyScoredCompanies = false): \Illuminate\Support\Collection
   Contenu :
    return Company::query()
        ->when($onlyScoredCompanies, fn($q) => $q->whereHas('opportunityScore'))
        ->whereNotNull('naf_code')
        ->select('naf_code', 'ape_label')
        ->distinct()
        ->orderBy('naf_code')
        ->get()
        ->map(fn($c) => [
            'value' => substr($c->naf_code, 0, 2),
            'label' => substr($c->naf_code, 0, 2) . ' - ' . ($c->ape_label
                ? substr($c->ape_label, 0, 40)
                : 'Secteur inconnu'),
        ])
        ->unique('value')
        ->values();

2. public function getDistinctDepartments(bool $onlyScoredCompanies = false): \Illuminate\Support\Collection
   Contenu :
    return Company::query()
        ->when($onlyScoredCompanies, fn($q) => $q->whereHas('opportunityScore'))
        ->whereNotNull('postal_code')
        ->select(DB::raw('SUBSTRING(postal_code, 1, 2) as dept'))
        ->distinct()
        ->orderBy('dept')
        ->get()
        ->pluck('dept')
        ->filter()
        ->values();

Puis dans app/Http/Controllers/Company/CompanyController.php::showEntreprises() :
- Injecte CompanyRepository dans le constructeur via le container Laravel
- Remplace les deux blocs de requêtes par :
    $sectors = $this->repository->getDistinctSectors(false);
    $departments = $this->repository->getDistinctDepartments(false);

Dans app/Http/Controllers/OpportunitiesController.php::index() :
- Fais de même avec $onlyScoredCompanies = true.

Assure-toi d'ajouter l'import DB dans le Repository si manquant.
```

**Statut :** [ ]

---

## MOYEN — T11 — Ajouter le cache sur DashboardController

**Fichier :** `app/Http/Controllers/DashboardController.php`

**Problème :** Le Dashboard exécute 6 requêtes SQL sans cache à chaque visite, alors que AnalyticsController
cache ses données 1h.

**Prompt agent :**
```
Dans app/Http/Controllers/DashboardController.php, enveloppe le calcul des stats et du topOpportunities
dans un Cache::remember() de 30 minutes.

1. Ajoute l'import : use Illuminate\Support\Facades\Cache;

2. Enveloppe le bloc de calcul des stats dans :
    $stats = Cache::remember('dashboard.stats', 1800, function () {
        // ... tout le bloc de calcul existant des stats
    });

3. Enveloppe le topOpportunities dans :
    $topOpportunities = Cache::remember('dashboard.top_opportunities', 1800, function () {
        // ... la requête actuelle
    });

4. Dans app/Console/Commands/CalculateOpportunityScoresCommand.php, après la sauvegarde des scores en base,
   ajoute :
    Cache::forget('dashboard.stats');
    Cache::forget('dashboard.top_opportunities');
    Cache::forget('analytics.index');

5. Ajoute les mêmes Cache::forget() dans app/Console/Commands/CalculateValuationsCommand.php après les
   sauvegardes.

Importe Cache dans les deux commandes si manquant.
```

**Statut :** [ ]

---

## MOYEN — T12 — Optimiser scoreRanges en une seule requête SQL

**Fichier :** `app/Http/Controllers/AnalyticsController.php` lignes 31-38

**Problème :** 7 requêtes `COUNT + WHERE` séparées pour calculer la distribution des scores alors qu'une
seule requête `CASE WHEN` suffit.

**Prompt agent :**
```
Dans app/Http/Controllers/AnalyticsController.php, le bloc scoreRanges exécute 7 requêtes SQL séparées :
    '90-100' => OpportunityScore::whereBetween('score', [90, 100])->count(),
    '80-89'  => OpportunityScore::whereBetween('score', [80, 89])->count(),
    ...

Remplace ce bloc par une seule requête SQL avec CASE WHEN :

    $rawRanges = \Illuminate\Support\Facades\DB::table('opportunity_scores')
        ->selectRaw("
            SUM(CASE WHEN score BETWEEN 90 AND 100 THEN 1 ELSE 0 END) as `90-100`,
            SUM(CASE WHEN score BETWEEN 80 AND 89  THEN 1 ELSE 0 END) as `80-89`,
            SUM(CASE WHEN score BETWEEN 70 AND 79  THEN 1 ELSE 0 END) as `70-79`,
            SUM(CASE WHEN score BETWEEN 60 AND 69  THEN 1 ELSE 0 END) as `60-69`,
            SUM(CASE WHEN score BETWEEN 50 AND 59  THEN 1 ELSE 0 END) as `50-59`,
            SUM(CASE WHEN score BETWEEN 40 AND 49  THEN 1 ELSE 0 END) as `40-49`,
            SUM(CASE WHEN score < 40              THEN 1 ELSE 0 END) as `0-39`
        ")
        ->first();

    $scoreRanges = [
        '90-100' => (int) $rawRanges->{'90-100'},
        '80-89'  => (int) $rawRanges->{'80-89'},
        '70-79'  => (int) $rawRanges->{'70-79'},
        '60-69'  => (int) $rawRanges->{'60-69'},
        '50-59'  => (int) $rawRanges->{'50-59'},
        '40-49'  => (int) $rawRanges->{'40-49'},
        '0-39'   => (int) $rawRanges->{'0-39'},
    ];

Assure-toi que DB est importé. Ne change pas la structure de $scoreRanges retournée au frontend.
```

**Statut :** [ ]

---

## MOYEN — T13 — Remplacer les `<a href>` par `<Link>` Inertia

**Fichiers :**
- `resources/js/pages/Dashboard.tsx` lignes 177, 199
- `resources/js/pages/EntrepriseDetails.tsx` lignes 58-63

**Problème :** Les liens `<a href="...">` provoquent un rechargement complet de la page, annulant le bénéfice
de l'architecture SPA Inertia.

**Prompt agent :**
```
Dans les fichiers suivants, remplace les liens <a href="..."> de navigation interne par le composant
<Link> d'Inertia :

1. Ajoute l'import en haut de chaque fichier concerné :
   import { Link } from '@inertiajs/react';

2. Dans resources/js/pages/Dashboard.tsx :
   - Le lien "Voir tout" vers /entreprise?view=opportunities :
     <a href="/entreprise?view=opportunities" ...> => <Link href="/entreprise?view=opportunities" ...>
   - Les liens vers les fiches entreprises dans la liste :
     <a href={`/entreprise/${company.siren}`} ...> => <Link href={`/entreprise/${company.siren}`} ...>

3. Dans resources/js/pages/EntrepriseDetails.tsx :
   - Le bouton retour <a href="/entreprise" ...> => <Link href="/entreprise" ...>

4. Vérifie dans Entreprises.tsx et Opportunites.tsx qu'il n'y a pas d'autres <a href="..."> de
   navigation interne à remplacer.

Les liens vers des URLs externes (hors application) doivent rester des <a> normaux.
Ne change pas le style ni les classes CSS des éléments.
```

**Statut :** [ ]

---

## MOYEN — T14 — Typer correctement EnrichmentData dans EntrepriseDetails.tsx

**Fichier :** `resources/js/pages/EntrepriseDetails.tsx` lignes 20-33

**Problème :** Les tableaux d'enrichissement sont typés `any[]`, perdant toute sécurité de type sur des
données affichées directement.

**Prompt agent :**
```
Dans resources/js/pages/EntrepriseDetails.tsx, l'interface EnrichmentData utilise any[] pour toutes
les relations enrichies.

1. Définis des interfaces précises (dans types/index.ts ou directement dans le fichier) :

interface DifficultyReason {
    id: number;
    reason: string;
    confidence: number;
    source_type: string | null;
    source_excerpt: string | null;
    detected_date: string | null;
}

interface ProcedureEvent {
    id: number;
    event_type: string;
    event_date: string | null;
    description: string | null;
    court_name: string | null;
    case_number: string | null;
}

interface FinancialEntry {
    id: number;
    fiscal_year: string | null;
    revenue: number | null;
    profit: number | null;
    ebitda: number | null;
    debt: number | null;
    debt_ratio: number | null;
    liquidity_ratio: number | null;
    profitability_margin: number | null;
    revenue_trend: string | null;
    profit_trend: string | null;
}

interface Officer {
    id: number;
    full_name: string;
    role: string | null;
    role_type: string | null;
    appointment_date: string | null;
}

2. Remplace dans l'interface EnrichmentData :
    difficulty_reasons: DifficultyReason[];
    procedure_timeline: ProcedureEvent[];
    financial_data: FinancialEntry[];
    officers: Officer[];

3. Adapte les props des composants enfants (DifficultyReasonsCard, ProcedureTimelineCard,
   FinancialDataCard, OfficersListCard) pour accepter ces types précis si ce n'est pas déjà le cas.
```

**Statut :** [ ]

---

## MOYEN — T15 — Ajouter debounce sur les champs de recherche

**Fichiers :**
- `resources/js/pages/Entreprises.tsx`
- `resources/js/pages/Opportunites.tsx`

**Problème :** Chaque frappe dans le champ de recherche déclenche immédiatement un appel API, surchargeant
le serveur inutilement.

**Prompt agent :**
```
Dans resources/js/pages/Entreprises.tsx et resources/js/pages/Opportunites.tsx, la recherche déclenche
un fetch API à chaque changement du champ texte sans délai.

1. Crée un hook custom dans resources/js/hooks/use-debounce.ts :

import { useState, useEffect } from 'react';

export function useDebounce<T>(value: T, delay: number): T {
    const [debouncedValue, setDebouncedValue] = useState<T>(value);

    useEffect(() => {
        const timer = setTimeout(() => setDebouncedValue(value), delay);
        return () => clearTimeout(timer);
    }, [value, delay]);

    return debouncedValue;
}

2. Dans Entreprises.tsx :
   - Importe useDebounce
   - Crée un état séparé pour la valeur brute du champ : const [searchInput, setSearchInput] = useState('');
   - Applique le debounce : const search = useDebounce(searchInput, 300);
   - Le champ <Input> est lié à searchInput (valeur immédiate pour l'affichage)
   - Le useEffect qui déclenche le fetch dépend de search (valeur debouncée)
   - Assure-toi que le changement de search remet currentPage à 1

3. Fais de même dans Opportunites.tsx.

Ne change pas le comportement des autres filtres (secteur, département, slider de score) qui peuvent
rester sans debounce car ils ne génèrent pas de frappe continue.
```

**Statut :** [ ]

---

## MOYEN — T16 — Valider les inputs des filtres dans OpportunitiesController

**Fichier :** `app/Http/Controllers/OpportunitiesController.php`

**Problème :** Les paramètres de filtre (`score_min`, `score_max`, `effectifs_min`, etc.) sont utilisés
sans validation, permettant des valeurs arbitraires en entrée.

**Prompt agent :**
```
Dans app/Http/Controllers/OpportunitiesController.php, les méthodes list() et exportCsv() utilisent
directement $request->score_min, $request->departments, etc. sans validation.

1. Crée le fichier app/Http/Requests/OpportunityFilterRequest.php :

namespace App\Http\Requests;
use Illuminate\Foundation\Http\FormRequest;

class OpportunityFilterRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'score_min'       => 'sometimes|integer|min:0|max:100',
            'score_max'       => 'sometimes|integer|min:0|max:100',
            'level'           => 'sometimes|array',
            'level.*'         => 'in:excellent,good,medium,low',
            'sectors'         => 'sometimes|array',
            'sectors.*'       => 'string|max:5',
            'departments'     => 'sometimes|array',
            'departments.*'   => 'string|max:3',
            'effectifs_min'   => 'sometimes|integer|min:0',
            'effectifs_max'   => 'sometimes|integer|min:0',
            'health_status'   => 'sometimes|array',
            'health_status.*' => 'in:liquidation,judicial_recovery,collective_procedure,in_difficulty,healthy,unknown',
            'valuation_min'   => 'sometimes|integer|min:0',
            'valuation_max'   => 'sometimes|integer|min:0',
            'has_valuation'   => 'sometimes|in:true,false',
            'favorites_only'  => 'sometimes|in:true,false',
            'search'          => 'sometimes|string|max:100',
            'sort_by'         => 'sometimes|in:score,valuation,name,effectifs,city',
            'sort_order'      => 'sometimes|in:asc,desc',
            'per_page'        => 'sometimes|integer|in:10,20,50,100',
            'page'            => 'sometimes|integer|min:1',
        ];
    }
}

2. Dans OpportunitiesController, remplace le type-hint Request par OpportunityFilterRequest dans
   les méthodes list() et exportCsv().

3. Dans la méthode applyFilters(), remplace les $request->has() par $request->filled() pour les
   champs scalaires (filled() retourne false pour les chaînes vides, has() ne le fait pas).
```

**Statut :** [ ]

---

## MOYEN — T17 — Clarifier la route /opportunites et la page Opportunites.tsx

**Fichiers :**
- `routes/web.php` lignes 27-29
- `resources/js/pages/Opportunites.tsx`
- `resources/js/pages/Entreprises.tsx`

**Problème :** La route `/opportunites` redirige vers `/entreprise?view=opportunities`. La page
`Entreprises.tsx` gère déjà les deux modes via `ViewMode`. La page `Opportunites.tsx` est un doublon
potentiellement mort.

**Prompt agent :**
```
Analyse la situation suivante et effectue le nettoyage approprié :

1. Lis resources/js/pages/Opportunites.tsx et resources/js/pages/Entreprises.tsx.
2. Compare leur contenu et fonctionnalités (filtres, tableau, pagination).
3. Vérifie dans routes/web.php et routes/company.php si Inertia::render('Opportunites') est encore
   appelé quelque part (pas seulement une redirection).
4. Vérifie dans app-sidebar-layout.tsx si un lien pointe vers une URL qui rendrait Opportunites.tsx
   directement.

Si Opportunites.tsx n'est plus rendu nulle part via Inertia :
- Supprime le fichier resources/js/pages/Opportunites.tsx
- Mets à jour le commentaire dans routes/web.php pour clarifier que /opportunites redirige
  vers /entreprise?view=opportunities

Si Opportunites.tsx est encore utilisé quelque part :
- Liste les différences fonctionnelles avec Entreprises.tsx
- Migre les fonctionnalités manquantes dans Entreprises.tsx
- Puis supprime Opportunites.tsx et redirige la route vers /entreprise?view=opportunities

Ne supprime aucun fichier sans avoir confirmé son absence d'usage.
```

**Statut :** [ ]

---

## MOYEN — T18 — Unifier les deux routes Dashboard

**Fichier :** `routes/web.php` lignes 9 et 34-36

**Problème :** `GET /` et `GET /dashboard` pointent vers le même controller mais avec des middlewares
différents. C'est confus et redondant.

**Prompt agent :**
```
Dans routes/web.php, deux routes pointent vers le même DashboardController::index() :
    Route::get('/', [DashboardController::class, 'index'])->name('home');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard'); // sous auth

Choisie l'Option A et implémente-la :

Option A (application sans auth obligatoire sur le dashboard) :
1. Supprime la route GET /dashboard du groupe middleware auth
2. Garde uniquement Route::get('/', ...) ->name('home')
3. Dans app-sidebar-layout.tsx, vérifie que route('home') est utilisé pour le lien Dashboard
   et que route('dashboard') n'est plus référencé nulle part

Vérifie avec grep dans tout resources/js/ que le nom 'dashboard' n'est plus utilisé dans des
appels route('dashboard') avant de supprimer la route.
Si des appels à route('dashboard') existent, remplace-les par route('home') avant de supprimer.
```

**Statut :** [ ]

---

## AMELIORATION — T19 — Migrer BodaccAnnouncementDisplay.jsx vers TypeScript

**Fichier :** `resources/js/components/BodaccAnnouncementDisplay.jsx`

**Problème :** Seul fichier `.jsx` restant dans le projet. Sans types, non maintenu, probablement inutilisé.

**Prompt agent :**
```
1. Vérifie avec grep dans tout resources/js/ si BodaccAnnouncementDisplay est importé quelque part.

2. Si le fichier n'est importé nulle part :
   - Supprime resources/js/components/BodaccAnnouncementDisplay.jsx
   - Fin du ticket.

3. Si le fichier est utilisé :
   - Lis son contenu complet
   - Crée un nouveau fichier resources/js/components/BodaccAnnouncementDisplay.tsx avec les mêmes
     fonctionnalités mais typées
   - Les props doivent utiliser l'interface BodaccAnnouncement déjà définie dans
     resources/js/types/index.ts
   - Supprime l'ancien fichier .jsx
   - Mets à jour l'import dans le fichier consommateur (.jsx -> .tsx)
   - Vérifie qu'il n'y a pas d'erreur TypeScript sur le fichier créé
```

**Statut :** [ ]

---

## AMELIORATION — T20 — Extraire un hook usePaginatedFetch

**Fichiers :**
- `resources/js/pages/Entreprises.tsx`
- `resources/js/pages/Opportunites.tsx`

**Problème :** Les deux pages ont le même pattern de ~80 lignes : états de pagination + useEffect + fetch
API + gestion du loading. Duplication de logique.

**Prompt agent :**
```
Les pages Entreprises.tsx et Opportunites.tsx partagent la même logique de fetch paginé :
- useState pour companies, loading, pagination
- useEffect qui construit une URL avec des query params et fetch()
- Gestion des erreurs et du loading state

1. Crée resources/js/hooks/use-paginated-fetch.ts :

import { useState, useEffect, useCallback, useRef } from 'react';

interface PaginationState {
    currentPage: number;
    lastPage: number;
    total: number;
    perPage: number;
}

interface UsePaginatedFetchOptions {
    perPage?: number;
}

interface UsePaginatedFetchResult<T> {
    data: T[];
    loading: boolean;
    pagination: PaginationState;
    setPage: (page: number) => void;
    refetch: () => void;
}

export function usePaginatedFetch<T>(
    url: string,
    params: Record<string, string | number | boolean | string[] | null | undefined>,
    options: UsePaginatedFetchOptions = {}
): UsePaginatedFetchResult<T>

Le hook doit :
- Gérer un state currentPage interne
- Construire automatiquement les URLSearchParams en filtrant les valeurs undefined/null/vides
- Remettre currentPage à 1 quand les params changent (hors changement de page explicite via setPage)
- Retourner data, loading, pagination, setPage, refetch
- Utiliser useRef pour éviter les race conditions (ignorer les réponses obsolètes)

2. Ensuite, refactorise resources/js/pages/Entreprises.tsx pour utiliser ce hook.
   - Identifie tous les useState et useEffect liés au fetch
   - Remplace-les par l'appel au hook
   - Vérifie que le comportement reste identique (filtres, tri, pagination)

3. Ne touche pas encore à Opportunites.tsx dans ce ticket.
   Valide d'abord que le hook fonctionne correctement dans Entreprises.tsx.
```

**Statut :** [ ]

---

## Récapitulatif

| Ticket | Criticité | Statut |
|--------|-----------|--------|
| T1 — Export CSV mémoire | CRITIQUE | [ ] |
| T2 — N+1 scorer batch | CRITIQUE | [ ] |
| T3 — Bug dateMax -31 | CRITIQUE | [ ] |
| T4 — N+1 enrichment stats | CRITIQUE | [ ] |
| T5 — Dead code CompanyController::stats() | MAJEUR | [ ] |
| T6 — Centraliser query top opportunités | MAJEUR | [ ] |
| T7 — Interfaces TypeScript dupliquées | MAJEUR | [ ] |
| T8 — ValuationCard doublon | MAJEUR | [ ] |
| T9 — getLevelBadge utilitaire partagé | MAJEUR | [ ] |
| T10 — Centraliser query secteurs/départements | MAJEUR | [ ] |
| T11 — Cache Dashboard | MOYEN | [ ] |
| T12 — scoreRanges en une requête | MOYEN | [ ] |
| T13 — liens Inertia Link | MOYEN | [ ] |
| T14 — Typer EnrichmentData | MOYEN | [ ] |
| T15 — Debounce recherche | MOYEN | [ ] |
| T16 — Valider inputs filtres | MOYEN | [ ] |
| T17 — Clarifier route /opportunites | MOYEN | [ ] |
| T18 — Unifier routes Dashboard | MOYEN | [ ] |
| T19 — Migrer BodaccAnnouncementDisplay.jsx | AMELIORATION | [ ] |
| T20 — Hook usePaginatedFetch | AMELIORATION | [ ] |
