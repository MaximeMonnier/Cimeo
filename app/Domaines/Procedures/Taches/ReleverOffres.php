<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\AppelsExternes\Actify\LectureActifyIncomplete;
use App\Domaines\Commun\AppelsExternes\Actify\LireActify;
use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Ecriture\OffresReprise;
use App\Domaines\Procedures\Regles\OffreReprise;
use App\Models\OffreReprise as LigneOffre;
use Carbon\CarbonImmutable;
use Throwable;
use UnexpectedValueException;

/**
 * Relève les offres de reprise d'Actify (#585) : les plans de site datent chaque fiche ; une fiche
 * nouvelle, ou modifiée depuis sa dernière lecture, est relue, les plus récentes d'abord, jusqu'à la
 * limite du passage. Une fiche non relue garde sa date : le passage suivant la reprend.
 */
final class ReleverOffres extends Tache
{
    public const NOM = 'procedures:relever-offres';

    protected $signature = self::NOM.' {--limite=1500 : nombre de fiches lues au plus par passage}';

    protected $description = 'Relève les offres de reprise d\'Actify : chaque fiche nouvelle ou modifiée, les plus récentes d\'abord';

    public function __construct(private readonly Porte $porte)
    {
        parent::__construct();
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        try {
            $plan = LireActify::fiches($this->porte);
        } catch (EchecAppelExterne|LectureActifyIncomplete $erreur) {
            $this->echec($erreur);

            return;
        }

        $aLire = $this->aLire($plan);
        $this->line('fiches aux plans de site : '.count($plan).', nouvelles ou modifiées : '.count($aLire));

        $this->lireFiches(array_slice($aLire, 0, $limite, true));
    }

    /**
     * @param  array<string, CarbonImmutable>  $plan
     * @return array<string, CarbonImmutable> les fiches à lire, la plus récemment modifiée d'abord
     */
    private function aLire(array $plan): array
    {
        $lues = LigneOffre::query()->toBase()->pluck('modifiee_le', 'adresse')->all();

        $aLire = array_filter(
            $plan,
            fn (CarbonImmutable $modifiee, string $adresse): bool => ! isset($lues[$adresse])
                || $modifiee->greaterThan(CarbonImmutable::parse($lues[$adresse], 'UTC')),
            ARRAY_FILTER_USE_BOTH,
        );
        uasort($aLire, fn (CarbonImmutable $a, CarbonImmutable $b): int => $b <=> $a);

        return $aLire;
    }

    /**
     * @param  array<string, CarbonImmutable>  $fiches
     */
    private function lireFiches(array $fiches): void
    {
        $rattachees = 0;
        $retirees = 0;
        $pannesDeSuite = 0;

        foreach ($fiches as $adresse => $modifiee) {
            try {
                $html = LireActify::fiche($this->porte, $adresse);
                $methode = $html === null ? null : OffresReprise::ecrire(OffreReprise::lire($adresse, $html), $modifiee);
            } catch (UnexpectedValueException $erreur) {
                // Page qui n'est pas une fiche lisible : propre à cette fiche, pas une panne.
                $this->echec($erreur, ['adresse' => $adresse]);
                $pannesDeSuite = 0;

                continue;
            } catch (Throwable $erreur) {
                $this->echec($erreur, ['adresse' => $adresse]);
                $pannesDeSuite = $this->estUnePanne($erreur) ? $pannesDeSuite + 1 : 0;

                if ($pannesDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                    $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite : service en panne.');

                    break;
                }

                continue;
            }

            $pannesDeSuite = 0;

            // Fiche retirée depuis le plan de site : rien à écrire, ni échec.
            if ($html === null) {
                $retirees++;

                continue;
            }

            $this->traite();
            $rattachees += $methode === null ? 0 : 1;
        }

        $this->line("rattachées à une entreprise : {$rattachees}");
        $this->line("retirées depuis le plan de site : {$retirees}");
    }
}
