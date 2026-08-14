<?php

namespace App\Repository;

use App\Services\NafService;
use App\Support\CacheKeys;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class VendeurRepository
{
    /**
     * TTL du cache du jeu de base des acquéreurs (page Acquereurs — OPT-V4).
     * 90 min ≥ 3× l'intervalle du cron `vendeur:warm-acquereurs` (30 min) → le cold
     * path (~12 s/an de scan JSON `bodacc_raw`) ne réapparaît jamais entre deux
     * réchauffages, même si un cycle est manqué. Cf. OPTIMISATION.md §19.
     */
    private const ACQUEREURS_TTL = 5400;

    /** Années couvertes par la page Acquereurs (vues par défaut réchauffées). */
    private const ACQUEREURS_YEARS = [2024, 2025];

    private string $familleSql;

    public function __construct(private NafService $nafService)
    {
        $this->familleSql = $nafService->buildFamilleSQL('code_naf', withDot: true);
    }

    // =========================================================================
    // Dashboard
    // =========================================================================

    /**
     * Stats rapides du Module Vendeur (page Dashboard).
     *
     * ⚡ OPT-V3 (OPTIMISATION.md §18) : les 4 agrégats lourds (total_vendeurs + signaux
     * direction/capital/siège) sont lus sur la table précalculée `vendeur_potentiels`
     * (1 ligne/SIREN, mêmes flags `signal_*` figés au rebuild avec la classification
     * identique à l'ancienne requête) — une simple passe COUNT/SUM (~320 ms) remplace
     * l'agrégation `bodacc_scan` 24 mois + JSON_EXTRACT + LEFT JOIN cédants (~16,7 s).
     * Le cache (TTL 26 h) est réchauffé hors requête HTTP par `vendeur:rebuild-potentiels`
     * (cron 00:45) → l'utilisateur ne subit jamais le cold path. Cf. OPT-V1/V2 (§10/§11).
     */
    public function getStats(): array
    {
        return Cache::remember('vendeur.stats.v5', 93600, function () {
            // Total + signaux par type — lecture directe de la table précalculée.
            // Identité garantie : COUNT(*) = population `modification` 24 mois hors cédants
            // (= total_vendeurs) ; SUM(signal_*) = nb de SIRENs ayant au moins une modification
            // du type correspondant (mêmes patterns LIKE que le rebuild — cf. OPT-V2 §11).
            $row = DB::selectOne("
                SELECT
                    COUNT(*)               AS total_vendeurs,
                    SUM(signal_direction)  AS avec_changement_direction,
                    SUM(signal_capital)    AS avec_modification_capital,
                    SUM(signal_siege)      AS avec_changement_siege
                FROM vendeur_potentiels
            ");

            // Compte les SIRENs distincts en cession_fonds — JSON_EXTRACT listepersonnes retiré
            // (résultat identique à froid : 79015, mais 18× plus rapide : 1646ms → 90ms).
            $nbAcq = DB::table('bodacc_scan')
                ->whereIn('scan_year', [2024, 2025])
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('siren')
                ->where('siren', '!=', '')
                ->distinct()
                ->count('siren');

            // Comptages sur vendeur_scores (table légère — 1 ligne par SIREN)
            $scoreRow = DB::selectOne("
                SELECT
                    COUNT(*) AS nb_scores,
                    SUM(level = 'tres_probable') AS nb_tres_probable
                FROM vendeur_scores
            ");

            // Signaux de cession explicites — UNION ALL : 1 aller-retour MySQL
            $rows = DB::select("
                SELECT 'annonces_actives' AS k, COUNT(*) AS v FROM listings WHERE is_active = 1
                UNION ALL
                SELECT 'en_vente',  COUNT(*) FROM listings WHERE is_active = 1 AND siren IS NOT NULL
                UNION ALL
                SELECT 'presse_ma', COUNT(*) FROM ma_news WHERE is_relevant = 1
            ");
            $signauxExplicites = collect($rows)->pluck('v', 'k')->map(fn ($v) => (int) $v)->all();

            $total = (int) ($row->total_vendeurs ?? 0);

            return [
                'total_vendeurs'            => $total,
                'avec_changement_direction' => (int) ($row->avec_changement_direction ?? 0),
                'avec_modification_capital' => (int) ($row->avec_modification_capital ?? 0),
                'avec_changement_siege'     => (int) ($row->avec_changement_siege ?? 0),
                'nb_acquereurs'             => $nbAcq,
                'pct_direction'             => $total > 0 ? round(($row->avec_changement_direction / $total) * 100, 1) : 0.0,
                'pct_capital'               => $total > 0 ? round(($row->avec_modification_capital / $total) * 100, 1) : 0.0,
                'pct_siege'                 => $total > 0 ? round(($row->avec_changement_siege / $total) * 100, 1) : 0.0,
                'nb_scores'                 => (int) ($scoreRow->nb_scores ?? 0),
                'nb_tres_probable'          => (int) ($scoreRow->nb_tres_probable ?? 0),
                // Signaux de cession explicites (listings + presse M&A)
                'nb_annonces_actives'       => $signauxExplicites['annonces_actives'] ?? 0,
                'nb_en_vente'               => $signauxExplicites['en_vente'] ?? 0,
                'nb_presse_ma'              => $signauxExplicites['presse_ma'] ?? 0,
            ];
        });
    }

    /**
     * Top N vendeurs potentiels par nb de signaux (pour le Dashboard).
     *
     * ⚡ OPT-V3 (OPTIMISATION.md §18) : lecture directe de la table précalculée
     * `vendeur_potentiels` — `ORDER BY nb_signaux DESC LIMIT N` via l'index couvrant
     * `(nb_signaux, siren)` (backward index scan, `Using index`, ~19 ms) remplace
     * l'agrégation `bodacc_scan` 24 mois + GROUP BY + `attachOpportunityData` +
     * `attachVendeurScoreData` (~18,3 s). Tous les champs (raison_sociale, scores M&A
     * et vendeur, niveaux…) sont déjà figés dans la table au rebuild. Le tie-break
     * implicite `siren DESC` (backward scan) rend l'ordre déterministe à `nb_signaux`
     * égal (l'ancien tri était non déterministe sur les égalités). Cache TTL 26 h
     * réchauffé par `vendeur:rebuild-potentiels` (cron 00:45).
     */
    public function getTopVendeurs(int $limit = 10): Collection
    {
        return Cache::remember("vendeur.top_{$limit}.v3", 93600, function () use ($limit) {
            return DB::table('vendeur_potentiels')
                ->orderByDesc('nb_signaux')
                ->orderByDesc('siren') // tie-break déterministe — backward scan de l'index (nb_signaux, siren)
                ->limit($limit)
                ->get()
                ->map(fn ($r) => (object) [
                    'siren'                    => $r->siren,
                    'raison_sociale'           => $r->raison_sociale,
                    'code_naf'                 => $r->code_naf,
                    'date_naissance_dirigeant' => $r->date_naissance_dirigeant,
                    'nom_dirigeant'            => $r->nom_dirigeant,
                    'code_postal'              => $r->code_postal,
                    'nb_signaux'               => (int) $r->nb_signaux,
                    'dernier_signal'           => $r->dernier_signal,
                    'company_id'               => $r->company_id !== null ? (int) $r->company_id : null,
                    'opportunity_score'        => $r->opportunity_score !== null ? (int) $r->opportunity_score : null,
                    'opportunity_level'        => $r->opportunity_level,
                    'vendeur_score'            => $r->vendeur_score !== null ? (int) $r->vendeur_score : null,
                    'vendeur_level'            => $r->vendeur_level,
                ]);
        });
    }

    // =========================================================================
    // Vendeurs potentiels paginés
    // =========================================================================

    /**
     * Liste filtrée et paginée des vendeurs potentiels.
     *
     * ⚡ OPT-V1 (OPTIMISATION.md §10) : lecture directe de la table précalculée `vendeur_potentiels`
     * (1 ligne/SIREN, reconstruite par `vendeur:rebuild-potentiels` après `vendeur:calculate-scores`).
     * Filtres + tri + pagination 100% SQL-level → temps de lecture indépendant du volume (~5–80 ms),
     * cold compris. Remplace l'ancien pattern « cache file 177k lignes + tri/filtre PHP » (~33 s cold,
     * 1,5 s warm) — plus de `memory_limit 1024M`, plus de post-query valuation/types_signaux.
     *
     * @param array $filters keys: famille, departement, age_min, age_max, nb_signaux_min,
     *                             has_score, has_listing, search, page, sort_by, sort_dir, per_page
     */
    public function getVendeursPotentiels(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $sortBy  = in_array($filters['sort_by'] ?? '', ['raison_sociale', 'nb_signaux', 'dernier_signal', 'age_dirigeant', 'score', 'vendeur_score', 'ville', 'famille', 'effectifs', 'valuation'])
            ? ($filters['sort_by'] ?? 'nb_signaux') : 'nb_signaux';
        $sortDir = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $query = DB::table('vendeur_potentiels');

        // ── FILTRES (tous SQL-level, indexés) ────────────────────────────────────
        // famille / departement : acceptent une valeur unique (string) OU plusieurs (array) → IN().
        if (!empty($filters['famille'])) {
            $query->whereIn('famille', array_values((array) $filters['famille']));
        }
        if (!empty($filters['departement'])) {
            $depts = array_values(array_filter(
                array_map(fn ($d) => trim((string) $d), (array) $filters['departement']),
                fn ($d) => $d !== '',
            ));
            // Deux formats de code département coexistent chez les appelants :
            //  – la carte d'accueil envoie le code CANONIQUE (DOM sur 3 car. : « 971 ») car ses
            //    cercles sont agrégés sur `departement_carte` ;
            //  – le dropdown du Module Vendeur envoie 2 car. (« 97 »), issu de getDistinctDepartements().
            // Tronquer systématiquement à 2 car. (ancien comportement) faisait renvoyer TOUS les DOM
            // (6 126 lignes) au clic sur le cercle Guadeloupe (1 236) → tableau ≠ carte.
            $canonical = array_values(array_filter($depts, fn ($d) => strlen($d) === 3));
            $short     = array_values(array_filter($depts, fn ($d) => strlen($d) <= 2));

            $query->where(function ($q) use ($canonical, $short) {
                if ($canonical) {
                    $q->orWhereIn('departement_carte', $canonical);
                }
                if ($short) {
                    $q->orWhereIn('code_postal', $short);
                }
            });
        }
        // Filtre par code NAF (carte d'accueil) — même sémantique que
        // `CompanyRepository::buildOpportunityQuery` : préfixe de code, accepté avec ou sans point
        // (« 62.01 » et « 6201 » matchent tous deux), un code unique ou plusieurs (OR de LIKE).
        // Sans lui, cocher « 62.01 » filtrait les reprises mais laissait passer les 181 542 vendeurs :
        // la liste fusionnée mélangeait des lignes filtrées et non filtrées.
        if (!empty($filters['naf_search'])) {
            $nafs = array_filter(array_map('trim', (array) $filters['naf_search']), fn ($n) => $n !== '');
            if (!empty($nafs)) {
                $query->where(function ($q) use ($nafs) {
                    foreach ($nafs as $raw) {
                        $naf = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $raw);
                        $q->orWhere('code_naf', 'LIKE', $naf . '%')
                          ->orWhereRaw("REPLACE(code_naf, '.', '') LIKE ?", [$naf . '%']);
                    }
                });
            }
        }
        if (!empty($filters['search'])) {
            $search = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($filters['search']));
            $query->where(function ($q) use ($search) {
                $q->where('raison_sociale', 'LIKE', "%{$search}%")
                  ->orWhere('siren', 'LIKE', "%{$search}%");
            });
        }
        if (!empty($filters['has_score'])) {
            $query->whereNotNull('opportunity_score');
        }
        if (!empty($filters['has_listing'])) {
            $query->where('has_active_listing', 1);
        }
        if (!empty($filters['nb_signaux_min'])) {
            $query->where('nb_signaux', '>=', (int) $filters['nb_signaux_min']);
        }
        // Filtre de fraîcheur (carte d'accueil) — `since_days` (7/30/90/365) sur dernier_signal.
        if ($cutoff = \App\Support\Freshness::cutoffFor($filters['since_days'] ?? null)) {
            $query->where('dernier_signal', '>=', $cutoff);
        }
        // age_min/age_max : la colonne age_dirigeant (NULL si date manquante) exclut
        // automatiquement les SIRENs sans date de naissance dès qu'un filtre d'âge est posé
        // (comparaison SQL avec NULL = non match) — sémantique identique à l'ancien filtre PHP.
        if (!empty($filters['age_min'])) {
            $query->where('age_dirigeant', '>=', (int) $filters['age_min']);
        }
        if (!empty($filters['age_max'])) {
            $query->where('age_dirigeant', '<=', (int) $filters['age_max']);
        }
        // effectifs_min/max (carte d'accueil) — même sémantique que `CompanyRepository`.
        // ⚠️ `effectifs = 0` signifie « non renseigné », pas « aucun salarié » (71 % des lignes de
        // `vendeur_potentiels`) : un filtre de tranche doit les exclure, sinon la tranche la plus
        // basse ramènerait 129 000 lignes dont on ne sait rien. Le `>= min` avec min ≥ 1 s'en charge ;
        // un filtre posant uniquement un maximum a besoin de la garde explicite.
        if (!empty($filters['effectifs_min'])) {
            $query->where('effectifs', '>=', (int) $filters['effectifs_min']);
        }
        if (!empty($filters['effectifs_max'])) {
            $query->where('effectifs', '<=', (int) $filters['effectifs_max'])
                ->where('effectifs', '>', 0);
        }

        // ── TRI — réplique la sémantique de l'ancien tri PHP (nulls poussés en fin) ─
        $this->applyVendeurSort($query, $sortBy, $sortDir);

        $paginator = $query->paginate($perPage, ['*'], 'page', $page);

        // Normalise la shape des lignes pour le frontend (booléens, valuation float).
        $paginator->through(fn ($r) => (object) [
            'siren'                    => $r->siren,
            'raison_sociale'           => $r->raison_sociale,
            'code_naf'                 => $r->code_naf,
            // Famille NAF précalculée au rebuild (100 % des lignes) — colonne « Secteur » du
            // tableau de la carte d'accueil, et clé du filtre secteur de la page.
            'famille'                  => $r->famille,
            'date_naissance_dirigeant' => $r->date_naissance_dirigeant,
            'age_dirigeant'            => $r->age_dirigeant !== null ? (int) $r->age_dirigeant : null,
            'nom_dirigeant'            => $r->nom_dirigeant,
            'fonction_dirigeant'       => $r->fonction_dirigeant,
            'code_postal'              => $r->code_postal,
            // Ville (companies.city, figée au rebuild) — `code_postal` est un code DÉPARTEMENT.
            'ville'                    => $r->ville,
            // Code département CANONIQUE (DOM sur 3 car.) — identique à l'agrégation des cercles carte.
            'departement_carte'        => $r->departement_carte,
            'nb_signaux'               => (int) $r->nb_signaux,
            'dernier_signal'           => $r->dernier_signal,
            'types_signaux'            => $r->types_signaux,
            'opportunity_score'        => $r->opportunity_score !== null ? (int) $r->opportunity_score : null,
            'opportunity_level'        => $r->opportunity_level,
            'company_id'               => $r->company_id !== null ? (int) $r->company_id : null,
            'health_status'            => $r->health_status,
            'effectifs'                => $r->effectifs !== null ? (int) $r->effectifs : null,
            'valuation_median'         => $r->valuation_median !== null ? (float) $r->valuation_median : null,
            'vendeur_score'            => $r->vendeur_score !== null ? (int) $r->vendeur_score : null,
            'vendeur_level'            => $r->vendeur_level,
            'vendeur_confidence'       => $r->vendeur_confidence,
            'has_active_listing'       => (bool) $r->has_active_listing,
            // Dissolution en cours (16,6 % des lignes) — signal fort de cession imminente, affiché
            // en badge dans le tableau de la carte d'accueil.
            'en_dissolution'           => (bool) $r->en_dissolution,
        ]);

        return $paginator;
    }

    /**
     * Tri SQL-level de la liste vendeurs potentiels — reproduit la sémantique de l'ancien tri PHP :
     * les valeurs nulles sont poussées en fin de liste pour la plupart des colonnes (IS NULL asc).
     * Exception : pour les tris `score` / `vendeur_score`, COALESCE(..., -1) est utilisé — les NULL
     * passent donc en tête sur `asc` et en fin sur `desc`.
     */
    private function applyVendeurSort($query, string $sortBy, string $sortDir): void
    {
        $dir = $sortDir === 'asc' ? 'asc' : 'desc';

        switch ($sortBy) {
            case 'raison_sociale':
                // Noms inexploitables TOUJOURS en fin, dans les deux sens : vides ET non
                // diffusibles ([ND], [NON-DIFFUSIBLE]…, 901 lignes) — sans le motif `[%`, un tri
                // ascendant ouvrait sur des centaines de lignes affichées « — » ([ < A en ASCII).
                // Même convention que CompanyRepository::getPaginatedCompanies().
                // ⚠️ Cette expression de tête empêche l'usage d'un index sur `raison_sociale`
                //    (EXPLAIN : key=NULL, Using filesort) — un index dédié serait inopérant, ne pas
                //    en ajouter. Coût mesuré ~300 ms sur 152k lignes, sur action explicite seulement.
                $query->orderByRaw("(raison_sociale IS NULL OR raison_sociale = '' OR raison_sociale LIKE '[%') asc")
                      ->orderBy('raison_sociale', $dir)
                      ->orderBy('siren');
                break;

            case 'ville':
                // Vendeurs sans ville rattachée (~0,6 %) toujours en fin, dans les deux sens.
                $query->orderByRaw("(ville IS NULL OR ville = '') asc")
                      ->orderBy('ville', $dir)
                      ->orderBy('siren');
                break;

            case 'dernier_signal':
                $query->orderByRaw('dernier_signal IS NULL asc')
                      ->orderBy('dernier_signal', $dir)
                      ->orderBy('siren');
                break;

            case 'age_dirigeant':
                // DESC âge = plus âgé d'abord (age_dirigeant le plus grand) ; nulls en fin
                $query->orderByRaw('age_dirigeant IS NULL asc')
                      ->orderBy('age_dirigeant', $dir)
                      ->orderBy('siren');
                break;

            case 'famille':
                // Famille toujours renseignée (100 % des lignes, « Autres / Non classé » par défaut) :
                // pas de garde nulls à poser, donc l'index `famille` reste utilisable.
                $query->orderBy('famille', $dir)
                      ->orderBy('siren');
                break;

            case 'valuation':
                // Renseignée sur 0,7 % des lignes seulement : inutile en vue « Vendeurs » seule (le
                // tableau n'y affiche même plus la colonne), mais nécessaire en vue FUSIONNÉE, où la
                // colonne Montant mélange valorisations et prix demandés — sans ce tri, les vendeurs
                // remonteraient leurs lignes les plus « signalées » au lieu des mieux valorisées.
                $query->orderByRaw('valuation_median IS NULL asc')
                      ->orderBy('valuation_median', $dir)
                      ->orderBy('siren');
                break;

            case 'effectifs':
                // 0 = « non renseigné » sur ce stock (65,7 % des lignes) au même titre que NULL :
                // les deux sont poussés en fin dans les DEUX sens, sinon un tri croissant ouvre sur
                // 100k lignes vides. Même intention que la garde des noms non diffusables.
                $query->orderByRaw('(effectifs IS NULL OR effectifs = 0) asc')
                      ->orderBy('effectifs', $dir)
                      ->orderBy('siren');
                break;

            // Scores absents TOUJOURS en fin, dans les deux sens — comme les noms et les effectifs.
            // Avant : COALESCE(…, -1) plaçait les non scorés en TÊTE du tri ascendant, si bien qu'un
            // clic « score croissant » ouvrait sur une page entière de « — » (15 102 vendeurs sans
            // score sur 181 542, et 8 % des lignes sans score M&A).
            // ⚠️ Convention = INVARIANT de la fusion multi-couches de la carte d'accueil
            //    (`CarteController::sortValue`) : y déroger casse la reproduction de l'ordre SQL
            //    côté PHP et fait réapparaître des lignes en double d'une page à l'autre.
            case 'score':
                $query->orderByRaw('opportunity_score IS NULL asc')
                      ->orderBy('opportunity_score', $dir)
                      ->orderBy('nb_signaux', 'desc')
                      ->orderBy('siren');
                break;

            case 'vendeur_score':
                $query->orderByRaw('vendeur_score IS NULL asc')
                      ->orderBy('vendeur_score', $dir)
                      ->orderBy('nb_signaux', 'desc')
                      ->orderBy('siren');
                break;

            default: // nb_signaux — index composite (nb_signaux, siren) → backward scan, pas de filesort
                $query->orderBy('nb_signaux', $dir)
                      ->orderBy('siren', $dir);
                break;
        }
    }


    // =========================================================================
    // Acheteurs actifs — données paginées
    // =========================================================================

    /**
     * Acquéreurs actifs identifiés dans les annonces BODACC cession_fonds, avec pagination.
     *
     * @param array $filters keys: year, famille, cession_type, type_personne, departement,
     *                             min_count, sort_by, sort_dir, per_page, page
     */
    public function getAcquereurs(array $filters): array
    {
        $year         = in_array((int) ($filters['year'] ?? 2025), [2024, 2025]) ? (int) ($filters['year'] ?? 2025) : 2025;
        $famille      = $filters['famille'] ?? '';
        $cessionType  = $filters['cession_type'] ?? null;
        $typePersonne = $filters['type_personne'] ?? '';
        $departement  = $filters['departement'] ?? '';
        $minCount     = max(1, (int) ($filters['min_count'] ?? 1));
        $sortBy       = in_array($filters['sort_by'] ?? '', ['nom', 'count', 'derniere_acquisition']) ? ($filters['sort_by'] ?? 'count') : 'count';
        $sortDir      = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $perPage      = in_array((int) ($filters['per_page'] ?? 25), [25, 50, 100]) ? (int) ($filters['per_page'] ?? 25) : 25;
        $page         = max(1, (int) ($filters['page'] ?? 1));

        // Cache l'agrégation complète sans limite (clé sans pagination/filtres runtime).
        // ⚡ OPT-V4 (OPTIMISATION.md §19) : driver par défaut `database` (était `file`) — le blob
        // sérialisé ~9,57 Mo tient dans `cache.value` (MEDIUMTEXT 16 Mo) et reste sous
        // `max_allowed_packet` 64 Mo. Le store partagé scheduler↔web élimine le piège de
        // permissions `root`/`www-data` du driver `file` (dette §9 Infra) → le réchauffage par
        // `vendeur:warm-acquereurs` est immédiatement visible par le web. TTL 90 min (warm garanti).
        $cacheKey = $this->acquereursCacheKey($year, (string) $famille, $cessionType);

        $allAggregated = Cache::remember($cacheKey, self::ACQUEREURS_TTL, function () use ($year, $famille, $cessionType) {
            $query = DB::table('bodacc_scan')
                ->where('scan_year', $year)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
                ->whereNotNull('bodacc_raw')
                ->selectRaw("
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')) AS lp_str,
                    code_naf,
                    LEFT(code_postal, 2) AS dept,
                    date_publication AS date_pub
                ");

            if ($famille) {
                $query->whereRaw($this->familleSql . ' = ?', [$famille]);
            }
            if ($cessionType) {
                $query->where('cession_type', $cessionType);
            }

            $acquereurs = [];

            $query->orderBy('id')->chunk(2000, function ($rows) use (&$acquereurs) {
                foreach ($rows as $row) {
                    $lp = json_decode($row->lp_str ?? '', true);
                    if (!is_array($lp)) {
                        continue;
                    }
                    $personne = $lp['personne'] ?? null;
                    if (!$personne) {
                        continue;
                    }
                    $denom = trim($personne['denomination'] ?? '');
                    if ($denom === '') {
                        continue;
                    }
                    $siren        = str_replace(' ', '', $personne['numeroImmatriculation']['numeroIdentification'] ?? '');
                    $typePersonne = $personne['typePersonne'] ?? 'pm';

                    if ($siren !== '') {
                        $key = 'siren:' . $siren;
                    } else {
                        $normalizedDenom = mb_strtolower(trim(preg_replace('/\s+/', ' ', $denom)));
                        $key             = 'type:' . $typePersonne . '|denom:' . $normalizedDenom;
                    }

                    if (!isset($acquereurs[$key])) {
                        $acquereurs[$key] = [
                            'nom'                 => $denom,
                            'siren'               => $siren,
                            'type_personne'       => $typePersonne,
                            'count'               => 0,
                            'depts'               => [],
                            'premiere_acquisition'=> $row->date_pub,
                            'derniere_acquisition'=> $row->date_pub,
                        ];
                    }
                    $acquereurs[$key]['count']++;
                    if ($row->dept) {
                        $acquereurs[$key]['depts'][$row->dept] = ($acquereurs[$key]['depts'][$row->dept] ?? 0) + 1;
                    }
                    // Suivi des dates min/max
                    if ($row->date_pub) {
                        if ($acquereurs[$key]['premiere_acquisition'] === null || $row->date_pub < $acquereurs[$key]['premiere_acquisition']) {
                            $acquereurs[$key]['premiere_acquisition'] = $row->date_pub;
                        }
                        if ($acquereurs[$key]['derniere_acquisition'] === null || $row->date_pub > $acquereurs[$key]['derniere_acquisition']) {
                            $acquereurs[$key]['derniere_acquisition'] = $row->date_pub;
                        }
                    }
                }
            });

            // Pré-tri count DESC dans le cache — array_multisort (plus rapide que usort sur 37k lignes)
            $acquereurs = array_values($acquereurs);
            $countKeys = array_column($acquereurs, 'count');
            array_multisort($countKeys, SORT_DESC, SORT_NUMERIC, $acquereurs);

            return array_values(array_map(function ($a) {
                arsort($a['depts']);
                $a['top_departement'] = array_key_first($a['depts']) ?? null;
                $a['nb_departements'] = count($a['depts']);
                unset($a['depts']);
                return $a;
            }, $acquereurs));
        });

        // Filtres runtime (non mis en cache pour permettre des combinaisons)
        $filtered = array_values(array_filter($allAggregated, function ($a) use ($typePersonne, $departement, $minCount) {
            if ($typePersonne && $a['type_personne'] !== $typePersonne) {
                return false;
            }
            if ($departement && $a['top_departement'] !== $departement) {
                return false;
            }
            if ($a['count'] < $minCount) {
                return false;
            }
            return true;
        }));

        // Tri dynamique — array_multisort sur clés pré-extraites (6× plus rapide que usort sur 37k lignes).
        // Le cache est pré-trié count DESC → tri par défaut = 0ms (direct array_slice).
        if ($sortBy === 'nom') {
            $keys = array_column($filtered, 'nom');
            array_multisort($keys, $sortDir === 'asc' ? SORT_ASC : SORT_DESC, SORT_STRING | SORT_FLAG_CASE, $filtered);
        } elseif ($sortBy === 'derniere_acquisition') {
            $keys = array_map(fn ($a) => $a['derniere_acquisition'] ?? '', $filtered);
            array_multisort($keys, $sortDir === 'asc' ? SORT_ASC : SORT_DESC, SORT_STRING, $filtered);
        } elseif ($sortBy === 'count' && $sortDir === 'asc') {
            // Le cache est déjà DESC — inverser seulement si ASC demandé
            $filtered = array_reverse($filtered);
        }

        $total    = count($filtered);
        $offset   = ($page - 1) * $perPage;
        $pageData = array_values(array_slice($filtered, $offset, $perPage));

        // Lookup in_db uniquement pour la page courante
        $sirensPage = array_filter(array_column($pageData, 'siren'));
        $inDbPage   = $sirensPage
            ? DB::table('companies')->whereIn('siren', array_values($sirensPage))->whereNull('deleted_at')->pluck('siren')->flip()->all()
            : [];

        foreach ($pageData as &$row) {
            $row['in_db'] = $row['siren'] !== '' && isset($inDbPage[$row['siren']]);
        }
        unset($row);

        return [
            'data'         => $pageData,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Clé de cache du jeu de base agrégé des acquéreurs — source de vérité unique,
     * partagée par `getAcquereurs()` (lecture) et `warmAcquereurs()` (réchauffage).
     * Suffixe `v3` (était `v2`) : migration du driver `file` → `database` (OPT-V4).
     */
    private function acquereursCacheKey(int $year, string $famille = '', ?string $cessionType = null): string
    {
        return "vendeur.acquereurs_all_v3_{$year}_" . md5($famille . ($cessionType ?? ''));
    }

    /**
     * ⚡ OPT-V4 (OPTIMISATION.md §19) — réchauffage hors requête HTTP du jeu de base des
     * acquéreurs (vues par défaut `famille=''`, années 2024 + 2025). Appelée par la commande
     * `vendeur:warm-acquereurs` (cron 30 min). `Cache::forget` + recalcul → le cold path
     * (~12 s/an : scan JSON `bodacc_raw` de ~44k annonces `cession_fonds` + `json_decode` PHP,
     * non-indexable) ne s'exécute jamais dans une requête utilisateur. Les vues filtrées par
     * famille (interactives) gardent leur cold — limite assumée (cf. OPT-C1/V2).
     *
     * @return array<int, array{ms: float, total: int}>
     */
    public function warmAcquereurs(): array
    {
        $results = [];
        foreach (self::ACQUEREURS_YEARS as $year) {
            Cache::forget($this->acquereursCacheKey($year, '', null));
            $t = microtime(true);
            $r = $this->getAcquereurs(['year' => $year, 'famille' => '']);
            $results[$year] = ['ms' => (microtime(true) - $t) * 1000, 'total' => $r['total']];
        }

        return $results;
    }

    // =========================================================================
    // Fiches détail
    // =========================================================================

    /**
     * Détail complet d'un vendeur potentiel : toutes ses annonces de modification
     * + données de l'entreprise en base + score M&A + valorisation.
     *
     * @return array{
     *     siren: string, raison_sociale: string|null, code_naf: string|null,
     *     health_status: string|null, effectifs: int|null, code_postal: string|null,
     *     nom_dirigeant: string|null, fonction_dirigeant: string|null,
     *     date_naissance_dirigeant: string|null,
     *     capital_social: int|null, forme_juridique: string|null,
     *     inpi_enriched_at: string|null,
     *     company_id: int|null, opportunity_score: int|null, opportunity_level: string|null,
     *     valuation_median: float|null, signaux: list<array>
     * }|null
     */
    public function getVendeurDetail(string $siren): ?array
    {
        $rows = DB::table('bodacc_scan AS m')
            ->leftJoin('companies AS c', function ($join) {
                $join->on('c.siren', '=', 'm.siren')
                     ->whereNull('c.deleted_at');
            })
            ->leftJoin('opportunity_scores AS os', 'os.company_id', '=', 'c.id')
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'm.siren')
            ->leftJoinSub(
                DB::table('company_valuations')
                    ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
                    ->groupBy('company_id'),
                'cv',
                fn ($j) => $j->on('cv.company_id', '=', 'c.id')
            )
            ->leftJoinSub(
                DB::table('financial_data')
                    ->select(['company_id', DB::raw('MAX(fiscal_year) AS dernier_exercice')])
                    ->groupBy('company_id'),
                'fd',
                fn ($j) => $j->on('fd.company_id', '=', 'c.id')
            )
            ->select([
                'm.siren',
                DB::raw("COALESCE(
                    NULLIF(TRIM(m.raison_sociale), ''),
                    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                ) AS raison_sociale"),
                'm.code_naf',
                'm.date_naissance_dirigeant',
                'm.nom_dirigeant',
                'm.fonction_dirigeant',
                'm.code_postal',
                'm.date_publication',
                'm.sous_type',
                'm.numero_annonce',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')) AS modif_generales"),
                // Depuis companies (enrichissement INPI)
                DB::raw('MAX(c.id) AS company_id'),
                DB::raw('MAX(c.capital) AS capital_social'),
                DB::raw('MAX(COALESCE(c.legal_form, c.forme_juridique_inpi)) AS forme_juridique'),
                DB::raw('MAX(c.health_status) AS health_status'),
                DB::raw('MAX(c.effectifs) AS effectifs'),
                DB::raw('MAX(c.inpi_enriched_at) AS inpi_enriched_at'),
                DB::raw('MAX(c.city) AS city'),
                // Score M&A
                DB::raw('MAX(os.score) AS opportunity_score'),
                DB::raw('MAX(os.level) AS opportunity_level'),
                // Score vendeur
                DB::raw('MAX(vs.score) AS vendeur_score'),
                DB::raw('MAX(vs.level) AS vendeur_level'),
                DB::raw('MAX(vs.confidence) AS vendeur_confidence'),
                DB::raw('MAX(vs.details) AS vendeur_details'),
                DB::raw('MAX(vs.recommendation) AS vendeur_recommendation'),
                // Valorisation
                DB::raw('MAX(cv.valuation_median) AS valuation_median'),
                // Dernier exercice comptable
                DB::raw('MAX(fd.dernier_exercice) AS dernier_exercice'),
                // Date de création
                DB::raw('MAX(m.date_creation_entreprise) AS date_creation_entreprise'),
            ])
            ->where('m.siren', $siren)
            ->where('m.type_annonce', 'modification')
            ->groupBy([
                'm.siren', 'm.code_naf', 'm.date_naissance_dirigeant',
                'm.nom_dirigeant', 'm.fonction_dirigeant', 'm.code_postal',
                'm.date_publication', 'm.sous_type', 'm.numero_annonce',
                'm.raison_sociale', 'm.bodacc_raw',
            ])
            ->orderByDesc('m.date_publication')
            ->get();

        if ($rows->isEmpty()) {
            return $this->buildFallbackDetail($siren);
        }

        $first = $rows->first();

        // Classifie chaque signal via CessionsRepository (méthode public static)
        $signaux = $rows->map(function ($row) {
            $classified = \App\Repository\CessionsRepository::classifierModifBodacc(
                $row->sous_type,
                $row->modif_generales ?? ''
            );

            return [
                'date'           => $row->date_publication,
                'type'           => $classified['type'],
                'label'          => $classified['label'],
                'couleur'        => $classified['couleur'],
                'numero_annonce' => $row->numero_annonce,
                'detail'         => self::extractModifDetail($row->modif_generales),
            ];
        })->values()->all();

        return [
            'siren'                    => $first->siren,
            'raison_sociale'           => $first->raison_sociale,
            'code_naf'                 => $first->code_naf,
            'health_status'            => $first->health_status,
            'effectifs'                => $first->effectifs !== null ? (int) $first->effectifs : null,
            'code_postal'              => $first->code_postal,
            'nom_dirigeant'            => $first->nom_dirigeant,
            'fonction_dirigeant'       => $first->fonction_dirigeant,
            'date_naissance_dirigeant' => $first->date_naissance_dirigeant,
            'capital_social'           => $first->capital_social !== null ? (int) $first->capital_social : null,
            'forme_juridique'          => $first->forme_juridique,
            'inpi_enriched_at'         => $first->inpi_enriched_at,
            'annuaire_enriched'        => !empty($first->city),
            'company_id'               => $first->company_id !== null ? (int) $first->company_id : null,
            'opportunity_score'        => $first->opportunity_score !== null ? (int) $first->opportunity_score : null,
            'opportunity_level'        => $first->opportunity_level,
            'vendeur_score'            => $first->vendeur_score !== null ? (int) $first->vendeur_score : null,
            'vendeur_level'            => $first->vendeur_level,
            'vendeur_confidence'       => $first->vendeur_confidence,
            'vendeur_details'          => $first->vendeur_details ? json_decode($first->vendeur_details, true) : null,
            'vendeur_recommendation'   => $first->vendeur_recommendation,
            'valuation_median'         => $first->valuation_median !== null ? (float) $first->valuation_median : null,
            'date_creation_entreprise' => $first->date_creation_entreprise,
            'dernier_exercice'         => $first->dernier_exercice !== null ? (int) $first->dernier_exercice : null,
            'signaux'                  => $signaux,
            'has_plan_cession'         => $this->checkHasPlanCession($first->company_id),
            'listing_detected'         => $this->getListingDetected($first->siren),
            'dissolution_detail'       => $this->getDissolutionDetail($first->siren),
            'financial_history'        => $this->getFinancialHistory($first->company_id !== null ? (int) $first->company_id : null),
            'ma_news_mentions'         => $this->getMaNewsMentions($first->siren),
        ];
    }

    /**
     * Fallback : construit une fiche détail pour un SIREN qui n'a pas d'entrée
     * `modification` dans `bodacc_scan` (ex : SIREN venant d'un plan de cession BODACC,
     * d'un listing JAL/Greffe/Transentreprise, ou d'un article de presse M&A).
     *
     * Cherche d'abord dans `bodacc_scan` (tout type), puis dans `companies` uniquement.
     * Retourne toujours une fiche : soit enrichie depuis les données trouvées, soit un stub
     * minimal si le SIREN est introuvable partout.
     */
    private function buildFallbackDetail(string $siren): array
    {
        // ── Étape 1 : chercher la ligne bodacc_scan la plus récente (tout type) ─────
        $bodacc = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->orderByDesc('date_publication')
            ->select([
                'siren', 'raison_sociale', 'code_naf',
                'date_naissance_dirigeant', 'nom_dirigeant', 'fonction_dirigeant',
                'code_postal', 'date_creation_entreprise', 'bodacc_raw',
            ])
            ->first();

        // ── Étape 2 : chercher les données enrichies dans `companies` ──────────────
        $company = DB::table('companies AS c')
            ->leftJoin('opportunity_scores AS os', 'os.company_id', '=', 'c.id')
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'c.siren')
            ->leftJoinSub(
                DB::table('company_valuations')
                    ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
                    ->groupBy('company_id'),
                'cv',
                fn ($j) => $j->on('cv.company_id', '=', 'c.id')
            )
            ->leftJoinSub(
                DB::table('financial_data')
                    ->select(['company_id', DB::raw('MAX(fiscal_year) AS dernier_exercice')])
                    ->groupBy('company_id'),
                'fd',
                fn ($j) => $j->on('fd.company_id', '=', 'c.id')
            )
            ->select([
                'c.id AS company_id',
                DB::raw('c.name AS company_name'),
                DB::raw('c.naf_code AS company_naf_code'),
                'c.postal_code',
                'c.capital',
                DB::raw('COALESCE(c.legal_form, c.forme_juridique_inpi) AS forme_juridique'),
                'c.health_status',
                'c.effectifs',
                'c.inpi_enriched_at',
                'c.city',
                DB::raw('MAX(os.score) AS opportunity_score'),
                DB::raw('MAX(os.level) AS opportunity_level'),
                DB::raw('MAX(vs.score) AS vendeur_score'),
                DB::raw('MAX(vs.level) AS vendeur_level'),
                DB::raw('MAX(vs.confidence) AS vendeur_confidence'),
                DB::raw('MAX(vs.details) AS vendeur_details'),
                DB::raw('MAX(vs.recommendation) AS vendeur_recommendation'),
                DB::raw('MAX(cv.valuation_median) AS valuation_median'),
                DB::raw('MAX(fd.dernier_exercice) AS dernier_exercice'),
            ])
            ->where('c.siren', $siren)
            ->whereNull('c.deleted_at')
            ->groupBy([
                'c.id', 'c.name', 'c.naf_code', 'c.postal_code', 'c.capital',
                'c.legal_form', 'c.forme_juridique_inpi', 'c.health_status',
                'c.effectifs', 'c.inpi_enriched_at', 'c.city',
            ])
            ->first();

        // Ni dans bodacc_scan ni dans companies → stub minimal avec juste le SIREN
        // (les boutons Annuaire/INPI créeront la company automatiquement)
        if (! $bodacc && ! $company) {
            return [
                'siren'                    => $siren,
                'raison_sociale'           => null,
                'code_naf'                 => null,
                'health_status'            => null,
                'effectifs'                => null,
                'code_postal'              => null,
                'nom_dirigeant'            => null,
                'fonction_dirigeant'       => null,
                'date_naissance_dirigeant' => null,
                'capital_social'           => null,
                'forme_juridique'          => null,
                'inpi_enriched_at'         => null,
                'annuaire_enriched'        => false,
                'company_id'               => null,
                'opportunity_score'        => null,
                'opportunity_level'        => null,
                'vendeur_score'            => null,
                'vendeur_level'            => null,
                'vendeur_confidence'       => null,
                'vendeur_details'          => null,
                'vendeur_recommendation'   => null,
                'valuation_median'         => null,
                'date_creation_entreprise' => null,
                'dernier_exercice'         => null,
                'signaux'                  => [],
                'has_plan_cession'         => false,
                // Intentionnel : un listing actif peut déjà exister pour ce SIREN
                // même si aucune ligne bodacc_scan/company n'a encore été créée.
                'listing_detected'         => $this->getListingDetected($siren),
                'dissolution_detail'       => null,
                'financial_history'        => [],
                'ma_news_mentions'         => $this->getMaNewsMentions($siren),
            ];
        }

        // Fusion : bodacc_scan prioritaire pour identité légale brute ;
        // companies prioritaire pour enrichissements (city, capital, dirigeant INPI…)
        $raisonSociale = null;
        if ($bodacc) {
            $raw = is_string($bodacc->bodacc_raw) ? json_decode($bodacc->bodacc_raw, true) : null;
            $raisonSociale = trim($bodacc->raison_sociale ?? '')
                ?: ($raw['fields']['commercant'] ?? null)
                ?: ($raw['fields']['denomination'] ?? null);
        }
        $raisonSociale = $raisonSociale ?: ($company?->company_name ?? null);

        $companyId = $company ? (int) $company->company_id : null;

        return [
            'siren'                    => $siren,
            'raison_sociale'           => $raisonSociale ?: null,
            'code_naf'                 => $bodacc?->code_naf ?? $company?->company_naf_code ?? null,
            'health_status'            => $company?->health_status ?? null,
            'effectifs'                => $company?->effectifs !== null ? (int) $company->effectifs : null,
            'code_postal'              => $bodacc?->code_postal ?? $company?->postal_code ?? null,
            'nom_dirigeant'            => $bodacc?->nom_dirigeant ?? null,
            'fonction_dirigeant'       => $bodacc?->fonction_dirigeant ?? null,
            'date_naissance_dirigeant' => $bodacc?->date_naissance_dirigeant ?? null,
            'capital_social'           => $company?->capital !== null ? (int) $company->capital : null,
            'forme_juridique'          => $company?->forme_juridique ?? null,
            'inpi_enriched_at'         => $company?->inpi_enriched_at ?? null,
            'annuaire_enriched'        => ! empty($company?->city),
            'company_id'               => $companyId,
            'opportunity_score'        => $company?->opportunity_score !== null ? (int) $company->opportunity_score : null,
            'opportunity_level'        => $company?->opportunity_level ?? null,
            'vendeur_score'            => $company?->vendeur_score !== null ? (int) $company->vendeur_score : null,
            'vendeur_level'            => $company?->vendeur_level ?? null,
            'vendeur_confidence'       => $company?->vendeur_confidence ?? null,
            'vendeur_details'          => $company?->vendeur_details ? json_decode($company->vendeur_details, true) : null,
            'vendeur_recommendation'   => $company?->vendeur_recommendation ?? null,
            'valuation_median'         => $company?->valuation_median !== null ? (float) $company->valuation_median : null,
            'date_creation_entreprise' => $bodacc?->date_creation_entreprise ?? null,
            'dernier_exercice'         => $company?->dernier_exercice !== null ? (int) $company->dernier_exercice : null,
            'signaux'                  => [],   // pas de signaux modification pour ce SIREN
            'has_plan_cession'         => $this->checkHasPlanCession($companyId),
            'listing_detected'         => $this->getListingDetected($siren),
            'dissolution_detail'       => null,
            'financial_history'        => $this->getFinancialHistory($companyId),
            'ma_news_mentions'         => $this->getMaNewsMentions($siren),
        ];
    }

    private function checkHasPlanCession(mixed $companyId): bool
    {
        if ($companyId === null) {
            return false;
        }
        return DB::table('bodacc_announcements')
            ->where('company_id', (int) $companyId)
            ->where('content', 'LIKE', '%plan de cession%')
            ->exists();
    }

    /**
     * Retourne les informations de la meilleure annonce active dans `listings` pour ce SIREN.
     * Priorise les sources officielles (greffe, jal) avec la confiance la plus haute.
     *
     * @return array{source: string, titre: string, date_publication: ?string, prix_demande: ?float, siren_confidence: int, url: ?string}|null
     */
    private function getListingDetected(string $siren): ?array
    {
        $listing = DB::table('listings')
            ->where('siren', $siren)
            ->where('is_active', true)
            ->orderByRaw("
                CASE
                    WHEN source = 'greffe' THEN 2
                    WHEN source = 'jal' THEN 1
                    ELSE 0
                END DESC
            ")
            ->orderByDesc('siren_confidence')
            ->select(['source', 'titre', 'date_publication', 'prix_demande', 'siren_confidence', 'url'])
            ->first();

        if (! $listing) {
            return null;
        }

        return [
            'source'           => $listing->source,
            'titre'            => $listing->titre,
            'date_publication' => $listing->date_publication,
            'prix_demande'     => $listing->prix_demande !== null ? (float) $listing->prix_demande : null,
            'siren_confidence' => (int) $listing->siren_confidence,
            'url'              => $listing->url,
        ];
    }

    /**
     * Retourne le détail de la dissolution amiable la plus récente (36 mois),
     * ou null si aucune n'est détectée.
     *
     * @return array{date_publication: string, descriptif: string|null}|null
     */
    private function getDissolutionDetail(string $siren): ?array
    {
        $record = DB::table('bodacc_scan')
            ->where('siren', $siren)
            ->where('type_annonce', 'modification')
            ->where('date_publication', '>=', now()->subMonths(36)->format('Y-m-d'))
            ->where(function ($q) {
                $q->where('bodacc_raw', 'LIKE', '%dissolution%')
                  ->orWhere('bodacc_raw', 'LIKE', '%liquidation amiable%');
            })
            ->orderByDesc('date_publication')
            ->select(['date_publication', 'bodacc_raw'])
            ->first();

        if (! $record) {
            return null;
        }

        // Extraire le descriptif depuis bodacc_raw JSON
        // bodacc_raw.fields.modificationsgenerales peut être :
        //   - une string JSON imbriquée : '{"descriptif": "Dissolution de la société."}'
        //   - une string plain : "dissolution de la société"
        $raw        = is_string($record->bodacc_raw) ? json_decode($record->bodacc_raw, true) : null;
        $descriptif = null;
        if (is_array($raw)) {
            $modif = $raw['fields']['modificationsgenerales'] ?? null;
            if (is_string($modif)) {
                // Tenter un second décodage JSON (format imbriqué)
                $inner = json_decode($modif, true);
                if (is_array($inner) && isset($inner['descriptif'])) {
                    $descriptif = trim((string) $inner['descriptif']);
                } else {
                    $descriptif = trim($modif);
                }
            }
        }

        return [
            'date_publication' => $record->date_publication,
            'descriptif'       => $descriptif ?: null,
        ];
    }

    /**
     * Retourne l'historique financier d'une entreprise (3 derniers exercices max).
     * Retourne un tableau vide si pas de company_id ou pas de données.
     *
     * @return list<array{fiscal_year: int, revenue: float|null, profit: float|null, source: string}>
     */
    private function getFinancialHistory(?int $companyId): array
    {
        if ($companyId === null) {
            return [];
        }

        return DB::table('financial_data')
            ->where('company_id', $companyId)
            ->orderByDesc('fiscal_year')
            ->limit(3)
            ->select(['fiscal_year', 'revenue', 'profit', 'source'])
            ->get()
            ->map(fn ($row) => [
                'fiscal_year' => (int) $row->fiscal_year,
                'revenue'     => $row->revenue !== null ? (float) $row->revenue : null,
                'profit'      => $row->profit  !== null ? (float) $row->profit  : null,
                'source'      => $row->source  ?? 'inpi',
            ])
            ->values()
            ->all();
    }

    /**
     * Retourne les mentions presse M&A pour un SIREN (max 5, pertinentes, triées par date desc).
     *
     * Utilisé par `getVendeurDetail()` pour alimenter la card "Couverture presse M&A".
     *
     * @return list<array{id: int, source: string, titre: string, url: string, date_publication: string, type_operation: string|null, montant_euros: int|null, acheteur: string|null, secteur: string|null, is_pme: bool|null}>
     */
    private function getMaNewsMentions(string $siren): array
    {
        return DB::table('ma_news')
            ->where('siren', $siren)
            ->where('is_relevant', true)
            ->orderByDesc('date_publication')
            ->limit(5)
            ->get(['id', 'source', 'titre', 'url', 'date_publication',
                   'type_operation', 'montant_euros', 'acheteur', 'secteur', 'is_pme'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * Détail complet d'un acheteur actif : toutes ses acquisitions BODACC
     * + stats agrégées + identité.
     *
     * @return array{
     *     identity: array{nom: string, siren: string, type_personne: string, in_db: bool},
     *     stats: array{total: int, premiere_acquisition: string|null, derniere_acquisition: string|null,
     *                  nb_departements: int, top_secteur: string|null},
     *     acquisitions: list<array{date_publication: string|null, cedant_siren: string|null,
     *                              cedant_raison_sociale: string|null, departement: string|null,
     *                              naf_famille: string|null, code_naf: string|null}>
     * }|null
     */
    public function getAcquereurDetail(string $siren): ?array
    {
        // listepersonnes est une chaîne JSON imbriquée dans bodacc_raw — JSON_EXTRACT ne peut pas
        // traverser ce champ en SQL. On pré-filtre avec LIKE puis on vérifie en PHP (même logique
        // que getAcquereurs).
        $candidates = DB::table('bodacc_scan')
            ->select([
                'siren AS cedant_siren',
                DB::raw("COALESCE(
                    NULLIF(TRIM(raison_sociale), ''),
                    NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.commercant')), ''),
                    JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination'))
                ) AS cedant_raison_sociale"),
                'date_publication',
                DB::raw('LEFT(code_postal, 2) AS departement'),
                DB::raw($this->familleSql . ' AS naf_famille'),
                'code_naf',
                DB::raw("JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.listepersonnes')) AS lp_str"),
            ])
            ->where('type_annonce', 'cession_fonds')
            ->whereNotNull('bodacc_raw')
            ->where('bodacc_raw', 'like', '%' . $siren . '%')
            ->orderByDesc('date_publication')
            ->get();

        // Filtrage PHP : vérifier que le SIREN est bien celui de l'acquéreur
        $rows = $candidates->filter(function ($row) use ($siren) {
            $lp       = json_decode($row->lp_str ?? '', true);
            $personne = is_array($lp) ? ($lp['personne'] ?? null) : null;
            if (!$personne) {
                return false;
            }
            $actual = str_replace(' ', '', $personne['numeroImmatriculation']['numeroIdentification'] ?? '');
            return $actual === $siren;
        });

        if ($rows->isEmpty()) {
            return null;
        }

        // Extraire l'identité de l'acquéreur depuis la première annonce
        $nom          = $siren;
        $typePersonne = 'pm';

        foreach ($rows as $row) {
            $lp       = json_decode($row->lp_str ?? '', true);
            $personne = is_array($lp) ? ($lp['personne'] ?? null) : null;
            if ($personne) {
                $nom          = trim($personne['denomination'] ?? $siren);
                $typePersonne = $personne['typePersonne'] ?? 'pm';
                break;
            }
        }

        $company = DB::table('companies')
            ->where('siren', $siren)
            ->whereNull('deleted_at')
            ->select(['id', 'inpi_enriched_at', 'city', 'address', 'effectifs', 'naf_code', 'name'])
            ->first();

        $inDb = $company !== null;

        // Stats
        $dates      = $rows->pluck('date_publication')->filter()->sort()->values();
        $depts      = $rows->pluck('departement')->filter()->countBy()->sortDesc();
        $topSecteur = $rows->pluck('naf_famille')->filter()->countBy()->sortDesc()->keys()->first();

        $acquisitions = $rows->map(fn ($r) => [
            'date_publication'      => $r->date_publication,
            'cedant_siren'          => $r->cedant_siren,
            'cedant_raison_sociale' => $r->cedant_raison_sociale,
            'departement'           => $r->departement,
            'naf_famille'           => $r->naf_famille,
            'code_naf'              => $r->code_naf,
        ])->values()->all();

        return [
            'identity' => [
                'nom'                  => $nom,
                'siren'                => $siren,
                'type_personne'        => $typePersonne,
                'in_db'                => $inDb,
                'inpi_enriched_at'     => $company?->inpi_enriched_at ?? null,
                'annuaire_enriched'    => $inDb && !empty($company?->city),
                'raison_sociale_db'    => $company?->name ?? null,
                'effectifs'            => $company?->effectifs ?? null,
                'naf_code'             => $company?->naf_code ?? null,
            ],
            'stats' => [
                'total'                => count($acquisitions),
                'premiere_acquisition' => $dates->first(),
                'derniere_acquisition' => $dates->last(),
                'nb_departements'      => $depts->count(),
                'top_secteur'          => $topSecteur,
            ],
            'acquisitions' => $acquisitions,
        ];
    }

    // =========================================================================
    // Recherche rapide (widget dashboard)
    // =========================================================================

    /**
     * Recherche textuelle dans les vendeurs potentiels — par SIREN (préfixe) ou raison_sociale.
     *
     * ⚡ OPT-V1 : lecture directe de la table indexée `vendeur_potentiels` (SIREN unique +
     * index `nb_signaux`) → autocomplétion < 50 ms, cold compris. Remplace la stratégie cache-first
     * (cache 177k lignes ou fallback `bodacc_scan` GROUP BY).
     */
    public function searchVendeurs(string $q, int $limit = 8): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $isSiren = (bool) preg_match('/^\d+$/', $q);
        $search  = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q);

        $rows = DB::table('vendeur_potentiels')
            ->when(
                $isSiren,
                fn ($qb) => $qb->where('siren', 'LIKE', "{$search}%"),
                fn ($qb) => $qb->where('raison_sociale', 'LIKE', "%{$search}%")
            )
            ->orderByDesc('nb_signaux')
            ->limit($limit)
            ->get(['siren', 'raison_sociale', 'code_naf', 'nb_signaux']);

        return $rows->map(fn ($r) => [
            'siren'          => $r->siren,
            'raison_sociale' => $r->raison_sociale,
            'code_naf'       => $r->code_naf,
            'nb_signaux'     => (int) $r->nb_signaux,
        ])->all();
    }

    // =========================================================================
    // Données filtres
    // =========================================================================

    /**
     * ⚡ OPT-V1 : valeurs distinctes lues sur `vendeur_potentiels` (colonne `famille` précalculée)
     * → < 10 ms au lieu de ~13 s (scan `bodacc_scan` modification + CASE WHEN famille non indexable).
     */
    public function getDistinctFamilles(): array
    {
        return Cache::remember('vendeur.familles.v2', 3600, function () {
            return DB::table('vendeur_potentiels')
                ->whereNotNull('famille')
                ->where('famille', '!=', '')
                ->distinct()
                ->orderBy('famille')
                ->pluck('famille')
                ->values()
                ->toArray();
        });
    }

    /**
     * ⚡ OPT-V1 : départements distincts (2 chiffres) lus sur `vendeur_potentiels` (colonne
     * `code_postal` précalculée = `LEFT(code_postal, 2)`) → < 10 ms au lieu de ~13 s.
     */
    public function getDistinctDepartements(): array
    {
        return Cache::remember('vendeur.departements.v2', 3600, function () {
            return DB::table('vendeur_potentiels')
                ->whereNotNull('code_postal')
                ->where('code_postal', '!=', '')
                ->distinct()
                ->orderBy('code_postal')
                ->pluck('code_postal')
                ->values()
                ->toArray();
        });
    }

    // =========================================================================
    // =========================================================================
    // Méthodes Analyse
    // =========================================================================

    /**
     * Agrégats de la page Analyse — filtrables par famille NAF.
     *
     * ⚡ OPT-V2 (OPTIMISATION.md §11) : lus sur la table précalculée `vendeur_potentiels`
     * (1 ligne/SIREN, population scorée des 24 mois). Les 7 sous-requêtes deviennent des GROUP BY
     * triviaux (< 50 ms chacune) au lieu de re-scanner `bodacc_scan` × `vendeur_scores` avec
     * JSON_EXTRACT/REGEXP non indexables (~96 s cold). Cache 24 h, réchauffé par `vendeur:rebuild-potentiels`.
     *
     * Population : `vendeur_potentiels` = SIRENs `modification` des 24 mois (hors cédants), tous scorés.
     * - distribution / confidence / total_scores / avg_score : lus sur `vendeur_scores` (GLOBAL, non filtré
     *   famille — identique à l'ancien comportement). `total_scores` reste le nb de lignes `vendeur_scores`.
     * - score_by_famille / age_dirigeant / top_departements / total_vendeurs / signal_types /
     *   en_dissolution / avec_annonce_officielle : lus sur `vendeur_potentiels`.
     *
     * Écarts assumés vs l'ancienne implémentation (consistance accrue, documentés OPTIMISATION.md §11) :
     * - 1 famille/SIREN (MAX(code_naf)) au lieu d'un comptage par-ligne → score_by_famille ne double plus
     *   les SIRENs multi-NAF.
     * - Fenêtre 24 mois glissante stricte (table) au lieu de `scan_year IN (…)` (ancien Q2/Q3/Q6 incluaient
     *   ~5 mois de 2024 hors fenêtre + les SIRENs scorés dont la modification a vieilli hors des 24 mois).
     */
    public function getAnalyseAggregates(string $famille = ''): array
    {
        $cacheKey = 'vendeur.analyse.v4.' . md5($famille);

        // TTL 26 h ≥ 2× l'intervalle du rebuild quotidien → le cold path (~2,7 s) ne réapparaît
        // jamais entre deux réchauffages (cron 00:45). Warm ~2 ms.
        return Cache::remember($cacheKey, 93600, function () use ($famille) {
            // 1. Distribution des 4 niveaux + confiance — vendeur_scores (table légère, GLOBALE)
            $dist = DB::selectOne("
                SELECT
                    SUM(level = 'tres_probable') AS tres_probable,
                    SUM(level = 'probable')      AS probable,
                    SUM(level = 'possible')      AS possible,
                    SUM(level = 'faible')        AS faible,
                    COUNT(*)                     AS total,
                    ROUND(AVG(score), 1)         AS avg_score,
                    SUM(confidence = 'high')     AS high_conf,
                    SUM(confidence = 'medium')   AS medium_conf,
                    SUM(confidence = 'low')      AS low_conf
                FROM vendeur_scores
            ");
            $distTotal = (int) ($dist->total ?? 0);

            $distribution = [
                ['level' => 'tres_probable', 'label' => 'Très probable', 'count' => (int) ($dist->tres_probable ?? 0), 'pct' => $distTotal > 0 ? round(($dist->tres_probable / $distTotal) * 100, 1) : 0],
                ['level' => 'probable',      'label' => 'Probable',      'count' => (int) ($dist->probable      ?? 0), 'pct' => $distTotal > 0 ? round(($dist->probable      / $distTotal) * 100, 1) : 0],
                ['level' => 'possible',      'label' => 'Possible',      'count' => (int) ($dist->possible      ?? 0), 'pct' => $distTotal > 0 ? round(($dist->possible      / $distTotal) * 100, 1) : 0],
                ['level' => 'faible',        'label' => 'Faible',        'count' => (int) ($dist->faible        ?? 0), 'pct' => $distTotal > 0 ? round(($dist->faible        / $distTotal) * 100, 1) : 0],
            ];

            // Base filtrable par famille sur la table précalculée
            $base = fn () => DB::table('vendeur_potentiels')
                ->when($famille !== '', fn ($q) => $q->where('famille', $famille));

            // 2. Score vendeur moyen par famille NAF (exclut « Autres / Non classé »)
            $scoreByFamille = $base()
                ->where('famille', '!=', 'Autres / Non classé')
                ->whereNotNull('famille')
                ->groupBy('famille')
                ->select('famille', DB::raw('ROUND(AVG(vendeur_score), 1) AS avg_score'), DB::raw('COUNT(*) AS count'))
                ->orderByDesc('avg_score')
                ->get();

            // 3. Répartition âge des dirigeants par décennie (GLOBAL — non filtré famille, comme l'ancien)
            $ageRows = DB::table('vendeur_potentiels')
                ->whereNotNull('age_dirigeant')
                ->selectRaw('FLOOR(age_dirigeant / 10) * 10 AS tranche, COUNT(*) AS count')
                ->groupBy('tranche')
                ->havingRaw('tranche BETWEEN 20 AND 90')
                ->orderBy('tranche')
                ->get();

            // 4. Top 10 départements très probables (DOM-TOM via departement_carte)
            $deptRows = $base()
                ->where('vendeur_level', 'tres_probable')
                ->whereNotNull('departement_carte')
                ->where('departement_carte', '!=', '')
                ->selectRaw('departement_carte AS dept, COUNT(*) AS count')
                ->groupBy('dept')
                ->orderByDesc('count')
                ->limit(10)
                ->get();

            // 5+6+7. Total + types de signaux + dissolution + annonce officielle — une seule passe
            $agg = $base()
                ->selectRaw('
                    COUNT(*)                       AS total_vendeurs,
                    SUM(signal_direction)          AS direction,
                    SUM(signal_capital)            AS capital,
                    SUM(signal_siege)              AS siege,
                    SUM(en_dissolution)            AS en_dissolution,
                    SUM(has_official_listing = 1)  AS avec_annonce
                ')
                ->first();

            $totalVendeurs = (int) ($agg->total_vendeurs ?? 0);
            $avecAnnonce   = (int) ($agg->avec_annonce ?? 0);
            $sig           = $agg;

            return [
                'distribution'     => $distribution,
                'score_by_famille' => $scoreByFamille->map(fn ($r) => [
                    'famille'   => $r->famille,
                    'avg_score' => (float) $r->avg_score,
                    'count'     => (int) $r->count,
                ])->all(),
                'age_dirigeant'    => $ageRows->map(fn ($r) => [
                    'tranche' => (int) $r->tranche,
                    'label'   => $r->tranche . '–' . ($r->tranche + 9) . ' ans',
                    'count'   => (int) $r->count,
                ])->all(),
                'top_departements' => $deptRows->map(fn ($r) => [
                    'dept'  => $r->dept,
                    'count' => (int) $r->count,
                ])->all(),
                'total_scores'     => $distTotal,
                'total_vendeurs'   => $totalVendeurs,
                'avg_score'        => (float) ($dist->avg_score ?? 0),
                'confidence'       => [
                    'high'   => (int) ($dist->high_conf   ?? 0),
                    'medium' => (int) ($dist->medium_conf ?? 0),
                    'low'    => (int) ($dist->low_conf    ?? 0),
                ],
                'signal_types'            => [
                    'direction' => (int) ($sig->direction ?? 0),
                    'capital'   => (int) ($sig->capital   ?? 0),
                    'siege'     => (int) ($sig->siege     ?? 0),
                ],
                'avec_annonce_officielle' => $avecAnnonce,
                'en_dissolution'          => (int) ($sig->en_dissolution ?? 0),
            ];
        });
    }


    /**
     * Évolution mensuelle des signaux BODACC sur N mois — filtrables par famille.
     *
     * ⚡ OPT-V2 (OPTIMISATION.md §11) : seule méthode Analyse qui reste sur `bodacc_scan` — la
     * granularité par mois (un SIREN ↔ plusieurs annonces réparties sur N mois) ne tient pas dans
     * la table `vendeur_potentiels` (1 ligne/SIREN). Traitée en **Stratégie A** (cache warming) :
     * TTL 26 h + réchauffage des vues par défaut (months 6/12/24, famille='') par
     * `vendeur:rebuild-potentiels` → le cold path (~17 s) n'est jamais subi sur la vue par défaut.
     * Les vues filtrées par famille gardent leur cold path (limite assumée, idem OPT-C1).
     */
    public function getSignauxMensuel(int $months = 12, string $famille = ''): array
    {
        $cacheKey = 'vendeur.signaux_mensuel.v2.' . $months . '.' . md5($famille);

        return Cache::remember($cacheKey, 93600, function () use ($months, $famille) {
            $scanYears = $this->getModificationScanYears();
            $startDate = now()->subMonths($months)->startOfMonth()->toDateString();
            $driver    = DB::getDriverName();

            $monthExpr = match ($driver) {
                'mysql'  => "DATE_FORMAT(date_publication, '%Y-%m')",
                'sqlite' => "strftime('%Y-%m', date_publication)",
                'pgsql'  => "TO_CHAR(date_publication, 'YYYY-MM')",
                default  => null,
            };

            if ($monthExpr === null) {
                $rawRows = DB::table('bodacc_scan')
                    ->where('type_annonce', 'modification')
                    ->whereIn('scan_year', $scanYears)
                    ->whereDate('date_publication', '>=', $startDate)
                    ->when($famille !== '', fn ($q) => $q->whereRaw("({$this->familleSql}) = ?", [$famille]))
                    ->select(['date_publication'])
                    ->get();

                $grouped = [];
                foreach ($rawRows as $row) {
                    $month = substr((string) $row->date_publication, 0, 7);
                    if (! preg_match('/^\d{4}-\d{2}$/', $month)) {
                        continue;
                    }
                    $grouped[$month] = ($grouped[$month] ?? 0) + 1;
                }
                ksort($grouped);

                return array_map(
                    fn ($month, $count) => ['month' => $month, 'count' => $count],
                    array_keys($grouped),
                    array_values($grouped)
                );
            }

            $query = DB::table('bodacc_scan')
                ->selectRaw("{$monthExpr} AS month, COUNT(*) AS count")
                ->where('type_annonce', 'modification')
                ->whereIn('scan_year', $scanYears)
                ->whereDate('date_publication', '>=', $startDate)
                ->when($famille !== '', fn ($q) => $q->whereRaw("({$this->familleSql}) = ?", [$famille]))
                ->groupBy('month')
                ->orderBy('month');

            return $query->get()
                ->map(fn ($r) => ['month' => $r->month, 'count' => (int) $r->count])
                ->all();
        });
    }

    /**
     * Statistiques agrégées sur la table listings (annonces de cession officielles).
     * Pas de filtre famille — listings n'a pas de code NAF mappé aux familles.
     * Cache 1h (données quotidiennes — cron listings:scrape à 07h00).
     */
    public function getListingsStats(): array
    {
        return Cache::remember('vendeur.listings_stats.v1', 3600, function () {
            // Agrégat sources + SIREN résolus en une passe (Pattern 6)
            $row = DB::selectOne("
                SELECT
                    COUNT(*)                                                           AS total,
                    SUM(CASE WHEN source = 'jal'             THEN 1 ELSE 0 END)       AS jal_total,
                    SUM(CASE WHEN source = 'greffe'          THEN 1 ELSE 0 END)       AS greffe_total,
                    SUM(CASE WHEN source = 'transentreprise' THEN 1 ELSE 0 END)       AS transentreprise_total,
                    SUM(CASE WHEN siren IS NOT NULL          THEN 1 ELSE 0 END)       AS siren_resolved
                FROM listings
                WHERE is_active = 1
            ");

            // Top 5 départements (colonne `departement` déjà extraite à l'import)
            $deptRows = DB::select("
                SELECT departement AS dept, COUNT(*) AS count
                FROM listings
                WHERE is_active = 1
                  AND departement IS NOT NULL AND departement != ''
                GROUP BY departement
                ORDER BY count DESC
                LIMIT 5
            ");

            return [
                'total'                => (int) ($row->total                ?? 0),
                'jal_total'            => (int) ($row->jal_total            ?? 0),
                'greffe_total'         => (int) ($row->greffe_total         ?? 0),
                'transentreprise_total'=> (int) ($row->transentreprise_total ?? 0),
                'siren_resolved'       => (int) ($row->siren_resolved       ?? 0),
                'top_depts'            => array_map(fn ($r) => [
                    'dept'  => $r->dept,
                    'count' => (int) $r->count,
                ], $deptRows),
            ];
        });
    }

    /**
     * Items individuels pour la vue carte des annonces légales.
     *
     * Retourne tous les listings actifs avec les champs nécessaires aux popups carte :
     * titre, source, commune, département, siren (pour lien fiche vendeur), url (fallback).
     * Cache 3600s — données journalières.
     */
    public function getListingsMapItems(): array
    {
        // v2 : + lat/lng, prix/motif/date (popups markers carte d'accueil), dept canonique via
        // listingDeptSql() (Corse 2a/2b → 20), titre/commune/motif décodés (entités HTML du scraper).
        // v3 : coords = adresse entreprise (SIREN géocodé) sinon commune de l'annonce (listings:geocode).
        // v4 : déduplication par SIREN (greffe>jal>transentreprise, même ROW_NUMBER que getListings/
        //      getListingsMapData) — sinon un SIREN présent en JAL ET Greffe produit 2 markers au zoom ≥ 8,
        //      total markers > compteur du cercle (dédupliqué). Annonces sans SIREN toujours incluses.
        return Cache::remember('vendeur.listings_map_items.v4', 3600, function () {
            $deptSql = $this->listingDeptSql('l.departement');

            $rows = DB::select("
                SELECT
                    l.id,
                    l.siren,
                    l.titre,
                    l.source,
                    l.commune,
                    {$deptSql} AS departement,
                    l.prix_demande,
                    l.motif_cession,
                    l.date_publication,
                    l.url,
                    COALESCE(c.latitude,  l.latitude)  AS lat,
                    COALESCE(c.longitude, l.longitude) AS lng
                FROM listings l
                LEFT JOIN (
                    SELECT id, ROW_NUMBER() OVER (
                        PARTITION BY siren
                        ORDER BY CASE source
                            WHEN 'greffe' THEN 1
                            WHEN 'jal'    THEN 2
                            ELSE 3
                        END ASC, date_publication DESC
                    ) AS rn
                    FROM listings
                    WHERE is_active = 1 AND siren IS NOT NULL
                ) dedup ON dedup.id = l.id
                LEFT JOIN companies c ON c.siren = l.siren AND c.deleted_at IS NULL
                WHERE l.is_active = 1
                  AND (l.siren IS NULL OR dedup.rn = 1)
                ORDER BY l.date_publication DESC
            ");

            return array_map(fn ($r) => [
                'id'               => (int) $r->id,
                'siren'            => $r->siren,
                'titre'            => html_entity_decode((string) $r->titre, ENT_QUOTES | ENT_HTML5),
                'source'           => $r->source,
                'commune'          => $r->commune !== null ? html_entity_decode((string) $r->commune, ENT_QUOTES | ENT_HTML5) : null,
                'departement'      => $r->departement,
                'prix_demande'     => $r->prix_demande !== null ? (int) $r->prix_demande : null,
                'motif_cession'    => $r->motif_cession !== null ? html_entity_decode((string) $r->motif_cession, ENT_QUOTES | ENT_HTML5) : null,
                'date_publication' => $r->date_publication,
                'url'              => $r->url,
                'lat'              => $r->lat !== null ? (float) $r->lat : null,
                'lng'              => $r->lng !== null ? (float) $r->lng : null,
            ], $rows);
        });
    }

    /**
     * SIRENs des entreprises ayant un PLAN DE CESSION ouvert (vente judiciaire en cours).
     *
     * Sous-signal le plus chaud d'une reprise : le tribunal cède activement l'entreprise.
     * Dérivé du jeu de base déjà caché (`buildAnnoncesBaseSet`, scan `plan de cession`) — réutilisé
     * comme flag/filtre partout où une reprise est affichée (carte, liste Opportunités, fiche).
     *
     * @return array<int, string> SIRENs distincts
     */
    public function getPlanCessionSirens(): array
    {
        return Cache::remember('vendeur.plan_cession_sirens.v1', 1800, function () {
            return collect($this->buildAnnoncesBaseSet())
                ->pluck('siren')
                ->filter()
                ->unique()
                ->values()
                ->all();
        });
    }

    /**
     * Nombre de plans de cession ouverts par département (clés alignées sur departmentCoordinates).
     * Alimente le popup département de la carte d'accueil (« dont X plan de cession »).
     *
     * @return array<string, int> [dept => count]
     */
    public function getPlanCessionByDept(): array
    {
        return Cache::remember('vendeur.plan_cession_by_dept.v2', 1800, function () {
            // 1 entreprise = 1 plan de cession ouvert. `buildAnnoncesBaseSet()` renvoie une ligne par
            // annonce BODACC (jugement + rectificatifs peuvent matcher « plan de cession ») → dédupliquer
            // par SIREN avant le comptage, sinon le popup « dont X » surcompte et diverge du badge et de
            // `getPlanCessionSirens()` (tous deux distincts).
            return collect($this->buildAnnoncesBaseSet())
                ->filter(fn ($r) => ! empty($r['departement']) && ! empty($r['siren']))
                ->unique('siren')
                ->groupBy('departement')
                ->map(fn ($g) => $g->count())
                ->all();
        });
    }

    /**
     * Données cartographiques des annonces légales — agrégats par département.
     *
     * Utilisé par la vue carte de la page Annonces (onglet Annonces légales).
     * Pas de filtre famille — les listings n'ont pas de code NAF structuré.
     */
    /**
     * Expression SQL canonique du code département depuis `listings.departement`.
     *
     * Aligne la couche annonces sur les clés de `departmentCoordinates` (front) et sur les couches
     * reprises/vendeurs (issues du code postal) :
     *   – Corse "2a"/"2b" (insensible à la casse) → "20" ;
     *   – DOM "97x"/"98x" → 3 caractères ;
     *   – métropole → 2 caractères.
     *
     * À réutiliser partout où l'on extrait un code département de `listings.departement`
     * (agrégation carte, filtre dept, liste des départements) — sinon les annonces corses
     * disparaissent de la carte et ne matchent pas le filtre "20".
     */
    private function listingDeptSql(string $column = 'departement'): string
    {
        return "CASE
            WHEN LOWER(SUBSTR({$column}, 1, 2)) IN ('2a', '2b') THEN '20'
            WHEN SUBSTR({$column}, 1, 2) IN ('97', '98')        THEN SUBSTR({$column}, 1, 3)
            ELSE SUBSTR({$column}, 1, 2)
        END";
    }

    public function getListingsMapData(): array
    {
        // v2 : déduplication par SIREN (cohérence cercle ↔ tableau, cf. getListings) + code département
        // canonique (Corse 2a/2b → 20). v3 : + compteurs par tranche de fraîcheur (date_publication).
        return Cache::remember('vendeur.listings_map.v3', 3600, function () {
            $deptSql = $this->listingDeptSql('base.departement');

            // Compteurs par tranche de fraîcheur (filtre période côté front, 0 requête en plus) —
            // basés sur `date_publication`. Cutoffs (YYYY-MM-DD) issus de Freshness, rafraîchis 1h.
            [$d7, $d30, $d90, $d365] = \App\Support\Freshness::cutoffs();

            // Déduplication identique à getListings() : pour un SIREN résolu présent dans plusieurs
            // sources, on ne compte que la meilleure (greffe > jal > transentreprise). Les annonces
            // sans SIREN (Transentreprise) sont toujours comptées (pas de doublon possible).
            $rows = DB::select("
                SELECT
                    {$deptSql} AS dept,
                    COUNT(*)                                                     AS total,
                    SUM(base.source = 'jal')                                     AS jal,
                    SUM(base.source = 'greffe')                                  AS greffe,
                    SUM(base.source = 'transentreprise')                         AS transentreprise,
                    SUM(base.date_publication >= '{$d7}')                        AS count_7d,
                    SUM(base.date_publication >= '{$d30}')                       AS count_30d,
                    SUM(base.date_publication >= '{$d90}')                       AS count_90d,
                    SUM(base.date_publication >= '{$d365}')                      AS count_365d
                FROM listings base
                LEFT JOIN (
                    SELECT id,
                        ROW_NUMBER() OVER (
                            PARTITION BY siren
                            ORDER BY CASE source
                                WHEN 'greffe' THEN 1
                                WHEN 'jal'    THEN 2
                                ELSE 3
                            END ASC, date_publication DESC
                        ) AS rn
                    FROM listings
                    WHERE is_active = 1 AND siren IS NOT NULL
                ) dedup ON dedup.id = base.id
                WHERE base.is_active = 1
                  AND base.departement IS NOT NULL
                  AND base.departement != ''
                  AND (base.siren IS NULL OR dedup.rn = 1)
                GROUP BY dept
                ORDER BY total DESC
            ");

            return array_map(fn ($r) => [
                'dept'             => $r->dept,
                'total'            => (int) $r->total,
                'jal'              => (int) $r->jal,
                'greffe'           => (int) $r->greffe,
                'transentreprise'  => (int) $r->transentreprise,
                'count_7d'         => (int) $r->count_7d,
                'count_30d'        => (int) $r->count_30d,
                'count_90d'        => (int) $r->count_90d,
                'count_365d'       => (int) $r->count_365d,
            ], $rows);
        });
    }

    /**
     * Carte d'accueil — annonces officielles actives agrégées par département.
     *
     * Couche "Annonces" de la carte d'accueil (`/`). Réutilise getListingsMapData() (déjà cachée,
     * DOM-TOM aware) et normalise la shape sur les couches Opportunités/Vendeurs : {department, count}
     * + détail par source pour les popups. Pas de dimension famille (les listings n'ont pas de code
     * NAF structuré) → couche non filtrable par secteur (assumé, cf. getListingsMapData).
     *
     * @return array<int, array{department: string, count: int, jal: int, greffe: int, transentreprise: int}>
     */
    public function getCarteAnnonces(): array
    {
        return array_map(fn ($r) => [
            'department'      => (string) $r['dept'],
            'count'           => (int) $r['total'],
            'jal'             => (int) $r['jal'],
            'greffe'          => (int) $r['greffe'],
            'transentreprise' => (int) $r['transentreprise'],
            'count_7d'        => (int) $r['count_7d'],
            'count_30d'       => (int) $r['count_30d'],
            'count_90d'       => (int) $r['count_90d'],
            'count_365d'      => (int) $r['count_365d'],
        ], $this->getListingsMapData());
    }

    /**
     * Date de la donnée la plus récente des deux couches de ce repository, pour la carte d'accueil :
     * dernier signal vendeur et dernière annonce publiée.
     *
     * Affichées sous le filtre « Fraîcheur » — les couches n'avancent pas au même rythme, et la
     * couche Vendeurs a en plus un décalage structurel : elle est servie par `vendeur_potentiels`,
     * reconstruite chaque nuit (`vendeur:rebuild-potentiels`, 00h45). Les signaux BODACC arrivés
     * depuis le dernier rebuild n'y sont donc pas encore. Sans cette date affichée, « 7 derniers
     * jours » peut sembler cassé alors qu'il est simplement en attente du prochain rebuild.
     *
     * Les deux `MAX()` coûtent < 1 ms (index `dernier_signal`, table `listings` minuscule) mais sont
     * cachés comme le reste de la page : le chargement warm ne doit toucher aucune table.
     *
     * @return array{vendeurs: ?string, annonces: ?string}
     */
    public function getCarteMaxDates(): array
    {
        return Cache::remember(CacheKeys::CARTE_FRESHNESS_VENDEUR, CacheKeys::CARTE_TTL, fn () => [
            'vendeurs' => DB::table('vendeur_potentiels')->max('dernier_signal') ?: null,
            'annonces' => DB::table('listings')->where('is_active', true)->max('date_publication') ?: null,
        ]);
    }

    // =========================================================================
    // Helpers privés

    // =========================================================================

    // =========================================================================
    // Carte géographique
    // =========================================================================

    /**
     * Agrégation des vendeurs potentiels par département (pour les cercles CartographicMap).
     *
     * Retourne un GeographicDataPoint[] avec :
     *   – excellent = nb de vendeurs "tres_probable"
     *   – good      = nb de vendeurs "probable"
     *   – avg_score = score vendeur moyen du département (default 50 si aucun)
     *
     * ⚡ OPT-V2 (OPTIMISATION.md §11) : un simple GROUP BY sur la table précalculée
     * `vendeur_potentiels` (colonne `departement_carte` DOM-TOM précalculée) → < 30 ms au lieu de
     * ~28 s (re-scan `bodacc_scan` × `vendeur_scores`). Cache 26 h (93 600 s), réchauffé par le rebuild.
     */
    public function getVendeurGeographicData(string $famille = ''): Collection
    {
        $cacheKey = 'vendeur.carte_geo.v3.' . md5($famille);
        return Cache::remember($cacheKey, 93600, function () use ($famille) {
            $rows = DB::table('vendeur_potentiels')
                ->when($famille !== '', fn ($q) => $q->where('famille', $famille))
                ->whereNotNull('departement_carte')
                ->where('departement_carte', '!=', '')
                ->groupBy('departement_carte')
                ->orderByRaw('COUNT(*) DESC')
                ->get([
                    DB::raw('departement_carte AS department'),
                    DB::raw('COUNT(*) AS count'),
                    DB::raw("SUM(vendeur_level = 'tres_probable') AS excellent"),
                    DB::raw("SUM(vendeur_level = 'probable') AS good"),
                    DB::raw('ROUND(COALESCE(AVG(vendeur_score), 50), 1) AS avg_score'),
                ]);

            return collect($rows)->map(fn ($r) => [
                'department' => $r->department,
                'count'      => (int) $r->count,
                'excellent'  => (int) $r->excellent,
                'good'       => (int) $r->good,
                'avg_score'  => (float) $r->avg_score,
            ])->values();
        });
    }

    /**
     * Carte d'accueil — vendeurs potentiels agrégés par (département × famille NAF).
     *
     * Alimente la couche "Vendeurs" de la carte d'accueil (`/`). Lit la table précalculée
     * `vendeur_potentiels` : `famille` (figée via NafService::buildFamilleSQL au rebuild — MÊME
     * expression que la couche Opportunités → libellés identiques) et `departement_carte`
     * (déjà DOM-TOM aware). Groupé par famille pour le filtrage secteur 100 % côté client
     * (la vue par défaut somme les familles par département).
     *
     * ⚡ Caché (CacheKeys::CARTE_VENDEURS, TTL CARTE_TTL = 90 min). Réchauffage possible via une
     * tâche planifiée dédiée ; le calcul reste un GROUP BY trivial sur table indexée.
     *
     * @return Collection<int, array{department: string, famille: string, count: int}>
     */
    public function getVendeursByDeptFamille(): Collection
    {
        return Cache::remember(CacheKeys::CARTE_VENDEURS, CacheKeys::CARTE_TTL, function () {
            // Compteurs par tranche de fraîcheur (filtre période côté front, 0 requête en plus) —
            // basés sur `dernier_signal` (date du dernier signal). Cutoffs rafraîchis par carte:warm.
            [$d7, $d30, $d90, $d365] = \App\Support\Freshness::cutoffs();

            $rows = DB::table('vendeur_potentiels')
                ->whereNotNull('departement_carte')
                ->where('departement_carte', '!=', '')
                ->groupBy('departement_carte', 'famille')
                ->get([
                    DB::raw('departement_carte AS department'),
                    DB::raw('famille AS famille'),
                    DB::raw('COUNT(*) AS count'),
                    DB::raw("SUM(dernier_signal >= '{$d7}') AS count_7d"),
                    DB::raw("SUM(dernier_signal >= '{$d30}') AS count_30d"),
                    DB::raw("SUM(dernier_signal >= '{$d90}') AS count_90d"),
                    DB::raw("SUM(dernier_signal >= '{$d365}') AS count_365d"),
                ]);

            return collect($rows)->map(fn ($r) => [
                'department' => (string) $r->department,
                'famille'    => (string) ($r->famille ?? ''),
                'count'      => (int) $r->count,
                'count_7d'   => (int) $r->count_7d,
                'count_30d'  => (int) $r->count_30d,
                'count_90d'  => (int) $r->count_90d,
                'count_365d' => (int) $r->count_365d,
            ])->values();
        });
    }

    /**
     * Vendeurs potentiels géolocalisés pour les marqueurs individuels (zoom >= 8).
     *
     * Filtre sur les companies qui ont un score vendeur (vendeur_scores) ET des coordonnées,
     * dans les départements visibles passés en paramètre. Max 300 résultats, triés par score desc.
     * Le score vendeur remplace le score M&A dans CompanyMapData.score/level côté frontend.
     */
    public function getVendeurCompaniesMap(array $departments, ?array $bounds = null): array
    {
        if (empty($departments)) {
            return [];
        }

        $build = function () use ($departments, $bounds) {
            $query = DB::table('companies AS c')
                ->join('vendeur_scores AS vs', 'vs.siren', '=', 'c.siren')
                ->whereNull('c.deleted_at')
                ->whereNotNull('c.latitude')
                ->whereNotNull('c.longitude')
                ->where(function ($q) use ($departments) {
                    foreach ($departments as $dept) {
                        $q->orWhere('c.postal_code', 'LIKE', substr((string) $dept, 0, 2) . '%');
                    }
                })
                ->select([
                    'c.siren', 'c.name', 'c.city', 'c.postal_code', 'c.health_status', 'c.effectifs',
                    'c.latitude', 'c.longitude',
                    'vs.score AS vendeur_score', 'vs.level AS vendeur_level',
                ])
                ->orderByDesc('vs.score')
                // Plafond élargi quand on filtre par cadre visible (couverture locale complète au zoom).
                ->limit($bounds ? 1000 : 300);

            // Restreint au cadre réellement visible (zoom ≥ 8) → le plafond ne tronque plus les points en vue.
            if ($bounds !== null) {
                $query->whereBetween('c.latitude', [$bounds['south'], $bounds['north']])
                    ->whereBetween('c.longitude', [$bounds['west'], $bounds['east']]);
            }

            return $query->get()->map(fn($c) => [
                'siren'         => $c->siren,
                'name'          => $c->name,
                'city'          => $c->city,
                // Repli de localisation côté carte quand `city` est absente (nom du département).
                'postal_code'   => $c->postal_code,
                'health_status' => $c->health_status,
                'effectifs'     => $c->effectifs,
                'score'         => $c->vendeur_score !== null ? (int) $c->vendeur_score : null,
                'level'         => $c->vendeur_level,
                'latitude'      => (float) $c->latitude,
                'longitude'     => (float) $c->longitude,
            ])->values()->all();
        };

        // Vue par viewport (bounds) : dépendante du cadre → non cachée (clés infinies). Sinon cache 1h par dept-combo.
        if ($bounds !== null) {
            return $build();
        }

        // v2 (août 2026) : le payload porte désormais `postal_code` (repli de localisation carte)
        // → bump obligatoire, sinon les entrées v1 sans ce champ survivent jusqu'au TTL (1 h).
        $cacheKey = 'vendeur.companies_map.v2.' . md5(implode(',', array_map('strval', $departments)));

        return Cache::remember($cacheKey, 3600, $build);
    }

    /**
     * Années couvertes par la fenêtre de 24 mois — permet d'utiliser bodacc_scan_year_type_idx.
     */
    private function getModificationScanYears(): array
    {
        $minYear = (int) now()->subMonths(24)->format('Y');
        $maxYear = (int) now()->format('Y');
        return range($minYear, $maxYear);
    }

    private static function extractModifDetail(?string $raw): ?string
    {
        if (!$raw) return null;
        $decoded = json_decode($raw, true);
        if (is_array($decoded) && isset($decoded['descriptif'])) {
            return mb_substr(trim($decoded['descriptif']), 0, 200);
        }
        return mb_substr(trim($raw), 0, 200);
    }

    /**
     * Feed d'annonces officielles BODACC — plans de cession.
     * Source : bodacc_announcements (content LIKE '%plan de cession%')
     * jointure companies pour SIREN + NAF + département.
     *
     * @return array{data: list<array>, total: int, per_page: int, current_page: int, last_page: int}
     */
    public function getAnnonces(array $filters, int $perPage = 25): array
    {
        $page    = max(1, (int) ($filters['page'] ?? 1));
        $search  = trim($filters['search'] ?? '');
        $dept    = trim($filters['departement'] ?? '');
        $famille = trim($filters['famille'] ?? '');

        // Jeu de base complet (≈ 486 annonces) mis en cache : le LIKE '%plan de cession%'
        // est un scan non-indexable de bodacc_announcements (1,12M lignes, ~10s). On ne le
        // paie qu'une fois par TTL ; filtres (search/dept/famille) et pagination en PHP.
        $base = $this->buildAnnoncesBaseSet();

        // ── FILTRES PHP — sémantique identique à l'ancienne requête SQL ──────────
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $base = array_filter($base, function ($r) use ($needle, $search) {
                $nameMatch  = $r['raison_sociale'] !== null
                    && mb_strpos(mb_strtolower($r['raison_sociale']), $needle) !== false;
                $sirenMatch = $r['siren'] !== null && str_starts_with($r['siren'], $search);
                return $nameMatch || $sirenMatch;
            });
        }

        if ($dept !== '') {
            $base = array_filter($base, fn ($r) => $r['departement'] === $dept);
        }

        if ($famille !== '') {
            $base = array_filter($base, fn ($r) => $r['famille'] === $famille);
        }

        $base   = array_values($base);
        $total  = count($base);
        $offset = ($page - 1) * $perPage;

        // Le jeu de base est déjà trié date DESC (ORDER BY dans buildAnnoncesBaseSet).
        $data = array_slice($base, $offset, $perPage);

        return [
            'data'         => $data,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Départements distincts présents dans les annonces officielles.
     * Dérivé du même jeu de base caché que getAnnonces() — supprime le 2e scan LIKE.
     */
    public function getAnnoncesDepartements(): array
    {
        $depts = [];
        foreach ($this->buildAnnoncesBaseSet() as $r) {
            if (!empty($r['departement'])) {
                $depts[$r['departement']] = true;
            }
        }
        $depts = array_keys($depts);
        sort($depts);

        return $depts;
    }

    /**
     * Jeu de base complet des annonces « plan de cession » (BODACC), enrichi et mis en cache.
     * La famille NAF est calculée en SQL au build → filtrage PHP par égalité ensuite.
     * Cache 30 min — le set ne change qu'au scan BODACC quotidien.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildAnnoncesBaseSet(): array
    {
        return Cache::remember('vendeur.annonces_base.v1', 1800, function () {
            $familleSql = $this->nafService->buildFamilleSQL('c.naf_code', withDot: true);

            $rows = DB::table('bodacc_announcements AS ba')
                ->leftJoin('companies AS c', function ($join) {
                    $join->on('c.id', '=', 'ba.company_id')
                         ->whereNull('c.deleted_at');
                })
                ->leftJoinSub(
                    DB::table('vendeur_scores')->select(['siren', 'score', 'level']),
                    'vs',
                    fn ($j) => $j->on('vs.siren', '=', 'c.siren')
                )
                ->where('ba.content', 'LIKE', '%plan de cession%')
                ->select([
                    'ba.id',
                    'ba.date',
                    'ba.content',
                    'ba.category',
                    'c.siren',
                    'c.name AS raison_sociale',
                    'c.naf_code AS code_naf',
                    DB::raw("IF(LEFT(c.postal_code, 2) IN ('97', '98'), LEFT(c.postal_code, 3), LEFT(c.postal_code, 2)) AS departement"),
                    'c.city',
                    'vs.score AS vendeur_score',
                    'vs.level AS vendeur_level',
                    DB::raw("({$familleSql}) AS famille"),
                ])
                ->orderByDesc('ba.date')
                ->get();

            return $rows->map(function ($row) {
                $nature = null;
                $parts  = explode(' | ', $row->content ?? '', 4);
                foreach ($parts as $part) {
                    $decoded = json_decode($part, true);
                    if (is_array($decoded) && isset($decoded['nature'])) {
                        $nature = $decoded['nature'];
                        break;
                    }
                }

                return [
                    'id'             => $row->id,
                    'date'           => $row->date,
                    'siren'          => $row->siren,
                    'raison_sociale' => $row->raison_sociale,
                    'code_naf'       => $row->code_naf,
                    'departement'    => $row->departement,
                    'city'           => $row->city,
                    'nature'         => $nature ?? 'Plan de cession',
                    'category'       => $row->category,
                    'vendeur_score'  => $row->vendeur_score !== null ? (int) $row->vendeur_score : null,
                    'vendeur_level'  => $row->vendeur_level,
                    'famille'        => $row->famille,
                ];
            })->values()->all();
        });
    }

    public function getListings(array $filters, int $perPage = 25): array
    {
        $page      = max(1, (int) ($filters['page'] ?? 1));
        $search    = trim($filters['search'] ?? '');
        // departement : valeur unique (string) OU plusieurs (array) → whereIn.
        $depts     = array_values(array_filter(
            array_map(fn ($d) => trim((string) $d), (array) ($filters['departement'] ?? [])),
            fn ($d) => $d !== '',
        ));
        $subSource = trim($filters['sub_source'] ?? '');
        // Tri (carte d'accueil — en-têtes cliquables). Whitelist stricte : la valeur finit dans un
        // orderByRaw. Défaut inchangé (`date_publication` desc = feed d'annonces).
        $sortBy    = in_array($filters['sort_by'] ?? '', ['titre', 'commune', 'prix_demande', 'vendeur_score', 'date_publication', 'secteur_raw'], true)
            ? $filters['sort_by'] : 'date_publication';
        $sortDir   = ($filters['sort_dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        $valuationSub = DB::table('company_valuations')
            ->select(['company_id', DB::raw('MAX(valuation_median) AS valuation_median')])
            ->groupBy('company_id');

        // Déduplication JAL/Greffe : pour un même SIREN résolu, on ne garde que la meilleure source
        // Priorité : greffe(1) > jal(2) > transentreprise(3), puis date_publication DESC.
        // Les annonces sans SIREN (Transentreprise) sont toujours incluses (pas de doublon possible).
        $dedupSub = DB::table('listings')
            ->select([
                'id',
                DB::raw("ROW_NUMBER() OVER (
                    PARTITION BY siren
                    ORDER BY CASE source
                        WHEN 'greffe' THEN 1
                        WHEN 'jal'    THEN 2
                        ELSE 3
                    END ASC, date_publication DESC
                ) AS rn"),
            ])
            ->where('is_active', true)
            ->whereNotNull('siren');

        $query = DB::table('listings')
            ->leftJoinSub($dedupSub, 'dedup', fn ($j) => $j->on('dedup.id', '=', 'listings.id'))
            ->leftJoin('companies AS c', function ($j) {
                $j->on('c.siren', '=', 'listings.siren')->whereNull('c.deleted_at');
            })
            ->leftJoin('vendeur_scores AS vs', 'vs.siren', '=', 'listings.siren')
            ->leftJoinSub($valuationSub, 'cv', fn ($j) => $j->on('cv.company_id', '=', 'c.id'))
            ->where('listings.is_active', true);

        // Filtre sous-source (jal | greffe | transentreprise) — sans filtre = toutes sources combinées
        if ($subSource !== '' && $subSource !== 'all') {
            // Filtre par source spécifique : pas de déduplication inter-sources
            $query->where('listings.source', $subSource);
        } else {
            // Toutes sources combinées : déduplication pour éviter les doublons SIREN JAL/Greffe
            // Transentreprise sans SIREN → toujours inclus (pas de doublon possible)
            // Pour les SIRENs résolus → seulement la meilleure source (rn = 1)
            $query->where(function ($q) {
                $q->whereNull('listings.siren')
                  ->orWhere('dedup.rn', '=', 1);
            });
        }

        if ($search !== '') {
            // Échappement des wildcards SQL (convention projet) — sans ça un `%` saisi par
            // l'utilisateur ferait matcher toute la table.
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);

            $query->where(function ($q) use ($escaped) {
                $q->where('listings.titre', 'LIKE', "%{$escaped}%")
                  ->orWhere('listings.secteur_raw', 'LIKE', "%{$escaped}%")
                  ->orWhere('listings.commune', 'LIKE', "%{$escaped}%")
                  // SIREN + raison sociale : la jointure `companies AS c` existe déjà ci-dessus,
                  // aucune requête supplémentaire. Sans ça, chercher un SIREN sur la couche
                  // Annonces ne renvoyait jamais rien (le placeholder l'annonce pourtant).
                  ->orWhere('listings.siren', 'LIKE', "{$escaped}%")
                  ->orWhere('c.name', 'LIKE', "%{$escaped}%");
            });
        }

        if (!empty($depts)) {
            // Filtre sur le code département CANONIQUE (Corse 2a/2b → 20, DOM 3 car.) — cohérent
            // avec les cercles de la carte et le dropdown (getListingsDepartements), qui sont canoniques.
            $deptSqlFilter = $this->listingDeptSql('listings.departement');
            $ph            = implode(',', array_fill(0, count($depts), '?'));
            $query->whereRaw("({$deptSqlFilter}) IN ({$ph})", $depts);
        }

        // Filtre de fraîcheur (carte d'accueil) — `since_days` (7/30/90/365) sur date_publication.
        if ($cutoff = \App\Support\Freshness::cutoffFor($filters['since_days'] ?? null)) {
            $query->where('listings.date_publication', '>=', $cutoff);
        }

        $deptSqlSelect = $this->listingDeptSql('listings.departement');
        $total = $query->count();

        $this->applyListingSort($query, $sortBy, $sortDir);

        $rows  = $query->forPage($page, $perPage)
            ->get([
                'listings.id', 'listings.source', 'listings.titre', 'listings.secteur_raw',
                'listings.departement', 'listings.commune', 'listings.prix_demande',
                'listings.ca_min', 'listings.ca_max', 'listings.motif_cession',
                'listings.date_publication', 'listings.siren', 'listings.url',
                // Commune géocodée par `listings:geocode` — 230/326 annonces, alors que seules 2
                // ont une `companies.latitude`. Sans ces colonnes, le tableau de la carte d'accueil
                // ne pouvait localiser précisément presque aucune annonce (repli préfecture).
                'listings.latitude', 'listings.longitude',
                DB::raw("({$deptSqlSelect}) AS dept_canonical"),
                'c.effectifs AS effectifs',
                'vs.score AS vendeur_score',
                'vs.level AS vendeur_level',
                'cv.valuation_median AS valuation_median',
            ]);

        return [
            'data'         => $rows,
            'total'        => $total,
            'per_page'     => $perPage,
            'current_page' => $page,
            'last_page'    => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Tri de la liste d'annonces (`getListings`) — même contrat que `applyVendeurSort` :
     * valeurs manquantes toujours poussées en fin, tie-break déterministe sur `listings.id`.
     * `$sortBy`/`$sortDir` sont whitelistés par l'appelant (interpolés dans un orderByRaw).
     */
    private function applyListingSort($query, string $sortBy, string $sortDir): void
    {
        $dir = $sortDir === 'asc' ? 'asc' : 'desc';

        switch ($sortBy) {
            case 'titre':
                $query->orderByRaw("(listings.titre IS NULL OR listings.titre = '') asc")
                      ->orderBy('listings.titre', $dir)
                      ->orderBy('listings.id');
                break;

            case 'commune':
                $query->orderByRaw("(listings.commune IS NULL OR listings.commune = '') asc")
                      ->orderBy('listings.commune', $dir)
                      ->orderBy('listings.id');
                break;

            case 'prix_demande':
                $query->orderByRaw('listings.prix_demande IS NULL asc')
                      ->orderBy('listings.prix_demande', $dir)
                      ->orderBy('listings.id');
                break;

            case 'secteur_raw':
                // Renseigné sur 25 % des annonces seulement (Transentreprise) : les vides en fin
                // dans les deux sens, sinon un tri croissant ouvre sur 3 pages de « — ».
                $query->orderByRaw("(listings.secteur_raw IS NULL OR listings.secteur_raw = '') asc")
                      ->orderBy('listings.secteur_raw', $dir)
                      ->orderBy('listings.id');
                break;

            case 'vendeur_score':
                // Score connu sur 3 % des annonces seulement : les autres en fin dans les DEUX sens
                // (un COALESCE(…, -1) les remontait en tête du tri croissant, soit 30 pages de « — »).
                // Tie-break sur la fraîcheur de l'annonce.
                $query->orderByRaw('vs.score IS NULL asc')
                      ->orderBy('vs.score', $dir)
                      ->orderBy('listings.date_publication', 'desc')
                      ->orderBy('listings.id');
                break;

            default: // date_publication — tri par défaut du feed (comportement historique)
                $query->orderBy('listings.date_publication', $dir)
                      ->orderBy('listings.id', $dir);
                break;
        }
    }

    public function getListingsDepartements(): array
    {
        // Codes département CANONIQUES (Corse 2a/2b → 20, DOM 3 car.) — alignés sur le filtre de
        // getListings() et les cercles de la carte. Sans ça le dropdown afficherait "2a"/"2b".
        $deptSql = $this->listingDeptSql('departement');

        return DB::table('listings')
            ->where('is_active', true)
            ->whereNotNull('departement')
            ->where('departement', '!=', '')
            ->selectRaw("DISTINCT ({$deptSql}) AS dept")
            ->orderByRaw("({$deptSql})")
            ->pluck('dept')
            ->values()
            ->all();
    }

}
