<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Scores\Regles\Vente as RegleDeVente;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use App\Models\MaNews;
use App\Models\Vente;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Seul code qui écrit la table `ventes` (règle 1 de l'ADR-010, ADR-016) : une ligne par preuve publiée,
 * `reference` donnant la table et la clé de la preuve. Une écriture rejouée ne double aucune ligne ; une
 * vente judiciaire que sa résolution annule est retirée.
 */
final class Ventes
{
    /** Les phases de l'écriture, dans l'ordre. */
    public const PREUVES = [Vente::PRESSE, Vente::TRIBUNAL, Vente::FONDS];

    /**
     * @return Builder<Model> les lignes sources qui peuvent prouver une vente
     */
    public static function requete(string $preuve): Builder
    {
        return match ($preuve) {
            Vente::PRESSE => MaNews::query()
                ->where('is_relevant', true)
                ->whereIn('type_operation', RegleDeVente::OPERATIONS_DE_PRESSE)
                ->whereNotNull('siren')
                ->whereNotNull('date_publication'),
            Vente::TRIBUNAL => BodaccAnnouncement::query()
                ->where('famille_avis', 'collective')
                ->where('nature_jugement', 'like', 'Jugement arr_tant un plan de cession%')
                ->whereNotNull('siren')
                ->whereNotNull('date'),
            Vente::FONDS => BodaccScan::query()
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('date_publication'),
            default => throw new InvalidArgumentException("Preuve de vente inconnue : {$preuve}"),
        };
    }

    /**
     * @param  Collection<int, Model>  $lignes  un lot de `requete($preuve)`
     * @return int lignes de `ventes` écrites ou retirées
     */
    public static function ecrire(string $preuve, Collection $lignes): int
    {
        [$ventes, $retirees] = match ($preuve) {
            Vente::PRESSE => [self::presse($lignes), []],
            Vente::TRIBUNAL => self::tribunal($lignes),
            Vente::FONDS => [self::fonds($lignes), []],
            default => throw new InvalidArgumentException("Preuve de vente inconnue : {$preuve}"),
        };

        if ($ventes !== []) {
            Vente::query()->upsert($ventes, ['siren', 'preuve', 'reference'], ['vendue_le']);
        }

        $retirees = $retirees === [] ? 0 : Vente::query()->where('preuve', $preuve)->whereIn('reference', $retirees)->delete();

        return count($ventes) + $retirees;
    }

    /**
     * @param  Collection<int, Model>  $articles
     * @return list<array{siren: string, preuve: string, vendue_le: string, reference: string}>
     */
    private static function presse(Collection $articles): array
    {
        $ventes = [];

        foreach ($articles as $article) {
            /** @var MaNews $article */
            if (RegleDeVente::presse((bool) $article->is_relevant, $article->type_operation, $article->siren)) {
                $ventes[] = self::ligne((string) RegleDeVente::siren($article->siren), Vente::PRESSE, $article->date_publication, 'ma_news:'.$article->id);
            }
        }

        return $ventes;
    }

    /**
     * @param  Collection<int, Model>  $jugements
     * @return array{list<array{siren: string, preuve: string, vendue_le: string, reference: string}>, list<string>} les ventes, les références annulées
     */
    private static function tribunal(Collection $jugements): array
    {
        $resolutions = BodaccAnnouncement::query()
            ->whereIn('siren', $jugements->pluck('siren')->unique()->all())
            ->where('content', 'like', '%solution du plan de cession%')
            ->get(['siren', 'date', 'content'])
            ->filter(fn (BodaccAnnouncement $annonce): bool => RegleDeVente::resolutionDuPlan($annonce->content))
            ->groupBy('siren')
            ->map(fn (Collection $annonces): array => $annonces->pluck('date')->all());

        $ventes = [];
        $annulees = [];

        foreach ($jugements as $jugement) {
            /** @var BodaccAnnouncement $jugement */
            $siren = RegleDeVente::siren($jugement->siren);

            if ($siren === null || ! RegleDeVente::planDeCessionArrete($jugement->nature_jugement)) {
                continue;
            }

            $reference = 'bodacc_announcements:'.$jugement->id;

            if (RegleDeVente::planAnnule($jugement->date, $resolutions->get($jugement->siren, []))) {
                $annulees[] = $reference;
            } else {
                $ventes[] = self::ligne($siren, Vente::TRIBUNAL, $jugement->date, $reference);
            }
        }

        return [$ventes, $annulees];
    }

    /**
     * @param  Collection<int, Model>  $annonces
     * @return list<array{siren: string, preuve: string, vendue_le: string, reference: string}>
     */
    private static function fonds(Collection $annonces): array
    {
        $cedants = [];

        foreach ($annonces as $annonce) {
            /** @var BodaccScan $annonce */
            $cedant = RegleDeVente::cedantDuFonds($annonce->bodacc_raw ?? [], $annonce->sous_type, $annonce->categorie_vente, $annonce->siren);

            if ($cedant !== null) {
                $cedants[$annonce->id] = $cedant;
            }
        }

        if ($cedants === []) {
            return [];
        }

        $radiations = BodaccScan::query()
            ->where('type_annonce', 'radiation')
            ->whereIn('siren', array_unique($cedants))
            ->get(['siren', 'date_publication'])
            ->groupBy('siren')
            ->map(fn (Collection $lignes): array => $lignes->pluck('date_publication')->all());

        $ventes = [];

        foreach ($annonces as $annonce) {
            $cedant = $cedants[$annonce->id] ?? null;

            if ($cedant !== null && RegleDeVente::radiationSuit($annonce->date_publication, $radiations->get($cedant, []))) {
                $ventes[] = self::ligne($cedant, Vente::FONDS, $annonce->date_publication, 'bodacc_scan:'.$annonce->id);
            }
        }

        return $ventes;
    }

    /**
     * @return array{siren: string, preuve: string, vendue_le: string, reference: string}
     */
    private static function ligne(string $siren, string $preuve, CarbonInterface $le, string $reference): array
    {
        return ['siren' => $siren, 'preuve' => $preuve, 'vendue_le' => $le->toDateString(), 'reference' => $reference];
    }
}
