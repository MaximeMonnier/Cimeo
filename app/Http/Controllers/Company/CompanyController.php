<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Company\CompanyAggregator;
use App\Services\Company\CompanySynchronizer;
use App\Jobs\SyncCompanyJob;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CompanyController extends Controller
{
    public function index()
    {
        $companies = \App\Models\Company::with('annonces')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json($companies);
    }

    public function showEntreprises()
    {
        return Inertia::render('Entreprises');
    }
    public function show(string $siren)
    {
        $company = \App\Models\Company::where('siren', $siren)
            ->with('annonces')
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
}
