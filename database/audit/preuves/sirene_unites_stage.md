# sirene_unites_stage

Preuves fusionnées des relevés A et B (#291, étape 3 de `database/audit/METHODE.md`), 2026-10-25.
Sources : relevé A (mesures de dev de 10:38:49 à 14:01:14 UTC) et relevé B (de 10:41 à 13:58 UTC),
gardés hors dépôt ; fusion : chaque fait d'un seul relevé et chaque écart reprouvés par une commande
lancée de 15:27 à 18:48 UTC. `$DB` = `docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; chaque requête est passée par
`echo "SET SESSION TRANSACTION READ ONLY; SET SESSION max_execution_time = 300000; <requête>" | $DB 2>&1 | grep -v Warning`,
plus `SET SESSION information_schema_stats_expiry = 0;` devant une lecture du dictionnaire, et seule
`<requête>` est recopiée. `$S` = sortie de dev de la mesure regroupée SM1 à SM12 du groupe (fichier de
travail de la fusion, hors dépôt), lancée le 2026-10-25 de 15:53:15 à 15:54:10 UTC. Prod : `$R` =
`database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, 2026-10-20 à 08:16 UTC ; colonnes =
valeurs renseignées). Heures en UTC, sauf « Paris » ; le serveur de dev est en UTC. Un chiffre de dev
est marqué « dev » ; la dev vient de la restauration de la prod du 2026-08-17 vers 15:00 UTC
(`bodacc_scan_jobs.md`, Q7). Table de transit de l'import SIRENE, vide en dev comme en prod : les
faits portent sur le schéma, le code et les dates. Règle 8 : aucune tâche planifiée n'écrit cette
table (Q3).

## Q1 — Schéma

- 18 colonnes, celles de l'unité légale de `sirene_entreprises`, sans adresse ; clé primaire `siren`
  seule, pas de compteur ; trois booléens obligatoires à 0 par défaut.
  `echo "SELECT table_name, COUNT(*), GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sirene_unites_stage' GROUP BY table_name;" | $DB` ;
  `sed -n '/^SM3b.sirene_unites_stage/p' $S`
  ```
  sirene_unites_stage	18	siren char(9) NN | raison_sociale varchar(200) | sigle varchar(60) | categorie_juridique char(4) | forme_juridique varchar(120) | code_naf varchar(8) | code_naf_25 varchar(8) | famille varchar(100) | date_creation date | tranche_effectif char(2) | effectif_approx int unsigned | annee_effectif smallint unsigned | categorie_entreprise char(3) | est_employeur tinyint(1) NN =0 | economie_sociale tinyint(1) NN =0 | societe_mission tinyint(1) NN =0 | nic_siege char(5) | date_derniere_maj date
  SM3b	sirene_unites_stage	PRIMARY!(siren)
  ```
- Une migration, `2026_08_14_000003` (`d52e0a0`, 2026-08-14), jamais modifiée, qui ne crée la table
  que si elle n'existe pas ; lot 29 en dev.
  `git log --format='%h %ad %s' --date=iso -- database/migrations/2026_08_14_000003_create_sirene_unites_stage_table.php | cut -c1-90` ;
  `sed -n 22,32p database/migrations/2026_08_14_000003_create_sirene_unites_stage_table.php` ;
  `echo "SELECT id, migration, batch FROM migrations WHERE migration LIKE '2026\_08\_1%' ORDER BY id;" | $DB`
  ```
  d52e0a0 2026-08-14 17:23:12 +0200 feat(entreprises-actives): nouveau module — le marché
  if ($this->tableExists('sirene_unites_stage')) { return; }   Schema::create('sirene_unites_stage', function (Blueprint $table) { $table->char('siren', 9)->primary();
  70	2026_08_14_000003_create_sirene_unites_stage_table	29
  ```
- Dev : table recréée le 2026-08-17 à 15:12:00 par la restauration, 0 ligne, statistiques à 0 ligne
  du même instant ; rien ne l'a écrite en dev depuis (supposé : un `TRUNCATE` l'aurait redatée, non
  rejoué).
  `sed -n '/^SM1.sirene_unites_stage/p;/^SM2.sirene_unites_stage/p' $S`
  ```
  SM1	sirene_unites_stage	NULL	NULL	0
  SM2	sirene_unites_stage	2026-08-17 15:12:00	NULL	0.02	2026-08-17 15:12:00	0
  ```
- Prod : 0 ligne, 0.02 Mo, toutes les colonnes à 0 ; date de création non mesurée (SM2).
  `grep -n '^sirene_unites_stage' $R | cut -c1-130`
  ```
  35:sirene_unites_stage	{"lignes":0,"taille_mo":0.02,"colonnes":{"siren":0,"raison_sociale":0,"sigle":0,"categorie_juridique":0,"fo
  ```

## Q2 — Modèle

- Aucun modèle Eloquent.
  `ls app/Models | grep -i -E 'sirene|contract|siege|unite'`
  ```
  PublicContract.php
  ```

## Q3 — Écrivains

Inventaire des écrivains et des lecteurs :
`git grep -n -e 'sirene_unites_stage' -- app routes resources/js bootstrap config database tests ':!database/audit' | cut -c1-150`
```
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:119:            $this->warn('Vidage de la table de staging sirene_unites_stage…');
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:120:            DB::table('sirene_unites_stage')->truncate();
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:271:            $staging = DB::table('sirene_sieges')->count() + DB::table('sirene_unites_st
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:275:            $this->line('Pour récupérer l\'espace : TRUNCATE TABLE sirene_sieges, sire
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:297:        DB::statement('ANALYZE TABLE sirene_unites_stage');
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:320:            FROM sirene_unites_stage u
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:347:        DB::table('sirene_unites_stage')->insertOrIgnore(array_values($batch));
database/migrations/2026_08_14_000003_create_sirene_unites_stage_table.php:26:        if ($this->tableExists('sirene_unites_stage')) {
database/migrations/2026_08_14_000003_create_sirene_unites_stage_table.php:30:        Schema::create('sirene_unites_stage', function (Blueprint $table
database/migrations/2026_08_14_000003_create_sirene_unites_stage_table.php:54:        Schema::dropIfExists('sirene_unites_stage');
database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php:45:     * ⚠️ `sirene_unites_stage` est volontairement ABSENTE : elle est
```
Écrivains : `ImportSireneUnitesLegalesCommand.php:120` (vidage), `:347` (insertion), `:297`
(statistiques) ; migration `2026_08_14_000003:30` (création) et `:54` (retrait au `down()`). Lecteurs :
`ImportSireneUnitesLegalesCommand.php:271` et `:320` (Q4). Les autres lignes sont des messages ou des
commentaires ; aucune route, aucun front, aucune tâche planifiée, aucun test.

- W1 — `sirene:import-unites-legales` (passe 2 de l'import SIRENE), lancée à la main (aucune tâche de
  `bootstrap/app.php`) : sauf `--dry-run` et `--resume`, elle vide la table au départ, puis y écrit
  par `insertOrIgnore`, en lots de 1000 dédoublonnés par SIREN dans le lot, les unités retenues avec
  les filtres et les valeurs de la table finale (`sirene_entreprises.md`, Q3, W1) ; elle ne la vide
  jamais après la construction (même code que pour `sirene_sieges`, qui garde les deux tables).
  `grep -c -E 'sirene:import|naf:recompute' bootstrap/app.php` ; `sed -n '48p;118,121p;197p;219,220p;347p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` ;
  `sed -n '267,269p;275p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  0
  private const BATCH_SIZE    = 1000;
  if (! $dryRun && ! $resume) { $this->warn('Vidage de la table de staging sirene_unites_stage…'); DB::table('sirene_unites_stage')->truncate();
  $batch[$siren] = [
  if (count($batch) >= self::BATCH_SIZE) { $this->flush($batch, $dryRun);
  DB::table('sirene_unites_stage')->insertOrIgnore(array_values($batch));
  // Les deux tables de staging sont CONSERVÉES volontairement. Les garder coûte ~2 Go, mais permet de reconstruire `sirene_entreprises` sur un autre périmètre …
  $this->line('Pour récupérer l\'espace : TRUNCATE TABLE sirene_sieges, sirene_unites_stage.');
  ```
- Volontairement absente de la migration des slugs (`2026_08_17_000002`) : un import à cheval sur un
  déploiement y laisserait des libellés, ce que `DEPLOY.md` traite en interdisant de déployer pendant
  un import.
  `sed -n 45,50p database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php` ; `sed -n 181,182p DEPLOY.md`
  ```
  * ⚠️ `sirene_unites_stage` est volontairement ABSENTE : elle est tronquée à chaque import et
  *    l'import y écrit désormais des slugs. …
  private const TABLES = ['vendeur_potentiels', 'sirene_entreprises'];
  ⚠️ **Ne pas déployer pendant un import SIRENE** — `sirene_unites_stage` est hors périmètre des
  migrations, un import à cheval laisserait des libellés dans la table finale.
  ```

## Q4 — Lecteurs

- Un seul : la même commande, qui calcule ses statistiques, construit `sirene_entreprises` par
  `INSERT … SELECT … FROM sirene_unites_stage u LEFT JOIN sirene_sieges s` (toutes les lignes finales
  viennent d'elle) et la recompte à la fin. Aucune page, aucune prop, aucun cache, aucune tuile Admin,
  aucun test (inventaire de Q3).
  `sed -n '271p;297p;304,305p;313,314p;320,321p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  $staging = DB::table('sirene_sieges')->count() + DB::table('sirene_unites_stage')->count();
  DB::statement('ANALYZE TABLE sirene_unites_stage');
  DB::statement(" INSERT INTO sirene_entreprises (   SELECT u.siren, u.raison_sociale, u.sigle, u.categorie_juridique, u.forme_juridique,
  FROM sirene_unites_stage u   LEFT JOIN sirene_sieges s ON s.siren = u.siren
  ```

## Q5 — Fraîcheur

- Aucune tâche planifiée ; vidée au début de chaque passe 2, conservée ensuite par conception (Q3).
  Aucun cache.

## Q6 — Historique

- Avant `0c48bcd` (2026-08-17 à 13:24:54 UTC), la famille y était écrite en libellé ; depuis, en slug
  (`sirene_entreprises.md`, Q6). La table n'a jamais été migrée (absente de `2026_08_17_000002`, Q3).
  La migration n'a qu'une version (Q1).

## Q7 — Mesures de prod

- Prod (2026-10-20) : 0 ligne, 0.02 Mo, toutes les colonnes à 0 (Q1). Dev : 0 ligne (Q1).
- Non mesurés en prod : date de création, compteur et statistiques InnoDB (SM2), schéma (SM3).

## Q8 — Fiabilité

- **Vide en prod comme en dev, alors que le code la garde pleine entre deux imports.** La
  construction du 2026-08-17 l'a remplie : les 4318205 lignes de `sirene_entreprises` ne viennent que
  d'elle (Q4), dans la base où l'import a tourné ; aucun code ne la vide ensuite (Q3). Mêmes deux
  causes possibles que `sirene_sieges` (Q8) : import fait ailleurs puis table finale copiée en prod,
  ou import fait en prod puis table vidée à la main ; la copie de prod restaurée en dev la portait déjà
  vide (supposé : copie complète). SM2 tranche en partie, plus finement que pour `sirene_sieges` : la
  passe 2 vide cette table juste avant de prendre l'heure d'`imported_at` (l. 120, puis l. 164) ; en
  prod, une date de création vers 12:50 UTC le 2026-08-17 (déploiement du module, avant l'import)
  dirait l'import fait ailleurs ; vers 14:08 UTC, l'import fait en prod et une table vidée sans
  `TRUNCATE` ; après 14:08 UTC, un vidage par `TRUNCATE` après coup (supposé dans les trois cas : un
  `TRUNCATE` redate la table). Le reste est à demander à l'utilisateur (règle 9).
  (Corrigé par la prod : table créée en prod le 2026-08-17 à 12:52:49 UTC, avant l'import, jamais
  redatée ; statistiques recalculées à 0 ligne le 2026-08-17 à 14:38:34 UTC, après l'`imported_at`
  de 14:08:05. Lecture retenue : import en prod, table vidée sans `TRUNCATE` vers 14:38 UTC, à la
  même seconde que `sirene_sieges` (supposé : `DELETE` à la main ; la passe 2 vide la table avant
  `imported_at`, pas après). Section « Mesures de production du 2026-10-25 ».)
  `sed -n '/^SM5.TOTAL/p' $S` (colonne 3, lignes de la table finale) ; `sed -n '120p;164p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  SM5	TOTAL	4318205	…
              DB::table('sirene_unites_stage')->truncate();
          $now      = now();
  ```

## Q9 — Conséquences

- Aucune à l'écran : table de transit, sans lecteur hors de l'import.
- Latent : sans elle, reconstruire `sirene_entreprises` sur un autre périmètre impose de relire le
  fichier des unités légales (29922486 lignes selon le commentaire de la commande) ; sans effet tant
  qu'aucun import n'est relancé.
  `sed -n 15,16p app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
   * Lit le fichier stock SIRENE `StockUniteLegale` (INSEE, ~1 Go zippé, 29 922 486
   * lignes) et construit la table `sirene_entreprises`, en récupérant l'adresse du
  ```

## Mesures de prod manquantes

Mesures regroupées pour le groupe dans une seule requête (SM1 à SM12, fichier de travail de la
fusion, sortie de dev `$S`) ; celles qui portent sur cette table :

- **SM1** — compte de la table (et ouverture de la table avant la lecture du dictionnaire).
- **SM2** — date de création et statistiques InnoDB en prod : avant l'import (jamais remplie en
  prod), vers 14:08 UTC (vidée sans `TRUNCATE`) ou après (vidée par `TRUNCATE`) ?
- **SM3** — schéma de prod (empreinte des colonnes, index) identique à la dev ?

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-sirene.sql`, sortie
`database/audit/complement-divers-sirene-prod.txt`, lancée le 2026-10-25 de 19:43:44 à 19:44:42 UTC
(20:43 Paris). Règle 8 : aucune tâche ni page n'écrit cette table (Q3).

- Vide (SM1) : 0 ligne.
- Dates (SM2) : créée le 2026-08-17 à 12:52:49 UTC (dev : 15:12:00, restauration) ; sans compteur ;
  statistiques InnoDB recalculées à 0 ligne le 2026-08-17 à 14:38:34 UTC, après l'`imported_at` de
  14:08:05 de `sirene_entreprises` : vidée sans `TRUNCATE` après l'import (Q8, corrigé).
- Schéma (SM3a, SM3b) : 18 colonnes, empreinte 330055403, clé primaire `siren` : égal à la dev.
- Migration (SM4) : `2026_08_14_000003_create_sirene_unites_stage_table`, lot 29.

## Réponses de l'utilisateur du 2026-10-26

- Lieu de l'import et vidage des tables de transit (règle 9) : « je ne sais plus mais je teste
  toujours en local puis je mets en production ». Le vidage vers 14:38 UTC (mesure de prod) reste
  sans auteur connu.

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : aucune tâche n'écrit la table.

- Identifiants InnoDB (SM13) : `sirene_entreprises` 1435, `sirene_sieges` 1436, `sirene_unites_stage`
  1437 : vidée par `TRUNCATE` après la construction de `sirene_entreprises`, qu'aucun code ne fait
  (corrige « sans `TRUNCATE` » de Q8 et des mesures du 2026-10-25).

## Q10 — Aucun chantier

Aucun chantier ne s'impose, pour les mêmes raisons que `sirene_sieges` : table vide en prod (0 ligne, 0.02 Mo, SM1 et SM2), écrite et lue par la seule passe 2, lancée à la main (`git grep -l -e sirene_unites_stage -- app routes bootstrap resources/js config database ':!database/audit'` → `ImportSireneUnitesLegalesCommand.php`, sa migration `2026_08_14_000003` et la migration des slugs, qui l'exclut exprès ; `grep -c -E 'sirene:import|naf:recompute' bootstrap/app.php` → `0`), sans cache, ni tuile, ni page, ni test (`git grep -l -i -E "sirene_sieges|sirene_unites_stage" -- tests resources/js database/seeders database/factories app/Services app/Http app/Repository config routes` → rien). Sa seule contrainte de déploiement est déjà écrite : ne pas déployer pendant un import, la migration des slugs ne la couvrant pas (`sed -n 181,182p DEPLOY.md` → « ⚠️ **Ne pas déployer pendant un import SIRENE** — `sirene_unites_stage` est hors périmètre des / migrations, un import à cheval laisserait des libellés dans la table finale. »). La garder pleine entre deux imports, si R64 le décide, ajoute sa place à celle de `sirene_sieges` (environ 2 Go pour les deux, `ImportSireneUnitesLegalesCommand.php:267-268`).


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Fiabilité (1) : « après l'import : vidée après coup sans `TRUNCATE` (supposé : à la main) ».** Même supposé démenti que pour `sirene_sieges` (erreur 2 de cette table : en dev, une table vidée par `TRUNCATE` garde sa date de création). Ici la contradiction est aussi interne au code et aux preuves : la passe 2 vide cette table par `TRUNCATE` quelques instants avant de prendre l'heure d'`imported_at` ; si un `TRUNCATE` redatait la table, l'import du 2026-08-17 l'aurait datée de 14:08 UTC environ, pas de 12:52:49 UTC. Les preuves l'avaient écrit (Q8 : une date vers 12:50 UTC « dirait l'import fait ailleurs »), puis retiennent « import en prod, table vidée sans `TRUNCATE` » sans lever la contradiction. `sed -n '118,121p;164p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `if (! $dryRun && ! $resume) {` · `$this->warn('Vidage de la table de staging sirene_unites_stage…');` · `DB::table('sirene_unites_stage')->truncate();` · `}` · `$now      = now();` ; `grep -n '^SM2.sirene_unites_stage' database/audit/complement-divers-sirene-prod.txt` → `SM2 sirene_unites_stage 2026-08-17 12:52:49 NULL 0.02 2026-08-17 14:38:34 0` ; `sed -n 150,153p database/audit/preuves/sirene_unites_stage.md` → « passe 2 vide cette table juste avant de prendre l'heure d'`imported_at` (l. 120, puis l. 164) ; en / prod, une date de création vers 12:50 UTC le 2026-08-17 (déploiement du module, avant l'import) / dirait l'import fait ailleurs ; vers 14:08 UTC, l'import fait en prod et une table vidée sans / `TRUNCATE` ; … » ; `sed -n 157p database/audit/preuves/sirene_unites_stage.md` → « de 14:08:05. Lecture retenue : import en prod, table vidée sans `TRUNCATE` vers 14:38 UTC, à la ». Juste : « vidée après la construction de `sirene_entreprises`, au plus tard le 2026-08-17 à 14:38:34 UTC, à la même seconde que `sirene_sieges` ; par `TRUNCATE` ou par `DELETE`, non établi ». Le supposé de dev des preuves (Q1, l. 40 : « un `TRUNCATE` l'aurait redatée ») tombe de même ; sa conclusion tient par l'identifiant (2276, à sa place de la restauration). Même mesure SM13 que `sirene_sieges`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### sirene_unites_stage$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Fiabilité (1) : vidée par `TRUNCATE` après la construction, mesure SM13 du 2026-10-26).

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés A et B (gardés hors dépôt) qui portent sur cette table ; chaque fait d'un
seul relevé n'est gardé que reprouvé par la commande citée à la question indiquée.

1. Écart A/B tranché : A, Q4, lignes `ImportSireneUnitesLegalesCommand.php:119, 120, 271, 275, 297,
   320, 347` / B, Q3, `:120, :271, :297, :320, :347` et la migration `:26, :30, :54` → les deux justes,
   A comptait aussi les messages ; retenu l'inventaire complet de Q3, code et messages séparés. Q3 :
   `git grep -n -e 'sirene_unites_stage' -- app routes resources/js bootstrap config database tests ':!database/audit' | cut -c1-150` (sortie complète en Q3).
2. Fait d'un seul relevé, reprouvé : B, Q1, garde d'existence de la migration. Q1 : `sed -n 22,32p …2026_08_14_000003_create_sirene_unites_stage_table.php` → `if ($this->tableExists('sirene_unites_stage')) {` `return;`.
3. Fait d'un seul relevé, reprouvé : B, Q3, lots dédoublonnés par SIREN. Q3 : `sed -n '…197p…' …ImportSireneUnitesLegalesCommand.php` → `$batch[$siren] = [`.
4. Précision de la fusion, sans écart entre A et B : l'ordre vidage puis heure d'import (l. 120 puis
   l. 164) rend la date de création de prod plus parlante pour cette table que pour `sirene_sieges`
   (Q8). Q8 : `sed -n '120p;164p' …ImportSireneUnitesLegalesCommand.php`.
