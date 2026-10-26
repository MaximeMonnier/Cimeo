# migrations

Preuves du relevé unique (méthode allégée choisie le 2026-10-25, #291), revérifiées par la fusion,
2026-10-25. Relevé : un seul agent, mesures de dev de 10:40 à 11:15 UTC, gardé hors dépôt ; fusion :
chaque commande du relevé qui porte un chiffre, un numéro de ligne ou une cause rejouée de 15:19 à
16:10 UTC, heure donnée avec chaque extrait de base ; ce qui a été vérifié ou précisé est listé dans
la dernière section. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' 2>/dev/null`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "$S …" | $DB`, avec `$S` = `SET SESSION max_execution_time = 300000; SET SESSION TRANSACTION READ ONLY; SET time_zone = '+00:00';`,
puis `$I` = `SET SESSION information_schema_stats_expiry = 0;` quand elle lit `information_schema`.
Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le mardi 2026-10-20 à
08:16:43 UTC ; photo commune de toutes les tables prise entre 08:08:11 et 08:16:43 UTC,
`sessions.md` Q7). `$FW` = `vendor/laravel/framework/src/Illuminate` (Laravel 12.70.1 en dev).
Heures en UTC, sauf « Paris ». Chiffre de dev marqué « dev » ; table de dev recréée par la
restauration du 2026-08-17 (`bodacc_scan_jobs.md`, Q7), supposée copie de la prod. Commandes lancées
depuis la racine du dépôt.

## Q1 — Schéma

- 3 colonnes (dev, 15:20) : `id int unsigned` auto-incrémenté, `migration varchar(255)`,
  `batch int`. Table créée par le moteur des migrations (`createRepository()`), pas par un fichier ;
  nom fixé dans `config/database.php`. Recréée en dev le 2026-08-17 à 15:08:00 ; compteur de dev 79.
  Prod : mêmes noms ($R l. 24) ; types non mesurés (`complement-divers-laravel` L1c).
  Requêtes de `sessions.md` Q1 (15:20) ; `sed -n '151,154p' config/database.php` ;
  `grep -n -E 'function (log|delete|getNextBatchNumber|createRepository)\(|->insert\(|->delete\(\)' $FW/Database/Migrations/DatabaseMigrationRepository.php` ;
  `grep -n '^migrations' $R`
  ```
  migrations	id int unsigned NN auto_increment | migration varchar(255) NN | batch int NN
  migrations	PRIMARY	unique	id
  migrations	InnoDB	utf8mb4_unicode_ci	79	2026-08-17 15:08:00	NULL
      'migrations' => [
          'table' => 'migrations',
          'update_date_on_publish' => true,
  119:    public function log($file, $batch)
  123:        $this->table()->insert($record);
  132:    public function delete($migration)
  134:        $this->table()->where('migration', $migration->migration)->delete();
  142:    public function getNextBatchNumber()
  162:    public function createRepository()
  24:migrations	{"lignes":77,"taille_mo":0.02,"colonnes":{"id":77,"migration":77,"batch":77},"dates":{}}
  ```

## Q2 — Modèle

- Aucun modèle ; `DatabaseMigrationRepository` (Q1) écrit `migration` et `batch`. Aucun écart.

## Q3 — Écrivains

- W1 — `php artisan migrate --force`, `deploy.sh` étape 5 (l. 132), dans `app`, avant le démarrage
  de nginx, du scheduler et du worker (l. 168 ; lu avec l'outil Read). Un lot par passage.
- W2 — À la main : `migrate:rollback`, `reset`, `refresh`, `fresh`. Les tests (`RefreshDatabase`)
  le font sur la base de test ; le 2026-08-17, la suite a tourné sur la base de dev et son
  `migrate:fresh` y a vidé 37 tables (`tests/CLAUDE.md` §1), d'où la restauration.
  `grep -n -E 'RefreshDatabase|migrate:fresh|37 tables' tests/CLAUDE.md`
  ```
  7:Le 2026-08-17, la suite a tourné sur la base de développement : le `migrate:fresh` de
  8:`RefreshDatabase` y a vidé 37 tables, soit ~6 M de lignes. Rien ne l'a signalé, et le MySQL local
  ```

## Q4 — Lecteurs

- Le moteur des migrations (`migrate`, `migrate:status`). Aucun code de l'application. Dix migrations
  portent une garde (`Schema::hasTable` ou `information_schema`), sur tout leur travail ou sur une
  partie (pour `canonicalize_naf_code_format`, seulement sa table de sauvegarde) ; elles s'inscrivent
  même quand la garde leur a fait sauter ce travail : une ligne ne prouve pas que le changement a eu
  lieu.
  `git grep -n -E "DB::table\('jobs'\)|FROM jobs|'jobs'|DB::table\('migrations'\)|FROM migrations|'migrations'|migrate:status" -- app routes resources/js bootstrap tests` (vide) ;
  `git grep -l -E "Schema::hasTable|information_schema" -- database/migrations` ; `sed -n 43p database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php`
  ```
  2026_05_29_000001 · 2026_06_01_000001 · 2026_06_01_000002 · 2026_06_01_000003 · 2026_06_01_000004 · 2026_08_13_000001 · 2026_08_14_000001 · 2026_08_14_000003 · 2026_08_14_000004 · 2026_08_17_000001   (10 fichiers)
          if (! Schema::hasTable(self::BACKUP)) {
  ```

## Q5 — Fraîcheur

- Écrite à chaque déploiement qui porte une migration nouvelle ; aucune tâche planifiée, aucun cache.

## Q6 — Historique

- Aucun fichier de migration n'a jamais été supprimé ni renommé, sur aucune branche, et aucune
  migration n'existe sur une autre branche que celle-ci : les 77 noms PHP jamais ajoutés sous
  `database/migrations`, toutes branches confondues, sont les 77 fichiers d'aujourd'hui (seul autre
  nom ajouté : `CLAUDE.md`, supprimé). `main` portait 76 fichiers le 2026-10-06 (`70345ff`) et 77
  depuis le 2026-10-09 (`8aec609`), autant qu'aujourd'hui sur `origin/main` et sur cette branche.
  `git log --all --diff-filter=DR --name-status --format='%h %ad' --date=short -- database/migrations` ;
  `git log --all --diff-filter=A --name-only --format='' -- database/migrations | sort -u | grep -v -E '\.php$'` ;
  `git log --all --diff-filter=A --name-only --format='' -- database/migrations | sort -u | grep -c -E '\.php$'` ;
  `git ls-files database/migrations | grep -c -E '\.php$'` ;
  `git show 70345ff:database/migrations/ | grep -c -E '\.php$'` ; `git show 8aec609:database/migrations/ | grep -c -E '\.php$'` ;
  `git show origin/main:database/migrations/ | grep -c -E '\.php$'` ; `git log -1 --format='%h %ad %s' --date=iso 70345ff` ; `git log -1 --format='%h %ad %s' --date=iso 8aec609`
  ```
  b1314a5 2026-09-22   D	database/migrations/CLAUDE.md   (seule suppression)
  database/migrations/CLAUDE.md
  77
  77
  76 · 77 · 77
  70345ff 2026-10-06 21:21:09 +0200 Merge pull request #213 from MaximeMonnier/preprod
  8aec609 2026-10-09 10:52:06 +0200 Merge pull request #237 from MaximeMonnier/preprod
  ```
- Dev : les lots 30 à 33 (ids 73 à 78) suivent la restauration. Les fichiers des lots 31 à 33 ont été
  ajoutés après elle (le 2026-08-17 à 20:56:21, le 2026-08-20 et le 2026-10-08) : ils ont tourné en
  dev après elle. Les deux du lot 30 ont été ajoutés le 2026-08-17 à 13:24:54, avant la restauration
  de 15:00 : supposé qu'ils ont tourné en dev après elle (la copie de la prod ne pouvait pas les
  porter avant leur déploiement).
  `git log --diff-filter=A --format='%h %ad %s' --date=iso -- database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php database/migrations/2026_08_17_000003_add_is_patrimonial_to_vendeur_potentiels.php database/migrations/2026_08_20_000001_widen_companies_source_enum.php database/migrations/2026_10_08_000001_drop_backup_tables.php` ;
  `grep -n -i -E 'restaur|15:0[0-9]|copie de la prod' database/audit/preuves/bodacc_scan_jobs.md | head -20` (l. 492-493)
  ```
  4849d77 2026-10-08 12:30:10 +0200 refactor(db): supprimer les tables de sauvegarde vendeur_scores_avant_force et naf_format_migration_backup
  0ee6067 2026-08-20 11:03:51 +0200 fix(companies): l'enum source refusait les valeurs de bodacc:sync-vendeurs
  864de8c 2026-08-17 22:56:21 +0200 feat(vendeur): les SCI sortent du scope — 4 vendeurs « tres probables » sur 5 etaient des coquilles
  0c48bcd 2026-08-17 15:24:54 +0200 refactor(naf): format canonique pointe + slug stable — le libelle ne circule plus
  492:- La base de dev a été restaurée le 2026-08-17 : 34 de ses 37 tables ont été recréées entre
  493:  15:00:03 et 15:12:09, dans l'ordre alphabétique (`bodacc_scan_jobs` à 15:07:22) ; les 3 autres
  ```

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 77 lignes ($R l. 24), autant que les fichiers de `main` depuis le 2026-10-09
  (Q6) : égalité des nombres, noms non comparés (`complement-divers-laravel` L4).
- Dev (15:28) : 77 lignes, 77 noms distincts, et `migrate:status` donne les 77 fichiers passés, aucun
  en attente : les noms de la table sont exactement ceux des fichiers. 33 lots ; identifiants 1 à 78,
  sans le 76 ; compteur 79 ; empreinte des noms `d73d8573c80ef65dee39f441ce9861e8`.
  `docker compose exec -T app php artisan migrate:status --pending` ; `docker compose exec -T app php artisan migrate:status | grep -c -E 'Ran'` ;
  `echo "$S SET SESSION group_concat_max_len = 1048576; SELECT COUNT(*) AS lignes, COUNT(DISTINCT migration) AS noms_distincts, MIN(id), MAX(id) AS id_max, MAX(batch) AS lot_max, COUNT(DISTINCT batch) AS lots, MD5(GROUP_CONCAT(migration ORDER BY migration SEPARATOR ',')) AS empreinte_noms FROM migrations; SELECT batch, COUNT(*), MIN(id), MAX(id) FROM migrations WHERE batch >= 29 GROUP BY batch ORDER BY batch; SELECT t.id AS id_absent FROM (SELECT id + 1 AS id FROM migrations) AS t LEFT JOIN migrations m ON m.id = t.id WHERE m.id IS NULL AND t.id <= (SELECT MAX(id) FROM migrations) ORDER BY t.id;" | $DB` (15:28)
  ```
     INFO  No pending migrations.
  77
  77	77	1	78	33	33	d73d8573c80ef65dee39f441ce9861e8
  29	6	67	72
  30	2	73	74
  31	1	75	75
  32	1	77	77
  33	1	78	78
  id_absent	76
  ```
- Manque : `complement-divers-laravel` L4, L4b, L4d (empreinte, liste avec identifiants et lots,
  trous).

## Q8 — Fiabilité

- (1) Aucun écart connu. Le trou à l'identifiant 76 en dev a une cause inconnue : aucun fichier
  supprimé ni renommé (Q6) ; supposé, un `migrate:rollback` en dev du lot 32, rejoué ensuite (la
  ligne supprimée ne rend pas son identifiant, et le lot 32 repris garde son numéro). Rattachement :
  aucun (artefact de dev supposé).

## Q9 — Conséquences

- Aucune.

## Mesures de prod manquantes

- `complement-divers-laravel` L4 — lignes, noms distincts, plus grand id, lots, empreinte des noms :
  égale à `d73d8573c80ef65dee39f441ce9861e8` si les 77 noms de prod sont ceux des fichiers (même
  interclassement supposé) (Q7).
- `complement-divers-laravel` L4b, L4d — liste des lignes (id, lot, nom) et trous d'identifiants :
  tranche les lots et l'ordre de passage en prod, à comparer à la dev (Q6, Q8).
- `complement-divers-laravel` L1c — empreintes des colonnes et des index (Q1).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris), avec l'accord de l'utilisateur. Règle 8 : seul `deploy.sh` écrit la table (`migrate`) ;
aucun déploiement pendant la mesure.

- Schéma (L1c) : 3 colonnes, empreintes égales à la dev ; table créée le 2026-03-12 22:40:38 UTC,
  compteur à 78.
- Contenu (L4, L4b) : 77 lignes, 77 noms distincts, ids 1 à 77 sans trou, 32 lots ; empreinte des
  noms `d73d8573c80ef65dee39f441ce9861e8`, égale à la dev : les 77 migrations de prod sont celles
  des 77 fichiers du dépôt (Q7, prouvé). Dernière : `2026_10_08_000001_drop_backup_tables`, lot 32 ;
  l'id 76 existe en prod (`2026_08_20_000001_widen_companies_source_enum`, lot 31).
- Écart avec la dev : la dev a 77 lignes, plus grand id 78 et 33 lots (L4 sur dev) : le trou de
  l'id 76 et le lot de plus sont propres à la dev (Q8, corrigé : artefact de dev prouvé).

## Q10 — Aucun chantier

Aucun chantier ne s'impose. La table est le registre du moteur des migrations : 77 lignes, 0.02 Mo en prod (`grep -n '^migrations' database/audit/mesures-prod-2026-10-20.txt`), lue par lui seul (commande ci-dessus), et ses 77 noms sont ceux des 77 fichiers (empreinte égale en prod et en dev). Elle est l'outil de tous les chantiers B1, pas leur objet. Trois règles valent pour chacun d'eux. (1) Une migration B1 est un fichier nouveau, jamais la retouche d'un fichier déjà passé : les 77 sont inscrites en prod (L4b). (2) `deploy.sh` la joue à l'étape 5 (l. 132), site fermé ; une migration en échec arrête le script (`set -e`, l. 3) avant la réouverture (l. 168), et le site reste fermé jusqu'à la reprise (`sed -n 187,189p DEPLOY.md`) : d'où un passage préalable sur la dev et par `composer test`, qui rejoue toutes les migrations (`RefreshDatabase`). (3) Dix migrations portent une garde et s'inscrivent même quand elles sautent leur travail (`git grep -l -E "Schema::hasTable|information_schema" -- database/migrations` → 10 fichiers) : une ligne du registre ne prouve pas un changement de schéma, à contrôler en prod après coup, comme l'ont fait SM3, AN4 et L1c.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **La commande de preuve de « Écrite par » ne montre pas l'écrivain.**
   - Fiche : « Écrite par : `php artisan migrate --force` (`deploy.sh` étape 5), et les commandes `migrate:*` à la main — `git grep -n -e "migrate --force" -- DEPLOY.md .github` ».
   - Sortie : `DEPLOY.md:189:` « `php artisan migrate --force`). Vérifier d'abord les index : », une consigne de reprise après une migration en échec ; rien dans `.github` (`git grep -n -i -e migrate -- .github` → vide) ; rien de l'étape 5.
   - Juste : le fait est vrai. `deploy.sh` l. 130-133 (« 5. Migrations », puis `docker exec laravel-inertia-app-prod php artisan migrate --force`), lu avec l'outil Read comme le disent les preuves (Q3, W1). Correction : citer cette référence, ou `sed -n 185p DEPLOY.md` → « Build → up → **migrate** → `config:cache` → ouverture de nginx et du scheduler. »


### Doutes

1. **Lots 1 à 17 de prod importés, pas joués en prod (supposé).** La table de prod est datée du 2026-03-12 22:40:38 UTC (L1b), mais elle porte les 36 lignes des lots 1 à 17 (ids 1 à 36, fichiers datés jusqu'au 2026-03-07). Un `migrate` sur une base vide les aurait inscrites en un seul lot. `grep -n -E "^L4b	(36|37)	" database/audit/complement-divers-laravel-prod.txt` → `L4b 36 17 2026_03_07_100001_add_composite_indexes_to_bodacc_scan` · `L4b 37 18 2026_03_10_130821_add_source_to_companies_table`. Les 9 tables mesurées par L1b sont datées de 22:38:59 à 22:40:39 UTC (`sed -n 3,11p database/audit/complement-divers-laravel-prod.txt`), `csv_imports` de 22:40:35 UTC (AN1b), une heure après le commit qui prépare le déploiement en production (`git log -1 --format='%h %ad %s' --date=iso cc71b16` → `cc71b16 2026-03-12 22:40:49 +0100 maj des fichiers docker pour déploiement en production`), et la prod garde des lignes plus anciennes (`grep '^companies' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"created_at":\["[^"]+"'` → `"created_at":["2025-11-30 20:44:41"`). Supposé : ce soir-là, la base de prod a été chargée depuis une copie de la base locale, registre compris. Sans effet sur les verdicts ; à garder en tête quand une fiche date du 2026-03-12 « la création » d'une table de prod.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### migrations$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Écrite par : commande qui montre `migrate --force`).

## Vérifications de la fusion (2026-10-25)

1. Q1 — colonnes, date de recréation (2026-08-17 15:08:00), compteur 79, `config/database.php`
   l. 151-154, lignes de `DatabaseMigrationRepository` (119, 123, 132, 134, 142, 162), `$R` l. 24 :
   identiques à 15:20.
2. Q3 — `deploy.sh` l. 132 et 168 (outil Read), `tests/CLAUDE.md` l. 7-8 : identiques.
3. Q4 — dix migrations gardées, garde de la migration NAF (l. 43), aucun lecteur dans le code :
   identiques.
4. Q6 — **précisé** : sans fichier temporaire (le relevé en avait écrit deux), la fusion a comparé
   les noms par `git log --all` (77 noms PHP ajoutés, aucune suppression ni aucun renommage sur
   aucune branche) et `git ls-files` (77) ; comptes à `70345ff` (76), `8aec609` (77) et
   `origin/main` (77) : identiques.
5. Q6 — **précisé** : seuls les fichiers des lots 31 à 33 sont postérieurs à la restauration ;
   l'ordre « après la restauration » du lot 30 est supposé.
6. Q7 — **précisé** : la comparaison du relevé (`comm -3` sur deux listes) est remplacée par
   `migrate:status` (77 passées, aucune en attente) et 77 noms distincts en table ; lots, trou à 76,
   compteur et empreinte : identiques.
