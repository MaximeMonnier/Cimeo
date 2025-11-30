<?php

namespace App\Services\Company;

use App\Repositories\CompanyRepository;
use App\Services\Company\CompanyAggregator;
use App\Models\Company;

class CompanySynchronizer
{
    public function __construct(
        protected CompanyAggregator $aggregator,
        protected CompanyRepository $repository,
    ) {
    }

    public function sync(string $siren): Company
    {
        // 1. Fetch APIs (INSEE + BODACC)
        $dto = $this->aggregator->fetch($siren);

        // 2. Save in DB
        return $this->repository->upsertFromDto($dto);
    }
}