<?php

namespace App\Domaines\Procedures\Regles;

use App\Domaines\Commun\Rattachement\StockAuCodePostal;
use App\Domaines\Commun\Regles\NomEntreprise;
use Closure;

/**
 * Rattache une offre d'Actify, qui ne porte pas de SIREN, à une seule entreprise (décision du
 * 2026-12-02, #585) : d'abord une entreprise du stock SIRENE au même code postal dont la
 * dénomination, le sigle ou l'enseigne, normalisés, égalent le titre ; sinon, faute de tout candidat
 * au stock, une entreprise en procédure du même département dont la dénomination normalisée
 * l'égale. Deux candidats ou plus : aucun rattachement, plutôt qu'un faux.
 */
final class RattachementOffre
{
    public const PAR_STOCK = StockAuCodePostal::METHODE;

    public const PAR_CIBLE = 'cible_nom_departement';

    /**
     * @param  Closure(): iterable<array{siren: string, noms: list<string|null>}>  $stock  entreprises du stock au code postal de l'offre
     * @param  Closure(): iterable<array{siren: string, noms: list<string|null>}>  $cibles  entreprises en procédure du département de l'offre
     * @return array{siren: string, methode: string}|null
     */
    public static function rattacher(string $titre, Closure $stock, Closure $cibles): ?array
    {
        // Un titre réduit à sa forme juridique ne rattache rien : ni le stock ni les cibles ne se lisent.
        if (NomEntreprise::nom($titre) === '') {
            return null;
        }

        $auStock = NomEntreprise::sirens($titre, $stock());

        if ($auStock !== []) {
            return count($auStock) === 1 ? ['siren' => $auStock[0], 'methode' => self::PAR_STOCK] : null;
        }

        $parmiLesCibles = NomEntreprise::sirens($titre, $cibles());

        return count($parmiLesCibles) === 1 ? ['siren' => $parmiLesCibles[0], 'methode' => self::PAR_CIBLE] : null;
    }
}
