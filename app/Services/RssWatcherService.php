<?php

namespace App\Services;

use App\DTO\Listing\ScrapedListingDto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fetche et parse les flux RSS de cession d'entreprise (Transentreprise…).
 * Stocke les annonces dans la table `listings` et lie celles qui ont un SIREN
 * résolu (confidence ≥ 70) aux entreprises de la table `companies`.
 *
 * ⚠️ CGU Transentreprise : flux RSS à "usage strictement personnel et privé".
 *    Ne pas redistribuer le contenu ni l'utiliser à des fins commerciales.
 *    Afficher un lien vers la fiche originale plutôt que reproduire le contenu.
 */
class RssWatcherService
{
    /** Sources configurées — ajouter de nouvelles sources ici */
    private const SOURCES = [
        'transentreprise' => 'https://www.transentreprise.com/rss/offre',
    ];

    public function __construct(
        private SirenResolverService $sirenResolver,
    ) {}

    /**
     * Lance le fetch pour une ou toutes les sources.
     *
     * @return array{inserted: int, updated: int, resolved: int, errors: int}
     */
    public function watch(string $source = 'all', bool $dryRun = false): array
    {
        $sources = $source === 'all'
            ? self::SOURCES
            : array_filter(self::SOURCES, fn($k) => $k === $source, ARRAY_FILTER_USE_KEY);

        $stats = ['inserted' => 0, 'updated' => 0, 'resolved' => 0, 'errors' => 0];

        foreach ($sources as $name => $url) {
            $result = $this->processSource($name, $url, $dryRun);

            $stats['inserted'] += $result['inserted'];
            $stats['updated']  += $result['updated'];
            $stats['resolved'] += $result['resolved'];
            $stats['errors']   += $result['errors'];
        }

        return $stats;
    }

    /**
     * Retourne les noms de sources disponibles.
     *
     * @return string[]
     */
    public function availableSources(): array
    {
        return array_keys(self::SOURCES);
    }

    private function processSource(string $sourceName, string $url, bool $dryRun): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'resolved' => 0, 'errors' => 0];

        try {
            $xml = $this->fetchRss($url);

            if ($xml === null) {
                Log::error("RssWatcherService: impossible de fetcher {$url}");
                $stats['errors']++;
                return $stats;
            }

            $items = $xml->channel->item ?? [];

            foreach ($items as $item) {
                try {
                    $dto = $this->parseItem($sourceName, $item);

                    if ($dto === null) {
                        continue;
                    }

                    if ($dryRun) {
                        Log::info("RssWatcherService [dry-run] {$sourceName}", $dto->toArray());
                        $stats['inserted']++;
                        continue;
                    }

                    $isNew = $this->upsertListing($dto);
                    $isNew ? $stats['inserted']++ : $stats['updated']++;

                    if ($this->tryResolveSiren($dto)) {
                        $stats['resolved']++;
                    }

                } catch (\Throwable $e) {
                    Log::warning("RssWatcherService: erreur item {$sourceName}", [
                        'error' => $e->getMessage(),
                    ]);
                    $stats['errors']++;
                }
            }

        } catch (\Throwable $e) {
            Log::error("RssWatcherService: erreur source {$sourceName}", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $stats['errors']++;
        }

        return $stats;
    }

    private function fetchRss(string $url): ?\SimpleXMLElement
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout'    => 15,
                'user_agent' => 'Mozilla/5.0 (compatible; MA-Platform/1.0)',
            ],
        ]);

        $raw = @file_get_contents($url, false, $ctx);

        if ($raw === false || empty($raw)) {
            return null;
        }

        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($raw);
        libxml_clear_errors();

        return $xml instanceof \SimpleXMLElement ? $xml : null;
    }

    private function parseItem(string $source, \SimpleXMLElement $item): ?ScrapedListingDto
    {
        $link  = trim((string) $item->link);
        $title = trim(strip_tags((string) $item->title));

        if (empty($link) || empty($title)) {
            return null;
        }

        $externalId      = $this->extractExternalId($link);
        $description     = (string) $item->description;
        $datePublication = $this->parseDate((string) $item->pubDate);

        // Extraire secteur et département depuis le titre et l'URL
        [$secteurRaw, $departementRaw] = $this->parseTitleParts($title);
        [$departement, $region]        = $this->parseUrlSegments($link);

        // Extraire commune, CA, prix, motif depuis le texte HTML de la description
        $extracted = $this->extractFromDescription($description);

        return new ScrapedListingDto(
            source:          $source,
            externalId:      $externalId ?? md5($link),
            url:             $link,
            titre:           $title,
            secteurRaw:      $secteurRaw ?: null,
            commune:         $extracted['commune'],
            departement:     $departement,
            region:          $region,
            caMin:           $extracted['ca_min'],
            caMax:           $extracted['ca_max'],
            prixDemande:     $extracted['prix_demande'],
            motifCession:    $extracted['motif'],
            datePublication: $datePublication,
        );
    }

    /**
     * Extrait l'identifiant unique depuis l'URL Transentreprise.
     * Ex: /offres/fiche/PAC264802A/menuiserie-... → "PAC264802A"
     */
    private function extractExternalId(string $url): ?string
    {
        if (preg_match('#/fiche/([A-Z0-9]+)/#', $url, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Sépare "SECTEUR - DÉPARTEMENT" depuis le titre.
     * Ex: "MENUISERIE / AGENCEMENT - ALPES DE HAUTE PROVENCE" → ["MENUISERIE / AGENCEMENT", "ALPES DE HAUTE PROVENCE"]
     */
    private function parseTitleParts(string $title): array
    {
        $parts = explode(' - ', $title, 2);

        return [
            trim($parts[0] ?? $title),
            trim($parts[1] ?? ''),
        ];
    }

    /**
     * Extrait département et région depuis les segments de l'URL Transentreprise.
     * Ex: /offres/fiche/XXX/slug/provence-alpescote-dazur/alpes-de-haute-provence/verdon
     *     → ["04", "Provence-Alpes-Côte d'Azur"]
     */
    private function parseUrlSegments(string $url): array
    {
        // Supprime le domaine et les 3 premiers segments (/offres/fiche/ID)
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $segments = array_values(array_filter(explode('/', $path)));

        // Structure: [offres, fiche, ID, slug, region, departement, ...]
        $regionSlug = $segments[4] ?? null;
        $deptSlug   = $segments[5] ?? null;

        return [
            $deptSlug   ? $this->slugToDeptCode($deptSlug) : null,
            $regionSlug ? $this->slugToLabel($regionSlug) : null,
        ];
    }

    /**
     * Extrait commune, CA, prix et motif depuis la description HTML de l'annonce.
     * Utilise des patterns regex sur le texte brut — fiable à ~70% selon la qualité rédactionnelle.
     */
    private function extractFromDescription(string $html): array
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return [
            'commune'     => $this->extractCommune($text),
            'ca_min'      => $this->extractCa($text, 'min'),
            'ca_max'      => $this->extractCa($text, 'max'),
            'prix_demande' => $this->extractPrix($text),
            'motif'       => $this->extractMotif($text),
        ];
    }

    private function extractCommune(string $text): ?string
    {
        // "basée à Lyon", "situé à Sisteron", "à Toulouse"
        if (preg_match('/(?:bas[eé]e?|situ[eé]e?|localis[eé]e?)\s+[àa]\s+([A-ZÀ-Ü][a-zà-ü\-]+(?:\s+[A-ZÀ-Ü][a-zà-ü\-]+)*)/u', $text, $m)) {
            return $m[1];
        }

        // "commune : Lyon", "ville : Toulouse"
        if (preg_match('/(?:commune|ville)\s*:\s*([A-ZÀ-Ü][a-zà-ü\-]+(?:\s+[A-ZÀ-Ü][a-zà-ü\-]+)*)/u', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    private function extractCa(string $text, string $type): ?int
    {
        // "CA : 260 000€", "CA 2024 : 260k€", "chiffre d'affaires de 350 000 €"
        $patterns = [
            '/CA\s*(?:\d{4})?\s*:?\s*([\d\s]+)\s*[k€K]/i',
            "/chiffre\s+d.affaires\s+(?:de\s+)?([\d\s]+)\s*[k€K]/i",
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $raw = preg_replace('/\s/', '', $m[1]);
                $val = (int) $raw;

                // "k€" → multiplier par 1000
                if (str_contains($m[0], 'k') || str_contains($m[0], 'K')) {
                    $val *= 1000;
                }

                return $val > 0 ? $val : null;
            }
        }

        return null;
    }

    private function extractPrix(string $text): ?int
    {
        // "prix de cession : 90 000€", "à 90 000 €", "100% des titres à 90 000€"
        $patterns = [
            '/prix\s+(?:de\s+cession)?\s*:?\s*([\d\s]+)\s*[€]/i',
            '/titres?\s+[àa]\s+([\d\s]+)\s*[€]/i',
            '/cession\s+[àa]\s+([\d\s]+)\s*[€]/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $val = (int) preg_replace('/\s/', '', $m[1]);

                return $val > 0 ? $val : null;
            }
        }

        return null;
    }

    private function extractMotif(string $text): ?string
    {
        $motifs = [
            'retraite'       => 'retraite',
            'départ'         => 'départ',
            'depart'         => 'départ',
            'nouveau projet' => 'nouveau projet',
            'mutation'       => 'mutation',
            'raisons famili' => 'raisons familiales',
            'raisons de san' => 'raisons de santé',
            'succession'     => 'succession',
        ];

        $lower = mb_strtolower($text);

        foreach ($motifs as $keyword => $label) {
            if (str_contains($lower, $keyword)) {
                return $label;
            }
        }

        return null;
    }

    private function parseDate(string $rawDate): string
    {
        try {
            return Carbon::parse($rawDate)->format('Y-m-d');
        } catch (\Throwable) {
            return now()->format('Y-m-d');
        }
    }

    /**
     * Tente de convertir un slug de département Transentreprise en code INSEE.
     * Ex: "alpes-de-haute-provence" → "04"
     * Couverture partielle — null si non reconnu (le code reste null en BDD).
     */
    private function slugToDeptCode(string $slug): ?string
    {
        $map = [
            'ain' => '01', 'aisne' => '02', 'allier' => '03', 'alpes-de-haute-provence' => '04',
            'hautes-alpes' => '05', 'alpes-maritimes' => '06', 'ardeche' => '07', 'ardennes' => '08',
            'ariege' => '09', 'aube' => '10', 'aude' => '11', 'aveyron' => '12',
            'bouches-du-rhone' => '13', 'calvados' => '14', 'cantal' => '15', 'charente' => '16',
            'charente-maritime' => '17', 'cher' => '18', 'correze' => '19', 'corse-du-sud' => '2a',
            'haute-corse' => '2b', 'cote-dor' => '21', 'cotes-darmor' => '22', 'creuse' => '23',
            'dordogne' => '24', 'doubs' => '25', 'drome' => '26', 'eure' => '27',
            'eure-et-loir' => '28', 'finistere' => '29', 'gard' => '30', 'haute-garonne' => '31',
            'gers' => '32', 'gironde' => '33', 'herault' => '34', 'ille-et-vilaine' => '35',
            'indre' => '36', 'indre-et-loire' => '37', 'isere' => '38', 'jura' => '39',
            'landes' => '40', 'loir-et-cher' => '41', 'loire' => '42', 'haute-loire' => '43',
            'loire-atlantique' => '44', 'loiret' => '45', 'lot' => '46', 'lot-et-garonne' => '47',
            'lozere' => '48', 'maine-et-loire' => '49', 'manche' => '50', 'marne' => '51',
            'haute-marne' => '52', 'mayenne' => '53', 'meurthe-et-moselle' => '54', 'meuse' => '55',
            'morbihan' => '56', 'moselle' => '57', 'nievre' => '58', 'nord' => '59',
            'oise' => '60', 'orne' => '61', 'pas-de-calais' => '62', 'puy-de-dome' => '63',
            'pyrenees-atlantiques' => '64', 'hautes-pyrenees' => '65', 'pyrenees-orientales' => '66',
            'bas-rhin' => '67', 'haut-rhin' => '68', 'rhone' => '69', 'haute-saone' => '70',
            'saone-et-loire' => '71', 'sarthe' => '72', 'savoie' => '73', 'haute-savoie' => '74',
            'paris' => '75', 'seine-maritime' => '76', 'seine-et-marne' => '77',
            'yvelines' => '78', 'deux-sevres' => '79', 'somme' => '80', 'tarn' => '81',
            'tarn-et-garonne' => '82', 'var' => '83', 'vaucluse' => '84', 'vendee' => '85',
            'vienne' => '86', 'haute-vienne' => '87', 'vosges' => '88', 'yonne' => '89',
            'territoire-de-belfort' => '90', 'essonne' => '91', 'hauts-de-seine' => '92',
            'seine-saint-denis' => '93', 'val-de-marne' => '94', 'val-doise' => '95',
            'guadeloupe' => '971', 'martinique' => '972', 'guyane' => '973',
            'la-reunion' => '974', 'mayotte' => '976',
        ];

        return $map[$slug] ?? null;
    }

    private function slugToLabel(string $slug): string
    {
        return ucwords(str_replace(['-', 'cote'], [' ', "Côte"], $slug));
    }

    /**
     * Upsert le listing en BDD. Retourne true si insertion, false si mise à jour.
     */
    private function upsertListing(ScrapedListingDto $dto): bool
    {
        $exists = DB::table('listings')
            ->where('source', $dto->source)
            ->where('external_id', $dto->externalId)
            ->exists();

        if ($exists) {
            DB::table('listings')
                ->where('source', $dto->source)
                ->where('external_id', $dto->externalId)
                ->update(array_merge($dto->toArray(), [
                    'is_active'  => true,
                    'updated_at' => now(),
                ]));

            return false;
        }

        DB::table('listings')->insert(array_merge($dto->toArray(), [
            'is_active'  => true,
            'scraped_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return true;
    }

    /**
     * Tente de résoudre le SIREN de l'annonce et, si confiance ≥ 70, met à jour
     * la table `listings` et éventuellement la company liée.
     */
    private function tryResolveSiren(ScrapedListingDto $dto): bool
    {
        if (empty($dto->commune) && empty($dto->secteurRaw)) {
            return false;
        }

        $result = $this->sirenResolver->resolve(
            $dto->secteurRaw ?? $dto->titre,
            $dto->commune,
            $dto->departement,
        );

        if ($result === null) {
            return false;
        }

        // Mise à jour du listing avec le SIREN résolu
        DB::table('listings')
            ->where('source', $dto->source)
            ->where('external_id', $dto->externalId)
            ->update([
                'siren'             => $result['siren'],
                'siren_confidence'  => $result['confidence'],
                'siren_resolved_at' => now(),
                'updated_at'        => now(),
            ]);

        // Mise à jour de l'entreprise liée si elle existe en base
        DB::table('companies')
            ->where('siren', $result['siren'])
            ->whereNull('deleted_at')
            ->update([
                'listing_source'      => $dto->source,
                'listing_url'         => $dto->url,
                'listing_detected_at' => now(),
                'listing_prix_demande' => $dto->prixDemande,
                'listing_motif'       => $dto->motifCession,
                'updated_at'          => now(),
            ]);

        return true;
    }
}
