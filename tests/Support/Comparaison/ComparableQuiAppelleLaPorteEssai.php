<?php

namespace Tests\Support\Comparaison;

use App\Domaines\Commun\AppelsExternes\Porte;
use Saloon\Http\Faking\MockClient;
use Tests\Support\AppelsExternes\LireEssai;
use Tests\Support\AppelsExternes\ServiceEssaiConnector;

class ComparableQuiAppelleLaPorteEssai extends ComparableEssai
{
    public function __construct(
        private readonly Porte $porte,
        private readonly MockClient $client,
        private readonly bool $enPreparation,
    ) {
        parent::__construct([1 => ['id' => '7']]);
    }

    public function preparer(int|string $cle): mixed
    {
        return $this->enPreparation ? $this->appeler() : null;
    }

    public function nouveau(int|string $cle, mixed $prepare): array
    {
        return ['id' => $this->enPreparation ? $prepare : $this->appeler()];
    }

    private function appeler(): mixed
    {
        return $this->porte
            ->envoyer('essai', (new ServiceEssaiConnector)->withMockClient($this->client), new LireEssai, ['id'])
            ->corps['id'];
    }
}
