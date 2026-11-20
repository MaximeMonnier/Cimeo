<?php

namespace App\Services\Company;

use App\DTO\Company\CompanyDto;
use App\Services\Bodacc\BodaccService;
use App\Services\Insee\InseeService;

class CompanyAggregator
{
    public function __construct(
        protected InseeService $insee,
        protected BodaccService $bodacc,
    ) {}

    public function fetch(string $siren): CompanyDto
    {
        $inseeDto = $this->insee->fetch($siren);
        $bodaccDto = $this->bodacc->fetch($siren);

        return CompanyDto::from($inseeDto, $bodaccDto);
    }
}
