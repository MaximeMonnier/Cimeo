<?php

namespace App\Services\Company;

use App\Services\Insee\InseeService;
use App\Services\Bodacc\BodaccService;
use App\DTO\Company\CompanyDto;

class CompanyAggregator
{
    public function __construct(
        protected InseeService $insee,
        protected BodaccService $bodacc,
    ) {
    }

    public function fetch(string $siren): CompanyDto
    {
        $inseeDto = $this->insee->fetch($siren);
        $bodaccDto = $this->bodacc->fetch($siren);

        return CompanyDto::from($inseeDto, $bodaccDto);
    }
}
