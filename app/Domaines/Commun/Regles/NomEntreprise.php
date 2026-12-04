<?php

namespace App\Domaines\Commun\Regles;

use Illuminate\Support\Str;

/**
 * Nom d'entreprise comparable et règle du candidat unique, communs à tout rattachement par le nom
 * (offres d'Actify, presse, annonces : ADR-017) : un nom normalisé qui n'égale qu'une entreprise la
 * désigne ; deux candidats ou plus, aucune, plutôt qu'une fausse.
 */
final class NomEntreprise
{
    /** Formes juridiques et mots de raison sociale retirés avant de comparer (règle de l'essai AC2, #569). */
    private const FORMES = ['SARL', 'SAS', 'SASU', 'EURL', 'SA', 'SCI', 'SNC', 'SELARL', 'SELAS', 'SCOP', 'SCEA', 'EARL',
        'GAEC', 'SCP', 'SEL', 'SCM', 'STE', 'SOCIETE', 'ETS', 'ETABLISSEMENTS'];

    /**
     * Majuscules sans accent, mots séparés d'une espace, formes juridiques retirées.
     */
    public static function nom(?string $texte): string
    {
        $mots = preg_split('/[^A-Z0-9]+/', Str::upper(Str::ascii((string) $texte)), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return implode(' ', array_diff($mots, self::FORMES));
    }

    /**
     * @param  iterable<array{siren: string, noms: list<string|null>}>  $candidats
     * @return list<string> SIREN distincts dont un nom normalisé égale celui de `$texte` ; aucun si ce nom est vide
     */
    public static function sirens(string $texte, iterable $candidats): array
    {
        $nom = self::nom($texte);

        if ($nom === '') {
            return [];
        }

        $sirens = [];

        foreach ($candidats as $candidat) {
            foreach ($candidat['noms'] as $candidatNom) {
                if (self::nom($candidatNom) === $nom) {
                    $sirens[$candidat['siren']] = true;
                }
            }
        }

        // Un SIREN tout en chiffres devient une clé entière : il se relit en texte.
        return array_map(strval(...), array_keys($sirens));
    }

    /**
     * @param  iterable<array{siren: string, noms: list<string|null>}>  $candidats
     * @return string|null le SIREN du seul candidat ; null : aucun, ou plusieurs
     */
    public static function sirenUnique(string $texte, iterable $candidats): ?string
    {
        $sirens = self::sirens($texte, $candidats);

        return count($sirens) === 1 ? $sirens[0] : null;
    }
}
