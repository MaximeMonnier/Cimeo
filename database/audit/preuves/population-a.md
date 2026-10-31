# Population A — procédures collectives (#292, D1g)

Preuves de l'étape 3 (fusion des relevés A et B) de `database/audit/METHODE.md`, au commit `8af3abf`
(branche `292-mesurer-population-a`), depuis la racine du dépôt. Les relevés A et B ont été faits sans
se voir le 2026-10-31 de 11:56 à 12:56 Paris (CET, UTC+1) et restent hors du dépôt ; chaque fait n'est
écrit ici qu'une fois, avec la commande la plus directe, et chaque écart entre eux est tranché par une
commande relancée par la fusion le 2026-10-31 de 12:07 à 12:47 UTC (13:07 à 13:47 Paris). Adaptation
de la méthode validée par l'utilisateur le 2026-10-31 : Q1-Q2 repris des fiches `bodacc_announcements`
(D1c) et `companies` (D1d) ; Q3 à Q9 sur le parcours d'une procédure (Q3 : par où elle entre et fait
une cible ; Q4 : qui lit la population A ; Q5 : crons et caches ; Q6 : historique des écrivains ; Q7 :
comptes ; Q8 : écarts chiffrés et leur cause ; Q9 : conséquences) ; Q10 viendra de la relecture neutre.

- `DEV "<requête>"` : `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" -e "SET SESSION TRANSACTION READ ONLY; SET time_zone = \"+00:00\"; <requête>"'`, sur la base de dev, en lecture seule ; `DEV < <fichier>` : la même commande avec `--skip-column-names` au lieu de `-e`, le fichier commençant par `SET SESSION TRANSACTION READ ONLY;`. Le serveur de dev est en UTC.
- `API21` : `https://bodacc-datadila.opendatasoft.com/api/explore/v2.1/catalog/datasets/annonces-commerciales` (API publique : comptes et exports officiels). `API1` : `https://bodacc-datadila.opendatasoft.com/api/records/1.0/search/` (l'API qu'interroge l'app, `GetBodaccAnnouncements::resolveEndpoint()`).
- `S` : dossier de travail de la fusion, hors dépôt, `/tmp/claude-1001/-home-maxime-sparken-Cimeo/3d432ed2-71f0-42ba-9174-8207cdf54d04/scratchpad/fusion` : exports officiels dans `S/api`, scripts dans `S/scripts`, sorties dans `S`. Les scripts Python se lancent en `python3 -I`.
- Base de chaque mesure : **prod** (sorties versionnées `database/audit/*-prod*.txt`, surtout `complement-population-a-prod.txt`, requête `complement-population-a.sql` du commit `4a81b68`, lue le 2026-10-31 à 10:55:28 UTC) ; **dev** (base de développement, que ses propres tâches planifiées écrivent encore : chiffre daté) ; **copie de prod** (lignes de dev créées avant le 2026-08-17 15:00 UTC, identiques à celles de la prod, Q7 (c)) ; **officiel** (API du BODACC, lue le 2026-10-31) ; **code** (dépôt au commit `8af3abf`).
- Termes : « famille » = 2e segment de `content` égal à « Procédures collectives » (comme PA1) ; « distinctes » = `external_id` distincts ; « avec SIREN » = annonce officielle dont `registre` porte un numéro à 9 chiffres ; « rejetée » = classée `other` par les mots-clés de `CompanyQualifier::qualifyAnnouncement()`, donc non gardée depuis `991fffb` ; « qualifiée » = classée liquidation, redressement ou sauvegarde ; « lue » = présente à `is_collective_procedure = 1` chez une entreprise au SIREN non vide, donc vue par l'app chez la bonne entreprise ; « jamais lue » = absente parce que son entreprise n'a pas été lue au BODACC après la parution (entreprise absente de `companies`, ligne vendeur jamais synchronisée, ou dernière synchronisation avant la parution).

## En bref

- Officiel : 397172 procédures collectives publiées de 2024-10 à 2026-09 ; les deux relevés et la fusion lisent les mêmes 24 comptes (Q7 (a)).
- Prod, 2026-10-31 : 93421 lignes à `is_collective_procedure = 1`, ce que lit l'app (23.5 % de l'officiel), mais 73956 annonces distinctes de la famille (18.6 %), de 7.1 % (2024-10) à 75.2 % (2026-03), 27.5 % en 2026-09 ; 20513 copies chez l'entreprise au SIREN vide, 5647 procédures hors famille et 59 doublons gonflent la base (Q7 (d)).
- Aucun mois sans annonce ; dernière parution en base comme à l'officiel : 2026-10-31 ; la date est à jour, pas le volume (Q7 (e), (f)).
- 6.9 % des procédures officielles n'ont pas de SIREN : aucun chemin de l'app ne peut les tenir (Q3, Q8).
- Cause principale de l'écart : l'entreprise n'a pas été lue au BODACC après la parution, 73.8 % de l'officiel sur 22 mois (copie de prod) : rien n'est lu avant le 2025-11-04, le scan a des trous de novembre 2025 à mars 2026 (cause inconnue) et il est tronqué depuis le 2026-04-09 (R2) (Q8) ; en prod, 70.0 % en 2026-08 et 65.1 % en 2026-09 (PR1, § Mesures de production du 2026-10-31).
- Un passage complet fait tout entrer : 100 % des annonces à SIREN du 2025-11-29 au 2025-12-17 et du 2026-02-25 au 2026-03-08 ; 81.7 % du 2026-03-12 au 2026-04-08, le reste rejeté par les mots-clés (R9) ; 16.8 % depuis le 2026-04-09 (copie de prod, Q8).
- La troncature garde les redressements et perd les liquidations : de mai à juillet 2026, 76.3 à 78.8 % des redressements à SIREN sont lus, 2.1 à 6.8 % des liquidations (copie de prod, Q8).
- R9 : 74847 procédures officielles (18.8 %) rejetées par les mots-clés, seule cause de l'absence pour 6430 sur 22 mois ; R1 : 5116 annonces seulement chez l'entreprise au SIREN vide ; R13 et autres : 13 annonces (Q8).
- Entreprises : en 2026-09, 3537 entreprises de la base ont une procédure du mois pour 11960 SIREN à procédure qualifiée au BODACC (29.6 %) ; 10029 des 45313 cibles de dev ont une clôture pour dernière procédure (Q8, Q9) (Corrigé par la relecture, E2 : 9432 par la nature du jugement, plus 2740 dont la clôture publiée manque à la base, 12172 en tout, 26.9 %, dev, 2026-10-31 à 13:35 UTC).

## Q1-Q2 — Schéma et modèle (repris des fiches D1c et D1d)

- Repris sans les refaire, identiques chez A et B : fiches `bodacc_announcements` et `companies` d'`audit-base.md` ; `database/audit/preuves/bodacc_announcements.md` et `database/audit/preuves/companies.md`, Q1 et Q2. Ce qui touche la population A :
  - `bodacc_announcements` : aucun index unique, ni sur `external_id` ni sur `(company_id, external_id)` ; index simples `company_id` (clé étrangère `ON DELETE CASCADE` vers `companies`), `external_id`, `date` ; `category` ENUM `liquidation, judicial_recovery, safeguard, other` ; `is_collective_procedure` `tinyint(1) NOT NULL DEFAULT '0'` ; pas de suppression douce — preuves `bodacc_announcements.md`, Q1 (`SHOW CREATE TABLE`), Q2.
  - `companies` : `siren` unique ; `is_target tinyint(1) NOT NULL DEFAULT 0` ; `health_status` ENUM de 6 valeurs, défaut `unknown` ; `procedure_date date NULL` ; `last_synced_at timestamp NULL` ; `source` ENUM `bodacc, manual, bodacc_sync, bodacc_sync_cession` ; modèle `Company` à suppression douce, `is_target` casté en booléen ; Eloquent non strict — preuves `companies.md`, Q1, Q2.
- Index de `companies` sur les colonnes de la population A : `siren` unique, `is_target`, `(is_target, health_status)`, `(created_at, is_target)`, `health_status` ; aucun sur `procedure_date` (dev, 2026-10-31 vers 12:10 UTC).
  `DEV "SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS colonnes FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = \"companies\" GROUP BY INDEX_NAME, NON_UNIQUE HAVING FIND_IN_SET(\"is_target\", colonnes) OR FIND_IN_SET(\"health_status\", colonnes) OR FIND_IN_SET(\"procedure_date\", colonnes) OR FIND_IN_SET(\"siren\", colonnes) ORDER BY INDEX_NAME"`
  ```
  companies_created_at_is_target_index     1  created_at,is_target
  companies_health_status_index            1  health_status
  companies_is_target_health_status_index  1  is_target,health_status
  companies_is_target_index                1  is_target
  companies_siren_unique                   0  siren
  ```
  Écart A/B tranché : A listait quatre index, sans `companies_health_status_index` ; B les cinq ; commande et sortie ci-dessus ; B avait raison.
- Les faits des fiches que les relevés et la fusion contredisent ou précisent sont réunis dans § Contradictions.

## Q3 — Par où une procédure entre et fait une cible

- **Un seul chemin pose `is_target = 1`** : la synchronisation d'un SIREN (W1), `CompanySynchronizer::sync()`, qui lit l'INSEE puis le BODACC (`CompanyAggregator::fetch()`) et écrit par `CompanyRepository::upsertFromDto()`, lequel appelle `CompanyQualifier::updateCompanyStatus()`. Seuls créent ou suppriment des entreprises la purge, `bodacc:sync-vendeurs`, le widget et la synchronisation (le modèle `Company` sort de la recherche par la suppression en cascade de ses lignes filles) ; le widget crée `is_target => false`, `bodacc:sync-vendeurs` insère `0 AS is_target`, Pappers écrit `health_status = 'in_difficulty'` et `procedure_date` sans `is_target` (code ; identique chez A et B).
  `sed -n 17,24p app/Services/Company/CompanySynchronizer.php` ; `git grep -l -E "Company::(create|firstOrCreate|updateOrCreate)|withTrashed\(\)->updateOrCreate|INSERT (IGNORE )?INTO companies|forceDelete\(\)" -- app` ; `git grep -n "is_target" -- app/Http/Controllers/Company/CompanyLookupController.php`
  ```
  $dto = $this->aggregator->fetch($siren);   return $this->repository->upsertFromDto($dto);
  app/Console/Commands/PurgeDeletedCompaniesCommand.php
  app/Console/Commands/SyncVendeursToCompaniesCommand.php
  app/Http/Controllers/Company/CompanyLookupController.php
  app/Models/Company.php
  app/Repository/CompanyRepository.php
  CompanyLookupController.php:111: 'is_target' => false,   (:189, :233 : réponses du widget, pas des écritures)
  ```
- **Six déclencheurs de W1**, dont un seul planifié (E1) ; E2 et E6 ne synchronisent qu'un SIREN absent de `companies` ; E5 crée une ligne `manual` non cible puis met le SIREN en file, et ne resynchronise pas une entreprise déjà présente (seule `source` passe à `manual`) ; E3 et E4 n'ont aucun appel du front (fiche `companies`, Q3) (code ; identique chez A et B, revérifié).
  `git grep -n -E "synchronizer->sync|->sync\(\\\$siren|SyncCompanyJob::dispatch|new SyncCompanyJob" -- app` ; `sed -n 79,90p app/Http/Controllers/Company/CompanyController.php` ; `sed -n 91,115p app/Http/Controllers/Company/CompanyLookupController.php` ; `sed -n 84,87p app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php`
  ```
  app/Console/Commands/ScanBodaccCommand.php:114, :143                         E1 bodacc:scan
  app/Http/Controllers/Company/CompanyController.php:89                         E2 GET /entreprise/{siren}
  app/Http/Controllers/Company/CompanyController.php:153                        E3 POST /companies/search
  app/Http/Controllers/Company/CompanyController.php:133                        E4 POST /companies/{siren}/sync (SyncCompanyJob)
  app/Http/Controllers/Company/CompanyLookupController.php:115                  E5 POST /api/lookup/add (widget)
  app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php:86, :121   E6 boutons Annuaire et Infogreffe
  CompanyController : ->first();  if (! $company) { try { $company = app(CompanySynchronizer::class)->sync($siren);
  CompanyLookupController : if ($existing) { if ($existing->source !== 'manual') { $existing->update(['source' => 'manual']); } return … }
                            Company::create([… 'source' => 'manual', 'health_status' => 'unknown', 'is_target' => false]);  SyncCompanyJob::dispatch($siren);
  VendeurEnrichmentController : $company = Company::where('siren', $siren)->whereNull('deleted_at')->first();  if (! $company) { $company = $sync->sync($siren);
  ```
- **E1, `bodacc:scan`** : chaque jour à 11:00 Europe/Paris, `withoutOverlapping()`, `runInBackground()` ; `--days=7` par défaut, `--deep` pour 30 jours, aucune option de reprise (code).
  `sed -n 219,225p bootstrap/app.php` ; `sed -n 16,19p app/Console/Commands/ScanBodaccCommand.php`
  ```
  $schedule->command('bodacc:scan') ->dailyAt('11:00') ->timezone('Europe/Paris') ->withoutOverlapping() ->runInBackground()
  {--days=7 : Nombre de jours à scanner en arrière}  {--deep : Scan profond (30 jours) …}  {--limit= : …}
  ```
  - Phase 1, `BodaccScanner::scanAndQueue()` : pour chacun des cinq mots-clés `liquidation`, `redressement`, `sauvegarde`, `procédure collective`, `jugement`, dans cet ordre, recherche plein texte `q=(<mot-clé>) AND dateparution >= <J-7>` sur `API1`, sans guillemets, sans borne haute ni filtre de famille, par pages de 100, 200 ms entre deux pages, arrêt au-delà de 10000 ; une réponse HTTP en erreur arrête le mot-clé (`break`), toute exception aussi (`catch (\Throwable)`) ; SIREN = 9 premiers chiffres de `registre` (un seul par annonce ; annonce sans `registre` ignorée) ; chaque page est écrite par `upsert($toInsert, ['scan_history_id', 'siren'], [])`, que Laravel change en `INSERT` : un SIREN déjà en file pour le passage, ou deux fois dans la page, fait rejeter toute la page (erreur 1062) et abandonner le mot-clé (R2) (code ; identique chez A et B).
    `sed -n '16,22p;34,40p;62p;79p;98,103p;129,133p;147p;159p' app/Services/Bodacc/BodaccScanner.php` ; `grep -n -A1 'update === \[\]' vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php`
    ```
    16-22 'liquidation', 'redressement', 'sauvegarde', 'procédure collective', 'jugement',
    34    $possibleFields = ['registre', 'numeroImmatriculation', 'siren'];   38-40 preg_replace('/[^0-9]/', '', …) … substr($value, 0, 9)
    62    $startDate = now()->subDays($days)->format('Y-m-d');
    79    $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";
    98-102 if (! $response->successful()) { Log::warning(…); break; }
    129-133 DB::table('bodacc_sync_queue')->upsert($toInsert, ['scan_history_id', 'siren'], [] )
    147   if ($start > config('services.bodacc.max_records_per_scan', 10000)) {
    159   } catch (\Throwable $e) {
    4296:        } elseif ($update === []) {
    4297-            return (int) $this->insert($values);
    ```
  - Phase 2, `ScanBodaccCommand` : `chunkById(50)` sur les SIREN `pending` du passage, `sync()` de chacun, 500 ms après un succès, une pause de 60 s et un seul nouvel essai sur un message contenant `429` ; Saloon ne levant rien sur un 4xx/5xx (`CLAUDE.md`), un refus de l'INSEE n'arrive pas là comme exception et va à l'entreprise au SIREN vide (code ; identique chez A et B).
    `grep -n -E "chunkById|usleep|429|sleep\(" app/Console/Commands/ScanBodaccCommand.php`
    ```
    93:  $chunkQuery->chunkById(50, function ($chunk) use (
    127: usleep(500000); // 500ms — rate limit SIRENE
    137: if (str_contains($e->getMessage(), '429') || str_contains($e->getMessage(), 'Too Many Requests')) {
    140: sleep(60);
    ```
- **Sans troncature, les mots-clés du scan couvrent toute la famille** : `(procédure collective)`, sous la forme qu'envoie l'app, rend à lui seul les 4751 procédures collectives de la semaine du 2026-09-21 au 2026-09-27 ; la même chaîne entre guillemets n'en rend que 7 (officiel, 2026-10-31 vers 12:17 UTC).
  `for q in 'dateparution >= 2026-09-21 AND dateparution <= 2026-09-27' '(procédure collective) AND …' '("procédure collective") AND …' '(liquidation OR redressement OR sauvegarde OR "procédure collective" OR jugement) AND …' '(liquidation) AND …' '(redressement) AND …' '(sauvegarde) AND …' '(jugement) AND …'; do curl -s -G "$API1" --data-urlencode 'dataset=annonces-commerciales' --data-urlencode "q=$q" --data-urlencode 'refine.familleavis=collective' --data-urlencode 'rows=0' -o S/api/kw.json; printf '%s -> ' "$q"; grep -o '"nhits": [0-9]*' S/api/kw.json; done` (`…` vaut `dateparution >= 2026-09-21 AND dateparution <= 2026-09-27`)
  ```
  dateparution >= 2026-09-21 AND dateparution <= 2026-09-27 -> "nhits": 4751
  (procédure collective) AND … -> "nhits": 4751
  ("procédure collective") AND … -> "nhits": 7
  (liquidation OR redressement OR sauvegarde OR "procédure collective" OR jugement) AND … -> "nhits": 4279
  (liquidation) AND … -> "nhits": 3097
  (redressement) AND … -> "nhits": 907
  (sauvegarde) AND … -> "nhits": 91
  (jugement) AND … -> "nhits": 4279
  ```
  Écart A/B tranché : A écrivait que l'union des cinq mots-clés ne trouve que 90.1 % des procédures d'une semaine (4279 sur 4751), avec `"procédure collective"` entre guillemets ; B que `procédure collective` seul les trouve toutes (5173 sur 5173, semaine du 2026-09-23 au 2026-09-30) ; commande et sortie ci-dessus, sur la semaine de A ; l'app n'écrit pas de guillemets (`BodaccScanner.php:79`) : B avait raison. Les comptes de A pour chaque mot-clé seul sont justes. La perte vient donc de la troncature (R2) et des mots-clés de qualification (R9), pas des mots-clés du scan.
- **R2 joue encore le 2026-10-31** : dans la fenêtre du passage du jour (`dateparution >= 2026-10-24`), la première page de 100 de `liquidation`, `redressement` et `procédure collective` contient chacune un SIREN en double, qui fait rejeter la page entière, et pas celle de `sauvegarde` (officiel, 12:18:57 à 12:19:00 UTC ; l'ordre des pages lu par le passage de 10:00 UTC peut différer, supposé proche). Le passage de dev du jour n'a gardé que `sauvegarde` (121 SIREN), en `success` à 0 erreur ; ceux du 2026-10-25 au 2026-10-27, que `redressement` (dev). Fait de B, revérifié sans écart.
  `for k in liquidation redressement sauvegarde 'procédure collective' jugement; do printf '%s %s\n' "$k" "$(date -u '+%H:%M:%S UTC')"; curl -s -G "$API1" --data-urlencode 'dataset=annonces-commerciales' --data-urlencode "q=($k) AND dateparution >= 2026-10-24" --data-urlencode 'rows=100' --data-urlencode 'start=0' -o "S/api/page1_${k// /_}.json"; done` ; `python3 -I S/scripts/page1.py S/api/page1_liquidation.json S/api/page1_redressement.json S/api/page1_sauvegarde.json S/api/page1_procédure_collective.json S/api/page1_jugement.json` (SIREN tirés comme `extractSiren()`, doublons dans la page) ; `DEV "SELECT h.id, h.created_at, h.days_scanned, h.sirens_detected, h.companies_synced, h.errors, h.status, h.completed_at, COUNT(q.id) AS lignes_file, SUM(q.keyword = \"liquidation\") AS liq, SUM(q.keyword = \"redressement\") AS red, SUM(q.keyword = \"sauvegarde\") AS sauv, SUM(q.keyword = \"procédure collective\") AS pc, SUM(q.keyword = \"jugement\") AS jug FROM scan_histories h LEFT JOIN bodacc_sync_queue q ON q.scan_history_id = h.id WHERE h.created_at >= \"2026-10-20\" GROUP BY h.id ORDER BY h.id"` (dev, vers 12:21 UTC)
  ```
  page1_liquidation.json nhits 5473 annonces 100 siren 100 distincts 99 doublons_page 1
  page1_redressement.json nhits 792 annonces 100 siren 97 distincts 96 doublons_page 1
  page1_sauvegarde.json nhits 122 annonces 100 siren 99 distincts 99 doublons_page 0
  page1_procédure_collective.json nhits 5154 annonces 100 siren 95 distincts 94 doublons_page 1
  page1_jugement.json nhits 4456 annonces 100 siren 97 distincts 97 doublons_page 0
  219 2026-10-20 09:00:00 7 217 217 0 success 2026-10-20 09:05:40 217 100 0 117 0 0
  220 2026-10-21 09:00:00 7 104 104 0 success 2026-10-21 09:01:44 104 0 0 104 0 0
  221 2026-10-22 09:00:00 7 123 123 0 success 2026-10-22 09:03:46 123 0 0 123 0 0
  222 2026-10-25 10:00:00 7 567 567 0 success 2026-10-25 10:14:46 567 0 567 0 0 0
  223 2026-10-26 10:00:00 7 563 563 0 success 2026-10-26 10:09:08 563 0 563 0 0 0
  224 2026-10-27 10:00:00 7 562 562 0 success 2026-10-27 10:16:09 562 0 562 0 0 0
  225 2026-10-31 10:00:00 7 121 121 0 success 2026-10-31 10:03:20 121 0 0 121 0 0
  ```
- **Ce que fait W1** (code ; identique chez A et B) :
  - INSEE : réponse non testée ; sur une erreur, `InseeDto::fromApi()` rend `siren ''`, et `updateOrCreate(['siren' => ''])` réécrit l'entreprise id 7, au SIREN vide, qui reçoit les annonces du SIREN demandé (R1).
  - BODACC : `q=registre:{siren}`, 50 lignes, sans tri, réponse non testée ; un corps sans `records` donne 0 annonce, et `qualifyFromBodacc()` rend alors `healthy`, non cible : une cible resynchronisée sur une erreur du BODACC perdrait son statut (déduit du code ; aucune non-cible n'a de procédure en dev, mesure PB3 de B, 2026-10-31 vers 11:45 UTC).
  - Réponses BODACC et INSEE gardées 86400 s par Saloon, les réponses en échec exceptées.
  - `companies` : `withTrashed()->updateOrCreate(['siren' => …])` de l'identité INSEE, puis `restore()`.
  - `bodacc_announcements` : pour chaque annonce rendue, `qualifyAnnouncement()` ; rejetée : sautée (`continue`, depuis `991fffb`) ; qualifiée : `updateOrCreate` par la relation sur `external_id = md5(typeavis . dateparution . content)`, avec `content = typeavis_lib | familleavis_lib | jugement | listepersonnes`, `is_collective_procedure = 1` et la catégorie.
  - Cible : `qualifyFromBodacc()` lit toutes les annonces rendues, gardées ou non, de la plus récente à la plus ancienne ; la première qui contient `liquidation judiciaire`, `liquidation` ou `clôture pour insuffisance d'actif` donne `liquidation`, sinon `redressement judiciaire`, `redressement` ou `continuation` donne `judicial_recovery`, sinon `sauvegarde` donne `collective_procedure`, avec `is_target = true`, `procedure_type` et `procedure_date` ; aucune : `unknown`, non cible ; aucune annonce : `healthy` ; `updateCompanyStatus()` écrit ces colonnes et `last_synced_at = now()`.
  `grep -n "siren:" app/DTO/Insee/InseeDto.php` ; `grep -n records app/DTO/Bodacc/BodaccDto.php` ; `cat -n app/Services/Bodacc/BodaccService.php` ; `cat -n app/Http/Integrations/Bodacc/GetBodaccAnnouncements.php` ; `grep -n -A2 "function cacheExpiryInSeconds" app/Http/Integrations/Bodacc/BodaccConnector.php app/Http/Integrations/Insee/InseeConnector.php` ; `grep -n -B2 -A3 "failed()" vendor/saloonphp/cache-plugin/src/Http/Middleware/CacheRecorderMiddleware.php` ; `sed -n 599,660p app/Repository/CompanyRepository.php` ; `cat -n app/Services/Company/CompanyQualifier.php` ; `cat -n app/DTO/Bodacc/BodaccAnnouncementDto.php`
  ```
  InseeDto.php:44:  siren: $u['siren'] ?? '',
  BodaccDto.php:18: $records = $apiResponse['records'] ?? [];
  BodaccService.php:19 $search = "registre:{$siren}";   26-28 $response = $this->connector->send($request); $data = $response->json();
  GetBodaccAnnouncements.php:15 protected int $rows = 50,   (aucun paramètre de tri)
  BodaccConnector.php:25, InseeConnector.php:26  return 86400;
  CacheRecorderMiddleware.php:34 if ($response->failed()) { return; }
  CompanyRepository.php : Company::withTrashed()->updateOrCreate(['siren' => $dto->siren], […]) · if ($company->trashed()) { $company->restore(); }
                          if (!$announcementQualification['is_collective_procedure']) { continue; } · $externalId = md5($annonce->type . $annonce->date . $annonce->content);
  CompanyQualifier.php:14-29 'liquidation judiciaire', 'liquidation', 'clôture pour insuffisance d\'actif' · 'redressement judiciaire', 'redressement', 'continuation' · 'sauvegarde', 'procédure de sauvegarde'
  CompanyQualifier.php:50-52 if (empty($bodaccDto->announcements)) { $qualification['health_status'] = 'healthy'; return $qualification; }
  CompanyQualifier.php:197-203 'health_status', 'procedure_date', 'procedure_type', 'is_target', 'last_synced_at' => now()
  BodaccAnnouncementDto.php:24-40 typeavis_lib, familleavis_lib, jugement, listepersonnes → implode(' | ', $content) · type: typeavis ?? 'Inconnu' · date: dateparution ?? 'N/A'
  ```
- **Hors d'atteinte, les procédures sans SIREN** : 27502 des 397172 procédures officielles (6.9 %) n'ont pas de `registre`, de 611 (2026-08) à 1462 (2026-07) par mois, soit de 6.1 % (2025-02) à 9.0 % (2025-08) ; en septembre 2026, 1052, toutes sans numéro d'immatriculation : 895 personnes physiques, 157 personnes morales (officiel). Ni le scan ni la lecture par `registre` ne peuvent les rattacher à une entreprise, et aucune n'est en base (copie de prod, Q8 (a) : colonne `sans_siren_presentes` à 0).
  `awk -F'\t' 'NR > 1 { p = 100 * $3 / $2; … }' S/classement.tsv` (classement de Q7 (b) ; minimum, maximum et total de la colonne `sans_siren`) ; `python3 -I S/scripts/natures.py S/scripts S/api/2026-09.json`
  ```
  sans_siren min 611 (2026-08) max 1462 (2026-07) ; part min 6.06 % (2025-02) max 8.95 % (2025-08) ; total 27502 sur 397172
  sans_siren 1052 {('pp', 'sans numeroImmatriculation'): 895, ('pm', 'sans numeroImmatriculation'): 157}
  ```
  Écart A/B tranché : A écrivait « 611 à 1462 » annonces sans SIREN par mois ; B « 921 à 1462 » ; commande et sortie ci-dessus ; A avait raison (921 est le compte du mois à la plus petite part, 2025-02).

## Q4 — Qui lit la population A

- Lecteurs des cibles et de leurs procédures, les mêmes chez A et B (B ajoute Mes données, le widget et Entreprises actives, revérifiés) (code). Complétés par la relecture (E13) : l'Analyse sectorielle (`CessionsRepository.php:184`), la liste Entreprises du module Cessions (`CessionsRepository.php:1612`, `EntreprisesController.php:67`, `:157`, `StatsController.php:240`), la tuile « Liquidations » du tableau de bord (`CompanyRepository.php:56`), le « Taux de qualification » (`Dashboard.tsx:290-294`), la garde du score reprise (`OpportunityScorer.php:35`), l'ordre du widget (`CompanyLookupController.php:162`), les statistiques du scan (`ScanBodaccCommand.php:117`, `:236-238`) et les enrichissements manuels par cible (`EnrichFromInfogreffeCommand.php:28`, `InfogreffeService.php:145`, `EnrichCompaniesInpiCommand.php:57`, `LegifranceService.php:216`) — `git grep -n -E "is_target" -- app resources/js` :
  `git grep -n -E "where\('is_target', (true|1)\)|whereHas\('opportunityScore'\)|doesntHave\('opportunityScore'\)|is_target = 1|is_target = true" -- app/Repository app/Http/Controllers app/Console/Commands/CalculateOpportunityScoresCommand.php app/Services/Scoring/OpportunityScorer.php app/Services/AdminStatusService.php` ; `grep -n -E "is_target|procedure_date|function getCarteOpportunites" app/Repository/AnalyticsRepository.php` ; `git grep -n -E "recent_3months|procedure_date', '>='" -- app/Repository/CompanyRepository.php` ; `git grep -n "is_target" -- app/Http/Controllers/MesDonneesController.php resources/js/pages/ModuleEntreprisesActives/Detail.tsx`
  ```
  CompanyRepository.php:55   SUM(c.deleted_at IS NULL AND c.is_target = 1) AS total_targets      (tableau de bord)
  CompanyRepository.php:256  $query->where('is_target', true);   :258 $query->whereHas('opportunityScore');   (carte : tableau et points ; Opportunités)
  CompanyRepository.php:30, :142 whereHas('opportunityScore') · :312, :397 where('procedure_date', '>=', $cutoff) · :561 SUM(c.procedure_date >= :cutoff) AS recent_3months
  AnalyticsRepository.php:43 'total_companies' => Company::where('is_target', true)->count()
  AnalyticsRepository.php:218 getCarteOpportunites() · :233 where('companies.is_target', true) · :237-240 count_7d, count_30d, count_90d, count_365d sur procedure_date
  AnalyticsRepository.php:268-274 getCarteOpportunitesMaxDate() : where('is_target', true) … max('procedure_date')
  CessionsRepository.php:835, :844, :867, :886 … is_target = 1          (Synthèse et croisements cessions × cibles)
  StatsController.php:173, :175 targets, nouvelles_opp_7j                (vue d'ensemble Cessions)
  AdminStatusService.php:80-86 targets, with_legifrance, with_timeline, with_pappers, with_officer
  CalculateOpportunityScoresCommand.php:42 ->where('is_target', true)   :56 $query->doesntHave('opportunityScore');
  MesDonneesController.php:197, :230 · Detail.tsx:162, :194              (drapeau affiché)
  ```
  - Carte d'accueil, couche Reprises : toutes les cibles, scorées ou non, par département et famille NAF, avec les compteurs à 7, 30, 90 et 365 jours sur `procedure_date` ; cache `carte.opportunites_dept_famille.v4`, 5400 s, réchauffé par `carte:warm` toutes les 30 min.
  - Tableau de bord : tuile « Cibles de reprise — Entreprises en procédure collective » = `total_targets` ; cache `dashboard.stats`, 5400 s, `dashboard:warm` toutes les 30 min.
  - Opportunités (`/opportunites`, `GET /api/opportunites`, export CSV) : entreprises scorées, le score n'étant calculé que pour les cibles ; filtres d'état et de fraîcheur de `procedure_date`, compteur `recent_3months` ; cache `opportunities.stats`, 1800 s, sans réchauffage. Une seule entreprise scorée n'est plus cible (dev, 12:20:01 UTC : `DEV "SELECT c.is_target, COUNT(*) FROM companies c JOIN opportunity_scores o ON o.company_id = c.id WHERE c.deleted_at IS NULL GROUP BY c.is_target"` → `1 45021 · 0 1`).
  - Analytics : `total_companies` = nombre de cibles ; graphe « Évolution des Annonces BODACC », qui compte toutes les lignes de `bodacc_announcements` par mois de `date` (`sed -n 288,300p app/Repository/AnalyticsRepository.php` : `->where('date', '>=', …) … DATE_FORMAT(date, "%Y-%m") as month … count(*)`), cache de 5400 s réchauffé par `analytics:warm`.
  - Fiche entreprise : annonces à `is_collective_procedure = 1`, état et date de procédure (`CompanyController.php:80`).
  - Module Cessions : Synthèse, carte « Procédures collectives » au badge « Mesuré directement », qui dit « Les N procédures proviennent du scan BODACC (liquidations, redressements, sauvegardes) qualifiées par le moteur de détection de la plateforme (is_target = true) » (`sed -n 454,463p resources/js/pages/ModuleCessions/Synthese.tsx`), croisements cessions × cibles et vue d'ensemble ; caches de 93600 s réchauffés à 11:45 et 11:50 Paris, vue d'ensemble 600 s sans réchauffage (fiches).
  - Page Admin : cibles et couverture de leurs enrichissements, cache `admin.status.aggregates`, 600 s, `admin:warm-status` toutes les 4 min ; tableau des derniers passages du scan.
  - Scores, valorisations, enrichissements : `scoring:calculate` (00:00 Paris) note les seules cibles sans score ; `valuation:calculate --only-targets --force` (01:00 Paris) ; `enrich:annuaire --missing-address --targets-only` (dimanche 23:00 Paris), `enrich:boamp` (13:00) et `enrich:legifrance` (14:00) choisissent leurs entreprises par la cible ou les annonces.
- La date la plus récente des reprises est calculée, gardée en cache (`carte.freshness_reprises.v1`) et envoyée à la carte (prop `freshness`), mais aucun écran ne l'affiche plus (code ; fait de A, revérifié). Trouvaille hors mesure (code envoyé et réchauffé, lu par aucun écran), pour `AMELIORATIONS.md` à l'étape 15.
  `git grep -n -E "freshness" -- app/Http/Controllers/CarteController.php resources/js/pages/Carte.tsx app/Repository/AnalyticsRepository.php app/Console/Commands` ; `sed -n 1105,1107p resources/js/pages/Carte.tsx`
  ```
  app/Http/Controllers/CarteController.php:231:            'freshness' => [
  resources/js/pages/Carte.tsx:1105:    // ⚠️ `freshness` n'est plus consommé depuis le retrait de la ligne « Données jusqu'au… », mais
  //    le serveur continue de l'envoyer (2 agrégats cachés, réchauffés par `carte:warm`).
  ```

## Q5 — Fraîcheur : crons, caches, recalcul

- Tâches planifiées : 33 tâches actives, chacune au fuseau `Europe/Paris` (34 lignes `->timezone('Europe/Paris')`, dont une en commentaire, l. 192, celle de `companies:enrich-inpi`). Seules deux touchent la population A en écriture : `bodacc:scan` (11:00), qui crée et requalifie, et `companies:purge --days=90` (le 1er du mois à 03:30), qui supprime par cascade ; aucune autre tâche ne crée, ne retire ni ne qualifie d'entreprise ou d'annonce (Q3). Lisent la population : `scoring:calculate` 00:00, `valuation:calculate` 01:00, `enrich:annuaire` 12:00 et dimanche 23:00, `enrich:boamp` 13:00, `enrich:legifrance` 14:00, `cessions:warm-analyse` 11:45, `cessions:warm-marche` 11:50, `dashboard:warm`, `analytics:warm` et `carte:warm` toutes les 30 min, `admin:warm-status` toutes les 4 min (code ; identique chez A et B).
  `grep -n -E "command\(|->(dailyAt|everyFourMinutes|everyThirtyMinutes|weeklyOn|monthlyOn)\(" bootstrap/app.php` ; `grep -c "timezone('Europe/Paris')" bootstrap/app.php`
  ```
  46 scoring:calculate 00:00 · 112 valuation:calculate --only-targets --force 01:00 · 219 bodacc:scan 11:00 · 290 cessions:warm-analyse 11:45 · 305 cessions:warm-marche 11:50
  319 admin:warm-status everyFourMinutes · 334 dashboard:warm, 349 analytics:warm, 364 carte:warm everyThirtyMinutes · 377 enrich:annuaire 12:00 · 391 enrich:annuaire --missing-address --targets-only weeklyOn(0, '23:00')
  403 enrich:boamp 13:00 · 414 enrich:legifrance 14:00 · 510 companies:purge --days=90 monthlyOn(1, '03:30')   (et 19 autres tâches actives, sur d'autres tables ; 190 : companies:enrich-inpi, en commentaire)
  34
  ```
- **Fenêtre fixe, sans reprise** : chaque passage lit `dateparution >= now()->subDays(7)` au jour près ; une procédure n'est donc vue par le scan que si l'un des 8 passages dont la fenêtre contient sa date (le jour même et les 7 suivants) réussit et garde son mot-clé. Aucune option ne reprend depuis le dernier passage réussi : un jour qu'aucun passage n'a lu n'est jamais relu (code ; identique chez A et B ; effet en Q8 (d)). Commande : celles de Q3 (`BodaccScanner.php:62`, `ScanBodaccCommand.php:16-19`).
- **Recalcul** : une annonce n'est presque jamais réécrite (`external_id` contient le texte ; fiche D1c, Q5) ; une cible n'est requalifiée que si son SIREN est resynchronisé, ce que seul le scan fait pour une entreprise déjà présente (Q3) ; aucune passe `--force` ni rattrapage pour la population A ; le score reprise n'est jamais recalculé (`doesntHave`, #196), la valorisation l'est chaque nuit (`--force`) (code ; identique chez A et B).
- **Caches qui portent des cibles** : `dashboard.stats`, `dashboard.top_opportunities_v2`, `analytics.index`, `carte.opportunites_dept_famille.v4`, `carte.freshness_reprises.v1` (5400 s, réchauffés toutes les 30 min), `opportunities.stats` (1800 s, sans réchauffage), `admin.status.aggregates` (600 s, réchauffé toutes les 4 min), caches Cessions (93600 s, réchauffés à 11:45 et 11:50 Paris ; vue d'ensemble 600 s sans réchauffage, fiches), réponses BODACC et INSEE de Saloon (86400 s, Q3) (code).
  `grep -n -E "const (DASHBOARD_STATS|DASHBOARD_TOP|DASHBOARD_TTL|ANALYTICS_INDEX|ANALYTICS_TTL|CARTE_OPPORTUNITES|CARTE_FRESHNESS_REPRISES|CARTE_TTL|OPPORTUNITIES_STATS|ADMIN_STATUS|TTL_SHORT|TTL_MEDIUM)" app/Support/CacheKeys.php`
  ```
  17 DASHBOARD_STATS = 'dashboard.stats' · 19 DASHBOARD_TOP_OPPORTUNITIES = 'dashboard.top_opportunities_v2' · 23 ANALYTICS_INDEX = 'analytics.index'
  43 OPPORTUNITIES_STATS = 'opportunities.stats' · 46 ADMIN_STATUS_AGGREGATES = 'admin.status.aggregates'
  50 CARTE_OPPORTUNITES = 'carte.opportunites_dept_famille.v4' · 56 CARTE_FRESHNESS_REPRISES = 'carte.freshness_reprises.v1'
  245 TTL_SHORT = 1800 · 247 TTL_MEDIUM = 3600 · 249 DASHBOARD_TTL = 5400 · 251 ANALYTICS_TTL = 5400 · 253 CARTE_TTL = 5400
  ```
- **Délai d'entrée** : depuis avril 2026, 98 à 100 % des procédures lues sont entrées moins de 7 jours après leur parution, par le scan du jour ; de 2024-10 à 2025-10 et en 2026-01, toutes plus de 30 jours après, par la synchronisation tardive d'une entreprise revue pour une autre procédure (copie de prod, 2026-10-31 vers 12:21 UTC). Fait de B, revérifié ; B comptait aussi les annonces `other` (2024-10 : 1111 chez B, 1029 lues ici, plus 82 `other`, Q8 (a)).
  `DEV "SELECT DATE_FORMAT(t.d, \"%Y-%m\") AS mois, COUNT(*) AS annonces, SUM(DATEDIFF(t.entree, t.d) <= 7) AS entrees_7j, SUM(DATEDIFF(t.entree, t.d) > 30) AS entrees_plus_30j FROM (SELECT a.external_id, MIN(a.date) AS d, MIN(a.created_at) AS entree FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id WHERE c.siren <> \"\" AND a.is_collective_procedure = 1 AND a.created_at < \"2026-08-17 15:00:00\" AND a.date >= \"2024-10-01\" AND a.date < \"2026-08-01\" AND SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, \" | \", 2), \" | \", -1) LIKE \"Proc_dures collectives\" GROUP BY a.external_id) t GROUP BY mois ORDER BY mois"`
  ```
  2024-10 1029 0 1029 · 2024-11 1068 0 1068 · … (0 entrée à 7 jours jusqu'en 2025-10) · 2025-10 1520 0 1520
  2025-11 1423 731 569 · 2025-12 7328 6788 535 · 2026-01 917 0 917 · 2026-02 3364 2635 530 · 2026-03 12574 12527 16
  2026-04 5686 5662 20 · 2026-05 1951 1915 33 · 2026-06 2402 2369 24 · 2026-07 3021 2996 2
  ```

## Q6 — Historique des écrivains

- Commits qui expliquent les lignes de la fenêtre ; dates du commit, et d'arrivée sur `main` quand elle compte (code ; A et B s'accordent sauf mention).
  `git show -s --format='%h %ad %s' --date=iso cc037a5 0fc3a1d 1682026 63435e9 587bdcc cf52bc7 d3c0788 a61da44 991fffb eccf77e 663fb60 9cd6d3b 6d7ffba 8382b40` ; `git log --format='%h %ad %s' --date=iso 4ac6769..e85c94c -- app/Repository/CompanyRepository.php app/DTO/Insee/InseeDto.php app/Console/Commands/ScanBodaccCommand.php` ; `git log --first-parent --ancestry-path --format='%h %ad %s' --date=iso --until='2026-03-09' d3c0788..origin/main` ; `git log --first-parent --format='%h %ad %s' --date=iso --since=2026-03-09 --until=2026-04-10 origin/main`
  ```
  cc037a5 2025-11-30 15:33:45 +0100 dto, services, agregateur, pour api
  0fc3a1d 2025-11-30 21:47:11 +0100 front recherche par srien et affichages ded donnees
  1682026 2025-12-04 22:30:40 +0100 scan des entreprise identification et affichage detaille dans le dashboard
  63435e9 2025-12-04 22:46:29 +0100 scan des des app code pour le cron job
  587bdcc 2025-12-07 11:04:48 +0100 documentation
  cf52bc7 2026-03-06 18:02:22 +0100 refacto du code, T7, T8, T9, T10 ok
  d3c0788 2026-03-08 11:19:39 +0100 refacto de la code base ticket
  a61da44 2026-03-16 22:40:39 +0100 maj du code
  991fffb 2026-03-17 19:55:11 +0100 trie des annonces du bodacc
  eccf77e 2026-03-17 23:25:01 +0100 correction des bug des scan auto
  663fb60 2026-04-01 23:13:18 +0200 correction des tickets 2
  9cd6d3b 2026-04-02 07:31:53 +0000 fix: apply all PR review comments — …
  6d7ffba 2026-04-07 14:18:43 +0200 refacto: methode de scan du bodacc revu de la mémoir pour une meilleur gestion
  8382b40 2026-10-08 11:48:19 +0200 refactor(bodacc): supprimer l'ancien scan en mémoire, son job et ses quatre méthodes
  4ac6769..e85c94c : eccf77e, 991fffb   (e85c94c 2026-03-18 15:38:26 +0100 Merge pull request #37, sur main)
  9f7b603 2026-03-08 18:29:17 +0100 Merge pull request #18 from MaximeMonnier/Module   (arrivée de d3c0788 sur main)
  565f676 2026-04-08 20:26:34 +0200 Merge pull request #52 from MaximeMonnier/preprod   (arrivée de 663fb60, 9cd6d3b et 6d7ffba, ci-dessous)
  ```
  `git log --format='%h %ad %s' --date=iso 08ccdd1..565f676 -- app/Services/Bodacc/BodaccScanner.php app/Services/Company/CompanyQualifier.php` ; `git log --format='%h %ad %s' --date=iso -S"withTrashed()->updateOrCreate" -- app/Repository/CompanyRepository.php`
  ```
  6d7ffba 2026-04-07 14:18:43 +0200 refacto: methode de scan du bodacc revu de la mémoir pour une meilleur gestion
  9cd6d3b 2026-04-02 07:31:53 +0000 fix: apply all PR review comments — …
  663fb60 2026-04-01 23:13:18 +0200 correction des tickets 2
  b4be543 2026-04-01 22:35:39 +0200 correction des tickets
  a61da44 2026-03-16 22:40:39 +0100 maj du code
  ```

  | Commit | Changement | Ce qu'il explique dans les lignes |
  |---|---|---|
  | `cc037a5` 2025-11-30 | `InseeDto` : `siren: $u['siren'] ?? ''` ; `BodaccService::fetch()` sans test de réponse | entreprise au SIREN vide (id 7), créée le 2025-12-04 21:18:48 UTC (PM1) : R1 |
  | `0fc3a1d` 2025-11-30 | `external_id = md5(type . date . content)` | identifiant recalculable depuis l'API ; une annonce rangée chez deux entreprises garde le même identifiant (copies) |
  | `1682026` 2025-12-04 22:30 | `BodaccScanner` et ses cinq mots-clés ; qualification `category` et `is_collective_procedure` ; toutes les familles gardées | lignes `other` jusqu'au 2026-03-08 ; procédures hors famille |
  | `63435e9` 2025-12-04 22:46 ; `587bdcc` 2025-12-07 | commande `bodacc:scan`, `scan_histories`, planification à 06:00, puis à 11:00 Paris | premier passage le 2025-12-04 21:45:28 UTC, sur 30 jours ; passages à 10:00 UTC (11:00 CET) |
  | `cf52bc7` 2026-03-06 ; `663fb60`, `9cd6d3b` 2026-04-01/02 | état de cible le plus grave, puis celui de l'annonce la plus récente | cibles qualifiées avant le 2026-04-08 (fiche `companies` (3), R20) |
  | `d3c0788` 2026-03-08, sur `main` à 18:29 +0100 | adresse INSEE passée en tableau à un paramètre `?string` | aucune synchronisation ne réussit jusqu'à `eccf77e` (preuves `companies.md`, Q6) : passages du 2026-03-13 au 2026-03-18 à 0 synchronisation |
  | `a61da44` 2026-03-16 | `withTrashed()->updateOrCreate` et restauration | une entreprise retirée revient à sa synchronisation (fait de B, revérifié) |
  | `991fffb` 2026-03-17 19:55, sur `main` le 2026-03-18 15:38 +0100 | `continue` sur toute annonce rejetée | plus aucune `other` en base après le 2026-03-08 11:21:10 UTC (PM3) ; `famille_pc_other = 0` depuis 2026-04 (PA1) : R9 |
  | `eccf77e` 2026-03-17 23:25, sur `main` avec `991fffb` | correction de l'adresse, `catch (\Throwable)` | reprise des synchronisations au passage du 2026-03-19 |
  | `6d7ffba` 2026-04-07 | file `bodacc_sync_queue` par `upsert(…, [])` au lieu du scan en mémoire, qui dédoublonnait | troncature dès le passage du 2026-04-09 (465 SIREN, contre 6332 la veille) : R2 |
  | `8382b40` 2026-10-08 | retrait de l'ancien scan en mémoire | sans effet sur les lignes |

  Écart A/B tranché : A attribuait les cinq mots-clés et le scan en mémoire à `1682026`, B la commande et le « scan en mémoire (cinq mots-clés …) » à `63435e9` ; `git log --diff-filter=A --format='%h %ad %s' --date=iso --name-only -- app/Console/Commands/ScanBodaccCommand.php app/Services/Bodacc/BodaccScanner.php` ; `git log --format='%h %ad %s' --date=iso -S"'procédure collective'" -- app/Services/Bodacc/BodaccScanner.php app/Console/Commands/ScanBodaccCommand.php app/Jobs` ; `git log --format='%h %ad %s' --date=iso -S"command('bodacc:scan')" -- bootstrap/app.php routes/console.php app/Console/Kernel.php` ; `git log --format='%h %ad %s' --date=iso -S"dailyAt('11:00')" -- bootstrap/app.php routes/console.php app/Console/Kernel.php`
  ```
  63435e9 2025-12-04 22:46:29 +0100 … app/Console/Commands/ScanBodaccCommand.php
  1682026 2025-12-04 22:30:40 +0100 … app/Services/Bodacc/BodaccScanner.php
  1682026 2025-12-04 22:30:40 +0100 scan des entreprise identification et affichage detaille dans le dashboard   (-S 'procédure collective')
  63435e9 2025-12-04 22:46:29 +0100 scan des des app code pour le cron job                                       (-S command('bodacc:scan'))
  587bdcc 2025-12-07 11:04:48 +0100 documentation                                                               (-S dailyAt('11:00'))
  ```
  Les deux avaient raison chacun pour moitié : `1682026` a créé `BodaccScanner` et ses cinq mots-clés, `63435e9` la commande, sa planification et `scan_histories`.
- Le code n'explique pas les arrêts et les passages vides du scan du 2025-12-20 au 2026-03-12 (Q8 (d)), hors ceux du 2026-03-13 au 2026-03-18 (`d3c0788`) : aucun commit n'arrive sur `main` du 2025-12-21 22:15 au 2026-02-27 23:15 (+0100), alors que `bodacc:scan` y restait planifié depuis `63435e9` ; les messages des commits qui entourent ces dates parlent du Docker de production et du déploiement (`685b7c7` 2025-12-21 « docker de prodution » ; `622023f` 2026-03-02 « docker » ; `cc71b16` 2026-03-12 « maj des fichiers docker pour déploiement en production » ; `c3d8d23` 2026-03-13 « add git hub action ») (code). Fait de A, corrigé : A écrivait « aucun commit sur `main` du 2025-12-21 au 2026-03-08 » ; la commande en montre neuf du 2026-02-27 au 2026-03-08.
  `git log --first-parent --format='%h %ad %s' --date=iso --since=2025-12-15 --until=2026-03-09 origin/main` ; même commande de `--since=2026-03-09` à `--until=2026-04-10` (ci-dessus)
  ```
  9f7b603 2026-03-08 18:29:17 +0100 Merge pull request #18 from MaximeMonnier/Module
  b650b52 2026-03-06 17:31:14 +0100 Merge pull request #17 from MaximeMonnier/Module
  0bbbe02 2026-03-04 21:07:37 +0100 Merge pull request #16 from MaximeMonnier/Module
  c887cdc 2026-03-03 09:56:40 +0100 same same   · 49765be 2026-03-03 09:48:04 +0100 · 1caf4fb 2026-03-03 09:35:03 +0100
  5aae806 2026-03-02 16:20:54 +0100 · 622023f 2026-03-02 15:57:11 +0100 docker
  0f7bc54 2026-02-27 23:15:53 +0100 clear du dossier claude
  685b7c7 2025-12-21 22:15:34 +0100 docker de prodution
  cc71b16 2026-03-12 22:40:49 +0100 maj des fichiers docker pour déploiement en production · c3d8d23 2026-03-13 00:00:11 +0100 add git hub action and change name
  ```
  Question à l'utilisateur : où tournait `bodacc:scan` du 2025-12-04 au 2026-03-12 (poste de développement ou serveur de prod), et qu'est-ce qui l'a arrêté ou empêché de finir : les 14 passages du 2025-12-20 au 2026-01-09, qui ne synchronisent presque rien et n'ont pas d'heure de fin (sauf celui du 2026-01-06) ; l'absence de tout passage du 2026-01-10 au 2026-02-28, puis les 2026-03-02, 2026-03-03, du 2026-03-09 au 2026-03-12 et le 2026-03-17 ?
  Réponse de l'utilisateur, le 2026-10-31 : « je ne sais pas ». Cause inconnue (règle 9 de `METHODE.md`).

## Q7 — Comptes

### (a) Les 24 comptes officiels

- Comptes mensuels des procédures collectives (`familleavis = "collective"`), lus par la fusion le 2026-10-31 de 12:08:12 à 12:08:23 UTC (13:08 Paris, CET), une ligne par mois avec son heure de lecture (officiel) ; total 397172.
  `for d in $(seq 0 23); do debut=$(date -d "2024-10-01 +$d month" +%F); fin=$(date -d "2024-10-01 +$((d+1)) month" +%F); printf '%s %s ' "${debut%-01}" "$(date -u '+%Y-%m-%d %H:%M:%S UTC')"; curl -s -G 'https://bodacc-datadila.opendatasoft.com/api/explore/v2.1/catalog/datasets/annonces-commerciales/records' --data-urlencode 'limit=0' --data-urlencode "where=familleavis=\"collective\" and dateparution>=\"$debut\" and dateparution<\"$fin\""; echo; done`
  ```
  2024-10 2026-10-31 12:08:12 UTC {"total_count": 17939, "results": []}
  2024-11 2026-10-31 12:08:13 UTC {"total_count": 16267, "results": []}
  2024-12 2026-10-31 12:08:14 UTC {"total_count": 18110, "results": []}
  2025-01 2026-10-31 12:08:15 UTC {"total_count": 14195, "results": []}
  2025-02 2026-10-31 12:08:16 UTC {"total_count": 15192, "results": []}
  2025-03 2026-10-31 12:08:17 UTC {"total_count": 17097, "results": []}
  2025-04 2026-10-31 12:08:17 UTC {"total_count": 15512, "results": []}
  2025-05 2026-10-31 12:08:18 UTC {"total_count": 16569, "results": []}
  2025-06 2026-10-31 12:08:18 UTC {"total_count": 16656, "results": []}
  2025-07 2026-10-31 12:08:18 UTC {"total_count": 18813, "results": []}
  2025-08 2026-10-31 12:08:19 UTC {"total_count": 9484, "results": []}
  2025-09 2026-10-31 12:08:20 UTC {"total_count": 15754, "results": []}
  2025-10 2026-10-31 12:08:20 UTC {"total_count": 20854, "results": []}
  2025-11 2026-10-31 12:08:21 UTC {"total_count": 16854, "results": []}
  2025-12 2026-10-31 12:08:21 UTC {"total_count": 20621, "results": []}
  2026-01 2026-10-31 12:08:21 UTC {"total_count": 15327, "results": []}
  2026-02 2026-10-31 12:08:22 UTC {"total_count": 17573, "results": []}
  2026-03 2026-10-31 12:08:22 UTC {"total_count": 17660, "results": []}
  2026-04 2026-10-31 12:08:22 UTC {"total_count": 18968, "results": []}
  2026-05 2026-10-31 12:08:22 UTC {"total_count": 15950, "results": []}
  2026-06 2026-10-31 12:08:22 UTC {"total_count": 18244, "results": []}
  2026-07 2026-10-31 12:08:23 UTC {"total_count": 19315, "results": []}
  2026-08 2026-10-31 12:08:23 UTC {"total_count": 8788, "results": []}
  2026-09 2026-10-31 12:08:23 UTC {"total_count": 15430, "results": []}
  ```
- Les relevés A (lu de 11:01:54 à 11:02:07 UTC) et B (de 11:00:16 à 11:00:33 UTC) donnent les mêmes 24 comptes ; septembre 2026 vaut 15430, comme les 2026-10-19 et 2026-10-22 (corps du ticket) : les comptes sont stables (officiel).
  `awk 'FILENAME ~ /classement/ { if ($1 ~ /^20/) off[$1] = $2; next } match($0, /^(20[0-9][0-9]-[0-9][0-9]) .*"total_count": ([0-9]+)/, t) { n[FILENAME]++; if (off[t[1]] != t[2]) ecart[FILENAME]++ } END { … print k, "comptes", n[f], "ecarts", ecart[f] + 0 }' FS='\t' S/classement.tsv FS=' ' <relevé A> <relevé B>` (`S/classement.tsv` : comptes de la fusion, (b))
  ```
  releve-B.md comptes 24 ecarts 0
  releve-A.md comptes 24 ecarts 0
  ```

### (b) Classement des procédures officielles par le code de l'app

- Les 397172 procédures téléchargées une à une (`API21/exports/json`, de 12:11:10 à 12:12:03 UTC ; chaque mois au compte de (a)), passées par le DTO et le qualificateur de l'app rejoués : sans SIREN, rejetées (`O`), qualifiées liquidation (`L`), redressement (`R`), sauvegarde (`S`), rejetées et qualifiées sans SIREN, SIREN distincts (premier SIREN de l'annonce, comme le scan), SIREN distincts des qualifiées, annonces à plusieurs SIREN (officiel). Les trois classements sont identiques là où ils se comparent (officiel, sans SIREN, rejetées avec et sans SIREN, qualifiées, SIREN distincts, SIREN des qualifiées, annonces à plusieurs SIREN ; B ne donnait les catégories L, R, S que pour les annonces à SIREN) : A rejouait le qualificateur en Python, B avec les classes PHP de l'app (`BodaccAnnouncementDto::fromApi()`, `CompanyQualifier::qualifyAnnouncement()`), la fusion en Python (`S/scripts/f1lib.py`, mêmes règles : `strtolower` ASCII seulement, comme PHP 8.4, sous-chaînes cherchées dans `typeavis typeavis_lib familleavis_lib content`).
  `for d in $(seq 0 23); do …; curl -s -G "$API21/exports/json" --data-urlencode 'select=id,dateparution,registre,typeavis,typeavis_lib,familleavis_lib,jugement,listepersonnes' --data-urlencode "where=familleavis=\"collective\" and dateparution>=date'$debut' and dateparution<date'$fin'" -o "S/api/${debut%-01}.json" -w '%{http_code} %{size_download}\n'; done` ; `python3 -I S/scripts/f1.py S/api S/sql/f1.sql` (sortie standard, recopiée dans `S/classement.tsv`)
  ```
  mois    officiel sans_siren O    L     R    S   O_sans_siren P_sans_siren sirens_distincts sirens_P_distincts multi_siren
  2024-10 17939    1199       2966 12307 2463 203 328          871          16273            13962              43
  2024-11 16267    1154       3042 10613 2330 282 311          843          14742            12290              37
  2024-12 18110    1216       3143 12217 2509 241 252          964          16355            13866              27
  2025-01 14195    1002       2757 9228  1961 249 264          738          12838            10600              46
  2025-02 15192    921        2705 10085 2192 210 227          694          13882            11698              38
  2025-03 17097    1181       3194 11227 2445 231 280          901          15415            12867              40
  2025-04 15512    986        2894 10247 2158 213 202          784          14137            11745              35
  2025-05 16569    1127       3537 10333 2510 189 281          846          15051            12084              33
  2025-06 16656    1129       3157 10810 2422 267 234          895          15102            12524              33
  2025-07 18813    1318       3472 12166 2868 307 277          1041         16977            14133              37
  2025-08 9484     849        2206 5697  1426 155 305          544          8375             6671               22
  2025-09 15754    1131       3004 10373 2224 153 262          869          14304            11800              25
  2025-10 20854    1312       3612 13921 3058 263 291          1021         18997            16086              40
  2025-11 16854    1212       3182 11077 2400 195 270          942          15300            12648              28
  2025-12 20621    1381       3549 13694 3088 290 271          1110         18654            15764              49
  2026-01 15327    1196       3116 9594  2373 244 300          896          13770            11206              27
  2026-02 17573    1144       3127 11651 2588 207 266          878          15981            13413              31
  2026-03 17660    1209       3347 11331 2765 217 273          936          16003            13246              35
  2026-04 18968    1216       3472 12571 2685 240 257          959          17233            14385              48
  2026-05 15950    1305       2840 10417 2509 184 271          1034         14285            11986              38
  2026-06 18244    1189       3673 11583 2771 217 330          859          16565            13589              29
  2026-07 19315    1462       3706 12265 3029 315 386          1076         17276            14381              33
  2026-08 8788     611        2589 4782  1266 151 280          331          7971             5833               21
  2026-09 15430    1052       2557 10508 2184 181 221          831          14055            11960              29
  ```
- Sur 24 mois, 74847 procédures (18.8 %) sont rejetées par les mots-clés, dont 68208 avec SIREN ; par mois, de 2206 (2025-08) à 3706 (2026-07), soit de 16.5 % (2024-10) à 29.5 % (2026-08) de l'officiel ; avec SIREN, de 1901 (2025-08) à 3343 (2026-06), soit de 14.7 % (2024-10) à 26.3 % (2026-08). 217134 SIREN distincts portent une procédure qualifiée sur les 24 mois, 132128 de 2025-10 à 2026-09 (officiel). A donnait les parts de toutes les rejetées, B celles des rejetées avec SIREN : mêmes données, pas d'écart.
  `awk -F'\t' 'NR > 1 { a = $4; s = $4 - $8; … }' S/classement.tsv` (minimum et maximum de `O` et de `O − O_sans_siren`, et de leur part) ; `python3 -I S/scripts/sirens.py S/scripts S/api`
  ```
  rejetees_toutes 2206 (2025-08) a 3706 (2026-07), 16.5 % (2024-10) a 29.5 % (2026-08)
  rejetees_avec_siren 1901 (2025-08) a 3343 (2026-06), 14.7 % (2024-10) a 26.3 % (2026-08)
  sans_siren … total 27502 sur 397172 ; rejetees_avec_siren 68208 ; rejetees_toutes 74847
  annonces 397172 sirens_tous 228260 sirens_qualifies 217134 sirens_qualifies_2025-10_a_2026-09 132128
  ```
- Natures rejetées et gardées en septembre 2026 : les rejetées sont surtout des dépôts de l'état des créances, d'autres jugements et ordonnances, des interdictions de gérer, des faillites personnelles, des projets de répartition et des plans de cession ; parmi les gardées, 3937 jugements de clôture pour insuffisance d'actif (30.6 % des 12873) (officiel ; identique chez A et B pour les rejetées, fait de B pour les gardées, revérifié).
  `python3 -I S/scripts/natures.py S/scripts S/api/2026-09.json`
  ```
  rejetees 2557
  1402 | Avis de dépôt | Dépôt de l'état des créances
  502 | Extrait de jugement | Autre jugement et ordonnance
  183 | Extrait de jugement | Jugement d'interdiction de gérer
  165 | Avis de dépôt | Dépôt de l'état des créances et du projet de répartition
  124 | Extrait de jugement | Jugement de faillite personnelle
  67 | Avis de dépôt | Dépôt du projet de répartition
  31 | Extrait de jugement | Jugement arrêtant un plan de cession
  24 | Avis de dépôt | Dépôt de l'état des créances Loi de 1985
  22 | Avis de dépôt | Dépôt de l'état de collocation
  gardees 12873
  3937 | Jugement de clôture | Jugement de clôture pour insuffisance d'actif
  3544 | Jugement d'ouverture | Jugement d'ouverture de liquidation judiciaire
  1449 | Jugement d'ouverture | Jugement d'ouverture d'une procédure de redressement judiciaire
  1158 | Jugement prononçant | Jugement de conversion en liquidation judiciaire
  ```

### (c) Mesure de prod `complement-population-a-prod.txt`

- Requête `database/audit/complement-population-a.sql` (commit `4a81b68`), lue en prod le 2026-10-31 à 10:55:28 UTC (11:55:28 Paris, `NOW()` de PA2 ; PA1, lancée juste avant), sortie versée au commit `8af3abf` à 11:55:41 +0100 : la lecture était finie à 10:55:41 UTC, hors du créneau de 11:00-11:45 Paris de son en-tête. PA1 par mois de `date` ; PA2 fraîcheur ; PA3 cibles ; PA4 passages du scan par mois de création (prod).
  `cat database/audit/complement-population-a-prod.txt` ; `git log -1 --format='%h %ad %s' --date=iso 8af3abf`
  ```
  PA2 2026-10-31 2026-10-31 2026-10-31 2026-10-31 2026-10-31 10:03:11 2026-10-31 10:03:11 0 0 2026-10-31 10:55:28
  PA3 49314 2026-10-31 10:03:11 46634 0
  8af3abf 2026-10-31 11:55:41 +0100 docs(audit): relever les procédures collectives de la production
  ```
- Règle 8, tâches qui ont pu écrire les tables mesurées pendant la lecture : aucune tâche planifiée. `bodacc:scan` (11:00 Paris), seul à écrire annonces, entreprises, file et passages, a écrit sa dernière annonce et sa dernière cible à 10:03:11 UTC (PA2, PA3), 52 min avant la lecture ; la fin de ce passage n'est pas dans PA4 (arrêté au 2026-09-30), supposée vers 10:03 UTC comme celle du passage de dev du jour (10:03:20 UTC, Q3). `companies:purge` ne tourne que le 1er du mois. `enrich:annuaire` (12:00 Paris, `withoutOverlapping(960)` : un passage de la veille a pu durer, supposé) écrit l'adresse et d'autres colonnes de `companies` qu'aucune mesure PA ne lit (ni `siren`, ni `is_target`, ni `created_at`, ni `deleted_at`), et ne crée ni ne supprime d'entreprise (Q3). Seule une synchronisation à la demande (E2 à E6) a pu écrire pendant la lecture, sans trace (code, prod).
  `sed -n 375,383p bootstrap/app.php` ; `git grep -l -E "Company::(create|firstOrCreate|updateOrCreate)|withTrashed\(\)->updateOrCreate|INSERT (IGNORE )?INTO companies|forceDelete\(\)" -- app` (Q3)
  ```
  if ($enableAnnuaireTasks) { $schedule->command('enrich:annuaire') ->dailyAt('12:00') ->timezone('Europe/Paris') ->withoutOverlapping(960) ->runInBackground()
  ```
- PA3 : 49314 cibles non retirées, dernière créée le 2026-10-31 à 10:03:11 UTC, 46634 créées dans la fenêtre, aucune cible retirée ; 48506 le 2026-10-24 (prod).
  `grep -E "^EN3" database/audit/complement-entreprises-prod.txt`
  ```
  EN3 collective_procedure 1230 … · EN3 judicial_recovery 16189 … · EN3 liquidation 31087 …   (1230 + 16189 + 31087 = 48506)
  ```
- PA4 : aucun passage en 2026-02 ; passages à 0 mot-clé avant le 2026-04-09, faute de file (scan en mémoire) ; depuis, un ou deux mots-clés gardés par passage, jamais trois ou plus, et trois passages à 0 SIREN en juillet 2026 (prod).
  `grep -E "^PA4" database/audit/complement-population-a-prod.txt`
  ```
  PA4 2025-12 34 265082 7797 0     34 0  0 … 2025-12-04 21:45:28 2025-12-30 10:00:00
  PA4 2026-01 6  20921  3487 0     6  0  0 … 2026-01-02 10:00:00 2026-01-09 10:00:00
  PA4 2026-03 24 134847 5619 0     24 0  0 … 2026-03-01 10:00:00 2026-03-31 09:00:00
  PA4 2026-04 30 64745  2158 10930 8  18 4 0 0 0 2026-04-01 09:00:00 2026-04-30 09:00:00
  PA4 2026-05 30 12953  432  12953 0  29 1 0 0 0
  PA4 2026-06 30 14022  467  14022 0  26 4 0 0 0
  PA4 2026-07 31 15420  497  15420 3  27 1 0 0 0
  PA4 2026-08 31 10520  339  10520 0  28 3 0 0 0
  PA4 2026-09 30 17337  578  17337 0  27 3 0 0 0
  ```
  Du 2026-08-18 au 2026-10-20, 49 des 64 passages n'ont gardé qu'un mot-clé, 15 deux, et 12 seulement ont gardé des lignes `liquidation` (prod ; identique chez A et B) :
  `awk -F'\t' 'f && NF==11 && $1 ~ /^[0-9]+$/ {n++; k=0; for(i=7;i<=11;i++) if($i>0) k++; if(k==1) one++; if(k==2) two++; if ($7 > 0) liq++} /^scan\tjour\tsirens_detected/{f=1} END{print "passages", n, "un_mot_cle", one, "deux_mots_cles", two, "avec_liquidation", liq}' database/audit/complement-scan-prod.txt`
  ```
  passages 64 un_mot_cle 49 deux_mots_cles 15 avec_liquidation 12
  ```
- **La copie de prod est exacte** pour les passages, la file et l'historique du scan : l'empreinte M9 de prod (lignes créées avant le 2026-08-17 15:00 UTC) se retrouve en dev, colonne à colonne ; PA4 de dev égale PA4 de prod de 2025-12 à 2026-07 ; aucune annonce ni entreprise n'a été créée en dev du 2026-08-17 00:00 au 2026-08-18 09:00 UTC, et le passage 202 de prod (2026-08-17 09:00 UTC) est dans la copie : les coupures de A (14:08:05) et de B (15:00) donnent donc les mêmes lignes (prod, dev, 2026-10-31 vers 12:12 et 12:23 UTC). Fait de B (empreinte) et de A (PA4), revérifiés sans écart.
  `grep -n -E "^202[[:space:]]|^61356[[:space:]]|^lignes[[:space:]]" database/audit/complement-scan-prod.txt` (l. 107-110 : M9) ; `DEV "SELECT COUNT(*), SUM(id), SUM(sirens_detected), SUM(companies_synced), SUM(UNIX_TIMESTAMP(created_at)), SUM(UNIX_TIMESTAMP(started_at)), SUM(completed_at IS NULL) FROM scan_histories WHERE created_at < \"2026-08-17 15:00:00\"; SELECT COUNT(*), SUM(id), SUM(CAST(siren AS UNSIGNED)), SUM(status = \"failed\"), SUM(UNIX_TIMESTAMP(created_at)), SUM(UNIX_TIMESTAMP(processed_at)) FROM bodacc_sync_queue WHERE created_at < \"2026-08-17 15:00:00\""` ; `awk -F'\t' '$1 == "PA4" { if (FILENAME ~ /prod/) p[$2] = $0; else d[$2] = $0 } END { for (m in p) print m, (m in d ? (p[m] == d[m] ? "identique" : "different") : "absent_en_dev") }' database/audit/complement-population-a-prod.txt <sortie de dev de la requête>` ; `DEV "SELECT \"bodacc_announcements\", DATE_FORMAT(created_at, \"%Y-%m-%d %H:00\"), COUNT(*) FROM bodacc_announcements WHERE created_at >= \"2026-08-17 00:00\" AND created_at < \"2026-08-18 12:00\" GROUP BY 2 UNION ALL … companies … UNION ALL … scan_histories …"`
  ```
  prod M9 : 202 20503 536021 252050 358983490114 358983736543 38   ·   61356 3431658664 45481932144888 41 109290664580915 109290683895519
  dev     : 202 20503 536021 252050 358983490114 358983736543 38   ·   61356 3431658664 45481932144888 41 109290664580915 109290683895519
  2025-12 identique · 2026-01 identique · 2026-03 identique · 2026-04 identique · 2026-05 identique · 2026-06 identique · 2026-07 identique · 2026-08 different · 2026-09 different
  bodacc_announcements 2026-08-18 09:00 1101 · companies 2026-08-18 09:00 22 · companies_synchro 2026-08-17 09:00 47 · scan_histories 2026-08-17 09:00 202 · 2026-08-18 09:00 203
  ```
- Mesure de dev de la même requête (`/tmp/claude-1001/-home-maxime-sparken-Cimeo/3d432ed2-71f0-42ba-9174-8207cdf54d04/scratchpad/population-a-dev.txt`, lue le 2026-10-31 vers 10:03:47 UTC, en 4 s, après la fin du passage de dev du jour, 10:03:20 UTC) : de 2024-10 à 2026-07, les distinctes de la famille de dev sont de 0.1 % (2026-03) à 7.4 % (2025-09) sous celles de la prod, qui a continué de synchroniser des entreprises après la copie (2026-07 : 3535 en dev, 3602 en prod) ; en 2026-09, 991 en dev contre 4241 en prod ; PA4 de dev n'a que 23 passages en août et 2 en septembre 2026 : les tâches de dev ne tournaient plus (dev). Les chiffres de dev d'août et septembre 2026 ne valent donc pas pour la prod. A écrivait « à 2 % près » pour avril à juillet 2026 seulement, ce que la commande confirme pour ces mois.
  `grep -E "^PA1\s2026-0[7-9]|^PA4\s2026-0[89]" <sortie de dev>` ; `awk -F'\t' '$1 == "PA1" { if (FILENAME ~ /complement/) p[$2] = $7; else d[$2] = $7 } END { … 100 * (p[m] - d[m]) / p[m] … }' database/audit/complement-population-a-prod.txt <sortie de dev>`
  ```
  PA1 2026-07 5963 5963 3806 5667 3535 … · PA1 2026-08 2501 2501 1587 2428 1531 … · PA1 2026-09 1202 1202 1012 1174 991 …
  PA4 2026-08 23 9457 411 9457 0 21 2 … · PA4 2026-09 2 1786 893 1786 0 2 0 …
  distinctes famille, prod moins dev, en % de prod (2024-10 a 2026-07) : min 0.1 (2026-03) max 7.4 (2025-09)
  ```

### (d) Base contre officiel, mois par mois

- Tableau de la section : `base` = `collectives` de PA1 (lignes à `is_collective_procedure = 1`, ce que lit l'app), prod ; `officiel` = (a) ; `part` = base / officiel ; `famille` = lignes de la famille, `dont other` ; `hors famille` = procédures d'autres familles ; `SIREN vide` = procédures chez l'entreprise au SIREN vide, `dont copies` (même `external_id` rangé chez une autre entreprise) ; `doublons` = 2e ligne et suivantes d'un `(company_id, external_id)` ; `distinctes` = annonces distinctes de la famille, et leur part de l'officiel ; `entreprises` = entreprises réelles, non retirées, qui portent une procédure du mois (PA1 `entreprises_collectives`) ; `SIREN qualifiés` = SIREN distincts des procédures officielles qualifiées ((b)) (prod, officiel).
  `awk -f S/scripts/table_mois.awk S/classement.tsv database/audit/complement-population-a-prod.txt` (une ligne par ligne PA1 : `$4`, officiel, `100 * $4 / officiel`, `$6`, `$8`, `$10`, `$11`, `$12`, `$15`, `$7`, `100 * $7 / officiel`, `$18`, SIREN qualifiés, `100 * $18 / SIREN qualifiés` ; puis les sommes)

  | mois | base | officiel | part | famille | dont other | hors famille | SIREN vide | dont copies | doublons | distinctes | part distinctes | entreprises | SIREN qualifiés | part entreprises |
  |---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
  | 2024-10 | 1496 | 17939 | 8.3 % | 1578 | 124 | 42 | 385 | 294 | 3 | 1268 | 7.1 % | 1101 | 13962 | 7.9 % |
  | 2024-11 | 1660 | 16267 | 10.2 % | 1752 | 129 | 37 | 514 | 396 | 3 | 1335 | 8.2 % | 1140 | 12290 | 9.3 % |
  | 2024-12 | 1811 | 18110 | 10.0 % | 1890 | 132 | 53 | 510 | 367 | 3 | 1508 | 8.3 % | 1288 | 13866 | 9.3 % |
  | 2025-01 | 1450 | 14195 | 10.2 % | 1549 | 136 | 37 | 381 | 287 | 0 | 1249 | 8.8 % | 1059 | 10600 | 10.0 % |
  | 2025-02 | 1841 | 15192 | 12.1 % | 1913 | 115 | 43 | 438 | 343 | 3 | 1557 | 10.2 % | 1390 | 11698 | 11.9 % |
  | 2025-03 | 2161 | 17097 | 12.6 % | 2248 | 137 | 50 | 498 | 390 | 3 | 1844 | 10.8 % | 1651 | 12867 | 12.8 % |
  | 2025-04 | 1949 | 15512 | 12.6 % | 2057 | 155 | 47 | 513 | 392 | 0 | 1649 | 10.6 % | 1423 | 11745 | 12.1 % |
  | 2025-05 | 2057 | 16569 | 12.4 % | 2216 | 203 | 44 | 575 | 441 | 1 | 1747 | 10.5 % | 1474 | 12084 | 12.2 % |
  | 2025-06 | 2308 | 16656 | 13.9 % | 2395 | 181 | 94 | 676 | 507 | 1 | 1876 | 11.3 % | 1616 | 12524 | 12.9 % |
  | 2025-07 | 2491 | 18813 | 13.2 % | 2657 | 252 | 86 | 675 | 510 | 2 | 2114 | 11.2 % | 1796 | 14133 | 12.7 % |
  | 2025-08 | 1231 | 9484 | 13.0 % | 1250 | 144 | 125 | 326 | 238 | 1 | 1020 | 10.8 % | 897 | 6671 | 13.4 % |
  | 2025-09 | 2236 | 15754 | 14.2 % | 2369 | 268 | 135 | 503 | 362 | 0 | 2005 | 12.7 % | 1719 | 11800 | 14.6 % |
  | 2025-10 | 2563 | 20854 | 12.3 % | 2740 | 348 | 171 | 662 | 496 | 0 | 2216 | 10.6 % | 1884 | 16086 | 11.7 % |
  | 2025-11 | 3478 | 16854 | 20.6 % | 2949 | 564 | 1093 | 1391 | 949 | 18 | 2279 | 13.5 % | 2034 | 12648 | 16.1 % |
  | 2025-12 | 12966 | 20621 | 62.9 % | 14279 | 2372 | 1059 | 4974 | 3254 | 21 | 10804 | 52.4 % | 7915 | 15764 | 50.2 % |
  | 2026-01 | 1407 | 15327 | 9.2 % | 1377 | 93 | 123 | 258 | 183 | 0 | 1204 | 7.9 % | 1134 | 11206 | 10.1 % |
  | 2026-02 | 4106 | 17573 | 23.4 % | 4443 | 627 | 290 | 309 | 228 | 0 | 4226 | 24.0 % | 3721 | 13413 | 27.7 % |
  | 2026-03 | 13607 | 17660 | 77.0 % | 13517 | 670 | 760 | 262 | 253 | 0 | 13273 | 75.2 % | 13211 | 13246 | 99.7 % |
  | 2026-04 | 7737 | 18968 | 40.8 % | 7405 | 0 | 332 | 1714 | 1619 | 0 | 5812 | 30.6 % | 5977 | 14385 | 41.6 % |
  | 2026-05 | 4068 | 15950 | 25.5 % | 3922 | 0 | 146 | 1966 | 1697 | 0 | 2233 | 14.0 % | 2090 | 11986 | 17.4 % |
  | 2026-06 | 5283 | 18244 | 29.0 % | 5002 | 0 | 281 | 2691 | 2084 | 0 | 2966 | 16.3 % | 2575 | 13589 | 18.9 % |
  | 2026-07 | 6083 | 19315 | 31.5 % | 5769 | 0 | 314 | 2755 | 2200 | 0 | 3602 | 18.6 % | 3278 | 14381 | 22.8 % |
  | 2026-08 | 3130 | 8788 | 35.6 % | 3017 | 0 | 113 | 1562 | 1117 | 0 | 1928 | 21.9 % | 1562 | 5833 | 26.8 % |
  | 2026-09 | 6302 | 15430 | 40.8 % | 6130 | 0 | 172 | 2745 | 1906 | 0 | 4241 | 27.5 % | 3537 | 11960 | 29.6 % |
  | total (24 mois) | 93421 | 397172 | 23.5 % | 94424 | 6650 | 5647 | 27283 | 20513 | 59 | 73956 | 18.6 % | 65472 | 298737 | 21.9 % |

  (Le total des deux dernières colonnes somme des comptes mensuels : une entreprise ou un SIREN peut compter plusieurs mois.) Les colonnes de base, de famille, d'`other`, de hors famille, d'entreprise au SIREN vide, de copies, de doublons et de distinctes sont identiques chez A et B.
- `base` surestime ce que la base tient : elle compte les copies chez l'entreprise au SIREN vide (20513 sur 24 mois), les procédures hors famille (5647) et les doublons (59) ; en 2026-09, base 6302 = famille 6130 + hors famille 172, et famille 6130 = 4241 distinctes + 1889 copies de la famille (`famille_pc_siren_vide_copies`) (prod ; identique chez A et B).
- Au niveau des entreprises, la comparaison juste rapporte les entreprises de la base aux SIREN à procédure qualifiée : une entreprise dont la seule procédure du mois est rejetée ne peut pas compter dans `entreprises`. En 2026-09, 3537 pour 11960, soit 29.6 % (prod, officiel). Écart A/B tranché : A rapportait `entreprises` à tous les SIREN de l'officiel (3537 sur 14055, 25.2 %), B aux SIREN qualifiés (11960) sans en tirer la part ; tableau ci-dessus ; la part juste est celle du dénominateur de B, 29.6 %. La comparaison reste approchée : une cible peut tenir son état d'une procédure antérieure à la fenêtre (4295 des 45313 cibles de dev, B, revérifié : `DEV "SELECT SUM(procedure_date < \"2024-10-01\"), SUM(procedure_date IS NULL), COUNT(*) FROM companies WHERE deleted_at IS NULL AND is_target = 1 AND siren <> \"\""` → `4295 0 45313`, 12:20:01 UTC).

### (e) Mois sans annonce

- Aucun mois de la fenêtre sans procédure en prod : au moins 1231 lignes à `is_collective_procedure = 1` et 1020 annonces distinctes de la famille, toutes deux en 2025-08 (prod). Mais aucun passage du scan n'a eu lieu en février 2026 (PA4 sans ligne 2026-02) ; les jours du 2026-02-25 au 2026-02-28 sont lus et synchronisés par le passage du 2026-03-04, sur 7 jours ; ceux du 1er au 24 février ne sont synchronisés par aucun, le passage du 2026-03-01, qui lit du 22 février au 1er mars, ne synchronisant rien (Q8 (d)).
  `awk -F'\t' '$1=="PA1" { n++; if (min_c == "" || $4 < min_c) { min_c = $4; m_c = $2 } if (min_d == "" || $7 < min_d) { min_d = $7; m_d = $2 } if ($4 == 0) vide++ } END { print "mois", n, "mois_sans_procedure", vide + 0, "minimum_collectives", min_c, m_c, "minimum_distinctes_famille", min_d, m_d }' database/audit/complement-population-a-prod.txt`
  ```
  mois 24 mois_sans_procedure 0 minimum_collectives 1231 2025-08 minimum_distinctes_famille 1020 2025-08
  ```
  Fait de A corrigé : A écrivait « au moins 1204 distinctes de la famille PC, en 2026-01 » ; le minimum est 1020, en 2025-08.
  Écart A/B tranché : B écrivait qu'« aucun passage du scan n'a lu un seul jour de février 2026 » ; A, que les jours du 2026-02-25 au 2026-03-08 sont couverts à 95-96 % ; la liste des passages (Q8 (d) : passage 42 du 2026-03-04, 7 jours, 5821 SIREN synchronisés sur 5866) et la période F de Q8 (d) (100 % des annonces à SIREN du 2026-02-25 au 2026-03-08 présentes) ; A avait raison : aucun passage n'a eu lieu en février, mais celui du 2026-03-04 a lu et synchronisé les 25 au 28 février (le tableau de B lui-même compte 3396 annonces de février, 19.3 %, dans des jours d'un passage complet).
- Les jours sans annonce en prod ne sont pas mesurés (mesure de prod 4, § Mesures de production manquantes) ; les jours vides de la dev en août et septembre 2026 viennent de l'arrêt de ses tâches et ne valent pas pour la prod.

### (f) Fraîcheur

- Dernière procédure en base : parue le 2026-10-31, écrite à 10:03:11 UTC (11:03:11 Paris), pour toutes les annonces, les procédures, la famille et hors entreprise au SIREN vide ; aucune parution future ni date vide (prod, PA2, lue à 10:55:28 UTC). Dernière procédure officielle : parue le 2026-10-31, mise en ligne à 05:03 UTC ; 1351 procédures ce jour-là, 5151 dans la fenêtre du passage du jour (2026-10-24 au 2026-10-31), 22129 en octobre jusqu'au 31 (officiel, 2026-10-31 vers 12:19 UTC). La date est à jour, pas le volume : le passage de dev du jour n'a gardé que 121 SIREN (Q3) ; que celui de prod en ait gardé aussi peu est supposé (même code, même API, même heure ; dernière écriture de prod à 10:03:11 UTC contre fin du passage de dev à 10:03:20 UTC). Identique chez A et B.
  `grep -E "^PA2" database/audit/complement-population-a-prod.txt` ; `curl -s -G "$API21/records" --data-urlencode 'select=dateparution, parution, record_timestamp' --data-urlencode 'where=familleavis="collective"' --data-urlencode 'order_by=dateparution desc, record_timestamp desc' --data-urlencode 'limit=1'` ; `curl -s -G "$API21/records" --data-urlencode 'select=dateparution, count(*) as n' --data-urlencode 'group_by=dateparution' --data-urlencode "where=familleavis=\"collective\" and dateparution>=date'2026-10-01'" --data-urlencode 'order_by=dateparution' --data-urlencode 'limit=100'`
  ```
  PA2 2026-10-31 2026-10-31 2026-10-31 2026-10-31 2026-10-31 10:03:11 2026-10-31 10:03:11 0 0 2026-10-31 10:55:28
  {"total_count": 3365280, "results": [{"dateparution": "2026-10-31", "parution": "20260210", "record_timestamp": "2026-10-31T05:03:00+00:00"}]}
  {"total_count": 23, "results": [… {"dateparution": "2026-10-23T00:00:00+00:00", "n": 1701}, {"dateparution": "2026-10-25T00:00:00+00:00", "n": 590}, {"dateparution": "2026-10-27T00:00:00+00:00", "n": 779}, {"dateparution": "2026-10-28T00:00:00+00:00", "n": 302}, {"dateparution": "2026-10-29T00:00:00+00:00", "n": 581}, {"dateparution": "2026-10-30T00:00:00+00:00", "n": 1548}, {"dateparution": "2026-10-31T00:00:00+00:00", "n": 1351}]}
  ```
  (Somme des 23 jours d'octobre : 22129 ; du 2026-10-24 au 2026-10-31 : 590 + 779 + 302 + 581 + 1548 + 1351 = 5151.)
- Volume de prod des derniers jours non mesuré (mesures de prod 1 et 4) ; en dev, 30 procédures du 2026-10-30 et 25 du 2026-10-31 sont en base pour 1548 et 1351 officielles (dev ; identique chez A, rapprochement par identifiant à 11:31:14 UTC, et chez B, mesure PB4, entre 11:35 et 11:52 UTC) : la dev ne vaut pas pour la prod sur ces jours.

## Q8 — Écarts chiffrés et leur cause

### (a) Méthode : rapprochement par annonce, F1

- Pour chaque procédure officielle des 24 mois ((b) de Q7), la fusion recalcule l'identifiant de l'app (`md5(typeavis . dateparution . content)`, `content` du DTO), sa catégorie (L, R, S ou O, qualificateur rejoué) et ses SIREN, puis cherche en dev, parmi les lignes de la copie de prod, si elle est lue (à `is_collective_procedure = 1` chez une entreprise au SIREN non vide), gardée en `other`, ou seulement chez l'entreprise au SIREN vide ; absente, son entreprise (premier SIREN, à défaut le second) : absente de `companies` ; ligne vendeur jamais lue au BODACC (`source` `bodacc_sync` ou `bodacc_sync_cession` sans synchronisation après l'insertion, règle de A) ; dernière synchronisation avant 06:00 UTC du jour de parution (seuil de B : les annonces sont en ligne vers 05:00 UTC, Q7 (f)) ; après ; ou par la dev elle-même, après la coupure (état de prod inconnu). Les catégories sont exclusives (dev, lancé de 12:13:57 à 12:14:24 UTC ; seules comptent les lignes et entreprises créées avant la coupure ; une entreprise que la dev a resynchronisée depuis range ses annonces absentes en « dev » : les tâches de dev qui ont pu tourner pendant la lecture ne changent donc pas le compte des annonces présentes).
  `python3 -I S/scripts/f1.py S/api S/sql/f1.sql` (fonctions de `S/scripts/f1lib.py` ; une ligne `SET @j = '[[md5, s1, s2, date, k, nombre de SIREN], …]';` par mois) ; `DEV < S/sql/f1.sql > S/f1.out` ; requête de chaque mois :
  ```sql
  SELECT 'F1', t.d, t.k, COUNT(*),
   SUM(t.n = 0),                                                         -- sans_siren
   SUM(t.n > 0 AND t.lue),                                               -- lue
   SUM(t.n > 0 AND NOT t.lue AND t.vraie),                               -- gardee_other
   SUM(t.n > 0 AND NOT t.vraie AND t.vide),                              -- seulement_siren_vide
   SUM(t.n > 0 AND NOT t.vraie AND NOT t.vide AND t.e = 1),              -- abs_entreprise_absente
   SUM(t.n > 0 AND NOT t.vraie AND NOT t.vide AND t.e = 2),              -- abs_vendeur_jamais_lue
   SUM(t.n > 0 AND NOT t.vraie AND NOT t.vide AND t.e = 3),              -- abs_synchro_avant
   SUM(t.n > 0 AND NOT t.vraie AND NOT t.vide AND t.e = 4),              -- abs_synchro_apres
   SUM(t.n > 0 AND NOT t.vraie AND NOT t.vide AND t.e = 5),              -- abs_synchro_dev
   SUM(t.n = 0 AND (t.vraie OR t.vide))                                  -- sans_siren_presentes
  FROM (SELECT x.*,
    EXISTS (SELECT 1 FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id
            WHERE a.external_id = x.h COLLATE utf8mb4_unicode_ci AND c.siren <> '' AND a.is_collective_procedure = 1 AND a.created_at < '2026-08-17 15:00:00') AS lue,
    EXISTS (SELECT 1 FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id
            WHERE a.external_id = x.h COLLATE utf8mb4_unicode_ci AND c.siren <> '' AND a.created_at < '2026-08-17 15:00:00') AS vraie,
    EXISTS (SELECT 1 FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id
            WHERE a.external_id = x.h COLLATE utf8mb4_unicode_ci AND (c.siren = '' OR c.siren IS NULL) AND a.created_at < '2026-08-17 15:00:00') AS vide,
    CASE WHEN COALESCE(c1.id, c2.id) IS NULL THEN 1
         WHEN COALESCE(c1.source, c2.source) IN ('bodacc_sync', 'bodacc_sync_cession')
              AND NOT (COALESCE(c1.last_synced_at, c2.last_synced_at) > COALESCE(c1.created_at, c2.created_at) + INTERVAL 1 MINUTE) THEN 2
         WHEN COALESCE(c1.last_synced_at, c2.last_synced_at) >= '2026-08-17 15:00:00' THEN 5
         WHEN COALESCE(c1.last_synced_at, c2.last_synced_at) IS NULL
              OR COALESCE(c1.last_synced_at, c2.last_synced_at) < TIMESTAMP(x.d, '06:00:00') THEN 3
         ELSE 4 END AS e
   FROM JSON_TABLE(@j, '$[*]' COLUMNS (h CHAR(32) PATH '$[0]', s1 VARCHAR(9) PATH '$[1]', s2 VARCHAR(9) PATH '$[2]',
                                       d DATE PATH '$[3]', k CHAR(1) PATH '$[4]', n INT PATH '$[5]')) x
   LEFT JOIN companies c1 ON c1.siren = x.s1 COLLATE utf8mb4_unicode_ci AND x.s1 <> '' AND c1.deleted_at IS NULL AND c1.created_at < '2026-08-17 15:00:00'
   LEFT JOIN companies c2 ON c2.siren = x.s2 COLLATE utf8mb4_unicode_ci AND x.s2 <> '' AND c2.deleted_at IS NULL AND c2.created_at < '2026-08-17 15:00:00' AND c1.id IS NULL
  ) t GROUP BY t.d, t.k ORDER BY t.d, t.k;
  ```
  Contrôles : chaque mois, les catégories somment à l'officiel ; aucune annonce sans SIREN n'est en base ; les annonces présentes (lues, `other`, seulement chez l'id 7) égalent les distinctes de la famille créées avant la coupure à 0 à 8 près par mois, l'excès venant d'annonces officielles de même identifiant (copie de prod).
  `awk -f S/scripts/f1_mois.awk S/f1.out` (colonnes `controle_somme`, `sans_siren_presentes`) ; `DEV "SELECT DATE_FORMAT(date, \"%Y-%m\") AS mois, COUNT(DISTINCT external_id) FROM bodacc_announcements WHERE created_at < \"2026-08-17 15:00:00\" AND date >= \"2024-10-01\" AND date < \"2026-08-01\" AND SUBSTRING_INDEX(SUBSTRING_INDEX(content, \" | \", 2), \" | \", -1) LIKE \"Proc_dures collectives\" GROUP BY mois ORDER BY mois"` (vers 12:32 UTC)
  ```
  controle_somme ok sur les 24 mois · sans_siren_presentes 0 sur les 24 mois
  présentes F1 / distinctes avant coupure : 2024-10 1201/1201 · 2025-02 1440/1438 · 2025-12 10713/10706 · 2026-03 13257/13249 · 2026-05 2159/2159 · 2026-07 3508/3508
  ```
  Les relevés ont fait chacun un rapprochement voisin (A : X1 à X3 ; B : `RAPPRO`), aux mêmes nombres à quelques dizaines près par mois, sauf aux points tranchés en (b), (c), (e) et (f) (2026-07 : 3021 présentes, 487 seulement chez l'entreprise au SIREN vide, 1462 sans SIREN chez B comme ici) ; les deux vérifiaient aussi l'identifiant (B : `external_id = MD5(CONCAT(announcement_type, date, content))` sur 131177 des 131179 lignes datées depuis 2024-10, dev ; A : trois lignes de dev retrouvées par l'API ; non relancés, le contrôle de F1 ci-dessus suffisant).
- La copie de prod vaut pour les annonces parues jusqu'au 2026-07-31 ; pour août 2026, partiellement (passages de prod postérieurs au 2026-08-17 absents de la copie), et pas pour septembre : ces deux mois se lisent par l'arithmétique de prod, (c).

### (b) Décomposition par mois, 2024-10 à 2026-07 (copie de prod)

- Officiel ; sans SIREN ; lues chez leur entreprise ; gardées en `other` (non lues par l'app) ; seulement chez l'entreprise au SIREN vide (R1) ; jamais lues (entreprise absente, ligne vendeur jamais lue ou synchronisée avant la parution), dont rejetées ; absentes alors que l'entreprise a été synchronisée après la parution : rejetées (R9 seule), qualifiées (R13 ou autre) ; synchronisées par la dev (copie de prod).
  `awk -f S/scripts/f1_table.awk S/f1.out` (sommes par mois des colonnes de F1)

  | mois | officiel | sans SIREN | lues | gardées `other` | seulement SIREN vide | jamais lues | dont rejetées | R9 seule | R13 ou autre | dev |
  |---|---|---|---|---|---|---|---|---|---|---|
  | 2024-10 | 17939 | 1199 (6.7 %) | 1029 (5.7 %) | 82 | 90 (0.5 %) | 15445 (86.1 %) | 2446 | 91 (0.5 %) | 1 | 2 |
  | 2024-11 | 16267 | 1154 (7.1 %) | 1068 (6.6 %) | 93 | 105 (0.6 %) | 13762 (84.6 %) | 2547 | 82 (0.5 %) | 0 | 3 |
  | 2024-12 | 18110 | 1216 (6.7 %) | 1202 (6.6 %) | 89 | 148 (0.8 %) | 15350 (84.8 %) | 2678 | 105 (0.6 %) | 0 | 0 |
  | 2025-01 | 14195 | 1002 (7.1 %) | 988 (7.0 %) | 100 | 86 (0.6 %) | 11925 (84.0 %) | 2284 | 94 (0.7 %) | 0 | 0 |
  | 2025-02 | 15192 | 921 (6.1 %) | 1268 (8.3 %) | 90 | 82 (0.5 %) | 12718 (83.7 %) | 2267 | 111 (0.7 %) | 1 | 1 |
  | 2025-03 | 17097 | 1181 (6.9 %) | 1498 (8.8 %) | 99 | 96 (0.6 %) | 14111 (82.5 %) | 2692 | 109 (0.6 %) | 0 | 3 |
  | 2025-04 | 15512 | 986 (6.4 %) | 1291 (8.3 %) | 102 | 122 (0.8 %) | 12862 (82.9 %) | 2417 | 144 (0.9 %) | 0 | 5 |
  | 2025-05 | 16569 | 1127 (6.8 %) | 1351 (8.2 %) | 141 | 135 (0.8 %) | 13694 (82.6 %) | 2968 | 121 (0.7 %) | 0 | 0 |
  | 2025-06 | 16656 | 1129 (6.8 %) | 1459 (8.8 %) | 128 | 160 (1.0 %) | 13613 (81.7 %) | 2608 | 166 (1.0 %) | 0 | 1 |
  | 2025-07 | 18813 | 1318 (7.0 %) | 1592 (8.5 %) | 168 | 156 (0.8 %) | 15369 (81.7 %) | 2783 | 206 (1.1 %) | 2 | 2 |
  | 2025-08 | 9484 | 849 (9.0 %) | 741 (7.8 %) | 103 | 77 (0.8 %) | 7566 (79.8 %) | 1631 | 146 (1.5 %) | 0 | 2 |
  | 2025-09 | 15754 | 1131 (7.2 %) | 1458 (9.3 %) | 188 | 126 (0.8 %) | 12659 (80.4 %) | 2327 | 189 (1.2 %) | 0 | 3 |
  | 2025-10 | 20854 | 1312 (6.3 %) | 1520 (7.3 %) | 250 | 156 (0.7 %) | 17340 (83.1 %) | 2772 | 270 (1.3 %) | 0 | 6 |
  | 2025-11 | 16854 | 1212 (7.2 %) | 1423 (8.4 %) | 385 | 343 (2.0 %) | 13238 (78.5 %) | 2188 | 250 (1.5 %) | 1 | 2 |
  | 2025-12 | 20621 | 1381 (6.7 %) | 7331 (35.6 %) | 1485 | 1897 (9.2 %) | 8382 (40.6 %) | 1347 | 143 (0.7 %) | 0 | 2 |
  | 2026-01 | 15327 | 1196 (7.8 %) | 917 (6.0 %) | 93 | 35 (0.2 %) | 12725 (83.0 %) | 2363 | 358 (2.3 %) | 0 | 3 |
  | 2026-02 | 17573 | 1144 (6.5 %) | 3368 (19.2 %) | 627 | 26 (0.1 %) | 12116 (68.9 %) | 1944 | 289 (1.6 %) | 0 | 3 |
  | 2026-03 | 17660 | 1209 (6.8 %) | 12582 (71.2 %) | 670 | 5 (0.0 %) | 957 (5.4 %) | 169 | 2213 (12.5 %) | 1 | 23 |
  | 2026-04 | 18968 | 1216 (6.4 %) | 5689 (30.0 %) | 0 | 77 (0.4 %) | 10988 (57.9 %) | 2222 | 979 (5.2 %) | 4 | 15 |
  | 2026-05 | 15950 | 1305 (8.2 %) | 1951 (12.2 %) | 0 | 208 (1.3 %) | 12355 (77.5 %) | 2441 | 124 (0.8 %) | 1 | 6 |
  | 2026-06 | 18244 | 1189 (6.5 %) | 2402 (13.2 %) | 0 | 499 (2.7 %) | 14040 (77.0 %) | 3234 | 103 (0.6 %) | 1 | 10 |
  | 2026-07 | 19315 | 1462 (7.6 %) | 3021 (15.6 %) | 0 | 487 (2.5 %) | 14200 (73.5 %) | 3179 | 137 (0.7 %) | 1 | 7 |

- Sur les 22 mois : 372954 procédures officielles ; 25839 sans SIREN (6.9 %) ; 55149 lues (14.8 %) ; 4893 gardées en `other` ; 5116 seulement chez l'entreprise au SIREN vide (1.4 %) ; 275415 jamais lues (73.8 %), dont 264180 d'entreprises absentes de `companies`, 4072 de lignes vendeur jamais lues et 7163 d'entreprises synchronisées avant la parution, et dont 51507 rejetées ; 6430 absentes par R9 seule (1.7 %) ; 13 qualifiées absentes malgré une synchronisation postérieure ; 99 dans des entreprises resynchronisées par la dev (copie de prod).
  `awk -F'\t' '$1 == "F1" && substr($2, 1, 7) <= "2026-07" { o += $4; ss += $5; l += $6; … } END { printf … }' S/f1.out`
  ```
  22 mois : officiel 372954 ; sans_siren 25839 (6.9 %) ; lues 55149 (14.8 %) ; gardees_other 4893 ; seul_siren_vide 5116 (1.4 %) ; jamais_lues 275415 (73.8 %) dont entreprise_absente 264180, vendeur 4072, synchro_avant 7163 ; r9_seule 6430 (1.7 %) ; qualif_synchro_apres 13 ; synchro_dev 99 ; rejetees 69701 dont jamais_lues 51507
  ```
  Écart A/B tranché (ordre des causes) : A rangeait en R9 toutes les rejetées absentes (69284 sur 24 mois, dont celles sans SIREN), et en « gardables non synchronisées » le reste des qualifiées à SIREN ; B rangeait d'abord l'absence de SIREN, puis l'entreprise non lue (« scan »), et ne gardait en R9 que les rejetées d'entreprises resynchronisées après la parution (« R9 seule », 1.7 %) ; F1 et sa sortie ci-dessus ; l'ordre de B est le bon pour une décomposition exclusive (une annonce sans SIREN ou d'une entreprise jamais lue manquerait même sans R9) : R9 seule 6430 (1.7 %). Le point de A reste juste pour la suite : 51507 rejetées sont aussi jamais lues, et R9 les ferait encore manquer une fois R2 réparée et les jours rattrapés.
  Écart A/B tranché (lignes vendeur) : B comptait comme « vendeur, jamais lue au BODACC » toute entreprise `bodacc_sync` ou `bodacc_sync_cession` ; A n'y comptait que celles sans synchronisation après l'insertion (`last_synced_at > created_at + 1 min`) ; `DEV "SELECT source, COUNT(*), SUM(is_target), SUM(last_synced_at > created_at + INTERVAL 1 MINUTE) FROM companies WHERE deleted_at IS NULL GROUP BY source"` (12:20:01 UTC) → `bodacc 58352 44994 43592 · bodacc_sync 182267 319 342` ; A avait raison : 342 lignes `bodacc_sync` ont été vraiment synchronisées, dont 319 cibles ; F1 suit A (2026-07 : 259 annonces de lignes vendeur jamais lues, 279 chez B).

### (c) Août et septembre 2026 (prod, arithmétique)

- La copie ne couvrant pas ces mois, l'écart s'y lit par différence entre l'officiel ((b) de Q7) et PA1 de prod, en supposant, comme en (a) pour la copie, que chaque annonce distincte de la famille en base est une procédure officielle du mois : en 2026-08, 611 sans SIREN, 1492 lues chez leur entreprise, 436 lignes seulement chez l'entreprise au SIREN vide, 2309 rejetées et 3940 qualifiées absentes ; en 2026-09, 1052, 3412, 829, 2336 et 7801 (prod, officiel ; identique chez A et B). La part de chaque cause dans les absentes (jamais lue, R9 seule, R13) n'y est pas mesurée (mesure de prod 1) ; supposé : surtout R2, comme en juillet (mêmes passages à un ou deux mots-clés, PA4 ; R9 seule 137 et R13 1 en 2026-07). (Corrigé par la prod : mesurée le 2026-10-31 par PR1, § Mesures de production du 2026-10-31 ; jamais lues 6154 (70.0 %) en 2026-08 et 10051 (65.1 %) en 2026-09, R9 seule 94 et 85, R13 ou autre 1 et 1 ; lues 1492 et 3412, seulement chez l'entreprise au SIREN vide 436 et 829, comme l'arithmétique ci-dessous.)
  `awk -f S/scripts/ecart_prod.awk S/classement.tsv database/audit/complement-population-a-prod.txt` (par mois : officiel, sans SIREN, distinctes de la famille `$7`, dont seulement chez l'id 7 `$13 − $14`, dont `other` `$8`, absentes avec SIREN = officiel − sans SIREN − distinctes, dont rejetées = `O − O_sans_siren − other`, dont qualifiées, lues chez leur entreprise)
  ```
  mois    officiel sans_siren distinctes_famille dont_seul_siren_vide dont_other absentes_avec_siren dont_rejetees dont_qualifiees presentes_lues_vraie_entreprise
  2026-07 19315    1462       3602               490                  0          14251               3320          10931           3112
  2026-08 8788     611        1928               436                  0          6249                2309          3940            1492
  2026-09 15430    1052       4241               829                  0          10137               2336          7801            3412
  ```
  (Les 24 mois de cette sortie sont dans `S/ecart_prod.tsv`, prod. De 2024-10 à 2026-07, la colonne des lues s'y écarte de F1 de −10.9 % (2025-12) à +14.4 % (2026-01) : la prod a ajouté des annonces après la copie (2026-07 : 3112 contre 3021), et l'arithmétique compte des lignes, non des annonces, si bien qu'une ligne `other` de l'entreprise au SIREN vide y est retirée deux fois les mois à `other`. Pour 2026-08 et 2026-09, sans `other` ni doublon, elle ne dépend que de l'hypothèse ci-dessus.)
  `awk -F'\t' 'FILENAME ~ /ecart_prod/ { if ($1 ~ /^20/) p[$1] = $10; next } $1 == "F1" && substr($2, 1, 7) <= "2026-07" { f[substr($2, 1, 7)] += $6 } END { … }' S/ecart_prod.tsv S/f1.out`
  ```
  lues chez leur entreprise, prod 2026-10-31 contre copie 2026-08-17 : de -10.9 % (2025-12) a +14.4 % (2026-01)
  ```
  Écart A/B tranché (entreprise au SIREN vide) : A comptait 104 annonces seulement chez elle en 2024-10, B 90 ; A en lignes de prod (`famille_pc_siren_vide − famille_pc_siren_vide_copies`, 2026-10-31), B en annonces distinctes de la copie (2026-08-17) ; F1 donne 90 et la sortie de prod ci-dessus 104 ; les deux justes chacune sur sa base, la valeur de prod (lignes) majorant celle des annonces : 5503 lignes de prod sur 22 mois contre 5116 annonces dans la copie.

### (d) Par période de passage du scan (copie de prod)

- Les mêmes annonces, regroupées par jour de parution selon les passages qui les ont lues (liste des passages ci-dessous) : un passage complet fait tout entrer (100 % des annonces à SIREN des périodes C et F, à deux près pour C et une pour F ; corrigé par la relecture, E12) ; du 2026-03-12 au 2026-04-08, le scan lit tout mais 3018 annonces à SIREN (18.1 %) manquent par R9 seule ; partout ailleurs, 4.7 à 9.9 % entrent, et 16.8 % depuis la troncature (copie de prod).
  `awk -f S/scripts/f1_periodes.awk S/f1.out` (périodes par jour de parution ; `presentes` = lues + `other` + seulement chez l'id 7 ; part rapportée aux annonces à SIREN)
  ```
  periode du         au         jours officiel sans_siren presentes dont_lues jamais_lues dont_rejetees r9_seule qualif_synchro_apres synchro_dev presentes/avec_siren
  A       2024-10-01 2025-11-03 273   213401   14587      19701     16509     177233      32533         1848     4                    28          9.9 %    jamais lu (avant la fenêtre du premier passage)
  B       2025-11-04 2025-11-28 18    14788    1076       1055      666       12419       2075          236      0                    2           7.7 %    passages partiels de 30 jours (12-04, 12-05)
  C       2025-11-29 2025-12-17 13    11733    836        10895     7396      1           0             0        1                    0           100.0 %  passages complets
  D       2025-12-18 2026-01-09 15    12522    801        1008      781       10487       1846          223      0                    3           8.6 %    passages partiels, sans fin
  E       2026-01-10 2026-02-24 32    26977    1946       1724      1514      22735       3808          567      0                    5           6.9 %    aucun passage utile
  F       2026-02-25 2026-03-08 9     7089     451        6637      5420      0           0             0        1                    0           100.0 %  passages complets
  G       2026-03-09 2026-03-11 2     1118     81         49        47        957         169           29       0                    2           4.7 %    aucun passage réussi
  H       2026-03-12 2026-04-08 19    17878    1235       13591     13589     0           0             3018     4                    30          81.7 %   passages complets (scan en mémoire)
  I       2026-04-09 2026-07-31 77    67448    4826       10498     9227      51583       11076         509      3                    29          16.8 %   scan tronqué (R2)
  ```
- Passages du scan jusqu'au passage 73 (copie de prod) : le premier, le 2025-12-04 à 21:45:28 UTC, porte sur 30 jours (lecture dès le 2025-11-04) et ne synchronise rien ; les passages de 30 jours des 2025-12-04 et 2025-12-05 synchronisent 0, 198 et 500 SIREN sur plus de 20000 ; des passages complets les 2025-12-06, 12-07, 12-14 et 12-17, aucun les autres jours de cette période, sans perte grâce à la fenêtre de 7 jours ; du 2025-12-20 au 2026-01-09, 14 passages qui synchronisent 2080, 407, 457, 53, 90, 73, 39, 39, 20, 0, 0, 10, 9 et 0 SIREN, sans heure de fin sauf celui du 2026-01-06 ; aucun passage du 2026-01-10 au 2026-02-28 ; le 2026-03-01, 6955 SIREN repérés, 0 synchronisé ; aucun les 2026-03-02 et 03-03 ; complets du 2026-03-04 au 2026-03-08 (celui du 2026-03-05 partiel : 598 repérés, 433 synchronisés, 165 erreurs, couvert par la fenêtre du 2026-03-04) ; aucun du 2026-03-09 au 2026-03-12 ; du 2026-03-13 au 2026-03-18, repérés mais 0 synchronisé (aucun le 2026-03-17) ; complets du 2026-03-19 au 2026-04-08 ; 465 SIREN le 2026-04-09, premier passage de la file (copie de prod ; identique chez A et B, sauf les 2026-03-02, 03-03 et 03-17, qu'aucun relevé ne nomme).
  `DEV "SELECT id, created_at, days_scanned AS jours, sirens_detected AS reperes, companies_synced AS synchro, targets_identified AS cibles, errors, status, completed_at FROM scan_histories WHERE created_at < \"2026-04-10\" ORDER BY id"` (vers 12:10 UTC ; 73 lignes, abrégé)
  ```
  1  2025-12-04 21:45:28 30 20574 0    0    0  success NULL
  9  2025-12-05 17:19:49 30 20219 198  175  0  success NULL
  10 2025-12-05 17:24:23 30 20219 500  476  0  success 2025-12-05 17:30:12
  19 2025-12-06 18:44:45 7  5763  5762 4076 1  partial 2025-12-06 20:19:49
  23 2025-12-07 10:42:08 7  6681  6681 4709 0  success 2025-12-07 11:49:04
  25 2025-12-14 10:00:00 7  7439  7439 5939 0  success 2025-12-14 12:30:49
  26 2025-12-17 10:00:00 7  6571  6571 5192 0  success 2025-12-17 12:33:46
  27 2025-12-20 10:00:00 7  6187  2080 739  0  success NULL
  …  (28 à 36 : 407, 457, 53, 90, 73, 39, 39, 20, 0 synchronisés, sans fin)
  37 2026-01-06 10:00:00 7  0     0    0    0  success 2026-01-06 10:00:00
  38 2026-01-07 10:00:00 7  3210  10   5    0  success NULL
  39 2026-01-08 10:00:00 7  2972  9    5    0  success NULL
  40 2026-01-09 10:00:00 7  3514  0    0    0  success NULL
  41 2026-03-01 10:00:00 7  6955  0    0    0  success NULL
  42 2026-03-04 10:00:00 7  5866  5821 4338 45 partial 2026-03-04 11:54:43
  43 2026-03-05 10:00:00 7  598   433  146 165 partial 2026-03-05 10:57:37
  44-46 2026-03-06 au 2026-03-08 : 6982, 5319, 4876 synchronisés ; 46 fini à 2026-03-08 11:21:15
  47 2026-03-13 10:00:00 7  7134  0    0    0  success NULL   (48 03-14, 49 03-15, 50 03-16, 51 03-18 : 5435 à 6549 repérés, 0 synchronisé, sans fin)
  52 2026-03-19 10:00:00 7  6428  6420 4542 8  partial 2026-03-19 12:03:02
  72 2026-04-08 09:00:00 7  6332  6332 4850 0  success 2026-04-08 10:47:35
  73 2026-04-09 09:00:00 7  465   465  465  0  success 2026-04-09 09:07:29
  ```
  Écart A/B tranché (bornes des périodes) : A rangeait tout 2024-10 à 2025-11 « avant le premier passage » (153190 annonces gardables) ; B ne tenait pour jamais lus que les jours d'avant le 2025-11-04, ceux du 4 au 28 novembre étant lus par les passages partiels de 30 jours ; liste des passages et périodes A, B, C ci-dessus ; B avait raison sur la borne ; les deux s'accordent sur le reste des jours : les 40617 annonces des jours non couverts de décembre 2025 à mars 2026 chez A sont les périodes D, E et G (12522 + 26977 + 1118), et les 14788 du 2025-11-04 au 2025-11-28 de B, la période B.

### (e) Par catégorie (copie de prod)

- Depuis le 2026-04-09, le scan garde les redressements et perd les liquidations : de mai à juillet 2026, 76.3 %, 78.8 % et 77.4 % des redressements à SIREN sont lus chez leur entreprise, 2.1 %, 2.3 % et 6.8 % des liquidations, contre 94 % de chacune en mars 2026 (copie de prod). La file en est la cause : de mai à juillet 2026, 12853, 12768 et 13452 de ses lignes viennent de `redressement`, 100, 400 et 400 de `liquidation`, par pages entières de 100 ; 2550, 3697 et 4117 SIREN distincts mis en file, pour 11986, 13589 et 14381 SIREN à procédure qualifiée (21.3 %, 27.2 %, 28.6 %) (copie de prod, officiel).
  `awk -f S/scripts/f1_categories.awk S/f1.out` (lues chez leur entreprise / annonces à SIREN, par mois et catégorie) ; `DEV "SELECT DATE_FORMAT(h.created_at, \"%Y-%m\") AS mois, COUNT(DISTINCT h.id) AS passages, COUNT(q.id) AS lignes_file, COUNT(DISTINCT q.siren) AS sirens_distincts, SUM(q.status = \"failed\") AS echecs, SUM(q.keyword = \"liquidation\") AS liq, SUM(q.keyword = \"redressement\") AS red, SUM(q.keyword = \"sauvegarde\") AS sauv, SUM(q.keyword = \"procédure collective\") AS pc, SUM(q.keyword = \"jugement\") AS jug FROM scan_histories h JOIN bodacc_sync_queue q ON q.scan_history_id = h.id WHERE h.created_at >= \"2026-04-01\" AND h.created_at < \"2026-08-01\" GROUP BY mois ORDER BY mois"` (vers 12:23 UTC)
  ```
  mois    k officiel avec_siren lues  part   seulement_siren_vide synchro_avant_parution
  2026-03 L 11331    10634      10004 94.1   3                    17
  2026-03 R 2765     2532       2381  94.0   2                    3
  2026-04 L 12571    11821      3388  28.7   31                   650
  2026-04 R 2685     2477       2141  86.4   37                   13
  2026-05 L 10417    9609       202   2.1    49                   1082
  2026-05 R 2509     2289       1746  76.3   157                  11
  2026-05 S 184      178        3     1.7    2                    8
  2026-06 L 11583    10913      252   2.3    92                   1345
  2026-06 R 2771     2586       2039  78.8   395                  6
  2026-07 L 12265    11450      774   6.8    265                  1433
  2026-07 R 3029     2775       2149  77.4   149                  31
  2026-04 22 10930 2075 0  400 10020 510 0 0
  2026-05 30 12953 2550 41 100 12853 0   0 0
  2026-06 30 14022 3697 0  400 12768 854 0 0
  2026-07 28 15420 4117 0  400 13452 266 0 1302
  ```
  Écart A/B tranché : A donnait 2.6 % de liquidations et 76.2 % de redressements en mai 2026, sur tout l'officiel et avec les lignes de dev postérieures à la coupure ; B 2.6 % et 83.1 %, sur les annonces à SIREN, avec les annonces de l'entreprise au SIREN vide ; F1 et sa sortie ci-dessus : 2.1 % et 76.3 % des annonces à SIREN lues chez leur entreprise ; les deux avaient le bon sens, les valeurs de F1 sont celles de la population que l'app montre (chez la bonne entreprise). La file de B est revérifiée sans écart.
- Les nouvelles cibles suivent : 84.5 % de liquidations parmi les cibles créées en décembre 2025, 81.4 % en mars 2026, 67.2 % en avril, puis 11.8 % en mai, 12.3 % en juin et 28.1 % en juillet 2026 (dev, cibles créées avant le 2026-08-17 venues de la copie, supposé ; fait de A, revérifié, 12:20 UTC).
  `DEV "SELECT DATE_FORMAT(created_at, \"%Y-%m\") AS mois_creation, COUNT(*), SUM(health_status = \"liquidation\"), SUM(health_status = \"judicial_recovery\"), SUM(health_status = \"collective_procedure\"), ROUND(100 * SUM(health_status = \"liquidation\") / COUNT(*), 1) FROM companies WHERE is_target = 1 AND deleted_at IS NULL AND siren <> \"\" AND created_at >= \"2025-12-01\" GROUP BY mois_creation ORDER BY mois_creation"`
  ```
  2025-12 9945 8406 1396 143 84.5 · 2026-03 18613 15152 3140 321 81.4 · 2026-04 5797 3893 1737 167 67.2
  2026-05 2457 289 2140 28 11.8 · 2026-06 2343 289 1947 107 12.3 · 2026-07 2399 673 1627 99 28.1
  2026-08 1527 401 1090 36 26.3 · 2026-09 622 90 529 3 14.5 · 2026-10 1610 334 1111 165 20.7   (dev après le 2026-08-17)
  ```

### (f) Les causes, une par une, et leur réparation

1. **Sans SIREN, hors d'atteinte** : 27502 procédures officielles sur 24 mois (6.9 %), 25839 sur les 22 mois de la copie ; personnes non inscrites, sans `registre` (Q3). Ni défaut ni réparation : limite du rattachement par SIREN, à dire dans la section, l'officiel les comptant (identique chez A et B).
2. **Jamais lue, faute de lecture de l'entreprise après la parution** : 275415 sur 22 mois (73.8 %) ; cause selon la période ((d)) :
   - 2a. **Avant le 2025-11-04** (période A) : 177233 jamais lues sur 198814 à SIREN ; le scan est né le 2025-12-04, sa fenêtre la plus large est de 30 jours, rien n'a repris les mois antérieurs (Q5, Q6) ; les 9.9 % présents viennent d'entreprises synchronisées plus tard pour une procédure récente, entrées plus de 30 jours après la parution (Q5). Aucune réparation listée ne le couvre : réparation nouvelle N1, (g).
   - 2b. **Trous du scan** (périodes B, D, E, G : 55405 procédures publiées, dont 46598 jamais lues) : passages partiels de 30 jours (2025-12-04 et 05), passages sans fin du 2025-12-20 au 2026-01-09, aucun passage du 2026-01-10 au 2026-02-28, ni du 2026-03-09 au 2026-03-12, passages sans synchronisation du 2026-03-13 au 2026-03-18 (erreur de type de `d3c0788`, preuves `companies.md`, Q6) ; faute de reprise (Q5), ces jours restent creux. Cause inconnue, sauf la dernière : question à l'utilisateur de Q6. (Corrigé par la relecture, E6 : l'utilisateur ne la sait pas (2026-10-31) ; indice, la base de prod a été chargée d'une copie le 2026-03-12 vers 22:40 UTC (`cron_runs.md`, `migrations.md`, SM13), si bien que les passages antérieurs, dont le premier, lancé 61 s avant le commit `63435e9` de la commande, ont tourné ailleurs (supposé : poste local) ; les jours du 13 au 18 mars sont relus par le passage complet du 2026-03-19, et l'échec de ces passages, avec l'absence de passage du 9 au 12 mars, fait perdre ceux du 9 au 11 mars, période G.) Réparations nouvelles N1 (rattrapage) et N2 (reprise depuis le dernier passage réussi) ; l'invisibilité de ces arrêts (passages `success` sans fin) relève de R15 et R17.
   - 2c. **Scan tronqué** (période I, depuis le 2026-04-09) : 51583 jamais lues sur 62622 à SIREN (82.4 %), dont 11076 rejetées ; biais vers les redressements ((e)) ; en août et septembre 2026 (prod), 3940 et 7801 qualifiées et 2309 et 2336 rejetées absentes, supposées surtout R2 ((c)) (Corrigé par la prod : jamais lues 6154 et 10051, soit 70.0 % et 65.1 % de l'officiel ; les liquidations à SIREN lues à 10.0 % et 14.5 %, les redressements à 81.5 % et 93.8 %, PR1). Réparation existante R2 (code) ; les jours déjà perdus relèvent de N1, R2 ne les relisant pas.
3. **Mots-clés de qualification (R9)** : 74847 procédures officielles rejetées sur 24 mois (18.8 %) ; seule cause de l'absence pour 6430 sur 22 mois (1.7 %), dont 3018 du 2026-03-12 au 2026-04-08, quand le scan lisait tout (18.1 % des annonces à SIREN de la période) ; 51507 autres rejetées sont aussi jamais lues, et R9 les ferait encore manquer après R2 et N1 ; 4893 gardées en `other` avant le 2026-03-08 (copie de prod ; 6650 lignes `other` de la famille en prod, PA1) ne sont pas lues par l'app ; à l'inverse, 5647 procédures hors famille gonflent `base` (prod). Réparation existante R9 (annonces) et R19 (cibles qu'en tirent les procédures hors famille), à étendre : les annonces non gardées depuis le 2026-03-19 ne se requalifient pas, elles se relisent (resynchroniser leurs SIREN) (A ; B s'accorde sur R9 et R19).
4. **Entreprise au SIREN vide (R1)** : 5116 annonces seulement chez elle sur 22 mois (copie de prod, 1.4 %) ; 829 en 2026-09 (lignes de prod) ; 20513 copies gonflent `base` sur 24 mois (prod). Leur entreprise n'a pas l'annonce, ou manque à `companies` (prod, AJ1 : 7966 procédures, toutes dates, citent 4412 SIREN absents). Réparation existante R1 (identique chez A et B).
   `grep -E "^AJ1" database/audit/complement-annonces-prod.txt` → `AJ1 entreprise_absente 7966 4412 · AJ1 entreprise_presente_cible 359 331 · AJ1 entreprise_presente_non_cible 605 367 · AJ1 siren_illisible 58 0`
5. **Doublons** : 59 lignes de procédure en double sur 24 mois (PA1 : 18 en 2025-11, 21 en 2025-12, aucun depuis 2026-01), toutes du 2025-12-07 de 10:34:50 à 10:40:54 UTC (PM2), quand les passages 20 et 21, lancés à 10:00:00 et 10:06:16 UTC et restés sans fin, tournaient ensemble (liste de (d)), ce qui expliquerait les doublons (supposé, fusion : deux `updateOrCreate` du même SIREN qui se croisent, fiche D1c, chantier B1) ; gonflent `base`, sans effet sur l'écart. Chantier B1 de `bodacc_announcements` (index unique, #199), sans réparation nouvelle (identique chez A et B).
   `grep -E "^PM2" database/audit/complement-annonces-prod.txt` → `PM2 294 588 294 293 2025-12-07 10:34:50 2025-12-07 10:40:54`
6. **Plafond de 50 annonces (R13), cache de 24 h, autre** : 13 procédures qualifiées absentes sur 22 mois alors que leur entreprise a été synchronisée après la parution (copie de prod) ; négligeable. R13 en explique une partie (504937905 : 109 annonces au BODACC, revérifié ; l'annonce manque aux 50 rendues d'après A, non relancé) ; pas les 4 du 2026-04-07, dont les entreprises, synchronisées le 2026-04-08 entre 09:46:40 et 09:59:16 UTC, n'ont que 6 à 21 annonces au BODACC : leur cause reste supposée (réponse de la veille gardée 24 h par Saloon, A ; R78 en raccourcirait la durée) (officiel, dev).
   `for s in 899380828 414527176 909523334 794546895 504937905 800681892; do printf '%s ' "$s"; curl -s -G "$API1" --data-urlencode 'dataset=annonces-commerciales' --data-urlencode "q=registre:$s" --data-urlencode 'rows=0' -o S/api/siren.json; grep -o '"nhits": [0-9]*' S/api/siren.json; done` (vers 12:20 et 12:24 UTC) ; `DEV "SELECT c.siren, c.source, c.created_at, c.last_synced_at, c.is_target, COUNT(a.id), SUM(a.date = \"2026-04-07\") FROM companies c LEFT JOIN bodacc_announcements a ON a.company_id = c.id WHERE c.siren IN (\"899380828\", \"414527176\", \"909523334\", \"794546895\") GROUP BY c.id ORDER BY c.siren"`
   ```
   899380828 "nhits": 6 · 414527176 "nhits": 21 · 909523334 "nhits": 9 · 794546895 "nhits": 13 · 504937905 "nhits": 109 · 800681892 "nhits": 59
   414527176 bodacc 2026-03-31 09:55:58 2026-04-08 09:56:22 1 2 0
   794546895 bodacc 2026-03-31 09:53:28 2026-04-08 09:57:56 1 4 0
   899380828 bodacc 2026-03-31 09:53:15 2026-04-08 09:59:16 1 2 0
   909523334 bodacc 2026-03-08 11:15:01 2026-04-08 09:46:40 1 7 0
   ```
   Écart A/B tranché (compte) : A écrivait « 8 sur toute la fenêtre », B 13 sur 22 mois ; F1 (colonne `R13 ou autre` de (b), somme de 2024-10 à 2026-07) ; 13, comme B ; la sortie X2 de A donnait elle-même 13 sur ces 22 mois (15 avec août et septembre, mois de dev). Écart A/B tranché (cache) : A supposait le cache de 24 h pour les 4 annonces du 2026-04-07, B ne lui voyait pas d'effet mesurable ; commandes ci-dessus ; R13 est exclu pour ces 4, le cache reste supposé, et l'effet d'ensemble est négligeable : les deux compatibles.
7. **État ancien d'entreprises connues** : des procédures nouvelles d'entreprises déjà présentes, synchronisées pour la dernière fois avant la parution, manquent, et l'entreprise garde son état et sa date de procédure d'avant (conversion en liquidation, clôture, plan) : 667, 1101, 1353 et 1467 procédures qualifiées d'avril à juillet 2026, surtout des liquidations (1433 en juillet) (copie de prod). Causes : R2 (le scan ne les repère plus) et la requalification au seul retour du SIREN dans le scan (fiche `companies` (3)). Réparations existantes R2 et R20 ; les lignes vendeur jamais lues, R27 (date d'insertion écrite comme synchronisation).
   `awk -f S/scripts/f1_categories.awk S/f1.out` (colonne `synchro_avant_parution`, L + R + S par mois)
   Écart A/B tranché : A donnait « 666 à 1710 annonces par mois depuis 2026-04 », avec août et septembre de dev (724, 1710) ; B 667, 1101, 1352 et 1456 d'avril à juillet ; F1 : 667, 1101, 1353, 1467 ; les mois d'août et septembre de A sont ceux d'une dev dont les tâches ne tournaient plus (Q7 (c)) : bornes de B, valeurs de F1 (la règle vendeur de A en déplace quelques-unes).
8. **Fausses cibles en liquidation clôturée** : 10029 des 45313 cibles de dev (22.1 %) ont pour dernière procédure en base un jugement de clôture (9753 pour insuffisance d'actif, 106 pour extinction du passif) et restent des reprises en liquidation, `clôture pour insuffisance d'actif` étant un mot-clé de liquidation (`CompanyQualifier.php:14-18`) ; en septembre 2026, 3937 des 12873 procédures qualifiées sont de telles clôtures (officiel, Q7 (b)). Que la dernière annonce gardée soit la dernière publiée est supposé (R9, R13). Réparation nouvelle N3, (g) ; prod non mesurée (mesure de prod 6). Fait de A, revérifié (dev, 12:20:07 UTC). (Corrigé par la relecture, E2 : la requête cherche « clôture » dans tout le texte, et 9753 + 106 ne somment pas à 10029 ; par la nature du jugement (PA9b, Q10), 9432 cibles (20.8 %) ont un jugement de clôture pour dernière procédure en base (9338 pour insuffisance d'actif, 91 pour extinction du passif, 3 autres), et 2740 autres une clôture publiée de 2024-10 à 2026-09 absente de la base (Q10c) : 12172 cibles (26.9 %), dev, 2026-10-31 à 13:35 UTC.)
   `DEV "SELECT COUNT(*), SUM(d.content LIKE \"%cl_ture pour insuffisance d%\"), SUM(d.content LIKE \"%cl_ture pour extinction du passif%\"), SUM(d.content LIKE \"%cl_ture%\") FROM (SELECT c.id, (SELECT a.content FROM bodacc_announcements a WHERE a.company_id = c.id AND a.is_collective_procedure = 1 ORDER BY a.date DESC, a.id DESC LIMIT 1) AS content FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.siren <> \"\") d"`
   ```
   45313 9753 106 10029
   ```
9. **Cause inconnue** : 99 annonces d'entreprises resynchronisées par la dev après la coupure (état de prod inconnu, copie de prod) ; les arrêts et passages partiels du scan de décembre 2025 à mars 2026 (2b) ; les trois passages de juillet 2026 à 0 SIREN, `success`, finis en 5 à 8 s (copie de prod ; fiche `scan_histories` (2)) : un rejet de la première page des cinq mots-clés (R2) ou une erreur HTTP les expliquerait, supposé.
   `DEV "SELECT h.id, h.created_at, h.sirens_detected, h.companies_synced, h.errors, h.status, h.completed_at FROM scan_histories h WHERE h.created_at >= \"2026-04-09\" AND h.created_at < \"2026-08-17 15:00:00\" AND h.sirens_detected = 0 ORDER BY h.id"` (vers 12:27 UTC)
   ```
   178 2026-07-24 09:00:00 0 0 0 success 2026-07-24 09:00:08
   180 2026-07-26 09:00:00 0 0 0 success 2026-07-26 09:00:08
   183 2026-07-29 09:00:00 0 0 0 success 2026-07-29 09:00:05
   ```
   Question à l'utilisateur : les journaux du serveur de prod (`storage/logs`) des 2026-07-24, 2026-07-26 et 2026-07-29 sont-ils gardés ? Ils diraient pourquoi ces trois passages n'ont mis aucun SIREN en file (message « BODACC API error » ou « Erreur lors du scanAndQueue BODACC » de `BodaccScanner`).
   Sans réponse le 2026-10-31 : cause inconnue.

### (g) Réparations nouvelles proposées (sans numéro)

Fusion des propositions des deux relevés, sans doublon : A proposait le rattrapage et la reprise du scan en une seule réparation, plus les clôtures ; B, le rattrapage (causes 2 et 3 de B). La fusion sépare le rattrapage, reprise de données ponctuelle, de la reprise du scan, correctif de code.

- **N1 — Rattraper les procédures collectives que le scan n'a jamais lues**, gravité **faux** : relire au BODACC et synchroniser, par lots et au débit des tâches de nuit (`grep -n 'delay=' bootstrap/app.php`, l'INSEE limitant le débit par adresse IP, `CLAUDE.md`), les SIREN des procédures publiées avant le 2025-11-04 (profondeur à fixer avec l'utilisateur), pendant les trous du scan (2025-11-04 au 2025-11-28, 2025-12-18 au 2026-02-24, 2026-03-09 au 2026-03-11) et pendant la troncature (depuis le 2026-04-09). Couvre les causes 2a, 2b et les jours déjà perdus de 2c ; ordre de grandeur : 217134 SIREN à procédure qualifiée sur 24 mois, 132128 sur les 12 derniers, pour 49314 cibles (officiel, prod). Préalables : R1 (sans quoi le rattrapage remplit l'entreprise au SIREN vide), R2 ; R9 si l'on veut garder les actes rejetés. (Corrigé par la relecture, E14 : préalables complets dans Q10, R89 : aussi R21, R19 puis R91, R27 et un test de la réponse BODACC.)
- **N2 — Faire reprendre le scan depuis son dernier passage réussi**, gravité **faux** : remplacer la fenêtre fixe de 7 jours, pour qu'un passage manqué, arrêté ou vide ne perde plus de jours. Couvre la cause 2b à l'avenir ; le signalement d'un passage arrêté ou vide relève de R15 et R17 (A). (Corrigé par la revue du diff : gravité « interne », retenue par Q10, R90, sa valeur restant latente.)
- **N3 — Ne plus tenir pour cible une entreprise dont la dernière procédure est une clôture** (insuffisance d'actif, extinction du passif), gravité **faux** : 10029 des 45313 cibles de dev (22.1 %), prod à mesurer (mesure de prod 6). Couvre la cause 8. Préalables supposés : R9 et R13 (la dernière annonce gardée doit être la dernière publiée), R20 (requalification des cibles existantes) (A). (Corrigé par la relecture, E2 et E14 : 12172 cibles de dev (26.9 %) ; R9 n'est pas un préalable, `qualifyFromBodacc()` lisant toutes les annonces rendues ; préalables R19, R13, R2, R1, détail dans Q10, R91.)

Rattachements à une réparation déjà listée, sans numéro nouveau : R1 (cause 4) ; R2 (causes 2c, 7) ; R9 (cause 3, à étendre) ; R13 (cause 6) ; R15 et R17 (invisibilité des arrêts, 2b ; passages à 0 SIREN, 9) ; R19 (cibles des procédures hors famille, 3) ; R20 (cause 7) ; R27 (lignes vendeur, 7) ; R78 (cache de 24 h, 6, supposé) ; chantier B1, #199 (doublons, 5) ; #204 (graphe Analytics, Q9). Aucune réparation pour la cause 1.

## Q9 — Conséquences

- **Tableau de bord** : la tuile « Cibles de reprise — Entreprises en procédure collective » affiche le nombre de cibles (49314 en prod le 2026-10-31 à 10:55 UTC, PA3, la tuile le lisant en cache de 5400 s, supposé égal), sans dire qu'il ne couvre qu'une partie des entreprises en procédure : en 2026-09, 29.6 % des SIREN à procédure qualifiée du mois sont en base (Q7 (d)) (code, prod ; identique chez A et B).
- **Carte d'accueil, couche Reprises, tableau et export** : les mêmes manques ; depuis le 2026-04-09, surtout des redressements, les liquidations récentes n'étant lues qu'à 2.1-6.8 % de mai à juillet 2026 (Q8 (e)) ; les compteurs à 7, 30, 90 et 365 jours sous-comptent d'autant ; aucune date de fraîcheur affichée ne le laisse voir (Q4), et elle dirait « à jour », la dernière parution en base étant du jour (Q7 (f)) (code, copie de prod ; identique chez A et B).
- **Opportunités et export CSV** : mêmes absences (une procédure absente ne crée ni cible, ni score, ni valorisation) ; une entreprise connue que le scan n'a pas revue garde l'état et la date de procédure d'avant (667 à 1467 procédures par mois d'avril à juillet 2026, Q8 (f) 7), et son score, calculé une fois (#196), aussi (effet exact sur le score non mesuré, supposé) (code, copie de prod).
- **Fiche entreprise** : la dernière procédure de ces entreprises manque à la liste et l'état affiché est l'ancien ; les procédures rejetées (dépôts de l'état des créances, interdictions de gérer, faillites personnelles, plans de cession) n'y figurent jamais depuis le passage du 2026-03-19, premier à synchroniser sous `991fffb` (Q6) ; la fiche d'un SIREN absent, visitée, se synchronise et devient juste, sauf erreur de l'INSEE (entreprise au SIREN vide) (code). Écart A/B tranché : B datait cette absence « depuis le 2026-03-17 », A « depuis le 2026-03-19 » ; Q6 (`991fffb` sur `main` le 2026-03-18 15:38 +0100 ; aucune synchronisation réussie du 2026-03-08 18:29 +0100 au passage du 2026-03-19) et PM3 (dernière `other` créée le 2026-03-08 11:21:10 UTC) ; A avait raison pour les données, B donnait la date du commit.
  `grep -E "^PM3\sother" database/audit/complement-annonces-prod.txt` → `PM3 other 0 221179 4 9509 … 2025-11-30 20:46:02 2026-03-08 11:21:10`
- **Analytics** : `total_companies` sous-compte de même ; le graphe « Évolution des Annonces BODACC — Procédures collectives détectées par mois » compte toutes les lignes par mois de parution et suit l'histoire du scan, pas l'économie : 22709 lignes en 2025-12 et 15796 en 2026-03, contre 1924 en 2026-01, 2835 à 4823 d'avril à octobre 2025 et 3130 à 7737 d'avril à septembre 2026, quand l'officiel varie de 8788 à 20854 (PA1 `lignes`, prod ; #204) (identique chez A et B, chacun sur une plage).
- **Module Cessions** : la carte « Procédures collectives » de la Synthèse, badgée « Mesuré directement », présente le nombre de cibles comme les procédures « du scan BODACC » (Q4) ; les croisements cessions × cibles et « nouvelles opportunités 7 j » portent sur la population incomplète (code ; fait de B, revérifié).
- **Page Admin** : chaque passage du scan s'affiche `success` à 0 erreur (corrigé par la relecture, E7 : 63 des 64 passages tronqués du 2026-08-18 au 2026-10-20) alors qu'il perd trois ou quatre mots-clés sur cinq (Q3, Q7 (c)), et les arrêts de décembre 2025 à mars 2026 n'y laissent aucune trace d'échec (R2, R15, R17) (code, prod).
- **Fausses cibles** : 22.1 % des cibles de dev sont des liquidations clôturées présentées comme des reprises (Q8 (f) 8) ; prod non mesurée. (Corrigé par la relecture, E2 : 26.9 %, 12172 des 45313, dev, 2026-10-31 à 13:35 UTC.) (Corrigé par la prod : 10264 des 49314 cibles de prod (20.8 %) ont une clôture pour dernière procédure en base, PA9b, § Mesures de production du 2026-10-31 ; les clôtures absentes de la base ne sont pas mesurées en prod.)
- **Entreprise au SIREN vide** : « N/A » figurait le 2026-10-24 parmi les reprises en `judicial_recovery`, au score 70 (prod, CO2) ; elle n'est plus cible en dev le 2026-10-31 (§ Contradictions) : son état change à chaque synchronisation en échec.
  `grep -E "^CO2" database/audit/complement-entreprises-prod.txt` → `CO2 7 1 judicial_recovery bodacc 2026-10-24 09:11:39 70 good 2026-08-20 13:16:19 11943 48135 0 0`

## Contradictions avec les fiches et preuves des tables

Faits des fiches D1c à D1f (`audit-base.md`, `database/audit/preuves/*.md`, `database/audit/reparations.md`) que les relevés ou les commandes de la fusion contredisent, puis suppositions qu'ils lèvent ou précisent. Aucun de ces fichiers n'est corrigé ici.

- **Preuve de l'`upsert` à liste vide périmée** : la fiche `bodacc_announcements` (2) et ses preuves (`bodacc_announcements.md`, l. 313-315) prouvent le changement en `INSERT` par `sed -n '3975,3976p' vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` ; la fiche `bodacc_sync_queue` (1) écrit « Laravel (12.39 ici) » et cite `sed -n 3971,3976p` (preuves `bodacc_sync_queue.md`, l. 67-78). La dev tourne en Laravel 12.70.1 depuis `7b937de` (2026-10-22) et ces lignes sont devenues un commentaire ; le comportement est le même, l. 4296-4297 (code, dev ; fait de B, revérifié).
  `sed -n 3975,3976p vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` ; `grep -n -A1 'update === \[\]' vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` ; `docker compose exec -T app php artisan --version` ; `git log -3 --format='%h %ad %s' --date=iso -- composer.lock` ; `grep -rn -F -e "3975" -e "12.39" audit-base.md database/audit/preuves/ database/audit/reparations.md`
  ```
       * Retrieve the average of the values of a given column.
       *
  4296:        } elseif ($update === []) {
  4297-            return (int) $this->insert($values);
  Laravel Framework 12.70.1
  97ffaa0 2026-10-22 23:10:08 +0200 fix faille php
  7b937de 2026-10-22 23:03:36 +0200 fix(deps): corriger les failles de Laravel et de ses dépendances
  audit-base.md:52 … `sed -n '3975,3976p' vendor/…/Builder.php` … · audit-base.md:76 … Laravel (12.39 ici) … `sed -n 3971,3976p …`
  database/audit/preuves/bodacc_announcements.md:313, :315 · database/audit/preuves/bodacc_sync_queue.md:67, :77, :78
  ```
  Question à l'utilisateur : la prod tourne-t-elle en Laravel 12.70.1 depuis le déploiement des commits du 2026-10-22 (`7b937de`, `97ffaa0`) ? Sans effet sur la mesure : `upsert(…, [])` devient un `INSERT` dans les deux versions.
  Sans réponse le 2026-10-31 : non tranché, sans effet sur la mesure.
- **« Que ces lignes antérieures au 2026-08-17 viennent de la prod est supposé ; que la prod soit tronquée de même est supposé »** (preuves `bodacc_announcements.md`, l. 330) : levé. L'empreinte M9 de prod se retrouve en dev, PA4 de dev égale PA4 de prod de 2025-12 à 2026-07, et la prod est tronquée de même jusqu'en 2026-09 (PA4 de prod : un ou deux mots-clés par passage ; M8 ; V1) (Q7 (c)).
  `grep -E "^V1" database/audit/verification-urgents-prod.txt` → `V1 267 104 1 · V1 266 217 2 · V1 265 1490 2 · … · V1 258 899 2`
- **« La dev est une copie de la prod … (supposé : aucune trace de restauration) »** (preuves `bodacc_announcements.md`, l. 471) : précisé. Pour `scan_histories` et `bodacc_sync_queue`, les lignes antérieures au 2026-08-17 15:00 UTC sont identiques (M9) ; la copie a été prise le 2026-08-17 après 14:08:05 UTC (dernier import SIRENE, présent dans les deux bases, preuves `bodacc_announcements.md`, Q7) et avant le 2026-08-18 09:00 UTC, aucune annonce ni entreprise n'étant créée en dev entre les deux (Q7 (c)) ; l'acte de restauration lui-même reste sans trace.
- **« Le nombre d'annonces non stockées depuis n'est pas mesurable en base (supposé : elles n'y sont pas) »** (preuves `bodacc_announcements.md`, l. 543) : mesuré contre l'officiel, et la supposition confirmée : 1901 à 3343 procédures rejetées avec SIREN par mois (Q7 (b)) ; aucune `other` gardée pour les annonces parues depuis 2026-04 (F1, Q8 (b) ; PA1 de prod) ; R9 seule fait manquer 18.1 % des annonces à SIREN quand le scan lit tout (Q8 (d), période H).
- **Arrêt des `other` « depuis le 2026-03-17 (commit `991fffb`) »** (fiche `bodacc_announcements`, Rôle et (3)) : précisé. C'est la date du commit ; il arrive sur `main` le 2026-03-18 à 15:38 +0100, et aucune synchronisation ne réussit du 2026-03-08 18:29 +0100 au passage du 2026-03-19 (`d3c0788`) ; dans les données, la dernière `other` est créée le 2026-03-08 à 11:21:10 UTC (PM3) et le changement vaut depuis le passage du 2026-03-19 (Q6, Q9 ; fait de A).
- **Passages du 13 au 18 mars 2026 « supposés venir de l'erreur de type de `d3c0788` »** (fiche `scan_histories` (3)) : renforcé, toujours déduit du code (aucun journal lu) : `d3c0788` arrive sur `main` le 2026-03-08 à 18:29 +0100, juste après le dernier passage réussi (fini à 11:21:15 UTC) ; `eccf77e` le 2026-03-18 à 15:38 +0100, avant le premier passage qui synchronise de nouveau (2026-03-19) ; aucune `other` n'est écrite entre les deux, alors que l'ancien code en gardait à chaque synchronisation : aucune synchronisation, même à la demande, n'a réussi (Q6, Q8 (d)).
- **Part des procédures que le scan ne fait pas entrer « non mesurée, que #292 mesure »** (fiche `bodacc_announcements` (2)) : mesurée : depuis le 2026-04-09, 16.8 % des procédures à SIREN entrent (copie de prod, jusqu'au 2026-07-31) ; les « autres chemins » qui créent des entreprises n'en font entrer presque aucune (Q8 (d)).
- **Plafond de 50, « non mesuré en prod, effet supposé »** (fiche `bodacc_announcements` (9)) : mesuré sur la copie : 13 procédures qualifiées absentes sur 22 mois malgré une synchronisation postérieure, dont une partie seulement par le plafond : effet réel mais négligeable pour la population A (Q8 (f) 6).
- **« Le scan quotidien ne synchronise donc qu'environ un SIREN sur dix »** (fiche `bodacc_sync_queue` (1)) : juste par passage (549 contre 5856) ; sur un mois, la file garde 21.3 à 28.6 % des SIREN à procédure qualifiée de mai à juillet 2026, et 16.8 % des procédures à SIREN entrent (copie de prod, Q8 (d), (e)) ; précision, pas contradiction (B).
- **Entreprise au SIREN vide « compte comme cible `judicial_recovery`, au score 70 » (prod, 2026-10-24)** (fiche `companies` (1)) : non contredit pour sa date, mais instable : en dev le 2026-10-31, elle n'est plus cible (`unknown`, dernière synchronisation à 10:03:16 UTC) ; chaque synchronisation en échec de l'INSEE lui recopie l'état du SIREN demandé (Q3) (dev ; fait de B, revérifié).
  `DEV "SELECT id, siren = \"\" AS siren_vide, name, is_target, health_status, created_at, last_synced_at FROM companies WHERE siren = \"\" OR siren IS NULL"` (12:20:01 UTC) → `7 1 N/A 0 unknown 2025-12-04 21:18:48 2026-10-31 10:03:16`

## Mesures de production manquantes

Mesures proposées par les relevés (A : PA5 à PA10 et PX ; B : PB1 à PB6), dédupliquées et rangées par ordre de nécessité pour la section `## Population A`. Toutes sont en lecture seule et ne sortent que des comptes, des dates et des identifiants ; leur SQL est celui que chaque relevé a testé sur dev le 2026-10-31 (heure de B : de 11:35 à 11:52 UTC ; de A : indiquée) ; rien n'a été lancé en prod. Avant tout lancement : versement dans un fichier `database/audit/complement-population-a-<objet>.sql`, test sur dev par la commande de son en-tête, accord de l'utilisateur, hors de 11:00-11:45 Paris (`bodacc:scan`) et du 1er du mois à 03:30 Paris (`companies:purge`) (étapes 6 et 7 du ticket).

1. **Rapprochement par annonce en prod, 2026-08 à 2026-10** (A : PX ; B : PB5) — **nécessaire** ; faite le 2026-10-31 pour 2026-08 et 2026-09, par la variante F1 (§ Mesures de production du 2026-10-31) ; octobre, mois hors de la fenêtre, n'est pas rapproché : tranche, pour août et septembre 2026, que la copie de prod ne couvre pas, la part de chaque cause des absences (jamais lue, R9 seule, R13, entreprise au SIREN vide), donc l'explication chiffrée des deux derniers mois du tableau (Q8 (c), aujourd'hui supposée) ; donne le volume de prod d'octobre jour par jour (fraîcheur) et la couverture par catégorie en prod ; confirme que la copie vaut pour les mois antérieurs. Trois variantes testées sur dev, qui diffèrent par les définitions tranchées en Q8 (b) : celle de la fusion (F1, Q8 (a), testée sur les 24 mois de 12:13:57 à 12:14:24 UTC) reprend la règle vendeur de A et le seuil de 06:00 UTC de B ; pour la prod, sans la coupure `created_at < '2026-08-17 15:00:00'`. Générée par un script (exports de l'API lus depuis la machine de l'utilisateur, environ 1 Mo de SQL par mois), lancée par `ssh <serveur> "docker exec -i laravel-inertia-db-prod sh -c 'mysql …'" < <fichier>` ; seuls des agrégats sortent.
   - A (PX), SQL de X2/X3 précédé de `SET SESSION TRANSACTION READ ONLY;` et d'un `SET @j = '<JSON>'` par mois (`[md5, siren, date, P|O]`), testé sur dev pour les 24 mois de 11:24:54 à 11:26:50 UTC :
     ```sql
     SELECT 'X2' AS mesure, DATE_FORMAT(t.d, '%Y-%m') AS mois, t.k AS cat, COUNT(*) AS officiel, SUM(t.present) AS en_base,
      SUM(t.present AND NOT t.hors7) AS seulement_chez_7,
      SUM(NOT t.present AND t.s IS NULL) AS abs_sans_siren,
      SUM(NOT t.present AND t.s IS NOT NULL AND t.cid IS NULL) AS abs_entreprise_absente,
      SUM(NOT t.present AND t.cid IS NOT NULL AND NOT t.w1) AS abs_jamais_synchro,
      SUM(NOT t.present AND t.cid IS NOT NULL AND t.w1 AND NOT t.apres) AS abs_synchro_avant,
      SUM(NOT t.present AND t.cid IS NOT NULL AND t.w1 AND t.apres) AS abs_synchro_apres
     FROM (SELECT j.h, NULLIF(j.s, '') AS s, j.d, IF(j.k = 'O', 'O', 'P') AS k, c.id AS cid, c.is_target AS cible,
             (c.source IN ('bodacc', 'manual') OR c.last_synced_at > c.created_at + INTERVAL 1 MINUTE) AS w1,
             (c.last_synced_at >= j.d + INTERVAL 1 DAY) AS apres,
             EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.external_id = j.h COLLATE utf8mb4_unicode_ci) AS present,
             EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.external_id = j.h COLLATE utf8mb4_unicode_ci AND a.company_id <> 7) AS hors7
           FROM JSON_TABLE(@j, '$[*]' COLUMNS (h CHAR(32) PATH '$[0]', s VARCHAR(9) PATH '$[1]', d DATE PATH '$[2]', k CHAR(1) PATH '$[3]')) j
           LEFT JOIN companies c ON c.siren = NULLIF(j.s, '') COLLATE utf8mb4_unicode_ci AND c.deleted_at IS NULL) t
     GROUP BY mois, t.k ORDER BY mois, t.k;
     SELECT 'X3' AS mesure, DATE_FORMAT(MIN(t.d), '%Y-%m') AS mois, COUNT(DISTINCT t.s) AS sirens,
      COUNT(DISTINCT IF(t.cid IS NOT NULL, t.s, NULL)) AS sirens_en_base,
      COUNT(DISTINCT IF(t.cible = 1, t.s, NULL)) AS sirens_cibles,
      COUNT(DISTINCT IF(t.cid IS NOT NULL AND t.w1 AND t.apres, t.s, NULL)) AS sirens_synchro_apres
     FROM (<même sous-requête>) t;
     ```
   - B (PB5), testé sur dev pour septembre 2026 (`0_sans_siren 221 + 831 · 1_presente 687 + 26 · … · 3_absente qualifiée siren_absent 9123, synchro avant parution 1690 + 237, après 1`, total 15430) :
     ```sql
     SET SESSION TRANSACTION READ ONLY; SELECT MIN(DATE_FORMAT(dp, "%Y-%m")) AS mois, COUNT(*) AS officiel, SUM(n = 0) AS sans_siren, SUM(ok IS NOT NULL) AS presentes, SUM(ok IS NULL AND v IS NOT NULL) AS siren_vide_seul, SUM(a AND qual = 1 AND e = 1) AS q_siren_absent, SUM(a AND qual = 1 AND e = 2) AS q_non_resynchro, SUM(a AND qual = 1 AND e = 3) AS q_vendeur, SUM(a AND qual = 1 AND e = 4) AS q_resynchro_apres, SUM(a AND qual = 0 AND e = 1) AS r_siren_absent, SUM(a AND qual = 0 AND e = 2) AS r_non_resynchro, SUM(a AND qual = 0 AND e = 3) AS r_vendeur, SUM(a AND qual = 0 AND e = 4) AS r_resynchro_apres FROM (SELECT u.*, (u.n > 0 AND u.ok IS NULL AND u.v IS NULL) AS a, CASE WHEN cid IS NULL THEN 1 WHEN src IN ("bodacc_sync", "bodacc_sync_cession") THEN 3 WHEN ls IS NULL OR ls < TIMESTAMP(dp, "06:00:00") THEN 2 ELSE 4 END AS e FROM (SELECT x.*, (SELECT MIN(b.created_at) FROM bodacc_announcements b JOIN companies cb ON cb.id = b.company_id WHERE b.external_id = x.ext COLLATE utf8mb4_unicode_ci AND cb.siren <> "") AS ok, (SELECT MIN(b.created_at) FROM bodacc_announcements b WHERE b.external_id = x.ext COLLATE utf8mb4_unicode_ci) AS v, COALESCE(c.id, c2.id) AS cid, COALESCE(c.source, c2.source) AS src, COALESCE(c.last_synced_at, c2.last_synced_at) AS ls FROM JSON_TABLE('<JSON généré>', '$[*]' COLUMNS (ext CHAR(32) PATH '$[0]', dp DATE PATH '$[1]', s1 VARCHAR(9) PATH '$[2]', s2 VARCHAR(9) PATH '$[3]', qual INT PATH '$[4]', n INT PATH '$[5]')) x LEFT JOIN companies c ON c.siren = x.s1 COLLATE utf8mb4_unicode_ci AND x.s1 <> "" AND c.deleted_at IS NULL LEFT JOIN companies c2 ON c2.siren = x.s2 COLLATE utf8mb4_unicode_ci AND x.s2 <> "" AND c2.deleted_at IS NULL AND c.id IS NULL) u) t GROUP BY DATE_FORMAT(dp, "%Y-%m");
     ```
   - Fusion (F1) : requête de Q8 (a), sans la coupure.
2. **Procédures en base par mois et catégorie** (A : PA7 ; B : PB6) — **utile** (inutile si la mesure 1 est lancée avec les catégories L, R, S, comme F1) : confirme en prod, pour août à octobre 2026, le biais des redressements contre les liquidations (Q8 (e)).
   - A (PA7), testé sur dev à 11:36:23 UTC (`2026-03 liquidation 10002 · judicial_recovery 2382 · safeguard 197 · other 670 · 2026-04 3392 · 2144 · 163 · 2026-05 208 · 1753 · 7` ; pleine fenêtre : 93 lignes) :
     ```sql
     SET SESSION TRANSACTION READ ONLY;
     SELECT 'PA7' AS mesure, DATE_FORMAT(a.date, '%Y-%m') AS mois, a.category, COUNT(DISTINCT a.external_id) AS distinctes_chez_une_vraie_entreprise
     FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id AND c.deleted_at IS NULL AND c.siren <> ''
     WHERE a.date >= '2024-10-01' AND a.date < '2026-11-01' AND a.content LIKE '% | Proc_dures collectives | %'
     GROUP BY mois, a.category ORDER BY mois, a.category;
     ```
   - B (PB6), testé sur dev (`PB6 2026-05 267 1911 10 208 1753 · 2026-09 161 793 37 109 577`) :
     ```sql
     SET SESSION TRANSACTION READ ONLY; SELECT "PB6" AS mesure, DATE_FORMAT(a.date, "%Y-%m") AS mois, COUNT(DISTINCT IF(a.category = "liquidation", a.external_id, NULL)) AS liquidation, COUNT(DISTINCT IF(a.category = "judicial_recovery", a.external_id, NULL)) AS redressement, COUNT(DISTINCT IF(a.category = "safeguard", a.external_id, NULL)) AS sauvegarde, COUNT(DISTINCT IF(a.category = "liquidation" AND c.siren <> "", a.external_id, NULL)) AS liquidation_hors_siren_vide, COUNT(DISTINCT IF(a.category = "judicial_recovery" AND c.siren <> "", a.external_id, NULL)) AS redressement_hors_siren_vide FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id WHERE a.is_collective_procedure = 1 AND a.date >= "2026-04-01" AND a.date < "2026-11-01" AND SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, " | ", 2), " | ", -1) LIKE "Proc_dures collectives" GROUP BY mois ORDER BY mois;
     ```
3. **SIREN mis en file par mois et par mot-clé, 2026-04 à 2026-10** (B : PB1 ; A : PA10) — **utile** : mesure en prod l'ampleur de R2 après la copie (août à octobre 2026), passages d'octobre compris (dont celui du 2026-10-31, dont dépend la fraîcheur du volume), sans donnée officielle.
   - B (PB1), testé sur dev (`PB1 2026-08 23 9457 2823 … · 2026-09 2 1786 940 … · 2026-10 15 5776 2485 …`, dev après le 2026-08-17 ; colonnes par mot-clé, abrégées par B, écrites ici comme la fusion les a relancées de 2026-04 à 2026-07, Q8 (e)) :
     ```sql
     SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SELECT "PB1" AS mesure, DATE_FORMAT(h.created_at, "%Y-%m") AS mois, COUNT(DISTINCT h.id) AS passages, COUNT(q.id) AS lignes_file, COUNT(DISTINCT q.siren) AS sirens_distincts, SUM(q.status = "failed") AS echecs, SUM(q.keyword = "liquidation") AS liq, SUM(q.keyword = "redressement") AS red, SUM(q.keyword = "sauvegarde") AS sauv, SUM(q.keyword = "procédure collective") AS pc, SUM(q.keyword = "jugement") AS jug FROM scan_histories h JOIN bodacc_sync_queue q ON q.scan_history_id = h.id WHERE h.created_at >= "2026-04-01" AND h.created_at < "2026-11-01" GROUP BY mois;
     ```
   - A (PA10), testé sur dev à 11:40:18 UTC (`2026-04 22 10930 2075 10930 0 2012 · 2026-05 30 12953 2550 12912 41 2348 · …`) :
     ```sql
     SET SESSION TRANSACTION READ ONLY;
     SELECT 'PA10' AS mesure, DATE_FORMAT(h.created_at, '%Y-%m') AS mois, COUNT(DISTINCT h.id) AS passages, COUNT(q.id) AS lignes_file,
            COUNT(DISTINCT q.siren) AS sirens_distincts, SUM(q.status = 'processed') AS traitees, SUM(q.status = 'failed') AS en_echec,
            COUNT(DISTINCT IF(c.is_target = 1, q.siren, NULL)) AS sirens_aujourd_hui_cibles
     FROM scan_histories h JOIN bodacc_sync_queue q ON q.scan_history_id = h.id
     LEFT JOIN companies c ON c.siren = q.siren AND c.deleted_at IS NULL
     GROUP BY mois ORDER BY mois;
     ```
4. **Procédures de la famille par jour de parution** (A : PA5 ; B : PB4) — **utile** : trous internes au jour près en prod (les mois n'ont pas de trou, Q7 (e)), jours creux de décembre 2025 à mars 2026 vus en prod, volume et délai d'entrée des derniers jours d'octobre (fraîcheur).
   - A (PA5), testé sur dev à 11:36:23 UTC sur le 2026-03-08 au 2026-03-13 (`2026-03-08 664 664 · 2026-03-10 34 34 · 2026-03-11 25 20 · 2026-03-12 577 576 · 2026-03-13 1269 1269`) et à 11:43:04 UTC sur toute la fenêtre (`514 70897 2024-10-02 2026-10-31`, en agrégat) :
     ```sql
     SET SESSION TRANSACTION READ ONLY;
     SET time_zone = '+00:00';
     SELECT 'PA5' AS mesure, a.date AS jour, COUNT(DISTINCT a.external_id) AS famille_pc_distinctes,
            COUNT(DISTINCT IF(c.siren <> '', a.external_id, NULL)) AS distinctes_chez_une_vraie_entreprise
     FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id
     WHERE a.date >= '2024-10-01' AND a.date < '2026-11-01' AND a.content LIKE '% | Proc_dures collectives | %'
     GROUP BY a.date ORDER BY a.date;
     ```
   - B (PB4), testé sur dev (`PB4 2026-10-30 30 20 30 0 0 · 2026-10-31 25 15 25 0 0`, officiel 1548 et 1351) :
     ```sql
     SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SELECT "PB4" AS mesure, t.date, COUNT(*) AS annonces_distinctes, SUM(t.siren_vide_seul) AS seulement_siren_vide, SUM(DATEDIFF(t.entree, t.date) <= 1) AS entrees_j1, SUM(DATEDIFF(t.entree, t.date) BETWEEN 2 AND 7) AS entrees_j2_j7, SUM(DATEDIFF(t.entree, t.date) > 7) AS entrees_apres_j7 FROM (SELECT a.external_id, MIN(a.date) AS date, MIN(a.created_at) AS entree, MIN(c.siren = "" OR c.siren IS NULL) AS siren_vide_seul FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id WHERE a.is_collective_procedure = 1 AND a.date >= "2026-10-01" AND SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, " | ", 2), " | ", -1) LIKE "Proc_dures collectives" GROUP BY a.external_id) t GROUP BY t.date ORDER BY t.date;
     ```
5. **Cibles par mois de procédure ou de création, et par état** (B : PB2 et PB2b ; A : PA6) — **utile** pour Q9 : population telle que l'app l'affiche (compteurs à 7, 30, 90 et 365 jours, Synthèse par année), biais d'état des nouvelles cibles d'août à octobre 2026, que la dev ne reflète plus.
   - B (PB2, PB2b), testé sur dev (`PB2 2026-03 9574 7552 1871 151 … · 2026-05 1940 236 1704 0 … · 2026-07 3138 908 2127 103 …` ; `PB2b 4295 0 45313`) :
     ```sql
     SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SELECT "PB2" AS mesure, DATE_FORMAT(procedure_date, "%Y-%m") AS mois_procedure, COUNT(*) AS cibles, SUM(health_status = "liquidation") AS liquidation, SUM(health_status = "judicial_recovery") AS redressement, SUM(health_status = "collective_procedure") AS sauvegarde, SUM(source = "bodacc") AS source_bodacc, SUM(last_synced_at < TIMESTAMP(procedure_date, "06:00:00")) AS synchro_avant_procedure, MIN(created_at) AS premiere_creation, MAX(last_synced_at) AS derniere_synchro FROM companies WHERE deleted_at IS NULL AND is_target = 1 AND siren <> "" AND procedure_date >= "2024-10-01" GROUP BY mois_procedure ORDER BY mois_procedure; SELECT "PB2b" AS mesure, SUM(procedure_date < "2024-10-01") AS cibles_procedure_avant_fenetre, SUM(procedure_date IS NULL) AS cibles_sans_date, COUNT(*) AS cibles FROM companies WHERE deleted_at IS NULL AND is_target = 1 AND siren <> "";
     ```
   - A (PA6), testé sur dev à 11:36:23 UTC (`2026-03 collective_procedure 321 · judicial_recovery 3140 · liquidation 15152 · 2026-04 167 · 1737 · 3893 · 2026-05 28 · 2140 · 289` ; pleine table : 27 lignes, 45313 cibles) :
     ```sql
     SET SESSION TRANSACTION READ ONLY;
     SELECT 'PA6' AS mesure, DATE_FORMAT(created_at, '%Y-%m') AS mois_creation, health_status, COUNT(*) AS cibles
     FROM companies WHERE is_target = 1 AND deleted_at IS NULL AND siren <> ''
     GROUP BY mois_creation, health_status ORDER BY mois_creation, health_status;
     ```
6. **Cibles dont la dernière procédure est une clôture** (A : PA9) — **utile** pour la réparation nouvelle N3 (sa taille en prod), pas pour la section. Testé sur dev vers 11:37 UTC (`45313 9753 106 10029`, comme la fusion à 12:20:07 UTC) ; remplacée par PA9b (Q10), qui lit la nature du jugement (corrigé par la relecture, E2) :
   ```sql
   SET SESSION TRANSACTION READ ONLY;
   SELECT 'PA9' AS mesure, COUNT(*) AS cibles,
          SUM(d.content LIKE '%cl_ture pour insuffisance d%') AS derniere_cloture_insuffisance_actif,
          SUM(d.content LIKE '%cl_ture pour extinction du passif%') AS derniere_cloture_extinction_passif,
          SUM(d.content LIKE '%cl_ture%') AS derniere_cloture_toute
   FROM (SELECT c.id, (SELECT a.content FROM bodacc_announcements a WHERE a.company_id = c.id AND a.is_collective_procedure = 1
                        ORDER BY a.date DESC, a.id DESC LIMIT 1) AS content
         FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.siren <> '') d;
   ```
7. **Non-cibles qui ont des procédures, cibles sans procédure** (B : PB3 ; A : PA8) — **utile seulement** : mesure le risque latent d'une réponse BODACC en erreur qui rendrait une cible `healthy` (Q3) ; 0 cas en dev.
   - B (PB3, PB3b), testé sur dev (`PB3` aucune ligne ; `PB3b 0`) :
     ```sql
     SET SESSION TRANSACTION READ ONLY; SELECT "PB3" AS mesure, c.health_status, c.source, COUNT(*) AS entreprises, MAX(c.last_synced_at) AS derniere_synchro FROM companies c WHERE c.deleted_at IS NULL AND c.siren <> "" AND c.is_target = 0 AND EXISTS (SELECT 1 FROM bodacc_announcements b WHERE b.company_id = c.id AND b.is_collective_procedure = 1) GROUP BY c.health_status, c.source; SELECT "PB3b" AS mesure, COUNT(*) AS cibles_sans_procedure_en_base FROM companies c WHERE c.deleted_at IS NULL AND c.siren <> "" AND c.is_target = 1 AND NOT EXISTS (SELECT 1 FROM bodacc_announcements b WHERE b.company_id = c.id AND b.is_collective_procedure = 1);
     ```
   - A (PA8), testé sur dev à 11:36:23 UTC (`bodacc healthy 0 1 0 · collective_procedure 1 1041 1041 · judicial_recovery 1 14464 14464 · liquidation 1 29489 29489 · unknown 0 13356 0 · bodacc_sync healthy 0 181925 0 · …` : aucune non-cible avec procédure) :
     ```sql
     SET SESSION TRANSACTION READ ONLY;
     SELECT 'PA8' AS mesure, c.source, c.health_status, c.is_target, COUNT(*) AS entreprises,
            SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.is_collective_procedure = 1)) AS avec_procedure_en_base
     FROM companies c WHERE c.deleted_at IS NULL AND c.siren <> ''
     GROUP BY c.source, c.health_status, c.is_target ORDER BY 2, 3, 4;
     ```

## Mesures de production du 2026-10-31

- **PR1, rapprochement par annonce d'août et septembre 2026** (mesure 1 ci-dessus) : `database/audit/complement-population-a-rapprochement.sql` (commit `1c36e92`), F1 sans la coupure de la copie ; ses données (24218 procédures officielles, `[md5, siren1, siren2, date, catégorie, nombre de SIREN]`) sont générées des exports de `S/api` (téléchargés de 12:11 à 12:13 UTC) par `python3 -I S/scripts/f1_prod.py S/api S/entete-rapprochement.sql database/audit/complement-population-a-rapprochement.sql` (fonctions de `S/scripts/f1lib.py`, Q8 (a)) → `2026-08 8788 · 2026-09 15430`, aux comptes de Q7 (a).
- Testée sur dev par la commande de son en-tête le 2026-10-31 à 13:02 UTC, en 1.3 s (dev ; les lignes de dev postérieures au 2026-08-17 ne sont plus celles de la prod, Q7 (c)) :
  ```
  PR1 2026-08 L 4782 244 295 0 277 3198 68 700 0 0 · O 2589 280 0 0 0 1785 38 443 43 0 · R 1266 85 775 0 119 255 8 23 1 0 · S 151 2 35 0 30 79 4 1 0 0
  PR1 2026-09 L 10508 645 109 0 52 7879 163 1660 0 0 · O 2557 221 0 0 0 1788 46 473 29 0 · R 2184 181 577 0 216 1120 47 42 1 0 · S 181 5 27 0 10 124 7 8 0 0
  ```
- Lancée en prod avec l'accord de l'utilisateur pour elle seule, par la commande de son en-tête, le 2026-10-31 vers 13:07 UTC (14:07 Paris) ; sortie `database/audit/complement-population-a-rapprochement-prod.txt` (prod). Règle 8 : hors des créneaux de l'en-tête ; aucune tâche de `bootstrap/app.php` ne synchronise d'entreprise ni n'écrit d'annonce à cette heure (`bodacc:scan` à 11:00 Paris ; `last_synced_at` n'est écrit que par `CompanyQualifier`, au fil d'une synchronisation, et par `bodacc:sync-vendeurs`, non planifié : `git grep -l -E "last_synced_at" -- app` → `SyncVendeursToCompaniesCommand.php`, `Company.php`, `CompanyQualifier.php` ; `git grep -n -E "bodacc:sync-vendeurs|SyncVendeursToCompanies" -- bootstrap routes` vide) ; seule une visite d'un SIREN absent, le widget de recherche ou l'enrichissement vendeur ont pu en écrire pendant la seconde de lecture (supposé sans effet).
  ```
  PR1 2026-08 L 4782 244 455 0 290 2923 233 637 0 0
  PR1 2026-08 O 2589 280 0 0 0 1663 119 433 94 0
  PR1 2026-08 R 1266 85 962 0 122 80 12 4 1 0
  PR1 2026-08 S 151 2 75 0 24 41 9 0 0 0
  PR1 2026-09 L 10508 645 1431 0 804 5901 465 1262 0 0
  PR1 2026-09 O 2557 221 0 0 0 1637 149 465 85 0
  PR1 2026-09 R 2184 181 1878 0 20 82 13 9 1 0
  PR1 2026-09 S 181 5 103 0 5 60 5 3 0 0
  ```
  (colonnes : mois, catégorie, officiel, sans SIREN, lues, gardées `other`, seulement chez l'entreprise au SIREN vide, absentes dont l'entreprise est absente de `companies`, ligne vendeur jamais lue, synchronisée avant la parution, après ; annonces sans SIREN trouvées en base)
- Décomposition, par mois : les catégories somment à l'officiel (contrôle 0) ; jamais lues = entreprise absente + vendeur jamais lu + synchronisée avant ; R9 seule = rejetées (`O`) d'entreprises synchronisées après ; R13 ou autre = qualifiées d'entreprises synchronisées après ; lues chez leur entreprise par catégorie, rapportées aux annonces à SIREN (prod).
  `awk -F'\t' '$1 == "PR1" { m = $2; o[m] += $4; ss[m] += $5; l[m] += $6; v[m] += $8; j[m] += $9 + $10 + $11; if ($3 == "O") r9[m] += $12; else q[m] += $12; if ($3 != "O") { ls[$2 " " $3] = $6; as[$2 " " $3] = $4 - $5 } } END { … }' database/audit/complement-population-a-rapprochement-prod.txt`
  ```
  2026-08 officiel 8788 sans_siren 611 (7.0 %) lues 1492 (17.0 %) seul_siren_vide 436 (5.0 %) jamais_lues 6154 (70.0 %) r9_seule 94 (1.1 %) qualif_synchro_apres 1 controle 0
  2026-09 officiel 15430 sans_siren 1052 (6.8 %) lues 3412 (22.1 %) seul_siren_vide 829 (5.4 %) jamais_lues 10051 (65.1 %) r9_seule 85 (0.6 %) qualif_synchro_apres 1 controle 0
  2026-08 L lues 455 sur 4538 a SIREN (10.0 %) · R 962 sur 1181 (81.5 %) · S 75 sur 149 (50.3 %)
  2026-09 L lues 1431 sur 9863 a SIREN (14.5 %) · R 1878 sur 2003 (93.8 %) · S 103 sur 176 (58.5 %)
  ```
- Ce que la prod établit : l'arithmétique de Q8 (c) est confirmée (lues 1492 et 3412, seulement chez l'entreprise au SIREN vide 436 et 829, ses valeurs) ; la supposition « surtout R2 » devient un fait : en août et septembre 2026, 70.0 % et 65.1 % de l'officiel n'entrent pas parce que l'entreprise n'est pas lue après la parution (5.0 % et 5.4 % de plus chez l'entreprise au SIREN vide, R1), contre 1.1 % et 0.6 % par R9 seule et une annonce par mois pour R13 ou autre ; le biais de la troncature continue (liquidations à SIREN lues à 10.0 % et 14.5 %, redressements à 81.5 % et 93.8 %) ; 2215 et 2251 rejetées jamais lues manqueraient encore après R2 et N1, sans R9 (prod).
- **PA9b, cibles dont la dernière procédure en base est une clôture** (demandée par la relecture neutre, § Q10, R91) : `database/audit/complement-population-a-cibles-closes.sql` (commit `addc1ce`). Testée sur dev par la commande de son en-tête le 2026-10-31 à 19:41:26 UTC → `PA9b 45313 9338 91 9432 597`, comme à 13:35:00 UTC.
- Lancée en prod avec l'accord de l'utilisateur pour elle seule (« oui fait ce qui et le mieux », option recommandée), par la commande de son en-tête, le 2026-10-31 à 19:44:22 UTC (20:44 Paris), hors des créneaux de l'en-tête ; sortie `database/audit/complement-population-a-cibles-closes-prod.txt` (prod). Règle 8 : aucune tâche de `bootstrap/app.php` ne requalifie de cible à cette heure ; seule une visite d'un SIREN absent, le widget de recherche ou l'enrichissement vendeur ont pu en écrire pendant la lecture (supposé sans effet).
  ```
  mesure  lu_utc               cibles  cloture_insuffisance_actif  cloture_extinction_passif  nature_cloture  cloture_hors_nature
  PA9b    2026-10-31 19:44:22  49314   10164                       96                         10264           663
  ```
- Ce que la prod établit : 10264 des 49314 cibles de prod (20.8 %) ont pour dernière procédure en base un jugement de clôture (10164 pour insuffisance d'actif, 96 pour extinction du passif, 4 autres), la même part qu'en dev (9432 des 45313, 20.8 %) ; 663 dernières procédures citent une clôture sans en être une (prod). La part des cibles dont la clôture publiée manque à la base (2740 en dev, Q10c) n'est pas mesurée en prod : Q10c est renvoyée à la synthèse D1h (#293) (fichier d'environ 7 Mo, utile au seul chiffrage de R89).

## Q10 — Ce que casseraient R89, R90 et R91

Relecteur neutre (étape 5 de `database/audit/METHODE.md`), sans part aux étapes 1 à 9 : section `## Population A` d'`audit-base.md` et ces preuves, au commit `8d5c5dd` (branche `292-mesurer-population-a`), depuis la racine du dépôt. Base de dev en lecture seule (`DEV`, en-tête de ces preuves), relue le 2026-10-31 de 13:24 à 13:48 UTC (14:24 à 14:48 Paris) ; aucun accès à la prod. `S` comme dans l'en-tête.

Quatre mesures de dev sont propres à cette relecture : Q10a et Q10c (une ligne par SIREN portant une procédure qualifiée de 2024-10 à 2026-09 : date de sa dernière procédure qualifiée, et 1 si la nature de ce jugement, `jugement.nature`, contient « clôture »), NAT et R20 (nature, et date de dernière synchronisation de l'entreprise, des procédures d'avril à juillet 2026 manquantes chez une entreprise connue, synchronisée avant la parution, comme la colonne `synchro_avant_parution` de Q8 (e)). Leurs données sont tirées des exports de `S/api` par `build()`, `qualify()` et `sirens()` de `S/scripts/f1lib.py` (rejeu du DTO et du qualificateur, comme F1), et passées à la base sur l'entrée standard, sans fichier écrit : `python3 -I - <<'EOF' … EOF | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`, le programme écrivant `SET SESSION TRANSACTION READ ONLY;`, `SET NAMES utf8mb4;`, `SET time_zone = '+00:00';`, `SET @j = '<JSON>';` puis la requête. Requête Q10c (Q10a en est une variante, mêmes données) :

```sql
SELECT 'Q10c' AS mesure, NOW() AS lu_utc, IF(t.d >= '2025-10-01', '2025-10_a_2026-09', '2024-10_a_2025-09') AS derniere_procedure,
  SUM(t.a_lire) AS a_synchroniser, SUM(t.a_lire AND t.k = 0) AS a_synchroniser_hors_cloture, SUM(t.a_lire AND t.k = 1) AS a_synchroniser_cloture,
  SUM(t.cible = 1 AND t.k = 1 AND t.pd_avant) AS cibles_cloture_officielle_inconnue,
  SUM(t.cible = 1 AND t.k = 1 AND t.pd_avant AND NOT COALESCE((SELECT JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, ' | ', 3), ' | ', -1)), SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, ' | ', 3), ' | ', -1), NULL), '$.nature'))
      FROM bodacc_announcements a WHERE a.company_id = t.cid AND a.is_collective_procedure = 1 ORDER BY a.date DESC, a.id DESC LIMIT 1) LIKE '%cl_ture%', 0)) AS dont_derniere_en_base_pas_cloture
FROM (SELECT x.s, x.d, x.k, c.id AS cid, c.is_target AS cible,
        (c.procedure_date IS NULL OR c.procedure_date < x.d) AS pd_avant,
        (c.id IS NULL
         OR (c.source IN ('bodacc_sync', 'bodacc_sync_cession') AND NOT (c.last_synced_at > c.created_at + INTERVAL 1 MINUTE))
         OR c.last_synced_at IS NULL OR c.last_synced_at < TIMESTAMP(x.d, '06:00:00')) AS a_lire
      FROM JSON_TABLE(@j, '$[*]' COLUMNS (s VARCHAR(9) PATH '$[0]', d DATE PATH '$[1]', k INT PATH '$[2]')) x
      LEFT JOIN companies c ON c.siren = x.s COLLATE utf8mb4_unicode_ci AND c.deleted_at IS NULL) t
GROUP BY derniere_procedure WITH ROLLUP;
```

Sorties (dev, 2026-10-31 à 13:28:56 UTC pour Q10a, 13:34:23 UTC pour Q10c) :

```
Q10a  sirens 217134 (2024-10 à 2025-09 : 85006 ; 2025-10 à 2026-09 : 132128) · absents de companies 173595 · lignes vendeur jamais lues 2730 · lues avant leur dernière procédure 7634 · lues après 33175
Q10a  dernière procédure = clôture 96527, dont absents 84085 ; cibles 12080, dont 7545 à procedure_date antérieure à la clôture
Q10b  annonces qualifiées à SIREN 301462 · SIREN distincts 217134
Q10c  à synchroniser 183959 (12 derniers mois : 100808) · hors clôture 96771 (12 derniers mois : 60817) · finis par une clôture 87188
Q10c  cibles dont la clôture officielle est inconnue de la base 7545, dont 2740 dont la dernière procédure en base n'est pas une clôture
```

(Les 217134 et 132128 SIREN égalent `sirens_qualifies` de Q7 (b) ; les 301462 procédures qualifiées à SIREN, 397172 − 27502 sans SIREN − 68208 rejetées à SIREN.)

- **R89 — Rattraper les procédures collectives que le scan n'a jamais lues** (N1 de Q8 (g)) : synchroniser, par W1, les SIREN dont une procédure publiée n'a pas été lue.
  - Écrivains touchés : W1 seul. `CompanyRepository::upsertFromDto()` réécrit les 11 colonnes d'identité INSEE (`Company::withTrashed()->updateOrCreate`, puis `restore()`), écrit les seules annonces qualifiées (`bodaccAnnouncements()->updateOrCreate`), puis `CompanyQualifier::updateCompanyStatus()` écrit `health_status`, `procedure_date`, `procedure_type`, `is_target` et `last_synced_at`. Par `bodacc:scan` élargi, aussi `bodacc_sync_queue` et `scan_histories` (code) — `sed -n 599,658p app/Repository/CompanyRepository.php` ; `sed -n 195,204p app/Services/Company/CompanyQualifier.php`.
  - Ce qu'elle casserait ou changerait :
    - (a) Entreprise au SIREN vide : la réponse INSEE n'est pas testée ; une erreur range les annonces du SIREN chez l'id 7 et lui recopie l'état du SIREN demandé (R1). Au rythme de la phase 2 du scan (500 ms après chaque succès), l'INSEE refuse l'essentiel des appels : 239 refus 429 sur 300 à 500 ms, 0 sur 150 à 2000 ms (calibrage du 2026-08-20) — `sed -n 20,24p app/Services/Insee/InseeService.php` ; `sed -n 266,273p bootstrap/app.php` ; `grep -n 'usleep(500000)' app/Console/Commands/ScanBodaccCommand.php` → `127: usleep(500000); // 500ms — rate limit SIRENE`.
    - (b) Identité réécrite : les 10364 entreprises déjà présentes à relire (dev, Q10a : 2730 lignes vendeur et 7634 lues avant leur dernière procédure) perdraient adresse, code postal et ville quand la réponse INSEE ne les porte pas (constaté sur 1427 lignes ; le DTO cherche l'adresse dans la période de l'unité légale), et prendraient les colonnes hors de leur sens et le code de tranche pris pour un effectif — fiche `companies`, défauts (4), (6), (7) ; R21, R22, #195 ; `sed -n 23,27p app/DTO/Insee/InseeDto.php`.
    - (c) Fausses cibles : sans R91, un SIREN dont la dernière procédure est une clôture pour insuffisance d'actif devient une cible `liquidation` (`clôture pour insuffisance d'actif` est un mot-clé de liquidation) : 87188 des 183959 SIREN à relire (dev, Q10c). Sans R19, une « liquidation amiable » d'une modification fait aussi une cible — `sed -n 14,18p app/Services/Company/CompanyQualifier.php` ; fiche `companies` (2).
    - (d) Réponse BODACC non testée : `BodaccService::fetch()` lit le corps sans tester le statut ; un refus donne 0 annonce, et `qualifyFromBodacc()` rend `healthy`, non cible. Une cible relue pendant une panne de l'API perdrait son état (déduit du code, Q3 ; aucun cas en dev). Aucune réparation listée ne le couvre : R1 ne vise que l'INSEE — `sed -n 26,30p app/Services/Bodacc/BodaccService.php` ; `sed -n 50,53p app/Services/Company/CompanyQualifier.php` ; `grep -n -i -E "réponse (du )?bodacc|healthy" database/audit/reparations.md` (vide).
    - (e) Comptes : le nombre de cibles changerait d'échelle, jusqu'à 96771 SIREN de plus finis par une procédure autre qu'une clôture (dev), pour 49314 cibles (prod, PA3). Touchés : tuiles « Cibles de reprise » et « Liquidations » du tableau de bord (`CompanyRepository.php:55-56`), carte d'accueil et ses compteurs à 7, 30, 90 et 365 jours (`AnalyticsRepository.php:231-240`), Analytics (`:43`), Synthèse Cessions toutes années et par année de `procedure_date` (`CessionsRepository.php:833-846`), croisements cessions × cibles (`:867`, `:886`, `:920`), Analyse sectorielle (`:184`), liste Entreprises du module Cessions (`:1612`, `EntreprisesController.php:67`, `:157`), page Admin (`AdminStatusService.php:80-86`). La tuile « +N nouvelles opportunités 7 j » compte les cibles par `created_at` : elle montrerait tout le rattrapage comme nouveau (`StatsController.php:175`, `resources/js/pages/ModuleCessions/Dashboard.tsx:303`). Le graphe Analytics des annonces par mois serait réécrit pour les mois rattrapés (#204).
    - (f) Scores : `scoring:calculate` (00:00 Paris) note une fois les cibles sans score (`doesntHave`), avant la chronologie et les raisons de 13:00 et 14:00 Paris (trouvaille pour D1c, #196), et saute un lot sur deux (R41). Opportunités, son export et le top 10 ne listent que les entreprises scorées : les nouvelles cibles y arriveraient sur plusieurs nuits, et le « Taux de qualification » (scorées sur cibles) baisserait pendant ce temps — `sed -n 41,57p app/Console/Commands/CalculateOpportunityScoresCommand.php` ; `sed -n 28,31p app/Repository/CompanyRepository.php` ; `sed -n 250,258p app/Repository/CompanyRepository.php` ; `sed -n 290,294p resources/js/pages/Dashboard.tsx`.
    - (g) Valorisations : `valuation:calculate --only-targets --force` (01:00 Paris) refait toutes les cibles chaque nuit, 1 min 40 pour 42944 cibles (mesuré, `sed -n 107,108p bootstrap/app.php`) ; environ 5 min pour 140000 cibles, sous son verrou de 10 min (supposé linéaire).
    - (h) Enrichissements et quotas : `enrich:annuaire` (12:00 Paris, sans limite, à 300 ms l'appel) prend toute entreprise sans succès Annuaire, soit environ 173595 appels de plus (dev), vers une API qui répond à peine à la prod (R86) et dont les échecs se rejouent sans fin (R40). `enrich:geocode` en prend 500 par jour, par `id`, sans priorité aux cibles, derrière 639 échecs en boucle (R26) : en dev, le 2026-10-31 à 13:41 UTC, 425 des 1610 cibles créées depuis le 2026-10-01 n'ont pas de code postal et aucune n'est géocodée ; la carte ne compte que les cibles à code postal. `enrich:boamp` et `enrich:legifrance` (13:00 et 14:00 Paris) traitent sans limite toute entreprise à annonces sans succès, en local, sans appel externe, par `chunk(100)` sur une sélection qui rétrécit (R8). Le quota INPI (10000 appels par jour) reste aux cessions — `sed -n 40,83p app/Console/Commands/EnrichFromAnnuaireCommand.php` ; `sed -n 25,33p app/Console/Commands/EnrichGeocodeCommand.php` ; `sed -n 36,51p app/Console/Commands/EnrichFromLegifranceCommand.php` ; `sed -n 130p app/Services/LegifranceService.php` ; `sed -n 176p bootstrap/app.php` ; `DEV "SELECT COUNT(*), SUM(postal_code IS NULL OR postal_code = \"\"), SUM(latitude IS NULL) FROM companies WHERE is_target = 1 AND deleted_at IS NULL AND created_at >= \"2026-10-01\""` → `1610 425 1610`.
    - (i) Chronologie et raisons : une entreprise déjà présente qui reçoit une procédure n'est pas reprise par `enrich:boamp` ni `enrich:legifrance`, un succès passé suffisant à l'écarter : R8.
    - (j) Caches : `dashboard.stats`, `carte.*` et `analytics.index` (5400 s, réchauffés toutes les 30 min), `admin.status.aggregates` (toutes les 4 min), `opportunities.stats` (1800 s), caches Cessions (93600 s, réchauffés à 11:45 et 11:50 Paris) : rien à vider, mais les écrans bougeraient tout le long du rattrapage, la Synthèse avec un jour de retard (Q4, Q5).
    - (k) Tables : `companies` +173595 lignes (dev ; +42 % des 411143 lignes et 260.28 Mo de prod), `bodacc_announcements` environ +235600 procédures de la fenêtre (qualifiées jamais lues : 223908 sur 22 mois par F1, 3939 et 7800 en 2026-08 et 2026-09 par PR1), plus les plus anciennes que rend chaque lecture (50 au plus, depuis 2008), `opportunity_scores`, `company_valuations` et `enrichment_logs` (une ligne par entreprise et par enrichissement) ; tailles supposées proportionnelles.
  - Préalables, dans l'ordre : (1) le correctif INSEE de R1 (brouillon D13, étape 1), puis sa reprise, qui synchronise déjà environ 5110 SIREN cités par l'entreprise au SIREN vide (D13, l. 58) ; (2) R21 ; (3) R2, avec le rythme de 2000 ms de la phase 2 (brouillon D12) ; (4) R19 puis R91, qui changent la règle de cible ; (5) un test de la réponse BODACC avant toute écriture, qu'aucune réparation ne porte (à ajouter, ou à joindre au correctif de R1) ; (6) R27, ou la règle vendeur de F1, sans quoi une ligne vendeur insérée après la parution passe pour lue ; puis R89, en une seule campagne de relecture avec R20 ; après : la passe `--force` de #196 et R41 pour les scores, R8 pour chronologie et raisons, R26 et R86 pour la carte.
  - Volume et durée : 183959 SIREN sur 24 mois, 100808 sur les 12 derniers, 96771 hors clôtures (dev, Q10c). Au débit mesuré de 1677 SIREN par heure (`sed -n 271p bootstrap/app.php`), 110 h, 60 h ou 58 h de quota INSEE. Ce quota (30 requêtes par minute et par adresse IP, `sed -n 152p bootstrap/app.php`) est pris jusqu'à 6 h à partir de 23:30 Paris (enrichissement SIRENE de l'année), de 16:00 à environ 19:45 Paris (`bodacc:reenrich-cession-naf`) et à 11:00 par le scan, plus de 3 h par jour après R2 (brouillon D12) : environ 10 à 13 h libres par jour (supposé), soit 8 à 11 jours pour tout, 4 à 6 jours hors clôtures. Le quota BODACC ne limite pas : 5000000 appels par jour (`curl -s -D - -o /dev/null -G 'https://bodacc-datadila.opendatasoft.com/api/records/1.0/search/' --data-urlencode 'dataset=annonces-commerciales' --data-urlencode 'q=registre:504937905' --data-urlencode 'rows=0'` → `x-ratelimit-limit: 5000000` · `x-ratelimit-reset: 2026-11-01 00:00:00+00:00`, le 2026-10-31 à 13:20 UTC). En prod, moins de SIREN, la prod ayant synchronisé après la copie : à mesurer par Q10c en prod (ci-dessous).
  - Risques : sans R9, le rattrapage plafonne à 75.9 % de l'officiel (301462 procédures qualifiées à SIREN sur 397172 ; les 68208 rejetées à SIREN restent hors base, officiel, Q7 (b)). Par `bodacc:scan` élargi, il bute sur le plafond de 10000 annonces par recherche (`curl -s -G "$API1" --data-urlencode 'dataset=annonces-commerciales' --data-urlencode 'q=(procédure collective) AND dateparution >= 2026-08-01' --data-urlencode 'rows=100' --data-urlencode 'start=10000'` → HTTP 400, `The sum of start + rows parameters can not be more than 10000. Please refine your query or use the Download service.`, le 2026-10-31 vers 13:45 UTC) ; les exports mensuels de l'API, un appel par mois, qu'a utilisés la fusion, l'évitent (supposé pour l'app). `restore()` ramènerait une entreprise retirée (0 en prod le 2026-10-20). Sans sauvegarde de la prod (#125 abandonnée), pas de retour arrière sur les colonnes réécrites.
  - Doublons : R89 recouvre le « rattrapage des passages tronqués depuis le 2026-04-09 » laissé à trancher par le brouillon de R2 (D12, « Reste à trancher » et étape 3) et le « ticket à part » que demande le point 4 de `database/audit/brouillons/README.md` : à fondre dans R89. Elle recoupe la reprise de R1 (D13, environ 5110 SIREN) et la requalification de R20 (au moins 31448 cibles), qui relisent les mêmes entreprises, et concourt pour le même quota INSEE avec R10 (407568 lignes, environ 10 jours) et le rattrapage de #297. Aucune issue ouverte ne la double : `gh issue list --state open --limit 200 --json number,title` → 26 issues, aucune sur les procédures collectives hors #292 et #293.

- **R90 — Faire reprendre le scan depuis son dernier passage réussi** (N2) : remplacer la fenêtre fixe de 7 jours (`--days=7`, `now()->subDays($days)`).
  - Écrivains et lecteurs touchés : `ScanBodaccCommand` (options `--days`, `--deep` et `--limit`, `days_scanned` écrit à la création) ; `BodaccScanner::scanAndQueue()` (date de début, une recherche par mot-clé) ; `scan_histories`, où lire le dernier passage réussi, que l'Admin affiche (`days_scanned` en « N j », `resources/js/pages/Admin.tsx:709`) et que lisent `getDashboardStats()` et `StatsController` ; `bodacc_sync_queue`, un lot par passage, dont les `failed` ne sont jamais repris (ADR-003, `sed -n 100p DECISIONS.md`) ; la description « 7 derniers jours — Module Reprise » écrite en dur dans la liste des crons de l'Admin (`AdminStatusService.php:440`, R16) ; l'usage manuel `bodacc:scan --days=1` (`DEPLOY.md:437`, `README.md:75`) ; le cron de 11:00 Paris et son verrou `withoutOverlapping()` de 1440 min (`sed -n 219,222p bootstrap/app.php`). Aucun test du scan à casser : `git grep -l -E "ScanBodaccCommand|BodaccScanner|scanAndQueue" -- tests` (vide).
  - Ce qu'elle casserait :
    - (a) Sans R2 et R15, « réussi » ne veut rien dire : un passage est `success` dès sa création, 63 des 64 passages tronqués du 2026-08-18 au 2026-10-20 sont `success` à 0 erreur, et trois passages de juillet 2026 sont `success` à 0 SIREN. Reprendre « depuis le dernier succès » repartirait d'un passage qui n'a rien gardé — `sed -n 35,44p app/Console/Commands/ScanBodaccCommand.php` ; `awk -F'\t' 'f && NF==11 && $1 ~ /^[0-9]+$/ {s[$5]++} /^scan\tjour\tsirens_detected/{f=1} END{for (k in s) print k, s[k]}' database/audit/complement-scan-prod.txt` → `1 63 · 2 1` (1 `success`, 2 `partial`).
    - (b) Une fenêtre plus courte que 7 jours ôterait la redondance actuelle (8 passages lisent chaque jour de parution) : une annonce mise en ligne après sa date de parution ne serait plus vue (supposé, non mesuré).
    - (c) Après une coupure, la fenêtre dépasse vite le plafond de 10000 annonces par recherche : `(procédure collective)` rend 4758 annonces sur la semaine du 2026-09-21, toutes familles (officiel, 2026-10-31 vers 13:25 UTC), soit le plafond vers 15 jours ; il faut des fenêtres de dates.
    - (d) La phase 2 s'allongerait d'environ 3.5 h par semaine manquée au rythme de 2000 ms (5856 SIREN par passage de 7 jours, 1677 par heure, brouillon D12), et chevaucherait `enrich:boamp` (13:00), `enrich:legifrance` (14:00), `bodacc:reenrich-cession-naf` (16:00, INSEE) et l'enrichissement SIRENE de 23:30 : refus INSEE, rangés chez l'entreprise au SIREN vide sans R1, ou SIREN `failed` qu'aucun passage ne reprend avec R1 (ADR-003), à reprendre aussi.
    - (e) Le cache de 24 h des réponses BODACC rejoue les pages d'un passage relancé le même jour, sans effet sur le fond — `grep -n -A2 "function cacheExpiryInSeconds" app/Http/Integrations/Bodacc/BodaccConnector.php` → `return 86400;`.
  - Préalables : R2 (un passage complet), R15 (un passage réussi reconnaissable), R1 (débit plus fort), le rythme de 2000 ms de D12 ; R17 pour signaler un passage manqué.
  - Volume et durée : du code seul (commande, scanner, peut-être une date de fin de fenêtre dans `scan_histories`, et des tests avec `MockClient`, `Http::fake()` n'interceptant pas Saloon) ; aucune donnée reprise ; un passage quotidien normal ne change pas.
  - Risques et valeur : la valeur est latente. Depuis le 2026-04-01, la prod a un passage chaque jour sauf le 2026-05-01, que couvre la fenêtre de 7 jours (`grep -A11 '^mois' database/audit/complement-scan-prod.txt` → `2026-04 30 30 … 2026-05 30 30 … 2026-10 20 20` ; PA4 : premier passage de mai le 2026-05-02). Les trous de la cause 2b sont antérieurs au chargement de la base de prod du 2026-03-12 (supposé : autre environnement, E6), sauf les échecs du 13 au 18 mars. R90 protège d'une coupure de 8 jours ou plus : gravité plutôt « interne » tant qu'elle n'a pas joué.
  - Doublons : même code que les « fenêtres de dates de `bodacc:scan` » du point 4 de `database/audit/brouillons/README.md` (rattrapage des scans manqués) : une seule réparation de code peut servir R89 et R90. Elle complète R15 et R17 sans les doubler ; aucune issue ouverte.

- **R91 — Ne plus tenir pour cible une entreprise dont la dernière procédure est une clôture** (N3).
  - Écrivains touchés : `CompanyQualifier::qualifyFromBodacc()`, où la première annonce à mot-clé, de la plus récente à la plus ancienne, décide, et `updateCompanyStatus()` (`sed -n 55,93p app/Services/Company/CompanyQualifier.php`) ; `BodaccAnnouncementDto`, qui ne garde la nature du jugement que dans `content` (`sed -n 24,35p app/DTO/Bodacc/BodaccAnnouncementDto.php`), fichier que touche aussi R14 ; le test de caractérisation `test_chaque_famille_de_mots_cles_donne_son_statut`, dont le cas « insuffisance d actif » attend une cible `liquidation` (`sed -n 66,82p tests/Unit/Services/Company/CompanyQualifierTest.php`).
  - Ce qu'elle casserait :
    - (a) Scores : aucun code ne supprime un score reprise. Une entreprise qui n'est plus cible garde le sien, et Opportunités, son export, ses statistiques et le top 10 du tableau de bord, qui listent les entreprises scorées et non les cibles, la montreraient encore ; les distributions de scores d'Analytics aussi. Le « Taux de qualification » (scorées sur cibles) dépasserait 100 % : 45022 / 35881 = 125.5 % en dev (45022 scorées, Q4). Un recalcul lèverait une exception (`OpportunityScorer.php:35`) — `git grep -n -i -E "delete.*opportunit|opportunit.*delete|truncate.*opportunit" -- app database/migrations bootstrap` (vide) ; `sed -n 28,31p app/Repository/CompanyRepository.php` ; `sed -n 250,258p app/Repository/CompanyRepository.php` ; `sed -n 94,136p app/Repository/AnalyticsRepository.php`.
    - (b) Valorisations : `valuation:calculate --only-targets` ne les referait plus : 9432 à 12172 valorisations figées de plus (dev), à ajouter aux 4465 de R48 — `sed -n 98p app/Console/Commands/CalculateValuationsCommand.php`.
    - (c) État : garder `health_status = liquidation` laisse ces entreprises dans la tuile « Liquidations », qui compte toutes les entreprises (`CompanyRepository.php:56`), dans le filtre d'état et dans le coefficient de valorisation. Un nouvel état demande une migration de l'ENUM avant toute écriture (refus du mode strict sinon), et sa clé dans `HealthCriterion` (`:17-24`), `HealthCoefficients` (défaut 0.50 et 0.60 : une entreprise clôturée valorisée à moitié), `ValuationCalculator` (`:145-152`), la validation `in:` d'`OpportunityFilterRequest.php:23`, le type `HealthStatus` (`resources/js/types/index.ts:25-31`) et les libellés des écrans (`HealthStatusCard`, `CompanySearchWidget`, `MesDonnees`, `GeographicMap`, `Vendeurs`, `VendeurDetail`, carte) — `git grep -n -E "health_status" -- app resources/js database/migrations`.
    - (d) Comptes : les lecteurs d'`is_target` (Q4, complétés en E13) baissent de 20.8 à 26.9 % en dev : tableau de bord, carte et ses compteurs de fraîcheur, Analytics, Synthèse Cessions (badgée « Mesuré directement ») et croisements, Analyse sectorielle, liste Entreprises et vue d'ensemble Cessions, page Admin, statistiques du scan ; `scoring:calculate`, `enrich:annuaire --targets-only` et les enrichissements manuels par cible (Infogreffe, INPI) les écartent. Caches comme pour R89 (j), la Synthèse avec jusqu'à 26 h de retard — `git grep -n -E "is_target" -- app resources/js`.
    - (e) Chronologie, raisons et favoris : inchangés, lus par entreprise et non par cible (code).
  - Préalables : R19 (même fonction, règle par famille d'avis), puis R91 ; R13 (la clôture peut manquer aux 50 annonces rendues sans tri) ; R2, sans quoi les clôtures, de catégorie liquidation, lues de 2.1 à 14.5 % depuis mai 2026, ne reviennent presque jamais à la synchronisation (Q8 (e), PR1) ; R1 pour toute relecture ; la décision sur les scores et les valorisations des non-cibles (R48, et une suppression des scores à écrire) avant l'écriture. R9 n'est pas un préalable de la règle, `qualifyFromBodacc()` lisant toutes les annonces rendues, gardées ou non (Q3) ; il l'est de la mesure en base.
  - Volume et durée : 9432 cibles de dev ont pour dernière procédure en base un jugement de clôture, lu dans la nature du jugement, et 2740 autres une clôture publiée de 2024-10 à 2026-09 que la base n'a pas : 12172 sur 45313 (26.9 %) (dev, PA9b à 13:35:00 UTC, Q10c à 13:34:23 UTC) ; prod non mesurée (PA9b ci-dessous). La reprise en base par la nature du jugement est un `UPDATE` de quelques secondes (supposé), mais manque les clôtures non lues ; une reprise par relecture des 49314 cibles coûte environ 29 h de quota INSEE à 1677 par heure, à faire avec R20.
  - Risques : tester la nature du jugement, pas le texte : 597 dernières procédures de cibles citent une clôture sans en être une (514 « autre jugement et ordonnance », 29 ouvertures de redressement, 24 de liquidation…, E2) ; une recherche de sous-chaîne retirerait des ouvertures fraîches. La règle ne dit rien des fins de procédure sans clôture (« jugement mettant fin à la procédure », plan adopté). Elle change les mêmes lignes que R19 et R20 : les passer ensemble évite trois relectures.
  - Doublons : aucune réparation ni issue ouverte ne la double ; sa reprise recoupe celle de R20 (cibles figées) et les 2329 cibles en liquidation à procédure d'avant 2024 de la fiche `companies` (3).

Mesures de prod proposées, testées sur dev, non lancées (à verser selon les étapes 6 à 8 du ticket, hors de 11:00-11:45 Paris et du 1er du mois à 03:30 Paris) (Corrigé par la prod : PA9b lancée le 2026-10-31 à 19:44:22 UTC, Q10c renvoyée à la synthèse D1h (#293), avec l'accord de l'utilisateur, § Mesures de production du 2026-10-31) :

- **PA9b, cibles dont la dernière procédure en base est une clôture, par la nature du jugement** (remplace PA9, mesure de prod 6) ; tranche le volume en base de R91 en prod, et la part des fausses clôtures de PA9 :
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SELECT 'PA9b' AS mesure, NOW() AS lu_utc, COUNT(*) AS cibles,
         SUM(d.nature LIKE 'Jugement de cl_ture pour insuffisance d%') AS cloture_insuffisance_actif,
         SUM(d.nature LIKE 'Jugement de cl_ture pour extinction du passif%') AS cloture_extinction_passif,
         SUM(d.nature LIKE '%cl_ture%') AS nature_cloture,
         SUM(d.content LIKE '%cl_ture%' AND NOT COALESCE(d.nature LIKE '%cl_ture%', 0)) AS cloture_hors_nature
  FROM (SELECT c.id, x.content,
               JSON_UNQUOTE(JSON_EXTRACT(IF(JSON_VALID(SUBSTRING_INDEX(SUBSTRING_INDEX(x.content, ' | ', 3), ' | ', -1)),
                                            SUBSTRING_INDEX(SUBSTRING_INDEX(x.content, ' | ', 3), ' | ', -1), NULL), '$.nature')) AS nature
        FROM companies c
        JOIN LATERAL (SELECT a.content FROM bodacc_announcements a WHERE a.company_id = c.id AND a.is_collective_procedure = 1
                      ORDER BY a.date DESC, a.id DESC LIMIT 1) x
        WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.siren <> '') d;
  ```
  Dev, 2026-10-31 à 13:35:00 UTC : `PA9b 45313 9338 91 9432 597`.
- **Q10c en prod** : la requête ci-dessus, avec ses données générées comme `complement-population-a-rapprochement.sql` (217134 lignes, environ 7 Mo dans un `SET @j`) ; tranche le volume et la durée de R89 en prod, hors clôtures et avec, et le nombre de cibles de prod dont la clôture officielle manque à la base (R91).

## Relecture neutre du 2026-10-31

Erreurs relevées dans la section `## Population A` et ses preuves, avec leur commande et leur sortie (dev le 2026-10-31 de 13:24 à 13:48 UTC ; officiel relu à 13:24 UTC). Gravité : lourde (fait faux au verdict ou dans un chiffre central), moyenne (fait faux ou base mal dite), faible (précision), forme.

- **E1 — « rien n'a jamais été lu » avant le 2025-11-04** (lourde).
  - Où : section, cause 2, « (a) Avant le 2025-11-04, rien n'a jamais été lu : le scan est né le 2025-12-04 et lit au plus 30 jours (177233 procédures jamais lues) » ; verdict, « rien avant le 2025-11-04 ».
  - Faux : aucun passage du scan n'a lu ces jours, mais la base en a : 19701 annonces présentes, dont 16509 lues chez leur entreprise, soit 9.9 % des annonces à SIREN de la période A, entrées plus tard avec leur entreprise (Q5, délai d'entrée de plus de 30 jours). Le tableau de la section le montre lui-même : 1029 lues en 2024-10.
  - Preuve : `awk -f S/scripts/f1_periodes.awk S/f1.out` → `A 2024-10-01 2025-11-03 273 213401 14587 19701 16509 177233 32533 1848 4 28 9.9` ; `grep -n '^| 2024-10 |' audit-base.md` → `… | 1268 | 1029 | 86.1 % |`.
  - Correction : « (a) Avant le 2025-11-04, aucun passage du scan n'a lu ces jours : le scan est né le 2025-12-04 et lit au plus 30 jours ; 177233 procédures n'ont jamais été lues, et les 9.9 % d'annonces à SIREN présentes sont entrées plus tard, avec leur entreprise synchronisée pour une procédure récente (copie de prod) — réparation nouvelle R89. » ; au verdict, « rien avant le 2025-11-04 » → « aucun jour lu par le scan avant le 2025-11-04 ».
  - Corrigée : section, causes 2 et 2a (« aucun passage du scan n'a lu ces jours », « les 9.9 % d'annonces à SIREN présentes sont entrées plus tard ») et verdict (« aucun jour lu par le scan avant le 2025-11-04 ») — `grep -c -F 'aucun jour lu par le scan avant le 2025-11-04' audit-base.md` → `1`.

- **E2 — les cibles en trop sont mal comptées** (lourde).
  - Où : section, « Cibles en trop : 10029 des 45313 cibles de dev (22.1 %) ont pour dernière procédure un jugement de clôture (insuffisance d'actif, extinction du passif) et restent présentées comme reprises (dev ; prod non mesurée) » ; preuves, En bref (dernière ligne), Q8 (f) 8, Q8 (g) N3, Q9 « Fausses cibles », mesure de prod 6 (PA9).
  - Faux : (1) la requête cherche « clôture » dans tout `content` : 597 de ces dernières procédures ne sont pas des jugements de clôture (514 « autre jugement et ordonnance », 29 ouvertures de redressement, 24 de liquidation, 6 plans…), le texte du jugement citant une clôture ; par la nature du jugement, 9432 (9338 pour insuffisance d'actif, 91 pour extinction du passif, 3 autres) ; les « 9753 » et « 106 » des preuves ne somment pas à 10029 ; (2) le compte en base manque 2740 cibles dont une clôture publiée de 2024-10 à 2026-09 n'est pas en base (le scan tronqué perd les liquidations) ; (3) la section dit « dernière procédure » là où les preuves disent « dernière procédure en base », et omet leur « supposé » ; (4) le chiffre de dev n'est pas daté.
  - Preuve : PA9b ci-dessus (dev, 13:35:00 UTC) → `45313 9338 91 9432 597` ; `DEV "SELECT COALESCE(d.nature, \"(sans nature)\"), COUNT(*) FROM (<sous-requête de PA9b>) d WHERE d.content LIKE \"%cl_ture%\" GROUP BY 1 ORDER BY 2 DESC"` (vers 13:27 UTC) → `Jugement de clôture pour insuffisance d'actif 9331 · Autre jugement et ordonnance 514 · Jugement de clôture pour extinction du passif 91 · Jugement d'ouverture d'une procédure de redressement judiciaire 29 · Jugement d'ouverture de liquidation judiciaire 24 · … pour insuffisance d'actif et autorisant la reprise des poursuites individuelles 7 · Jugement de plan de redressement 6 · …` ; Q10c (13:34:23 UTC) → `cibles_cloture_officielle_inconnue 7545 · dont_derniere_en_base_pas_cloture 2740`.
  - Correction (section) : « - Cibles en trop : 9432 des 45313 cibles de dev (20.8 %) ont pour dernière procédure en base un jugement de clôture (9338 pour insuffisance d'actif, 91 pour extinction du passif, 3 autres), et 2740 autres une clôture publiée de 2024-10 à 2026-09 que la base n'a pas : 12172 cibles (26.9 %) restent présentées comme reprises (dev, 2026-10-31 à 13:35 UTC ; prod non mesurée ; qu'aucune procédure plus récente ne manque à la base est supposé, R13) — réparation nouvelle R91. » ; dans les preuves, mêmes chiffres en En bref, Q8 (f) 8, (g) N3 et Q9, et PA9 remplacée par PA9b.
  - Corrigée : section (« 9432 des 45313 cibles de dev (20.8 %) », « 12172 cibles (26.9 %) », datée, « en base », supposé dit) ; preuves, En bref, Q8 (f) 8, Q8 (g) N3, Q9 et mesure de prod 6, par la mention « Corrigé par la relecture, E2 » — `grep -c -F '12172 cibles (26.9 %)' audit-base.md` → `1` ; `grep -c -F 'Corrigé par la relecture, E2' database/audit/preuves/population-a.md` → `5` (cette ligne comprise).

- **E3 — « Depuis avril 2026, ces cibles nouvelles sont surtout des redressements »** (moyenne).
  - Où : section, « Ce que l'utilisateur voit de faux ».
  - Faux : en avril 2026, 67.2 % des cibles créées sont des liquidations ; les redressements ne dominent que de mai à juillet (11.8 %, 12.3 % et 28.1 % de liquidations) ; et la phrase ne dit pas sa base (dev, cibles venues de la copie de prod, supposé, Q8 (e)).
  - Preuve : `DEV "SELECT DATE_FORMAT(created_at, \"%Y-%m\"), COUNT(*), SUM(health_status = \"liquidation\"), SUM(health_status = \"judicial_recovery\"), ROUND(100 * SUM(health_status = \"liquidation\") / COUNT(*), 1) FROM companies WHERE is_target = 1 AND deleted_at IS NULL AND siren <> \"\" AND created_at >= \"2026-03-01\" AND created_at < \"2026-08-17 15:00:00\" GROUP BY 1 ORDER BY 1"` (vers 13:40 UTC) → `2026-03 18613 15152 3140 81.4 · 2026-04 5797 3893 1737 67.2 · 2026-05 2457 289 2140 11.8 · 2026-06 2343 289 1947 12.3 · 2026-07 2399 673 1627 28.1`.
  - Correction : « Depuis mai 2026, les cibles nouvelles sont surtout des redressements : 11.8 à 28.1 % de liquidations parmi les cibles créées de mai à juillet, contre 67.2 % en avril (dev, cibles créées avant le 2026-08-17, venues de la copie de prod, supposé). »
  - Corrigée : section, « Depuis mai 2026, les cibles nouvelles sont surtout des redressements », avec sa base (dev, copie de prod, supposé) — `grep -c -F 'Depuis mai 2026, les cibles nouvelles' audit-base.md` → `1`.

- **E4 — le verdict et la ligne de synthèse comptent ce que la base tient, pas ce que l'app montre** (moyenne).
  - Où : verdict, « en 2026-09, la base n'a que 27.5 % des procédures collectives publiées (18.6 % sur 24 mois) » ; premier point, « elle surestime ce que la base tient : 20513 copies…, 5647 procédures hors famille et 59 doublons. Les annonces distinctes de la famille sont 73956, soit 18.6 % de l'officiel (prod) ».
  - Faux : les 27.5 % comptent 829 annonces rangées seulement chez l'entreprise au SIREN vide (5.4 points), absentes de la fiche de leur entreprise : l'app n'en montre chez leur entreprise que 22.1 % (3412 sur 15430). Les 73956 distinctes comptent aussi les 6650 lignes `other` que la section dit non lues ; elles dépassent `base` moins ce qui la gonfle (67202), ce qui contredit en apparence « surestime ».
  - Preuve : `awk -F'\t' '$1 == "PR1" && $2 == "2026-09" { l += $6; v += $8 } END { print l, v }' database/audit/complement-population-a-rapprochement-prod.txt` → `3412 829` ; `awk -F'\t' '$1 == "PA1" { b += $4; c += $12; h += $10; d += $15; o += $8; x += $7 } END { print b - c - h - d, o, x }' database/audit/complement-population-a-prod.txt` → `67202 6650 73956`.
  - Correction (verdict) : « - Verdict : incomplète — en 2026-09, l'app ne montre chez leur entreprise que 22.1 % des procédures collectives publiées (27.5 % sont en base, en comptant l'entreprise au SIREN vide ; 18.6 % des procédures des 24 mois ont une annonce distincte en base) : aucun jour lu par le scan avant le 2025-11-04, des trous du scan jamais rattrapés de novembre 2025 à mars 2026, et un scan tronqué depuis le 2026-04-09 qui garde les redressements et perd les liquidations (R2) ; la date de la dernière annonce est à jour, le volume non » ; (premier point) « … mais elle surestime ce que l'app montre : 20513 copies chez l'entreprise au SIREN vide, 5647 procédures hors famille et 59 doublons. Les annonces distinctes de la famille sont 73956 (18.6 % de l'officiel, prod), lignes `other` et annonces seulement chez l'entreprise au SIREN vide comprises. »
  - Corrigée : verdict (« l'app ne montre chez leur entreprise que 22.1 % ») et premier point (« surestime ce que l'app montre », « lignes `other` et annonces seulement chez l'entreprise au SIREN vide comprises ») — `grep -c -F 'surestime ce que l'app montre' audit-base.md` → `1`.

- **E5 — « identique à la prod pour ces lignes »** (moyenne).
  - Où : section, colonnes du tableau, « de 2024-10 à 2026-07 sur la copie de prod de la dev du 2026-08-17 (identique à la prod pour ces lignes) ».
  - Faux : `lues` et `jamais lues` de 2024-10 à 2026-07 décrivent la base du 2026-08-17 ; la prod a depuis ajouté 2629 annonces de ces mois, de 0.1 % (2026-03) à 13.2 % (2026-01) des distinctes. Une même ligne mêle donc `distinctes` de prod au 2026-10-31 (2025-10 : 2216) et des colonnes de la copie (1926 présentes). L'écart sur `jamais lues` est de 1.5 point au plus (2025-09).
  - Preuve : `awk -F'\t' 'FILENAME ~ /complement/ { if ($1 == "PA1") p[$2] = $7; next } $1 == "F1" && substr($2, 1, 7) <= "2026-07" { c[substr($2, 1, 7)] += $6 + $7 + $8; o[substr($2, 1, 7)] += $4 } END { for (m in c) { e = p[m] - c[m]; t += e; if (100 * e / o[m] > mx) { mx = 100 * e / o[m]; mm = m } } print t, mx, mm }' database/audit/complement-population-a-prod.txt S/f1.out` → `2629 1.47899 2025-09` (par mois : `2025-10 copie 1926 prod 2216`, `2026-01 copie 1045 prod 1204`, `2026-03 copie 13257 prod 13273`).
  - Correction : « de 2024-10 à 2026-07, état du 2026-08-17 lu sur la copie de prod de la dev (lignes créées avant le 2026-08-17 15:00 UTC) ; la prod a depuis ajouté 2629 annonces de ces mois, de 0.1 à 13.2 % des distinctes selon le mois : pour ces mois, `lues` est un minimum et `jamais lues` un maximum, à 1.5 point près au plus ».
  - Corrigée : section, colonnes `lues` et `jamais lues` en un point à part (état du 2026-08-17, 2629 annonces ajoutées depuis, minimum et maximum à 1.5 point près) — `grep -c -F 'à 1.5 point près au plus' audit-base.md` → `1`.

- **E6 — la cause des trous de 2025-12 à 2026-03 est dite inconnue sans les faits des fiches D1c et D1f** (moyenne).
  - Où : section, cause 2 (b), « La cause est inconnue (l'utilisateur ne la sait pas, 2026-10-31), sauf du 13 au 18 mars, déduite du code (erreur de type de `d3c0788`) » ; preuves, Q6 (question à l'utilisateur) et Q8 (f) 2b.
  - Faux : (1) omission qui change la lecture : la base de prod a été chargée d'une copie le 2026-03-12 entre 22:38 et 22:40 UTC (preuves `cron_runs.md`, l. 745, déduit ; `migrations.md`, l. 196, supposé : « depuis une copie de la base locale » ; `scan_histories` de prod créée à 22:40:39 UTC ; import d'un dump « depuis ta machine locale », `DEPLOY.md` ; fiche `scan_histories` (1) : l'attribut de `started_at`, « passé en prod avec le dump de la base locale », supposé). Les passages 1 à 46, antérieurs, viennent donc d'un autre environnement : le premier a été lancé à 21:45:28 UTC, 61 s avant le commit qui crée la commande (`63435e9`, 21:46:29 UTC). Passages sans fin et absences s'y expliqueraient (supposé : poste local) ; la question posée à l'utilisateur n'en dit rien. (2) « sauf du 13 au 18 mars » laisse croire perdus les jours de parution du 13 au 18 mars, que lit le passage complet du 2026-03-19 (période H) ; l'échec de ces passages, avec l'absence de passage du 9 au 12 mars, a fait perdre les jours du 9 au 11 mars (période G).
  - Preuve : `grep -P '^SM13\tscan_histories' database/audit/complement-divers-relecture-prod.txt` → `SM13 scan_histories 1225 159 2026-03-12 22:40:39` ; `grep -n 'chargée depuis une copie le 2026-03-12' database/audit/preuves/cron_runs.md` → l. 745 ; `sed -n 55,68p DEPLOY.md` (« Uploader et importer le dump depuis ta machine locale ») ; `git show -s --format='%h %ad' --date=iso 63435e9` → `63435e9 2025-12-04 22:46:29 +0100` ; Q8 (d), passage `1 2025-12-04 21:45:28 30 20574 0` ; `awk -f S/scripts/f1_periodes.awk S/f1.out` → `G 2026-03-09 2026-03-11 … 957 jamais lues` · `H 2026-03-12 2026-04-08 … 0 jamais lues`.
  - Correction : « … ; 46598 jamais lues, jamais rattrapées, la fenêtre restant de 7 jours. Cause inconnue (l'utilisateur ne la sait pas, 2026-10-31) ; indice : la base de prod a été chargée d'une copie le 2026-03-12 vers 22:40 UTC (fiches D1f), si bien que les passages antérieurs, dont le premier, lancé 61 s avant le commit de la commande, ont tourné ailleurs (supposé : poste local). Les jours du 9 au 11 mars sont perdus par l'absence de passage du 9 au 12 mars et par l'échec des passages du 13 au 18 mars, déduit du code (erreur de type de `d3c0788`) — réparations nouvelles R89 et R90 ; l'absence d'alerte relève de R15 et R17. » ; dans les preuves, Q6 et Q8 (f) 2b, la même précision.
  - Corrigée : section, cause 2b (indice du chargement de la base de prod le 2026-03-12, supposé poste local ; jours du 9 au 11 mars) ; preuves, Q8 (f) 2b — `grep -c -F 'supposé : poste local' audit-base.md` → `1`.

- **E7 — le filtre du scan et l'Admin : « chaque passage »** (faible).
  - Où : section, filtre du scan, « un SIREN déjà mis en file fait rejeter la page entière et abandonner le mot-clé. Depuis le 2026-04-09, chaque passage n'en garde qu'un ou deux » ; « Ce que l'utilisateur voit de faux », « La page Admin affiche chaque passage tronqué en « success » sans erreur ».
  - Faux : trois passages de juillet 2026 n'ont gardé aucun mot-clé (0 SIREN, cause inconnue, Q8 (f) 9, fiche `scan_histories` (2)) ; un SIREN présent deux fois dans une même page de 100 suffit aussi à la rejeter, et c'est ce qui perd `liquidation`, premier mot-clé, quand la file est vide (relecture D1c, F4) ; 63 passages sur 64 sont `success` à 0 erreur, un est `partial`.
  - Preuve : `grep -P '^PA4\t2026-07' database/audit/complement-population-a-prod.txt` → `PA4 2026-07 31 15420 497 15420 3 27 1 …` ; Q3, `page1_liquidation.json … doublons_page 1` ; awk de R90 (a) → `1 63 · 2 1`.
  - Correction : « … un SIREN déjà mis en file, ou présent deux fois dans la même page de 100 annonces, fait rejeter la page entière et abandonner le mot-clé. Depuis le 2026-04-09, chaque passage n'en garde qu'un ou deux, sauf trois passages de juillet 2026 qui n'en gardent aucun (cause inconnue) ; … » et « La page Admin affiche 63 des 64 passages tronqués du 2026-08-18 au 2026-10-20 en « success » sans erreur. »
  - Corrigée : section, filtre du scan (doublon dans la page, trois passages de juillet sans mot-clé) et page Admin (« 63 des 64 passages ») — `grep -c -F 'sauf trois passages de juillet 2026' audit-base.md` → `1`.

- **E8 — « surtout des conversions en liquidation », et le renvoi « R2, R20 »** (faible).
  - Où : section, composition, « 667 à 1467 procédures par mois d'avril à juillet 2026, surtout des conversions en liquidation (copie de prod) — R2, R20 ».
  - Faux : les preuves disent « surtout des liquidations » (catégorie de l'app), sans nature : le fait n'avait pas de preuve. Mesuré : sur 4588, 2112 conversions en liquidation (46.0 %), 1607 clôtures (35.0 %), 412 ouvertures, 40 plans : une pluralité, pas une majorité. Et R20 ne vise que les cibles qualifiées avant la règle « annonce la plus récente » : 1240 de ces procédures (27.0 %) sont d'entreprises synchronisées après le 2026-04-08 à 18:26:34 UTC (arrivée de la règle sur `main`), que seule R89 reprendrait.
  - Preuve : NAT (dev, 13:36:46 UTC) → `L autre 381 · cloture 1607 · conversion 2112 · ouverture 398 · plan 12 · R autre 34 · ouverture 13 · plan 14 · S autre 2 · ouverture 1 · plan 14 · total 4588` ; R20 (dev, 13:47:48 UTC) → `synchronisée avant 3348 procédures (3260 entreprises) · après 1240 (1232) · total 4588 (4492), dont 4577 de cibles`.
  - Correction : « … 667 à 1467 procédures par mois d'avril à juillet 2026, dont 46.0 % de conversions en liquidation et 35.0 % de clôtures (copie de prod) — R2 ; R20 pour les entreprises synchronisées pour la dernière fois avant le 2026-04-08 (73.0 %), R89 pour les autres. »
  - Corrigée : section, « dont 46.0 % de conversions en liquidation et 35.0 % de clôtures », R20 et R89 — `grep -c -F '46.0 % de conversions en liquidation' audit-base.md` → `1`.

- **E9 — « comptent 49314 cibles » et « sont en base »** (faible).
  - Où : section, « le tableau de bord, la carte, les Opportunités, leurs exports et la Synthèse Cessions (badgée « Mesuré directement ») comptent 49314 cibles (prod), sans dire qu'en 2026-09 seuls 29.6 % des SIREN à procédure qualifiée du mois sont en base (prod, officiel) ».
  - Faux : seuls la tuile du tableau de bord et la Synthèse toutes années comptent toutes les cibles (en cache ; égal à PA3 supposé) ; la carte ne compte que les cibles à code postal, les Opportunités et leur export les entreprises scorées. Et 29.6 % rapporte 3537 entreprises portant une procédure de 2026-09 aux 11960 SIREN à procédure qualifiée : un SIREN peut être en base sans sa procédure du mois (2026-09 : 1262 liquidations à SIREN d'entreprises synchronisées avant la parution, PR1).
  - Preuve : `sed -n 231,236p app/Repository/AnalyticsRepository.php` (`whereNotNull('companies.postal_code')`) ; `sed -n 252,258p app/Repository/CompanyRepository.php` (`whereHas('opportunityScore')` hors carte) ; `sed -n 833,836p app/Repository/CessionsRepository.php` ; `grep -P '^PR1\t2026-09\tL' database/audit/complement-population-a-rapprochement-prod.txt` → `… 5901 465 1262 0 0`.
  - Correction : « - Ce que l'utilisateur voit de faux : le tableau de bord et la Synthèse Cessions (badgée « Mesuré directement », toutes années) comptent les cibles, 49314 en prod à 10:55 UTC ; la carte (cibles à code postal), les Opportunités et leurs exports (entreprises scorées) reposent sur elles. Aucun ne dit qu'en 2026-09 seules 3537 entreprises de la base portent une procédure du mois, pour 11960 SIREN à procédure qualifiée publiée (29.6 %, prod, officiel). »
  - Corrigée : section, « Ce que l'utilisateur voit de faux », lecteurs distingués et 3537 entreprises pour 11960 SIREN — `grep -c -F 'seules 3537 entreprises de la base' audit-base.md` → `1`.

- **E10 — chiffres de dev non datés, et « pas le volume » appuyé sur la dev** (forme).
  - Où : section, fraîcheur, « en dev, 25 procédures du 2026-10-31 sont en base pour 1351 publiées (dev) » (et « Cibles en trop », corrigé en E2).
  - Faux : la règle d'écriture veut un chiffre de dev daté ; et « La date est à jour, pas le volume » a une preuve de prod (PR1, 2026-09) que la ligne ne cite pas. Des 25, 15 ne sont que chez l'entreprise au SIREN vide.
  - Preuve : `DEV "SELECT NOW(), a.date, COUNT(DISTINCT a.external_id), COUNT(DISTINCT IF(c.siren <> \"\", a.external_id, NULL)) FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id WHERE a.is_collective_procedure = 1 AND a.date >= \"2026-10-30\" AND SUBSTRING_INDEX(SUBSTRING_INDEX(a.content, \" | \", 2), \" | \", -1) LIKE \"Proc_dures collectives\" GROUP BY a.date"` → `2026-10-31 13:25:20 · 2026-10-30 30 10 · 2026-10-31 25 10` (relevé A : 25 à 11:31:14 UTC, Q7 (f)).
  - Correction : « La date est à jour, pas le volume : en 2026-09, l'app ne montre chez leur entreprise que 22.1 % des procédures publiées (prod, PR1) ; le volume de prod des derniers jours n'est pas mesuré ; en dev, le 2026-10-31 à 11:31 UTC (inchangé à 13:25 UTC), 25 procédures du 2026-10-31 sont en base, dont 15 seulement chez l'entreprise au SIREN vide, pour 1351 publiées. »
  - Corrigée : section, fraîcheur (22.1 % de prod, dev daté à 11:31 UTC, 15 seulement chez l'entreprise au SIREN vide) — `grep -c -F 'inchangé à 13:25 UTC' audit-base.md` → `1`.

- **E11 — précisions de forme** (forme).
  - « Un passage complet du scan fait tout entrer (100 % des annonces à SIREN du 2025-11-29 au 2025-12-17, copie de prod) » : en base, oui, mais 67.9 % seulement chez leur entreprise à `is_collective_procedure = 1` (14.6 % en `other`, 17.5 % seulement chez l'entreprise au SIREN vide) — `awk -F'\t' '$1 == "F1" && $2 >= "2025-11-29" && $2 <= "2025-12-17" { o += $4; s += $5; l += $6; t += $7; v += $8 } END { a = o - s; print a, l, t, v }' S/f1.out` → `10897 7396 1591 1908`. Texte : « Un passage complet du scan fait entrer en base toutes les annonces à SIREN (du 2025-11-29 au 2025-12-17, copie de prod), dont 67.9 % chez leur entreprise, le reste en `other` ou chez l'entreprise au SIREN vide ; ».
  - « et pour 1.1 et 0.6 % en 2026-08 et 2026-09 » suit « 18.1 % des annonces à SIREN » : ce sont des parts de l'officiel (94 sur 8788, 85 sur 15430). Texte : « et pour 1.1 et 0.6 % de l'officiel en 2026-08 et 2026-09 ».
  - « mis en file » : terme non expliqué à sa première occurrence ; texte : « un SIREN déjà mis en file (liste des SIREN à synchroniser du passage) ».
  - Phrases longues : les lignes des colonnes du tableau (499) et de la cause 2 (533) font chacune environ 1100 caractères ; les couper, comme le demandait la relecture D1c (F2) : colonnes de prod, puis une phrase pour `lues` et `jamais lues` ; cause 2 en une phrase par période (a), (b), (c) — `awk '/^## /{f=($0 ~ /^## Population A/)} f { print NR": "length($0) }' audit-base.md`.
  - Corrigée : section, « dont 67.9 % chez leur entreprise », « de l'officiel en 2026-08 et 2026-09 », « mis en file » expliqué ; colonnes et cause 2 coupées en points (cause 2, 2a, 2b, 2c) — `grep -c -F 'dont 67.9 % chez leur entreprise' audit-base.md` → `1`.

- **E12 — preuves, Q8 (d) : « à une près »** (faible).
  - Où : preuves, Q8 (d), « un passage complet fait tout entrer (100 % des annonces à SIREN des périodes C et F, à une près) ».
  - Faux : la période C en manque deux (1 jamais lue, 1 qualifiée absente malgré une synchronisation postérieure), la période F une.
  - Preuve : `awk -f S/scripts/f1_periodes.awk S/f1.out` → `C … 11733 836 10895 7396 1 0 0 1 0 100.0` · `F … 7089 451 6637 5420 0 0 0 1 0 100.0`.
  - Correction : « (100 % des annonces à SIREN des périodes C et F, à deux près pour C et une pour F) ».
  - Corrigée : preuves, Q8 (d), « à deux près pour C et une pour F » — `grep -c -F 'à deux près pour C et une pour F' database/audit/preuves/population-a.md` → `3` (Q8 (d), la relecture et cette ligne).

- **E13 — preuves, Q4 : liste des lecteurs incomplète** (faible ; elle sert le Q10 de R91).
  - Où : preuves, Q4, « Lecteurs des cibles et de leurs procédures, les mêmes chez A et B ».
  - Faux : manquent l'Analyse sectorielle (`CessionsRepository.php:184`), la liste Entreprises du module Cessions (`:1612`, `EntreprisesController.php:67`, `:157`, `StatsController.php:240`), la tuile « Liquidations » du tableau de bord, qui lit `health_status` de toutes les entreprises (`CompanyRepository.php:56`), le « Taux de qualification » (`Dashboard.tsx:290-294`), la garde du score reprise (`OpportunityScorer.php:35`), l'ordre du widget (`CompanyLookupController.php:162`), les statistiques du scan (`ScanBodaccCommand.php:117`, `:236-238`) et les enrichissements manuels par cible (`EnrichFromInfogreffeCommand.php:28`, `InfogreffeService.php:145`, `EnrichCompaniesInpiCommand.php:57`, `LegifranceService.php:216`).
  - Preuve : `git grep -n -E "is_target" -- app resources/js` (sortie : les lignes ci-dessus, absentes de la commande de Q4, limitée à quelques dossiers).
  - Correction : ajouter ces lecteurs à la liste de Q4.
  - Corrigée : preuves, Q4, lecteurs ajoutés — `git grep -n -E "is_target" -- app/Repository/CessionsRepository.php app/Services/Scoring/OpportunityScorer.php app/Http/Controllers/Company/CompanyLookupController.php app/Console/Commands/ScanBodaccCommand.php` (2026-10-31 vers 14:05 UTC) → `CessionsRepository.php:184`, `:1612`, `OpportunityScorer.php:35`, `CompanyLookupController.php:162`, `ScanBodaccCommand.php:117`, `:236`, parmi d'autres.

- **E14 — preuves, Q8 (g) : préalables de N1 et N3** (faible).
  - Où : preuves, Q8 (g), N1 « Préalables : R1 …, R2 ; R9 si l'on veut garder les actes rejetés » ; N3 « Préalables supposés : R9 et R13 (la dernière annonce gardée doit être la dernière publiée), R20 ».
  - Faux : pour N3, R9 n'est pas un préalable de la règle (`qualifyFromBodacc()` lit toutes les annonces rendues, gardées ou non, et saute celles sans mot-clé), et manquent R19 (même fonction), R2 et R1 ; pour N1, manquent R21, R19, R91, R27 et un test de la réponse BODACC (aucune réparation ne le porte).
  - Preuve : `sed -n 55,93p app/Services/Company/CompanyQualifier.php` (`continue` sans mot-clé, `break` au premier) ; Q10 ci-dessus.
  - Correction : préalables de N1 et N3 repris de Q10.
  - Corrigée : preuves, Q8 (g), préalables de N1 et N3 renvoyés à Q10 — `grep -c -F 'Corrigé par la relecture, E14' database/audit/preuves/population-a.md` → `2` (cette ligne comprise) ; `grep -c -F 'E2 et E14' database/audit/preuves/population-a.md` → `2` (cette ligne comprise).

Points vérifiés sans erreur :

- Critères d'acceptation sur la section et les preuves : section `1`, mois `24`, sortie du complément `1`, lecture seule `1`, compléments `OK 2`, fichier de preuves présent, comptes officiels `26`, mois sans annonce et fraîcheur `2`, ligne Preuves `1`, R1, R2 et R9 `3` (commandes du ticket, relancées le 2026-10-31 avant 13:20 UTC) ; celui du verdict validé reste à dater.
- Les 24 lignes du tableau égalent PA1 et l'officiel sur les dix premières colonnes (0 écart), et les totaux 93421, 397172, 94424, 6650, 5647, 27283, 20513, 59, 73956, 23.5 % et 18.6 % (script de relecture sur `complement-population-a-prod.txt` et Q7 (a)).
- Les 24 comptes officiels, relus le 2026-10-31 de 13:24:22 à 13:24:27 UTC, sont identiques à Q7 (a) (total 397172).
- Les colonnes `lues` et `jamais lues` égalent F1 (2024-10 à 2026-07) et PR1 (2026-08 : 1492 et 70.0 % ; 2026-09 : 3412 et 65.1 %).
- Décomposition F1 sur 22 mois (372954, 25839, 55149, 4893, 5116, 275415 dont 264180, 4072 et 7163, 6430, 13, 99, 51507) : `awk` sur `S/f1.out`, somme égale à l'officiel.
- PR1 : jamais lues 6154 et 10051, R9 seule 94 et 85, R13 ou autre 1 et 1, liquidations lues à 10.0 et 14.5 %, redressements à 81.5 et 93.8 %.
- Périodes A à I et les chiffres de la cause 2 : 177233, 46598 (12419 + 10487 + 22735 + 957), 82.4 % (51583 sur 62622).
- `(procédure collective)` rend 4751 procédures sur 4751 la semaine du 2026-09-21 (4758 toutes familles), relu vers 13:25 UTC.
- Passages du 2026-08-18 au 2026-10-20 : `passages 64 un_mot_cle 49 deux_mots_cles 15 avec_liquidation 12`.
- Aucun passage en février 2026 : ni PA4 ni M3 n'ont de ligne 2026-02.
- Fraîcheur : PA2, et la dernière procédure officielle (`2026-10-31`, `record_timestamp` 05:03:00 UTC, relue entre 13:35 et 13:45 UTC).
- Cause 1 : 27502 sur 397172 (6.9 %) ; cause 3 : 74847 (18.8 %), 1.7 %, 18.1 % ; cause 4 : 1.4, 5.0 et 5.4 % ; cause 5 : 13, 1 et 1.
- Composition : 2.1 à 6.8 % des liquidations et 76.3 à 78.8 % des redressements lus (mai à juillet 2026), 667, 1101, 1353 et 1467 (`awk -f S/scripts/f1_categories.awk S/f1.out`).
- Doublons : 59 lignes ; les heures de PM2 sont en UTC (mêmes valeurs en prod et en dev, serveur de dev en UTC).
- Code : cinq mots-clés de `PROCEDURE_KEYWORDS`, `upsert(…, [])` changé en `INSERT` (`Builder.php:4296-4297`), fenêtre `now()->subDays(7)`, `--deep` de 30 jours, cron à 11:00 Paris, 10000 au plus par recherche (refus HTTP 400 relu).
- Numérotation : R88 est le dernier numéro de `reparations.md` ; R89, R90 et R91 sont N1, N2 et N3.
- Forme : aucun intertitre `### `, aucun séparateur de milliers, chaque heure avec son fuseau.

Avis sur le verdict : « incomplète » est solidement soutenu. Aucun mois n'atteint l'officiel : `jamais lues` va de 65.1 à 86.1 %, hors les trois mois de passages complets (2025-12 : 40.6 %, 2026-03 : 5.4 %, 2026-04 : 57.9 %). Les causes sont chiffrées et prouvées en prod pour 2026-08 et 2026-09. La raison doit être corrigée (E1, E4) : « rien avant le 2025-11-04 » est faux tel qu'écrit, et le chiffre du verdict doit être celui que l'app montre (22.1 % en 2026-09), pas celui que la base tient (27.5 %). À trancher avec l'utilisateur : ajouter que la population A compte aussi des cibles qui n'en sont plus (20.8 à 26.9 % des cibles de dev, R91, E2), ce qui touche son exactitude plus que sa complétude.

Réponse de l'utilisateur, le 2026-10-31, à la proposition du verdict « incomplète » et à la question d'y ajouter les cibles closes (R91), option recommandée : « fait ce qui est le mieux ». Verdict validé, avec les cibles closes (`audit-base.md`, ligne `- Verdict :` de la section « Population A »).
