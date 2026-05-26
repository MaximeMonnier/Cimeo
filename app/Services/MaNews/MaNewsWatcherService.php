<?php

namespace App\Services\MaNews;

use App\Repository\MaNewsRepository;
use App\Services\SirenResolverService;
use Illuminate\Support\Facades\Log;

/**
 * Service d'agrégation RSS presse économique M&A.
 *
 * Flux d'exécution :
 * 1. Fetch + parse les flux RSS des sources configurées
 * 2. Upsert les nouveaux articles dans `ma_news`
 * 3. (si !skipClaude) Extraction d'entités via MaNewsExtractor (Haiku 4.5)
 * 4. Pour les articles pertinents avec une cible nommée : tentative de résolution SIREN
 *
 * Coût estimé : ~0.05€/jour pour 100 articles/jour (Haiku 4.5).
 */
class MaNewsWatcherService
{
    /**
     * Flux RSS des sources presse économique française.
     * Clé = identifiant source (persisté dans ma_news.source).
     *
     * Sources retirées (testées, inutilisables en Docker/WSL) :
     * - bfmbusiness  : renvoie la page HTML complète du site (~892 ko), pas de flux RSS
     * - usinenouvelle: bloqué par Cloudflare anti-bot (challenge JS, 779 chars)
     * - lesechos     : bloque les user-agents non-browser (redirect/block page)
     * - challenges   : flux RSS général (politique, géopolitique…) → 0% M&A, retiré
     * - fusions_acquisitions : articles analytiques/théoriques (interviews, numéros de revue) → 0% M&A pertinent
     *
     * Google News RSS — agrège Les Échos, Le Figaro, l'Informé, etc. via un seul flux public.
     * Format : <link> = URL redirect Google (stable, utilisable comme external_id).
     *           <title> = "Titre article - Nom du journal"
     *           <source> = Nom du journal (attribut texte SimpleXML)
     *           <description> = HTML (inutile après strip_tags — ignoré)
     *
     * google_news_pme  : même infra Google News, requête PME/ETI/reprise (segment cessions PE)
     * maddyness        : WordPress RSS standard (RSS 2.0) — levées de fonds, acquisitions scale-ups
     */
    private const SOURCES = [
        'latribune'       => 'https://www.latribune.fr/rss/rubriques/entreprises.html',
        'google_news_ma'  => 'https://news.google.com/rss/search?q=acquisition+fusion+cession+rachat+entreprise+france&hl=fr&gl=FR&ceid=FR:fr',
        'google_news_opa' => 'https://news.google.com/rss/search?q=OPA+offre+publique+achat+bourse+france&hl=fr&gl=FR&ceid=FR:fr',
        'google_news_pme' => 'https://news.google.com/rss/search?q=reprise+cession+acquisition+PME+ETI+france&hl=fr&gl=FR&ceid=FR:fr',
        'maddyness'       => 'https://www.maddyness.com/feed/',
    ];

    public function __construct(
        private readonly MaNewsRepository  $repository,
        private readonly MaNewsExtractor   $extractor,
        private readonly SirenResolverService $sirenResolver,
    ) {}

    /**
     * Lance la veille RSS + extraction Claude pour une ou toutes les sources.
     *
     * @param  string  $source   'all' ou l'un des identifiants de SOURCES
     * @param  bool    $dryRun   Affiche les articles sans écrire en BDD
     * @param  bool    $skipClaude  Fetch + persist sans appeler Claude
     * @param  int|null  $limit  Nombre max d'articles à traiter par source
     * @return array{inserted: int, updated: int, claude_processed: int, siren_resolved: int, errors: int}
     */
    public function watch(
        string $source      = 'all',
        bool   $dryRun      = false,
        bool   $skipClaude  = false,
        ?int   $limit       = null,
    ): array {
        $sources = $source === 'all'
            ? self::SOURCES
            : (isset(self::SOURCES[$source]) ? [$source => self::SOURCES[$source]] : []);

        if (empty($sources)) {
            Log::warning("[MaNewsWatcherService] Source inconnue : {$source}");
            return ['inserted' => 0, 'updated' => 0, 'claude_processed' => 0, 'siren_resolved' => 0, 'errors' => 0];
        }

        $totals = ['inserted' => 0, 'updated' => 0, 'claude_processed' => 0, 'siren_resolved' => 0, 'errors' => 0];

        foreach ($sources as $sourceKey => $url) {
            $stats = $this->processSource($sourceKey, $url, $dryRun, $limit);
            foreach ($totals as $key => $_) {
                $totals[$key] += $stats[$key];
            }
        }

        // Extraction Claude sur tous les articles non traités
        if (! $dryRun && ! $skipClaude) {
            $claudeStats = $this->runClaudeExtraction();
            $totals['claude_processed'] += $claudeStats['processed'];
            $totals['siren_resolved']   += $claudeStats['resolved'];
            $totals['errors']           += $claudeStats['errors'];
        }

        return $totals;
    }

    /**
     * Retourne les identifiants de sources disponibles.
     *
     * @return string[]
     */
    public function availableSources(): array
    {
        return array_keys(self::SOURCES);
    }

    // =========================================================================
    // Private
    // =========================================================================

    /**
     * Traite une source RSS : fetch, parse, upsert.
     *
     * @return array{inserted: int, updated: int, claude_processed: int, siren_resolved: int, errors: int}
     */
    private function processSource(string $sourceKey, string $url, bool $dryRun, ?int $limit): array
    {
        $stats = ['inserted' => 0, 'updated' => 0, 'claude_processed' => 0, 'siren_resolved' => 0, 'errors' => 0];

        try {
            $items = $this->fetchRss($url);
        } catch (\Exception $e) {
            Log::error("[MaNewsWatcherService] Erreur fetch RSS {$sourceKey}", [
                'url'     => $url,
                'message' => $e->getMessage(),
            ]);
            $stats['errors']++;
            return $stats;
        }

        if ($limit !== null) {
            $items = array_slice($items, 0, $limit);
        }

        foreach ($items as $item) {
            try {
                if ($dryRun) {
                    Log::info("[MaNewsWatcherService][DRY-RUN] {$sourceKey} : {$item['titre']}");
                    $stats['inserted']++;
                    continue;
                }

                $inserted = $this->repository->upsert(array_merge($item, ['source' => $sourceKey]));
                $inserted ? $stats['inserted']++ : $stats['updated']++;

            } catch (\Exception $e) {
                Log::warning("[MaNewsWatcherService] Erreur upsert article {$sourceKey}", [
                    'titre'   => $item['titre'] ?? '?',
                    'message' => $e->getMessage(),
                ]);
                $stats['errors']++;
            }
        }

        return $stats;
    }

    /**
     * Fetch un flux RSS via curl (plus fiable que file_get_contents dans Docker/WSL).
     * Suit le pattern de GreffeScraperService pour la compatibilité SSL.
     */
    private function httpGet(string $url): string
    {
        $disableSslVerification = app()->environment('local')
            && (bool) config('services.ma_news.disable_ssl_verify', false);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; M&A-Platform/1.0; veille M&A)',
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
            CURLOPT_SSL_VERIFYPEER => ! $disableSslVerification,
            CURLOPT_SSL_VERIFYHOST => $disableSslVerification ? 0 : 2,
            CURLOPT_ENCODING       => 'gzip,deflate',
        ]);

        $body  = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        curl_close($ch);

        if ($body === false || $errno !== CURLE_OK) {
            throw new \RuntimeException("Curl error {$errno} pour {$url} : {$error}");
        }

        return (string) $body;
    }

    /**
     * Fetch et parse un flux RSS via curl + SimpleXML.
     *
     * @return array<array{external_id: string, url: string, titre: string, resume: string|null, date_publication: string}>
     */
    private function fetchRss(string $url): array
    {
        $xml = $this->httpGet($url);

        if (empty(trim($xml))) {
            throw new \RuntimeException("Réponse vide pour : {$url}");
        }

        // Supprimer les entités HTML invalides qui font planter SimpleXML
        $xml = preg_replace('/&(?![a-zA-Z0-9#]{1,10};)/', '&amp;', $xml) ?? $xml;

        libxml_use_internal_errors(true);
        $feed = simplexml_load_string($xml);
        libxml_clear_errors();

        if (! $feed instanceof \SimpleXMLElement) {
            throw new \RuntimeException("XML invalide pour : {$url}");
        }

        $items = [];

        // RSS 2.0 : <channel><item>...</item></channel>
        // Atom : <feed><entry>...</entry></feed>
        $entries = $feed->channel->item ?? $feed->entry ?? [];

        foreach ($entries as $entry) {
            $link  = (string) ($entry->link ?? $entry->id ?? '');
            $titre = (string) ($entry->title ?? '');

            if (empty($link) || empty($titre)) {
                continue;
            }

            // Nettoyage CDATA et espaces
            $titre  = trim(strip_tags($titre));
            $resume = trim(strip_tags((string) ($entry->description ?? $entry->summary ?? '')));

            // Google News : la description contient du HTML inutile après strip_tags.
            // Utiliser le tag <source> (nom du journal) comme résumé alternatif.
            if ($resume === '' || strlen($resume) < 20) {
                $sourceTag = trim((string) ($entry->source ?? ''));
                if ($sourceTag !== '') {
                    $resume = "Source : {$sourceTag}";
                }
            }

            // Date publication
            $pubDate = (string) ($entry->pubDate ?? $entry->published ?? $entry->updated ?? '');
            try {
                $datePublished = $pubDate
                    ? (new \DateTime($pubDate))->format('Y-m-d')
                    : now()->format('Y-m-d');
            } catch (\Exception) {
                $datePublished = now()->format('Y-m-d');
            }

            $items[] = [
                'external_id'      => md5($link),
                'url'              => $link,
                'titre'            => mb_substr($titre, 0, 500),
                'resume'           => $resume !== '' ? mb_substr($resume, 0, 2000) : null,
                'date_publication' => $datePublished,
            ];
        }

        return $items;
    }

    /**
     * Lance l'extraction Claude sur les articles non traités et tente la résolution SIREN.
     *
     * @return array{processed: int, resolved: int, errors: int}
     */
    private function runClaudeExtraction(): array
    {
        $stats     = ['processed' => 0, 'resolved' => 0, 'errors' => 0];
        $unprocessed = $this->repository->getUnprocessed(200);

        if ($unprocessed->isEmpty()) {
            return $stats;
        }

        // Préparer le payload pour Claude (titre + résumé tronqué)
        $articles = $unprocessed->map(fn ($row) => [
            'titre'  => $row->titre,
            'resume' => mb_substr((string) ($row->resume ?? ''), 0, 300),
        ])->toArray();

        try {
            $extracted = $this->extractor->extractBatch($articles);
        } catch (\Exception $e) {
            Log::error('[MaNewsWatcherService] Extraction Claude échouée', ['message' => $e->getMessage()]);
            $stats['errors']++;
            return $stats;
        }

        // Persister les résultats + tenter résolution SIREN
        foreach ($unprocessed as $index => $row) {
            $data = $extracted[$index] ?? null;
            if ($data === null) {
                continue;
            }

            try {
                $this->repository->markProcessed($row->id, $data);
                $stats['processed']++;

                // Tenter la résolution SIREN si l'article est pertinent et a une cible nommée
                if ($data['is_relevant'] && ! empty($data['cible'])) {
                    $resolved = $this->sirenResolver->resolve(
                        nom:        $data['cible'],
                        commune:    $data['ville'] ?? null,
                        departement: null,
                    );

                    if ($resolved && ($resolved['confidence'] ?? 0) >= 70) {
                        $this->repository->updateSiren(
                            $row->id,
                            $resolved['siren'],
                            $resolved['confidence'],
                        );
                        $stats['resolved']++;
                    }

                    // Rate limit Annuaire Entreprises : 300ms
                    usleep(300_000);
                }

            } catch (\Exception $e) {
                Log::warning('[MaNewsWatcherService] Erreur markProcessed', [
                    'id'      => $row->id,
                    'message' => $e->getMessage(),
                ]);
                $stats['errors']++;
            }
        }

        return $stats;
    }
}
