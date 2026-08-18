<?php

namespace App\Console\Commands;

use App\Http\Integrations\AnnuaireEntreprises\AnnuaireEntreprisesConnector;
use App\Http\Integrations\AnnuaireEntreprises\Requests\GetCompanyRequest;
use App\Services\NafService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Corrige les codes NAF manquants dans bodacc_scan en 4 passes ordonnées :
 *
 * Pass A — bodacc_raw.fields.activiteprincipaleetablissement  (0 appel API)
 * Pass B — sirene_raw.uniteLegale.periodesUniteLegale[0..9]   (0 appel API, toutes les périodes)
 * Pass C — inpi_raw.activitePrincipale                        (0 appel API)
 * Pass D — API Annuaire Entreprises (gratuite, 300 ms/req) — désactivable par `--skip-api`
 */
class FixBodaccNafCommand extends Command
{
    protected $signature = 'bodacc:fix-naf
                            {--year=         : Année à cibler (défaut : toutes les années)}
                            {--dry-run       : Affiche les stats sans écrire en base}
                            {--skip-api      : Sauter le Pass D (API Annuaire Entreprises)}
                            {--api-limit=2000 : Nombre max de SIREN distincts via API (Pass D)}';

    protected $description = 'Corrige les codes NAF manquants dans bodacc_scan (JSON stockés + API Annuaire gratuite)';

    public function __construct(private NafService $naf)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $year     = $this->option('year') !== null ? (int) $this->option('year') : null;
        $dryRun   = (bool) $this->option('dry-run');
        $skipApi  = (bool) $this->option('skip-api');
        $apiLimit = max(1, (int) $this->option('api-limit'));

        $yearLabel = $year ?? 'toutes années';

        $this->newLine();
        $this->info("bodacc:fix-naf — Année : {$yearLabel}" . ($dryRun ? ' [DRY-RUN]' : ''));
        $this->newLine();

        $before = $this->countMissing($year);
        $this->line("  NAF manquants au départ : <fg=yellow>{$before}</>");

        if ($before === 0) {
            $this->newLine();
            $this->info('Aucun code NAF manquant. Rien à faire.');
            return self::SUCCESS;
        }

        // Pass A : bodacc_raw
        $fixedA = $this->fixFromBodaccRaw($year, $dryRun);
        $afterA = $this->countMissing($year);
        $this->line("  Pass A (bodacc_raw)   : <fg=green>+{$fixedA}</> corrigés → {$afterA} restants");

        // Pass B : sirene_raw (toutes périodes)
        $fixedB = $this->fixFromSireneRaw($year, $dryRun);
        $afterB = $this->countMissing($year);
        $this->line("  Pass B (sirene_raw)   : <fg=green>+{$fixedB}</> corrigés → {$afterB} restants");

        // Pass C : inpi_raw
        $fixedC = $this->fixFromInpiRaw($year, $dryRun);
        $afterC = $this->countMissing($year);
        $this->line("  Pass C (inpi_raw)     : <fg=green>+{$fixedC}</> corrigés → {$afterC} restants");

        // Pass D : API Annuaire Entreprises
        $fixedD = 0;
        if (!$skipApi && $afterC > 0) {
            $this->newLine();
            $this->line('  Pass D — API Annuaire Entreprises (gratuit, 300ms/req)...');
            $fixedD = $this->fixFromAnnuaire($year, $dryRun, $apiLimit);
        } elseif ($skipApi) {
            $this->line('  Pass D (API Annuaire) : ignoré (--skip-api)');
        }

        $after = $this->countMissing($year);

        // Récapitulatif
        $this->newLine();
        $this->table(
            ['Métrique', 'Valeur'],
            [
                ['NAF manquants avant',       $before],
                ['Pass A — bodacc_raw',        "+{$fixedA}"],
                ['Pass B — sirene_raw',        "+{$fixedB}"],
                ['Pass C — inpi_raw',          "+{$fixedC}"],
                ['Pass D — Annuaire API',      "+{$fixedD}"],
                ['NAF manquants restants',     $after],
                ['Taux de correction',         $before > 0
                    ? round(($before - $after) / $before * 100, 1) . '%'
                    : '—'],
            ]
        );

        if ($after > 0) {
            $this->line("  <fg=yellow>Note :</> {$after} enregistrements ont un SIREN inconnu des APIs (entreprises radiées, données insuffisantes).");
        }

        return self::SUCCESS;
    }

    // Passes privées

    private function countMissing(?int $year): int
    {
        return DB::table('bodacc_scan')
            ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
            ->when($year, fn ($q) => $q->where('scan_year', $year))
            ->count();
    }

    /**
     * Pass A : extrait le NAF depuis bodacc_raw.fields.activiteprincipaleetablissement
     */
    private function fixFromBodaccRaw(?int $year, bool $dryRun): int
    {
        $path = '$.fields.activiteprincipaleetablissement';

        $base = DB::table('bodacc_scan')
            ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
            ->whereNotNull('bodacc_raw')
            ->whereRaw("JSON_EXTRACT(bodacc_raw, '{$path}') IS NOT NULL")
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '{$path}')) NOT IN ('null', '', 'NULL')")
            ->when($year, fn ($q) => $q->where('scan_year', $year));

        if ($dryRun) {
            return $base->count();
        }

        return $base->update([
            'code_naf' => DB::raw($this->naf->buildNormalizeSQL(
                "JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '{$path}'))"
            )),
        ]);
    }

    /**
     * Pass B : extrait le NAF depuis sirene_raw en parcourant toutes les périodes
     * (periodesUniteLegale[0] à [9]) via COALESCE.
     * Le format SIRENE est déjà canonique ("47.11Z").
     */
    private function fixFromSireneRaw(?int $year, bool $dryRun): int
    {
        $parts = [];
        for ($i = 0; $i <= 9; $i++) {
            $path    = "$.uniteLegale.periodesUniteLegale[{$i}].activitePrincipaleUniteLegale";
            $parts[] = "NULLIF(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '{$path}')), 'null'), '')";
        }
        $coalesce = 'COALESCE(' . implode(', ', $parts) . ')';

        $base = DB::table('bodacc_scan')
            ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
            ->whereNotNull('sirene_raw')
            ->whereRaw("({$coalesce}) IS NOT NULL")
            ->when($year, fn ($q) => $q->where('scan_year', $year));

        if ($dryRun) {
            return $base->count();
        }

        return $base->update([
            'code_naf' => DB::raw($this->naf->buildNormalizeSQL($coalesce)),
        ]);
    }

    /**
     * Pass C : extrait le NAF depuis inpi_raw.activitePrincipale
     * Le format INPI est déjà canonique ("47.11Z").
     */
    private function fixFromInpiRaw(?int $year, bool $dryRun): int
    {
        $path = '$.activitePrincipale';

        $base = DB::table('bodacc_scan')
            ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
            ->whereNotNull('inpi_raw')
            ->whereRaw("JSON_EXTRACT(inpi_raw, '{$path}') IS NOT NULL")
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(inpi_raw, '{$path}')) NOT IN ('null', '', 'NULL')")
            ->when($year, fn ($q) => $q->where('scan_year', $year));

        if ($dryRun) {
            return $base->count();
        }

        return $base->update([
            'code_naf' => DB::raw($this->naf->buildNormalizeSQL(
                "JSON_UNQUOTE(JSON_EXTRACT(inpi_raw, '{$path}'))"
            )),
        ]);
    }

    /**
     * Pass D : appelle l'API Annuaire Entreprises (data.gouv.fr) pour les SIREN restants.
     * Gratuit, ~200 req/min — on respecte 300ms entre chaque appel.
     */
    private function fixFromAnnuaire(?int $year, bool $dryRun, int $limit): int
    {
        $sirens = DB::table('bodacc_scan')
            ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
            ->when($year, fn ($q) => $q->where('scan_year', $year))
            ->whereRaw('LENGTH(siren) = 9')
            ->select('siren')
            ->distinct()
            ->orderBy('siren')
            ->limit($limit)
            ->pluck('siren');

        if ($sirens->isEmpty()) {
            $this->line('  Pass D : aucun SIREN éligible.');
            return 0;
        }

        $this->line("  Pass D : {$sirens->count()} SIREN à interroger (limite : {$limit})");

        $connector = new AnnuaireEntreprisesConnector();
        $fixed     = 0;
        $notFound  = 0;
        $errors    = 0;

        $bar = $this->output->createProgressBar($sirens->count());
        $bar->setFormat(' %current%/%max% [%bar%] %percent:3s%% — trouvés : %message%');
        $bar->setMessage('0');
        $bar->start();

        foreach ($sirens as $siren) {
            try {
                $response = $connector->send(new GetCompanyRequest($siren));

                if ($response->successful()) {
                    $data = $response->json();

                    if (empty($data['results'])) {
                        $notFound++;
                        continue;
                    }

                    $naf = $data['results'][0]['activite_principale'] ?? null;

                    if (!empty($naf)) {
                        $naf = $this->naf->toCanonical($naf);

                        if (!$dryRun) {
                            DB::table('bodacc_scan')
                                ->where('siren', $siren)
                                ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', ''))
                                ->when($year, fn ($q) => $q->where('scan_year', $year))
                                ->update(['code_naf' => $naf]);
                        }

                        $fixed++;
                        $bar->setMessage((string) $fixed);
                    } else {
                        $notFound++;
                    }
                } else {
                    $notFound++;
                }
            } catch (\Throwable $e) {
                $errors++;
                Log::debug("bodacc:fix-naf Annuaire error for {$siren}: " . $e->getMessage());
            }

            $bar->advance();
            usleep(300_000); // 300ms — respecte la limite 200 req/min
        }

        $bar->finish();
        $this->newLine();
        $this->line("  Pass D : +{$fixed} NAF récupérés, {$notFound} non trouvés, {$errors} erreurs");

        return $fixed;
    }
}
