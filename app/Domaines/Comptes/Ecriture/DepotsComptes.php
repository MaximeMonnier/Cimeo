<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Comptes\Regles\DepotComptes;
use App\Models\DepotComptes as LigneDepot;
use Illuminate\Support\Facades\Date;

/**
 * Seul code du domaine qui écrit `depots_comptes` (règle 1 de l'ADR-010) : une ligne par annonce,
 * donnée publiée sans groupe de source (ADR-015).
 */
final class DepotsComptes
{
    private const TAILLE_LOT = 1000;

    /**
     * Écrit chaque annonce sous son numéro : une annonce relue met sa ligne à jour. `company_id`
     * est celui de l'entreprise du SIREN si elle existe, retirée comprise.
     *
     * @param  list<DepotComptes>  $depots  de SIREN valides (`Rattachement::valider()`)
     * @return int le nombre d'annonces écrites
     */
    public static function ecrire(array $depots): int
    {
        $maintenant = Date::now();

        foreach (array_chunk($depots, self::TAILLE_LOT) as $lot) {
            $entreprises = Rattachement::correspondances(array_values(array_unique(array_map(
                static fn (DepotComptes $depot): string => $depot->siren,
                $lot,
            ))));

            // L'index UNIQUE d'`annonce_id` décide de la mise à jour (MySQL ignore `$uniqueBy`).
            LigneDepot::query()->upsert(
                array_map(static fn (DepotComptes $depot): array => [
                    'annonce_id' => $depot->annonceId,
                    'siren' => $depot->siren,
                    'company_id' => $entreprises[$depot->siren] ?? null,
                    'date_cloture' => $depot->dateCloture,
                    'type_depot' => $depot->typeDepot,
                    'confidentialite' => $depot->confidentialite,
                    'date_parution' => $depot->dateParution,
                    'created_at' => $maintenant,
                    'updated_at' => $maintenant,
                ], $lot),
                ['annonce_id'],
                ['siren', 'company_id', 'date_cloture', 'type_depot', 'confidentialite', 'date_parution', 'updated_at'],
            );
        }

        return count($depots);
    }
}
