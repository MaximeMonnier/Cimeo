<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Commun\Regles\Empreinte;
use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Domaines\Scores\Regles\MarqueFragile;
use App\Domaines\Scores\Regles\NoteVendeur;
use App\Domaines\Scores\Regles\PopulationVendeur;
use App\Domaines\Scores\Regles\ScoreVendeur;
use App\Domaines\Scores\Regles\Signaux\SignauxPublies;
use App\Models\Company;
use App\Models\CompanyValuation;
use App\Models\Listing;
use App\Models\OpportunityScore;
use App\Models\SireneEntreprise;
use App\Models\VendeurPotentiel;
use App\Models\VendeurScore;
use App\Services\NafService;
use App\Support\CacheKeys;
use App\Support\TrancheEffectif;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Seul code du domaine qui écrit `vendeur_potentiels` et `vendeur_scores` (règle 1 de l'ADR-010, ADR-016 ; l'ancien
 * calcul les écrit encore jusqu'à la bascule, #576) : une ligne par
 * SIREN de la population vendeur, deux tables écrites ensemble. Une société de détention qui entrerait sinon
 * dans la population reste dans `vendeur_potentiels`, marquée `is_patrimonial`, sans note ni ligne de score.
 *
 * Une ligne ne se réécrit que si l'empreinte de ce qu'on y écrirait a changé : elle porte les versions de la
 * population et du barème, et chaque grandeur qui dépend de la date (âge, ancienneté, fenêtres de 24 mois)
 * entre dans la ligne ou dans son détail, donc le temps seul suffit à la faire changer. Un SIREN sorti de la
 * population est retiré des deux tables.
 */
final class Vendeurs
{
    private const FUSEAU = 'Europe/Paris';

    /** Largeur de `vendeur_potentiels.raison_sociale` : un débordement ferait échouer tout l'upsert en mode strict (#296). */
    private const LARGEUR_RAISON_SOCIALE = 255;

    /**
     * Le jour du calcul, à minuit dans le fuseau de l'application, comme les dates lues en base : le fuseau de
     * Paris ne sert qu'à savoir quel jour on est.
     */
    public static function aujourdhui(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now(self::FUSEAU)->toDateString());
    }

    /**
     * Calcule, écrit et retire les vendeurs d'un lot de SIREN, lus à la date `$au`.
     *
     * @param  list<string>  $sirens
     * @return array{ecrites: int, retirees: int} lignes de `vendeur_potentiels` écrites (nouvelles ou changées) et retirées
     */
    public static function calculer(array $sirens, CarbonImmutable $au): array
    {
        $retenues = [];

        foreach (LectureSignaux::lire($sirens, $au) as $siren => $entreprise) {
            // La détention reste : sa ligne est marquée, sans note.
            if (PopulationVendeur::exclusionDe($entreprise, $au, detentionExclue: false) === null) {
                $retenues[(string) $siren] = $entreprise;
            }
        }

        $lignes = self::lignes($retenues, $au);
        $aEcrire = Empreintes::aRecalculer(
            VendeurPotentiel::query(),
            'siren',
            array_map(fn (array $ligne): string => $ligne['potentiel']['empreinte'], $lignes),
        );
        $maintenant = Date::now();

        DB::transaction(function () use ($lignes, $aEcrire, $maintenant): void {
            self::ecrire(array_intersect_key($lignes, array_flip($aEcrire)), $maintenant);
        });

        $retirees = Empreintes::retirer(
            VendeurPotentiel::query()->whereIn('siren', $sirens)->get(['id', 'siren']),
            'siren',
            array_map('strval', array_keys($retenues)),
        );
        VendeurScore::query()->whereIn('siren', array_diff($sirens, self::sirensNotes($lignes)))->delete();

        if ($aEcrire !== []) {
            CacheKeys::changerGenerationScores();
        }

        return ['ecrites' => count($aEcrire), 'retirees' => $retirees];
    }

    /**
     * Retire de `vendeur_potentiels` (et de `vendeur_scores`) les SIREN qui ne sont plus candidats à la date `$au`.
     *
     * @param  Collection<int, VendeurPotentiel>  $lignes  un lot de lignes lues par clé
     * @return int lignes de `vendeur_potentiels` retirées
     */
    public static function retirerLesSortis(Collection $lignes, CarbonImmutable $au): int
    {
        $sirens = $lignes->pluck('siren')->all();
        $restent = [];

        foreach (PopulationALaDate::candidats($au) as $candidats) {
            array_push($restent, ...(clone $candidats)->whereIn('siren', $sirens)->pluck('siren')->all());
        }

        VendeurScore::query()->whereIn('siren', array_diff($sirens, $restent))->delete();

        return Empreintes::retirer($lignes, 'siren', $restent);
    }

    /**
     * Retire les lignes de `vendeur_scores` dont le SIREN n'a plus de note dans `vendeur_potentiels` : celles de l'ancien
     * calcul hors de la population.
     *
     * @param  Collection<int, VendeurScore>  $lignes  un lot de lignes lues par clé
     * @return int lignes retirées
     */
    public static function retirerLesScoresSansVendeur(Collection $lignes): int
    {
        $notes = VendeurPotentiel::query()
            ->whereIn('siren', $lignes->pluck('siren')->all())
            ->whereNotNull('vendeur_score')
            ->pluck('siren')
            ->all();

        return Empreintes::retirer($lignes, 'siren', $notes);
    }

    /**
     * Le détail d'un score tel qu'il s'écrit dans la colonne JSON : un caractère coupé ne fait pas échouer l'écriture
     * de tout le lot, il est remplacé (R53).
     *
     * @param  array<string, mixed>  $details
     */
    public static function detailEnJson(array $details): string
    {
        return json_encode($details, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, EntrepriseALaDate>  $retenues  par SIREN, lues à la date `$au`
     * @return array<string, array{potentiel: array<string, scalar|null>, score: array<string, scalar|null>|null}>
     */
    private static function lignes(array $retenues, CarbonImmutable $au): array
    {
        // Les clés d'un tableau PHP sont des entiers pour un SIREN numérique : liés en entiers, ils feraient ignorer l'index de la colonne.
        $sirens = array_map('strval', array_keys($retenues));
        $entreprises = Company::query()->whereIn('siren', $sirens)->get(['id', 'siren', 'name', 'naf_code', 'postal_code', 'city', 'departement'])->keyBy('siren');
        $stock = SireneEntreprise::query()->whereIn('siren', $sirens)->get(['siren', 'raison_sociale', 'code_naf', 'code_postal', 'ville', 'departement'])->keyBy('siren');
        $reprises = OpportunityScore::query()->whereIn('company_id', $entreprises->pluck('id')->all())->get(['company_id', 'score', 'level'])->keyBy('company_id');
        $valorisations = CompanyValuation::query()->whereIn('siren', $sirens)->get(['siren', 'valuation_median', 'base'])->keyBy('siren');
        $annonces = Listing::query()->whereIn('siren', $sirens)->where('is_active', true)->get(['siren', 'source'])->groupBy('siren');
        $naf = resolve(NafService::class);
        $lignes = [];

        foreach ($retenues as $siren => $entreprise) {
            $siren = (string) $siren;
            $societe = $entreprises->get($siren);
            $unite = $stock->get($siren);
            $sources = $annonces->get($siren, collect())->pluck('source')->all();
            $note = $entreprise->societeDeDetention ? null : ScoreVendeur::noter($entreprise, ScoreVendeur::annonce($sources));
            $publies = SignauxPublies::de($entreprise->modifications, $au);
            $dirigeant = $entreprise->dirigeantPrincipal;
            $sante = MarqueFragile::sante($entreprise->procedureEtat, $entreprise->procedureType, $entreprise->dernierExercice);
            $reprise = $societe === null ? null : $reprises->get($societe->id);
            $valorisation = $valorisations->get($siren);
            $codePostal = self::texte($societe?->postal_code) ?? self::texte($unite?->code_postal);
            $vente = $entreprise->ventes === [] ? null : max(array_map(fn (CarbonInterface $date): string => $date->toDateString(), $entreprise->ventes));

            $potentiel = [
                'siren' => $siren,
                'raison_sociale' => self::borner(self::texte($societe?->name) ?? self::texte($unite?->raison_sociale)),
                'code_naf' => $naf->toCanonical(self::texte($societe?->naf_code) ?? self::texte($unite?->code_naf)),
                'famille' => $entreprise->famille,
                'code_postal' => $codePostal === null ? null : mb_substr($codePostal, 0, 2),
                'ville' => self::texte($societe?->city) ?? self::texte($unite?->ville),
                'departement_carte' => self::texte($societe?->departement) ?? self::texte($unite?->departement),
                'date_naissance_dirigeant' => $dirigeant?->birth_date?->format('Y-m'),
                'age_dirigeant' => $entreprise->age,
                'nom_dirigeant' => $dirigeant?->name,
                'fonction_dirigeant' => $dirigeant?->role,
                'nb_signaux' => $publies->nombre,
                'dernier_signal' => $publies->dernier?->toDateString(),
                'types_signaux' => $publies->types === [] ? null : implode(',', $publies->types),
                'signal_direction' => (int) ($entreprise->changementsDeDirection > 0),
                'signal_capital' => (int) $entreprise->changementDeCapital,
                'signal_siege' => (int) $entreprise->changementDeSiege,
                'en_dissolution' => (int) $entreprise->dissolutionAmiable,
                'company_id' => $societe?->id,
                'health_status' => $sante,
                'effectifs' => $entreprise->tranche === null ? null : TrancheEffectif::approxHeadcount($entreprise->tranche),
                'opportunity_score' => $reprise?->score,
                'opportunity_level' => $reprise?->level,
                'vendeur_score' => $note?->score,
                'vendeur_level' => $note?->niveau,
                'vendeur_confidence' => $note?->confiance,
                'valuation_median' => $valorisation?->valuation_median,
                'has_active_listing' => (int) ($sources !== []),
                'has_official_listing' => (int) (ScoreVendeur::annonce($sources) === ScoreVendeur::ANNONCE_OFFICIELLE),
                'is_patrimonial' => (int) $entreprise->societeDeDetention,
                'fragile' => (int) MarqueFragile::estFragile($sante),
                'a_vendu_le' => $vente,
                'base_valorisation' => $valorisation?->base,
            ];

            $detail = $note === null ? null : self::detailEnJson($note->details);
            $potentiel['empreinte'] = Empreinte::de([PopulationVendeur::VERSION, ScoreVendeur::VERSION, ...array_values($potentiel), $detail, $note?->recommandation]);

            $lignes[$siren] = ['potentiel' => $potentiel, 'score' => $note === null ? null : self::ligneDeScore($siren, $note, $detail ?? '', $potentiel['empreinte'])];
        }

        return $lignes;
    }

    /**
     * @return array<string, scalar|null>
     */
    private static function ligneDeScore(string $siren, NoteVendeur $note, string $detail, string $empreinte): array
    {
        return [
            'siren' => $siren,
            'score' => $note->score,
            'level' => $note->niveau,
            'confidence' => $note->confiance,
            'details' => $detail,
            'recommendation' => $note->recommandation,
            'empreinte' => $empreinte,
        ];
    }

    /**
     * Les lignes à écrire, dans les deux tables. Un SIREN devenu société de détention perd sa ligne de score. La date
     * du calcul n'entre pas dans l'empreinte : elle ne dit que quand on a écrit.
     *
     * @param  array<string, array{potentiel: array<string, scalar|null>, score: array<string, scalar|null>|null}>  $lignes
     */
    private static function ecrire(array $lignes, DateTimeInterface $maintenant): void
    {
        if ($lignes === []) {
            return;
        }

        $potentiels = array_map(fn (array $ligne): array => $ligne['potentiel'] + ['rebuilt_at' => $maintenant], array_values($lignes));
        $scores = array_values(array_filter(array_map(fn (array $ligne): ?array => $ligne['score'] === null ? null : $ligne['score'] + ['calculated_at' => $maintenant], $lignes)));

        VendeurPotentiel::query()->upsert($potentiels, ['siren'], array_keys(array_diff_key($potentiels[0], ['siren' => 0])));

        if ($scores !== []) {
            // `created_at` est posé à la création seulement : il n'est pas dans les colonnes mises à jour (R54).
            VendeurScore::query()->upsert($scores, ['siren'], array_keys(array_diff_key($scores[0], ['siren' => 0])));
        }
    }

    /**
     * @param  array<string, array{potentiel: array<string, scalar|null>, score: array<string, scalar|null>|null}>  $lignes
     * @return list<string> les SIREN qui ont une note
     */
    private static function sirensNotes(array $lignes): array
    {
        return array_map('strval', array_keys(array_filter($lignes, fn (array $ligne): bool => $ligne['score'] !== null)));
    }

    private static function texte(?string $valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : $valeur;
    }

    private static function borner(?string $valeur): ?string
    {
        return $valeur === null ? null : mb_substr($valeur, 0, self::LARGEUR_RAISON_SOCIALE);
    }
}
