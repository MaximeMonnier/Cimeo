<?php

namespace App\Domaines\Commun\AppelsExternes\Annuaire;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use Saloon\Enums\Method;
use Saloon\Http\Request;

/**
 * Recherche plein texte (nom ou SIREN), éventuellement restreinte à un département.
 */
final class ChercherEntreprises extends Request
{
    public const SERVICE = 'annuaire';

    public const CHAMP_ATTENDU = 'results';

    public const MESSAGE_PANNE = 'La recherche d\'entreprises ne répond pas, réessayez plus tard.';

    protected Method $method = Method::GET;

    public function __construct(
        private readonly string $texte,
        private readonly int $parPage,
        private readonly ?string $departement = null,
    ) {}

    /**
     * @return list<array<string, mixed>> les résultats, du plus pertinent au moins pertinent
     *
     * @throws EchecAppelExterne
     */
    public static function resultats(Porte $porte, string $texte, int $parPage, ?string $departement = null): array
    {
        // Une recherche sans résultat rend 200 et une liste vide : un 404 est un refus, pas un introuvable.
        $reponse = $porte->envoyer(self::SERVICE, new AnnuaireConnecteur, new self($texte, $parPage, $departement), [self::CHAMP_ATTENDU], []);

        $resultats = $reponse->corps[self::CHAMP_ATTENDU];

        if (! is_array($resultats)) {
            throw new EchecAppelExterne(self::SERVICE, $reponse->statut, 'résultats mal formés');
        }

        return array_values(array_filter($resultats, is_array(...)));
    }

    public function resolveEndpoint(): string
    {
        return '/search';
    }

    /**
     * @return array<string, int|string>
     */
    protected function defaultQuery(): array
    {
        return ['q' => $this->texte, 'per_page' => $this->parPage, 'page' => 1]
            + ($this->departement !== null ? ['departement' => $this->departement] : []);
    }
}
