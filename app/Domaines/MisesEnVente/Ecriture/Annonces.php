<?php

namespace App\Domaines\MisesEnVente\Ecriture;

use App\Domaines\MisesEnVente\Regles\AnnonceTransentreprise;
use App\Domaines\MisesEnVente\Regles\SourcesAnnonces;
use App\Models\Listing;
use Carbon\CarbonImmutable;

/**
 * Seul code qui écrit `listings` (ADR-010, règle 1 ; ADR-017) : le relevé, le contrôle et le point
 * sur la carte, chacun par ses colonnes. Une annonce se reconnaît à `(source, external_id)`, l'index
 * unique de la table. Aucune annonce relevée n'est rattachée à une entreprise : Transentreprise est
 * anonyme (R69).
 */
final class Annonces
{
    /**
     * Écrit les annonces relevées d'une source : une annonce nouvelle entre active, une annonce
     * connue est remise à jour et réactivée.
     *
     * @param  list<array<string, string|int|null>>  $annonces  colonnes rendues par la règle de la source
     * @return array{ajoutees: int, mises_a_jour: int}
     */
    public function ecrireReleve(string $source, array $annonces, CarbonImmutable $releveLe): array
    {
        $compte = ['ajoutees' => 0, 'mises_a_jour' => 0];
        $connues = Listing::query()
            ->where('source', $source)
            ->whereIn('external_id', array_column($annonces, 'external_id'))
            ->get()
            ->keyBy('external_id');

        foreach ($annonces as $champs) {
            $annonce = $connues->get($champs['external_id']);

            if ($annonce === null) {
                $connues->put($champs['external_id'], Listing::query()->create($champs + [
                    'source' => $source,
                    'is_active' => true,
                    'scraped_at' => $releveLe,
                ]));
                $compte['ajoutees']++;

                continue;
            }

            $annonce->update($champs + ['is_active' => true]);
            $compte['mises_a_jour']++;
        }

        return $compte;
    }

    /**
     * Écrit le contrôle d'une annonce d'une source relevée : retirée du site, elle passe inactive ;
     * dans tous les cas, ses champs se réécrivent selon les règles actuelles (SIREN vide, département
     * lu dans l'adresse), ce qui reprend les annonces de l'ancien code.
     */
    public function ecrireControle(Listing $annonce, bool $enLigne): void
    {
        $annonce->update([
            'is_active' => $enLigne,
            'siren' => null,
            'siren_confidence' => null,
            'siren_resolved_at' => null,
            'departement' => $annonce->source === SourcesAnnonces::TRANSENTREPRISE && $annonce->url !== null
                ? AnnonceTransentreprise::departement($annonce->url)
                : $annonce->departement,
            'controle_le' => CarbonImmutable::now('UTC'),
        ]);
    }

    /**
     * Date le contrôle d'une annonce que le site a refusée, sans rien changer d'autre : elle repasse
     * en fin de rotation au lieu de bloquer les suivantes.
     */
    public function daterControle(Listing $annonce): void
    {
        $annonce->update(['controle_le' => CarbonImmutable::now('UTC')]);
    }

    /**
     * Retire une annonce d'une source qui n'est plus relevée : elle passe inactive, sans appel.
     */
    public function retirerSourceArretee(Listing $annonce): void
    {
        $annonce->update(['is_active' => false, 'controle_le' => CarbonImmutable::now('UTC')]);
    }

    /**
     * Écrit le point de la commune, ou l'efface quand aucun candidat n'est dans le département de
     * l'annonce (R72) ; l'essai est daté dans les deux cas.
     *
     * @param  array{latitude: float, longitude: float}|null  $point
     */
    public function ecrirePoint(Listing $annonce, ?array $point): void
    {
        $annonce->update([
            'latitude' => $point['latitude'] ?? null,
            'longitude' => $point['longitude'] ?? null,
            'geocoded_at' => CarbonImmutable::now('UTC'),
        ]);
    }
}
