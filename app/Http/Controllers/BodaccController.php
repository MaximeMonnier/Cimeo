<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Integrations\GetBodaccAnnouncements\Requests\GetBodaccAnnouncements;
use App\Http\Integrations\BodaccConnector\Bodacc;


class BodaccController extends Controller
{

    public function getBodaccData()
    {
        $connector = new Bodacc();

        $request = new GetBodaccAnnouncements(
            dataset: 'bodacc-commercial',
            search: 'siren:519123456'
        );

        $response = $connector->send($request);

        dd($response->json());
    }
}

