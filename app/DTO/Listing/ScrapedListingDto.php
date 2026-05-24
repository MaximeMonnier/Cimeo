<?php

namespace App\DTO\Listing;

class ScrapedListingDto
{
    public function __construct(
        public readonly string  $source,
        public readonly string  $externalId,
        public readonly string  $url,
        public readonly string  $titre,
        public readonly ?string $secteurRaw,
        public readonly ?string $commune,
        public readonly ?string $departement,
        public readonly ?string $region,
        public readonly ?int    $caMin,
        public readonly ?int    $caMax,
        public readonly ?int    $prixDemande,
        public readonly ?string $motifCession,
        public readonly string  $datePublication,
    ) {}

    public function toArray(): array
    {
        return [
            'source'           => $this->source,
            'external_id'      => $this->externalId,
            'url'              => $this->url,
            'titre'            => $this->titre,
            'secteur_raw'      => $this->secteurRaw,
            'commune'          => $this->commune,
            'departement'      => $this->departement,
            'region'           => $this->region,
            'ca_min'           => $this->caMin,
            'ca_max'           => $this->caMax,
            'prix_demande'     => $this->prixDemande,
            'motif_cession'    => $this->motifCession,
            'date_publication' => $this->datePublication,
        ];
    }
}
