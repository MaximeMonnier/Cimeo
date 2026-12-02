<?php

namespace App\Domaines\Scores\Regles;

use App\Domaines\Procedures\Regles\LectureAnnonce;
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
            && LectureAnnonce::sirenDeNeufChiffres($siren) !== null;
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

        $champs = $brut['fields'] ?? null;
        $cedant = is_array($champs) ? LectureAnnonce::sirenDeLaPremierePersonne($champs, 'listeprecedentproprietaire') : null;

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
}
