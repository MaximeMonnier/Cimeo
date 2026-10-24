# data_coverage_stats

Preuves fusionnées des relevés A et B (#289, étape 3 de `database/audit/METHODE.md`), 2026-10-22.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, MySQL 8.4.11 ; `SELECT`, `SHOW` et `EXPLAIN` seulement, chaque lot précédé de
`SET SESSION TRANSACTION READ ONLY;`), relancée à la fusion le 2026-10-22 entre 15:44 et 17:45 UTC.
Prod = `database/audit/mesures-prod-2026-10-20.txt` (versionné le 2026-10-20 à 10:16 Paris).
Heures de la base en UTC (`config/app.php:68`). La base de dev est une copie de la prod restaurée
le 2026-08-17 (`bodacc_scan_jobs.md`, Q7).
Table vide en dev comme en prod : les faits portent sur le schéma, le code et l'historique.

## Q1 — Schéma

- Colonnes (dev) : onze compteurs `int NOT NULL DEFAULT 0` (`total_companies`, cinq comptes par
  source, cinq comptes « avec … »), six taux `decimal(5,2) NOT NULL DEFAULT 0.00`, `calculated_at`
  et `created_at` posés par MySQL ; pas d'`updated_at`. Un seul index secondaire, `calculated_at`.
  Aucun ENUM. A et B concordent. Schéma de prod non lu (supposé identique : la table de dev vient de
  la restauration du 2026-08-17).
  `echo "SHOW CREATE TABLE data_coverage_stats\G" | $DB`
  ```
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `total_companies` int NOT NULL DEFAULT '0',
  `pappers_count` int NOT NULL DEFAULT '0',
  `infogreffe_count` int NOT NULL DEFAULT '0',
  `legifrance_count` int NOT NULL DEFAULT '0',
  `boamp_count` int NOT NULL DEFAULT '0',
  `annuaire_count` int NOT NULL DEFAULT '0',
  `with_financials` int NOT NULL DEFAULT '0',
  `with_officers` int NOT NULL DEFAULT '0',
  `with_difficulties` int NOT NULL DEFAULT '0',
  `with_timeline` int NOT NULL DEFAULT '0',
  `with_valuation` int NOT NULL DEFAULT '0',
  `financial_coverage` decimal(5,2) NOT NULL DEFAULT '0.00',
  `officer_coverage` … `difficulty_coverage` … `timeline_coverage` … `valuation_coverage` … `overall_coverage` decimal(5,2) NOT NULL DEFAULT '0.00',
  `calculated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `data_coverage_stats_calculated_at_index` (`calculated_at`)
  ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ```
- Aucune clé étrangère, ni sortante, ni entrante : la seule clé étrangère des deux tables vides de
  la famille est celle de `company_documents`. Fait de B (requête) et de A (lecture du schéma),
  vérifié.
  `echo "SELECT table_name, constraint_name, referenced_table_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL AND (table_name IN ('data_coverage_stats','company_documents') OR referenced_table_name IN ('data_coverage_stats','company_documents'));" | $DB`
  ```
  company_documents	company_documents_company_id_foreign	companies
  ```
- Une seule migration, jamais modifiée, inscrite au lot 4 en dev ; aucune autre migration ne nomme
  la table ; la seule suppression de l'historique du dossier est un fichier de documentation. Fait
  de A (historique du dossier), vérifié.
  `git log --follow --format='%h %ad %s' --date=short -- database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%data_coverage%';" | $DB` ;
  `git grep -l data_coverage_stats -- database/migrations` ;
  `git log --all --diff-filter=DR --name-status --format='%h %ad' --date=short -- database/migrations`
  ```
  4f5c592 2025-12-07 migration et services
  2025_12_07_120007_create_data_coverage_stats_table	4
  database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php
  b1314a5 2026-09-22

  D	database/migrations/CLAUDE.md
  ```
- Compteur `AUTO_INCREMENT` à 1 en dev, lu après un `COUNT(*)` qui ouvre la table (sans lui, le
  compteur vaut `NULL` tant que la table n'a pas été ouverte depuis le démarrage du serveur :
  `rcs_changes_2025.md`, dernière section) : aucune ligne insérée en dev depuis la recréation de la
  table par la restauration du 2026-08-17. A et B concordent.
  TV1 et TV2 de `company_documents.md` (« Mesures de prod manquantes »), sur dev (2026-10-22 15:54 UTC)
  ```
  TV1	0	0
  TV2	data_coverage_stats	2026-08-17 15:07:47	1
  ```

## Q2 — Modèle

- `app/Models/DataCoverageStat.php` : pas de `$table` (Eloquent déduit `data_coverage_stats`) ;
  `$fillable` = les 18 colonnes de données (toutes sauf `id` et `created_at`) ; `$casts` en
  `integer`, `decimal:2` et `datetime` ; `$timestamps = false`, cohérent avec la table (pas
  d'`updated_at`, `created_at` posé par MySQL) ; ni relation, ni scope, ni `booted()`, ni
  `SoftDeletes` ; `HasFactory` sans fabrique. Aucun écart de nom avec le schéma. Modèle inchangé
  depuis sa création. A et B concordent.
  `grep -n -E "fillable|casts|timestamps|function|SoftDeletes|booted|HasFactory;|protected \\\$table" app/Models/DataCoverageStat.php` ;
  `ls database/factories` ;
  `git log --follow --format='%h %ad' --date=short -- app/Models/DataCoverageStat.php`
  ```
  5:use Illuminate\Database\Eloquent\Factories\HasFactory;
  10:    use HasFactory;
  12:    protected $fillable = [
  33:    protected $casts = [
  54:    public $timestamps = false;
  BodaccScanFactory.php CompanyFactory.php CompanyOfficerFactory.php CompanyValuationFactory.php
  FinancialDataFactory.php OpportunityScoreFactory.php UserFactory.php
  4f5c592 2025-12-07
  ```

## Q3 — Écrivains

- Aucun écrivain : dans `app`, `routes`, `resources/js`, `bootstrap`, `config`, `database` et
  `tests`, seuls le modèle et la migration nomment la table ou son modèle.
  `git grep -n -i -e 'data_coverage' -e 'DataCoverage' -- app routes resources/js bootstrap config database tests ':!database/audit'`
  ```
  app/Models/DataCoverageStat.php:8:class DataCoverageStat extends Model
  database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php:14:        Schema::create('data_coverage_stats', function (Blueprint $table) {
  database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php:56:        Schema::dropIfExists('data_coverage_stats');
  ```
- Aucun code ne parcourt les tables de façon générique (`information_schema`, `SHOW TABLES`,
  `Schema::getTables`) : rien ne peut l'écrire ni la lire sans la nommer. `deploy.sh` ne la nomme
  pas (lu en entier) : il lance les migrations, vide le cache et lance les `*:warm`. Faits de A,
  vérifiés. Il arrête tous les conteneurs (l. 73), relance `app` et `db` seuls (l. 96), migre
  (l. 132), puis rouvre le site et relance `scheduler` et `queue` (l. 168) : aucun ancien code ne
  tourne pendant une migration (ajouté le 2026-10-24, pour le chantier de la fiche).
  `git grep -n -i -E 'information_schema|SHOW TABLES|SHOW TABLE STATUS|getTables\(|getAllTables|getTableListing|Schema::getTable' -- app routes bootstrap config database/seeders database/factories resources/js; echo "rc=$?"`
  ```
  rc=1
  ```
- Aucun écrivain dans tout l'historique du code : les seuls fichiers non documentaires qui ont
  nommé la table ou son modèle sont ce modèle, cette migration et la sortie d'audit de prod ; les 18
  autres commits ne touchent que des documents (`.md`). A et B concordent.
  `for s in data_coverage_stats DataCoverageStat; do for c in $(git log --all --format=%h -S"$s"); do git show --format= "$c" | awk -v c="$c" -v s="$s" '/^diff --git/{f=$4} index($0, s) && /^[-+]/{print c" "f}' | sort -u; done; done | sort -u -k2 | grep -v -E '\.md$'` ;
  `for s in data_coverage_stats DataCoverageStat; do git log --all --format='%h %ad' --date=short -S"$s"; done | sort -u | wc -l`
  ```
  4f5c592 b/app/Models/DataCoverageStat.php
  a7d840b b/database/audit/mesures-prod-2026-10-20.txt
  4f5c592 b/database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php
  18
  ```

## Q4 — Lecteurs

- Aucun lecteur (même recherche qu'en Q3) : ni page, ni API, ni export, ni score, ni valorisation,
  ni cache, ni cron.
- Le besoin qu'elle visait, la couverture des enrichissements, est calculé ailleurs, sans elle :
  `AdminStatusService::fetchCompaniesAggregates()` joint `companies` aux tables filles
  (`AdminStatusService.php:74-93`), puis `buildServiceCoverageFromAgg()` (`:173`) et
  `buildCoverageFromAgg()` (`:211`) donnent les props `services` et `coverage` de la page Admin
  (`:57,62`), dans le cache `admin.status.aggregates` (600 s, réchauffé toutes les 4 min). Le seul
  autre « coverage » du front, `coveragePct` de la page Analyse du module Vendeur, se calcule dans
  la page (`Analyse.tsx:313-316`). A et B concordent.
  `grep -n -E "private function (fetchCompaniesAggregates|build(Service)?CoverageFromAgg)" app/Services/AdminStatusService.php` ;
  `sed -n '57p;62p' app/Services/AdminStatusService.php` ;
  `git grep -n -i 'coverage' -- resources/js app routes bootstrap config | cut -d: -f1 | sort | uniq -c` ;
  `sed -n 313,316p resources/js/pages/ModuleVendeur/Analyse.tsx`
  ```
  74:    private function fetchCompaniesAggregates(): \stdClass
  173:    private function buildServiceCoverageFromAgg(\stdClass $c): array
  211:    private function buildCoverageFromAgg(\stdClass $c, \stdClass $bodacc, array $tableCounts): array
  'services'      => $this->buildServices($lastEnrichments, $this->buildServiceCoverageFromAgg($companies)),
  'coverage'      => $this->buildCoverageFromAgg($companies, $bodacc, $tableCounts),
       13 app/Models/DataCoverageStat.php
        8 app/Services/AdminStatusService.php
       11 resources/js/pages/Admin.tsx
        2 resources/js/pages/ModuleVendeur/Analyse.tsx
  const coveragePct = total_vendeurs > 0 ? Math.round((total_scores / total_vendeurs) * 100) : 0;
  ```

## Q5 — Fraîcheur

- Aucun cron ne l'écrit ni ne la lit ; aucun cache ne contient ses données (Q3, Q4). Le rôle prévu,
  un instantané de couverture, est tenu sans elle par le cache `admin.status.aggregates` (Q4).
  `grep -n -i "coverage" bootstrap/app.php; echo "rc=$?"`
  ```
  rc=1
  ```

## Q6 — Historique

- 2025-12-07 : table et modèle créés par `4f5c592`, avec les autres tables d'enrichissement. Le
  plan du même jour (`.claude/DATA_ENRICHMENT_PLAN.md`, `587bdcc`) prévoyait une vérification
  hebdomadaire de la qualité des données qui l'aurait mise à jour ; ce traitement n'a jamais été
  écrit (Q3). Fait de A, vérifié.
  `git show "587bdcc:.claude/DATA_ENRICHMENT_PLAN.md" | sed -n '1158,1172p'`
  ```
  ### Workflow 3: Data Quality Check
  WEEKLY
    ├─► Check for inconsistencies: …
    ├─► Update data_coverage_stats
    └─ Generate quality report
  ```
- 2026-03-07 : ticket T21 « Supprimer la table `data_coverage_stats` (zombie) » écrit dans
  `TICKETS.md` (`adf92ce`) : « jamais alimentée ni lue ». Il disparaît le 2026-03-10, quand
  `de0ea84` réécrit `TICKETS.md`, sans avoir été fait : table, modèle et migration existent
  toujours. A et B concordent ; date de disparition : fait de A, vérifié.
  `git show "adf92ce:TICKETS.md" | sed -n '/T21 — Supprimer/,/^\*\*Prompt/p' | head -6` ;
  `for c in adf92ce de0ea84; do git show --format= "$c" -- TICKETS.md | grep -n -E '^[-+]## .*T21 —'; done` ;
  `git show "de0ea84:TICKETS.md" | grep -c -E 'T21|data_coverage'`
  ```
  ## MAJEUR — T21 — Supprimer la table `data_coverage_stats` (zombie)

  **Fichier :** `database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php`
  **Problème :** La table `data_coverage_stats` a été créée en décembre mais n'est jamais alimentée ni lue.
  Aucun controller, aucun service, aucune commande ne fait référence au modèle `DataCoverageStat` en dehors
  de sa propre définition. C'est du dead weight en BDD.
  395:+## MAJEUR — T21 — Supprimer la table `data_coverage_stats` (zombie)
  31:-## MAJEUR — T21 — Supprimer la table `data_coverage_stats` (zombie)
  0
  ```
- 2026-05-29 : `OPTIMISATION.md` propose de la réutiliser pour des statistiques précalculées
  (`7aefb74`) ; ce fichier est retiré le 2026-09-22 (`0de9620`), sans que rien ne l'ait réutilisée.
  Fait de A, vérifié.
  `git show "7aefb74:OPTIMISATION.md" | sed -n '113,115p'` ;
  `git show --stat --format='%h %ad' --date=short 0de9620 | grep -E '^[0-9a-f]{7}|OPTIMISATION'`
  ```
  1. Migration : table `xxx_stats` (clé = nom de métrique ou date, valeur = compteur/JSON).
     Le projet a déjà `data_coverage_stats` — réutiliser ou s'en inspirer.
  2. Une commande `stats:rebuild` qui calcule tout et `upsert` dans la table.
  0de9620 2026-09-22
   OPTIMISATION.md | 1505 -------------------------------------------------------
  ```
- `BACKLOG.md:94-95` la cite parmi les tables vides à auditer (D1) : un document, pas un lecteur.
  B le signalait « à vérifier » ; vérifié.
  `sed -n 94,95p BACKLOG.md`
  ```
  `bodacc_announcements`, `enrichment_logs` sans purge. Pour chaque table vide (`company_documents`,
  `data_coverage_stats`, `saved_searches`, `sirene_sieges`, `sirene_unites_stage`) : qui l'écrit, qui
  ```

## Q7 — Mesures de prod

- Prod, relevé du 2026-10-20 : 0 ligne, 0,03 Mo, toutes les colonnes à 0, dates nulles.
  `grep -E '^data_coverage_stats\s' database/audit/mesures-prod-2026-10-20.txt | cut -c1-170` ;
  `grep -E '^data_coverage_stats\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"colonnes":\{[^}]*\}' | grep -o -E ':[1-9]' | wc -l` ;
  `grep -E '^data_coverage_stats\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"dates":.*'`
  ```
  data_coverage_stats	{"lignes":0,"taille_mo":0.03,"colonnes":{"id":0,"total_companies":0,"pappers_count":0,"infogreffe_count":0,"legifrance_count":0,"boamp_count":0,"annua
  0
  "dates":{"calculated_at":[null,null],"created_at":[null,null]}}
  ```
- Dev, 2026-10-22 15:54 UTC : 0 ligne, compteur 1 (Q1).
- Compteur de prod non mesuré : TV2. (Corrigé par la prod : 0 ligne et compteur à 1 le 2026-10-24,
  dernière section.)

## Q8 — Fiabilité

- La table est vide parce qu'aucun code ne l'a jamais écrite (Q3, Q6) : le traitement
  hebdomadaire prévu le 2025-12-07 n'a jamais existé. Aucune donnée fausse possible, faute de
  donnée.
- Supposé (compteur de prod non lu ; aucun écrivain dans l'historique) : aucune ligne n'a jamais
  existé en prod ; seule une écriture à la main, sans trace, resterait possible. TV2 le dira.
  (Corrigé par la prod : compteur à 1 le 2026-10-24, TV2 : aucune ligne n'a été écrite en prod
  depuis la création de la table de prod, le 2026-03-12 ; seule une écriture suivie d'un `TRUNCATE`
  à la main ne laisserait pas de trace. Avant le 2026-03-12, le supposé demeure : aucun écrivain
  dans le code, et T21 la disait « jamais alimentée » le 2026-03-07.)

## Q9 — Conséquences

- Aucune pour l'utilisateur : aucune page, aucun export, aucun score ni cache ne la lit (Q4). La
  couverture affichée sur la page Admin vient d'un calcul à part, qui ne dépend pas d'elle.
- Effet interne : une table, un modèle et une migration sans usage, signalés comme « zombie » dès
  le 2026-03-07 (Q6).
- B indiquait ici ce que toucherait une suppression (migration et modèle seuls) : cela relève de
  Q10, qui viendra après ; ses éléments sont prouvés en Q1 à Q4.

## Mesures de prod manquantes

Toutes regroupées le 2026-10-22 dans `database/audit/complement-entreprises.sql`, lancée en prod
en une fois (sortie : `database/audit/complement-entreprises-prod.txt`). (Corrigé par la prod : TV
a tourné en prod le 2026-10-24 : dernière section.)

- TV — Compteurs `AUTO_INCREMENT` des deux tables vides de la famille : même requête que
  `company_documents.md` (« Mesures de prod manquantes », TV1 et TV2), qui lit les deux tables en un
  passage ; proposée par A et par B. Testée sur dev le 2026-10-22 à 15:54 UTC ; coût : instantané.
  Sortie de dev, pour cette table :
  ```
  TV1	0	0
  TV2	data_coverage_stats	2026-08-17 15:07:47	1
  ```

## Mesures de production du 2026-10-24

`database/audit/complement-entreprises.sql` (mesures TV1 et TV2), en lecture seule, lancée en prod
le 2026-10-24 de 11:52:55 à 11:54:47 Paris, soit de 09:52:55 à 09:54:47 UTC (heures données par
l'utilisateur) ; sortie `database/audit/complement-entreprises-prod.txt` (`$P2`), versionnée à
11:55:04 Paris (`4f14114`).
`grep -E '^TV[12]\s' $P2` ; `git log -1 --format='%h %ad' --date=iso 4f14114` ;
`git log -1 --format='%h %ad %s' --date=iso cc71b16`
```
TV1	0	0
TV2	company_documents	2026-03-12 22:40:44	1
TV2	data_coverage_stats	2026-03-12 22:40:35	1
4f14114 2026-10-24 11:55:04 +0200
cc71b16 2026-03-12 22:40:49 +0100 maj des fichiers docker pour déploiement en production
```

- TV1 : 0 ligne dans `data_coverage_stats` le 2026-10-24, comme au relevé du 2026-10-20 (Q7). Ce
  `COUNT(*)` ouvre aussi la table, ce qui rend le compteur de TV2 lisible.
- TV2 : compteur `AUTO_INCREMENT` à 1. Sous MySQL 8, ce compteur survit au redémarrage et aux
  suppressions ; seul un `TRUNCATE` le remet à 1 (`rcs_changes_2025.md`, dernière section). Aucune
  ligne n'a donc été insérée en prod depuis la création de la table, sauf écriture suivie d'un
  `TRUNCATE` à la main.
- La table de prod n'est pas celle du 2025-12-07 : elle date du 2026-03-12 à 22:40:35, heure du
  serveur de prod (fuseau de `information_schema` non établi : UTC, comme les journaux, ou Paris,
  l'heure tombant alors 14 s avant le commit `cc71b16` de 22:40:49 Paris). Supposé : la base de prod
  a été remise en place ce soir-là sous Docker, avec ses données, le journal de prod gardant des
  lignes du 2025-12-07 (`enrichment_logs.md`, Q7). Avant le 2026-03-12, aucune mesure n'est
  possible : T21 la disait « jamais alimentée » le 2026-03-07 (Q6), et aucun écrivain n'a jamais
  existé (Q3).

## Mesures de production du 2026-10-24 (relecture)

`database/audit/complement-entreprises-relecture.sql` (mesure IX2 pour cette table), en lecture
seule, lancée en prod le 2026-10-24 de 13:17:51 à 13:19:15 Paris, soit de 11:17:51 à 11:19:15 UTC
(heures données par l'utilisateur) ; sortie `database/audit/complement-entreprises-relecture-prod.txt`
(`$P3`), versionnée à 13:19:22 Paris (`11c9673`). Sortie de dev de la même requête, du 2026-10-24,
gardée hors dépôt (`$D3`).
`grep -E '^IX2\sdata_coverage_stats' $P3` ; `grep -E '^IX2\sdata_coverage_stats' $D3` ;
`git log -1 --format='%h %ad' --date=iso 11c9673`
```
IX2	data_coverage_stats	0	0.02	0.02	0.00	2026-03-12 22:40:35	0
IX2	data_coverage_stats	0	0.02	0.02	0.00	2026-08-17 15:07:47	0   (dev)
11c9673 2026-10-24 13:19:22 +0200
```

- IX2, table : 0 ligne estimée par InnoDB, 0,02 Mo de données et 0,02 Mo d'index (0,03 Mo au
  relevé du 2026-10-20, qui arrondit la somme), aucune place libre dans le fichier, aucune version
  de ligne laissée par un `ALTER … INSTANT` (ajout de colonne sans réécriture). Même date de
  création que TV2 (2026-03-12 à 22:40:35, heure du serveur de prod).
- Lecture : la suppression ne rend rien de mesurable ; aucun fait plus haut n'est changé.

## Q10 — Suppression de la table et du modèle `DataCoverageStat`

Relecture neutre du 2026-10-24, au commit `15743f0`. `$DB` = base de dev, en
`SET SESSION TRANSACTION READ ONLY` (`SELECT`, `SHOW`, `EXPLAIN` seulement), heures en UTC.

- Rien ne casse dans l'application : dans tout le dépôt hors documents, seuls le modèle et la
  migration de création la nomment ; aucun code ne parcourt les tables sans les nommer (preuves Q3).
  `git grep -n -i -e 'data_coverage' -e 'DataCoverage' -- . ':!database/audit' ':!*.md'`
  ```
  app/Models/DataCoverageStat.php:8:class DataCoverageStat extends Model
  database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php:14:        Schema::create('data_coverage_stats', function (Blueprint $table) {
  database/migrations/2025_12_07_120007_create_data_coverage_stats_table.php:56:        Schema::dropIfExists('data_coverage_stats');
  ```
- Aucune clé étrangère, ni sortante ni entrante (dev ; schéma de prod non lu, supposé identique) :
  `DROP TABLE` ne verrouille qu'elle, et elle est vide (0.03 Mo) : suppression instantanée.
  `echo "SELECT table_name, constraint_name, referenced_table_name FROM information_schema.key_column_usage WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL AND (table_name IN ('data_coverage_stats','company_documents') OR referenced_table_name IN ('data_coverage_stats','company_documents'));" | $DB` (preuves Q1)
  ```
  company_documents	company_documents_company_id_foreign	companies
  ```
- Requêtes d'audit versionnées : TV1 de `complement-entreprises.sql` échouerait à une relance
  (table inconnue) et arrêterait le script avant TV2, le client `mysql` s'arrêtant à la première
  erreur sans `--force` ; TV2 seule rendrait une ligne de moins, sans erreur ; `mesures-base.sql`
  omettra seulement la table.
  `sed -n '417,418p' database/audit/complement-entreprises.sql` ; `docker compose exec -T db mysql --help | grep -E "^\s*-f, --force"`
  ```
  SELECT 'TV1' AS mesure, (SELECT COUNT(*) FROM company_documents) AS lignes_documents,
         (SELECT COUNT(*) FROM data_coverage_stats) AS lignes_couverture;
    -f, --force         Continue even if we get an SQL error.
  ```
- Aucune sauvegarde de la prod (#125 fermée) : sans perte, la table étant vide en prod (TV1 : 0
  ligne ; TV2 : compteur à 1 le 2026-10-24).
- Exécution : migration au merge vers `main` (CI, `deploy.yml`, `deploy.sh`), site fermé et `db`
  relancée ; `set -e` laisserait le site fermé sur une erreur ; `down` tue les tâches en cours :
  créneau du merge de 09:00 à 10:45 Paris, un jour de semaine autre que le lundi (détail :
  relecture de `companies`, Q10). `down()` de la nouvelle migration : recréer la table d'après la
  migration du 2025-12-07, ou rien (choix).
  `grep -n -E '^set -e|migrate --force' deploy.sh`
  ```
  3:set -e
  132:docker exec laravel-inertia-app-prod php artisan migrate --force
  ```
- Documents qui la citent, à mettre à jour sans que rien ne casse : `BACKLOG.md` (liste des tables
  vides à auditer) et cette fiche.
  `grep -n "data_coverage_stats" BACKLOG.md`
  ```
  95:`data_coverage_stats`, `saved_searches`, `sirene_sieges`, `sirene_unites_stage`) : qui l'écrit, qui
  ```

## Relecture neutre du 2026-10-24

Fiche `data_coverage_stats` d'`audit-base.md` (lignes 191 à 201) relue contre
`database/audit/preuves/data_coverage_stats.md`, `database/audit/complement-entreprises-prod.txt` (TV1,
TV2), `database/audit/mesures-prod-2026-10-20.txt` et le code au commit `15743f0`. Tous les faits sont
prouvés ; une interprétation et une précision.

1. **Fiabilité (1) : le ticket T21 n'a pas été « abandonné ».**
   - Texte : « un ticket de suppression la disait déjà « zombie » le 2026-03-07, abandonné le 2026-03-10 sans être fait »
   - Faux, par interprétation : le 2026-03-10, `de0ea84` remplace tout `TICKETS.md`, liste d'audit du code, par une liste sur un autre sujet ; T21 disparaît avec les autres tickets, sans décision écrite à son sujet. Les preuves (Q6) disent « disparaît ».
   - Preuve : `git show adf92ce:TICKETS.md | sed -n 1p` → `# TICKETS — Audit Codebase M&A Platform` ; `git show de0ea84:TICKETS.md | sed -n 1p` → `# TICKETS — Enrichissement & Nouvelles Sources de Données` ; `git show --stat --format='%h %ad %s' --date=short de0ea84 -- TICKETS.md` → `TICKETS.md | 471 ++++…------`.
   - Correction : « un ticket de suppression la disait déjà « zombie » le 2026-03-07 ; il disparaît le 2026-03-10, sans avoir été fait, quand `TICKETS.md` est remplacé par une liste sur un autre sujet ».
   - → corrigé : fiche (Fiabilité (1)) ; preuves Q6 inchangées (« disparaît »). Rejoué le 2026-10-24 : `git show "adf92ce:TICKETS.md" | sed -n 1p` → `# TICKETS — Audit Codebase M&A Platform` ; `git show "de0ea84:TICKETS.md" | sed -n 1p` → `# TICKETS — Enrichissement & Nouvelles Sources de Données` ; `git show --stat --format= de0ea84 -- TICKETS.md | tail -1` → `1 file changed, 277 insertions(+), 194 deletions(-)`. Même correction faite dans les preuves de `company_documents` (Q9).
2. **Chantier B1 : seule TV1 échouerait.**
   - Texte : « les mesures d'audit TV1 et TV2 de `database/audit/complement-entreprises.sql`, qui la nomment, échoueraient à une relance »
   - Faux, en partie : TV1 échouerait et arrêterait le script avant TV2 ; TV2 seule rendrait une ligne de moins, sans erreur.
   - Preuve : Q10 (`complement-entreprises.sql:417-418` ; `mysql --help`).
   - Correction : « la mesure TV1 de `database/audit/complement-entreprises.sql` échouerait à une relance et arrêterait le script avant TV2 ».
   - → corrigé : fiche (Chantier B1, Touche).

Points vérifiés justes : volume (0 ligne, 0.03 Mo, relevé du 2026-10-20) ; aucun écrivain ni lecteur dans le code ni dans l'historique (18 commits de documents seulement, preuves Q3) ; aucun parcours générique des tables dans l'application ; couverture de la page Admin calculée sans elle (`AdminStatusService.php:74`, `:173`, `:211`, cache `admin.status.aggregates` de 600 s) ; TV1 à 0 et compteur à 1 au 2026-10-24, table de prod du 2026-03-12 ; aucune clé étrangère ; plan du 2025-12-07 qui la prévoyait (`587bdcc`) ; renvoi #199 ; terme `AUTO_INCREMENT` expliqué ; séparateurs de milliers.
