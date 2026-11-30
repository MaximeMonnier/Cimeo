<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\NouvelEssai;
use App\Domaines\Commun\Taches\TacheEnPhases;
use App\Domaines\Dirigeants\Ecriture\EcritureDirigeants;
use App\Domaines\Dirigeants\Ecriture\RafraichissementRne;
use App\Domaines\Dirigeants\Regles\BilanDesFiches;
use App\Domaines\Dirigeants\Regles\EchecsRne;
use App\Domaines\Dirigeants\Regles\FicheMalFormee;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Lit au RNE les dirigeants des entreprises de `companies`, par clé, en deux phases écrites dans
 * la position (ADR-015) : les cibles d'abord, puis les autres entreprises qui n'ont aucun mandat
 * `rne`. Un SIREN que le RNE ignore n'est réessayé qu'après le délai de `NouvelEssai`. Une coupure du RNE arrête le
 * passage, qui reprend au même point.
 */
final class RafraichirDirigeantsCibles extends TacheEnPhases
{
    private const PHASE_CIBLES = 'cibles';

    private const PHASE_AUTRES = 'autres';

    protected $signature = 'dirigeants:rafraichir-cibles {--limite=150 : nombre de fiches lues au plus par passage}';

    protected $description = 'Lit au RNE les dirigeants des cibles, puis des autres entreprises sans mandat rne';

    private BilanDesFiches $fiches;

    public function __construct(private readonly RafraichissementRne $rafraichissement)
    {
        parent::__construct();
    }

    protected function executer(): void
    {
        $this->fiches = new BilanDesFiches;

        parent::executer();

        foreach ($this->fiches->lignes() as $ligne) {
            $this->line($ligne);
        }
    }

    protected function phases(): array
    {
        return [self::PHASE_CIBLES, self::PHASE_AUTRES];
    }

    protected function requete(string $phase): Builder
    {
        $requete = Company::query()
            ->select(['id', 'siren'])
            ->where('siren', '<>', '')
            ->whereNotIn('siren', RneEntreprise::query()
                ->select('siren')
                ->where('rne_introuvable_le', '>=', NouvelEssai::depuis(Date::now())));

        if ($phase === self::PHASE_CIBLES) {
            return $requete->where('is_target', true);
        }

        return $requete
            ->where('is_target', false)
            ->whereNotIn('siren', CompanyOfficer::query()
                ->select('siren')
                ->where('dirigeants_source', EcritureDirigeants::SOURCE)
                ->whereNotNull('siren'));
    }

    protected function traiterLigne(string $phase, Model $ligne): bool
    {
        try {
            $fiche = $this->rafraichissement->rafraichir((string) $ligne->getAttribute('siren'), Date::now());
        } catch (SirenInvalide) {
            $this->fiches->sirenMalForme();

            return false;
        } catch (FicheMalFormee $erreur) {
            // Refus propre à ce SIREN : un échec compté, qui ne compte pas parmi les pannes.
            throw EchecsRne::ficheMalFormee($erreur);
        }

        $this->fiches->lue($fiche);

        return true;
    }

    protected function contexteLigne(Model $ligne): array
    {
        return ['siren' => $ligne->getAttribute('siren')];
    }
}
