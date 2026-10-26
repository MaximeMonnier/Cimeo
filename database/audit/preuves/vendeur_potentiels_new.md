# vendeur_potentiels_new

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevés A et B du 2026-10-25 (mesures de dev de 10:39 à 13:55 UTC), gardés hors dépôt ;
fusion : chaque écart tranché par une commande lancée de 15:23 à 18:57 UTC, heure donnée avec les
extraits qui en dépendent. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; chaque requête commence par
`SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`
(et `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`) et sa
sortie passe par `2>&1 | grep -v Warning` : préfixe et suffixe omis ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`,
2026-10-20 08:16 UTC ; colonnes = nombre de valeurs non nulles) ; `$Q` =
`database/audit/complement-scores-fusion-prod.txt` (M7 à M15, 2026-10-24 de 16:38:31 à 16:42:45
UTC) ; `$C` = `database/audit/complement-bodacc-scan-prod.txt` (P4, versionnée le 2026-10-20 à
21:42 Paris) ; `$V` = `database/audit/verification-urgents-prod.txt` (V4, versionnée le 2026-10-22
à 10:07 Paris). Heures en UTC, sauf « Paris » ; l'application tourne en UTC (`config/app.php`).
Un chiffre de dev est marqué « dev ». La dev est la copie de la prod restaurée le 2026-08-17 vers
15:00 UTC (`bodacc_scan_jobs.md`, Q7) ; une ligne `cron_runs` d'avant cette heure est dite
« copie » (supposée identique à la prod). La table n'existe pas en dev, et elle est vide en prod :
les faits portent sur le code, le schéma copié et les passages de la reconstruction. Défaut
amont : #296. Commandes lancées depuis la racine du dépôt.

## Q1 — Schéma

- Aucune migration ne la crée : `vendeur:rebuild-potentiels` la crée à chaque passage par
  `CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels` (l. 76), qui recopie colonnes et
  index de la table en service, avec un compteur `AUTO_INCREMENT` reparti à 1. Seuls la commande,
  `DEPLOY.md` et les fiches nomment la table.
  `git grep -n vendeur_potentiels_new -- database ':!database/audit'` (vide) ;
  `git grep -n -e 'vendeur_potentiels_new' -e 'vendeur_potentiels_old' -- . ':!database/audit' | cut -c1-150`
  ```
  DEPLOY.md:231:La plus sûre des quatre : construction dans `vendeur_potentiels_new`, `RENAME` atomique, refus du
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:74:        DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:75:        DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_old');
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:76:        DB::statement('CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels');
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:79:            INSERT INTO vendeur_potentiels_new (
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:203:        $count   = (int) DB::table('vendeur_potentiels_new')->count();
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:208:            DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:214:            DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:219:        DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur
  app/Console/Commands/RebuildVendeurPotentielsCommand.php:220:        DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_old');
  audit-base.md:40, 245, 248, 250, 364 (fiches)
  ```
- Son schéma est donc celui de `vendeur_potentiels` : en dev, 32 colonnes et 16 index, empreinte
  des colonnes 1128914227, la même qu'en prod (M7c), à condition de régler
  `group_concat_max_len = 65536` comme M7c ; sans ce réglage (1024 octets par défaut), la
  concaténation est coupée et l'empreinte de dev vaut 3525858765. En prod, 16 index (M7a). Le
  schéma propre de `vendeur_potentiels_new` en prod n'est pas mesuré (M7c ne la lit pas) : supposé
  identique, par construction (AN4a). (Corrigé par la prod : prouvé, 32 colonnes et empreinte
  1128914227 pour les deux tables, AN4a.)
  `echo "SET SESSION group_concat_max_len = 65536; SELECT table_name, COUNT(*) colonnes, CRC32(GROUP_CONCAT(CONCAT_WS(':', column_name, column_type, is_nullable, IFNULL(column_default, 'NULL'), extra) ORDER BY ordinal_position SEPARATOR ',')) empreinte FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name LIKE 'vendeur_potentiels%' GROUP BY table_name;" | $DB` (15:25) ;
  la même sans le `SET` (16:02) ; `sed -n '/^SELECT .M7c/,/GROUP BY/p' database/audit/complement-scores-fusion.sql | grep -c vendeur_potentiels_new` ;
  `grep -n 'group_concat_max_len' database/audit/complement-scores-fusion.sql` ; `sed -n '18,33p;47p' $Q | cut -f1-3 | sort -u | wc -l`
  ```
  vendeur_potentiels	32	1128914227      (dev ; aucune ligne pour vendeur_potentiels_new)
  @@session.group_concat_max_len 1024 · vendeur_potentiels	32	3525858765
  0
  49:SET SESSION group_concat_max_len = 65536;
  17      (16 lignes M7a, une par index, et la ligne M7c : 47:M7c vendeur_potentiels 32 1128914227)
  ```
- Dev : absente (dev, 16:05).
  `echo "SHOW TABLES LIKE 'vendeur_potentiels%';" | $DB` ; mesure AN2 sur dev (15:55)
  ```
  vendeur_potentiels
  AN2	table absente	NULL
  ```
- Prod : présente au relevé du 2026-10-20 (0 ligne, 0.25 Mo, 32 colonnes toutes à 0) et le
  2026-10-24 (M7d : recréée le 2026-10-23 à 22:45:00, compteur à 16384, contre 236759 pour la table
  en service). Le `NULL` de `plus_grand_id` n'est pas un compte : la requête M7d n'a pas de branche
  pour cette table (`CASE` sans `ELSE`).
  `awk -F'\t' 'NR==38 { s = $2; sub(/.*"colonnes":\{/, "", s); sub(/\}.*/, "", s); n = split(s, a, ","); print $1, n }' $R` ;
  `grep -n '^vendeur_potentiels_new' $R | cut -c1-90` ; `sed -n '54,55p' $Q` ;
  `sed -n '/^SELECT .M7d/,/;$/p' database/audit/complement-scores-fusion.sql | grep -E "WHEN '|IN \("`
  ```
  vendeur_potentiels_new 32
  38:vendeur_potentiels_new	{"lignes":0,"taille_mo":0.25,"colonnes":{"id":0,"siren":0,"raison_sociale":0,…
  M7d	vendeur_potentiels	236759	2026-09-03 22:45:00	236758
  M7d	vendeur_potentiels_new	16384	2026-10-23 22:45:00	NULL
  WHEN 'opportunity_scores' … WHEN 'vendeur_potentiels' THEN (SELECT MAX(id) FROM vendeur_potentiels) WHEN 'favorites' … WHEN 'saved_searches' …   (aucun WHEN 'vendeur_potentiels_new')
  AND t.table_name IN ('opportunity_scores', 'company_valuations', 'vendeur_scores',
  ```
- Les 0.25 Mo de prod sont ceux d'une table vide à 16 index : une page de 16 Kio par index,
  16 × 16384 = 262144 octets, soit 0.25 Mio. Déduit : chacune des 9 tables vides de dev occupe
  exactement une page par index (preuves `csv_imports.md`, Q1, même requête, 15:25), et la table en
  service a 16 index en prod (M7a).

## Q2 — Modèle

- Aucun modèle, par choix écrit dans `CLAUDE.md` pour `vendeur_potentiels` (« n'a pas de
  modèle ») ; la table de travail n'est nommée que par la commande (Q1).
  `ls app/Models/ | grep -i -E 'listing|potentiel|news|csv'`
  ```
  CsvImport.php
  MaNews.php
  ```

## Q3 — Écrivains

- W1 — `vendeur:rebuild-potentiels`, chaque nuit à 00:45 Paris (`withoutOverlapping(60)`,
  `runInBackground`, échec signalé par une ligne de journal) : `DROP` de `_new` et de `_old`
  (l. 74-75), `CREATE … LIKE` (l. 76), un seul `INSERT … SELECT` à 31 colonnes nommées (l. 79),
  `COUNT(*)` (l. 203) ; puis, selon l'issue : `--dry-run` → `DROP` de `_new` (l. 208) ;
  agrégation vide → `DROP` de `_new` et `FAILURE` (l. 214) ; sinon `RENAME` atomique (l. 219), où
  `_new` devient `vendeur_potentiels`, puis `DROP` de `_old` (l. 220). Aucun `try`, `catch` ni
  `finally` : une exception pendant l'`INSERT` laisse `_new` en place, vide (l'instruction entière
  est annulée), et la table en service intacte (#296). Aussi lancée à la main (`DEPLOY.md`,
  l. 228 et 248).
  `sed -n '92,98p' bootstrap/app.php` ; `grep -n -E "vendeur_potentiels_(new|old)|\btry\b|catch \(|finally|function handle" app/Console/Commands/RebuildVendeurPotentielsCommand.php` ;
  `grep -n -E 'artisan vendeur:rebuild-potentiels' DEPLOY.md`
  ```
  $schedule->command('vendeur:rebuild-potentiels') ->dailyAt('00:45') ->timezone('Europe/Paris') ->withoutOverlapping(60) ->runInBackground()
      ->onFailure(fn () => \Log::error('🔴 vendeur:rebuild-potentiels FAILED at '.now()))
  34:    public function handle(NafService $nafService, VendeurRepository $repository): int
  74, 75, 76, 79, 203, 208, 214, 219, 220 (lignes de Q1 ; aucune ligne try, catch ni finally)
  228:docker exec laravel-inertia-app-prod php artisan vendeur:rebuild-potentiels
  248:docker exec laravel-inertia-app-prod php artisan vendeur:rebuild-potentiels
  ```
- Un déploiement interrompt une reconstruction en cours : l'étape 2 de `deploy.sh` arrête tous les
  conteneurs (`down`), ce qui tue les tâches en cours sans libérer leur verrou ; l'`INSERT`
  interrompu laisse alors `_new` en place jusqu'au passage suivant (déduit). `deploy.sh` ne lance
  pas la reconstruction (fichier lu avec l'outil Read, l. 70-74 et 150-155 : la commande n'y
  figure pas ; seules les commandes `*:warm` y sont relancées, étape 7c).
  ```
  73:docker compose -f docker-compose.prod.yml --env-file .env --profile outils down 2>/dev/null || true
  151:# 1. `down` (étape 2) tue les tâches en cours sans qu'elles relâchent leur verrou
  152:#    withoutOverlapping. Un verrou orphelin empêche la commande de redémarrer, en
  ```
- Aucun autre écrivain : `RecomputeNafFamillesCommand` et `RecomputeOpportunityLevelsCommand`
  écrivent `vendeur_potentiels`, pas la table de travail (inventaire de Q1).

## Q4 — Lecteurs

- Seuls lecteurs : le `COUNT(*)` de la même commande (l. 203), qui décide du `RENAME` (l. 219).
  Aucune page, prop, cache, export, score ni test ne la lit ; aucun code ne liste les tables de la
  base. `DEPLOY.md` (l. 231-234) la décrit ; les mesures d'audit la lisent par `information_schema`.
  `git grep -n -i -E "information_schema|SHOW TABLES|Schema::getTables|Schema::hasTable" -- app routes bootstrap config database/seeders` (vide) ;
  `sed -n 231,234p DEPLOY.md`
  ```
  La plus sûre des quatre : construction dans `vendeur_potentiels_new`, `RENAME` atomique, refus du
  swap si l'agrégation est vide. En cas de crash, la table en service est intacte et **il n'y a rien à
  nettoyer à la main** — la commande droppe `_new` et `_old` en tête de `handle()`. Vérifié en créant
  les deux tables résiduelles avant de relancer : reconstruction normale, résidus supprimés.
  ```

## Q5 — Fraîcheur

- Recréée à chaque passage de 00:45 Paris (22:45 UTC en heure d'été ; 23:45 UTC à partir de la
  nuit du 2026-10-25 au 2026-10-26), supprimée en tête du passage suivant (l. 74). Après une
  réussite, elle n'existe plus sous ce nom : le `RENAME` (l. 219) en fait la table en service, sans
  `DROP` ; après un échec, elle reste, vide, jusqu'au passage suivant. `DEPLOY.md` dit vrai pour la
  reconstruction (« rien à nettoyer à la main »). Aucun cache.
  `date -u -d 'TZ="Europe/Paris" 2026-10-26 00:45' '+%F %H:%M UTC'` ; `sed -n '200,220p' app/Console/Commands/RebuildVendeurPotentielsCommand.php | grep -E "DROP|RENAME|count === 0|dry-run"`
  ```
  2026-10-25 23:45 UTC
  if ($this->option('dry-run')) {   DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');
  if ($count === 0) {   DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_new');
  DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels');
  DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_old');
  ```

## Q6 — Historique

- Le mécanisme (`DROP`, `CREATE … LIKE`, `INSERT … SELECT`, `COUNT`, `RENAME`), déjà sans `try`,
  est celui de la première version (`0e6cd6f`, 2026-06-01) ; les commits suivants changent
  l'agrégation, pas la table de travail (preuves `vendeur_potentiels.md`, Q6).
  `git show 0e6cd6f:app/Console/Commands/RebuildVendeurPotentielsCommand.php | grep -n -E "_new|_old" | cut -c1-120`
  ```
  18: * est échangée atomiquement (build dans `_new`, RENAME) → aucune fenêtre de table vide.
  65: DROP TABLE IF EXISTS vendeur_potentiels_new · 66: … _old · 67: CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels
  70: INSERT INTO vendeur_potentiels_new ( · 177: count() · 182, 188: DROP … _new · 193: RENAME … · 194: DROP … _old
  ```
- Prod : succès chaque jour du 2026-08-25 au 2026-09-03 (dates UTC de `cron_runs`), échec chaque
  jour du 2026-09-04 au 2026-10-19 (P4a : 10 succès, 46 échecs), puis chaque jour du 2026-10-17 au
  2026-10-21 (V4), et 35 échecs du 2026-09-19 au 2026-10-23 (M12b). Dernière réussite : la table en
  service, reconstruite le 2026-09-03 à 22:45:00 (V4b). La table de travail existe donc en prod,
  vide entre deux passages, depuis le passage du 2026-09-04 à 22:45 UTC (supposé : chaque passage
  la recrée puis échoue ; seuls le relevé du 2026-10-20 et M7d l'observent).
  `awk -F'\t' '/^P4a/ { if ($3 == 1) s++; if ($4 == 1) f++; if (min == "") min = $2; max = $2; if ($3 == 1) ls = $2; if ($4 == 1 && ff == "") ff = $2 } END { print min, max, s, f, "dernier succes", ls, "premier echec", ff }' $C` ;
  `sed -n '139p' $C` ; `grep -E '^V4' $V` ; `sed -n 136p $Q`
  ```
  2026-08-25 2026-10-19 10 46 dernier succes 2026-09-03 premier echec 2026-09-04
  mesure	jour	succes	echecs	duree_ms_max
  V4	2026-10-21 22:45:57	failed · 10-20 22:45:56 · 10-19 22:45:57 · 10-18 22:45:53 · 10-17 22:46:00 failed
  V4b	2026-09-03 22:45:00	236758
  M12b	vendeur:rebuild-potentiels	failed	35	2026-09-19 22:45:36	2026-10-23 22:45:55
  ```
- Dev : 76 succès dans la copie (2026-06-02 au 2026-08-16), 11 succès depuis (2026-08-17 au
  2026-10-22), aucun échec ; la dernière réussite de dev, le 2026-10-22 à 22:45:36, a renommé la
  table de travail en table en service (créée à 22:45:00). Aucun passage le 2026-10-23 (planificateur
  de dev arrêté, redémarré le 2026-10-24 à 09:18 UTC) ni le 2026-10-24 : la minute de 22:45 UTC manque
  au journal du planificateur de dev, comme 76 des 1440 minutes du 2026-10-24 10:00 au 2026-10-25
  10:00 UTC. Fait de dev seulement : en prod, M12b compte 35 passages en 35 jours.
  `echo "SELECT command, ran_at < '2026-08-17 15:00:00' copie_de_prod, status, COUNT(*), COUNT(DISTINCT DATE(ran_at)) jours, MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE command REGEXP '^(listings:|ma:|vendeur:rebuild)' GROUP BY 1, 2, 3 ORDER BY 1, 2 DESC, 3;" | $DB` (15:46) ;
  mesure AN1b sur dev (15:55) ; `docker inspect --format '{{.State.StartedAt}}' laravel-inertia-scheduler` ;
  `docker compose logs scheduler --since 2026-10-24T22:40:00Z --until 2026-10-24T22:50:00Z --timestamps 2>&1 | grep -o -E '2026-10-24T22:[0-9]{2}' | sort | uniq -c` ;
  `docker compose logs scheduler --since 2026-10-24T10:00:00Z --until 2026-10-25T10:00:00Z --timestamps 2>&1 | grep -E 'No scheduled commands|Running \[' | grep -o -E '20[0-9]{2}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}' | sort -u | wc -l`
  ```
  vendeur:rebuild-potentiels	1	success	76	76	2026-06-02 22:45:28	2026-08-16 22:45:26
  vendeur:rebuild-potentiels	0	success	11	11	2026-08-17 22:45:23	2026-10-22 22:45:36
  AN1b	vendeur_potentiels	2026-10-22 22:45:00	252085	250859	139.34	16
  2026-10-24T09:18:03.785568527Z
  22:40 22:41 22:42 22:43 22:44 22:46 22:47 22:48 22:49   (pas de 22:45)
  1364
  ```

## Q7 — Mesures de prod

- Prod : 0 ligne et 0.25 Mo au relevé du 2026-10-20 ; recréée le 2026-10-23 à 22:45:00, compteur
  16384, au 2026-10-24 (Q1). Le nombre de lignes du 2026-10-24 n'est pas mesuré (M7d ne compte
  pas ; AN2). Au moment de la mesure P4b de D1c (2026-10-20, avant 19:42 UTC), aucune insertion
  dans la table n'était en cours : l'échec n'est pas une insertion bloquée qui durerait.
  `sed -n '196,197p' $C` ; `grep -n -A2 "P4b :" database/audit/complement-bodacc-scan.sql | cut -c1-110`
  ```
  mesure	insertions_en_cours	plus_ancienne_s
  P4b	0	NULL
  75:-- P4b : une insertion de la reconstruction est-elle en cours (bloquée) au moment de la mesure ?
  76:SELECT 'P4b' AS mesure, COUNT(*) AS insertions_en_cours, MAX(time) AS plus_ancienne_s
  77:FROM information_schema.PROCESSLIST
  ```
- Cause de l'échec, lue dans le journal du conteneur `scheduler` de prod et versée dans #296
  (ouverte) : `raison_sociale` refuse une valeur de plus de 255 caractères, à la ligne 11652 de
  l'`INSERT`.
  `gh issue view 296 --json title,state,comments --jq '.title, .state, (.comments | length), (.comments[0].body | split("\n") | map(select(test("production.ERROR"))) | .[0][0:200])'`
  ```
  D9 — Rétablir la reconstruction nocturne des vendeurs potentiels
  OPEN
  1
  [2026-10-21 22:45:56] production.ERROR: SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'raison_sociale' at row 11652 (Connection: mysql, SQL:
  ```
- Dev : absente (Q1) ; mode du compteur 2 (dev, 15:23).
  `echo "SELECT NOW(), @@version, @@innodb_autoinc_lock_mode, @@innodb_page_size;" | $DB`
  ```
  2026-10-25 15:23:35	8.4.11	2	16384
  ```

## Q8 — Fiabilité

- La table est vide parce que l'`INSERT … SELECT` échoue chaque nuit en prod depuis le 2026-09-04
  (`1406 Data too long for column 'raison_sociale'`, Q7) et qu'une instruction en échec est annulée
  en entier ; elle reste parce qu'aucun `catch` ni `finally` ne la supprime (Q3). Cause amont : noms
  de plus de 255 caractères lus dans le JSON BODACC (fiche `vendeur_potentiels`, Fiabilité (1) ;
  #296 ; réparation R3). Aucun défaut propre à la table : c'est la trace de la reconstruction en
  échec.
- Le compteur de 16384 (2 puissance 14) concorde avec un échec entre la 8192e et la 16383e ligne :
  pour un `INSERT … SELECT`, dont le nombre de lignes n'est pas connu d'avance, InnoDB réserve les
  identifiants par lots doublés (1, 2, 4, …, 8192, soit 16383 valeurs), et l'annulation ne les rend
  pas ; l'erreur du 2026-10-21 cite la ligne 11652. Supposé : comportement documenté du serveur en
  mode de compteur 2, celui de la dev et le défaut de MySQL 8.4, sans option contraire dans
  `docker-compose.prod.yml` (mode de prod non lu : AN0) ; même ligne fautive le 2026-10-23 non
  vérifiée ; non rejoué (il faudrait écrire).
  `grep -n -i -E 'autoinc|image: mysql' docker-compose.prod.yml` (aucune option de compteur)
  ```
  116:    image: mysql:8.4
  ```

## Q9 — Conséquences

- Aucun lecteur : sa présence ne fausse aucune page (Q4). Ses conséquences sont celles de la
  reconstruction en échec : module Vendeur figé au 2026-09-03 à 22:45 UTC, caches jamais
  réchauffés (fiche `vendeur_potentiels`, Fiabilité (1) et (2) ; #296). Coût : 0.25 Mo de disque au
  repos ; chaque nuit, environ 11651 lignes écrites puis annulées en moins d'une minute (supposé :
  ligne 11652 de l'erreur du 2026-10-21 ; passage commencé à 22:45:00, fin inscrite à 22:45:55 le
  2026-10-23, M12b).
- `DEPLOY.md` dit vrai : rien à nettoyer à la main, la commande supprime la table en tête (Q4, Q5).

## Mesures de prod manquantes

Mesure regroupée du groupe (identifiants AN0 à AN99, SQL gardé dans le fichier de travail de la
fusion, hors dépôt, jusqu'à son versement sous `database/audit/`) ; pour cette table :

- **AN0** — mode du compteur `AUTO_INCREMENT` du serveur de prod : le 16384 s'explique-t-il par
  la réservation par lots doublés (mode 2) ?
- **AN2** — lignes et plus grand id de la table de travail si elle existe : est-elle vide entre
  deux passages, comme le dit le relevé du 2026-10-20 ?
- **AN1b** — date de création, compteur, taille et nombre d'index : recréée la nuit d'avant, 16
  index, 0.25 Mo ?
- **AN4a** — empreinte des colonnes de la table de travail et de la table en service : identiques
  en prod, comme le veut `CREATE … LIKE` ?

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-annonces.sql`, sortie
`database/audit/complement-divers-annonces-prod.txt`, lancée le 2026-10-25 de 19:44:58 à 19:45:33
UTC (20:44 Paris), en lecture seule. Règle 8 : seule `vendeur:rebuild-potentiels` écrit la table,
à 00:45 Paris (Q5) ; rien ne l'a écrite pendant la mesure.

- Mode du compteur (AN0) : MySQL 8.4.13, `innodb_autoinc_lock_mode` à 2 (entrelacé).
- Table de travail (AN1b, AN2) : présente, 0 ligne, recréée le 2026-10-24 à 22:45:00 UTC (la
  reconstruction de la nuit), compteur à 16384, 16 index, 0.25 Mo. La table en service
  `vendeur_potentiels` date du 2026-09-03 22:45:00 UTC (236766 lignes estimées, compteur à
  236759) : dernière reconstruction réussie la nuit du 2026-09-03 (#296, prouvé en prod).
- Schéma (AN4a) : 32 colonnes et même empreinte, 1128914227, pour les deux tables (Q1, corrigé).

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris), avec l'accord de l'utilisateur. Règle 8 : la reconstruction tourne à 00:45 Paris ; rien n'a
écrit la table pendant la mesure.

- Identifiant et date (SM13) : `vendeur_potentiels_new 1710 348 2026-10-25 23:45:00` : la table de
  travail a été recréée la nuit du 25 au 26 octobre, à 00:45 Paris (le 2026-10-25 à 23:45:00 UTC,
  heure d'hiver), quatrième observation après celles du 2026-10-20, du 2026-10-23 et du 2026-10-24 ;
  `vendeur_potentiels` garde l'identifiant 1459 et la date du 2026-09-03 22:45:00 UTC : la
  reconstruction a encore échoué cette nuit-là (supposé : aucun `RENAME`).

## Q10 — Suppression de la table de travail après un échec

Tel que la fiche le décrit, le chantier fait supprimer la table de travail par la commande quand la reconstruction échoue ; après une réussite, il n'y a rien à supprimer, le `RENAME` en ayant fait la table en service. Ce qu'il touche :

- Une seule commande écrit et lit la table, `RebuildVendeurPotentielsCommand` : `DROP` des tables de la veille (l. 74-75), `CREATE … LIKE` (l. 76), `INSERT … SELECT` (l. 79, exécuté l. 201), `COUNT(*)` (l. 203), `DROP` du `--dry-run` (l. 208) et de l'agrégation vide (l. 214), `RENAME` (l. 219), `DROP` de l'ancienne table (l. 220) — `git grep -n -e vendeur_potentiels_new -- app resources/js routes`. Elle n'a ni `try`, ni `catch`, ni `finally` — `grep -n -E "\btry\b|catch|finally" app/Console/Commands/RebuildVendeurPotentielsCommand.php` → vide. La façon la plus simple est un `try … finally` autour des lignes 76 à 219, dont le `finally` fait `DROP TABLE IF EXISTS vendeur_potentiels_new` ; après un `RENAME` réussi, ce `DROP` ne trouve rien.
- L'exception doit continuer de remonter : un `finally`, ou un `catch` qui relance. C'est elle qui donne le code de sortie non nul, d'où la ligne `failed` de `cron_runs` et le message de `onFailure` (`bootstrap/app.php`, l. 97). Et c'est le noyau de la console qui écrit sa cause dans `storage/logs/laravel.log`, seul endroit où elle est gardée (R17), là où a été lue celle de #296 — `sed -n 59,60p vendor/laravel/framework/src/Illuminate/Console/Scheduling/CommandBuilder.php` → `'('.$event->command.$redirect.$output.' 2>&1 ; '.$finished.' "$?") > '` ; `sed -n 713,717p vendor/laravel/framework/src/Illuminate/Console/Scheduling/Event.php` → `if ($this->exitCode !== 0) {` · `$container->call($callback);` ; `grep -n -E "catch \(Throwable|reportException\(" vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php` → `199: } catch (Throwable $e) {` · `200: $this->reportException($e);`. Un `catch` qui rendrait `self::FAILURE` sans journaliser effacerait la cause ; un `catch` qui rendrait `self::SUCCESS` effacerait aussi l'échec du récapitulatif du soir.
- Le test `tests/Feature/RebuildVendeurPotentielsTest.php` lance la commande sur la base de test MySQL et n'en vérifie que la réussite — `grep -n -E "assertSuccessful|DatabaseTruncation" tests/Feature/RebuildVendeurPotentielsTest.php` → `50: $this->artisan('vendeur:rebuild-potentiels')->assertSuccessful();`. Le cas d'échec est à y ajouter : un nom de plus de 255 caractères dans `bodacc_scan` reproduit #296 en mode strict ; vérifier ensuite l'absence de la table de travail et la table en service intacte. `tests/Unit/Services/Scoring/CriteresVocabulaireTest.php` lit le source de la commande pour son `CASE` des signaux, non touché — `git grep -n "RebuildVendeurPotentielsCommand.php" -- tests` → `tests/Unit/Services/Scoring/CriteresVocabulaireTest.php:26: 'app/Console/Commands/RebuildVendeurPotentielsCommand.php',`.
- `DEPLOY.md` dit qu'« il n'y a rien à nettoyer à la main — la commande droppe `_new` et `_old` en tête de `handle()` » : la phrase est à compléter, la procédure ne change pas — `sed -n 231,234p DEPLOY.md`.
- Rien d'autre ne lit la table : ni page, ni cache, ni la page Admin — `git grep -n -i -E "vendeur_potentiels|rebuild-potentiels" -- app/Services/AdminStatusService.php` → vide. Aucune migration ne la crée — `git grep -n -e vendeur_potentiels_new -- database bootstrap config ':!database/audit'` → vide. L'invariant de `CLAUDE.md` sur `vendeur_potentiels` (`CREATE … LIKE`, `INSERT … SELECT`, `RENAME`) reste vrai.
- Trois requêtes d'audit versionnées la mesurent, plus la mesure générale, construite depuis `information_schema` — `git grep -c vendeur_potentiels_new -- 'database/audit/*.sql'` → `complement-bodacc-scan.sql:1` · `complement-divers-annonces.sql:8` · `complement-scores-fusion.sql:1` ; `grep -n -m3 -i "information_schema" database/audit/mesures-base.sql` → `7:` · `24:` · `73:`. Après le changement, elles la trouveront absente après un échec ; sa date de création, qui datait la dernière tentative (M7d, AN1b), disparaît, et `cron_runs` et `laravel.log` restent les traces de l'échec. AN2 prévoit déjà l'absence — `sed -n 54,56p database/audit/complement-divers-annonces.sql` → `… 'SELECT ''AN2'' AS mesure, ''table absente'' AS lignes, NULL AS plus_grand_id');`.
- Un arrêt brutal ne passe pas par le `finally` : le `down` de `deploy.sh` (étape 2, l. 73, lu avec l'outil Read) tue une reconstruction en cours, et la table de travail reste jusqu'au `DROP` de tête du passage suivant (l. 74), comme aujourd'hui (preuves Q3).

Préalables et façon de mener le chantier :

- Aucun préalable technique, contrairement à la fiche : le nettoyage ne dépend pas du correctif de #296, qui porte sur le `SELECT` ou la colonne `raison_sociale`. Il se livre au mieux avec lui, dans le même fichier. Livré avant, il supprime chaque nuit la table restée vide ; livré après, il ne sert qu'aux échecs futurs.
- Aucune sauvegarde de la prod (#125 abandonnée) : sans objet, la table est vide — `grep -n '^AN2' database/audit/complement-divers-annonces-prod.txt` → `8:AN2 0 NULL`.
- Ni migration, ni coupure. Le déploiement se fait hors du passage de 00:45 Paris (23:45 UTC depuis le 2026-10-26) et de son verrou de 60 min, pour ne pas tuer une reconstruction en cours — `sed -n 93,95p bootstrap/app.php` → `->dailyAt('00:45')` · `->timezone('Europe/Paris')` · `->withoutOverlapping(60)`.
- Un `DROP` à la main de la table en prod est sans perte (aucune ligne, aucun lecteur), mais inutile tant que #296 reste ouverte : la reconstruction de la nuit la recrée (l. 76). Il prend un verrou de métadonnées exclusif sur la seule table de travail ; lancé pendant la reconstruction, il la ferait échouer sur une table absente. C'est une écriture en prod, hors des requêtes d'audit permises (règle 7 de `METHODE.md`), à soumettre à l'utilisateur.
- Avis du relecteur : trois lignes de la commande, sans schéma ni migration. C'est plutôt un point de #296 qu'un chantier B1, et le verdict juste est « garder », avec le nettoyage à l'échec.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **(forme) Dates UTC sans le dire (Fiabilité (1)).**
   - Fiche : « Reste en prod, vide, chaque jour depuis le 2026-09-04 » ; « `vendeur_potentiels` est figée au 2026-09-03 ».
   - Juste : ce sont des dates UTC. En heure de Paris, le dernier succès est le 2026-09-04 à 00:46, le premier échec le 2026-09-05 à 00:45 (nuit du 4 au 5 septembre). La Couverture de la même fiche donne bien l'UTC (« 2026-09-03 22:45:00 UTC ») ; les fiches `bodacc_scan` (l. 40) et `vendeur_potentiels` (l. 248) donnent les deux (relecture D1c, E1).
   - Preuve : TR2 de l'erreur 5 de `cron_runs` ; `TZ=Europe/Paris date -d "2026-09-03 22:46:02 UTC" "+dernier succès %F %H:%M:%S %Z"` → `dernier succès 2026-09-04 00:46:02 CEST` ; `TZ=Europe/Paris date -d "2026-09-04 22:45:35 UTC" "+premier échec %F %H:%M:%S %Z"` → `premier échec 2026-09-05 00:45:35 CEST` ; `grep -n -o -E "dernier succès le 2026-09-04 à 00:45 Paris|figée en prod depuis le 2026-09-03 à 22:45 UTC \(2026-09-04 à 00:45 Paris\)|vendeur_potentiels\` est figée au 2026-09-03|vide, chaque jour depuis le 2026-09-04" audit-base.md` → `40:…` · `248:…` · `490:vide, chaque jour depuis le 2026-09-04` · `490:vendeur_potentiels` est figée au 2026-09-03`.
   - Correction : « vide en prod depuis la nuit du 4 au 5 septembre ; `vendeur_potentiels` figée depuis le 2026-09-03 à 22:45 UTC (2026-09-04 à 00:45 Paris) ».

2. **Supposé présenté comme sûr (Fiabilité (1)).**
   - Fiche : « Reste en prod, vide, chaque jour depuis le 2026-09-04 : l'`INSERT … SELECT` échoue chaque nuit (`1406 Data too long for column 'raison_sociale'`) ».
   - Juste : les 51 échecs sont prouvés (TR2). La présence de la table n'est observée que trois fois : relevé du 2026-10-20 ; M7d, recréée le 2026-10-23 à 22:45:00 UTC ; AN1b et AN2, recréée le 2026-10-24 à 22:45:00 UTC, 0 ligne. Le reste est déduit du code. Le message 1406 n'est lu que pour une nuit, le 2026-10-21 à 22:45:56 UTC (#296, un seul commentaire). Les preuves l'écrivent « supposé » (Q6, l. 176) et « même ligne fautive le 2026-10-23 non vérifiée » (Q8, l. 249).
   - Preuve : `gh issue view 296 --json state,comments --jq '…'` (commande de l'erreur 2 de `cron_runs`) → `OPEN` · `1` · `2026-10-21 22:45:56` ; `grep -n -E '^M7d\svendeur_potentiels_new|^AN2|^AN1b\svendeur_potentiels_new' database/audit/complement-scores-fusion-prod.txt database/audit/complement-divers-annonces-prod.txt` → `complement-scores-fusion-prod.txt:55:M7d vendeur_potentiels_new 16384 2026-10-23 22:45:00 NULL` · `complement-divers-annonces-prod.txt:8:AN2 0 NULL` · `…:14:AN1b vendeur_potentiels_new 2026-10-24 22:45:00 16384 0 0.25 16` ; `grep -n -E "supposé : chaque passage|même ligne fautive le 2026-10-23" database/audit/preuves/vendeur_potentiels_new.md` → `176:` · `249:`.
   - Correction : « vide en prod chaque jour depuis (déduit du code et des 51 échecs ; vue le 2026-10-20, le 2026-10-24 et le 2026-10-25) ; message lu pour la nuit du 2026-10-21, même cause supposée les autres nuits ».

3. **Écrivain oublié : les lancements à la main (Écrite par).**
   - Fiche : « `vendeur:rebuild-potentiels`, chaque nuit à 00:45 Paris ».
   - Juste : `DEPLOY.md` fait aussi lancer la reconstruction à la main, au déploiement, et « hors déploiement, dès qu'un gros lot d'annonces vient d'entrer », comme le disent les preuves (Q3) ; chaque lancement recrée la table.
   - Preuve : `grep -n -E "artisan vendeur:rebuild-potentiels|À lancer aussi hors déploiement" DEPLOY.md` → `228:docker exec laravel-inertia-app-prod php artisan vendeur:rebuild-potentiels` · `236:⚠️ **À lancer aussi hors déploiement, dès qu'un gros lot d'annonces vient d'entrer** …` · `248:docker exec laravel-inertia-app-prod php artisan vendeur:rebuild-potentiels`.

4. **Chantier : rien à supprimer après une réussite.**
   - Fiche : « suppression — par la commande elle-même, en fin de reconstruction réussie ou échouée ».
   - Juste : après une réussite, la table de travail n'existe plus sous ce nom, le `RENAME` en ayant fait la table en service (preuves Q5, et écart A/B 3 : « une réussite renomme la table de travail (pas de `DROP`) »). Seul un échec laisse quelque chose à supprimer.
   - Preuve : `sed -n 219,220p app/Console/Commands/RebuildVendeurPotentielsCommand.php` → `DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels');` · `DB::statement('DROP TABLE IF EXISTS vendeur_potentiels_old');`.
   - Correction : « suppression par la commande après un échec ».

5. **Verdict « supprimer » contraire au mécanisme.**
   - Fiche : « Verdict : supprimer — table de travail qui ne doit pas survivre à la reconstruction ; elle n'existe que parce que celle-ci échoue (#296) ».
   - Juste : la table ne peut pas être supprimée : la reconstruction la crée à chaque passage (l. 76) et en fait la table en service (l. 219). Ce que vise la fiche, c'est de ne pas la laisser après un échec. Lu au pied de la lettre en B1, comme le « supprimer » de `csv_imports`, le verdict mènerait à un `DROP TABLE` par migration, inutile et défait la nuit suivante. Les tables de transit de la même famille sont, elles, « garder ».
   - Preuve : `git grep -n -e "CREATE TABLE vendeur_potentiels_new" -e "vendeur_potentiels_new TO vendeur_potentiels" -- app` → `RebuildVendeurPotentielsCommand.php:76: DB::statement('CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels');` · `:219: DB::statement('RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels');` ; `sed -n '299p;311p;491p' audit-base.md | cut -c1-70` → `- Verdict : garder — table de transit indispensable à l'import SIRE` · `- Verdict : garder — table de transit indispensable à la passe 2 de` · `- Verdict : supprimer — table de travail qui ne doit pas survivre à`.
   - Correction : « garder — table de travail de la reconstruction, créée et renommée par elle à chaque passage ; à supprimer par la commande après un échec ».

6. **(forme) « 0 ligne » attribué à une estimation (Couverture).**
   - Fiche : « 0 ligne en prod, recréée le 2026-10-24 à 22:45:00 UTC, compteur à 16384 … (mesure de prod du 2026-10-25, AN1b) ».
   - Juste : AN1b donne l'estimation d'`information_schema` ; le compte exact est AN2 (`COUNT(*)`), qui donne aussi 0.
   - Preuve : `grep -n -E "^SELECT 'AN1b'|'SELECT ''AN2'' AS mesure, COUNT" database/audit/complement-divers-annonces.sql` → `55: 'SELECT ''AN2'' AS mesure, COUNT(*) AS lignes, MAX(id) AS plus_grand_id FROM vendeur_potentiels_new',` · `62:SELECT 'AN1b' AS mesure, t.table_name, t.create_time, t.auto_increment, t.table_rows AS lignes_estimees,` ; `grep -n '^AN2' database/audit/complement-divers-annonces-prod.txt` → `8:AN2 0 NULL`.
   - Correction : « (…, AN1b, AN2) ».

7. **Chantier : « Touche » incomplet, et préalable qui n'en est pas un.**
   - Fiche : « Touche : `RebuildVendeurPotentielsCommand` seule ; aucune lecture ailleurs. Préalables : la réparation de la reconstruction (#296) ; … ».
   - Juste (détail en Q10) : le chantier touche aussi le test de la reconstruction, qui ne vérifie que la réussite, la phrase de `DEPLOY.md` sur le nettoyage, et trois requêtes d'audit versionnées qui mesurent la table. Le nettoyage ne dépend pas du correctif de #296 : il se livre avec lui, dans le même fichier, sans en être un préalable.
   - Preuve : `grep -n -E "assertSuccessful|DatabaseTruncation" tests/Feature/RebuildVendeurPotentielsTest.php` → `7: use Illuminate\Foundation\Testing\DatabaseTruncation;` · `21: use DatabaseTruncation;` · `50: $this->artisan('vendeur:rebuild-potentiels')->assertSuccessful();` ; `sed -n 232,233p DEPLOY.md` → « … **il n'y a rien à nettoyer à la main** — la commande droppe `_new` et `_old` en tête de `handle()` … » ; `git grep -c vendeur_potentiels_new -- 'database/audit/*.sql'` → `complement-bodacc-scan.sql:1` · `complement-divers-annonces.sql:8` · `complement-scores-fusion.sql:1`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### vendeur_potentiels_new$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : dates UTC et heure de Paris).
2. Corrigée dans la fiche (Fiabilité (1) : trois observations seulement, cause lue pour une nuit, supposée les autres).
3. Corrigée dans la fiche (Écrite par : lancements à la main).
4. Corrigée dans la fiche (Chantier B1 : rien à supprimer après une réussite).
5. Corrigée dans la fiche (Verdict : garder, nettoyage après échec avec #296).
6. Corrigée dans la fiche (Couverture : 0 ligne par AN2).
7. Corrigée dans la fiche (Chantier B1 : test, `DEPLOY.md`, requêtes d'audit ; le nettoyage n'attend pas le correctif).

## Écarts A/B tranchés par la fusion (2026-10-25)

- Écart A/B tranché : A, le `NULL` de `plus_grand_id` (M7d) n'est pas un compte, la requête n'a
  pas de branche pour cette table / B : « plus grand id nul (vide) » → A (Q1),
  `sed -n '/^SELECT .M7d/,/;$/p' database/audit/complement-scores-fusion.sql | grep -E "WHEN '|IN \("`,
  aucun `WHEN 'vendeur_potentiels_new'`.
- Écart A/B tranché : A, 0.25 Mo = une page par index, supposé / B : montré par les tables vides de
  dev → déduit, d'après 9 tables vides de dev à une page par index et les 16 index de prod (Q1),
  requête des pages (preuves `csv_imports.md`, Q1), `csv_imports … 3 3.0000 · rcs_changes_2025 … 5 5.0000`.
- Écart A/B tranché : A, une réussite renomme la table de travail (pas de `DROP`) / B (comme les
  preuves `vendeur_potentiels.md`, Q1) : « supprimée par chaque réussite » → A (Q5),
  `sed -n '200,220p' app/Console/Commands/RebuildVendeurPotentielsCommand.php | grep -E "DROP|RENAME|count === 0|dry-run"`,
  `RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels`
  (contradiction avec une preuve d'une autre famille, signalée dans le fichier de travail).
- Écart A/B tranché : A, rien / B : l'arrêt de `deploy.sh` (étape 2) tue une reconstruction en
  cours → retenu (Q3), `deploy.sh` lu avec Read, l. 73 et 151-152.
- Écart A/B tranché : A, P4a (10 succès, 46 échecs) / B, rien → retenu, reprouvé (Q6), `awk … $C`,
  `2026-08-25 2026-10-19 10 46 …`.
- Écart A/B tranché : A, rien / B : P4b, aucune insertion en cours → retenu (Q7), `sed -n '196,197p' $C`,
  `P4b 0 NULL`.
- Écart A/B tranché : A, minute de 22:45 UTC absente du journal du planificateur de dev, 76 minutes
  sur 1440 / B, rien → retenu, reprouvé (Q6), `docker compose logs scheduler …`, pas de `22:45`, `1364`.
- Écart A/B tranché : A, 22:45 UTC / B : 23:45 UTC depuis le passage à l'heure d'hiver → les deux,
  selon la date (Q5), `date -u -d 'TZ="Europe/Paris" 2026-10-26 00:45' '+%F %H:%M UTC'`, `2026-10-25 23:45 UTC`.
- Écart A/B tranché : A, empreinte sans réglage de 3525858765 / B, rien → retenu, reprouvé (Q1),
  même requête sans `SET`, `@@session.group_concat_max_len 1024 · vendeur_potentiels 32 3525858765`.
