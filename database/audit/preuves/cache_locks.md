# cache_locks

Preuves du relevé unique (méthode allégée choisie le 2026-10-25, #291), revérifiées par la fusion,
2026-10-25. Relevé : un seul agent, mesures de dev de 10:40 à 11:15 UTC, gardé hors dépôt ; fusion :
chaque commande du relevé qui porte un chiffre, un numéro de ligne ou une cause rejouée de 15:19 à
16:10 UTC, heure donnée avec chaque extrait de base ; ce qui a été vérifié, corrigé ou précisé est
listé dans la dernière section. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' 2>/dev/null`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "$S …" | $DB`, avec `$S` = `SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`,
puis `$I` = `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`.
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le mardi 2026-10-20 à
08:16:43 UTC ; photo commune de toutes les tables prise entre 08:08:11 et 08:16:43 UTC,
`sessions.md` Q7) ; `$V` = `database/audit/complement-divers-prod.txt` (contenu du cache par forme
de clé, commit `0f4e8a4`, 2026-10-25 à 10:36:25 UTC). `$FW` = `vendor/laravel/framework/src/Illuminate`
(Laravel 12.70.1 en dev ; la prod tournait en 12.39.0 quand `$R` a été pris, comportement cité
supposé identique). Heures en UTC, sauf « Paris » (UTC+2 jusqu'au 2026-10-25 01:00 UTC, UTC+1
ensuite) ; l'application tourne en UTC. Chiffre de dev marqué « dev » ; le scheduler de dev tourne
(`docker compose up -d` le démarre, `CLAUDE.md`) et écrit cette table en continu ; table de dev
recréée par la restauration du 2026-08-17 (`bodacc_scan_jobs.md`, Q7). Aucune clé entière de cache
ne sort : la clé d'un verrou est `framework/schedule-` suivi d'un sha1 public (expression cron et
commande, Q3), sans donnée personnelle. Commandes lancées depuis la racine du dépôt.

**Écriture de l'audit lui-même.** Le relevé a lancé une fois `php artisan schedule:list` en dev,
vers 10:49 UTC, pour lire le planning (commande de la table « Commandes » de `CLAUDE.md`). Cette
commande prend puis rend le verrou de chaque tâche libre dans cette table (Q3, W3) : c'est une
écriture de l'audit, sur la base de dev, constatée après coup par le relevé en lisant le framework.
Effet durable supposé nul : 0 verrou à 10:42:30, 1 verrou vivant à 10:49:44 (relevé), aucun verrou
expiré que la prise ou la loterie aurait pu supprimer ; vérifié par la fusion : aucun passage n'a
manqué autour (Q5). La fusion ne l'a pas relancée ; ses propres lectures de la table, plus bas, sont
des `SELECT` (dont deux qui attendent par `SLEEP()` le passage suivant d'une tâche).

## Q1 — Schéma

- 3 colonnes (dev, 15:20) : `key varchar(255)` clé primaire, `owner varchar(255)` et
  `expiration int` obligatoires ; aucune colonne auto-incrémentée, d'où le compteur `NULL` ;
  `update_time` récent, écrit par le scheduler de dev. Migration
  `0001_01_01_000001_create_cache_table` (l. 20, avec `cache`), du premier commit, jamais modifiée ;
  recréée en dev le 2026-08-17 à 15:07:25. Prod : mêmes noms ($R l. 7) ; types non mesurés
  (`complement-divers-laravel` L1c).
  Requêtes de `sessions.md` Q1 (15:20) ; `git log --follow --format='%h %ad %s' --date=iso -- database/migrations/0001_01_01_000001_create_cache_table.php` ;
  `grep -n -E '^(sessions|cache_locks|cache|jobs|job_batches|failed_jobs|password_reset_tokens|migrations)\s' $R`
  ```
  cache_locks	key varchar(255) NN | owner varchar(255) NN | expiration int NN
  cache_locks	PRIMARY	unique	key
  cache_locks	InnoDB	utf8mb4_unicode_ci	NULL	2026-08-17 15:07:25	2026-10-25 15:19:19
  7de3b2a 2025-11-25 10:11:16 +0100 first
  7:cache_locks	{"lignes":0,"taille_mo":0.02,"colonnes":{"key":0,"owner":0,"expiration":0},"dates":{}}
  ```

## Q2 — Modèle

- Aucun modèle. Écrivain : `DatabaseLock`, créé par `DatabaseStore::lock()`, nom = préfixe du cache
  + nom du verrou ; table `lock_table` ou, à défaut, `cache_locks` ; loterie de purge `[2, 100]` ;
  durée par défaut 86400 s (seulement pour une durée nulle). `config/cache.php` ne fixe ni
  `lock_table` ni `lock_connection` (variables non déclarées, `sessions.md` Q2) : `cache_locks`,
  connexion par défaut.
  `grep -n -A12 'public function lock(' $FW/Cache/DatabaseStore.php` ; `grep -n -E "lock_table|cache_locks|lock_lottery|lock_timeout" $FW/Cache/CacheManager.php` ;
  `grep -n -E "'database' => \[|'lock_connection'|'lock_table'|'connection' => env\('DB_CACHE" config/cache.php`
  ```
  344:            $this->lockTable,
  345:            $this->prefix.$name,
  199:            $config['lock_table'] ?? 'cache_locks',
  200:            $config['lock_lottery'] ?? [2, 100],
  201:            $config['lock_timeout'] ?? 86400,
  42:        'database' => [
  46:            'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),
  47:            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
  ```
- Préfixe : `laravel-cache-` en prod (clés de `$V`), vide en dev. Aucune des 74878 clés du cache de
  dev (15:25:01) ne commence par `laravel-cache-` ni `cimeo-cache-` ; les verrous vus en dev
  s'appellent `framework/schedule-<sha1>`, sans préfixe (Q5). Mêmes verrous, noms différents entre
  dev et prod : une requête qui cherche une clé de prod en dev ne trouve rien. Cause, déduite des
  réglages résolus : le préfixe vaut `CACHE_PREFIX`, sinon `slug(APP_NAME)-cache-` ; `APP_NAME` vaut
  `Cimeo` en dev, donc `CACHE_PREFIX` y est déclaré vide (`.env` de dev non lu, consigne).
  `docker compose exec -T app php artisan config:show cache.prefix` ; `docker compose exec -T app php artisan config:show app.name` ;
  `grep -n -E "'prefix' =>" config/cache.php` ;
  `echo "$S SELECT NOW(), COUNT(*), SUM(\`key\` LIKE 'laravel-cache-%'), SUM(\`key\` LIKE 'framework/schedule-%'), SUM(\`key\` LIKE 'cimeo-cache-%'), SUM(\`key\` LIKE '%:timer') FROM cache;" | $DB` (15:25)
  ```
  cache.prefix ......................   (vide)
  app.name ...... Cimeo
  115:    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'laravel')).'-cache-'),
  2026-10-25 15:25:01	74878	0	0	0	9
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -E "Cache::lock|->lock\(|cache_locks|onOneServer|WithoutOverlapping|ShouldBeUnique|->block\(|lockForUpdate|GET_LOCK|LOCK TABLES" -- app routes bootstrap config database tests ':!database/audit'`
→ seule la migration (l. 20 et 33) : **aucun code de l'application ne prend de verrou.**

- W1 — **Le scheduler** (`schedule:work` du conteneur `scheduler`, qui lance `schedule:run` chaque
  minute) pour les 33 tâches de `bootstrap/app.php`, toutes avec `withoutOverlapping`, aucune avec
  `onOneServer` (34 appels `$schedule->`, dont un commenté l. 190). À chaque échéance : (a) le filtre
  de `withoutOverlapping` appelle `exists()`, qui prend puis rend le verrou (insertion puis
  suppression) et vaut « pris » si la prise échoue ; (b) `create()` = `acquire()` insère
  `key` = préfixe + `framework/schedule-` + sha1(expression cron + commande normalisée en
  `php artisan …`), `owner` aléatoire, `expiration` = maintenant + durée × 60 s ; si la clé existe,
  il ne la reprend que si elle est à lui ou expirée ; (c) fin de tâche : `finish()` →
  `removeMutex()` → `forget()` → `forceRelease()`, suppression par clé, quel que soit le
  propriétaire. Les 3 tâches au premier plan rendent le verrou dans le même processus ; les 30 en
  arrière-plan le rendent par `schedule:finish "<nom du verrou>"`, ajouté à leur ligne de shell après
  la commande. Durées : 5 à 1440 min ; 11 tâches gardent le défaut de 1440 min, toutes quotidiennes,
  hebdomadaires ou mensuelles.
  `grep -c -E '^\s*->withoutOverlapping\(' bootstrap/app.php` ; `grep -c -E '^\s*->runInBackground\(\)' bootstrap/app.php` ;
  `grep -c -E '^\s*->withoutOverlapping\(\)' bootstrap/app.php` ; `grep -c -E '\$schedule->(command|call|job|exec)\(' bootstrap/app.php` ; `grep -c -E 'onOneServer' bootstrap/app.php` ;
  `grep -n -o -E 'withoutOverlapping\([0-9]*\)' bootstrap/app.php | cut -d: -f2 | sort | uniq -c` ;
  `sed -n '145,155p' $FW/Console/Scheduling/ManagesAttributes.php` ;
  `grep -n -E 'shouldSkipDueToOverlapping\(\)|if \(! \$this->runInBackground\)|mutex->create\(\$this\)|removeMutex\(\);|framework.\.DIRECTORY_SEPARATOR|sha1\(\$this->expression|mutex->forget\(\$this\)|function (run|start|finish|mutexName|removeMutex)\(' $FW/Console/Scheduling/Event.php` ;
  `grep -n -E 'normalizeCommand' -A14 $FW/Console/Scheduling/Event.php` ;
  `sed -n '55,84p' $FW/Console/Scheduling/CacheEventMutex.php` (lu) ; `sed -n '46,61p' $FW/Console/Scheduling/CommandBuilder.php` (lu) ;
  `sed -n '66,98p;118,130p;160,186p' $FW/Cache/DatabaseLock.php` (lu)
  ```
  33 · 30 · 11 · 34 · 0
       14 withoutOverlapping()   (dont 3 en commentaire, l. 36, 40, 115 ; 11 en tête de ligne)
        1 withoutOverlapping(5) · 1 (30) · 4 (60) · 1 (120) · 2 (180) · 1 (240) · 1 (300) · 3 (360, dont 1 en commentaire, l. 193) · 3 (480) · 2 (960) · 4 (10)
  151:        return $this->skip(function () {   152:            return $this->mutex->exists($this);
  130:        if ($this->shouldSkipDueToOverlapping()) {
  136:        if (! $this->runInBackground) {
  148:        return $this->withoutOverlapping && ! $this->mutex->create($this);
  226:            $this->removeMutex();   (dans finish(), l. 219, bloc finally)
  817:        return 'framework'.DIRECTORY_SEPARATOR.'schedule-'.
  818:            sha1($this->expression.$this->normalizeCommand($this->command ?? ''));
  842:            $this->mutex->forget($this);
  852:    public static function normalizeCommand($command)   854:        return str_replace([ Application::phpBinary(), Application::artisanBinary(), ], [ 'php', preg_replace("#['\"]#", '', Application::artisanBinary()), ], $command);
  63:            return ! $this->cache->store($this->store)->getStore()   64:                ->lock($event->mutexName(), $event->expiresAt * 60)   65:                ->get(fn () => true);
  81:                ->lock($event->mutexName(), $event->expiresAt * 60)   82:                ->forceRelease();
  52:        $finished = Application::formatCommandString('schedule:finish').' "'.$event->mutexName().'"';
  59:            '('.$event->command.$redirect.$output.' 2>&1 ; '.$finished.' "$?") > '
  73:            $this->connection->table($this->table)->insert([   74:                'key' => $this->name,   75:                'owner' => $this->owner,   76:                'expiration' => $this->expiresAt(),
  84:                    return $query->where('owner', $this->owner)->orWhere('expiration', '<=', $this->currentTime());
  126:        $lockTimeout = $seconds > 0 ? $seconds : $this->defaultTimeoutInSeconds;   128:        return $this->currentTime() + $lockTimeout;
  168:            ->where('key', $this->name)   169:            ->delete();   (forceRelease, l. 165)
  ```
- Formule du nom vérifiée en dev par la fusion, sur des verrous vivants et sur le journal du
  scheduler : la clé vaut `framework/schedule-` + sha1(expression + `php artisan ` + commande) pour
  `admin:warm-status` (`*/4 * * * *`, 15:40:03), les trois réchauffages de 30 min (`*/30 * * * *`,
  16:00:01), `enrich:annuaire` (`0 12 * * *`, commande planifiée à 12:00 Paris : le fuseau n'entre
  pas dans l'expression) et `bodacc:reenrich-cession-naf --limit=3000 --delay=4500` (`0 16 * * *`).
  `echo "$S SELECT SLEEP(240 - MOD(UNIX_TIMESTAMP(), 240) + 3) AS attente; SELECT NOW() AS lu_a, \`key\` = CONCAT('framework/schedule-', SHA1(CONCAT('*/4 * * * *', 'php artisan admin:warm-status'))) AS cle_admin_warm_status, \`key\` REGEXP '^framework/schedule-[0-9a-f]{40}$' AS forme_attendue, FROM_UNIXTIME(expiration) AS expiration FROM cache_locks;" | $DB` ;
  L3 de `complement-divers-laravel` précédée de `SELECT SLEEP(1800 - MOD(UNIX_TIMESTAMP(), 1800) + 1)` (Q5) ;
  `docker compose logs --no-log-prefix --since 2026-10-25T10:59:58Z --until 2026-10-25T11:00:03Z scheduler | grep -o -E "'artisan' (enrich:annuaire|dashboard:warm)[^;]*; '/usr/local/bin/php' 'artisan' schedule:finish \"framework/schedule-[0-9a-f]{40}\"" | sed -E "s/'artisan' ([^ >]*).*schedule-([0-9a-f]{40}).*/\1 \2/"` (de même à 15:00 pour `bodacc:reenrich-cession-naf`) ;
  `echo "SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SELECT SHA1(CONCAT('0 12 * * *', 'php artisan ', 'enrich:annuaire')) AS annuaire, SHA1(CONCAT('0 16 * * *', 'php artisan ', 'bodacc:reenrich-cession-naf --limit=3000 --delay=4500')) AS reenrich, SHA1(CONCAT('*/30 * * * *', 'php artisan ', 'dashboard:warm')) AS dashboard;" | $DB`
  ```
  2026-10-25 15:40:03	1	1	2026-10-25 15:45:00
  dashboard:warm c81f2c66c5368fe2692a07453357370da49fa9e7
  enrich:annuaire a860b6e03fdc16ecb825baa0002564430c2b9ff1
  bodacc:reenrich-cession-naf 64aaa9154a02f8d52cab291951bb1dff4997ee25
  a860b6e03fdc16ecb825baa0002564430c2b9ff1	64aaa9154a02f8d52cab291951bb1dff4997ee25	c81f2c66c5368fe2692a07453357370da49fa9e7
  ```
- W2 — **Loterie de purge** : chaque `acquire()`, y compris celui d'`exists()`, supprime une fois sur
  50 les verrous expirés de toute la table.
  `sed -n '93,95p;178,185p' $FW/Cache/DatabaseLock.php` (lu ; l. 93-94 et 179-184)
  ```
  93:        if (count($this->lottery ?? []) === 2 && random_int(1, $this->lottery[1]) <= $this->lottery[0]) {
  94:            $this->pruneExpiredLocks();
  183:                ->where('expiration', '<=', $this->currentTime())
  184:                ->delete();
  ```
- W3 — **`schedule:list`** (à la main ; table « Commandes » de `CLAUDE.md` l. 21, `DEPLOY.md` l. 440,
  493, 503 pour diagnostiquer en prod) : `exists()` pour chaque tâche, donc une insertion puis une
  suppression par tâche libre ; un verrou expiré est repris puis supprimé (`release()` supprime la
  ligne de son propriétaire). Lancé une fois par le relevé, en dev, vers 10:49 UTC (en-tête).
  `grep -rn -E 'mutex->exists' $FW/Console/Scheduling/` ; `grep -n -A14 'public function get(\$callback = null)' $FW/Cache/Lock.php` ;
  `sed -n '133,150p' $FW/Cache/DatabaseLock.php` (lu) ; `grep -n -E 'schedule:list|schedule:clear-cache' DEPLOY.md CLAUDE.md`
  ```
  ScheduleClearCacheCommand.php:36:            if ($event->mutex->exists($event)) {
  ScheduleListCommand.php:106:                'has_mutex' => $event->mutex->exists($event),
  ScheduleListCommand.php:207:        $hasMutex = $event->mutex->exists($event) ? 'Has Mutex › ' : '';
  ManagesAttributes.php:152:            return $this->mutex->exists($this);
  91:        $result = $this->acquire();   93:        if ($result && is_callable($callback)) {   95:                return $callback();   97:                $this->release();
  143:                    ->where('key', $this->name)   144:                    ->where('owner', $this->owner)   145:                    ->delete();
  DEPLOY.md:440 · 493 · 503 : … php artisan schedule:list   DEPLOY.md:505 : … php artisan schedule:clear-cache
  CLAUDE.md:21:| Tâches planifiées | `docker compose exec -T app php artisan schedule:list` |
  ```
- W4 — **`schedule:clear-cache`** (`deploy.sh` étape 7b, l. 163, scheduler arrêté ; `DEPLOY.md`
  l. 505 à la main) : pour chaque tâche dont le verrou est pris, `exists()` puis `forget()` →
  `forceRelease()`. Ajouté au déploiement le 2026-08-19 (Q6).
- `cache:clear` (`optimize:clear`, `deploy.sh` l. 143) ne touche pas la table : `flush()` ne vide que
  `cache`.
  `sed -n '376,435p' $FW/Cache/DatabaseStore.php` (lu)
  ```
  431:    public function flush()   433:        $this->table()->delete();   (table() = la table `cache`)
  ```

## Q4 — Lecteurs

- Les mêmes que Q3 : le scheduler (`exists()`, `acquire()`), `schedule:list` (« Has Mutex ») et
  `schedule:clear-cache`. Aucune page, aucune tuile Admin, aucun cache, aucun test ;
  `monitor:cron-digest` ne lit pas la table (il lit `cron_runs`, Q8 (2)).
  `git grep -n -E 'cache_locks|failed_jobs|job_batches|password_reset_tokens' -- app resources/js tests` (vide)

## Q5 — Fraîcheur

- Une ligne vit du départ d'une tâche à sa fin. Vu en dev par le relevé : à 10:49:44, un verrou
  expirant à 11:45:00 (`cessions:warm-analyse`, partie à 10:45, soit 11:45 Paris, verrou de 60 min) ;
  à 10:59:36, aucune ligne ; à 11:00:07, deux verrous, expirant à 11:05:00 (`admin:warm-status`,
  5 min) et le 2026-10-26 à 03:00:00 (`enrich:annuaire`, 960 min après 11:00, soit 12:00 Paris).
  Photos non rejouables ; leurs fins sont dans `cron_runs` (10:50:30, 11:00:09, 11:01:04). Vu par la
  fusion : à 15:26:03, aucune ligne ; à 15:40:03, le verrou d'`admin:warm-status` (expire 15:45:00) ;
  à 16:00:01, quatre verrous, pris à 16:00:00. Un verrou orphelin (processus tué) reste jusqu'à son
  expiration, puis disparaît par la loterie (W2), par la reprise au passage suivant de la même tâche,
  ou au déploiement suivant (W4). Aucun cache ne contient la table.
  `echo "$S SELECT command, status, ran_at FROM cron_runs WHERE ran_at BETWEEN '2026-10-25 10:40:00' AND '2026-10-25 11:02:00' ORDER BY ran_at;" | $DB` (15:41) ;
  `echo "$S SELECT NOW(); SELECT REGEXP_REPLACE(\`key\`, '[0-9a-f]{40}$', '<sha1>') AS forme, COUNT(*), FROM_UNIXTIME(MIN(expiration)), FROM_UNIXTIME(MAX(expiration)), SUM(expiration <= UNIX_TIMESTAMP()) FROM cache_locks GROUP BY forme;" | $DB` (15:26) ;
  L3 de `complement-divers-laravel` (16:00:01, Q3)
  ```
  admin:warm-status	success	2026-10-25 10:44:17
  admin:warm-status	success	2026-10-25 10:48:19
  cessions:warm-analyse	success	2026-10-25 10:50:30
  cessions:warm-marche	success	2026-10-25 10:50:50
  admin:warm-status	success	2026-10-25 10:52:23
  admin:warm-status	success	2026-10-25 10:56:08
  dashboard:warm	success	2026-10-25 11:00:02
  analytics:warm	success	2026-10-25 11:00:03
  carte:warm	success	2026-10-25 11:00:03
  admin:warm-status	success	2026-10-25 11:00:09
  enrich:annuaire	success	2026-10-25 11:01:04
  2026-10-25 15:26:03   (aucune ligne de verrou)
  L3	2026-10-25 16:00:01	admin:warm-status	(aucun)	2026-10-25 16:05:00	2026-10-25 16:00:00	0	5
  L3	2026-10-25 16:00:01	analytics:warm	(aucun)	2026-10-25 16:10:00	2026-10-25 16:00:00	0	10
  L3	2026-10-25 16:00:01	dashboard:warm	(aucun)	2026-10-25 16:10:00	2026-10-25 16:00:00	0	10
  L3	2026-10-25 16:00:01	carte:warm	(aucun)	2026-10-25 16:10:00	2026-10-25 16:00:00	0	10
  ```
- Le `schedule:list` du relevé (vers 10:49) n'a fait sauter aucun passage : ceux d'`admin:warm-status`
  de 10:48 et 10:52 et celui de `cessions:warm-marche` de 10:50 sont là, et aucune tâche n'était due
  à 10:49 (planning lu en entier, `bootstrap/app.php`). Les passages d'`admin:warm-status` qui
  manquent en dev (10:08, 10:40, 11:12) viennent de minutes que le scheduler de dev n'a pas exécutées
  (aucune ligne de son journal), pas d'un verrou ; cause inconnue (artefact de dev supposé).
  `echo "$S SELECT ran_at FROM cron_runs WHERE command = 'admin:warm-status' AND ran_at BETWEEN '2026-10-25 10:00:00' AND '2026-10-25 11:30:00' ORDER BY ran_at;" | $DB` (15:42) ;
  `docker compose logs --no-log-prefix --timestamps --since 2026-10-25T10:39:30Z --until 2026-10-25T10:41:30Z scheduler` (de même autour de 10:08, 10:36 et 11:12)
  ```
  10:00:05 · 10:04:09 · 10:12:05 · 10:16:06 · 10:20:07 · 10:24:10 · 10:28:08 · 10:32:13 · 10:36:13 · 10:44:17 · 10:48:19 · 10:52:23 · 10:56:08 · 11:00:09 · 11:04:08 · 11:08:18 · 11:16:09 · 11:20:08 · 11:24:07 · 11:28:10
  2026-10-25T10:41:00.345892525Z    INFO  No scheduled commands are ready to run.   (rien à 10:40 ; de même rien à 10:08 ni à 11:12, lignes à 10:09:00 et 11:13:00)
  2026-10-25T10:36:00.479639253Z   2026-10-25 10:36:00 Running ['artisan' admin:warm-status] in background  8.98ms DONE
  ```

## Q6 — Historique

- Jusqu'au 2026-08-19 (`8b7c4c0`), 13 durées étaient écrites en secondes, que Laravel multiplie par
  60 : `3600` valait 60 h, `18000` (celle de `bodacc:reenrich-cession-naf`) 12,5 jours ;
  `enrich:annuaire` et `bodacc:reenrich-cession-naf` étaient gelées en prod depuis le 2026-08-17 par
  des verrous orphelins, sans trace dans `cron_runs` (mesure du 2026-08-19). Le même jour
  (`2eba69f`, puis `2e3bcff` pour l'ordre), `schedule:clear-cache` entre au déploiement, dont l'arrêt
  (`down`) laissait des verrous orphelins. Le commentaire de `bootstrap/app.php` l. 115-118
  (`35cc91d`, 2026-08-20) dit `bodacc:reenrich-cession-naf` « bloqué 14 jours par un verrou
  orphelin, statut « success » chaque nuit » ; le message du même commit précise « pendant 14 jours
  en local » : ce constat vient de la dev, pas de la prod.
  `git log --format='%h %ad %s' --date=short -S'schedule:clear-cache'` ; `git show 8b7c4c0 --format='%h %ad%n%s%n%n%b' --date=iso --stat | head -40` ;
  `git show 8b7c4c0 --format= -- bootstrap/app.php | grep -E '^[-+].*(withoutOverlapping|reenrich-cession-naf|enrich:annuaire)'` ;
  `git show 2eba69f --format='%h %ad%n%s%n%n%b' --date=iso --stat | head -40` ;
  `sed -n '115,118p' bootstrap/app.php` ; `git blame -L 115,118 --date=short bootstrap/app.php` ; `git show 35cc91d0 --format='%h %ad%n%s%n%n%b' --date=iso --stat`
  ```
  bb9ed16 2026-09-22 chore(claude): réécrire le CLAUDE.md racine en invariants vérifiés   (retire une mention de CLAUDE.md)
  2e3bcff 2026-08-19 fix(deploiement): l'ordre de l'etape 7b creait la concurrence qu'elle devait eviter
  2eba69f 2026-08-19 fix(prod): les logs survivent au deploiement, et le deploiement ne gele plus de crons
  8b7c4c0 2026-08-19 12:04:58 +0200   Les 13 valeurs explicites etaient ecrites comme des secondes. … `3600` valait 60 heures, `18000` 12,5 jours … Mesure le 19/08/2026 : enrich:annuaire et bodacc:reenrich-cession-naf gelees depuis le 17/08, invisibles dans cron_runs.
  -            ->withoutOverlapping(18000)
  +            ->withoutOverlapping(300)
  Enfin `schedule:clear-cache` apres redemarrage : `down` tue les taches en cours sans qu'elles relachent leur verrou …
  35cc91d0 (Maxime Monnier 2026-08-20 117)             // jusqu'à l'expiration — constaté le 20/08/2026 sur `bodacc:reenrich-cession-naf`,
  35cc91d0 (Maxime Monnier 2026-08-20 118)             // bloqué 14 jours par un verrou orphelin, statut « success » chaque nuit.
  Verrou borne a 10 min au passage : le defaut de `withoutOverlapping()` est de 24 h, et c'est lui qui a gele `bodacc:reenrich-cession-naf` pendant 14 jours en local, statut « success » chaque nuit.
  ```
- `CACHE_STORE` n'a jamais été déclaré en prod (`sessions.md` Q2) : magasin `database` depuis le
  début, donc verrous dans `cache_locks` (supposé, règle 9 ; la page `/admin` affiche le pilote du
  cache).
  `sed -n '418,422p' app/Services/AdminStatusService.php` ; `grep -n -E 'queue_driver|cache_driver|Queue driver|Cache driver' resources/js/pages/Admin.tsx` ; `grep -n -E "'default' =>" config/cache.php`
  ```
              'queue_driver'       => config('queue.default'),
              'cache_driver'       => config('cache.default'),
  325:                                            label: 'Queue driver',   329:                                            label: 'Cache driver',
  18:    'default' => env('CACHE_STORE', 'database'),
  ```

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 0 ligne, 0.02 Mo ($R l. 7). La photo date d'entre 10:08:11 et 10:16:43 Paris, un
  mardi (`sessions.md` Q7). Règle 8, ce qui pouvait tenir un verrou à cet instant : `admin:warm-status`
  seulement de 10:12:00 à 10:12:10 Paris environ (toutes les 4 min, environ 10 s, rendu à sa fin) ;
  les réchauffages de 10:00 Paris, finis en quelques secondes ; les tâches longues de la nuit et du
  matin si elles duraient encore (`bodacc:enrich-inpi` à 05:00 Paris, environ 4 h 35 mesurées en août,
  `8b7c4c0` ; `bodacc:fix-naf` à 06:00 Paris, 2 h 58) ; `enrich:annuaire` de la veille s'il durait
  plus de 22 h, avec alors un verrou déjà expiré, gardé jusqu'à la loterie. 0 ligne dit qu'aucun verrou,
  vivant ou expiré, n'était dans la table à cet instant (supposé : aucun orphelin non encore purgé).
  Horaires et durées : `bootstrap/app.php`, lu en entier avec l'outil Read (l. 180-183, 207-210,
  319-323, 334-368, 377-380) ; durées d'août : message de `8b7c4c0` (Q6).
- Prod, 2026-10-25 : aucune clé `framework/schedule` dans la table `cache` ($V, 15 formes) : conforme,
  les verrous vont dans `cache_locks`, que `$V` ne lit pas.
- Dev : 0 à 10:42:30 et 10:59:36, 1 à 10:49:44, 2 à 11:00:07 (relevé) ; 0 à 15:26:03, 1 à 15:40:03,
  4 à 16:00:01 (fusion) ; `update_time` à 15:19:19 lu à 15:20 (Q1).
- Manque : une lecture de prod pendant une tâche longue (`complement-divers-laravel` L3, un jour de
  semaine de 12:05 à 12:59 Paris) : attendu, une ligne `laravel-cache-framework/schedule-<sha1>`
  nommée `enrich:annuaire`, prise à 12:00 Paris, si la tâche tourne encore.

## Q8 — Fiabilité

- (1) **Table vide : état normal hors passage.** Chaque passage supprime son verrou à sa fin
  (`removeMutex()`), et la loterie purge les verrous expirés : « aucune ligne ne reste » pour ces
  deux raisons (Q3, Q5). Rattachement : aucun défaut.
- (2) **Verrou orphelin invisible au récapitulatif.** Un processus tué (arrêt de conteneur hors
  `deploy.sh`, manque de mémoire) laisse son verrou jusqu'à expiration (1440 min pour 11 tâches) :
  la tâche est sautée sans bruit. `RecordCronRun` n'écoute que la fin et l'échec, pas le saut
  (`ScheduledTaskSkipped` existe, non écouté) : rien n'entre dans `cron_runs`. `monitor:cron-digest`
  liste les tâches attendues mais absentes, mais en regroupant par nom de commande (premier mot après
  `artisan`, des deux côtés) : une ligne gelée reste cachée dès qu'une autre ligne du même nom a
  tourné dans les 24 h. Trois lignes partagent `bodacc:enrich-sirene`, deux
  `vendeur:calculate-scores` (dont la passe `--force` du dimanche), deux `enrich:annuaire`. Dev :
  192 lignes `bodacc:enrich-sirene` en 14 jours, toutes années confondues. Rattachement : nouveau
  (interne), voisin de R17.
  `sed -n '20,32p' app/Providers/AppServiceProvider.php` (lu) ; `ls $FW/Console/Events/ | grep -E '^Scheduled'` ;
  `sed -n '28,70p' app/Listeners/RecordCronRun.php` (lu) ; `grep -n -A12 'function commandName' app/Console/Commands/CronDigestCommand.php` ;
  `sed -n '30,70p' app/Console/Commands/CronDigestCommand.php` (lu) ;
  `grep -n -E "command\('(bodacc:enrich-sirene|vendeur:calculate-scores|enrich:annuaire)" bootstrap/app.php` ;
  `echo "$S SELECT command, COUNT(*), MAX(ran_at) FROM cron_runs WHERE command LIKE 'bodacc:enrich-sirene%' OR command LIKE 'vendeur:calculate-scores%' OR command LIKE 'enrich:annuaire%' GROUP BY command ORDER BY command;" | $DB` (15:27)
  ```
  \Illuminate\Console\Events\ScheduledTaskFinished::class,   \Illuminate\Console\Events\ScheduledBackgroundTaskFinished::class,   \Illuminate\Console\Events\ScheduledTaskFailed::class,
  ScheduledBackgroundTaskFinished.php · ScheduledTaskFailed.php · ScheduledTaskFinished.php · ScheduledTaskSkipped.php · ScheduledTaskStarting.php
  41:            $command = $this->commandName($task->command ?? null);   (RecordCronRun ; « "'/usr/bin/php' 'artisan' bodacc:enrich-sirene --year=2025" → "bodacc:enrich-sirene" »)
  121:        if (preg_match('/artisan[\'"]?\s+([^\s\'"]+)/', $raw, $m)) {   (CronDigestCommand)
  37:        $runs = CronRun::where('ran_at', '>=', $since)->get()->groupBy('command');
  53:            $command = $this->commandName($event->command ?? '');
  63:            if (! isset($ok[$command]) && ! isset($failed[$command])) {
  64:                $missing[$command] = true;
  69 vendeur:calculate-scores · 78 vendeur:calculate-scores --force · 130 bodacc:enrich-sirene --year=2025 · 141 --year=2024 · 276 --year='.date('Y').' · 377 enrich:annuaire · 391 enrich:annuaire --missing-address --targets-only
  bodacc:enrich-sirene	192	2026-10-25 03:56:50
  enrich:annuaire	91	2026-10-25 11:01:04
  vendeur:calculate-scores	89	2026-10-24 22:31:28
  ```
- (3) **Un verrou par ligne de planification, pas par commande.** Le nom porte l'expression et la
  commande complète (Q3) : les deux `vendeur:calculate-scores` et les trois `bodacc:enrich-sirene`
  peuvent tourner ensemble. Pour les scores, c'est le cas de R52 (passe du dimanche de 5 h 37 le
  2026-10-18, `reparations.md` l. 134). Pour SIRENE, dont le débit est limité par IP toutes commandes
  confondues (`CLAUDE.md`), les lignes de 02:00 et 03:00 Paris ne font rien tant que 2024 et 2025
  sont enrichies à 100 % (`bootstrap/app.php` l. 127-129) : supposé sans effet aujourd'hui.
  Rattachement : R52 pour les scores ; nouveau (interne) pour SIRENE.
  `sed -n '115,118p;127,129p' bootstrap/app.php` ; `grep -n -E '^\| R52 ' database/audit/reparations.md`
  ```
          // `--delay=2000` : même débit mesuré que le cron de 23:30 (voir son commentaire). Ces deux
          // crons sont des no-op tant que 2024-2025 sont enrichies à 100 %, mais `--reset-errors` est
  134:| R52 | Ramener la passe complète du dimanche des scores vendeur dans son créneau (5 h 37 le 2026-10-18, pour 1 h 07 et un verrou de 3 h écrits dans `bootstrap/app.php`, commentaire à corriger) ; …
  ```
- (4) **Fin de tâche perdue au changement d'année** (latent) : `schedule:finish` retrouve la tâche par
  le nom de son verrou dans un planning reconstruit ; or deux commandes contiennent `date('Y')`
  (`bodacc:scan-year` à 21:00 Paris, `bodacc:enrich-sirene --year=<année>` à 23:30 Paris, verrou de
  480 min), et l'année de PHP change à minuit UTC (application en UTC), soit 01:00 Paris l'hiver. Une
  passe de 23:30 Paris le 31 décembre qui finit après 01:00 Paris ne retrouve pas sa tâche : verrou
  non rendu (sans effet, le nom de l'année suivante diffère) et fin absente de `cron_runs`. Supposé
  (non rejoué). Rattachement : nouveau (interne).
  `grep -n -E 'mutexName\(\) ==|->finish\(|ScheduledBackgroundTaskFinished' $FW/Console/Scheduling/ScheduleFinishCommand.php` ;
  `grep -n -E "date\('Y'\)" bootstrap/app.php` ; `grep -n -E "'timezone' =>" config/app.php` ;
  `grep -n -E 'date_default_timezone_set' $FW/Foundation/Bootstrap/LoadConfiguration.php`
  ```
  44:            ->filter(fn ($value) => $value->mutexName() == $this->argument('id'))
  46:                $event->finish($this->laravel, $this->argument('code'));
  48:                $this->laravel->make(Dispatcher::class)->dispatch(new ScheduledBackgroundTaskFinished($event));
  252:        $schedule->command('bodacc:scan-year '.date('Y').' --resume --refresh=2')
  276:        $schedule->command('bodacc:enrich-sirene --year='.date('Y').' --limit=10000 --delay=2000')
  68:    'timezone' => 'UTC',
  65:        date_default_timezone_set($config->get('app.timezone', 'UTC'));
  ```
- (5) **`schedule:list` écrit** (W3), alors que `CLAUDE.md` la donne dans sa table « Commandes » sans
  dire qu'elle écrit, et que `DEPLOY.md` l'emploie en prod pour diagnostiquer. Effets : lignes
  passagères ; un verrou expiré disparaît (sans gêne : expiré, il ne bloquait plus) ; course de
  quelques millisecondes avec le scheduler, qui sauterait la tâche s'il tombait sur la prise
  passagère (supposé, non rejoué). Rattachement : nouveau (interne).
- (6) **Passage plus long que son verrou** (supposé, déduit du code) : un verrou expire même si sa
  tâche tourne encore ; au passage suivant, la même ligne le reprend (`acquire()` reprend un verrou
  expiré, l. 84) et tourne en parallèle, et la fin du premier passage efface le verrou du second
  (`forceRelease()` supprime par clé, quel que soit le propriétaire, l. 165-169). Sans effet pour la
  passe du dimanche (5 h 37 pour un verrou de 3 h, R52 : passage suivant une semaine plus tard) ;
  possible pour `enrich:annuaire` (verrou de 960 min, quotidien) si un passage dure plus de 16 h,
  piste pour la cause inconnue de ses fins rares en prod (`enrichment_logs.md`, JL1b : 17 fins sur
  14 jours depuis le 2026-08-17). Une table de verrous ne montre pas deux passages d'une même ligne
  (une seule clé) : L3 donne seulement l'heure de prise du verrou présent. Rattachement : hors famille
  (`enrichment_logs`), sans défaut nouveau ici.

## Q9 — Conséquences

- Rien de visible directement. Un verrou orphelin gèle une tâche sans bruit : données non
  rafraîchies (historique : `enrich:annuaire` et `bodacc:reenrich-cession-naf` gelées en prod du
  2026-08-17 à la correction du 2026-08-19, `bodacc:reenrich-cession-naf` 14 jours en local, Q6), et
  le récapitulatif du soir peut ne pas le signaler (Q8 (2)).

## Mesures de prod manquantes

Requête proposée `complement-divers-laravel` (fichier de travail de la fusion, gardé hors dépôt) :

- L1 — nombre de verrous à l'instant de la mesure, heure, démarrage du serveur.
- L1b — `update_time` de la table : dernière prise ou dernier rendu de verrou depuis le démarrage du
  serveur de prod (attendu : quelques minutes au plus, `admin:warm-status`).
- L1c — empreintes des colonnes et des index (Q1).
- L3 — chaque verrou présent, nommé par sa tâche (sha1 calculé depuis les 33 lignes de
  `bootstrap/app.php`), son préfixe, son heure de prise, son expiration : tranche le préfixe de
  prod (Q2), un verrou vivant pendant une tâche longue (Q7) et l'absence d'orphelin (Q8 (1)) ; donne
  l'heure de prise du verrou d'`enrich:annuaire` (Q8 (6)).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris, un lundi), avec l'accord de l'utilisateur, hors du créneau de son en-tête (12:05-12:59 Paris,
pendant `enrich:annuaire`). Règle 8 : à cette heure, `admin:warm-status` (toutes les 4 min) prend et
rend son verrou ; `decp:import` (lundi 07:30 Paris) avait fini.

- Schéma (L1c) : 3 colonnes, empreintes des colonnes et des index égales à la dev.
- Verrous (L1, L3n) : 0 ligne, aucun verrou présent ni expiré ; dernière écriture de la table
  (`update_time`) le 2026-10-26 à 08:24:10 UTC, le passage d'`admin:warm-status` de 08:24. Le
  serveur de prod a démarré le 2026-10-22 à 21:17:24 UTC.
- Non mesuré : un verrou vivant pendant une tâche longue et l'heure de prise de celui
  d'`enrich:annuaire` (L3 ne rend aucune ligne hors du créneau) ; Q7 et Q8 (6) restent supposés.
  Aucun verrou orphelin à 08:27 UTC (Q8 (1), prouvé à cette heure).

## Q10 — Aucun chantier

Aucun chantier ne s'impose. La table est celle des verrous du mutex du scheduler : Laravel y range les verrous de `withoutOverlapping` parce que le store `database` en fournit (`sed -n '41,46p;60,65p' vendor/laravel/framework/src/Illuminate/Console/Scheduling/CacheEventMutex.php`). Elle est vide hors d'un passage (0 ligne et aucun verrou expiré le 2026-10-26 à 08:27:34 UTC : `grep -E '^(L1|L3n)\s' database/audit/complement-divers-laravel-prod.txt`) et n'a aucun défaut de donnée. Aucun code de l'application n'y écrit (`git grep -n -E "Cache::lock|cache_locks" -- app routes bootstrap config database tests ':!database/audit'` → la seule migration de création, l. 20 et 33). Ses défauts tiennent au planning et à la surveillance : un verrou par ligne de planification et un nom recalculé par `date('Y')` (`bootstrap/app.php:252` et `:276`, `ScheduleFinishCommand.php:44-48`), des homonymes regroupés par `RecordCronRun` et `CronDigestCommand` (`app/Console/Commands/CronDigestCommand.php:115-123`), un saut que rien n'écoute (`app/Providers/AppServiceProvider.php:26-28` n'écoute pas `ScheduledTaskSkipped`). Ils se corrigent dans ce code, sans toucher la table. Le gabarit actuel du framework met un index sur `expiration` et un `bigInteger` (`sed -n 20,24p vendor/laravel/framework/src/Illuminate/Cache/Console/stubs/cache.stub`) : c'est sans objet pour une table de quelques lignes, que la loterie purge une prise sur 50 (`DatabaseLock.php:93-94`), et dont l'`int` ne déborde qu'en 2038, une expiration valant au plus 1440 min après la prise (`grep -c -E '^\s*->withoutOverlapping\(\)' bootstrap/app.php` → `11` tâches au défaut de 1440 min, les autres en dessous). Si le chantier de `cache` suit ce gabarit, la même migration peut le faire ici, pendant la coupure de `deploy.sh` (étape 5, scheduler arrêté), sans coût mesurable.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Rattachement de (1) à R17, contre ses preuves et contre la fiche `cron_runs`.** La fiche : « Une tâche gelée … n'est signalée nulle part dès qu'une tâche du même nom a tourné dans les 24 h (…) — R17 ». Juste : les preuves écrivent « Rattachement : nouveau (interne), voisin de R17 », et la fiche `cron_runs` rattache le même mécanisme, le masquage par un homonyme, à R77 ; R17 vise la cause muette des échecs, pas une tâche sautée. `grep -o -E "(gelée par un verrou orphelin[^—]*— R1[0-9]|masquée par son homonyme[^—]*— R7[0-9])" audit-base.md` → `masquée par son homonyme ; … 25 soirs sur 35 — R77` · `gelée par un verrou orphelin, ou sautée, … — R17` ; `sed -n 307,308p database/audit/preuves/cache_locks.md` → « Rattachement : nouveau (interne), voisin de R17 » ; `grep -n -E '^\| R17 ' database/audit/reparations.md` → `33:| R17 | Rendre visibles les échecs des tâches planifiées | bodacc_scan_jobs (5), cron_runs sans message d'erreur | interne | — |`. À écrire : « — R77 » (même réparation que `cron_runs` (3)).

2. **(2) tait le cas prouvé des scores et ne garde que le cas supposé de SIRENE.** La fiche : « Un verrou par ligne de planification, pas par commande : les trois passes `bodacc:enrich-sirene` peuvent tourner ensemble … (supposé sans effet aujourd'hui) ». Juste : les preuves (3) donnent aussi les deux lignes `vendeur:calculate-scores`, rattachées à R52, et ce cas a eu lieu : la passe complète du dimanche 2026-10-18, partie à 22:00 Paris (20:00 UTC), a fini le 2026-10-19 à 01:37:47 UTC, après le départ de la passe quotidienne de 00:30 Paris (22:30 UTC) et de la reconstruction de 00:45 Paris (22:45 UTC), qui ont tourné pendant elle (déduit : TR3 compte 70 fins à 22 h UTC pour les 69 nuits du 2026-08-17 au 2026-10-24, sans dater chaque nuit). `grep -E '^TR3\s+vendeur:calculate-scores' database/audit/complement-divers-technique-prod.txt` → `… 1 1 0 2026-10-19 01:37:47 2026-10-19 01:37:47` · `… 21 7 0 …` · `… 22 70 0 2026-08-17 22:31:49 2026-10-24 22:32:09` ; `sed -n '69,72p;78,81p' bootstrap/app.php` → `dailyAt('00:30')` · `weeklyOn(0, '22:00')` · `withoutOverlapping(180)` ; `sed -n 328,334p database/audit/preuves/cache_locks.md` → « … les deux `vendeur:calculate-scores` et les trois `bodacc:enrich-sirene` peuvent tourner ensemble. Pour les scores, c'est le cas de R52 … ». À écrire : « les deux passes `vendeur:calculate-scores` ont tourné ensemble la nuit du 2026-10-18 au 2026-10-19 (R52) ; les trois passes SIRENE le peuvent (supposé sans effet aujourd'hui) ».

3. **(2) « perd sa fin … latent » : supposé donné pour sûr.** La fiche : « une passe du 31 décembre qui finit après 01:00 Paris perd sa fin (nom recalculé avec `date('Y')`, latent) ». Juste : le mécanisme est lu dans le code, jamais rejoué ; les preuves l'écrivent « Supposé (non rejoué) ». `sed -n 346,347p database/audit/preuves/cache_locks.md` → « … fin absente de `cron_runs`. Supposé (non rejoué). Rattachement : nouveau (interne). » À écrire : « (supposé, lu dans le code, latent) ».

4. **(forme) Source de la « dernière écriture » : L1b, pas L1 ni L3n.** La fiche, Couverture : « dernière écriture à 08:24:10 UTC … (mesure de prod du 2026-10-26, L1, L3n) ». Juste : l'heure vient d'`update_time`, mesure L1b. `grep -E '^L1b\s+cache_locks' database/audit/complement-divers-laravel-prod.txt` → `L1b cache_locks 2026-03-12 22:38:59 2026-10-26 08:24:10 NULL`. À écrire : « (L1, L1b, L3n) ».

5. **(précision) Rôle et Lue par.** La fiche : « pris surtout par le scheduler » et « le scheduler à chaque tick ». Juste : aucun code de l'application ne prend de verrou, seuls le scheduler et ses commandes (`schedule:finish`, `schedule:list`, `schedule:clear-cache`) écrivent la table ; et le scheduler ne la lit qu'à l'échéance d'une tâche à verrou, pas à chaque minute. `sed -n 88p database/audit/preuves/cache_locks.md` → « … aucun code de l'application ne prend de verrou. » ; `sed -n '114,125p' vendor/laravel/framework/src/Illuminate/Console/Scheduling/ScheduleRunCommand.php` → `$events = $this->schedule->dueEvents($this->laravel);` … `if (! $event->filtersPass($this->laravel)) {` ; `vendor/laravel/framework/src/Illuminate/Console/Scheduling/ManagesAttributes.php:151-152` → `return $this->skip(function () { return $this->mutex->exists($this);` ; journal du scheduler de dev : `2026-10-25T15:17:00 … No scheduled commands are ready to run.` (aucune tâche due, aucune lecture). À écrire : « pris par le scheduler seul » et « le scheduler, à chaque échéance d'une tâche ».

6. **(preuves) Lignes citées pour R52 fausses.** `cache_locks.md` Q8 (3) appuie « Pour les scores, c'est le cas de R52 » sur `sed -n '115,118p;127,129p' bootstrap/app.php`. Juste : les lignes 115-118 sont le commentaire du verrou de la valorisation, les lignes 127-129 celui des passes SIRENE de 02:00 et 03:00 ; les lignes des scores sont 69-72 et 78-81. `sed -n '115,118p;127,129p' bootstrap/app.php` → `// Verrou borné à 10 min (6× la durée mesurée). Le défaut de withoutOverlapping() …` · `// --delay=2000 : même débit mesuré que le cron de 23:30 …`. À citer : `sed -n '69,72p;78,81p;127,129p' bootstrap/app.php`.

7. **(preuves) Second `schedule:list` de l'audit non consigné.** `cache_locks.md` (l. 29 et 431) : « La fusion ne l'a pas relancée ». Juste : les preuves du cache le citent parmi les commandes de la fusion, vers 15:15 UTC le 2026-10-25, sur la dev : seconde écriture de l'audit dans la table. Effet nul : aucune tâche n'était due à 15:15, et le passage d'`admin:warm-status` qui manque à 15:24 tombe sur une minute que le scheduler de dev n'a pas exécutée (aucune ligne de journal), comme à 10:08, 10:40 et 11:12. `sed -n 450p database/audit/preuves/cache.md` → « `docker compose exec -T app php artisan schedule:list` (heures UTC, fusion, vers 15:15, extrait) » ; `docker compose logs --no-log-prefix --timestamps --since 2026-10-25T15:13:30Z --until 2026-10-25T15:25:30Z scheduler` → `15:15:00 … No scheduled commands are ready to run.` · `15:16:00 Running ['artisan' admin:warm-status]` · `15:20:00 Running ['artisan' admin:warm-status]` · `15:23:00 … No scheduled commands …` · `15:25:00 …` (rien à 15:24) ; `SELECT command, TIME(ran_at) FROM cron_runs WHERE ran_at BETWEEN '2026-10-25 15:00:00' AND '2026-10-25 15:31:00'` (dev) → `admin:warm-status 15:12:05 · 15:16:05 · 15:20:05 · 15:28:05`. À écrire dans l'en-tête : « relancée par la fusion vers 15:15 UTC (`cache.md`, Q7), sans passage manqué ».


### Doutes

1. « — `AMELIORATIONS.md` » pour (3) : la ligne n'existe pas encore (`grep -n -i -E "schedule:list|cache_locks" AMELIORATIONS.md` → aucune ligne sur `schedule:list`). Si elle doit être versée après la relecture, comme R61 à R83, ce n'est pas une erreur ; sinon la fiche renvoie à un fichier qui ne la porte pas.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### cache_locks$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : rattachée à R77, comme dans `cron_runs`).
2. Corrigée dans la fiche (Fiabilité (2) : le cas prouvé des scores, R52).
3. Corrigée dans la fiche (Fiabilité (3) : « supposé, lu dans le code, non rejoué »).
4. Corrigée dans la fiche (Couverture : `update_time` de L1b).
5. Corrigée dans la fiche (Rôle et Lue par : le scheduler et ses commandes, à l'échéance d'une tâche à verrou).
6. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : les lignes de `bootstrap/app.php` des deux passes de scores sont 69-72 et 78-81.
7. Corrigée dans la fiche (Fiabilité (4) : l'audit a lancé `schedule:list` deux fois sur la dev, la seconde vers 15:15 UTC le 2026-10-25, sans effet).

## Vérifications de la fusion (2026-10-25)

1. Q1 — colonnes, clé primaire, date de recréation (2026-08-17 15:07:25), compteur `NULL` (aucune
   colonne auto-incrémentée), migration du premier commit, `$R` l. 7 : identiques à 15:20.
2. Q2 — `DatabaseStore` l. 344-345, `CacheManager` l. 199-201, `config/cache.php` l. 42-47 et 115 :
   identiques. **Précisé** : le préfixe vide de dev est déduit (`APP_NAME` vaut `Cimeo`, donc
   `CACHE_PREFIX` est déclaré vide), et non plus seulement supposé. Le cache de dev a changé depuis le
   relevé (74823 clés alors, 74878 à 15:25:01), toujours sans clé `laravel-cache-` ni
   `framework/schedule-`.
3. Q3 — comptes de `bootstrap/app.php` (33, 30, 11, aucun `onOneServer`) : identiques ; **précisé** :
   34 appels `$schedule->` dont un commenté (l. 190) et 37 occurrences de `withoutOverlapping`, dont 4
   en commentaire (l. 36, 40, 115, 193). Lignes du framework (`ManagesAttributes` 145-152, `Event`
   128-148, 219-227, 809-818, 839-842, `CacheEventMutex` 41-82, `CommandBuilder` 46-61,
   `DatabaseLock` 70-98, 122-130, 138-145, 165-185, `Lock` 89-102) : identiques ; les numéros cités
   par le relevé pour `insert` (73) et `forceRelease` (167) sont ceux du début de l'instruction.
4. Q3 — **nouveau** : formule du nom de verrou vérifiée sur quatre expressions et une commande à
   arguments (verrous vivants à 15:40:03 et 16:00:01, journal du scheduler) ; elle sert à nommer les
   verrous dans L3.
5. Q3, en-tête — `schedule:list` lancé par le relevé : écriture de l'audit, sans passage manqué
   (Q5) ; non relancé par la fusion. **Corrigé** : `CLAUDE.md` ne la dit pas « de lecture » ; il la
   range dans sa table « Commandes » sans dire qu'elle écrit (Q8 (5)).
6. Q5 — fins de `cessions:warm-analyse` (10:50:30), `admin:warm-status` (11:00:09) et
   `enrich:annuaire` (11:01:04) : identiques ; photos de la table du relevé non rejouables, trois
   photos nouvelles de la fusion. **Nouveau** : trois passages d'`admin:warm-status` manquent en dev
   (minutes non exécutées par le scheduler de dev), sans lien avec les verrous ni avec l'audit.
7. Q6 — commits `8b7c4c0`, `2eba69f`, `2e3bcff` : identiques (`-S` rend aussi `bb9ed16`, qui ne touche
   que `CLAUDE.md`). **Corrigé** : les « 14 jours » de `bodacc:reenrich-cession-naf` sont un constat de
   dev (« en local », message de `35cc91d`) ; en prod, la tâche était gelée depuis le 2026-08-17
   (mesure du 2026-08-19), avec un verrou de 18000 min, soit 12,5 jours. Q9 corrigée de même.
8. Q7 — **corrigé** : la liste de la règle 8 du relevé valait pour une heure inconnue « au plus tard
   10:16 Paris » ; elle est refaite pour la photo, prise entre 10:08:11 et 10:16:43 Paris.
9. Q8 (2) — **précisé** : le regroupement par nom vaut des deux côtés (`RecordCronRun` et
   `CronDigestCommand` gardent le premier mot après `artisan`) ; `ScheduledTaskSkipped` existe mais
   n'est pas écouté.
10. Q8 (4) — **corrigé** : l'année de `date('Y')` change à minuit UTC, soit 01:00 Paris l'hiver (le
    relevé disait « après minuit »).
11. Q8 (6) — **nouveau**, supposé : passage plus long que son verrou, et lien avec la cause inconnue
    des fins rares d'`enrich:annuaire` en prod (`enrichment_logs.md`).
