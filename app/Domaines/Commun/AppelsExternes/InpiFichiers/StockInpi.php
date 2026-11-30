<?php

namespace App\Domaines\Commun\AppelsExternes\InpiFichiers;

use Carbon\CarbonImmutable;

/**
 * Une archive de stock du serveur de l'INPI, telle que le listage la décrit (ADR-015, § Fichiers
 * de l'INPI) : son nom, qui porte sa date (`AAAAMMJJ`), et sa taille en octets.
 */
final readonly class StockInpi
{
    public const FORMALITES = 'stock_RNE_formalites_';

    public const COMPTES_ANNUELS = 'stock_RNE_comptes_annuels_';

    /** Ligne d'un listage `LIST` de serveur Unix : droits, liens, propriétaire, groupe, taille, date (trois champs), nom. */
    private const LIGNE = '/^-\S*\s+\d+\s+\S+\s+\S+\s+(\d+)\s+\S+\s+\d+\s+\S+\s+(\S+)$/';

    public function __construct(
        public string $nom,
        public int $taille,
        public CarbonImmutable $date,
    ) {}

    /**
     * Le plus récent des stocks du listage dont le nom commence par `$prefixe` : le plus grand
     * dans l'ordre des noms, qui place un stock corrigé (`_v2`) après celui qu'il remplace.
     *
     * @return self|null null : aucun stock de ce préfixe
     */
    public static function plusRecent(string $listage, string $prefixe): ?self
    {
        $retenu = null;

        foreach (preg_split('/\R/', $listage) ?: [] as $ligne) {
            $stock = self::depuisLigne(trim($ligne), $prefixe);

            if ($stock !== null && ($retenu === null || strcmp($stock->nom, $retenu->nom) > 0)) {
                $retenu = $stock;
            }
        }

        return $retenu;
    }

    private static function depuisLigne(string $ligne, string $prefixe): ?self
    {
        if (preg_match(self::LIGNE, $ligne, $champs) !== 1) {
            return null;
        }

        $nom = $champs[2];

        // Le nom devient un chemin local : rien d'autre que des lettres, chiffres, `_`, `.` et `-`
        // (le listage passe en clair, ADR-015).
        if (preg_match('/^[A-Za-z0-9_.-]+$/', $nom) !== 1 || str_contains($nom, '..')
            || ! str_starts_with($nom, $prefixe) || ! str_ends_with($nom, '.zip')
            || preg_match('/_(\d{4})(\d{2})(\d{2})_/', $nom, $jour) !== 1
            || ! checkdate((int) $jour[2], (int) $jour[3], (int) $jour[1])) {
            return null;
        }

        return new self($nom, (int) $champs[1], CarbonImmutable::create((int) $jour[1], (int) $jour[2], (int) $jour[3]));
    }
}
