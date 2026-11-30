<?php

namespace App\Domaines\Comptes\Regles;

use Carbon\CarbonImmutable;

/**
 * Le bilan d'un compte du stock des comptes annuels de l'INPI (ADR-015, § Fichiers de l'INPI) :
 * total du bilan et capitaux propres, lus aux codes de la liasse de leur type. Jamais `EE` (total
 * du passif) ni `DI` (résultat), que l'ancien import prenait pour le chiffre d'affaires et les
 * capitaux propres (#193).
 */
final readonly class LiasseInpi implements ExerciceLu
{
    /**
     * Code et colonne de chaque montant, par `codeTypeBilan` : liasse complète 2050-2051 (`C`) et
     * simplifiée 2033-A (`S`). `m3` est le net de l'exercice à l'actif ; `m1`, l'exercice au passif
     * de la complète. Les autres types (consolidé `K`, banque `B`, assurance `A`, `AC`) ne se lisent pas.
     */
    public const CODES = [
        'C' => ['total' => ['CO', 'm3'], 'capitaux_propres' => ['DL', 'm1']],
        'S' => ['total' => ['110', 'm3'], 'capitaux_propres' => ['142', 'm3']],
    ];

    /** Codes de confidentialité qui publient le bilan : public, partiellement confidentiels, publication simplifiée. */
    public const CONFIDENTIALITES_PUBLIEES = ['0', '2', '3', '4'];

    public bool $consolide;

    public function __construct(
        public string $siren,
        public CarbonImmutable $dateCloture,
        public ?int $totalBilan,
        public ?int $capitauxPropres,
    ) {
        $this->consolide = false;
    }

    public function annee(): int
    {
        return $this->dateCloture->year;
    }

    /**
     * @return self|null null : compte qui n'écrit rien (supprimé, bilan non publié, liasse d'un autre type, aucun montant)
     *
     * @throws CompteMalForme SIREN, date de clôture ou identité illisible
     */
    public static function depuis(mixed $compte): ?self
    {
        $identite = is_array($compte) ? data_get($compte, 'bilanSaisi.bilan.identite') : null;
        $siren = is_array($compte) ? ($compte['siren'] ?? null) : null;
        $cloture = is_array($identite) ? DateLue::jour($identite['dateClotureExercice'] ?? null) : null;

        if (! is_string($siren) || preg_match('/^\d{9}$/', $siren) !== 1 || $cloture === null) {
            throw new CompteMalForme;
        }

        $type = $identite['codeTypeBilan'] ?? null;
        $codes = is_string($type) ? (self::CODES[$type] ?? null) : null;

        if (($compte['deleted'] ?? false) !== false || $codes === null
            || ! in_array($identite['codeConfidentialite'] ?? null, self::CONFIDENTIALITES_PUBLIEES, true)) {
            return null;
        }

        $liasses = self::liasses(data_get($compte, 'bilanSaisi.bilan.detail.pages'));
        $total = self::montant($liasses, ...$codes['total']);
        $capitaux = self::montant($liasses, ...$codes['capitaux_propres']);

        return $total === null && $capitaux === null ? null : new self($siren, $cloture, $total, $capitaux);
    }

    /**
     * @return array<string, array<array-key, mixed>> chaque ligne de la liasse, par code
     */
    private static function liasses(mixed $pages): array
    {
        $liasses = [];

        foreach (is_array($pages) ? $pages : [] as $page) {
            foreach (is_array($page) && is_array($page['liasses'] ?? null) ? $page['liasses'] : [] as $ligne) {
                if (is_array($ligne) && is_string($ligne['code'] ?? null)) {
                    $liasses[$ligne['code']] = $ligne;
                }
            }
        }

        return $liasses;
    }

    /**
     * @param  array<string, array<array-key, mixed>>  $liasses
     */
    private static function montant(array $liasses, string $code, string $colonne): ?int
    {
        $valeur = $liasses[$code][$colonne] ?? null;

        return is_string($valeur) && preg_match('/^-?\d{1,18}$/', $valeur) === 1 ? (int) $valeur : null;
    }
}
