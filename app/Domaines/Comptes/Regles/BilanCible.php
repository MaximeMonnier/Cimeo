<?php

namespace App\Domaines\Comptes\Regles;

use App\Domaines\Commun\AppelsExternes\Rne\ListerDocuments;
use App\Domaines\Commun\AppelsExternes\Rne\TelechargerBilan;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Le bilan à lire d'une cible : le dernier bilan déposé en PDF dont la clôture tombe dans les 36
 * derniers mois, qu'aucun marquage `deleted` n'écarte (ADR-014, « Comptes en PDF »). Lu sur la
 * liste `bilans` des documents du RNE, dont chaque élément porte `id`, `dateCloture` (`Y-m-d`) et
 * `deleted` (`database/audit/mesure-comptes-inpi.txt`, MI4).
 */
final readonly class BilanCible
{
    public const MOIS_MAX = 36;

    public function __construct(
        public string $bilanId,
        public CarbonImmutable $dateCloture,
    ) {}

    /**
     * À clôture égale, le premier de la liste.
     *
     * @param  array<array-key, mixed>  $documents  la réponse du RNE, `bilans` absent quand il n'y en a aucun
     * @return self|null null : aucun bilan lisible dans les 36 mois
     */
    public static function retenir(array $documents, CarbonInterface $maintenant): ?self
    {
        $aujourdhui = CarbonImmutable::instance($maintenant)->startOfDay();
        $seuil = $aujourdhui->subMonthsNoOverflow(self::MOIS_MAX);
        $retenu = null;

        foreach (self::elements($documents) as $element) {
            if (self::supprime($element)) {
                continue;
            }

            $bilan = self::depuis($element);

            if ($bilan === null || $bilan->dateCloture->lessThan($seuil) || $bilan->dateCloture->greaterThan($aujourdhui)) {
                continue;
            }

            if ($retenu === null || $bilan->dateCloture->greaterThan($retenu->dateCloture)) {
                $retenu = $bilan;
            }
        }

        return $retenu;
    }

    /**
     * @param  array<array-key, mixed>  $documents
     * @return list<string> identifiants des bilans que l'INPI marque `deleted`
     */
    public static function supprimes(array $documents): array
    {
        $identifiants = [];

        foreach (self::elements($documents) as $element) {
            if (self::supprime($element) && is_string($element['id'] ?? null)) {
                $identifiants[] = $element['id'];
            }
        }

        return $identifiants;
    }

    /**
     * @param  array<array-key, mixed>  $documents
     * @return list<array<array-key, mixed>>
     */
    private static function elements(array $documents): array
    {
        $bilans = $documents[ListerDocuments::CHAMP_BILANS] ?? [];

        return is_array($bilans) ? array_values(array_filter($bilans, is_array(...))) : [];
    }

    /**
     * @param  array<array-key, mixed>  $element
     */
    private static function supprime(array $element): bool
    {
        return filter_var($element['deleted'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array<array-key, mixed>  $element
     */
    private static function depuis(array $element): ?self
    {
        $identifiant = $element['id'] ?? null;
        $cloture = $element['dateCloture'] ?? null;

        if (! is_string($identifiant) || ! TelechargerBilan::identifiantAdmis($identifiant) || ! is_string($cloture)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', substr($cloture, 0, 10));

        if ($date === false || $date->toDateString() !== substr($cloture, 0, 10)) {
            return null;
        }

        return new self($identifiant, $date);
    }
}
