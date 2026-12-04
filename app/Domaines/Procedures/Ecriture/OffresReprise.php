<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Identite\Regles\Departement;
use App\Domaines\Procedures\Regles\OffreReprise;
use App\Domaines\Procedures\Regles\RattachementOffre;
use App\Models\Company;
use App\Models\OffreReprise as LigneOffre;
use App\Models\SireneEntreprise;
use Carbon\CarbonImmutable;

/**
 * Seul code qui écrit `offres_reprise` (règle 1 de l'ADR-010) : une ligne par fiche d'Actify,
 * réécrite entière à chaque lecture, rattachement compris.
 */
final class OffresReprise
{
    /**
     * @return string|null méthode du rattachement ; null : offre non rattachée
     */
    public static function ecrire(OffreReprise $offre, CarbonImmutable $modifieeLe): ?string
    {
        $rattachement = self::rattacher($offre);

        LigneOffre::query()->updateOrCreate(['adresse' => $offre->adresse], [
            'reference' => $offre->reference,
            'titre' => $offre->titre,
            'statut' => $offre->statut,
            'publiee_le' => $offre->publieeLe,
            'offres_avant_le' => $offre->offresAvantLe,
            'chiffre_affaires' => $offre->chiffreAffaires,
            'effectif' => $offre->effectif,
            'code_postal' => $offre->codePostal,
            'commune' => $offre->commune,
            'siren' => $rattachement['siren'] ?? null,
            'rattachement' => $rattachement['methode'] ?? null,
            'modifiee_le' => $modifieeLe,
            'lue_le' => CarbonImmutable::now('UTC'),
        ]);

        return $rattachement['methode'] ?? null;
    }

    /**
     * @return array{siren: string, methode: string}|null
     */
    private static function rattacher(OffreReprise $offre): ?array
    {
        $codePostal = $offre->codePostal;
        $departement = Departement::de(null, $codePostal);

        if ($codePostal === null || $departement === null) {
            return null;
        }

        return RattachementOffre::rattacher(
            $offre->titre,
            // Le département borne la lecture par l'index `(departement, famille)` ; aucun index ne porte le code postal.
            fn (): iterable => SireneEntreprise::query()
                ->where('departement', $departement)
                ->where('code_postal', $codePostal)
                ->toBase()
                ->select(['siren', 'raison_sociale', 'sigle', 'enseigne'])
                ->cursor()
                ->map(fn (object $ligne): array => [
                    'siren' => (string) $ligne->siren,
                    'noms' => [$ligne->raison_sociale, $ligne->sigle, $ligne->enseigne],
                ]),
            fn (): iterable => Company::query()
                ->where('is_target', true)
                ->where('departement', $departement)
                ->toBase()
                ->select(['siren', 'name'])
                ->cursor()
                ->map(fn (object $ligne): array => ['siren' => (string) $ligne->siren, 'noms' => [$ligne->name]]),
        );
    }
}
