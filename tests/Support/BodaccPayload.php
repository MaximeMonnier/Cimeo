<?php

namespace Tests\Support;

/**
 * Payloads BODACC calqués sur la donnée RÉELLE, prélevée dans `bodacc_scan.bodacc_raw`.
 *
 * ⚠️ Trois fichiers de test fabriquaient chacun leur propre dialecte, et c'est un payload
 * inventé qui a rendu `BodaccScanServiceTest` inutile pendant des mois : ses fixtures posaient
 * `familleavis => 'Ventes et cessions'` (le LIBELLÉ), là où l'API envoie le code `vente`.
 *
 * Les valeurs sont anonymisées ; la STRUCTURE ne l'est pas. Ne rien « simplifier » ici : les
 * champs imbriqués sont des chaînes JSON dans le JSON, `registre` est une liste, et les clés
 * d'adresse de premier niveau n'existent pas (§ `buildAdresse`).
 */
final class BodaccPayload
{
    /** Enveloppe d'un enregistrement de l'API, telle que la rend `fetchBodaccPage()`. */
    public static function record(array $fields): array
    {
        return [
            'recordid' => 'test-'.md5(serialize($fields)),
            'fields' => $fields,
            'datasetid' => 'annonces-commerciales',
        ];
    }

    /** @param array<string, mixed> $overrides */
    public static function cession(array $overrides = []): array
    {
        return self::record(self::champsCession($overrides));
    }

    /** @param array<string, mixed> $overrides */
    public static function modification(array $overrides = []): array
    {
        return self::record(self::champsModification($overrides));
    }

    /** @param array<string, mixed> $overrides */
    public static function radiation(array $overrides = []): array
    {
        return self::record(self::champsRadiation($overrides));
    }

    /**
     * ⚠️ `registre` porte le SIREN puis ses variantes espacées, séparés par des virgules — sur une
     * cession, l'acquéreur d'abord, le cédant ensuite. `extractSiren()` retient les 9 premiers
     * chiffres, donc l'ACHETEUR.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function champsCession(array $overrides = []): array
    {
        return $overrides + [
            'cp' => '20000',
            'id' => 'A20250251206',
            'acte' => json_encode([
                'descriptif' => "Délai d'oppositions : 10 jours à compter de la publication au BODACC",
                'dateCommencementActivite' => '2025-11-13',
                'vente' => ['categorieVente' => "Achat d'un fonds par une personne morale (insertion provisoire)"],
            ], JSON_UNESCAPED_UNICODE),
            'ville' => 'Ajaccio',
            'registre' => '442896270,442 896 270,853096303,853 096 303',
            'tribunal' => "Greffe du Tribunal de Commerce d'Ajaccio",
            'typeavis' => 'annonce',
            'commercant' => 'PAQUEBOT, NO STRESS THAI SAS',
            'familleavis' => 'vente',
            'dateparution' => '2025-12-31',
            'typeavis_lib' => 'Avis initial',
            'numeroannonce' => 206,
            'listepersonnes' => json_encode(['personne' => [
                'typePersonne' => 'pm',
                'numeroImmatriculation' => ['numeroIdentification' => '442 896 270', 'codeRCS' => 'RCS'],
                'denomination' => 'PAQUEBOT',
            ]], JSON_UNESCAPED_UNICODE),
            'familleavis_lib' => 'Ventes et cessions',
            'publicationavis' => 'A',
            'numerodepartement' => '2A',
            'listeetablissements' => json_encode(['etablissement' => [
                'origineFonds' => 'Établissement secondaire acquis par achat au prix stipulé de 80000.00 euros',
                'activite' => 'restaurant',
            ]], JSON_UNESCAPED_UNICODE),
        ];
    }

    /** @param array<string, mixed> $overrides */
    public static function procedure(array $overrides = []): array
    {
        return self::record(self::champsProcedure($overrides));
    }

    /**
     * Calqué sur une annonce réelle de la famille `collective` : `jugement` et `listepersonnes`
     * sont des chaînes JSON dans le JSON, `numeroannonce` un entier.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function champsProcedure(array $overrides = []): array
    {
        return $overrides + [
            'cp' => '95210',
            'id' => 'A202500101767',
            'ville' => 'Saint-Gratien',
            'parution' => '20250010',
            'registre' => '552100554,552 100 554',
            'jugement' => json_encode([
                'type' => 'initial',
                'famille' => "Jugement d'ouverture",
                'nature' => "Jugement d'ouverture d'une procédure de liquidation judiciaire",
                'date' => '2025-01-06',
                'complementJugement' => 'Jugement prononçant la liquidation judiciaire',
            ], JSON_UNESCAPED_UNICODE),
            'tribunal' => 'Greffe du Tribunal de Commerce de Pontoise',
            'typeavis' => 'annonce',
            'commercant' => 'OPTIQUE DE LA GARE',
            'familleavis' => 'collective',
            'dateparution' => '2025-01-15',
            'typeavis_lib' => 'Avis initial',
            'numeroannonce' => 1767,
            'listepersonnes' => json_encode(['personne' => [
                'typePersonne' => 'pm',
                'numeroImmatriculation' => ['numeroIdentification' => '552 100 554', 'codeRCS' => 'RCS'],
                'denomination' => 'OPTIQUE DE LA GARE',
            ]], JSON_UNESCAPED_UNICODE),
            'familleavis_lib' => 'Procédures collectives',
            'publicationavis' => 'A',
            'numerodepartement' => '95',
        ];
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    public static function champsModification(array $overrides = []): array
    {
        return $overrides + [
            'cp' => '01330',
            'id' => 'B202500226',
            'ville' => 'Villars-les-Dombes',
            'registre' => '518018734,518 018 734',
            'tribunal' => 'Greffe du Tribunal de Commerce de Bourg-en-Bresse',
            'typeavis' => 'annonce',
            'commercant' => 'GASQUEZ ALONSO, Priscillia',
            'familleavis' => 'modification',
            'dateparution' => '2025-01-31',
            'typeavis_lib' => 'Avis initial',
            'numeroannonce' => 6,
            'familleavis_lib' => 'Modifications diverses',
            'publicationavis' => 'B',
            'numerodepartement' => '01',
            'modificationsgenerales' => self::modificationsGenerales('Modification survenue sur le nom commercial.'),
        ];
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    public static function champsRadiation(array $overrides = []): array
    {
        return $overrides + [
            'cp' => '01190',
            'id' => 'B202500222',
            'ville' => 'Reyssouze',
            'registre' => '983260696,983 260 696',
            'tribunal' => 'Greffe du Tribunal de Commerce de Bourg-en-Bresse',
            'typeavis' => 'annonce',
            'commercant' => 'BOURDON, Thomas, Francois',
            'familleavis' => 'radiation',
            'dateparution' => '2025-01-31',
            'typeavis_lib' => 'Avis initial',
            'numeroannonce' => 2,
            'familleavis_lib' => 'Radiations',
            'publicationavis' => 'B',
            'numerodepartement' => '01',
            'radiationaurcs' => json_encode(['dateCessationActivitePP' => '2024-12-31', 'commentaire' => 'Radiation']),
        ];
    }

    /**
     * ⚠️ Forme réelle du champ : une chaîne JSON DANS le JSON. C'est ce double encodage qui oblige
     * l'ancien critère de dissolution (retiré en #577) et `VendeurRepository::getDissolutionDetail()` à décoder deux fois.
     */
    public static function modificationsGenerales(string $descriptif): string
    {
        return json_encode(['descriptif' => $descriptif], JSON_UNESCAPED_UNICODE);
    }

    /** Contenu de `bodacc_scan.bodacc_raw` — l'enveloppe stockée ne garde que `fields`. */
    public static function rawModification(string $descriptif): string
    {
        return json_encode(
            ['fields' => ['modificationsgenerales' => self::modificationsGenerales($descriptif)]],
            JSON_UNESCAPED_UNICODE
        );
    }
}
