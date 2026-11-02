# sirene_sieges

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

- 8 colonnes, clé primaire `siren` seule, aucun index secondaire, pas de compteur ; créée par la
  migration `2026_08_14_000001`, sous garde d'existence, avec `sirene_entreprises` (lot 29 en dev).
  `echo "SELECT table_name, COUNT(*), GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name IN ('sirene_entreprises', 'sirene_sieges', 'sirene_unites_stage', 'public_contracts') GROUP BY table_name ORDER BY table_name;" | $DB` (ligne de la table) ;
  `sed -n '/^SM3b.sirene_sieges/p' $S` ; `sed -n '88,92p;109p' database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php` ;
  `echo "SELECT id, migration, batch FROM migrations WHERE migration LIKE '2026\_08\_1%' ORDER BY id;" | $DB`
  ```
  sirene_sieges	8	siren char(9) NN | siret char(14) | adresse varchar(200) | code_postal varchar(10) | ville varchar(120) | code_commune char(5) | departement varchar(3) | enseigne varchar(150)
  SM3b	sirene_sieges	PRIMARY!(siren)
  if (! $this->tableExists('sirene_sieges')) {   Schema::create('sirene_sieges', function (Blueprint $table) {   // Staging : alimentée par sirene:import-etablissements, lue par lookup
  Schema::dropIfExists('sirene_sieges');
  68	2026_08_14_000001_create_sirene_entreprises_table	29
  ```
- Migration jamais modifiée depuis `d52e0a0` (2026-08-14) pour cette table : `5d996dc` ne change que
  des commentaires (`sirene_entreprises.md`, Q1).
- Dev : table recréée le 2026-08-17 à 15:12:00 par la restauration, dans la même seconde que
  `sirene_unites_stage` et `users` ; 0 ligne ; statistiques InnoDB à 0 ligne, datées du même instant ;
  rien ne l'a écrite en dev depuis (supposé : un vidage par `TRUNCATE` l'aurait redatée, comme une
  opération de structure, non rejoué : il faudrait écrire).
  `sed -n '/^SM1.sirene_sieges/p;/^SM2.sirene_sieges/p' $S`
  ```
  SM1	sirene_sieges	NULL	NULL	0
  SM2	sirene_sieges	2026-08-17 15:12:00	NULL	0.02	2026-08-17 15:12:00	0
  ```
- Prod : 0 ligne, 0.02 Mo (une page vide), mêmes colonnes ; date de création et statistiques non
  mesurées (SM2).
  `grep -n '^sirene_sieges' $R`
  ```
  34:sirene_sieges	{"lignes":0,"taille_mo":0.02,"colonnes":{"siren":0,"siret":0,"adresse":0,"code_postal":0,"ville":0,"code_commune":0,"departement":0,"enseigne":0},"dates":{}}
  ```

## Q2 — Modèle

- Aucun modèle Eloquent.
  `ls app/Models | grep -i -E 'sirene|contract|siege|unite'`
  ```
  PublicContract.php
  ```

## Q3 — Écrivains

Inventaire des écrivains et des lecteurs :
`git grep -n -e 'sirene_sieges' -- app routes resources/js bootstrap config database tests ':!database/audit' | cut -c1-150`
```
app/Console/Commands/ImportSireneEtablissementsCommand.php:14: * staging `sirene_sieges`.
app/Console/Commands/ImportSireneEtablissementsCommand.php:74:            $this->warn('Vidage de la table de staging sirene_sieges…');
app/Console/Commands/ImportSireneEtablissementsCommand.php:75:            DB::table('sirene_sieges')->truncate();
app/Console/Commands/ImportSireneEtablissementsCommand.php:157:                    DB::table('sirene_sieges')->insertOrIgnore($batch);
app/Console/Commands/ImportSireneEtablissementsCommand.php:169:            DB::table('sirene_sieges')->insertOrIgnore($batch);
app/Console/Commands/ImportSireneEtablissementsCommand.php:190:            // La passe 2 y fait une jointure (`LEFT JOIN sirene_sieges`) dont le plan
app/Console/Commands/ImportSireneEtablissementsCommand.php:195:            DB::statement('ANALYZE TABLE sirene_sieges');
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:96:        $sieges = DB::table('sirene_sieges')->count();
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:98:            $this->warn('⚠️  La table sirene_sieges est vide : les entreprises seront
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:271:            $staging = DB::table('sirene_sieges')->count() + DB::table('sirene_unites_st
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:275:            $this->line('Pour récupérer l\'espace : TRUNCATE TABLE sirene_sieges, sire
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:285:     * C'était la première version : sur `sirene_sieges` (15 M de lignes, 1,4 Go, pour
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:298:        DB::statement('ANALYZE TABLE sirene_sieges');
app/Console/Commands/ImportSireneUnitesLegalesCommand.php:321:            LEFT JOIN sirene_sieges s ON s.siren = u.siren
database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php:22: * Deux tables : `sirene_entreprises` (lue par les pages) et `sirene_sieg
database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php:90:        if (! $this->tableExists('sirene_sieges')) {
database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php:91:            Schema::create('sirene_sieges', function (Blueprint $table) {
database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php:109:        Schema::dropIfExists('sirene_sieges');
database/migrations/2026_08_14_000003_create_sirene_unites_stage_table.php:13: * requêtes dépassait 50 s sur `sirene_sieges` (15 M de lignes, 1,4 Go
```
Écrivains : `ImportSireneEtablissementsCommand.php:75` (vidage), `:157` et `:169` (insertion), `:195`
(statistiques) ; migration `2026_08_14_000001:91` (création) et `:109` (retrait au `down()`). Lecteurs :
`ImportSireneUnitesLegalesCommand.php:96`, `:271`, `:298`, `:321` (Q4). Les autres lignes sont des
commentaires ou des messages ; aucune route, aucun front, aucune tâche planifiée, aucun test.

- W1 — `sirene:import-etablissements` (passe 1 de l'import SIRENE), lancée à la main : aucune tâche
  de `bootstrap/app.php` ne lance un import SIRENE. Sauf `--dry-run` et `--resume`, elle vide la table,
  lit `StockEtablissement*.zip` en flux, ne garde que la ligne `etablissementSiege = true` de chaque
  SIREN, quel que soit l'état du siège, et l'écrit par `insertOrIgnore` en lots de 2000 (un SIREN
  déjà présent garde son premier siège, clé primaire) ; `ANALYZE` en fin. Le code département est
  tiré du code commune (3 caractères pour 97 et 98, `sirene_entreprises.md`, Q8 (5)).
  `grep -c -E 'sirene:import|naf:recompute' bootstrap/app.php` ;
  `sed -n '12,13p;16,19p;43p;73,76p;123p;155,158p;168,170p;195p' app/Console/Commands/ImportSireneEtablissementsCommand.php`
  ```
  0
   * Lit le fichier stock SIRENE `StockEtablissement` (INSEE, ~2,9 Go zippé, ~40 M de lignes) et n'en retient que les SIÈGES (un seul par SIREN), dans la table de
   * ⚠️ Le siège est retenu QUEL QUE SOIT son état administratif. … Filtrer ici sur l'état de l'ÉTABLISSEMENT privait 943 876 entreprises actives (21,9 %) de leur adresse
      private const BATCH_SIZE    = 2000;
          if (! $dryRun && ! $resume) { $this->warn('Vidage de la table de staging sirene_sieges…'); DB::table('sirene_sieges')->truncate();
              if (($row[$idx['etablissementSiege']] ?? '') !== 'true') {
                      DB::table('sirene_sieges')->insertOrIgnore($batch);   (lot de 2000, puis le reste en fin de fichier)
              DB::statement('ANALYZE TABLE sirene_sieges');
  ```
- Aucun code ne la vide après usage : la passe 2 la garde exprès, « pour reconstruire
  `sirene_entreprises` sur un autre périmètre en quelques minutes, sans refaire la passe des 44 M de
  lignes d'établissements », et n'affiche la commande de vidage qu'en message.
  `sed -n '267,275p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  // Les deux tables de staging sont CONSERVÉES volontairement. Les garder coûte
  // ~2 Go, mais permet de reconstruire `sirene_entreprises` sur un autre périmètre
  // (`--perimetre=morales`) en quelques minutes, sans refaire la passe des 44 M de
  // lignes d'établissements. Les purger n'est intéressant qu'entre deux millésimes.
  $this->line('Pour récupérer l\'espace : TRUNCATE TABLE sirene_sieges, sirene_unites_stage.');
  ```

## Q4 — Lecteurs

- Un seul : `sirene:import-unites-legales` (passe 2), qui compte la table au départ (garde : vide,
  l'import continue sans adresse en mode non interactif, `sirene_entreprises.md`, Q3), calcule ses
  statistiques, la joint par `LEFT JOIN` pour l'adresse, le code commune et le département de chaque
  entreprise, et la recompte à la fin. Aucune page, aucune prop, aucun cache, aucune tuile Admin,
  aucun test (inventaire de Q3).
  `sed -n '96,98p;271p;298p;318,321p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  $sieges = DB::table('sirene_sieges')->count();   if ($sieges === 0) {   $this->warn('⚠️  La table sirene_sieges est vide : les entreprises seront importées SANS adresse');
  $staging = DB::table('sirene_sieges')->count() + DB::table('sirene_unites_stage')->count();
  DB::statement('ANALYZE TABLE sirene_sieges');
  s.siret, s.adresse, s.code_postal, s.ville, s.code_commune, s.departement, s.enseigne, … FROM sirene_unites_stage u LEFT JOIN sirene_sieges s ON s.siren = u.siren
  ```

## Q5 — Fraîcheur

- Aucune tâche planifiée. Remplie par la passe 1, conservée ensuite par conception, vidée seulement
  au début de la passe 1 suivante ou à la main (Q3). Aucun cache.

## Q6 — Historique

- Écrivain et migration n'ont qu'une version (`d52e0a0`, 2026-08-14). Le filtre sur l'état de
  l'établissement, qui privait 943876 sociétés de leur adresse, n'est dans aucune version commitée :
  le message de `d52e0a0` le dit retiré avant le commit, et seules les données locales d'alors en
  portaient la trace.
  `git log --format='%h %ad %s' --date=iso --follow -- app/Console/Commands/ImportSireneEtablissementsCommand.php | cut -c1-90` ;
  `git show -s --format=%B d52e0a0 | grep -E 'privait|943|réimport|données locales'`
  ```
  d52e0a0 2026-08-14 17:23:12 +0200 feat(entreprises-actives): nouveau module — le marché
  ⚠️ Le filtre sur l'état de l'établissement siège a été retiré après coup : il privait
  943 876 entreprises actives (21,9 %) de leur adresse, donc du filtre géographique.
  Le correctif est dans le code ; les données locales viennent de l'import fautif, le
  réimport en production sera complet.
  ```

## Q7 — Mesures de prod

- Prod (2026-10-20) : 0 ligne, 0.02 Mo, toutes les colonnes à 0 (Q1). Dev : 0 ligne (Q1).
- Non mesurés en prod : date de création, compteur et statistiques InnoDB (SM2), schéma (SM3).

## Q8 — Fiabilité

- **Vide en prod comme en dev, alors que le code la garde pleine entre deux imports.** L'import qui
  a construit `sirene_entreprises` a bien eu ses sièges : 4317437 de ses 4318205 lignes ont un
  département, qui ne vient que de cette table (`LEFT JOIN`, Q4), dans la base où l'import a tourné.
  Rien dans le code ne la vide ensuite (Q3). Deux causes possibles, non départagées : (a) la table
  finale a été construite ailleurs (poste local) puis copiée en prod, et cette table n'y a jamais
  rien reçu ; (b) l'import a tourné en prod le 2026-08-17 (supposé le plus probable,
  `sirene_entreprises.md`, Q6), puis la table a été vidée à la main, comme le propose le message de
  l'import. La copie de prod restaurée en dev vers 15:00 UTC le même jour la portait déjà vide
  (supposé : copie complète, la restauration a pu ne pas charger ses lignes). SM2 tranche en partie :
  une date de création en prod du déploiement du 2026-08-17 vers 12:50 UTC (avant l'import) pointe
  vers (a) ; une date postérieure à 14:08 UTC, vers un vidage après coup, donc (b) (supposé : un
  `TRUNCATE` redate la table). Le reste est à demander à l'utilisateur (règle 9).
  (Corrigé par la prod : table créée en prod le 2026-08-17 à 12:52:48 UTC, avant l'import, et jamais
  redatée ; ses statistiques ont été recalculées à 0 ligne le 2026-08-17 à 14:38:34 UTC, après
  l'`imported_at` de 14:08:05, à la même seconde que `sirene_unites_stage`. Lecture retenue : import
  en prod, puis les deux tables vidées sans `TRUNCATE` vers 14:38 UTC (supposé : `DELETE` à la main,
  aucun code ne le fait). Section « Mesures de production du 2026-10-25 ».)
  `grep -n '^sirene_entreprises' $R | grep -o -E '"departement":[0-9]+'` ; `sed -n 318p app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  "departement":4317437
  s.siret, s.adresse, s.code_postal, s.ville, s.code_commune, s.departement, s.enseigne,
  ```

## Q9 — Conséquences

- Rien de visible : aucune page ne la lit.
- Latent : la raison d'être de la table, reconstruire `sirene_entreprises` sur un autre périmètre
  sans relire les établissements (44 M de lignes selon le commentaire de la passe 2, « ~40 M » selon
  celui de la passe 1), n'est pas disponible en prod ; et une passe 2 lancée seule en mode non
  interactif reconstruirait `sirene_entreprises` sans aucune adresse, donc sans département ni filtre
  géographique (Q4 ; `sirene_entreprises.md`, Q3).

## Mesures de prod manquantes

Mesures regroupées pour le groupe dans une seule requête (SM1 à SM12, fichier de travail de la
fusion, sortie de dev `$S`) ; celles qui portent sur cette table :

- **SM1** — compte de la table (et ouverture de la table avant la lecture du dictionnaire).
- **SM2** — date de création et statistiques InnoDB en prod : jamais remplie en prod (date du
  déploiement du 2026-08-17, avant l'import) ou vidée après l'import (date postérieure à 14:08 UTC) ?
- **SM3** — schéma de prod (empreinte des colonnes, index) identique à la dev ?

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-sirene.sql`, sortie
`database/audit/complement-divers-sirene-prod.txt`, lancée le 2026-10-25 de 19:43:44 à 19:44:42 UTC
(20:43 Paris). Règle 8 : aucune tâche ni page n'écrit cette table (Q3).

- Vide (SM1) : 0 ligne.
- Dates (SM2) : créée le 2026-08-17 à 12:52:48 UTC (dev : 15:12:00, date de la restauration) ;
  clé primaire `siren`, sans compteur ; statistiques InnoDB recalculées à 0 ligne le 2026-08-17 à
  14:38:34 UTC, à la même seconde que `sirene_unites_stage` : la table a eu des lignes, retirées
  vers 14:38 UTC sans `TRUNCATE` (Q8, corrigé).
- Schéma (SM3a, SM3b) : 8 colonnes, empreinte 238912194, clé primaire `siren` : égal à la dev.
- Migration (SM4) : inscrite au lot 29 avec la table finale.

## Réponses de l'utilisateur du 2026-10-26

- Lieu de l'import et vidage des tables de transit (règle 9) : « je ne sais plus mais je teste
  toujours en local puis je mets en production ». Le vidage vers 14:38 UTC (mesure de prod) reste
  sans auteur connu.

## Mesures de production du 2026-10-26 (relecture)

Requête `database/audit/complement-divers-relecture.sql`, demandée par la relecture neutre, sortie
`database/audit/complement-divers-relecture-prod.txt`, lancée le 2026-10-26 vers 09:38 UTC (10:38
Paris, un lundi), en lecture seule, avec l'accord de l'utilisateur. Règle 8 : aucune tâche n'écrit la table.

- Identifiants InnoDB (SM13) : `sirene_entreprises` 1435, `sirene_sieges` 1436, `sirene_unites_stage`
  1437 ; un `TRUNCATE` donne un nouvel identifiant sans changer la date de création. Les deux tables
  de transit ont donc été vidées par `TRUNCATE` après la dernière recréation de `sirene_entreprises`,
  celle de la passe 2 (l. 301) : le vidage de 14:38:34 UTC est un `TRUNCATE` postérieur à la
  construction, qu'aucun code ne fait (corrige « sans `TRUNCATE` » de Q8 et des mesures du 2026-10-25).

## Q10 — Aucun chantier

Aucun chantier ne s'impose : la table est vide en prod (0 ligne, 0.02 Mo, SM1 et SM2 de `complement-divers-sirene-prod.txt`) et n'a ni lecteur ni écrivain hors des deux passes de l'import, lancées à la main (`git grep -l -e sirene_sieges -- app routes bootstrap resources/js config database ':!database/audit'` → les deux commandes d'import et deux migrations ; `grep -c -E 'sirene:import|naf:recompute' bootstrap/app.php` → `0`). Aucun cache, aucune tuile Admin, aucun test, aucun seeder ni fabrique, aucune page ne la lit (`git grep -l -i -E "sirene_sieges|sirene_unites_stage" -- tests resources/js database/seeders database/factories app/Services app/Http app/Repository config routes` → rien) ; `deploy.sh` ne la nomme pas (lu avec l'outil Read). Ce qui reste à décider porte sur le code de l'import, non sur la table (R64) : la vider après usage, ou la garder pleine comme le code le promet, et la garde de la passe 2. Si la décision est de garder les deux tables pleines entre deux imports, leur place devient un préalable du réimport R62 : environ 2 Go selon le code, dont 1,4 Go pour celle-ci (`sed -n '267,268p;285p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → « Les garder coûte / ~2 Go » · « sur `sirene_sieges` (15 M de lignes, 1,4 Go, pour un »). Aucune sauvegarde n'est à prévoir pour elle : elle se reconstruit depuis le fichier de l'INSEE par la passe 1.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Écrite par : « aucun code ne la vide ».** La passe 1 la vide elle-même à son départ, par `TRUNCATE` (hors `--dry-run` et `--resume`), et le `down()` de sa migration la supprime ; les preuves écrivent « aucun code ne la vide après usage ». `git grep -n -e "sirene_sieges')->truncate" -e "dropIfExists('sirene_sieges')" -- app database/migrations` → `app/Console/Commands/ImportSireneEtablissementsCommand.php:75: DB::table('sirene_sieges')->truncate();` · `database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php:109: Schema::dropIfExists('sirene_sieges');` ; `sed -n 107p database/audit/preuves/sirene_sieges.md` → « - Aucun code ne la vide après usage : la passe 2 la garde exprès ». Correction : « aucun code ne la vide après usage (la passe 1 la vide à son départ) ».

2. **Fiabilité (1) : « sans `TRUNCATE` (la table n'a pas été redatée) ».** La déduction repose sur un supposé des preuves, « un `TRUNCATE` redate la table », que la dev dément et que le code contredit. En dev, `cache`, `cache_locks` et `sessions` portent un identifiant InnoDB postérieur à celui de la dernière table restaurée le 2026-08-17 (`vendeur_scores`, 15:12:09 UTC), mais gardent leur date de création de la restauration, et aucune migration ne les a touchées depuis leur création : une table recréée sans être redatée, trace d'un `TRUNCATE` (supposé : seul un `TRUNCATE` recrée une table sans changer sa date ; auteur inconnu). À l'inverse, une opération sur les index change la date sans changer l'identifiant (`sirene_entreprises`, à sa place de la restauration, datée du 2026-08-18). De plus, la passe 1 vide cette table par `TRUNCATE` à son départ : si un `TRUNCATE` redatait la table, un import en prod l'aurait datée de ce départ, pas de 12:52:48 UTC. `SELECT 'SM13' mesure, i.TABLE_NAME, t.TABLE_ID, t.SPACE, i.CREATE_TIME FROM information_schema.INNODB_TABLES t JOIN information_schema.TABLES i ON t.NAME = CONCAT(i.TABLE_SCHEMA, '/', i.TABLE_NAME) WHERE i.TABLE_SCHEMA = DATABASE() ORDER BY t.TABLE_ID;` (dev, 2026-10-26) → `scan_histories 2272 1104 2026-08-17 15:08:12` · `sirene_entreprises 2274 1106 2026-08-18 14:40:07` · `sirene_sieges 2275 1107 2026-08-17 15:12:00` · `sirene_unites_stage 2276 1108 2026-08-17 15:12:00` · `users 2277 1109 2026-08-17 15:12:00` · `vendeur_scores 2279 1111 2026-08-17 15:12:09` · `cache 2281 1113 2026-08-17 15:07:23` · `cache_locks 2282 1114 2026-08-17 15:07:25` · `sessions 2283 1115 2026-08-17 15:08:12` ; `git grep -l -E "Schema::(table|create)\('(cache|cache_locks|sessions)'" -- database/migrations` → `database/migrations/0001_01_01_000000_create_users_table.php` · `database/migrations/0001_01_01_000001_create_cache_table.php` ; `sed -n 73,76p app/Console/Commands/ImportSireneEtablissementsCommand.php` → `if (! $dryRun && ! $resume) {` · `$this->warn('Vidage de la table de staging sirene_sieges…');` · `DB::table('sirene_sieges')->truncate();` · `}`. Juste : « vidée après la construction de `sirene_entreprises`, au plus tard le 2026-08-17 à 14:38:34 UTC ; par `TRUNCATE` ou par `DELETE`, non établi (supposé : deux `TRUNCATE`, ceux que propose le message de fin de la passe 2, `ImportSireneUnitesLegalesCommand.php:275`, expliquent mieux que deux `DELETE` de millions de lignes deux statistiques remises à 0 à la même seconde) ». Le supposé de dev des preuves (Q1, l. 37 : « un vidage par `TRUNCATE` l'aurait redatée ») tombe aussi ; sa conclusion tient par l'identifiant : 2275, à sa place de la restauration, donc aucune recréation en dev depuis. Mesure de prod plus bas.

3. **Fiabilité (1) : « 30 min après l'import de 14:08:05 ».** 14:08:05 n'est pas l'heure de l'import mais celle du début de la lecture du fichier par la passe 2 (`$now`, prise avant la boucle de lecture) ; la fin de l'import est inconnue, avant 14:38:34 UTC ; et l'heure est donnée sans fuseau (forme). `sed -n '164p;166p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `$now      = now();` · `while (($row = fgetcsv($handle['pipe'])) !== false) {`. Correction : « au plus 30 min après le début de la passe 2 (14:08:05 UTC) ».

4. **Fiabilité (1) : « Une passe 2 lancée seule reconstruirait `sirene_entreprises` sans adresse ».** En mode interactif, la passe 2 demande confirmation, « non » par défaut, et s'arrête ; elle ne construit sans adresse qu'en mode non interactif (`--no-interaction`, `-q`) ou sur un « oui ». Les preuves le disent (Q9 : « une passe 2 lancée seule en mode non interactif »). `sed -n 96,103p app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `$sieges = DB::table('sirene_sieges')->count();` · `if ($sieges === 0) {` … `if ($this->input->isInteractive() && ! $this->confirm('Continuer quand même ?', false)) {` · `return self::FAILURE;` ; `sed -n 1004,1005p vendor/symfony/console/Application.php` → `if (0 > $shellVerbosity || $input->hasParameterOption(['--no-interaction', '-n'], true)) {` · `$input->setInteractive(false);`. Correction : « une passe 2 lancée sans la passe 1, sans confirmation (mode non interactif), reconstruirait `sirene_entreprises` sans adresse ».

5. **(forme) Citation inexacte : « pour reconstruire en quelques minutes ».** Le code dit « permet de reconstruire `sirene_entreprises` sur un autre périmètre (`--perimetre=morales`) en quelques minutes ». `sed -n 267,269p app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `// Les deux tables de staging sont CONSERVÉES volontairement. Les garder coûte` · `// ~2 Go, mais permet de reconstruire `sirene_entreprises` sur un autre périmètre` · `// (`--perimetre=morales`) en quelques minutes, sans refaire la passe des 44 M de`. Correction : citer « reconstruire `sirene_entreprises` sur un autre périmètre […] en quelques minutes », ou retirer les guillemets.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### sirene_sieges$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Écrite par : la passe 1 vide la table par `TRUNCATE` à son départ, le `down()` la supprime).
2. Corrigée dans la fiche (Fiabilité (1) : vidée par `TRUNCATE` après la construction, mesure SM13 du 2026-10-26).
3. Corrigée dans la fiche (Fiabilité (1) : « au plus 30 min après le début de la lecture du fichier », heure en UTC).
4. Corrigée dans la fiche (Fiabilité (1) : « en mode non interactif »).
5. Corrigée dans la fiche (Fiabilité (1) : citation exacte du code).

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés A et B (gardés hors dépôt) qui portent sur cette table ; chaque fait d'un
seul relevé n'est gardé que reprouvé par la commande citée à la question indiquée.

1. Écart A/B tranché : A, Q6, l'écrivain « a retiré dans le même commit le filtre sur l'état du
   siège » / B, Q6, le filtre « n'a jamais été commité » → retenu B : une seule version du fichier,
   sans filtre, dont le message dit le filtre retiré avant le commit. Q6 : `git log --format='%h %ad %s' --date=iso --follow -- app/Console/Commands/ImportSireneEtablissementsCommand.php | cut -c1-90` → une ligne, `d52e0a0`.
2. Écart A/B tranché : A, Q4, lignes `ImportSireneEtablissementsCommand.php:14, 74, 75, 157, 169,
   190, 195` et `ImportSireneUnitesLegalesCommand.php:96, 98, 271, 275, 285, 298, 321` / B, Q3, lignes
   `:75, :157, :169, :195` et `:96, :271, :298, :321`, plus la migration `:91`, `:109` → les deux
   justes, A comptait aussi commentaires et messages, B ne gardait que le code ; retenu l'inventaire
   complet de Q3, code et commentaires séparés. Q3 : `git grep -n -e 'sirene_sieges' -- app routes resources/js bootstrap config database tests ':!database/audit' | cut -c1-150` (sortie complète en Q3).
3. Fait d'un seul relevé, reprouvé : A, Q9, « il faut relire les 44 M de lignes d'établissements » →
   gardé comme chiffre du commentaire de la passe 2 (l. 269), que la passe 1 dit « ~40 M » (l. 12).
   Q3 : `sed -n '267,275p' …ImportSireneUnitesLegalesCommand.php` → `sans refaire la passe des 44 M de` ; `sed -n '12,13p;…' …ImportSireneEtablissementsCommand.php` → `~2,9 Go zippé, ~40 M de`.
4. Fait d'un seul relevé, reprouvé : A, Q1, statistiques à 0 ligne depuis la restauration, rien
   écrit en dev depuis → gardé, avec son supposé (un `TRUNCATE` redate la table). Q1 : `sed -n '/^SM2.sirene_sieges/p' $S` → `SM2 sirene_sieges 2026-08-17 15:12:00 NULL 0.02 2026-08-17 15:12:00 0`.
5. Fait d'un seul relevé, reprouvé : B, Q3, un SIREN déjà présent garde son premier siège
   (`insertOrIgnore` sur la clé primaire `siren`). Q1 : `sed -n '/^SM3b.sirene_sieges/p' $S` → `PRIMARY!(siren)` ; Q3 : ligne `:157`.
