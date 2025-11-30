<?php

namespace App\Http\Controllers\Company;

use App\Http\Controllers\Controller;
use App\Services\Company\CompanyAggregator;

class CompanyController extends Controller
{
    public function show(string $siren)
    {
        $company = app(CompanyAggregator::class)->fetch($siren);

        return response()->json($company);
    }
}
