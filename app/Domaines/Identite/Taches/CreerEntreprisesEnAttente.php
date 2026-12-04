<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\EssaiIdentite;
use App\Domaines\Identite\Portes\EntrepriseDuSiren;
use App\Models\RattachementEnAttente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Crée, d'après l'INSEE, l'entreprise des SIREN en attente (ADR-013), par clé, en reprenant où
 * le passage précédent s'est arrêté. Un SIREN doté d'une entreprise, ou essayé il y a moins de
 * 30 jours, est écarté ; un SIREN en échec est passé, et relu au tour suivant de la file. La ligne
 * d'attente reste : `procedures:rattacher-annonces` la retire en rendant les annonces.
 */
final class CreerEntreprisesEnAttente extends Tache
{
    private const JOURS_AVANT_NOUVEL_ESSAI = 30;

    protected $signature = 'identite:creer-entreprises-en-attente {--limite=3000 : nombre de SIREN essayés au plus par passage}';

    protected $description = 'Crée, d\'après l\'INSEE, les entreprises des SIREN en attente';

    public function __construct(private readonly EntrepriseDuSiren $entrepriseDuSiren)
    {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la requalification des procédures (ADR-013, chaîne) : un échec du BODACC qui n'a lu
     * aucune annonce saute l'identité cette nuit-là ; aucune dépendance entre les tâches de l'identité.
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises'];
    }

    /**
     * Un SIREN en échec reste en attente, essayé de nouveau au passage suivant : les rattachements qui
     * suivent portent sur les entreprises déjà créées, et rattachent les autres une nuit suivante (ADR-015).
     * Une nuit où chaque SIREN essayé est refusé ne saute donc ni les rattachements ni les scores.
     */
    public function echecBloquant(): bool
    {
        return false;
    }

    protected function executer(): void
    {
        $limite = $this->limite();

        if ($limite === null) {
            return;
        }

        $vus = [];

        $this->parcourirParCleBorne(
            $this->attentesAEssayer(),
            $limite,
            function (RattachementEnAttente $attente) use (&$vus): bool {
                if (isset($vus[$attente->siren])) {
                    return false;
                }

                $vus[$attente->siren] = true;
                $this->essayer($attente->siren);

                return true;
            },
            fn (RattachementEnAttente $attente): array => ['siren' => $attente->siren],
        );
    }

    private function essayer(string $siren): void
    {
        if ($this->entrepriseDuSiren->obtenir($siren) === null) {
            EssaiIdentite::introuvable($siren, Date::now());
        }
    }

    /**
     * @return Builder<RattachementEnAttente>
     */
    private function attentesAEssayer(): Builder
    {
        return Rattachement::enAttente()
            ->select(['id', 'siren'])
            ->where(fn (Builder $attente): Builder => $attente
                ->whereNull('identite_essai_le')
                ->orWhere('identite_essai_le', '<', Date::now()->subDays(self::JOURS_AVANT_NOUVEL_ESSAI)))
            ->whereDoesntHave('entreprise');
    }
}
