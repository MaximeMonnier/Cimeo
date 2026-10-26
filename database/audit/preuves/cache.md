# cache

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevé A (requêtes de dev du 2026-10-25 de 10:41 à 11:11 UTC, citations revérifiées vers
13:45 UTC) et relevé B (10:44 à 11:14 UTC, relecture achevée à 13:49 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:15 à 16:05 UTC, puis de 18:40 à 18:55
UTC après une coupure, heure donnée avec chaque
extrait (« A », « B » : citation du relevé, commande et sortie reprises telles quelles). `$DB` =
`{ echo 'SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$C` = `database/audit/complement-divers-prod.txt`, sortie de
`database/audit/complement-divers.sql`, lancée en prod le dimanche 2026-10-25 vers 10:36 UTC (11:36
Paris) et versée par le commit `0f4e8a4` à 10:36:25 UTC ; `$R` =
`database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, 2026-10-20 à 08:16 UTC) ; `$T` =
`database/audit/complement-scores-relecture-prod.txt` (M18b, 2026-10-25 de 03:52 à 03:54 UTC). Dev
de la même requête que `$C` : `$Cd` = `complement-divers-dev-2026-10-25-1032UTC.txt`, sortie de
10:32 UTC gardée hors dépôt. Une forme est la clé, empreintes et nombres remplacés par `#`, coupée
au premier `_` puis au deuxième `.` ; en prod elle garde le préfixe `laravel-cache-`, absent en dev
(Q2). Dates de déploiement : repères que le workflow pose à la fin de chaque déploiement automatique
réussi (`v0.N.0`, puis `deploy-*`, heure UTC ; `.github/workflows/deploy.yml`). Heures en UTC, sauf
« Paris » ; `expiration` compte des secondes depuis 1970, le fuseau n'y joue pas ; Paris est à
UTC+1 depuis le 2026-10-25 à 01:00 UTC. Un chiffre de dev est marqué « dev ». Aucune valeur du
cache, aucune clé entière qui contienne une adresse ou une IP, aucun jeton ne sort ici. Commandes
lancées depuis la racine du dépôt.

## Q1 — Schéma

- 3 colonnes : `key varchar(255)` clé primaire, `value mediumtext` (16777215 octets au plus),
  `expiration int` signé (secondes depuis 1970, plafond en 2038) ; aucun autre index, donc aucun sur
  `expiration` ; aucun défaut. Migration du premier commit, jamais modifiée, qui crée aussi
  `cache_locks` ; lot 1 en dev. Table recréée par la restauration de dev le 2026-08-17 à 15:07:23.
  `echo "SHOW CREATE TABLE cache\G" | $DB` ; `git log --follow --format='%h %ad %s' --date=short -- database/migrations/0001_01_01_000001_create_cache_table.php` (A et B) ;
  requête de mesure regroupée, lignes TS2 et TS3 (fusion, 15:47)
  ```
  `key` varchar(255) … NOT NULL, `value` mediumtext … NOT NULL, `expiration` int NOT NULL, PRIMARY KEY (`key`)
  7de3b2a 2025-11-25 first
  TS2	cache	PRIMARY	0	key
  TS3	cache	60922	1057177600	0	6291456	NULL	2026-08-17 15:07:23
  ```
- Plafonds sans effet aujourd'hui : plus grosse valeur de dev 10037090 octets (clé morte, Q6), sous
  les 16777215 ; aucun `forever` dans le code, seul cas qui buterait sur 2038.
  `echo "SELECT REGEXP_REPLACE(REGEXP_REPLACE(\`key\`, '[0-9a-f]{32,}', 'H'), '[0-9]+', 'N') structure, LENGTH(value) octets, FROM_UNIXTIME(expiration) expiration_utc FROM cache ORDER BY LENGTH(value) DESC LIMIT 3;" | $DB` (fusion, 15:40) ;
  `git grep -n -i -E "forever|rememberForever" -- app config routes` (fusion, 15:44)
  ```
  vendeur.acquereurs_all_vN_N_H	10037090	2026-10-08 11:00:05
  vendeur.acquereurs_all_vN_N_H	9924785	2026-10-08 11:00:02
  vendeur.listings_map_items.vN	712815	2026-10-13 10:34:26
  (aucune sortie)
  ```
- Prod : mêmes 3 colonnes ; sur disque (données et index), 149.44 Mo pour 10447 lignes le
  2026-10-20, 122159104 octets pour 9083 lignes le 2026-10-25, dont `table_rows` 6994, estimation
  d'InnoDB. Index de prod non mesurés (TS2).
  `grep -n '^cache\s' $R` ; `grep -E '^(total|table_sur_disque)' $C` (B)
  ```
  6:cache	{"lignes":10447,"taille_mo":149.44,"colonnes":{"key":10447,"value":10447,"expiration":10447},"dates":{}}
  total	9083	64536073	8186
  table_sur_disque	6994	122159104	NULL
  ```

## Q2 — Modèle (le store)

- Aucun modèle Eloquent : le store `database` de Laravel 12.70.1 (`Illuminate\Cache\DatabaseStore`),
  store par défaut, table `cache`, verrous dans `cache_locks` ; seul store partagé entre `app`,
  `scheduler` et `queue` (`CLAUDE.md`). Les tests tournent avec le store `array` et ne touchent pas la
  table.
  `grep -n -E "'default' =>|'prefix' =>|'table' => env\('DB_CACHE_TABLE'|'lock_table'" config/cache.php` ; `git grep -n -E 'CACHE_STORE|cache' -- phpunit.xml` (B)
  ```
  18:    'default' => env('CACHE_STORE', 'database'),   45:            'table' => env('DB_CACHE_TABLE', 'cache'),   47:            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
  115:    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-cache-'),
  phpunit.xml:25:        <env name="CACHE_STORE" value="array"/>
  ```
- Comportement du store : écriture par `upsert` sur `key`, valeur passée par `serialize()` ; lecture
  par `many()`, qui écarte et supprime les lignes expirées des seules clés lues ; `flush()` vide toute
  la table ; aucun ramasse-miettes (la loterie de `DatabaseLock` ne purge que `cache_locks`), et
  `cache:prune-stale-tags` n'agit que pour Redis. Une ligne expirée ne part donc que si sa clé est
  relue, oubliée (`Cache::forget`) ou si tout le cache est vidé.
  `sed -n '147,156p;431,435p' vendor/laravel/framework/src/Illuminate/Cache/DatabaseStore.php` ;
  `grep -n -i -E 'prune|lottery|garbage' …/DatabaseStore.php …/DatabaseLock.php …/CacheManager.php …/Console/PruneStaleTagsCommand.php` (A) ;
  `sed -n 105,240p` et `sed -n 365,440p vendor/laravel/framework/src/Illuminate/Cache/DatabaseStore.php` (B, extraits)
  ```
  [$values, $expired] = $values->partition(function ($cache) use ($currentTime) { return $cache->expiration > $currentTime; }); if ($expired->isNotEmpty()) { $this->forgetManyIfExpired(…
  return $this->table()->upsert($serializedValues, 'key') > 0;
  public function flush() { $this->table()->delete(); return true; }
  DatabaseLock.php:93: if (… random_int(1, $this->lottery[1]) <= $this->lottery[0]) { · :94: $this->pruneExpiredLocks();
  PruneStaleTagsCommand.php:25: 'Prune stale cache tags from the cache (Redis only)'
  ```
- **Préfixe différent entre dev et prod.** Dev : préfixe vide, alors que le nom d'application vaut
  « Cimeo » (le défaut donnerait `cimeo-cache-`) : `CACHE_PREFIX` y est donc défini vide (supposé :
  dans `.env`, non lu) ; aucun cache de configuration en dev. Prod : `laravel-cache-` (les 15 formes
  de `$C`), soit le défaut avec `APP_NAME` absent : `docker-compose.prod.yml` ne déclare ni
  `APP_NAME`, ni `CACHE_PREFIX`, ni fichier d'environnement, `.env` n'entre pas dans l'image et le
  Dockerfile de prod ne pose que `VITE_GOOGLE_MAPS_API_KEY` ; les trois conteneurs ont donc le même
  préfixe (déduit du code, confirmé par la forme des clés ; à confirmer par l'utilisateur, règle 9).
  Sans effet sur le cache : chaque base a sa table, et un vidage efface toutes les lignes quel que
  soit leur préfixe ; les formes de `$C` et de `$Cd` se comparent préfixe retiré.
  `docker compose exec -T app php artisan config:show cache.prefix` ; `docker compose exec -T app php artisan config:show app.name` ; `ls -la bootstrap/cache/` (A et B ; lecture permise par l'utilisateur le 2026-10-25) ;
  `grep -n -c -E 'APP_NAME|CACHE_PREFIX' docker-compose.prod.yml` ; `grep -n -c 'env_file' docker-compose.prod.yml` ;
  `grep -n -x -E '\.env|\.env\..*' .dockerignore` ; `grep -n -E '^\s*(ENV|ARG)\b' docker/Dockerfile.prod` (fusion, 15:50-15:51)
  ```
  cache.prefix ...............................................................   (vide)
  app.name ............................................................. Cimeo
  .gitignore · packages.php · services.php   (pas de config.php)
  0
  0
  6:.env · 7:.env.example
  17:ARG VITE_GOOGLE_MAPS_API_KEY · 18:ENV VITE_GOOGLE_MAPS_API_KEY=$VITE_GOOGLE_MAPS_API_KEY
  ```
- Les verrous du planificateur (`withoutOverlapping`) vont dans `cache_locks`, pas ici : le store
  `database` fournit des verrous, que le mutex préfère. Un verrou n'existe que pendant sa tâche : une
  ligne `framework/schedule-<sha1>` à 11:04:06 (A, passage de 11:04 de `admin:warm-status`), aucune
  à 15:46 (fusion).
  `grep -n -E 'shouldUseLocks\(\$this|->lock\(|->add\(' vendor/laravel/framework/src/Illuminate/Console/Scheduling/CacheEventMutex.php` (B) ;
  `echo "SELECT REGEXP_REPLACE(\`key\`, '[0-9a-f]{40}', '<sha1>') forme, FROM_UNIXTIME(expiration) expiration_utc, NOW() FROM cache_locks;" | $DB` (A, 11:04 ; fusion, 15:46)
  ```
  43:        if ($this->shouldUseLocks($this->cache->store($this->store)->getStore())) {   45:                ->lock($event->mutexName(), $event->expiresAt * 60)
  framework/schedule-<sha1>	2026-10-25 11:09:00	2026-10-25 11:04:06   (A)
  (vide)   (fusion)
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -E "Cache::[a-zA-Z]+\(|cache\(\)->|RateLimiter::|throttle:" -- app routes bootstrap config | cut -c1-200`
(A) ; `git grep -n -E 'RateLimiter|HasCaching|LaravelCacheDriver' -- app routes config bootstrap` (B).

- W1 — **réponses HTTP gardées par Saloon** (`saloonphp/cache-plugin` v3.3.0, depuis `c2dca88`,
  2025-11-30) : seuls `InseeConnector` et `BodaccConnector` ont `HasCaching`, store par défaut,
  86400 s. Clé : empreinte sha256 du JSON de la classe de la requête, de l'URL, de la query et des
  en-têtes (dont la clé d'API INSEE, `InseeConnector.php:37`), 64 caractères hexadécimaux sans aucun
  texte : la forme `#`. Seuls les `GET` et `OPTIONS`, seules les réponses qui ne sont pas en échec.
  Valeur : la réponse entière (statut, en-têtes, corps JSON), sérialisée par Saloon puis par Laravel.
  `git grep -n -E 'HasCaching|LaravelCacheDriver|cacheExpiryInSeconds' -- app | cut -c1-150` ;
  `grep -n -E 'X-INSEE|env\(|return 86400|function defaultHeaders' app/Http/Integrations/Insee/InseeConnector.php` ;
  `grep -n -v -E '^\s*(\*|/\*\*|\*/|//)' vendor/saloonphp/cache-plugin/src/Helpers/CacheKeyHelper.php | grep -E 'headers|compact|sha256'` ;
  `grep -n -E 'failed\(\)|Method::GET' vendor/saloonphp/cache-plugin/src/Http/Middleware/CacheRecorderMiddleware.php vendor/saloonphp/cache-plugin/src/Traits/HasCaching.php` (fusion, 15:45-15:51) ;
  `grep -n -A3 '"name": "saloonphp/cache-plugin"' vendor/composer/installed.json | head -4` (A)
  ```
  app/Http/Integrations/Bodacc/BodaccConnector.php:15: use HasCaching; · :20: return new LaravelCacheDriver($store); · :23: public function cacheExpiryInSeconds(): int
  app/Http/Integrations/Insee/InseeConnector.php:16: use HasCaching; · :21: return new LaravelCacheDriver($store); · :24: public function cacheExpiryInSeconds(): int
  26:        return 86400; · 34:    protected function defaultHeaders(): array · 37:            'X-INSEE-Api-Key-Integration' => env('INSEE_API_KEY'),
  21:        $headers = $pendingRequest->headers()->all(); · 23:        return json_encode(compact('className', 'requestUrl', 'query', 'headers'), JSON_THROW_ON_ERROR);
  33:        return hash('sha256', $cacheKey ?? static::create($pendingRequest));
  HasCaching.php:154:        return [Method::GET, Method::OPTIONS]; · CacheRecorderMiddleware.php:34:        if ($response->failed()) {
  6573-            "version": "v3.3.0",
  ```
  Appelants. INSEE `GET /siren/{siren}` : `InseeService::fetch` ← `BodaccScanService::enrichWithSirene`
  (`bodacc:enrich-sirene` ×3, `bodacc:reenrich-cession-naf`, et `bodacc:scan-year` par
  `enrichLastBatch`), qui renvoie aussitôt la même requête pour le JSON brut, servie par ce cache ;
  `CompanyAggregator::fetch` ← `CompanySynchronizer::sync` (`bodacc:scan`, `SyncCompanyJob` mis en file
  par la fiche entreprise et la recherche, enrichissement vendeur), `CompanyController::showApi`,
  `GET /insee/{siren}`. BODACC `GET /records/1.0/search/` : `BodaccScanner` (`bodacc:scan`, requête
  datée `dateparution >= aujourd'hui − n jours` : une clé neuve chaque jour) et `BodaccService::fetch`
  (agrégateur, `GET /bodacc/{siren}`). Le scan annuel passe par `BodaccScanConnector`, sans cache. Les
  routes `/insee` et `/bodacc` sont sous `auth`. Le commentaire de `bootstrap/app.php:266-268` prête
  ce cache de 24 h à `InseeService`, qui n'en a pas : c'est celui du connecteur.
  `sed -n 429,433p app/Services/BodaccScanService.php` ; `sed -n 17,20p app/Services/Company/CompanyAggregator.php` ; `sed -n 62,79p app/Services/Bodacc/BodaccScanner.php | grep -E 'subDays|dateparution'` (A) ;
  `sed -n 400,412p app/Console/Commands/BodaccScanYearCommand.php | grep -n -E 'function|enrichWithSirene'` ;
  `git grep -n -E "SyncCompanyJob::dispatch|dispatch\(new SyncCompanyJob|ShouldQueue" -- app | cut -c1-150` ;
  `git grep -n -E "insee\.php|bodacc\.php|company\.php|module_[a-z_]+\.php" -- routes bootstrap app/Providers` ; `grep -n -E "^\}\);|^Route::|require" routes/web.php | head -20` (fusion, 15:45-15:49) ;
  `sed -n 8,14p app/Http/Integrations/Bodacc/BodaccScanConnector.php` (A) ; `sed -n 16,25p app/Services/Insee/InseeService.php` (B)
  ```
  $dto = $this->inseeService->fetch($siren); // Appel raw via InseeConnector pour sirene_raw (servi du cache 24h si InseeService a déjà appelé) $rawResponse = $this->inseeConnector->send(new GetInseeSirene($siren));
  public function fetch(string $siren): CompanyDto { $inseeDto = $this->insee->fetch($siren); $bodaccDto = $this->bodacc->fetch($siren);
  $startDate = now()->subDays($days)->format('Y-m-d'); · $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";
  3:    private function enrichLastBatch(BodaccScanService $service, int $year, string $scanType): void · 13:            $service->enrichWithSirene($siren);
  app/Http/Controllers/Company/CompanyController.php:133: dispatch(new SyncCompanyJob($siren)); · CompanyLookupController.php:115: SyncCompanyJob::dispatch($siren); · app/Jobs/SyncCompanyJob.php:13: class SyncCompanyJob implements ShouldQueue
  routes/web.php:66:    require __DIR__.'/insee.php'; · :67:    require __DIR__.'/bodacc.php';
  14:Route::middleware('auth')->group(function () { · … · 73:});
  * Connecteur BODACC dédié au scan annuel — sans cache. … mettre en cache chaque page retarderait les mises à jour et bloquerait les retries sur réponse vide.
  ```
- W2 — **réchauffages planifiés** (`Cache::forget` puis recalcul) ; l'étape 7c de `deploy.sh` les
  relance tous après chaque vidage :
  `admin:warm-status` (4 min) : `admin.status.aggregates`, 600 s ; `dashboard:warm` (30 min) :
  `dashboard.stats`, `dashboard.top_opportunities_v2`, 5400 s ; `analytics:warm` (30 min) :
  `analytics.index`, `analytics.top_opportunities_v2`, `analytics.timeline.v1.{6,12,24}`, 5400 s, et
  `analytics.top_naf_codes.v4`, 3600 s ; `carte:warm` (30 min) : `carte.opportunites_dept_famille.v4`,
  `carte.vendeurs_dept_famille.v4`, `carte.freshness_reprises.v1`, `carte.freshness_vendeur.v2`,
  5400 s ; `cessions:warm-analyse` (11:45 Paris), pour chacune des 6 années réchauffées (0 et 2022 à
  2026) : `analyse_sectorielle.v12.<md5>` et `analyse_secteurs.v1.<md5>`, 93600 s, et au passage les
  caches internes `naf_codes_v3_…` et `age_dirigeants_v3_…`, 1800 s ; `cessions:warm-marche` (11:50
  Paris), par année : `module_cessions_synthese.v4.{a}`, `module_cessions_synthese_carte.v4.{a}`
  (93600 s), `module_cessions_top_acquereurs_volume.v2.{a}_10` (3600 s), puis
  `…comparaison_years.v4`, `…comparaison_allyears.v4`, `…comparaison_pair.v4.{a}_{b}` (93600 s).
  `grep -n -E "const (TTL_SHORT|TTL_MEDIUM|DASHBOARD_TTL|ANALYTICS_TTL|CARTE_TTL|VENDEUR_REBUILD_TTL|ENTREPRISES_ACTIVES_TTL)" app/Support/CacheKeys.php` (A) ;
  `sed -n 31,48p app/Console/Commands/WarmMarcheCommand.php` ; `grep -n -E 'const (ANALYSE_CACHE_TTL|MARCHE_CACHE_TTL)|FIRST_SCAN_YEAR =' app/Repository/CessionsRepository.php` (B) ;
  `grep -n -E 'Cache::remember\(\$cacheKey, 1800' app/Repository/CessionsRepository.php` (fusion, 15:52) ; outil Read sur `deploy.sh`, l. 172-190
  ```
  245: TTL_SHORT = 1800 · 247: TTL_MEDIUM = 3600 · 249: DASHBOARD_TTL = 5400 · 251: ANALYTICS_TTL = 5400 · 253: CARTE_TTL = 5400 · 256: VENDEUR_REBUILD_TTL = 93600 · 259: ENTREPRISES_ACTIVES_TTL = 86400
  Cache::forget(CacheKeys::cessionsSynthese($year)); Cache::forget(CacheKeys::cessionsSyntheseCarte($year)); Cache::forget(CacheKeys::cessionsTopAcquereursVolume($year, 10));
  36:    public const ANALYSE_CACHE_TTL = 93600;   744:    public const MARCHE_CACHE_TTL = 93600;   1252:    public const FIRST_SCAN_YEAR = 2022;
  339, 396, 487, 615: return Cache::remember($cacheKey, 1800, …
  180: WARMS=$(printf '%s\n' "$COMMANDES" | awk '{print $1}' | grep -E ':warm(-|$)' || true)
  ```
- W3 — **clés écrites seulement par une visite**, au premier appel à froid : module Vendeur
  (`vendeur.*`, 93600, 3600 ou 1800 s, sans réchauffage depuis le retrait de
  `vendeur:warm-acquereurs`), dont `vendeur.plan_cession_by_dept.v2` (prop `planCessionByDept` de `/`,
  1800 s, oubliée par aucun code) ; `opportunities.stats` (1800 s) ; `ma_news.stats.v1` (1800 s) ;
  `module_cessions_stats_{a}` et `…monthly_{a}` (3600 s), `…vue_ensemble_{a}` (600 s) ;
  `carte.actives_count.v1.<md5>` et `entreprises_actives.*` (86400 s) ;
  `analytics.companies_map.v2.<md5>` et `vendeur.companies_map.v3.<md5>` (3600 s) ;
  `signaux_precession_v6_…` et `acquereurs_v4_…` (1800 s).
  `sed -n 236p app/Http/Controllers/CarteController.php` (B) ;
  `git grep -n -E "VENDEUR_PLAN_CESSION_BY_DEPT|OPPORTUNITIES_STATS|ENTREPRISES_ACTIVES" -- app | cut -c1-160` ;
  `git grep -n -E "ma_news\.stats|companies_map\.v|signaux_precession_v|acquereurs_v4_|plan_cession_by_dept|module_cessions_vue_ensemble" -- app | cut -c1-170` ;
  `grep -n -E 'Cache::remember' app/Http/Controllers/ModuleCessions/StatsController.php` (fusion, 15:41-16:04, extraits)
  ```
  'planCessionByDept' => $this->vendeurRepository->getPlanCessionByDept(),
  VendeurRepository.php:1268: return Cache::remember(CacheKeys::VENDEUR_PLAN_CESSION_BY_DEPT, CacheKeys::TTL_SHORT, …   (seule autre mention : CacheKeys.php:134)
  CacheKeys.php:237: self::OPPORTUNITIES_STATS,   (liste ALL_SCORE_DEPENDENT, oubliée par les commandes de scores) · CarteController.php:616: CacheKeys::ENTREPRISES_ACTIVES_TTL,
  CacheKeys.php:38: 'analytics.companies_map.v2.' · :119: 'vendeur.companies_map.v3.' · :138: MA_NEWS_STATS = 'ma_news.stats.v1' · :207: "signaux_precession_v6_…" · :212: "acquereurs_v4_…" · :227: "module_cessions_vue_ensemble_{$year}"
  35: Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, … · 87: Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, … · 165: Cache::remember(CacheKeys::cessionsVueEnsemble($year), 600, …
  ```
- W4 — **jetons d'accès** : `inpi_jwt_token` (82800 s), gardé seulement après une connexion INPI
  réussie, par `bodacc:enrich-inpi` (05:00 Paris) et les boutons INPI, oublié sur un refus 401.
  `dila_oauth_token` (3300 s) n'est jamais écrit : `LegifranceService` crée le connecteur, mais aucune
  de ses méthodes qui appellent l'API (`getArticle`, `getTexteComplet`, `search` et ses variantes)
  n'est appelée ; seule `enrichCompany()`, « sans appel API externe », l'est.
  `grep -n -E 'Cache::remember|successful\(\)|throw new InpiAuthException|Cache::forget' app/Http/Integrations/Inpi/InpiConnector.php` ;
  `grep -n -E "Aucun appel API externe|new DilaConnector|->send\(|getAccessToken" app/Services/LegifranceService.php app/Http/Integrations/Dila/DilaConnector.php | cut -c1-150` ;
  `git grep -n -E -- '(searchCode|searchLoi|searchConventionCollective|searchJurisprudence|getArticle|getTexteComplet)\(' -- app routes resources/js | grep -v -E 'function (searchCode|searchLoi|searchConventionCollective|searchJurisprudence|getArticle|getTexteComplet)'` (fusion, 15:51-15:57)
  ```
  68: return Cache::remember(self::TOKEN_CACHE_KEY, self::TOKEN_TTL_SECONDS, function () { · 82: if (!$response->successful()) { · 83: throw new InpiAuthException( · 103: Cache::forget(self::TOKEN_CACHE_KEY);
  DilaConnector.php:38: 'Authorization' => 'Bearer ' . $this->getAccessToken(), · LegifranceService.php:118: $this->connector = new DilaConnector(); · :130: * Aucun appel API externe — utilise la relation bodaccAnnouncements.
  LegifranceService.php:298, 302, 322, 326, 430, 434: $response = $this->connector->send(…
  (aucune sortie)
  ```
- W5 — **limiteurs de débit** (60 s, un compteur et sa clé `:timer`) : `throttle:60,1` et
  `throttle:10,1` (empreinte sha1 de l'id du compte), `throttle:login` de Fortify (empreinte md5 du
  nom du limiteur et de « adresse|IP »), le limiteur de connexion de Fortify à chaque essai raté (clé
  en clair « adresse|IP », effacée à la connexion réussie), et les `RateLimiter::hit` de
  l'application (`lookup:`, `lookup_add:`, `enrich_*:` suivis de l'IP).
  `grep -n -E 'shouldHashKeys \?|return self::\$shouldHashKeys' vendor/laravel/framework/src/Illuminate/Routing/Middleware/ThrottleRequests.php` ;
  `sed -n 160,170p vendor/laravel/framework/src/Illuminate/Cache/RateLimiter.php` ; `sed -n '57,59p;90,92p' vendor/laravel/fortify/src/LoginRateLimiter.php` ;
  `git grep -n -B3 -E 'RateLimiter::tooManyAttempts' -- app/Http/Controllers | grep -E '\$key\s*=' | cut -d= -f2` (B)
  ```
  134: 'key' => self::$shouldHashKeys ? md5($limiterName.$limit->key) : $limiterName.':'.$limit->key, · 340: return self::$shouldHashKeys ? sha1($value) : $value;
  $this->cache->add( $key.':timer', $this->availableAt($decaySeconds), $decaySeconds ); … $this->cache->add($key, 0, $decaySeconds) …
  $this->limiter->hit($this->throttleKey($request), 60);   return Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());
  'lookup:' . $request->ip(); · 'lookup_add:' … · 'enrich_annuaire:' … · 'enrich_pappers:' … · 'enrich_inpi:' … · 'enrich_infogreffe:' … · 'enrich_vendeur_annuaire:' … · 'enrich_vendeur_infogreffe:' …
  ```
- W6 — **suppressions** : `Cache::forget` des `*:warm` et des commandes de scores, valorisations,
  vendeurs, NAF et niveaux (dont la liste `ALL_SCORE_DEPENDENT`, `CacheKeys.php:235-241`), et de
  `MesDonneesController` ; suppression d'une ligne expirée relue (Q2) ; vidage complet par
  `deploy.sh`, étape 7 (`optimize:clear`, l. 143, qui lance `cache:clear`, donc `flush()`), depuis le
  2026-03-17 (`5aa7278`), et par la procédure manuelle de `DEPLOY.md` (§ 5).
  `git grep -l -E "Cache::" -- app/Console/Commands` (fusion, 15:46) ;
  `grep -n -E "'cache'|cache:clear|function getOptimizeClearTasks" -A0 vendor/laravel/framework/src/Illuminate/Foundation/Console/OptimizeClearCommand.php` (A) ;
  `git log --format='%h %ad %s' --date=short -S'optimize:clear' --name-only` ; `grep -n -E 'cache:clear|optimize:clear|§ ?5|^## 5|^### 5' DEPLOY.md | head -10` (fusion, 15:35-15:41)
  ```
  CalculateOpportunityScoresCommand · CalculateValuationsCommand · CalculateVendeurScoresCommand · RebuildVendeurPotentielsCommand · RecalculateScoresWithFinancials · RecomputeNafFamillesCommand · RecomputeOpportunityLevelsCommand · Warm* (6)
  59:    public function getOptimizeClearTasks() · 63:            'cache' => 'cache:clear',
  5aa7278 2026-03-17 maj deplpoy   deploy.sh   (premier commit qui y met optimize:clear)
  285:### 5. Caches · 288:docker exec laravel-inertia-app-prod php artisan cache:clear
  ```

## Q4 — Lecteurs

- Chaque écrivain relit ses propres clés : `/` (props `layers`, `freshness`, `planCessionByDept`),
  `/tableau-de-bord`, `/analytics`, `/admin` et `/api/admin/status`, `/opportunites`, les pages du
  module Cessions (Synthèse, Comparaison, Analyse sectorielle, statistiques), celles du module
  Vendeur, `/entreprises-actives` ; toute synchronisation d'entreprise et tout enrichissement SIRENE
  ou BODACC (W1) ; l'enrichissement INPI (W4) ; chaque route limitée et la connexion (W5).
  `git grep -n -E "Inertia::render\('[A-Za-z/]+'" -- app/Http/Controllers | grep -E "Dashboard|Analytics|Carte|Admin|Opportun|AnalyseSectorielle|Synthese|Comparaison|Vendeur|EntreprisesActives" | cut -d: -f1,2` (B, extrait)
  ```
  AdminController.php:17 · AnalyticsController.php:60 · CarteController.php:220 · DashboardController.php:38 · ModuleCessions/AnalyseSectorielleController.php:45 · …/ComparaisonController.php:83 · …/StatsController.php:141 · …/SyntheseController.php:38 · ModuleEntreprisesActives/EntreprisesActivesController.php:46, 78 · ModuleVendeur/VendeurController.php:35, 50, 74, 100, 175, 223 · OpportunitiesController.php:38
  ```
- Aucune donnée propre au visiteur dans les valeurs partagées : les favoris sont ajoutés après la
  lecture du cache (invariant de `CLAUDE.md`). Aucune requête SQL directe sur la table dans
  l'application ; seules les requêtes d'audit la lisent ; aucune page ne lit sa taille.
  `git grep -n -E "table\('cache'|FROM cache\b" -- app routes database/migrations database/seeders config tests` ; `sed -n 22p app/Http/Controllers/DashboardController.php` (B) ;
  `git grep -n -i -E "information_schema|table_rows|data_length" -- app` (A)
  ```
  (vide)
  // Injecter is_favorite par visiteur (hors cache — donnée per-user)
  (aucune sortie)
  ```

## Q5 — Fraîcheur

- Durées contre cadences. `admin.status.aggregates` : 600 s pour un passage toutes les 4 min ;
  réchauffages de 30 min : 5400 s ; Analyse et Marché : 93600 s pour un passage quotidien, soit 1.08
  fois l'intervalle, sous les « ≥ 3× » de la règle écrite dans `CacheKeys.php:240-242` (le
  commentaire de `CessionsRepository.php:740-743` dit « > 2× ») : un seul réchauffage manqué
  (déploiement, échec, minute sautée) ramène le calcul à froid le lendemain à partir de 13:45 et
  13:50 Paris. Le top acquéreurs, 3600 s pour un passage quotidien, expire chaque jour à 12:50 Paris
  (Q8 (6)). Les caches internes de 1800 s de l'Analyse ne servent qu'en l'absence du composite de
  93600 s : écrits à 11:45 Paris, ils sont expirés le reste de la journée.
  `sed -n 239,248p app/Support/CacheKeys.php` (fusion, 15:58) ; `sed -n 740,744p app/Repository/CessionsRepository.php` (A)
  ```
  // ⚠️ Le TTL d'un cache réchauffé doit valoir ≥ 3× l'intervalle de son cron (≥ 2× pour
  //    `admin:warm-status`), sinon il expire entre deux passages et un utilisateur paie
  * TTL des caches Synthèse + Comparaison = 26 h (> 2× l'intervalle quotidien du réchauffage `cessions:warm-marche`), pour que le cold path (~26 s Synthèse / ~13 s Comparaison) ne réapparaisse jamais entre deux warms.
  ```
- Réponses Saloon : 86400 s, alors que la seule relecture utile prouvée est le second envoi
  d'`enrichWithSirene()`, quelques instants après le premier (Q3, W1). Après 24 h, la ligne reste,
  expirée, jusqu'au prochain vidage.
- Le cache de prod n'est jamais plus vieux que le dernier déploiement. Celui du 2026-10-22 (repère
  `deploy-20261022-212324` sur `7ca7a04`, fin du déploiement à 21:23:24) a redémarré le MySQL de prod
  à 21:15:32 (M18b : 196621 s de service le 2026-10-25 à 03:52:33), à l'étape 3 de `deploy.sh`
  (l. 96), puis vidé le cache à l'étape 7 (l. 143) : vidage entre 21:15:32 et 21:23:24 (déduit). La
  mesure du 2026-10-20 (08:08) suivait de 3 j 19 h le déploiement `deploy-20261016-124839`
  (12:48:39).
  `git for-each-ref --format='%(refname:short) %(*objectname:short) %(taggerdate:iso) %(contents:subject)' refs/tags` (extrait) ;
  `git ls-remote --tags origin 'deploy-*'` ; `sed -n 29p $T` (fusion, 15:34-15:53) ; outil Read sur `deploy.sh`, l. 96 et 143
  ```
  deploy-20261016-124839 19cd09a 2026-10-16 12:48:39 +0000 Déploiement automatique
  deploy-20261022-212324 7ca7a04 2026-10-22 21:23:24 +0000 Déploiement automatique
  19cd09a…	refs/tags/deploy-20261016-124839^{} · 7ca7a04…	refs/tags/deploy-20261022-212324^{}   (aucun autre repère deploy-* sur le dépôt distant)
  M18b	196621
  96: docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate app db · 143: docker exec laravel-inertia-app-prod php artisan optimize:clear
  ```
- Pourquoi des lignes expirées restent (prod, `$C` : 8186 sur 9083) : une ligne expirée ne part que
  si sa clé est relue (Q2), et seul un déploiement vide la table. Réponses Saloon (8168 des 8186) :
  une clé par requête HTTP distincte ; un SIREN enrichi reçoit `enriched_at` et n'est plus demandé
  par les crons, une page du scan BODACC change de date chaque jour : la ligne n'est presque jamais
  relue. `naf` (6 sur 6), `age` (6 sur 6), `module` (6 sur 21) : écrites à 11:45 et 11:50 Paris avec
  1800 ou 3600 s, elles expirent dans l'heure et attendent le réchauffage du lendemain, qui les
  relit, les supprime et les réécrit (`naf`, `age`) ou les oublie et les réécrit (top acquéreurs).
  Clés d'un code retiré ou d'une page non revisitée : jamais relues (Q6).

## Q6 — Historique

- Configuration inchangée depuis le premier commit (store `database`, préfixe par défaut) ; cache
  Saloon de 24 h depuis `c2dca88` (2025-11-30), durée jamais changée ; scan annuel sans cache depuis
  `685606f` (2026-03-03) ; vidage à chaque déploiement depuis `5aa7278` (2026-03-17, Q3) ; registre
  `CacheKeys` depuis `20c7ecf` (2026-08-17) ; jeu de cache des acquéreurs retiré par `a56c2b0`
  (2026-10-08), en prod avec `v0.64.0` le 2026-10-09 à 09:02:16.
  `git log --format='%h %ad %s' --date=short -- config/cache.php` ; `git log --format='%h %ad %s' --date=short -S'cacheExpiryInSeconds' -- app` ;
  `git log --format='%h %ad %s' --date=short -S'BodaccScanConnector' -- app/Http/Integrations | cut -c1-140` (dernière ligne) ;
  `git log --format='%h %ad %s' --date=short -- app/Support/CacheKeys.php | grep 20c7ecf` (A et B) ;
  `git tag --contains a56c2b0 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` (fusion, 15:34)
  ```
  7de3b2a 2025-11-25 first
  c2dca88 2025-11-30 caching des resuquetes api
  685606f 2026-03-03 maj du code des scan
  20c7ecf 2026-08-17 refactor(cache): les cles vivent dans CacheKeys, un bump ne se fait plus a moitie
  v0.64.0 2026-10-09 09:02:16 +0000
  ```
- Clé morte en dev : `vendeur.acquereurs_all_v5_{année}_<md5>` (2 lignes, 19961875 octets, expirées
  le 2026-10-08 à 11:00:02 et 11:00:05), écrite toutes les 30 min par `vendeur:warm-acquereurs`,
  retirée du code par `a56c2b0` : plus aucun code ne la lit, elle ne partira qu'au prochain vidage.
  En prod, absente le 2026-10-25 (vidée par les déploiements depuis).
  `git show a56c2b0 -- app/Support/CacheKeys.php | grep -E '^[-+].*return'` (B) ; requête des plus grosses valeurs, Q1 (fusion, 15:40)
  ```
  -        return "vendeur.acquereurs_all_v5_{$year}_".md5($famille.($cessionType ?? ''));
  vendeur.acquereurs_all_vN_N_H	10037090	2026-10-08 11:00:05 · vendeur.acquereurs_all_vN_N_H	9924785	2026-10-08 11:00:02
  ```
- Dev, dernier vidage entre le 2026-08-23 à 02:36:40 et le 2026-08-24 à 10:04:27. Les plus vieilles
  lignes gardées ont été écrites le 2026-08-24 à 10:04 : `module_cessions_vue_ensemble_…` (600 s,
  expirée à 10:14:27) et deux `entreprises_actives.*` (86400 s, expirées le 2026-08-25 à 10:04:31) ;
  or aucune réponse Saloon n'est antérieure au 2026-09-21 à 13:51, alors que 12429 lignes de
  `bodacc_scan` ont été enrichies en dev du 2026-08-17 à 19:00:01 au 2026-08-23 à 02:36:40 (supposé :
  avec des réponses INSEE réussies, donc gardées). Cause du vidage inconnue (supposé : un
  `cache:clear` à la main). Il explique aussi qu'aucune ligne au préfixe de prod ne reste dans la
  table restaurée. Le planificateur de dev n'a écrit aucune ligne du 2026-08-23 à 17:24 au
  2026-09-25 à 10:00 (`cron_runs.md`, mesure TR4 sur dev).
  `echo "SELECT FROM_UNIXTIME(MIN(expiration)) expiration_la_plus_ancienne, COUNT(*) lignes, SUM(\`key\` LIKE 'laravel-cache-%') au_prefixe_de_prod FROM cache; SELECT REGEXP_REPLACE(REGEXP_REPLACE(\`key\`, '[0-9a-f]{32,}', 'H'), '[0-9]+', 'N') structure, FROM_UNIXTIME(expiration) expiration_utc FROM cache WHERE expiration < UNIX_TIMESTAMP('2026-08-26 00:00:00') ORDER BY expiration;" | $DB` (fusion, 15:40, extrait de la même requête que Q1) ;
  `echo "SELECT DATE(enriched_at) jour, COUNT(*) lignes, COUNT(DISTINCT siren) sirens, MIN(enriched_at), MAX(enriched_at) FROM bodacc_scan WHERE enriched_at >= '2026-08-17 15:00:00' AND enriched_at < '2026-08-24 10:05:00' GROUP BY jour ORDER BY jour;" | $DB` (fusion, 15:41) ;
  requête de mesure regroupée, ligne TC2 (fusion, 15:47)
  ```
  2026-08-24 10:14:27	74878	0
  module_cessions_vue_ensemble_N	2026-08-24 10:14:27 · entreprises_actives.departements.vN	2026-08-25 10:04:31 · entreprises_actives.familles.vN	2026-08-25 10:04:31
  2026-08-17	439	361	2026-08-17 19:00:01	2026-08-17 23:04:12 · … · 2026-08-23	1188	1101	2026-08-23 00:13:47	2026-08-23 02:36:40   (12429 lignes en tout)
  TC2	2026-09-21	2	11733	1	1	2	2026-09-21 13:51:33	2026-09-21 13:51:34   (premier jour d'écriture)
  ```

## Q7 — Mesures de prod

- 2026-10-20 (`$R` l. 6) : 10447 lignes, 149.44 Mo sur disque, formes non mesurées ; 3 j 19 h après
  le dernier vidage (Q5).
- **2026-10-25, 10:36 (`$C`) : 9083 lignes, 64536073 octets de valeurs, 8186 lignes expirées
  (90.1 %) ; 122159104 octets sur disque (1.89 fois les valeurs ; `table_rows` 6994 est une
  estimation d'InnoDB).** Tout ce contenu date du vidage du 2026-10-22, de 21:15 à 21:23 (Q5), 2 j
  13 h plus tôt. Les 15 formes, chacune expliquée par son code :
  - `laravel-cache-#` : 9024 lignes (99.4 %), 63096200 octets (97.8 %), 8168 expirées (90.5 %) :
    les réponses Saloon INSEE et BODACC (W1) écrites depuis le vidage, soit environ 3530 réponses et
    24.7 millions d'octets de valeurs par jour, 6992 octets en moyenne (dev : 7271). Aucun compteur de
    limiteur, déduit : un compteur va avec sa clé `:timer`, qui tombe dans la forme `limiteur`,
    absente (W5). Partage INSEE et BODACC de prod : TC1 ;
  - `laravel-cache-carte.vendeurs` (1 ligne, 449025 octets), `laravel-cache-carte.opportunites`
    (1, 415486), `laravel-cache-carte.freshness` (2, 90) : `carte:warm`, toutes les 30 min, 5400 s ;
  - `laravel-cache-analyse` (12, 388441, 0 expirée) : les 6 années × `analyse_sectorielle.v12` et
    `analyse_secteurs.v1` de `cessions:warm-analyse`, écrites le 2026-10-24 à 11:45 Paris (09:45),
    pour 93600 s : expiration le 2026-10-25 à 11:45 ;
  - `laravel-cache-module` (21, 91142, 6 expirées) : les 6 années × `synthese.v4`,
    `synthese_carte.v4` et `top_acquereurs_volume.v2.{a}_10` de `cessions:warm-marche`, plus ses 3
    clés de comparaison ; les 6 expirées sont les 6 top acquéreurs (3600 s, expirés le 2026-10-24 à
    10:50) ; aucune des clés de statistiques écrites à la visite ;
  - `laravel-cache-naf` (6, 30275) et `laravel-cache-age` (6, 22275), toutes expirées : les caches
    internes de 1800 s de l'Analyse, pour les 6 années ;
  - `laravel-cache-analytics.index` (1), `laravel-cache-analytics.top` (2 :
    `top_opportunities_v2` et `top_naf_codes.v4`), `laravel-cache-analytics.timeline` (3 : 6, 12 et 24
    mois) : `analytics:warm` ; `laravel-cache-dashboard.top` (1), `laravel-cache-dashboard.stats` (1) :
    `dashboard:warm` ; `laravel-cache-admin.status` (1, 1123) : `admin:warm-status` ;
  - `laravel-cache-inpi` (1, 1115, non expirée) : le jeton INPI, obtenu dans les 23 h précédentes
    après une connexion réussie (W4) ; supposé : par le `bodacc:enrich-inpi` du dimanche à 05:00 Paris
    (04:00 UTC) ;
  - absentes : `limiteur` (aucune connexion ratée, aucune route limitée depuis le vidage), `vendeur.*`,
    `entreprises*`, `opportunities.stats`, `carte.actives`. `vendeur.plan_cession_by_dept.v2` s'écrit
    à chaque affichage de `/`, la page où Fortify mène après la connexion (`'home' => '/'`), et
    aucun code ne l'oublie (W3) : déduit, personne n'a ouvert `/` entre le vidage et la mesure.
    L'absence de `opportunities.stats` ne prouve rien : les commandes de scores l'oublient chaque
    nuit.
  `cat $C` (A et B) ;
  `awk -F'\t' 'NR>1 && $1!="total" && $1!="table_sur_disque" {n++; l+=$2; o+=$3; e+=$4} $1=="total" {print "formes", n, "somme", l, o, e, "| total", $2, $3, $4}' $C` (fusion, 15:46)
  ```
  forme	lignes	octets	expirees
  laravel-cache-#	9024	63096200	8168
  laravel-cache-carte.vendeurs	1	449025	0
  laravel-cache-carte.opportunites	1	415486	0
  laravel-cache-analyse	12	388441	0
  laravel-cache-module	21	91142	6
  laravel-cache-naf	6	30275	6
  laravel-cache-analytics.index	1	22751	0
  laravel-cache-age	6	22275	6
  laravel-cache-analytics.top	2	10539	0
  laravel-cache-dashboard.top	1	3041	0
  laravel-cache-analytics.timeline	3	2848	0
  laravel-cache-dashboard.stats	1	1722	0
  laravel-cache-admin.status	1	1123	0
  laravel-cache-inpi	1	1115	0
  laravel-cache-carte.freshness	2	90	0
  total	9083	64536073	8186
  table_sur_disque	6994	122159104	NULL
  formes 15 somme 9083 64536073 8186 | total 9083 64536073 8186
  ```
- **Règle 8, ce qui a pu écrire pendant la mesure.** Une seule instruction, donc une seule photo de
  la table (lecture cohérente d'InnoDB) : la somme des formes égale la ligne `total` par
  construction. La mesure est tombée dans le créneau que permet son en-tête (hors de 11:45-12:05 Paris
  et des minutes :00 à :05 et :30 à :35). Dimanche 2026-10-25 à 10:36 (11:36 Paris), pouvaient
  écrire le cache :
  - `admin:warm-status`, qui passe à 10:36 (toutes les 4 min) : il oublie puis réécrit
    `admin.status.aggregates`, une ligne, présente dans la mesure (1123 octets) ;
  - `bodacc:scan`, parti à 10:00 (11:00 Paris) : il écrit des réponses Saloon BODACC et INSEE
    (forme `#`) tant qu'il tourne. Ses 77 passages de la copie de prod ont fini entre 09:00:05 et
    09:23:53 pour un départ à 09:00 (heure d'été), et en dev, le 2026-10-25, il a écrit de 10:00 à
    10:14 et fini à 10:14:46 : sans doute fini à 10:36 (supposé) ; la mesure TC2b le dira, minute par
    minute (Corrigé par la prod : la dernière réponse Saloon du 2026-10-25 matin est écrite à 10:14
    UTC et `bodacc:scan` finit à 10:14:36 UTC, TC2b et TR2 : rien de Saloon n'écrivait à 10:36) ;
  - `dashboard:warm`, `analytics:warm`, `carte:warm` de 10:30 : finis 1 à 4 s après leur départ dans
    la copie de prod, donc avant la mesure ;
  - n'écrivent pas le cache, bien que peut-être en cours : `bodacc:fix-naf` (06:00 Paris, jusqu'à
    6 h 54 dans la copie de prod) et les tâches du matin (annonces, veille, géocodage) : aucun appel
    à `Cache`, aucun connecteur à cache dans leur code ; `bodacc:enrich-inpi` (05:00 Paris) n'écrit que
    le jeton, une fois, valide à la mesure ;
  - la file (`SyncCompanyJob`), que seules des actions de visiteurs alimentent, et les visites :
    aucune trace (ni clé de visite, ni clé de limiteur).
  `cessions:warm-analyse` (11:45 Paris) et `cessions:warm-marche` (11:50 Paris) passent après la
  mesure. Au plus, donc : la ligne `admin.status` réécrite, et des réponses Saloon de `bodacc:scan`
  s'il a fini tard.
  `docker compose exec -T app php artisan schedule:list` (heures UTC, fusion, vers 15:15, extrait) ;
  `echo "SELECT IF(id <= 43515, 'copie_prod', 'dev') origine, command, COUNT(*) fins, MIN(TIMESTAMPDIFF(SECOND, TIMESTAMP(DATE(ran_at), MAKETIME(HOUR(ran_at), IF(MINUTE(ran_at) >= 30, 30, 0), 0)), ran_at)) s_apres_depart_min, MAX(TIMESTAMPDIFF(SECOND, TIMESTAMP(DATE(ran_at), MAKETIME(HOUR(ran_at), IF(MINUTE(ran_at) >= 30, 30, 0), 0)), ran_at)) s_apres_depart_max FROM cron_runs WHERE command IN ('dashboard:warm', 'analytics:warm', 'carte:warm') GROUP BY origine, command ORDER BY origine, command;" | $DB` (fusion, 15:37) ;
  fins de `bodacc:scan` et `bodacc:fix-naf` : `cron_runs.md`, Q8 (1) ;
  `grep -n -E "Cache::|cache\(\)|InseeService|InseeConnector|BodaccConnector|BodaccService|CompanySynchronizer|CompanyAggregator|SyncCompanyJob|enrichWithSirene|dispatch\(" app/Console/Commands/FixBodaccNafCommand.php app/Console/Commands/CleanupListingsCommand.php app/Console/Commands/EnrichBodaccInpiCommand.php app/Console/Commands/EnrichGeocodeCommand.php app/Console/Commands/GeocodeListingsCommand.php app/Console/Commands/ImportDecpContractsCommand.php app/Console/Commands/ResolveListingSirensCommand.php app/Console/Commands/ScrapeListingsCommand.php app/Console/Commands/WatchMaRssCommand.php | cut -c1-170` ;
  `grep -l -E "Cache::|InseeService|InseeConnector|BodaccConnector|BodaccService|CompanySynchronizer|CompanyAggregator|SyncCompanyJob|enrichWithSirene" app/Services/BanGeocoderService.php app/Services/GreffeScraperService.php app/Services/InpiEnrichmentService.php app/Services/JalScraperService.php app/Services/MaNews/MaNewsWatcherService.php app/Services/NafService.php app/Services/RssWatcherService.php app/Repository/ListingRepository.php app/Http/Integrations/AnnuaireEntreprises/AnnuaireEntreprisesConnector.php` (fusion, 15:38-15:39) ;
  requête de mesure regroupée, lignes TC2b (dev, 15:47)
  ```
  0 10 * * *  php artisan bodacc:scan · 45 10 * * *  cessions:warm-analyse · 50 10 * * *  cessions:warm-marche · */4 * * * *  admin:warm-status · */30 * * * *  dashboard:warm, analytics:warm, carte:warm · 0 5 * * *  bodacc:fix-naf …
  copie_prod	analytics:warm	3661	1	4 · copie_prod	carte:warm	3453	1	4 · copie_prod	dashboard:warm	3661	1	2
  (aucune sortie)
  (aucune sortie)
  TC2b	10:00	50	16	34 · 10:01	52	15	37 · … · 10:13	65	21	44 · 10:14	41	12	29   (dev : écritures de bodacc:scan, rien après 10:14)
  ```
- Dev (`$Cd`, 10:32) : 74826 lignes, 565691123 octets de valeurs (96.0 % dans `#`), 63429 expirées
  (84.8 %) ; 981680128 octets sur disque (1.7 fois). 29 formes ; en plus de la prod :
  `vendeur.acquereurs` (2 lignes, 19961875 octets, expirées, code retiré, Q6), d'autres `vendeur.*`,
  `entreprises`, `carte.actives`, et `limiteur` (12 lignes, 129 octets, toutes expirées).
  `sed -n '2,3p;26p;31,32p' $Cd` (A) ; `sed -n '2,30p' $Cd | wc -l` ; même `awk` que pour `$C` sur `$Cd` (fusion, 15:46)
  ```
  #	74732	543315465	63375
  vendeur.acquereurs	2	19961875	2
  limiteur	12	129	12
  total	74826	565691123	63429
  table_sur_disque	48911	981680128	NULL
  29
  formes 29 somme 74826 565691123 63429 | total 74826 565691123 63429
  ```
- Dev, détail de la forme `#` (A, 10:50 ; B, 11:0x) : 74726 clés de 64 caractères, toutes des
  réponses Saloon (543315441 octets) : 71032 INSEE (453157611 octets, 6380 en moyenne) et 3694
  BODACC (90157830 octets, 24407 en moyenne, 234840 au plus), écrites du 2026-09-21 à 13:51 au
  2026-10-25 à 10:14 ; plus 5 compteurs md5 et 1 compteur sha1 de limiteurs (24 octets). Mêmes
  chiffres chez A et B.
  `echo "SELECT CASE WHEN LOCATE('uniteLegale', value) > 0 THEN 'insee_siren' WHEN LOCATE('\"nhits\"', value) > 0 THEN 'bodacc_records' ELSE 'autre' END api, COUNT(*) lignes, SUM(LENGTH(value)) octets, ROUND(AVG(LENGTH(value))) octets_moyens, MAX(LENGTH(value)) octets_max, SUM(expiration < UNIX_TIMESTAMP()) expirees, FROM_UNIXTIME(MIN(expiration) - 86400) ecrite_min, FROM_UNIXTIME(MAX(expiration) - 86400) ecrite_max FROM cache WHERE \`key\` REGEXP '^[0-9a-f]{64}\$' AND LOCATE('CachePlugin', value) > 0 GROUP BY api;" | $DB` (A) ;
  requête de B (structure de clé, `forme = '#'`), sortie
  ```
  insee_siren	71032	453157611	6380	24918	60253	2026-09-21 13:51:33	2026-10-25 10:14:45
  bodacc_records	3694	90157830	24407	234840	3116	2026-09-21 13:51:34	2026-10-25 10:14:45
  64	H	74726	543315441	63369	74726	71032	3694 · 32	H	5	20	5 · 40	H	1	4	1
  ```
- Dev, heures d'écriture des réponses Saloon (A et B ; attribution par l'horaire, supposée) : INSEE
  de 00 à 03 (enrichissements de 02:00 et 03:00 Paris), de 14 à 17 (rattrapage NAF de 16:00 Paris),
  de 21 à 23 (enrichissement de 23:30 Paris) et à 19 (scan annuel de 21:00 Paris) ; BODACC à 09-10
  (scan de 11:00 Paris) et à 15-16.
  `echo "SELECT HOUR(FROM_UNIXTIME(expiration - 86400)) heure_utc, SUM(LOCATE('uniteLegale', value) > 0) insee, SUM(LOCATE('\"nhits\"', value) > 0) bodacc, ROUND(SUM(LENGTH(value))/1048576, 1) mio FROM cache WHERE \`key\` REGEXP '^[0-9a-f]{64}\$' GROUP BY heure_utc ORDER BY heure_utc;" | $DB` (A)
  ```
  0 7392 0 · 1 8948 0 · 2 9695 0 · 3 7543 0 · 9 1662 2716 · 10 244 578 · 13 1 1 · 14 5919 0 · 15 4177 188 · 16 4469 211 · 17 3906 0 · 18 157 0 · 19 440 0 · 21 3767 0 · 22 6289 0 · 23 6423 0   (heure, insee, bodacc)
  ```
- Dev, limiteurs (comptes et dates seulement, A et B) : 3 compteurs et 3 `:timer` du limiteur de
  connexion de Fortify (adresse et IP en clair dans la clé), 5 + 5 du limiteur nommé (md5), 1 + 1
  d'un limiteur de route (sha1) ; tous expirés, entre le 2026-09-24 et le 2026-10-13, 12 à 31 jours
  avant la mesure.
  requête de A (« sorte » de clé, comptes et dates) (A, 10:5x)
  ```
  fortify_adresse_ip 3 3 2026-09-24 14:45:13 2026-10-09 08:34:05 · fortify_adresse_ip_timer 3 3 (mêmes dates)
  md5_compteur 5 5 2026-09-24 14:45:13 2026-10-13 09:35:00 · md5_timer 5 5 · sha1_compteur 1 1 2026-10-13 09:39:41 · sha1_timer 1 1
  ```
- Manquent en prod : le partage de la forme `#` et les données personnelles qu'elle porte, le jour
  et la minute d'écriture des réponses Saloon, la valeur du top acquéreurs de l'année 0, la place
  libre de la table (TC1, TC2, TC2b, TC3, TS3).

## Q8 — Fiabilité

- (1) **Neuf lignes sur dix sont expirées** (prod 90.1 %, dev 84.8 %) : des réponses Saloon jamais
  relues. Cause : le store ne supprime qu'à la relecture, aucune purge n'est planifiée, seul un
  déploiement vide la table (Q2, Q3, Q5). Aucun index sur `expiration` (Q1) : une purge par date
  lirait toute la table.
- (2) **La taille dépend du temps écoulé depuis le dernier déploiement** : en prod, 9024 réponses
  Saloon et 63.1 millions d'octets de valeurs en 2 j 13 h, soit environ 3530 réponses et 24.7
  millions d'octets par jour ; 10447 lignes et 149.44 Mo sur disque 3 j 19 h après le déploiement du
  2026-10-16 ; en dev, sans vidage depuis août, 543 millions d'octets de réponses Saloon et
  1057177600 octets de données sur disque à 15:47 (TS3 sur dev). Sur disque, 1.7 à 1.9 fois les
  valeurs ; la place libérée par un vidage reste au fichier de la table (supposé, comportement
  documenté d'InnoDB, non rejoué : il faudrait écrire ; `data_free` de TS3 le chiffrera).
- (3) **Lignes d'un code retiré gardées jusqu'au vidage** : `vendeur.acquereurs_all_v5_*`, 2 lignes et
  19961875 octets en dev, expirées depuis le 2026-10-08 à 11:00, jour du retrait (Q6) ; en prod, les
  déploiements suivants les ont effacées (absentes de `$C`).
- (4) **La clé Saloon contient les en-têtes, dont la clé d'API INSEE** (Q3, W1) : un changement de clé
  d'API rend orphelines toutes les réponses INSEE gardées (code ; supposé, non rejoué), sans effet
  visible, puisqu'elles ne sont de toute façon plus relues après 24 h.
- (5) **Le cache de 24 h ne sert presque qu'au second appel immédiat** de l'enrichissement SIRENE ;
  pour le reste, il garde une copie jusqu'à 24 h d'une réponse INSEE ou BODACC : une synchronisation
  d'entreprise refaite dans la journée, ou un `bodacc:scan` relancé à la main le même jour, relit
  l'ancienne réponse (supposé, non rejoué), ce que le connecteur du scan annuel évite exprès (Q3).
- (6) **Une clé réchauffée vit moins longtemps que l'intervalle de son réchauffage**, contre
  l'invariant de `CLAUDE.md` (« un TTL supérieur à l'intervalle de son cron ») et la règle de
  `CacheKeys.php:240-242` : `module_cessions_top_acquereurs_volume.v2.{an}_10`, 3600 s, réchauffée une
  fois par jour à 11:50 Paris. `getSyntheseData()` n'est pas lui-même gardé : après 12:50 Paris, le
  premier visiteur de la Synthèse de chaque année recalcule la requête dans sa requête HTTP, 2.0 s
  en dev pour 2025 (prod non mesurée), alors que le commentaire de `MARCHE_CACHE_TTL` annonce 26 h
  « pour que le cold path ne réapparaisse jamais ». Prod : les 6 lignes étaient expirées à 10:36
  (`$C`, forme `module`). Les 93600 s de l'Analyse et du Marché ne font, elles, que 1.08 fois leur
  intervalle (Q5).
  `sed -n 690,830p app/Repository/CessionsRepository.php` (fusion, 15:20, extrait) ; `grep -n "TTL_MEDIUM" app/Support/CacheKeys.php` (A) ;
  `sed -n 25,40p app/Http/Controllers/ModuleCessions/SyntheseController.php` ; `sed -n 25,60p app/Console/Commands/WarmMarcheCommand.php` (fusion, 15:20, extraits) ;
  `echo "SELECT NOW(6) debut; SELECT COUNT(*) lignes_rendues, SUM(volume_total > 0) FROM (SELECT siren_acheteur, MAX(nom_acheteur) nom_acheteur, COUNT(*) nb_acquisitions, SUM(prix_cession) volume_total FROM bodacc_scan WHERE scan_year = 2025 AND type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif', 'annulation') AND siren_acheteur IS NOT NULL AND siren_acheteur != '' AND prix_cession > 0 GROUP BY siren_acheteur ORDER BY volume_total DESC LIMIT 10) t; SELECT NOW(6) milieu; …même requête pour l'année 0…; SELECT NOW(6) fin;" | $DB` (fusion, 15:21)
  ```
  702:        return Cache::remember(CacheKeys::cessionsTopAcquereursVolume($year, $top), CacheKeys::TTL_MEDIUM, function () use ($year, $top) {
  247:    const TTL_MEDIUM = 3600;       // 1h
  return Inertia::render('ModuleCessions/Synthese', array_merge( $this->repository->getSyntheseData($year), ['year' => $year],
  Cache::forget(CacheKeys::cessionsTopAcquereursVolume($year, 10)); … $repository->getSyntheseData($year);
  debut 2026-10-25 15:21:30.020511 · 10 lignes rendues · milieu 2026-10-25 15:21:32.001996 · année 0 : 0 ligne · fin 15:21:32.003438
  ```
- (7) **Données personnelles gardées après leur durée de vie** : les clés du limiteur de connexion
  portent en clair l'adresse saisie et l'IP (dev : 6 lignes, expirées depuis 12 à 31 jours ; prod :
  aucune le 2026-10-25) ; en dev, 10706 des 71084 réponses INSEE concernent des entrepreneurs
  individuels (personnes physiques, catégorie juridique 1000), 1500 sont à diffusion partielle
  (champs masqués par l'INSEE : supposé, valeurs non lues), 60758 sont expirées (fusion, 15:41 ; A en
  comptait 10705, 1500 et 60253 vers 11:00, avant le rattrapage NAF de 16:00 Paris). Elles restent
  jusqu'au déploiement suivant. Le jeton INPI (23 h) est aussi en clair dans la table. Prod : TC1.
  `echo "SELECT COUNT(*) reponses_insee, SUM(LOCATE('\"categorieJuridiqueUniteLegale\":\"1000\"', value) > 0) entrepreneurs_individuels, SUM(LOCATE('\"statutDiffusionUniteLegale\":\"P\"', value) > 0) diffusion_partielle, SUM(expiration < UNIX_TIMESTAMP()) expirees FROM cache WHERE \`key\` REGEXP '^[0-9a-f]{64}\$' AND LOCATE('uniteLegale', value) > 0;" | $DB` (A ; fusion, 15:41, 33 s)
  ```
  71084	10706	1500	60758
  ```
- (8) **Caches internes de 1800 s dans un composite de 93600 s** : toujours expirés hors de la
  demi-heure qui suit le réchauffage (prod : `naf` 6 sur 6, `age` 6 sur 6) ; poids faible (52550
  octets).
- (9) Préfixes différents entre dev et prod (Q2) : sans effet sur le cache.
- (10) Le cache ne sert rien de faux : `many()` ne rend que les lignes à `expiration` future (Q2). Le
  top acquéreurs vide de l'année 0 est un défaut de la lecture de `bodacc_scan` par le module
  Cessions, que le cache garde tel quel (Q9).

## Q9 — Conséquences

- Synthèse marché : la carte « Top acquéreurs par volume déclaré » de la vue par défaut (année 0,
  « toutes années ») n'apparaît jamais. `getTopAcquereursByVolume()` filtre `scan_year = ?` sans cas
  pour l'année 0, alors que `getSyntheseStats()` en a un ; aucune ligne de `bodacc_scan` n'a
  `scan_year = 0` (dev) ; la valeur gardée pour l'année 0 est un tableau vide (`a:0:{}`, 6 octets,
  dev), et la page masque la carte quand la liste est vide. Depuis le 2026-05-03 (année 0 par
  défaut, `5f876b8`, en prod avec `v0.36.0` à 18:04:27) ; le filtre date de la création de la
  fonction (`2b69423`, 2026-04-24), la carte masquée quand elle est vide aussi. Prod : même code
  (supposé ; TC3 le mesure ; Corrigé par la prod : prouvé, la valeur de l'année 0 écrite le
  2026-10-25 à 10:51:23 UTC est un tableau vide de 6 octets, celles de 2022 à 2026 pèsent 1805 à
  1865 octets). Défaut du module Cessions, non du cache : versé au fichier de travail
  de la fusion (hors famille, `bodacc_scan`).
  `grep -n -E 'function getTopAcquereursByVolume|function getSyntheseData|function getSyntheseStats|function getSyntheseCarte|scan_year = \?|scan_year|MARCHE_CACHE_TTL|TTL_MEDIUM|cessionsTopAcquereursVolume' app/Repository/CessionsRepository.php | sed -n '1,80p' | cut -c1-200` ;
  `sed -n 690,830p app/Repository/CessionsRepository.php` (extraits) ;
  `grep -n -A12 'function resolveYear' app/Http/Controllers/ModuleCessions/SyntheseController.php` ;
  `grep -n -E 'acquereurs|Top acquéreurs|year === 0|scan_year|Toutes' resources/js/pages/ModuleCessions/Synthese.tsx | cut -c1-180` ;
  `echo "SELECT scan_year, COUNT(*) lignes FROM bodacc_scan WHERE scan_year IN (0, 2022, 2023, 2024, 2025, 2026) GROUP BY scan_year ORDER BY scan_year; SELECT COUNT(*) lignes_scan_year_0 FROM bodacc_scan WHERE scan_year = 0;" | $DB` ;
  `echo "SELECT \`key\` cle, LENGTH(value) octets, value = 'a:0:{}' tableau_vide, FROM_UNIXTIME(expiration) expiration_utc, FROM_UNIXTIME(expiration - 3600) ecrite_utc, NOW() FROM cache WHERE \`key\` LIKE 'module_cessions_top_acquereurs_volume%' ORDER BY \`key\`;" | $DB` ;
  `git log --format='%h %ad %s' --date=short -L '/function getTopAcquereursByVolume/,+12:app/Repository/CessionsRepository.php' | grep -E '^[0-9a-f]{7} |^[-+].*(scan_year|remember|TTL|year)'` ;
  `git show 5f876b8 --format='%h %ad %s' --date=iso -- app/Http/Controllers/ModuleCessions/SyntheseController.php | grep -E "^[0-9a-f]{7} |^[-+].*(get\('year'|getTopAcquereursByVolume|acquereurs)" | cut -c1-170` ;
  `git tag --contains 5f876b8 --sort=taggerdate --format='%(refname:short) %(taggerdate:iso)' | head -1` ;
  `git log --format='%h %ad %s' --date=short -S'acquereurs.length > 0' -- resources/js/pages/ModuleCessions/Synthese.tsx` (fusion, 15:19-15:36) ;
  `grep -n -E 'allYears = \$year === 0' app/Repository/CessionsRepository.php` (fusion, 18:42)
  ```
  698:    public function getTopAcquereursByVolume(int $year, int $top = 10): array · 711:                WHERE scan_year = ?
  806:    public function getSyntheseStats(int $year): array · 809: $allYears = $year === 0;   (aucun cas de l'année 0 dans le top acquéreurs)
  $year = (int) $request->get('year', 0); return in_array($year, CessionsRepository::selectableYears(), true) ? $year : 0;
  658:                {acquereurs.length > 0 && (   663: Top acquéreurs par volume déclaré
  2022	281149 · 2023	282612 · 2024	276881 · 2025	279573 · 2026	287794 · lignes_scan_year_0 : 0
  module_cessions_top_acquereurs_volume.v2.0_10	6	1	2026-10-25 11:50:15	2026-10-25 10:50:15
  module_cessions_top_acquereurs_volume.v2.2022_10	1811	0 · .2023_10	1853	0 · .2024_10	1805	0 · .2025_10	1865	0 · .2026_10	1811	0
  2b69423 2026-04-24 … + return Cache::remember("top_acquereurs_volume_{$year}_{$top}", 3600, … · 20c7ecf 2026-08-17 … CacheKeys::TTL_MEDIUM
  5f876b8 2026-05-03 19:19:23 +0200 … - get('year', 2025) … + get('year', 0)
  v0.36.0 2026-05-03 18:04:27 +0000
  2b69423 2026-04-24 featues; ajout des donnees inpi open data, dysplay des nouvelles data
  ```
- Synthèse d'une année : premier affichage lent après 12:50 Paris (Q8 (6) ; 2.0 s en dev pour
  2025, prod non mesurée).
- Données INSEE et BODACC jusqu'à 24 h d'âge après une synchronisation refaite dans la journée
  (supposé, Q8 (5)).
- Après chaque déploiement, tout le cache est vide : les pages réchauffées le redeviennent par
  l'étape 7c de `deploy.sh`, mais les clés écrites à la visite se recalculent à la première visite,
  jusqu'à environ 96 s à froid pour le module Vendeur d'après `CacheKeys.php:254`.
  `sed -n 250,258p app/Support/CacheKeys.php` (fusion, 15:49)
  ```
  /** 26 h ≥ 2× le rebuild quotidien de `vendeur_potentiels` (00h45) — cold path jusqu'à ~96 s. */
  ```
- Exploitation : la table grossit d'environ 25 millions d'octets de valeurs par jour entre deux
  déploiements (Q8 (2)) ; elle pèse dans la place disque, les sauvegardes et chaque lecture entière.
- Confidentialité : copies de données personnelles et adresses de connexion gardées jusqu'au
  déploiement suivant ; jeton INPI lisible par quiconque lit la base (Q8 (7)).
- Rien d'autre de visible : aucune page ne lit la table ni sa taille (Q4).

## Mesures de prod manquantes

Regroupées pour les trois tables du groupe dans une seule requête, à verser dans `database/audit`
(SQL et sortie de dev dans le fichier de travail de la fusion, hors dépôt).

- **TS1, TS2, TS3** — colonnes, index, taille, place libre (`data_free`) et date de création de la
  table en prod : schéma identique à la dev ; place que les vidages laissent au fichier ?
- **TC1** — lignes, octets, lignes expirées, dates d'expiration et réponses d'entrepreneurs
  individuels par sorte de clé (réponses INSEE, réponses BODACC, compteurs de chaque limiteur, clés
  nommées), préfixe retiré, aucune clé ni valeur en sortie : de quoi est faite la forme `#` de prod,
  et combien de copies de données de personnes physiques le cache garde-t-il ?
- **TC2** — réponses Saloon par jour d'écriture : date du dernier vidage et croissance par jour, à
  rapprocher des repères de déploiement.
- **TC2b** — réponses Saloon écrites le 2026-10-25 de 10:00 à 10:59, minute par minute :
  `bodacc:scan` écrivait-il encore pendant la mesure de 10:36 (règle 8) ?
- **TC3** — taille et vide de la valeur du top acquéreurs de chaque année : la carte de l'année 0
  est-elle vide en prod aussi ?

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-technique.sql`, sortie
`database/audit/complement-divers-technique-prod.txt`, lancée le 2026-10-25 de 19:45:44 à
19:46:00 UTC (20:45 Paris, un dimanche). Règle 8 : hors du créneau de l'en-tête ; pendant ces
16 s, aucune tâche de `bootstrap/app.php` n'avait d'horaire (`admin:warm-status` passe à 19:44 et
19:48 UTC ; les réchauffages à 19:30 et 20:00 UTC) ; seules des pages ouvertes ont pu écrire une
clé.

- Schéma (TS1, TS2) : `key`, `value`, `expiration`, clé primaire sur `key`, comme en dev. TS3 :
  122159104 octets de données, 7340032 octets libres dans le fichier, table créée le 2026-03-12
  22:38:32 UTC.
- Contenu par sorte de clé (TC1), 9084 lignes :
  - réponses INSEE gardées par Saloon : 8237 lignes, 44175077 octets, 7972 expirées, dont 1819
    réponses d'entrepreneurs individuels (des personnes physiques) ;
  - réponses BODACC gardées par Saloon : 788 lignes, 18924199 octets, 210 expirées ;
  - clés nommées de l'application : 59 lignes, 1439965 octets, 18 expirées ;
  - aucune clé du limiteur de connexion.
  La forme `#` de `complement-divers-prod.txt` (9024 lignes, 63096200 octets à 10:36 UTC) est donc
  faite des réponses Saloon : 97.8 % des octets des valeurs.
- Dernier vidage et croissance (TC2, réponses Saloon par jour d'écriture, UTC) : la plus ancienne
  est écrite le 2026-10-22 à 21:30:00, après le déploiement du 2026-10-22 (Q5) ; 1075 réponses le
  2026-10-22, 4750 le 23, 2369 le 24, 831 le 25 jusqu'à 15:03:54. Toutes celles des 22 et 23 sont
  expirées, et restent.
- Mesure du matin (TC2b, règle 8) : le 2026-10-25, les réponses Saloon sont écrites de 10:00 à
  10:14 UTC, 21 à 63 par minute (`bodacc:scan`, fini à 10:14:36 UTC selon `cron_runs`) ; aucune
  après 10:14 avant 15:03 : la mesure de 10:36 UTC (`complement-divers-prod.txt`) n'a été écrite
  par aucune tâche Saloon (Q7, corrigé).
- Top acquéreurs (TC3) : la valeur de l'année 0 (`module_cessions_top_acquereurs_volume.v2.0_10`)
  écrite le 2026-10-25 à 10:51:23 UTC pèse 6 octets, un tableau vide, et expire une heure après
  (11:51:23) ; celles de 2022 à 2026, écrites de 10:51:50 à 10:52:20, pèsent 1805 à 1865 octets.
  La carte de l'année 0 est vide en prod aussi (Q9, corrigé).

## Réponses de l'utilisateur et vérifications du 2026-10-26

- `APP_NAME` et `CACHE_PREFIX` en prod (règle 9) : « c'est possible ». Vérifié de l'extérieur : le
  cookie de session de prod s'appelle `laravel-session` (`curl -s -o /dev/null -D - https://cimeo.sparken.fr/login`,
  2026-10-26 08:18:51 UTC, ligne `set-cookie: laravel-session=…`), nom tiré d'`APP_NAME` par
  `config/session.php` (l. 130-133, `Str::slug(APP_NAME)` suivi de `-session`, sauf
  `SESSION_COOKIE`) : `APP_NAME` n'est pas réglé en prod, ou vaut « Laravel », d'où le préfixe
  `laravel-cache-` (Q2 ; déduit, sauf `SESSION_COOKIE` réglé à cette même valeur).
- Déploiements à la main : « normalement non mais cela a pu arriver » ; le dernier vidage reste
  daté par le repère du 2026-10-22 et la mesure TC2.

## Q10 — Purge planifiée des lignes expirées et index sur `expiration`

Recherche faite le 2026-10-26 sur `app`, `routes`, `bootstrap`, `config`, `database`, `resources/js`, `tests`, le framework (`vendor`, en lecture), `deploy.sh` (lu avec l'outil Read) et les requêtes d'audit versionnées.

**Ce que le chantier ne casse pas : aucune lecture.** Le store `database` du framework est le seul chemin de l'application vers la table : `get()` passe par `many()`, qui ne rend que les lignes à `expiration` future et supprime les lignes expirées des seules clés lues (`sed -n '113,116p;150,156p' vendor/laravel/framework/src/Illuminate/Cache/DatabaseStore.php`). Aucun code ne lit ni n'écrit la table en SQL (`git grep -n -E "table\('cache'\)|FROM cache\b" -- app routes bootstrap config database tests ':!database/audit'` → seule la migration de création). Une ligne à `expiration` passée n'est donc jamais rendue, et la supprimer ne change aucune valeur lue. Lecteurs et écrivains vérifiés un par un :
- Les 52 `Cache::remember` de 14 fichiers et les 33 `Cache::forget` de 16 fichiers (`git grep -c -E "Cache::remember\(" -- app` ; `git grep -c -E "Cache::forget\(" -- app`) : réchauffages `admin:warm-status` (toutes les 4 min), `dashboard:warm`, `analytics:warm` et `carte:warm` (toutes les 30 min), `cessions:warm-analyse` (11:45 Paris) et `cessions:warm-marche` (11:50 Paris), commandes de scores, de valorisation, de vendeurs et de NAF, pages au premier appel à froid. Une clé expirée que la purge enlève est celle que le prochain appel aurait supprimée puis recalculée, y compris les caches de 1800 s de l'Analyse et le top acquéreurs de 3600 s (`app/Repository/CessionsRepository.php:339`, `:396`, `:487`, `:615`, `:702`) : le calcul à froid du visiteur ne change pas.
- Les réponses Saloon d'`InseeConnector` et de `BodaccConnector`, 86400 s (`app/Http/Integrations/Insee/InseeConnector.php:24-26`, `app/Http/Integrations/Bodacc/BodaccConnector.php:23-25`), sont gardées avec la durée de leur ligne et servies seulement avant leur expiration (`sed -n 27,29p vendor/saloonphp/cache-plugin/src/Drivers/LaravelCacheDriver.php` ; `vendor/saloonphp/cache-plugin/src/Http/Middleware/CacheMiddleware.php:53` et `:62`).
- Les jetons `inpi_jwt_token` (82800 s) et `dila_oauth_token` (3300 s, jamais écrit) sont redemandés à l'API une fois expirés (`app/Http/Integrations/Inpi/InpiConnector.php:27-28` et `:68` ; `app/Http/Integrations/Dila/DilaConnector.php:25-26` et `:58`).
- Les limiteurs (`throttle`, limiteur de connexion de Fortify, `RateLimiter::hit` de `CompanyLookupController`, `MesDonneesController` et `VendeurEnrichmentController`, `git grep -n "RateLimiter::" -- app`) écrivent un compteur et une clé `:timer` de même durée (`sed -n 164,172p vendor/laravel/framework/src/Illuminate/Cache/RateLimiter.php`) : la purge efface ensemble les deux clés expirées, dont les clés en clair du limiteur de connexion (6 en dev, toutes expirées, comptées sans être lues).
- Le worker de `queue` relit `illuminate:queue:restart` à chaque tour de boucle (`vendor/laravel/framework/src/Illuminate/Queue/Worker.php:814`, `vendor/laravel/framework/src/Illuminate/Queue/Console/WorkCommand.php:148`) ; le scheduler ne lit `illuminate:schedule:interrupt` que pour des tâches de moins d'une minute, absentes (`vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleRunCommand.php:116-118`). Aucune de ces clés n'est écrite (`git grep -n -E "queue:restart|schedule:interrupt|forever\(" -- . ':!vendor' ':!database/audit'` → vide).
- Les verrous du scheduler vont dans `cache_locks`, pas dans `cache` (`vendor/laravel/framework/src/Illuminate/Console/Scheduling/CacheEventMutex.php:43-46` et `:62-65`) : hors chantier.
- `deploy.sh` vide toute la table à l'étape 7 (`optimize:clear`, l. 143, qui lance `cache:clear`, donc `flush()` : `vendor/laravel/framework/src/Illuminate/Foundation/Console/OptimizeClearCommand.php:63`, `vendor/laravel/framework/src/Illuminate/Cache/Console/ClearCommand.php:68`, `DatabaseStore.php:431-434`) et relance tout `*:warm` à l'étape 7c (l. 180). La purge ne remplace pas ce vidage, qui invalide aussi les clés après un changement de code.
- `AdminStatusService` ne lit pas la table : son décompte des tables ne la nomme pas (`sed -n 145,170p app/Services/AdminStatusService.php`).
- Les tests tournent en store `array` (`phpunit.xml:25`) et aucun ne lit la table (`git grep -n -E "table\('cache'|DatabaseStore|Cache::store" -- tests` → vide).

**Ce qu'il faut toucher, en plus d'une commande et d'une migration.**
1. `bootstrap/app.php` : une tâche avec `->timezone('Europe/Paris')` (`CLAUDE.md`, Tâches planifiées) et un `withoutOverlapping(n)` en minutes, borné sous l'intervalle (`sed -n 36,41p bootstrap/app.php`). Ce doit être une commande artisan : `RecordCronRun` n'enregistre pas une fermeture (`sed -n 41,44p app/Listeners/RecordCronRun.php`), qui échapperait à `cron_runs` et au récapitulatif du soir. Son premier mot doit être unique, le récapitulatif regroupant par ce mot (`app/Console/Commands/CronDigestCommand.php:115-123`). Son nom ne doit pas finir par `:warm` : l'étape 7c de `deploy.sh` lance toute commande qui répond à `:warm(-|$)` (l. 180).
2. `AdminStatusService::buildCrons()` liste les crons en dur (`app/Services/AdminStatusService.php:428-451`) : sans une ligne ajoutée, la page Admin ne montre pas la purge ; cette liste est déjà fausse (R16).
3. La migration d'index est une migration nouvelle : celle d'origine est passée en prod (`grep -E '^L4b\s+2\s' database/audit/complement-divers-laravel-prod.txt` → `L4b 2 1 0001_01_01_000001_create_cache_table`). La base de test la passera par `RefreshDatabase` (`tests/CLAUDE.md`, § 1).
4. Un test de la purge doit écrire lui-même dans la table `cache` de la base de test, le store des tests étant `array`.
5. Requêtes d'audit versionnées qui lisent la table : `complement-divers.sql`, `complement-divers-technique.sql` (TC1, TC2, TC2b, TC3, TS3) et `complement-divers-laravel.sql` (`git grep -l -E "FROM cache\b|cache_locks" -- database/audit/*.sql`), et `mesures-base.sql` pour toutes les tables. Après la purge, TC2 ne date plus le dernier vidage, et les comptes de lignes expirées des preuves (`cache.md` Q6 à Q8, prod et dev) ne se rejouent plus.

**Ce qui peut casser pendant la purge, et comment la mener.**
1. Sans index, la sélection lit toute la table (sur la dev, `EXPLAIN SELECT key FROM cache WHERE expiration <= UNIX_TIMESTAMP() LIMIT 1000` → `type ALL`, `key NULL`). En `REPEATABLE-READ`, isolation de la prod (`grep -n '^M22b' database/audit/complement-scores-relecture-prod.txt` → `M22b REPEATABLE-READ 50 31536000`), un `DELETE` sans index utile verrouille chaque ligne lue jusqu'à sa validation (comportement documenté d'InnoDB, non rejoué) : les écritures concurrentes des réchauffages, de Saloon et des limiteurs attendent jusqu'à 50 s, puis échouent. Poser l'index d'abord, puis supprimer par lots courts (`->limit(…)->delete()` en boucle), chacun validé à part.
2. Même avec l'index, une page, un réchauffage ou Saloon qui supprime au même instant la même ligne expirée par sa clé (`forgetManyIfExpired`, `DatabaseStore.php:410-421` ; `$driver->delete`, `CacheMiddleware.php:62`) peut s'interbloquer avec la purge, qui passe par l'index ; InnoDB annule alors la transaction qui a écrit le moins de lignes, le plus souvent celle de l'appelant, dont `Cache::remember` lève une erreur (supposé, non rejoué). D'où des lots de quelques centaines de lignes et un créneau hors des réécritures de clés expirées : hors des écrivains Saloon (environ 23:30 à 05:30, 11:00, 16:00 à 19:45 et 21:00 Paris : `bootstrap/app.php` l. 130, 141, 155, 219, 252, 276 ; durées aux commentaires des l. 133 et 152) et des réchauffages de 11:45 et 11:50 Paris (l. 290, 305), à une minute qui n'est ni :00, ni :30, ni un multiple de 4 (l. 320, 335, 350, 365). Par exemple 09:10 Paris, une fois par jour, les réponses expirant 24 h après leur écriture.
3. La migration d'index passe pendant la coupure : `deploy.sh` lance `migrate --force` à l'étape 5 (l. 132), après l'arrêt de tous les conteneurs (l. 73) et le redémarrage de `app` et `db` seuls (l. 96) ; nginx, scheduler et queue ne repartent qu'à l'étape 7b (l. 168). Aucune autre session n'est donc ouverte. En MySQL 8.4, `ADD INDEX` se fait en place, sans copie de la table ni blocage des écritures, avec un verrou de métadonnées exclusif bref au début et à la fin (documentation de MySQL 8.4, non rejoué). Hors coupure, une attente de ce verrou bloquerait toute requête sur `cache` derrière elle pendant `lock_wait_timeout`, 31536000 s en prod (M22b) : jamais de `migrate` à la main, site ouvert. L'index se construit avant le vidage de l'étape 7 (l. 143), donc sur la table pleine : 149.44 Mo le 2026-10-20, 3 j 19 h après un déploiement (`database/audit/mesures-prod-2026-10-20.txt`, l. 6). Durée supposée de quelques secondes : une lecture complète de la table de dev, 1126350848 octets et 82648 lignes, a pris 2.56 s le 2026-10-26 à 09:01 UTC (`SELECT COUNT(*), MIN(expiration), MAX(expiration) FROM cache FORCE INDEX (PRIMARY)`, encadré de `NOW(6)`).
4. Le gabarit du framework crée aujourd'hui `expiration` en `bigInteger` indexé, dans `cache` comme dans `cache_locks` (`sed -n 14,24p vendor/laravel/framework/src/Illuminate/Cache/Console/stubs/cache.stub` → `$table->bigInteger('expiration')->index();`, deux fois). L'index seul suffit à la purge. Passer de `int` à `bigint` reconstruirait la table par copie, écritures bloquées, avec autant de place libre que la table (documentation de MySQL 8.4), pour un gain nul aujourd'hui : le seul débordement possible, un `forever()` écrit après le 2028-01-22 03:14:07 UTC, n'a aucun écrivain (erreur 12).
5. Aucune sauvegarde de la prod (#125 abandonnée). La purge ne supprime que des lignes que ni le store ni Saloon ne servent plus : aucune perte de donnée servable. Lancer avant elle toute mesure d'audit qui a encore besoin des lignes expirées (TC2).
6. Place disque : un `DELETE` ne rend pas la place au système de fichiers ; InnoDB la réutilise, et la table se stabiliserait autour d'un ou deux jours de réponses (environ 25 millions d'octets de valeurs par jour, `cache.md` Q8 (2)). Le binlog de prod, actif et gardé 2 jours (`sed -n 157p docker-compose.prod.yml` → `--binlog-expire-logs-seconds=${BINLOG_EXPIRE:-172800}`), recevra l'image des lignes supprimées, du même ordre : négligeable. `OPTIMIZE TABLE` rendrait la place au prix d'une reconstruction : inutile.
7. Le scheduler de dev tourne dès `docker compose up -d` (`CLAUDE.md`, Commandes) et lancera la purge sur la base de dev : 73821 des 82648 lignes de dev étaient expirées le 2026-10-26 à 08:55 UTC (`SELECT COUNT(*), SUM(expiration <= UNIX_TIMESTAMP()) FROM cache`, dev).


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Croissance quotidienne surestimée (Fiabilité (1)).** La fiche : « environ 4750 réponses par jour s'accumulent ». Juste : 4750 est le plus fort des deux seuls jours complets mesurés (le 2026-10-23) ; le 2026-10-24 n'en compte que 2369, et les preuves écrivent « environ 3530 réponses … par jour ». Ces deux jours tombent de plus pendant la panne du site (erreur 8) : seules les tâches planifiées écrivaient. `grep -E '^TC2\s' database/audit/complement-divers-technique-prod.txt` → `TC2 2026-10-22 1075 …` · `TC2 2026-10-23 4750 …` · `TC2 2026-10-24 2369 …` · `TC2 2026-10-25 831 …` ; `grep -n -E "3530|4750" database/audit/preuves/cache.md` → `375: … environ 3530 réponses` · `517: … environ 3530 réponses` · `665: … 4750 le 23, 2369 le 24 …`. À écrire : « environ 3500 réponses par jour (4750 le 2026-10-23, 2369 le 2026-10-24, tâches planifiées seules pendant la panne du site) ».

2. **Entrepreneurs individuels « gardés bien au-delà de 24 h » (Fiabilité (1)).** La fiche : « 1819 réponses d'entrepreneurs individuels (des personnes physiques) gardées bien au-delà de 24 h ». Juste : TC1 compte les 1819 parmi toutes les réponses INSEE, expirées ou non ; 265 réponses INSEE n'étaient pas expirées (8237 − 7972), donc au moins 1554 des 1819 l'étaient. Les réponses expirées ont jusqu'à 70 h (la plus ancienne écrite le 2026-10-22 à 21:30:00 UTC, mesure du 2026-10-25 à 19:45 UTC). `git grep -n "entrepreneurs_individuels" -- database/audit/complement-divers-technique.sql` → `124: SUM(LOCATE('"categorieJuridiqueUniteLegale":"1000"', value) > 0) AS entrepreneurs_individuels,` (aucune condition sur `expiration`) ; `grep -E '^TC1\s+saloon_insee' database/audit/complement-divers-technique-prod.txt` → `TC1 saloon_insee 8237 44175077 7972 1819 2026-10-23 21:30:00 2026-10-26 15:03:54`. À écrire : « 1819 réponses d'entrepreneurs individuels (des personnes physiques), dont au moins 1554 expirées, gardées jusqu'à 70 h après leur écriture (TC1, 19:45 UTC) ».

3. **(forme) Deux mesures mêlées sans le dire (Fiabilité (1)).** La fiche : « la forme `#`, 9024 lignes et 63096200 octets (97.8 % des valeurs), est faite des réponses Saloon (8237 INSEE, 788 BODACC) ». Juste : 9024 et 63096200 sont de 10:36 UTC (`complement-divers-prod.txt`), 8237 et 788 de 19:45 UTC (TC1) ; leur somme, 9025, ne fait pas 9024, une réponse ayant été écrite entre-temps, à 15:03:54 UTC. `grep -E '^laravel-cache-#' database/audit/complement-divers-prod.txt` → `laravel-cache-# 9024 63096200 8168` ; `grep -E '^(debut|TC1|TC2\s+2026-10-25)' database/audit/complement-divers-technique-prod.txt` → `debut 2026-10-25 19:45:44.003091` · `TC1 saloon_insee 8237 …` · `TC1 saloon_bodacc 788 …` · `TC2 2026-10-25 831 … 2026-10-25 10:00:02 2026-10-25 15:03:54` ; TC2b, de 10:00 à 10:14 UTC, en compte 830. À écrire : « (8237 INSEE et 788 BODACC à 19:45 UTC, TC1) ».

4. **Préalable faux du chantier : la purge n'efface aucune réponse Saloon encore servable.** La fiche : « la purge efface aussi des réponses Saloon relues dans la journée, sans perte (24 h) ». Juste : une purge des lignes à `expiration` passée ne touche que des lignes que ni le store ni Saloon ne servent plus ; Saloon garde chaque réponse avec la durée de sa ligne et ne la sert qu'avant son expiration. `sed -n '150,156p' vendor/laravel/framework/src/Illuminate/Cache/DatabaseStore.php` → `return $cache->expiration > $currentTime;` … `$this->forgetManyIfExpired(` ; `sed -n 27,29p vendor/saloonphp/cache-plugin/src/Drivers/LaravelCacheDriver.php` → `$this->store->set($key, serialize($cachedResponse), $cachedResponse->ttl);` ; `grep -n -E "hasNotExpired\(\)|driver->delete" vendor/saloonphp/cache-plugin/src/Http/Middleware/CacheMiddleware.php` → `53: … $cachedResponse->hasNotExpired()) {` · `62: $driver->delete($cacheKey);`. À écrire : « sans perte : la purge ne supprime que des lignes que le store et Saloon ne servent déjà plus ».

5. **Créneau du chantier incomplet, verrous oubliés.** La fiche : « hors des réchauffages (minutes :00 et :30) ». Juste : `admin:warm-status` écrit toutes les 4 min, les réchauffages du module Cessions à 11:45 et 11:50 Paris, et les écrivains Saloon la nuit, à 11:00, l'après-midi et à 21:00 Paris ; surtout, sans index, la sélection de la purge lit toute la table, et en `REPEATABLE-READ`, isolation de la prod, un `DELETE` qui lit toute la table verrouille chaque ligne lue jusqu'à sa validation (comportement documenté d'InnoDB, non rejoué) : les écritures concurrentes attendent jusqu'à 50 s, puis échouent. `grep -n -E "command\('(admin:warm-status|cessions:warm-analyse|cessions:warm-marche|bodacc:scan|bodacc:scan-year |bodacc:reenrich-cession-naf|bodacc:enrich-sirene)" bootstrap/app.php` → `130`, `141`, `155`, `219`, `252`, `276`, `290`, `305`, `319` ; `sed -n 320p bootstrap/app.php` → `->everyFourMinutes()` ; sur la dev, `EXPLAIN SELECT key FROM cache WHERE expiration <= UNIX_TIMESTAMP() LIMIT 1000` → `type ALL`, `key NULL` ; `grep -n '^M22b' database/audit/complement-scores-relecture-prod.txt` → `M22b REPEATABLE-READ 50 31536000`. Créneau et façon de mener : Q10.

6. **(forme) Préalable de sauvegarde absent du chantier.** Les autres suppressions et purges de la famille l'écrivent ; celle du cache non. `grep -n -o "aucune sauvegarde de la prod (#125 abandonnée)" audit-base.md | cut -d: -f1` → `324`, `360`, `372`, `492` (public_contracts, csv_imports, cron_runs, vendeur_potentiels_new), pas `408`. À ajouter : « aucune sauvegarde de la prod (#125 abandonnée), sans perte : lignes que le store ne sert plus ».

7. **« Touche » incomplet.** La fiche : « Touche : une commande planifiée et une migration d'index ». Juste : il faut aussi une ligne dans la liste en dur des crons de la page Admin (`app/Services/AdminStatusService.php:428-451`), une commande artisan et non une fermeture, que `RecordCronRun` n'enregistre pas (`sed -n 41,44p app/Listeners/RecordCronRun.php` → `return; // tâche closure / sans commande artisan`), un nom qui ne finit pas par `:warm`, sinon l'étape 7c de `deploy.sh` la lance à chaque déploiement (l. 180, motif `:warm(-|$)`, lu avec l'outil Read), `->timezone('Europe/Paris')` (`CLAUDE.md`, Tâches planifiées), et un test qui écrive dans la table, les tests tournant en store `array` (`phpunit.xml:25`). Liste complète : Q10.

8. **Mesures de prod prises pendant la panne du site (Fiabilité (1) et (4)).** La fiche : « (dev ; aucune en prod le 2026-10-25) » pour les clés du limiteur de connexion, et un rythme de réponses par jour. Juste : les deux mesures de prod du cache (10:36 et 19:45 UTC le 2026-10-25) tombent pendant la panne du site, du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC : personne ne pouvait se connecter ni ouvrir une page. L'absence de clé de limiteur et de clé écrite à la visite ne dit rien du service normal, et le rythme ne compte que les tâches planifiées. `sed -n 486,490p database/audit/preuves/sessions.md` → « … le site a rendu des erreurs 502 du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC (14876 refus de connexion dans le journal de nginx) … » ; `grep -E '^TC1\s' database/audit/complement-divers-technique-prod.txt | cut -f2` → `saloon_insee` · `saloon_bodacc` · `cle_nommee` (aucune sorte `limiteur_*`). À écrire : « aucune en prod le 2026-10-25, pendant la panne du site (#304) ».

9. **(précision) Lecteurs et écrivains incomplets.** La fiche, Lue par : « pages de l'accueil, des modules Cessions, Vendeur, Analytics, Admin ». Juste : lisent aussi `/tableau-de-bord` (`app/Repository/CompanyRepository.php:50` et `:106`), `/opportunites` et la fiche entreprise (`app/Http/Controllers/OpportunitiesController.php:194`, `app/Http/Controllers/Company/CompanyController.php:61`), `/entreprises-actives` (`app/Repository/SireneRepository.php:354`, `:423`, `:440`), et le worker de `queue`, qui relit `illuminate:queue:restart` à chaque tour de boucle (`grep -n "illuminate:queue:restart" vendor/laravel/framework/src/Illuminate/Queue/Worker.php` → `814`). Écrite par oublie les `Cache::forget` des commandes de scores, de valorisation, de vendeurs et de NAF (`git grep -n "Cache::forget" -- app/Console/Commands` → `CalculateOpportunityScoresCommand.php:134` … `RecomputeNafFamillesCommand.php:250`). `git grep -n -E "Route::get\('/'|tableau-de-bord|'/opportunites'" -- routes` → `routes/web.php:17`, `:32`, `:45`.

10. **(forme) Fiabilité (1) en une phrase de 565 caractères.** `sed -n 406p audit-base.md | grep -o -E "\(1\) Taille.*R78\. \(2\)" | awk '{print length($0) - 4}'` → `565`. Couper : forme `#` et sa composition ; lignes expirées et leur cause ; croissance quotidienne ; données de personnes physiques.

11. **(preuves) Heure du redémarrage de MySQL fausse de 1 min 52 s.** `cache.md` Q5 : « a redémarré le MySQL de prod à 21:15:32 (M18b : 196621 s de service le 2026-10-25 à 03:52:33) … vidage entre 21:15:32 et 21:23:24 », et Q7 : « du vidage du 2026-10-22, de 21:15 à 21:23 ». Juste : M18b n'a pas d'heure de lecture (la requête a duré de 03:52 à 03:54 UTC) ; L1 calcule le démarrage au même instant que la durée de service : 2026-10-22 21:17:24 UTC, ce que `cache_locks.md` écrit. Vidage entre 21:17:24 et 21:23:24 UTC. `grep -E '^L1\s' database/audit/complement-divers-laravel-prod.txt` → `L1 282 0 0 0 0 0 77 1 2026-10-26 08:27:34.106671 2026-10-22 21:17:24.000000` ; `git grep -n "demarrage_serveur" -- database/audit/complement-divers-laravel.sql` → `42: DATE_SUB(NOW(), INTERVAL (SELECT VARIABLE_VALUE … 'Uptime') SECOND) AS demarrage_serveur;` ; `grep -n -E "21:15|21:17" database/audit/preuves/cache.md database/audit/preuves/cache_locks.md` → `cache.md:298`, `:299`, `:372` · `cache_locks.md:407`.

12. **(preuves) Plafond de la colonne `expiration` : 2028 pour un `forever`, pas 2038.** `cache.md` Q1 : « `expiration int` signé (…, plafond en 2038) … aucun `forever` dans le code, seul cas qui buterait sur 2038 ». Juste : `forever()` écrit une expiration à 315360000 s (10 ans) ; à partir du 2028-01-22 03:14:07 UTC, elle dépasse l'`int` et MySQL strict refuse l'écriture. Le seul écrivain `forever` est `queue:restart` du framework, jamais lancé. `sed -n 327,330p vendor/laravel/framework/src/Illuminate/Cache/DatabaseStore.php` → `return $this->put($key, $value, 315360000);` ; sur la dev, `SELECT FROM_UNIXTIME(2147483647 - 315360000)` avec `time_zone` UTC → `2028-01-22 03:14:07` ; `grep -n "forever(" vendor/laravel/framework/src/Illuminate/Queue/Console/RestartCommand.php` → `55` ; `git grep -n -E "queue:restart|schedule:interrupt|forever\(" -- . ':!vendor' ':!database/audit'` → vide.


### Doutes

1. Fiabilité (1) est rattachée à R78, que le chantier range dans « N'en fait pas partie : la durée des réponses Saloon … (R78, R79) » : l'accumulation des lignes expirées, que corrige la purge B1, et la durée des réponses ne sont pas le même défaut. À trancher en versant R78 : (1) renvoie au chantier B1, comme `csv_imports` (« aucune réparation : chantier B1 »), ou R78 ne porte que la durée. `sed -n 406p audit-base.md | grep -o -E "R7[89]|R80"` → `R78` · `R79` · `R80` · `R78` ; `sed -n 408p audit-base.md | grep -o "(R78, R79)"` → `(R78, R79)`.
2. « et trouvaille pour D1c » (Fiabilité (2)) : D1c (#288) est fusionné depuis le 2026-10-22 (`git log --format="%h %ad %s" --date=short --grep="288" -2` → `d1cd501 2026-10-22 Merge pull request #299 from MaximeMonnier/288-auditer-tables-bodacc`). La carte « Top acquéreurs par volume déclaré », jamais montrée dans la vue par défaut, est une fonction cassée pour l'utilisateur : `CLAUDE.md` (« Avant de rendre la main », point 3) demande d'en proposer une issue, pas de la renvoyer à un ticket clos.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### cache$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : environ 3530 réponses par jour en moyenne, 4750 au plus).
2. Corrigée dans la fiche (Fiabilité (1) : au moins 1554 des 1819 expirées).
3. Corrigée dans la fiche (Fiabilité (1) : heure de chaque mesure dite).
4. Corrigée dans la fiche (Chantier B1 : la purge n'efface que des lignes que personne ne sert).
5. Corrigée dans la fiche (Chantier B1 : créneau complet et verrous en `REPEATABLE-READ`).
6. Corrigée dans la fiche (Chantier B1 : préalable de sauvegarde écrit).
7. Corrigée dans la fiche (Chantier B1 : commande artisan, nom sans `:warm`, liste Admin, requêtes d'audit).
8. Corrigée dans la fiche (Couverture et Fiabilité (4) : mesures prises pendant la panne du site).
9. Corrigée dans la fiche (Lue par : tableau de bord, Opportunités, fiche entreprise).
10. Corrigée dans la fiche (Fiabilité (1) coupée en phrases courtes).
11. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : MySQL de prod a démarré le 2026-10-22 à 21:17:24 UTC (L1), pas à 21:15:32.
12. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : un `forever` écrirait une expiration au-delà de l'`int` dès le 2028-01-22 03:14:07 UTC ; aucun `forever` dans le code.

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table, chacun
tranché par une commande ; la sortie complète est à la question citée.

1. Écart A/B tranché : préfixe de prod déduit du code et de `docker-compose.prod.yml` (A) / supposé,
   lecture refusée (B) → A ; `grep -n -c -E 'APP_NAME|CACHE_PREFIX' docker-compose.prod.yml`,
   `grep -n -c 'env_file' docker-compose.prod.yml` (15:50) ; `0` et `0` ; reste à confirmer par
   l'utilisateur (Q2).
2. Écart A/B tranché : `bodacc:scan-year` écrit des réponses INSEE par `enrichLastBatch` (B seul) →
   reprouvé ; `sed -n 400,412p app/Console/Commands/BodaccScanYearCommand.php | grep -n -E 'function|enrichWithSirene'` (15:51) ;
   `3: private function enrichLastBatch(…) · 13: $service->enrichWithSirene($siren);` (Q3).
3. Écart A/B tranché : `dila_oauth_token` « vu ni en dev ni en prod » (A) / « jamais écrit, aucune
   requête envoyée » (B) → B, précisé : le service a des méthodes d'appel, aucune n'est appelée ;
   `git grep -n -E -- '(searchCode|…|getTexteComplet)\(' -- app routes resources/js | grep -v -E 'function …'` (15:57) ; `(aucune sortie)` (Q3).
4. Écart A/B tranché : vidage à chaque déploiement depuis le 2026-03-17 et procédure manuelle (B
   seul) → reprouvés sans nommer `deploy.sh` dans une commande ;
   `git log --format='%h %ad %s' --date=short -S'optimize:clear' --name-only`,
   `grep -n -E 'cache:clear|optimize:clear|…' DEPLOY.md` (15:35-15:41) ; `5aa7278 2026-03-17 maj deplpoy · deploy.sh` et `288:docker exec laravel-inertia-app-prod php artisan cache:clear` (Q3).
5. Écart A/B tranché : top acquéreurs de 3600 s, calcul à froid dans la requête HTTP après 12:50
   Paris (A) / « Analyse et Marché à 93600 s : aucun calcul à froid entre deux passages » (B) → A ;
   `sed -n 698,720p app/Repository/CessionsRepository.php`, `grep -n "TTL_MEDIUM" app/Support/CacheKeys.php` ;
   `702: … CacheKeys::TTL_MEDIUM … · 247: const TTL_MEDIUM = 3600;` (Q5, Q8 (6)).
6. Écart A/B tranché : dernier vidage de dev entre le 2026-08-23 à 02:36 et le 2026-08-24 à 09:14 (A)
   / aucun depuis le 2026-08-24 à 10:04 (B) → entre le 2026-08-23 à 02:36:40 et le 2026-08-24 à
   10:04:27, heure d'écriture de la plus vieille ligne gardée (600 s avant son expiration) ;
   requêtes de Q6 (15:40-15:41) ; `2026-08-24 10:14:27 … · 2026-08-23 … 02:36:40` ;
   `grep -n -E 'Cache::remember' app/Http/Controllers/ModuleCessions/StatsController.php` ; `165: … cessionsVueEnsemble($year), 600, …` (Q6).
7. Écart A/B tranché : aucune ligne au préfixe de prod dans la table restaurée, « cause inconnue :
   lignes non copiées, ou vidage antérieur » (B) / non relevé (A) → expliqué par le même vidage
   d'août, qui aurait effacé toute ligne copiée ; requête de Q6 (15:40) ; `au_prefixe_de_prod 0` (Q6).
8. Écart A/B tranché : 28 formes en dev (B) / non compté (A) → 29 ;
   `sed -n '2,30p' $Cd | wc -l` et l'`awk` de Q7 (15:46) ; `29` (Q7).
9. Écart A/B tranché : à 10:36, « un `bodacc:scan` de 11:00 Paris encore en cours » (A, supposé) /
   « fin au plus tard 09:09:45 pour un départ à 09:00 » dans la copie de prod (B) → les 77 passages
   de la copie de prod finissent entre 09:00:05 et 09:23:53 ; sans doute fini à 10:36 (supposé),
   TC2b le dira ; requête des fins par commande, `cron_runs.md`, Q8 (1) (15:37) ;
   `copie_prod bodacc:scan 77 09:00:05 09:23:53` (Q7).
10. Écart A/B tranché : la clé Saloon contient la clé d'API INSEE (A seul) → reprouvé ;
    `grep -n -E 'X-INSEE|…' app/Http/Integrations/Insee/InseeConnector.php` et `CacheKeyHelper.php` (15:51) ;
    `37: 'X-INSEE-Api-Key-Integration' => env('INSEE_API_KEY'), · 21: $headers = $pendingRequest->headers()->all();` (Q3, Q8 (4)).
11. Écart A/B tranché : réponses INSEE de personnes physiques comptées (A : 10705 entrepreneurs
    individuels, 1500 à diffusion partielle) / contenu supposé, valeurs non lues (B) → A, recompté :
    10706, 1500, 60758 expirées sur 71084 à 15:41 ; requête de Q8 (7) ; `71084 10706 1500 60758`.
12. Écart A/B tranché : caches internes de 1800 s toujours expirés hors de la demi-heure du
    réchauffage (B seul) → reprouvé ; `grep -n -E 'Cache::remember\(\$cacheKey, 1800' app/Repository/CessionsRepository.php` (15:52) ;
    `339, 396, 487, 615` (Q3, Q8 (8)).
13. Écart A/B tranché : plus grosse valeur de dev, 10037090 octets, clé morte (B seul) → reprouvé ;
    requête de Q1 (15:40) ; `vendeur.acquereurs_all_vN_N_H 10037090`.
14. Écart A/B tranché : « la carte Top acquéreurs n'apparaît jamais » (A) / « rien de faux à
    l'écran » (B) → les deux : le cache ne sert rien de faux, la carte vide vient de la lecture de
    `bodacc_scan` par le module Cessions ; requêtes de Q9 (15:21) ; `lignes_scan_year_0 0 · …v2.0_10 6 1` (Q8 (10), Q9).
15. Écart A/B tranché : durée de `carte.actives_count` « non lue » (A) / 86400 s (B) → B ;
    `git grep -n -E "…ENTREPRISES_ACTIVES" -- app` (15:41) ; `CarteController.php:616: CacheKeys::ENTREPRISES_ACTIVES_TTL, · CacheKeys.php:259: const ENTREPRISES_ACTIVES_TTL = 86400;` (Q3).
16. Écart A/B tranché : jusqu'à 96 s à froid pour le module Vendeur après un vidage (B seul) →
    reprouvé ; `sed -n 250,258p app/Support/CacheKeys.php` (15:49) ; `cold path jusqu'à ~96 s` (Q9).
17. Écart A/B tranché : aucune page à clé de visite ouverte entre le dernier vidage et la mesure (B
    seul) → reprouvé pour `/` : sa clé s'écrit à chaque affichage et aucun code ne l'oublie ;
    l'absence de `opportunities.stats` seule ne prouverait rien ; `git grep -n -E "VENDEUR_PLAN_CESSION_BY_DEPT|OPPORTUNITIES_STATS|ENTREPRISES_ACTIVES" -- app` (15:41) ;
    `VendeurRepository.php:1268 … · CacheKeys.php:237: self::OPPORTUNITIES_STATS,` (Q3, Q7).

Faits ajoutés par la fusion, absents des deux relevés : la date du dernier vidage de prod, prouvée
par le repère `deploy-20261022-212324` et le redémarrage du MySQL (A et B la supposaient, Q5) ; la
règle « ≥ 3× » de `CacheKeys.php` et les 1.08 fois de l'Analyse et du Marché (Q5) ; la photo unique
d'une instruction, qui rend la somme des formes égale au total par construction (Q7) ; la liste des
tâches qui n'écrivent pas le cache, bien qu'en cours le dimanche matin (Q7).
