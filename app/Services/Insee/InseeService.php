<?php

namespace App\Services\Insee;

use App\Http\Integrations\Insee\InseeConnector;
use App\Http\Integrations\Insee\GetInseeSirene;
use App\DTO\Insee\InseeDto;

class InseeService
{
    public function __construct(
        protected InseeConnector $connector
    ) {
    }

    public function fetch(string $siren): InseeDto
    {
        $request = new GetInseeSirene($siren);

        $response = $this->connector->send($request);

        $data = $response->json();

        return InseeDto::fromApi($data);
    }
}
