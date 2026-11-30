<?php

namespace App\Domaines\Comptes\Ecriture;

use App\Domaines\Comptes\Regles\ExerciceDeLAnnee;
use App\Domaines\Comptes\Regles\ExerciceLu;
use App\Models\FinancialData;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Les exercices déjà écrits d'un SIREN, lus et repris de la même façon par chaque écrivain de
 * `financial_data` : par SIREN, ou par l'entreprise pour une ligne que l'ancien code a écrite sans
 * SIREN (`siren` reste facultatif jusqu'à #536).
 */
final class ExercicesDesSirens
{
    /** Les montants d'un exercice, quelle que soit leur source. */
    private const MONTANTS = ['revenue', 'profit', 'ebitda', 'total_assets', 'equity'];

    /** Les groupes de provenance des montants (ADR-015, § Comptes). */
    private const GROUPES = ['compte_resultat', 'bilan'];

    /**
     * Dans chaque liste, les lignes qui ont un SIREN d'abord, puis par `id` : à clôture égale, lui
     * donner le SIREN d'une autre ligne violerait l'index unique (siren, clôture).
     *
     * @param  list<string>  $sirens
     * @param  array<int|string, int>  $entreprises  id de l'entreprise, par SIREN (clé entière pour un SIREN qui ne commence pas par 0)
     * @return array<string, Collection<int, FinancialData>> par SIREN, une liste pour chacun, vide comprise
     */
    public static function lire(array $sirens, array $entreprises): array
    {
        $parEntreprise = [];

        foreach ($entreprises as $siren => $entrepriseId) {
            $parEntreprise[$entrepriseId] = (string) $siren;
        }

        $lignes = FinancialData::query()
            ->where(fn (Builder $requete): Builder => $requete
                ->whereIn('siren', $sirens)
                ->when($parEntreprise !== [], fn (Builder $suite): Builder => $suite->orWhereIn('company_id', array_keys($parEntreprise))))
            ->orderBy('id')
            ->get()
            // Tri en PHP, stable : l'ordre de `id` reste entre deux lignes de même rang.
            ->sortBy(static fn (FinancialData $ligne): int => $ligne->siren === null ? 1 : 0)
            ->values();

        $parSiren = [];

        foreach ($sirens as $siren) {
            $parSiren[$siren] = new Collection;
        }

        foreach ($lignes as $ligne) {
            $siren = $ligne->siren ?? ($parEntreprise[$ligne->company_id] ?? null);

            if ($siren !== null && isset($parSiren[$siren])) {
                $parSiren[$siren]->push($ligne);
            }
        }

        return $parSiren;
    }

    /**
     * Une ligne par SIREN et par année, choisie par `ExerciceDeLAnnee` (R38), pour toute source
     * principale : une ligne de la même année, quelle que soit sa source (`datainfogreffe`, ancien
     * code, PDF, autre groupe), est reprise si sa clôture n'est pas plus tardive (ADR-011, « Source
     * et date ») ; plus tardive, elle tient l'année et l'exercice n'écrit rien. Une ligne qui change
     * de clôture perd tous les montants de l'autre exercice (`changerDeCloture()`).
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
        ))), $entreprises);
        $ecrits = 0;

        foreach ($exercices as $exercice) {
            $lignes = $parSiren[$exercice->siren];
            $choix = ExerciceDeLAnnee::pour($lignes, $exercice->dateCloture);

            if ($choix->tenueParUnePlusTardive) {
                continue;
            }

            $ligne = $choix->ligne ?? new FinancialData;

            if ($choix->changeDeCloture($exercice->dateCloture)) {
                self::changerDeCloture($ligne, $exercice->dateCloture);
            }

            $cloture = $exercice->dateCloture->toDateString();

            $ligne->fill([
                'siren' => $exercice->siren,
                'company_id' => self::entreprisePermise($lignes, $ligne, $entreprises[$exercice->siren] ?? null, $cloture),
                'fiscal_year' => $exercice->annee(),
                'fiscal_year_end' => $cloture,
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
     * Fait passer la ligne à une autre clôture, sans l'enregistrer : chaque montant qu'elle porte,
     * de toute source (compte de résultat des ratios, bilan, PDF, `datainfogreffe` ou ancien code
     * sans source), est celui de l'ancien exercice et se vide, avec sa source et sa date (ADR-015,
     * § Comptes). Les autres colonnes de l'ancien code (ratios de Pappers…) relèvent de #534.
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

    /**
     * L'entreprise que la ligne peut recevoir pour cette clôture : aucune si une autre ligne de
     * l'entreprise porte déjà la clôture (écrite sans SIREN par l'ancien code), que l'index unique
     * `(company_id, fiscal_year_end)` refuserait ; l'écriture entière échouerait. Même règle que
     * `RattachementComptes::exercices()`.
     *
     * @param  Collection<int, FinancialData>  $lignes  les lignes du SIREN (`lire()`)
     */
    public static function entreprisePermise(Collection $lignes, FinancialData $ligne, ?int $entrepriseId, string $cloture): ?int
    {
        if ($entrepriseId === null) {
            return $ligne->company_id;
        }

        $prise = $lignes->contains(static fn (FinancialData $autre): bool => $autre->id !== $ligne->id
            && $autre->company_id === $entrepriseId
            && $autre->fiscal_year_end?->toDateString() === $cloture);

        return $prise ? $ligne->company_id : $entrepriseId;
    }
}
