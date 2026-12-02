<?php

namespace App\Domaines\Procedures\Regles;

use App\Models\BodaccAnnouncement;
use Carbon\CarbonInterface;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Facades\Date;

/**
 * Ce que le jugement dit de la vente préparée par le tribunal (ADR-012, § État de procédure) :
 * fin du maintien de l'activité autorisé, date limite de dépôt des offres. Seules comptent les
 * annonces de la procédure en cours, datées du jugement qui fixe l'état ou après ; la plus
 * récente qui porte la mention l'emporte, et une date illisible laisse la valeur vide.
 */
final class MiseEnVenteJudiciaire
{
    /** « jeudi 1er juin 2023 », « 1e août 2025 », « 25/05/2023 », « 19/11/26 ». */
    private const DATE = '(?:(?:lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche)\s+)?'
        .'(?:(\d{1,2})(?:er|e)?\s+([a-zéû]+)\s+(\d{4})|(\d{1,2})\/(\d{1,2})\/(\d{4}|\d{2})\b)';

    /** Mois que les greffes écrivent parfois sans accent, que Carbon ne lit pas. */
    private const MOIS_SANS_ACCENT = ['fevrier' => 'février', 'aout' => 'août', 'decembre' => 'décembre'];

    /** « maintien de l'activité », « maintien d'activité », « maintien de son activité », « maintenant l'activité ». */
    private const ACTIVITE = "(?:maintien|maintenant)\s+(?:de\s+(?:l'|son\s+|leur\s+)|d'|l')activit";

    private const MENTION_MAINTIEN = '/'.self::ACTIVITE.'/u';

    private const MAINTIEN = '/'.self::ACTIVITE."[ée][^.;]{0,60}?jusqu'au\s+".self::DATE.'/u';

    /** « date limite de dépôt des offres », « délai maximal de dépôt des offres », « date de dépôt des offres ». */
    private const DEPOT_DES_OFFRES = '(?:date\s+limite|délai(?:\s+maxim(?:al|um))?|date)\s+(?:pour\s+le\s+|de\s+)?dépôt\s+des\s+offres';

    private const MENTION_OFFRES = '/'.self::DEPOT_DES_OFFRES.'/u';

    /**
     * La date avant la mention : « fixe au 15 juin 2022 la date limite pour le dépôt des offres ».
     * Le verbe est exigé : sans lui, le « au » de « jusqu'au » d'un maintien qui précède serait pris.
     */
    private const OFFRES_AVANT = '/\bfix(?:e|ant|ée?)\s+(?:ainsi\s+)?au\s+'.self::DATE.'[^.;]{0,30}?\b(?:la|le)\s+'.self::DEPOT_DES_OFFRES.'/u';

    /** La date après la mention : « date limite de dépôt des offres auprès du mandataire au 15 octobre 2022 ». */
    private const OFFRES_APRES = '/'.self::DEPOT_DES_OFFRES.'[^.;]{0,80}?'.self::DATE.'/u';

    /**
     * @param  iterable<BodaccAnnouncement>  $annonces
     * @return array{maintien_jusqu_au: ?CarbonInterface, offres_avant_le: ?CarbonInterface} vides hors procédure en cours
     */
    public static function lire(iterable $annonces, Etat $etat): array
    {
        if ($etat->valeur !== Etat::EN_COURS) {
            return ['maintien_jusqu_au' => null, 'offres_avant_le' => null];
        }

        $famille = EtatProcedure::annoncesDeLaFamille($annonces);
        // Sans jugement qui fixe l'état, `Etat::$date` est la parution de la dernière annonce :
        // toutes les annonces de la famille relèvent alors de la même procédure.
        $sansJugementQuiFixe = $famille->every(fn (BodaccAnnouncement $annonce): bool => NatureJugement::effet($annonce->nature_jugement, $annonce->complement_jugement)->sorte === Effet::SANS_EFFET);

        $textes = $famille
            ->filter(fn (BodaccAnnouncement $annonce): bool => $sansJugementQuiFixe
                || $etat->date === null
                || EtatProcedure::dateDuJugement($annonce)?->gte($etat->date) === true)
            ->reverse()
            ->map(fn (BodaccAnnouncement $annonce): string => self::normaliser((string) $annonce->complement_jugement));

        return [
            'maintien_jusqu_au' => self::dateDeLaMention($textes, self::MENTION_MAINTIEN, [self::MAINTIEN]),
            'offres_avant_le' => self::dateDeLaMention($textes, self::MENTION_OFFRES, [self::OFFRES_AVANT, self::OFFRES_APRES]),
        ];
    }

    /**
     * @param  iterable<string>  $textes  de la plus récente à la plus ancienne
     * @param  list<string>  $lectures  motifs dont les captures sont celles de `DATE`, essayés dans l'ordre
     */
    private static function dateDeLaMention(iterable $textes, string $mention, array $lectures): ?CarbonInterface
    {
        foreach ($textes as $texte) {
            if (preg_match($mention, $texte) !== 1) {
                continue;
            }

            foreach ($lectures as $lecture) {
                if (preg_match($lecture, $texte, $date) === 1) {
                    return self::date(array_slice($date, 1));
                }
            }

            return null;
        }

        return null;
    }

    /**
     * @param  array<int, string>  $parties  captures de `DATE` : jour, mois en lettres, année, ou jour, mois, année chiffrés
     */
    private static function date(array $parties): ?CarbonInterface
    {
        $enLettres = ($parties[0] ?? '') !== '';
        $jour = (int) ($enLettres ? $parties[0] : $parties[3]);

        try {
            $date = $enLettres
                ? Date::createFromLocaleFormat('!j F Y', 'fr', "{$parties[0]} ".(self::MOIS_SANS_ACCENT[$parties[1]] ?? $parties[1])." {$parties[2]}")
                : Date::createFromFormat(strlen($parties[5]) === 2 ? '!j/n/y' : '!j/n/Y', "{$parties[3]}/{$parties[4]}/{$parties[5]}");
        } catch (InvalidFormatException) {
            return null;
        }

        // Un jour ou un mois hors limites (« 31/02/2023 ») déborderait sur le mois suivant sans erreur.
        $mois = $enLettres ? $date?->month : (int) $parties[4];

        return $date !== null && $date->day === $jour && $date->month === $mois ? $date : null;
    }

    private static function normaliser(string $texte): string
    {
        return (string) preg_replace('/\s+/u', ' ', mb_strtolower(str_replace(['’', '‘'], "'", $texte)));
    }
}
