<?php

namespace App\Repository;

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

    /** Construit la requête filtrée (sans tri ni pagination). */
    private function buildQuery(array $filters): Builder
    {
        $query = DB::table('sirene_entreprises');

        if (! empty($filters['famille'])) {
            $query->whereIn('famille', array_values((array) $filters['famille']));
        }

        if (! empty($filters['departement'])) {
            $query->whereIn('departement', array_map(
                fn ($d) => strtoupper(trim((string) $d)),
                (array) $filters['departement']
            ));
        }

        // Codes NAF : la saisie est acceptée avec ou sans point (« 62.01 » et « 6201 »).
        //
        // ⚠️ On normalise la SAISIE, jamais la colonne. `CompanyRepository` et
        // `VendeurRepository` testent `REPLACE(code_naf, '.', '') LIKE ?` en plus du LIKE
        // direct : cette branche n'est pas indexable, et sa seule présence dans le `OR`
        // fait renoncer MySQL à l'index (`EXPLAIN` : `type=ALL`) — 2 034 ms mesurées ici.
        // Comme `code_naf` est toujours stocké au format INSEE `DD.DDX`, remettre le point
        // dans la saisie suffit, et le `LIKE 'préfixe%'` redevient une recherche par index.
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

        if (! empty($filters['categorie_entreprise'])) {
            $query->whereIn('categorie_entreprise', array_values((array) $filters['categorie_entreprise']));
        }

        // ⚠️ Garde `> 0` : effectif_approx = 0 signifie « non renseigné » sur 73 % des
        // lignes (unités non employeuses). Sans elle, la tranche basse ramènerait des
        // millions d'entreprises dont on ne sait rien. Même convention que
        // VendeurRepository::getVendeursPotentiels.
        if (isset($filters['effectif_min']) && $filters['effectif_min'] !== '' && $filters['effectif_min'] !== null) {
            $query->where('effectif_approx', '>=', (int) $filters['effectif_min']);
        }
        if (isset($filters['effectif_max']) && $filters['effectif_max'] !== '' && $filters['effectif_max'] !== null) {
            $query->where('effectif_approx', '<=', (int) $filters['effectif_max'])
                  ->where('effectif_approx', '>', 0);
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
        $brut = strtoupper(str_replace('.', '', trim($code)));

        if ($brut === '') {
            return null;
        }

        return strlen($brut) <= 2 ? $brut : substr($brut, 0, 2) . '.' . substr($brut, 2);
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
        return Cache::remember(CacheKeys::ENTREPRISES_ACTIVES_FAMILLES, self::CACHE_TTL, fn () => DB::table('sirene_entreprises')
            ->select('famille')
            ->whereNotNull('famille')
            ->groupBy('famille')
            ->orderBy('famille')
            ->pluck('famille')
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
