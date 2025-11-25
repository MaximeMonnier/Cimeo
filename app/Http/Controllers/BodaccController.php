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

        $response = $connector->send(
            new GetBodaccAnnouncements(
                siren: '519123456',
                limit: 10
            )
        );

        dd($response->json());
    }
}

