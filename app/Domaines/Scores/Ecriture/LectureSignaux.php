<?php

namespace App\Domaines\Scores\Ecriture;

use App\Domaines\Procedures\Regles\EtatProcedure;
use App\Domaines\Scores\Regles\EntrepriseALaDate;
use App\Domaines\Scores\Regles\Signaux\AgeDuDirigeant;
use App\Domaines\Scores\Regles\Signaux\Anciennete;
use App\Domaines\Scores\Regles\Signaux\ChangementDeCapital;
use App\Domaines\Scores\Regles\Signaux\ChangementDeSiege;
use App\Domaines\Scores\Regles\Signaux\ChangementsDeDirection;
use App\Domaines\Scores\Regles\Signaux\DernierExercice;
use App\Domaines\Scores\Regles\Signaux\DissolutionAmiable;
use App\Domaines\Scores\Regles\Signaux\EffectifALaDate;
use App\Domaines\Scores\Regles\Signaux\Modification;
use App\Domaines\Scores\Regles\Signaux\RetardDeDepot;
use App\Domaines\Scores\Regles\Signaux\SecteurNaf;
use App\Domaines\Scores\Regles\SocieteDeDetention;
use App\Models\BodaccAnnouncement;
use App\Models\BodaccScan;
use App\Models\Company;
use App\Models\CompanyOfficer;
use App\Models\DepotComptes;
use App\Models\FinancialData;
use App\Models\HistoriqueTrancheEffectif;
use App\Models\SireneEntreprise;
use App\Models\Vente;
use App\Services\NafService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Seul code qui lit la base pour les signaux : tout ce que l'on sait de chaque SIREN à une date,
 * sans aucune donnée datée après elle (ADR-016). La même lecture sert la mesure, le score et sa
 * vérification ; les règles de `Regles/Signaux/` ne reçoivent que les valeurs lues ici.
 */
final class LectureSignaux
{
    /**
     * @param  list<string>  $sirens
     * @return array<string, EntrepriseALaDate> une entrée par SIREN demandé
     */
    public static function lire(array $sirens, CarbonImmutable $au): array
    {
        if ($sirens === []) {
            return [];
        }

        $entreprises = Company::query()->whereIn('siren', $sirens)->get(['id', 'siren', 'creation_date', 'naf_code', 'legal_form', 'fermee_le'])->keyBy('siren');
        $stock = SireneEntreprise::query()->whereIn('siren', $sirens)->get(['siren', 'date_creation', 'categorie_juridique', 'code_naf'])->keyBy('siren');
        $mandats = CompanyOfficer::query()->whereIn('siren', $sirens)->whereNotNull('dirigeants_source')->get()->groupBy('siren');
        $modifications = self::modifications($sirens, $au);
        $exercices = FinancialData::query()->whereIn('siren', $sirens)->whereDate('fiscal_year_end', '<=', $au)->get()->groupBy('siren');
        $depots = DepotComptes::query()->whereIn('siren', $sirens)->whereDate('date_parution', '<=', $au)->whereNotNull('date_cloture')->get()->groupBy('siren');
        $historique = HistoriqueTrancheEffectif::query()
            ->whereIn('siren', $sirens)
            ->where('debut_le', '<=', $au->endOfDay())
            ->where(fn ($ligne) => $ligne->whereNull('fin_le')->orWhere('fin_le', '>', $au->subMonths(Modification::FENETRE_EN_MOIS)->endOfDay()))
            ->get()
            ->groupBy('siren');
        $annonces = BodaccAnnouncement::query()->whereIn('siren', $sirens)->where('famille_avis', 'collective')->whereDate('date', '<=', $au)->get()->groupBy('siren');
        $ventes = Vente::query()->whereIn('siren', $sirens)->whereDate('vendue_le', '<=', $au)->get()->groupBy('siren');
        $naf = resolve(NafService::class);

        $lues = [];

        foreach ($sirens as $siren) {
            $entreprise = $entreprises->get($siren);
            $unite = $stock->get($siren);
            $exercicesDuSiren = $exercices->get($siren, collect());
            $dernier = DernierExercice::avant($exercicesDuSiren, $au);
            $historiqueDuSiren = $historique->get($siren, collect());
            $mandatsDuSiren = $mandats->get($siren, collect());
            $modificationsDuSiren = $modifications->get($siren, collect());
            $etat = EtatProcedure::calculer($annonces->get($siren, collect()));
            $principal = AgeDuDirigeant::principal($mandatsDuSiren, $au);
            $creationDuStock = self::date($unite?->date_creation);
            $creation = Anciennete::enAnnees([$entreprise?->creation_date, $creationDuStock], $au);
            $codeNaf = $entreprise?->naf_code ?? $unite?->code_naf;

            $lues[$siren] = new EntrepriseALaDate(
                siren: $siren,
                enActivite: self::enActivite($entreprise, $unite, $au),
                procedureEtat: $etat->valeur,
                procedureType: $etat->type,
                societeDeDetention: SocieteDeDetention::est($entreprise?->legal_form ?? $unite?->categorie_juridique, $codeNaf),
                tranche: EffectifALaDate::tranche($historiqueDuSiren, $au),
                baisseDEffectif: EffectifALaDate::baisse($historiqueDuSiren, $au),
                chiffreAffaires: $dernier?->revenue,
                resultat: $dernier?->profit,
                age: AgeDuDirigeant::a($mandatsDuSiren, $au),
                changementsDeDirection: ChangementsDeDirection::sur24Mois($mandatsDuSiren, $modificationsDuSiren, $au),
                retardDeDepotEnMois: RetardDeDepot::mois([
                    ...$exercicesDuSiren->pluck('fiscal_year_end')->filter()->all(),
                    ...$depots->get($siren, collect())->pluck('date_cloture')->all(),
                ], $au),
                anciennete: $creation,
                famille: SecteurNaf::famille($naf, $codeNaf),
                dissolutionAmiable: DissolutionAmiable::a($modificationsDuSiren, $au),
                changementDeCapital: ChangementDeCapital::a($modificationsDuSiren, $au),
                changementDeSiege: ChangementDeSiege::a($modificationsDuSiren, $au),
                ventes: $ventes->get($siren, collect())->pluck('vendue_le')->all(),
                modifications: $modificationsDuSiren->values()->all(),
                dirigeantPrincipal: $principal,
                dernierExercice: $dernier,
            );
        }

        return $lues;
    }

    /**
     * En activité : ni fermée ni créée après la date, et connue du stock SIRENE (qui ne garde que les unités
     * actives) ou fermée depuis seulement, selon `companies`.
     */
    private static function enActivite(?Company $entreprise, ?SireneEntreprise $unite, CarbonImmutable $au): bool
    {
        $creation = $entreprise?->creation_date ?? self::date($unite?->date_creation);
        $fermee = $entreprise?->fermee_le;

        if ($fermee !== null && $fermee->toDateString() <= $au->toDateString()) {
            return false;
        }

        if ($creation !== null && $creation->toDateString() > $au->toDateString()) {
            return false;
        }

        return $unite !== null || $fermee !== null;
    }

    private static function date(?string $date): ?CarbonImmutable
    {
        return $date === null ? null : CarbonImmutable::parse($date);
    }

    /**
     * @param  list<string>  $sirens
     * @return Collection<string, Collection<int, Modification>>
     */
    private static function modifications(array $sirens, CarbonImmutable $au): Collection
    {
        return BodaccScan::query()
            ->whereIn('siren', $sirens)
            ->where('type_annonce', 'modification')
            ->whereDate('date_publication', '<=', $au)
            ->whereDate('date_publication', '>', $au->subMonths(Modification::FENETRE_EN_MOIS))
            ->get(['siren', 'date_publication', 'bodacc_raw'])
            ->map(fn (BodaccScan $annonce): array => [
                'siren' => $annonce->siren,
                'modification' => new Modification($annonce->date_publication, self::texteDesModifications($annonce->bodacc_raw)),
            ])
            ->groupBy('siren')
            ->map(fn (Collection $lignes): Collection => $lignes->pluck('modification'));
    }

    /**
     * @param  array<string, mixed>|null  $brut
     */
    private static function texteDesModifications(?array $brut): string
    {
        $texte = $brut['fields']['modificationsgenerales'] ?? '';

        return mb_strtolower(is_string($texte) ? $texte : (string) json_encode($texte, JSON_UNESCAPED_UNICODE));
    }
}
