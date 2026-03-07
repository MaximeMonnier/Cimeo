# TICKETS — Audit Codebase M&A Platform

> Tickets générés suite à l'audit complet du 07/03/2026.
> Chaque ticket contient un prompt prêt à l'emploi pour un agent IA.

---

## Légende

- Criticité : CRITIQUE | MAJEUR | MOYEN | AMELIORATION
- Statut : `[ ]` À faire | `[x]` Terminé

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

## MAJEUR — T21 — Supprimer la table `data_coverage_stats` (zombie)

**Fichier :** `database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php`
**Problème :** La table `data_coverage_stats` a été créée en décembre mais n'est jamais alimentée ni lue.
Aucun controller, aucun service, aucune commande ne fait référence au modèle `DataCoverageStat` en dehors
de sa propre définition. C'est du dead weight en BDD.

**Prompt agent :**

```
La table `data_coverage_stats` et son modèle associé sont des zombies : créés mais jamais utilisés.

1. Vérifie avec grep dans tout app/ et resources/ qu'aucun fichier (controller, service, vue, commande)
   n'importe ou n'utilise DataCoverageStat ou 'data_coverage_stats'.
   Si des usages sont trouvés, liste-les et ne supprime rien avant d'avoir analysé l'impact.

2. Si aucun usage n'est trouvé :
   a. Crée le fichier database/migrations/YYYY_MM_DD_HHMMSS_drop_data_coverage_stats_table.php
      (remplace YYYY_MM_DD_HHMMSS par la date et heure actuelles) avec :
      - up() : Schema::dropIfExists('data_coverage_stats');
      - down() : recrée la table avec les colonnes d'origine (copie depuis la migration de création)

   b. Supprime le fichier app/Models/DataCoverageStat.php

3. Exécute php artisan migrate pour appliquer la suppression.
4. Vérifie qu'aucune erreur ne subsiste.
```

**Statut :** [ ]

---

## MAJEUR — T22 — Supprimer la table `company_documents` (non implémentée)

**Fichier :** `database/migrations/2025_12_07_120004_create_company_documents_table.php`
**Problème :** La table `company_documents` est créée et la relation `Company::documents()` existe, mais
aucun `CompanyDocument::create()` n'existe dans le code. `LegifranceService` et `BoampService` importent
le modèle sans jamais l'utiliser. La table est vide en production. Elle était prévue pour stocker des URLs
de jugements mais n'a jamais été implémentée.

**Prompt agent :**

```
La table `company_documents` est définie mais jamais alimentée.

1. Vérifie avec grep dans tout app/ qu'aucun CompanyDocument::create(), ->documents()->create(), ou
   insert dans 'company_documents' n'existe.
   Vérifie également que CompanyEnrichmentController::show() retourne toujours un tableau vide pour
   la clé 'documents'.

2. Si aucune insertion n'est trouvée :
   a. Dans app/Models/Company.php, supprime la méthode documents() et l'import use App\Models\CompanyDocument;

   b. Dans app/Services/LegifranceService.php, supprime l'import use App\Models\CompanyDocument;
      (et tout code qui le référence, s'il y en a).

   c. Dans app/Services/BoampService.php, idem.

   d. Dans app/Http/Controllers/Company/CompanyEnrichmentController.php, supprime la ligne qui
      construit 'documents' => $company->documents()->...

   e. Supprime app/Models/CompanyDocument.php

   f. Crée une migration drop_company_documents_table avec :
      - up() : Schema::dropIfExists('company_documents');
      - down() : recrée la table (copie les colonnes depuis la migration d'origine)

3. Exécute php artisan migrate.
```

**Statut :** [ ]

---

## MOYEN — T23 — Vérifier et purger `companies.activity` et `companies.status`

**Fichier :** `database/migrations/2025_11_30_164001_companies.php` (migration originale)
**Problème :** Les colonnes `activity` (string) et `status` (string nullable) de la table `companies`
datent de la migration initiale. `health_status` (enum précis) a remplacé `status` pour la logique M&A,
et `ape_label` + `naf_code` couvrent déjà `activity`. Ces colonnes pourraient être des orphelines.

**Prompt agent :**

```
Deux colonnes de la table `companies` sont potentiellement inutiles : `activity` et `status`.

1. Analyse l'usage de `activity` :
   - grep -r "->activity" app/ resources/ --include="*.php" --include="*.tsx" --include="*.jsx"
   - grep -r "'activity'" app/ resources/ --include="*.php" --include="*.tsx" --include="*.jsx"
   - Vérifie si elle est dans le $fillable de Company.php
   - Vérifie si elle est alimentée dans CompanyRepository, AnnuaireEntreprisesService, BodaccScanService

2. Analyse l'usage de `status` :
   - Même commandes grep pour 'status' (attention aux faux positifs : 'health_status', 'status_code' etc.)
   - Distingue les usages de companies.status des autres statuts (HTTP, imports...)

3. Pour chaque colonne :
   - Si elle n'est jamais lue ni écrite dans le code applicatif :
     a. Crée une migration pour la supprimer avec dropColumn()
     b. Retire-la du $fillable de app/Models/Company.php
   - Si elle est encore utilisée quelque part :
     a. Documente l'usage trouvé dans ce ticket
     b. Ne supprime pas la colonne

4. Exécute php artisan migrate après chaque suppression validée.
```

**Statut :** [ ]

---

## MOYEN — T24 — Supprimer les index `company_id` redondants

**Fichiers :**

- `database/migrations/2025_12_07_120000_create_financial_data_table.php`
- `database/migrations/2025_12_12_175308_create_company_valuations_table.php`

**Problème :** Les deux migrations créent un `index('company_id')` manuel **en plus** d'une contrainte
qui rend déjà cet index superflu :

- `financial_data` : `unique(['company_id', 'fiscal_year_end'])` inclut déjà `company_id` comme préfixe
- `company_valuations` : `constrained()` sur la FK crée automatiquement un index sur `company_id`

Ces doublons consomment de l'espace disque et ralentissent les écritures inutilement.

**Prompt agent :**

```
Deux tables ont des index redondants sur company_id à supprimer.

1. Vérifie l'état réel des index en base :
   SHOW INDEX FROM financial_data WHERE Column_name = 'company_id';
   SHOW INDEX FROM company_valuations WHERE Column_name = 'company_id';
   (via php artisan tinker ou phpMyAdmin)

2. Si plusieurs index existent bien sur company_id dans ces tables, crée une migration :
   database/migrations/YYYY_MM_DD_drop_redundant_company_id_indexes.php

   public function up(): void
   {
       // financial_data : l'index solo est redondant avec l'unique (company_id, fiscal_year_end)
       Schema::table('financial_data', function (Blueprint $table) {
           $table->dropIndex(['company_id']); // supprime financial_data_company_id_index
       });

       // company_valuations : l'index solo est redondant avec la FK (constrained crée un index)
       Schema::table('company_valuations', function (Blueprint $table) {
           $table->dropIndex(['company_id']); // supprime company_valuations_company_id_index
       });
   }

   public function down(): void
   {
       Schema::table('financial_data', function (Blueprint $table) {
           $table->index('company_id');
       });
       Schema::table('company_valuations', function (Blueprint $table) {
           $table->index('company_id');
       });
   }

3. Exécute php artisan migrate.
4. Vérifie avec SHOW INDEX que les index FK et unique sont toujours présents.
```

**Statut :** [ ]

---

## MOYEN — T25 — Corriger `BodaccScan` : colonnes INPI absentes du `$fillable`

**Fichier :** `app/Models/BodaccScan.php`
**Problème :** Le modèle `BodaccScan` (multi-années, sans global scope) n'a pas les colonnes INPI dans
son `$fillable` ni dans ses `$casts`, contrairement à `BodaccScan2025`. Toute écriture INPI via ce modèle
serait silencieusement ignorée par Eloquent (mass assignment protection).

**Prompt agent :**

```
Dans app/Models/BodaccScan.php, les colonnes INPI ajoutées par la migration
2026_03_06_100001_add_inpi_columns_to_bodacc_scan.php sont absentes du $fillable et des $casts.

Compare le $fillable et les $casts de BodaccScan avec ceux de BodaccScan2025 (qui est à jour).

1. Ajoute dans $fillable de BodaccScan les colonnes manquantes :
   'capital_social',
   'devise_capital',
   'nom_dirigeant',
   'fonction_dirigeant',
   'forme_juridique_inpi',
   'nb_etablissements',
   'nb_representants',
   'inpi_has_bilans_pdf',
   'inpi_raw',
   'inpi_enriched_at',

2. Ajoute dans $casts de BodaccScan :
   'inpi_raw'            => 'array',
   'inpi_has_bilans_pdf' => 'boolean',
   'inpi_enriched_at'    => 'datetime',

3. Vérifie que BodaccScan2025 et BodaccScan ont désormais des $fillable et $casts identiques
   (à l'exception du global scope et du hook creating qui sont propres à BodaccScan2025).
```

**Statut :** [ ]

---

## AMELIORATION — T26 — Renommer `rcs_changes_2025` pour support multi-années

**Fichier :** `database/migrations/2026_03_03_100003_create_rcs_changes_2025_table.php`
**Problème :** La table `rcs_changes_2025` a l'année hardcodée dans son nom. Comme `bodacc_scan_2025`
a déjà été renommée en `bodacc_scan` + colonne `scan_year` pour gérer plusieurs années, la même logique
devrait s'appliquer ici pour maintenir la cohérence et éviter de créer `rcs_changes_2026` l'an prochain.

**Prompt agent :**

```
La table rcs_changes_2025 a l'année hardcodée dans son nom, ce qui est incohérent avec la table
bodacc_scan qui utilise une colonne scan_year pour le multi-années.

1. Crée une migration YYYY_MM_DD_rename_rcs_changes_2025_add_year.php qui :
   a. Renomme la table : Schema::rename('rcs_changes_2025', 'rcs_changes');
   b. Ajoute une colonne : $table->smallInteger('scan_year')->unsigned()->default(2025)->after('id')->index();
   c. Remplit les enregistrements existants : DB::table('rcs_changes')->update(['scan_year' => 2025]);
   d. Met à jour la contrainte unique pour intégrer scan_year :
      DROP INDEX rcs_changes_2025_siren_date_changement_type_changement_unique
      ADD UNIQUE KEY rcs_changes_siren_date_scan_year_unique (siren, date_changement, type_changement, scan_year)

2. Dans app/Models/RcsChange2025.php :
   - Renomme la classe en RcsChange (ou crée un alias de rétrocompatibilité)
   - Change protected $table = 'rcs_changes';
   - Ajoute un global scope WHERE scan_year = 2025 (comme BodaccScan2025) pour la rétrocompatibilité

3. Dans tous les fichiers qui utilisent RcsChange2025 :
   - Mets à jour les imports et les références

4. Exécute php artisan migrate et vérifie que les requêtes du module Cessions fonctionnent toujours.
```

**Statut :** [ ]

---

## Récapitulatif

| Ticket                                              | Criticité    | Statut |
| --------------------------------------------------- | ------------ | ------ |
| T1 — Export CSV mémoire                             | CRITIQUE     | [x]    |
| T2 — N+1 scorer batch                               | CRITIQUE     | [x]    |
| T3 — Bug dateMax -31                                | CRITIQUE     | [x]    |
| T4 — N+1 enrichment stats                           | CRITIQUE     | [x]    |
| T5 — Dead code CompanyController::stats()           | MAJEUR       | [x]    |
| T6 — Centraliser query top opportunités             | MAJEUR       | [x]    |
| T7 — Interfaces TypeScript dupliquées               | MAJEUR       | [ ]    |
| T8 — ValuationCard doublon                          | MAJEUR       | [ ]    |
| T9 — getLevelBadge utilitaire partagé               | MAJEUR       | [ ]    |
| T10 — Centraliser query secteurs/départements       | MAJEUR       | [ ]    |
| T11 — Cache Dashboard                               | MOYEN        | [ ]    |
| T12 — scoreRanges en une requête                    | MOYEN        | [ ]    |
| T13 — liens Inertia Link                            | MOYEN        | [ ]    |
| T14 — Typer EnrichmentData                          | MOYEN        | [ ]    |
| T15 — Debounce recherche                            | MOYEN        | [ ]    |
| T16 — Valider inputs filtres                        | MOYEN        | [ ]    |
| T17 — Clarifier route /opportunites                 | MOYEN        | [ ]    |
| T18 — Unifier routes Dashboard                      | MOYEN        | [ ]    |
| T19 — Migrer BodaccAnnouncementDisplay.jsx          | AMELIORATION | [ ]    |
| T20 — Hook usePaginatedFetch                        | AMELIORATION | [ ]    |
| T21 — Supprimer data_coverage_stats (zombie)        | MAJEUR       | [ ]    |
| T22 — Supprimer company_documents (non implémentée) | MAJEUR       | [ ]    |
| T23 — Purger companies.activity et .status          | MOYEN        | [ ]    |
| T24 — Supprimer index company_id redondants         | MOYEN        | [ ]    |
| T25 — BodaccScan colonnes INPI absentes du fillable | MOYEN        | [ ]    |
| T26 — Renommer rcs_changes_2025 multi-années        | AMELIORATION | [ ]    |
