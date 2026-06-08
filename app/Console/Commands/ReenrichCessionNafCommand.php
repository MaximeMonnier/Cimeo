<?php

namespace App\Console\Commands;

use App\Services\BodaccScanService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Re-enrichit via SIRENE les annonces `cession_fonds` restées SANS code_naf —
 * majoritairement des lignes empoisonnées par un ancien bug : l'enrichissement
 * posait `enriched_at` même sur une réponse HTTP 429 (rate-limit) de SIRENE, ce
 * qui les figeait définitivement hors du périmètre de `bodacc:enrich-sirene`
 * (qui ne retraite que `enriched_at IS NULL`). Le bug est corrigé dans
 * BodaccScanService::enrichWithSirene() — cette commande rattrape le stock.
 *
 * Conçue AUTO-BORNÉE et SANS CONTENTION avec les crons SIRENE de nuit :
 *   - traite un lot limité par run (--limit) ;
 *   - pour chaque SIREN : reset `enriched_at` PUIS re-enrichit immédiatement,
 *     si bien que les lignes ne restent jamais exposées en masse (whereNull)
 *     aux crons `bodacc:enrich-sirene --year=...` de 02h/03h ;
 *   - pacing strict (--delay) : enrichWithSirene fait 2 appels INSEE par SIREN
 *     (structuré + raw), donc delay ≥ 4000ms pour rester sous 30 req/min.
 *
 * Usage :
 *   php artisan bodacc:reenrich-cession-naf --dry-run
 *   php artisan bodacc:reenrich-cession-naf --limit=3000 --delay=4500
 */
class ReenrichCessionNafCommand extends Command
{
    protected $signature = 'bodacc:reenrich-cession-naf
                            {--limit=3000  : Nombre max de SIREN distincts à re-enrichir par run}
                            {--delay=4500  : Délai entre SIREN en ms (≥4000 : 2 appels INSEE/SIREN sous 30 req/min)}
                            {--dry-run     : Affiche le nombre de SIREN éligibles sans rien modifier}';

    protected $description = 'Re-enrichit via SIRENE les cessions sans code_naf (rattrapage du stock empoisonné 429)';

    public function handle(BodaccScanService $service): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $limit  = max(1, (int) $this->option('limit'));
        $delay  = max(4000, (int) $this->option('delay'));  // plancher = contrat 2 appels INSEE/SIREN sous 30 req/min
        $dryRun = (bool) $this->option('dry-run');

        // SIREN distincts d'annonces cession sans code_naf, SIREN valide (9 chiffres).
        $sirens = DB::table('bodacc_scan')
            ->where('type_annonce', 'cession_fonds')
            ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
            ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
            ->whereRaw('LENGTH(siren) = 9')
            ->select('siren')
            ->distinct()
            ->orderBy('siren')
            ->limit($limit)
            ->pluck('siren');

        if ($sirens->isEmpty()) {
            $this->info('✅ Aucune cession sans code_naf. Rien à faire.');
            return self::SUCCESS;
        }

        if ($dryRun) {
            $this->info("{$sirens->count()} SIREN seraient re-enrichis (delay {$delay}ms, ~" .
                round($sirens->count() * $delay / 1000 / 60, 1) . ' min).');
            return self::SUCCESS;
        }

        $this->info("Re-enrichissement SIRENE de {$sirens->count()} SIREN cession — delay {$delay}ms");
        $bar = $this->output->createProgressBar($sirens->count());
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — remplis : %message%');
        $bar->setMessage('0');
        $bar->start();

        $filled = 0;
        $still  = 0;

        foreach ($sirens as $i => $siren) {
            // Reset enriched_at de toutes les lignes du SIREN puis re-enrichissement
            // immédiat (toutes années) — fenêtre d'exposition minimale.
            DB::table('bodacc_scan')->where('siren', $siren)->update(['enriched_at' => null]);

            $service->enrichWithSirene($siren, 0, true);

            $hasNaf = DB::table('bodacc_scan')
                ->where('siren', $siren)
                ->where('type_annonce', 'cession_fonds')
                ->whereNotNull('code_naf')
                ->where('code_naf', '<>', '')
                ->exists();

            $hasNaf ? $filled++ : $still++;
            $bar->setMessage((string) $filled);
            $bar->advance();

            if ($i > 0 && $i % 100 === 0) {
                DB::reconnect();
            }

            usleep($delay * 1000);
        }

        $bar->finish();
        $this->newLine(2);
        $this->info("✅ Re-enrichis avec NAF : {$filled} — encore sans NAF (429 transitoire, retentés au prochain run) : {$still}");

        return self::SUCCESS;
    }
}
