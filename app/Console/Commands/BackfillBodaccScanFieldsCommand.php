<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BackfillBodaccScanFieldsCommand extends Command
{
    protected $signature = 'bodacc:backfill-fields
                            {--dry-run : Affiche les stats sans écrire en base}
                            {--chunk=500 : Taille des lots de traitement}';

    protected $description = 'Extrait prix_cession, siren_acheteur, nom_acheteur et date_creation_entreprise depuis les JSON bodacc_raw/sirene_raw déjà en base';

    public function handle(): int
    {
        set_time_limit(0);
        ini_set('memory_limit', '512M');

        $dryRun    = (bool) $this->option('dry-run');
        $chunkSize = (int) $this->option('chunk');

        $this->info('Backfill bodacc_scan — extraction depuis JSON existant' . ($dryRun ? ' [DRY-RUN]' : ''));

        $stats = [
            'prix'           => 0,
            'acheteur'       => 0,
            'categorie'      => 0,
            'creation'       => 0,
            'skipped'        => 0,
            'errors'         => 0,
        ];

        // ── Passe 1 : prix_cession + siren_acheteur + nom_acheteur (cessions uniquement) ──
        $this->info('Passe 1 : prix + acheteur depuis bodacc_raw (cession_fonds)…');

        $total = DB::table('bodacc_scan')
            ->where('type_annonce', 'cession_fonds')
            ->whereNotNull('bodacc_raw')
            ->count();

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        DB::table('bodacc_scan')
            ->where('type_annonce', 'cession_fonds')
            ->whereNotNull('bodacc_raw')
            ->orderBy('id')
            ->chunk($chunkSize, function ($rows) use (&$stats, $dryRun, $bar) {
                $updates = [];

                foreach ($rows as $row) {
                    try {
                        $fields = json_decode($row->bodacc_raw, true)['fields'] ?? [];
                        $data   = [];

                        // ── Prix de cession ─────────────────────────────────
                        if ($row->prix_cession === null) {
                            $prix = $this->extractPrix($fields);
                            if ($prix !== null) {
                                $data['prix_cession'] = $prix;
                                $stats['prix']++;
                            }
                        }

                        // ── SIREN + nom acheteur ─────────────────────────────
                        if ($row->siren_acheteur === null) {
                            [$siren, $nom] = $this->extractAcheteur($fields);
                            if ($siren) {
                                $data['siren_acheteur'] = $siren;
                                $data['nom_acheteur']   = $nom;
                                $stats['acheteur']++;
                            }
                        }

                        // ── Catégorie de vente ───────────────────────────────
                        if ($row->categorie_vente === null) {
                            $cat = $this->extractCategorieVente($fields);
                            if ($cat !== null) {
                                $data['categorie_vente'] = $cat;
                                $stats['categorie']++;
                            }
                        }

                        if (!empty($data) && !$dryRun) {
                            $updates[] = array_merge(['id' => $row->id], $data);
                        }
                    } catch (\Throwable $e) {
                        $stats['errors']++;
                        Log::warning('bodacc:backfill-fields passe1', ['id' => $row->id, 'error' => $e->getMessage()]);
                    }

                    $bar->advance();
                }

                // Flush batch
                foreach ($updates as $upd) {
                    $id = $upd['id'];
                    unset($upd['id']);
                    DB::table('bodacc_scan')->where('id', $id)->update($upd);
                }
            });

        $bar->finish();
        $this->newLine();

        // ── Passe 2 : date_creation_entreprise depuis sirene_raw (toutes lignes) ──
        $this->info('Passe 2 : date_creation_entreprise depuis sirene_raw…');

        $total2 = DB::table('bodacc_scan')
            ->whereNull('date_creation_entreprise')
            ->whereNotNull('sirene_raw')
            ->count();

        $bar2 = $this->output->createProgressBar($total2);
        $bar2->start();

        DB::table('bodacc_scan')
            ->whereNull('date_creation_entreprise')
            ->whereNotNull('sirene_raw')
            ->orderBy('id')
            ->chunk($chunkSize, function ($rows) use (&$stats, $dryRun, $bar2) {
                $updates = [];

                foreach ($rows as $row) {
                    try {
                        $sirene = json_decode($row->sirene_raw, true);
                        $date   = $sirene['uniteLegale']['dateCreationUniteLegale'] ?? null;

                        if ($date && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                            $stats['creation']++;
                            if (!$dryRun) {
                                $updates[] = ['id' => $row->id, 'date_creation_entreprise' => $date];
                            }
                        } else {
                            $stats['skipped']++;
                        }
                    } catch (\Throwable $e) {
                        $stats['errors']++;
                    }

                    $bar2->advance();
                }

                foreach ($updates as $upd) {
                    DB::table('bodacc_scan')->where('id', $upd['id'])->update(['date_creation_entreprise' => $upd['date_creation_entreprise']]);
                }
            });

        $bar2->finish();
        $this->newLine(2);

        $this->table(
            ['Champ', 'Extraits', 'Statut'],
            [
                ['prix_cession',              number_format($stats['prix']),      $dryRun ? '(simulation)' : '✅'],
                ['siren_acheteur',            number_format($stats['acheteur']),  $dryRun ? '(simulation)' : '✅'],
                ['categorie_vente',           number_format($stats['categorie']), $dryRun ? '(simulation)' : '✅'],
                ['date_creation_entreprise',  number_format($stats['creation']),  $dryRun ? '(simulation)' : '✅'],
                ['Ignorés (date invalide)',   number_format($stats['skipped']),   '—'],
                ['Erreurs',                   $stats['errors'] > 0 ? "<fg=red>{$stats['errors']}</>" : '0', ''],
            ]
        );

        return self::SUCCESS;
    }

    // =========================================================================

    private function extractCategorieVente(array $fields): ?string
    {
        $acte = $fields['acte'] ?? null;
        if (is_string($acte)) {
            $acte = json_decode($acte, true);
        }
        if (!is_array($acte)) {
            return null;
        }
        $cat = $acte['vente']['categorieVente'] ?? null;
        return $cat ? mb_substr($cat, 0, 150) : null;
    }

    private function extractPrix(array $fields): ?int
    {
        $etabs = $fields['listeetablissements'] ?? null;
        if (is_string($etabs)) {
            $etabs = json_decode($etabs, true);
        }
        if (!is_array($etabs)) {
            return null;
        }

        $etab = $etabs['etablissement'] ?? null;
        if (!$etab) {
            return null;
        }

        // Peut être un objet unique ou un tableau d'établissements
        $origines = [];
        if (isset($etab['origineFonds'])) {
            $origines[] = $etab['origineFonds'];
        } elseif (is_array($etab)) {
            foreach ($etab as $e) {
                if (isset($e['origineFonds'])) {
                    $origines[] = $e['origineFonds'];
                }
            }
        }

        foreach ($origines as $texte) {
            if (!is_string($texte)) {
                continue;
            }
            // "80000.00 euros" / "1 900 000,00 EUR" / "850000 €"
            if (preg_match('/([\d][\d\s]*(?:[,\.]\d+)?)\s*(?:euro|EUR|€)/i', $texte, $m)) {
                $clean = preg_replace('/[\s]/', '', $m[1]);
                $clean = str_replace(',', '.', $clean);
                $val   = (int) round((float) $clean);
                if ($val > 0 && $val < 500_000_000) {
                    return $val;
                }
            }
        }

        return null;
    }

    private function extractAcheteur(array $fields): array
    {
        $lp = $fields['listepersonnes'] ?? null;
        if (is_string($lp)) {
            $lp = json_decode($lp, true);
        }
        if (!is_array($lp)) {
            return [null, null];
        }

        $personne = $lp['personne'] ?? null;
        if (!$personne) {
            return [null, null];
        }

        // Peut être un tableau de personnes — prendre la première
        if (isset($personne[0])) {
            $personne = $personne[0];
        }

        $sirenRaw = $personne['numeroImmatriculation']['numeroIdentification'] ?? null;
        if (!$sirenRaw) {
            return [null, null];
        }

        $siren = preg_replace('/\s+/', '', $sirenRaw);
        if (!preg_match('/^\d{9}$/', $siren)) {
            return [null, null];
        }

        $nom = $personne['denomination']
            ?? trim(($personne['prenom'] ?? '') . ' ' . ($personne['nom'] ?? ''))
            ?: null;

        return [$siren, $nom ? substr($nom, 0, 255) : null];
    }
}
