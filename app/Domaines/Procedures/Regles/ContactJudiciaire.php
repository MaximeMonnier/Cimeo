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
        "commissaire à l'exécution du plan" => 'commissaire_plan',
    ];

    /**
     * @return list<array{role: string, nom: string, designation: string}>
     */
    public static function contacts(?string $complement): array
    {
        $contacts = [];

        foreach (explode(' - ', (string) $complement) as $morceau) {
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

    private static function nom(string $designation): string
    {
        $debut = preg_split('/,|\s+(?:prise?\s+)?en la personne de|\s+représentée? par/iu', $designation, 2)[0];

        return mb_substr(trim($debut), 0, self::LONGUEUR_NOM);
    }
}
