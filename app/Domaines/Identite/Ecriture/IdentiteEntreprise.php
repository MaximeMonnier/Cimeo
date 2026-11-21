<?php

namespace App\Domaines\Identite\Ecriture;

use App\Domaines\Commun\Provenance\Provenance;
use App\Models\Company;
use Carbon\CarbonInterface;

/**
 * Seul code qui écrit l'identité de `companies`, sa source et son retrait (règle 1 de l'ADR-010,
 * ADR-013), seule règle de création d'une entreprise. Une mise à jour ne restaure jamais une
 * entreprise retirée.
 */
final class IdentiteEntreprise
{
    public const GROUPE = 'identite';

    public const SOURCE = 'sirene';

    /** `companies.source` d'une entreprise ajoutée au suivi par l'utilisateur. */
    public const SOURCE_AJOUT = 'manual';

    /** `companies.source` d'une entreprise créée sans ajout de l'utilisateur : SIREN en attente, fiche consultée. */
    public const SOURCE_CREATION = 'bodacc';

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

    /**
     * Ajout au suivi par l'utilisateur : seule écriture qui restaure une entreprise retirée.
     */
    public static function ajouterAuSuivi(Company $entreprise): void
    {
        if ($entreprise->trashed()) {
            $entreprise->restore();
        }

        if ($entreprise->getAttribute('source') !== self::SOURCE_AJOUT) {
            $entreprise->setAttribute('source', self::SOURCE_AJOUT);
            $entreprise->save();
        }
    }
}
