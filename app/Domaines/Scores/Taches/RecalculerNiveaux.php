<?php

namespace App\Domaines\Scores\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Models\OpportunityScore;
use App\Support\CacheKeys;
use App\Support\NiveauOpportunite;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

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
        // Eloquent n'exprime pas un `CASE` sur une colonne : la même règle que `NiveauOpportunite::fromScore()`, générée
        // depuis les mêmes bornes (test de parité). Le niveau comme le score ne sont jamais nuls.
        $niveau = NiveauOpportunite::sqlCase('score');

        $this->parcourirParCle(OpportunityScore::query()->select('id'), self::TAILLE_LOT, function (Collection $lignes) use ($niveau): void {
            $this->reclasses += OpportunityScore::query()
                ->whereKey($lignes->modelKeys())
                ->whereRaw("level <> ({$niveau})")
                ->update(['level' => DB::raw($niveau)]);
            $this->traite($lignes->count());
        });

        if ($this->reclasses > 0) {
            CacheKeys::changerGenerationScores();
            Cache::deleteMultiple(CacheKeys::ALL_SCORE_DEPENDENT);
        }

        $this->line("niveaux réécrits : {$this->reclasses}");
    }
}
