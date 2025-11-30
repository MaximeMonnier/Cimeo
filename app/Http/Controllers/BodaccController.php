<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\Integrations\Bodacc\GetBodaccAnnouncements;
use App\Http\Integrations\Bodacc\BodaccConnector;

class BodaccController extends Controller
{
    public function getBodaccData()
    {
        $connector = new BodaccConnector();

        $request = new GetBodaccAnnouncements(
            dataset: 'annonces-commerciales',
            search: 'registre:404867251'
        );

        $response = $connector->send($request);

        dd([
            'status' => $response->status(),
            'body' => $response->body(),
            'error' => $response->json(),
        ]);
    }
}
