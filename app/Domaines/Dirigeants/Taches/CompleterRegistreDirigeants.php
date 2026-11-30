<?php

namespace App\Domaines\Dirigeants\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Dirigeants\Ecriture\RegistreDirigeants;
use App\Models\CompanyOfficer;
use App\Models\RneEntreprise;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/**
 * Rend au registre des annonces, sans appel, le dirigeant principal et le capital des SIREN dont
 * les mandats ou le capital ont changé depuis le dernier passage (ADR-015). La position est
 * l'instant du début du dernier passage terminé : un passage interrompu relit sa fenêtre, que
 * l'écriture, idempotente, refait sans rien changer. La fenêtre suivante repart un peu avant cette
 * position : une tâche du RNE date ses écritures de l'instant pris avant l'appel et ne les valide
 * qu'après ; une fiche datée juste avant le début d'un passage, mais validée pendant, lui échappe
 * sinon pour toujours.
 */
final class CompleterRegistreDirigeants extends Tache
{
    private const TAILLE_LOT = 500;

    /**
     * Plus long qu'une lecture de fiche au RNE, relances comprises (porte : pause plafonnée à 60 s
     * par essai, `config/appels_externes.php`) : une écriture validée pendant un passage, mais datée
     * d'avant son début, retombe dans la fenêtre suivante.
     */
    private const MARGE_MINUTES = 15;

    protected $signature = 'dirigeants:completer-registre';

    protected $description = 'Rend au registre le dirigeant principal et le capital des SIREN changés depuis le dernier passage';

    public function chaine(): ?string
    {
        return 'nuit';
    }

    /**
     * Après la qualification et le rattachement des mandats, dont il rend le dirigeant principal au
     * registre (#534). Pas après le complément de la Recherche d'entreprises : le registre ne lit que
     * les mandats du RNE, et ce complément finit en échec dès qu'une entreprise échoue (#552).
     *
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:qualifier-entreprises', 'dirigeants:rattacher'];
    }

    protected function executer(): void
    {
        $debut = Date::now();
        $position = $this->position();
        $depuis = $position === null ? null : Date::parse($position)->subMinutes(self::MARGE_MINUTES)->toDateTimeString();

        $mandatsChanges = fn (Builder $mandats): Builder => $mandats
            ->whereNotNull('siren')
            ->when(
                $depuis === null,
                fn (Builder $changes): Builder => $changes->whereNotNull('dirigeants_maj_le'),
                fn (Builder $changes): Builder => $changes->where('dirigeants_maj_le', '>=', $depuis),
            );

        $this->ecrireLesLots($mandatsChanges(CompanyOfficer::query()->select(['id', 'siren'])), $debut);

        // Un SIREN déjà écrit pour ses mandats ne se réécrit pas pour son capital.
        $this->ecrireLesLots(
            RneEntreprise::query()
                ->select(['id', 'siren'])
                ->when(
                    $depuis === null,
                    fn (Builder $lignes): Builder => $lignes->whereNotNull('rne_maj_le'),
                    fn (Builder $lignes): Builder => $lignes->where('rne_maj_le', '>=', $depuis),
                )
                ->whereNotIn('siren', $mandatsChanges(CompanyOfficer::query()->select('siren'))),
            $debut,
        );

        $this->avancer($debut->toDateTimeString());
    }

    /**
     * @param  Builder<CompanyOfficer>|Builder<RneEntreprise>  $changes
     */
    private function ecrireLesLots(Builder $changes, CarbonInterface $debut): void
    {
        $changes->chunkById(self::TAILLE_LOT, function (Collection $lignes) use ($debut): void {
            $this->traite(RegistreDirigeants::ecrire($lignes->pluck('siren')->unique()->values()->all(), $debut));
        });
    }
}
