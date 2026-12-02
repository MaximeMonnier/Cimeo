<?php

namespace App\Domaines\Scores\Regles;

use Carbon\CarbonInterface;

/**
 * Ce qui prouve qu'une entreprise a vendu (`METIER.md`, § Entreprise qui a vendu ; ADR-016). Règle
 * pure : les annonces et les articles lui sont donnés, déjà lus.
 */
final class Vente
{
    /** Opérations de presse qui disent un changement de propriétaire ; une prise de participation n'en est pas une. */
    public const OPERATIONS_DE_PRESSE = ['rachat', 'acquisition', 'reprise', 'cession'];

    private const CATEGORIES_SANS_VENTE = ['apport', 'attribution'];

    private const SOUS_TYPES_SANS_VENTE = ['rectificatif', 'annulation'];

    public static function presse(bool $pertinent, ?string $operation, ?string $siren): bool
    {
        return $pertinent
            && in_array($operation, self::OPERATIONS_DE_PRESSE, true)
            && self::siren($siren) !== null;
    }

    public static function planDeCessionArrete(?string $natureJugement): bool
    {
        return preg_match('/^jugement arr.tant un plan de cession/u', mb_strtolower(trim((string) $natureJugement))) === 1;
    }

    public static function resolutionDuPlan(?string $contenu): bool
    {
        return str_contains(mb_strtolower((string) $contenu), 'solution du plan de cession');
    }

    /**
     * Une résolution publiée le même jour que le jugement, ou après, annule la vente judiciaire.
     *
     * @param  iterable<CarbonInterface>  $resolutions  dates de publication des résolutions du plan
     */
    public static function planAnnule(CarbonInterface $jugement, iterable $resolutions): bool
    {
        return self::uneDateDuJourOuApres($jugement, $resolutions);
    }

    /**
     * Le cédant d'une annonce de cession de fonds : son premier précédent propriétaire, SIREN de 9
     * chiffres une fois les espaces retirés. Rien pour un rectificatif, une annulation, un apport,
     * une attribution, ou un cédant qui est aussi l'acquéreur (`siren` de l'annonce).
     *
     * @param  array<string, mixed>  $brut  `bodacc_raw` de l'annonce
     */
    public static function cedantDuFonds(array $brut, ?string $sousType, ?string $categorieVente, ?string $acquereur): ?string
    {
        if (in_array(mb_strtolower((string) $sousType), self::SOUS_TYPES_SANS_VENTE, true)) {
            return null;
        }

        $categorie = mb_strtolower((string) $categorieVente);

        foreach (self::CATEGORIES_SANS_VENTE as $debut) {
            if (str_starts_with($categorie, $debut)) {
                return null;
            }
        }

        $cedant = self::siren(self::premierProprietaire($brut['fields']['listeprecedentproprietaire'] ?? null));

        return $cedant === $acquereur ? null : $cedant;
    }

    /**
     * Une cession de fonds ne compte que si une radiation du cédant la suit : aucune source ne dit
     * si le fonds vendu était toute son activité (borne basse de `METIER.md`).
     *
     * @param  iterable<CarbonInterface>  $radiations  dates de publication des radiations du cédant
     */
    public static function radiationSuit(CarbonInterface $publication, iterable $radiations): bool
    {
        return self::uneDateDuJourOuApres($publication, $radiations);
    }

    /**
     * @param  iterable<CarbonInterface>  $dates
     */
    private static function uneDateDuJourOuApres(CarbonInterface $jour, iterable $dates): bool
    {
        foreach ($dates as $date) {
            if ($date->toDateString() >= $jour->toDateString()) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return string|null le SIREN de 9 chiffres, sinon null
     */
    public static function siren(?string $valeur): ?string
    {
        $siren = str_replace(' ', '', (string) $valeur);

        return preg_match('/^\d{9}$/', $siren) === 1 ? $siren : null;
    }

    /**
     * La liste des précédents propriétaires est un JSON écrit dans une chaîne ; `personne` y est un
     * objet seul ou une liste.
     */
    private static function premierProprietaire(mixed $liste): ?string
    {
        $liste = is_string($liste) ? json_decode($liste, true) : $liste;
        $personne = is_array($liste) ? ($liste['personne'] ?? null) : null;

        if (is_array($personne) && array_is_list($personne)) {
            $personne = $personne[0] ?? null;
        }

        $numero = is_array($personne) ? ($personne['numeroImmatriculation']['numeroIdentification'] ?? null) : null;

        return is_string($numero) ? $numero : null;
    }
}
