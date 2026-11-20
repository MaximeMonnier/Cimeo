<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Provenance\Provenance;
use App\Domaines\Commun\Taches\Tache;
use App\Models\Company;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Passe à `unknown` (« sans difficulté connue ») les entreprises que l'ancien code disait
 * `healthy` sans preuve (H7, #392 ; R92, ADR-012). La qualification les recalcule ensuite.
 * Hors de toute chaîne : lancée une fois, à la main, à la bascule.
 */
final class RepriseEtatsSansProcedure extends Tache
{
    public const SOURCE = 'reprise_lot4';

    private const TAILLE_LOT = 500;

    protected $signature = 'procedures:reprendre-etats';

    protected $description = 'Passe à unknown les entreprises écrites healthy par l\'ancien code';

    protected function executer(): void
    {
        $this->parcourirParCle(
            Company::withTrashed()->where('health_status', 'healthy'),
            self::TAILLE_LOT,
            fn (Collection $entreprises) => DB::transaction(fn () => $entreprises->each(function (Company $entreprise): void {
                Provenance::ecrire($entreprise, 'procedure', ['health_status' => 'unknown'], self::SOURCE, Date::now());
                $this->traite();
            })),
        );
    }
}
