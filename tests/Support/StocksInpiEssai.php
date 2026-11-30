<?php

namespace Tests\Support;

use RuntimeException;
use ZipArchive;

/**
 * Archives de stock de l'INPI pour les tests, à la forme du serveur (ADR-015, § Fichiers de
 * l'INPI) : des entrées `stock_NNNNNN.json`, chacune un tableau JSON de fiches. Valeurs inventées.
 */
final class StocksInpiEssai
{
    public const FORMALITES = 'stock_RNE_formalites_NIVEAU1_20260304_1400.zip';

    public const COMPTES = 'stock_RNE_comptes_annuels_NIVEAU1_20260320_1400.zip';

    /**
     * @param  array<string, list<mixed>|string>  $entrees  fiches de chaque entrée, par nom ; une chaîne est écrite telle quelle
     * @return string le contenu de l'archive
     */
    public static function archive(array $entrees): string
    {
        $chemin = tempnam(sys_get_temp_dir(), 'stock-inpi-');
        $archive = new ZipArchive;

        if ($chemin === false || $archive->open($chemin, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Archive d\'essai impossible à créer.');
        }

        foreach ($entrees as $nom => $fiches) {
            $archive->addFromString($nom, is_string($fiches) ? $fiches : (string) json_encode($fiches));
        }

        $archive->close();
        $contenu = (string) file_get_contents($chemin);
        unlink($chemin);

        return $contenu;
    }

    /**
     * Fiche du stock des formalités pour un autre SIREN que celui de `RnePayload`.
     *
     * @param  list<array<string, mixed>>  $pouvoirs
     * @return array<string, mixed>
     */
    public static function ficheRne(string $siren, array $pouvoirs, int $capital = 10000): array
    {
        $fiche = RnePayload::fiche($pouvoirs, ['montantCapital' => $capital]);
        $fiche['siren'] = $siren;
        $fiche['formality']['siren'] = $siren;

        return $fiche;
    }

    /**
     * Un compte du stock des comptes annuels. Les montants sont écrits comme le stock les écrit :
     * quinze chiffres, zéros en tête.
     *
     * @param  array<string, array<string, int>>  $liasses  colonnes `m1` à `m4` de chaque code
     * @return array<string, mixed>
     */
    public static function compte(string $siren, string $cloture, string $type, array $liasses, string $confidentialite = '0', bool $supprime = false): array
    {
        $lignes = [];

        foreach ($liasses as $code => $colonnes) {
            // Une clé numérique (`110`) devient un entier en PHP : le stock écrit chaque code en texte.
            $ligne = ['code' => (string) $code, 'm1' => '', 'm2' => '', 'm3' => '', 'm4' => ''];

            foreach ($colonnes as $colonne => $montant) {
                $ligne[$colonne] = ($montant < 0 ? '-' : '').str_pad((string) abs($montant), 15, '0', STR_PAD_LEFT);
            }

            $lignes[] = $ligne;
        }

        return [
            'updatedAt' => '2023-06-24T15:51:50+02:00',
            'siren' => $siren,
            'denomination' => 'ENTREPRISE D\'ESSAI',
            'confidentiality' => $confidentialite === '0' ? 'Public' : 'Partiellement confidentiel',
            'deleted' => $supprime,
            'id' => bin2hex(random_bytes(12)),
            'bilanSaisi' => ['bilan' => [
                'identite' => [
                    'siren' => $siren,
                    'dateClotureExercice' => $cloture,
                    'codeTypeBilan' => $type,
                    'codeConfidentialite' => $confidentialite,
                ],
                'detail' => ['pages' => [['numero' => 1, 'liasses' => $lignes]]],
            ], 'version' => '1.0'],
            'dateCloture' => $cloture,
            'typeBilan' => $type,
        ];
    }

    /**
     * Liasse complète (2050-2051) : total du bilan net `CO` en `m3`, capitaux propres `DL` en `m1`.
     * `EE` (total du passif), `DI` (résultat) et le brut `CO` `m1` portent d'autres montants, que la
     * lecture ne doit jamais prendre.
     *
     * @return array<string, mixed>
     */
    public static function complete(string $siren, string $cloture, int $totalBilan, int $capitauxPropres, string $confidentialite = '0'): array
    {
        return self::compte($siren, $cloture, 'C', [
            'CO' => ['m1' => $totalBilan + 500_000, 'm2' => 500_000, 'm3' => $totalBilan, 'm4' => 111],
            'DL' => ['m1' => $capitauxPropres, 'm2' => 222],
            'DI' => ['m1' => 7_777, 'm2' => 333],
            'EE' => ['m1' => $totalBilan + 1, 'm2' => 444],
        ], $confidentialite);
    }

    /**
     * Liasse simplifiée (2033-A) : total du bilan `110` en `m3`, capitaux propres `142` en `m3`.
     *
     * @return array<string, mixed>
     */
    public static function simplifiee(string $siren, string $cloture, int $totalBilan, int $capitauxPropres): array
    {
        return self::compte($siren, $cloture, 'S', [
            '110' => ['m1' => $totalBilan + 90_000, 'm2' => 90_000, 'm3' => $totalBilan, 'm4' => 555],
            '142' => ['m3' => $capitauxPropres, 'm4' => 666],
            '180' => ['m3' => $totalBilan, 'm4' => 555],
        ]);
    }
}
