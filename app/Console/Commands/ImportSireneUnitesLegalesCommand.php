<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\StreamsZippedCsv;
use App\Repository\SireneRepository;
use App\Services\NafService;
use App\Support\TrancheEffectif;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Module « Entreprises actives » — passe 2/2 : les entreprises.
 *
 * Lit le fichier stock SIRENE `StockUniteLegale` (INSEE, ~1 Go zippé, 29 922 486
 * lignes) et construit la table `sirene_entreprises`, en récupérant l'adresse du
 * siège dans la table de staging alimentée par `sirene:import-etablissements`.
 *
 * ⚠️ Lancer `sirene:import-etablissements` AVANT — sinon les entreprises seront
 *    insérées sans département et le filtre géographique du module sera vide.
 *
 * Périmètres disponibles (`--perimetre`), mesurés sur le stock du 01/08/2026 :
 *
 *   commerciales  4 323 200   SARL, EURL, SAS, SASU, SA, SNC…  (catégorie juridique 5xxx)
 *   morales       8 937 306   + SCI, associations, GIE, indivisions…
 *   tout         16 638 954   + les 7,7 M d'entrepreneurs individuels
 *
 * `commerciales` est le défaut : c'est le seul périmètre qui corresponde au métier.
 * Les 8,9 M de « personnes morales » contiennent 1,9 M de SCI et 1,2 M d'associations,
 * qui noieraient toute recherche sectorielle.
 *
 * Les unités NON DIFFUSIBLES (`statutDiffusionUniteLegale != 'O'`, 19 985 lignes)
 * sont exclues dans tous les cas — l'INSEE interdit leur rediffusion.
 */
class ImportSireneUnitesLegalesCommand extends Command
{
    use StreamsZippedCsv;

    protected $signature = 'sirene:import-unites-legales
                            {--zip=                   : Chemin du ZIP (défaut: storage/app/sirene/StockUniteLegale*.zip)}
                            {--perimetre=commerciales : commerciales | morales | tout}
                            {--limit=                 : Nombre maximum d\'entreprises importées (test)}
                            {--dry-run                : Compte sans rien écrire en base}
                            {--resume                 : Reprend où le run précédent s\'est arrêté (ne vide pas la table)}';

    protected $description = 'Importe les entreprises actives depuis le stock SIRENE StockUniteLegale';

    private const BATCH_SIZE    = 1000;
    private const PROGRESS_FILE = 'sirene_unites_legales_progress.txt';

    /** Préfixes de catégorie juridique retenus par périmètre (null = aucun filtre). */
    private const PERIMETRES = [
        'commerciales' => ['5'],
        'morales'      => ['2', '3', '4', '5', '6', '7', '8', '9'],
        'tout'         => null,
    ];

    /** Mémoïsation : ~730 codes NAF distincts pour 4,3 M de lignes. */
    private array $familleCache = [];

    private array $formesCourtes = [];

    private array $formesLibelles = [];

    public function handle(NafService $nafService, SireneRepository $repository): int
    {
        if (! $this->ensureUnzipAvailable()) {
            return self::FAILURE;
        }

        set_time_limit(0);
        ini_set('memory_limit', '1G');

        $perimetre = (string) $this->option('perimetre');
        if (! array_key_exists($perimetre, self::PERIMETRES)) {
            $this->error("Périmètre inconnu : {$perimetre}. Valeurs acceptées : commerciales, morales, tout.");

            return self::FAILURE;
        }

        $zipPath = $this->resolveZipPath();
        if (! $zipPath) {
            $this->error('Aucun fichier trouvé. Placez StockUniteLegale_utf8.zip dans storage/app/sirene/');
            $this->line('Ou précisez --zip=/chemin/vers/fichier.zip');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $resume = (bool) $this->option('resume');
        $limit  = $this->option('limit') ? (int) $this->option('limit') : null;

        $this->formesCourtes  = config('formes_juridiques.courts', []);
        $this->formesLibelles = config('formes_juridiques.libelles', []);

        $sieges = DB::table('sirene_sieges')->count();
        if ($sieges === 0) {
            $this->warn('⚠️  La table sirene_sieges est vide : les entreprises seront importées SANS adresse');
            $this->warn('    ni département, donc non filtrables géographiquement.');
            $this->warn('    Lancez d\'abord : php artisan sirene:import-etablissements');
            if ($this->input->isInteractive() && ! $this->confirm('Continuer quand même ?', false)) {
                return self::FAILURE;
            }
        } else {
            $this->info(number_format($sieges) . ' sièges disponibles pour la jointure d\'adresse.');
        }

        $progressPath = storage_path('app/' . self::PROGRESS_FILE);
        $skipLines    = $resume && file_exists($progressPath)
            ? (int) trim((string) file_get_contents($progressPath))
            : 0;

        // Seul le staging est vidé ici. `sirene_entreprises` l'est dans `buildFinalTable()`,
        // juste avant d'être reconstruite : elle dérive intégralement du staging, donc la
        // reconstruire est idempotente. C'est ce qui rend `--resume` sûr — y compris relancé
        // deux fois de suite, cas où un vidage fait ici laisserait la table finale peuplée
        // et ferait échouer l'INSERT sur la contrainte d'unicité du SIREN.
        if (! $dryRun && ! $resume) {
            $this->warn('Vidage de la table de staging sirene_unites_stage…');
            DB::table('sirene_unites_stage')->truncate();
        }

        // Purge AVANT l'import, pas seulement après : le total, les familles et les
        // départements sont mis en cache 24 h à la première lecture. Sans cette purge,
        // une simple consultation de la page pendant l'import fige des valeurs partielles
        // (constaté au test : 20 000 entreprises et 0 département affichés alors que la
        // table en contenait 88 000 et 107).
        if (! $dryRun) {
            $repository->forgetCaches();
        }
        if ($resume && $skipLines > 0) {
            $this->line("Reprise : {$skipLines} lignes déjà lues, elles seront sautées.");
        }

        $this->info("Fichier : {$zipPath}");
        $this->info("Périmètre : {$perimetre}");

        $handle = $this->openZipStream($zipPath);
        if (! $handle) {
            $this->error('Impossible d\'ouvrir le flux — la commande `unzip` est-elle disponible ?');

            return self::FAILURE;
        }

        $header = fgetcsv($handle['pipe']);
        if (! $header) {
            $this->error('Fichier vide ou illisible.');
            $this->closeZipStream($handle);

            return self::FAILURE;
        }
        $idx = array_flip($header);

        if (! $this->ensureColumns($idx, ['siren', 'etatAdministratifUniteLegale', 'categorieJuridiqueUniteLegale', 'statutDiffusionUniteLegale'])) {
            $this->closeZipStream($handle);

            return self::FAILURE;
        }

        $prefixes = self::PERIMETRES[$perimetre];
        $read     = 0;
        $kept     = 0;
        $batch    = [];
        $now      = now();

        while (($row = fgetcsv($handle['pipe'])) !== false) {
            $read++;

            if ($read <= $skipLines) {
                continue;
            }

            if ($read % 2_000_000 === 0) {
                $this->line(sprintf('  … %s lignes lues, %s entreprises retenues', number_format($read), number_format($kept)));
            }

            if (($row[$idx['etatAdministratifUniteLegale']] ?? '') !== 'A') {
                continue;
            }
            if (($row[$idx['statutDiffusionUniteLegale']] ?? '') !== 'O') {
                continue;
            }

            $categorie = trim((string) ($row[$idx['categorieJuridiqueUniteLegale']] ?? ''));
            if ($prefixes !== null && ! in_array(substr($categorie, 0, 1), $prefixes, true)) {
                continue;
            }

            $siren = trim((string) ($row[$idx['siren']] ?? ''));
            if (strlen($siren) !== 9) {
                continue;
            }

            $naf     = $this->col($row, $idx, 'activitePrincipaleUniteLegale', 8);
            $tranche = $this->col($row, $idx, 'trancheEffectifsUniteLegale', 2);

            $batch[$siren] = [
                'siren'                => $siren,
                'raison_sociale'       => $this->col($row, $idx, 'denominationUniteLegale', 200),
                'sigle'                => $this->col($row, $idx, 'sigleUniteLegale', 60),
                'categorie_juridique'  => $categorie !== '' ? $categorie : null,
                'forme_juridique'      => $this->formeJuridique($categorie),
                'code_naf'             => $naf,
                'code_naf_25'          => $this->col($row, $idx, 'activitePrincipaleNAF25UniteLegale', 8),
                'famille'              => $this->famille($naf, $nafService),
                'date_creation'        => $this->date($row, $idx, 'dateCreationUniteLegale'),
                'tranche_effectif'     => $tranche,
                'effectif_approx'      => TrancheEffectif::approxHeadcount($tranche),
                'annee_effectif'       => $this->year($row, $idx, 'anneeEffectifsUniteLegale'),
                'categorie_entreprise' => $this->col($row, $idx, 'categorieEntreprise', 3),
                'est_employeur'        => ($row[$idx['caractereEmployeurUniteLegale']] ?? '') === 'O',
                'economie_sociale'     => ($row[$idx['economieSocialeSolidaireUniteLegale']] ?? '') === 'O',
                'societe_mission'      => ($row[$idx['societeMissionUniteLegale']] ?? '') === 'O',
                'nic_siege'            => $this->col($row, $idx, 'nicSiegeUniteLegale', 5),
                'date_derniere_maj'    => $this->date($row, $idx, 'dateDernierTraitementUniteLegale'),
            ];
            $kept++;

            if (count($batch) >= self::BATCH_SIZE) {
                $this->flush($batch, $dryRun);
                if (! $dryRun) {
                    file_put_contents($progressPath, $read);
                }
                $batch = [];
            }

            if ($limit !== null && $kept >= $limit) {
                break;
            }
        }

        if ($batch) {
            $this->flush($batch, $dryRun);
            if (! $dryRun) {
                file_put_contents($progressPath, $read);
            }
        }

        $this->closeZipStream($handle);
        $this->newLine();
        $this->info('Chargement brut terminé : ' . number_format($kept) . ' entreprises en staging.');

        $sansAdresse = 0;
        if (! $dryRun) {
            $sansAdresse = $this->buildFinalTable($now);
        }

        $this->newLine();
        $this->table(
            ['Indicateur', 'Valeur'],
            [
                ['Lignes lues', number_format($read)],
                ['Entreprises retenues', '<fg=green>' . number_format($kept) . '</>'],
                ['Sans adresse de siège', $sansAdresse > 0 ? '<fg=yellow>' . number_format($sansAdresse) . '</>' : '0'],
                ['Périmètre', $perimetre],
                ['Mode', $dryRun ? '<fg=yellow>DRY-RUN (rien écrit)</>' : 'écriture effectuée'],
            ]
        );

        if (! $dryRun) {
            @unlink($progressPath);
            // Total, familles et départements sont mis en cache 24 h côté repository :
            // sans cette purge, la page continuerait d'afficher les valeurs de l'import précédent.
            $repository->forgetCaches();
            $this->info('Import terminé, caches du module purgés.');

            // Les deux tables de staging sont CONSERVÉES volontairement. Les garder coûte
            // ~2 Go, mais permet de reconstruire `sirene_entreprises` sur un autre périmètre
            // (`--perimetre=morales`) en quelques minutes, sans refaire la passe des 44 M de
            // lignes d'établissements. Les purger n'est intéressant qu'entre deux millésimes.
            $staging = DB::table('sirene_sieges')->count() + DB::table('sirene_unites_stage')->count();
            $this->newLine();
            $this->line('Tables de staging conservées (' . number_format($staging) . ' lignes) : elles permettent');
            $this->line('de reconstruire la table sur un autre --perimetre sans relire les archives.');
            $this->line('Pour récupérer l\'espace : TRUNCATE TABLE sirene_sieges, sirene_unites_stage.');
        }

        return self::SUCCESS;
    }

    /**
     * Construit `sirene_entreprises` depuis le staging, en une seule passe côté serveur.
     *
     * ⚠️ Ne PAS revenir à une jointure pilotée depuis PHP (un `WHERE siren IN (…)` par lot).
     * C'était la première version : sur `sirene_sieges` (15 M de lignes, 1,4 Go, pour un
     * buffer pool InnoDB de 128 Mo), une seule de ces requêtes dépassait **50 secondes**,
     * pour un débit global de 2 000 lignes/min — plus de 30 heures pour l'import complet.
     * Ici MySQL parcourt les deux tables dans l'ordre de leur clé primaire commune, une fois.
     *
     * @return int nombre d'entreprises sans adresse de siège
     */
    private function buildFinalTable(\DateTimeInterface $now): int
    {
        // Statistiques d'index : le plan de la jointure en dépend, et une table qui vient
        // d'être chargée en masse n'en a pas (cf. ImportSireneEtablissementsCommand).
        $this->line('Mise à jour des statistiques d\'index…');
        DB::statement('ANALYZE TABLE sirene_unites_stage');
        DB::statement('ANALYZE TABLE sirene_sieges');

        $this->line('Construction de sirene_entreprises (jointure server-side)…');
        DB::table('sirene_entreprises')->truncate();
        $t0 = microtime(true);

        DB::statement("
            INSERT INTO sirene_entreprises (
                siren, raison_sociale, sigle, categorie_juridique, forme_juridique,
                code_naf, code_naf_25, famille, date_creation, tranche_effectif,
                effectif_approx, annee_effectif, categorie_entreprise, est_employeur,
                economie_sociale, societe_mission, nic_siege, date_derniere_maj,
                siret, adresse, code_postal, ville, code_commune, departement, enseigne,
                imported_at
            )
            SELECT
                u.siren, u.raison_sociale, u.sigle, u.categorie_juridique, u.forme_juridique,
                u.code_naf, u.code_naf_25, u.famille, u.date_creation, u.tranche_effectif,
                u.effectif_approx, u.annee_effectif, u.categorie_entreprise, u.est_employeur,
                u.economie_sociale, u.societe_mission, u.nic_siege, u.date_derniere_maj,
                s.siret, s.adresse, s.code_postal, s.ville, s.code_commune, s.departement, s.enseigne,
                ?
            FROM sirene_unites_stage u
            LEFT JOIN sirene_sieges s ON s.siren = u.siren
        ", [$now->format('Y-m-d H:i:s')]);

        $secondes = microtime(true) - $t0;
        $this->line(sprintf('  → %.0f s', $secondes));

        // La table vient d'être écrite en masse : mêmes statistiques absentes, or c'est
        // elle que les pages vont interroger.
        DB::statement('ANALYZE TABLE sirene_entreprises');

        return (int) DB::table('sirene_entreprises')->whereNull('departement')->count();
    }

    /**
     * Écrit un lot en joignant l'adresse du siège.
     *
     * Aucune jointure ici : l'adresse est rattachée en une seule passe côté serveur
     * par `buildFinalTable()`. Ce flush n'écrit que des lignes brutes, dans une table
     * sans index secondaire — c'est ce qui le rend rapide.
     */
    private function flush(array $batch, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }

        DB::table('sirene_unites_stage')->insertOrIgnore(array_values($batch));
    }

    /** Famille NAF via NafService — mémoïsée (~730 codes distincts pour 4,3 M de lignes). */
    private function famille(?string $naf, NafService $nafService): ?string
    {
        if ($naf === null || $naf === '') {
            return null;
        }

        return $this->familleCache[$naf] ??= $nafService->familleSlug($naf);
    }

    /** Abréviation si connue (SARL, SAS…), sinon libellé officiel INSEE, sinon null. */
    private function formeJuridique(string $categorie): ?string
    {
        if ($categorie === '') {
            return null;
        }

        $forme = $this->formesCourtes[$categorie] ?? $this->formesLibelles[$categorie] ?? null;

        return $forme !== null ? substr($forme, 0, 120) : null;
    }

    /** Date SIRENE `YYYY-MM-DD` — rejette les valeurs aberrantes du stock (années < 1800). */
    private function date(array $row, array $idx, string $name): ?string
    {
        $value = $this->col($row, $idx, $name, 10);
        if ($value === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }
        $year = (int) $m[1];

        return ($year >= 1800 && $year <= (int) date('Y') + 1) ? $value : null;
    }

    private function year(array $row, array $idx, string $name): ?int
    {
        $value = $this->col($row, $idx, $name, 4);

        return ($value !== null && preg_match('/^\d{4}$/', $value)) ? (int) $value : null;
    }

    private function resolveZipPath(): ?string
    {
        if ($explicit = $this->option('zip')) {
            return is_readable($explicit) ? $explicit : null;
        }

        $matches = glob(storage_path('app/sirene/StockUniteLegale*.zip')) ?: [];

        return $matches[0] ?? null;
    }
}
