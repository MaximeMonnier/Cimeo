<?php

namespace App\Services\Bodacc;

use App\Http\Integrations\Bodacc\BodaccConnector;
use App\Http\Integrations\Bodacc\GetBodaccAnnouncements;
use App\DTO\Bodacc\BodaccDto;

class BodaccService
{
    public function __construct(
        protected BodaccConnector $connector
    ) {
    }

    public function fetch(string $siren): BodaccDto
    {
        // Le BODACC recherche par "registre:{siren}"
        $search = "registre:{$siren}";

        $request = new GetBodaccAnnouncements(
            dataset: 'annonces-commerciales',
            search: $search
        );

        $response = $this->connector->send($request);

        $data = $response->json();

        return BodaccDto::fromApi($siren, $data);
    }
}
