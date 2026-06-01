<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remplit `companies.effectifs` à partir de la tranche d'effectifs SIRENE
 * déjà stockée dans `bodacc_scan.tranche_effectif` (code INSEE
 * `trancheEffectifsUniteLegale` : "00", "11", "12"…).
 *
 * Contexte : l'API Annuaire Entreprises (qui fournissait l'effectif exact) est
 * bloquée au niveau réseau depuis le serveur de prod (refus TCP). Or SIRENE a
 * déjà enrichi 100% de bodacc_scan avec la *tranche* d'effectif. On en déduit
 * un effectif représentatif — aucun appel API.
 *
 * La conversion code → nombre est identique à
 * AnnuaireEntreprisesService::mapEffectifTranche() (point milieu de chaque tranche).
 *
 * Ne remplit QUE les effectifs vides/0 : n'écrase jamais un effectif exact déjà
 * présent (ex. entreprises is_target enrichies par l'Annuaire avant le blocage).
 * Les codes non reconnus sont ignorés (laissés NULL), pas forcés à 0.
 *
 * Usage :
 *   php artisan companies:backfill-effectifs --dry-run
 *   php artisan companies:backfill-effectifs
 */
class BackfillEffectifsFromBodaccCommand extends Command
{
    protected $signature = 'companies:backfill-effectifs
                            {--dry-run : Affiche le nombre de lignes concernées sans modifier la BDD}';

    protected $description = 'Remplit companies.effectifs depuis la tranche SIRENE de bodacc_scan (sans appel API)';

    /**
     * Map code INSEE trancheEffectifsUniteLegale → effectif représentatif.
     * Source de vérité : AnnuaireEntreprisesService::mapEffectifTranche().
     */
    private const TRANCHE_MAP = [
        'NN' => 0,    // Non employeur
        '00' => 0,    // 0 salarié
        '01' => 1,    // 1-2
        '02' => 5,    // 3-5
        '03' => 7,    // 6-9
        '11' => 12,   // 10-19
        '12' => 35,   // 20-49
        '21' => 75,   // 50-99
        '22' => 150,  // 100-199
        '31' => 300,  // 200-249
        '32' => 375,  // 250-499
        '41' => 750,  // 500-999
        '42' => 1500, // 1 000-1 999
        '51' => 3500, // 2 000-4 999
        '52' => 7500, // 5 000-9 999
        '53' => 10000, // 10 000+
    ];

    public function handle(): int
    {
        set_time_limit(0);

        $dryRun = (bool) $this->option('dry-run');

        // Expression SQL : convertit la tranche (code INSEE) en effectif.
        // Les codes non listés retournent NULL (ignorés). On prend MAX() par SIREN
        // pour retenir la plus grande tranche connue (un SIREN peut avoir plusieurs
        // annonces dans bodacc_scan ; la plus récente est généralement la plus grande).
        $caseSql = 'CASE b.tranche_effectif';
        foreach (self::TRANCHE_MAP as $code => $effectif) {
            $caseSql .= " WHEN " . DB::getPdo()->quote($code) . " THEN {$effectif}";
        }
        $caseSql .= ' ELSE NULL END';

        $this->info('🔢 Backfill des effectifs depuis bodacc_scan.tranche_effectif (SIRENE)');
        $this->newLine();

        // Sous-requête : un effectif par SIREN (le plus grand connu)
        $subQuery = "
            SELECT b.siren AS siren, MAX({$caseSql}) AS eff
            FROM bodacc_scan b
            WHERE b.tranche_effectif IS NOT NULL AND b.tranche_effectif != ''
            GROUP BY b.siren
            HAVING eff IS NOT NULL
        ";

        if ($dryRun) {
            $row = DB::selectOne("
                SELECT COUNT(*) AS n
                FROM companies c
                JOIN ({$subQuery}) src ON src.siren = c.siren
                WHERE c.deleted_at IS NULL
                  AND (c.effectifs IS NULL OR c.effectifs = 0)
            ");
            $this->warn("DRY-RUN : {$row->n} entreprise(s) seraient mises à jour. Aucune écriture.");
            return self::SUCCESS;
        }

        $affected = DB::update("
            UPDATE companies c
            JOIN ({$subQuery}) src ON src.siren = c.siren
            SET c.effectifs = src.eff
            WHERE c.deleted_at IS NULL
              AND (c.effectifs IS NULL OR c.effectifs = 0)
        ");

        $this->info("✅ {$affected} entreprise(s) mises à jour avec un effectif estimé.");
        $this->newLine();
        $this->line('➡️  Pensez à relancer le scoring et la valorisation :');
        $this->line('    php artisan scoring:calculate');
        $this->line('    php artisan valuation:calculate --no-interaction');

        return self::SUCCESS;
    }
}
