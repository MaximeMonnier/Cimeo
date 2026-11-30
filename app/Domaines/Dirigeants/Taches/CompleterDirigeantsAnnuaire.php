<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\NouvelEssai;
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
 * (`annuaire_essai_le`) et n'est réessayée qu'après le délai de `NouvelEssai`.
 */
final class CompleterDirigeantsAnnuaire extends TacheEnPhases
{
    private const PHASE_CIBLES = 'cibles';

    private const PHASE_AUTRES = 'autres';

    protected $signature = 'dirigeants:completer-annuaire {--limite=2000 : nombre d\'entreprises essayées au plus par passage}';

    protected $description = 'Complète par la Recherche d\'entreprises les dirigeants des entreprises qui n\'en ont aucun';

    private int $sirenMalForme = 0;

    private int $sansDirigeant = 0;

    public function __construct(private readonly ComplementDirigeants $complement)
    {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification (#534) : un échec de l'Annuaire n'empêche ni les comptes ni les effectifs.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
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
                ->where('annuaire_essai_le', '>=', NouvelEssai::depuis(Date::now())));
    }

    protected function traiterLigne(string $phase, Model $ligne): bool
    {
        try {
            $mandats = $this->complement->completer((string) $ligne->getAttribute('siren'), Date::now());
        } catch (SirenInvalide) {
            $this->sirenMalForme++;

            return false;
        }

        if (! $mandats) {
            $this->sansDirigeant++;
        }

        return true;
    }

    protected function contexteLigne(Model $ligne): array
    {
        return ['siren' => $ligne->getAttribute('siren')];
    }
}
