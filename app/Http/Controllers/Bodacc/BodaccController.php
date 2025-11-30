<?php

namespace App\Http\Controllers\Bodacc;

use App\Http\Controllers\Controller;
use App\Services\Bodacc\BodaccService;

class BodaccController extends Controller
{
    public function getBodaccData(string $siren)
    {
        $dto = app(BodaccService::class)->fetch($siren);

        return response()->json($dto);
    }
}
