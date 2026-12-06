<?php

namespace App\Domaines\MisesEnVente\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Flux\FluxIllisible;
use App\Domaines\Commun\AppelsExternes\Flux\LireFlux;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\MisesEnVente\Ecriture\Annonces;
use App\Domaines\MisesEnVente\Regles\AnnonceTransentreprise;
use App\Domaines\MisesEnVente\Regles\SourcesAnnonces;
use Carbon\CarbonImmutable;

/**
 * Relève les annonces des sources retenues par l'étude #628 (ADR-017) : le flux de chaque source se
 * lit par la porte, ses offres s'écrivent dans `listings`. Une source en échec est comptée, les autres
 * se lisent, et la tâche sort en erreur (règle 5 de l'ADR-010). Aucun SIREN n'est cherché : les
 * offres relevées sont anonymes (R69).
 */
final class ReleverAnnonces extends Tache
{
    public const NOM = 'annonces:relever';

    protected $signature = self::NOM;

    protected $description = 'Relève les annonces d\'entreprises à vendre des sources retenues (Transentreprise)';

    public function __construct(
        private readonly Porte $porte,
        private readonly Annonces $annonces,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $total = ['ajoutees' => 0, 'mises_a_jour' => 0, 'illisibles' => 0];
        $releveLe = CarbonImmutable::now('UTC');

        foreach (SourcesAnnonces::SOURCES as $source => $flux) {
            $illisibles = 0;

            try {
                $entrees = LireFlux::entrees($this->porte, $flux, $illisibles);
            } catch (EchecAppelExterne|FluxIllisible $erreur) {
                $this->echec($erreur, ['source' => $source]);

                continue;
            }

            $offres = [];

            foreach ($entrees as $entree) {
                $offre = AnnonceTransentreprise::deLEntree($entree, $releveLe);

                if ($offre === null) {
                    $illisibles++;

                    continue;
                }

                $offres[] = $offre;
            }

            $compte = $this->annonces->ecrireReleve($source, $offres, $releveLe);
            $total['ajoutees'] += $compte['ajoutees'];
            $total['mises_a_jour'] += $compte['mises_a_jour'];
            $total['illisibles'] += $illisibles;
            $this->traite($compte['ajoutees'] + $compte['mises_a_jour']);
        }

        $this->line("annonces ajoutées : {$total['ajoutees']}");
        $this->line("annonces déjà connues, mises à jour : {$total['mises_a_jour']}");
        $this->line("entrées sans titre ou sans lien, écartées : {$total['illisibles']}");
    }
}
