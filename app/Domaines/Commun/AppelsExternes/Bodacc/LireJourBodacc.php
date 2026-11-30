<?php

namespace App\Domaines\Commun\AppelsExternes\Bodacc;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;

/**
 * Lit toutes les annonces d'un jour de parution et d'une famille du BODACC, par la porte (ADR-011) :
 * pages de 100, et relecture par département quand le jour dépasse le plafond de 10000 résultats
 * de l'API. Écrite une fois pour les procédures (ADR-012) et pour les dépôts des comptes (ADR-015).
 */
final class LireJourBodacc
{
    private const ANNONCES_PAR_PAGE = 100;

    private const PLAFOND_API = 10000;

    private function __construct(
        private readonly Porte $porte,
        private readonly BodaccConnecteur $connecteur,
    ) {}

    /**
     * @return list<array<string, mixed>> les champs de chaque annonce, une fois chacune
     *
     * @throws EchecAppelExterne
     * @throws LectureBodaccIncomplete
     */
    public static function annonces(Porte $porte, string $jour, string $famille): array
    {
        return (new self($porte, new BodaccConnecteur))->lireFamille($jour, $famille);
    }

    /**
     * @return list<array<string, mixed>>
     *
     * @throws EchecAppelExterne
     * @throws LectureBodaccIncomplete
     */
    private function lireFamille(string $jour, string $famille): array
    {
        $premierePage = $this->page($jour, $famille);
        $total = $premierePage['nhits'];

        $annonces = $total <= self::PLAFOND_API
            ? $this->lirePages($jour, $famille, null, $premierePage)
            : $this->lireParDepartement($jour, $famille);

        if (count($annonces) !== $total) {
            throw new LectureBodaccIncomplete("jour {$jour} famille {$famille} : ".count($annonces)." annonces distinctes lues pour {$total}");
        }

        return array_values($annonces);
    }

    /**
     * @return array<string, array<string, mixed>> par identifiant d'enregistrement
     *
     * @throws EchecAppelExterne
     * @throws LectureBodaccIncomplete
     */
    private function lireParDepartement(string $jour, string $famille): array
    {
        $corps = $this->envoyer(new LireAnnoncesDuJour($jour, $famille, lignes: 0, facetteDepartement: true));
        $annonces = [];

        foreach ($this->departements($corps) as $departement) {
            $premierePage = $this->page($jour, $famille, $departement);

            if ($premierePage['nhits'] > self::PLAFOND_API) {
                throw new LectureBodaccIncomplete("jour {$jour} famille {$famille} département {$departement} au-dessus de 10000");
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
}
