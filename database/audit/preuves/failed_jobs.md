# failed_jobs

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
`sessions.md` Q7). `$FW` = `vendor/laravel/framework/src/Illuminate` (Laravel 12.70.1 en dev ; la
prod tournait en 12.39.0 quand `$R` a été pris, comportement cité supposé identique). Heures en
UTC, sauf « Paris ». Chiffre de dev marqué « dev » ; serveur MySQL de dev démarré le 2026-10-24 à
09:17:58 UTC ; table de dev recréée par la restauration du 2026-08-17 (`bodacc_scan_jobs.md`, Q7),
supposée copie de la prod. Aucun `payload` ni message d'erreur ne sort : comptes et dates. Commandes
lancées depuis la racine du dépôt.

## Q1 — Schéma

- 7 colonnes (dev, 15:20) : `id bigint unsigned` auto-incrémenté, `uuid varchar(255)` unique,
  `connection text`, `queue text`, `payload longtext`, `exception longtext`, `failed_at timestamp`
  par défaut `CURRENT_TIMESTAMP`, toutes obligatoires ; même migration que `jobs`
  (`0001_01_01_000002_create_jobs_table`, l. 37), du premier commit, jamais modifiée ; recréée en dev
  le 2026-08-17 à 15:07:58 ; compteur de dev 1, aucune ligne depuis. Prod : mêmes noms ($R l. 17) ;
  types non mesurés (`complement-divers-laravel` L1c).
  Requêtes de `sessions.md` Q1 (15:20) ; `git log --follow --format='%h %ad %s' --date=iso -- database/migrations/0001_01_01_000002_create_jobs_table.php` ;
  `grep -n '^failed_jobs' $R`
  ```
  failed_jobs	id bigint unsigned NN auto_increment | uuid varchar(255) NN | connection text NN | queue text NN | payload longtext NN | exception longtext NN | failed_at timestamp NN def=CURRENT_TIMESTAMP DEFAULT_GENERATED
  failed_jobs	failed_jobs_uuid_unique	unique	uuid
  failed_jobs	PRIMARY	unique	id
  failed_jobs	InnoDB	utf8mb4_unicode_ci	1	2026-08-17 15:07:58	NULL
  7de3b2a 2025-11-25 10:11:16 +0100 first
  17:failed_jobs	{"lignes":0,"taille_mo":0.03,"colonnes":{"id":0,"uuid":0,"connection":0,"queue":0,"payload":0,"exception":0,"failed_at":0},"dates":{"failed_at":[null,null]}}
  ```

## Q2 — Modèle

- Aucun modèle. `config/queue.php` : pilote `database-uuids`, connexion `env('DB_CONNECTION', 'sqlite')`,
  table `failed_jobs` ; `mysql` en prod pour `app` et le worker (`job_batches.md` Q2) ; dev résolu
  dans le worker : `mysql`. Écrivain : `DatabaseUuidFailedJobProvider::log()`, qui écrit `uuid`
  (tiré du `payload`), `connection`, `queue`, `payload`, `exception` et `failed_at` (heure courante) :
  les six colonnes autres que `id`, aucun écart.
  `grep -n -E "'default' =>|'table' =>|'queue' =>|'retry_after' =>|'driver' =>|'database' =>|'batching'|'failed'" config/queue.php` (lignes utiles) ;
  `docker compose exec -T queue php artisan config:show queue.failed` ;
  `sed -n '50,66p' $FW/Queue/Failed/DatabaseUuidFailedJobProvider.php` (lu)
  ```
  123:    'failed' => [
  124:        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
  125:        'database' => env('DB_CONNECTION', 'sqlite'),
  126:        'table' => 'failed_jobs',
  driver database-uuids · database mysql · table failed_jobs
  55:    public function log($connection, $queue, $payload, $exception)
  57:        $this->getTable()->insert([   'uuid' => $uuid = json_decode($payload, true)['uuid'],   'connection' => …   'queue' => …   'payload' => …   'exception' => …
  63:            'failed_at' => Date::now(),
  ```

## Q3 — Écrivains

- W1 — Le worker, au troisième échec d'un job (`--tries=3`, `jobs.md` Q3, W3).
- W2 — Suppressions à la main seulement : `queue:retry` (remet le job en file puis l'oublie),
  `queue:forget`, `queue:flush`, `queue:prune-failed` ; aucune tâche ne les planifie.
  `grep -n -E 'getTable\(\)->insert|function (log|forget|flush|prune)\(|->delete\(\)|limit\(1000\)|failed_at' $FW/Queue/Failed/DatabaseUuidFailedJobProvider.php` ;
  `docker compose exec -T app php artisan list --raw | grep -E '^(queue:prune-failed|queue:prune-batches|queue:flush|queue:forget|queue:retry|queue:failed|auth:clear-resets|schedule:clear-cache) '` ;
  `grep -c -E 'queue:|auth:clear' bootstrap/app.php`
  ```
  121:    public function forget($id)
  123:        return $this->getTable()->where('uuid', $id)->delete() > 0;
  132:    public function flush($hours = null)
  136:        })->delete();
  145:    public function prune(DateTimeInterface $before)
  152:            $deleted = $query->limit(1000)->delete();
  auth:clear-resets · queue:failed · queue:flush · queue:forget · queue:prune-batches · queue:prune-failed · queue:retry · schedule:clear-cache   (toutes présentes)
  0
  ```

## Q4 — Lecteurs

- `queue:failed` et `queue:retry`, à la main. Aucune page, aucune tuile Admin, aucun cache, aucun
  test.
  `git grep -n -E 'cache_locks|failed_jobs|job_batches|password_reset_tokens' -- app resources/js tests` (vide)

## Q5 — Fraîcheur

- Écrite au troisième échec ; jamais purgée (aucune purge planifiée, Q3).

## Q6 — Historique

- Avant l'arrivée du worker en prod (`jobs.md` Q6 : absent de la prod jusqu'au premier déploiement
  après le 2026-10-04), aucun job ne tournait en prod : aucun échec possible.

## Q7 — Mesures de prod

- Prod, 2026-10-20 : 0 ligne, `failed_at` sans date ($R l. 17). Dev : 0 ligne, compteur 1 : aucun
  échec gardé en dev depuis le 2026-08-17, ni dans la copie de la prod si le compteur vient d'elle
  (supposé ; `complement-divers-laravel` L1b donnera celui de la prod). Un compteur se lit seulement
  après la première ouverture de la table depuis le démarrage du serveur, sinon `NULL`
  (`rcs_changes_2025.md`, dernière section, reproduit sur cette table).
  `echo "$S SELECT 'failed_jobs', COUNT(*), MIN(id), MAX(id) FROM failed_jobs;" | $DB` (15:26) ; Q1 pour le compteur
  ```
  failed_jobs	0	NULL	NULL
  ```

## Q8 — Fiabilité

- (1) Table vide : aucun job n'a échoué trois fois depuis que le worker existe, ou aucun job n'a
  tourné (`jobs.md` Q8 (1)). Purge à la main non exclue (question 6 du fichier de travail de la
  fusion, gardé hors dépôt). Supposé ; L1b tranche (compteur à 1 : aucune ligne jamais écrite, sauf
  `TRUNCATE` à la main).
- (2) La table ne peut pas recevoir l'échec le plus probable de `SyncCompanyJob`, qui ne lève rien
  quand l'INSEE refuse (`jobs.md` Q8 (3)). Rattachement : companies (1), R1.
- (3) Latent : sans purge planifiée, la table grossirait sans fin (`payload`, avec le SIREN, et trace
  d'erreur complète). Rattachement : nouveau (interne), à 0 ligne aujourd'hui.

## Q9 — Conséquences

- Aucun échec n'est montré à l'utilisateur : pas de tuile Admin. `SyncCompanyJob` écrit dans
  `laravel.log` avant de relancer son erreur, qui fait réessayer le job puis, au troisième échec,
  l'écrit ici, sans rien afficher.
  `sed -n '22,31p' app/Jobs/SyncCompanyJob.php`
  ```
          try {
              $syncer->sync($this->siren);
          } catch (\Throwable $e) {
              Log::error("SyncCompanyJob: erreur sync SIREN {$this->siren}", [
              …
              throw $e;
  ```

## Mesures de prod manquantes

- `complement-divers-laravel` L1b — compteur `AUTO_INCREMENT` : 1, aucun échec jamais écrit en prod
  (sauf `TRUNCATE`) ; n, n − 1 échecs écrits puis effacés à la main (Q8 (1)).
- `complement-divers-laravel` L5, L5b — lignes, dates et files des échecs présents (attendu : 0).
- `complement-divers-laravel` L1c — empreintes des colonnes et des index (Q1).

## Mesures de production du 2026-10-26

Requête `database/audit/complement-divers-laravel.sql`, sortie
`database/audit/complement-divers-laravel-prod.txt`, lancée le 2026-10-26 à 08:27:34 UTC (09:27
Paris), avec l'accord de l'utilisateur. Règle 8 : seul le worker écrit la table (Q3).

- Schéma (L1c) : 7 colonnes, empreintes égales à la dev.
- Vide (L1, L5) : 0 ligne ; table créée le 2026-03-12 22:40:38 UTC, compteur à 1 : aucun échec n'a
  jamais été écrit depuis sa création (Q8, prouvé).

## Réponses de l'utilisateur du 2026-10-26

- Vidage manuel des tâches en échec (règle 9) : « non, mais la base a déjà été supprimée une fois
  par erreur, je crois » (date non dite).

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : aucun écrivain actif.

- Identifiant InnoDB (SM13) : 1217, parmi ceux des tables du chargement du 2026-03-12 : jamais
  recréée depuis ; avec le compteur à 1, aucun échec écrit depuis le chargement.

## Q10 — Aucun chantier de structure ; purge planifiée à classer

Aucun chantier de structure ne s'impose : table standard de la file, 0 ligne, jamais écrite (compteur à 1, L1b). Le seul changement envisagé est la purge planifiée (R82), que les fiches `cron_runs`, `cache` et `bodacc_sync_queue` rangeraient en chantier B1 « purge » (erreur 2). Où qu'on la range, voici ce qu'elle touche.
- `bootstrap/app.php` : une tâche de plus, `queue:prune-failed --hours=<n>`, avec `->timezone('Europe/Paris')`. Le défaut de la commande ne garde que 24 h, trop peu pour relancer à la main, le lundi, un échec du vendredi (supposé : relance à la main seulement, par `queue:retry`). `grep -n -E "signature|--hours" vendor/laravel/framework/src/Illuminate/Queue/Console/PruneFailedJobsCommand.php` → `19: {--hours=24 : The number of hours to retain failed jobs data}';`.
- La liste des tâches de la page Admin, écrite en dur (`AdminStatusService::buildCrons()`, l. 428 à 451 : `grep -n "function buildCrons" app/Services/AdminStatusService.php` → `428`), ne la montrera pas (R16). Le récapitulatif du soir la verra : il lit `$schedule->events()` et tient compte des tâches non quotidiennes (`CronDigestCommand.php:52`, `wasDueWithin24h()` l. 133). `cron_runs` gardera sa durée si elle tourne au premier plan (fiche `cron_runs` (2)).
- Aucun lecteur : aucune page, tuile, cache ni test (`git grep -n -e failed_jobs -- app resources/js routes tests` → vide).

Préalables : aucune sauvegarde de la prod (#125 abandonnée), sans perte aujourd'hui (0 ligne) ; choisir la durée de rétention ; trancher le classement (B1 ou R82).


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **(1) La table n'est pas vide « aussi parce qu'un échec réel passe pour un succès » : aucun job n'a jamais tourné en prod.**
   - Fiche, Fiabilité (1) : « Vide aussi parce qu'un échec réel de `SyncCompanyJob` passe pour un succès (fiche `jobs`) — R1 ».
   - Juste : en prod, `jobs` n'a jamais reçu de job (compteur à 1 depuis sa création) et le pilote est `database` (`jobs`, erreur 1) : aucun job n'a tourné, donc aucun n'a pu échouer. La table est vide pour cette seule raison ; le défaut de `SyncCompanyJob` y est latent. `grep -P '^L1b\t(jobs|failed_jobs)\t' database/audit/complement-divers-laravel-prod.txt` → `L1b failed_jobs 2026-03-12 22:40:38 NULL 1` · `L1b jobs 2026-03-12 22:40:38 NULL 1`.
   - Correction proposée : « (1) Vide parce qu'aucun job n'a jamais été envoyé en prod (compteur de `jobs` à 1). Latent : un échec de `SyncCompanyJob` n'y arriverait pas, l'appel INSEE refusé passant pour un succès (fiche `jobs`) — R1. »

2. **Purge planifiée classée en réparation ici, en chantier B1 ailleurs.**
   - Fiche : « Chantier B1 : aucun — table standard vide. Touche : rien. Préalables : aucun. N'en fait pas partie : la purge planifiée (R82). »
   - Juste : les autres fiches rangent la même mesure, une purge confiée à une nouvelle tâche planifiée, en chantier B1 « purge » : `bodacc_sync_queue`, `cron_runs` et `cache`. Ici, elle va aux réparations. Les deux se défendent (table vide, purge préventive), mais le classement doit être le même partout, ou la différence dite. `grep -n -E "^- Chantier B1 : (purge|aucun — table standard vide\. Touche : rien\. Préalables : aucun\. N'en fait pas partie : la purge)" audit-base.md | cut -c1-80` → `78:- Chantier B1 : purge — retirer les lignes processed plus vieilles…` · `372:- Chantier B1 : purge — rétention bornée des lignes (568 par jour…` · `408:- Chantier B1 : purge — suppression planifiée des lignes expirées…` · `456:- Chantier B1 : aucun — table standard vide. Touche : rien. Préa…`.
   - Correction proposée : soit « Chantier B1 : purge — tâche planifiée `queue:prune-failed` », soit garder R82 en écrivant « purge préventive d'une table vide, laissée aux réparations ». À trancher par l'utilisateur.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### failed_jobs$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : vide parce qu'aucun job n'a été envoyé).
2. Corrigée dans la fiche (Fiabilité (2) et Chantier B1 : purge préventive laissée aux réparations, R82, à confirmer par l'utilisateur).

## Vérifications de la fusion (2026-10-25)

1. Q1 — colonnes, index unique `uuid`, défaut de `failed_at`, date de recréation (2026-08-17
   15:07:58) et compteur 1 : identiques à 15:20.
2. Q2 — `config/queue.php` l. 123-126, réglage résolu dans le worker de dev, colonnes écrites par
   `log()` (l. 55-63) : identiques.
3. Q3 — lignes des suppressions (121, 123, 132, 136, 145, 152), commandes présentes, aucune tâche
   planifiée qui purge (`grep -c` à 0) : identiques ; précisé : `queue:forget` et `queue:retry`
   aussi présents.
4. Q4 — aucun lecteur dans `app`, `resources/js`, `tests` : identique.
5. Q7 — `$R` l. 17 et 0 ligne en dev : identiques.
6. Q9 — `SyncCompanyJob.php` l. 22-31 (journal puis relance) : identique.
