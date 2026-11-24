<?php

namespace App\Domaines\Commun\AppelsExternes\Ban;

use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Les communes qui portent un nom, centroïdes compris : une annonce n'a ni adresse ni code postal,
 * seulement une commune, que l'appelant départage par son département.
 */
final class GeocoderCommune extends Request
{
    public const SERVICE = Geocoder::SERVICE;

    public const CHAMP_ATTENDU = Geocoder::CHAMP_ATTENDU;

    /** Assez de communes homonymes pour que celle du département y figure. */
    private const CANDIDATS = 8;

    protected Method $method = Method::GET;

    public function __construct(private readonly string $commune) {}

    /**
     * Une commune que la BAN refuserait (400) ne s'envoie pas.
     */
    public static function accepte(string $commune): bool
    {
        return Geocoder::texteAccepte($commune);
    }

    public function resolveEndpoint(): string
    {
        return '/search/';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        return ['q' => trim($this->commune), 'type' => 'municipality', 'limit' => self::CANDIDATS];
    }
}
