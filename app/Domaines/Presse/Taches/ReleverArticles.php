<?php

namespace App\Domaines\Presse\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Flux\FluxIllisible;
use App\Domaines\Commun\AppelsExternes\Flux\LireFlux;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Presse\Ecriture\Articles;
use App\Domaines\Presse\Regles\FluxDePresse;
use Carbon\CarbonImmutable;

/**
 * Relève les flux de presse (ADR-017) : chaque flux se lit par la porte, ses articles s'écrivent dans
 * `ma_news` sans analyse. Un flux en échec est compté, les autres se lisent, et la tâche sort en
 * erreur (règle 5 de l'ADR-010). Un titre déjà en base n'entre pas ; un article ancien entre, avec la
 * date de sa publication (R76).
 */
final class ReleverArticles extends Tache
{
    public const NOM = 'presse:relever';

    protected $signature = self::NOM;

    protected $description = 'Relève les flux de presse économique et écrit les articles nouveaux, sans les analyser';

    public function __construct(
        private readonly Porte $porte,
        private readonly Articles $articles,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $this->articles->nouvellePasse();

        $total = ['ajoutes' => 0, 'mis_a_jour' => 0, 'doublons' => 0, 'illisibles' => 0, 'anciens' => 0];
        $collecteLe = CarbonImmutable::now('UTC');

        foreach (FluxDePresse::FLUX as $source => $adresse) {
            $illisibles = 0;

            try {
                $entrees = LireFlux::entrees($this->porte, $adresse, $illisibles);
            } catch (EchecAppelExterne|FluxIllisible $erreur) {
                $this->echec($erreur, ['flux' => $source]);

                continue;
            }

            $compte = $this->articles->ecrireFlux($source, $entrees, $collecteLe);
            $compte['illisibles'] += $illisibles;

            foreach ($compte as $nom => $nombre) {
                $total[$nom] += $nombre;
            }

            $this->traite($compte['ajoutes'] + $compte['mis_a_jour']);
        }

        $this->line("articles ajoutés : {$total['ajoutes']}");
        $this->line("articles déjà connus, mis à jour : {$total['mis_a_jour']}");
        $this->line("titres déjà en base, écartés : {$total['doublons']}");
        $this->line("entrées sans titre ou sans lien, écartées : {$total['illisibles']}");
        $this->line("articles entrés plus d'un an après leur publication : {$total['anciens']}");
    }
}
