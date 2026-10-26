# job_batches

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
restauration du 2026-08-17 (`bodacc_scan_jobs.md`, Q7), supposée copie de la prod. Table vide en
dev comme en prod : les faits portent sur le schéma et le code. Commandes lancées depuis la racine du
dépôt.

## Q1 — Schéma

- 10 colonnes (dev, 15:20) : `id varchar(255)` clé primaire, `name`, `total_jobs`, `pending_jobs`,
  `failed_jobs`, `failed_job_ids` obligatoires, `options`, `cancelled_at` et `finished_at`
  nullables, `created_at` obligatoire ; aucune colonne auto-incrémentée, d'où le compteur `NULL` ;
  recréée en dev le 2026-08-17 à 15:07:59. Même migration que `jobs` et `failed_jobs`
  (`0001_01_01_000002_create_jobs_table`, l. 24), du premier commit, jamais modifiée. Prod : mêmes
  noms ($R l. 21) ; types non mesurés (`complement-divers-laravel` L1c).
  Requêtes de `sessions.md` Q1 (15:20) ; `git log --follow --format='%h %ad %s' --date=iso -- database/migrations/0001_01_01_000002_create_jobs_table.php` ;
  `grep -n -E '^(job_batches|failed_jobs)\s' $R | cut -c1-140`
  ```
  job_batches	id varchar(255) NN | name varchar(255) NN | total_jobs int NN | pending_jobs int NN | failed_jobs int NN | failed_job_ids longtext NN | options mediumtext | cancelled_at int | created_at int NN | finished_at int
  job_batches	PRIMARY	unique	id
  job_batches	InnoDB	utf8mb4_unicode_ci	NULL	2026-08-17 15:07:59	NULL
  7de3b2a 2025-11-25 10:11:16 +0100 first
  21:job_batches	{"lignes":0,"taille_mo":0.02,"colonnes":{"id":0,"name":0,"total_jobs":0,"pending_jobs":0,"failed_jobs":0,"failed_job_ids":0,"
  ```

## Q2 — Modèle

- Aucun modèle. `config/queue.php` : `batching.database` = `env('DB_CONNECTION', 'sqlite')`, table
  `job_batches` ; `DB_CONNECTION` vaut `mysql` en prod, déclaré pour `app` et dans l'ancre
  `&worker-env` (scheduler, queue) ; dev résolu dans le worker : `mysql`.
  `grep -n -E "'batching'|'database' =>|'table' =>" config/queue.php` ; `grep -n -E 'DB_CONNECTION|worker-env' docker-compose.prod.yml` ;
  `docker compose exec -T queue php artisan config:show queue.batching`
  ```
  105:    'batching' => [
  106:        'database' => env('DB_CONNECTION', 'sqlite'),
  107:        'table' => 'job_batches',
  29:      DB_CONNECTION: mysql
  67:    environment: &worker-env
  71:      DB_CONNECTION: mysql
  database ... mysql · table ... job_batches
  ```

## Q3 — Écrivains

- Aucun, ni aujourd'hui ni dans l'historique : aucun `Bus::batch`, aucun `Batchable` ; le seul job
  de l'application est `SyncCompanyJob`, envoyé seul (`jobs.md` Q3). Seule mention hors du
  framework : la table nommée dans `config/queue.php`.
  `git log --format='%h %ad %s' --date=short -G'Bus::batch|use Batchable|->batch\(|Bus::chain' -- app routes bootstrap` (vide) ;
  `git grep -n -E 'job_batches|Batchable|Bus::batch|prune-batches' -- app routes resources/js bootstrap config tests`
  ```
  config/queue.php:107:        'table' => 'job_batches',
  ```

## Q4 — Lecteurs

- Aucun : aucune page, aucune tuile Admin, aucun cache, aucun test (Q3, même recherche).

## Q5 — Fraîcheur

- Sans objet. `queue:prune-batches` existe, mais aucune tâche ne le planifie.
  `docker compose exec -T app php artisan list --raw | grep -E '^queue:prune-batches '` ; `grep -c -E 'queue:|auth:clear' bootstrap/app.php`
  ```
  queue:prune-batches                   Prune stale entries from the batches database
  0
  ```

## Q6 — Historique

- Aucun usage depuis le premier commit (Q3).

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 0 ligne ($R l. 21). Dev : 0 ligne (15:26).
  `echo "$S SELECT 'job_batches', COUNT(*) FROM job_batches;" | $DB` (15:26)
  ```
  job_batches	0
  ```

## Q8 — Fiabilité

- Table vide parce que jamais écrite : aucun écrivain depuis le premier commit (Q3). Rattachement :
  aucun défaut.

## Q9 — Conséquences

- Aucune.

## Mesures de prod manquantes

- `complement-divers-laravel` L1c — empreintes des colonnes et des index : schéma de prod égal à
  celui de la dev (Q1).
- `complement-divers-laravel` L5 — lignes, lots non finis, échecs, dates : confirme la table vide
  (attendu : 0, aucun écrivain).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris), avec l'accord de l'utilisateur. Règle 8 : aucun écrivain (Q3).

- Schéma (L1c) : 10 colonnes, empreintes égales à la dev.
- Vide (L1, L5) : 0 ligne ; table créée le 2026-03-12 22:39:02 UTC, sans compteur (clé texte),
  jamais écrite depuis le démarrage du serveur (`update_time` nul) (Q8, prouvé).

## Q10 — Aucun chantier

Aucun chantier ne s'impose : table de la migration standard de Laravel, 0.02 Mo, ni écrite ni lue par Cimeo à aucune date. La supprimer ne rendrait aucune place et toucherait seulement une migration de suppression, contraire à la migration standard qu'il faut garder ; le réglage `batching` de `config/queue.php`, lu par le seul framework ; la commande du framework `queue:prune-batches`, qui échouerait si on la lançait. Aucun lecteur ni écrivain de l'application, aucun cache, aucune tâche planifiée, aucun test : `git grep -n -e job_batches -e Batchable -e "Bus::batch" -e "'batching'" -- app routes resources/js bootstrap config tests database/migrations` → `config/queue.php:105: 'batching' => [` · `config/queue.php:107: 'table' => 'job_batches',` · `database/migrations/0001_01_01_000002_create_jobs_table.php:24` · `:54` ; `grep -c -E 'queue:|auth:clear' bootstrap/app.php` → `0` (preuves Q5). La différence de verdict avec `csv_imports` (« supprimer », table aussi vide et sans écrivain) tient à ce que celle-ci est propre à Cimeo, au code mort, et parente de `rcs_changes_2025`.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **(forme) « jamais écrite depuis le démarrage du serveur », sans la date, pour une preuve de quatre jours.**
   - Fiche, Couverture : « créée le 2026-03-12 22:39:02 UTC, jamais écrite depuis le démarrage du serveur (mesure de prod du 2026-10-26, L1b) ».
   - Juste : `update_time` nul ne dit rien d'avant le démarrage du serveur MySQL de prod, le 2026-10-22 à 21:17:24 UTC (supposé : redémarré par le déploiement fini à 21:23:24 UTC, étiquette `deploy-20261022-212324`). La preuve de « jamais écrite » est l'absence de tout écrivain dans l'historique du code, pas la mesure. `grep -P '^L1\t' database/audit/complement-divers-laravel-prod.txt` → `L1 282 0 0 0 0 0 77 1 2026-10-26 08:27:34.106671 2026-10-22 21:17:24.000000` ; `git log --no-walk --tags="deploy-*" --format="%D | %h"` → `tag: deploy-20261022-212324, … | 7ca7a04` · `tag: deploy-20261016-124839 | 19cd09a`.
   - Correction proposée : « 0 ligne en prod le 2026-10-26 ; aucune écriture depuis le démarrage du serveur MySQL, le 2026-10-22 à 21:17:24 UTC (L1, L1b), et aucun écrivain dans l'historique du code ».


### Doutes

1. **Date de création.** `job_batches` (22:39:02) a une date antérieure de 96 s à celle de `jobs` (22:40:38), que la même migration crée avant elle : la date n'est pas celle de la migration (détail et commandes : `jobs`, doute 1). Sans effet sur la fiche.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### job_batches$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Couverture : date du démarrage du serveur MySQL).

## Vérifications de la fusion (2026-10-25)

1. Q1 — colonnes, clé primaire, date de recréation (2026-08-17 15:07:59) et compteur `NULL` :
   identiques à 15:20 ; précisé : compteur `NULL` faute de colonne auto-incrémentée.
2. Q2 — `config/queue.php` l. 105-107 et `DB_CONNECTION` l. 29 et 71 de `docker-compose.prod.yml` :
   identiques ; précisé : réglage résolu dans le worker de dev (`mysql`).
3. Q3 — historique sans lot ni chaîne : identique (vide) ; aucune mention dans le code hors de
   `config/queue.php`.
4. Q5 — `queue:prune-batches` présent dans la liste des commandes, aucune tâche planifiée qui purge
   une file : identique.
5. Q7 — `$R` l. 21 et 0 ligne en dev : identiques.
