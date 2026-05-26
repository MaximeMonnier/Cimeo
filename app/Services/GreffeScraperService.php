<?php

namespace App\Services;

use App\DTO\Listing\ScrapedListingDto;
use App\Repository\ListingRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Scrape les annonces de cession depuis lelegaliste.fr (JAL habilité par l'État).
 *
 * Source retenue après investigation (2026-05-25) :
 *   – annonces.greffes-business.fr → domaine inexistant (DNS NXDOMAIN)
 *   – lelegaliste.fr → JAL habilité, HTML statique, SIREN du cédant direct dans le texte
 *
 * Structure découverte (2026-05-25) :
 *   – Liste  : https://www.lelegaliste.fr/annonces-publiees/cession-de-fonds-de-commerce
 *              https://www.lelegaliste.fr/annonces-publiees/cession-de-fonds-de-commerce/2
 *   – Détail : https://www.lelegaliste.fr/annonce/autres/cession-de-fonds-de-commerce/{id}
 *   – SIREN  : présent dans le texte du cédant — ex: "SIREN 927 946 145"
 *   – Champs : cédant, commune (code postal), prix de cession, activité du fonds
 *   – ~30–50 annonces par page, pagination path-based (/2, /3, …)
 *
 * Données publiques — annonces légales publiées dans un JAL habilité par l'État.
 * Ces publications sont une obligation légale (art. L141-12 du Code de commerce).
 */
class GreffeScraperService
{
    private const BASE_URL = 'https://www.lelegaliste.fr';

    /**
     * Types d'annonces à scraper.
     *
     * Note : 'dissolution-amiable' supprimé (2026-05-25) — URL retourne 404 sur lelegaliste.fr.
     */
    private const TYPES = [
        'cession-de-fonds-de-commerce',
    ];

    /** Limite anti-boucle infinie (pages max par type) */
    private const MAX_PAGES = 5;

    /** User-Agent identifiable */
    private const USER_AGENT = 'M&A-Platform/1.0 (recherche cessions PME; contact: admin@cimeo.fr)';

    /** Délai entre requêtes HTTP (ms) — politesse envers le serveur */
    private const HTTP_DELAY_US = 1_000_000; // 1s (plus prudent que JAL)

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
                Log::warning("GreffeScraperService: impossible de fetcher {$type} page {$page}");
                $stats['errors']++;
                break;
            }

            $rows = $this->parseListPage($html, $type);

            if (empty($rows)) {
                break;
            }

            $hasNext = $this->hasNextPage($html, $page);

            foreach ($rows as $row) {
                try {
                    $this->processRow($row, $dryRun, $stats);
                } catch (\Throwable $e) {
                    Log::warning('GreffeScraperService: erreur traitement ligne', [
                        'url'   => $row['url'] ?? '?',
                        'error' => $e->getMessage(),
                    ]);
                    $stats['errors']++;
                }

                usleep(self::HTTP_DELAY_US);
            }

            $page++;

        } while ($hasNext && $page <= self::MAX_PAGES);
    }

    private function processRow(array $row, bool $dryRun, array &$stats): void
    {
        // Vérifier si l'annonce est déjà en base — évite de fetcher la page détail inutilement
        $alreadyExists = DB::table('listings')
            ->where('source', 'greffe')
            ->where('external_id', $row['external_id'])
            ->exists();

        if ($alreadyExists) {
            if ($dryRun) {
                Log::info('GreffeScraperService [dry-run] already exists', ['external_id' => $row['external_id']]);
            }
            return;
        }

        // Fetcher la page détail uniquement pour les nouvelles annonces
        $detailHtml = $this->fetchDetail($row['url']);

        if ($detailHtml === null) {
            Log::warning('GreffeScraperService: impossible de fetcher détail', ['url' => $row['url']]);
            $stats['errors']++;
            return;
        }

        $detail = $this->parseDetailPage($detailHtml);

        // Le titre liste a le format "CÉDANT / ACQUÉREUR" — extraire la partie cédant (avant le /)
        $titreListe = $row['titre'];
        if (str_contains($titreListe, '/')) {
            $titreListe = trim(explode('/', $titreListe)[0]);
        }

        // Priorité : nom cédant extrait du texte détail > partie gauche du titre liste
        $titre = $detail['cedant_nom'] ?? ($titreListe ?: $row['titre']);

        // Enrichir commune/département depuis l'adresse du cédant si disponible
        $commune     = $detail['commune']     ?? $row['commune'];
        $departement = $detail['departement'] ?? $row['departement'];

        $dto = new ScrapedListingDto(
            source:          'greffe',
            externalId:      $row['external_id'],
            url:             $row['url'],
            titre:           $titre,
            secteurRaw:      $detail['activite'],   // activité du fonds — utile pour SirenResolverService
            commune:         $commune,
            departement:     $departement,
            region:          null,
            caMin:           null,
            caMax:           null,
            prixDemande:     $detail['prix_demande'],
            motifCession:    $detail['motif'],
            datePublication: $row['date'],
        );

        if ($dryRun) {
            Log::info('GreffeScraperService [dry-run]', array_merge($dto->toArray(), [
                'siren_found' => $detail['siren'],
            ]));
            $stats['inserted']++;
            return;
        }

        if ($detail['siren'] !== null) {
            // SIREN trouvé directement dans le texte du cédant — confiance 100%
            $isNew = $this->listingRepository->upsertListingWithSiren($dto, $detail['siren']);
            $isNew ? $stats['inserted']++ : $stats['updated']++;
            $stats['resolved']++;
        } else {
            // Fallback : tentative via Annuaire Entreprises (nom cédant + commune)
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
     * Page 1 : /annonces-publiees/{type}
     * Page N : /annonces-publiees/{type}/{N}
     */
    private function fetchPage(string $type, int $page): ?string
    {
        $path = "/annonces-publiees/{$type}" . ($page > 1 ? "/{$page}" : '');

        return $this->httpGet(self::BASE_URL . $path);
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
        // curl au lieu de file_get_contents — timeout fiable sur WSL + SSL
        $ch = curl_init($url);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_TIMEOUT        => 15,          // timeout total (secondes)
            CURLOPT_CONNECTTIMEOUT => 8,           // timeout connexion
            CURLOPT_USERAGENT      => self::USER_AGENT,
            CURLOPT_HTTPHEADER     => [
                'Accept: text/html,application/xhtml+xml',
                'Accept-Language: fr-FR,fr;q=0.9',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_ENCODING       => 'gzip, deflate',
        ]);

        $html  = curl_exec($ch);
        $error = curl_error($ch);
        $code  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($error || $html === false || $code >= 400) {
            if ($error) {
                Log::warning("GreffeScraperService: curl error on {$url} — {$error}");
            }
            return null;
        }

        return ($html !== '') ? $html : null;
    }

    /**
     * Parse la page de liste et retourne les lignes d'annonces.
     *
     * Structure HTML observée sur lelegaliste.fr :
     *   <table> ou <div> contenant des entrées de la forme :
     *   Date | Type | Nom(s) entreprise | "74 - Haute-Savoie" | lien vers /annonce/autres/{type}/{id}
     *
     * Le titre visible dans la liste est souvent l'acquéreur ("/ RELAX DISTRIBUTION MORZINE").
     * Le nom réel du cédant est extrait depuis la page détail dans processRow().
     */
    private function parseListPage(string $html, string $type): array
    {
        $annonces = [];

        // Extraire tous les liens vers les pages détail
        // Pattern URL détail : /annonce/autres/{type}/{numericId}
        $pattern = '#href=["\'](' . preg_quote('/annonce/autres/' . $type . '/', '#') . '(\d+))["\']#i';

        if (! preg_match_all($pattern, $html, $matches, PREG_SET_ORDER)) {
            return $annonces;
        }

        // Dédupliquer les liens (un lien peut apparaître deux fois dans la page)
        $seen = [];

        foreach ($matches as $match) {
            $path       = $match[1];
            $externalId = $match[2];

            if (isset($seen[$externalId])) {
                continue;
            }
            $seen[$externalId] = true;

            $url = self::BASE_URL . $path;

            // Extraire le contexte autour du lien pour récupérer date, titre, département
            $context = $this->extractLinkContext($html, $path);

            $annonces[] = [
                'external_id' => $externalId,
                'url'         => $url,
                'titre'       => $context['titre']       ?? 'Cession de fonds',
                'commune'     => $context['commune']     ?? null,
                'departement' => $context['departement'] ?? null,
                'date'        => $context['date']        ?? now()->format('Y-m-d'),
                'type'        => $type,
            ];
        }

        return $annonces;
    }

    /**
     * Extrait les métadonnées (date, titre, département) depuis le contexte HTML autour d'un lien.
     */
    private function extractLinkContext(string $html, string $linkPath): array
    {
        $result = [];

        // Trouver la position du lien dans le HTML
        $pos = strpos($html, $linkPath);
        if ($pos === false) {
            return $result;
        }

        // Extraire une fenêtre de ~800 caractères autour du lien
        $start   = max(0, $pos - 600);
        $window  = substr($html, $start, 1000);
        $text    = preg_replace('/\s+/', ' ', strip_tags($window));

        // Date : format dd/mm/yyyy
        if (preg_match('#(\d{2}/\d{2}/\d{4})#', $text, $m)) {
            $result['date'] = $this->parseDate($m[1]);
        }

        // Département : "74 - Haute-Savoie" ou "75 - Paris"
        if (preg_match('#\b(\d{2,3})\s*[-–]\s*[A-ZÀ-Ü][a-zà-ü]#u', $text, $m)) {
            $result['departement'] = $m[1];
        }

        // Titre : texte du lien <a> lui-même
        if (preg_match('#href=["\']' . preg_quote($linkPath, '#') . '["\'][^>]*>(.*?)</a>#si', $html, $m)) {
            $titre = trim(strip_tags($m[1]));
            // Nettoyer "/ RELAX DISTRIBUTION MORZINE" → "RELAX DISTRIBUTION MORZINE"
            $titre = ltrim($titre, "/ \t\n");
            if (! empty($titre)) {
                $result['titre'] = $titre;
            }
        }

        return $result;
    }

    /**
     * Vérifie s'il existe un lien vers la page suivante.
     */
    private function hasNextPage(string $html, int $currentPage): bool
    {
        $nextPage = $currentPage + 1;

        // Cherche un lien vers la page suivante dans le HTML
        return str_contains($html, "/{$nextPage}\"") || str_contains($html, "/{$nextPage}'");
    }

    /**
     * Parse la page détail et extrait SIREN, prix, motif, activité, cédant.
     *
     * Exemple de texte sur lelegaliste.fr :
     *   "M. Didier HUC (Entrepreneur individuel, SIREN 927 946 145)
     *    190 Route de la Manche, 74110 MORZINE
     *    Activité : Vente, achat, production... de produits à base de chanvre
     *    Prix de cession : 20 000 €"
     */
    private function parseDetailPage(string $html): array
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Normaliser les espaces insécables (U+00A0 = \xc2\xa0 en UTF-8) avant toute regex
        $text = str_replace("\xc2\xa0", ' ', $text);
        $text = preg_replace('/\s+/', ' ', $text) ?? $text;

        return [
            'siren'       => $this->extractSiren($text),
            'prix_demande' => $this->extractPrix($text),
            'motif'       => $this->extractMotif($text),
            'activite'    => $this->extractActivite($text),
            'cedant_nom'  => $this->extractCedantNom($text),
            'commune'     => $this->extractCommune($text),
            'departement' => $this->extractDepartement($text),
        ];
    }

    /**
     * Extrait le SIREN du cédant depuis le texte de l'annonce.
     *
     * Deux formats observés sur lelegaliste.fr :
     *  – Société  : "849 497 508 au RCS de CRÉTEIL"  (SIREN avant "au RCS de")
     *  – EI       : "SIREN 927 946 145"               (mot-clé SIREN avant les chiffres)
     *
     * Le cédant est mentionné EN PREMIER dans l'annonce, avant l'acquéreur.
     * On prend le premier SIREN/RCS trouvé = celui du cédant.
     */
    private function extractSiren(string $text): ?string
    {
        // Format société : "849 497 508 au RCS de VILLE" ou "849.497.508 au RCS"
        // → le SIREN précède "au RCS de"
        if (preg_match('/(\d{3}[\s.]\d{3}[\s.]\d{3})\s+au\s+RCS\b/iu', $text, $m)) {
            $siren = preg_replace('/[\s.]/', '', $m[1]);
            if (strlen($siren) === 9) {
                return $siren;
            }
        }

        // Format EI : "SIREN 927 946 145" (avec espaces)
        if (preg_match('/\bSIREN\s+(\d[\d\s]{6,10}\d)/iu', $text, $m)) {
            $siren = preg_replace('/\s/', '', $m[1]);
            if (strlen($siren) === 9) {
                return $siren;
            }
        }

        // Format compact : "SIREN : 843674185" ou "SIREN843674185"
        if (preg_match('/\bSIREN\s*:?\s*(\d{9})\b/iu', $text, $m)) {
            return $m[1];
        }

        // "immatriculé(e) au RCS ... sous le numéro 843674185"
        if (preg_match('/sous\s+le\s+num[eé]ro\s+(\d{9})/iu', $text, $m)) {
            return $m[1];
        }

        return null;
    }

    /**
     * Extrait le prix de cession.
     *
     * Formats observés sur lelegaliste.fr :
     *  – "moyennant le prix de 165.000€"   ← point comme séparateur de milliers
     *  – "prix de 20 000 €"                ← espace comme séparateur
     *  – "pour le prix de 20000€"          ← sans séparateur
     */
    private function extractPrix(string $text): ?int
    {
        $patterns = [
            '/prix\s+de\s+cession\s*:?\s*([\d\s.]+)\s*[€E]/iu',
            '/moyennant\s+(?:le\s+prix\s+de\s+)?([\d\s.]+)\s*[€E]/iu',
            '/prix\s+de\s+([\d\s.]+)\s*[€E]/iu',
            '/pour\s+le\s+prix\s+de\s+([\d\s.]+)\s*[€E]/iu',
            '/valeur\s+de\s+([\d\s.]+)\s*[€E]/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                // Nettoyer : supprimer espaces ET points (séparateurs de milliers FR)
                $raw = preg_replace('/[\s.]/', '', $m[1]);
                $val = (int) $raw;
                if ($val > 0 && $val < 100_000_000) {
                    return $val;
                }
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
            'départ à la retraite' => 'retraite',
            'retraite'             => 'retraite',
            'nouveau projet'       => 'nouveau projet',
            'mutation'             => 'mutation',
            'raisons famili'       => 'raisons familiales',
            'raisons de san'       => 'raisons de santé',
            'succession'           => 'succession',
            'développement'        => 'développement',
            'restructur'           => 'restructuration',
            'dissolution'          => 'dissolution',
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
     * Extrait l'activité du fonds de commerce depuis la description de l'acte.
     *
     * Patterns observés :
     *  – "portant sur un fonds de commerce de [ACTIVITE]"
     *  – "fonds de commerce exploité sous l'enseigne [...] ayant pour activité [ACTIVITE]"
     *  – "dont l'activité est [ACTIVITE]"
     *
     * Note : lelegaliste.fr injecte du texte de sidebar ("malgré pertes Changement de nom...")
     * dans le texte brut — on évite de le retourner en filtrant les valeurs parasites connues.
     */
    private function extractActivite(string $text): ?string
    {
        $patterns = [
            '/portant\s+sur\s+un\s+fonds\s+de\s+commerce\s+(?:de\s+)?([^,.\n]{5,100})/iu',
            "/ayant\s+pour\s+activit[eé]\s*:?\s*([^,.\n]{5,100})/iu",
            "/dont\s+l'activit[eé]\s+(?:principale\s+)?est\s*:?\s*([^,.\n]{5,100})/iu",
            '/[Aa]ctivit[eé]\s*:\s*([^,.\n]{5,80})/iu',
        ];

        // Mots-clés caractéristiques du texte de navigation à rejeter
        $parasites = ['Trustpilot', 'Paiements sécurisés', 'nom patronymique', 'Rectificatif'];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $m)) {
                $activite = trim($m[1]);
                $isParasite = false;
                foreach ($parasites as $p) {
                    if (str_contains($activite, $p)) {
                        $isParasite = true;
                        break;
                    }
                }
                if (! $isParasite && mb_strlen($activite) >= 5 && mb_strlen($activite) <= 120) {
                    return $activite;
                }
            }
        }

        return null;
    }

    /**
     * Extrait le nom du cédant depuis le texte de l'annonce.
     *
     * Deux sources :
     * 1. Le texte de l'acte : "{NOM CEDANT} {FORME} au capital X€, {ADRESSE}, {SIREN} au RCS de {VILLE}"
     *    → on cherche le segment précédant "au RCS de" ou "SIREN" dans le texte
     * 2. La liste page : titre = "CÉDANT / ACQUÉREUR" — on prend la partie avant le "/"
     *    → géré dans processRow() via $row['titre']
     */
    private function extractCedantNom(string $text): ?string
    {
        // Cherche "{NOM} {FORME JURIDIQUE} au capital" — avant le premier RCS du cédant
        // Formes juridiques courantes
        $formes = 'SAS|SARL|SASU|SA\b|SNC|EURL|EI|EIRL|GIE|SCI|SCM|SELARL|SELAS|SCP|EARL';
        if (preg_match("/([A-Z][A-Za-zÀ-ÿ0-9\s\-&']{1,60}?)\s+(?:{$formes})\s+au\s+capital/u", $text, $m)) {
            $nom = trim($m[1]);
            if (mb_strlen($nom) >= 2) {
                return $nom;
            }
        }

        // EI/personne physique : "M. Jean DUPONT" ou "Mme Marie MARTIN"
        if (preg_match('/\b(?:M\.|Mme\.?|M\s+|Mme\s+)([A-ZÀ-Ü][a-zà-ü]+\s+[A-ZÀ-Ü][A-ZÀ-Ü\s\-]{1,30})/u', $text, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    /**
     * Extrait la commune depuis le code postal dans l'adresse du cédant.
     * Pattern : "74110 MORZINE" → commune = "Morzine"
     */
    private function extractCommune(string $text): ?string
    {
        if (preg_match('/\b\d{5}\s+([A-ZÀÂÇÉÈÊËÎÏÔÙÛÜ][A-ZÀÂÇÉÈÊËÎÏÔÙÛÜ\s\-]{1,40})\b/u', $text, $m)) {
            return ucwords(mb_strtolower(trim($m[1])));
        }

        return null;
    }

    /**
     * Extrait le département depuis le code postal dans l'adresse du cédant.
     * Gère les DOM-TOM (971, 972, 973, 974, 976).
     */
    private function extractDepartement(string $text): ?string
    {
        if (preg_match('/\b(\d{5})\s+[A-Z]/u', $text, $m)) {
            $cp = $m[1];
            return (str_starts_with($cp, '97') || str_starts_with($cp, '98'))
                ? substr($cp, 0, 3)
                : substr($cp, 0, 2);
        }

        return null;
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
