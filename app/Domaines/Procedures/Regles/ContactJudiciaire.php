<?php

namespace App\Domaines\Procedures\Regles;

/**
 * Les personnes que nomme le complément d'un jugement (ADR-012).
 */
final class ContactJudiciaire
{
    private const LONGUEUR_NOM = 255;

    private const LONGUEUR_DESIGNATION = 1000;

    private const ROLES = [
        'administrateur' => 'administrateur',
        'administrateur judiciaire' => 'administrateur',
        'mandataire' => 'mandataire',
        'mandataire judiciaire' => 'mandataire',
        'liquidateur' => 'liquidateur',
        'liquidateur judiciaire' => 'liquidateur',
        'administrateur judiciaire avec mission d\'assistance' => 'administrateur',
        'administrateurs' => 'administrateur',
        'administrateurs judiciaires' => 'administrateur',
        'mandataires' => 'mandataire',
        'mandataires judiciaires' => 'mandataire',
        'représentant des créanciers' => 'mandataire',
        'liquidateurs' => 'liquidateur',
        'liquidateurs judiciaires' => 'liquidateur',
        'mandataire liquidateur' => 'liquidateur',
        'mandataire judiciaire à la liquidation des entreprises' => 'liquidateur',
        "commissaire à l'exécution du plan" => 'commissaire_plan',
        "commissaires à l'exécution du plan" => 'commissaire_plan',
    ];

    /**
     * @return list<array{role: string, nom: string, designation: string}>
     */
    public static function contacts(?string $complement): array
    {
        $contacts = [];

        foreach (self::morceaux((string) $complement) as $morceau) {
            if (preg_match('/^[\s-]*(.+?)\s*:\s*(.+)$/su', rtrim($morceau), $parties) !== 1) {
                continue;
            }

            $role = self::ROLES[NatureJugement::normaliser($parties[1])] ?? null;

            if ($role === null) {
                continue;
            }

            $contacts[] = [
                'role' => $role,
                'nom' => self::nom($parties[2]),
                'designation' => mb_substr($parties[2], 0, self::LONGUEUR_DESIGNATION),
            ];
        }

        return $contacts;
    }

    /**
     * Le complément, coupé sur chaque ` - ` (tiret entouré d'une espace) et devant chaque intitulé connu suivi de « : » que précède « . »
     * ou « , » : jamais sur toute virgule, une adresse en contient.
     *
     * @return list<string>
     */
    private static function morceaux(string $complement): array
    {
        $intitules = array_map(
            fn (string $intitule): string => str_replace("'", "['’]", preg_quote($intitule, '/')),
            array_keys(self::ROLES),
        );

        return preg_split('/ - |[.,]\s+(?=(?:'.implode('|', $intitules).')\s*:)/iu', $complement) ?: [];
    }

    private static function nom(string $designation): string
    {
        $debut = preg_split('/,|\s+(?:prise?\s+)?en la personne de|\s+représentée? par/iu', $designation, 2)[0];

        return mb_substr(trim($debut), 0, self::LONGUEUR_NOM);
    }
}
