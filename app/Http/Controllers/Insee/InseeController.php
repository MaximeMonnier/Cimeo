<?php

namespace App\Http\Controllers\Insee;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Services\Insee\InseeService;

class InseeController extends Controller
{
    use ApiResponds;

    public function getSirenData(string $siren)
    {
        $dto = app(InseeService::class)->fetch($siren);

        return $this->apiSuccess(['data' => $dto]);
    }
}