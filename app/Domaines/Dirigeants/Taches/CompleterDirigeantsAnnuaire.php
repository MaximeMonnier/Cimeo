<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Commun\Regles\NouvelEssai;
use App\Domaines\Commun\Taches\TacheEnPhases;
use App\Domaines\Dirigeants\Ecriture\ComplementDirigeants;
use App\Domaines\Dirigeants\Ecriture\MandatsDuSiren;
use App\Models\Company;
use App\Models\RneEntreprise;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;

/**
 * Complète par la Recherche d'entreprises les dirigeants des entreprises sans mandat du nouveau code
 * (ADR-015) : aucun mandat, ou seulement ceux de l'ancien code, que la reprise efface ensuite
 * (#552). Par clé, en deux phases écrites dans la position : les cibles, puis les autres. Une
 * entreprise que la Recherche d'entreprises ne rend pas, ou sans dirigeant, est datée
 * (`annuaire_essai_le`) et n'est réessayée qu'après le délai de `NouvelEssai`.
 */
final class CompleterDirigeantsAnnuaire extends TacheEnPhases
{
    private const PHASE_CIBLES = 'cibles';

    private const PHASE_AUTRES = 'autres';

    /**
     * 10000 par passage : environ 52 minutes au débit mesuré en dev le 2026-11-30 (300 entreprises en
     * 93 s, 3,2 par seconde, sous les 240 par minute de la porte `annuaire`, `config/appels_externes.php`).
     */
    protected $signature = 'dirigeants:completer-annuaire {--limite=10000 : nombre d\'entreprises essayées au plus par passage}';

    protected $description = 'Complète par la Recherche d\'entreprises les dirigeants des entreprises sans mandat du nouveau code';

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
            ->whereNotIn('siren', MandatsDuSiren::sirenCouverts())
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
