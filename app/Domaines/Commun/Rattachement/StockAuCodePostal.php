<?php

namespace App\Domaines\Commun\Rattachement;

use App\Domaines\Identite\Regles\Departement;
use App\Models\SireneEntreprise;

/**
 * Entreprises du stock SIRENE d'un code postal, avec leurs noms (dénomination, sigle, enseigne),
 * prêtes à être comparées par `NomEntreprise`. Seule lecture du stock par le nom : sans index
 * sur le nom, elle ne se fait jamais par département seul.
 */
final class StockAuCodePostal
{
    /**
     * @return iterable<array{siren: string, noms: list<string|null>}> rien si le code postal n'a pas de département
     */
    public static function candidats(string $codePostal): iterable
    {
        $departement = Departement::de(null, $codePostal);

        if ($departement === null) {
            return [];
        }

        // Lecture par l'index `(departement, code_postal)`.
        return SireneEntreprise::query()
            ->where('departement', $departement)
            ->where('code_postal', $codePostal)
            ->toBase()
            ->select(['siren', 'raison_sociale', 'sigle', 'enseigne'])
            ->cursor()
            ->map(fn (object $ligne): array => [
                'siren' => (string) $ligne->siren,
                'noms' => [$ligne->raison_sociale, $ligne->sigle, $ligne->enseigne],
            ]);
    }
}
