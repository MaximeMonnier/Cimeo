<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Company\CompanyAggregator;
use App\Jobs\SyncCompanyJob;

class CompanyController extends Controller
{
    public function show(string $siren)
    {
        $company = app(CompanyAggregator::class)->fetch($siren);

        return response()->json($company);
    }

    public function sync(string $siren)
    {
        dispatch(new SyncCompanyJob($siren));
        return response()->json(['message' => 'Synchronisation lancée']);
    }
}
