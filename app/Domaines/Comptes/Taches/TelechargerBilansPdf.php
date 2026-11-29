<?php

namespace App\Domaines\Comptes\Taches;

use App\Domaines\Commun\AppelsExternes\Rne\ClientRne;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Comptes\Ecriture\ComptesPdf;
use App\Domaines\Comptes\Regles\BilanCible;
use App\Models\Company;
use Illuminate\Support\Facades\Date;

/**
 * Garde sur le disque `entreprises` le dernier bilan clos dans les 36 mois de chaque cible
 * (ADR-014, ADR-015), par clé de `companies`, une liste de documents et au plus un téléchargement
 * par cible. Un bilan que l'INPI marque désormais `deleted` sort de la copie. Une coupure du RNE
 * arrête le passage, qui reprend à la même cible. Aucune chaîne : ses appels au RNE se planifient
 * seuls, chaque heure (#534).
 */
final class TelechargerBilansPdf extends Tache
{
    protected $signature = 'comptes:telecharger-bilans-pdf {--limite=80 : nombre de cibles lues au plus par passage}';

    protected $description = 'Télécharge au RNE le dernier bilan en PDF de chaque cible';

    private int $sirenMalForme = 0;

    private int $introuvables = 0;

    private int $sansBilan = 0;

    private int $telecharges = 0;

    private int $retires = 0;

    public function __construct(private readonly ClientRne $rne)
    {
        parent::__construct();
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $this->sirenMalForme = 0;
        $this->introuvables = 0;
        $this->sansBilan = 0;
        $this->telecharges = 0;
        $this->retires = 0;

        $this->parcourirParCleBorne(
            Company::query()->select(['id', 'siren'])->where('is_target', true)->where('siren', '<>', ''),
            $limite,
            $this->traiterCible(...),
            static fn (Company $entreprise): array => ['siren' => $entreprise->siren],
        );

        $this->line("SIREN mal formés : {$this->sirenMalForme}");
        $this->line("SIREN introuvables au RNE : {$this->introuvables}");
        $this->line("cibles sans bilan dans les 36 mois : {$this->sansBilan}");
        $this->line("bilans téléchargés : {$this->telecharges}");
        $this->line("bilans sortis de la copie : {$this->retires}");
    }

    /**
     * @return bool faux : cible passée sans appel, hors de la limite
     */
    private function traiterCible(Company $entreprise): bool
    {
        try {
            $siren = Rattachement::valider($entreprise->siren);
        } catch (SirenInvalide) {
            $this->sirenMalForme++;

            return false;
        }

        $documents = $this->rne->documents($siren);

        if ($documents === null) {
            $this->introuvables++;

            return true;
        }

        $this->retires += ComptesPdf::retirerLesSupprimes($siren, BilanCible::supprimes($documents));
        $bilan = BilanCible::retenir($documents, Date::now());

        if ($bilan === null) {
            $this->sansBilan++;

            return true;
        }

        if (! ComptesPdf::dejaGarde($bilan->bilanId)) {
            $this->rne->telecharger($bilan->bilanId, ComptesPdf::cheminComplet($siren, $bilan->bilanId));
            ComptesPdf::garder($siren, $entreprise->id, $bilan);
            $this->telecharges++;
        }

        return true;
    }
}
