<?php

namespace App\Http\Controllers\Bodacc;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\ApiResponds;
use App\Services\Bodacc\BodaccService;

class BodaccController extends Controller
{
    use ApiResponds;

    public function getBodaccData(string $siren)
    {
        $dto = app(BodaccService::class)->fetch($siren);

        return $this->apiSuccess(['data' => $dto]);
    }
}
