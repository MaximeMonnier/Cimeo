<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Company\CompanyAggregator;
use App\Services\Company\CompanySynchronizer;
use App\Jobs\SyncCompanyJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index(Request $request)
    {
        $search = $request->query('search');
        $healthStatus = $request->query('health_status');
        $isTarget = $request->query('is_target');
        $hasAnnouncements = $request->query('has_announcements');

        $query = \App\Models\Company::with('annonces');

        // Appliquer la recherche si présente
        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('siren', 'like', "%{$search}%")
                  ->orWhere('activity', 'like', "%{$search}%")
                  ->orWhere('ape_label', 'like', "%{$search}%")
                  ->orWhere('address', 'like', "%{$search}%")
                  ->orWhere('category', 'like', "%{$search}%");
            });
        }

        // Filtrer par statut de santé
        if ($healthStatus && $healthStatus !== 'all') {
            $query->where('health_status', $healthStatus);
        }

        // Filtrer par cible
        if ($isTarget !== null && $isTarget !== '') {
            $query->where('is_target', $isTarget === 'true' || $isTarget === '1');
        }

        // Filtrer par présence d'annonces
        if ($hasAnnouncements !== null && $hasAnnouncements !== '') {
            if ($hasAnnouncements === 'true' || $hasAnnouncements === '1') {
                $query->has('annonces');
            } else {
                $query->doesntHave('annonces');
            }
        }

        $companies = $query->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json($companies);
    }

    public function showEntreprises()
    {
        // Récupérer les secteurs distincts pour le filtre
        $sectors = \App\Models\Company::query()
            ->whereNotNull('naf_code')
            ->select('naf_code', 'ape_label')
            ->distinct()
            ->orderBy('naf_code')
            ->get()
            ->map(fn($c) => [
                'value' => substr($c->naf_code, 0, 2),
                'label' => substr($c->naf_code, 0, 2) . ' - ' . ($c->ape_label ? substr($c->ape_label, 0, 40) : 'Secteur inconnu'),
            ])
            ->unique('value')
            ->values();

        // Récupérer les départements distincts pour le filtre
        $departments = \App\Models\Company::query()
            ->whereNotNull('postal_code')
            ->select(DB::raw('SUBSTRING(postal_code, 1, 2) as dept'))
            ->distinct()
            ->orderBy('dept')
            ->get()
            ->pluck('dept')
            ->filter()
            ->values();

        return Inertia::render('Entreprises', [
            'sectors' => $sectors,
            'departments' => $departments,
        ]);
    }
    public function show(string $siren)
    {
        $company = \App\Models\Company::where('siren', $siren)
            ->with(['annonces', 'opportunityScore'])
            ->firstOrFail();

        return Inertia::render('EntrepriseDetails', [
            'company' => $company
        ]);
    }

    public function showApi(string $siren)
    {
        $company = app(CompanyAggregator::class)->fetch($siren);

        return response()->json($company);
    }

    public function sync(string $siren)
    {
        dispatch(new SyncCompanyJob($siren));
        return response()->json(['message' => 'Synchronisation lancée']);
    }

    public function search(Request $request)
    {
        $siren = $request->input('siren');

        if (!$siren) {
            return response()->json([
                'error' => 'Le SIREN est requis'
            ], 400);
        }

        // Validation du format SIREN (9 chiffres)
        if (!preg_match('/^\d{9}$/', $siren)) {
            return response()->json([
                'error' => 'Le SIREN doit contenir exactement 9 chiffres'
            ], 400);
        }

        try {
            // Synchronisation via le CompanySynchronizer
            $synchronizer = app(CompanySynchronizer::class);
            $company = $synchronizer->sync($siren);

            // Charger les annonces liées
            $company->load('annonces');

            return response()->json([
                'success' => true,
                'data' => $company
            ]);
        } catch (\Exception $e) {
            \Log::error('Erreur lors de la recherche d\'entreprise', [
                'siren' => $siren,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'error' => 'Entreprise non trouvée ou erreur lors de la récupération des données',
                'message' => $e->getMessage()
            ], 404);
        }
    }

    public function stats()
    {
        $total = \App\Models\Company::count();
        $targets = \App\Models\Company::where('is_target', true)->count();

        $byStatus = \App\Models\Company::selectRaw('health_status, COUNT(*) as count')
            ->groupBy('health_status')
            ->pluck('count', 'health_status');

        // Stats pour le nouveau Dashboard
        $totalScored = \App\Models\Company::whereHas('opportunityScore')->count();
        $totalValuations = \App\Models\Company::whereHas('valuation')->count();

        // Score moyen et comptage par niveau
        $scoreStats = \App\Models\OpportunityScore::selectRaw('
            AVG(score) as avg_score,
            SUM(CASE WHEN level = "excellent" THEN 1 ELSE 0 END) as excellent_count,
            SUM(CASE WHEN level = "good" THEN 1 ELSE 0 END) as good_count
        ')->first();

        // Liquidations
        $liquidations = \App\Models\Company::where('health_status', 'liquidation')->count();

        // Recent scans basés sur last_synced_at
        $recentScans = \App\Models\Company::selectRaw('
            DATE(last_synced_at) as created_at,
            COUNT(*) as companies_synchronized,
            COUNT(*) as total_siren_detected
        ')
        ->whereNotNull('last_synced_at')
        ->groupBy(\DB::raw('DATE(last_synced_at)'))
        ->orderBy('created_at', 'desc')
        ->take(5)
        ->get()
        ->map(function($scan, $index) {
            return [
                'id' => $index + 1,
                'created_at' => $scan->created_at,
                'total_siren_detected' => $scan->total_siren_detected,
                'companies_synchronized' => $scan->companies_synchronized,
            ];
        });

        // Optimisation : utiliser withCount au lieu de with pour éviter de charger toutes les annonces
        $recentlyScanned = \App\Models\Company::whereNotNull('last_synced_at')
            ->orderBy('last_synced_at', 'desc')
            ->take(5)
            ->withCount('annonces') // Juste le nombre d'annonces, pas toutes les données
            ->get();

        $totalAnnouncements = \App\Models\BodaccAnnouncement::count();
        $collectiveProcedures = \App\Models\BodaccAnnouncement::where('is_collective_procedure', true)->count();

        return response()->json([
            // Données Dashboard
            'total_companies' => $total,
            'total_targets' => $targets,
            'total_scored' => $totalScored,
            'total_valuations' => $totalValuations,
            'avg_score' => $scoreStats->avg_score ?? 0,
            'excellent_count' => $scoreStats->excellent_count ?? 0,
            'good_count' => $scoreStats->good_count ?? 0,
            'liquidations' => $liquidations,
            'recent_scans' => $recentScans,

            // Anciennes données (pour compatibilité)
            'total' => $total,
            'targets' => $targets,
            'by_status' => [
                'healthy' => $byStatus['healthy'] ?? 0,
                'liquidation' => $byStatus['liquidation'] ?? 0,
                'judicial_recovery' => $byStatus['judicial_recovery'] ?? 0,
                'collective_procedure' => $byStatus['collective_procedure'] ?? 0,
                'in_difficulty' => $byStatus['in_difficulty'] ?? 0,
                'unknown' => $byStatus['unknown'] ?? 0,
            ],
            'recent_scans_legacy' => $recentlyScanned,
            'announcements' => [
                'total' => $totalAnnouncements,
                'collective_procedures' => $collectiveProcedures,
            ],
        ]);
    }
}
