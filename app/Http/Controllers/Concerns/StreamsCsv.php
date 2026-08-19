<?php

namespace App\Http\Controllers\Concerns;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Réponse CSV en flux — enveloppe commune aux exports (BOM Excel, séparateur `;`, nom horodaté).
 *
 * Le `$writer` reçoit un `emit(array $row)` : il produit les lignes au fil de l'eau plutôt que de
 * les accumuler, ce qui garde la mémoire plate quel que soit le volume exporté.
 *
 * Exception assumée au trait `ApiResponds` : le corps de la réponse est le CSV (`PATTERNS.md §4`).
 */
trait StreamsCsv
{
    use SanitizesCsvOutput;

    /**
     * @param  string[]  $header
     * @param  callable(callable(array):void):void  $writer
     */
    protected function streamCsv(string $basename, array $header, callable $writer): StreamedResponse
    {
        $filename = $basename . '_' . date('Y-m-d_His') . '.csv';

        return response()->stream(function () use ($header, $writer) {
            $file = fopen('php://output', 'w');

            // BOM UTF-8 : sans lui Excel lit le fichier en ANSI et casse tous les accents.
            fprintf($file, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Échappement explicitement VIDE : c'est le CSV de la RFC 4180 (un `"` se double, rien
            // ne s'échappe par `\`). Le défaut historique de PHP est l'antislash — déprécié en 8.4,
            // et il fait ressortir des `\"` que le tableur affiche tels quels.
            fputcsv($file, $header, ';', '"', '');

            $writer(function (array $row) use ($file): void {
                fputcsv($file, array_map(
                    fn ($v) => is_string($v) ? $this->sanitizeCsvField($v) : $v,
                    $row,
                ), ';', '"', '');
            });

            fclose($file);
        }, 200, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
