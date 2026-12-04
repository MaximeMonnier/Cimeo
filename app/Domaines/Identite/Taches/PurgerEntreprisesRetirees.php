<?php

namespace App\Domaines\Identite\Taches;

use App\Domaines\Commun\Taches\Tache;
use App\Domaines\Identite\Ecriture\IdentiteEntreprise;
use App\Models\Company;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Supprime définitivement, par clé, les entreprises retirées depuis plus de `--jours` jours
 * (ADR-013). Les lignes filles suivent par les clés étrangères en cascade, et par le modèle pour
 * celles qu'il supprime lui-même ; les dirigeants, les comptes, le capital, les dépôts et les PDF
 * restent par SIREN, leur `company_id` passant à vide (`nullOnDelete()`, ADR-015). Une ligne en
 * échec est comptée, la suivante est traitée.
 */
final class PurgerEntreprisesRetirees extends Tache
{
    private const TAILLE_DU_LOT = 500;

    protected $signature = 'identite:purger-entreprises-retirees {--jours=90 : ancienneté du retrait, en jours, au-delà de laquelle une entreprise est supprimée}';

    protected $description = 'Supprime définitivement les entreprises retirées depuis plus de --jours jours';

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

    protected function executer(): void
    {
        $jours = $this->optionEntiere('jours', 1);

        if ($jours === null) {
            $this->echec('--jours doit être un entier positif');

            return;
        }

        $retireesAvant = Date::now()->subDays($jours);

        $this->parcourirParCle(
            Company::onlyTrashed()->where('deleted_at', '<', $retireesAvant),
            self::TAILLE_DU_LOT,
            function (Collection $entreprises): void {
                foreach ($entreprises as $entreprise) {
                    try {
                        IdentiteEntreprise::supprimerDefinitivement($entreprise);
                    } catch (Throwable $erreur) {
                        $this->echec($erreur, ['siren' => $entreprise->siren]);

                        continue;
                    }

                    $this->traite();
                }
            },
        );
    }
}
