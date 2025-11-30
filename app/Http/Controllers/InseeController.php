<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Integrations\Insee\GetInseeSirene;
use App\Http\Integrations\Insee\InseeConnector;


class InseeController extends Controller
{
    public function getSirenData()
    {

        $connector = new InseeConnector();

        $request = new GetInseeSirene('418096392');

        $response = $connector->send($request);

        dd([
            'status' => $response->status(),
            'body' => $response->body(),
            'error' => $response->json(),
        ]);
    }
}