<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\AppelsExternes\Ban\BanConnecteur;
use App\Domaines\Commun\AppelsExternes\Ban\Geocoder;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\Geocodage;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Place sur la carte, par la BAN, les entreprises dont l'adresse n'a jamais été essayée : sans
 * point, avec un point de l'ancien code, ou dont l'écriture d'identité a changé l'adresse
 * (ADR-013). Une adresse déjà essayée, en succès comme en échec, n'est pas relue : seul un
 * changement d'adresse, qui vide son empreinte, la fait réessayer. Un échec laisse le point.
 */
final class GeocoderEntreprises extends Tache
{
    protected $signature = 'identite:geocoder-entreprises {--limite=30000 : nombre d\'entreprises essayées au plus par passage}';

    protected $description = 'Géocode par la BAN les entreprises sans point, sans rejouer les échecs';

    private readonly BanConnecteur $connecteur;

    public function __construct(private readonly Porte $porte)
    {
        parent::__construct();

        $this->connecteur = new BanConnecteur;
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la requalification des procédures (ADR-013, chaîne) : un échec du BODACC qui n'a lu
     * aucune annonce saute l'identité cette nuit-là ; aucune dépendance entre les tâches de l'identité.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $this->parcourirParCleBorne(
            $this->aGeocoder(),
            $limite,
            $this->geocoder(...),
            fn (Company $entreprise): array => ['siren' => $entreprise->siren],
        );
    }

    /**
     * @return true l'entreprise est essayée, qu'elle reçoive un point ou un échec daté
     */
    private function geocoder(Company $entreprise): bool
    {
        $empreinte = Geocodage::empreinte($entreprise);
        $adresse = (string) $entreprise->address;

        if (! Geocoder::accepte($adresse, $entreprise->code_commune, $entreprise->postal_code)) {
            Geocodage::echec($entreprise, $empreinte, Date::now());

            return true;
        }

        // Aucun statut introuvable : un refus de la BAN, 400 compris, est un échec compté.
        $reponse = $this->porte->envoyer(
            Geocoder::SERVICE,
            $this->connecteur,
            new Geocoder($adresse, $entreprise->code_commune, $entreprise->postal_code),
            [Geocoder::CHAMP_ATTENDU],
            [],
        );

        Geocodage::ecrire($entreprise, $empreinte, $reponse, Date::now());

        return true;
    }

    /**
     * Lignes entières : `Provenance::ecrire()` lit les colonnes de complément dans les attributs.
     * L'index de `geocodage_adresse` sert la sélection, la clé primaire qu'il porte le parcours.
     *
     * @return Builder<Company>
     */
    private function aGeocoder(): Builder
    {
        return Company::query()
            ->whereNull('geocodage_adresse')
            ->whereNotNull('address')
            ->where('address', '<>', '')
            ->where(fn (Builder $code): Builder => $code
                ->where(fn (Builder $commune): Builder => $commune->whereNotNull('code_commune')->where('code_commune', '<>', ''))
                ->orWhere(fn (Builder $postal): Builder => $postal->whereNotNull('postal_code')->where('postal_code', '<>', '')));
    }
}
