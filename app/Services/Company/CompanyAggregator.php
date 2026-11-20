<?php

namespace App\Services\Company;

use App\DTO\Company\CompanyDto;
use App\Services\Insee\InseeService;

class CompanyAggregator
{
    public function __construct(
        protected InseeService $insee,
    ) {}

    public function fetch(string $siren): CompanyDto
    {
        return CompanyDto::from($this->insee->fetch($siren));
    }
}
