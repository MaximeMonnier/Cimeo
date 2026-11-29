<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\AppelsExternes\Bodacc\LectureBodaccIncomplete;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireJourBodacc;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\DepotsComptes;
use App\Domaines\Comptes\Regles\DepotComptes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Lit les dépôts des comptes du BODACC (famille `dpc`) jour par jour (ADR-015). Toutes les
 * annonces s'écrivent, sans filtre de périmètre : le retard de dépôt d'une entreprise se juge sur
 * ses dépôts, quelle que soit la date de son entrée dans le périmètre suivi.
 */
final class LireDepotsBodacc extends Tache
{
    public const PREMIER_JOUR = '2022-01-01';

    private const JOURS_PAR_PASSAGE = 365;

    private const FUSEAU = 'Europe/Paris';

    protected $signature = 'comptes:lire-depots-bodacc';

    protected $description = 'Lit les dépôts des comptes du BODACC, du lendemain du dernier jour couvert à la veille';

    private int $sansSiren = 0;

    private int $sirenMalForme = 0;

    private int $sansNumero = 0;

    public function __construct(private readonly Porte $porte)
    {
        parent::__construct();
    }

    /**
     * Chaîne non planifiée jusqu'à la bascule (#534), sans dépendance hors d'elle.
     */
    public function chaine(): ?string
    {
        return 'dirigeants-comptes';
    }

    protected function executer(): void
    {
        $this->sansSiren = 0;
        $this->sirenMalForme = 0;
        $this->sansNumero = 0;

        $jours = array_slice($this->joursACouvrir(
            CarbonImmutable::parse(self::PREMIER_JOUR, self::FUSEAU),
            CarbonImmutable::now(self::FUSEAU)->subDay()->startOfDay(),
        ), 0, self::JOURS_PAR_PASSAGE);

        foreach ($jours as $jour) {
            try {
                $annonces = LireJourBodacc::annonces($this->porte, $jour->toDateString(), DepotComptes::FAMILLE);
            } catch (EchecAppelExterne|LectureBodaccIncomplete $erreur) {
                $this->echec($erreur, ['jour' => $jour->toDateString(), 'famille' => DepotComptes::FAMILLE]);

                break;
            }

            $this->traite(DepotsComptes::ecrire($this->depots($annonces)));
            $this->jourCouvert($jour);
        }

        $this->line("annonces sans SIREN : {$this->sansSiren}");
        $this->line("annonces au SIREN mal formé : {$this->sirenMalForme}");
        $this->line("annonces sans numéro lisible : {$this->sansNumero}");
    }

    /**
     * Une annonce sans SIREN, au SIREN mal formé ou sans numéro lisible se compte à part et ne
     * s'écrit pas : une faute de saisie du BODACC ferait échouer la tâche à chaque passage (ADR-012,
     * § Lecture).
     *
     * @param  list<array<string, mixed>>  $annonces
     * @return list<DepotComptes>
     */
    private function depots(array $annonces): array
    {
        $depots = [];

        foreach ($annonces as $champs) {
            $siren = DepotComptes::siren($champs);

            if ($siren === null) {
                $this->sansSiren++;

                continue;
            }

            try {
                $siren = Rattachement::valider($siren);
            } catch (SirenInvalide $erreur) {
                $this->sirenMalForme++;
                Log::warning("Tâche {$this->getName()} : annonce au SIREN mal formé, non écrite", ['annonce' => $champs['id'] ?? null, 'siren' => $erreur->siren]);

                continue;
            }

            $depot = DepotComptes::depuis($champs, $siren);

            if ($depot === null) {
                $this->sansNumero++;
                Log::warning("Tâche {$this->getName()} : annonce sans numéro lisible, non écrite", ['siren' => $siren]);

                continue;
            }

            $depots[] = $depot;
        }

        return $depots;
    }
}
