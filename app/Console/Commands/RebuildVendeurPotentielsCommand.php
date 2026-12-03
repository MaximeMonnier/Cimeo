<?php

namespace App\Console\Commands;

use App\Repository\VendeurRepository;
use App\Services\NafService;
use App\Support\CacheKeys;
use App\Support\SocietePatrimoniale;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Reconstruit la table de stats précalculées `vendeur_potentiels`.
 *
 * 1 ligne par vendeur potentiel (SIREN `type_annonce='modification'` sur 24 mois, hors cédants) —
 * même population que `vendeur_scores`. Tous les attributs statiques par SIREN (famille NAF,
 * département, âge dirigeant, types de signaux, flags de signaux, score vendeur, valorisation…) sont
 * figés ici via UNE seule requête `INSERT … SELECT` server-side (aucune mémoire PHP), puis la table
 * est échangée atomiquement (build dans `_new`, RENAME) → aucune fenêtre de table vide.
 *
 * Chaînée APRÈS `vendeur:calculate-scores` (cron 00h30) ; cette commande tourne à 00h45.
 *
 * Les pages « Vendeurs » et « Analyse » ne font alors plus que des SELECT triviaux sur cette table :
 *   - page Vendeurs : ~60 s cold → < 150 ms
 *   - page Analyse  : ~158 s cold → < 200 ms
 */
class RebuildVendeurPotentielsCommand extends Command
{
    protected $signature = 'vendeur:rebuild-potentiels {--dry-run : Affiche le nombre de lignes sans remplacer la table}';

    protected $description = 'Reconstruit la table précalculée vendeur_potentiels (pages Vendeurs + Analyse)';

    public function handle(NafService $nafService, VendeurRepository $repository): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M'); // INSERT…SELECT est server-side → pas de pic mémoire PHP

        if (DB::getDriverName() !== 'mysql') {
            $this->error('vendeur:rebuild-potentiels non supportée hors MySQL (JSON / GROUP_CONCAT).');

            return self::FAILURE;
        }

        $scanYears = $this->modificationScanYears();
        $scanYearsStr = implode(',', $scanYears);
        // Seuil en date, comme `vendeur:calculate-scores` : `DATE_SUB(NOW(), …)` portait l'heure et
        // perdait les annonces publiées le jour seuil (R56, `database/audit/reparations.md`).
        $cutoff = now()->subMonths(24)->toDateString();
        $familleSql = $nafService->buildFamilleSQL('agg.code_naf');

        $patrimonialSql = SocietePatrimoniale::sqlFlag(
            'agg.forme_juridique',
            'agg.code_naf',
            'agg.effectifs',
            'agg.dernier_ca',
        );

        // Expression « modifications générales » en minuscules, réutilisée pour les flags de signaux.
        $lm = "LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), ''))";

        // Classification d'un signal (même CASE que VendeurRepository post-query / CalculateVendeurScores).
        $typeCase = "CASE
            WHEN {$lm} LIKE '%dirigeant%' OR {$lm} LIKE '%administrat%' OR {$lm} LIKE '%gérant%' THEN 'direction'
            WHEN {$lm} LIKE '%capital%' THEN 'capital'
            WHEN {$lm} LIKE '%siège%' OR {$lm} LIKE '%siege%' THEN 'siege'
            WHEN {$lm} LIKE '%activit%' THEN 'activite'
            ELSE 'autre'
        END";

        $this->info('Construction de l\'agrégation vendeurs potentiels…');
        $t = microtime(true);

        DB::statement('SET SESSION group_concat_max_len = 65536');
        DB::statement('SET SESSION sort_buffer_size = 33554432');

        // Build dans une table jumelle puis swap atomique — aucune fenêtre de table vide.
        DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');
        DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_old');
        DB::statement('CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels');

        $insert = "
            INSERT INTO vendeur_potentiels_new (
                siren, raison_sociale, code_naf, famille, code_postal, ville, departement_carte,
                date_naissance_dirigeant, age_dirigeant, nom_dirigeant, fonction_dirigeant,
                nb_signaux, dernier_signal, types_signaux,
                signal_direction, signal_capital, signal_siege, en_dissolution,
                company_id, health_status, effectifs,
                opportunity_score, opportunity_level,
                vendeur_score, vendeur_level, vendeur_confidence, valuation_median,
                has_active_listing, has_official_listing, is_patrimonial, rebuilt_at,
                fragile, a_vendu_le, base_valorisation, empreinte
            )
            SELECT
                agg.siren,
                agg.raison_sociale,
                agg.code_naf,
                {$familleSql} AS famille,
                agg.code_postal2 AS code_postal,
                agg.ville,
                CASE WHEN agg.code_postal2 IN ('97', '98')
                     THEN LEFT(agg.code_postal_full, 3) ELSE agg.code_postal2 END AS departement_carte,
                agg.date_naissance_dirigeant,
                CASE WHEN agg.date_naissance_dirigeant REGEXP '^(19[0-9]{2}|20[0-2][0-9])-(0[1-9]|1[0-2])\$'
                     THEN TIMESTAMPDIFF(YEAR, STR_TO_DATE(CONCAT(agg.date_naissance_dirigeant, '-01'), '%Y-%m-%d'), NOW())
                     ELSE NULL END AS age_dirigeant,
                agg.nom_dirigeant,
                agg.fonction_dirigeant,
                agg.nb_signaux,
                agg.dernier_signal,
                agg.types_signaux,
                agg.signal_direction,
                agg.signal_capital,
                agg.signal_siege,
                agg.en_dissolution,
                agg.company_id,
                agg.health_status,
                agg.effectifs,
                agg.opportunity_score,
                agg.opportunity_level,
                agg.vendeur_score,
                agg.vendeur_level,
                agg.vendeur_confidence,
                agg.valuation_median,
                COALESCE(lst.any_active, 0),
                COALESCE(lst.any_official, 0),
                {$patrimonialSql},
                NOW(),
                0, NULL, NULL, NULL
            FROM (
                SELECT
                    m.siren,
                    -- Coupé à la largeur de `vendeur_potentiels.raison_sociale` (255) : le repli JSON
                    -- n'a pas de longueur bornée, et un débordement fait échouer tout l'INSERT en
                    -- mode strict (#296).
                    LEFT(MAX(COALESCE(
                        NULLIF(TRIM(m.raison_sociale), ''),
                        NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                        JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))
                    )), 255) AS raison_sociale,
                    MAX(m.code_naf) AS code_naf,
                    -- CP : modification BODACC en priorité, repli sur companies.postal_code (déjà joint)
                    -- → place sur la carte les vendeurs dont bodacc_scan n'a pas de CP mais dont la
                    --   company en a un (~27,7k). NULLIF('') évite qu'un CP vide masque un CP réel.
                    LEFT(COALESCE(MAX(NULLIF(m.code_postal, '')), MAX(NULLIF(c.postal_code, ''))), 2) AS code_postal2,
                    COALESCE(MAX(NULLIF(m.code_postal, '')), MAX(NULLIF(c.postal_code, ''))) AS code_postal_full,
                    -- Ville : seule `companies` la porte (bodacc_scan n'a pas de commune exploitable).
                    -- `c` est déjà jointe pour le CP/les scores → aucune jointure supplémentaire.
                    MAX(NULLIF(TRIM(c.city), '')) AS ville,
                    MAX(m.date_naissance_dirigeant) AS date_naissance_dirigeant,
                    MAX(m.nom_dirigeant) AS nom_dirigeant,
                    MAX(m.fonction_dirigeant) AS fonction_dirigeant,
                    COUNT(DISTINCT m.id) AS nb_signaux,
                    MAX(m.date_publication) AS dernier_signal,
                    GROUP_CONCAT(DISTINCT {$typeCase} ORDER BY m.date_publication DESC SEPARATOR ',') AS types_signaux,
                    MAX(CASE WHEN {$lm} LIKE '%dirigeant%' OR {$lm} LIKE '%administrat%' OR {$lm} LIKE '%gérant%' THEN 1 ELSE 0 END) AS signal_direction,
                    MAX(CASE WHEN {$lm} LIKE '%capital%' THEN 1 ELSE 0 END) AS signal_capital,
                    MAX(CASE WHEN {$lm} LIKE '%siège%' OR {$lm} LIKE '%siege%' THEN 1 ELSE 0 END) AS signal_siege,
                    MAX(CASE WHEN {$lm} LIKE '%dissolution%' OR {$lm} LIKE '%liquidation amiable%' THEN 1 ELSE 0 END) AS en_dissolution,
                    MAX(c.id) AS company_id,
                    MAX(c.health_status) AS health_status,
                    MAX(c.effectifs) AS effectifs,
                    MAX(os.score) AS opportunity_score,
                    MAX(os.level) AS opportunity_level,
                    MAX(vs.score) AS vendeur_score,
                    MAX(vs.level) AS vendeur_level,
                    MAX(vs.confidence) AS vendeur_confidence,
                    MAX(cv.valuation_median) AS valuation_median,
                    -- Deux entrées de `SocietePatrimoniale` : l'objet social et la substance.
                    MAX(m.forme_juridique) AS forme_juridique,
                    MAX(fd.dernier_ca) AS dernier_ca
                FROM bodacc_scan AS m
                LEFT JOIN companies AS c ON c.siren = m.siren AND c.deleted_at IS NULL
                LEFT JOIN opportunity_scores AS os ON os.company_id = c.id
                LEFT JOIN vendeur_scores AS vs ON vs.siren = m.siren
                LEFT JOIN (
                    SELECT company_id, MAX(valuation_median) AS valuation_median
                    FROM company_valuations GROUP BY company_id
                ) cv ON cv.company_id = c.id
                -- Dérivée agrégée, pas une corrélée : une passe sur `financial_data` au lieu
                -- d'une sous-requête par ligne sur 152 000 SIREN.
                LEFT JOIN (
                    SELECT company_id, MAX(revenue) AS dernier_ca
                    FROM financial_data GROUP BY company_id
                ) fd ON fd.company_id = c.id
                LEFT JOIN (
                    SELECT DISTINCT siren AS cs
                    FROM bodacc_scan
                    WHERE type_annonce = 'cession_fonds'
                      AND scan_year IN (2024, 2025)
                      AND siren IS NOT NULL AND siren != ''
                ) cessed ON cessed.cs = m.siren
                WHERE m.type_annonce = 'modification'
                  AND m.scan_year IN ({$scanYearsStr})
                  AND m.date_publication >= ?
                  AND m.siren IS NOT NULL AND m.siren != ''
                  AND cessed.cs IS NULL
                GROUP BY m.siren
            ) agg
            LEFT JOIN (
                SELECT siren,
                       MAX(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) AS any_active,
                       MAX(CASE WHEN is_active = 1 AND source IN ('jal', 'greffe') THEN 1 ELSE 0 END) AS any_official
                FROM listings
                WHERE siren IS NOT NULL
                GROUP BY siren
            ) lst ON lst.siren = agg.siren
        ";

        try {
            DB::statement($insert, [$cutoff]);
        } catch (\Throwable $e) {
            // La table en service reste intacte ; la table de travail ne doit pas survivre à
            // l'échec (#296 : restée en prod après chaque échec). L'exception est relancée pour
            // que la tâche reste en échec.
            DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');

            throw $e;
        }

        $count = (int) DB::table('vendeur_potentiels_new')->count();
        $elapsed = microtime(true) - $t;

        if ($this->option('dry-run')) {
            $this->info(sprintf('[dry-run] %d lignes calculées en %.1f s (table non remplacée).', $count, $elapsed));
            DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');

            return self::SUCCESS;
        }

        if ($count === 0) {
            $this->error('Agrégation vide — la table existante est conservée (pas de swap).');
            DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');

            return self::FAILURE;
        }

        // Swap atomique
        DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels');
        DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_old');

        $this->info(sprintf('vendeur:rebuild-potentiels OK — %d lignes en %.1f s.', $count, $elapsed));

        // Réchauffe les caches dépendants (hors requête HTTP).
        $this->warmCaches($repository);

        return self::SUCCESS;
    }

    /**
     * Réchauffe les caches des pages Dashboard / Vendeurs / Analyse pour la vue par défaut.
     * getSignauxMensuel reste calculé sur bodacc_scan (granularité mensuelle) → on le réchauffe ici
     * pour que le cold path (~17 s) ne soit jamais subi par l'utilisateur sur la vue par défaut.
     * getStats + getTopVendeurs (Dashboard) lisent la table fraîche → réchauffés ici
     * pour que leur cold path ne soit jamais subi.
     */
    private function warmCaches(VendeurRepository $repository): void
    {
        $this->info('Réchauffage des caches Dashboard / Vendeurs / Analyse…');

        foreach ([
            CacheKeys::vendeurStats(),        // Dashboard
            CacheKeys::vendeurTop(10),       // Dashboard
            CacheKeys::vendeurFamilles(),
            CacheKeys::vendeurDepartements(),
            CacheKeys::vendeurAnalyse(''),
            CacheKeys::vendeurCarteGeo(''),
            CacheKeys::vendeurSignauxMensuel(6, ''),
            CacheKeys::vendeurSignauxMensuel(12, ''),
            CacheKeys::vendeurSignauxMensuel(24, ''),
        ] as $key) {
            Cache::forget($key);
        }

        $repository->getStats();            // Dashboard — total + signaux + acquéreurs + scores + signaux explicites
        $repository->getTopVendeurs(10);    // Dashboard — top 10 par nb de signaux
        $repository->getDistinctFamilles();
        $repository->getDistinctDepartements();
        $repository->getAnalyseAggregates('');
        $repository->getVendeurGeographicData('');
        foreach ([6, 12, 24] as $months) {
            $repository->getSignauxMensuel($months, '');
        }
    }

    /**
     * Années couvertes par la fenêtre de 24 mois — active bodacc_scan_year_type_idx.
     */
    private function modificationScanYears(): array
    {
        $minYear = (int) now()->subMonths(24)->format('Y');
        $maxYear = (int) now()->format('Y');

        return range($minYear, $maxYear);
    }
}
