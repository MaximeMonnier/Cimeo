<?php

namespace App\Http\Controllers\Concerns;

trait SanitizesCsvOutput
{
    /**
     * Protège un champ CSV contre l'injection de formule Excel.
     * Préfixe avec une apostrophe si la valeur commence par =, +, -, @, TAB ou CR.
     */
    private function sanitizeCsvField(string $value): string
    {
        if ($value !== '' && in_array(ltrim($value)[0] ?? '', ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }
        return $value;
    }
}
