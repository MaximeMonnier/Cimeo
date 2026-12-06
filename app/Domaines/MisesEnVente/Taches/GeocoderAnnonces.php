<?php

namespace App\Domaines\MisesEnVente\Taches;

use App\Domaines\Commun\AppelsExternes\Ban\BanConnecteur;
use App\Domaines\Commun\AppelsExternes\Ban\GeocoderCommune;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Regles\NouvelEssai;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\MisesEnVente\Ecriture\Annonces;
use App\Domaines\MisesEnVente\Regles\PointDeLAnnonce;
use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Place sur la carte les annonces actives qui nomment leur commune (ADR-017, R72) : jamais essayées
 * d'abord, puis celles dont l'essai date de plus de `NouvelEssai::JOURS` jours, ce qui revoit une
 * fois les points de l'ancien code. Le point retenu est celui d'une commune du département de
 * l'annonce ; aucun candidat dans ce département, ou annonce sans département : le point est vide.
 * Un refus propre à l'annonce est compté et daté ; une panne de la BAN arrête le passage.
 */
final class GeocoderAnnonces extends Tache
{
    public const NOM = 'annonces:geocoder';

    protected $signature = self::NOM.' {--limite=300 : nombre d\'annonces essayées au plus par passage}';

    protected $description = 'Place sur la carte les annonces actives qui nomment leur commune';

    public function __construct(
        private readonly Porte $porte,
        private readonly Annonces $annonces,
    ) {
        parent::__construct();
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $comptes = ['places' => 0, 'rejetees' => 0, 'refusees' => 0];
        $echecsDeSuite = 0;

        foreach ($this->aGeocoder($limite) as $annonce) {
            try {
                $point = $this->point($annonce);
            } catch (EchecAppelExterne $erreur) {
                $this->echec($erreur, ['annonce' => $annonce->id]);

                if ($erreur->estUnePanne()) {
                    $this->warn('Arrêt : BAN en panne.');

                    break;
                }

                // Refus propre à l'annonce : l'essai daté la renvoie en fin de file, sans point.
                $this->annonces->ecrirePoint($annonce, null);
                $comptes['refusees']++;

                continue;
            } catch (Throwable $erreur) {
                $this->echec($erreur, ['annonce' => $annonce->id]);

                if (++$echecsDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                    $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite.');

                    break;
                }

                continue;
            }

            $echecsDeSuite = 0;
            $this->annonces->ecrirePoint($annonce, $point);
            $comptes[$point === null ? 'rejetees' : 'places']++;
            $this->traite();
        }

        $this->line("annonces placées dans leur département : {$comptes['places']}");
        $this->line("annonces sans point dans leur département, point vide : {$comptes['rejetees']}");
        $this->line("annonces refusées par la BAN, essai daté : {$comptes['refusees']}");
    }

    /**
     * @return array{latitude: float, longitude: float}|null
     *
     * @throws EchecAppelExterne
     */
    private function point(Listing $annonce): ?array
    {
        $commune = (string) $annonce->commune;

        if ($annonce->departement === null || ! GeocoderCommune::accepte($commune)) {
            return null;
        }

        $reponse = $this->porte->envoyer(GeocoderCommune::SERVICE, new BanConnecteur, new GeocoderCommune($commune), [GeocoderCommune::CHAMP_ATTENDU]);

        return PointDeLAnnonce::choisir($reponse->corps[GeocoderCommune::CHAMP_ATTENDU] ?? [], $annonce->departement);
    }

    /**
     * Jamais essayées, puis essayées il y a plus de `NouvelEssai::JOURS` jours, les plus anciennes
     * d'abord, `id` en départage ; deux lectures, pour la même raison que le contrôle (#323).
     *
     * @return Collection<int, Listing>
     */
    private function aGeocoder(int $limite): Collection
    {
        $jamais = $this->aPlacer()->whereNull('geocoded_at')->orderBy('id')->limit($limite)->get();
        $reste = $limite - $jamais->count();

        return $reste === 0
            ? $jamais
            : $jamais->concat($this->aPlacer()
                ->where('geocoded_at', '<', NouvelEssai::depuis(Date::now('UTC')))
                ->orderBy('geocoded_at')
                ->orderBy('id')
                ->limit($reste)
                ->get());
    }

    /**
     * @return Builder<Listing>
     */
    private function aPlacer(): Builder
    {
        return Listing::query()
            ->select(['id', 'commune', 'departement'])
            ->where('is_active', true)
            ->whereNotNull('commune')
            ->where('commune', '!=', '');
    }
}
