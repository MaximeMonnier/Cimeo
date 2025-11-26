<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Integrations\GetInseeSirene\Requests\GetInseeSirene;
use App\Http\Integrations\InseeConnector\Insee;


class InseeController extends Controller
{
    public function getSirenData()
    {
        $connector = new Insee();

        $request = new GetInseeSirene(
            siren: '418096392'
        );

        $response = $connector->send($request);

        dd($response->json());
    }
}