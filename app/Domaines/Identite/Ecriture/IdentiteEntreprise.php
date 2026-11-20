<?php

namespace App\Domaines\Identite\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Models\Company;
use Carbon\CarbonInterface;

/**
 * Seul code qui écrit l'identité de `companies` (règle 1 de l'ADR-010, ADR-013), seule règle de
 * création d'une entreprise. Une mise à jour ne restaure jamais une entreprise retirée.
 */
final class IdentiteEntreprise
{
    public const GROUPE = 'identite';

    public const SOURCE = 'sirene';

    /**
     * @param  string  $siren  neuf chiffres, déjà validé
     * @param  array<string, string|null>  $colonnes  `IdentiteSirene::colonnes()`
     * @param  string  $source  `source` de l'entreprise : `bodacc` ou `manual`
     */
    public static function creer(string $siren, array $colonnes, string $source, CarbonInterface $le): Company
    {
        $entreprise = new Company;
        $entreprise->setAttribute('siren', $siren);
        $entreprise->setAttribute('source', $source);

        Provenance::ecrire($entreprise, self::GROUPE, $colonnes, self::SOURCE, $le);

        return $entreprise->refresh();
    }

    /**
     * @param  array<string, string|null>  $colonnes  `IdentiteSirene::colonnes()`
     */
    public static function mettreAJour(Company $entreprise, array $colonnes, CarbonInterface $le): void
    {
        Provenance::ecrire($entreprise, self::GROUPE, $colonnes, self::SOURCE, $le);
    }
}
