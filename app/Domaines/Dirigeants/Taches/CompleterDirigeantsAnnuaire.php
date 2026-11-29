<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Taches\TacheEnPhases;
use App\Domaines\Dirigeants\Ecriture\ComplementDirigeants;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Complète par la Recherche d'entreprises les dirigeants des entreprises qui n'en ont aucun
 * (ADR-015), par clé, en deux phases écrites dans la position : les cibles, puis les autres. Une
 * entreprise que la Recherche d'entreprises ne rend pas, ou sans dirigeant, est datée
 * (`annuaire_essai_le`) et n'est réessayée qu'après 30 jours.
 */
final class CompleterDirigeantsAnnuaire extends TacheEnPhases
{
    private const PHASE_CIBLES = 'cibles';

    private const PHASE_AUTRES = 'autres';

    private const JOURS_AVANT_NOUVEL_ESSAI = 30;

    protected $signature = 'dirigeants:completer-annuaire {--limite=2000 : nombre d\'entreprises essayées au plus par passage}';

    protected $description = 'Complète par la Recherche d\'entreprises les dirigeants des entreprises qui n\'en ont aucun';

    private int $sirenMalForme = 0;

    private int $sansDirigeant = 0;

    public function __construct(private readonly ComplementDirigeants $complement)
    {
        parent::__construct();
    }

    /**
     * Chaîne non planifiée jusqu'à la bascule (#534), sans dépendance hors d'elle : la dépendance à
     * la création des entreprises en attente se pose avec la planification.
     */
    public function chaine(): ?string
    {
        return 'dirigeants-comptes';
    }

    protected function executer(): void
    {
        $this->sirenMalForme = 0;
        $this->sansDirigeant = 0;

        parent::executer();

        $this->line("SIREN mal formés : {$this->sirenMalForme}");
        $this->line("entreprises sans dirigeant à la Recherche d'entreprises : {$this->sansDirigeant}");
    }

    protected function phases(): array
    {
        return [self::PHASE_CIBLES, self::PHASE_AUTRES];
    }

    protected function requete(string $phase): Builder
    {
        return Company::query()
            ->select(['id', 'siren'])
            ->where('siren', '<>', '')
            ->where('is_target', $phase === self::PHASE_CIBLES)
            ->whereNotIn('siren', CompanyOfficer::query()->select('siren')->whereNotNull('siren'))
            ->whereNotIn('siren', RneEntreprise::query()
                ->select('siren')
                ->where('annuaire_essai_le', '>=', Date::now()->subDays(self::JOURS_AVANT_NOUVEL_ESSAI)));
    }

    protected function traiterLigne(string $phase, Model $ligne): bool
    {
        try {
            $mandats = $this->complement->completer((string) $ligne->getAttribute('siren'), Date::now());
        } catch (SirenInvalide) {
            $this->sirenMalForme++;

            return false;
        }

        if ($mandats === 0) {
            $this->sansDirigeant++;
        }

        return true;
    }

    protected function contexteLigne(Model $ligne): array
    {
        return ['siren' => $ligne->getAttribute('siren')];
    }
}
