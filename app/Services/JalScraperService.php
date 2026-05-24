<?php

namespace App\Services;

use App\DTO\Listing\ScrapedListingDto;
use App\Repository\ListingRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Scrape les annonces de cession depuis annonces-legales.fr (~70 JAL agrégés).
 *
 * Structure découverte (2026-05-24) :
 *   – Liste  : https://www.annonces-legales.fr/consultation/cession-de-fonds-de-commerce
 *   – Tableau : <table> avec colonnes Date | Entreprise | Département | Journal | Type
 *   – Lien   : /consultation/{region}/{dept-{code}}/{slug}-{numericId}
 *   – SIREN  : présent directement dans le texte de la page détail
 *              ex: "sous le numéro 843674185"
 *   – ~100 annonces/page, pas de pagination utile (toujours les 100 dernières)
 *
 * Sources de données publiques (données de droit public — JAL légaux publiés
 * dans des journaux d'annonces légales habilités par l'État).
 */
class JalScraperService
{
    private const BASE_URL = 'https://www.annonces-legales.fr';

    /** Types d'annonces à scraper */
    private const TYPES = [
        'cession-de-fonds-de-commerce',
        'dissolution-amiable',
    ];

    /** Limite anti-boucle infinie (pages max par type) */
    private const MAX_PAGES = 3;

    /** User-Agent identifiable */
    private const USER_AGENT = 'M&A-Platform/1.0 (recherche cessions PME; contact: admin@cimeo.fr)';

    /** Délai entre requêtes HTTP (ms) — politesse envers le serveur */
    private const HTTP_DELAY_US = 800_000; // 800ms

    /** Délai entre résolutions SIREN (ms) — rate-limit Annuaire Entreprises */
    private const SIREN_DELAY_US = 300_000; // 300ms

    public function __construct(
        protected ListingRepository $listingRepository,
    ) {}

    /**
     * Lance le scraping pour tous les types configurés.
     *
     * @return array{inserted: int, updated: int, resolved: int, errors: int}
     */
    public function watch(bool $dryRun = false): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'resolved' => 0, 'errors' => 0];

        foreach (self::TYPES as $type) {
            $this->scrapeType($type, $dryRun, $stats);
        }

        return $stats;
    }

    // ─── Private ──────────────────────────────────────────────────────────────

    private function scrapeType(string $type, bool $dryRun, array &$stats): void
    {
        $page = 1;

        do {
            $html = $this->fetchPage($type, $page);

            if ($html === null) {
                Log::warning("JalScraperService: impossible de fetcher {$type} page {$page}");
                $stats['errors']++;
                break;
            }

            $rows = $this->parseListPage($html, $type);

            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                try {
                    $this->processRow($row, $dryRun, $stats);
                } catch (\Throwable $e) {
                    Log::warning('JalScraperService: erreur traitement ligne', [
                        'url'   => $row['url'] ?? '?',
                        'error' => $e->getMessage(),
                    ]);
                    $stats['errors']++;
                }

                usleep(self::HTTP_DELAY_US);
            }

            // annonces-legales.fr ne pagine pas (toujours les 100 dernières)
            $hasNext = false;
            $page++;

        } while ($hasNext && $page <= self::MAX_PAGES);
    }

    private function processRow(array $row, bool $dryRun, array &$stats): void
    {
        // Vérifier si l'annonce est déjà en base (évite de fetcher la page détail inutilement)
        $alreadyExists = DB::table('listings')
            ->where('source', 'jal')
            ->where('external_id', $row['external_id'])
            ->exists();

        if ($alreadyExists) {
            if ($dryRun) {
                Log::info('JalScraperService [dry-run] already exists', ['external_id' => $row['external_id']]);
            }
            return;
        }

        // Fetcher la page détail uniquement pour les nouvelles annonces
        $detailHtml = $this->fetchDetail($row['url']);

        if ($detailHtml === null) {
            Log::warning('JalScraperService: impossible de fetcher détail', ['url' => $row['url']]);
            $stats['errors']++;
            return;
        }

        $detail = $this->parseDetailPage($detailHtml);

        $dto = new ScrapedListingDto(
            source:          'jal',
            externalId:      $row['external_id'],
            url:             $row['url'],
            titre:           $row['titre'],
            secteurRaw:      null, // JAL n'a pas de secteur — le titre est le nom de l'entreprise
            commune:         $row['commune'],
            departement:     $row['departement'],
            region:          null,
            caMin:           $detail['ca_min'],
            caMax:           null,
            prixDemande:     $detail['prix_demande'],
            motifCession:    $detail['motif'],
            datePublication: $row['date'],
        );

        if ($dryRun) {
            Log::info('JalScraperService [dry-run]', array_merge($dto->toArray(), [
                'siren_found' => $detail['siren'],
            ]));
            $stats['inserted']++;
            return;
        }

        if ($detail['siren'] !== null) {
            // SIREN trouvé directement dans le texte — confiance 100%
            $isNew = $this->listingRepository->upsertListingWithSiren($dto, $detail['siren']);
            $isNew ? $stats['inserted']++ : $stats['updated']++;
            $stats['resolved']++;
        } else {
            // Fallback : tentative via Annuaire Entreprises (nom + commune)
            $isNew = $this->listingRepository->upsertListing($dto);
            $isNew ? $stats['inserted']++ : $stats['updated']++;

            usleep(self::SIREN_DELAY_US);

            if ($this->listingRepository->tryResolveSiren($dto)) {
                $stats['resolved']++;
            }
        }
    }

    /**
     * Fetch une page de liste d'annonces.
     */
    private function fetchPage(string $type, int $page): ?string
    {
        $url = self::BASE_URL . "/consultation/{$type}" . ($page > 1 ? "?page={$page}" : '');

        return $this->httpGet($url);
    }

    /**
     * Fetch la page détail d'une annonce.
     */
    private function fetchDetail(string $url): ?string
    {
        return $this->httpGet($url);
    }

    private function httpGet(string $url): ?string
    {
        $ctx = stream_context_create([
            'http' => [
                'timeout'    => 15,
                'user_agent' => self::USER_AGENT,
                'header'     => "Accept: text/html,application/xhtml+xml\r\n" .
                                "Accept-Language: fr-FR,fr;q=0.9\r\n",
            ],
        ]);

        $html = @file_get_contents($url, false, $ctx);

        return ($html !== false && $html !== '') ? $html : null;
    }

    /**
     * Parse la page de liste et retourne les lignes de la table.
     *
     * Structure HTML attendue :
     *   <table>
     *     <tbody>
     *       <tr>
     *         <td>22/05/2026</td>       ← date
     *         <td><a href="/consultation/...">PETIT TOKYO</a></td>  ← nom + lien
     *         <td>Paris (75)</td>        ← commune (dept)
     *         <td>Le Parisien.fr</td>    ← journal (ignoré)
     *         <td>Cession de fonds...</td>  ← type (ignoré)
     *       </tr>
     *     </tbody>
     *   </table>
     */
    private function parseListPage(string $html, string $type): array
    {
        $annonces = [];

        // Extraire les lignes <tr> du tableau principal
        if (!preg_match_all('/<tr[^>]*>(.*?)<\/tr>/si', $html, $trMatches)) {
            return $annonces;
        }

        foreach ($trMatches[1] as $trContent) {
            // Extraire les <td>
            if (!preg_match_all('/<td[^>]*>(.*?)<\/td>/si', $trContent, $tdMatches)) {
                continue;
            }

            $tds = $tdMatches[1];

            if (count($tds) < 3) {
                continue; // pas assez de colonnes
            }

            // Colonne 0 : date
            $dateRaw = trim(strip_tags($tds[0]));
            $date    = $this->parseDate($dateRaw);

            if ($date === null) {
                continue; // ligne d'en-tête ou invalide
            }

            // Colonne 1 : titre + lien
            $linkRaw = $tds[1];
            $titre   = trim(strip_tags($linkRaw));

            if (empty($titre)) {
                continue;
            }

            // Extraire le href
            if (!preg_match('/href=["\']([^"\']+)["\']/i', $linkRaw, $hrefMatch)) {
                continue;
            }

            $path = $hrefMatch[1];
            $url  = str_starts_with($path, 'http') ? $path : self::BASE_URL . $path;

            $externalId = $this->extractExternalId($path);

            if ($externalId === null) {
                $externalId = md5($url);
            }

            // Colonne 2 : commune (dept)
            $communeRaw  = trim(strip_tags($tds[2]));
            [$commune, $departement] = $this->parseCommune($communeRaw);

            $annonces[] = [
                'external_id' => $externalId,
                'url'         => $url,
                'titre'       => $titre,
                'commune'     => $commune,
                'departement' => $departement,
                'date'        => $date,
                'type'        => $type,
            ];
        }

        return $annonces;
    }

    /**
     * Parse la page détail et extrait SIREN, prix et motif.
     *
     * Exemple de texte extrait :
     *   "La société YOUPI TEA'M SASU au capital de 2000 €
     *    située 14 RUE VICQ D'AZIR 75010 PARIS 10
     *    immatriculée au RCS de PARIS sous le numéro 843674185
     *    a cédé ... moyennant le prix de 16000 €"
     */
    private function parseDetailPage(string $html): array
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return [
            'siren'       => $this->extractSiren($text),
            'prix_demande' => $this->extractPrix($text),
            'motif'       => $this->extractMotif($text),
            'ca_min'      => $this->extractCa($text),
        ];
    }

    /**
     * Extrait le SIREN (9 chiffres) depuis le texte de l'annonce.
     * Pattern : "sous le numéro 843674185" ou "numéro RCS : 843674185"
     */
    private function extractSiren(string $text): ?string
    {
        // "immatriculée au RCS ... sous le numéro 843674185"
        if (preg_match('/sous\s+le\s+num[eé]ro\s+(\d{9})/iu', $text, $m)) {
            return $m[1];
        }

        // "RCS ... numéro : 843674185" ou "SIREN : 843674185"
        if (preg_match('/(?:num[eé]ro\s+RCS|SIREN)\s*:?\s*(\d{9})\b/iu', $text, $m)) {
            return $m[1];
        }

        // "immatriculée sous le n° 843674185"
        if (preg_match('/immatricul[eé]e?\s+(?:au RCS[^,]*,?\s+)?sous\s+le\s+n[°o\.]\s*(\d{9})\b/iu', $text, $m)) {
            return $m[1];
        }

        // Fallback : 9 chiffres isolés précédés de "numéro"
        if (preg_match('/num[eé]ro\s+(\d{9})\b/iu', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Extrait le prix de cession depuis le texte.
     * Pattern : "prix de 16 000 €" ou "moyennant le prix de 16000€"
     */
    private function extractPrix(string $text): ?int
    {
        $patterns = [
            '/prix\s+de\s+([\d\s]+)\s*€/iu',
            '/moyennant\s+(?:le\s+prix\s+de\s+)?([\d\s]+)\s*€/iu',
            '/pour\s+le\s+prix\s+de\s+([\d\s]+)\s*€/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $val = (int) preg_replace('/\s/', '', $m[1]);
                if ($val > 0 && $val < 100_000_000) {
                    return $val;
                }
            }
        }

        return null;
    }

    /**
     * Extrait le chiffre d'affaires.
     */
    private function extractCa(string $text): ?int
    {
        $patterns = [
            '/(?:CA|chiffre\s+d.affaires)\s*(?:\d{4})?\s*:?\s*([\d\s]+)\s*[k€K]/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $raw = preg_replace('/\s/', '', $m[1]);
                $val = (int) $raw;
                if (str_contains(mb_strtolower($m[0]), 'k')) {
                    $val *= 1000;
                }
                return $val > 0 ? $val : null;
            }
        }

        return null;
    }

    /**
     * Extrait le motif de cession.
     */
    private function extractMotif(string $text): ?string
    {
        $motifs = [
            'retraite'          => 'retraite',
            'départ à la retraite' => 'retraite',
            'départ'            => 'départ',
            'nouveau projet'    => 'nouveau projet',
            'mutation'          => 'mutation',
            'raisons famili'    => 'raisons familiales',
            'raisons de san'    => 'raisons de santé',
            'succession'        => 'succession',
            'développement'     => 'développement',
            'restructur'        => 'restructuration',
        ];

        $lower = mb_strtolower($text);

        foreach ($motifs as $keyword => $label) {
            if (str_contains($lower, $keyword)) {
                return $label;
            }
        }

        return null;
    }

    /**
     * Extrait l'identifiant numérique depuis l'URL.
     * Ex: /consultation/ile-de-france/paris-75/petit-tokyo-1961293 → "1961293"
     */
    private function extractExternalId(string $path): ?string
    {
        if (preg_match('/-(\d+)$/', $path, $m)) {
            return $m[1];
        }

        if (preg_match('/\/(\d+)(?:[-\/]|$)/', $path, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Parse "Paris (75)" → ["Paris", "75"]
     * Parse "Lyon (69001)" → ["Lyon", "69"]
     * Parse "MARSEILLE (13)" → ["Marseille", "13"]
     */
    private function parseCommune(string $raw): array
    {
        if (preg_match('/^(.+?)\s*\((\d{2,3})\d*\)\s*$/u', $raw, $m)) {
            $commune     = ucwords(mb_strtolower(trim($m[1])));
            $departement = $m[2];
            return [$commune, $departement];
        }

        // Pas de parenthèse — retourner le texte brut comme commune
        $commune = ucwords(mb_strtolower(trim($raw)));
        return [$commune ?: null, null];
    }

    /**
     * Convertit "22/05/2026" en "2026-05-22".
     */
    private function parseDate(string $raw): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $raw, $m)) {
            return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        try {
            return Carbon::parse($raw)->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
