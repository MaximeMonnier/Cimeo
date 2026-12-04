<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Commun\Fichiers\DisqueEntreprises;
use App\Domaines\Comptes\Regles\BilanCible;
use App\Models\Company;
use App\Models\ComptePdf;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Seul code du domaine qui écrit `comptes_pdf` et les bilans en PDF du disque `entreprises`
 * (dossier `bilans/`, règle 1 de l'ADR-010) : une ligne par bilan gardé, `a_lire` à son arrivée.
 */
final class ComptesPdf
{
    public const DISQUE = DisqueEntreprises::NOM;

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

    /**
     * Un bilan refusé n'est jamais relu automatiquement : son fichier ne garde plus rien à lire.
     */
    public static function refuser(ComptePdf $pdf): void
    {
        self::supprimerLeFichier($pdf);
        self::marquer($pdf, self::REFUSE);
    }

    /**
     * Les bilans refusés depuis `$depuis` : leur ligne effacée, `comptes:telecharger-bilans-pdf` les
     * télécharge de nouveau (`dejaGarde()`) et ils repartent `a_lire`.
     *
     * @return Builder<ComptePdf>
     */
    public static function refusesDepuis(CarbonInterface $depuis): Builder
    {
        return ComptePdf::query()->where('etat', self::REFUSE)->where('updated_at', '>=', $depuis);
    }

    public static function oublier(ComptePdf $pdf): void
    {
        self::supprimerLeFichier($pdf);
        $pdf->delete();
    }

    /**
     * Les cibles dont les bilans se lisent, la même définition à l'envoi et à l'écriture : entreprise
     * présente (non retirée) et `is_target`, comme les cibles que `comptes:telecharger-bilans-pdf` lit.
     *
     * @return Builder<Company>
     */
    public static function cibles(): Builder
    {
        return Company::query()->select('id')->where('is_target', true);
    }

    /**
     * @param  list<int>  $entreprises
     * @return array<int, int> les ids de ces entreprises qui sont des cibles, en clés
     */
    public static function parmiLesCibles(array $entreprises): array
    {
        return $entreprises === [] ? [] : self::cibles()->whereKey($entreprises)->pluck('id')->flip()->all();
    }

    /**
     * Les bilans à lire d'une entreprise qui n'est plus une cible ne partent jamais : fichier
     * supprimé, état `supprime`.
     *
     * @return int le nombre de bilans sortis
     */
    public static function sortirLesNonCibles(): int
    {
        $sortis = 0;

        $pdfs = ComptePdf::query()
            ->where('etat', self::A_LIRE)
            ->where(fn (Builder $requete): Builder => $requete->whereNull('company_id')->orWhereNotIn('company_id', self::cibles()))
            ->get();

        foreach ($pdfs as $pdf) {
            self::supprimerLeFichier($pdf);
            self::marquer($pdf, self::SUPPRIME);
            $sortis++;
        }

        return $sortis;
    }
}
