<?php

namespace App\Domaines\Procedures\Ecriture;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Models\BodaccScan;
use Illuminate\Support\Arr;

/**
 * Seul code du domaine qui écrit les colonnes BODACC de `bodacc_scan` (règle 1 de l'ADR-010),
 * hors de la reprise unique de la bascule (`Taches/RepriseAnnoncesRegistre`).
 * Les colonnes SIRENE et INPI, et `cession_type`, ne sont jamais posées ici.
 */
final class AnnoncesRegistre
{
    /**
     * @param  array<string, mixed>  $champs  les champs d'une annonce des familles `modification`, `radiation` ou `vente`
     * @return AnnoncesProcedures::ECRITE|AnnoncesProcedures::SANS_SIREN
     *
     * @throws SirenInvalide
     */
    public static function ecrire(array $champs): string
    {
        $colonnes = LectureAnnonce::registre($champs);

        if ($colonnes['siren'] === null) {
            return AnnoncesProcedures::SANS_SIREN;
        }

        Rattachement::valider($colonnes['siren']);

        $ligne = self::ligneDeLAnnonce($colonnes) ?? self::ligneDeLAncienScan($colonnes) ?? new BodaccScan;

        $ligne->fill($colonnes['raison_sociale'] === null ? Arr::except($colonnes, 'raison_sociale') : $colonnes)->save();

        return AnnoncesProcedures::ECRITE;
    }

    /**
     * Le `(string)` compte : un `where` sur `null` chercherait toutes les lignes sans `annonce_id`.
     *
     * @param  array<string, mixed>  $colonnes
     */
    private static function ligneDeLAnnonce(array $colonnes): ?BodaccScan
    {
        return BodaccScan::query()->where('annonce_id', (string) $colonnes['annonce_id'])->orderBy('id')->first();
    }

    /**
     * @param  array<string, mixed>  $colonnes
     */
    private static function ligneDeLAncienScan(array $colonnes): ?BodaccScan
    {
        return BodaccScan::query()
            ->where('siren', $colonnes['siren'])
            ->where('type_annonce', $colonnes['type_annonce'])
            ->where('date_publication', $colonnes['date_publication'])
            ->where('scan_year', $colonnes['scan_year'])
            ->first();
    }
}
