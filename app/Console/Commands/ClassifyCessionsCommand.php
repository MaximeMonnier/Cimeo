<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Classifie les annonces de cession de fonds BODACC en deux catégories :
 *  - judiciaire : plan de cession suite à une procédure collective
 *  - amiable    : cession entre parties sans intervention judiciaire
 *
 * Usage :
 *   php artisan cessions:classify
 *   php artisan cessions:classify --year=2025
 *   php artisan cessions:classify --force    (re-classifie même si déjà traité)
 */
class ClassifyCessionsCommand extends Command
{
    protected $signature = 'cessions:classify
                            {--year=   : Limiter à une année (ex: 2025)}
                            {--force   : Re-classifie même si cession_type != unknown}';

    protected $description = 'Classifie les cessions de fonds BODACC en judiciaires ou amiables selon les mots-clés du texte';

    private const JUDICIAL_KEYWORDS = [
        'plan de cession',
        'liquidateur',
        'administrateur judiciaire',
        'redressement judiciaire',
        'procédure collective',
        'jugement',
        'mandataire judiciaire',
        'liquidation judiciaire',
    ];

    public function handle(): int
    {
        $year  = $this->option('year') ? (int) $this->option('year') : null;
        $force = (bool) $this->option('force');

        // Augmente le sort_buffer pour cette session (évite l'erreur OOM sur les gros jeux de données)
        DB::statement('SET SESSION sort_buffer_size = 67108864'); // 64 MB

        $query = DB::table('bodacc_scan')
            ->where('type_annonce', 'cession_fonds');

        if ($year) {
            $query->where('scan_year', $year);
        }

        if (!$force) {
            $query->where('cession_type', 'unknown');
        }

        $total = $query->count();

        if ($total === 0) {
            $this->info('Aucun enregistrement à classifier.');
            return Command::SUCCESS;
        }

        $yearLabel = $year ? " (année {$year})" : '';
        $this->info("Classement de {$total} cessions de fonds{$yearLabel}...");

        $bar = $this->output->createProgressBar($total);
        $bar->start();

        $judiciaires = 0;
        $amiables    = 0;
        $processed   = 0;

        // chunkById() utilise "id > last_id" — évite le saut de lignes lors des UPDATE dans la boucle.
        $query->chunkById(500, function ($rows) use ($bar, &$judiciaires, &$amiables, &$processed) {
            foreach ($rows as $row) {
                $text = $this->extractText($row->bodacc_raw);
                $type = $this->classify($text);

                DB::table('bodacc_scan')
                    ->where('id', $row->id)
                    ->update(['cession_type' => $type]);

                if ($type === 'judiciaire') {
                    $judiciaires++;
                } else {
                    $amiables++;
                }

                $processed++;
                $bar->advance();
            }
        });

        $bar->finish();
        $this->newLine(2);

        $this->info('Classement terminé.');
        $this->table(
            ['Type', 'Nombre', 'Pourcentage'],
            [
                ['Judiciaires', number_format($judiciaires, 0, ',', ' '), $processed > 0 ? round($judiciaires / $processed * 100, 1) . '%' : '—'],
                ['Amiables',    number_format($amiables, 0, ',', ' '),    $processed > 0 ? round($amiables    / $processed * 100, 1) . '%' : '—'],
                ['Total',       number_format($processed, 0, ',', ' '),   '100%'],
            ]
        );

        return Command::SUCCESS;
    }

    /**
     * Extrait le texte brut depuis le JSON BODACC.
     *
     * Structure réelle de bodacc_raw :
     *   { "fields": { "acte": "{\"descriptif\": \"...\", \"vente\": {...}}", ... } }
     * Le champ "acte" est lui-même un JSON stringifié.
     * Certains sous-champs (ex: "opposition") peuvent être des tableaux.
     */
    private function extractText(string|null $bodaccRaw): string
    {
        if (!$bodaccRaw) {
            return '';
        }

        $data = json_decode($bodaccRaw, true);

        if (!is_array($data)) {
            return '';
        }

        $fields = $data['fields'] ?? [];
        $parts  = [];

        // Champ acte : JSON stringifié → décoder → extraire les champs textuels
        if (!empty($fields['acte']) && is_string($fields['acte'])) {
            $acte = json_decode($fields['acte'], true);
            if (is_array($acte)) {
                $this->collectStrings($acte, $parts);
            } else {
                $parts[] = $fields['acte'];
            }
        }

        // Autres champs textuels au niveau fields
        foreach (['typeavis_lib', 'familleavis_lib', 'registre'] as $key) {
            if (!empty($fields[$key]) && is_string($fields[$key])) {
                $parts[] = $fields[$key];
            }
        }

        return mb_strtolower(implode(' ', $parts));
    }

    /**
     * Parcourt récursivement un tableau et collecte toutes les valeurs scalaires en string.
     */
    private function collectStrings(array $data, array &$parts): void
    {
        foreach ($data as $value) {
            if (is_string($value) && $value !== '') {
                $parts[] = $value;
            } elseif (is_array($value)) {
                $this->collectStrings($value, $parts);
            }
        }
    }

    /**
     * Classifie un texte en 'judiciaire' ou 'amiable' selon les mots-clés.
     */
    private function classify(string $text): string
    {
        if (!$text) {
            return 'amiable';
        }

        foreach (self::JUDICIAL_KEYWORDS as $keyword) {
            if (str_contains($text, mb_strtolower($keyword))) {
                return 'judiciaire';
            }
        }

        return 'amiable';
    }
}
