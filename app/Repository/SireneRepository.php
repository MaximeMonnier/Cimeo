<?php

namespace App\Repository;

use App\Services\NafService;
use App\Support\CacheKeys;
use App\Support\TrancheEffectif;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Module « Entreprises actives » — lecture de la table de référence SIRENE.
 *
 * `sirene_entreprises` est une table de RÉFÉRENCE reconstruite par import mensuel,
 * pas un agrégat de l'activité de la plateforme : aucun score, aucun signal, aucune
 * jointure avec `companies`. Elle décrit le marché tel que l'INSEE le publie.
 *
 * Comme `vendeur_potentiels`, elle n'a volontairement PAS de modèle Eloquent :
 * c'est une table de données de référence, lue via `DB::table`.
 *
 * Deux pièges de performance sur 4,3 M de lignes (PATTERNS.md §6) :
 *
 * ⚠️ Le paginateur est construit À LA MAIN : `paginate()` compte les lignes à chaque appel, soit
 *    un parcours de 4,3 M de lignes à CHAQUE chargement sans filtre. Le total est donc caché quand
 *    aucun filtre n'est posé, et compté normalement sinon (le filtre rend le comptage sélectif).
 *
 * ⚠️ Le tri PAR DÉFAUT (`date_creation`, index `(date_creation)`) n'a AUCUNE garde
 *    « valeurs manquantes en fin » en tête d'ORDER BY, qui rendrait l'index inutilisable. C'est
 *    possible car la colonne est renseignée à 100 %. Même raisonnement pour `raison_sociale` et
 *    `famille`, également pleines : leur garde a été retirée et leur index créé (migration
 *    `2026_08_14_000004`, OPT-EA1) — tris passés de 4,5–6,2 s à 1–2 ms. Seules `ville` (21,9 % de
 *    vides) et `forme_juridique` (0,48 %) gardent la leur, et acceptent le filesort : arbitrage
 *    de la Technique 6 pour un tri déclenché au clic.
 */
class SireneRepository
{
    public function __construct(private NafService $naf) {}

    /** Colonnes de tri autorisées → colonne SQL réelle. */
    private const SORTABLE = [
        'raison_sociale'  => 'raison_sociale',
        'date_creation'   => 'date_creation',
        'effectif_approx' => 'effectif_approx',
        'ville'           => 'ville',
        'famille'         => 'famille',
        'forme_juridique' => 'forme_juridique',
    ];

    /**
     * Tris dont les valeurs manquantes doivent être poussées en fin dans les deux sens.
     *
     * ⚠️ N'y mettre une colonne QUE si elle a réellement des valeurs manquantes. La garde
     * s'écrit en tête de l'`ORDER BY` et rend alors tout index sur la colonne inutilisable
     * (`PATTERNS.md` §6 Technique 6) : sur une colonne pleine, elle ne protège de rien et
     * coûte un tri manuel de 4,3 M de lignes.
     * Mesuré sur le stock d'août 2026 : `raison_sociale` et `famille` sont remplies à
     * **100,00 %** — elles ont été retirées d'ici, ce qui rend leurs index utilisables
     * (6 206 ms → quelques ms). `ville` (21,9 % de vides) et `forme_juridique` (0,48 %)
     * en ont besoin ; à revérifier après chaque import si ces taux changent.
     */
    private const NEEDS_MISSING_LAST = ['ville', 'forme_juridique'];

    /**
     * Sentinelle du filtre « catégorie » désignant les entreprises SANS catégorie INSEE.
     *
     * ⚠️ Ce n'est pas une valeur de la colonne : c'est un code d'interface qui se traduit en
     * `IS NULL`. Il ne peut entrer en collision avec PME / ETI / GE, seules valeurs réelles.
     * Miroir de la règle `categorie_entreprise.*` d'`EntreprisesActivesRequest` et de la
     * constante `CATEGORIES` d'`ModuleEntreprisesActives/Index.tsx`.
     */
    public const CATEGORIE_NON_RENSEIGNEE = 'NC';

    private const CACHE_TTL = 86400; // 24 h — le contenu ne bouge qu'à l'import mensuel

    /**
     * Liste paginée filtrée.
     *
     * @param array $filters famille[], departement[], naf[], search,
     *                       effectif_min, effectif_max, categorie_entreprise[],
     *                       creee_apres, sort_by, sort_dir
     */
    public function getEntreprisesActives(array $filters, int $perPage = 25, int $page = 1): LengthAwarePaginator
    {
        $query = $this->buildQuery($filters);

        $total = $this->countFor($filters, $query);

        $rows = (clone $query)
            ->select([
                'siren', 'raison_sociale', 'sigle', 'forme_juridique', 'categorie_juridique',
                'code_naf', 'famille', 'date_creation', 'tranche_effectif', 'effectif_approx',
                'categorie_entreprise', 'adresse', 'code_postal', 'ville', 'departement',
                'enseigne', 'economie_sociale', 'societe_mission',
            ]);

        $this->applySort($rows, $filters);

        $items = $rows->forPage($page, $perPage)->get()->map(fn ($r) => [
            'siren'                => $r->siren,
            'raison_sociale'       => $r->raison_sociale,
            'sigle'                => $r->sigle,
            'forme_juridique'      => $r->forme_juridique,
            'code_naf'             => $r->code_naf,
            'famille'              => $r->famille,
            'date_creation'        => $r->date_creation,
            'tranche_effectif'     => $r->tranche_effectif,
            // Libellé lisible (« 20 à 49 salariés ») plutôt que le code INSEE brut.
            'effectif_label'       => TrancheEffectif::label($r->tranche_effectif),
            'effectif_approx'      => $r->effectif_approx !== null ? (int) $r->effectif_approx : null,
            'categorie_entreprise' => $r->categorie_entreprise,
            'adresse'              => $r->adresse,
            'code_postal'          => $r->code_postal,
            'ville'                => $r->ville,
            'departement'          => $r->departement,
            'enseigne'             => $r->enseigne,
            'economie_sociale'     => (bool) $r->economie_sociale,
            'societe_mission'      => (bool) $r->societe_mission,
        ])->all();

        return new Paginator($items, $total, $perPage, $page, [
            'path'     => Paginator::resolveCurrentPath(),
            'pageName' => 'page',
        ]);
    }

    /**
     * Fiche de détail — une entreprise, toutes ses colonnes.
     *
     * Lecture sur l'index unique `siren` : mesurée **0,4 ms**, aucun cache nécessaire (et une
     * clé par SIREN sur 4,3 M de valeurs coûterait plus qu'elle ne rapporterait).
     *
     * Renvoie les colonnes que la liste n'affiche pas — adresse complète, SIRET, `code_naf_25`,
     * `annee_effectif`, `categorie_juridique`, `nic_siege`, `date_derniere_maj` : elles sont déjà
     * sur la ligne, les lire ne coûte rien de plus.
     *
     * ⚠️ `annee_effectif` accompagne TOUJOURS l'effectif. La tranche est millésimée par l'INSEE :
     * un effectif déclaré en 2023 lu sur une fiche de 2026 doit dire de quelle année il parle.
     *
     * ⚠️ Aucune donnée dérivée du scoring ici, ni jointure avec `companies` — ce repository décrit
     * le marché, il ne le qualifie pas. La passerelle vers les modules qui qualifient vit dans
     * `CompanyRepository::getPlatformPresence()`, appelée séparément par le contrôleur.
     */
    public function getEntrepriseActive(string $siren): ?array
    {
        $r = DB::table('sirene_entreprises')->where('siren', $siren)->first();

        if (! $r) {
            return null;
        }

        return [
            'siren'                => $r->siren,
            'raison_sociale'       => $r->raison_sociale,
            'sigle'                => $r->sigle,
            'enseigne'             => $r->enseigne,
            'forme_juridique'      => $r->forme_juridique,
            'categorie_juridique'  => $r->categorie_juridique,
            'code_naf'             => $r->code_naf,
            'code_naf_25'          => $r->code_naf_25,
            'famille'              => $r->famille,
            'date_creation'        => $r->date_creation,
            'tranche_effectif'     => $r->tranche_effectif,
            // Libellé lisible (« 20 à 49 salariés ») — le code INSEE n'est pas un nombre de salariés.
            'effectif_label'       => TrancheEffectif::label($r->tranche_effectif),
            'effectif_approx'      => $r->effectif_approx !== null ? (int) $r->effectif_approx : null,
            'annee_effectif'       => $r->annee_effectif !== null ? (int) $r->annee_effectif : null,
            'categorie_entreprise' => $r->categorie_entreprise,
            'est_employeur'        => (bool) $r->est_employeur,
            'economie_sociale'     => (bool) $r->economie_sociale,
            'societe_mission'      => (bool) $r->societe_mission,
            'siret'                => $r->siret,
            'nic_siege'            => $r->nic_siege,
            'adresse'              => $r->adresse,
            'code_postal'          => $r->code_postal,
            'ville'                => $r->ville,
            'code_commune'         => $r->code_commune,
            'departement'          => $r->departement,
            'date_derniere_maj'    => $r->date_derniere_maj,
            'imported_at'          => $r->imported_at ? substr((string) $r->imported_at, 0, 10) : null,
        ];
    }

    /** Construit la requête filtrée (sans tri ni pagination). */
    private function buildQuery(array $filters): Builder
    {
        $query = DB::table('sirene_entreprises');

        if (! empty($filters['famille'])) {
            $query->whereIn('famille', array_values((array) $filters['famille']));
        }

        if (! empty($filters['departement'])) {
            $query->whereIn('departement', $this->expandDepartements((array) $filters['departement']));
        }

        // Codes NAF : la saisie est acceptée avec ou sans point (« 62.01 » et « 6201 »).
        //
        // ⚠️ On normalise la SAISIE, jamais la colonne — règle commune aux trois repositories.
        // Un `REPLACE(code_naf,'.','')` dans le `OR` n'est pas indexable et suffit à faire
        // renoncer MySQL à l'index : mesuré ici **2 034 ms → 16 ms** en le retirant.
        if (! empty($filters['naf'])) {
            $prefixes = array_values(array_filter(array_map(
                fn ($code) => $this->normalizeNaf((string) $code),
                (array) $filters['naf']
            )));

            if ($prefixes) {
                $query->where(function ($q) use ($prefixes) {
                    foreach ($prefixes as $prefixe) {
                        $q->orWhere('code_naf', 'like', addcslashes($prefixe, '\\%_') . '%');
                    }
                });
            }
        }

        // Catégorie d'entreprise (PME / ETI / GE).
        //
        // ⚠️ La sentinelle `NC` sélectionne les entreprises SANS catégorie INSEE. Ce n'est pas
        // un cas marginal : `categorie_entreprise` est NULL sur **1 637 063 lignes (37,9 %)**,
        // et très inégalement selon la forme juridique — 32 % des SAS, 42 % des SARL, **74 % des
        // SA**. Sans cette option, cocher « PME » amputait le marché de 1,6 M d'entreprises sans
        // jamais le dire, et faisait disparaître des SAS que l'utilisateur voyait juste avant.
        if (! empty($filters['categorie_entreprise'])) {
            $cats      = array_values((array) $filters['categorie_entreprise']);
            $wantsNull = in_array(self::CATEGORIE_NON_RENSEIGNEE, $cats, true);
            $known     = array_values(array_diff($cats, [self::CATEGORIE_NON_RENSEIGNEE]));

            $query->where(function ($q) use ($known, $wantsNull) {
                if ($known) {
                    $q->orWhereIn('categorie_entreprise', $known);
                }
                if ($wantsNull) {
                    $q->orWhereNull('categorie_entreprise');
                }
            });
        }

        // Effectif salarié.
        //
        // ⚠️ `effectif_approx = 0` couvre DEUX tranches INSEE — `NN` (non employeur, 3 113 038
        // lignes) et `00` (0 salarié, 50 915) — soit **3 163 953 lignes, 73,3 % de la table**.
        // Elles restent sélectionnables via la tranche « Sans salarié » (`min = max = 0`).
        //
        // ⚠️ La garde `> 0` ne s'applique QUE si aucun minimum n'est posé. C'est elle qui empêche
        // un maximum seul (`effectif_max=7` via l'API) de ramener les millions de lignes à 0 ;
        // mais dès qu'un minimum existe, il s'en charge déjà — et la conserver rendait la tranche
        // « Sans salarié » contradictoire (`<= 0 AND > 0`), donc toujours vide.
        $hasMin = isset($filters['effectif_min']) && $filters['effectif_min'] !== '' && $filters['effectif_min'] !== null;
        $hasMax = isset($filters['effectif_max']) && $filters['effectif_max'] !== '' && $filters['effectif_max'] !== null;

        if ($hasMin) {
            $query->where('effectif_approx', '>=', (int) $filters['effectif_min']);
        }
        if ($hasMax) {
            $query->where('effectif_approx', '<=', (int) $filters['effectif_max']);

            if (! $hasMin) {
                $query->where('effectif_approx', '>', 0);
            }
        }

        if (! empty($filters['creee_apres'])) {
            $query->where('date_creation', '>=', $filters['creee_apres']);
        }

        if (! empty($filters['search'])) {
            $term    = trim((string) $filters['search']);
            $escaped = addcslashes($term, '\\%_');
            $query->where(function ($q) use ($term, $escaped) {
                // Un SIREN se cherche par préfixe (index unique utilisable),
                // un nom par sous-chaîne.
                if (preg_match('/^\d{3,9}$/', $term)) {
                    $q->where('siren', 'like', $escaped . '%');
                } else {
                    $q->where('raison_sociale', 'like', '%' . $escaped . '%')
                      ->orWhere('sigle', 'like', $escaped . '%')
                      ->orWhere('enseigne', 'like', '%' . $escaped . '%');
                }
            });
        }

        return $query;
    }

    /**
     * Codes département acceptés par le filtre, dans le vocabulaire de la colonne.
     *
     * ⚠️ **La Corse a deux vocabulaires.** L'INSEE stocke `2A` et `2B` (13 244 + 12 194 lignes),
     * alors que le reste de la plateforme n'en connaît qu'un seul, `20` : c'est le code canonique
     * des cercles de la carte d'accueil, de `departmentCoordinates` (front) et de
     * `VendeurRepository::listingDeptSql()`, qui fait la même normalisation dans l'autre sens.
     * Sans cette expansion, un filtre venu de la carte sur « 20 » ne renvoie **rien** alors que
     * 25 438 sociétés corses sont en base.
     *
     * Les autres codes traversent inchangés : métropole sur 2 caractères et DOM sur 3 sont déjà
     * écrits pareil des deux côtés. Le dropdown du Module « Entreprises actives », qui envoie
     * `2A`/`2B` tels quels (ils viennent de `getDistinctDepartements()`), continue donc de marcher.
     *
     * @param  array<int, mixed>  $codes
     * @return array<int, string>
     */
    private function expandDepartements(array $codes): array
    {
        $out = [];

        foreach ($codes as $code) {
            $code = strtoupper(trim((string) $code));

            if ($code === '') {
                continue;
            }

            if ($code === '20') {
                $out[] = '2A';
                $out[] = '2B';

                continue;
            }

            $out[] = $code;
        }

        return array_values(array_unique($out));
    }

    /**
     * Remet un code NAF saisi au format INSEE `DD.DDX`, pour que le filtre reste une
     * recherche par préfixe indexable.
     *
     *   « 62 »     → « 62 »      (division seule : pas de point à insérer)
     *   « 6201 »   → « 62.01 »
     *   « 62.01Z » → « 62.01Z »  (déjà au bon format)
     *
     * Retourne null si la saisie ne contient rien d'exploitable.
     */
    private function normalizeNaf(string $code): ?string
    {
        return $this->naf->toCanonical(strtoupper($code));
    }

    /**
     * Total pour la pagination.
     *
     * Sans aucun filtre, le total est celui de la table entière : il ne change
     * qu'à l'import, on le met donc en cache plutôt que de parcourir 4,3 M de
     * lignes à chaque chargement.
     */
    private function countFor(array $filters, Builder $query): int
    {
        if ($this->hasNoFilter($filters)) {
            return Cache::remember(
                CacheKeys::ENTREPRISES_ACTIVES_TOTAL,
                self::CACHE_TTL,
                fn () => DB::table('sirene_entreprises')->count()
            );
        }

        return (clone $query)->count();
    }

    private function hasNoFilter(array $filters): bool
    {
        foreach (['famille', 'departement', 'naf', 'categorie_entreprise', 'search', 'effectif_min', 'effectif_max', 'creee_apres'] as $key) {
            if (isset($filters[$key]) && $filters[$key] !== '' && $filters[$key] !== [] && $filters[$key] !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tri whitelisté.
     *
     * Défaut `date_creation DESC` : c'est le seul tri subi à chaque chargement, il
     * doit rester indexable — donc aucune expression en tête de l'ORDER BY.
     * Les autres tris naissent d'un clic explicite : la garde « valeurs manquantes
     * en fin » y est appliquée dans les deux sens, au prix d'un filesort assumé
     * (PATTERNS.md §6 Technique 6).
     */
    private function applySort(Builder $query, array $filters): void
    {
        $sortBy = (string) ($filters['sort_by'] ?? 'date_creation');
        $dir    = strtolower((string) ($filters['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        if (! isset(self::SORTABLE[$sortBy])) {
            $sortBy = 'date_creation';
        }
        $column = self::SORTABLE[$sortBy];

        if (in_array($sortBy, self::NEEDS_MISSING_LAST, true)) {
            $query->orderByRaw("({$column} IS NULL OR {$column} = '') asc");
        }

        // ⚠️ DEUX règles se cumulent ici, et l'une comme l'autre annule tout index si
        //    on s'en écarte. Vérifier à l'`EXPLAIN` avant de toucher à cette ligne.
        //
        // 1. Le départage porte sur `id`, la CLÉ PRIMAIRE — pas sur `siren`.
        //    InnoDB glisse la clé primaire dans chaque index secondaire : un
        //    `ORDER BY col, id` est donc servi par le simple index `(col)`, sans avoir à
        //    l'élargir. Départager sur `siren`, absent de ces index, force MySQL à trier
        //    les 4,3 M de lignes à la main.
        //    Mesuré (tri par effectif, index déjà en place) : `siren` → `type: ALL`,
        //    `key: NULL`, 4 270 244 lignes, **2 793 ms** · `id` → `type: index`,
        //    index utilisé, 25 lignes, `Backward index scan`, **1 ms**.
        //
        // 2. Le départage suit le SENS du tri principal. Un index composite est ascendant
        //    sur toutes ses colonnes : MySQL ne sait le parcourir à l'envers que si les
        //    sens concordent. Un `col DESC, id ASC` retombe en filesort.
        //    Cf. `PATTERNS.md` §6 Technique 7.
        $query->orderBy($column, $dir)->orderBy('id', $dir);
    }

    /** Familles NAF présentes dans la table (dropdown de filtre). */
    public function getDistinctFamilles(): array
    {
        // ⚠️ Chaque valeur repasse par `resolveFamille()` : pendant la migration libellé → slug,
        //    la table contient les DEUX formes et le dropdown afficherait 20 à 38 entrées dont des
        //    doublons. La normalisation rend cette fenêtre inoffensive (constaté au test : 20
        //    familles au lieu de 19, migration en cours).
        return Cache::remember(CacheKeys::ENTREPRISES_ACTIVES_FAMILLES, self::CACHE_TTL, fn () => collect(
            DB::table('sirene_entreprises')
                ->select('famille')
                ->whereNotNull('famille')
                ->groupBy('famille')
                ->pluck('famille')
        )
            ->map(fn ($f) => $this->naf->resolveFamille((string) $f) ?? $f)
            ->unique()
            ->sort()
            ->values()
            ->all());
    }

    /** Départements présents dans la table (dropdown de filtre). */
    public function getDistinctDepartements(): array
    {
        return Cache::remember(CacheKeys::ENTREPRISES_ACTIVES_DEPARTEMENTS, self::CACHE_TTL, fn () => DB::table('sirene_entreprises')
            ->select('departement')
            ->whereNotNull('departement')
            ->groupBy('departement')
            ->orderBy('departement')
            ->pluck('departement')
            ->all());
    }

    /**
     * Date du dernier import — affichée en clair, la donnée étant un stock mensuel.
     *
     * ⚠️ Lire UNE ligne, pas un `MAX()`. `imported_at` n'est pas indexée : un `MAX()`
     * impose un parcours des 4,3 M de lignes, et cette méthode est appelée à CHAQUE
     * chargement de page. Or l'import vide puis reconstruit intégralement la table en
     * une passe : toutes les lignes portent le même horodatage, la première suffit.
     */
    public function getDerniereMiseAJour(): ?string
    {
        $value = DB::table('sirene_entreprises')->value('imported_at');

        return $value ? substr((string) $value, 0, 10) : null;
    }

    /** Purge les caches dérivés — à appeler après un import. */
    public function forgetCaches(): void
    {
        Cache::forget(CacheKeys::ENTREPRISES_ACTIVES_TOTAL);
        Cache::forget(CacheKeys::ENTREPRISES_ACTIVES_FAMILLES);
        Cache::forget(CacheKeys::ENTREPRISES_ACTIVES_DEPARTEMENTS);
    }
}
