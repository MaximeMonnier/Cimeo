<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Jobs\SyncCompanyJob;
use App\Models\Company;
use App\Services\Company\CompanyAggregator;
use App\Services\Company\CompanySynchronizer;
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

        $query = Company::with('bodaccAnnouncements');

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
                $query->has('bodaccAnnouncements');
            } else {
                $query->doesntHave('bodaccAnnouncements');
            }
        }

        $companies = $query->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json($companies);
    }

    public function showEntreprises()
    {
        // Récupérer les secteurs distincts pour le filtre
        $sectors = Company::query()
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
        $departments = Company::query()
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
        $company = Company::where('siren', $siren)
            ->with(['bodaccAnnouncements', 'opportunityScore'])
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
            $company->load('bodaccAnnouncements');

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

}
