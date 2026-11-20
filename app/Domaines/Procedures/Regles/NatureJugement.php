<?php

namespace App\Domaines\Procedures\Regles;

/**
 * Effet d'un jugement d'après sa nature (ADR-012). La même table est écrite en SQL dans
 * `database/audit/mesures-metier.sql`, bloc « État de procédure » : un changement se fait aux deux.
 */
final class NatureJugement
{
    private const NATURES_GENERIQUES = [
        'autre jugement et ordonnance',
        'autres jugements et ordonnances',
        'autre jugement prononçant',
        "autre jugement d'ouverture",
    ];

    /**
     * @var list<array{string, string, string|null}> motif de la nature, sorte de l'effet, type
     */
    private const NATURES = [
        ["/^jugement d'(ouverture|extension) d'une procédure de (sauvegarde( accélérée| financière accélérée)?|traitement de sortie de crise)$/u", Effet::OUVERTURE, Etat::SAUVEGARDE],
        ["/^jugement d'(ouverture|extension) d'une procédure de redressement judiciaire$/u", Effet::OUVERTURE, Etat::REDRESSEMENT],
        ["/^jugement d'(ouverture|extension) de liquidation judiciaire$/u", Effet::OUVERTURE, Etat::LIQUIDATION],
        ['/^jugement de reprise de la procédure de liquidation judiciaire$/u', Effet::OUVERTURE, Etat::LIQUIDATION],
        ['/^jugement mettant fin à la procédure de traitement de sortie de crise et ouvrant une procédure de redressement judiciaire$/u', Effet::OUVERTURE, Etat::REDRESSEMENT],
        ['/^jugement mettant fin à la procédure de traitement de sortie de crise et ouvrant une procédure de liquidation judiciaire$/u', Effet::OUVERTURE, Etat::LIQUIDATION],
        ['/^jugement de conversion en liquidation judiciaire( de la procédure de sauvegarde)?$/u', Effet::CONVERSION, Etat::LIQUIDATION],
        ['/^jugement de conversion en redressement judiciaire de la procédure de sauvegarde$/u', Effet::CONVERSION, Etat::REDRESSEMENT],
        ['/^jugement prononçant la résolution du plan de .+ et la liquidation judiciaire$/u', Effet::RESOLUTION, Etat::LIQUIDATION],
        ['/^jugement prononçant la résolution du plan de .+ et le redressement judiciaire$/u', Effet::RESOLUTION, Etat::REDRESSEMENT],
        ['/^jugement prononçant la résolution du plan de redressement$/u', Effet::RESOLUTION, Etat::REDRESSEMENT],
        ['/^jugement prononçant la résolution du plan de sauvegarde$/u', Effet::RESOLUTION, Etat::SAUVEGARDE],
        ['/^jugement de plan de (redressement|traitement de sortie de crise)$/u', Effet::PLAN, null],
        ['/^jugement arrêtant le plan de sauvegarde( accélérée| financière accélérée)?$/u', Effet::PLAN, null],
        ['/^jugement modifiant le plan de (redressement|sauvegarde|continuation|traitement de sortie de crise)$/u', Effet::PLAN, null],
        ["/^jugement de clôture pour insuffisance d'actif( et autorisant la reprise des poursuites individuelles)?$/u", Effet::FIN, null],
        ['/^jugement de clôture pour extinction du passif$/u', Effet::FIN, null],
        ['/^jugement de clôture de la procédure de sauvegarde$/u', Effet::FIN, null],
        ['/^autre jugement de clôture$/u', Effet::FIN, null],
        ['/^jugement mettant fin à la procédure de (redressement judiciaire|sauvegarde)$/u', Effet::FIN, null],
        ["/^rétractation de jugement d'ouverture sur tierce opposition$/u", Effet::FIN, null],
        ['/^rétractation de prononcé de (liquidation|redressement) judiciaire sur tierce opposition$/u', Effet::RETRACTATION, null],
        ['/^autre rétractation sur tierce opposition$/u', Effet::RETRACTATION, null],
    ];

    /**
     * @var list<array{string, string, string|null}> début du complément, sorte de l'effet, type
     */
    private const DEBUTS_DU_COMPLEMENT = [
        ['ouvre la procédure de redressement', Effet::OUVERTURE, Etat::REDRESSEMENT],
        ["jugement d'ouverture de redressement", Effet::OUVERTURE, Etat::REDRESSEMENT],
        ['jugement prononçant le redressement judiciaire', Effet::OUVERTURE, Etat::REDRESSEMENT],
        ['ouvre la procédure de sauvegarde', Effet::OUVERTURE, Etat::SAUVEGARDE],
        ['prononce la liquidation judiciaire', Effet::OUVERTURE, Etat::LIQUIDATION],
        ['ouvre les opérations de la liquidation', Effet::OUVERTURE, Etat::LIQUIDATION],
        ['ouvre la liquidation judiciaire', Effet::OUVERTURE, Etat::LIQUIDATION],
        ['jugement prononçant la liquidation judiciaire', Effet::OUVERTURE, Etat::LIQUIDATION],
        ['jugement prononçant la conversion en liquidation', Effet::CONVERSION, Etat::LIQUIDATION],
        ['jugement de conversion en liquidation', Effet::CONVERSION, Etat::LIQUIDATION],
        ['arrête un plan de redressement', Effet::PLAN, null],
        ['rlj modification du plan', Effet::PLAN, null],
        ["clôture pour insuffisance d'actif", Effet::FIN, null],
        ['clôture pour extinction du passif', Effet::FIN, null],
        ['clôture la procédure', Effet::FIN, null],
    ];

    public static function effet(?string $nature, ?string $complement): Effet
    {
        $nature = self::normaliser($nature);

        if (in_array($nature, self::NATURES_GENERIQUES, true)) {
            return self::effetDuComplement($complement);
        }

        foreach (self::NATURES as [$motif, $sorte, $type]) {
            if (preg_match($motif, $nature) === 1) {
                return new Effet($sorte, $type);
            }
        }

        return new Effet(Effet::SANS_EFFET);
    }

    private static function effetDuComplement(?string $complement): Effet
    {
        $texte = (string) preg_replace('/^[\s-]+/u', '', self::normaliser($complement));

        foreach (self::DEBUTS_DU_COMPLEMENT as [$debut, $sorte, $type]) {
            if (str_starts_with($texte, $debut)) {
                return new Effet($sorte, $type);
            }
        }

        return new Effet(Effet::SANS_EFFET);
    }

    public static function normaliser(?string $texte): string
    {
        return trim(str_replace('’', "'", mb_strtolower((string) $texte)));
    }
}
