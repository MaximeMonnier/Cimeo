# scan_histories

Preuves fusionnées des relevés A et B (#288, étape 3 de `database/audit/METHODE.md`), 2026-10-20.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT` et `SHOW` seulement). Prod = `database/audit/mesures-prod-2026-10-20.txt`.
Heures en UTC, sauf « Paris ». « Période commune » : lignes de dev antérieures au
2026-08-17 15:00, date de la restauration de la base de dev (Q7).

## Q1 — Schéma

- Colonnes (dev) : six entiers et un `double` `NOT NULL` sans défaut ; `status` ENUM de trois
  valeurs, `success` par défaut ; `started_at` `NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE
  CURRENT_TIMESTAMP` ; seulement la clé primaire ; compteur `AUTO_INCREMENT=220`.
  `echo "SHOW CREATE TABLE scan_histories\G" | $DB`
  ```
  `days_scanned` int NOT NULL, `sirens_detected` int NOT NULL, `companies_synced` int NOT NULL,
  `targets_identified` int NOT NULL, `errors` int NOT NULL, `duration` double NOT NULL,
  `status` enum('success','partial','failed') … NOT NULL DEFAULT 'success',
  `error_message` text …,
  `started_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `completed_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
  ) ENGINE=InnoDB AUTO_INCREMENT=220
  ```
- La migration ne déclare ni défaut ni `ON UPDATE` sur `started_at` ; elle est unique, jamais
  modifiée, inscrite au lot 3 en dev. La table est référencée par la clé étrangère de
  `bodacc_sync_queue`.
  `sed -n 24p database/migrations/2025_12_04_214003_create_scan_histories_table.php` ;
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2025_12_04_214003_create_scan_histories_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%scan_histories%';" | $DB`
  ```
  $table->timestamp('started_at'); // Date de début
  63435e9 2025-12-04
  2025_12_04_214003_create_scan_histories_table	3
  ```
- La table date du 2025-12-04, quand le `docker-compose.yml` de dev utilisait `mysql:5.7`
  (jusqu'au 2026-03-02) ; `docker-compose.prod.yml` n'existe que depuis le 2025-12-21, avec
  `mysql:8.0`. Aujourd'hui `explicit_defaults_for_timestamp` vaut 1 (MySQL 8.4.11).
  `git log --format='%h %ad' --date=short -G'image: mysql' -- docker-compose.yml` puis `git show <c>:docker-compose.yml | grep -o -E 'image: mysql:[0-9.]+'` ;
  `git log --diff-filter=A --format='%h %ad' --date=short -- docker-compose.prod.yml` ;
  `git show 685b7c7:docker-compose.prod.yml | grep -o -E 'image: mysql:[0-9.]+'` ;
  `echo "SELECT @@version, @@explicit_defaults_for_timestamp;" | $DB`
  ```
  b76d929 2026-10-16 : mysql:8.4
  d1d7655 2026-03-02 : mysql:8.0
  9d72ef0 2025-11-30 : mysql:5.7
  685b7c7 2025-12-21
  image: mysql:8.0
  8.4.11	1
  ```
- Supposé (comportement documenté de MySQL 5.7, non rejoué) : avec
  `explicit_defaults_for_timestamp` à OFF, défaut de MySQL 5.7, la première colonne `TIMESTAMP
  NOT NULL` d'une table reçoit `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` ; c'est la
  cause de l'écart avec la migration.
- Supposé : la prod a reçu ce schéma avec un dump de la base locale (`DEPLOY.md:43-70`, « importer
  le dump depuis ta machine locale »), puisque sa première ligne date du 2025-12-04 (Q7), avant
  son fichier Docker. La table de dev actuelle, elle, vient de la restauration du 2026-08-17 (Q7).
- Schéma de prod non lu ; l'effet du `ON UPDATE` s'y lit dans les dates (Q7, supposé).
  (Corrigé le soir : M1 lit le même `ON UPDATE` en prod ; dernière section.)

## Q2 — Modèle

- `app/Models/ScanHistory.php` : pas de `$table` (nom par convention `scan_histories`) ;
  `$fillable` = 10 colonnes, dont `started_at` ; `$casts` : `started_at` et `completed_at` en
  `datetime`, `duration` en `float`. Ni relation, ni scope, ni `booted()`.
  `grep -v -E '^\s*(\*|/\*\*|\*/|//)' app/Models/ScanHistory.php`
  ```
  'started_at',
  'completed_at',
  'started_at' => 'datetime',
  'completed_at' => 'datetime',
  'duration' => 'float',
  ```
- Le code n'écrit que les trois valeurs de l'ENUM ; en dev, seules `success` (210) et `partial`
  (9) existent.
  `grep -n -E "'status' +=> " app/Console/Commands/ScanBodaccCommand.php | grep -v -E "processed|251:"` ;
  `echo "SELECT status, COUNT(*) FROM scan_histories GROUP BY status;" | $DB`
  ```
  42:            'status'             => 'success',
  197:                'status'             => $errors > 0 ? 'partial' : 'success',
  203:                'status'        => 'failed',
  success	210
  partial	9
  ```
- Écarts : le code écrit `started_at = now()` à la création seulement, mais MySQL le réécrit à
  chaque `UPDATE` (Q1) ; `status` vaut `success` dès la création, donc un passage interrompu reste
  `success` (Q3).

## Q3 — Écrivains

- Un seul écrivain, `bodacc:scan` (`ScanBodaccCommand`), depuis la création de la table ; le code
  lu est celui de la prod (même preuve que `bodacc_scan_jobs.md`, Q3).
  `git log --format='%h %ad' --date=short -S'ScanHistory::create' -- app` ;
  `git grep -n -E "ScanHistory::create|scanHistory->update" -- app | cut -c1-100`
  ```
  63435e9 2025-12-04
  app/Console/Commands/ScanBodaccCommand.php:35:        $scanHistory = ScanHistory::create([
  app/Console/Commands/ScanBodaccCommand.php:52:            $scanHistory->update(['sirens_detected' => $uniqueSirens]);
  app/Console/Commands/ScanBodaccCommand.php:58:                $scanHistory->update([
  app/Console/Commands/ScanBodaccCommand.php:175:                            $scanHistory->update([
  app/Console/Commands/ScanBodaccCommand.php:192:            $scanHistory->update([
  app/Console/Commands/ScanBodaccCommand.php:202:            $scanHistory->update([
  ```
- Les écritures : création avec compteurs à 0, `duration 0`, `status 'success'`,
  `started_at now()` (l. 35-44) ; `sirens_detected` = lignes `pending` mises en file (l. 52) ;
  sans SIREN, `completed_at` et `duration`, statut inchangé (l. 58-61) ; tous les 10 SIREN, les
  trois compteurs et `duration` (l. 173-184) ; en fin, les mêmes, `status` (`partial` si au moins
  une erreur) et `completed_at` (l. 192-199) ; sur exception, `failed`, `error_message`,
  `duration`, `completed_at` (l. 201-207). Chaque `update` déclenche aussi le `ON UPDATE` de
  `started_at`.
  `sed -n '35,44p;52p;58,61p;173,180p;192,199p;201,207p' app/Console/Commands/ScanBodaccCommand.php`
  ```
  'status' => 'success', 'started_at' => now(),
  $scanHistory->update(['sirens_detected' => $uniqueSirens]);
  if ($processed % 10 === 0) { … 'companies_synced' => $synced, 'targets_identified' => $targets, 'errors' => $errors, 'duration' => …
  'status' => $errors > 0 ? 'partial' : 'success', 'completed_at' => now(),
  } catch (\Throwable $e) { $scanHistory->update([ 'status' => 'failed', 'error_message' => $e->getMessage(), …
  ```
- `errors` ne compte que les échecs de la phase 2 : ceux de la phase 1 (doublons, HTTP, API) sont
  attrapés dans `BodaccScanner` et n'atteignent ni `errors` ni `error_message`.
  `sed -n '98,103p;159,165p' app/Services/Bodacc/BodaccScanner.php`
  ```
  if (! $response->successful()) { Log::warning(…); break; }
  } catch (\Throwable $e) { Log::error('Erreur lors du scanAndQueue BODACC', [ … ]); }
  ```
- `targets_identified` compte les entreprises cibles après synchronisation, y compris celles qui
  l'étaient déjà : ce n'est pas un nombre de nouvelles cibles.
  `sed -n 117,119p app/Console/Commands/ScanBodaccCommand.php`
  ```
  if ($company->is_target) {
      $targets++;
  }
  ```
- Déclencheur : cron `bodacc:scan` à 11:00 Paris (voir `bodacc_sync_queue.md`, Q3), ou à la main
  (`--days`, `--deep` = 30 jours, `--limit`).
  `sed -n 28p app/Console/Commands/ScanBodaccCommand.php`
  ```
  $days = $this->option('deep') ? 30 : (int) $this->option('days');
  ```

## Q4 — Lecteurs

- R1 — `AdminStatusService::getStatus()` lit les 5 derniers passages, en direct, pour Admin,
  tableau « Derniers scans BODACC — Module Reprise » : la colonne Date affiche `started_at`, le
  badge est vert pour `success` et rouge pour tout le reste, `partial` compris.
  `sed -n 54p app/Services/AdminStatusService.php` ;
  `sed -n '617p;659,662p;666,671p' resources/js/pages/Admin.tsx`
  ```
  $scanHistory = ScanHistory::orderByDesc('id')->limit(5)->get();
  Derniers scans BODACC — Module Reprise
  {formatDate( h.started_at, )}
  h.status === 'success' ? 'bg-green-100 text-green-700' : 'bg-red-100 text-red-700'
  ```
- R2 — `CompanyRepository::getDashboardStats()` lit les 5 derniers par `started_at` et renvoie
  `started_at` sous le nom `created_at`, dans le cache `dashboard.stats` (5400 s, réchauffé toutes
  les 30 min), prop `stats.recent_scans` de `/tableau-de-bord`. Le type existe, aucun composant ne
  lit la prop.
  `sed -n '75,80p' app/Repository/CompanyRepository.php` ;
  `grep -n DASHBOARD_TTL app/Support/CacheKeys.php` ;
  `docker compose exec -T app php artisan schedule:list | grep dashboard:warm` ;
  `git grep -n recent_scans -- resources/js app`
  ```
  $recentScans = ScanHistory::latest('started_at') ->take(5)
      ->get(['id', 'started_at', 'sirens_detected', 'companies_synced', 'status'])
      ->map(fn ($scan) => [ 'id' => $scan->id, 'created_at' => $scan->started_at,
  249:    const DASHBOARD_TTL = 5400;
  */30 *  * * *  php artisan dashboard:warm
  app/Repository/CompanyRepository.php:95: 'recent_scans' => $recentScans,
  resources/js/types/index.ts:142:    recent_scans: Array<{
  resources/js/types/index.ts:192:    recent_scans: Company[];
  ```
- R3 — `StatsController::buildVueEnsembleData()` lit le `created_at` du dernier passage
  (`last_scan_date`), dans le cache `module_cessions_vue_ensemble_{year}` (600 s, sans
  réchauffage), jamais affiché (voir `bodacc_scan_jobs.md`, Q4 R3).
  `sed -n 250p app/Http/Controllers/ModuleCessions/StatsController.php` ;
  `grep -n last_scan_date resources/js/pages/ModuleCessions/Dashboard.tsx`
  ```
  $lastScanDate = ScanHistory::latest()->value('created_at');
  35:        last_scan_date: string | null;
  ```
- R4 — le résumé console de fin de scan relit les compteurs (l. 217-226). R5 — la clé étrangère
  de `bodacc_sync_queue` (suppression en cascade, voir `bodacc_sync_queue.md`, Q1).
  `sed -n 220,223p app/Console/Commands/ScanBodaccCommand.php`
  ```
  ['SIREN détectés (uniques)',   $scanHistory->sirens_detected],
  ['Entreprises synchronisées',  $scanHistory->companies_synced],
  ```

## Q5 — Fraîcheur

- Une ligne par passage ; une ligne n'est plus jamais réécrite après son passage, et un passage
  interrompu garde `completed_at` nul et `success` pour toujours (Q3).
- Régularité sur la période commune (dev) : 183 jours avec un passage sur 257 ; aucun en février
  2026 ; quotidien de mars à août ; 4 jours à plusieurs passages. (Corrigé le soir : mars n'a de
  passage que sur 24 jours de 31, en prod comme en dev ; quotidien d'avril à août. M3, dernière
  section.)
  `echo "SELECT DATE_FORMAT(created_at,'%Y-%m') m, COUNT(*), COUNT(DISTINCT DATE(created_at)) FROM scan_histories WHERE created_at < '2026-08-17 15:00' GROUP BY m ORDER BY m; SELECT COUNT(DISTINCT DATE(created_at)), DATEDIFF('2026-08-17', '2025-12-04') + 1 FROM scan_histories WHERE created_at < '2026-08-17 15:00'; SELECT COUNT(*) FROM (SELECT DATE(created_at) d FROM scan_histories WHERE created_at < '2026-08-17 15:00' GROUP BY d HAVING COUNT(*) > 1) t;" | $DB`
  ```
  2025-12 34 15 | 2026-01 6 6 | 2026-03 24 24 | 2026-04 30 30 | 2026-05 30 30 | 2026-06 30 30 | 2026-07 31 31 | 2026-08 17 17
  183	257
  4
  ```
- Le cron passe à 10:00 en heure d'hiver et à 09:00 en heure d'été (dev : bascule entre le 28 et
  le 29/03/2026).
  `echo "SELECT id, created_at FROM scan_histories WHERE created_at BETWEEN '2026-03-27' AND '2026-03-31' ORDER BY id;" | $DB`
  ```
  60	2026-03-27 10:00:00
  61	2026-03-28 10:00:00
  62	2026-03-29 09:00:00
  63	2026-03-30 09:00:00
  ```
- Prod après la restauration : 265 − 202 = 63 lignes pour les 63 jours du 2026-08-18 au
  2026-10-19 (supposé un passage par jour ; non mesuré jour par jour). (Confirmé le soir : 64
  passages sur 64 jours distincts jusqu'au 2026-10-20, M8 ; dernière section.)
- Caches : R2 (`dashboard.stats`, 5400 s, réchauffé toutes les 30 min), R3 (600 s, sans
  réchauffage) ; R1 en direct.

## Q6 — Historique

- `63435e9` (2025-12-04) : création ; SIREN gardés en mémoire ; aucune sauvegarde intermédiaire ;
  `catch (\Exception)`. `feca9be` (2025-12-05) : `--limit`, sauvegarde tous les 100 SIREN sans
  `duration`. `2421f44` (2025-12-06) : `set_time_limit(0)`, 512 Mo, erreurs de connexion,
  `duration` dans les sauvegardes.
  `git log --follow --format='%h %ad %s' --date=short -- app/Console/Commands/ScanBodaccCommand.php` ;
  `git show feca9be:app/Console/Commands/ScanBodaccCommand.php | sed -n 135,141p` ;
  `git show 2421f44 -- app/Console/Commands/ScanBodaccCommand.php | grep -E '^\+' | grep -E "set_time_limit|memory_limit|duration|ConnectException"`
  ```
  7d3426f 2026-08-14 chore(comments) … | 6d7ffba 2026-04-07 | b4be543 2026-04-01 | eccf77e 2026-03-17 | 2421f44 2025-12-06 | feca9be 2025-12-05 | 63435e9 2025-12-04
  // Sauvegarder la progression tous les 100 entreprises
  if (($index + 1) % 100 === 0) { $scanHistory->update([ 'companies_synced' => $synced, 'targets_identified' => $targets, 'errors' => $errors, ]);
  +        set_time_limit(0);
  +        ini_set('memory_limit', '512M');
  +                } catch (\GuzzleHttp\Exception\ConnectException $e) {
  +                            'duration' => round(microtime(true) - $startTime, 2),
  ```
- `d3c0788` (2026-03-08) fait passer un tableau à un paramètre `?string $address` : erreur de type
  PHP (`TypeError`), qu'un `catch (\Exception)` n'attrape pas. `eccf77e` (2026-03-17) corrige
  l'adresse et passe les `catch` à `\Throwable`. Sur `main` : `d3c0788` le 2026-03-08 à 18:29,
  `eccf77e` le 2026-03-18 à 15:38.
  `git log --format='%h %ad' --date=short -S'address: $addressData' -- app/DTO/Insee/InseeDto.php` ;
  `git show 'eccf77e^:app/DTO/Insee/InseeDto.php' | grep -n -E "\?string \\\$address|addressData = |address: \\\$addressData"` ;
  `git show eccf77e -- app/Console/Commands/ScanBodaccCommand.php | grep -E "^[+-].*catch"` ;
  pour chaque fusion `m` de `git log --first-parent --reverse --format=%h --since=2026-03-01 --until=2026-04-30 origin/main`, la première où `git merge-base --is-ancestor <c> m`
  ```
  eccf77e 2026-03-17
  d3c0788 2026-03-08
  14:        public ?string $address,
  27:        $addressData = $periode['adresseEtablissement'] ?? [];
  38:            address: $addressData,
  -                } catch (\Exception $e) {
  +                } catch (\Throwable $e) {
  d3c0788 arrive sur main avec : 9f7b603 2026-03-08 18:29:17 +0100
  eccf77e arrive sur main avec : e85c94c 2026-03-18 15:38:26 +0100
  ```
- `b4be543` (2026-04-01) passe deux autres `catch` à `\Throwable` (reconnexion, sauvegarde de la
  progression), sans changer les colonnes écrites. `7d3426f` (2026-08-14) ne change que des
  commentaires.
  `git show b4be543 -- app/Console/Commands/ScanBodaccCommand.php | grep -E '^[+-]' | grep -v -E '^(\+\+\+|---)'` ;
  `git show 7d3426f -- app/Console/Commands/ScanBodaccCommand.php | grep -E '^[+-]' | grep -v -E '^(\+\+\+|---)' | grep -v -E '^[+-]\s*(//|\*|/\*\*|\*/|#)' | grep -v -E '^[+-]\s*$'`
  ```
  -                    } catch (\Exception $e) {
  +                    } catch (\Throwable $e) {
  -                    } catch (\Exception $e) {
  +                    } catch (\Throwable $e) {
  (vide)
  ```
- `6d7ffba` (2026-04-07, sur `main` le 2026-04-08) : deux phases ; `sirens_detected` devient le
  nombre de lignes mises en file, tronqué (voir `bodacc_sync_queue.md`, Q8). Les lignes d'avant et
  d'après le 2026-04-09 ne mesurent pas la même chose.

## Q7 — Mesures de prod

- Prod : 265 lignes, 0,05 Mo ; `completed_at` 227 (38 nuls) ; `error_message` 0 ; dates :
  `started_at` du 2025-12-04 21:49:00 au 2026-10-19 09:30:27, `created_at` du 2025-12-04 21:45:28
  au 2026-10-19 09:00:00, `updated_at` du 2025-12-04 21:49:00 au 2026-10-19 09:30:27.
  `grep -n '^scan_histories' database/audit/mesures-prod-2026-10-20.txt`
  ```
  31:scan_histories {"lignes":265,"taille_mo":0.05,"colonnes":{… "error_message":0,"started_at":265,"completed_at":227 …},
  "dates":{"started_at":["2025-12-04 21:49:00","2026-10-19 09:30:27"],"completed_at":["2025-12-05 17:30:12","2026-10-19 09:30:27"],
  "created_at":["2025-12-04 21:45:28","2026-10-19 09:00:00"],"updated_at":["2025-12-04 21:49:00","2026-10-19 09:30:27"]}
  ```
- Supposé (déduit des dates de prod) : le même `ON UPDATE` agit en prod. Aucun `started_at` n'y
  précède 21:49:00, le premier `updated_at`, alors que la première ligne est créée à 21:45:28 et
  que le code pose `started_at` à la création ; le dernier `started_at` égale le dernier
  `completed_at` et le dernier `updated_at` (09:30:27) d'un passage créé à 09:00:00. (Confirmé
  le soir : M1 et M2, 265 lignes sur 266 à `started_at = updated_at` ; dernière section.)
- La table de dev a été recréée par la restauration du 2026-08-17 à 15:08:12 (voir
  `bodacc_scan_jobs.md`, Q7) ; 202 lignes sont antérieures (ids 1 à 202), 17 postérieures.
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'scan_histories'; SELECT SUM(created_at < '2026-08-17 15:00'), MAX(IF(created_at < '2026-08-17 15:00', id, NULL)), COUNT(*) FROM scan_histories;" | $DB`
  ```
  2026-08-17 15:08:12
  202	202	219
  ```
- Supposé : les 202 lignes communes sont identiques en prod (mêmes extrêmes à la seconde, mêmes
  38 lignes sans fin ; 265 = 202 + 63 jours ; aucune comparaison ligne à ligne). (Levé le soir :
  empreinte M9 identique, M3 identique mois par mois jusqu'en juillet ; dernière section.)
- Dev : 219 lignes, `success` 210 (dont 38 sans fin), `partial` 9 ; sur la période commune, 193
  `success` (dont les 38) et 9 `partial`.
  `echo "SELECT status, COUNT(*), SUM(completed_at IS NULL), SUM(created_at < '2026-08-17 15:00') FROM scan_histories GROUP BY status;" | $DB`
  ```
  success	210	38	193
  partial	9	0	9
  ```
- Non mesurés en prod : statut des lignes, `started_at = updated_at`, `sirens_detected` par mois.
  (Corrigé le soir : mesurés par M2, M3 et M8 ; dernière section.)

## Q8 — Fiabilité

- `started_at` est l'heure du dernier `UPDATE`, pas du début (dev) : `started_at = updated_at` sur
  218 lignes sur 219 (201 sur 202 en période commune) ; la ligne 138 a 1 s d'avance sur
  `updated_at`. `started_at` dépasse `created_at` de plus d'une minute sur 207 lignes, de 153 min
  au plus, de 19 min en moyenne. L'heure de début est `created_at`. Prod : Q7 (supposé).
  `echo "SELECT COUNT(*), SUM(started_at = updated_at), SUM(created_at < '2026-08-17 15:00' AND started_at = updated_at), SUM(TIMESTAMPDIFF(SECOND, created_at, started_at) > 60), MAX(TIMESTAMPDIFF(MINUTE, created_at, started_at)), ROUND(AVG(TIMESTAMPDIFF(MINUTE, created_at, started_at))) FROM scan_histories; SELECT id, started_at, updated_at FROM scan_histories WHERE started_at <> updated_at;" | $DB`
  ```
  219	218	201	207	153	19
  138	2026-06-14 09:09:18	2026-06-14 09:09:17
  ```
- 38 lignes `success` sans `completed_at` (prod : 38 sur 265, 14 %) ; en dev, ids 1 à 51, du
  2025-12-04 au 2026-03-18, toutes de la période commune. Le passage s'est arrêté hors des blocs
  `catch` et le statut a gardé sa valeur de création.
  `echo "SELECT GROUP_CONCAT(id ORDER BY id), MIN(created_at), MAX(created_at), MIN(companies_synced), MAX(companies_synced) FROM scan_histories WHERE completed_at IS NULL;" | $DB`
  ```
  1,2,3,4,5,6,7,8,9,11,12,13,14,15,16,18,20,21,24,27,28,29,30,31,32,33,34,35,36,38,39,40,41,47,48,49,50,51
  2025-12-04 21:45:28	2026-03-18 10:00:00	0	3311
  ```
- Lignes 47 à 51 (13 au 18/03/2026) : aucune synchronisation, `duration` 0, sans fin, encadrées
  par des passages complets les 08/03 (46) et 19/03 (52, `partial`, 8 erreurs). Supposé (déduit du
  code et des dates, sans journal) : l'erreur de type de `d3c0788`, sur `main` du 08/03 au 18/03
  (Q6). Lignes 1 à 41 hors 47-51 : cause inconnue (pas de journal de cette période).
  `echo "SELECT id, DATE(created_at), completed_at IS NULL, companies_synced, ROUND(duration), errors, status FROM scan_histories WHERE id BETWEEN 46 AND 52 ORDER BY id;" | $DB`
  ```
  46	2026-03-08	0	4876	4876	0	success
  47	2026-03-13	1	0	0	0	success
  48	2026-03-14	1	0	0	0	success
  49	2026-03-15	1	0	0	0	success
  50	2026-03-16	1	0	0	0	success
  51	2026-03-18	1	0	0	0	success
  52	2026-03-19	0	6420	7382	8	partial
  ```
- Depuis le 2026-04-09, `sirens_detected`, `companies_synced` et `targets_identified` sont
  sous-comptés, et `success` cache les échecs de la phase 1 : le passage 219 est `success`, 0
  erreur, 217 SIREN, alors que 4 mots-clés sur 5 ont échoué (voir `bodacc_sync_queue.md`, Q8).
- `duration` vaut 0 sur 24 lignes (dev), toutes parmi les 38 sans fin. Supposé (déduit du code,
  Q3 et Q6 : `duration` n'est écrit qu'aux sauvegardes) : passages arrêtés avant leur première
  sauvegarde de `duration`, sous `63435e9` et `feca9be`, ou avant les 10 premiers SIREN.
  `echo "SELECT SUM(duration = 0), SUM(duration = 0 AND completed_at IS NULL) FROM scan_histories;" | $DB`
  ```
  24	24
  ```
- 3 passages de juillet 2026 à 0 SIREN, `success`, en 5 à 8 s (dev, période commune) ; cause
  inconnue (pas de journal de juillet).
  `echo "SELECT id, created_at, sirens_detected, ROUND(duration), status FROM scan_histories WHERE sirens_detected = 0 AND created_at >= '2026-07-01';" | $DB`
  ```
  178	2026-07-24 09:00:00	0	8	success
  180	2026-07-26 09:00:00	0	8	success
  183	2026-07-29 09:00:00	0	5	success
  ```
- Supposé (déduit) : aucun passage n'a fini `failed` en prod ; `error_message`, que seul le
  `catch` écrit avec `failed`, y est vide sur les 265 lignes (un message vide échapperait au
  compte). Dev : aucune ligne `failed` (Q2). (Confirmé le soir : 0 `failed` sur 266 en prod, M3 ;
  dernière section.)
- `days_scanned` (dev) : 207 lignes à 7 jours, 11 à 30 (`--deep`), 1 à 1.
  `echo "SELECT days_scanned, COUNT(*) FROM scan_histories GROUP BY days_scanned;" | $DB`
  ```
  30	11
  7	207
  1	1
  ```

## Q9 — Conséquences

- Admin, « Derniers scans BODACC — Module Reprise » (dev, 5 derniers passages ; prod non mesurée) :
  la colonne Date montre l'heure de fin, de 2 à 26 min après le début ; tous sont `success` en
  vert avec 0 erreur, pour 96 à 1198 SIREN ; un `partial` s'afficherait en rouge comme un échec.
  Les 38 lignes sans fin (ids 51 au plus) n'apparaissent pas. Preuves : Q4 R1, Q8.
  `echo "SELECT id, created_at, TIMESTAMPDIFF(MINUTE, created_at, started_at), sirens_detected, errors, status FROM scan_histories ORDER BY id DESC LIMIT 5;" | $DB`
  ```
  219	2026-10-20 09:00:00	5	217	0	success
  218	2026-10-13 09:00:00	26	1198	0	success
  217	2026-10-12 09:00:01	23	899	0	success
  216	2026-10-10 09:00:00	22	950	0	success
  215	2026-10-09 09:00:00	2	96	0	success
  ```
- Tableau de bord et tableau de bord Cessions : données calculées et mises en cache, jamais
  affichées (Q4 R2, R3) ; le tri de R2 sur `started_at` suit l'heure de fin, sans effet visible.

## Mesures de production du 2026-10-20 (soir)

Mesures M1 à M3, M6, M8 et M9 de `database/audit/complement-scan.sql`, en lecture seule. Prod :
`database/audit/complement-scan-prod.txt` (`$P`), écrit à 21:34 Paris. Dev : mêmes requêtes à
20:18 Paris, sortie `complement-scan-dev.txt` gardée hors dépôt (`$D`), recopiée ici quand elle
diffère.

- M1, défaut de `started_at` : en prod comme en dev, `DEFAULT CURRENT_TIMESTAMP`,
  `ON UPDATE CURRENT_TIMESTAMP` et `NOT NULL`. Q1 (« schéma de prod non lu », supposé) est levé :
  la prod porte le même `ON UPDATE`.
  `diff <(sed -n 1,2p $P) <(sed -n 1,2p $D)` ; `sed -n 1,2p $P`
  ```
  (vide)
  defaut_courant reecrit_a_chaque_update non_nul
  1 1 1
  ```
- M2, effet du défaut. Avant la restauration, prod = dev : 202 lignes, 201 à `started_at =
  updated_at`, 190 où `started_at` dépasse `created_at` de plus d'une minute, 153 min au plus.
  Après : prod 64, 64, 60, 61 min ; dev 17, 17, 17, 26 min. Q8 est confirmé en prod : 265 lignes
  sur 266 ont `started_at = updated_at`, 250 ont plus d'une minute de retard sur le début ; depuis
  le 2026-08-18, la colonne Date d'Admin a jusqu'à 61 min de retard.
  `diff <(sed -n 3,4p $P) <(sed -n 3,4p $D)` ; `sed -n 3,5p $P` ; `sed -n 5p $D`
  ```
  (vide)
  avant_restauration lignes debut_egal_maj debut_apres_1_min ecart_max_min
  1 202 201 190 153
  0 64 64 60 61    (prod)
  0 17 17 17 26    (dev)
  ```
- M3, passages par mois. Prod et dev identiques de 2025-12 à 2026-07 ; ensuite la dev n'a que 23,
  2 et 9 passages en août, septembre et octobre.
  `diff <(sed -n 6,13p $P) <(sed -n 6,13p $D)` ; `sed -n 6,16p $P`
  ```
  (vide)
  mois passages jours sans_fin succes partiel echec zero_siren siren_moyen_7j duree_nulle
  2025-12 34 15 27 33 1 0 5 6445 16
  2026-01 6 6 5 6 0 0 1 3487 2
  2026-03 24 24 6 18 6 0 0 5619 6
  2026-04 30 30 0 29 1 0 0 2158 0
  2026-05 30 30 0 29 1 0 0 432 0
  2026-06 30 30 0 30 0 0 0 467 0
  2026-07 31 31 0 31 0 0 3 497 0
  2026-08 31 31 0 31 0 0 0 339 0
  2026-09 30 30 0 30 0 0 0 578 0
  2026-10 20 20 0 19 1 0 0 766 0
  ```
  - Q5 corrigé : en prod, un passage par jour du 2026-04-01 au 2026-10-20 ; mars n'en a que sur
    24 jours de 31, dans les deux bases (« quotidien de mars à août », corrigé dans le corps).
  - Q2 et Q8 : en prod, 256 `success`, 10 `partial`, aucun `failed` ; le « supposé : aucun
    `failed` en prod » de Q8 est confirmé.
  - Q8 confirmé en prod : 38 passages sans fin (27 en 2025-12, 5 en 2026-01, 6 en 2026-03), 24
    durées nulles dans les mêmes mois, aucun depuis ; 3 passages à 0 SIREN en juillet 2026.
  - SIREN moyens des passages de 7 jours, en prod : de 3487 à 6445 jusqu'en mars, 2158 en avril
    (mois coupé par la file le 2026-04-09), puis de 339 à 766 de mai à octobre.
- M8, côté journal. 64 passages du 2026-08-18 au 2026-10-20, un par jour ; 63 `success` à 0
  erreur, chacun privé de trois ou quatre mots-clés sur cinq (`bodacc_sync_queue.md`, dernière
  section) ; le passage 262 du 2026-10-16 est `partial`, 14 erreurs. Les cinq derniers passages
  qu'Admin montre ce soir (262 à 266) : 1697, 1487, 1703, 1490 et 217 SIREN ; 262 en rouge,
  libellé `partial`, 14 erreurs ; les quatre autres en vert à 0 erreur. Q9 (dev : cinq
  `success`) : la prod a un `partial` parmi les cinq. Q5 (« 63 lignes pour 63 jours », supposé)
  est confirmé : 64 passages sur 64 jours distincts.
  `sed -n '102,106p' $P` (colonnes : scan, jour, sirens_detected, errors, statut_num 1 `success`
  2 `partial`, lignes de la file, puis une colonne par mot-clé)
  ```
  262 2026-10-16 1697 14 2 1697 1600 0 97 0 0
  263 2026-10-17 1487 0 1 1487 1400 0 87 0 0
  264 2026-10-18 1703 0 1 1703 1600 0 103 0 0
  265 2026-10-19 1490 0 1 1490 1400 0 90 0 0
  266 2026-10-20 217 0 1 217 100 0 117 0 0
  ```
- M9, empreinte des 202 lignes antérieures à la restauration : identique (sommes des id, des
  SIREN, des synchronisations, des dates de création et de début, 38 sans fin), et M3 identique
  mois par mois jusqu'en juillet. Le « supposé » de Q7 (lignes communes) est levé.
  `diff <(sed -n 107,108p $P) <(sed -n 60,61p $D)` ; `sed -n 108p $P`
  ```
  (vide)
  202 20503 536021 252050 358983490114 358983736543 38
  ```
- M6, compteur : 267 en prod pour 266 lignes (aucun identifiant perdu), 220 en dev pour 219.
  `sed -n 39p $P` ; `sed -n 39p $D`
  ```
  175086 267 16 1 1   (prod)
  127945 220 16 0 0   (dev)
  ```
- Infirmé et corrigé dans le corps : Q5 (« quotidien de mars à août »). Corrigés aussi : Q1
  (schéma de prod), Q7 (« supposé : lignes communes », « non mesurés en prod »).
