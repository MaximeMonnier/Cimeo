# ma_news

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevés A et B du 2026-10-25 (mesures de dev de 10:39 à 13:55 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:23 à 18:57 UTC, heure donnée avec les
extraits qui en dépendent. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; chaque requête commence par
`SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`
(et `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`) et sa
sortie passe par `2>&1 | grep -v Warning` : préfixe et suffixe omis ; une requête s'écrit
`echo "…" | $DB`. Mesure regroupée AN0 à AN99 de la fusion (SQL dans le fichier de travail, hors
dépôt) : passée sur dev le 2026-10-25 de 15:55:14 à 15:55:20 UTC, sortie de dev citée par son
identifiant. `$L` = `storage/logs/laravel.log` (journal de dev, première ligne le 2026-08-24).
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, 2026-10-20 08:16 UTC ;
colonnes = nombre de valeurs non nulles, d'où un compte égal au total pour les booléens
`NOT NULL`) ; `$X` = `database/audit/complement-divers-prod.txt` (cache, prise le 2026-10-25 vers
10:32 à 10:36 UTC, commit `0f4e8a4`) ; `$N` = `database/audit/preuves/enrichment_logs.md` (mesure
EN7 de prod du 2026-10-24, l. 903 à 912). Heures en UTC, sauf « Paris » ; l'application tourne en
UTC (`config/app.php`). Un chiffre de dev est marqué « dev ». La dev est la copie de la prod
restaurée le 2026-08-17 vers 15:00 UTC (`bodacc_scan_jobs.md`, Q7) : un article créé avant
`2026-08-17 15:00:00` est dit « copie » (supposé identique à la ligne de prod de ce jour, pour les
champs écrits une fois : création, extraction, SIREN) ; après, la dev écrit elle-même. Aucun
titre, résumé, nom ni URL ne sort ici. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- 24 colonnes, en dev comme en prod : `source` varchar(50), `external_id` varchar(255) (md5 de
  l'URL), `url` text, `titre` varchar(500), `date_publication` date, tous obligatoires ; `resume`
  text ; champs extraits par Claude `type_operation` varchar(50), `montant_euros` bigint unsigned,
  `acheteur` et `cible` varchar(200), `ville` et `secteur` varchar(100), `is_pme` tinyint(1),
  `pays_acheteur` varchar(50), nullables ; `is_relevant` et `claude_processed` `NOT NULL DEFAULT 0` ;
  `entreprises_raw` text ; `siren` char(9), `siren_confidence`, `siren_resolved_at` ; `fetched_at`
  `NOT NULL DEFAULT CURRENT_TIMESTAMP` ; horodatages. Index unique `(source, external_id)`, index
  `date_publication`, `(is_relevant, date_publication)`, `siren`, `source` ; aucune clé étrangère
  (`siren` n'est relié à aucune table). Compteur à 16104 (dev).
  `echo "SELECT table_name, COUNT(*) colonnes, GROUP_CONCAT(column_name ORDER BY ordinal_position SEPARATOR ',') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('listings', 'ma_news', 'csv_imports') GROUP BY table_name;" | $DB` (15:24) ;
  `awk -F'\t' 'NR==23 { s = $2; sub(/.*"colonnes":\{/, "", s); sub(/\}.*/, "", s); n = split(s, a, ","); print $1, n }' $R` ;
  `echo "SHOW CREATE TABLE ma_news\G" | $DB` (relevé A) ; mesures AN3a et AN4b sur dev (15:55)
  ```
  ma_news	24	id,source,external_id,url,titre,resume,date_publication,type_operation,montant_euros,acheteur,cible,ville,secteur,is_pme,pays_acheteur,is_relevant,entreprises_raw,siren,siren_confidence,siren_resolved_at,claude_processed,fetched_at,created_at,updated_at
  ma_news 24
  `is_pme` tinyint(1) DEFAULT NULL, `is_relevant` tinyint(1) NOT NULL DEFAULT '0', `claude_processed` tinyint(1) NOT NULL DEFAULT '0',
  `fetched_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP, … ) ENGINE=InnoDB AUTO_INCREMENT=16104
  AN3a : une seule clé étrangère dans la base sur ces trois tables, celle de rcs_changes_2025 vers csv_imports
  AN4b	ma_news	ma_news_date_publication_index	0	date_publication · ma_news_is_relevant_date_publication_index	0	is_relevant,date_publication
  AN4b	ma_news	ma_news_siren_index	0	siren · ma_news_source_index	0	source · PRIMARY	1	id · uq_ma_news_source_ext	1	source,external_id
  ```
- Deux migrations, d'un commit chacun, du 2026-05-25 : création (`92c3f10`) et ajout de
  `secteur`, `is_pme`, `pays_acheteur` (`dfb439e`) ; lot 26 en dev. Table de dev recréée par la
  restauration le 2026-08-17 à 15:08:00.
  `git log --format='%h %ad %s' --date=short --name-only -- database/migrations/2026_05_26_000001_create_ma_news_table.php database/migrations/2026_05_26_000002_add_enrichment_fields_to_ma_news.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration REGEXP 'csv_imports|rcs_changes|listings|ma_news' ORDER BY id;" | $DB` ; mesure AN1b sur dev
  ```
  dfb439e 2026-05-25 features: complementaire — 2026_05_26_000002_add_enrichment_fields_to_ma_news.php
  92c3f10 2026-05-25 fix: Google News RSS + HasJsonBody + strip markdown — Presse M&A opérationnel — 2026_05_26_000001_create_ma_news_table.php
  2026_05_26_000001_create_ma_news_table	26 · 2026_05_26_000002_add_enrichment_fields_to_ma_news	26
  AN1b	ma_news	2026-08-17 15:08:00	16104	1245	1.84	6
  ```
- Prod : les mêmes 24 colonnes (ci-dessus) ; compteur, plus grand id, index et date de création
  non mesurés (AN1a, AN1b, AN4a, AN4b).

## Q2 — Modèle

- `App\Models\MaNews` (`$table = 'ma_news'`) n'est utilisé nulle part : toutes les écritures et
  lectures passent par `DB::table` (`MaNewsRepository`, `VendeurRepository`, `AdminStatusService`).
  Ses écarts avec le schéma sont donc sans effet : `$fillable` de 18 colonnes sans `secteur`,
  `is_pme` ni `pays_acheteur` (ajoutées par la seconde migration), `$casts` sans `is_pme` ; il
  déclare `entreprises_raw`, qu'aucun code n'a jamais écrit.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/MaNews.php` ;
  `git grep -n -E 'MaNews::|new MaNews\(|Models\\MaNews|use App\\Models\\MaNews' -- app routes tests database resources config bootstrap` (vide) ;
  `git grep -n -e 'entreprises_raw' -- app routes resources/js database tests config ':!database/audit'` ;
  `git log --format='%h %ad %s' --date=short -S'entreprises_raw' -- app`
  ```
  protected $fillable = [ 'source', 'external_id', 'url', 'titre', 'resume', 'date_publication', 'type_operation', 'montant_euros',
      'acheteur', 'cible', 'ville', 'is_relevant', 'entreprises_raw', 'siren', 'siren_confidence', 'siren_resolved_at', 'claude_processed', 'fetched_at', ];
  protected $casts = [ 'date_publication' => 'date', 'is_relevant' => 'boolean', 'claude_processed' => 'boolean', 'montant_euros' => 'integer',
      'siren_confidence' => 'integer', 'siren_resolved_at' => 'datetime', 'fetched_at' => 'datetime', ];
  app/Models/MaNews.php:24:        'entreprises_raw',
  database/migrations/2026_05_26_000001_create_ma_news_table.php:29:            $table->text('entreprises_raw')->nullable();        // JSON — noms bruts extraits par Claude
  92c3f10 2026-05-25 fix: Google News RSS + HasJsonBody + strip markdown — Presse M&A opérationnel
  ```

## Q3 — Écrivains

Inventaire des lectures et écritures de la table dans `app` (écritures : `MaNewsRepository.php:25,
37, 71, 84, 206`) ; aucune suppression nulle part, aucun seeder.
`git grep -n -E "maNewsRepository->|getMaNewsMentions\(|FROM ma_news|DB::table\('ma_news'\)" -- app | cut -c1-160` ;
`git grep -n -E "ma_news|MaNews|listings" -- app routes database/seeders | grep -i -E "delete\(|truncate|forceDelete|destroy|DELETE FROM"` (vide)
```
app/Http/Controllers/ModuleVendeur/VendeurController.php:108, 220, 221, 227 (lectures)
app/Repository/MaNewsRepository.php:25:        $inserted = DB::table('ma_news')->insertOrIgnore(array_merge($data, [
app/Repository/MaNewsRepository.php:37, 57, 71, 84, 105, 111, 190, 206, 225, 242 (37, 71, 84, 206 : update)
app/Repository/VendeurRepository.php:66, 512, 621, 668, 806, 808 (lectures)
app/Services/AdminStatusService.php:159, 160, 161 (comptes)
```

- W1 — `MaNewsRepository::upsert()`, appelé pour chaque article de chaque flux par
  `MaNewsWatcherService::processSource()` (`ma:watch-rss`, chaque jour à 06:30 Paris,
  `withoutOverlapping()`) : `insertOrIgnore` de `source`, `external_id` = md5 du lien, `url`,
  `titre` (500 caractères au plus), `resume` (2000), `date_publication` (date du flux, ou du jour
  si elle manque ou ne se lit pas), `is_relevant = 0`, `claude_processed = 0`, `fetched_at`,
  `created_at`, `updated_at` ; si l'article existe déjà, `UPDATE` de `url`, `titre`, `resume`,
  `date_publication`, `fetched_at`, `updated_at`. Cinq flux, tous leurs articles, sans filtre de
  date : La Tribune, trois recherches Google News, Maddyness.
  `sed -n '18,90p' app/Repository/MaNewsRepository.php | grep -v -E '^\s*(\*|/\*\*|\*/|//)'` ;
  `sed -n '36,48p;212,262p' app/Services/MaNews/MaNewsWatcherService.php` ; `sed -n '436,446p' bootstrap/app.php`
  ```
  $inserted = DB::table('ma_news')->insertOrIgnore(array_merge($data, [ 'is_relevant' => false, 'claude_processed'=> false, 'fetched_at' => $now, …
  if ($inserted === 1) { return true; }
  DB::table('ma_news') ->where('source', …) ->where('external_id', …) ->update([ 'url' …, 'titre' …, 'resume' …, 'date_publication' …, 'fetched_at' => $now, 'updated_at' => $now, ]);
  'latribune' … 'google_news_ma' => 'https://news.google.com/rss/search?q=acquisition+fusion+cession+rachat+entreprise+france… 'google_news_opa' … 'google_news_pme' … 'maddyness' …
  ? (new \DateTime($pubDate))->format('Y-m-d') : now()->format('Y-m-d');   } catch (\Exception) { $datePublished = now()->format('Y-m-d'); }
  'external_id' => md5($link), 'url' => $link, 'titre' => mb_substr($titre, 0, 500), 'resume' => $resume !== '' ? mb_substr($resume, 0, 2000) : null,
  $schedule->command('ma:watch-rss') ->dailyAt('06:30') ->timezone('Europe/Paris') ->withoutOverlapping() ->runInBackground()
  ```
- W2 — `markProcessed()` (`runClaudeExtraction()`, même cron) : pour les 200 premiers articles
  non traités (`claude_processed = 0`, tri `date_publication` décroissant), envoyés à Claude Haiku
  4.5 par lots de 10 (`max_tokens` 1300, délai 60 s), écrit `is_relevant`, `type_operation`,
  `montant_euros`, `acheteur`, `cible`, `ville`, `secteur`, `is_pme`, `pays_acheteur`,
  `claude_processed = 1`, `updated_at`.
  `sed -n '262,330p' app/Services/MaNews/MaNewsWatcherService.php` ;
  `grep -n -E "BATCH_SIZE =|'model'|'max_tokens'|'timeout'" app/Services/MaNews/MaNewsExtractor.php app/Http/Integrations/Claude/Requests/ExtractMaEntitiesRequest.php app/Http/Integrations/Claude/ClaudeConnector.php`
  ```
  $unprocessed = $this->repository->getUnprocessed(200);
  $data = $extracted[$index] ?? null; if ($data === null) { continue; }   $this->repository->markProcessed($row->id, $data);
  ExtractMaEntitiesRequest.php:39: 'model' => 'claude-haiku-4-5-20251001',   :40: 'max_tokens' => 1300,
  ClaudeConnector.php:38: 'timeout' => 60,   MaNewsExtractor.php:20: private const BATCH_SIZE = 10;
  ```
- Lot en échec : il reçoit des résultats neutres (`is_relevant` faux, les huit autres champs
  nuls), que W2 écrit avec `claude_processed = 1`, comme un lot réussi. Cinq cas : réponse non 2xx
  (l. 43-51), JSON illisible (l. 76-83, dont une réponse coupée à 1300 jetons : `stop_reason`
  n'est lu nulle part), moins d'éléments que d'articles (l. 86-95), élément qui n'est pas un
  tableau (l. 117-120), exception, dont le délai de 60 s (l. 97-103). Seuls trois laissent une
  ligne de journal (`Réponse Claude non-OK`, `JSON invalide`, `Erreur lors du batch`) ; le manque
  d'éléments et l'élément non tableau sont muets. La ligne « Batch traité » est écrite avant le
  contrôle du JSON (l. 69-74) : elle ne prouve pas un lot réussi. L'article n'est jamais repris :
  W2 ne relit que `claude_processed = 0`, et W4 que les articles pertinents sans secteur. Piste de
  la ligne 5 d'`AMELIORATIONS.md`, confirmée.
  `grep -n -E "neutralResults\(|array_slice|function normalizeItem|is_pme|successful\(\)|Log::(warning|error)" app/Services/MaNews/MaNewsExtractor.php` ;
  `sed -n '52,84p' app/Services/MaNews/MaNewsExtractor.php` ; `git grep -n -i -E 'stop_reason|max_tokens' -- app/Services/MaNews app/Http/Integrations/Claude` ;
  `sed -n 5p AMELIORATIONS.md | cut -c1-140`
  ```
  43: if (! $response->successful()) {   44: Log::warning('[MaNewsExtractor] Réponse Claude non-OK', [   50: … $this->neutralResults(count($chunk)));
  77: Log::warning('[MaNewsExtractor] JSON invalide reçu de Claude', [   81: … $this->neutralResults(count($chunk)));
  86: $boundedParsed = array_slice($parsed, 0, count($chunk));   94: $results = array_merge($results, $this->neutralResults($diff));
  98: Log::error('[MaNewsExtractor] Erreur lors du batch', [   102: … $this->neutralResults(count($chunk)));
  117: private function normalizeItem(mixed $item): array   120: return $this->neutralResults(1)[0];
  132: 'is_pme' => isset($item['is_pme']) ? (bool) $item['is_pme'] : null,   157: private function neutralResults(int $count): array   167: 'is_pme' => null,
  $parsed = json_decode($text, true);   Log::info('[MaNewsExtractor] Batch traité', [ … ]);   if (! is_array($parsed)) {
  app/Http/Integrations/Claude/Requests/ExtractMaEntitiesRequest.php:40:            'max_tokens' => 1300,   (aucun stop_reason)
  - Presse M&A : un lot Claude en échec reçoit des résultats neutres puis passe par `markProcessed`, l'article n'est jamais retraité — …
  ```
- Décalage possible : les résultats sont rangés par position, sans identifiant d'article ; si
  Claude saute ou fusionne un article au milieu d'un lot, les suivants reçoivent les champs, donc
  la cible et le SIREN, de leur voisin, et le dernier un résultat neutre (supposé : non mesurable
  en base, la réponse ne garde aucune trace de l'article d'origine).
  `sed -n '86,89p' app/Services/MaNews/MaNewsExtractor.php` (relevé A)
  ```
  $boundedParsed = array_slice($parsed, 0, count($chunk));
  foreach ($boundedParsed as $item) {
      $results[] = $this->normalizeItem($item);
  ```
- W3 — `updateSiren()` (même boucle) : `siren`, `siren_confidence`, `siren_resolved_at`, une seule
  fois, au traitement, si l'article est pertinent et a une cible, et que
  `SirenResolverService::resolve(cible, ville, null)` (Annuaire Entreprises,
  `recherche-entreprises.api.gouv.fr`, sans département) rend une confiance d'au moins 70. Aucun
  autre appelant d'`updateSiren()` : jamais de reprise. `resolve()` rend `null` sans journal sur une
  réponse non OK (l. 49-51) et sous 70 (l. 61-63) ; seules les exceptions sont journalisées
  (l. 68). Barème : ressemblance du nom 60 points, commune égale 30 ou contenue 20, entreprise
  active 10 ; sans commune concordante, la confiance plafonne à 70, qui exige un nom identique.
  `grep -n -E "ACCEPTANCE_THRESHOLD|successful\(\)|return null|Log::|score \+=|0\.60|function (resolve|computeScore|score)|SIREN conservé|< 70|>= 70" app/Services/SirenResolverService.php` ;
  `sed -n '170,200p' app/Services/SirenResolverService.php`
  ```
  19: private const ACCEPTANCE_THRESHOLD = 70;   33: public function resolve(string $nom, ?string $commune, ?string $departement = null): ?array
  49: if (! $response->successful()) {   50: return null;   61: if ($best === null || $best['confidence'] < self::ACCEPTANCE_THRESHOLD) {   62: return null;
  68: Log::warning('SirenResolverService: échec résolution', [
  $score += (int) round($pct * 0.60);   if ($normCommune === $normVille) { $score += 30; } elseif (str_contains(…)) { $score += 20; }   if ($etat === 'A') { $score += 10; }
  ```
- W4 — `updateEnrichmentOnly()`, depuis `ma:reprocess-enrichment` (à la main, aucun cron) :
  `secteur`, `is_pme`, `pays_acheteur` des 100 articles traités, pertinents et sans `secteur`, les
  plus récents d'abord. Les trois colonnes sont écrites sans condition : un lot en échec (résultat
  neutre) remet `is_pme` et `pays_acheteur` à nul sur ces articles. Un article non pertinent
  n'est jamais repris par lui.
  `grep -c 'reprocess-enrichment' bootstrap/app.php` ; `grep -n -B2 -A12 'function getProcessedWithoutEnrichment' app/Repository/MaNewsRepository.php | grep -E "where|orderBy|limit"` ;
  `grep -n -A16 'function updateEnrichmentOnly' app/Repository/MaNewsRepository.php | grep -E "'(secteur|is_pme|pays_acheteur)'"` ;
  `sed -n '60,95p' app/Console/Commands/ReprocessMaEnrichmentCommand.php | grep -E "updateEnrichmentOnly|is_pme|pays_acheteur"`
  ```
  0
  ->where('claude_processed', true) ->where('is_relevant', true) ->whereNull('secteur') ->orderBy('date_publication', 'desc') ->limit($limit)
  209- 'secteur' => $secteur,   210- 'is_pme' => $is_pme,   211- 'pays_acheteur' => $pays_acheteur,
  $repository->updateEnrichmentOnly(
      isset($r['is_pme']) ? (bool) $r['is_pme'] : null,
      $r['pays_acheteur'] ?? null,
  ```
- Clé de l'API d'Anthropic : déclarée sur `app` et dans l'ancre `&worker-env` (scheduler) de
  `docker-compose.prod.yml` depuis `d1aa6a9` (2026-05-26 à 21:43:26 UTC) ; sans clé, `ma:watch-rss`
  passe seul en `--skip-claude` (articles insérés, non traités), sans échec. Qu'elle soit
  renseignée en prod est un fait hors base (règle 9) ; les `is_pme` posés sur 511 des 517 articles
  entrés en prod du 2026-08-17 au 2026-10-20 (Q7) montrent que l'extraction tournait (déduit).
  `grep -n -E 'ANTHROPIC|SCHEDULE_ENABLE_ANNUAIRE|worker-env' docker-compose.prod.yml` ;
  `git log --format='%h %ad %s' --date=short -S'ANTHROPIC_API_KEY' -- docker-compose.prod.yml` ; `git log -1 --format='%h %ad' --date=iso d1aa6a9` ;
  `grep -n -E "errors'\]\+\+|return \\\$stats\['errors'\]|Command::FAILURE|skip-claude|services.anthropic.key" app/Services/MaNews/MaNewsWatcherService.php app/Console/Commands/WatchMaRssCommand.php`
  ```
  46:      ANTHROPIC_API_KEY: ${ANTHROPIC_API_KEY:-}   67:    environment: &worker-env   88:      ANTHROPIC_API_KEY: ${ANTHROPIC_API_KEY:-}
  d1aa6a9 2026-05-26 feature: maj fichier claude
  d1aa6a9 2026-05-26 23:43:26 +0200
  WatchMaRssCommand.php:42:        if (! $skipClaude && ! $dryRun && ! config('services.anthropic.key')) {
  WatchMaRssCommand.php:43:            $this->warn('⚠️  ANTHROPIC_API_KEY non configurée — utilisation de --skip-claude automatique.');
  ```
- Code de sortie de `ma:watch-rss` : `FAILURE` seulement si `errors > 0`, compteur que les lots en
  échec n'incrémentent pas (l'extracteur rattrape tout, lot par lot) ; il ne monte que sur un flux
  illisible (l. 123), un `upsert` (l. 147), une exception de l'extraction (l. 285) ou de
  `markProcessed` (l. 326). Un passage dont chaque lot échoue est inscrit `success` dans
  `cron_runs`.
  (même `grep` que ci-dessus)
  ```
  MaNewsWatcherService.php:123, 147, 285, 326:            $stats['errors']++;
  WatchMaRssCommand.php:70:        return $stats['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
  ```
- Aucun test n'écrit la table : le seul test, de l'extracteur, double le connecteur.
  `git grep -l -i -E "csv_import|CsvImport|ma_news|MaNews|vendeur_potentiels_new" -- tests` ;
  `grep -n -E 'function test|Mockery::mock' tests/Unit/Services/MaNewsExtractorTest.php`
  ```
  tests/Unit/Services/MaNewsExtractorTest.php
  22:        $this->connector = Mockery::mock(ClaudeConnector::class);
  32: test_extractBatch_parse_le_json_avec_balises_markdown_et_normalise_les_champs_optionnels · 65: test_extractBatch_borne_les_resultats_a_la_taille_du_chunk
  ```

## Q4 — Lecteurs

- R1 — Page Presse M&A, `GET /module-vendeur/presse-ma` (`VendeurController::presseMA`) : prop
  `ma_news` (`getPaginated()` : articles pertinents seulement, sauf recherche saisie, où tout
  article sort, neutralisé compris ; filtres source, type, secteur, PME ; tri `date_publication`
  puis `id` décroissants ; sans cache), `stats` (`getStats()`, cache `ma_news.stats.v1`, 1800 s,
  sans réchauffage), `secteurs` (sans cache) ; composant `PresseMA.tsx` (rechargements partiels
  `only: ['ma_news', 'filters', …]`, lien vers la fiche vendeur si l'article a un SIREN,
  « N article(s) en attente de traitement Claude » tiré de `stats.pending`).
  `sed -n '142,153p' app/Repository/MaNewsRepository.php | grep -E "search|is_relevant|Sans recherche|LIKE"` ; `grep -n -E "orderBy" app/Repository/MaNewsRepository.php` ;
  `git grep -n -E "ma_news_stats\.|stats\.pending|ma_news_mentions|nb_presse_ma|only: \['ma_news'" -- resources/js | cut -c1-150` ;
  `grep -n -E "siren|href=" resources/js/pages/ModuleVendeur/PresseMA.tsx` ; `grep -n -E "TTL_SHORT|TTL_MEDIUM|CARTE_TTL|VENDEUR_REBUILD_TTL" app/Support/CacheKeys.php`
  ```
  $search = trim($filters['search'] ?? '');   if ($search !== '') {
      $q->where('titre', 'LIKE', "%{$escaped}%") ->orWhere('acheteur', 'LIKE', "%{$escaped}%") ->orWhere('cible', 'LIKE', "%{$escaped}%");
      // Sans recherche : afficher uniquement les articles pertinents
      $query->where('is_relevant', true);
  59: ->orderBy('date_publication', 'desc')   106: ->orderBy('date_publication', 'desc')   107: ->orderBy('id', 'desc');   194: … 'desc')   230: ->orderBy('secteur')
  PresseMA.tsx:252: only: ['ma_news', 'filters', 'secteurs'],   269, 286, 302: only: ['ma_news', 'filters'],   447: {stats.pending > 0
  PresseMA.tsx:211: {row.siren ? (   213: href={`/module-vendeur/vendeurs/${row.siren}`}
  245:    const TTL_SHORT = 1800;       // 30 min   247: TTL_MEDIUM = 3600;   256: VENDEUR_REBUILD_TTL = 93600;
  ```
- R2 — Page Analyse, `GET /module-vendeur/analyse` : prop `ma_news_stats` (`getStats()` sans cache,
  l. 108) ; carte « Veille Presse » d'`Analyse.tsx` : pertinents, SIREN résolus (pertinents à
  SIREN), pertinents du jour (`date_publication` = jour UTC) et « en attente de traitement Claude »
  (`claude_processed = 0`).
  `sed -n '236,250p' app/Repository/MaNewsRepository.php | grep -E "selectRaw|today"` ; (sortie `git grep` de R1 : `Analyse.tsx:845, 855, 865, 913`)
  ```
  $today = Carbon::today()->toDateString();
  SUM(CASE WHEN is_relevant = 1 THEN 1 ELSE 0 END) AS total_relevant · … AND siren IS NOT NULL … AS total_resolves · … AND date_publication = ? … AS total_today · SUM(CASE WHEN claude_processed = 0 …) AS total_pending
  ```
- R3 — Fiche vendeur, `GET /module-vendeur/vendeurs/{siren}` : `ma_news_mentions`, 5 articles
  pertinents au plus du SIREN, par date décroissante, sans départage ni cache, dans les trois
  chemins de `getVendeurDetail()` (l. 512, 621, 668) ; carte « Couverture presse M&A » de
  `VendeurDetail.tsx`, affichée si la liste n'est pas vide (l. 1002).
  `sed -n '806,815p' app/Repository/VendeurRepository.php`
  ```
  return DB::table('ma_news') ->where('siren', $siren) ->where('is_relevant', true) ->orderByDesc('date_publication') ->limit(5)
  ```
- R4 — Tableau de bord du module, `GET /module-vendeur` : `stats.nb_presse_ma` (pertinents) dans
  `VendeurRepository::getStats()`, cache `vendeur.stats.v7` (93600 s), réchauffé par la seule
  reconstruction des vendeurs (en échec en prod depuis le 2026-09-04, `vendeur_potentiels_new.md`,
  Q6) et vidé chaque nuit par `vendeur:calculate-scores` ; tuile « Articles presse M&A »
  (`Dashboard.tsx:293`).
  `git grep -n -E "VENDEUR_LISTINGS|VENDEUR_LISTING_ACTIVE|MA_NEWS_STATS|VENDEUR_STATS|CARTE_FRESHNESS_VENDEUR|getListingsMap|getListingsStats|getCarteMaxDates|getCarteAnnonces" -- app | cut -c1-160` (extrait)
  ```
  CalculateVendeurScoresCommand.php:174: Cache::forget(CacheKeys::VENDEUR_STATS);   RebuildVendeurPotentielsCommand.php:242: CacheKeys::VENDEUR_STATS, // Dashboard
  VendeurController.php:221: $stats = Cache::remember(CacheKeys::MA_NEWS_STATS, CacheKeys::TTL_SHORT, …   VendeurRepository.php:25: return Cache::remember(CacheKeys::VENDEUR_STATS, CacheKeys::VENDEUR_REBUILD_TTL, …
  CacheKeys.php:90: const VENDEUR_STATS = 'vendeur.stats.v7';   :138: const MA_NEWS_STATS = 'ma_news.stats.v1';
  ```
- R5 — Page Admin : trois comptes (tous, pertinents, avec SIREN) dans `admin.status.aggregates`
  (600 s, réchauffé toutes les 4 min) ; tuiles « Articles presse M&A », « Articles pertinents »,
  « Articles avec SIREN résolu ».
  `sed -n '19p;26p;150,166p;196,206p;249p;440,448p' app/Services/AdminStatusService.php | cut -c1-170` (extrait)
  ```
  UNION ALL SELECT 'ma_news', COUNT(*) FROM ma_news · 'ma_news_relevant' … WHERE is_relevant = 1 · 'ma_news_siren' … WHERE siren IS NOT NULL
  ['table' => 'ma_news', 'label' => 'Articles presse M&A' …] · 'Articles pertinents' · 'Articles avec SIREN résolu'
  ```
- R6 — Les commandes elles-mêmes : `getUnprocessed()` (W2), `getProcessedWithoutEnrichment()`
  (W4), et la liste des sources valides de `getPaginated()` (l. 111).
- Aucun score, valorisation ni export ne lit la table ; aucune date de calcul (`claude_processed`,
  `fetched_at`, `siren_resolved_at`) n'est lue par le front ni par les contrôleurs.
  `git grep -n -E "ma_news|MaNews|listings" -- app/Services/Scoring app/Services/Valuation app/Http/Controllers/OpportunitiesController.php` ;
  `git grep -n -E "geocoded_at|siren_resolved_at|claude_processed|fetched_at" -- resources/js app/Http app/Repository/VendeurRepository.php` (vide)
  ```
  app/Services/Scoring/Criteria/Vendeur/ListingDetectedCriterion.php:8, 10, 51   (listings seulement ; aucune ligne ma_news)
  ```

## Q5 — Fraîcheur

- Écrite une fois par jour, à 06:30 Paris (04:30 UTC en heure d'été, 05:30 UTC depuis le
  2026-10-25). Un article traité ne l'est jamais une seconde fois (`claude_processed = 1` est
  définitif, W2) ; une résolution de SIREN manquée n'est jamais refaite (W3) ;
  `ma:reprocess-enrichment` n'est pas planifié (W4). Plus de 200 nouveaux articles un même jour
  attendent le lendemain (`getUnprocessed(200)`). Aucune date de calcul n'est affichée (Q4).
- `fetched_at` et `updated_at` sont la date du dernier passage où l'article figurait encore dans
  un flux, pas de sa collecte (UPDATE de W1) ; seule `created_at` date la collecte : en dev, le
  plus ancien `fetched_at` est postérieur au plus ancien `created_at` (dev, 15:26).
  `echo "SELECT COUNT(*) lignes, MAX(id) plus_grand_id, …, MIN(created_at), MAX(created_at), MIN(date_publication), MAX(date_publication), MIN(fetched_at) FROM ma_news; …" | $DB` (requête complète en Q7)
  ```
  … 2026-05-26 21:29:27	2026-10-25 05:30:01	1996-07-22	2026-10-23	2026-05-26 21:59:01
  ```
- Caches : `ma_news.stats.v1` (1800 s, page Presse M&A ; l'Analyse recalcule les mêmes comptes sans
  cache), `vendeur.stats.v7` (93600 s), `admin.status.aggregates` (600 s). En prod, le 2026-10-25
  vers 10:32 à 10:36 UTC, aucune clé `ma_news.*` ni `vendeur.*` n'était en cache ; seule
  `admin.status.aggregates` (forme `laravel-cache-admin.status`) portait des comptes de la table.
  `cut -f1 $X | tr '\n' ' '` (relevé A ; même colonne lue par `cat $X`) ; `grep -n 'ADMIN_STATUS_AGGREGATES =' app/Support/CacheKeys.php`
  ```
  forme laravel-cache-# laravel-cache-carte.vendeurs laravel-cache-carte.opportunites laravel-cache-analyse laravel-cache-module laravel-cache-naf laravel-cache-analytics.index laravel-cache-age laravel-cache-analytics.top laravel-cache-dashboard.top laravel-cache-analytics.timeline laravel-cache-dashboard.stats laravel-cache-admin.status laravel-cache-inpi laravel-cache-carte.freshness total table_sur_disque
  46:    const ADMIN_STATUS_AGGREGATES = 'admin.status.aggregates';
  ```
- Passages de `ma:watch-rss` : 76 succès dans la copie (2026-06-03 au 2026-08-17), 13 en dev depuis
  (jusqu'au 2026-10-25), aucun échec inscrit, ce qui ne prouverait rien (Q3). Journal de dev,
  depuis le 2026-08-24 : 24 lots traités par Claude hors tests, de 108 à 1004 jetons de sortie, et
  aucun avertissement ni erreur de la presse ; les lignes à 25 jetons sont celles des tests
  (`testing.INFO`, connecteur doublé).
  `echo "SELECT command, ran_at < '2026-08-17 15:00:00' copie_de_prod, status, COUNT(*), …" | $DB` (requête complète : `vendeur_potentiels_new.md`, Q6 ; 15:46) ;
  `grep -c -E 'local\.INFO: \[MaNewsExtractor\] Batch traité' $L` ;
  `grep -E 'local\.INFO: \[MaNewsExtractor\] Batch traité' $L | grep -o -E '"output_tokens":[0-9]+' | cut -d: -f2 | sort -n | sed -n '1p;$p'` ;
  `grep -c -E 'local\.(WARNING|ERROR): \[(MaNews|MaNewsExtractor|MaNewsWatcherService)' $L` ;
  `grep -o -E '^\[20[0-9-]{8} ' $L | sort -u | sed -n '1p;$p'`
  ```
  ma:watch-rss	1	success	76	76	2026-06-03 04:30:13	2026-08-17 04:30:02
  ma:watch-rss	0	success	13	13	2026-08-18 04:30:06	2026-10-25 05:30:10
  24
  108
  1004
  0
  [2026-08-24
  [2026-10-25
  ```

## Q6 — Historique

- Écrivains : créés du 2026-05-24 au 2026-05-25 ; dernier changement de code le 2026-05-25 à
  21:11 UTC (`dfb439e` : `max_tokens` de 1024 à 1300, champ `is_pme` et sa normalisation, sources
  `google_news_pme` et `maddyness`) ; ensuite, seulement des commentaires (`7d3426f` le 2026-08-14,
  `5d996dc` le 2026-09-22). Les premières lignes de prod datent du 2026-05-26 à 21:29:27 : écrites
  par le code d'aujourd'hui (supposé : date de mise en prod de ces commits non lue).
  `git log --format='%h %ad %s' --date=iso -- app/Services/MaNews/MaNewsExtractor.php app/Http/Integrations/Claude/Requests/ExtractMaEntitiesRequest.php app/Services/MaNews/MaNewsWatcherService.php app/Repository/MaNewsRepository.php app/Console/Commands/WatchMaRssCommand.php app/Console/Commands/ReprocessMaEnrichmentCommand.php app/Http/Integrations/Claude/ClaudeConnector.php app/Models/MaNews.php app/Services/SirenResolverService.php | cut -c1-110` ;
  `git show dfb439e -- app/Http/Integrations/Claude/Requests/ExtractMaEntitiesRequest.php app/Services/MaNews/MaNewsExtractor.php app/Services/MaNews/MaNewsWatcherService.php | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -E "max_tokens|is_pme|'google_news_pme' +=>|'maddyness' +=>" | cut -c1-90` ;
  `git show 7d3426f 5d996dc -- (mêmes fichiers) | grep -E '^[-+]' | grep -v -E '^(\+\+\+|---)' | grep -v -E '^[-+]\s*(\*|//|/\*\*|\*/|$)'` (vide)
  ```
  5d996dc 2026-09-22 10:00:17 +0200 · 7d3426f 2026-08-14 17:20:22 +0200 · dfb439e 2026-05-25 23:11:15 +0200 · a87e31e, 2a2adb3, 92c3f10 2026-05-25 · 11de4dd 2026-05-24
  -            'max_tokens' => 1024,   +            'max_tokens' => 1300,   +  "is_pme": boolean, …   +  'is_pme' => isset($item['is_pme']) ? (bool) $item['is_pme'] : null,
  +        'google_news_pme' => 'https://news.google.com/rss/search?q=reprise+cession+acquis…   +        'maddyness'       => 'https://www.maddyness.com/feed/',
  ```
- La clé d'Anthropic n'a été déclarée dans `docker-compose.prod.yml` qu'à 21:43:26 UTC le
  2026-05-26 (Q3), 14 minutes après le premier article de prod ; le plus ancien `fetched_at` de
  prod est de 21:59:01 et le plus ancien `updated_at` de 22:01:01 : supposé, les premiers articles
  ont été insérés sans Claude (`--skip-claude` automatique), puis traités par un passage suivant.
  `grep -P '^ma_news\t' $R | grep -o -E '"dates":.*'` (relevé A)
  ```
  "dates":{"date_publication":["1996-07-22","2026-10-20"],"siren_resolved_at":["2026-06-04 04:30:14","2026-10-19 04:30:07"],"fetched_at":["2026-05-26 21:59:01","2026-10-20 04:30:02"],"created_at":["2026-05-26 21:29:27","2026-10-20 04:30:02"],"updated_at":["2026-05-26 22:01:01","2026-10-20 04:30:07"]}
  ```

## Q7 — Mesures de prod

- Prod, relevé du 2026-10-20 : 1535 articles, 1.88 Mo ; renseignés : `type_operation` 548,
  `montant_euros` 129, `acheteur` 412, `cible` 550, `ville` 131, `secteur` 626, `is_pme` 1475,
  `pays_acheteur` 436, `entreprises_raw` 0, `siren` 27 (1.8 %) ; `is_relevant` et
  `claude_processed` valent 1535 parce que `NOT NULL` (le relevé ne dit ni les pertinents ni les
  articles en attente) ; `date_publication` du 1996-07-22 au 2026-10-20, `siren_resolved_at` du
  2026-06-04 04:30:14 au 2026-10-19 04:30:07, `created_at` du 2026-05-26 21:29:27 au 2026-10-20
  04:30:02 (dates ci-dessus, Q6).
  `grep -P '^ma_news\t' $R | grep -o -E '"(lignes|taille_mo|type_operation|montant_euros|acheteur|cible|ville|secteur|is_pme|pays_acheteur|entreprises_raw|siren|is_relevant|claude_processed)":[0-9.]+' | tr '\n' ' '` (relevé A)
  ```
  "lignes":1535 "taille_mo":1.88 "type_operation":548 "montant_euros":129 "acheteur":412 "cible":550 "ville":131 "secteur":626 "is_pme":1475 "pays_acheteur":436 "is_relevant":1535 "entreprises_raw":0 "siren":27 "claude_processed":1535
  ```
- Dev (15:26) : 1263 articles, plus grand id 16098 pour un compteur à 16104 ; aucun en attente ;
  478 pertinents (37.8 %) ; 90 avec SIREN ; `entreprises_raw` jamais renseignée. Par source : La
  Tribune 420 (78 pertinents), Maddyness 319 (76), Google News M&A 240 (135), OPA 220 (165), PME
  64 (24).
  `echo "SELECT NOW(); SELECT COUNT(*) lignes, MAX(id) plus_grand_id, SUM(claude_processed = 0) en_attente, SUM(is_relevant = 1) pertinents, SUM(claude_processed = 1 AND is_relevant = 0 AND type_operation IS NULL AND montant_euros IS NULL AND acheteur IS NULL AND cible IS NULL AND ville IS NULL AND secteur IS NULL AND is_pme IS NULL AND pays_acheteur IS NULL) signature_neutre, SUM(is_pme IS NULL) is_pme_nul, SUM(siren IS NOT NULL) avec_siren, SUM(entreprises_raw IS NOT NULL) entreprises_raw, MIN(created_at), MAX(created_at), MIN(date_publication), MAX(date_publication), MIN(fetched_at) FROM ma_news; SELECT DATE_FORMAT(created_at, '%Y-%m') mois, COUNT(*), SUM(… même signature …) signature_neutre, SUM(is_pme IS NULL) is_pme_nul FROM ma_news GROUP BY mois ORDER BY mois;" | $DB` ;
  requête des articles anciens par source (Q8 (4))
  ```
  2026-10-25 15:26:35
  1263	16098	0	478	57	71	90	0	2026-05-26 21:29:27	2026-10-25 05:30:01	1996-07-22	2026-10-23	2026-05-26 21:59:01
  2026-05	266	15	15 · 2026-06	382	25	25 · 2026-07	315	2	14 · 2026-08	90	0	0 · 2026-10	210	15	17
  google_news_ma	240	135 · google_news_opa	220	165 · google_news_pme	64	24 · latribune	420	78 · maddyness	319	76
  ```
- Copie et dev comparées à la prod (15:27). La copie compte 1018 articles, 379 pertinents, 371
  avec cible (356 pertinents avec cible), 964 avec `is_pme`, 26 avec SIREN (résolus du 2026-06-04 au
  2026-07-03), 42 à signature neutre ; la prod en compte 1535, 550 cibles, 1475 `is_pme` et 27 SIREN
  au 2026-10-20. Aucun code ne supprime d'article ni n'efface `siren`, `cible` ou `is_pme` sur un
  article non pertinent (Q3 ; W4 peut remettre `is_pme` à nul sur un pertinent) : en prod, du
  2026-08-17 au 2026-10-20, 517 articles sont entrés, 179 cibles extraites, 511 `is_pme` posés
  (98.8 % des nouveaux : l'extraction marche), et 1 seul SIREN résolu (le 2026-10-19, d'après le
  maximum de `siren_resolved_at`). En dev, sur ses 13 passages de la même période : 245 articles,
  99 pertinents, 93 pertinents avec cible, 64 SIREN. Déduit des différences de comptes, sous
  l'hypothèse de la copie identique.
  `echo "SELECT created_at < '2026-08-17 15:00:00' copie, COUNT(*) lignes, SUM(is_relevant) pertinents, SUM(cible IS NOT NULL) cible, SUM(is_relevant = 1 AND cible IS NOT NULL AND cible <> '') pertinents_cible, SUM(is_pme IS NOT NULL) is_pme, SUM(siren IS NOT NULL) siren, MIN(siren_resolved_at), MAX(siren_resolved_at), SUM(claude_processed = 1 AND is_relevant = 0 AND type_operation IS NULL AND montant_euros IS NULL AND acheteur IS NULL AND cible IS NULL AND ville IS NULL AND secteur IS NULL AND is_pme IS NULL AND pays_acheteur IS NULL) signature_neutre, MAX(created_at) FROM ma_news GROUP BY copie ORDER BY copie DESC;" | $DB`
  ```
  1	1018	379	371	356	964	26	2026-06-04 04:30:14	2026-07-03 04:30:09	42	2026-08-16 04:30:00
  0	245	99	96	93	228	64	2026-08-18 04:30:06	2026-10-25 05:30:09	15	2026-10-25 05:30:01
  ```
- Bord de la copie : aucun article n'est créé le 2026-08-17, alors que la copie de `cron_runs` inscrit
  un passage de prod ce jour-là à 04:30:02 UTC ; l'écart d'identifiants entre le dernier article de
  la copie (13620) et le premier de dev (13970) vaut environ deux passages d'identifiants brûlés
  (Q8 (5)) : supposé, le passage du 2026-08-17 n'a inséré aucun article nouveau (dev, 15:27).
  `echo "SELECT DATE(created_at) jour, COUNT(*), MIN(id), MAX(id), MAX(fetched_at), MAX(updated_at) FROM ma_news WHERE created_at >= '2026-08-14' AND created_at < '2026-08-19' GROUP BY jour ORDER BY jour; SELECT command, ran_at, status FROM cron_runs WHERE ran_at BETWEEN '2026-08-16 00:00:00' AND '2026-08-18 12:00:00' AND (command LIKE 'listings:%' OR command LIKE 'ma:%') ORDER BY ran_at; …" | $DB`
  ```
  2026-08-14	2	13288	13392 · 2026-08-15	1	13609	13609 · 2026-08-16	2	13619	13620 · 2026-08-18	6	13970	14084
  ma:watch-rss	2026-08-16 04:30:04	success · ma:watch-rss	2026-08-17 04:30:02	success · ma:watch-rss	2026-08-18 04:30:06	success
  ```
- Rythme : de 128 à 191 identifiants consommés par passage pour 10 à 56 articles insérés (dev,
  octobre, écart entre le plus petit et le plus grand id du jour).
  `echo "SELECT DATE(created_at) jour, COUNT(*) inseres, MIN(id), MAX(id), MAX(id) - MIN(id) + 1 identifiants FROM ma_news WHERE created_at >= '2026-10-01' GROUP BY jour ORDER BY jour;" | $DB` (15:29)
  ```
  2026-10-04	56	14925	15097	173 · 10-09	48	15098	15288	191 · 10-10	11	15289	15469	181 · 10-20	42	15476	15650	175
  10-21	15	15651	15825	175 · 10-23	28	15831	15970	140 · 10-25	10	15971	16098	128
  ```
- Mesure regroupée sur dev (AN14, AN16a, AN16b ; 15:55) : la même lecture par mois, pour la prod.
  ```
  AN14	2026-05	266	0	117	108	0	15	15	131	162
  AN14	2026-06	382	0	140	130	20	25	25	91	106
  AN14	2026-07	315	0	106	103	6	2	14	36	47
  AN14	2026-08	90	0	30	29	8	0	0	16	19
  AN14	2026-10	210	0	85	79	56	15	17	50	53
  AN14	NULL	1263	0	478	449	90	57	71	324	387
  AN16b	9	10	0
  ```
  (colonnes d'AN14 : mois, articles, en attente, pertinents, pertinents avec cible, avec SIREN,
  signature neutre, `is_pme` nul, publiés plus d'un an avant la collecte, publiés avant 2026)

## Q8 — Fiabilité

- (1) Résultats neutres d'un lot en échec (W2 ; ligne 5 d'`AMELIORATIONS.md`). Prod : au plus 60
  articles (1535 − 1475, 3.9 %) ont `is_pme` nul au 2026-10-20, alors que le prompt l'exige
  booléen ; un article neutre en a forcément un nul. La copie en compte 54, dont 42 à la signature
  neutre complète (non pertinent, huit champs nuls) : 15 créés en mai, 25 en juin, 2 en juillet ;
  donc 6 `is_pme` nuls au plus parmi les 517 articles entrés en prod depuis le 2026-08-17 (déduit,
  si `ma:reprocess-enrichment` n'a pas été lancé en prod depuis : question). La signature ne prouve
  pas l'échec : le 2026-10-04 en dev, 15 articles la portent (7 Google News M&A, 8 La Tribune)
  alors que le journal n'a aucun avertissement de la presse ; un article à signature neutre peut
  être une réponse réelle, ou un cas muet (moins d'éléments, élément non tableau). Le journal de dev
  du 2026-08-24 au 2026-10-25 ne contient aucun lot non OK, illisible ou en exception (Q5). Les
  lots en échec de prod ne se comptent qu'au journal de prod (question à l'utilisateur).
  `grep -P '^ma_news\t' $R | grep -o '"is_pme":[0-9]*'` (relevé A) ; mesure AN14 et AN15 sur dev ;
  `echo "SELECT source, COUNT(*) articles, SUM(claude_processed = 1 AND is_relevant = 0 AND type_operation IS NULL AND montant_euros IS NULL AND acheteur IS NULL AND cible IS NULL AND ville IS NULL AND secteur IS NULL AND is_pme IS NULL AND pays_acheteur IS NULL) signature_neutre FROM ma_news WHERE created_at >= '2026-10-04' AND created_at < '2026-10-05' GROUP BY source ORDER BY source;" | $DB` (18:43)
  ```
  "is_pme":1475
  google_news_ma	16	7 · google_news_opa	10	0 · latribune	20	8 · maddyness	10	0   (2026-10-04)
  AN14 : signature neutre 15 (mai), 25 (juin), 2 (juillet), 0 (août), 15 (octobre) ; is_pme nul 15, 25, 14, 0, 17
  AN15	2026-10-04	56	15      (seul jour de dev à 10 signatures neutres ou plus)
  ```
- (2) Décalage possible des résultats d'un lot (W2, Q3) : supposé, non mesurable en base.
- (3) SIREN presque plus résolus en prod : 26 dans la copie (dernier le 2026-07-03), 27 au
  2026-10-20, soit 1 pour environ 179 cibles nouvelles du 2026-08-17 au 2026-10-20 (Q7), contre 64
  pour 93 pertinents à cible en dev sur la même période. Le code est le même partout (Q6) ;
  l'extraction marche en prod (Q7) ; aucune reprise (Q5). Cause inconnue : `resolve()` ne journalise
  pas une réponse refusée (W3). Deux causes supposées, non exclusives :
  - refus de l'Annuaire envers les appels de la prod (relevé A) : `enrich:annuaire` y a inscrit
    287 succès pour 322936 échecs en septembre ; mais 173382 succès pour 311811 échecs en octobre,
    ce qui montre que l'API répondait à la prod en octobre ; un commentaire du code dit l'adresse de
    prod déjà bannie par data.gouv avant le 2026-06-06, `bodacc:fix-naf` (jusqu'à 5000 appels par
    jour à la même API) étant « principal suspect du ban » ;
  - refus quand `bodacc:fix-naf` (06:00 Paris) appelle la même API au même moment (relevé B) : dans
    la copie, les SIREN ne sont trouvés que les jours où `bodacc:fix-naf` a fini avant 04:30 UTC
    (25 SIREN en 11 jours), presque jamais sinon (1 en 65 jours), et il finit après 04:30 UTC chaque
    jour depuis le 2026-07-03 (04:33:46, puis 04:48:30 le 2026-07-04 et 05:25 à 05:31 ensuite) ; mais
    la dev, qui chevauche aussi, trouve quand même (60 SIREN en 11 jours) : effet propre à la prod.
  La mesure AN8 (SIREN trouvés par jour face à la fin de `bodacc:fix-naf`) départagera en prod.
  (Corrigé par la prod : AN8 ne départage pas. Du 2026-08-17 au 2026-10-18, 0 SIREN chaque jour,
  y compris les 5 jours où `bodacc:fix-naf` n'a pas tourné (2026-09-21, 10-04, 10-06, 10-09,
  10-16), ce qui affaiblit la seconde cause ; 1, 3 et 2 SIREN les 2026-10-19, 10-23 et 10-24, jours
  où `bodacc:fix-naf` finit entre 04:37 et 04:40 UTC. Cause toujours inconnue ; section « Mesures de
  production du 2026-10-25 ».)
  `sed -n '903,904p;911,912p' $N` ; `sed -n '198,215p' bootstrap/app.php | grep -E "RÉACTIVÉ|bannie|suspect"` ;
  `echo "SELECT j.periode, j.fix_naf_fini_avant_0430, COUNT(*) jours, SUM((SELECT COUNT(*) FROM ma_news n WHERE n.siren_resolved_at >= j.jour AND n.siren_resolved_at < j.jour + INTERVAL 1 DAY)) sirens_resolus, MIN(j.jour), MAX(j.jour) FROM (SELECT DATE(ran_at) jour, IF(ran_at < '2026-08-17 15:00:00', 'copie_prod', 'dev') periode, COALESCE(MAX(IF(command = 'bodacc:fix-naf', TIME(ran_at), NULL)) < '04:30:00', 1) fix_naf_fini_avant_0430 FROM cron_runs WHERE command IN ('bodacc:fix-naf', 'ma:watch-rss') AND ran_at >= '2026-06-03' AND ran_at < '2026-10-25' GROUP BY DATE(ran_at), periode HAVING SUM(command = 'ma:watch-rss') > 0) j GROUP BY j.periode, j.fix_naf_fini_avant_0430 ORDER BY j.periode, j.fix_naf_fini_avant_0430;" | $DB` (relevé B, rejouée à 15:30) ;
  `echo "SELECT DATE(ran_at) jour, MAX(IF(command = 'bodacc:fix-naf', TIME(ran_at), NULL)) fin_fix_naf, MAX(IF(command = 'ma:watch-rss', TIME(ran_at), NULL)) fin_ma_watch, MAX(IF(command = 'listings:scrape', TIME(ran_at), NULL)) fin_scrape, MAX(IF(command = 'listings:resolve-sirens', TIME(ran_at), NULL)) fin_resolve FROM cron_runs WHERE command IN ('bodacc:fix-naf', 'ma:watch-rss', 'listings:scrape', 'listings:resolve-sirens') AND ran_at BETWEEN '2026-06-24' AND '2026-07-08' GROUP BY jour ORDER BY jour; SELECT siren_resolved_at FROM ma_news WHERE siren_resolved_at BETWEEN '2026-07-01' AND '2026-07-04' ORDER BY siren_resolved_at;" | $DB` (lignes de la copie)
  ```
  EN7	2026-09	annuaire	success	287	0 · EN7	2026-09	annuaire	failed	322936	322936
  EN7	2026-10	annuaire	success	173382	0 · EN7	2026-10	annuaire	failed	311811	311811
  // CORRECTION NAF MANQUANTS — 06:00  (RÉACTIVÉ le 2026-06-06 après expiration du ban IP data.gouv)
  // Avait été désactivé le temps du test de silence Annuaire (IP de prod bannie) : le Pass D
  // envoyait jusqu'à 5000 appels/jour à l'API Annuaire → principal suspect du ban.
  copie_prod	0	65	1	2026-06-07	2026-08-17
  copie_prod	1	11	25	2026-06-03	2026-07-02
  dev	0	11	60	2026-08-19	2026-10-23
  dev	1	1	1	2026-08-18	2026-08-18
  2026-06-26 … 07-02 : fin de fix-naf de 04:27:13 à 04:28:52, fin de ma:watch-rss de 04:30:02 à 04:30:14
  2026-07-03	04:33:46	04:30:09 · 2026-07-04	04:48:30	04:30:12 · 2026-07-05	05:25:39	04:30:04 · 07-06 05:26:14 · 07-07 05:31:32
  2026-07-01 04:30:11 · 04:30:12 · 04:30:13 · 2026-07-02 04:30:10 · 04:30:11 · 2026-07-03 04:30:09   (derniers SIREN de la copie)
  ```
  `cron_runs.ran_at` est la fin réelle d'une tâche lancée en arrière-plan (toutes celles-ci).
  `sed -n '20,25p' app/Listeners/RecordCronRun.php`
  ```
   *   - ScheduledBackgroundTaskFinished se déclenche à la *fin réelle* (via
   *     schedule:finish) → c'est là qu'on enregistre les tâches background.
  ```
- (4) Articles anciens présentés comme veille : les recherches Google News rendent des articles de
  plusieurs années, gardés sans filtre de date (W1). En dev, 324 articles sur 1263 (25.7 %), dont 183
  pertinents, sont publiés plus d'un an avant leur collecte ; 387 avant 2026, dont 227 des 478
  pertinents (47 %) et 38 des 90 articles à SIREN ; tous de Google News. Prod : plus ancien
  `date_publication` le 1996-07-22 (Q7) ; part non mesurée (AN14).
  `echo "SELECT source, COUNT(*) articles, SUM(is_relevant) pertinents, SUM(date_publication < DATE(created_at) - INTERVAL 365 DAY) plus_d_un_an_avant_collecte, SUM(is_relevant = 1 AND date_publication < DATE(created_at) - INTERVAL 365 DAY) pertinents_plus_d_un_an, SUM(date_publication < '2026-01-01') avant_2026, SUM(is_relevant = 1 AND date_publication < '2026-01-01') pertinents_avant_2026, SUM(siren IS NOT NULL AND date_publication < '2026-01-01') siren_avant_2026, MIN(date_publication) FROM ma_news GROUP BY source WITH ROLLUP;" | $DB` (15:28)
  ```
  google_news_ma	240	135	152	77	193	107	13	1997-03-05
  google_news_opa	220	165	131	94	143	101	25	1996-07-22
  google_news_pme	64	24	41	12	51	19	0	2013-06-19
  latribune	420	78	0	0	0	0	0	2026-05-21
  maddyness	319	76	0	0	0	0	0	2026-05-22
  NULL	1263	478	324	183	387	227	38	1996-07-22
  ```
- (5) Identifiants brûlés : compteur à 16104 pour 1263 lignes en dev, de 128 à 191 par passage
  (Q7) ; chaque `insertOrIgnore` d'un article déjà présent réserve un identifiant perdu (supposé :
  comportement documenté d'InnoDB, mode de compteur 2 en dev, non rejoué). Sans effet sur les
  données (`bigint unsigned`).
- (6) `entreprises_raw` vide partout (prod 0, dev 0) : aucun écrivain n'a jamais existé (Q2).
- (7) `is_pme` nul sur 14 articles de dev qui ne sont pas à signature neutre (71 − 57) : Claude a
  rendu un élément sans `is_pme` exploitable, malgré le prompt (`isset` à la normalisation,
  `MaNewsExtractor.php:132`, Q3).
- (8) SIREN de presse fragiles : 86 des 90 SIREN de dev à la confiance de 70 exactement (nom
  identique et entreprise active, sans commune concordante : 75 d'entre eux sans ville), par une
  recherche nationale sans département : des homonymes sont possibles (supposé, noms non comparés).
  68 SIREN distincts ; 31 articles visent un vendeur potentiel, 30 une entreprise de `companies`.
  `echo "SELECT siren_confidence, COUNT(*), SUM(ville IS NOT NULL) FROM ma_news WHERE siren IS NOT NULL GROUP BY siren_confidence; SELECT COUNT(DISTINCT siren) sirens_distincts, SUM(siren IN (SELECT siren FROM vendeur_potentiels)) articles_vendeur_potentiel, SUM(siren IN (SELECT siren FROM companies WHERE deleted_at IS NULL)) articles_dans_companies FROM ma_news WHERE siren IS NOT NULL; …" | $DB` (15:28) ; mesure AN16a sur dev
  ```
  70	86	11 · 83	1	1 · 97	1	1 · 75	1	1 · 79	1	1
  68	31	30
  AN16a	70	86	11	64   (64 SIREN distincts à 70)
  ```
- (9) Doublons entre flux : 9 articles présents sous deux sources (même `external_id`, 18 lignes),
  10 titres en double (20 lignes, dont 9 venus de deux sources, 2 lignes pertinentes) : l'unicité
  ne vaut que par source.
  `echo "…; SELECT COUNT(*) external_id_partages, SUM(n) lignes FROM (SELECT external_id, COUNT(*) n FROM ma_news GROUP BY external_id HAVING COUNT(*) > 1) d; SELECT COUNT(*) titres_doubles, SUM(n) lignes, SUM(n_sources > 1) multi_sources, SUM(pertinents) lignes_pertinentes FROM (SELECT titre, COUNT(*) n, COUNT(DISTINCT source) n_sources, SUM(is_relevant) pertinents FROM ma_news GROUP BY titre HAVING COUNT(*) > 1) t;" | $DB` (15:28)
  ```
  9	18
  10	20	9	2
  ```
- (10) Sans défaut mesuré : aucun champ extrait près de sa longueur maximale (une valeur trop
  longue ferait échouer `markProcessed` en mode strict, l'article restant alors non traité et repris
  le lendemain) ; aucun article en attente en dev.
  `echo "SELECT MAX(CHAR_LENGTH(acheteur)), MAX(CHAR_LENGTH(cible)), MAX(CHAR_LENGTH(ville)), MAX(CHAR_LENGTH(secteur)), MAX(CHAR_LENGTH(pays_acheteur)), MAX(CHAR_LENGTH(type_operation)), MAX(CHAR_LENGTH(titre)), MAX(CHAR_LENGTH(resume)), MAX(CHAR_LENGTH(external_id)) FROM ma_news;" | $DB` (15:28)
  ```
  48	59	20	21	22	19	270	511	32      (limites : 200, 200, 100, 100, 50, 50, 500, text, 255)
  ```
- (11) Commentaire contredit : `bootstrap/app.php:438` annonce « 52/140 SIREN résolus (mai 2026) » ;
  la copie de prod n'a aucun SIREN sur ses 266 articles de mai (premier résolu le 2026-06-04).
  `sed -n 438p bootstrap/app.php` ; mesure AN14 sur dev (ligne 2026-05)
  ```
  // ~130 articles/jour, 49% pertinents, 52/140 SIREN résolus (mai 2026)
  AN14	2026-05	266	0	117	108	0	…      (0 article à SIREN)
  ```

## Q9 — Conséquences

- Un article neutralisé (Q8 (1)) disparaît pour de bon : masqué de la liste Presse M&A sans
  recherche (non pertinent), jamais compté « en attente » (il est traité), jamais rattaché à un
  vendeur, jamais repris (W2, W4). Au plus 60 articles en prod, sans preuve qu'un seul vienne d'un
  échec.
- Les tuiles « SIREN résolus » (Analyse, Presse M&A, Admin) restent à 27 en prod au 2026-10-20 ; la
  carte « Couverture presse M&A » d'une fiche vendeur et le lien vers la fiche vendeur de la liste
  Presse M&A n'apparaissent presque jamais pour un article entré depuis juillet (Q8 (3)).
- Un décalage de lot rattacherait un article au mauvais SIREN, visible sur la fiche vendeur de ce
  SIREN (supposé, Q8 (2)) ; un homonyme aussi (supposé, Q8 (8)).
- Les articles anciens gonflent les « Pertinents » de l'Analyse et de la Presse M&A, la tuile
  « Articles presse M&A » du tableau de bord et les tuiles de l'Admin, et la couverture presse d'un
  vendeur montre des opérations parfois vieilles de plusieurs années (Q8 (4)).
- Un échec complet de Claude (clé expirée, panne) neutraliserait tous les articles du jour avec un
  passage inscrit `success` ; le récapitulatif quotidien (`monitor:cron-digest`, qui lit
  `cron_runs`) ne le signalerait pas (Q3).
- Les doublons entre flux comptent deux fois dans les totaux (Q8 (9)), effet faible.

## Mesures de prod manquantes

Mesure regroupée du groupe (identifiants AN0 à AN99, SQL gardé dans le fichier de travail de la
fusion, hors dépôt, jusqu'à son versement sous `database/audit/`) ; pour cette table :

- **AN1a, AN1b** — lignes, plus grand id, compteur et date de création en prod : combien
  d'identifiants brûlés (Q8 (5)) ? table recréée depuis sa création du 2026-05-26 ?
- **AN4a, AN4b** — empreinte des colonnes et index de prod : schéma identique à la dev ?
- **AN8** — par jour depuis le 2026-08-17 : articles créés, SIREN trouvés, fin de `bodacc:fix-naf`
  et de `ma:watch-rss` : la presse trouve-t-elle des SIREN les jours où `bodacc:fix-naf` a fini
  avant elle (Q8 (3)) ?
- **AN14** — par mois de création : en attente, pertinents, cibles, SIREN, signatures neutres,
  `is_pme` nuls, articles anciens (deux définitions) : chiffres de prod de Q8 (1), (3), (4).
- **AN15** — jours de création à 10 signatures neutres ou plus : y a-t-il en prod des jours qui
  ressemblent à un lot entier neutralisé (Q8 (1)) ?
- **AN16a, AN16b** — confiance des SIREN, doublons entre flux, `entreprises_raw` : Q8 (6), (8), (9)
  en prod.
- Hors base (règle 9), questions à l'utilisateur : lignes du journal de prod de l'extracteur
  (lots en échec par jour, Q8 (1)) ; `ma:reprocess-enrichment` lancé à la main en prod (Q8 (1),
  W4) ; la clé d'Anthropic renseignée en prod (Q3).

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-annonces.sql`, sortie
`database/audit/complement-divers-annonces-prod.txt`, lancée le 2026-10-25 de 19:44:58 à 19:45:33
UTC (20:44 Paris, un dimanche), en lecture seule. Règle 8 : `ma:watch-rss` tourne à 06:30 Paris
(Q5) ; rien n'a écrit la table pendant la mesure.

- Volume et schéma (AN1a, AN1b, AN4a, AN4b) : 1590 lignes, plus grand id 25285, compteur à 25424,
  table créée le 2026-05-26 13:33:12 UTC ; 24 colonnes et 6 index, égaux à la dev.
- Par mois de création (AN14 ; mois, articles, pertinents, pertinents avec cible, avec SIREN,
  signature neutre, `is_pme` nul, publiés plus d'un an avant) : mai 266, 117, 108, 0, 15, 15, 131 ;
  juin 382, 140, 130, 20, 25, 25, 91 ; juillet 315, 106, 103, 6, 2, 14, 36 ; août 128, 43, 42, 0, 0,
  0, 22 ; septembre 263, 97, 89, 0, 6, 6, 31 ; octobre 236, 90, 81, 6, 0, 0, 45. Total : 1590
  articles, 593 pertinents, 32 à SIREN, 48 à signature neutre, 60 à `is_pme` nul (le plafond des
  lots neutres, Q8), 356 publiés plus d'un an avant leur création, 422 avant 2026.
- SIREN trouvés par jour (AN8, depuis le 2026-08-17) : 0 chaque jour jusqu'au 2026-10-18, y compris
  les 5 jours sans `bodacc:fix-naf` ; puis 1 le 2026-10-19, 3 le 10-23, 2 le 10-24, jours où
  `bodacc:fix-naf` finit entre 04:37 et 04:40 UTC, 7 à 10 min après le début de `ma:watch-rss`.
  Aucune des deux causes de Q8 (3) n'est prouvée (Q8, corrigé).
- Confiance des SIREN (AN16a) : 30 articles à 70 (21 SIREN), 1 à 83, 1 à 97. Doublons (AN16b) :
  9 articles sous deux sources, 15 titres en double, `entreprises_raw` jamais renseigné.

## Réponses de l'utilisateur et vérifications du 2026-10-26

- Journal de prod, lu avec l'accord de l'utilisateur, en lecture seule : un seul fichier,
  `laravel.log`, qui commence le 2026-10-21 à 11:00:41 (17771349 octets) ; aucun message d'échec de
  l'analyse (« Réponse Claude non-OK », « JSON invalide », « Erreur lors du batch », « Extraction
  Claude échouée ») depuis : `grep -h -o -E '^\[[0-9-]{10}[^]]*\] [a-z]+\.[A-Z]+: \[(MaNewsExtractor|MaNewsWatcherService)\] (…)' laravel.log | cut -c2-8 | sort | uniq -c`
  → vide. Les lots neutres antérieurs au 2026-10-21 ne sont plus chiffrables par le journal.
- Clé de l'API d'Anthropic (règle 9) : « normalement oui, mais peut-être que les crédits sont
  épuisés ». Mesure de prod AN14 : 0 article « en attente » sur 1590, et 236 articles analysés en
  octobre : l'analyse fonctionnait encore jusqu'au 2026-10-25.
- Reprise manuelle de l'analyse (`ma:reprocess-enrichment`) : « non », mais « la base a déjà été
  supprimée une fois par erreur, je crois » (date non dite).
- Blocage de l'Annuaire des entreprises signalé par data.gouv : « non, mais je le sais » (réponse
  ambiguë, gardée telle quelle) ; la cause de l'arrêt des SIREN reste inconnue (Q8).

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : la fenêtre lue s'arrête le 2026-10-26 à 00:00 UTC ; seul
`logs:purge` (dimanche 04:30 Paris) peut la modifier.

- Annuaire des entreprises (AN8b, journaux de `enrich:annuaire` en prod) : du 2026-09-26 au
  2026-10-17, presque aucun succès et des milliers d'attentes trop longues ou d'échecs par jour ; à
  partir du 2026-10-18, des succès ; le 2026-10-25, 0 succès sur 2343. La recherche des SIREN de la
  presse passe par la même API : sa panne tient d'abord à l'Annuaire injoignable depuis la prod, puis,
  les jours où il répond, au chevauchement avec `bodacc:fix-naf` (supposé) (Q8 (3), corrigé).

## Q10 — Aucun chantier

Aucun chantier ne s'impose. La table pèse 1.89 Mo en prod, son schéma et ses index sont ceux de la dev, et ses défauts sont dans la collecte et l'analyse (R75, R76), pas dans sa structure : `grep -P '^AN1b\tma_news|^AN4a\tma_news' database/audit/complement-divers-annonces-prod.txt` → `AN1b ma_news 2026-05-26 13:33:12 25424 1347 1.89 6` · `AN4a ma_news 24 3114187809` (empreinte égale à la dev, preuves § Mesures de production du 2026-10-25).

Si B1 applique la règle de D1c (supprimer ce qui n'est jamais écrit, comme les trois colonnes vides de `procedure_timeline`), deux ménages se présentent, sans gain de place :
- La colonne `entreprises_raw`, qu'aucune version du code n'a écrite (prod : 0 valeur le 2026-10-20 et le 2026-10-25, AN16b). Sa suppression toucherait le `$fillable` du modèle `MaNews`, que rien n'utilise ; la requête d'audit versionnée AN16b, qui échouerait si on la relançait ; la prop `ma_news` de la page Presse M&A, qui lit toutes les colonnes (`DB::table('ma_news')` sans `select`, `MaNewsRepository.php:105`) et perdrait un champ toujours nul, qu'aucun type ni composant ne lit. La migration de création reste. `git grep -n -e entreprises_raw -- app routes bootstrap config database resources tests ':!database/audit/preuves'` → `app/Models/MaNews.php:24` · `database/audit/complement-divers-annonces.sql:199` · `database/migrations/2026_05_26_000001_create_ma_news_table.php:29`, plus les deux sorties de prod.
- L'index `ma_news_source_index`, préfixe de l'index unique `uq_ma_news_source_ext (source, external_id)`, comme l'index dont la suppression est proposée pour `public_contracts`. Aucune requête ne le nomme ; le filtre par source de la page Presse M&A (`MaNewsRepository.php:111-118`) et l'`UPDATE` de `upsert()` (l. 37) peuvent passer par le préfixe de l'index unique. `grep -n -E "index|unique" database/migrations/2026_05_26_000001_create_ma_news_table.php` → `41: $table->unique(['source', 'external_id'], 'uq_ma_news_source_ext');` · `45: $table->index('source');`. `listings` porte le même doublon : `grep -P '^AN4b\tlistings\t(listings_source_idx|uq_listings)' database/audit/complement-divers-annonces-prod.txt` → `AN4b listings listings_source_idx 0 source` · `AN4b listings uq_listings_source_external 1 source,external_id`.

Préalables, pour l'un ou l'autre : aucune sauvegarde de la prod (#125 abandonnée), sans perte, la colonne étant vide partout et un index se recréant. Une migration tourne pendant la coupure de `deploy.sh` (étape 5, l. 132, après le `down` de l'étape 2 et avant la relance du scheduler à l'étape 7b, l. 168), donc sans passage de `ma:watch-rss` (06:30 Paris ; fini au plus tard à 04:31:29 UTC l'été et à 05:30:02 UTC le 2026-10-25, AN8). L'`ALTER` porte sur 1590 lignes : verrou de métadonnées bref (supposé, non mesuré). Aucun cache ne contient la colonne ni ne dépend de l'index : `ma_news.stats.v1` (1800 s, `VendeurController.php:221`), `vendeur.stats.v7` (93600 s, `VendeurRepository.php:25`, compte de la l. 66) et `admin.status.aggregates` (600 s, `AdminStatusService.php:159-161`) ne gardent que des comptes, et `deploy.sh` vide le cache à l'étape 7 (`optimize:clear`, l. 143, qui lance `cache:clear` : `grep -n "'cache' =>" vendor/laravel/framework/src/Illuminate/Foundation/Console/OptimizeClearCommand.php` → `63: 'cache' => 'cache:clear',`). Aucun test n'écrit la table : `git grep -l -e ma_news -e MaNews -- tests` → `tests/Unit/Services/MaNewsExtractorTest.php`, qui double le connecteur.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **(1) Les « jours sans `bodacc:fix-naf` » sont des jours où sa passe a été coupée par un déploiement ; la cause n'est pas inconnue, elle est probable.**
   - Fiche, Fiabilité (1) : « 0 SIREN chaque jour du 2026-08-17 au 2026-10-18, y compris les jours sans `bodacc:fix-naf` […] ; cause inconnue ». Preuves, Q8 (3) : « y compris les 5 jours où `bodacc:fix-naf` n'a pas tourné (2026-09-21, 10-04, 10-06, 10-09, 10-16), ce qui affaiblit la seconde cause ».
   - Juste : AN8 lit la fin des tâches dans `cron_runs`, qui n'inscrit une tâche de fond qu'à sa fin réelle. Une case vide veut dire « aucune fin inscrite ce jour », pas « n'a pas tourné ». `sed -n '141p' database/audit/complement-divers-annonces.sql` → `MAX(IF(command = 'bodacc:fix-naf', TIME(ran_at), NULL)) AS fin_fix_naf,` ; `grep -n -E "ScheduledBackgroundTaskFinished se déclenche|runInBackground" app/Listeners/RecordCronRun.php` → `20: *   - ScheduledBackgroundTaskFinished se déclenche à la *fin réelle* (via` · `37: if ($event instanceof ScheduledTaskFinished && ($task->runInBackground ?? false)) {`.
   - Les 5 jours sont les 5 jours d'un déploiement de prod fini pendant que la passe tournait encore la veille à la même heure. Le `down` de l'étape 2 de `deploy.sh` (l. 73) a tué la passe partie à 04:00 UTC (06:00 Paris), qui tournait donc pendant `ma:watch-rss` (04:30 UTC), comme les autres jours. Fin des déploiements, d'après l'étiquette que `deploy.yml` pose après un déploiement réussi : `git show v0.60.0 v0.61.0 v0.62.0 v0.64.0 deploy-20261016-124839 --no-patch --date=iso-strict | grep -E "^tag |^Date:"` → `v0.60.0 2026-09-21T13:39:22+00:00` · `v0.61.0 2026-10-04T09:24:31+00:00` · `v0.62.0 2026-10-06T07:32:17+00:00` · `v0.64.0 2026-10-09T09:02:16+00:00` · `deploy-20261016-124839 2026-10-16T12:48:39+00:00` (chaque étiquette suivie de la date de son commit). Fin de la passe de la veille, AN8 : `2026-09-20 16:18:48` · `2026-10-03 16:24:13` · `2026-10-05 11:27:49` · `2026-10-08 09:22:19` · `2026-10-15 14:46:14`. Étiquette posée après le déploiement : `git show 5cd585c:.github/workflows/deploy.yml | grep -n -E "needs:|^  [a-z_-]+:$"` → `10:  deploy:` · `31:  tag-release:` · `32:    needs: deploy`. Contre-épreuve : les jours de déploiement où la passe avait déjà fini gardent leur fin (déploiement du 2026-08-17 fini à 12:53:18 UTC, passe finie à 06:58:37 ; déploiement du 2026-10-22 fini à 21:23:24 UTC, passe finie à 05:41:19).
   - Le calendrier soutient alors la seconde cause, élargie. Sur les 70 jours d'AN8, la presse ne trouve de SIREN que les 3 jours où `bodacc:fix-naf` finit avant 04:45 UTC (passe de 37 à 40 min), et les annonces, qui passent par le même `SirenResolverService`, ces 3 mêmes jours seulement : `awk -F'\t' '$1=="AN8" { c = ($3=="NULL") ? "fin_non_inscrite" : (($3 < "04:45:00") ? "fin_avant_0445" : "fin_apres_0445"); jours[c]++; presse[c]+=$8; annonces[c]+=$10; if ($8>0 || $10>0) liste[c]=liste[c] " " $2 "(" $3 ")" } END { for (c in jours) print c, "jours=" jours[c], "sirens_presse=" presse[c], "sirens_annonces_sous_100=" annonces[c], "jours_a_siren:" liste[c] }' database/audit/complement-divers-annonces-prod.txt` → `fin_avant_0445 jours=3 sirens_presse=6 sirens_annonces_sous_100=8 jours_a_siren: 2026-10-19(04:39:00) 2026-10-23(04:37:43) 2026-10-24(04:40:16)` · `fin_apres_0445 jours=62 sirens_presse=0 sirens_annonces_sous_100=0` · `fin_non_inscrite jours=5 sirens_presse=0 sirens_annonces_sous_100=0`.
   - La copie de la prod dit de même depuis la réactivation de `bodacc:fix-naf`. Requête du relevé B (preuves Q8 (3), l. 478) rejouée sur dev avec le seuil `04:45:00`, `COALESCE(…, 0)` et `ran_at >= '2026-06-07'` → `copie_prod 0 64 0 2026-06-07 2026-08-17` · `copie_prod 1 8 16 2026-06-26 2026-07-03` · `dev 0 2 11` · `dev 1 10 50`. Avant la réactivation, sans passe du tout, la copie trouve 10 SIREN (dev, `SELECT DATE(siren_resolved_at), COUNT(*) FROM ma_news WHERE siren_resolved_at < '2026-08-17 15:00:00' GROUP BY 1` → `2026-06-04 2` · `2026-06-05 6` · `2026-06-06 2`). Bilan de la prod : 0 SIREN en 130 jours de passe longue ou coupée, 22 en 11 jours de passe courte. `bodacc:fix-naf` interroge la même API (`grep -n "AnnuaireEntreprisesConnector()" app/Console/Commands/FixBodaccNafCommand.php` → `221: $connector = new AnnuaireEntreprisesConnector();`) jusqu'à 5000 fois (`bootstrap/app.php:207`, `--api-limit=5000`), et le code l'appelle déjà « principal suspect du ban » de juin (`bootstrap/app.php:202`). La dev, d'une autre adresse, trouve même les jours de passe longue (`dev 0 2 11`) : effet propre à la prod.
   - Correction proposée : texte commun avec l'erreur 2. Dans les preuves, retirer « ce qui affaiblit la seconde cause » et écrire les 5 jours « passe coupée par le déploiement du jour ».

2. **(1) La recherche s'arrête le 2026-07-04, pas le 2026-08-17 ; le chiffre de dev ne couvre pas la période qu'il suit.**
   - Fiche : « 0 SIREN chaque jour du 2026-08-17 au 2026-10-18 […], puis 6 du 2026-10-19 au 2026-10-24 (dev : 64) ».
   - Juste : la copie de la prod n'a plus aucun SIREN après le 2026-07-03 (26 en tout), et la prod n'en compte que 27 le 2026-10-20, le dernier du 2026-10-19 : aucun du 2026-07-04 au 2026-10-18, soit 107 jours. Le 64 de dev couvre du 2026-08-18 au 2026-10-25 ; sur les deux fenêtres de la fiche, la dev en a 37 puis 24. Dev : `SELECT DATE(siren_resolved_at) jour, COUNT(*) FROM ma_news WHERE siren_resolved_at < '2026-08-17 15:00:00' GROUP BY jour ORDER BY jour` → … `2026-07-02 2` · `2026-07-03 1` (dernière ligne) ; prod : `grep -P '^ma_news\t' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"siren":[0-9]+|"siren_resolved_at":\[[^]]*\]'` → `"siren":27` · `"siren_resolved_at":["2026-06-04 04:30:14","2026-10-19 04:30:07"]` ; dev, à 09:00 UTC : `SELECT SUM(siren_resolved_at >= '2026-08-17' AND siren_resolved_at < '2026-10-19'), SUM(siren_resolved_at >= '2026-10-19' AND siren_resolved_at < '2026-10-25'), SUM(siren_resolved_at >= '2026-08-17') FROM ma_news WHERE siren IS NOT NULL` → `37 24 66`.
   - Correction proposée (erreurs 1 et 2) : « (1) Recherche des SIREN quasi arrêtée en prod depuis le 2026-07-04 : aucun SIREN du 2026-07-04 au 2026-10-18 (copie de la prod, puis mesure AN8 ; dev : 37 du 2026-08-17 au 2026-10-18), puis 6 les 2026-10-19, 10-23 et 10-24 (dev : 24). Cause probable, non prouvée : l'Annuaire ne sert pas l'adresse de la prod la plupart des jours. Les seuls jours à SIREN sont ceux où `bodacc:fix-naf`, qui l'interroge jusqu'à 5000 fois chaque matin, finit avant 04:45 UTC : 22 SIREN en 11 jours, 0 en 130 jours de passe plus longue ou coupée par un déploiement ; les annonces, qui passent par le même résolveur, suivent ce calendrier. Aucune reprise des articles manqués — R76. »

3. **(3) Le journal de prod ne couvre pas le passage du 2026-10-21.**
   - Fiche : « aucun échec dans le journal du 2026-10-21 au 2026-10-26 ».
   - Juste : le journal de prod commence le 2026-10-21 à 11:00:41 UTC, après le passage de ce jour, fini à 04:30:25 UTC : il couvre les passages du 2026-10-22 au 2026-10-25, et celui du 2026-10-26 s'il a été lu après 05:30 UTC (heure de lecture non dite). `sed -n 619,620p database/audit/preuves/ma_news.md` → « `laravel.log`, qui commence le 2026-10-21 à 11:00:41 » ; `awk -F'\t' '$1=="AN8" && $2=="2026-10-21" {print $2, $4}' database/audit/complement-divers-annonces-prod.txt` → `2026-10-21 04:30:25`.
   - Correction proposée : « aucun échec dans le journal de prod, qui couvre les passages du 2026-10-22 au 2026-10-25 ».

4. **Un passage de prod en échec, le 2026-10-20, absent de la fiche et des preuves.**
   - Fiche, (3) : « le passage reste `success` » (vrai pour un lot Claude en échec) ; preuves Q5 : « aucun échec inscrit » (copie et dev seulement).
   - Juste : `ma:watch-rss` a fini en échec en prod le 2026-10-20 à 04:30:08 UTC, avec 5 articles créés ce jour-là ; cause inconnue (sortie jetée, journal de prod commencé le lendemain). Un passage n'échoue que sur un flux illisible, un `upsert`, une exception de l'extraction ou de `markProcessed` : `grep -n -E "errors'\]\+\+" app/Services/MaNews/MaNewsWatcherService.php` → `123` · `147` · `285` · `326`. `awk -F'\t' '$1=="AN8" && $12 ~ /watch-rss=failed/ {print $2, $4, $7}' database/audit/complement-divers-annonces-prod.txt` → `2026-10-20 04:30:08 5` ; `grep -n "ma:watch-rss" database/audit/complement-divers-technique-prod.txt` → `48:TR2 ma:watch-rss failed 1 0 1 2026-10-20 04:30:08 2026-10-20 04:30:08` · `49:TR2 ma:watch-rss success 68 0 68 …` ; la fiche `cron_runs` l'a relevé : `sed -n 600p database/audit/preuves/cron_runs.md` → « `ma:watch-rss` : 1 `failed` le 2026-10-20 ».
   - Correction proposée : ajouter à (3) « un passage de prod en échec, le 2026-10-20, cause inconnue (sortie jetée) — R17 ».

5. **« Lue par » incomplet : tableau de bord du module Vendeur et page Admin.**
   - Fiche : « Lue par : page Presse M&A (`/module-vendeur/presse-ma`), page Analyse (`ma_news_stats`, sans cache), fiche vendeur (5 articles du SIREN) ».
   - Juste : la commande même de la fiche rend deux lecteurs de plus, que les preuves décrivent (Q4, R4 et R5) : le tableau de bord `/module-vendeur` (tuile « Articles presse M&A », compte des pertinents, cache `vendeur.stats.v7` de 93600 s) et la page Admin (trois tuiles, cache `admin.status.aggregates` de 600 s). Les articles anciens de (2) gonflent aussi ces tuiles (preuves Q9). `git grep -n -e ma_news -e MaNewsRepository -e ma_news_mentions -- app resources/js | grep -E "VendeurRepository.php:66:|AdminStatusService.php:(159|203):"` → `app/Repository/VendeurRepository.php:66: SELECT 'presse_ma', COUNT(*) FROM ma_news WHERE is_relevant = 1` · `app/Services/AdminStatusService.php:159: UNION ALL SELECT 'ma_news', COUNT(*) FROM ma_news` · `app/Services/AdminStatusService.php:203: ['table' => 'ma_news', 'label' => 'Articles presse M&A', …]` ; `git grep -n nb_presse_ma -- resources/js` → `resources/js/pages/ModuleVendeur/Dashboard.tsx:293: {fmt(stats.nb_presse_ma)}`.
   - Correction proposée : ajouter « tableau de bord du module (tuile « Articles presse M&A », cache `vendeur.stats.v7`), page Admin (trois comptes, cache `admin.status.aggregates`) ».


### Doutes

1. **Les 627 échecs du résolveur du journal de prod viennent peut-être aussi de la presse.** Les preuves de `listings` comptent 627 lignes « SirenResolverService: échec résolution » dans le journal de prod, depuis le 2026-10-21 (`sed -n 851p database/audit/preuves/listings.md` → ``grep -c "SirenResolverService: échec résolution"` → `627` ``). Ce message est celui du résolveur partagé, qui ne journalise que ses exceptions, dont le délai de 8 s (`SirenResolverService.php:46`, `:67-72`) ; la fiche `ma_news` dit seulement qu'une réponse refusée n'est pas journalisée. Leur répartition par heure (04:30 et 05:30 UTC pour la presse, 05:00 et 06:00 UTC pour les annonces) dirait si la presse tombe en délai les jours sans SIREN (2026-10-22, 10-25) et pas les 2026-10-23 et 10-24. Fait hors base (règle 9) : lecture du journal à demander à l'utilisateur, comptes par heure seulement, sans les noms cherchés.
2. **SIREN de presse au seuil.** 30 des 32 SIREN de prod sont à la confiance de 70, le seuil d'acceptation, et 3 seulement ont une ville : nom identique trouvé par une recherche nationale, sans commune concordante ; des homonymes sont possibles (supposé, preuves Q8 (8), noms non comparés). La fiche n'en dit rien. `grep -P '^AN16a' database/audit/complement-divers-annonces-prod.txt` → `AN16a 70 30 3 21` · `AN16a 83 1 1 1` · `AN16a 97 1 1 1`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### ma_news$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : les 5 jours sont des passes coupées par un déploiement ; cause prouvée en partie par AN8b).
2. Corrigée dans la fiche (Fiabilité (1) : arrêt depuis le 2026-07-04, chiffres de dev sur la même fenêtre).
3. Corrigée dans la fiche (Fiabilité (3) : le journal couvre les passages du 2026-10-22 au 2026-10-25).
4. Corrigée dans la fiche (Fiabilité (4) : passage en échec du 2026-10-20, R17).
5. Corrigée dans la fiche (Lue par : tableau de bord du module et page Admin).

## Écarts A/B tranchés par la fusion (2026-10-25)

- Écart A/B tranché : A, 25 colonnes / B, 24 → 24, en dev comme en prod (Q1),
  `echo "SELECT table_name, COUNT(*) colonnes, … FROM information_schema.columns …" | $DB` et `awk … $R`, `ma_news 24`.
- Écart A/B tranché : A, articles anciens = 324 publiés plus d'un an avant leur collecte (183
  pertinents) / B, 387 publiés avant 2026 (227 pertinents) → les deux sont justes, chacun pour sa
  définition ; AN14 mesure les deux (Q8 (4)), requête des articles anciens, ligne `NULL 1263 478 324 183 387 227 38`.
- Écart A/B tranché : A, cause supposée de l'arrêt des SIREN = refus général de l'Annuaire envers la
  prod / B, refus quand `bodacc:fix-naf` appelle la même API au même moment → cause inconnue, les
  deux restent supposées ; les 173382 succès Annuaire d'octobre affaiblissent la première pour
  octobre, la dev qui trouve malgré le chevauchement affaiblit la seconde ; AN8 départagera
  (Q8 (3)), `sed -n '903,904p;911,912p' $N` et la requête de B rejouée, `copie_prod 0 65 1 … · copie_prod 1 11 25 …`.
- Écart A/B tranché : A, les lignes anciennes ont été écrites par le code d'aujourd'hui / B, supposé,
  date de déploiement non lue → supposé ; de plus, la clé d'Anthropic n'a été déclarée qu'après le
  premier article de prod (Q6), `git log -1 --format='%h %ad' --date=iso d1aa6a9`, `2026-05-26 23:43:26 +0200`.
- Écart A/B tranché : A, rythme d'environ 170 identifiants par passage / B, de 130 à 190 → de 128 à
  191 (Q7), requête des identifiants par jour, `… 191 … 128`.
- Écart A/B tranché : A, lots en échec : non OK, JSON illisible, exception, moins d'éléments / B, les
  mêmes, plus l'élément non tableau et la réponse coupée (`stop_reason` non lu) → B, reprouvé (Q3),
  `grep -n -E "neutralResults\(|…" app/Services/MaNews/MaNewsExtractor.php` (`120: return $this->neutralResults(1)[0];`) et `git grep -n -i -E 'stop_reason|max_tokens' …` (aucun `stop_reason`).
- Écart A/B tranché : A, la reprise manuelle remet `is_pme` à nul sur un lot en échec / B, rien → A,
  et aussi `pays_acheteur` (Q3, W4), `grep -n -A16 'function updateEnrichmentOnly' …`, `'is_pme' => $is_pme, 'pays_acheteur' => $pays_acheteur,`.
- Écart A/B tranché : A, rien / B, `$casts` sans `is_pme` → retenu (Q2), `grep -v … app/Models/MaNews.php`.
- Écart A/B tranché : A, rien / B, 86 des 90 SIREN à 70, 68 distincts, 31 articles de vendeurs
  potentiels → retenu, reprouvé (Q8 (8)), requête de confiance, `70 86 11 … · 68 31 30`.
- Écart A/B tranché : A, rien / B, longueurs maximales des champs extraits → retenu, reprouvé
  (Q8 (10)), `48 59 20 21 22 19 270 511 32`.
- Écart A/B tranché : A, 10 titres en double / B, 9 `external_id` sous deux sources et 10 titres
  (2 lignes pertinentes) → les deux, reprouvés (Q8 (9)), `9 18 · 10 20 9 2`.
- Écart A/B tranché : A, commentaire de `bootstrap/app.php:438` contredit / B, rien → retenu (Q8 (11)),
  `sed -n 438p bootstrap/app.php` et AN14 (mai : 0 SIREN).
- Écart A/B tranché : A, décalage des résultats par position, supposé / B, rien → retenu, supposé
  (Q3, Q8 (2)), `sed -n '86,89p' app/Services/MaNews/MaNewsExtractor.php`.
- Écart A/B tranché : A, rien / B, 24 lots de dev, de 108 à 1004 jetons, aucun avertissement →
  retenu, reprouvé sur les seules lignes `local` (les lignes `testing` des tests descendent à 25
  jetons) (Q5), `grep -E 'local\.INFO: …' $L | … | sed -n '1p;$p'`, `108 · 1004`.
- Écart A/B tranché : A, 15 signatures neutres le 2026-10-04 en dev / B, de même, réparties 7 Google
  News M&A et 8 La Tribune → les deux, la répartition reprouvée (Q8 (1)), requête par source du
  2026-10-04 (18:43), `google_news_ma 16 7 · latribune 20 8`.
- Écart A/B tranché : A, le cache de prod ne portait aucune clé `ma_news.*` ni `vendeur.*` / B, de même
  → les deux, et `admin.status.aggregates`, en cache, porte les comptes de la table (Q5), `cut -f1 $X`.
