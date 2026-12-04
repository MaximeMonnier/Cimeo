<?php

namespace App\Domaines\Procedures\Regles;

use Closure;
use Illuminate\Support\Str;

/**
 * Rattache une offre d'Actify, qui ne porte pas de SIREN, à une seule entreprise (décision du
 * 2026-12-02, #585) : d'abord une entreprise du stock SIRENE au même code postal dont la
 * dénomination, le sigle ou l'enseigne, normalisés, égalent le titre ; sinon, faute de tout candidat
 * au stock, une entreprise en procédure du même département dont la dénomination normalisée
 * l'égale. Deux candidats ou plus : aucun rattachement, plutôt qu'un faux.
 */
final class RattachementOffre
{
    public const PAR_STOCK = 'stock_nom_code_postal';

    public const PAR_CIBLE = 'cible_nom_departement';

    /** Formes juridiques et mots de raison sociale retirés avant de comparer (règle de l'essai AC2, #569). */
    private const FORMES = ['SARL', 'SAS', 'SASU', 'EURL', 'SA', 'SCI', 'SNC', 'SELARL', 'SELAS', 'SCOP', 'SCEA', 'EARL',
        'GAEC', 'SCP', 'SEL', 'SCM', 'STE', 'SOCIETE', 'ETS', 'ETABLISSEMENTS'];

    /**
     * @param  Closure(): iterable<array{siren: string, noms: list<string|null>}>  $stock  entreprises du stock au code postal de l'offre
     * @param  Closure(): iterable<array{siren: string, noms: list<string|null>}>  $cibles  entreprises en procédure du département de l'offre
     * @return array{siren: string, methode: string}|null
     */
    public static function rattacher(string $titre, Closure $stock, Closure $cibles): ?array
    {
        $nom = self::nom($titre);

        if ($nom === '') {
            return null;
        }

        $auStock = self::sirens($nom, $stock());

        if ($auStock !== []) {
            return count($auStock) === 1 ? ['siren' => $auStock[0], 'methode' => self::PAR_STOCK] : null;
        }

        $parmiLesCibles = self::sirens($nom, $cibles());

        return count($parmiLesCibles) === 1 ? ['siren' => $parmiLesCibles[0], 'methode' => self::PAR_CIBLE] : null;
    }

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
     * @return list<string> SIREN distincts dont un nom égale `$nom`
     */
    private static function sirens(string $nom, iterable $candidats): array
    {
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
}
