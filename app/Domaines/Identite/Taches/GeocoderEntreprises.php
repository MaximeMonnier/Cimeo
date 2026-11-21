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
 * Place sur la carte, par la BAN, les entreprises qui ont une adresse et pas de point, ou dont
 * l'adresse a pu changer depuis leur dernier géocodage (ADR-013). Une adresse déjà essayée, en
 * succès comme en échec, n'est pas renvoyée : seul un changement d'adresse la fait réessayer.
 */
final class GeocoderEntreprises extends Tache
{
    protected $signature = 'identite:geocoder-entreprises {--limite=30000 : nombre d\'entreprises lues au plus par passage}';

    protected $description = 'Géocode par la BAN les entreprises sans point, sans rejouer les échecs';

    private readonly BanConnecteur $connecteur;

    public function __construct(private readonly Porte $porte)
    {
        parent::__construct();

        $this->connecteur = new BanConnecteur;
    }

    public function chaine(): ?string
    {
        return 'identite';
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $this->parcourirParCleBorne($this->aGeocoder(), $limite, $this->geocoder(...));
    }

    /**
     * @return bool faux : adresse déjà essayée, rien à faire
     */
    private function geocoder(Company $entreprise): bool
    {
        $empreinte = Geocodage::empreinte($entreprise);

        if ($empreinte === $entreprise->geocodage_adresse) {
            return false;
        }

        if ($entreprise->latitude !== null && $entreprise->geocodage_adresse === null) {
            Geocodage::garderLePoint($entreprise, $empreinte);

            return true;
        }

        $reponse = $this->porte->envoyer(
            Geocoder::SERVICE,
            $this->connecteur,
            new Geocoder((string) $entreprise->address, $entreprise->code_commune, $entreprise->postal_code),
            [Geocoder::CHAMP_ATTENDU],
            Geocoder::STATUTS_INTROUVABLE,
        );

        Geocodage::ecrire($entreprise, $empreinte, $reponse, Date::now());

        return true;
    }

    /**
     * Lignes entières : `Provenance::ecrire()` lit les colonnes de complément dans les attributs.
     * Une date absente compte comme plus ancienne que toute identité.
     *
     * @return Builder<Company>
     */
    private function aGeocoder(): Builder
    {
        return Company::query()
            ->whereNotNull('address')
            ->where('address', '<>', '')
            ->where(fn (Builder $code): Builder => $code
                ->where(fn (Builder $commune): Builder => $commune->whereNotNull('code_commune')->where('code_commune', '<>', ''))
                ->orWhere(fn (Builder $postal): Builder => $postal->whereNotNull('postal_code')->where('postal_code', '<>', '')))
            ->where(fn (Builder $aFaire): Builder => $aFaire
                ->whereNull('latitude')
                ->orWhereNull('geocodage_adresse')
                ->orWhere(fn (Builder $identiteRecente): Builder => $identiteRecente
                    ->whereNotNull('identite_maj_le')
                    ->where(fn (Builder $succes): Builder => $succes
                        ->whereNull('geocodage_maj_le')
                        ->orWhereColumn('identite_maj_le', '>', 'geocodage_maj_le'))
                    ->where(fn (Builder $echec): Builder => $echec
                        ->whereNull('geocodage_echec_le')
                        ->orWhereColumn('identite_maj_le', '>', 'geocodage_echec_le'))));
    }
}
