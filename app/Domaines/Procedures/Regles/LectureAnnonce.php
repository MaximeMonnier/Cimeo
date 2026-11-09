<?php

namespace App\Domaines\Procedures\Regles;

/**
 * Ce qu'une annonce du BODACC dit, avant toute écriture (ADR-012).
 */
final class LectureAnnonce
{
    private const CHAMPS_DU_CONTENU = ['typeavis_lib', 'familleavis_lib', 'jugement', 'listepersonnes'];

    private const LONGUEUR_TEXT_OCTETS = 65535;

    /**
     * @param  array<string, mixed>  $champs
     * @return string|null les neuf premiers caractères de la première valeur du registre, espaces retirés ; null : personne non inscrite
     */
    public static function siren(array $champs): ?string
    {
        $registre = $champs['registre'] ?? null;

        if (! is_string($registre)) {
            return null;
        }

        $premiereValeur = explode(',', $registre)[0];
        $chiffres = (string) preg_replace('/\s+/', '', $premiereValeur);

        return $chiffres === '' ? null : substr($chiffres, 0, 9);
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed> colonnes de `bodacc_announcements`, hors `siren`, `company_id` et `category`
     */
    public static function procedure(array $champs): array
    {
        $type = self::texte($champs, 'typeavis') ?? 'Inconnu';
        $parution = self::texte($champs, 'dateparution');
        $contenu = self::contenu($champs);
        $jugement = self::jugement($champs);

        return [
            'external_id' => md5($type.($parution ?? 'N/A').$contenu),
            'title' => self::coupe($type, 1000),
            'content' => self::enOctets($contenu),
            'date' => $parution,
            'announcement_type' => self::coupe($type, 255),
            'journal' => self::coupe(self::texte($champs, 'parution'), 255),
            'is_collective_procedure' => true,
            'annonce_id' => self::coupe(self::texte($champs, 'id'), 20),
            'numero_annonce' => self::coupe(self::texte($champs, 'numeroannonce'), 20),
            'famille_avis' => self::coupe(self::texte($champs, 'familleavis'), 20),
            'tribunal' => self::coupe(self::texte($champs, 'tribunal'), 255),
            'nature_jugement' => self::coupe(self::texte($jugement, 'nature'), 255),
            'date_jugement' => self::dateIso(self::texte($jugement, 'date')),
            'complement_jugement' => self::enOctets(self::texte($jugement, 'complementJugement')),
        ];
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function contenu(array $champs): ?string
    {
        $morceaux = [];

        foreach (self::CHAMPS_DU_CONTENU as $champ) {
            if (isset($champs[$champ])) {
                $morceaux[] = $champs[$champ];
            }
        }

        return $morceaux === [] ? null : implode(' | ', $morceaux);
    }

    /**
     * @param  array<string, mixed>  $champs
     * @return array<string, mixed> vide si le champ manque ou n'est pas du JSON : chaîne JSON dans le JSON
     */
    private static function jugement(array $champs): array
    {
        $jugement = is_string($champs['jugement'] ?? null) ? json_decode($champs['jugement'], true) : null;

        return is_array($jugement) ? $jugement : [];
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private static function texte(array $champs, string $cle): ?string
    {
        $valeur = $champs[$cle] ?? null;

        return is_string($valeur) || is_int($valeur) ? (string) $valeur : null;
    }

    private static function coupe(?string $texte, int $longueur): ?string
    {
        return $texte === null ? null : mb_substr($texte, 0, $longueur);
    }

    private static function enOctets(?string $texte): ?string
    {
        return $texte === null ? null : mb_strcut($texte, 0, self::LONGUEUR_TEXT_OCTETS, 'UTF-8');
    }

    /**
     * Le BODACC écrit parfois la date en toutes lettres (« 1er juin 2016 ») : elle reste vide.
     */
    private static function dateIso(?string $date): ?string
    {
        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 && checkdate(
            (int) substr($date, 5, 2),
            (int) substr($date, 8, 2),
            (int) substr($date, 0, 4),
        ) ? $date : null;
    }
}
