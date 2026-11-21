<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\EssaiIdentite;
use App\Domaines\Identite\Portes\EntrepriseDuSiren;
use App\Models\RattachementEnAttente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Crée, d'après l'INSEE, l'entreprise des SIREN en attente (ADR-013), par clé, en reprenant où
 * le passage précédent s'est arrêté. Un SIREN doté d'une entreprise, ou essayé il y a moins de
 * 30 jours, est écarté ; un SIREN en échec est passé, et relu au tour suivant de la file. La ligne
 * d'attente reste : `procedures:rattacher-annonces` la retire en rendant les annonces.
 */
final class CreerEntreprisesEnAttente extends Tache
{
    private const JOURS_AVANT_NOUVEL_ESSAI = 30;

    /** Atteint, le service est tenu pour en panne et la tâche s'arrête (ADR-013). */
    private const ECHECS_DE_SUITE_MAX = 3;

    protected $signature = 'identite:creer-entreprises-en-attente {--limite=3000 : nombre de lignes de la file au plus par passage}';

    protected $description = 'Crée, d\'après l\'INSEE, les entreprises des SIREN en attente';

    public function __construct(private readonly EntrepriseDuSiren $entrepriseDuSiren)
    {
        parent::__construct();
    }

    public function chaine(): ?string
    {
        return 'identite';
    }

    protected function executer(): void
    {
        $limite = filter_var($this->option('limite'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($limite === false) {
            $this->echec('--limite doit être un entier positif');

            return;
        }

        $attentes = $this->attentesAEssayer($this->position(), $limite);
        $vus = [];
        $echecsDeSuite = 0;

        foreach ($attentes as $attente) {
            if (isset($vus[$attente->siren])) {
                continue;
            }

            $vus[$attente->siren] = true;

            try {
                $this->essayer($attente->siren);
            } catch (Throwable $erreur) {
                $this->echec($erreur, ['siren' => $attente->siren]);

                if (++$echecsDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                    // La position reste avant ces échecs : le passage suivant les relit en premier.
                    $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite : service en panne.');

                    return;
                }

                continue;
            }

            $echecsDeSuite = 0;
            $this->traite();
            $this->avancer((string) $attente->getKey());
        }

        // File parcourue jusqu'au bout : le passage suivant repart du début.
        $this->avancer($attentes->count() < $limite ? null : (string) $attentes->last()?->getKey());
    }

    private function essayer(string $siren): void
    {
        if ($this->entrepriseDuSiren->obtenir($siren) === null) {
            EssaiIdentite::sansReponse($siren, Date::now());
        }
    }

    /**
     * @return Collection<int, RattachementEnAttente>
     */
    private function attentesAEssayer(?string $position, int $limite): Collection
    {
        return Rattachement::enAttente()
            ->reorder('id')
            ->when($position !== null, fn (Builder $suite): Builder => $suite->where('id', '>', $position))
            ->where(fn (Builder $attente): Builder => $attente
                ->whereNull('identite_essai_le')
                ->orWhere('identite_essai_le', '<', Date::now()->subDays(self::JOURS_AVANT_NOUVEL_ESSAI)))
            ->whereDoesntHave('entreprise')
            ->limit($limite)
            ->get(['id', 'siren']);
    }
}
