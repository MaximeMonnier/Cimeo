<?php

namespace Tests\Support;

/**
 * Réponses de l'API Sirene 3.11, `GET /siren/{siren}` et `GET /siret/{siret}`, à la structure
 * réelle : les variables de l'unité légale au premier niveau, celles qui changent dans
 * `periodesUniteLegale` (la période en cours d'abord), l'adresse dans `adresseEtablissement`.
 * Valeurs inventées ; toute variable est présente, `null` si l'INSEE n'en a pas.
 */
final class InseePayload
{
    public const SIREN = '552100554';

    public const NIC_SIEGE = '00012';

    /**
     * @param  array<string, mixed>  $unite  variables de premier niveau de l'unité légale
     * @param  array<string, mixed>  $periode  variables de la période en cours
     * @return array<string, mixed>
     */
    public static function uniteLegale(array $unite = [], array $periode = []): array
    {
        return [
            'header' => ['statut' => 200, 'message' => 'OK'],
            'uniteLegale' => $unite + [
                'siren' => self::SIREN,
                'statutDiffusionUniteLegale' => 'O',
                'unitePurgeeUniteLegale' => null,
                'dateCreationUniteLegale' => '2004-03-15',
                'sigleUniteLegale' => null,
                'sexeUniteLegale' => null,
                'prenom1UniteLegale' => null,
                'prenomUsuelUniteLegale' => null,
                'pseudonymeUniteLegale' => null,
                'identifiantAssociationUniteLegale' => null,
                'trancheEffectifsUniteLegale' => '11',
                'anneeEffectifsUniteLegale' => '2023',
                'dateDernierTraitementUniteLegale' => '2025-06-02T10:12:31.000',
                'nombrePeriodesUniteLegale' => 3,
                'categorieEntreprise' => 'PME',
                'anneeCategorieEntreprise' => '2023',
                'periodesUniteLegale' => [
                    $periode + [
                        'dateFin' => null,
                        'dateDebut' => '2019-01-01',
                        'etatAdministratifUniteLegale' => 'A',
                        'changementEtatAdministratifUniteLegale' => false,
                        'nomUniteLegale' => null,
                        'changementNomUniteLegale' => false,
                        'nomUsageUniteLegale' => null,
                        'changementNomUsageUniteLegale' => false,
                        'denominationUniteLegale' => 'EPICERIE DU PORT',
                        'changementDenominationUniteLegale' => false,
                        'denominationUsuelle1UniteLegale' => null,
                        'categorieJuridiqueUniteLegale' => '5710',
                        'changementCategorieJuridiqueUniteLegale' => false,
                        'activitePrincipaleUniteLegale' => '47.11B',
                        'nomenclatureActivitePrincipaleUniteLegale' => 'NAFRev2',
                        'changementActivitePrincipaleUniteLegale' => false,
                        'nicSiegeUniteLegale' => self::NIC_SIEGE,
                        'changementNicSiegeUniteLegale' => false,
                        'economieSocialeSolidaireUniteLegale' => 'N',
                        'societeMissionUniteLegale' => null,
                        'caractereEmployeurUniteLegale' => 'O',
                        'changementCaractereEmployeurUniteLegale' => false,
                    ],
                    [
                        'dateFin' => '2018-12-31',
                        'dateDebut' => '2004-03-15',
                        'etatAdministratifUniteLegale' => 'A',
                        'denominationUniteLegale' => 'ANCIEN NOM',
                        'categorieJuridiqueUniteLegale' => '5499',
                        'activitePrincipaleUniteLegale' => '52.1B',
                        'nomenclatureActivitePrincipaleUniteLegale' => 'NAFRev1',
                        'nicSiegeUniteLegale' => '00010',
                    ],
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $adresse  variables de l'adresse du siège
     * @return array<string, mixed>
     */
    public static function etablissement(array $adresse = []): array
    {
        return [
            'header' => ['statut' => 200, 'message' => 'OK'],
            'etablissement' => [
                'siren' => self::SIREN,
                'nic' => self::NIC_SIEGE,
                'siret' => self::SIREN.self::NIC_SIEGE,
                'statutDiffusionEtablissement' => 'O',
                'dateCreationEtablissement' => '2004-03-15',
                'etablissementSiege' => true,
                'adresseEtablissement' => $adresse + [
                    'complementAdresseEtablissement' => null,
                    'numeroVoieEtablissement' => '12',
                    'indiceRepetitionEtablissement' => 'B',
                    'dernierNumeroVoieEtablissement' => null,
                    'indiceRepetitionDernierNumeroVoieEtablissement' => null,
                    'typeVoieEtablissement' => 'RUE',
                    'libelleVoieEtablissement' => 'DES QUAIS',
                    'codePostalEtablissement' => '13002',
                    'libelleCommuneEtablissement' => 'MARSEILLE',
                    'libelleCommuneEtrangerEtablissement' => null,
                    'distributionSpecialeEtablissement' => null,
                    'codeCommuneEtablissement' => '13202',
                    'codeCedexEtablissement' => null,
                    'libelleCedexEtablissement' => null,
                    'codePaysEtrangerEtablissement' => null,
                    'libellePaysEtrangerEtablissement' => null,
                ],
                'periodesEtablissement' => [[
                    'dateFin' => null,
                    'dateDebut' => '2019-01-01',
                    'etatAdministratifEtablissement' => 'A',
                    'caractereEmployeurEtablissement' => 'O',
                ]],
            ],
        ];
    }

    /** Réponse d'erreur de l'API, pour un 4xx ou un 5xx. */
    public static function erreur(int $statut, string $message): array
    {
        return ['header' => ['statut' => $statut, 'message' => $message]];
    }
}
