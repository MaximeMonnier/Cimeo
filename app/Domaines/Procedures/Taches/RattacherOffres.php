<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Ecriture\OffresReprise;
use App\Models\OffreReprise;
use Illuminate\Database\Eloquent\Collection;

/**
 * Refait le rattachement de chaque offre de reprise déjà lue, sans appel externe (#585) : le relevé
 * ne relit une fiche que si Actify la modifie, alors que les entreprises en procédure et le stock
 * SIRENE changent chaque nuit.
 */
final class RattacherOffres extends Tache
{
    public const NOM = 'procedures:rattacher-offres';

    private const LOT = 500;

    protected $signature = self::NOM;

    protected $description = 'Refait le rattachement des offres de reprise déjà lues, sans relire leur fiche';

    protected function executer(): void
    {
        $changes = 0;

        $this->parcourirParCle(
            OffreReprise::query()->select(['id', 'titre', 'code_postal', 'siren', 'rattachement']),
            self::LOT,
            function (Collection $lignes) use (&$changes): void {
                foreach ($lignes as $ligne) {
                    $changes += $ligne instanceof OffreReprise && OffresReprise::rattacherDeNouveau($ligne) ? 1 : 0;
                    $this->traite();
                }
            },
        );

        $this->line("rattachements changés : {$changes}");
    }
}
