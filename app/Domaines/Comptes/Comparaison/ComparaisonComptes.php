<?php

namespace App\Domaines\Comptes\Comparaison;

use App\Domaines\Commun\AppelsExternes\EchecAppelExterne;
use App\Domaines\Commun\AppelsExternes\Economie\EconomieConnecteur;
use App\Domaines\Commun\AppelsExternes\Economie\LireLignesJeu;
use App\Domaines\Commun\AppelsExternes\Porte;
use App\Domaines\Commun\Comparaison\Comparable;
use App\Domaines\Commun\Rattachement\Rattachement;
use App\Domaines\Commun\Rattachement\SirenInvalide;
use App\Domaines\Comptes\Ecriture\CompteResultat;
use App\Domaines\Comptes\Regles\ExerciceRetenu;
use App\Domaines\Comptes\Regles\LigneRatios;
use App\Models\Company;
use App\Models\FinancialData;
use Illuminate\Support\Facades\Date;

/**
 * Compare, cible par cible, le dernier exercice que l'ancien code a écrit (chiffre d'affaires,
 * résultat, EBE) à celui que le jeu des ratios BCE / INPI donnerait (ADR-011, ADR-015). L'échantillon
 * est pris parmi les cibles dont une ligne vient de l'ancien code, et plafonné : chaque cible est un
 * appel à l'API du jeu. Les écarts attendus sont ceux des réparations R35, R36 et R38 : un faux
 * chiffre d'affaires de l'INPI, une source qui écrase l'autre, deux exercices sous une même année.
 * La comparaison de production précède le premier chargement du jeu : le nouveau code est lu par
 * l'API, non dans `financial_data`.
 */
final class ComparaisonComptes implements Comparable
{
    private const ECHANTILLON_MAX = 200;

    public function __construct(private readonly Porte $porte) {}

    /**
     * Le SIREN se valide ici : sa clé de Luhn ne s'exprime pas en SQL portable.
     *
     * @return list<int>
     */
    public function cles(int $echantillon): array
    {
        $cibles = Company::query()
            ->select(['id', 'siren'])
            ->where('is_target', true)
            ->where('siren', '<>', '')
            ->whereIn('id', FinancialData::query()->select('company_id')->whereNull('compte_resultat_source'))
            ->inRandomOrder()
            ->cursor();

        $cles = [];

        foreach ($cibles as $cible) {
            try {
                Rattachement::valider((string) $cible->siren);
            } catch (SirenInvalide) {
                continue;
            }

            $cles[] = $cible->id;

            if (count($cles) >= min($echantillon, self::ECHANTILLON_MAX)) {
                break;
            }
        }

        return $cles;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function ancien(int|string $cle): array
    {
        return $this->dernierExercice((int) $cle);
    }

    /**
     * Les exercices retenus du SIREN, lus par l'API du jeu (au plus 100 lignes, les plus récentes).
     *
     * @return array<string, LigneRatios>
     *
     * @throws EchecAppelExterne
     */
    public function preparer(int|string $cle): array
    {
        $siren = Rattachement::valider((string) Company::query()->whereKey($cle)->valueOrFail('siren'));

        // Aucun statut introuvable : un SIREN sans ligne rend `results` vide, un 404 est un refus.
        $reponse = $this->porte->envoyer(
            EconomieConnecteur::SERVICE,
            new EconomieConnecteur,
            new LireLignesJeu($siren, LigneRatios::CHAMPS),
            ['results'],
            [],
        );

        $lignes = array_map(
            static fn (mixed $champs): ?LigneRatios => is_array($champs) ? LigneRatios::depuis($champs) : null,
            $reponse->corps['results'],
        );

        return ExerciceRetenu::retenir(array_filter($lignes));
    }

    /**
     * @param  array<string, LigneRatios>  $prepare
     * @return array<string, scalar|null>
     */
    public function nouveau(int|string $cle, mixed $prepare): array
    {
        $entreprise = Company::query()->findOrFail($cle);

        CompteResultat::ecrire($prepare, [(string) $entreprise->siren => $entreprise->id], Date::now());

        return $this->dernierExercice($entreprise->id);
    }

    /**
     * @return array<string, scalar|null>
     */
    private function dernierExercice(int $entrepriseId): array
    {
        $exercice = FinancialData::query()
            ->where('company_id', $entrepriseId)
            // Une ligne sans clôture n'est pas un exercice daté : l'écarter évite le tri des vides,
            // que MySQL et PostgreSQL (ADR-009) ne rangent pas pareil.
            ->whereNotNull('fiscal_year_end')
            ->orderByDesc('fiscal_year_end')
            ->orderBy('id')
            ->first();

        return [
            'cloture' => $exercice?->fiscal_year_end?->toDateString(),
            'chiffre_d_affaires' => $exercice?->revenue,
            'resultat' => $exercice?->profit,
            'ebe' => $exercice?->ebitda,
        ];
    }
}
