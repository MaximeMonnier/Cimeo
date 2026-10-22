# bodacc_sync_queue

Preuves fusionnées des relevés A et B (#288, étape 3 de `database/audit/METHODE.md`), 2026-10-20.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT` et `SHOW` seulement ; `--default-character-set=utf8mb4` ajouté devant `-uroot`
quand la sortie a des accents). Prod = `database/audit/mesures-prod-2026-10-20.txt`. Journal =
`storage/logs/laravel.log` de dev, du 2026-08-24 au 2026-10-20. Heures en UTC, sauf « Paris ».
Aucun SIREN n'est recopié ici.

## Q1 — Schéma

- Colonnes, index et clé étrangère (dev) : `status` ENUM de trois valeurs, `pending` par défaut ;
  `attempts` à 0 par défaut ; index unique `(scan_history_id, siren)` ; index
  `(scan_history_id, status)` ; clé étrangère vers `scan_histories` avec `ON DELETE CASCADE` ;
  compteur `AUTO_INCREMENT=128038`.
  `echo "SHOW CREATE TABLE bodacc_sync_queue\G" | $DB`
  ```
  `scan_history_id` bigint unsigned NOT NULL,
  `siren` varchar(9) … NOT NULL,
  `keyword` varchar(100) … DEFAULT NULL,
  `status` enum('pending','processed','failed') … NOT NULL DEFAULT 'pending',
  `attempts` tinyint unsigned NOT NULL DEFAULT '0',
  `error_message` text …,
  `processed_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `bodacc_sync_queue_scan_history_id_siren_unique` (`scan_history_id`,`siren`),
  KEY `bodacc_sync_queue_scan_history_id_status_index` (`scan_history_id`,`status`),
  CONSTRAINT `bodacc_sync_queue_scan_history_id_foreign` FOREIGN KEY (`scan_history_id`) REFERENCES `scan_histories` (`id`) ON DELETE CASCADE
  ) ENGINE=InnoDB AUTO_INCREMENT=128038
  ```
- Une seule migration, jamais modifiée, inscrite au lot 21 en dev.
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2026_04_07_000001_create_bodacc_sync_queue_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%sync_queue%';" | $DB`
  ```
  6d7ffba 2026-04-07
  2026_04_07_000001_create_bodacc_sync_queue_table	21
  ```
- Schéma de prod non lu (supposé identique : la table de dev vient d'une restauration, Q7).

## Q2 — Modèle

- `app/Models/BodaccSyncQueue.php` : `$table` explicite ; `$fillable` = 7 colonnes ; `$casts` :
  `processed_at` en `datetime`, `attempts` en `integer` ; relation `scanHistory()` ; scopes
  `pending()` et `forScan()`. Ni `SoftDeletes` ni `booted()`. La relation n'est appelée nulle part.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/BodaccSyncQueue.php` ;
  `git grep -n -e '->scanHistory' -e "'scanHistory'" -- app resources routes`
  ```
  'processed_at' => 'datetime',
  'attempts'     => 'integer',
  public function scanHistory(): BelongsTo
  return $query->where('status', 'pending');
  return $query->where('scan_history_id', $scanHistoryId);
  (vide)
  ```
- Le code n'écrit que des valeurs de l'ENUM ; `keyword` ne prend que les cinq mots-clés de
  `BodaccScanner::PROCEDURE_KEYWORDS`, dans cet ordre de parcours.
  `grep -n -E "'status' +=> '[a-z]+'" app/Services/Bodacc/BodaccScanner.php app/Console/Commands/ScanBodaccCommand.php` ;
  `sed -n 16,22p app/Services/Bodacc/BodaccScanner.php`
  ```
  BodaccScanner.php:118: 'status' => 'pending',
  ScanBodaccCommand.php:42: 'status' => 'success',     (écriture de scan_histories)
  ScanBodaccCommand.php:122: 'status'       => 'processed',
  ScanBodaccCommand.php:149: 'status'       => 'processed',
  ScanBodaccCommand.php:203: 'status'        => 'failed',   (écriture de scan_histories)
  ScanBodaccCommand.php:251: 'status'        => 'failed',
  'liquidation', 'redressement', 'sauvegarde', 'procédure collective', 'jugement',
  ```
- L'écriture `upsert($toInsert, ['scan_history_id', 'siren'], [])` est, dans Laravel 12.39, un
  `INSERT` simple, sans `IGNORE` ; la même version était en place au commit de création.
  Le commentaire du code et l'ADR-003 décrivent un dédoublonnage que le code ne fait pas.
  `sed -n 3971,3976p vendor/laravel/framework/src/Illuminate/Database/Query/Builder.php` ;
  `grep -A1 '"name": "laravel/framework"' composer.lock | grep version` ;
  `git show 6d7ffba:composer.lock | grep -A1 '"name": "laravel/framework"' | grep version` ;
  `sed -n 52,54p app/Services/Bodacc/BodaccScanner.php` ; `sed -n 89,90p DECISIONS.md`
  ```
  public function upsert(array $values, array|string $uniqueBy, ?array $update = null)
  { if (empty($values)) { return 0; } elseif ($update === []) { return (int) $this->insert($values); }
  "version": "v12.39.0",
  "version": "v12.39.0",
  * est immédiatement upsertée en BDD puis abandonnée. La déduplication inter-keywords
  * est garantie par la contrainte unique (scan_history_id, siren) via INSERT IGNORE
  * (upsert avec colonnes vides).
  1. `BodaccScanner::scanAndQueue()` pagine l'API BODACC et écrit chaque page en staging ; l'index
     unique `(scan_history_id, siren)` dédoublonne entre mots-clés ;
  ```

## Q3 — Écrivains

- Le code lu est celui de la prod (même preuve que `bodacc_scan_jobs.md`, Q3 : repère
  `deploy-20261016-124839` = `origin/main` = `19cd09a`, aucun commit de `preprod` postérieur sur
  ces fichiers ; supposé : références locales à jour).
- W1 — phase 1 de `bodacc:scan` : `BodaccScanner::searchByKeywordAndQueue()` interroge
  `annonces-commerciales` par mot-clé (`(<mot-clé>) AND dateparution >= <J − jours>`), 100 par
  page ; chaque page part en un `INSERT` multi-lignes de `scan_history_id`, `siren`, `keyword`,
  `status 'pending'`, `attempts 0`, `created_at`, `updated_at`, avec un `$now` pris une fois par
  mot-clé.
  `sed -n '77,80p;85p;110,133p' app/Services/Bodacc/BodaccScanner.php`
  ```
  $searchQuery = "({$keyword}) AND dateparution >= {$startDate}";
  $now = now();
  $toInsert[] = [ 'scan_history_id' => $scanHistoryId, 'siren' => $siren, 'keyword' => $keyword,
                  'status' => 'pending', 'attempts' => 0, 'created_at' => $now, 'updated_at' => $now, ];
  DB::table('bodacc_sync_queue')->upsert( $toInsert, ['scan_history_id', 'siren'], [] // aucune colonne à écraser en cas de doublon
  ```
- Le SIREN est le premier champ `registre`, `numeroImmatriculation` ou `siren` qui a au moins
  9 chiffres. La pagination s'arrête sur une page incomplète, à `start ≥ nhits`, au-delà de
  `services.bodacc.max_records_per_scan` (10000), sur une réponse HTTP non `successful()`
  (avertissement), ou sur toute exception : le `catch` journalise et abandonne le mot-clé.
  `sed -n '34,41p;98,103p;144,153p;159,165p' app/Services/Bodacc/BodaccScanner.php` ;
  `grep -n max_records_per_scan config/services.php`
  ```
  $possibleFields = ['registre', 'numeroImmatriculation', 'siren'];
  if (strlen($value) >= 9) { return substr($value, 0, 9);
  if (! $response->successful()) { Log::warning("BODACC API error: HTTP … break;
  $hasMoreResults = \count($records) === $rows && $start < $nhits;
  if ($start > config('services.bodacc.max_records_per_scan', 10000)) { … break;
  } catch (\Throwable $e) { Log::error('Erreur lors du scanAndQueue BODACC', [
  39:        'max_records_per_scan' => env('BODACC_MAX_RECORDS', 10000),
  ```
- Un SIREN déjà inscrit pour ce scan, ou présent deux fois dans la même page, fait échouer tout
  l'`INSERT` de la page (erreur 1062) ; le `catch` arrête alors le mot-clé entier. Preuves : Q2
  (`INSERT` simple), Q8 (journal).
- W2 — phase 2 : chaque SIREN synchronisé passe `processed`, `attempts + 1`, `processed_at` ; en
  cas de 429, pause de 60 s et un seul nouvel essai.
  `sed -n '121,125p;137,152p' app/Console/Commands/ScanBodaccCommand.php`
  ```
  $entry->update([ 'status' => 'processed', 'attempts' => $entry->attempts + 1, 'processed_at' => now(), ]);
  if (str_contains($e->getMessage(), '429') || str_contains($e->getMessage(), 'Too Many Requests')) {
      sleep(60);
      $company = $synchronizer->sync($siren);
  ```
- W3 — `markFailed()` : `failed`, `attempts + 1`, `error_message` (500 caractères), `processed_at`,
  sur toute erreur de synchronisation (connexion, autre erreur, ou second échec après 429).
  `sed -n '131p;155p;162p;248,255p' app/Console/Commands/ScanBodaccCommand.php`
  ```
  $this->markFailed($entry, $e->getMessage());
  $this->markFailed($entry, $retryError->getMessage());
  $this->markFailed($entry, $e->getMessage());
  private function markFailed(BodaccSyncQueue $entry, string $message): void
      'status' => 'failed', 'attempts' => $entry->attempts + 1, 'error_message' => mb_substr($message, 0, 500), 'processed_at' => now(),
  ```
- W4 — la suppression en cascade depuis `scan_histories` ; aucun code ne supprime de ligne de
  `scan_histories` ni de la file.
  `git grep -n -i -E "(delete from|truncate( table)?)\s+\`?(bodacc_sync_queue|scan_histories)" -- app bootstrap routes database config` ;
  `git grep -n -E "Prunable|MassPrunable|model:prune" -- app bootstrap config routes`
  ```
  (vide)
  (vide)
  ```
- Déclencheur : cron `bodacc:scan` à 11:00 Paris, `withoutOverlapping()` (verrou de 1440 min par
  défaut), `runInBackground()` ; à la main, options `--days`, `--deep`, `--limit`.
  `docker compose exec -T app php artisan schedule:list | grep "bodacc:scan "` ;
  `sed -n 219,223p bootstrap/app.php` ;
  `grep -n "function withoutOverlapping" vendor/laravel/framework/src/Illuminate/Console/Scheduling/ManagesAttributes.php`
  ```
  0    11 * * *  php artisan bodacc:scan
  $schedule->command('bodacc:scan') ->dailyAt('11:00') ->timezone('Europe/Paris') ->withoutOverlapping() ->runInBackground()
  145:    public function withoutOverlapping($expiresAt = 1440)
  ```
- Aucun autre écrivain : seuls le scanner et la commande écrivent la table ; la migration de
  `sirene_entreprises` ne la cite qu'en commentaire.
  `git grep -n -E "bodacc_sync_queue|BodaccSyncQueue" -- app bootstrap routes database/migrations database/seeders | cut -d: -f1 | sort | uniq -c` ;
  `sed -n 24p database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php`
  ```
  4 app/Console/Commands/ScanBodaccCommand.php
  2 app/Models/BodaccSyncQueue.php
  2 app/Services/AdminStatusService.php
  3 app/Services/Bodacc/BodaccScanner.php
  2 database/migrations/2026_04_07_000001_create_bodacc_sync_queue_table.php
  1 database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php
   * `bodacc_sync_queue`, ADR-003). Le staging est conservé entre deux imports : il permet de rebâtir
  ```

## Q4 — Lecteurs

- R1 — `scanAndQueue()` compte les lignes `pending` du scan : ce compte devient
  `scan_histories.sirens_detected`.
  `sed -n 68p app/Services/Bodacc/BodaccScanner.php` ; `sed -n '50p;52p' app/Console/Commands/ScanBodaccCommand.php`
  ```
  return BodaccSyncQueue::forScan($scanHistoryId)->pending()->count();
  $uniqueSirens = $scanner->scanAndQueue($days, $scanHistory->id);
  $scanHistory->update(['sirens_detected' => $uniqueSirens]);
  ```
- R2 — la phase 2 relit les lignes `pending` du seul scan courant, par lots de 50, et appelle
  `CompanySynchronizer::sync()`, qui écrit `companies` (`withTrashed()->updateOrCreate`,
  `restore()`) et `bodacc_announcements`. La requête `$query` de la ligne 68 n'est jamais utilisée.
  `sed -n '88,93p;114p' app/Console/Commands/ScanBodaccCommand.php` ;
  `grep -n -E '\$query\b' app/Console/Commands/ScanBodaccCommand.php` ;
  `grep -n -E "upsertFromDto" app/Services/Company/CompanySynchronizer.php` ;
  `grep -n -E "function upsertFromDto|withTrashed\(\)|->restore\(|bodaccAnnouncements\(\)->updateOrCreate" app/Repository/CompanyRepository.php`
  ```
  $chunkQuery = BodaccSyncQueue::forScan($scanHistory->id)->pending();
  $chunkQuery->chunkById(50, function ($chunk) use (
  $company = $synchronizer->sync($siren);
  68:            $query = BodaccSyncQueue::forScan($scanHistory->id)->pending();
  23:        return $this->repository->upsertFromDto($dto);
  599:    public function upsertFromDto(CompanyDto $dto): Company
  602:        $company = Company::withTrashed()->updateOrCreate(
  621:            $company->restore();
  642:            $company->bodaccAnnouncements()->updateOrCreate(
  ```
- R3 — Admin compte les lignes (`fetchTableCounts()`, cache `admin.status.aggregates` de 600 s
  réchauffé toutes les 4 min) pour la tuile « File de sync BODACC→SIRENE ».
  `sed -n '156p;200p' app/Services/AdminStatusService.php`
  ```
  UNION ALL SELECT 'bodacc_sync_queue',   COUNT(*) FROM bodacc_sync_queue
  ['table' => 'bodacc_sync_queue',  'label' => 'File de sync BODACC→SIRENE',  'count' => …
  ```
- `keyword`, `error_message` et `processed_at` ne sont lus par aucun code ; `attempts` n'est lu
  que pour écrire `attempts + 1`. Aucune page, prop ni export ne lit la table ; l'ADR-003 propose
  de suivre un scan par une requête SQL à la main.
  `git grep -n -E "(->|\[')(keyword|attempts|error_message|processed_at)\b" -- app resources/js | grep -i -E "sync|queue|entry"` ;
  `sed -n 101,102p DECISIONS.md`
  ```
  app/Console/Commands/ScanBodaccCommand.php:123: 'attempts' => $entry->attempts + 1,
  app/Console/Commands/ScanBodaccCommand.php:150: 'attempts' => $entry->attempts + 1,
  app/Console/Commands/ScanBodaccCommand.php:252: 'attempts' => $entry->attempts + 1,
  pour analyse ; l'avancement d'un scan se lit en SQL
  (`SELECT status, COUNT(*) FROM bodacc_sync_queue WHERE scan_history_id = … GROUP BY status`).
  ```

## Q5 — Fraîcheur

- Écrite une fois par jour, à 11:00 Paris (Q3). Une ligne n'est relue que pendant le scan qui l'a
  créée (`forScan` du scan courant, Q4 R2) : une ligne `failed` n'est jamais retentée, une ligne
  `pending` d'un scan interrompu ou borné par `--limit` n'est jamais reprise.
- Prod : aucune ligne `pending` (supposé, déduit : `processed_at` est renseigné sur les 96278
  lignes, et seuls W2 et W3 l'écrivent, avec `processed` ou `failed`).
  `grep -n '^bodacc_sync_queue' database/audit/mesures-prod-2026-10-20.txt`
  ```
  5:bodacc_sync_queue {"lignes":96278,… "processed_at":96278 …}
  ```
- Aucune purge (Q3, W4). Croissance (prod) : 96278 lignes du 2026-04-09 au 2026-10-19, soit
  194 jours et 496 lignes par jour en moyenne. Après la restauration, 554 lignes par scan
  (supposé : lignes communes identiques en prod, Q7). (Confirmé le soir : 35139 lignes pour
  64 passages jusqu'au 2026-10-20, 549 par passage ; M6, M8, M9, dernière section.)
- Seul le compte d'Admin passe par un cache (Q4 R3).

## Q6 — Historique

- `6d7ffba` (2026-04-07) crée ensemble la table, le modèle et l'`upsert(…, [])` ; il arrive sur
  `main` le 2026-04-08 à 20:26 +0200 (`565f676`). Premières lignes le 2026-04-09 09:00:01, en dev
  comme en prod.
  `git show --stat --format='%h %ad' --date=short 6d7ffba | grep -E "BodaccScanner|BodaccSyncQueue|sync_queue"` ;
  `git merge-base --is-ancestor 6d7ffba 565f676 && echo oui` ; `git merge-base --is-ancestor 6d7ffba '565f676^1' || echo non` ;
  `echo "SELECT MIN(created_at) FROM bodacc_sync_queue;" | $DB`
  ```
  app/Models/BodaccSyncQueue.php, app/Services/Bodacc/BodaccScanner.php, database/migrations/2026_04_07_000001_create_bodacc_sync_queue_table.php
  oui
  non
  2026-04-09 09:00:01   (prod : "created_at":["2026-04-09 09:00:01", …])
  ```
- L'écriture n'a jamais changé depuis : les commits suivants du scanner ne font que formater
  (`4237e98`), retirer l'ancien scan en mémoire et `ScanBodaccProceduresJob` (`8382b40`), qui ne
  citait aucune de ces tables, et retoucher un commentaire (`0561655`).
  `git log --format='%h %ad %s' --date=short -- app/Services/Bodacc/BodaccScanner.php | head -4` ;
  `git log --format='%h' -S'[] // aucune colonne' -- app/Services/Bodacc/BodaccScanner.php` ;
  `git log --format='%h' -G'upsert\(' -- app/Services/Bodacc/BodaccScanner.php` ;
  `git show '8382b40^:app/Jobs/ScanBodaccProceduresJob.php' | grep -c -E "ScanHistory|BodaccSyncQueue|scan_histories|sync_queue|BodaccScanJob"`
  ```
  0561655 2026-10-08 docs(bodacc): recouper le commentaire de scanAndQueue
  8382b40 2026-10-08 refactor(bodacc): supprimer l'ancien scan en mémoire, son job et ses quatre méthodes
  4237e98 2026-10-07 refactor(php): formater avec Pint les dix fichiers PHP de la phase S
  6d7ffba 2026-04-07 refacto: methode de scan du bodacc revu de la mémoir pour une meilleur gestion
  6d7ffba
  6d7ffba
  0
  ```
- Avant `6d7ffba`, l'ancien scan gardait les SIREN en mémoire et les dédoublonnait à la fin :
  aucune ligne de file pour les scans 1 à 72.
  `git show '6d7ffba^:app/Services/Bodacc/BodaccScanner.php' | grep -n "unique()"` ;
  `echo "SELECT MIN(scan_history_id) FROM bodacc_sync_queue;" | $DB`
  ```
  44:        return $results->unique();
  73
  ```

## Q7 — Mesures de prod

- Prod : 96278 lignes, 17,55 Mo ; `keyword` 96278, `error_message` 55, `processed_at` 96278 ;
  `created_at` du 2026-04-09 09:00:01 au 2026-10-19 09:00:22, `processed_at` jusqu'au
  2026-10-19 09:30:27.
  `grep -n '^bodacc_sync_queue' database/audit/mesures-prod-2026-10-20.txt`
  ```
  5:bodacc_sync_queue {"lignes":96278,"taille_mo":17.55,"colonnes":{… "keyword":96278,"status":96278,"attempts":96278,"error_message":55,"processed_at":96278 …},
  "dates":{"processed_at":["2026-04-09 09:00:12","2026-10-19 09:30:27"],"created_at":["2026-04-09 09:00:01","2026-10-19 09:00:22"],…}
  ```
- La table de dev a été recréée par la restauration du 2026-08-17 à 15:07:22 (voir
  `bodacc_scan_jobs.md`, Q7). 61356 lignes sont antérieures (scans 73 à 202), 6948 postérieures.
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'bodacc_sync_queue';" | $DB` ;
  `echo "SELECT IF(created_at < '2026-08-17 15:00', 'avant', 'apres') p, COUNT(*), MIN(scan_history_id), MAX(scan_history_id) FROM bodacc_sync_queue GROUP BY p;" | $DB`
  ```
  2026-08-17 15:07:22
  apres	6948	203	219
  avant	61356	73	202
  ```
- Supposé : les 61356 lignes communes sont identiques en prod (même premier `created_at` et même
  premier `processed_at` à la seconde, `2026-04-09 09:00:01` et `09:00:12` ; aucune comparaison
  ligne à ligne). D'où, en prod après la restauration, 96278 − 61356 = 34922 lignes pour 63 scans.
  (Levé le soir : empreinte M9 identique, mêmes mots-clés M7, mêmes identifiants M6 ; dernière
  section.)
- Dev : 68304 lignes sur 144 scans ; `processed` 68263, `failed` 41, `pending` 0 ; `attempts`
  vaut 1 partout.
  `echo "SELECT COUNT(*), COUNT(DISTINCT scan_history_id), SUM(status='processed'), SUM(status='failed'), SUM(status='pending'), MIN(attempts), MAX(attempts) FROM bodacc_sync_queue;" | $DB`
  ```
  68304	144	68263	41	0	1	1
  ```
- Non mesuré en prod : mots-clés retenus par scan, identifiants consommés sans ligne, statut des
  55 lignes en erreur. (Corrigé le soir : mesurés par M5 à M8, dernière section.)

## Q8 — Fiabilité

- La file perd la plupart des annonces chaque jour depuis le 2026-04-09 : un mot-clé s'arrête à
  la première page qui contient un SIREN déjà inscrit. Journal de dev : 45 erreurs, toutes
  `1062 Duplicate entry`, sur 11 jours du 2026-09-28 au 2026-10-20 (un scan par jour, ids 209 à
  219), 4 mots-clés arrêtés par scan, 5 le 2026-10-09 ; 40 à `start=0`. Chaque scan finit pourtant
  en succès.
  `grep -c 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log` ;
  `grep 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log | grep -c 'Duplicate entry'` ;
  `grep 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log | cut -c2-11 | sort | uniq -c` ;
  `grep 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log | grep -o '"start":[0-9]*' | sort | uniq -c` ;
  `grep -c 'bodacc:scan COMPLETED' storage/logs/laravel.log` ; `grep -c 'bodacc:scan FAILED' storage/logs/laravel.log`
  ```
  45
  45
  4 2026-09-28 | 4 2026-09-29 | 4 2026-10-04 | 4 2026-10-06 | 4 2026-10-07 | 4 2026-10-08
  5 2026-10-09 | 4 2026-10-10 | 4 2026-10-12 | 4 2026-10-13 | 4 2026-10-20
  40 "start":0 | 3 "start":100 | 2 "start":200
  11
  0
  ```
- Exemple, scan 219 du 2026-10-20 : `liquidation` annonce 6128 résultats, en inscrit 100 puis
  échoue à `start=100` ; `redressement`, `procédure collective` et `jugement` échouent dès la
  première page ; `sauvegarde` inscrit 98 + 19. La file du scan garde 217 lignes, le
  `sirens_detected` du scan.
  `grep -E "^\[2026-10-20 09:0" storage/logs/laravel.log | grep scanAndQueue | sed -E "s/Duplicate entry '([0-9]+)-[0-9]+'.*/Duplicate entry '\1-…'/" | cut -c1-200` ;
  `echo "SELECT keyword, COUNT(*) FROM bodacc_sync_queue WHERE scan_history_id = 219 GROUP BY keyword; SELECT sirens_detected, errors, status FROM scan_histories WHERE id = 219;" | $DB`
  ```
  09:00:01 pagination {"keyword":"liquidation","start":0,"fetched":100,"total":6128,"inserted":100}
  09:00:03 ERROR {"keyword":"liquidation","start":100,"error":"SQLSTATE[23000]: … 1062 Duplicate entry '219-…'
  09:00:05 ERROR {"keyword":"redressement","start":0, … 1062 Duplicate entry
  09:00:06 pagination {"keyword":"sauvegarde","start":0,"fetched":100,"total":120,"inserted":98}
  09:00:07 pagination {"keyword":"sauvegarde","start":100,"fetched":20,"total":120,"inserted":19}
  09:00:09 ERROR {"keyword":"procédure collective","start":0, … 1062 Duplicate entry
  09:00:10 ERROR {"keyword":"jugement","start":0, … 1062 Duplicate entry
  liquidation	100 | sauvegarde	117
  217	0	success
  ```
- Les doublons viennent aussi de l'intérieur d'une page : sur les 45 `INSERT` rejetés (80 à 100
  lignes chacun), 16 contiennent 2 ou 4 fois le SIREN en double ; `liquidation`, premier mot-clé,
  échoue dès sa première page sur 7 scans (209 à 215). La commande n'affiche aucun SIREN :
  `grep 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log | perl -ne "/Duplicate entry '\d+-(\d+)'/ or next; \$s = \$1; \$n = () = /\b\$s\b/g; \$r = () = /\(0, \d{4}-\d{2}-\d{2} /g; print 'occurrences_dans_insert=', \$n - 1, ' lignes_insert=', \$r, \"\n\"" | sort | uniq -c` ;
  `grep 'Erreur lors du scanAndQueue BODACC' storage/logs/laravel.log | grep -c '"keyword":"liquidation","start":0,'`
  ```
  occurrences_dans_insert=1 : 29 INSERT (80 à 100 lignes)
  occurrences_dans_insert=2 : 14 INSERT (93 à 100 lignes)
  occurrences_dans_insert=4 :  2 INSERT (100 lignes)
  7
  ```
- Hors de la période du journal, les rejets se lisent dans les identifiants : 59559 identifiants
  consommés sans ligne en dev (premier id 101), dont 53804 avant la restauration, sur les 127
  scans qui ont des lignes. En mode `innodb_autoinc_lock_mode = 2`, un `INSERT` rejeté garde ses
  identifiants. Supposé (aucun code ne supprime de ligne, Q3 W4 ; suppression à la main non
  exclue) : ce sont des pages rejetées, au moins 596 (100 lignes au plus chacune).
  `echo "SELECT MIN(id), MAX(id), COUNT(*), MAX(id) - COUNT(*) FROM bodacc_sync_queue; SELECT IF(created_at < '2026-08-17 15:00', 'avant', 'apres') p, MIN(id), MAX(id), COUNT(*), MAX(id) - MIN(id) + 1 - COUNT(*), COUNT(DISTINCT scan_history_id) FROM bodacc_sync_queue GROUP BY p; SELECT @@innodb_autoinc_lock_mode;" | $DB`
  ```
  101	127863	68304	59559
  apres	115644	127863	6948	5272	17
  avant	101	115260	61356	53804	127
  2
  ```
- Effet sur le volume (dev) : les scans de 7 jours détectaient 5856 SIREN en moyenne avant la
  file (ids 1 à 72), 472 ensuite sur la période commune (ids 73 à 202), 409 après la restauration
  (ids 203 à 219) ; 6332 le 2026-04-08, 465 le 2026-04-09. Cumulés sur une semaine, 194 à 1824
  SIREN distincts mis en file (18 semaines complètes, du 2026-04-13 au 2026-08-16).
  `echo "SELECT CASE WHEN id <= 72 THEN 'a' WHEN id <= 202 THEN 'b' ELSE 'c' END p, COUNT(*), SUM(days_scanned = 7), ROUND(AVG(IF(days_scanned = 7, sirens_detected, NULL))) FROM scan_histories GROUP BY p ORDER BY p; SELECT id, DATE(created_at), sirens_detected FROM scan_histories WHERE id IN (72, 73);" | $DB` ;
  `echo "SELECT MIN(n), MAX(n), COUNT(*) FROM (SELECT YEARWEEK(created_at, 3) s, COUNT(DISTINCT siren) n FROM bodacc_sync_queue WHERE created_at >= '2026-04-13' AND created_at < '2026-08-17' GROUP BY s) t;" | $DB`
  ```
  a	72	60	5856
  b	130	130	472
  c	17	17	409
  72	2026-04-08	6332
  73	2026-04-09	465
  194	1824	18
  ```
- `keyword` dit quel mot-clé a franchi le premier doublon, pas la nature de la procédure (dev) :
  128 scans ne gardent qu'un mot-clé, 16 en gardent deux (du 2026-04-10 au 2026-10-20).
  `echo "SELECT keyword, COUNT(*), COUNT(DISTINCT scan_history_id) FROM bodacc_sync_queue GROUP BY keyword ORDER BY 2 DESC; SELECT nb, COUNT(*), MIN(j), MAX(j) FROM (SELECT scan_history_id, DATE(MIN(created_at)) j, COUNT(DISTINCT keyword) nb FROM bodacc_sync_queue GROUP BY scan_history_id) t GROUP BY nb;" | $DB`
  ```
  redressement	60656	111
  liquidation	2700	16
  sauvegarde	2406	26
  jugement	1302	3
  procédure collective	1240	4
  1	128	2026-04-09	2026-10-09
  2	16	2026-04-10	2026-10-20
  ```
- `attempts` vaut 1 sur toutes les lignes (dev, Q7) : rien ne retente.
- Lignes en erreur : 55 `error_message` en prod (supposé = lignes `failed` : seul `markFailed()`
  écrit la colonne ; un message vide échapperait au compte). En dev, les 41 lignes `failed`
  viennent toutes du scan 98 du 2026-05-05 (`partial`, 41 erreurs), message « Syntax error » ;
  d'où, en prod, 14 lignes après la restauration (supposé : lignes communes identiques), de cause
  non mesurée.
  `echo "SELECT q.scan_history_id, DATE(q.created_at), LEFT(q.error_message, 30), COUNT(*), h.status, h.errors FROM bodacc_sync_queue q JOIN scan_histories h ON h.id = q.scan_history_id WHERE q.status = 'failed' GROUP BY 1, 2, 3, 5, 6;" | $DB`
  ```
  98	2026-05-05	Syntax error	41	partial	41
  ```
- `created_at` est le même pour toutes les lignes d'un même mot-clé dans un scan (dev : 160 dates
  distinctes pour 160 couples scan × mot-clé).
  `echo "SELECT COUNT(DISTINCT created_at), COUNT(DISTINCT scan_history_id, keyword), COUNT(DISTINCT scan_history_id, keyword, created_at) FROM bodacc_sync_queue;" | $DB`
  ```
  160	160	160
  ```

## Q9 — Conséquences

- La phase 2 ne synchronise que les SIREN en file : depuis le 2026-04-09, environ 472 par scan de
  7 jours contre 5856 avant (dev, période commune, Q8 ; supposé du même ordre en prod après la
  restauration, 554 lignes par scan, Q7). (Mesuré le soir en prod : 549 par passage du 2026-08-18
  au 2026-10-20, M8, dernière section.) Supposé, faute d'avoir suivi les lecteurs de
  `companies` : des entreprises en procédure collective manquent, ou sont mises à jour en retard,
  dans `companies` et `bodacc_announcements`, donc dans le Module Reprise. Indice en dev, non
  probant (d'autres chemins créent des entreprises) : entreprises `source = 'bodacc'` créées par
  mois.
  `echo "SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*) FROM companies WHERE source = 'bodacc' AND created_at >= '2026-01-01' GROUP BY m ORDER BY m;" | $DB`
  ```
  2026-03 24741 | 2026-04 7908 | 2026-05 2147 | 2026-06 2372 | 2026-07 2561 | 2026-08 1849 | 2026-09 998 | 2026-10 1119
  ```
- Le cron se termine en succès chaque jour (Q8 : 11 `COMPLETED`, 0 `FAILED` dans le journal), et
  le journal reçoit 4 à 5 lignes `ERROR` par scan.
- Admin n'affiche que le compte cumulé de la table, sans alerte (Q4 R3).

## Mesures de production du 2026-10-20 (soir)

Mesures M5 à M9 de `database/audit/complement-scan.sql`, en lecture seule. Prod :
`database/audit/complement-scan-prod.txt` (`$P`), écrit à 21:34 Paris. Dev : mêmes requêtes à
20:18 Paris, sortie `complement-scan-dev.txt` gardée hors dépôt (`$D`), recopiée ici. Le MySQL
de dev avait redémarré 12 s avant (voir `rcs_changes_2025.md`, dernière section).

- M5, statuts. Prod : 96495 lignes (96278 le matin, plus les 217 du passage du 2026-10-20), aucune
  `pending`, 96440 `processed`, 55 `failed`, 55 avec `error_message`, `attempts` de 1 à 1. Dev :
  68304, 0, 68263, 41, 41, 1, 1. Q5 (prod sans `pending`, supposé) est confirmé ; Q8 (les 55
  `error_message` sont les lignes `failed`, supposé) est confirmé par les comptes ; `attempts`
  vaut 1 en prod aussi : rien ne retente.
  `sed -n 33,34p $P` ; `sed -n 34p $D`
  ```
  lignes en_attente traitees en_echec avec_erreur tentatives_min tentatives_max
  96495 0 96440 55 55 1 1   (prod)
  68304 0 68263 41 41 1 1   (dev)
  ```
- M6, identifiants consommés sans ligne. Avant la restauration, prod = dev (ids 101 à 115260,
  61356 lignes, 53804 identifiants sans ligne, 127 scans). Après : prod 115644 à 174911, 35139
  lignes, 24129 sans ligne, 64 scans ; dev 115644 à 127863, 6948, 5272, 17. Aggravé en prod : les
  rejets continuent chaque jour, au moins 242 pages rejetées en 64 passages (100 lignes au plus
  par page), près de 4 par passage.
  `diff <(sed -n 35,36p $P) <(sed -n 35,36p $D)` ; `sed -n 37p $P` ; `sed -n 37p $D`
  ```
  (vide)
  0 115644 174911 35139 24129 64   (prod)
  0 115644 127863 6948 5272 17     (dev)
  ```
- M6, compteur de la table. Prod 175086 : 174 identifiants consommés après la dernière ligne
  (174911), par les pages rejetées à la fin du passage du 2026-10-20. Dev 127945 ce soir, contre
  128038 cet après-midi (Q1) : le MySQL de dev a redémarré à 18:18:09 UTC. Supposé (InnoDB, non
  rejoué) : au démarrage, le compteur repart du plus grand identifiant écrit dans une ligne, même
  annulée, et oublie ceux qu'un `INSERT` rejeté avait réservés sans les écrire ; il n'est pas
  remis à `MAX(id) + 1` (127864).
  `sed -n 38,39p $P` ; `sed -n 39p $D`
  ```
  compteur_file compteur_historique compteur_jobs compteur_rcs compteur_csv_imports
  175086 267 16 1 1   (prod)
  127945 220 16 0 0   (dev)
  ```
- M7, mots-clés sur toute la table. Prod : `liquidation` 13611 lignes sur 24 scans,
  `redressement` 75323 sur 136, `sauvegarde` 3709 sur 45, `procédure collective` 1414 sur 6,
  `jugement` 2438 sur 7, autre 0 ; dev : 2700/16, 60656/111, 2406/26, 1240/4, 1302/3, 0. Retirées
  les lignes postérieures à la restauration (M8), les deux bases ont, mot-clé par mot-clé, les
  mêmes lignes communes : 2100/12, 56041/103, 1913/21, 0/0, 1302/3.
  `sed -n 40,41p $P` ; `sed -n 41p $D`
  ```
  l_liquidation s_liquidation l_redressement s_redressement l_sauvegarde s_sauvegarde l_procedure_collective s_procedure_collective l_jugement s_jugement l_autre
  13611 24 75323 136 3709 45 1414 6 2438 7 0   (prod)
  2700 16 60656 111 2406 26 1240 4 1302 3 0    (dev)
  ```
- M8, par passage depuis la restauration. Prod : 64 passages (ids 203 à 266), un par jour du
  2026-08-18 au 2026-10-20 ; chacun garde un ou deux mots-clés sur cinq, jamais plus (49 un seul,
  15 deux) ; de 42 à 3011 SIREN, 549 en moyenne, 35139 au total ; `sirens_detected` égale le
  nombre de lignes de la file à chaque passage ; une seule erreur de synchronisation, au passage
  262 du 2026-10-16 (14 erreurs, `partial`). Dev : 17 passages, 13 à un mot-clé, 4 à deux, de 90 à
  1198 SIREN, 409 en moyenne. Les passages 203 à 208 sont identiques dans les deux bases, comme
  celui du 2026-10-20 (dev 219, prod 266 : 100 `liquidation` et 117 `sauvegarde`). Deux mots-clés
  restent : `sauvegarde` et `jugement` (211, 224 à 226), `liquidation` et `redressement` (256 à
  261), `liquidation` et `sauvegarde` (262 à 266).
  `awk -F'\t' 'NR>=43 && NR<=106 {k=0; for(i=7;i<=11;i++) if($i+0>0) k++; n[k]++; s+=$3; if(c==0||$3+0<min) min=$3+0; if($3+0>max) max=$3+0; if($3!=$6) d++; c++} END {print "passages", c, "un_mot_cle", n[1]+0, "deux", n[2]+0, "plus", n[3]+n[4]+n[5], "min", min, "max", max, "moyenne", int(s/c+0.5), "somme", s, "ecarts_siren_file", d+0}' $P` ;
  la même sur `$D`, lignes 43 à 59 ; `diff <(sed -n 42,48p $P) <(sed -n 42,48p $D)` ;
  `sed -n '102p;106p' $P` ; `sed -n 59p $D`
  ```
  passages 64 un_mot_cle 49 deux 15 plus 0 min 42 max 3011 moyenne 549 somme 35139 ecarts_siren_file 0
  dev passages 17 un 13 deux 4 min 90 max 1198 moyenne 409
  (vide)
  262 2026-10-16 1697 14 2 1697 1600 0 97 0 0   (prod)
  266 2026-10-20 217 0 1 217 100 0 117 0 0      (prod)
  219 2026-10-20 217 0 1 217 100 0 117 0 0      (dev)
  ```
  Q8 est confirmé et aggravé en prod : le défaut touche chacun des 64 passages depuis le
  2026-08-18. 549 SIREN par passage, contre 5856 par passage de 7 jours avant la file (ids 1 à 72,
  jusqu'au 2026-04-08, lignes communes) : environ un SIREN sur dix atteint la phase 2. M3
  (`scan_histories.md`, dernière section) montre la même rupture en prod, mois par mois. La cause
  (rejet 1062 de la page) reste prouvée par le code et le journal de dev ; le journal de prod n'a
  pas été lu.
- M9, empreinte des 61356 lignes antérieures à la restauration : identique (sommes des id et des
  SIREN, 41 `failed`, sommes des dates de création et de traitement). Le « supposé » de Q7 (lignes
  communes) est levé. Les 14 lignes `failed` postérieures en prod (55 − 41) sont donc celles du
  passage 262, seul passage à erreurs depuis le 2026-08-18 : chaque erreur de la phase 2 passe par
  `markFailed()`. Leur message n'est pas mesuré : cause inconnue.
  `diff <(sed -n 109,110p $P) <(sed -n 62,63p $D)` ; `grep -n -B1 'this->markFailed' app/Console/Commands/ScanBodaccCommand.php`
  ```
  (vide)
  130-                        $errors++;
  131:                        $this->markFailed($entry, $e->getMessage());
  154-                                $errors++;
  155:                                $this->markFailed($entry, $retryError->getMessage());
  161-                            $errors++;
  162:                            $this->markFailed($entry, $e->getMessage());
  ```
- Ajout (dev, lignes communes, donc valable en prod) : sur les 41 SIREN `failed` du passage 98,
  37 ont été synchronisés par un passage suivant, la fenêtre de 7 jours les ramenant en file.
  L'absence de nouvel essai d'une ligne `failed` (Q5) a donc peu d'effet. La commande n'affiche
  aucun SIREN.
  `echo "SELECT COUNT(*), COUNT(DISTINCT f.siren), SUM(EXISTS(SELECT 1 FROM bodacc_sync_queue q WHERE q.siren = f.siren AND q.scan_history_id > f.scan_history_id AND q.status = 'processed' AND q.created_at < '2026-08-17 15:00:00')) FROM bodacc_sync_queue f WHERE f.status = 'failed';" | $DB`
  ```
  41	41	37
  ```
- Rien n'est infirmé. Corrigé dans le corps : Q7 (« supposé : lignes communes », « non mesuré en
  prod ») ; Q5 et Q9 (554 lignes par passage après la restauration : 549 avec le passage du
  2026-10-20).
