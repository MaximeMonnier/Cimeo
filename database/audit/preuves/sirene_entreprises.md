# sirene_entreprises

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
valeurs renseignées, non nulles et non vides pour un texte, `mesures-base.sql` l. 4) ; `$C` =
`database/audit/complement-divers-prod.txt` (contenu du cache, commit `0f4e8a4`, 2026-10-25 à
10:36:25 UTC). Heures en UTC, sauf « Paris » (UTC+2 jusqu'au 2026-10-25 à 01:00 UTC, UTC+1
ensuite) ; le serveur de dev est en UTC (`@@system_time_zone`). Un chiffre de dev est marqué
« dev » ; la dev vient de la restauration de la prod du 2026-08-17 vers 15:00 UTC
(`bodacc_scan_jobs.md`, Q7). Aucune raison sociale ni aucun nom ne sort ici. Règle 8 : de 15:27 à
16:20 UTC, seules `admin:warm-status`, `dashboard:warm`, `analytics:warm` et `carte:warm` ont tourné
sur la dev, et aucune tâche n'écrit cette table (Q3).
`echo "SELECT command, COUNT(*), MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE ran_at >= '2026-10-25 14:00:00' GROUP BY command;" | $DB` (15:46 et 18:48)
```
admin:warm-status · dashboard:warm · analytics:warm · carte:warm   (et bodacc:reenrich-cession-naf à 15:10:56, avant)
```

## Q1 — Schéma

- 27 colonnes (dev) : `siren` `char(9)` obligatoire et unique ; trois booléens obligatoires à 0 par
  défaut (`est_employeur`, `economie_sociale`, `societe_mission`) ; `departement` `varchar(3)` ;
  `imported_at` `timestamp` ; aucune colonne de nomenclature NAF. Colonnes texte en
  `utf8mb4_unicode_ci`, qui ignore la casse et les accents dans toute comparaison (cause du défaut
  (3) de Q8).
  `echo "SELECT table_name, COUNT(*), GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sirene_entreprises' GROUP BY table_name;" | $DB` ;
  `echo "SELECT column_name, collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'sirene_entreprises' AND column_name IN ('famille', 'code_naf', 'departement', 'siren');" | $DB` ;
  `echo "SELECT _utf8mb4'Immobilier' = _utf8mb4'immobilier' COLLATE utf8mb4_unicode_ci casse, _utf8mb4'Hôtellerie' = _utf8mb4'hotellerie' COLLATE utf8mb4_unicode_ci accents;" | $DB`
  ```
  sirene_entreprises	27	id bigint unsigned NN | siren char(9) NN | raison_sociale varchar(200) | sigle varchar(60) | categorie_juridique char(4) | forme_juridique varchar(120) | code_naf varchar(8) | code_naf_25 varchar(8) | famille varchar(100) | date_creation date | tranche_effectif char(2) | effectif_approx int unsigned | annee_effectif smallint unsigned | categorie_entreprise char(3) | est_employeur tinyint(1) NN =0 | economie_sociale tinyint(1) NN =0 | societe_mission tinyint(1) NN =0 | nic_siege char(5) | date_derniere_maj date | siret char(14) | adresse varchar(200) | code_postal varchar(10) | ville varchar(120) | code_commune char(5) | departement varchar(3) | enseigne varchar(150) | imported_at timestamp
  code_naf utf8mb4_unicode_ci · departement utf8mb4_unicode_ci · famille utf8mb4_unicode_ci · siren utf8mb4_unicode_ci
  casse 1	accents 1
  ```
- 10 index : clé primaire, unique `siren`, et 8 index simples ou composés ; aucun ENUM ; aucune clé
  étrangère ne part de cette table ni n'y arrive ; compteur `AUTO_INCREMENT` 4325311 (dev).
  `echo "SELECT table_name, index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'sirene_entreprises' GROUP BY table_name, index_name, non_unique;" | $DB` ;
  `echo "SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND (table_name IN ('public_contracts','sirene_entreprises','sirene_sieges','sirene_unites_stage') OR referenced_table_name IN ('public_contracts','sirene_entreprises','sirene_sieges','sirene_unites_stage'));" | $DB` ;
  `echo "SELECT table_name, auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'sirene_entreprises';" | $DB`
  ```
  PRIMARY unique id · sirene_entreprises_siren_unique unique siren · sirene_ent_naf_idx code_naf · sirene_ent_effectif_idx effectif_approx
  sirene_ent_creation_idx date_creation · sirene_ent_raison_idx raison_sociale · sirene_ent_categorie_creation_idx categorie_entreprise,date_creation
  sirene_ent_dept_famille_idx departement,famille · sirene_ent_famille_dept_idx famille,departement · sirene_ent_famille_idx famille
  0
  sirene_entreprises	4325311
  ```
- Ids 1 à 4318205 sans trou, autant de lignes, un seul `imported_at` (dev) : une seule insertion en
  masse depuis le dernier vidage. Supposé pour les 7105 valeurs du compteur au-dessus du plus grand
  id : réservation par lots d'InnoDB pendant l'`INSERT … SELECT` de l'import (Q3), en mode
  `innodb_autoinc_lock_mode` = 2 (dev).
  `echo "SELECT COUNT(*), MIN(id), MAX(id), MIN(imported_at), MAX(imported_at) FROM sirene_entreprises;" | $DB` ;
  `echo "SELECT @@innodb_autoinc_lock_mode;" | $DB`
  ```
  4318205	1	4318205	2026-08-17 14:08:05	2026-08-17 14:08:05
  2
  ```
- Quatre migrations la touchent : création et index le 2026-08-14 (`d52e0a0`, puis `5d996dc`, qui ne
  change que des commentaires), contrôle du format NAF sans écriture (`2026_08_17_000001`) et
  traduction libellé → slug de `famille` (`2026_08_17_000002`, `0c48bcd` puis `dbc56ed`) ; lots 29
  et 30 en dev.
  `git log --format='%h %ad %s' --date=iso --name-only -- database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php database/migrations/2026_08_14_000004_optimize_sirene_entreprises_indexes.php database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php | cut -c1-110` ;
  `git show 5d996dc --format= -- database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php database/migrations/2026_08_14_000004_optimize_sirene_entreprises_indexes.php database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php | grep -E '^[-+][^-+]' | cut -c1-110` ;
  `echo "SELECT id, migration, batch FROM migrations WHERE migration LIKE '2026\_08\_1%' ORDER BY id;" | $DB`
  ```
  5d996dc 2026-09-22 10:00:17 +0200 chore(claude): rendre autonomes les commentaires …   (000001, 000004, 000002)
  dbc56ed 2026-08-18 11:26:15 +0200 fix(naf): les index de sirene_entreprises ne revenaient jamais apres un kill   (2026_08_17_000001, 000002)
  0c48bcd 2026-08-17 15:24:54 +0200 refactor(naf): format canonique pointe + slug stable …   (2026_08_17_000001, 000002)
  d52e0a0 2026-08-14 17:23:12 +0200 feat(entreprises-actives): nouveau module …   (2026_08_14_000001, 000004)
  - * Stratégie d'indexation (PATTERNS.md §6) :   + * Stratégie d'indexation :   (5 lignes remplacées, toutes de commentaire)
  68 2026_08_14_000001_create_sirene_entreprises_table 29 · 71 2026_08_14_000004_optimize_sirene_entreprises_indexes 29
  73 2026_08_17_000001_canonicalize_naf_code_format 30 · 74 2026_08_17_000002_migrate_famille_labels_to_slugs 30
  ```
- Les trois index de `famille` viennent en dernier dans la définition de la table, après
  `(categorie_entreprise, date_creation)`, que la migration 000004 a créé après eux : ils ont été
  retirés puis recréés depuis, sur la dev (par la migration 000002 ou par `naf:recompute-familles`,
  Q3 ; lequel, non établi).
  `echo "SHOW CREATE TABLE sirene_entreprises\G" | $DB | grep -E 'KEY'` ;
  `grep -n -E "index\(|addIndexIfMissing\(" database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php database/migrations/2026_08_14_000004_optimize_sirene_entreprises_indexes.php`
  ```
  … KEY `sirene_ent_raison_idx` (`raison_sociale`), KEY `sirene_ent_categorie_creation_idx` (`categorie_entreprise`,`date_creation`),
  KEY `sirene_ent_dept_famille_idx` (`departement`,`famille`), KEY `sirene_ent_famille_dept_idx` (`famille`,`departement`), KEY `sirene_ent_famille_idx` (`famille`)
  000001:83: index(['departement', 'famille'], 'sirene_ent_dept_famille_idx') · :84: index(['famille', 'departement'], …) · :85: naf · :86: effectif
  000004:57: creation_idx · :59: raison_idx · :60: famille_idx · :61: categorie_creation_idx
  ```
- Table de dev datée du 2026-08-18 à 14:40:07, statistiques de ses 10 index du 2026-08-18 à
  14:40:21, aucune depuis. Dans la restauration du 2026-08-17 (tables recréées dans l'ordre
  alphabétique), 3 min 48 s séparent `sessions` (15:08:12) de `sirene_sieges` (15:12:00), à la place
  de cette table, quand les autres s'enchaînent en quelques secondes ; son contenu est celui de la
  prod (même `imported_at`, mêmes comptes, Q7). Supposé : la table a été rechargée par la
  restauration, puis datée par une opération de structure du 2026-08-18 (index de famille, ligne
  précédente). Indice : `companies` porte en dev la date de sa migration d'ENUM (09:01:29 UTC le
  2026-08-20, commit `0ee6067` à 09:03:51 UTC ; `companies.md`, Q1, fait la même lecture).
  `echo "SELECT table_name, create_time, ROUND((data_length + index_length) / 1048576) mo FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE' AND (create_time BETWEEN '2026-08-17 15:07:00' AND '2026-08-17 15:13:00' OR create_time >= '2026-08-18') ORDER BY create_time, table_name;" | $DB` ;
  `echo "SELECT table_name, COUNT(DISTINCT index_name), MIN(last_update), MAX(last_update) FROM mysql.innodb_index_stats WHERE database_name = DATABASE() AND table_name = 'sirene_entreprises' GROUP BY table_name;" | $DB` ;
  `git log --format='%h %ad %s' --date=iso -- database/migrations/2026_08_20_000001_widen_companies_source_enum.php | cut -c1-100`
  ```
  public_contracts 2026-08-17 15:08:04 237 · rcs_changes_2025 / saved_searches / scan_histories / sessions 2026-08-17 15:08:12 0
  sirene_sieges / sirene_unites_stage / users 2026-08-17 15:12:00 0 · vendeur_scores 2026-08-17 15:12:09 406
  sirene_entreprises 2026-08-18 14:40:07 2140 · companies 2026-08-20 09:01:29 147 · vendeur_potentiels 2026-10-22 22:45:00 139
  sirene_entreprises	10	2026-08-18 14:40:21	2026-08-18 14:40:21
  0ee6067 2026-08-20 11:03:51 +0200 fix(companies): l'enum source refusait les valeurs de bodacc:sync-…
  ```
- Prod : mêmes 27 colonnes, dans le même ordre (`$R` l. 33) ; types, collation, index, compteur et
  date de création non mesurés (SM1 à SM3).

## Q2 — Modèle

- Aucun modèle Eloquent, par choix écrit : lecture par `DB::table` (`SireneRepository`), écriture par
  `DB::table` et SQL brut. Sans `$casts`, les booléens arrivent en entier et sont convertis à la main.
  `ls app/Models | grep -i -E 'sirene|contract|siege|unite'` ; `sed -n 21,22p app/Repository/SireneRepository.php` ;
  `grep -n -E '\(bool\)' app/Repository/SireneRepository.php`
  ```
  PublicContract.php
   * Comme `vendeur_potentiels`, elle n'a volontairement PAS de modèle Eloquent :
   * c'est une table de données de référence, lue via `DB::table`.
  119: 'economie_sociale' => (bool) …   120: 'societe_mission' => (bool) …   171: 'est_employeur' => (bool) …   172, 173 : idem
  ```
- Pas d'ENUM. Valeur hors vocabulaire : `famille` doit être un slug (`CLAUDE.md`, Données) ; 201936
  lignes de dev portent le libellé `Immobilier` (Q8 (3)).

## Q3 — Écrivains

Inventaire : `git grep -n -e 'sirene_entreprises' -- app routes resources/js bootstrap config database tests ':!database/audit' | grep -v -E '^\S+:[0-9]+:\s*(\*|//|/\*\*)' | cut -c1-140`
(écritures : `ImportSireneUnitesLegalesCommand.php:301, 305`, `RecomputeNafFamillesCommand.php:39`,
migrations `2026_08_14_000001:42`, `2026_08_14_000004:47`, `2026_08_17_000002:50, 92, 109` ; lectures :
`SireneRepository.php:148, 189, 357, 424, 440, 459`, `ImportSireneUnitesLegalesCommand.php:331`,
`2026_08_17_000001:123`).

- W1 — `sirene:import-unites-legales` (passe 2 de l'import), lancée à la main : aucune tâche de
  `bootstrap/app.php` ne lance un import SIRENE ni le reclassement NAF. Sauf `--dry-run` et
  `--resume`, elle vide `sirene_unites_stage`, purge les trois caches du module avant et après, lit
  `StockUniteLegale*.zip` (`storage/app/sirene/` ou `--zip`) et garde les unités actives (`A`),
  diffusibles (`O`), de catégorie juridique `5…` (périmètre `commerciales` par défaut), à SIREN de
  9 caractères. Puis elle reconstruit la table : `ANALYZE` du transit, `TRUNCATE`, un seul
  `INSERT … SELECT` de 26 colonnes depuis `sirene_unites_stage u LEFT JOIN sirene_sieges s`, avec
  `imported_at` = l'heure prise avant la lecture du fichier, la même pour toutes les lignes, puis
  `ANALYZE` et le compte des lignes sans département.
  `grep -c -E 'sirene:import|naf:recompute' bootstrap/app.php` ;
  `sed -n '53p;118,121p;128,130p;164p;177,192p;264p;297,301p;304,305p;319,322p;329,331p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  0
  'commerciales' => ['5'],
  if (! $dryRun && ! $resume) { … DB::table('sirene_unites_stage')->truncate();
  if (! $dryRun) { $repository->forgetCaches();
  $now      = now();
  if (($row[$idx['etatAdministratifUniteLegale']] ?? '') !== 'A') { … if (($row[$idx['statutDiffusionUniteLegale']] ?? '') !== 'O') {
  if ($prefixes !== null && ! in_array(substr($categorie, 0, 1), $prefixes, true)) { … if (strlen($siren) !== 9) {
  $repository->forgetCaches();
  DB::statement('ANALYZE TABLE sirene_unites_stage'); DB::statement('ANALYZE TABLE sirene_sieges'); … DB::table('sirene_entreprises')->truncate();
  INSERT INTO sirene_entreprises ( … ) SELECT … ? FROM sirene_unites_stage u LEFT JOIN sirene_sieges s ON s.siren = u.siren ", [$now->format('Y-m-d H:i:s')]);
  DB::statement('ANALYZE TABLE sirene_entreprises');   return (int) DB::table('sirene_entreprises')->whereNull('departement')->count();
  ```
- W1, valeurs écrites. `est_employeur` = valeur brute de `caractereEmployeurUniteLegale` comparée à
  `O`, sans `trim` (l'en-tête n'est contrôlé que pour 4 colonnes) ; `famille` =
  `NafService::familleSlug($naf)` sans millésime, donc préfixes de la NAF 2008 quel que soit le code ;
  `date_creation` acceptée de l'an 1800 à l'année suivant l'import ; `effectif_approx` =
  `TrancheEffectif::approxHeadcount()`, qui rend 0 pour `NN`, `00` et tout code inconnu. La colonne
  source `nomenclatureActivitePrincipaleUniteLegale` n'est lue que par l'API INSEE, jamais par
  l'import.
  `sed -n '152,154p;205p;211,213p;357p;376,381p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` ;
  `grep -n "MILLESIME_DEFAUT = " app/Services/NafService.php` ; `grep -n -A3 'public static function approxHeadcount' app/Support/TrancheEffectif.php` ; `grep -n -E "'NN' => 0|'00' => 0" app/Support/TrancheEffectif.php` ;
  `git grep -n -i -E 'nomenclatureActivite|Etranger|PaysEtranger' -- app/Console/Commands/ImportSireneUnitesLegalesCommand.php app/Console/Commands/ImportSireneEtablissementsCommand.php app/Services/NafService.php app/DTO`
  ```
  $idx = array_flip($header);   if (! $this->ensureColumns($idx, ['siren', 'etatAdministratifUniteLegale', 'categorieJuridiqueUniteLegale', 'statutDiffusionUniteLegale'])) {
  'famille'              => $this->famille($naf, $nafService),
  'est_employeur'        => ($row[$idx['caractereEmployeurUniteLegale']] ?? '') === 'O',   (idem economie_sociale, societe_mission)
  return $this->familleCache[$naf] ??= $nafService->familleSlug($naf);
  if ($value === null || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) { return null; } … return ($year >= 1800 && $year <= (int) date('Y') + 1) ? $value : null;
  28:    public const MILLESIME_DEFAUT = '2008';
  return self::HEADCOUNTS[trim((string) $tranche)] ?? 0;   26: 'NN' => 0,   27: '00' => 0,
  app/DTO/Insee/InseeDto.php:46:            activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,
  ```
- W1, garde sur l'adresse : si `sirene_sieges` est vide, la commande avertit, mais ne demande
  confirmation qu'en mode interactif ; lancée avec `--no-interaction` ou par un script, elle
  reconstruit toute la table sans adresse ni département.
  `sed -n 96,103p app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  $sieges = DB::table('sirene_sieges')->count();
  if ($sieges === 0) { $this->warn('⚠️  La table sirene_sieges est vide : les entreprises seront importées SANS adresse');
      if ($this->input->isInteractive() && ! $this->confirm('Continuer quand même ?', false)) { return self::FAILURE;
  ```
- W2 — `naf:recompute-familles`, à la main (`DEPLOY.md`, « Déploiement avec changement de classement
  NAF », étape 2) : retire les trois index de `famille`, réécrit `famille` par lots de 100000 là où
  elle est nulle ou diffère du calcul (même préfixes que W1, en SQL), recrée les index, purge
  `ENTREPRISES_ACTIVES_FAMILLES` et trois clés de la carte et du vendeur, pas les compteurs
  `carte.actives_count.*`. Sa comparaison passe par la collation de la colonne (Q1).
  `sed -n '38,41p;58p' app/Console/Commands/RecomputeNafFamillesCommand.php` ; `grep -n -E 'DROP INDEX|ADD INDEX|whereRaw' app/Console/Commands/RecomputeNafFamillesCommand.php` ; `sed -n 244,250p app/Console/Commands/RecomputeNafFamillesCommand.php` ; `sed -n 203,204p DEPLOY.md`
  ```
  'sirene_entreprises' => 'code_naf',   'vendeur_potentiels' => 'code_naf',   private const CHUNK = 100000;
  170: DB::statement("ALTER TABLE {$table} DROP INDEX {$nom}");   212: DB::statement("ALTER TABLE {$table} ADD INDEX {$nom} {$colonnes}");
  ->whereRaw("famille IS NULL OR famille <> ({$familleSql})")
  \App\Support\CacheKeys::ENTREPRISES_ACTIVES_FAMILLES, …CARTE_OPPORTUNITES, …CARTE_VENDEURS, …VENDEUR_FAMILLES,
  docker exec laravel-inertia-app-prod php artisan naf:recompute-familles --dry-run   ·   … naf:recompute-familles
  ```
- W3 — migration `2026_08_17_000002`, une fois par base (lot 30 en dev) : 19 traductions libellé →
  slug, chacune répétée par lots de 50000 tant qu'un lot entier a changé, index de famille retirés
  avant et recréés après. Seul `Immobilier` → `immobilier` ne diffère de son slug que par la casse ou
  les accents. La migration `2026_08_17_000001` ne fait que compter les codes NAF non pointés de
  cette table, et échoue s'il en reste.
  `sed -n '22,41p;50p;71p;146,158p' database/migrations/2026_08_17_000002_migrate_famille_labels_to_slugs.php` ; `sed -n '17p;22p;123,129p' database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php`
  ```
  'Restauration & CHR' => 'restauration_chr', … 'Immobilier' => 'immobilier', 'Tech & Numérique' => 'tech_numerique', … 'Autres / Non classé' => 'autres_non_classe',   (19 entrées)
  private const TABLES = ['vendeur_potentiels', 'sirene_entreprises'];   private const CHUNK = 50000;
  do { $touchees = DB::table($table)->where('famille', $avant)->limit(self::CHUNK)->update(['famille' => $apres]); } while ($touchees === self::CHUNK);
  $table === 'sirene_entreprises' ? $this->sansIndexFamille($ecrire) : $ecrire();
  * ⚠️ `sirene_entreprises` (4,3 M lignes) est DÉJÀ 100 % pointée : cette migration ne fait que …   $restantes = DB::table('sirene_entreprises') … ->count(); … throw new RuntimeException(
  ```
- W4 — schéma : migrations `2026_08_14_000001` (création) et `000004` (index). Aucun seeder, aucune
  fabrique ; le seul test des quatre tables du groupe est `DecpImportUidGuardTest`, sur
  `public_contracts`.
  `git grep -l -i -E 'sirene_entreprises|sirene_sieges|sirene_unites_stage|SireneRepository|entreprises-actives|EntreprisesActives|sirene:import|public_contracts|PublicContract|decp|has_public_contracts|computePublicContractsBonus|actives_count|MARKET_LAYER' -- tests database/seeders database/factories`
  ```
  tests/Feature/DecpImportUidGuardTest.php
  ```
- Déploiement : `deploy.sh` (lu avec l'outil Read) ne nomme aucune des quatre tables ; son étape 2
  arrête tous les conteneurs (un import en cours meurt avec eux) et son étape 3 recrée `app`. Dans
  `docker-compose.prod.yml`, seuls `public`, `storage/logs` et `storage/app/private` sont des
  volumes de `app` : les archives posées dans `storage/app/sirene/` et les fichiers de reprise
  `storage/app/sirene_*_progress.txt` (option `--resume`) disparaissent au déploiement suivant
  (supposé : non vu sur le serveur).
  `deploy.sh`, lignes 73 et 96 (outil Read) ; `grep -n -E 'volumes:|/var/www/' docker-compose.prod.yml | head -4` ;
  `grep -n 'PROGRESS_FILE = ' app/Console/Commands/ImportSireneUnitesLegalesCommand.php app/Console/Commands/ImportSireneEtablissementsCommand.php` ; `sed -n 108p app/Console/Commands/ImportSireneUnitesLegalesCommand.php`
  ```
  docker compose -f docker-compose.prod.yml --env-file .env --profile outils down 2>/dev/null || true
  docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate app db
  47: volumes:   48: - app_public:/var/www/public   49: - app_logs:/var/www/storage/logs   50: - app_private:/var/www/storage/app/private
  ImportSireneEtablissementsCommand.php:44: private const PROGRESS_FILE = 'sirene_etablissements_progress.txt';   ImportSireneUnitesLegalesCommand.php:49: private const PROGRESS_FILE = 'sirene_unites_legales_progress.txt';
  $progressPath = storage_path('app/' . self::PROGRESS_FILE);
  ```

## Q4 — Lecteurs

Inventaire : celui de Q3, et les appelants du dépôt :
`git grep -n -e 'sireneRepository->' -e 'repository->getEntreprise' -e 'repository->getDistinct' -e 'repository->getDerniere' -e 'repository->forgetCaches' -- app | cut -c1-140`
(`EntreprisesActivesController.php:47, 53, 54, 55, 72`, `CarteController.php:617, 1050`,
`ImportSireneUnitesLegalesCommand.php:129, 264` ; `VendeurController` et `RebuildVendeurPotentielsCommand`
appellent les méthodes homonymes de `VendeurRepository` : `grep -n -E 'Repository' app/Console/Commands/RebuildVendeurPotentielsCommand.php` → `VendeurRepository $repository`).

- L1 — `/entreprises-actives` (`EntreprisesActivesController::index`, Inertia
  `ModuleEntreprisesActives/Index`, sous le groupe `auth`) : prop `entreprises` (25 par page par
  défaut ; filtres famille, département avec `20` → `2A`/`2B`, préfixe NAF, catégorie avec la
  sentinelle `NC` → `IS NULL`, effectif, `creee_apres`, recherche ; tri par défaut `date_creation`
  décroissant, départagé par `id` ; total sans filtre en cache 24 h), `familles` (cache 24 h, chaque
  valeur repassée par `resolveFamille()`), `departements` (cache 24 h), `derniere_maj`
  (`imported_at` de la première ligne lue). Rechargements par `only: ['entreprises', 'filters']` ;
  phrase « Stock SIRENE importé le … » ; chaque ligne mène à `/entreprises-actives/{siren}`.
  `sed -n 46,56p app/Http/Controllers/ModuleEntreprisesActives/EntreprisesActivesController.php` ; `sed -n '386,387p;413p;423,430p;459p' app/Repository/SireneRepository.php` ;
  `grep -n -E "sortBy = |only: \[|Stock SIRENE|route\('entreprises-actives.show'" resources/js/pages/ModuleEntreprisesActives/Index.tsx` ; `grep -n -E "module_entreprises_actives|middleware\('auth'\)" routes/web.php`
  ```
  'entreprises' => $this->repository->getEntreprisesActives( $filters, (int) $request->input('per_page', 25), … 'familles' => … 'departements' => … 'derniere_maj' => …
  $sortBy = (string) ($filters['sort_by'] ?? 'date_creation');   $dir = strtolower((string) ($filters['sort_dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
  $query->orderBy($column, $dir)->orderBy('id', $dir);
  return Cache::remember(CacheKeys::ENTREPRISES_ACTIVES_FAMILLES, … ->groupBy('famille') … ->map(fn ($f) => $this->naf->resolveFamille((string) $f) ?? $f)
  $value = DB::table('sirene_entreprises')->value('imported_at');
  164: const sortBy = initialFilters.sort_by ?? 'date_creation';   208, 233: only: ['entreprises', 'filters'],   333: Stock SIRENE importé le{' '}   287: route('entreprises-actives.show', { siren })
  14: Route::middleware('auth')->group(function () {   71: require __DIR__.'/module_entreprises_actives.php';
  ```
- L2 — `/entreprises-actives/{siren}` (`show`, Inertia `ModuleEntreprisesActives/Detail`) : prop
  `entreprise` (toutes les colonnes, dont « Employeur : Oui/Non », « Dernière mise à jour INSEE » et
  « Stock SIRENE importé le ») et `presence` (`getPlatformPresence()`, qui lit `companies` non
  retirées, `vendeur_potentiels` et `listings`, pas cette table). Le lien vers `/entreprise/{siren}`
  n'est posé que sur `is_target` ou `in_companies`, tous deux issus d'une ligne `companies` non
  retirée : l'invariant de `CLAUDE.md` (Front) est tenu.
  `grep -n -E 'est_employeur|presence\.(is_target|in_companies)|entreprise\.show|date_derniere_maj|imported_at' resources/js/pages/ModuleEntreprisesActives/Detail.tsx` ;
  `grep -n -A22 'public function getPlatformPresence' app/Repository/CompanyRepository.php | grep -E 'DB::table|whereNull|in_companies|is_target'`
  ```
  162: {presence.is_target && (   164: href={route('entreprise.show', {   193: {presence.in_companies &&   197: href={route('entreprise.show', {
  282: value={e.est_employeur ? 'Oui' : 'Non'}   338: value={formatDateShort(e.date_derniere_maj)}   342: value={formatDateShort(e.imported_at)}
  787: $row = DB::table('companies')   789: ->whereNull('companies.deleted_at')   803: 'in_companies' => $row !== null,   805: 'is_target' => (bool) ($row->is_target ?? false),
  ```
- L3 — carte d'accueil `/`, source « Marché » (`MARKET_LAYER = 'actives'`) de la prop `tableData`
  (`Inertia::optional`, calculée au seul rechargement partiel `only: ['tableData']`) :
  `activesTable()` lit `getEntreprisesActives()` avec un tri par défaut à l'effectif décroissant (le
  commentaire écarte `date_creation desc` pour « 617 dates de création dans le FUTUR »), lien
  `/entreprises-actives/{siren}`, `2A`/`2B` rendus `20`.
  `grep -n -E "'tableData' =>|MARKET_LAYER = " app/Http/Controllers/CarteController.php` ; `sed -n '1037,1038p;1047,1050p;1066p;1133p' app/Http/Controllers/CarteController.php` ; `grep -n -E "only: \['tableData'\]|counts: 1" resources/js/pages/Carte.tsx`
  ```
  112: private const MARKET_LAYER = 'actives';   243: 'tableData' => Inertia::optional(fn () => $this->buildTableData($request)),
  //   – `date_creation desc` : **617 dates de création dans le FUTUR** (immatriculations à … date d'effet différée, max mesuré 24/07/2027) → ~40 pages …
  $sortKey = $o['sortKey'] ?? 'effectif_approx';   $sortDir = $o['sortKey'] === null ? 'desc' : $o['sortDir'];   $paginator = $this->sireneRepository->getEntreprisesActives(
  'url' => "/entreprises-actives/{$r['siren']}",
  return in_array($code, ['2A', '2B'], true) ? '20' : $code;
  1648: only: ['tableData'],   1657: counts: 1,   1694: only: ['tableData'],
  ```
- L4 — compteurs de la vue Tableau (`counts: 1` à chaque rechargement) : le total du Marché est mis
  en cache 24 h sous `carte.actives_count.v1.<md5 des filtres>`, sauf sous recherche texte
  (`skipsCount`) et quand le Marché est la source affichée (son total vient du rendu, `$known`).
  `sed -n '544,548p;564,577p;599,618p' app/Http/Controllers/CarteController.php` ; `sed -n 65,67p app/Support/CacheKeys.php`
  ```
  $known[$data['tab']] = $data['total'];   // vue mono-couche   …   if (isset($known[$layer])) { $counts[$layer] = $known[$layer]; continue; }
  if ($this->skipsCount($layer, $filters)) { continue; }   $counts[$layer] = $this->layerCount($layer, $filters);
  return $layer === self::MARKET_LAYER && ($filters['search'] ?? '') !== '';
  return Cache::remember( CacheKeys::carteActivesCount($activesFilters), CacheKeys::ENTREPRISES_ACTIVES_TTL, fn () => $this->sireneRepository->getEntreprisesActives($activesFilters, 1, 1)->total(),
  return 'carte.actives_count.v1.'.md5(serialize($filters));
  ```
- L5 — export CSV de la carte (`GET /export.csv`, Marché ajouté par `with_market=1` ou demandé) :
  compte chaque couche avant d'écrire (même cache que L4), refuse au-delà de 25000 lignes, lit par
  pages de 1000 ; colonne Secteur par `familleLabel()`.
  `sed -n 294,305p app/Http/Controllers/CarteController.php` ; `grep -n -E "EXPORT_MAX_ROWS = |EXPORT_CHUNK = |familleLabel\(" app/Http/Controllers/CarteController.php` ; `grep -n -E "export.csv" routes/web.php`
  ```
  if ($request->boolean('with_market') && ! in_array(self::MARKET_LAYER, $tabs, true) && ! $this->excludesActives($filters)) { $tabs[] = self::MARKET_LAYER;
  foreach ($tabs as $tab) { $total += $this->layerCount($tab, $filters); }
  53: EXPORT_MAX_ROWS = 25000;   63: EXPORT_CHUNK = 1000;   382: … $this->nafService->familleLabel((string) $sector) …
  22: Route::get('/export.csv', [CarteController::class, 'exportCsv'])->name('home.export');
  ```
- L6 — commandes : W1 compte les lignes sans département en fin d'import (Q3) ; la migration
  `2026_08_17_000001` compte les codes non pointés (Q3, W3) ; W2 compte ce qu'il reclasse.
- L7 — lecture passée, figée en constantes : le barème `SecteurCessionCriterion` du score vendeur a
  été dérivé une fois du parc de cette table par famille (`30e98c4`, 2026-08-18 à 19:29 UTC) ; il ne
  la lit pas à l'exécution.
  `grep -n -E 'sirene_entreprises|DB::|Cache::' app/Services/Scoring/Criteria/Vendeur/SecteurCessionCriterion.php | cut -c1-130` ;
  `git log --format='%h %ad %s' --date=iso -- app/Services/Scoring/Criteria/Vendeur/SecteurCessionCriterion.php | sed -n 2p | cut -c1-100`
  ```
  10: * Barème dérivé de 175 854 cessions 2022-2025 rapportées au parc `sirene_entreprises` :
  44:        // ⚠️ Taux surestimé : `sirene_entreprises` est importée en périmètre `commerciales` et ne
  30e98c4 2026-08-18 21:29:52 +0200 fix(vendeur): le bareme secteur ne suivait aucun volume de cession
  ```
- Ni tuile Admin (la fiche « SIRENE (INSEE) » de l'Admin décrit l'API), ni test, ni commande
  `*:warm` : `carte:warm` ne réchauffe que les cartes des reprises et des vendeurs.
  `grep -n -E 'sirene_entreprises|sirene_sieges|sirene_unites_stage|public_contracts|entreprises_actives' app/Services/AdminStatusService.php | cut -c1-80` ;
  `git grep -n -i -E 'sirene|SireneRepository|public_contracts|publicContracts|entreprises_actives|ENTREPRISES_ACTIVES|carteActivesCount|actives|MARKET' -- app/Console/Commands/WarmAdminStatusCommand.php app/Console/Commands/WarmAnalyseSectorielleCommand.php app/Console/Commands/WarmAnalyticsCommand.php app/Console/Commands/WarmCarteCommand.php app/Console/Commands/WarmDashboardCommand.php app/Console/Commands/WarmMarcheCommand.php` ;
  `grep -n -E '\$(analytics|vendeur)->' app/Console/Commands/WarmCarteCommand.php`
  ```
  366:                'description' => 'Données Essentielles de la Commande Publi
  373:                'note'        => 'Cron hebdomadaire (lundi 07h30) : decp:imp
  446:            ['name' => 'Marchés publics DECP',      'schedule' => 'Hebdomad   (aucune des trois tables SIRENE)
  (vide)
  37: $analytics->getCarteOpportunites();   38: $vendeur->getVendeursByDeptFamille();   42: …MaxDate();   43: $vendeur->getCarteMaxDates();
  ```
- Caches : `entreprises_actives.total.v1`, `.familles.v2`, `.departements.v1` et
  `carte.actives_count.v1.<md5>`, 86400 s. Prod, cache relevé le 2026-10-25 (sortie versionnée à
  10:36:25 UTC) : aucune clé de forme `laravel-cache-entreprises` ni `laravel-cache-carte.actives`,
  même expirée, parmi les 15 formes, liste complète (la requête en garde 30). Or tout chargement de
  `/entreprises-actives` écrit les clés des familles et des départements, et toute vue Tableau de la
  carte sans le Marché affiché écrit un compte du Marché ; le magasin `database` garde les clés
  expirées (8186 expirées sur 9083). Supposé : ni la page ni la vue Tableau n'ont été ouvertes depuis
  le dernier vidage complet du cache, que fait chaque déploiement (`deploy.sh`, étape 7,
  `optimize:clear`, l. 143, outil Read) ; dernier repère de déploiement : `deploy-20261022-212324`,
  posé après un déploiement réussi (`.github/workflows/deploy.yml`, l. 63-71), soit 2 j 13 h avant le
  commit du relevé.
  `grep -n -E "ENTREPRISES_ACTIVES|function carteActivesCount" app/Support/CacheKeys.php` ; `grep -c -E 'laravel-cache-(entreprises|carte\.actives)' $C` ; `grep -E '^(total|forme)' $C` ;
  `git for-each-ref --sort=-creatordate --count=2 --format='%(refname:short) %(creatordate:iso)' refs/tags` ; `git log -1 --format='%h %ad' --date=iso -- $C`
  ```
  65: carteActivesCount … 73: ENTREPRISES_ACTIVES_TOTAL = 'entreprises_actives.total.v1'; 75: …FAMILLES = '…familles.v2'; 77: …DEPARTEMENTS = '…departements.v1'; 259: ENTREPRISES_ACTIVES_TTL = 86400;
  0
  forme	lignes	octets	expirees   ·   total	9083	64536073	8186
  deploy-20261022-212324 2026-10-22 21:23:24 +0000 · deploy-20261016-124839 2026-10-16 12:48:39 +0000
  0f4e8a4 2026-10-25 11:36:25 +0100
  ```

## Q5 — Fraîcheur

- Aucune tâche planifiée ne l'écrit (Q3). Une seule construction survit, en prod comme en dev :
  `imported_at` = 2026-08-17 14:08:05 sur toutes les lignes, dernière mise à jour INSEE contenue
  2026-07-31 ; le commentaire de l'import mesure ses périmètres « sur le stock du 01/08/2026 ». Le code
  parle d'un stock « republié mensuellement » et d'un « import mensuel » que rien ne planifie. Au
  2026-10-25 : 69 jours depuis l'import, 86 depuis la dernière mise à jour contenue.
  `grep -n '^sirene_entreprises' $R | grep -o '"dates":.*'` ;
  `grep -n -E 'mensuel|republi|01/08/2026' database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php app/Repository/SireneRepository.php app/Console/Commands/ImportSireneUnitesLegalesCommand.php | cut -c1-150`
  ```
  "dates":{"date_creation":["1900-01-01","2027-07-24"],"date_derniere_maj":["2024-03-22","2026-07-31"],"imported_at":["2026-08-17 14:08:05","2026-08-17 14:08:05"]}}
  …create_sirene_entreprises_table.php:11: * Source : fichiers stock SIRENE (INSEE, Licence Ouverte 2.0), republié…
  SireneRepository.php:17: * `sirene_entreprises` est une table de RÉFÉRENCE reconstruite par import mensuel,   :76: CACHE_TTL = 86400; // 24 h — le contenu ne bouge qu'à l'import mensuel
  ImportSireneUnitesLegalesCommand.php:22: * Périmètres disponibles (`--perimetre`), mesurés sur le stock du 01/08/2026 :
  ```
- Chaque import vide puis reconstruit toute la table : aucune ligne n'échappe au recalcul, mais
  aucun import n'est planifié. Entre deux imports, seule `famille` peut bouger, par W2 ou W3, à la
  main. L'écran date l'import (« Stock SIRENE importé le », L1, L2), pas le stock, sauf la fiche
  (« Dernière mise à jour INSEE »).
- Caches : 24 h ; l'import purge les trois clés du module avant et après, W2 celle des familles ;
  aucun des deux ne purge `carte.actives_count.*`, que seul le vidage complet du déploiement efface.
  Aucun réchauffage.
  `sed -n 465,470p app/Repository/SireneRepository.php`
  ```
  public function forgetCaches(): void { Cache::forget(CacheKeys::ENTREPRISES_ACTIVES_TOTAL); Cache::forget(CacheKeys::ENTREPRISES_ACTIVES_FAMILLES); Cache::forget(CacheKeys::ENTREPRISES_ACTIVES_DEPARTEMENTS);
  ```

## Q6 — Historique

- `d52e0a0` (2026-08-14) crée le module, les deux commandes et les migrations ; son message dit les
  données locales issues d'un import fautif (filtre sur l'état du siège, 943876 sociétés sans
  adresse) et annonce que « le réimport en production sera complet ».
  `git show -s --format=%B d52e0a0 | grep -E 'privait|943|réimport|données locales'`
  ```
  ⚠️ Le filtre sur l'état de l'établissement siège a été retiré après coup : il privait
  943 876 entreprises actives (21,9 %) de leur adresse, donc du filtre géographique.
  Le correctif est dans le code ; les données locales viennent de l'import fautif, le
  réimport en production sera complet.
  ```
- L'écrivain W1 n'a changé qu'une fois : le 2026-08-17 à 13:24:54 UTC (`0c48bcd`), la famille passe du
  libellé au slug. Avant, l'import écrivait des libellés.
  `git log --format='%h %ad %s' --date=iso --follow -- app/Console/Commands/ImportSireneUnitesLegalesCommand.php | cut -c1-100` ;
  `git show 0c48bcd --format= -- app/Console/Commands/ImportSireneUnitesLegalesCommand.php | grep -E '^[-+][^-+]'`
  ```
  0c48bcd 2026-08-17 15:24:54 +0200 refactor(naf): format canonique pointe + slug stable — le libell
  d52e0a0 2026-08-14 17:23:12 +0200 feat(entreprises-actives): nouveau module — le marché INSEE, 4,
  -        return $this->familleCache[$naf] ??= $nafService->famille($naf);
  +        return $this->familleCache[$naf] ??= $nafService->familleSlug($naf);
  ```
- Calendrier du 2026-08-17 et du 2026-08-18. `main` reçoit le module à 12:48:44 UTC (`28a4e5c`),
  sans `0c48bcd` ni les éclatements de familles (`33b7641`, `e306036`), et le déploiement de prod qui
  suit pose `v0.55.0` à 12:53:18 UTC (en août, le flux de déploiement posait ce repère après un
  déploiement réussi de `main`). L'import dont les lignes restent part à 14:08:05 UTC (1 h 19 après
  la fusion, 43 min après `0c48bcd`). `b615777` (14:14:27 UTC) constate que la suite de tests a vidé
  37 tables de dev ; la dev est restaurée depuis la prod de 15:00 à 15:12 UTC. `main` ne reçoit les
  commits NAF que le 2026-08-18 à 14:06:56 UTC (`ba3792e`), déployés à 14:19:18 UTC (`v0.56.0`) ; à
  09:26 UTC ce jour-là, `dbc56ed` écrit que les migrations NAF « n'ont jamais tourné en production ».
  `git log --merges --first-parent main --format='%h %ad %s' --date=iso --since='2026-08-13' --until='2026-08-21' | cut -c1-90` ;
  `git log --format='%h' 28a4e5c | grep -c -E '^(0c48bcd|33b7641|e306036|dbc56ed)$'` ; `git log --format='%h' 28a4e5c | grep -c -E '^d52e0a0$'` ; `git log --format='%h' ba3792e | grep -c -E '^(d52e0a0|0c48bcd|33b7641|e306036|dbc56ed)$'` ;
  `git for-each-ref --sort=creatordate --format='%(refname:short) %(creatordate:iso) %(*objectname:short)' refs/tags | grep -E ' 2026-08-1[78]'` ;
  `git show '28a4e5c:.github/workflows/deploy.yml' | grep -n -E 'needs: deploy|tag -a'` ; `git show -s --format='%h %ad %s' --date=iso b615777` ; `git show -s --format=%B dbc56ed | grep -n 'jamais tourne'`
  ```
  ba3792e 2026-08-18 16:06:56 +0200 Merge pull request #116 … · 28a4e5c 2026-08-17 14:48:44 +0200 Merge pull request #114 …
  0   ·   1   ·   5
  v0.55.0 2026-08-17 12:53:18 +0000 28a4e5c · v0.56.0 2026-08-18 14:19:18 +0000 ba3792e
  needs: deploy   ·   git tag -a "$NEXT_TAG" -m "Release $NEXT_TAG - deploy automatique"
  b615777 2026-08-17 16:14:27 +0200 docs(naf): remise a niveau apres la refonte + le piege phpunit qui a vide la base
  Ces trois migrations n'ont jamais tourne en production — les editer est donc
  ```
- La table a porté des libellés : en dev, les 50000 lignes `immobilier` sont exactement les 50000
  premières par id (8 à 1164380), et les 201936 suivantes restent `Immobilier` (Q8 (3)) : c'est la
  trace de W3 passé sur des libellés. Les libellés viennent donc de l'import du 2026-08-17, lancé
  avec le code d'avant `0c48bcd`, celui qu'avait la prod à 14:08 UTC (supposé : un
  `migrate:rollback` de W3, qui remet les libellés, n'aurait pas laissé cette coupure à 50000). Lieu
  de l'import (conteneur de prod, ou poste local puis copie de la table) : supposé la prod (message
  de `d52e0a0`, code à libellés en prod, dev vidée vers 14:14 UTC) ; à demander à l'utilisateur
  (règle 9).
- Après la restauration, la table de dev est passée par W3 (lot 30) puis par W2 : elle porte des slugs
  nés des éclatements, absents des 19 cibles de W3 (`restauration_rapide` apparaît dans `e306036` à
  20:14 UTC, `logiciel_it` dans `33b7641` à 15:47 UTC, le 2026-08-17). Prod : W3 a dû tourner au
  déploiement du 2026-08-18 (supposé : migration du lot suivant, SM4) ; W2, s'il a été lancé, ne se
  voit qu'aux familles stockées (SM5).
  `git log --reverse --format='%h %ad %s' --date=iso -S'"slug": "restauration_rapide"' -- resources/naf/familles.json | head -1 | cut -c1-90` ;
  `git log --reverse --format='%h %ad %s' --date=iso -S'"slug": "logiciel_it"' -- resources/naf/familles.json | head -1 | cut -c1-90`
  ```
  e306036 2026-08-17 22:14:14 +0200 feat(naf): la division 56 eclatee en quatre — une fami
  33b7641 2026-08-17 17:47:48 +0200 feat(naf): 5 splits metier + scoring par prefixe + expan
  ```

## Q7 — Mesures de prod

- Prod (2026-10-20) : 4318205 lignes, 2246.77 Mo ; colonnes renseignées : `sigle` 291775,
  `forme_juridique` 4297584, `code_naf_25` 3433054, `date_creation` 4318201, `annee_effectif` 1260251,
  `categorie_entreprise` 2681142, `siret` 4318203, `adresse` 4307309, `code_postal` 4317490, `ville`,
  `code_commune` et `departement` 4317437, `enseigne` 468721, toutes les autres 4318205 ; un booléen
  compte ses valeurs non nulles (toutes), pas ses vrais.
  `grep -n '^sirene_entreprises' $R | cut -c1-120` ; `grep '^sirene_entreprises' $R | grep -o -E '"(sigle|forme_juridique|code_naf_25|date_creation|annee_effectif|categorie_entreprise|est_employeur|siret|adresse|code_postal|ville|code_commune|departement|enseigne)":[0-9]+'`
  ```
  33:sirene_entreprises	{"lignes":4318205,"taille_mo":2246.77,"colonnes":{"id":4318205,"siren":4318205,"raison_sociale":43
  "sigle":291775 "forme_juridique":4297584 "code_naf_25":3433054 "date_creation":4318201 "annee_effectif":1260251 "categorie_entreprise":2681142 "est_employeur":4318205
  "siret":4318203 "adresse":4307309 "code_postal":4317490 "ville":4317437 "code_commune":4317437 "departement":4317437 "enseigne":468721
  ```
- Dev : mêmes comptes colonne par colonne, mêmes bornes de dates, même `imported_at` : la table de dev
  est la copie de celle de la prod (supposé : ligne à ligne ; seule `famille` a pu changer depuis,
  par W2 et W3).
  `echo "SELECT COUNT(NULLIF(sigle,'')), COUNT(NULLIF(forme_juridique,'')), COUNT(NULLIF(code_naf_25,'')), COUNT(date_creation), COUNT(annee_effectif), COUNT(NULLIF(categorie_entreprise,'')), COUNT(NULLIF(siret,'')), COUNT(NULLIF(adresse,'')), COUNT(NULLIF(code_postal,'')), COUNT(NULLIF(ville,'')), COUNT(NULLIF(code_commune,'')), COUNT(NULLIF(departement,'')), COUNT(NULLIF(enseigne,'')) FROM sirene_entreprises;" | $DB` ;
  `sed -n '/^SM5.TOTAL/p' $S`
  ```
  291775	4297584	3433054	4318201	1260251	2681142	4318203	4307309	4317490	4317437	4317437	4317437	468721
  SM5	TOTAL	4318205	1	4318205	473548	29400	0	21882	1154252	143	8384	4	768	12116	2026-07-31	2026-08-17 14:08:05	2026-08-17 14:08:05
  ```
- Non mesurés en prod : bornes des ids, schéma, compteur, date de création (SM1 à SM3), lots des
  migrations (SM4), familles exactes, employeurs, codes NAF anciens, dates et départements (SM5), part
  du stock dans `companies` (SM6). Liste nommée en fin de fichier.

## Q8 — Fiabilité

- (1) **`est_employeur` faux sur toutes les lignes** : 0 sur 4318205 (dev), dont 1154252 à tranche
  salariée et 56 de 10000 salariés et plus (tranche `53`), quand `economie_sociale` (21882) et
  `societe_mission` (2169), lues de la même façon, ont des valeurs. Cause : W1 compare la valeur
  brute à `O` (Q3), et aucune valeur lue ne vaut `O`. La colonne était bien dans l'en-tête du
  fichier : absente, l'accès `$idx['caractereEmployeurUniteLegale']` lève un avertissement, que
  Laravel change en exception, et l'import se serait arrêté à la première ligne retenue. Pourquoi le
  fichier ne porte jamais `O` (colonne vide, autre code, espaces) : hors base, à demander (règle 9).
  Prod : SM5.
  `echo "SELECT tranche_effectif, COUNT(*), MIN(effectif_approx), MAX(effectif_approx), SUM(annee_effectif IS NULL), SUM(est_employeur) FROM sirene_entreprises GROUP BY tranche_effectif ORDER BY tranche_effectif;" | $DB` ;
  `sed -n '/^SM5.TOTAL/p' $S` (colonnes 8 à 10 : `employeurs`, `ess`, `tranche_salariee`) ;
  `docker compose exec -T app php -r 'error_reporting(E_ALL); $idx = ["siren" => 0]; $row = ["123456789"]; var_dump(($row[$idx["caractereEmployeurUniteLegale"]] ?? "") === "O");'` ;
  `grep -n -E 'error_reporting\(|throw new ErrorException' vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/HandleExceptions.php` ;
  `git log --format='%h %ad %s' --date=short -S'caractereEmployeurUniteLegale' -- app | cut -c1-60`
  ```
  00 50915 0 0 0 0 · 01 478818 1 1 0 0 · … · 11 121886 12 12 0 0 · … · 53 56 10000 10000 0 0 · NN 3113038 0 0 3057954 0   (dernière colonne : 0 partout)
  employeurs 0 · ess 21882 · tranche_salariee 1154252
  Warning: Undefined array key "caractereEmployeurUniteLegale" in Command line code on line 1
  47:        error_reporting(-1);   75:        } elseif (error_reporting() & $level) {   76:            throw new ErrorException($message, 0, $level, $file, $line);
  d52e0a0 2026-08-14 feat(entreprises-actives): nouveau module …   (ligne inchangée depuis)
  ```
- (2) **Familles calculées sur des codes d'une autre nomenclature** : 502948 lignes (11.6 %) ont un
  code NAF qui n'est pas au format de 2008 : 473548 au format `NN.NL` (NAF 1993 ou révision 1,
  sociétés créées au plus tard le 2007-11-15) et 29400 au format `NN.NN` (NAP, au plus tard le
  1995-08-29), toutes sans code NAF 2025. W1 les classe avec les préfixes de 2008 (Q3), et W2 refait
  le même calcul : division 45 → `automobile` (66066), 51 et 52 → `transport_logistique` (65897 +
  60478), 55 → `hotellerie` (43420) ; codes `55.3A` → `hotellerie` (23996), `45.2V` → `automobile`
  (17744). Supposé : ces divisions ne désignent pas la même activité dans l'ancienne nomenclature
  (construction pour 45, commerce de gros et de détail pour 51 et 52, hôtels et restaurants pour 55) ;
  la nomenclature INSEE n'est pas dans le dépôt. Cause : l'import ne lit pas la nomenclature du code
  (Q3). Dev ; prod : SM5 (`naf_rev1`, `naf_nap` par famille).
  `sed -n '/^SM5.TOTAL/p' $S` (colonnes 6 et 7) ;
  `echo "SELECT MIN(date_creation), MAX(date_creation), COUNT(DISTINCT famille) FROM sirene_entreprises WHERE code_naf REGEXP '^[0-9]{2}[.][0-9][A-Z]\$';" | $DB` (et `'^[0-9]{2}[.][0-9]{2}\$'`) ;
  `echo "SELECT LEFT(code_naf, 2) division, famille, COUNT(*) lignes FROM sirene_entreprises WHERE code_naf REGEXP '^[0-9]{2}[.][0-9][A-Z]\$' GROUP BY division, famille HAVING lignes >= 14000 ORDER BY lignes DESC;" | $DB` ;
  `echo "SELECT code_naf, famille, COUNT(*) FROM sirene_entreprises WHERE code_naf IN ('55.3A', '45.2V') GROUP BY code_naf, famille;" | $DB` ;
  `echo "SELECT SUM(code_naf_25 IS NULL AND code_naf NOT REGEXP '^[0-9]{2}[.][0-9]{2}[A-Z]\$') FROM sirene_entreprises;" | $DB` ;
  `git grep -n -i -E 'nomenclatureActivite|NAFRev1|NAF ?1993|NAP ?600' -- app config resources database ':!database/audit'`
  ```
  … 473548	29400 …
  1900-01-01	2007-11-15	16   ·   1900-01-01	1995-08-29	21
  45 automobile 66066 · 51 transport_logistique 65897 · 74 conseil_services_b2b 61413 · 52 transport_logistique 60478
  55 hotellerie 43420 · 70 conseil_services_b2b 21948 · 50 transport_logistique 17874 · 60 medias_communication 14797
  45.2V automobile 17744 · 55.3A hotellerie 23996
  502948
  app/DTO/Insee/InseeDto.php:46:            activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,   (l'API, pas l'import)
  ```
- (3) **201936 lignes portent le libellé `Immobilier` au lieu du slug `immobilier`** (dev ; 26
  valeurs exactes de `famille` : les 25 slugs de `resources/naf/familles.json` et ce libellé). Cause,
  déduite du code et des ids (non rejouée : il faudrait écrire) : W3 traduit par lots de 50000 et
  s'arrête dès qu'un lot ne change pas tout ; ses index de famille étant retirés, le premier lot
  prend les 50000 premières lignes par id ; en collation insensible à la casse, le deuxième
  `WHERE famille = 'Immobilier' LIMIT 50000` reprend ces mêmes lignes, déjà `immobilier`, n'en change
  aucune (la connexion compte les lignes changées, pas les lignes trouvées), et la boucle s'arrête.
  Seul ce libellé ne diffère de son slug que par la casse ou les accents (Q3, W3). W2 ne peut pas
  réparer : sa condition `famille <> (…)` passe par la même collation, qui voit les deux formes
  égales. Effet aujourd'hui : aucun à l'écran ; filtres et regroupements SQL confondent les deux
  formes, `getDistinctFamilles()` normalise, et `familleLabel()` (PHP et TS) rend la valeur brute
  `Immobilier`, qui est le libellé du slug. Défaut latent : invariant « la famille est un slug »
  violé. Prod : supposé identique (W3 passée sur la même table, mêmes ids) ; SM5. (Corrigé par la
  prod : prouvé, 201936 `Immobilier` et 50000 `immobilier` en prod, ids 1164384 à 4318204 contre 8 à
  1164380 ; W3 inscrite au lot 30 en prod, SM4.)
  `sed -n '/^SM5.Immobilier/p;/^SM5.immobilier/p' $S` ;
  `echo "SELECT SUM(famille <> 'immobilier'), SUM(famille = 'immobilier'), COUNT(*) FROM sirene_entreprises WHERE CAST(famille AS BINARY) = 'Immobilier';" | $DB` ;
  `sed -n 3,395p resources/naf/familles.json | grep -c -E '"slug": "[a-z_0-9]+"'` ; `grep -c -E 'FOUND_ROWS' config/database.php` ;
  `grep -n -A8 'public function familleLabel' app/Services/NafService.php | grep -E 'config\('` ; `git grep -n -A5 -E 'export function familleLabel' -- resources/js | grep -E 'return FAMILLE'` ; `grep -n -A1 '"slug": "immobilier"' resources/naf/familles.json`
  ```
  SM5	Immobilier	201936	1164384	4318204	0	0	0	1024	25136	3	542	0	20	1154	…
  SM5	immobilier	50000	8	1164380	0	0	0	210	8521	13	295	0	36	387	…
  0	201936	201936
  25   ·   0
  185-        return config("naf.familles.{$slug}.label")   186-            ?? config("naf.familles_historiques.{$slug}", $slug);
  resources/js/utils/nafUtils.ts-171-    return FAMILLE_LABELS[slug] ?? FAMILLE_LABELS_HISTORIQUES[slug] ?? slug;
  198:            "slug": "immobilier",   199-            "label": "Immobilier",
  ```
- (4) **Dates de création** (dev) : 143 dans le futur au 2026-10-25 (la plus lointaine le
  2027-07-24, même borne en prod), 617 après le 2026-08-17, 1568 après le 2026-07-31, 8384 au
  1900-01-01, 4 nulles. Cause : la source (immatriculations à date d'effet différée, commentaire de
  `CarteController` ; 1900-01-01, supposé date de remplissage de l'INSEE), que W1 accepte de l'an 1800
  à l'année suivant l'import (Q3) ; les 4 nulles, valeur vide ou rejetée par cette garde (fichier non
  gardé : laquelle, non établi). Prod : SM5.
  `echo "SELECT SUM(date_creation > '2026-10-25'), SUM(date_creation > '2026-08-17'), SUM(date_creation > '2026-07-31'), SUM(date_creation = '1900-01-01'), SUM(date_creation IS NULL), MAX(date_creation) FROM sirene_entreprises;" | $DB`
  ```
  143	617	1568	8384	4	2027-07-24
  ```
- (5) **Départements** (dev) : 768 lignes sans département (prod : 4318205 − 4317437 = 768) — 2 sans
  siège à la construction, 766 sièges sans code commune, dont 713 sans code postal non plus (supposé :
  sièges à l'étranger ; l'import ne lit aucune colonne d'adresse étrangère, Q3). 12116 lignes portent
  un code outre-mer absent des 101 clés de `departmentCoordinates.ts`, qui s'arrêtent à 976 (977 :
  4593, 978 : 6080, 984 : 1, 986 : 92, 987 : 562, 988 : 788) ; la carte ignore sans erreur un code
  absent (`CLAUDE.md`, Données). Le calcul du code est juste (`departementFromCommune()` garde 3
  caractères pour 97 et 98) ; la Corse est en `2A`/`2B` (16386 + 14762), traduite par les lecteurs
  (L1, L3). Prod : SM5.
  `echo "SELECT SUM(siret IS NULL), SUM(siret IS NOT NULL AND code_commune IS NULL), SUM(siret IS NOT NULL AND code_commune IS NULL AND code_postal IS NULL) FROM sirene_entreprises WHERE departement IS NULL;" | $DB` ;
  `echo "SELECT departement, COUNT(*) FROM sirene_entreprises WHERE departement IS NULL OR departement NOT REGEXP '^(0[1-9]|[1-8][0-9]|9[0-5])\$' GROUP BY departement ORDER BY departement;" | $DB` ;
  `grep -c -E "^\s*'?[0-9AB]{2,3}'?\s*:" resources/js/lib/departmentCoordinates.ts` ; `grep -o -E "^\s*'?(2[0AB]|9[78][0-9])'?\s*:" resources/js/lib/departmentCoordinates.ts` ;
  `sed -n 222,232p app/Console/Commands/ImportSireneEtablissementsCommand.php | grep -E 'prefix'`
  ```
  2	766	713
  NULL 768 · 2A 16386 · 2B 14762 · 971 49552 · 972 56775 · 973 16494 · 974 49999 · 975 575 · 976 7041 · 977 4593 · 978 6080 · 984 1 · 986 92 · 987 562 · 988 788
  101
  '20': '971': '972': '973': '974': '975': '976':
  $prefix = substr($code, 0, 2);   return ($prefix === '97' || $prefix === '98') ? substr($code, 0, 3) : $prefix;
  ```
- (6) **Stock figé au 2026-07-31** : au moins 16434 SIREN du stock ont une radiation publiée au
  BODACC du 2026-08-07 au 2026-10-23 (16531 annonces, dev, scans de la dev jusqu'au 2026-10-23) et
  restent listés comme actifs ; les sociétés créées depuis août manquent (non mesuré). Cause : aucun
  import planifié (Q5). Supposé : le `siren` d'une radiation est celui de la société radiée. Mesure
  laissée en dev : la reprendre en prod lirait `bodacc_scan` (14163.52 Mo) pour un ordre de grandeur
  que la dev donne déjà.
  `echo "SELECT COUNT(DISTINCT b.siren), COUNT(*), MIN(b.date_publication), MAX(b.date_publication) FROM bodacc_scan b JOIN sirene_entreprises s ON s.siren = b.siren WHERE b.scan_year = 2026 AND b.type_annonce = 'radiation' AND b.date_publication > '2026-07-31';" | $DB` (2.3 s, 15:32 UTC)
  ```
  16434	16531	2026-08-07	2026-10-23
  ```
- (7) **20621 formes juridiques vides** (dev ; prod : 4318205 − 4297584 = 20621). Cause : 8 codes de
  catégorie juridique absents de `config/formes_juridiques.php` (5770 : 12421, 5470 : 7547, 5310 :
  504, 5570 : 69, 5200 : 66, 5370 : 8, 5400 : 4, 5670 : 2).
  `echo "SELECT categorie_juridique, COUNT(*) FROM sirene_entreprises WHERE forme_juridique IS NULL GROUP BY categorie_juridique ORDER BY 2 DESC LIMIT 10;" | $DB` ;
  `grep -c -E "'(5770|5470|5310|5570|5200|5370|5400|5670)'" config/formes_juridiques.php`
  ```
  5770 12421 · 5470 7547 · 5310 504 · 5570 69 · 5200 66 · 5370 8 · 5400 4 · 5670 2
  0
  ```
- (8) **Commentaires du code démentis par les données** (documentation, interne) : `ville` « 21,9 %
  de vides » (768 lignes, 0.02 %), justification de sa garde « valeurs manquantes en fin » ; Corse
  « 13 244 + 12 194 lignes » (16386 + 14762) ; carte « département à 78,1 % » (99.98 %) ; « 5,3 % »
  du stock dans `companies` (dev : 125780 sur 4318205, 2.91 %). Les chiffres anciens sont supposés
  ceux de l'import fautif d'avant `d52e0a0` (Q6). « effectif à 26,7 % » et `forme_juridique`
  « 0,48 % » restent justes (1154252 et 20621 lignes).
  `grep -n -E '21,9 %|13 244|78,1 %|26,7 %|5,3 %|0,48 %' app/Repository/SireneRepository.php app/Http/Controllers/CarteController.php | cut -c1-150` ; `sed -n '/^SM6/p' $S`
  ```
  SireneRepository.php:34, 61: `ville` (21,9 % de vides) et `forme_juridique` (0,48 %)   :291: L'INSEE stocke `2A` et `2B` (13 244 + 12 194 lignes),
  CarteController.php:339: 5,3 % de ses SIREN existent dans `companies`).   :497: — 5,3 % seulement des   :1170: * 78,1 %, effectif à 26,7 %, recherche texte à 100 %.
  SM6	240363	125780	45054	26071
  ```
- (9) **Vides de source, connus et traités** (dev) : `categorie_entreprise` vide sur 1637063 lignes
  (37.9 %), sentinelle `NC` du filtre (L1) ; `effectif_approx = 0` sur 3163953 lignes, tranches `NN`
  (3113038) et `00` (50915), commentées par le code ; `annee_effectif` vide sur 3057954 lignes, toutes
  en tranche `NN` ; `code_naf_25` vide sur 885151 lignes (les 502948 anciens codes et 382203 codes de
  2008) ; `sigle` et `enseigne` (supposé : facultatifs à la source).
  `echo "SELECT SUM(categorie_entreprise IS NULL), SUM(effectif_approx = 0), SUM(annee_effectif IS NULL), SUM(code_naf_25 IS NULL) FROM sirene_entreprises;" | $DB` ; requête de (1)
  ```
  1637063	3163953	3057954	885151
  ```
- (10) **Défauts latents** : les compteurs `carte.actives_count.*` survivent jusqu'à 24 h à un import
  ou à un reclassement (Q5) ; une passe 2 lancée sans sièges en mode non interactif construit la
  table sans adresse (Q3) ; un déploiement pendant un import le tue, et ses fichiers de reprise
  sont perdus (Q3, supposé). Sans effet tant qu'aucun import n'est relancé.

## Q9 — Conséquences

- Fiche `/entreprises-actives/{siren}` : « Employeur : Non » pour toutes les sociétés, y compris
  celles affichées « 20 à 49 salariés » ou de 10000 salariés et plus (Q8 (1)).
- Filtres secteur du module, du Marché de la carte, de ses compteurs et de l'export : environ 503000
  sociétés anciennes rangées dans une famille qui ne correspond pas à leur code (par exemple 126375
  anciens commerces de gros et de détail en « Transport & logistique »), et un filtre NAF écrit en code
  de 2008 qui en attrape d'autres (supposé, sens des anciens codes). Les comptes par famille en
  héritent ; le barème vendeur `SecteurCessionCriterion`, dérivé de ce parc (L7), aussi (supposé).
  (Q8 (2).)
- Liste `/entreprises-actives` dans son tri par défaut : les 143 sociétés « créées » après le jour
  de la consultation viennent en tête, soit 5 pages de 25 et 18 lignes de la sixième (Q8 (4)). La
  carte l'évite par son tri à l'effectif (L3).
- Toute la page décrit le marché du 2026-07-31 sous la seule mention « Stock SIRENE importé le
  17/08/2026 » : au moins 16434 sociétés radiées depuis restent « actives », les créations d'après
  juillet manquent (Q8 (6)).
- Carte : 12116 sociétés d'outre-mer (977 à 988) sans centre de département, donc hors des agrégats
  par département (supposé d'après `CLAUDE.md`, non vu à l'écran) ; 768 hors de tout filtre
  département (Q8 (5)).
- 20621 sociétés sans forme juridique à l'écran et dans l'export (Q8 (7)).
- `Immobilier` : rien de visible aujourd'hui ; cassera au premier contrôle exact (comparaison stricte
  en PHP, clé de tableau, collation binaire) (Q8 (3)).
- Usage : aucune trace de la page ni de la vue Tableau de la carte dans le cache de prod depuis le
  déploiement du 2026-10-22 (Q4, supposé).

## Mesures de prod manquantes

Mesures regroupées pour le groupe dans une seule requête (SM1 à SM12, fichier de travail de la
fusion, sortie de dev `$S`) ; celles qui portent sur cette table :

- **SM1** — bornes des ids et compte : la table de prod a-t-elle été écrite en une seule insertion
  (ids 1 à 4318205 sans trou) ?
- **SM2** — date de création, compteur, statistiques InnoDB et démarrage du serveur : date de la
  dernière opération de structure (reclassement des familles en prod ?).
- **SM3** — empreinte des colonnes (collation comprise) et liste des index : le schéma de prod est-il
  celui de la dev (collation insensible à la casse, trois index de famille présents) ?
- **SM4** — lots des migrations : la traduction libellé → slug (`2026_08_17_000002`) a-t-elle tourné
  en prod, et dans un autre lot que la création ?
- **SM5** — contenu en une seule lecture, par famille exacte : reste `Immobilier`, familles d'avant
  les éclatements si W2 n'a pas tourné en prod, employeurs, codes NAF anciens, dates futures, au
  1900-01-01 et nulles, départements vides et hors carte.
- **SM6** — part du stock dans `companies` non retirées, dont cibles (commentaire « 5,3 % », Q8 (8)).

## Mesures de production du 2026-10-25

Requête `database/audit/complement-divers-sirene.sql`, sortie
`database/audit/complement-divers-sirene-prod.txt`, lancée le 2026-10-25 de 19:43:44 à 19:44:42 UTC
(20:43 à 20:44 Paris, un dimanche), en lecture seule. Règle 8 : aucune tâche n'écrit
`sirene_entreprises` (Q5) ; `companies`, lue par SM6, n'était écrite par aucune tâche à cette
heure (prochaine : `bodacc:enrich-sirene`, 23:30 Paris) ; seules des pages ont pu y créer une ligne.

- Schéma (SM3a) : 27 colonnes, empreinte 584862346, égale à la dev.
- Volume et lot (SM1, SM2, SM5) : 4318205 lignes, ids 1 à 4318205 sans trou, compteur à 4318206 ;
  toutes importées à la même seconde, `imported_at` 2026-08-17 14:08:05 UTC ; dernière mise à jour
  INSEE au 2026-07-31. Dernière opération de structure (`create_time`) le 2026-08-18 14:28:12 UTC.
  Le serveur de prod a démarré le 2026-10-22 à 21:17:24 UTC (déploiement, SM2b).
- Migrations (SM4) : création de la table et des index au lot 29, format NAF canonique et passage
  des familles en slugs (`2026_08_17_000002`, W3) au lot 30.
- Contenu (SM5, totaux) : 0 employeur ; 473548 codes NAF rév. 1 et 29400 NAP (502948 anciens
  codes) ; 143 créations dans le futur, 8384 au 1900-01-01, 4 sans date ; 768 sans département,
  12116 départements absents de la carte ; 201936 `Immobilier` (ids 1164384 à 4318204) et 50000
  `immobilier` (ids 8 à 1164380). Chaque chiffre est celui de la dev : la table de prod et celle de
  dev viennent du même import (Q7, Q8, corrigé).
- Présence dans `companies` (SM6, photo) : 411653 entreprises non supprimées, dont 259168 dans le
  stock ; 48593 cibles, dont 28872 dans le stock (dev : 240363, 125780, 45054, 26071).

## Réponses de l'utilisateur et vérifications du 2026-10-26

- Lieu de l'import du 2026-08-17 (règle 9) : « je ne sais plus mais je teste toujours en local puis
  je mets en production ». Le lieu reste supposé (Q6) ; la mesure de prod (SM2 de
  `sirene_sieges.md`) penche pour un import en prod.
- Colonne employeur de la source : `caractereEmployeurUniteLegale` figure dans la description
  officielle des variables du stock des unités légales de l'INSEE ; un jeu dérivé publié sur
  data.gouv.fr dit remplacer ses codes `O`/`N` par des libellés (recherche web du 2026-10-26 :
  `insee.fr/fr/statistiques/fichier/3711695/Description-liste-sirene-fr.pdf`,
  `data.gouv.fr/datasets/base-sirene-isere`). Supposé : la source code la colonne en `O`/`N` ;
  0 employeur sur 4318205 lignes reste donc de cause inconnue (import, ou colonne vide dans le
  fichier de juillet), sans lecture du fichier.

## Q10 — Chantier « aucun » : juste pour les défauts ; suppression de l'index `sirene_ent_famille_dept_idx` à proposer

Aucun chantier de structure ne s'impose pour les défauts de données, qui ne tiennent pas à la table. Un réimport avec le code d'aujourd'hui vide et reconstruit toute la table et écrit les familles en slugs, ce qui efface aussi les 201936 `Immobilier` (`sed -n '301p;357p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `DB::table('sirene_entreprises')->truncate();` · `return $this->familleCache[$naf] ??= $nafService->familleSlug($naf);`). Les autres défauts relèvent de l'import (R61), du stock figé (R62), du tri par défaut de la liste (erreur 5) et des clés de la carte (erreur 7). La correction des 201936 lignes sans réimport (R63) est une écriture de données sans effet à l'écran : les filtres et regroupements SQL voient déjà les deux formes égales (collation, preuves Q1), la liste des familles les fond en une (`sed -n 430p app/Repository/SireneRepository.php` → `->map(fn ($f) => $this->naf->resolveFamille((string) $f) ?? $f)`), et l'affichage rend « Immobilier » dans les deux cas (preuves Q8 (3)). Passer `famille` en collation binaire rendrait l'invariant « la famille est un slug » contrôlable et laisserait `naf:recompute-familles` réparer seul, sa condition voyant alors la différence (`sed -n 138p app/Console/Commands/RecomputeNafFamillesCommand.php` → `->whereRaw("famille IS NULL OR famille <> ({$familleSql})")`). Mais c'est une reconstruction de la table (2246.77 Mo en prod), qui doit venir après R63, sinon le filtre `immobilier` perdrait les 201936 lignes (déduit : une comparaison binaire distingue la casse), et qui se décide avec les autres colonnes `famille` de la base : elle n'est pas proposée ici.

Un chantier de structure se propose en revanche : supprimer l'index `sirene_ent_famille_dept_idx (famille, departement)`. Il date de la création de la table, avec `(departement, famille)` ; la migration `2026_08_14_000004` a ensuite ajouté `(famille)` pour le tri par secteur, que `(famille, departement)` ne sert pas (`sed -n 83,84p database/migrations/2026_08_14_000001_create_sirene_entreprises_table.php` → `$table->index(['departement', 'famille'], 'sirene_ent_dept_famille_idx');` · `$table->index(['famille', 'departement'], 'sirene_ent_famille_dept_idx');` ; `sed -n 37,39p database/migrations/2026_08_14_000004_optimize_sirene_entreprises_indexes.php` → « `(famille)` tri par secteur — l'index `(famille, departement)` existant ne / sert PAS ce tri : après `famille`, il ordonne par `departement` / et non par la clé primaire. »). Depuis, chaque usage a un autre index aussi bon, mesuré en dev par `EXPLAIN` : filtre secteur seul → `sirene_ent_famille_idx` ; filtre département et tri par secteur → `sirene_ent_dept_famille_idx` ; tri par secteur → `sirene_ent_famille_idx` ; filtre secteur et départements → `sirene_ent_famille_dept_idx`, que `sirene_ent_dept_famille_idx` remplace au même coût (`EXPLAIN ANALYZE SELECT COUNT(*) FROM sirene_entreprises WHERE famille IN ('btp_construction') AND departement IN ('75','92');` → `Covering index range scan on sirene_entreprises using sirene_ent_famille_dept_idx` · `actual time=55` · `rows=48744` ; la même avec `IGNORE INDEX (sirene_ent_famille_dept_idx)` → `Covering index range scan on sirene_entreprises using sirene_ent_dept_famille_idx` · `actual time=54.6` · `rows=48744`). Gain : 175 Mo en dev, sur 1264 Mo d'index secondaires (`SELECT index_name, ROUND(stat_value * @@innodb_page_size / 1048576) mo FROM mysql.innodb_index_stats WHERE database_name = DATABASE() AND table_name = 'sirene_entreprises' AND stat_name = 'size' ORDER BY stat_value DESC;` → `PRIMARY 816` · `sirene_ent_raison_idx 199` · `sirene_ent_dept_famille_idx 175` · `sirene_ent_famille_dept_idx 175` · `sirene_ent_famille_idx 160` · `sirene_ent_categorie_creation_idx 146` · `sirene_ent_creation_idx 125` · `sirene_ent_naf_idx 111` · `sirene_entreprises_siren_unique 94` · `sirene_ent_effectif_idx 79`) ; taille de prod non mesurée ; un index de moins à tenir à jour par l'`INSERT … SELECT` de l'import et à reconstruire par `naf:recompute-familles`.

Ce qu'il casse. Aucune requête ne nomme un index (`git grep -n -E "FORCE INDEX|USE INDEX|IGNORE INDEX|forceIndex|useIndex|ignoreIndex" -- app` → rien) ; seul change le plan du filtre secteur et département, pour la liste (`SireneRepository.php:191-197`), le compte du Marché de la carte (`CarteController.php:617`, cache `carte.actives_count.*` de 24 h) et l'export, qui compte par le même chemin (preuves Q4, L5). Trois endroits déclarent l'index et le recréeraient. `naf:recompute-familles` recrée à chaque passage tout index déclaré absent (`sed -n '48p;50,55p' app/Console/Commands/RecomputeNafFamillesCommand.php` → « Reconstruire les trois coûte 53 s » · `private const INDEXES = [` … `'sirene_ent_famille_dept_idx' => '(famille, departement)',` ; ligne 212 : `DB::statement("ALTER TABLE {$table} ADD INDEX {$nom} {$colonnes}");`) : l'index sort de sa liste dans la même livraison, et le commentaire des « trois index » (l. 46-48) suit. La migration `2026_08_17_000002` le recrée à un retour arrière ou à un rejeu (`INDEXES_SIRENE` l. 64-68, `down()` l. 78, `restaurerIndex()` l. 103-121) ; sur une base neuve, la nouvelle migration passe après elle et le retire : rien à changer, sinon un commentaire. `DEPLOY.md` attend « 3 index » et donne leur recette de recréation (l. 190-197 et 206-216). Rien dans le front, les tests, les seeders, les fabriques, les caches, les commandes `*:warm`, `AdminStatusService` ni `RebuildVendeurPotentielsCommand` (`git grep -l -i -E "sirene_entreprises|SireneRepository|sirene_sieges|sirene_unites_stage" -- tests resources/js database/seeders database/factories database/audit/mesures-base.sql database/audit/complement-divers-sirene.sql` → `database/audit/complement-divers-sirene.sql` et deux commentaires du front, `Index.tsx:26` et `types/index.ts:471` ; preuves Q4 pour l'Admin et les réchauffages) ; la requête d'audit `complement-divers-sirene.sql` (SM3b) listera un index de moins, sans échouer.

Préalables et conduite. Aucune sauvegarde de la prod (#125 abandonnée) : sans perte, un index n'est pas une donnée, et le retour arrière se fait par le `down()` de la migration (recréer un index ; les trois coûtent 53 s sur 4,3 M de lignes, ci-dessus). La migration passe à l'étape 5 de `deploy.sh` (l. 130-133, lu avec l'outil Read), site fermé depuis l'étape 2 (`down`, l. 73) jusqu'au redémarrage de nginx, du scheduler et de la file à l'étape 7b (l. 168) : aucun lecteur pendant l'opération. Retirer un index secondaire se fait sur place, sans reconstruire la table, sous un verrou de métadonnées exclusif bref (documentation de MySQL 8.4, non rejoué). Aucune tâche planifiée ne lit ni n'écrit la table (`grep -c -E 'sirene:import|naf:recompute' bootstrap/app.php` → `0`) : pas de créneau de cron à éviter, sauf un import SIRENE ou un `naf:recompute-familles` en cours, que `DEPLOY.md` interdit déjà de croiser avec un déploiement (`sed -n 181p DEPLOY.md` → « ⚠️ **Ne pas déployer pendant un import SIRENE** »). Place disque : les pages libérées restent dans le fichier de la table ; les rendre au disque demanderait une reconstruction (`OPTIMIZE TABLE`, copie de 2246.77 Mo, autant d'espace libre), inutile ici. Cache : l'étape 7 vide tout (`optimize:clear`, l. 143), dont `entreprises_actives.*` et `carte.actives_count.*`, recalculés à la première lecture comme après chaque déploiement. N'en font pas partie : la correction des 201936 familles (R63), le réimport du stock (R62) et la collation de `famille`.


## Relecture neutre du 2026-10-26

Agent neutre, sans part aux étapes précédentes (étape 5 de `database/audit/METHODE.md`) ;
rapport complet hors dépôt. Sort de chaque erreur (règle 10) : section suivante.
Points communs à la famille (1 à 9) : `database/audit/preuves/cron_runs.md`, même section.

### Erreurs

1. **Rôle : « chargé une seule fois, le 2026-08-17 à 14:08:05 UTC ».** 14:08:05 UTC est l'heure que la passe 2 prend avant de lire le fichier (`$now`), écrite sur toutes les lignes ; la table est construite ensuite par l'`INSERT … SELECT`, à une heure inconnue, avant 14:38:34 UTC. « Une seule fois » ne se prouve pas : chaque passe 2 vide la table par `TRUNCATE`, qui remet aussi le compteur à 1, avant de la reconstruire ; les ids sans trou et l'`imported_at` unique disent seulement qu'aucun réimport n'a eu lieu depuis. `sed -n '164p;166p;301p;305p;322p' app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `$now      = now();` · `while (($row = fgetcsv($handle['pipe'])) !== false) {` · `DB::table('sirene_entreprises')->truncate();` · `INSERT INTO sirene_entreprises (` · `", [$now->format('Y-m-d H:i:s')]);`. Correction : « construite par l'import du 2026-08-17 (lecture du fichier commencée à 14:08:05 UTC, heure écrite sur toutes les lignes), jamais réimportée depuis ».

2. **(forme) Deux chiffres de dev non dits.** Fiabilité (1) « même pour 56 sociétés de 10000 salariés et plus » et (3) « 8 codes absents de `config/formes_juridiques.php` » ne sont mesurés qu'en dev : SM5 ne compte ni la tranche `53` ni les catégories juridiques. `grep -n -E '^mesure.*famille_exacte' database/audit/complement-divers-sirene-prod.txt` → `34:mesure famille_exacte lignes id_min id_max naf_rev1 naf_nap employeurs ess tranche_salariee creation_future creation_1900 creation_nulle sans_dept dept_hors_carte maj_insee_max import_min import_max` ; dev, ce jour : `SELECT SUM(est_employeur), SUM(tranche_effectif = '53'), SUM(tranche_effectif NOT IN ('NN','00')), SUM(date_creation > '2026-10-26'), SUM(date_creation = '1900-01-01'), COUNT(*) FROM sirene_entreprises;` → `0 56 1154252 143 8384 4318205`. Correction : « 56 sociétés de 10000 salariés et plus (dev) », « 8 codes (dev) ».

3. **(forme) Fiabilité (1) : « sans jamais la trouver » se lit « sans trouver la colonne ».** Les preuves établissent le contraire (écart A/B n° 2) : la colonne était dans l'en-tête, sinon l'accès `$idx['caractereEmployeurUniteLegale']` levait un avertissement, changé en exception, à la première ligne retenue ; c'est la valeur `O` que l'import n'y lit jamais. `docker compose exec -T app php -r 'error_reporting(E_ALL); $idx = ["siren" => 0]; $row = ["123456789"]; var_dump(($row[$idx["caractereEmployeurUniteLegale"]] ?? "") === "O");'` → `Warning: Undefined array key "caractereEmployeurUniteLegale"` ; `grep -n -E 'error_reporting\(|throw new ErrorException' vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/HandleExceptions.php` → `47: error_reporting(-1);` · `76: throw new ErrorException($message, 0, $level, $file, $line);`. Correction : « l'import compare la colonne INSEE, présente dans le fichier, à « O » et n'y lit jamais cette valeur ».

4. **Fiabilité (2) : « 473548 NAF rév. 1 » nomme une nomenclature que la mesure ne distingue pas.** SM5 compte un format, `NN.NL`, commun à la NAF de 1993 et à sa révision 1 ; les preuves écrivent « NAF 1993 ou révision 1 ». `grep -n "naf_rev1" database/audit/complement-divers-sirene.sql` → `80:    SUM(code_naf REGEXP '^[0-9]{2}[.][0-9][A-Z]$') naf_rev1,` ; `sed -n 495,496p database/audit/preuves/sirene_entreprises.md` → « 473548 au format `NN.NL` (NAF 1993 ou révision 1, sociétés créées au plus tard le 2007-11-15) ». Correction : « 473548 NAF 1993 ou rév. 1 ».

5. **Fiabilité (4) : rattachement à R25 inexact, et absent des preuves.** R25 porte sur `companies` et son écrivain. Ici l'écrivain est l'import du stock, qui accepte toute date de l'an 1800 à l'année suivant l'import, et l'effet visible tient au tri par défaut de la liste, qui met les 143 sociétés en tête. Le code décrit les dates futures comme des immatriculations à date d'effet différée, qu'« écarter à l'écriture » effacerait. `grep -n -E '^\| R25 ' database/audit/reparations.md` → `63:| R25 | Écarter à l'écriture les dates de création aberrantes de `companies` (1154 au 1900-01-01, 2 dans le futur) | companies (11) | faux | avec R18 |` ; `sed -n 381p app/Console/Commands/ImportSireneUnitesLegalesCommand.php` → `return ($year >= 1800 && $year <= (int) date('Y') + 1) ? $value : null;` ; `sed -n 386p app/Repository/SireneRepository.php` → `$sortBy = (string) ($filters['sort_by'] ?? 'date_creation');` ; `sed -n 1036,1037p app/Http/Controllers/CarteController.php` → « `date_creation desc` : **617 dates de création dans le FUTUR** (immatriculations à / date d'effet différée, max mesuré 24/07/2027) » ; `grep -c "R25" database/audit/preuves/sirene_entreprises.md` → `0`. Correction : R25 à étendre à `sirene_entreprises` (1900-01-01 écartées par la garde de l'import, dates futures sorties du tri par défaut de `/entreprises-actives`), ou réparation nouvelle.

6. **Fiabilité (5) : un supposé des preuves donné pour sûr.** La mesure joint le `siren` des annonces de radiation ; que ce soit celui de la société radiée est supposé dans les preuves (sur une cession, c'est celui de l'acquéreur, `CLAUDE.md`, Pièges). `sed -n 579p database/audit/preuves/sirene_entreprises.md` → « import planifié (Q5). Supposé : le `siren` d'une radiation est celui de la société radiée. Mesure ». Correction : « au moins 16434 SIREN du stock ont une radiation publiée au BODACC depuis (dev ; supposé : le SIREN de l'annonce est celui de la société radiée) ».

7. **Fiabilité (7) : rattachement à #192 inexact, et absent des preuves.** #192 traite des DOM rangés sous « 97 » par un `LEFT(code_postal, 2)` sur `companies`. Ici le code département est juste, sur 3 caractères (passe 1) ; ce sont les clés de la carte, arrêtées à 976, qui manquent pour les collectivités 977 à 988 : la liste des départements de la carte ne garde que ces clés, et la colonne de localisation n'affiche pas un département absent. `gh issue view 192 --json title,body` → « D5 — Fiabiliser l'identité et la géographie des entreprises » · « `LEFT(code_postal, 2)` et `SUBSTRING(postal_code, 1, 2)` regroupent tous les DOM sous « 97 », clé que les cartes ignorent » · « chaque DOM a son propre code département » ; `sed -n 231p app/Console/Commands/ImportSireneEtablissementsCommand.php` → `return ($prefix === '97' || $prefix === '98') ? substr($code, 0, 3) : $prefix;` ; `grep -o -E "^\s*'?(2[0AB]|9[78][0-9])'?\s*:" resources/js/lib/departmentCoordinates.ts` → `'20':` `'971':` `'972':` `'973':` `'974':` `'975':` `'976':` ; `sed -n 1366p resources/js/pages/Carte.tsx` → `.filter((d) => departmentCoordinates[d])` ; `sed -n 179p resources/js/lib/utils.ts` → `const dept = row.dept && departmentCoordinates[row.dept] ? row.dept : null;` ; `grep -c "#192" database/audit/preuves/sirene_entreprises.md` → `0`. Correction : « — #192, à étendre aux clés 977 à 988 de la carte (ou réparation nouvelle) ».

8. **Verdict : « ses défauts relèvent de l'import (R61 à R64), pas de la structure ».** Les preuves donnent la collation de la colonne pour cause du défaut des familles, et la fiche le redit en (6) ; (4) et (7) sont rattachés à R25 et à #192, hors de R61 à R64 ; R63 répare l'effet d'une migration, pas de l'import. `sed -n 30,32p database/audit/preuves/sirene_entreprises.md` → « Colonnes texte en `utf8mb4_unicode_ci`, qui ignore la casse et les accents dans toute comparaison (cause du défaut (3) de Q8). » ; fiche, (6) : « la collation ignorant la casse ». Correction : « ses défauts relèvent de l'import, d'une migration trompée par la collation de `famille`, du tri de la liste et des clés de la carte (R61 à R64, R25, #192) ; aucun n'impose de changer la table ».

9. **(forme) La commande de « Lue par » ne montre pas les lecteurs qu'elle nomme.** Elle ne trouve que `SireneRepository` et un commentaire du front ; les pages, la carte et l'export appellent le dépôt. `git grep -n -e sirene_entreprises -e SireneEntreprise -- resources/js` → `resources/js/types/index.ts:471: * Toutes viennent de `sirene_entreprises` : la fiche ne coûte qu'une lecture sur clé unique.` La commande qui les montre : `git grep -n -e 'sireneRepository->' -e 'repository->getEntreprise' -e 'repository->getDerniere' -- app` → `CarteController.php:617` · `:1050` · `EntreprisesActivesController.php:47` · `:55` · `:72` (plus `:53` et `:54`, `getDistinctFamilles()` et `getDistinctDepartements()`, preuves Q4).

10. **(preuves) L'usage déduit du cache de prod tombe pendant la panne du site.** Preuves Q4 (l. 342-346) : « Supposé : ni la page ni la vue Tableau n'ont été ouvertes depuis le dernier vidage complet du cache » ; Q9 (l. 643-644) : « Usage : aucune trace … depuis le déploiement du 2026-10-22 ». Le site rendait des 502 du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC, dès 2 min 21 s après le repère de déploiement (21:23:24 UTC) ; la lecture du cache du 2026-10-25 (sortie versionnée à 10:36:25 UTC) tombe dans la panne : aucune page n'a pu écrire de clé, et l'absence ne dit rien de l'usage. `sed -n 487,489p database/audit/preuves/sessions.md` → « le site a rendu des erreurs / 502 du 2026-10-22 21:25:45 UTC au 2026-10-26 08:18 UTC (14876 refus de connexion dans le journal / de nginx) » ; `sed -n 353p database/audit/preuves/sirene_entreprises.md` → `deploy-20261022-212324 2026-10-22 21:23:24 +0000 · …` ; `git log -1 --format='%h %ad' --date=iso -- database/audit/complement-divers-prod.txt` → `0f4e8a4 2026-10-25 11:36:25 +0100`. La fiche ne reprend pas cet usage ; à corriger dans les preuves : « usage non mesurable : site en panne de 2 min 21 s après le déploiement jusqu'après le relevé ».


### Doutes

1. « Lue par » ne cite que le cache `carte.actives_count.*` ; les trois caches du module (`entreprises_actives.total.v1`, `.familles.v2`, `.departements.v1`, 86400 s), purgés par l'import avant et après et vidés par chaque déploiement, manquent. Omission plutôt qu'erreur. `grep -n -E "ENTREPRISES_ACTIVES_(TOTAL|FAMILLES|DEPARTEMENTS) =|ENTREPRISES_ACTIVES_TTL =" app/Support/CacheKeys.php` → lignes `73`, `75`, `77` et `259: const ENTREPRISES_ACTIVES_TTL = 86400;`.

### Sort des erreurs (2026-10-26)

Vérification des corrections de la fiche : `awk '/^### sirene_entreprises$/,/^- Preuves/' audit-base.md` (fiche relue après correction).

1. Corrigée dans la fiche (Rôle : heure prise par la passe 2, aucun réimport depuis).
2. Corrigée dans la fiche (Fiabilité (1) et (3) : « en dev »).
3. Corrigée dans la fiche (Fiabilité (1) : « n'y lit jamais cette valeur »).
4. Corrigée dans la fiche (Fiabilité (2) : « NAF 1993 ou rév. 1 »).
5. Corrigée dans la fiche (Fiabilité (4) : rattachée à R84, tri par défaut de la liste, au lieu de R25).
6. Corrigée dans la fiche (Fiabilité (5) : « en dev », SIREN de la radiation supposé).
7. Corrigée dans la fiche (Fiabilité (7) : clés de la carte, R85, au lieu de #192).
8. Corrigée dans la fiche (Verdict : import, migration, collation et affichage).
9. Corrigée dans la fiche (Lue par : commande qui montre les appelants de `SireneRepository`).
10. Corrigée dans ces preuves : le fait juste est celui que donne l'erreur ci-dessus, qui prime sur la phrase citée : le cache du 2026-10-25 a été lu pendant la panne du site (#304), son absence de clé ne dit rien de l'usage.

## Écarts A/B tranchés par la fusion (2026-10-25)

Écarts entre les relevés A et B (gardés hors dépôt) qui portent sur cette table ; chaque fait d'un
seul relevé n'est gardé que reprouvé par la commande citée à la question indiquée.

1. Écart A/B tranché : A, Q8 (6), « familles en dev : exactement les 25 slugs de `familles.json` » /
   B, Q8 (2), 25 slugs et 201936 lignes `Immobilier` → retenu B : 26 valeurs exactes, `Immobilier`
   201936 (ids 1164384 à 4318204) et `immobilier` 50000 (ids 8 à 1164380) ; le regroupement de A
   passait par la collation, qui confond les deux. Q8 (3) : `echo "SELECT CAST(famille AS CHAR CHARACTER SET utf8mb4) COLLATE utf8mb4_bin famille_exacte, COUNT(*) lignes, MIN(id), MAX(id) FROM sirene_entreprises GROUP BY famille_exacte ORDER BY famille_exacte;" | $DB` (15:30 UTC, 3.8 s) → `Immobilier 201936 1164384 4318204` … `immobilier 50000 8 1164380` … (26 lignes).
2. Écart A/B tranché : A, cause de `est_employeur` = colonne présente mais jamais `O` (supposé) / B,
   cause inconnue, colonne absente ou jamais `O` → retenu A, prouvé : une colonne absente arrête
   l'import (avertissement changé en exception), donc la colonne y était et ne valait jamais `O` ;
   la raison est hors base (question). Q8 (1) : `docker compose exec -T app php -r '…'` → `Warning: Undefined array key "caractereEmployeurUniteLegale"` ;
   `grep -n -E 'error_reporting\(|throw new ErrorException' vendor/laravel/framework/src/Illuminate/Foundation/Bootstrap/HandleExceptions.php` → `47: error_reporting(-1);` `76: throw new ErrorException(…)`.
3. Écart A/B tranché : A, Q6, version du code de l'import (libellés ou slugs) « non établie » / B,
   Q6, libellés, code d'avant `0c48bcd` → retenu B : la coupure exacte à 50000 lignes `immobilier`
   (les premières par id) est la trace de W3 passée sur des libellés, et la prod avait alors le code à
   libellés (`28a4e5c`, `v0.55.0` à 12:53:18 UTC). Q6 : `git log --format='%h' 28a4e5c | grep -c -E '^(0c48bcd|33b7641|e306036|dbc56ed)$'` → `0`.
4. Écart A/B tranché : A, Q8 (2), affirme le sens des anciennes divisions (52 « commerce de détail
   en rév. 1 », 55 « hôtels et restaurants ») / B, supposé, nomenclature absente du dépôt → retenu
   B : supposé. Q8 (2) : `git grep -n -i -E 'nomenclatureActivite|NAFRev1|NAF ?1993|NAP ?600' -- app config resources database ':!database/audit'` → seule `InseeDto.php:46` (l'API).
5. Écart A/B tranché : A, Q1, la table « n'est pas parmi les 34 tables recréées par la
   restauration » et sa date du 18 a une cause inconnue / B, Q1 et Contradictions, rechargée par la
   restauration puis datée par un `ALTER` → retenu : contenu de la copie (Q7), date d'une opération
   de structure, supposé ; indices nouveaux de la fusion : le trou de 3 min 48 s à sa place
   alphabétique et la date de `companies`, celle de sa migration d'ENUM. Q1 : `echo "SELECT table_name, create_time … ORDER BY create_time, table_name;" | $DB` → `sessions 15:08:12` · `sirene_sieges 15:12:00` · `sirene_entreprises 2026-08-18 14:40:07` · `companies 2026-08-20 09:01:29` ; `git log … 2026_08_20_000001_widen_companies_source_enum.php` → `0ee6067 2026-08-20 11:03:51 +0200`.
6. Écart A/B tranché : A, Q1, `5d996dc` change « 5 lignes, toutes de commentaire » / B, « 4 lignes de
   commentaire » → les deux justes : A comptait trois migrations, B deux (000001 et 000004) ; retenu :
   commentaires seulement. Q1 : `git show 5d996dc --format= -- <000001> <000004> | grep -c -E '^[-+][^-+]'` → `8` (4 lignes remplacées) ; avec 000002 : 5 lignes remplacées.
7. Écart A/B tranché : A, Q8 (3), « 617 après le 2026-08-17 » / B, Q8 (5), « 1568 après la date du
   stock » et 4 nulles → les deux justes, seuils différents ; retenu les trois chiffres, et la cause
   des 4 nulles (garde de l'import, B) ramenée à « valeur vide ou rejetée, non établi ». Q8 (4) :
   `echo "SELECT SUM(date_creation > '2026-10-25'), SUM(date_creation > '2026-08-17'), SUM(date_creation > '2026-07-31'), SUM(date_creation = '1900-01-01'), SUM(date_creation IS NULL), MAX(date_creation) FROM sirene_entreprises;" | $DB` → `143 617 1568 8384 4 2027-07-24`.
8. Écart A/B tranché : A, Q9, « cinq pages de 25 et le début de la sixième » / B, Q9, « environ six
   pages de 25 » → retenu : 5 pages de 25 et 18 lignes, 25 lignes par page par défaut. Q4, L1 :
   `sed -n 46,56p …EntreprisesActivesController.php` → `(int) $request->input('per_page', 25)` ; Q8 (4) → `143`.
9. Écart A/B tranché : A, Q4 R2, lien vers `/entreprise/{siren}` posé « que si `in_companies` » / B,
   Q4 R2, sur `is_target` ou `in_companies` → retenu B. Q4, L2 : `grep -n -E 'presence\.(is_target|in_companies)|entreprise\.show' resources/js/pages/ModuleEntreprisesActives/Detail.tsx` → `162: {presence.is_target && (` `164: href={route('entreprise.show', {` `193: {presence.in_companies &&`.
10. Écart A/B tranché : A, Q4 R3, compte du Marché « sauf sous recherche texte » / B, Q4 R4, sauf sous
    recherche texte et quand le Marché est la source affichée → retenu B. Q4, L4 : `sed -n '544,548p;564,577p' app/Http/Controllers/CarteController.php` → `$known[$data['tab']] = $data['total'];` `if (isset($known[$layer])) {`.
11. Écart A/B tranché : A, Q4, date du dernier vidage complet du cache « non lue » / B, Q5, repère
    `deploy-20261022-212324` → retenu B comme repère : l'étiquette est posée après un déploiement
    réussi, qui vide le cache ; supposé : aucun vidage complet depuis. Q4 : `git for-each-ref --sort=-creatordate --count=2 …` → `deploy-20261022-212324 2026-10-22 21:23:24 +0000` ; `.github/workflows/deploy.yml` l. 63-71 (`NEXT_TAG="deploy-$(date -u +%Y%m%d-%H%M%S)"`).
12. Faits d'un seul relevé, reprouvés (sortie à la question citée) : collation insensible à la casse
    et aux accents (B ; la fusion ajoute les accents), Q1 ; `innodb_autoinc_lock_mode` = 2 (B), Q1 ;
    index de famille recréés en dernier (A), Q1 ; booléens convertis à la main (A), Q2 ; SIREN de
    9 caractères et millésime 2008 (B), `approxHeadcount()` à 0 pour `NN`, `00` et tout code inconnu
    (A), aucune colonne d'adresse étrangère lue (B), volumes et fichiers de reprise (A), Q3 ; export à
    25000 lignes en pages de 1000 et `familleLabel()` (B), barème `30e98c4` (B), Q4 ; 16434 radiées
    (B), Q8 (6) ; 713 sièges sans code postal (B), Q8 (5) ; 20621 formes juridiques vides et les
    8 codes absents (B), Q8 (7) ; commentaire « 5,3 % » (B), Q8 (8).
13. Fait d'un seul relevé, non repris : A, Q4 R3, l'export du Marché « sans enrichissement » (non
    reprouvé : sans objet pour cette table).
14. Fait d'un seul relevé, écarté : B, « Hors des quatre tables », des `Immobilier` laissés de même
    dans `vendeur_potentiels` (supposé) → écarté en dev : 0 sur 252084 lignes (36588 `immobilier`),
    et sous 50000 lignes d'un libellé la boucle de W3 va jusqu'au bout.
    `echo "SELECT COUNT(*) lignes, SUM(CAST(famille AS BINARY) = 'Immobilier') libelle_Immobilier, SUM(CAST(famille AS BINARY) = 'immobilier') slug_immobilier FROM vendeur_potentiels;" | $DB` (vers 15:45 UTC) → `252084 0 36588`.

## Chantier B1 — retrait de `sirene_ent_famille_dept_idx` (2026-11-02, #320)

Migration `2026_11_02_000005_drop_duplicate_indexes`, jouée sur la dev par
`docker compose exec -T app php artisan migrate` (35.60 ms). Taille en prod avant retrait :
`grep -P '^RB3\tsirene_entreprises\.' database/audit/remesure-b1-prod.txt` →
`RB3	sirene_entreprises.sirene_ent_famille_dept_idx	174.91` (Mo). L'index sort aussi de la liste
`INDEXES` de `naf:recompute-familles`, qui l'aurait recréé à son prochain passage, et de la
procédure NAF de `DEPLOY.md`.

Lecteur : le filtre secteur et plusieurs départements (`SireneRepository`). Commande, lancée sur
la dev avant puis après `migrate` :
`docker compose exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot "$MYSQL_DATABASE" -e "EXPLAIN SELECT COUNT(*) FROM sirene_entreprises WHERE famille IN (\"btp_construction\") AND departement IN (\"75\",\"92\")"'`

Avant (2026-11-02 21:37:55 UTC) :
```
type range · possible_keys sirene_ent_dept_famille_idx,sirene_ent_famille_dept_idx,sirene_ent_famille_idx · key sirene_ent_famille_dept_idx · key_len 418 · rows 95666 · Using where; Using index
```
Après (2026-11-02 21:39:22 UTC) :
```
type range · possible_keys sirene_ent_dept_famille_idx,sirene_ent_famille_idx · key sirene_ent_dept_famille_idx · key_len 418 · rows 96668 · Using where; Using index
```
Même accès (`range` couvrant sur les deux colonnes, 418 octets) par l'index aux colonnes
inversées ; `rows` est une estimation de l'optimiseur, pas un compte. Le coût mesuré des deux
chemins était le même (Q10 : `actual time=55` contre `54.6`, 48744 lignes).

Après `migrate`, `docker compose exec -T app php artisan naf:recompute-familles --dry-run` ne
signale aucun index absent :
```
  sirene_entreprises     0 ligne(s) à reclasser
  vendeur_potentiels     0 ligne(s) à reclasser

[DRY-RUN] 0 ligne(s) seraient reclassées.
```

Pendant les mesures, aucune tâche planifiée n'écrit la table : entre 22:37 et 22:40 Paris,
`bootstrap/app.php` ne lance que les `*:warm` de 30 min, aux créneaux :00 et :30, qui ne font que
lire.
