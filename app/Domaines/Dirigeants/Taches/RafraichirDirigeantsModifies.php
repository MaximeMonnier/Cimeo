<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\PerimetreSuivi;
use App\Domaines\Commun\Taches\ArretDeTache;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Dirigeants\Ecriture\RafraichissementRne;
use App\Domaines\Dirigeants\Regles\BilanDesFiches;
use App\Domaines\Dirigeants\Regles\EchecsRne;
use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Domaines\Procedures\Taches\LireAnnoncesBodacc;
use App\Models\BodaccScan;
use App\Models\RneEntreprise;
use App\Models\TacheAvancement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Relit au RNE les entreprises du périmètre suivi dont une annonce de modification du BODACC cite
 * la direction, jour d'annonce par jour d'annonce (ADR-015). Sans position, elle part de la veille
 * de son premier passage : l'état présent d'un SIREN se lit en une fiche, le passé est couvert par
 * `dirigeants:rafraichir-cibles` et par le stock (#535). Un jour n'est couvert que lorsque chacun
 * de ses SIREN a une issue définitive ; une panne ou la coupure du RNE le laisse ouvert. Elle suit
 * la lecture du BODACC : tant que celle-ci n'a couvert aucun jour, elle ne couvre rien et compte
 * un échec, pour que l'absence se voie (règle 5 de l'ADR-010).
 */
final class RafraichirDirigeantsModifies extends Tache
{
    private const FUSEAU = 'Europe/Paris';

    /** Mots qui disent, dans le texte d'une modification, que la direction a changé. */
    private const MOTS_DE_DIRECTION = ['dirigeant', 'gérant', 'président', 'administration', 'représentant'];

    private const TAILLE_LOT_SIREN = 1000;

    protected $signature = 'dirigeants:rafraichir-modifies {--limite=150 : nombre de fiches lues au plus par passage}';

    protected $description = 'Relit au RNE les entreprises dont une modification du BODACC cite la direction';

    private BilanDesFiches $fiches;

    public function __construct(private readonly RafraichissementRne $rafraichissement)
    {
        parent::__construct();
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $this->fiches = new BilanDesFiches;

        $veille = CarbonImmutable::now(self::FUSEAU)->subDay()->startOfDay();
        $dernierJourLu = $this->dernierJourBodaccLu();
        $restant = $limite;

        // Un jour que la lecture du BODACC n'a pas couvert reste ouvert : ses annonces ne sont pas toutes là.
        if ($dernierJourLu === null) {
            $this->echec('Lecture du BODACC jamais passée ('.LireAnnoncesBodacc::NOM.' sans position) : aucun jour couvert.');

            return;
        }

        foreach ($this->joursACouvrir($veille, $dernierJourLu->min($veille)) as $jour) {
            if (! $this->couvrirLeJour($jour, $restant)) {
                break;
            }
        }

        foreach ($this->fiches->lignes() as $ligne) {
            $this->line($ligne);
        }
    }

    private function dernierJourBodaccLu(): ?CarbonImmutable
    {
        $position = TacheAvancement::query()->where('tache', LireAnnoncesBodacc::NOM)->value('position');

        return $position === null ? null : CarbonImmutable::parse($position, self::FUSEAU);
    }

    /**
     * @param  int  $restant  fiches qu'il reste à lire dans ce passage, diminué à chaque fiche essayée
     * @return bool vrai : le jour est couvert, le suivant peut l'être ; faux : jour resté ouvert, le passage s'arrête
     */
    private function couvrirLeJour(CarbonImmutable $jour, int &$restant): bool
    {
        $sirens = $this->sirensDuJour($jour);
        $dejaLus = $this->dejaLus($sirens, $jour->addDay()->startOfDay());
        $pannesDeSuite = 0;
        $ouvert = false;

        foreach (array_diff($sirens, $dejaLus) as $siren) {
            if ($restant <= 0) {
                return false;
            }

            $restant--;

            try {
                $this->lire($siren);
                $pannesDeSuite = 0;
            } catch (SirenInvalide) {
                $this->fiches->sirenMalForme();
                $restant++;
            } catch (FicheMalFormee $erreur) {
                // Le RNE a répondu : refus propre à ce SIREN, compté, qui n'empêche pas de couvrir le jour.
                $this->echec(EchecsRne::ficheMalFormee($erreur), ['siren' => $siren]);
                $pannesDeSuite = 0;
            } catch (ArretDeTache $arret) {
                // Coupure du RNE : le passage s'arrête, le jour reste ouvert (position inchangée).
                throw $arret;
            } catch (Throwable $erreur) {
                $this->echec($erreur, ['siren' => $siren]);
                $panne = ! $erreur instanceof EchecAppelExterne || $erreur->estUnePanne();

                if ($panne) {
                    $ouvert = true;
                    $pannesDeSuite++;
                } else {
                    $pannesDeSuite = 0;
                }

                if ($pannesDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                    $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite : service en panne.');

                    return false;
                }
            }
        }

        if ($ouvert) {
            return false;
        }

        $this->jourCouvert($jour);

        return true;
    }

    private function lire(string $siren): void
    {
        $fiche = $this->rafraichissement->rafraichir($siren, Date::now());
        $this->fiches->lue($fiche);

        if ($fiche !== null) {
            $this->traite();
        }
    }

    /**
     * @return list<string> les SIREN du périmètre suivi dont une modification parue ce jour cite la direction
     */
    private function sirensDuJour(CarbonImmutable $jour): array
    {
        $sirens = BodaccScan::query()
            ->where('type_annonce', 'modification')
            ->where('date_publication', $jour->toDateString())
            ->whereNotNull('siren')
            // `bodacc_raw` est une colonne JSON collationnée en binaire : tout LIKE y est sensible à la
            // casse. Eloquent n'exprime pas LOWER() sur une colonne, d'où le SQL brut (CLAUDE.md, Pièges).
            ->where(function (Builder $modifications): void {
                foreach (self::MOTS_DE_DIRECTION as $mot) {
                    $modifications->orWhereRaw('LOWER(bodacc_raw) LIKE ?', ["%{$mot}%"]);
                }
            })
            ->distinct()
            ->orderBy('siren')
            ->pluck('siren')
            ->all();

        return PerimetreSuivi::parmi($sirens);
    }

    /**
     * Ceux des SIREN dont la fiche, écrite ou introuvable, date d'après la parution : ils ne se relisent pas.
     *
     * @param  list<string>  $sirens
     * @return list<string>
     */
    private function dejaLus(array $sirens, CarbonImmutable $apres): array
    {
        $depuis = $apres->utc()->toDateTimeString();
        $lus = [];

        foreach (array_chunk($sirens, self::TAILLE_LOT_SIREN) as $lot) {
            $lus = [...$lus, ...RneEntreprise::query()
                ->whereIn('siren', $lot)
                ->where(fn (Builder $fiches): Builder => $fiches->where('rne_maj_le', '>=', $depuis)->orWhere('rne_introuvable_le', '>=', $depuis))
                ->pluck('siren')
                ->all()];
        }

        return $lus;
    }
}
