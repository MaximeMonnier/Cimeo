<?php

namespace App\Http\Controllers\Insee;

use App\Http\Controllers\Controller;
use App\Services\Insee\InseeService;



class InseeController extends Controller
{
    public function getSirenData(string $siren)
    {
        $dto = app(InseeService::class)->fetch($siren);

        return response()->json($dto);
    }
}