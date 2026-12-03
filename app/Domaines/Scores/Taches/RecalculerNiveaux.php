<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Scores\Ecriture\ScoresReprise;
use App\Models\OpportunityScore;
use Illuminate\Database\Eloquent\Collection;

/**
 * Réécrit `opportunity_scores.level` depuis `score`, quand les bornes de `NiveauOpportunite` ont bougé : le niveau est
 * dérivé du score mais stocké, et tous les écrans lisent la colonne. Les scores restent justes : seul le niveau est
 * réécrit, tout de suite et sans recalculer les lignes ; `calculated_at`, l'empreinte et la recommandation ne sont pas
 * touchés, et la recommandation, dont la première phrase dit le niveau, suit au prochain `scores:calculer-reprise` qui
 * voit son empreinte changer. Ne touche plus `vendeur_potentiels`, que `scores:calculer-vendeurs` recopie à son tour.
 * Hors de la chaîne de nuit : une commande qu'on lance après avoir déplacé une borne.
 */
final class RecalculerNiveaux extends Tache
{
    private const TAILLE_LOT = 1000;

    private int $reclasses = 0;

    protected $signature = 'scores:recalculer-niveaux';

    protected $description = 'Réécrit le niveau stocké des scores reprise depuis leur score, après un changement de bornes';

    protected function executer(): void
    {
        $this->reclasses = 0;

        $this->parcourirParCle(OpportunityScore::query()->select('id'), self::TAILLE_LOT, function (Collection $lignes): void {
            /** @var Collection<int, OpportunityScore> $lignes */
            $this->reclasses += ScoresReprise::reclasserLesNiveaux($lignes->modelKeys());
            $this->traite($lignes->count());
        });

        $this->line("niveaux réécrits : {$this->reclasses}");
    }
}
