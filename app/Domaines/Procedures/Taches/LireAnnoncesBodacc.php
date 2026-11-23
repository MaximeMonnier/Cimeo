<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\AppelsExternes\Bodacc\BodaccConnecteur;
use App\Domaines\Commun\AppelsExternes\Bodacc\LireAnnoncesDuJour;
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

    private const ANNONCES_PAR_PAGE = 100;

    private const PLAFOND_API = 10000;

    protected $signature = 'procedures:lire-annonces-bodacc';

    protected $description = 'Lit les procédures, modifications, radiations et ventes du BODACC, du lendemain du dernier jour couvert à la veille';

    private BodaccConnecteur $connecteur;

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
        $this->connecteur = new BodaccConnecteur;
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
            $premierePage = $this->page($jour, $famille);
            $total = $premierePage['nhits'];

            $annonces = $total <= self::PLAFOND_API
                ? $this->lirePages($jour, $famille, null, $premierePage)
                : $this->lireParDepartement($jour, $famille);
        } catch (EchecAppelExterne $erreur) {
            $this->echec($erreur, ['jour' => $jour, 'famille' => $famille]);

            return null;
        }

        if ($annonces === null) {
            return null;
        }

        if (count($annonces) !== $total) {
            $this->echec("jour {$jour} famille {$famille} : ".count($annonces)." annonces distinctes lues pour {$total}");

            return null;
        }

        return array_values($annonces);
    }

    /**
     * @return array<string, array<string, mixed>>|null par identifiant d'enregistrement ; null : échec, déjà compté
     *
     * @throws EchecAppelExterne
     */
    private function lireParDepartement(string $jour, string $famille): ?array
    {
        $corps = $this->envoyer(new LireAnnoncesDuJour($jour, $famille, lignes: 0, facetteDepartement: true));
        $annonces = [];

        foreach ($this->departements($corps) as $departement) {
            $premierePage = $this->page($jour, $famille, $departement);

            if ($premierePage['nhits'] > self::PLAFOND_API) {
                $this->echec("jour {$jour} famille {$famille} département {$departement} au-dessus de 10000");

                return null;
            }

            $annonces += $this->lirePages($jour, $famille, $departement, $premierePage);
        }

        return $annonces;
    }

    /**
     * @param  array<array-key, mixed>  $premierePage
     * @return array<string, array<string, mixed>> par identifiant d'enregistrement
     *
     * @throws EchecAppelExterne
     */
    private function lirePages(string $jour, string $famille, ?string $departement, array $premierePage): array
    {
        $annonces = $this->annoncesDe($premierePage['records']);

        for ($debut = self::ANNONCES_PAR_PAGE; $debut < $premierePage['nhits']; $debut += self::ANNONCES_PAR_PAGE) {
            $annonces += $this->annoncesDe($this->page($jour, $famille, $departement, $debut)['records']);
        }

        return $annonces;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws EchecAppelExterne
     */
    private function page(string $jour, string $famille, ?string $departement = null, int $debut = 0): array
    {
        return $this->envoyer(new LireAnnoncesDuJour($jour, $famille, $departement, self::ANNONCES_PAR_PAGE, $debut));
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws EchecAppelExterne
     */
    private function envoyer(LireAnnoncesDuJour $requete): array
    {
        // Aucun statut introuvable : un jour demandé doit répondre, un 404 est un refus.
        return $this->porte->envoyer('bodacc', $this->connecteur, $requete, ['nhits', 'records'], [])->corps;
    }

    /**
     * @param  array<array-key, mixed>  $corps
     * @return list<string>
     */
    private function departements(array $corps): array
    {
        foreach ($corps['facet_groups'] ?? [] as $groupe) {
            if (($groupe['name'] ?? null) === 'numerodepartement') {
                return array_map(strval(...), array_column($groupe['facets'] ?? [], 'name'));
            }
        }

        return [];
    }

    /**
     * Un enregistrement sans identifiant ou sans champs n'est pas retenu : la lecture sera incomplète.
     *
     * @param  list<mixed>  $enregistrements
     * @return array<string, array<string, mixed>>
     */
    private function annoncesDe(array $enregistrements): array
    {
        $annonces = [];

        foreach ($enregistrements as $enregistrement) {
            if (is_string($enregistrement['recordid'] ?? null) && is_array($enregistrement['fields'] ?? null)) {
                $annonces[$enregistrement['recordid']] = $enregistrement['fields'];
            }
        }

        return $annonces;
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
                // la chaîne de nuit sauterait les tâches suivantes (ADR-012, § Lecture).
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
