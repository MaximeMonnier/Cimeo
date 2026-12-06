<?php

namespace App\Domaines\MisesEnVente\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\AppelsExternes\Transentreprise\LireOffreTransentreprise;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\MisesEnVente\Ecriture\Annonces;
use App\Domaines\MisesEnVente\Regles\SourcesAnnonces;
use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Throwable;

/**
 * Contrôle les annonces actives, les moins récemment contrôlées d'abord, jamais contrôlées en tête,
 * `id` en départage (R71, #519, ADR-017). Une annonce d'une source qui n'est plus relevée (JAL,
 * Greffe) passe inactive sans appel. Une autre se relit sur son site : retirée, elle passe inactive ;
 * dans tous les cas ses champs se réécrivent selon les règles actuelles, ce qui reprend les annonces
 * de l'ancien code (#631). Un refus propre à l'annonce (refus du site, adresse hors du site) est compté et daté, pour ne pas bloquer la
 * rotation ; une panne du site arrête le passage, les annonces non contrôlées restent en tête.
 */
final class ControlerAnnonces extends Tache
{
    public const NOM = 'annonces:controler';

    protected $signature = self::NOM.' {--limite=500 : nombre d\'annonces contrôlées au plus par passage}';

    protected $description = 'Contrôle les annonces actives, les moins récemment contrôlées d\'abord';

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

        $comptes = ['en_ligne' => 0, 'retirees' => 0, 'sources_arretees' => 0, 'refusees' => 0];
        $echecsDeSuite = 0;

        foreach ($this->aControler($limite) as $annonce) {
            if (! SourcesAnnonces::estRelevee($annonce->source)) {
                $this->annonces->ecrireControle($annonce, null);
                $comptes['sources_arretees']++;
                $this->traite();

                continue;
            }

            try {
                $enLigne = LireOffreTransentreprise::enLigne($this->porte, (string) $annonce->url);
            } catch (EchecAppelExterne|InvalidArgumentException $erreur) {
                $this->echec($erreur, ['annonce' => $annonce->id]);

                if ($erreur instanceof EchecAppelExterne && $erreur->estUnePanne()) {
                    $this->warn('Arrêt : site en panne.');

                    break;
                }

                $this->annonces->daterControle($annonce);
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
            $this->annonces->ecrireControle($annonce, $enLigne);
            $comptes[$enLigne ? 'en_ligne' : 'retirees']++;
            $this->traite();
        }

        $this->line("annonces en ligne : {$comptes['en_ligne']}");
        $this->line("annonces retirées du site, passées inactives : {$comptes['retirees']}");
        $this->line("annonces de sources arrêtées, passées inactives : {$comptes['sources_arretees']}");
        $this->line("annonces refusées par le site, datées : {$comptes['refusees']}");
    }

    /**
     * Les annonces actives jamais contrôlées, puis les moins récemment contrôlées, `id` en départage.
     * Deux lectures plutôt qu'un tri sur une colonne vide : MySQL range `NULL` en tête d'un tri
     * croissant, PostgreSQL en fin (#323).
     *
     * @return Collection<int, Listing>
     */
    private function aControler(int $limite): Collection
    {
        $jamais = $this->actives()->whereNull('controle_le')->orderBy('id')->limit($limite)->get();
        $reste = $limite - $jamais->count();

        return $reste === 0
            ? $jamais
            : $jamais->concat($this->actives()->whereNotNull('controle_le')->orderBy('controle_le')->orderBy('id')->limit($reste)->get());
    }

    /**
     * @return Builder<Listing>
     */
    private function actives(): Builder
    {
        return Listing::query()->select(['id', 'source', 'url', 'departement'])->where('is_active', true);
    }
}
