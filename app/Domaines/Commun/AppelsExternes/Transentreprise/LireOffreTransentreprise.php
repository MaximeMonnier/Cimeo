<?php

namespace App\Domaines\Commun\AppelsExternes\Transentreprise;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use InvalidArgumentException;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * La page d'une offre de Transentreprise, par son chemin, lue par la porte (ADR-011).
 */
final class LireOffreTransentreprise extends Request
{
    public const SERVICE = 'transentreprise';

    /** Offre retirée : l'ancien contrôle des annonces les passait inactives sur un 404. */
    private const STATUTS_RETIREE = [404, 410];

    protected Method $method = Method::GET;

    public function __construct(private readonly string $chemin) {}

    /**
     * Vrai si la page de l'offre est en ligne, faux si le site la dit retirée (404, 410).
     *
     * @throws EchecAppelExterne tout autre refus, ou une page qui n'est pas du HTML
     * @throws InvalidArgumentException adresse hors de Transentreprise
     */
    public static function enLigne(Porte $porte, string $adresse): bool
    {
        $page = $porte->lireTexte(self::SERVICE, new TransentrepriseConnecteur, new self(self::chemin($adresse)), ['text/html'], self::STATUTS_RETIREE);

        return $page !== null;
    }

    public function resolveEndpoint(): string
    {
        return $this->chemin;
    }

    /**
     * Le chemin d'une adresse de Transentreprise : la porte n'envoie rien hors du site.
     */
    private static function chemin(string $adresse): string
    {
        if (! str_starts_with($adresse, TransentrepriseConnecteur::BASE.'/')) {
            throw new InvalidArgumentException("adresse hors de Transentreprise : {$adresse}");
        }

        return substr($adresse, strlen(TransentrepriseConnecteur::BASE));
    }
}
