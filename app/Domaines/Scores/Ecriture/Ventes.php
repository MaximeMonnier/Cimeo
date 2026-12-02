<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Procedures\Regles\LectureAnnonce;
use App\Domaines\Scores\Regles\Vente as RegleDeVente;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use App\Models\MaNews;
use App\Models\Vente;
use App\Support\CacheKeys;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Seul code qui écrit la table `ventes` (règle 1 de l'ADR-010, ADR-016) : une ligne par preuve publiée,
 * `reference` donnant la table et la clé de la preuve. Chaque lot de sources est comparé aux ventes qu'il a
 * déjà écrites : une vente nouvelle ou changée s'écrit, une vente qui ne se prouve plus (article devenu non
 * pertinent, plan de cession résolu, SIREN changé) est retirée, une vente inchangée ne compte pas. Un lot
 * qui change des ventes change la génération des scores.
 */
final class Ventes
{
    /** Les phases de l'écriture, dans l'ordre. */
    public const PREUVES = [Vente::PRESSE, Vente::TRIBUNAL, Vente::FONDS];

    /** Table de la source de chaque preuve, en tête de `reference`. */
    private const SOURCES = [Vente::PRESSE => 'ma_news', Vente::TRIBUNAL => 'bodacc_announcements', Vente::FONDS => 'bodacc_scan'];

    /**
     * Toutes les sources qui peuvent prouver une vente, ou l'avoir prouvée : la règle tranche ensuite, et
     * une source qui ne prouve plus rien retire sa vente.
     *
     * @return Builder<Model>
     */
    public static function requete(string $preuve): Builder
    {
        return match ($preuve) {
            Vente::PRESSE => MaNews::query()->whereNotNull('date_publication'),
            Vente::TRIBUNAL => BodaccAnnouncement::query()
                ->where('famille_avis', 'collective')
                ->where('nature_jugement', 'like', 'Jugement arr_tant un plan de cession%')
                ->whereNotNull('date'),
            Vente::FONDS => BodaccScan::query()
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('date_publication'),
            default => throw new InvalidArgumentException("Preuve de vente inconnue : {$preuve}"),
        };
    }

    /**
     * @param  Collection<int, Model>  $lignes  un lot de `requete($preuve)`
     * @return int lignes de `ventes` écrites, changées ou retirées
     */
    public static function ecrire(string $preuve, Collection $lignes): int
    {
        $voulues = [];

        foreach (match ($preuve) {
            Vente::PRESSE => self::presse($lignes),
            Vente::TRIBUNAL => self::tribunal($lignes),
            Vente::FONDS => self::fonds($lignes),
            default => throw new InvalidArgumentException("Preuve de vente inconnue : {$preuve}"),
        } as $vente) {
            $voulues[$vente['siren'].'|'.$vente['reference']] = $vente;
        }

        $existantes = Vente::query()
            ->where('preuve', $preuve)
            ->whereIn('reference', $lignes->map(fn (Model $ligne): string => self::reference($preuve, $ligne))->all())
            ->get(['id', 'siren', 'reference', 'vendue_le'])
            ->keyBy(fn (Vente $vente): string => $vente->siren.'|'.$vente->reference);

        $retirees = $existantes->diffKeys($voulues)->modelKeys();
        $aEcrire = array_values(array_filter(
            $voulues,
            fn (array $vente, string $cle): bool => $existantes->get($cle)?->vendue_le->toDateString() !== $vente['vendue_le'],
            ARRAY_FILTER_USE_BOTH,
        ));

        if ($retirees !== []) {
            Vente::query()->whereKey($retirees)->delete();
        }

        if ($aEcrire !== []) {
            Vente::query()->upsert($aEcrire, ['siren', 'preuve', 'reference'], ['vendue_le']);
        }

        $changees = count($retirees) + count($aEcrire);

        // Dès ce lot : un passage interrompu plus loin a déjà changé des ventes.
        if ($changees > 0) {
            CacheKeys::changerGenerationScores();
        }

        return $changees;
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
                $ventes[] = self::ligne((string) LectureAnnonce::sirenDeNeufChiffres($article->siren), Vente::PRESSE, $article->date_publication, $article);
            }
        }

        return $ventes;
    }

    /**
     * @param  Collection<int, Model>  $jugements
     * @return list<array{siren: string, preuve: string, vendue_le: string, reference: string}> les plans arrêtés que leur résolution n'annule pas
     */
    private static function tribunal(Collection $jugements): array
    {
        $resolutions = BodaccAnnouncement::query()
            ->whereIn('siren', $jugements->pluck('siren')->filter()->unique()->all())
            ->where('content', 'like', '%solution du plan de cession%')
            ->get(['siren', 'date', 'content'])
            ->filter(fn (BodaccAnnouncement $annonce): bool => RegleDeVente::resolutionDuPlan($annonce->content))
            ->groupBy('siren')
            ->map(fn (Collection $annonces): array => $annonces->pluck('date')->all());

        $ventes = [];

        foreach ($jugements as $jugement) {
            /** @var BodaccAnnouncement $jugement */
            $siren = LectureAnnonce::sirenDeNeufChiffres($jugement->siren);

            if ($siren !== null
                && RegleDeVente::planDeCessionArrete($jugement->nature_jugement)
                && ! RegleDeVente::planAnnule($jugement->date, $resolutions->get($jugement->siren, []))) {
                $ventes[] = self::ligne($siren, Vente::TRIBUNAL, $jugement->date, $jugement);
            }
        }

        return $ventes;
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
                $ventes[] = self::ligne($cedant, Vente::FONDS, $annonce->date_publication, $annonce);
            }
        }

        return $ventes;
    }

    private static function reference(string $preuve, Model $source): string
    {
        return self::SOURCES[$preuve].':'.$source->getKey();
    }

    /**
     * @return array{siren: string, preuve: string, vendue_le: string, reference: string}
     */
    private static function ligne(string $siren, string $preuve, CarbonInterface $le, Model $source): array
    {
        return ['siren' => $siren, 'preuve' => $preuve, 'vendue_le' => $le->toDateString(), 'reference' => self::reference($preuve, $source)];
    }
}
