<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Portes\EntrepriseDuSiren;
use App\Models\RattachementEnAttente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Crée, d'après l'INSEE, l'entreprise des SIREN en attente (ADR-013), du plus ancien au plus
 * récent. Sans point de reprise : la sélection écarte d'elle-même un SIREN doté d'une entreprise
 * ou essayé il y a moins de 30 jours ; un SIREN en échec est repris au passage suivant. La ligne
 * d'attente reste : `procedures:rattacher-annonces` la retire en rendant les annonces.
 */
final class CreerEntreprisesEnAttente extends Tache
{
    private const JOURS_AVANT_NOUVEL_ESSAI = 30;

    /** Au-delà, le service est tenu pour en panne et la tâche s'arrête (ADR-013). */
    private const ECHECS_DE_SUITE_MAX = 3;

    protected $signature = 'identite:creer-entreprises-en-attente {--limite=3000 : nombre de SIREN au plus par passage}';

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

        $echecsDeSuite = 0;

        foreach ($this->sirensAEssayer($limite) as $siren) {
            try {
                $entreprise = $this->entrepriseDuSiren->obtenir($siren);
            } catch (EchecAppelExterne $erreur) {
                $this->echec($erreur, ['siren' => $siren]);

                if (++$echecsDeSuite >= self::ECHECS_DE_SUITE_MAX) {
                    $this->warn('Arrêt après '.self::ECHECS_DE_SUITE_MAX.' échecs de suite : service en panne.');

                    return;
                }

                continue;
            }

            $echecsDeSuite = 0;

            if ($entreprise === null) {
                RattachementEnAttente::query()->where('siren', $siren)->update(['identite_essai_le' => Date::now()]);
            }

            $this->traite();
        }
    }

    /**
     * @return list<string> un SIREN par entrée, même s'il attend pour plusieurs domaines
     */
    private function sirensAEssayer(int $limite): array
    {
        return Rattachement::enAttente()
            ->where(fn (Builder $attente): Builder => $attente
                ->whereNull('identite_essai_le')
                ->orWhere('identite_essai_le', '<', Date::now()->subDays(self::JOURS_AVANT_NOUVEL_ESSAI)))
            ->whereDoesntHave('entreprise', fn (Builder $entreprise): Builder => $entreprise->withTrashed())
            ->limit($limite)
            ->pluck('siren')
            ->unique()
            ->values()
            ->all();
    }
}
