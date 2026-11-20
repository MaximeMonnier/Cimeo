<?php

namespace App\Domaines\Procedures\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Procedures\Ecriture\ChronologieEntreprise;
use App\Domaines\Procedures\Ecriture\ContactsJudiciaires;
use App\Domaines\Procedures\Ecriture\EtatEntreprise;
use App\Domaines\Procedures\Ecriture\RaisonsEntreprise;
use App\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Recalcule chaque entreprise dont une annonce de procédure a changé depuis son dernier calcul,
 * jamais calculée, ou dont la dernière écriture vient d'une reprise (ADR-012). Une entreprise en
 * échec est comptée et laissée à recalculer, sans arrêter les suivantes (règle 5 de l'ADR-010).
 */
final class QualifierEntreprises extends Tache
{
    private const TAILLE_LOT = 200;

    /**
     * `EtatEntreprise` en dernier : il pose `procedure_maj_le`, qui sort l'entreprise de la
     * sélection ; un calcul en panne avant lui laisse l'entreprise à recalculer.
     */
    public const CALCULS = [ChronologieEntreprise::class, ContactsJudiciaires::class, RaisonsEntreprise::class, EtatEntreprise::class];

    protected $signature = 'procedures:qualifier-entreprises';

    protected $description = 'Calcule l\'état de procédure, les cibles, la chronologie, les contacts judiciaires et les raisons de difficulté des entreprises dont une annonce a changé';

    public function chaine(): ?string
    {
        return 'procedures';
    }

    /**
     * @return list<string>
     */
    public function apres(): array
    {
        return ['procedures:rattacher-annonces'];
    }

    protected function executer(): void
    {
        $this->parcourirParCle(
            Company::withTrashed()
                ->with('bodaccAnnouncements')
                ->where(fn (Builder $requete): Builder => $requete
                    ->whereNull('procedure_maj_le')
                    ->orWhere('procedure_source', '<>', EtatEntreprise::SOURCE)
                    ->orWhereHas('bodaccAnnouncements', fn (Builder $annonce): Builder => $annonce
                        ->whereColumn('bodacc_announcements.updated_at', '>', 'companies.procedure_maj_le'))),
            self::TAILLE_LOT,
            function (Collection $entreprises): void {
                foreach ($entreprises as $entreprise) {
                    try {
                        foreach (self::CALCULS as $calcul) {
                            $calcul::calculer($entreprise);
                        }
                    } catch (Throwable $erreur) {
                        $this->echec($erreur, ['entreprise' => $entreprise->id]);

                        continue;
                    }

                    $this->traite();
                }
            },
        );
    }
}
