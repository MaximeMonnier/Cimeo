<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Comptes\Regles\ExerciceDeLAnnee;
use App\Domaines\Comptes\Regles\ExerciceLu;
use App\Models\FinancialData;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Collection;

/**
 * Les exercices déjà écrits d'un SIREN, lus et repris de la même façon par chaque écrivain de
 * `financial_data`, par SIREN (ADR-015, § Clés).
 */
final class ExercicesDesSirens
{
    /** Les montants d'un exercice, quelle que soit leur source. */
    private const MONTANTS = ['revenue', 'profit', 'ebitda', 'total_assets', 'equity'];

    /** Les groupes de provenance des montants (ADR-015, § Comptes). */
    private const GROUPES = ['compte_resultat', 'bilan'];

    /**
     * @param  list<string>  $sirens
     * @return array<string, Collection<int, FinancialData>> par SIREN, une liste pour chacun, vide comprise, par `id`
     */
    public static function lire(array $sirens): array
    {
        $parSiren = [];

        foreach ($sirens as $siren) {
            $parSiren[$siren] = new Collection;
        }

        foreach (FinancialData::query()->whereIn('siren', $sirens)->orderBy('id')->get() as $ligne) {
            $parSiren[$ligne->siren]->push($ligne);
        }

        return $parSiren;
    }

    /**
     * Une ligne par SIREN et par année, choisie par `ExerciceDeLAnnee` (R38), pour toute source
     * principale : la ligne retenue de l'année, quelle que soit sa source (`datainfogreffe`, ancien
     * code, PDF, autre groupe), est reprise si sa clôture n'est pas plus tardive (ADR-011, « Source
     * et date ») ; plus tardive, elle tient l'année et l'exercice n'écrit rien. Une ligne qui change
     * de clôture perd tous les montants de l'autre exercice (`changerDeCloture()`). Les autres lignes
     * de l'année s'effacent (`effacerEnTrop()`).
     *
     * @template T of ExerciceLu
     *
     * @param  array<string, T>  $exercices  retenus (`ExerciceRetenu::retenir()`), tous de SIREN du périmètre suivi
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN (`Rattachement::correspondances()`)
     * @param  Closure(FinancialData, T): void  $ecrire  écrit le groupe de la source sur la ligne, siren et clôture posés, et l'enregistre
     * @return int le nombre d'exercices écrits
     */
    public static function ecrireParAnnee(array $exercices, array $entreprises, Closure $ecrire): int
    {
        if ($exercices === []) {
            return 0;
        }

        $parSiren = self::lire(array_values(array_unique(array_map(
            static fn (ExerciceLu $exercice): string => $exercice->siren,
            $exercices,
        ))));
        $ecrits = 0;

        foreach ($exercices as $exercice) {
            $lignes = $parSiren[$exercice->siren];
            $choix = ExerciceDeLAnnee::pour($lignes, $exercice->dateCloture);
            self::effacerEnTrop($lignes, $choix->enTrop);

            if ($choix->tenueParUnePlusTardive) {
                continue;
            }

            $ligne = $choix->ligne ?? new FinancialData;

            if ($choix->changeDeCloture($exercice->dateCloture)) {
                self::changerDeCloture($ligne, $exercice->dateCloture);
            }

            $ligne->fill([
                'siren' => $exercice->siren,
                'company_id' => $entreprises[$exercice->siren] ?? $ligne->company_id,
                'fiscal_year' => $exercice->annee(),
                'fiscal_year_end' => $exercice->dateCloture->toDateString(),
            ]);

            $ecrire($ligne, $exercice);

            if ($choix->ligne === null) {
                $lignes->push($ligne);
            }

            $ecrits++;
        }

        return $ecrits;
    }

    /**
     * Efface les lignes que la ligne retenue de leur année laisse en trop (`ExerciceDeLAnnee`), et
     * les retire des lignes du SIREN déjà lues.
     *
     * @param  Collection<int, FinancialData>  $lignes
     * @param  list<FinancialData>  $enTrop
     */
    public static function effacerEnTrop(Collection $lignes, array $enTrop): void
    {
        foreach ($enTrop as $ligne) {
            $ligne->delete();
            $lignes->forget($lignes->search($ligne, true));
        }
    }

    /**
     * Fait passer la ligne à une autre clôture, sans l'enregistrer : chaque montant qu'elle porte,
     * de toute source (compte de résultat des ratios, bilan, PDF, `datainfogreffe` ou ancien code
     * sans source), est celui de l'ancien exercice et se vide, avec sa source et sa date (ADR-015,
     * § Comptes). Les autres colonnes de l'ancien code (ratios de Pappers…) ne sont plus écrites.
     */
    public static function changerDeCloture(FinancialData $ligne, CarbonInterface $cloture): void
    {
        $attributs = $ligne->getAttributes();

        foreach (self::MONTANTS as $colonne) {
            $ligne->setAttribute($colonne, null);

            if (array_key_exists("{$colonne}_source", $attributs)) {
                $ligne->setAttribute("{$colonne}_source", null);
                $ligne->setAttribute("{$colonne}_maj_le", null);
            }
        }

        foreach (self::GROUPES as $groupe) {
            $ligne->setAttribute("{$groupe}_source", null);
            $ligne->setAttribute("{$groupe}_maj_le", null);
        }

        $ligne->fiscal_year = $cloture->year;
        $ligne->fiscal_year_end = $cloture->toDateString();
    }

    /**
     * `source`, gardée pour ses lecteurs (ADR-015, § Comptes) : la source du groupe
     * `compte_resultat`, sinon du groupe `bilan`, sinon `pdf` si un montant vient d'un PDF ; sinon
     * celle déjà écrite (ligne `datainfogreffe` ou de l'ancien code).
     */
    public static function source(FinancialData $ligne): ?string
    {
        foreach (self::GROUPES as $groupe) {
            if ($ligne->getAttribute("{$groupe}_source") !== null) {
                return $ligne->getAttribute("{$groupe}_source");
            }
        }

        foreach (MontantsPdf::COLONNES as $colonne) {
            if ($ligne->getAttribute("{$colonne}_source") === MontantsPdf::SOURCE) {
                return MontantsPdf::SOURCE;
            }
        }

        return $ligne->source;
    }
}
