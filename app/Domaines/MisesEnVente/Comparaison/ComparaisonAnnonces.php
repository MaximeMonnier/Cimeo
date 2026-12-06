<?php

namespace App\Domaines\MisesEnVente\Comparaison;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\AppelsExternes\Transentreprise\LireOffreTransentreprise;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\MisesEnVente\Regles\ControleDeLAnnonce;
use App\Domaines\MisesEnVente\Regles\SourcesAnnonces;
use App\Models\Listing;

/**
 * Compare, annonce active par annonce active, ce que l'ancien code a écrit à ce que le contrôle
 * écrirait (ADR-011, ADR-017) : état, SIREN et département. Écarts attendus : les annonces du JAL et
 * du Greffe passées inactives (source arrêtée), les SIREN retirés (offres anonymes, R69), les
 * départements corses écrits `20` (R73). Le motif ne se compare pas : il se lit dans le texte de
 * l'offre, que `listings` ne garde pas ; les annonces Greffe qui le portaient à tort (R70) sortent.
 */
final class ComparaisonAnnonces implements Comparable
{
    public function __construct(private readonly Porte $porte) {}

    /**
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        return Listing::query()
            ->where('is_active', true)
            ->inRandomOrder()
            ->limit($echantillon)
            ->pluck('id')
            ->all();
    }

    /**
     * @return array{is_active: string, siren: string|null, departement: string|null}
     */
    public function ancien(int|string $cle): array
    {
        $annonce = Listing::query()->findOrFail($cle);

        return self::colonnes($annonce->is_active, $annonce->siren, $annonce->departement);
    }

    /**
     * La page de l'annonce est-elle en ligne ; null pour une source arrêtée, qui ne se relit pas.
     *
     * @throws EchecAppelExterne
     */
    public function preparer(int|string $cle): ?bool
    {
        $annonce = Listing::query()->findOrFail($cle);

        return SourcesAnnonces::estRelevee($annonce->source)
            ? LireOffreTransentreprise::enLigne($this->porte, (string) $annonce->url)
            : null;
    }

    /**
     * @param  bool|null  $prepare
     * @return array{is_active: string, siren: string|null, departement: string|null}
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        $annonce = Listing::query()->findOrFail($cle);
        $champs = ControleDeLAnnonce::champs($annonce->source, $annonce->url, $prepare) + [
            'siren' => $annonce->siren,
            'departement' => $annonce->departement,
        ];

        return self::colonnes($champs['is_active'], $champs['siren'], $champs['departement']);
    }

    /**
     * @return array{is_active: string, siren: string|null, departement: string|null}
     */
    private static function colonnes(bool $active, ?string $siren, ?string $departement): array
    {
        return ['is_active' => $active ? '1' : '0', 'siren' => $siren, 'departement' => $departement];
    }
}
