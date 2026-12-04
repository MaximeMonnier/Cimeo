<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\AppelsExternes\Bodacc\LectureBodaccIncomplete;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireJourBodacc;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Ecriture\AnnoncesProcedures;
use App\Domaines\Procedures\Ecriture\AnnoncesRegistre;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Lit le BODACC jour par jour : les procédures collectives vont chez leur entreprise, les autres
 * annonces au registre (ADR-012). Un jour n'est couvert que lu pour toutes ses familles.
 */
final class LireAnnoncesBodacc extends Tache
{
    private const FAMILLE_PROCEDURES = 'collective';

    private const FAMILLES = [self::FAMILLE_PROCEDURES, 'modification', 'radiation', 'vente'];

    public const PREMIER_JOUR = '2022-01-01';

    private const JOURS_PAR_PASSAGE = 365;

    private const FUSEAU = 'Europe/Paris';

    /** Nom de la commande, lu aussi par les tâches qui attendent sa position ou son passage. */
    public const NOM = 'procedures:lire-annonces-bodacc';

    protected $signature = self::NOM;

    protected $description = 'Lit les procédures, modifications, radiations et ventes du BODACC, du lendemain du dernier jour couvert à la veille';

    private int $sansSiren = 0;

    private int $sirenMalForme = 0;

    public function __construct(private readonly Porte $porte)
    {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    protected function executer(): void
    {
        $this->sansSiren = 0;
        $this->sirenMalForme = 0;

        $this->couvrirLesJours();

        $this->line("annonces sans SIREN : {$this->sansSiren}");
        $this->line("annonces au SIREN mal formé : {$this->sirenMalForme}");
    }

    private function couvrirLesJours(): void
    {
        $jours = array_slice($this->joursACouvrir(
            CarbonImmutable::parse(self::PREMIER_JOUR, self::FUSEAU),
            CarbonImmutable::now(self::FUSEAU)->subDay()->startOfDay(),
        ), 0, self::JOURS_PAR_PASSAGE);

        foreach ($jours as $jour) {
            foreach (self::FAMILLES as $famille) {
                $annonces = $this->lireFamille($jour->toDateString(), $famille);

                if ($annonces === null) {
                    return;
                }

                $this->ecrireAnnonces($annonces, $famille);
            }

            $this->jourCouvert($jour);
        }
    }

    /**
     * @return list<array<string, mixed>>|null les champs de chaque annonce ; null : échec, déjà compté
     */
    private function lireFamille(string $jour, string $famille): ?array
    {
        try {
            return LireJourBodacc::annonces($this->porte, $jour, $famille);
        } catch (EchecAppelExterne|LectureBodaccIncomplete $erreur) {
            $this->echec($erreur, ['jour' => $jour, 'famille' => $famille]);

            return null;
        }
    }

    /**
     * @param  list<array<string, mixed>>  $annonces
     */
    private function ecrireAnnonces(array $annonces, string $famille): void
    {
        foreach ($annonces as $champs) {
            try {
                $resultat = $famille === self::FAMILLE_PROCEDURES ? AnnoncesProcedures::ecrire($champs) : AnnoncesRegistre::ecrire($champs);
            } catch (SirenInvalide $erreur) {
                // Faute de saisie du BODACC : un échec ferait échouer la tâche à chaque passage, et
                // sauterait les tâches suivantes un jour sans autre annonce écrite (ADR-012, § Lecture).
                $this->sirenMalForme++;
                Log::warning("Tâche {$this->getName()} : annonce au SIREN mal formé, non écrite", ['annonce' => $champs['id'] ?? null, 'siren' => $erreur->siren]);

                continue;
            }

            if ($resultat === AnnoncesProcedures::SANS_SIREN) {
                $this->sansSiren++;

                continue;
            }

            $this->traite();
        }
    }
}
