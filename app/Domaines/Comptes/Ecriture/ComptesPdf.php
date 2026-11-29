<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Comptes\Regles\BilanCible;
use App\Models\ComptePdf;
use Illuminate\Support\Facades\Storage;

/**
 * Seul code du domaine qui écrit `comptes_pdf` et les fichiers du disque `entreprises` (règle 1
 * de l'ADR-010) : une ligne par bilan gardé, `a_lire` à son arrivée.
 */
final class ComptesPdf
{
    public const DISQUE = 'entreprises';

    public const A_LIRE = 'a_lire';

    public const LU = 'lu';

    public const REFUSE = 'refuse';

    public const SUPPRIME = 'supprime';

    /**
     * @param  string  $siren  validé par l'appelant
     * @param  string  $bilanId  admis par `TelechargerBilan::identifiantAdmis()`
     * @return string chemin relatif au disque
     */
    public static function chemin(string $siren, string $bilanId): string
    {
        return "bilans/{$siren}/{$bilanId}.pdf";
    }

    public static function cheminComplet(string $siren, string $bilanId): string
    {
        return Storage::disk(self::DISQUE)->path(self::chemin($siren, $bilanId));
    }

    public static function dejaGarde(string $bilanId): bool
    {
        return ComptePdf::query()->where('bilan_id', $bilanId)->exists();
    }

    /**
     * Le fichier est déjà sur le disque : la ligne ne naît qu'après lui, pour qu'aucun bilan suivi
     * n'ait de fichier absent.
     */
    public static function garder(string $siren, ?int $entrepriseId, BilanCible $bilan): ComptePdf
    {
        return ComptePdf::query()->create([
            'siren' => $siren,
            'company_id' => $entrepriseId,
            'bilan_id' => $bilan->bilanId,
            'date_cloture' => $bilan->dateCloture->toDateString(),
            'etat' => self::A_LIRE,
        ]);
    }

    /**
     * Les bilans que l'INPI marque désormais `deleted` sortent de la copie : fichier supprimé,
     * montants lus dans ce PDF vidés, état `supprime` (documentation comptes annuels de l'INPI, p. 3).
     *
     * @param  list<string>  $bilanIds
     * @return int le nombre de bilans sortis
     */
    public static function retirerLesSupprimes(string $siren, array $bilanIds): int
    {
        if ($bilanIds === []) {
            return 0;
        }

        $retires = 0;

        foreach (ComptePdf::query()->where('siren', $siren)->whereIn('bilan_id', $bilanIds)->where('etat', '<>', self::SUPPRIME)->get() as $pdf) {
            self::supprimerLeFichier($pdf);
            MontantsPdf::vider($pdf);
            $pdf->update(['etat' => self::SUPPRIME]);
            $retires++;
        }

        return $retires;
    }

    public static function supprimerLeFichier(ComptePdf $pdf): void
    {
        Storage::disk(self::DISQUE)->delete(self::chemin($pdf->siren, $pdf->bilan_id));
    }

    public static function marquer(ComptePdf $pdf, string $etat): void
    {
        $pdf->update(['etat' => $etat]);
    }
}
