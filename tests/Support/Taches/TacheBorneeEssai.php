<?php

namespace Tests\Support\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Taches\Tache;
use App\Models\Company;
use RuntimeException;

/**
 * Parcours borné des entreprises, l'issue de chacune lue par son nom dans `$issues` :
 * `passe` (ligne passée), `panne` (503), `refus` (400), `base` (erreur hors appel) ; sinon traitée.
 */
final class TacheBorneeEssai extends Tache
{
    protected $signature = 'essai:bornee {--limite=100}';

    /** @var array<string, 'passe'|'panne'|'refus'|'base'> */
    public array $issues = [];

    /** @var list<string> noms des entreprises essayées au dernier passage, dans l'ordre */
    public array $essayees = [];

    protected function executer(): void
    {
        $this->essayees = [];
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $this->parcourirParCleBorne(Company::query(), $limite, function (Company $entreprise): bool {
            $this->essayees[] = $entreprise->name;

            return match ($this->issues[$entreprise->name] ?? null) {
                'passe' => false,
                'panne' => throw new EchecAppelExterne('essai', 503, 'refusée'),
                'refus' => throw new EchecAppelExterne('essai', 400, 'refusée'),
                'base' => throw new RuntimeException('base en panne'),
                null => true,
            };
        });
    }
}
