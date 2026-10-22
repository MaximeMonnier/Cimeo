# bodacc_scan

Preuves fusionnées des relevés A et B (#288, étape 3 de `database/audit/METHODE.md`), 2026-10-20.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `EXPLAIN` seulement). Prod = `database/audit/mesures-prod-2026-10-20.txt`
et `database/audit/complement-bodacc-prod.txt`. `API <début> <fin> <famille>` = GET de lecture sur
l'API BODACC, dont on lit `nhits` :
`curl -s -G 'https://bodacc-datadila.opendatasoft.com/api/records/1.0/search/' --data-urlencode 'dataset=annonces-commerciales' --data-urlencode 'q=dateparution >= <début> AND dateparution <= <fin>' --data-urlencode 'refine.familleavis=<famille>' --data-urlencode 'rows=0'`,
le filtre des requêtes du scan (Q3). Heures en UTC, sauf « Paris ». Commandes lancées depuis la
racine du dépôt. Mesures de dev du 2026-10-20 entre 13:27 et 14:19 UTC, heure donnée avec chaque
extrait : les crons qui écrivent la table avaient fini à 04:47 UTC ; le suivant,
`bodacc:reenrich-cession-naf`, a démarré à 14:00 UTC et ne touche que les SIREN de cession sans NAF
(W4, Q3). Une commande qui ne reprend qu'une partie des colonnes d'une requête lancée rend les
mêmes valeurs pour ces colonnes. La dev porte les mêmes lignes 2022-2025 que la prod, pas les
mêmes lignes 2026 (Q7).

## Q1 — Schéma

- 37 colonnes (dev, 13:27). Deux ENUM : `type_annonce` (trois valeurs, sans défaut) et
  `cession_type` (défaut `unknown`). Défauts figés sur 2025 : `scan_year` 2025, `source`
  `bodacc_2025`. `devise_capital` vaut `EUR` et `inpi_has_bilans_pdf` 0 par défaut.
  `nb_etablissements` et `nb_representants` sont des `tinyint unsigned` (0 à 255). Trois colonnes
  JSON. `categorie_vente` est en utf8mb4.
  `echo "SHOW CREATE TABLE bodacc_scan\G" | $DB`
  ```
  `scan_year` smallint unsigned NOT NULL DEFAULT '2025',
  `type_annonce` enum('cession_fonds','modification','radiation') … NOT NULL,
  `cession_type` enum('amiable','judiciaire','unknown') … NOT NULL DEFAULT 'unknown',
  `categorie_vente` varchar(150) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `code_naf` varchar(6) …   `code_postal` char(5) …   `date_naissance_dirigeant` varchar(10) …
  `bodacc_raw` json DEFAULT NULL,   `sirene_raw` json DEFAULT NULL,   `inpi_raw` json DEFAULT NULL,
  `devise_capital` varchar(10) … DEFAULT 'EUR',
  `nb_etablissements` tinyint unsigned DEFAULT NULL,   `nb_representants` tinyint unsigned DEFAULT NULL,
  `inpi_has_bilans_pdf` tinyint(1) DEFAULT '0',
  `source` varchar(50) … NOT NULL DEFAULT 'bodacc_2025',
  ) ENGINE=InnoDB AUTO_INCREMENT=1389854 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  ```
- La prod a les mêmes 37 colonnes dans le même ordre (prod ; `mesures-base.sql` les liste par
  `ordinal_position`).
  `awk -F'\t' '$1=="bodacc_scan"{print $2}' database/audit/mesures-prod-2026-10-20.txt | python3 -I -c 'import json,sys; c=json.load(sys.stdin)["colonnes"]; print(len(c), ",".join(c))'` ;
  `echo "SELECT COUNT(*), GROUP_CONCAT(column_name ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan';" | $DB`
  ```
  37 id,scan_year,siren,raison_sociale,type_annonce,cession_type,categorie_vente,prix_cession,…,source,enriched_at,created_at,updated_at   (prod)
  37 id,scan_year,siren,raison_sociale,type_annonce,cession_type,categorie_vente,prix_cession,…,source,enriched_at,created_at,updated_at   (dev, 13:27)
  diff des deux listes : vide
  ```
- 24 index (dev, 13:27) : clé primaire, `UNIQUE (siren, type_annonce, date_publication,
  scan_year)` et 22 index secondaires, dont trois gardent le nom de l'ancienne table
  (`bodacc_scan_2025_type_annonce_index`, `…_siren_index`, `…_date_publication_index`). 13 index
  portent sur plusieurs colonnes, l'unique compris ; 6 commencent par `scan_year`, et
  `bodacc_scan_scan_year_index` est leur préfixe. Aucune clé étrangère. Index de prod non mesurés
  (supposé : identiques, mêmes migrations).
  `echo "SELECT COUNT(DISTINCT index_name), COUNT(DISTINCT IF(seq_in_index = 2, index_name, NULL)) FROM information_schema.STATISTICS WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan';" | $DB` ;
  `echo "SELECT GROUP_CONCAT(DISTINCT s.index_name) FROM information_schema.STATISTICS s WHERE s.table_schema = DATABASE() AND s.table_name = 'bodacc_scan' AND s.seq_in_index = 1 AND s.column_name = 'scan_year' AND EXISTS (SELECT 1 FROM information_schema.STATISTICS t WHERE t.table_schema = s.table_schema AND t.table_name = s.table_name AND t.index_name = s.index_name AND t.seq_in_index = 2);" | $DB` ;
  `echo "SELECT COUNT(*) FROM information_schema.KEY_COLUMN_USAGE WHERE table_schema = DATABASE() AND referenced_table_name IS NOT NULL AND (table_name = 'bodacc_scan' OR referenced_table_name = 'bodacc_scan');" | $DB`
  ```
  24	13
  bodacc_scan_year_date_idx,bodacc_scan_year_naf_idx,bodacc_scan_year_raison_idx,bodacc_scan_year_type_date_idx,bodacc_scan_year_type_idx,bodacc_scan_year_type_siren_idx
  0
  ```
- L'index `(type_annonce)` est gardé volontairement à côté des trois index menés par
  `type_annonce` ; le même commentaire chiffre la vue d'ensemble à froid (code).
  `sed -n 15,22p database/migrations/2026_06_01_000001_add_vue_ensemble_covering_indexes_to_bodacc_scan.php`
  ```
   * Ces index COUVRANTS menés par `type_annonce` rendent les agrégats index-only :
   *   – (type_annonce, cession_type)     → agrégat `buildVueEnsembleData`
   * Page cold ~74 s → ~12 s.
   * ⚠️ L'index mono-colonne `(type_annonce)` est CONSERVÉ volontairement : il reste le plus étroit
  ```
- Taille (dev, 13:27) : 8161 Mo de données et 865 Mo d'index ; la table a été recréée le
  2026-08-17 à 15:00:19 (Q7). Prod : 14163,52 Mo (Q7).
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT ROUND(data_length/1048576), ROUND(index_length/1048576), create_time FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan';" | $DB`
  ```
  8161	865	2026-08-17 15:00:19
  ```
- `CessionsRepository` dit `categorie_vente` « stockée en latin1 » et indexée ; elle est en
  utf8mb4, et le filtre `CONVERT(categorie_vente USING utf8)` empêche tout accès par plage à
  `bodacc_scan_categorie_vente_idx` : seul, il parcourt l'index entier ; dans le filtre réel des
  cessions, l'optimiseur prend un autre index (code ; dev, 13:28).
  `sed -n 1294,1300p app/Repository/CessionsRepository.php` ;
  `echo "EXPLAIN SELECT COUNT(*) FROM bodacc_scan WHERE type_annonce='cession_fonds' AND (CONVERT(categorie_vente USING utf8) NOT LIKE 'Apport%' AND CONVERT(categorie_vente USING utf8) NOT LIKE 'Attribution%' OR categorie_vente IS NULL)\G EXPLAIN SELECT COUNT(*) FROM bodacc_scan WHERE CONVERT(categorie_vente USING utf8) LIKE 'Apport%'\G EXPLAIN SELECT COUNT(*) FROM bodacc_scan WHERE categorie_vente LIKE 'Apport%'\G" | $DB`
  ```
   * La colonne est stockée en latin1 ; sans CONVERT, les `LIKE` sur libellés
   * Indexée par `bodacc_scan_categorie_vente_idx`.
  filtre réel  : key: bodacc_scan_type_cession_idx     rows: 422832  Extra: Using where
  CONVERT seul : possible_keys: NULL  key: bodacc_scan_categorie_vente_idx  rows: 972094  Extra: Using where; Using index
  sans CONVERT : possible_keys: bodacc_scan_categorie_vente_idx  key: bodacc_scan_categorie_vente_idx  rows: 2640
  ```
- 15 migrations ont créé ou changé la table ; deux seulement ont été modifiées après leur ajout.
  La table `migrations` de dev les porte toutes, plus celle de `bodacc_scan_jobs` qui répond au
  même filtre : 16 lignes, lots 12 à 30 (git ; dev, 13:27).
  `for f in $(git ls-files 'database/migrations/*bodacc_scan*' 'database/migrations/*canonicalize_naf*' | grep -v scan_jobs); do echo "$(basename $f .php | cut -c1-17): ajout $(git log --diff-filter=A --format='%h %ad' --date=short -- $f) | modifs $(git log --diff-filter=M --format='%h %ad' --date=short -- $f | tr '\n' ' ')"; done` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration LIKE '%bodacc_scan%' OR migration LIKE '%canonicalize_naf%' ORDER BY id;" | $DB`
  ```
  2026_03_03_100002: ajout 2e51152 2026-03-03 |      2026_03_04_100001: ajout 06efe7a 2026-03-04 |
  2026_03_06_100001: ajout 1d73b30 2026-03-06 |      2026_03_07_100001: ajout f2fb14e 2026-03-07 |
  2026_03_10_100001: ajout d3f840d 2026-03-10 |      2026_04_07_000002: ajout 6515eec 2026-04-07 |
  2026_04_10_155042: ajout 413d8a2 2026-04-10 |      2026_04_10_155811: ajout 4fe447a 2026-04-10 |
  2026_04_19_122833: ajout 600385a 2026-04-19 |      2026_04_20_100000: ajout 2324310 2026-04-20 |
  2026_04_24_100000: ajout 2b69423 2026-04-24 |      2026_04_24_120000: ajout 2b69423 2026-04-24 |
  2026_05_29_000001: ajout 7aefb74 2026-05-29 |
  2026_06_01_000001: ajout e575572 2026-06-01 | modifs 5d996dc 2026-09-22 7d3426f 2026-08-14
  2026_08_17_000001: ajout 0c48bcd 2026-08-17 | modifs dbc56ed 2026-08-18
  16 lignes, de 2026_03_03_100002_create_bodacc_scan_2025_table 12 à 2026_08_17_000001_canonicalize_naf_code_format 30,
  dont 2026_03_03_100004_create_bodacc_scan_jobs_table 12
  ```
- Deux migrations écrivent des données : `06efe7a` met `scan_year = 2025` sur toutes les lignes
  existantes ; `0c48bcd` réécrit au format pointé les `code_naf` non pointés de 3 à 5 caractères
  (code).
  `grep -n "update(\['scan_year'" database/migrations/2026_03_04_100001_rename_bodacc_scan_2025_add_scan_year.php` ;
  `sed -n '25p;67p;115,116p' database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php`
  ```
  27:        DB::table('bodacc_scan')->update(['scan_year' => 2025]);
          'bodacc_scan'        => 'code_naf',
                      ->update([$colonne => DB::raw($naf->buildNormalizeSQL($colonne))]);
              AND {$colonne} NOT LIKE '%.%'
              AND CHAR_LENGTH({$colonne}) BETWEEN 3 AND 5
  ```
- Aucune migration ne change un ENUM de la table après sa création ; la migration générique
  utf8mb4 vise trois autres tables ; pas de dump `database/schema` (code).
  `git grep -n -i -E "enum|MODIFY|->change\(\)" -- 'database/migrations/*bodacc_scan*' | grep -v scan_jobs` ;
  `grep -n "ALTER TABLE" database/migrations/2026_03_25_000000_fix_utf8mb4_text_columns.php` ; `ls database/`
  ```
  …create_bodacc_scan_2025_table.php:15: $table->enum('type_annonce', ['cession_fonds', 'modification', 'radiation']);
  …add_cession_type_to_bodacc_scan.php:19: $table->enum('cession_type', ['amiable', 'judiciaire', 'unknown'])
  ALTER TABLE `difficulty_reasons` | `enrichment_logs` | `bodacc_announcements` (deux fois)
  audit  factories  migrations  seeders
  ```
- Mode strict : la base de dev l'a (dev, 13:49), et l'application le pose sur ses connexions
  MySQL, prod comprise (code).
  `echo "SELECT @@sql_mode;" | $DB` ; `grep -n "'strict'" config/database.php`
  ```
  ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION
  53:            'strict' => true,
  ```

## Q2 — Modèle

- `App\Models\BodaccScan` : `$table = 'bodacc_scan'`, `HasFactory`, 22 colonnes en `$fillable`,
  cinq casts ; ni `$guarded`, ni relation, ni scope, ni `SoftDeletes`, ni `booted()` (code).
  `grep -c -E "^\s+'[a-z_]+',$" app/Models/BodaccScan.php` ;
  `grep -n -E "=> '(date|array|datetime)'|guarded|function|SoftDeletes|use HasFactory|protected \\\$table" app/Models/BodaccScan.php`
  ```
  22
  15:    use HasFactory;
  17:    protected $table = 'bodacc_scan';
  45:        'date_publication' => 'date',          46:        'date_creation_entreprise' => 'date',
  47:        'bodacc_raw' => 'array',               48:        'sirene_raw' => 'array',
  49:        'enriched_at' => 'datetime',
  ```
- `BodaccScan` n'a pas en `$fillable` 12 colonnes (`cession_type` et les 11 colonnes INPI) et
  Eloquent n'est pas strict : une clé hors `$fillable` passée à `create()` ou `fill()` serait perdue
  sans erreur. Le seul écrivain Eloquent (`updateOrCreate`, Q3) ne passe que des clés de
  `$fillable` : les 20 clés de `parseAnnonce()` y sont toutes (code).
  `comm -13 <(grep -o -E "^ +'[a-z_]+',$" app/Models/BodaccScan.php | tr -d " '," | sort) <(echo "SELECT column_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'bodacc_scan';" | $DB | tail -n +2 | sort) | tr '\n' ' '` ;
  `git grep -n -E "shouldBeStrict|preventSilentlyDiscardingAttributes" -- app bootstrap config` ;
  `comm -23 <(sed -n 356,383p app/Services/BodaccScanService.php | grep -o -E "^ +'[a-z_]+'" | tr -d " '" | sort) <(grep -o -E "^ +'[a-z_]+',$" app/Models/BodaccScan.php | tr -d " '," | sort)`
  ```
  capital_social cession_type created_at date_naissance_dirigeant devise_capital fonction_dirigeant forme_juridique_inpi id
  inpi_enriched_at inpi_has_bilans_pdf inpi_raw nb_etablissements nb_representants nom_dirigeant updated_at
  (aucune ligne)
  (aucune ligne : 20 clés écrites, toutes en $fillable)
  ```
- `App\Models\BodaccScan2025` : même table, scope global `scan_year = 2025`, `creating` qui pose
  `scan_year ??= 2025` ; `$fillable` = les 18 premières colonnes de `BodaccScan` et les 10 colonnes
  INPI, sans `cession_type`, `date_naissance_dirigeant` ni les quatre colonnes de cession ; casts
  INPI (`inpi_raw` array, `inpi_has_bilans_pdf` boolean, `inpi_enriched_at` datetime) (code).
  `sed -n '18,71p' app/Models/BodaccScan2025.php | grep -n -E "inpi|addGlobalScope|scan_year|creating"`
  ```
  'capital_social', … 'inpi_raw', 'inpi_enriched_at',
  'inpi_raw' => 'array', 'inpi_has_bilans_pdf' => 'boolean', 'inpi_enriched_at' => 'datetime',
  static::addGlobalScope('scan_year_2025', function (Builder $builder) { $builder->where('scan_year', 2025);
  static::creating(function (self $model) { $model->scan_year ??= 2025;
  ```
- `BodaccScan2025` ne sert à aucun code de production : un `use` sans appel dans
  `BodaccScanService.php` et le test du service ; le docblock de `BodaccScan` conseille pourtant de
  le préférer pour 2025 (code).
  `git grep -n "BodaccScan2025" -- app database resources routes bootstrap config | grep -v "^app/Models/BodaccScan2025.php"` ;
  `git grep -l "BodaccScan2025" -- tests`
  ```
  app/Models/BodaccScan.php:11: * Pour l'année 2025 uniquement, préférer BodaccScan2025 (global scope automatique).
  app/Services/BodaccScanService.php:9:use App\Models\BodaccScan2025;
  tests/Unit/Services/BodaccScanServiceTest.php
  ```
- Aucun cast sur `inpi_raw`, `inpi_has_bilans_pdf`, `inpi_enriched_at` dans `BodaccScan`, et
  aucun lecteur ne lit ces attributs par le modèle : la fiche cession lit la ligne par `DB::table`
  et décode `inpi_raw` elle-même (code).
  `git grep -n -E -e "->(inpi_raw|inpi_has_bilans_pdf|inpi_enriched_at)\b" -- app | grep -i -E "cession|vendeur|entreprise"` ;
  `sed -n '18p;138p' app/Http/Controllers/ModuleCessions/CessionsDetailController.php` ; `sed -n 387p app/Repository/VendeurRepository.php`
  ```
  CessionsDetailController.php:104/106/108: $primary->inpi_raw, ->inpi_has_bilans_pdf, ->inpi_enriched_at
  EntreprisesController.php:195: ($row->inpi_has_bilans_pdf ?? 0) ? 'Oui' : 'Non',
  VendeurRepository.php:494: 'inpi_enriched_at' => $first->inpi_enriched_at,
          $rows = DB::table('bodacc_scan')
          $raw = json_decode($inpiRaw, true);
          $rows = DB::table('bodacc_scan AS m')
  ```
- Le code n'écrit que des valeurs d'ENUM : `type_annonce` vient de `FAMILLE_TO_ENUM`,
  `cession_type` de `classify()` (`judiciaire` ou `amiable`). Aucun `INSERT IGNORE` ne vise la table
  (code).
  `sed -n 36,40p app/Services/BodaccScanService.php` ; `grep -n -E "return '(judiciaire|amiable)'" app/Console/Commands/ClassifyCessionsCommand.php` ;
  `git grep -n -i -E "insert ignore|insertOrIgnore" -- app database/migrations | grep -i bodacc_scan`
  ```
  'vente' => 'cession_fonds', 'modification' => 'modification', 'radiation' => 'radiation',
  168: return 'amiable';   173: return 'judiciaire';   177: return 'amiable';
  (aucune ligne)
  ```

## Q3 — Écrivains

- Aucun chemin ne supprime de ligne ; aucun job, observateur ni écouteur ne touche la table
  (code).
  `git grep -n -i -E "delete from bodacc_scan|truncate.*bodacc_scan|table\('bodacc_scan'\)[^;]*->(delete|truncate)|BodaccScan(2025)?::[^;]*(->|::)(delete|destroy|truncate|forceDelete)\(" -- app database routes bootstrap` ;
  `git grep -l -E "bodacc_scan([^_]|$)|BodaccScan\b" -- app/Jobs app/Observers app/Listeners app/Events`
  ```
  (aucune ligne)
  (aucune ligne)
  ```

### W1 — Scan BODACC : `BodaccScanService::parseAnnonce()` puis `upsertAnnonce()`

- `BodaccScan::updateOrCreate()` sur `(siren, type_annonce, date_publication, scan_year)` ; sur une
  ligne existante, Laravel fait `fill($values)->save()` : les 20 colonnes de `parseAnnonce()` sont
  réécrites, NULL compris. Jamais écrites : `enriched_at`, `sirene_raw`, `cession_type`, colonnes
  INPI (code).
  `sed -n 394,402p app/Services/BodaccScanService.php` ; `sed -n 741,742p vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php` ;
  `sed -n 356,383p app/Services/BodaccScanService.php | grep -o -E "^ +'[a-z_]+'" | tr -d " '" | tr '\n' ' '`
  ```
  $record = BodaccScan::updateOrCreate([ 'siren' …, 'type_annonce' …, 'date_publication' …, 'scan_year' … ], $parsed);
              if (! $instance->wasRecentlyCreated) {
                  $instance->fill($values)->save();
  siren raison_sociale type_annonce sous_type date_publication numero_annonce tribunal code_naf tranche_effectif adresse_siege
  code_postal forme_juridique date_creation_entreprise bodacc_raw scan_year source prix_cession siren_acheteur nom_acheteur categorie_vente
  ```
- Treize champs lus par le scan n'existent dans aucun des 1389853 JSON stockés : `raison_sociale`,
  `code_naf`, `tranche_effectif`, `forme_juridique` et `date_creation_entreprise` sont donc écrits
  NULL à chaque insertion ou réécriture. Le nom est dans `commercant`, rempli sur toutes les
  lignes, que le scan ne lit pas ; un test fige ce défaut (dev, 13:46-13:51 ; code).
  `echo "SELECT COUNT(*), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.denomination')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.nomprenom')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.activiteprincipaleetablissement')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.trancheeffectif')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.categoriejuridique')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.datecreationunitelegale')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.nomgreffe')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.numerovoie','$.fields.typevoie','$.fields.nomvoie')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.adresseSiegeSocial')), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.siren','$.fields.numeroImmatriculation')), SUM(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.commercant')),'') IS NOT NULL), SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.registre')) FROM bodacc_scan;" | $DB` ;
  `sed -n 131,141p tests/Unit/Services/BodaccScanServiceTest.php`
  ```
  1389853	0	0	0	0	0	0	0	0	0	0	1389853	1389853     (dev, 13:46)
   * ⚠️ DÉFAUT FIGÉ, non corrigé — `parseAnnonce()` lit `denomination` / `nomprenom`, or l'API
   * envoie `commercant`. …
          $this->assertNull($result['raison_sociale']);
  ```
- `siren` = les 9 premiers chiffres de `registre` sur toutes les lignes (dev, 13:46 ; code).
  `sed -n 564,575p app/Services/BodaccScanService.php | grep -n -E "foreach|substr"` ;
  `echo "SELECT COUNT(*), SUM(siren = LEFT(REGEXP_REPLACE(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.registre')),'[^0-9]',''),9)) FROM bodacc_scan;" | $DB`
  ```
  foreach (['siren', 'registre', 'numeroImmatriculation'] as $field) {
  return substr($digits, 0, 9);
  1389853	1389853
  ```
- `adresse_siege` vaut exactement « cp ville » sur les 1277089 lignes qui ont une adresse, dont
  43421 où `cp` porte plusieurs codes ; `code_postal` (5 premiers chiffres de `cp`) est vide sur
  112764 lignes, toutes sans `cp` ni `ville` dans le JSON : 333 cessions, 97589 modifications,
  14842 radiations (dev, 13:46 ; code).
  `sed -n 577,607p app/Services/BodaccScanService.php | grep -n -E "cp|ville|substr"` ;
  `echo "SELECT type_annonce, COUNT(NULLIF(adresse_siege,'')), SUM(adresse_siege = CONCAT(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.cp')),' ',JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.ville')))), SUM(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.cp')) LIKE '%,%'), SUM((code_postal IS NULL OR code_postal = '') AND NOT JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.cp') AND NOT JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.ville')), SUM((code_postal IS NULL OR code_postal = '') AND JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.cp')) FROM bodacc_scan GROUP BY type_annonce WITH ROLLUP;" | $DB`
  ```
  $fields['cp'] ?? null, $fields['ville'] ?? null,  …  return substr(preg_replace('/[^0-9]/', '', $fields['cp']), 0, 5) ?: null;
  cession_fonds  214094   214094   41434   333     0
  modification   489407   489407    1986   97589   0
  radiation      573248   573248       1   14842   0
  NULL          1277089  1277089   43421   112764  0
  ```
- `numero_annonce` = `publicationavis ?? numeroannonce`, soit la lettre du bulletin : `A` sur les
  214767 cessions, `B` sur les 1175086 modifications et radiations, aucune autre valeur (code ;
  dev, 13:44).
  `sed -n 362p app/Services/BodaccScanService.php` ;
  `echo "SELECT type_annonce = 'cession_fonds', SUM(numero_annonce = 'A'), SUM(numero_annonce = 'B'), SUM(numero_annonce IS NULL OR numero_annonce NOT IN ('A','B')) FROM bodacc_scan GROUP BY 1;" | $DB`
  ```
  'numero_annonce' => $this->truncate($fields['publicationavis'] ?? $fields['numeroannonce'] ?? null, 50),
  1	214767	0	0
  0	0	1175086	0
  ```
- `scan_year` = année scannée et `source` = `bodacc_<année>` sur toutes les lignes (code ; dev, 13:44).
  `sed -n '377,378p' app/Services/BodaccScanService.php` ;
  `echo "SELECT COUNT(*), SUM(source = CONCAT('bodacc_', scan_year)) FROM bodacc_scan;" | $DB`
  ```
  'scan_year' => $this->currentYear ?: 2025,   'source' => 'bodacc_' . ($this->currentYear ?: 2025),
  1389853	1389853
  ```
- Source : connecteur `BodaccScanConnector`, sans cache ; un mois par requête, `rows=100`,
  `sort=dateparution`, `q=dateparution >= … AND dateparution <= …`, `refine.familleavis` (code).
  `sed -n '45p;262,270p' app/Services/BodaccScanService.php | grep -n -E "Connector|send"` ;
  `sed -n 6,11p app/Http/Integrations/Bodacc/BodaccScanConnector.php` ; `sed -n 32,45p app/Http/Integrations/Bodacc/GetBodaccScanPage.php`
  ```
  protected BodaccScanConnector $bodaccConnector,      $response = $this->bodaccConnector->send($request);
   * Connecteur BODACC dédié au scan annuel — sans cache.
  $query = "dateparution >= {$this->dateMin} AND dateparution <= {$this->dateMax}";
  'rows' => $this->rows, 'start' => $this->start, 'sort' => 'dateparution',   $params['refine.familleavis'] = $this->familleAvis;
  ```
- Filtre de sélection : une annonce est ignorée si `registre` (ou `siren`) ne donne pas 9 chiffres,
  si `familleavis` n'est pas `vente`, `modification` ou `radiation`, ou sans `dateparution` (code).
  `sed -n 336,349p app/Services/BodaccScanService.php | grep -n -E "return null|FAMILLE_TO_ENUM|dateparution"`
  ```
  if ($siren === null) { return null; }   $typeAnnonce = self::FAMILLE_TO_ENUM[$familleAvis] ?? null;   $fields['dateparution'] ?? null
  ```
- Au-delà de 10000 résultats l'API répond HTTP 400 sans `nhits` : le code ne teste pas le statut,
  lit 0 page et passe au mois suivant ; le commentaire du code dit le contraire (« on reste sous
  ~100 pages »). Le journal de dev porte 19 refus de ce type, du 2026-10-03 au 2026-10-19 (code ;
  dev, journal local lu à 13:30).
  `sed -n '58,59p;273,275p' app/Services/BodaccScanService.php` ;
  `grep -h -o '"type":"bodacc_[a-z_]*","familleavis":"[a-z]*","page":101,"start":10000,"nhits":[0-9]*,"total_pages":[0-9]*,"records":[0-9]*,"http_status":[0-9]*' storage/logs/laravel.log | sort | uniq -c`
  ```
   * 10 000 résultats par requête (`start + rows ≤ 10 000`). Mois par mois, on reste sous
   * ~100 pages, loin de la limite.
                  $nhits      = (int) ($data['nhits'] ?? 0);
                  $records    = $data['records'] ?? [];
                  $totalPages = $nhits > 0 ? (int) ceil($nhits / $this->rowsPerPage) : 0;
       10 "type":"bodacc_b_modif","familleavis":"modification","page":101,"start":10000,"nhits":0,"total_pages":0,"records":0,"http_status":400
        9 "type":"bodacc_b_rad","familleavis":"radiation","page":101,"start":10000,"nhits":0,"total_pages":0,"records":0,"http_status":400
  ```
- Déclencheurs : cron `bodacc:scan-year <date('Y')> --resume --refresh=2` à 21:00 Paris,
  `withoutOverlapping(180)` ; une passe normale saute les jobs `done`, puis `--refresh=2` repasse le
  mois courant et le précédent de l'année courante seulement (rien pour une autre année) ; `--force`
  est neutralisé sur ces passes ; une passe intégrale enrichit 50 SIREN non enrichis de l'année à
  chaque page (`enrichLastBatch`), une passe mensuelle jamais. À la main : `bodacc:scan-year`,
  `bodacc:backfill --from … --to …` (code ; `schedule:list` dev).
  `docker compose exec -T app php artisan schedule:list | grep scan-year` ;
  `sed -n '119,121p;167,174p;316,318p;402,408p' app/Console/Commands/BodaccScanYearCommand.php`
  ```
  0    21 * * *  php artisan bodacc:scan-year 2026 --resume --refresh=2
  // `--force` est neutralisé pour ces passes par runYear lui-même (garde `$onlyMonth`).
  if ($year !== (int) date('Y')) { return []; }   $end = (int) date('n');   return range(max(1, $end - $count + 1), $end);
  if (!$dryRun && $onlyMonth === null) { $this->enrichLastBatch($service, $year, $scanType);
  $unenriched = BodaccScan::whereNull('enriched_at')->where('scan_year', $year)->select('siren')->distinct()->limit(50)
  ```
- La commande finit toujours par `SUCCESS` : `scanYear()` attrape toute exception et la consigne
  dans le job ou le journal (code).
  `sed -n 148p app/Console/Commands/BodaccScanYearCommand.php` ; `sed -n '206,217p' app/Services/BodaccScanService.php | grep -n -E "catch|failed|Log::error"`
  ```
          return self::SUCCESS;
  } catch (\Throwable $e) {   'status' => 'failed',   Log::error("BodaccScan: scan échoué pour {$scanType}/{$year}", [
  ```

### W2 — Enrichissement SIRENE : `BodaccScanService::enrichWithSirene()`

- Aucun appel si toutes les lignes visées sont déjà enrichies ; depuis `771dbf5` (2026-06-08), rien
  n'est écrit hors réponse 200 ou 404 ; l'écriture vise les lignes du SIREN à `enriched_at` NULL
  (de l'année, sauf `allYears`) : `raison_sociale = COALESCE(raison_sociale, '<dénomination ou
  chaîne vide>')`, `code_naf` (période 0, repli sur `$dto->activity`), `tranche_effectif`,
  `forme_juridique`, `date_creation_entreprise`, `sirene_raw`, `enriched_at`, et `updated_at` par le
  constructeur de requêtes Eloquent (code).
  `sed -n '419,425p;441,447p;459,482p' app/Services/BodaccScanService.php | grep -n -E "whereNull|exists|200|scan_year|COALESCE|activitePrincipale|categorieJuridique|dateCreation|sirene_raw|enriched_at'"` ;
  `sed -n 1266p vendor/laravel/framework/src/Illuminate/Database/Eloquent/Builder.php`
  ```
          return $this->toBase()->update($this->addUpdatedAtColumn($values));
  $checkQuery = BodaccScan::where('siren', $siren)->whereNull('enriched_at');   if (!$checkQuery->exists()) {
  if ($httpStatus !== 200 && $httpStatus !== 404) {
  $updateQuery = BodaccScan::where('siren', $siren)->whereNull('enriched_at');   $updateQuery->where('scan_year', $year);
  'COALESCE(raison_sociale, ' . …->quote($denomination ?? '') . ')'
  $periode['activitePrincipaleUniteLegale'] ?? $dto->activity   …   'sirene_raw' => json_encode($raw),   'enriched_at' => now(),
  ```
- `$dto->activity` est le nom de la nomenclature, pas un code : repli jamais observé (code ; dev, 13:44).
  `sed -n 46p app/DTO/Insee/InseeDto.php` ; `echo "SELECT SUM(code_naf LIKE 'NAF%') FROM bodacc_scan;" | $DB`
  ```
              activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,
  0
  ```
- Déclencheurs : crons `bodacc:enrich-sirene --year=2025` à 02:00, `--year=2024` à 03:00 et
  `--year=<date('Y')>` à 23:30 Paris, `--limit=10000 --delay=2000`, `withoutOverlapping(480)` ;
  sélection des SIREN distincts à `enriched_at` NULL, triés ; aucun cron pour 2022 et 2023 ; W1
  (`enrichLastBatch`), W4 ; route `POST /api/module-cessions/cessions/{siren}/enrich/sirene`
  (`throttle:10,1`, toutes années) (code ; `schedule:list` dev).
  `docker compose exec -T app php artisan schedule:list | grep enrich-sirene` ;
  `sed -n 60,63p app/Console/Commands/EnrichBodaccSireneCommand.php` ; `grep -n "enrich/sirene" routes/module_cessions.php`
  ```
  0    2  * * *  php artisan bodacc:enrich-sirene --year=2025 --limit=10000 --delay=2000
  0    3  * * *  php artisan bodacc:enrich-sirene --year=2024 --limit=10000 --delay=2000
  30   23 * * *  php artisan bodacc:enrich-sirene --year=2026 --limit=10000 --delay=2000
          $query = BodaccScan::whereNull('enriched_at') … ->distinct() ->orderBy('siren');
  50: Route::post('/cessions/{siren}/enrich/sirene', …)->middleware('throttle:10,1')
  ```
- Les réponses SIRENE sont mises en cache 24 h dans le store par défaut, réponses en échec exclues
  (code).
  `sed -n 18,27p app/Http/Integrations/Insee/InseeConnector.php | grep -n -E "store|86400"` ;
  `grep -n -A1 'response->failed' vendor/saloonphp/cache-plugin/src/Http/Middleware/CacheRecorderMiddleware.php`
  ```
          $store = app('cache')->store();        return 86400;
  34:        if ($response->failed()) {   35-            return;
  ```

### W3 — `bodacc:enrich-sirene --reset-errors` (manuel)

- Remet `enriched_at` et `sirene_raw` à NULL, par lots de 5000, sur les lignes dont `sirene_raw`
  porte `$.http_status_code` ; non planifié (code ; `schedule:list` dev).
  `sed -n '30p;180p' app/Console/Commands/EnrichBodaccSireneCommand.php` ; `grep -n "limit(5000)" app/Console/Commands/EnrichBodaccSireneCommand.php` ;
  `grep -n "reset-errors" bootstrap/app.php routes/console.php`
  ```
  {--reset-errors : Remet à NULL enriched_at/sirene_raw des lignes contenant une réponse d\'erreur API, puis s\'arrête}
              ->whereRaw("JSON_EXTRACT(sirene_raw, '$.http_status_code') IS NOT NULL");
  214:            $affected = (clone $query)->limit(5000)->update([
  bootstrap/app.php:128:        // crons sont des no-op tant que 2024-2025 sont enrichies à 100 %, mais `--reset-errors` est   (commentaire seul)
  ```

### W4 — `bodacc:reenrich-cession-naf --limit=3000 --delay=4500` (cron 16:00 Paris, `withoutOverlapping(300)`)

- Sélection : SIREN distincts de cessions hors rectificatif et annulation sans `code_naf`, triés,
  3000 au plus ; pour chacun, `enriched_at = NULL` sur toutes les lignes du SIREN (tous types,
  toutes années) puis W2 toutes années ; sur un refus de l'INSEE, les lignes restent à
  `enriched_at` NULL. Stock de dev : 459 SIREN, 466 lignes (code ; dev, 13:44).
  `sed -n '43,52p;77p;79p' app/Console/Commands/ReenrichCessionNafCommand.php | grep -n -E "cession_fonds|whereNotIn|code_naf|LENGTH|orderBy|enriched_at|enrichWithSirene"` ;
  `echo "SELECT COUNT(DISTINCT siren), COUNT(*), SUM(scan_year IN (2022,2023)), SUM(scan_year = 2026) FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif','annulation') AND (code_naf IS NULL OR code_naf = '') AND LENGTH(siren) = 9;" | $DB`
  ```
  ->where('type_annonce', 'cession_fonds') ->whereNotIn('sous_type', ['rectificatif', 'annulation'])
  ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', '')) ->whereRaw('LENGTH(siren) = 9') ->orderBy('siren')
  DB::table('bodacc_scan')->where('siren', $siren)->update(['enriched_at' => null]);   $service->enrichWithSirene($siren, 0, true);
  459	466	13	451
  ```

### W5 — Enrichissement INPI par l'API : `InpiEnrichmentService::enrichSiren()`

- Écrit par `DB::table` sur toutes les lignes du SIREN : `capital_social` (0 devient NULL),
  `devise_capital`, `forme_juridique_inpi`, `nb_etablissements`, `nb_representants`,
  `nom_dirigeant`, `fonction_dirigeant` (libellé de `RoleDirigeant::fromCode()`, jamais un code),
  `date_naissance_dirigeant`, `inpi_has_bilans_pdf`, `inpi_raw` (= `formality.content`),
  `inpi_enriched_at`, sans `COALESCE` : une valeur absente de la réponse écrit NULL. Sur un 404 :
  `inpi_enriched_at` seul. Sur une erreur : rien. Aucune borne à 255 sur `nb_*` (code).
  `sed -n '279,318p' app/Services/InpiEnrichmentService.php | grep -n -E "DB::table|whereNotNull|update|inpi_raw|inpi_enriched_at"` ;
  `sed -n '189,191p;213p;239,240p' app/Services/InpiEnrichmentService.php` ; `grep -n -c "min(255" app/Services/InpiEnrichmentService.php`
  ```
  DB::table('bodacc_scan')->where('siren', $siren)->whereNotNull('inpi_enriched_at')->exists();
  ->update(['inpi_enriched_at' => now()]);      (réponse introuvable)
  ->update(array_merge($parsed, [ 'inpi_raw' => json_encode($this->extractContent($raw)), 'inpi_enriched_at' => now(),
  'nom_dirigeant' => null, 'fonction_dirigeant' => null, 'date_naissance_dirigeant' => null,
  $parsed['fonction_dirigeant'] = $this->mapRoleCode((string) $role);
  if ($parsed['capital_social'] === 0) { $parsed['capital_social'] = null;
  0
  ```
- Déclencheurs : cron `bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600` à
  05:00 Paris, `withoutOverlapping(360)`, SIREN à `inpi_enriched_at` NULL, de 9 caractères, triés ;
  arrêt après 15 erreurs consécutives ; routes `POST …/cessions/{siren}/enrich/inpi` et
  `…/vendeurs/{siren}/enrich/inpi` (`force: true`). Le code situe le seuil de blocage de l'INPI à
  45 SIREN, sous la session de 200 du cron (supposé le matin : le cron est coupé chaque jour vers 45
  SIREN ; infirmé le soir par la prod, qui enrichit de 45 à 850 SIREN par jour, 45 ou 46 sur 5 jours
  sur 29 : § « Mesures de production du 2026-10-20 (soir) », P5) (code).
  `sed -n '31p;40p;55,59p;136,138p' app/Console/Commands/EnrichBodaccInpiCommand.php` ;
  `grep -n "enrich/inpi" routes/module_cessions.php routes/module_vendeur.php`
  ```
  private const CIRCUIT_BREAKER   = 15;   // Arrêt si N erreurs réseau consécutives (INPI down)
  // Plancher à 5 et non 50 : le seuil de blocage INPI est tombé à 45 SIREN (19/08/2026),
  ->whereRaw('LENGTH(siren) = 9') ->orderBy('siren');   $q->whereNull('inpi_enriched_at');
  // après 45 SIREN (~90 requêtes, 2 appels par SIREN), pas 230 comme écrit jusqu'ici.
  routes/module_cessions.php:51: Route::post('/cessions/{siren}/enrich/inpi', …
  routes/module_vendeur.php:29: Route::post('/vendeurs/{siren}/enrich/inpi', …
  ```

### W6 — Import du stock INPI : `inpi:import-formalites` (manuel)

- Table temporaire `MEMORY` (`capital_social INT` signé), puis
  `UPDATE bodacc_scan b JOIN _inpi_tmp t ON b.siren = t.siren` : `nom_dirigeant`,
  `fonction_dirigeant` (`qualites[0].libelle`, sinon `roleEntreprise` brut, donc un code),
  `date_naissance_dirigeant`, `capital_social`, `forme_juridique_inpi`, `nb_etablissements` et
  `nb_representants` (bornés à 255) ; sans `--force`, colonnes NULL seulement. N'écrit ni
  `inpi_enriched_at` ni `inpi_raw`. SIREN présents dans la table au lancement. Non planifié ; date
  d'exécution en prod non tracée (supposé : fin avril 2026, commits `e011692`…`ee1e289` du 27 au
  29/04 et libellé « Importé avr 2026 » de la page Admin) (code).
  `sed -n '91p;466,468p;486,487p;553p;558p;584p;596p' app/Console/Commands/ImportInpiFormalitesCommand.php` ;
  `grep -c -E "inpi_enriched_at|inpi_raw" app/Console/Commands/ImportInpiFormalitesCommand.php` ;
  `grep -n -o "Importé avr 2026" app/Services/AdminStatusService.php`
  ```
              ->distinct()->pluck('siren')
                      $fonctionDirigeant = $qualites[0]['libelle'] ?? null;
                  $fonctionDirigeant ??= $pouvoir['roleEntreprise'] ?? null;
  'nb_etablissements' => … min(255, $nbEtablissements) …   'nb_representants' => … min(255, $nbRepresentants) …
              capital_social           INT          NULL,
          ) ENGINE=MEMORY DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
                  UPDATE bodacc_scan b JOIN _inpi_tmp t ON b.siren = t.siren SET
                      b.nom_dirigeant            = IF(b.nom_dirigeant            IS NULL, t.nom_dirigeant,            b.nom_dirigeant),
  0
  342:Importé avr 2026
  ```

### W7 — `bodacc:fix-naf --api-limit=5000` (cron 06:00 Paris si `SCHEDULE_ENABLE_ANNUAIRE_TASKS`, `withoutOverlapping(360)`)

- Lignes à `code_naf` NULL ou vide : passe A depuis `bodacc_raw.fields.activiteprincipaleetablissement`
  (champ absent de tous les JSON, W1), B depuis `sirene_raw` périodes 0 à 9, C depuis
  `inpi_raw.activitePrincipale`, D par l'API Annuaire sur les 5000 premiers SIREN triés, réponse
  testée par `successful()`. Écrit `code_naf` seul par `DB::table`, sans toucher `updated_at`. La
  variable vaut `true` par défaut en prod (supposé : non surchargée sur le serveur, `.env` de prod
  non lu) (code).
  `sed -n 15,17p app/Console/Commands/FixBodaccNafCommand.php` ; `sed -n '209,212p;235p' app/Console/Commands/FixBodaccNafCommand.php` ;
  `grep -c updated_at app/Console/Commands/FixBodaccNafCommand.php` ; `grep -n SCHEDULE_ENABLE_ANNUAIRE_TASKS docker-compose.prod.yml bootstrap/app.php`
  ```
   * Pass A — bodacc_raw.fields.activiteprincipaleetablissement  (0 appel API)
   * Pass B — sirene_raw.uniteLegale.periodesUniteLegale[0..9]   (0 appel API, toutes les périodes)
   * Pass C — inpi_raw.activitePrincipale                        (0 appel API)
              ->distinct() ->orderBy('siren') ->limit($limit)          if ($response->successful()) {
  0
  docker-compose.prod.yml:42:      SCHEDULE_ENABLE_ANNUAIRE_TASKS: ${SCHEDULE_ENABLE_ANNUAIRE_TASKS:-true}
  docker-compose.prod.yml:84:      SCHEDULE_ENABLE_ANNUAIRE_TASKS: ${SCHEDULE_ENABLE_ANNUAIRE_TASKS:-true}
  bootstrap/app.php:34:        $enableAnnuaireTasks = filter_var(env('SCHEDULE_ENABLE_ANNUAIRE_TASKS', true), FILTER_VALIDATE_BOOLEAN);
  ```

### W8 à W11

- W8, `cessions:classify [--year] [--force]` : `cession_type` ligne à ligne sur les cessions
  `unknown` (toutes avec `--force`), mots-clés judiciaires dans `acte`, `typeavis_lib`,
  `familleavis_lib`, `registre`, sinon `amiable` ; non planifié (code).
  `sed -n '128,140p' app/Console/Commands/ClassifyCessionsCommand.php | grep -n -E "acte|typeavis_lib"` ;
  `for c in cessions:classify "bodacc:backfill " bodacc:backfill-fields inpi:import-formalites bodacc:sync-vendeurs companies:backfill-effectifs; do printf '%s %s\n' "$c" "$(grep -c -- "$c" bootstrap/app.php routes/console.php | tr '\n' ' ')"; done`
  ```
  if (!empty($fields['acte']) && is_string($fields['acte'])) {
  foreach (['typeavis_lib', 'familleavis_lib', 'registre'] as $key) {
  cessions:classify, bodacc:backfill, bodacc:backfill-fields, inpi:import-formalites, bodacc:sync-vendeurs, companies:backfill-effectifs :
  bootstrap/app.php:0 routes/console.php:0 pour chacune
  ```
- W9, `bodacc:backfill-fields` (manuel, `2b69423`) : prix, acquéreur et catégorie des cessions
  depuis `bodacc_raw` là où ils sont NULL, puis `date_creation_entreprise` NULL depuis
  `sirene_raw` (code).
  `grep -n -E "// Passe [12]|categorie_vente === null" app/Console/Commands/BackfillBodaccScanFieldsCommand.php`
  ```
  36:        // Passe 1 : prix_cession + siren_acheteur + nom_acheteur (cessions uniquement)
  79:                        if ($row->categorie_vente === null) {
  109:        // Passe 2 : date_creation_entreprise depuis sirene_raw (toutes lignes)
  ```
- W10, migrations de données : `06efe7a` et `0c48bcd` (Q1).
- W11, `DevDataSeeder` (fabrique `BodaccScanFactory`) : refuse de tourner hors `local` et
  `testing`, et `DatabaseSeeder` ne l'appelle pas (code).
  `sed -n 27,29p database/seeders/DevDataSeeder.php` ; `grep -c DevDataSeeder database/seeders/DatabaseSeeder.php`
  ```
          if (!app()->environment('local', 'testing')) {
              $this->command->error('DevDataSeeder must only run in local or testing environments. Aborting.');
  0
  ```
- Aucun test ne vérifie qu'une réécriture du scan garde les champs SIRENE : les tests
  d'`upsertAnnonce` couvrent la création, l'absence de doublon et la distinction des types (code).
  `grep -n "function test_upsert" tests/Unit/Services/BodaccScanServiceTest.php`
  ```
  201:    public function test_upsert_annonce_cree_l_enregistrement(): void
  213:    public function test_upsert_annonce_ne_cree_pas_de_doublon(): void
  223:    public function test_upsert_annonce_distingue_les_types_pour_un_meme_siren(): void
  ```

## Q4 — Lecteurs

Sur une cession, `siren` est l'acquéreur (Q8-5) : tout lecteur qui croise « SIREN de cession »
avec une autre table croise des acquéreurs.

- Tableau de bord Cessions (`GET /module-cessions` → `ModuleCessions/Dashboard`) : prop
  `vue_ensemble` (`StatsController::buildVueEnsembleData`, cache 600 s, réchauffé par aucune
  commande) et prop `synthese` (Q4, Synthèse). La page affiche le total des cessions et
  l'intersection de `synthese`, le pourcentage d'intersection, les nouvelles cessions sur 7 jours
  et la dernière publication de `vue_ensemble` ; les compteurs `modifications`, `radiations`,
  `cessions_judiciaires`, `cessions_amiables` sont typés, jamais affichés (code).
  `sed -n '141,142p;165p' app/Http/Controllers/ModuleCessions/StatsController.php` ;
  `git grep -n -E "cessionsVueEnsemble|buildVueEnsembleData" -- app` ;
  `grep -n -E "modifications|radiations|cessions_judiciaires|cessions_amiables|intersection|nouvelles_cessions|derniere_maj|cessions_total" resources/js/pages/ModuleCessions/Dashboard.tsx`
  ```
  'vue_ensemble' => $this->buildVueEnsembleData($year),
  return Cache::remember(CacheKeys::cessionsVueEnsemble($year), 600, function () use ($year) {
  StatsController.php:142 / :160 / :163 / :165, CacheKeys.php:225   (aucune commande)
  40: cessions_total: number;  41: cessions_judiciaires: number;  42: cessions_amiables: number;  43: modifications: number;  44: radiations: number;
  187: Dernière publi. BODACC : {formatDate(signaux.derniere_maj_bodacc)}   204: {fmt(synthese.cessions_total)}
  244: {fmt(synthese.intersection_count)}   246-249: vue_ensemble.intersection.pct_cessions   318: +{fmt(signaux.nouvelles_cessions_7j)}
  ```
- L'intersection de `vue_ensemble` compte des lignes de cession (rectificatifs compris) jointes aux
  cibles, celle de la Synthèse des entreprises distinctes hors rectificatif : le pourcentage affiché
  se calcule sur la première, le nombre affiché vient de la seconde. Dev 2025 : 285 lignes contre
  257 entreprises (code ; dev, 13:55).
  `sed -n '237,247p;279,283p' app/Http/Controllers/ModuleCessions/StatsController.php | grep -n -E "join|cession_fonds|count|pct"` ;
  `echo "SELECT (SELECT COUNT(*) FROM bodacc_scan bs JOIN companies c ON c.siren = bs.siren WHERE bs.type_annonce = 'cession_fonds' AND c.is_target = 1 AND c.deleted_at IS NULL AND bs.scan_year = 2025), (SELECT COUNT(DISTINCT c.id) FROM companies c JOIN (SELECT DISTINCT siren FROM bodacc_scan WHERE scan_year = 2025 AND type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif','annulation')) bs ON bs.siren = c.siren WHERE c.deleted_at IS NULL AND c.is_target = 1);" | $DB`
  ```
  ->join('companies as c', 'c.siren', '=', 'bs.siren') ->where('bs.type_annonce', 'cession_fonds')
  : $intersectionQuery->count();
  'pct_cessions' => $cessionsTotal > 0 ? round($intersectionCount / $cessionsTotal * 100, 1)
  285	257
  ```
- Synthèse (`GET /module-cessions/synthese` → `ModuleCessions/Synthese`, props `stats`, `carte`,
  `acquereurs`, `year`) : `getSyntheseStats()` (cessions hors rectificatif, intersection,
  valorisations, « volume réel » sur `prix_cession > 0` tous sous-types, valeur par secteur),
  `getSyntheseCarte()` (`LEFT(code_postal, 2)`), `getTopAcquereursByVolume()` (`WHERE scan_year = ?`).
  Caches 93600 s (stats, carte) et 3600 s (acquéreurs), vidés et réchauffés par
  `cessions:warm-marche` à 11:50 Paris pour les années 0 et 2022 à l'année courante. Année par
  défaut : 0 (code).
  `sed -n '36,40p;56,58p' app/Http/Controllers/ModuleCessions/SyntheseController.php` ; `sed -n '793,799p;911p;711p' app/Repository/CessionsRepository.php` ;
  `sed -n 31,37p app/Console/Commands/WarmMarcheCommand.php` ; `sed -n '769,771p' app/Repository/CessionsRepository.php`
  ```
  $year = $this->resolveYear($request);   …   $year = (int) $request->get('year', 0);
  'acquereurs' => $this->getTopAcquereursByVolume($year, 10),
  FROM bodacc_scan WHERE scan_year = ? AND type_annonce = 'cession_fonds' AND prix_cession > 0";
                  WHERE scan_year = ?
  Cache::forget(CacheKeys::cessionsSynthese($year)); … cessionsSyntheseCarte … cessionsTopAcquereursVolume($year, 10)); $repository->getSyntheseData($year);
  return self::selectableYears();
  ```
- Valeur par secteur de la Synthèse : jointure `bodacc_scan ⋈ companies ⋈ company_valuations` sans
  filtre `companies.deleted_at`, une ligne par cession : en dev 2025, 123 lignes jointes pour 119
  entreprises ; aucune entreprise supprimée n'y entre en dev (code ; dev, 13:55).
  `sed -n 915,920p app/Repository/CessionsRepository.php` ;
  `echo "SELECT COUNT(*), COUNT(DISTINCT companies.id), SUM(companies.deleted_at IS NOT NULL) FROM bodacc_scan JOIN companies ON bodacc_scan.siren = companies.siren JOIN company_valuations ON companies.id = company_valuations.company_id WHERE bodacc_scan.type_annonce = 'cession_fonds' AND bodacc_scan.sous_type NOT IN ('rectificatif','annulation') AND companies.is_target = 1 AND bodacc_scan.scan_year = 2025;" | $DB`
  ```
  $valeurQuery = DB::table('bodacc_scan') ->join('companies', …) ->join('company_valuations', …) ->where('companies.is_target', true)
  123	119	0
  ```
- Analyse sectorielle (`GET /module-cessions/analyse-sectorielle`) : `getAnalyseData()` =
  `getSecteurs`, `getCarte`, `getMensuel`, `getNafCodes`, `getAgeDirigeants`, sur les cessions hors
  rectificatif, hors apport et attribution, dédoublonnées sur `(siren, prix_cession)` toutes années.
  Les filtres type d'acte et département ne s'appliquent pas à tous les panneaux : la carte et la
  courbe ignorent le département, les panneaux NAF et âge ignorent type d'acte, département et
  dates. Caches 93600 s réchauffés à 11:45 Paris ; NAF et âge 1800 s (code).
  `sed -n '252p;292p' app/Repository/CessionsRepository.php` ;
  `sed -n 329,420p app/Repository/CessionsRepository.php | grep -c -E "applyTypeActe|departement|date_min"` ;
  `sed -n '339p;396p' app/Repository/CessionsRepository.php`
  ```
          $base = $this->buildBaseQuery($filters, withDept: false);      (getMensuel, getCarte)
  0
          return Cache::remember($cacheKey, 1800, function () use ($year, $famille, $top, $cessionType) {
          return Cache::remember($cacheKey, 1800, function () use ($year, $famille, $cessionType) {
  ```
- Comparaison (`GET /module-cessions/comparaison`) : comptes de toutes les cessions, rectificatifs
  et annulations compris (`computeKpis`, `isPartialYear`), caches 93600 s (code).
  `sed -n 1057,1062p app/Repository/CessionsRepository.php`
  ```
          $rows = BodaccScan::whereIn('scan_year', $years) ->where('type_annonce', 'cession_fonds') ->selectRaw('scan_year, COUNT(*) as total')
  ```
- Entreprises (`GET /module-cessions/entreprises` → `ModuleCessions/Entreprises`, prop
  `entreprises`, export `GET /api/module-cessions/entreprises/export`) : `buildFilteredQuery()`,
  nom reconstitué par `COALESCE(raison_sociale, JSON …)`, recherche par nom sur la colonne
  `raison_sociale`, année par défaut 2025, filtre `sous_type` sur la colonne ; tri sans départage
  par `id` ; total = nombre de lignes ; export sans `LIMIT` et sans prix, acquéreur ni date de
  naissance ; colonne Département = deux premiers caractères du code postal (code).
  `sed -n '1415,1417p;1508p;1512p' app/Repository/CessionsRepository.php` ;
  `sed -n '77,78p;107p;161p' app/Http/Controllers/ModuleCessions/EntreprisesController.php` ; `sed -n 166,172p app/Http/Controllers/ModuleCessions/EntreprisesController.php` ;
  `sed -n '480p;514p;900p;952p' resources/js/pages/ModuleCessions/Entreprises.tsx`
  ```
  $year = in_array((int) $request->get('scan_year', 2025), self::selectableYears(), true) ? (int) $request->get('scan_year', 2025) : 2025;
  $bodaccQuery->whereIn('sous_type', $sousTypes);            $q->where('raison_sociale', 'LIKE', "%{$search}%")
  $total = ($bodaccQuery ? (clone $bodaccQuery)->count() : 0) + ($rcsQuery ? (clone $rcsQuery)->count() : 0);
  ? (clone $bodaccQuery)->orderByRaw("{$bodaccSortRaw} {$sortDir}")->limit($need)->get()
  $rows = $wrapper->orderBy('date_signal', 'desc')->get();
  'SIREN', 'Raison sociale', 'Type signal', 'Sous-type', 'Type cession', 'Date', 'Code NAF', 'Tranche effectif', 'Code postal',
  'Forme juridique', 'SIRENE enrichi', 'Source', 'Capital social (€)', 'Dirigeant', 'Fonction dirigeant', 'Nb établissements', …
  {entreprises.total.toLocaleString('fr-FR')} entreprise{…} trouvée{…}
  {[0, 2025, 2024, 2023, 2022].map(y => (
  {row.raison_sociale ?? '—'}
  {row.code_postal ? row.code_postal.slice(0, 2) : '—'}
  ```
- Fiche cession (`GET /module-cessions/cessions/{siren}` → `ModuleCessions/CessionDetail`, props
  `cession`, `annonces`, `signaux`) : toutes les lignes du SIREN avec le même nom reconstitué,
  `numero_annonce`, `fonction_dirigeant` ; la date de naissance du dirigeant est lue dans
  `inpi_raw`, pas dans la colonne, avec un avertissement au journal quand `inpi_raw` n'a pas de clé
  `content` ; signaux = modifications du SIREN sur 24 mois (`getSignauxParSiren`), envoyés avec
  `numero_annonce` et `detail`, que la section n'affiche pas (code).
  `sed -n '104p;143,144p' app/Http/Controllers/ModuleCessions/CessionsDetailController.php` ; `sed -n 1717,1734p app/Repository/CessionsRepository.php | grep -n -E "numero_annonce|detail"` ;
  `sed -n 224,345p resources/js/pages/ModuleCessions/CessionDetail.tsx | grep -c -E "numero_annonce|\.detail"` ; `sed -n '421p;704p;710,713p' resources/js/pages/ModuleCessions/CessionDetail.tsx`
  ```
  'date_naissance_dirigeant'  => $this->extractDateNaissance($primary->inpi_raw),
  if (!isset($raw['content']) || !is_array($raw['content'])) { Log::warning('Structure inpi_raw inattendue pour extraction date de naissance', [
  'numero_annonce' => $row->numero_annonce,   'detail' => $row->modif_generales ?: null,
  0
  <h1 className="text-2xl font-bold">{cession.raison_sociale ?? '—'}</h1>
  {cession.cession_type && cession.cession_type !== 'unknown' && (
  {cession.numero_annonce && ( … value={<span className="font-mono text-xs">{cession.numero_annonce}</span>}
  ```
- Points d'API JSON sans appelant dans le front : `/api/module-cessions/{stats, stats/monthly,
  vue-ensemble, scan-jobs, synthese, comparaison/*, analyse/*}`. Le front n'appelle que
  `…/cessions/{siren}/enrich/*` et `…/entreprises/export`. `ComparaisonController` (stats,
  sous-types, export) limite l'année à 2022-2025 et classe « apport » par `LIKE '%pport%'` sur le
  JSON `acte`. `getSignaux()` et `getAcquereurs()` n'ont aucun appelant (code).
  `grep -rn -E "/api/module-cessions/[a-z]" resources/js | grep -o -E "/api/module-cessions/[a-z/{}$]+" | sort | uniq -c` ;
  `sed -n 268,269p app/Http/Controllers/ModuleCessions/ComparaisonController.php` ; `sed -n 353,354p app/Http/Controllers/ModuleCessions/ComparaisonController.php` ;
  `git grep -n -E "(->|::)(getSignaux|getAcquereurs)\(" -- app routes resources tests`
  ```
        1 /api/module-cessions/cessions/${cession
        1 /api/module-cessions/entreprises/export
          $year = (int) $request->input('year', 2025);
          return in_array($year, [2022, 2023, 2024, 2025], true) ? $year : 2025;
                          'apport'   => $q->orWhereRaw( "sous_type NOT IN ('rectificatif', 'annulation') AND {$acteExpr} LIKE '%pport%'"
  (aucune ligne)
  ```
- Années écrites en dur dans le front : sélecteur du tableau de bord `[0, 2025, 2024, 2023, 2022]`,
  d'Entreprises `[0, 2025, 2024, 2023, 2022]` (2026 seulement par l'URL), de la Synthèse
  `[2025, 2024]` ; la Synthèse initialise son année sur la prop `year` (0 par défaut) et l'affiche
  dans son titre (code).
  `grep -n -E "\b20(22|23|24|25|26)\b" resources/js/pages/ModuleCessions/Dashboard.tsx resources/js/pages/ModuleCessions/Synthese.tsx` ;
  `sed -n '176p' resources/js/pages/ModuleCessions/Entreprises.tsx` ; `sed -n '527p;546p' resources/js/pages/ModuleCessions/Synthese.tsx`
  ```
  Dashboard.tsx:88:const AVAILABLE_YEARS = [0, 2025, 2024, 2023, 2022];
  Synthese.tsx:76:const AVAILABLE_YEARS = [2025, 2024];
          scan_year:        (year === 0 || (year >= 2022 && year <= new Date().getFullYear())) ? year : 2025,
      const [selectedYear, setSelectedYear] = useState<number>(initialYear);
                              Synthèse Marché {selectedYear}
  ```
- Cartes des cessions (`DepartementMapCessions`, Synthèse et Analyse sectorielle) : départements
  par `LEFT(code_postal, 2)` ; le composant ne dessine que ses 94 clés, de `01` à `95`, sans `20`
  ni outre-mer (code).
  `sed -n 20,135p resources/js/components/module-cessions/DepartementMapCessions.tsx | grep -o -E "'[0-9AB]{2,3}'" | sort -u | wc -l` ;
  `sed -n 20,135p resources/js/components/module-cessions/DepartementMapCessions.tsx | grep -c -E "'(20|2A|2B|97[0-9])'"` ; `sed -n 156p resources/js/components/module-cessions/DepartementMapCessions.tsx`
  ```
  94
  0
              {Object.entries(DEPT_COORDS).map(([dept, coords]) => {
  ```
- Module Vendeur, lectures directes : `VendeurRepository::getStats()` (acquéreurs `scan_year IN
  (2024, 2025)`, cache 93600 s), `getVendeurDetail()`, `buildFallbackDetail()`,
  `getDissolutionDetail()` (fiche `/module-vendeur/vendeurs/{siren}`, numéro d'annonce affiché),
  `getSignauxMensuel()` (courbe de `/module-vendeur/analyse`, titrée « Procédures collectives
  détectées par mois ») (code).
  `sed -n 41p app/Repository/VendeurRepository.php` ; `sed -n 422,424p resources/js/pages/ModuleVendeur/VendeurDetail.tsx` ;
  `sed -n '933,936p' resources/js/pages/ModuleVendeur/Analyse.tsx` ; `sed -n 66p resources/js/components/analytics/TimelineChart.tsx`
  ```
                  ->whereIn('scan_year', [2024, 2025])
  {s.numero_annonce && ( … #{s.numero_annonce}
                  <TimelineChart data={signaux_mensuel} months={months} onMonthsChange={handleMonthsChange} />
                              Procédures collectives détectées par mois — {months} derniers mois
  ```
- `vendeur:rebuild-potentiels` (00:45 Paris) recrée `vendeur_potentiels` depuis les modifications
  de 24 mois, hors SIREN de cession `scan_year IN (2024, 2025)` : nom `MAX(COALESCE(raison_sociale,
  commercant, denomination))` sans troncature, `MAX(code_naf)`, `MAX(forme_juridique)` (drapeau
  patrimonial), signaux par `LOWER(modificationsgenerales)`. Il crée `vendeur_potentiels_new`,
  l'emplit, puis l'échange ; une insertion vide supprime `_new`. La table alimente les pages
  Vendeurs, Analyse, Dashboard vendeur et la couche vendeurs de la carte d'accueil (`carte:warm`) (code).
  `sed -n '74,76p;127,132p;161p;181p;185,186p;212,220p' app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  ```
  DROP TABLE IF EXISTS vendeur_potentiels_new … DROP TABLE IF EXISTS vendeur_potentiels_old … CREATE TABLE vendeur_potentiels_new LIKE vendeur_potentiels
  MAX(COALESCE( NULLIF(TRIM(m.raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''), … )) AS raison_sociale, MAX(m.code_naf) AS code_naf,
  MAX(m.forme_juridique) AS forme_juridique,
  AND scan_year IN (2024, 2025)
  AND m.scan_year IN ({$scanYearsStr}) AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH)
  if ($count === 0) { … DROP TABLE IF EXISTS vendeur_potentiels_new'); return self::FAILURE;
  RENAME TABLE vendeur_potentiels TO vendeur_potentiels_old, vendeur_potentiels_new TO vendeur_potentiels
  ```
- Scores vendeur : `vendeur:calculate-scores` (00:30 Paris sur les SIREN sans score, dimanche 22:00
  `--force`) classe les signaux sur `modificationsgenerales` et exclut les cessions 2024-2025 ;
  `recalculateVendeurScore()` (bouton de la fiche) les classe sur tout le JSON ;
  `listings:resolve-sirens` (08:00 Paris) ne fournit ni `types_signaux` ni l'exclusion ;
  `DissolutionAmiableCriterion` ajoute 12 points sur `LOWER(bodacc_raw) LIKE '%dissolution%'`
  (36 mois) (code).
  `sed -n '40p;68p' app/Console/Commands/CalculateVendeurScoresCommand.php` ; `sed -n '152p;173p' app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ;
  `grep -c types_signaux app/Console/Commands/ResolveListingSirensCommand.php` ; `grep -n -E "WINDOW_MONTHS =|LOWER\(bodacc_raw\) LIKE|'score' => 12" app/Services/Scoring/Criteria/Vendeur/DissolutionAmiableCriterion.php`
  ```
              ->whereIn('scan_year', [2024, 2025])
                          WHEN LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.modificationsgenerales')), '')) LIKE '%dirigeant%'
                  ->whereIn('scan_year', [2024, 2025])
                              WHEN LOWER(COALESCE(m.bodacc_raw, '')) LIKE '%dirigeant%'
  0
  24:    private const WINDOW_MONTHS = 36;
  59:                $q->whereRaw('LOWER(bodacc_raw) LIKE ?', ['%dissolution%'])
  98:        return ['score' => 12, 'max' => 12, 'details' => $detail];
  ```
- Page `/admin` (`GET /api/admin/status`, cache 600 s, `admin:warm-status` toutes les 4 min) :
  NAF renseigné pour 2025 et 2024 seulement, « Enrichi SIRENE » = SIREN totaux moins SIREN à
  `enriched_at` NULL, liste de crons écrite en dur (`--delay=300`, sans `bodacc:scan-year`, ni
  l'enrichissement de 23:30, ni `bodacc:reenrich-cession-naf`) (code).
  `sed -n '115,119p;134p;231,233p' app/Services/AdminStatusService.php` ;
  `sed -n 425,460p app/Services/AdminStatusService.php | grep -o "'command' => '[^']*bodacc[^']*'"` ; `grep -c -E "scan-year|reenrich-cession-naf" app/Services/AdminStatusService.php`
  ```
  'naf_2025' … WHERE scan_year = 2025 …   'naf_2024' … WHERE scan_year = 2024 …   'not_enriched', COUNT(DISTINCT siren) … WHERE enriched_at IS NULL
  $result->enriched_sirene = $result->total_sirens - ($m['not_enriched'] ?? 0);
  'Code NAF renseigné (2025)' … 'Code NAF renseigné (2024)' … 'Enrichi SIRENE'
  'command' => 'bodacc:enrich-sirene --year=2025 --limit=10000 --delay=300'
  'command' => 'bodacc:enrich-sirene --year=2024 --limit=10000 --delay=300'
  'command' => 'bodacc:enrich-inpi --limit=5000 --session-size=200 --session-pause=600'
  'command' => 'bodacc:fix-naf --api-limit=5000'
  'command' => 'bodacc:scan'
  0
  ```
- Carte d'accueil (`CarteController`, couche vendeurs sur `vendeur_potentiels`) : rôle du dirigeant
  repris brut de `fonction_dirigeant`, pas de clé `postal_code` (colonne « Code postal » de l'export
  CSV vide pour les vendeurs) ; la table des départements de la carte n'a pas de code 98x (code).
  `sed -n 931,955p app/Http/Controllers/CarteController.php | grep -c postal_code` ; `sed -n 953p app/Http/Controllers/CarteController.php` ;
  `sed -n 377p app/Http/Controllers/CarteController.php` ; `grep -o -E "'9[78][0-9]'" resources/js/lib/departmentCoordinates.ts | sort -u | tr '\n' ' '`
  ```
  0
              'dirigeant_role' => $r->fonction_dirigeant,
              $row['postal_code'] ?? '',
  '971' '972' '973' '974' '975' '976'
  ```
- Commandes manuelles qui lisent la table : `bodacc:sync-vendeurs` (`INSERT IGNORE INTO companies`,
  nom `MAX(b.raison_sociale)` sans repli, colonne `companies.name` NOT NULL ; jamais planifiée) et
  `companies:backfill-effectifs` (`tranche_effectif` vers `companies.effectifs`) (code ; dev, 14:01).
  `sed -n '147,153p' app/Console/Commands/SyncVendeursToCompaniesCommand.php | grep -n -E "INSERT IGNORE|raison_sociale"` ;
  `git log -S"bodacc:sync-vendeurs" --oneline -- bootstrap/app.php routes/console.php` ;
  `echo "SELECT column_name, is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'companies' AND column_name = 'name';" | $DB`
  ```
                      INSERT IGNORE INTO companies
                          MAX(b.raison_sociale)                                        AS name,
  (aucune ligne)
  name	NO
  ```
- Ne lisent pas la table : `scoring:calculate`, `valuation:calculate`, `dashboard:warm`,
  `analytics:warm` ; `carte:warm` ne lit que `vendeur_potentiels` côté vendeurs (code).
  `for c in scoring:calculate valuation:calculate dashboard:warm analytics:warm carte:warm; do f=$(git grep -l -E "signature *= *['\"]$c" -- app/Console/Commands | head -1); echo "$c $(grep -c -E 'bodacc_scan([^_]|$)|BodaccScan\b' $f)"; done` ;
  `sed -n '38p;43p' app/Console/Commands/WarmCarteCommand.php` ; `sed -n '1395p;1456p' app/Repository/VendeurRepository.php`
  ```
  scoring:calculate 0   valuation:calculate 0   dashboard:warm 0   analytics:warm 0   carte:warm 0
          $vendeur->getVendeursByDeptFamille();          $vendeur->getCarteMaxDates();
  'vendeurs' => DB::table('vendeur_potentiels')->where('is_patrimonial', 0)->max('dernier_signal') ?: null,
              $rows = DB::table('vendeur_potentiels')
  ```

## Q5 — Fraîcheur

- Crons qui écrivent ou lisent la table, tous `->timezone('Europe/Paris')` ; l'année des crons
  `date('Y')` s'évalue en UTC à chaque `schedule:run` (code ; `schedule:list` dev).
  `docker compose exec -T app php artisan schedule:list | grep -E "bodacc|cessions|vendeur|admin:warm|listings:resolve|carte:warm"` ;
  `grep -n -E "withoutOverlapping\([0-9]*\)|command\('(bodacc|vendeur|cessions|listings)" bootstrap/app.php | head -40` ; `grep -n "'timezone'" config/app.php`
  ```
  30 0 vendeur:calculate-scores (1440 min) | 0 22 * * 0 vendeur:calculate-scores --force (180) | 45 0 vendeur:rebuild-potentiels (60)
  0 2 bodacc:enrich-sirene --year=2025 (480) | 0 3 --year=2024 (480) | 0 5 bodacc:enrich-inpi … (360) | 0 6 bodacc:fix-naf --api-limit=5000 (360)
  0 8 listings:resolve-sirens --source=all --limit=200 | 45 11 cessions:warm-analyse (60) | 50 11 cessions:warm-marche (60)
  0 16 bodacc:reenrich-cession-naf --limit=3000 --delay=4500 (300) | 0 21 bodacc:scan-year 2026 --resume --refresh=2 (180)
  30 23 bodacc:enrich-sirene --year=2026 … (480) | */4 admin:warm-status (5) | */30 carte:warm (10)
  68:    'timezone' => 'UTC',
  ```
- Non planifiés : `cessions:classify`, `bodacc:backfill`, `bodacc:backfill-fields`,
  `inpi:import-formalites`, `bodacc:enrich-sirene --reset-errors`, `bodacc:sync-vendeurs`,
  `companies:backfill-effectifs` (code ; commandes de W3 et W8).
- Une valeur calculée est-elle recalculée (code, W1 à W9) :
  colonnes BODACC du mois courant et du précédent de l'année courante, chaque nuit ; celles des
  autres mois, jamais ; champs SIRENE, jamais (`whereNull('enriched_at')`, pas de `--force`), sauf
  les SIREN de cession sans NAF (W4) ; une ligne vidée par la réécriture du scan garde
  `enriched_at` et n'est plus reprise ; colonnes INPI, jamais par cron (`whereNull('inpi_enriched_at')`),
  à la main par les boutons ; l'import (W6) ne date pas ses lignes, que le cron INPI peut donc
  redemander ; `code_naf` NULL, chaque jour par `fix-naf` ; `cession_type`, jamais (W8 manuel) ;
  prix, acquéreur, catégorie, au scan depuis le 2026-04-24. Preuves : W1 à W9 ; lignes INPI sans
  date (dev, 13:44) :
  `echo "SELECT SUM(nom_dirigeant IS NOT NULL AND inpi_enriched_at IS NULL), COUNT(inpi_enriched_at) FROM bodacc_scan;" | $DB`
  ```
  976492	43298
  ```
- Le bouton « Enrichir SIRENE » de la fiche cession répond toujours « Enrichissement SIRENE
  effectué », même quand `enrichWithSirene()` n'appelle rien (toutes les lignes déjà marquées) ou
  n'écrit rien (refus de l'INSEE) (code).
  `sed -n 24,25p app/Http/Controllers/ModuleCessions/CessionsEnrichmentController.php`
  ```
              $service->enrichWithSirene($siren, allYears: true);
              return $this->apiSuccess([], 'Enrichissement SIRENE effectué.');
  ```
- Bascule d'année : à 21:00 Paris le 1er janvier, `date('Y')` vaut la nouvelle année et
  `refreshMonths()` ne rend que janvier ; décembre de l'année close n'est plus relu, et l'année close
  n'a plus de cron d'enrichissement (crons fixes 2025 et 2024, plus `date('Y')`) (code, W1 et W2 ;
  supposé : effet sur les lignes, non observable avant janvier 2027).
- Enchaînement de la nuit : 21:00 réécrit les lignes du mois courant et du précédent (champs SIRENE
  à NULL), 23:30 n'enrichit que les lignes jamais enrichies, 00:30 et 00:45 lisent la table, 06:00
  ne rend que `code_naf`. Le commentaire du cron compte 10000 SIREN à ~1677 par heure, soit ~6 h
  (code ; effet mesuré en dev en Q9-13).
  `sed -n 133p bootstrap/app.php`
  ```
              ->withoutOverlapping(480) // 10 000 SIREN à ~1 677/h ≈ 6 h : verrou de 8 h
  ```
- Caches qui portent des données de la table et écarts au « TTL supérieur à l'intervalle du cron »
  (code, Q4) : `cessionsVueEnsemble` 600 s sans réchauffage ; `cessionsTopAcquereursVolume` 3600 s
  pour un réchauffage quotidien ; panneaux NAF et âge 1800 s ; `VENDEUR_FAMILLES` et
  `VENDEUR_DEPARTEMENTS` 3600 s réchauffés à 00:45 ; `cessionsStats` et `cessionsMonthly` 3600 s
  (points d'API sans appelant). Après un déploiement, `deploy.sh` vide le cache puis lance toute
  commande `*:warm*` (étape 7c).
  `grep -n -E "VENDEUR_(FAMILLES|DEPARTEMENTS), CacheKeys::TTL_MEDIUM" app/Repository/VendeurRepository.php` ; `grep -n -E "TTL_MEDIUM = " app/Support/CacheKeys.php` ; lecture de `deploy.sh` lignes 172-190
  ```
  869:        return Cache::remember(CacheKeys::VENDEUR_FAMILLES, CacheKeys::TTL_MEDIUM, function () {
  890:        return Cache::remember(CacheKeys::VENDEUR_DEPARTEMENTS, CacheKeys::TTL_MEDIUM, function () {
  247:    const TTL_MEDIUM = 3600;       // 1h
  # 7c. Réchauffer le cache vidé à l'étape 7 … WARMS=$(… | grep -E ':warm(-|$)' || true)
  ```
- Exécutions en dev (`cron_runs`, dev, 13:40) : le planificateur de dev ne tourne que machine
  allumée (12 passages de `bodacc:scan-year` du 2026-08-18 au 2026-10-19) ; `bodacc:enrich-inpi`
  échoue à chaque passage (supposé : pas d'identifiants INPI en dev) ; dernière reconstruction de
  `vendeur_potentiels` réussie le 2026-10-09.
  `echo "SELECT command, status, COUNT(*), MIN(ran_at), MAX(ran_at) FROM cron_runs WHERE command REGEXP 'bodacc|vendeur:(calculate|rebuild)' GROUP BY command, status;" | $DB`
  ```
  bodacc:enrich-inpi           failed    86  2026-06-03 03:23:19  2026-10-20 03:12:03
  bodacc:enrich-sirene         success  182  2026-06-03 00:00:00  2026-10-20 03:51:07
  bodacc:fix-naf               success   82  2026-06-07 07:12:57  2026-10-20 04:47:06
  bodacc:reenrich-cession-naf  success   78  2026-06-08 17:48:09  2026-10-19 14:05:40
  bodacc:scan-year             success   12  2026-08-18 11:47:04  2026-10-19 19:13:13
  vendeur:calculate-scores     success   86  2026-06-02 22:30:02  2026-10-19 22:32:22
  vendeur:rebuild-potentiels   success   85  2026-06-02 22:45:28  2026-10-09 22:45:24
  ```
- En dev, la nuit du 19 au 20 octobre, la reconstruction de 00:45 Paris (22:45 UTC) n'a pas été
  lancée, alors que le planificateur tournait (score vendeur à 22:30, `admin:warm-status` à 22:44
  et 22:48) : aucune ligne `Running` à 22:45 dans son journal ; 9 des 65 minutes de 22:00 à 23:05
  n'y ont aucune sortie. Cause inconnue. Une tâche sautée ne laisse pas de trace dans `cron_runs`
  (seuls `Finished`, `BackgroundFinished` et `Failed` sont écoutés) (dev, journaux lus à 13:42 ; code).
  `docker compose logs -t scheduler --since 2026-10-19T22:43:50Z --until 2026-10-19T22:46:10Z | grep -v -E "\|\s*$"` ;
  `sed -n 26,32p app/Providers/AppServiceProvider.php | grep -o -E "Scheduled[A-Za-z]+"`
  ```
  2026-10-19T22:44:00Z  Running ['artisan' admin:warm-status] in background  4.16ms DONE
  2026-10-19T22:46:00Z  INFO  No scheduled commands are ready to run.
  ScheduledTaskFinished ScheduledBackgroundTaskFinished ScheduledTaskFailed
  ```

## Q6 — Historique

Commandes : `git log -1 --format='%h %ad %s' --date=short <commit>`, `git show <commit> -- <fichier>`,
`git show <commit>:<fichier>`, `git log -S…` ; données : dev, 13:36-13:56.

- `b7d7a35` (2026-03-03), premier scan 2025 : mêmes champs absents qu'aujourd'hui ;
  l'enrichissement n'écrit pas `raison_sociale` et saute un SIREN dès qu'une de ses lignes est
  enrichie. Lignes 2025 enrichies les 03 et 04/03 : toutes sans nom ; 2024 enrichie les 07 et 08/03,
  après `74073d8` (2026-03-06) qui ajoute le `COALESCE` : nom présent.
  `git show b7d7a35:app/Services/BodaccScanService.php | sed -n 320,360p | grep -c raison_sociale` ;
  `git show b7d7a35:app/Services/BodaccScanService.php | grep -n "whereNotNull('enriched_at')->exists"` ;
  `git show 74073d8 -- app/Services/BodaccScanService.php | grep -c "^+.*COALESCE(raison_sociale"` ;
  `echo "SELECT scan_year, DATE(enriched_at), COUNT(*), SUM(raison_sociale IS NULL), COUNT(NULLIF(raison_sociale,'')) FROM bodacc_scan WHERE enriched_at < '2026-03-20' GROUP BY 1, 2;" | $DB`
  ```
  0
  324:        if (BodaccScan2025::where('siren', $siren)->whereNotNull('enriched_at')->exists()) {
  1
  2024 2026-03-04 2611 2611 0 | 2024 2026-03-07 128173 0 127953 | 2024 2026-03-08 144165 0 144117
  2025 2026-03-03 2766 2766 0 | 2025 2026-03-04 274014 274014 0 | 2025 2026-03-08 393 0 393
  ```
- `685606f` (2026-03-03) : scan mois par mois, commentaire « on reste sous ~100 pages/mois » ;
  `f2fb14e` (2026-03-07) : le saut d'un SIREN ne vaut plus que si aucune ligne n'est à enrichir.
  `git show 685606f -- app/Services/BodaccScanService.php | grep "^+.*100 pages"` ;
  `git show f2fb14e -- app/Services/BodaccScanService.php | grep -E "^[-+].*(whereNull|whereNotNull)\('enriched_at'\)"`
  ```
  +     * En scannant mois par mois on reste sous ~100 pages/mois, bien en-dessous de la limite.
  -        if (BodaccScan::where('siren', $siren)->where('scan_year', $year)->whereNotNull('enriched_at')->exists()) {
  +        if (!BodaccScan::where('siren', $siren)->where('scan_year', $year)->whereNull('enriched_at')->exists()) {
  ```
- Créations : `bodacc:enrich-sirene` `7154607` (2026-03-04, délai 500 puis 200 ms le jour même,
  `ceb21e8`), `bodacc:enrich-inpi` `1d73b30` (2026-03-06), `cessions:classify` `d3f840d`
  (2026-03-10), `bodacc:backfill` `6c2dcc7` (2026-03-16), `bodacc:fix-naf` `6455110` (2026-03-31),
  `bodacc:backfill-fields` `2b69423` (2026-04-24), `inpi:import-formalites` `e011692` (2026-04-27),
  `bodacc:reenrich-cession-naf` `771dbf5` (2026-06-08).
  `for f in EnrichBodaccSireneCommand EnrichBodaccInpiCommand ClassifyCessionsCommand BodaccBackfillCommand FixBodaccNafCommand BackfillBodaccScanFieldsCommand ImportInpiFormalitesCommand ReenrichCessionNafCommand; do echo "$f $(git log --diff-filter=A --format='%h %ad' --date=short -- app/Console/Commands/$f.php)"; done` ;
  `git show ceb21e8 | grep -E "^[-+].*delay"`
  ```
  EnrichBodaccSireneCommand 7154607 2026-03-04 | EnrichBodaccInpiCommand 1d73b30 2026-03-06 | ClassifyCessionsCommand d3f840d 2026-03-10
  BodaccBackfillCommand 6c2dcc7 2026-03-16 | FixBodaccNafCommand 6455110 2026-03-31 | BackfillBodaccScanFieldsCommand 2b69423 2026-04-24
  ImportInpiFormalitesCommand e011692 2026-04-27 | ReenrichCessionNafCommand 771dbf5 2026-06-08
  -  {--delay=500    : Délai entre chaque appel INSEE en millisecondes}
  +  {--delay=200    : Délai entre chaque appel INSEE en millisecondes}
  ```
- INPI, ce qu'écrit `inpi_raw` selon la version : `1d73b30` (06/03) `formality` ; `c417ade`
  (25/03) `content` à la racine, `nb_*` forcés à NULL, et un 401 non résolu rendu comme
  « introuvable » ; `78d130d` (09/04) `extractContent()` (`formality.content`), `nb_*` rétablis.
  `for c in 1d73b30 c417ade 78d130d; do git show $c:app/Services/InpiEnrichmentService.php | grep -n "'inpi_raw'"; done` ;
  `git show c417ade -- app/Services/InpiEnrichmentService.php | grep "^+.*nb_etablissements"` ;
  `git show c417ade:app/Services/InpiEnrichmentService.php | sed -n '66,80p' | grep -n -E "40[14]|return null"`
  ```
  338:                    'inpi_raw'          => json_encode(data_get($raw, 'formality')),
  293:                    'inpi_raw'         => json_encode(data_get($raw, 'content')),
  332:                    'inpi_raw'         => json_encode($this->extractContent($raw)),
  +            'nb_etablissements'    => null, // Supprimé dans l'API v4
  4:                if ($response->status() === 404) {
  5:                    return null;
  8:                if ($response->status() === 401) {
  14:                        return null;
  ```
- `600385a` (2026-04-19) : `date_naissance_dirigeant` (colonne et lecture API) ; `2b69423`
  (2026-04-24) : prix, acquéreur, catégorie au scan ; `e011692`…`ee1e289` (27-29/04) : import du
  stock INPI (Q3, W6).
- 2026-04-28 au 2026-04-30 (données) : enrichissement de 2022 et 2023 pendant que l'INSEE
  répondait 429, réponse stockée et `enriched_at` posé, avant la garde de `771dbf5` (2026-06-08) ;
  aucune ligne d'erreur sur 2024-2026 (dev, 13:36).
  `git show 771dbf5 -- app/Services/BodaccScanService.php | grep "^+.*httpStatus !== 200"` ;
  `echo "SELECT scan_year, SUM(JSON_CONTAINS_PATH(sirene_raw,'one','$.http_status_code')), SUM(JSON_EXTRACT(sirene_raw,'$.http_status_code') = 429), MIN(IF(JSON_CONTAINS_PATH(sirene_raw,'one','$.http_status_code'), enriched_at, NULL)), MAX(IF(JSON_CONTAINS_PATH(sirene_raw,'one','$.http_status_code'), enriched_at, NULL)) FROM bodacc_scan GROUP BY scan_year WITH ROLLUP;" | $DB`
  ```
  +            if ($httpStatus !== 200 && $httpStatus !== 404) {
  2022	202413	202413	2026-04-28 10:21:29	2026-04-29 04:19:30
  2023	203894	203894	2026-04-29 07:29:36	2026-04-30 08:23:24
  2024	0	NULL	NULL	NULL   |   2025	0	NULL	NULL	NULL   |   2026	0	NULL	NULL	NULL
  NULL	406307	406307	2026-04-28 10:21:29	2026-04-30 08:23:24
  ```
- `cf3dec0` (2026-08-12) : crons du scan annuel (21:00) et de l'enrichissement de l'année courante
  (23:30), crons de rattrapage 2022 et 2023, garde stricte « sans uniteLegale », option
  `--reset-errors`. Sa fusion `a3a9919` (même jour) a perdu les deux crons de rattrapage et la
  garde stricte ; `--reset-errors` est resté.
  `git show cf3dec0 -- bootstrap/app.php | grep -E "^\+.*command\('bodacc:(scan-year|enrich-sirene)"` ;
  `git show a3a9919 -m --first-parent -- bootstrap/app.php | grep -E "^-.*enrich-sirene --year=202[23]"` ;
  `git log --full-history -m -S'sans uniteLegale' --format='%h %ad parents=%p' --date=short -- app/Services/BodaccScanService.php` ;
  `grep -c "sans uniteLegale" app/Services/BodaccScanService.php` ; `grep -c reset-errors app/Console/Commands/EnrichBodaccSireneCommand.php`
  ```
  +        $schedule->command('bodacc:enrich-sirene --year=2023 --limit=10000 --delay=500')
  +        $schedule->command('bodacc:enrich-sirene --year=2022 --limit=10000 --delay=500')
  +        $schedule->command('bodacc:scan-year ' . date('Y') . ' --resume')
  +        $schedule->command('bodacc:enrich-sirene --year=' . date('Y') . ' --limit=10000 --delay=500')
  -        $schedule->command('bodacc:enrich-sirene --year=2023 --limit=10000 --delay=500')
  -        $schedule->command('bodacc:enrich-sirene --year=2022 --limit=10000 --delay=500')
  a3a9919 2026-08-12 parents=cf3dec0 8231359
  cf3dec0 2026-08-12 parents=1820b05
  0
  4
  ```
- `8aa96b2` (2026-08-17) : `--refresh=2` ; `0c48bcd` (2026-08-17) et `0281f06` (2026-08-18) : NAF
  pointé et tronqué à 6 caractères ; `b808388` (2026-08-20) : délai SIRENE de 2000 ms. Premières
  créations de lignes par année : 2025 le 2026-03-03, 2024 le 2026-03-04, 2022 et 2023 les 27-28/04,
  2026 (dev) le 2026-08-17 (git ; dev, 13:44).
  `git log -S"refresh=2" --format='%h %ad' --date=short -- bootstrap/app.php | tail -1` ; `git log -S"delay=2000" --format='%h %ad' --date=short -- bootstrap/app.php | tail -1` ;
  `echo "SELECT scan_year, MIN(created_at), MAX(created_at) FROM bodacc_scan GROUP BY scan_year;" | $DB`
  ```
  8aa96b2 2026-08-17
  b808388 2026-08-20
  2022 2026-04-27 15:41:43 2026-04-27 20:58:35 | 2023 2026-04-27 16:42:00 2026-04-28 08:49:12 | 2024 2026-03-04 15:14:14 2026-03-06 00:43:24
  2025 2026-03-03 19:40:30 2026-03-04 08:35:28 | 2026 2026-08-17 19:00:01 2026-10-19 19:13:12
  ```
- Les migrations n'ont été modifiées après leur ajout que pour des commentaires
  (`2026_06_01_000001`) ou pour être rejouables (`2026_08_17_000001`) (Q1).

## Q7 — Mesures de prod

- 1497024 lignes, 14163,52 Mo ; `date_publication` du 2022-01-02 au 2026-10-18 ; `created_at` du
  2026-03-03 19:40:30 au 2026-10-18 19:09:08 ; `enriched_at` jusqu'au 2026-10-20 01:00:00 ;
  `inpi_enriched_at` du 2026-03-06 12:53:07 au 2026-10-20 03:22:47 ; `date_creation_entreprise` du
  1900-01-01 au 2026-12-15 ; 25 lignes à `enriched_at` NULL, 9 à `sirene_raw` NULL (prod).
  `awk -F'\t' '$1=="bodacc_scan"{print $2}' database/audit/mesures-prod-2026-10-20.txt`
  ```
  {"lignes":1497024,"taille_mo":14163.52,… "sirene_raw":1497015,… "enriched_at":1496999,…
  "dates":{"date_publication":["2022-01-02","2026-10-18"],"date_creation_entreprise":["1900-01-01","2026-12-15"],
  "inpi_enriched_at":["2026-03-06 12:53:07","2026-10-20 03:22:47"],"enriched_at":["2026-03-03 19:40:31","2026-10-20 01:00:00"],
  "created_at":["2026-03-03 19:40:30","2026-10-18 19:09:08"],"updated_at":["2026-03-03 21:29:57","2026-10-20 01:00:00"]}}
  ```
- JSON (prod) : `bodacc_raw` 2472,60 Mo stockés, `sirene_raw` 4322,65 Mo, `inpi_raw` 522,30 Mo sur
  33186 lignes, soit 7317,55 Mo.
  `sed -n 1,5p database/audit/complement-bodacc-prod.txt`
  ```
  bodacc_raw	1497024	2568.16	1.76	2472.60	1.69
  sirene_raw	1497015	4538.64	3.10	4322.65	2.96
  inpi_raw	33186	544.23	16.79	522.30	16.12
  ```
- Lignes par type et année (prod) contre annonces publiées (API, 13:31) : 94 % des cessions,
  21 à 23 % des modifications et 29 à 44 % des radiations de 2022 à 2025 ; 2026 plus couverte.
  `grep -E "^(cession_fonds|modification|radiation)	20" database/audit/complement-bodacc-prod.txt` ;
  `for y in 2022 2023 2024 2025 2026; do for f in vente modification radiation; do API $y-01-01 $y-12-31 $f; done; done`
  ```
  type          année  prod     API      couverture
  cession_fonds 2022   45982    48919    94,0 %   | 2023 44872 / 47862 93,8 % | 2024 45219 / 47700 94,8 % | 2025 45204 / 47758 94,7 % | 2026 34253 / 36336 94,3 %
  modification  2022   116242   542022   21,4 %   | 2023 117769 / 516038 22,8 % | 2024 114714 / 538683 21,3 % | 2025 116815 / 544233 21,5 % | 2026 175893 / 472582 37,2 %
  radiation     2022   118925   323756   36,7 %   | 2023 119971 / 275895 43,5 % | 2024 116948 / 289589 40,4 % | 2025 117554 / 403554 29,1 % | 2026 166663 / 404319 41,2 %
  total 2022-2026 : modifications 641433 / 2613558 = 24,5 % ; radiations 640061 / 1697113 = 37,7 % ; cessions 215530 / 228575 = 94,3 %
  ```
- Les compteurs `total_records_found` des jobs 2025 dépassent les totaux de l'API de 18,7 % (vente)
  à 39,1 % (radiations) : ils cumulent plusieurs passages et ne mesurent pas la couverture (dev,
  14:08 ; API, 13:31 ; supposé : mêmes compteurs en prod, lignes antérieures à la restauration,
  `bodacc_scan_jobs.md`).
  `echo "SELECT scan_year, type_annonce, total_records_found FROM bodacc_scan_jobs WHERE total_records_found IS NOT NULL;" | $DB`
  ```
  2025 bodacc_a 56688 (API 47758)   2025 bodacc_b_modif 682967 (API 544233)   2025 bodacc_b_rad 561166 (API 403554)
  ```
- Remplissage (prod, base 1497024 ; texte vide compté non renseigné) : `raison_sociale` 526736
  (35,2 %) ; `code_naf` 1174038 (78,4 %) ; `tranche_effectif` et `forme_juridique` 880669 (58,8 %) ;
  `date_creation_entreprise` 882511 (59,0 %) ; `adresse_siege` et `code_postal` 1373641 (91,8 %) ;
  `capital_social` 887504 (59,3 %) ; `nom_dirigeant` 1022302 (68,3 %), `fonction_dirigeant` 1021059,
  `date_naissance_dirigeant` 1018613 ; `forme_juridique_inpi` 1127370, `nb_etablissements` et
  `nb_representants` 1127616 (75,3 %) ; `inpi_raw` 33186 (2,2 %) ; `inpi_enriched_at` 51498 (3,4 %) ;
  sur les 215530 cessions, `categorie_vente` 214761 (99,6 %), `siren_acheteur` et `nom_acheteur`
  208000 (96,5 %), `prix_cession` 162253 (75,3 %). Remplies à 100 % par défaut ou sans contenu
  informatif : `cession_type`, `devise_capital`, `inpi_has_bilans_pdf`, `source`, `numero_annonce`.
  `awk -F'\t' '$1=="bodacc_scan"{print $2}' database/audit/mesures-prod-2026-10-20.txt | python3 -I -c 'import json,sys; d=json.load(sys.stdin); n=d["lignes"]; [print(k, v, round(100*v/n,1)) for k,v in d["colonnes"].items()]'`
  ```
  raison_sociale 526736 35.2 | code_naf 1174038 78.4 | tranche_effectif 880669 58.8 | forme_juridique 880669 58.8 | capital_social 887504 59.3
  inpi_raw 33186 2.2 | inpi_enriched_at 51498 3.4 | cession_type 1497024 100.0 | devise_capital 1497024 100.0 | numero_annonce 1497024 100.0
  ```
- Recouvrement avec `bodacc_announcements` (prod, même SIREN par `companies` et même date) : 8056
  des 1497024 lignes (0,5 %) ; 8340 des 343052 annonces de `bodacc_announcements` (2,4 %).
  `sed -n '22,35p' database/audit/complement-bodacc-prod.txt | grep total`
  ```
  total	343052	0	7049	1291
  total	1497024	8056
  ```
- Dev contre prod : mêmes lignes par type et année de 2022 à 2025, 2026 différent (dev, 13:44 ;
  prod). La table de dev a été recréée le 2026-08-17 à 15:00:19, jour où la suite de tests a vidé
  la base de dev (supposé : restaurée depuis la prod, source non tracée).
  `echo "SELECT type_annonce, scan_year, COUNT(*) FROM bodacc_scan GROUP BY 1, 2;" | $DB` ; `grep -n "2026-08-17" tests/CLAUDE.md`
  ```
  dev  : 45982 44872 45219 45204 33490 | 116242 117769 114714 116815 121456 | 118925 119971 116948 117554 114692
  prod : 45982 44872 45219 45204 34253 | 116242 117769 114714 116815 175893 | 118925 119971 116948 117554 166663
  5:Le 2026-08-17, la suite a tourné sur la base de développement : le `migrate:fresh` de
  ```
- Les colonnes des lignes 2022-2025 diffèrent pourtant entre dev et prod : la prod a au moins
  797229 NAF sur ses lignes 2022-2025 (1174038 NAF moins au plus 376809 lignes 2026), la dev 790880
  à 13:36 et 790893 à 14:18, après le passage de W4 à 14:00 (prod ; dev ; supposé : écart dû à
  `fix-naf` et W4, qui tournent chaque jour en prod et machine allumée en dev).
  `echo "SELECT SUM(code_naf IS NOT NULL AND code_naf <> '') FROM bodacc_scan WHERE scan_year <= 2025;" | $DB`
  ```
  790880                        (dev, 13:36)
  790893                        (dev, 14:18)
  1174038 - (34253 + 175893 + 166663) = 797229   (prod, borne basse)
  ```
- Mesures liées (prod) : `vendeur_potentiels` a `rebuilt_at` au 2026-09-03 22:45:00 sur toutes ses
  lignes et `dernier_signal` au plus tard le 2026-09-03 ; `vendeur_potentiels_new` existe, vide ;
  `vendeur_scores` est recalculée jusqu'au 2026-10-19 01:37:47 ; `cron_runs` reçoit des passages
  jusqu'au 2026-10-20 08:08:11.
  `awk -F'\t' '$1 ~ /^(vendeur_potentiels|vendeur_potentiels_new|vendeur_scores|cron_runs)$/{print $1, substr($2,1,40), substr($2, index($2,"\"dates\""))}' database/audit/mesures-prod-2026-10-20.txt`
  ```
  cron_runs {"lignes":79599,… "dates":{"ran_at":["2026-06-02 07:28:07","2026-10-20 08:08:11"],…
  vendeur_potentiels {"lignes":236758,… "dates":{"dernier_signal":["2024-09-24","2026-09-03"],"rebuilt_at":["2026-09-03 22:45:00","2026-09-03 22:45:00"]}}
  vendeur_potentiels_new {"lignes":0,"taille_mo":0.25,… "dates":{"dernier_signal":[null,null],"rebuilt_at":[null,null]}}
  vendeur_scores {"lignes":331331,… "dates":{"calculated_at":["2026-05-26 13:35:49","2026-10-19 01:37:47"],…
  ```

## Q8 — Fiabilité

- Q8-1. Modifications et radiations limitées aux 10000 annonces les plus récentes de chaque mois.
  Cause : W1 (plafond de l'API lu comme une fin de mois, tri par date décroissante). Chaque mois de
  2022 à 2025 compte de 9250 à 10106 modifications ou radiations (dev = prod pour ces années),
  pour 39454 à 51490 modifications et 23225 à 63272 radiations publiées par mois en 2025 ; les
  lignes gardées sont celles des derniers jours du mois : 5,0 à 5,8 jours de publication par mois
  pour les modifications (premier jour moyen 23,8 à 24,8), 7,2 à 9,8 pour les radiations, 20,8 à
  21,2 pour les cessions (dev, 13:52 et 14:18 ; API, 13:31).
  `echo "SELECT scan_year, type_annonce, MIN(n), MAX(n), ROUND(AVG(j),1), ROUND(AVG(p),1) FROM (SELECT scan_year, type_annonce, MONTH(date_publication) m, COUNT(*) n, COUNT(DISTINCT date_publication) j, MIN(DAY(date_publication)) p FROM bodacc_scan WHERE scan_year <= 2025 GROUP BY 1, 2, 3) t GROUP BY 1, 2;" | $DB` ;
  `for m in 01 02 03 04 05 06 07 08 09 10 11 12; do API 2025-$m-01 $(date -d "2025-$m-01 +1 month -1 day" +%F) modification; done` (idem `radiation`)
  ```
  2022 modif 9467-9798 5.6 j 24.2 | radia 9699-9996 9.1 j 18.9 | cessi 3000-5012 21.2 j 1.7
  2023 modif 9767-9857 5.8 j 23.8 | radia 9966-10106 9.8 j 17.8 | cessi 2659-5220 20.8 j 1.8
  2024 modif 9250-9862 5.3 j 24.7 | radia 9419-9884 9.3 j 18.7 | cessi 3090-5353 20.8 j 1.8
  2025 modif 9260-9910 5.0 j 24.8 | radia 9485-10000 7.2 j 21.8 | cessi 3130-5356 20.9 j 1.8
  API 2025 : modifications 39454 (août) à 51490 (octobre) ; radiations 23225 (août) à 63272 (février)
  ```
- Q8-1 (suite). En mars 2025, le jour le plus ancien gardé complète exactement 10000 annonces :
  modifications, 273 lignes le 26 = 10000 − 9727 publiées du 27 au 31 ; radiations, 774 lignes le
  23 = 10000 − 9226 publiées du 24 au 31. Les jours suivants sont complets à quelques pourcents
  près (9483 lignes pour 9727 modifications, 8923 pour 9226 radiations ; cause de l'écart inconnue,
  supposé : annonces d'un même SIREN le même jour fusionnées par la clé unique, ou sans SIREN lisible)
  (dev, 13:52 ; API, 13:32 et 14:02).
  `echo "SELECT date_publication, SUM(type_annonce='modification'), SUM(type_annonce='radiation') FROM bodacc_scan WHERE scan_year = 2025 AND date_publication BETWEEN '2025-03-23' AND '2025-03-31' GROUP BY 1;" | $DB` ;
  `API 2025-03-27 2025-03-31 modification` ; `API 2025-03-26 2025-03-26 modification` ; `API 2025-03-24 2025-03-31 radiation` ; `API 2025-03-23 2025-03-23 radiation`
  ```
  2025-03-23 0 774 | 2025-03-25 0 2845 | 2025-03-26 273 186 | 2025-03-27 2501 1251 | 2025-03-28 1918 876 | 2025-03-30 1622 1077 | 2025-03-31 3442 2688
  API : modifications 27-31 = 9727, 26 = 399 ; radiations 24-31 = 9226, 23 = 983
  ```
- Q8-1 (2026). Les mois repassés chaque nuit dépassent 10000 : en dev, août 17221 et octobre 25660
  modifications, de janvier à juillet 9613 à 9930 (dev, 13:52). En prod, 175893 modifications 2026
  pour 472582 publiées (Q7) ; répartition mensuelle de prod non mesurée (supposé : août à octobre
  plus complets, janvier à juillet tronqués comme les années passées).
  `echo "SELECT MONTH(date_publication), SUM(type_annonce='modification'), SUM(type_annonce='radiation') FROM bodacc_scan WHERE scan_year = 2026 GROUP BY 1;" | $DB`
  ```
  01 9908 9906 | 02 9880 9969 | 03 9727 9853 | 04 9760 9907 | 05 9613 9969 | 06 9845 9792 | 07 9930 9995
  08 17221 12155 | 09 9912 10195 | 10 25660 22951
  ```
- Q8-2. Cessions : 5,2 % à 6,2 % des annonces publiées manquent chaque année, 2554 en 2025 (Q7).
  Cause inconnue (supposé : annonce sans SIREN lisible dans `registre`, ou plusieurs annonces d'un
  même SIREN le même jour fusionnées par la clé unique ; non départagé sans lire les annonces).
- Q8-3. Colonnes SIRENE vides sur des lignes « enrichies », quatre causes (dev, 13:36) :
  1. 406307 lignes de 2022 et 2023 portent la réponse 429 de l'INSEE avec `enriched_at` posé
     (Q6) ; 328632 d'entre elles n'ont pas de NAF (les autres en ont reçu un depuis ; supposé : par
     la passe D de `fix-naf`). Le nom y vaut `''` (`COALESCE(NULL, '')`), et ce vide survit à un
     enrichissement réussi : 77207 lignes 2022-2023 ont une réponse valide et un nom vide, dont
     64681 cessions, réenrichies du 2026-04-28 au 2026-10-12 (W4).
     `echo "SELECT scan_year, SUM(JSON_CONTAINS_PATH(sirene_raw,'one','$.http_status_code') AND (code_naf IS NULL OR code_naf = '')), SUM(raison_sociale = ''), SUM(raison_sociale = '' AND JSON_CONTAINS_PATH(sirene_raw,'one','$.http_status_code')), SUM(raison_sociale = '' AND JSON_CONTAINS_PATH(sirene_raw,'one','$.uniteLegale')) FROM bodacc_scan WHERE scan_year IN (2022, 2023) GROUP BY 1;" | $DB` ;
     `echo "SELECT scan_year, type_annonce, COUNT(*), MIN(enriched_at), MAX(enriched_at) FROM bodacc_scan WHERE scan_year IN (2022,2023) AND raison_sociale = '' AND JSON_CONTAINS_PATH(sirene_raw,'one','$.uniteLegale') GROUP BY 1, 2;" | $DB`
     ```
     2022	161649	241559	202413	39104        (dev, 13:36)
     2023	166983	242033	203894	38103
     2022 cession_fonds 33189 2026-04-28 10:31:32 2026-10-10 16:10:05 | modification 3314 | radiation 2601     (dev, 13:59)
     2023 cession_fonds 31492 2026-04-29 08:02:36 2026-10-12 14:04:57 | modification 3492 | radiation 3119
     ```
  2. La réécriture du scan (W1, `--refresh=2`) a vidé `raison_sociale` et `forme_juridique` de
     12439 lignes déjà enrichies : 2765 lignes de 2025-10 à 2025-12 pendant le scan initial des
     03-04/03, 9674 lignes de 2026-07 à 2026-10 entre le 2026-08-18 et le 2026-10-19, toujours vers
     19:0x (21:0x Paris) ; la forme juridique est dans `sirene_raw` pour 12425 d'entre elles ;
     `code_naf` est revenu sur toutes sauf 12 lignes 2026 (supposé : par la passe B de `fix-naf`,
     seul écrivain de `code_naf` qui ne touche ni `enriched_at` ni `updated_at`, Q3) ;
     `date_creation_entreprise` manque sur les 9674 lignes 2026 (dev, 13:36 et 13:52).
     `echo "SELECT DATE_FORMAT(date_publication,'%Y-%m'), COUNT(*), SUM(JSON_CONTAINS_PATH(sirene_raw,'one','$.uniteLegale')), SUM(code_naf IS NOT NULL AND code_naf <> ''), MIN(updated_at), MAX(updated_at) FROM bodacc_scan WHERE enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL AND scan_year >= 2025 GROUP BY 1;" | $DB` ;
     `echo "SELECT DATE(updated_at), COUNT(*) FROM bodacc_scan WHERE enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL AND scan_year >= 2025 GROUP BY 1;" | $DB` ;
     `echo "SELECT scan_year, SUM(enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL), SUM(JSON_CONTAINS_PATH(sirene_raw,'one','$.uniteLegale') AND forme_juridique IS NULL), SUM(forme_juridique IS NULL AND JSON_TYPE(JSON_EXTRACT(sirene_raw,'$.uniteLegale.periodesUniteLegale[0].categorieJuridiqueUniteLegale')) IN ('STRING','INTEGER')), SUM(enriched_at IS NOT NULL AND updated_at > enriched_at AND forme_juridique IS NULL AND date_creation_entreprise IS NULL) FROM bodacc_scan GROUP BY scan_year WITH ROLLUP;" | $DB`
     ```
     2025-10 2 2 2 | 2025-11 54 54 54 | 2025-12 2709 2709 2709 (2026-03-03 23:17:24 → 2026-03-04 00:18:32)
     2026-07 1545 1543 1544 | 2026-08 1112 1109 1111 | 2026-09 4913 4907 4906 | 2026-10 2104 2101 2101 (2026-08-18 19:09:05 → 2026-10-19 19:08:07)
     2026-03-03 56 | 03-04 2709 | 08-18 1 | 08-19 1 | 08-20 14 | 08-21 12 | 08-22 2629 | 10-04 14 | 10-06 334 | 10-08 40 | 10-09 936 | 10-19 5693
     2022 7 0 0 7 | 2023 9 0 0 9 | 2024 1 1 1 0 | 2025 2765 2765 2765 0 | 2026 9674 9660 9660 9674 | total 12456 12426 12426 9690
     ```
     Les 16 lignes de 2022-2023 de la dernière requête ont une réponse d'erreur (aucune réponse
     valide) et ces années ne sont jamais rescannées : elles ne viennent pas de la réécriture.
  3. Enrichissement 2025 antérieur à `74073d8` : 276780 lignes 2025 sans nom (NULL, plus 1 vide),
     dont 222547 ont une dénomination en texte dans `sirene_raw` et 63863 un nom de personne
     (dev, 13:36). Attention : `JSON_UNQUOTE` d'un `null` JSON rend le texte `null`, seul
     `JSON_TYPE(…) = 'STRING'` compte un texte.
     `echo "SELECT SUM(raison_sociale IS NULL), SUM(raison_sociale = ''), SUM((raison_sociale IS NULL OR raison_sociale = '') AND JSON_TYPE(JSON_EXTRACT(sirene_raw,'$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')) = 'STRING'), SUM((raison_sociale IS NULL OR raison_sociale = '') AND JSON_TYPE(JSON_EXTRACT(sirene_raw,'$.uniteLegale.periodesUniteLegale[0].nomUniteLegale')) = 'STRING') FROM bodacc_scan WHERE scan_year = 2025;" | $DB`
     ```
     276780	1	222547	63863
     ```
  4. 781 réponses sans unité légale ni code d'erreur : 716 réponses 404, 65 réponses 403 (dev, 13:59).
     `echo "SELECT JSON_UNQUOTE(JSON_EXTRACT(sirene_raw,'$.header.statut')), COUNT(*) FROM bodacc_scan WHERE sirene_raw IS NOT NULL AND NOT JSON_CONTAINS_PATH(sirene_raw,'one','$.uniteLegale') AND NOT JSON_CONTAINS_PATH(sirene_raw,'one','$.http_status_code') GROUP BY 1;" | $DB`
     ```
     404	716
     403	65
     ```
  Prod : non mesuré (supposé : causes 1 et 3 identiques, les lignes 2022-2025 étant les mêmes ;
  `--reset-errors` jamais lancé en prod, qui n'a que 25 `enriched_at` NULL ; cause 2 plus étendue,
  le scan y tournant chaque nuit depuis le 2026-08-17).
- Q8-3 (suite). Nom reconstitué par les pages Entreprises et fiche cession : il vaut le texte
  `null` quand `denominationUniteLegale` est un `null` JSON (personne physique), car le `COALESCE`
  s'arrête sur ce texte ; il est absent quand rien n'est trouvé. Même piège sur le NAF reconstitué
  (27 lignes), jamais sur l'effectif (dev, 13:36, 13:57 et 14:05).
  `echo "SELECT JSON_UNQUOTE(JSON_EXTRACT('{\"a\":null}', '$.a')), JSON_UNQUOTE(JSON_EXTRACT('{\"a\":null}', '$.a')) IS NULL;" | $DB` ;
  `echo "SELECT scan_year, SUM(COALESCE(NULLIF(TRIM(raison_sociale), ''), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')), JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')), JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))) = 'null') AS texte_null, SUM(COALESCE(NULLIF(TRIM(raison_sociale), ''), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.denomination')), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.nomprenom')), JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].denominationUniteLegale')), JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].nomUniteLegale'))) IS NULL) AS absent FROM bodacc_scan GROUP BY scan_year WITH ROLLUP;" | $DB` ;
  `echo "SELECT SUM(COALESCE(NULLIF(TRIM(code_naf), ''), JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw, '$.fields.activiteprincipaleetablissement')), JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.periodesUniteLegale[0].activitePrincipaleUniteLegale'))) = 'null'), SUM(COALESCE(NULLIF(TRIM(tranche_effectif), ''), JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '$.uniteLegale.trancheEffectifsUniteLegale'))) = 'null') FROM bodacc_scan;" | $DB`
  ```
  null	0
  2022 4158 202455 | 2023 3541 203930 | 2024 167 269 | 2025 53864 370 | 2026 1246 205496 | total 62976 612520
  27	0
  ```
- Q8-4. `numero_annonce` porte la lettre du bulletin, jamais un numéro (Q3, W1).
- Q8-5. Sur une cession, `siren` et `siren_acheteur` sont le même acquéreur ; le cédant n'est que
  dans `bodacc_raw` (`listeprecedentproprietaire`, sur 170028 cessions, SIREN lisible sur 163740,
  égal à `siren` sur 13283) (dev, 13:44 et 13:46).
  `echo "SELECT COUNT(*), SUM(siren_acheteur IS NOT NULL), SUM(siren_acheteur = siren), SUM(siren_acheteur <> siren) FROM bodacc_scan WHERE type_annonce = 'cession_fonds';" | $DB` ;
  `echo "SELECT SUM(JSON_CONTAINS_PATH(bodacc_raw,'one','$.fields.listeprecedentproprietaire')), SUM(REPLACE(IF(JSON_VALID(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.listeprecedentproprietaire'))), JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.listeprecedentproprietaire')),'$.personne[0].numeroImmatriculation.numeroIdentification')), NULL),' ','') REGEXP '^[0-9]{9}$'), SUM(REPLACE(IF(JSON_VALID(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.listeprecedentproprietaire'))), JSON_UNQUOTE(JSON_EXTRACT(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.listeprecedentproprietaire')),'$.personne[0].numeroImmatriculation.numeroIdentification')), NULL),' ','') = siren) FROM bodacc_scan WHERE type_annonce = 'cession_fonds';" | $DB`
  ```
  214767	207260	207260	0
  170028	163740	13283
  ```
- Q8-6. `cession_type` reste `unknown` sur toute cession créée après le dernier classement manuel :
  cessions créées en mars et avril 2026 toutes classées, celles d'août et octobre 2026 (les 33490
  cessions 2026 de dev) toutes `unknown`. Cause : W8 non planifié (dev, 13:52). Prod : la mesure
  compte la valeur par défaut comme renseignée (supposé : les 34253 cessions 2026 de prod `unknown`).
  `echo "SELECT DATE_FORMAT(created_at,'%Y-%m'), cession_type, COUNT(*) FROM bodacc_scan WHERE type_annonce = 'cession_fonds' GROUP BY 1, 2;" | $DB`
  ```
  2026-03 amiable 89616 | 2026-03 judiciaire 807 | 2026-04 amiable 90256 | 2026-04 judiciaire 598 | 2026-08 unknown 28384 | 2026-10 unknown 5106
  ```
- Q8-7. `fonction_dirigeant` : 769075 codes INPI numériques sur 1013588 valeurs (75,9 %), dont
  399826 que `RoleDirigeant` sait traduire ; premiers codes `30` 236312, `73` 178289, `40` 161806 ;
  aucun code sur les lignes 2026. Cause : W6 retombe sur `roleEntreprise` brut. `vendeur_potentiels`
  (dev) : 97495 codes sur 116349 (dev, 13:44 et 13:55).
  `echo "SELECT COUNT(NULLIF(fonction_dirigeant,'')), SUM(fonction_dirigeant REGEXP '^[0-9]+$'), SUM(fonction_dirigeant IN ('30','40','50','60','66','67')), SUM(fonction_dirigeant = '30'), SUM(fonction_dirigeant = '73'), SUM(fonction_dirigeant = '40'), SUM(scan_year = 2026 AND fonction_dirigeant REGEXP '^[0-9]+$') FROM bodacc_scan;" | $DB` ;
  `echo "SELECT COUNT(NULLIF(fonction_dirigeant,'')), SUM(fonction_dirigeant REGEXP '^[0-9]+$') FROM vendeur_potentiels;" | $DB`
  ```
  1013588	769075	399826	236312	178289	161806	0
  116349	97495
  ```
- Q8-8. `date_creation_entreprise` : 2287 lignes au 1900-01-01 (2292 avant 1901), 23 dans le futur
  (toutes 2026, jusqu'au 2027-03-23), 1321 après la date de l'annonce ; prod de 1900-01-01 à
  2026-12-15 (Q7). Cause : valeurs SIRENE reprises sans contrôle (W2) (dev, 13:44).
  `echo "SELECT SUM(date_creation_entreprise = '1900-01-01'), SUM(date_creation_entreprise < '1901-01-01'), SUM(date_creation_entreprise > CURDATE()), MAX(date_creation_entreprise), SUM(date_creation_entreprise > date_publication) FROM bodacc_scan;" | $DB`
  ```
  2287	2292	23	2027-03-23	1321
  ```
- Q8-9. `date_naissance_dirigeant` : 1011146 valeurs, toutes au format `AAAA-MM` (dev, 13:44).
  `echo "SELECT COUNT(NULLIF(date_naissance_dirigeant,'')), SUM(date_naissance_dirigeant REGEXP '^[0-9]{4}-[0-9]{2}$'), SUM(date_naissance_dirigeant REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$') FROM bodacc_scan;" | $DB`
  ```
  1011146	1011146	0
  ```
- Q8-10. `code_naf` : aucun non pointé ; 5861 `00.00Z` ; 10202 hors du format `NN.NNL`, anciens
  codes ou codes sans lettre (dev, 13:44 et 13:57).
  `echo "SELECT SUM(code_naf <> '' AND code_naf NOT LIKE '%.%'), SUM(code_naf = '00.00Z'), SUM(code_naf <> '' AND code_naf NOT REGEXP '^[0-9]{2}[.][0-9]{2}[A-Z]$') FROM bodacc_scan;" | $DB` ;
  `echo "SELECT code_naf, COUNT(*) n FROM bodacc_scan WHERE code_naf <> '' AND code_naf NOT REGEXP '^[0-9]{2}[.][0-9]{2}[A-Z]$' GROUP BY 1 ORDER BY n DESC LIMIT 5;" | $DB`
  ```
  0	5861	10202
  70.2C 423 | 55.3A 402 | 67.01 152 | 81.21 148 | 64.49 144
  ```
- Q8-11. Données INPI : presque absentes des lignes créées depuis août 2026 (W6 ponctuel, W5 limité
  aux SIREN jamais enrichis) ; `inpi_enriched_at` (3,4 % en prod) sous-estime la couverture, l'import
  ne datant pas ses lignes (976492 lignes de dev avec dirigeant sans date, Q5) ; valeurs par défaut
  comptées comme renseignées : `inpi_has_bilans_pdf = 0` sur 1346555 lignes jamais enrichies, `EUR`
  sur 508062 lignes sans capital (dev, 13:44 et 13:52).
  `echo "SELECT DATE_FORMAT(created_at,'%Y-%m'), COUNT(*), COUNT(nom_dirigeant), COUNT(capital_social), COUNT(nb_etablissements), COUNT(inpi_enriched_at) FROM bodacc_scan GROUP BY 1;" | $DB` ;
  `echo "SELECT SUM(inpi_has_bilans_pdf = 0 AND inpi_enriched_at IS NULL), SUM(devise_capital = 'EUR' AND capital_social IS NULL) FROM bodacc_scan;" | $DB`
  ```
  2026-03 556454 498795 431961 555247 32704 | 2026-04 563761 514513 448551 562531 8919
  2026-08 195814 1296 1139 1412 1416       | 2026-10 73824 227 138 250 259
  1346555	508062
  ```
- Q8-12. Plafonds et extrêmes : `nb_etablissements = 255` sur 818 lignes et `nb_representants = 255`
  sur 36 (borne de W6, vraie valeur inconnue) ; `capital_social` jusqu'à 5359578585000, 22 valeurs
  au-dessus de l'`INT` signé ; sur les cessions, 100 capitaux d'au moins 1 Md€ portent la moyenne
  de 2388452 à 3610762 € (dev, 13:44 et 13:55). Supposé (code, non exécuté) : un capital au-dessus
  de 2147483647 fait échouer le lot de W6 qui le porte (`INT` de la table temporaire, mode strict),
  et un `nb_etablissements` au-dessus de 255 fait échouer W5 pour ce SIREN, retenté chaque jour.
  `echo "SELECT SUM(nb_etablissements = 255), SUM(nb_representants = 255), MAX(capital_social), SUM(capital_social > 2147483647) FROM bodacc_scan;" | $DB` ;
  `echo "SELECT COUNT(capital_social), SUM(capital_social >= 1000000000), ROUND(AVG(capital_social)), ROUND(AVG(IF(capital_social < 1000000000, capital_social, NULL))) FROM bodacc_scan WHERE type_annonce = 'cession_fonds';" | $DB`
  ```
  818	36	5359578585000	22
  169539	100	3610762	2388452
  ```
- Q8-13. INPI selon la version de l'analyseur (Q6) : 29025 lignes enrichies avant le 25/03 (15329
  sans `inpi_raw`, 13696 avec une clé `content`), 583 lignes du 25/03 au 09/04, toutes enrichies le
  2026-04-08 entre 18:50 et 19:11 et toutes sans `inpi_raw`, 13690 depuis le 10/04 (2392 sans).
  Aucune ligne ne porte un `null` JSON (dev, 13:46 et 13:52) : un chemin faux aurait stocké ce `null`
  (`json_encode(null)`), donc ces lignes sans `inpi_raw` ont pris le chemin « introuvable » (seul
  `inpi_enriched_at`) ; cause non départagée entre un vrai 404 et, dans la version du 25/03, un 401
  non résolu (supposé).
  `echo "SELECT CASE WHEN inpi_enriched_at < '2026-03-25' THEN 1 WHEN inpi_enriched_at < '2026-04-10' THEN 2 ELSE 3 END p, COUNT(*), SUM(inpi_raw IS NULL), SUM(JSON_CONTAINS_PATH(inpi_raw,'one','$.content')), MIN(inpi_enriched_at), MAX(inpi_enriched_at) FROM bodacc_scan WHERE inpi_enriched_at IS NOT NULL GROUP BY p;" | $DB` ;
  `echo "SELECT SUM(inpi_raw IS NOT NULL AND JSON_TYPE(inpi_raw) = 'NULL'), CAST('null' AS JSON) IS NULL FROM bodacc_scan;" | $DB`
  ```
  1 29025 15329 13696 2026-03-06 12:52:53 2026-03-18 23:27:52
  2 583   583   NULL  2026-04-08 18:50:20 2026-04-08 19:10:21
  3 13690 2392  0     2026-04-19 03:00:34 2026-10-20 03:11:58
  0	0
  ```
- Q8-14. Rectificatifs et annulations restent des lignes : radiations `annulation` 14132 ; cessions
  `rectificatif` 6109 et `annulation` 251 ; seules valeurs de `sous_type` : `annonce`,
  `rectificatif`, `annulation` (dev, 13:44). Les pages les filtrent différemment (Q9-6).
  `echo "SELECT type_annonce, sous_type, COUNT(*) FROM bodacc_scan GROUP BY 1, 2;" | $DB`
  ```
  cession_fonds annonce 208407 | annulation 251 | rectificatif 6109
  modification  annonce 586128 | annulation 66  | rectificatif 802
  radiation     annonce 573893 | annulation 14132 | rectificatif 65
  ```
- Q8-15. Départements : 6823 lignes en `20…` (Corse), 24563 en `97…`, 4 en `98…` (dev, 13:44).
  `echo "SELECT SUM(code_postal LIKE '20%'), SUM(code_postal LIKE '97%'), SUM(code_postal LIKE '98%') FROM bodacc_scan;" | $DB`
  ```
  6823	24563	4
  ```
- Q8-16. Passes de rattrapage sur une fenêtre alphabétique : la passe D de `fix-naf` et
  `enrich-inpi` reprennent chaque jour les premiers SIREN par ordre et ne gardent pas la trace d'un
  échec (code, W5 et W7 ; supposé : un SIREN introuvable bloque sa place chaque jour, volume non mesuré).

## Q9 — Conséquences

1. Module Vendeur figé en prod depuis le 2026-09-03 : `vendeur_potentiels` n'a pas été reconstruite
   depuis (Q7) ; pages Vendeurs, Analyse, Dashboard vendeur et couche vendeurs de la carte
   d'accueil ignorent tout ce que la table a reçu depuis. `vendeur_potentiels_new` existe et est
   vide : les deux fins normales de la commande la suppriment ou la renomment (Q4), le dernier
   passage s'est donc arrêté entre sa création et la fin de l'insertion (déduit du code). Cause
   inconnue le matin (supposé : l'insertion échoue chaque nuit, ou elle est sautée ; une piste en
   dev : le nom repris de `commercant` n'est pas tronqué, une modification de 24 mois en porte un de
   401 caractères, avec une `raison_sociale` qui le masque ; colonne `varchar(255)`, mode strict).
   Corrigé le soir par la prod : la tâche n'est pas sautée, elle est lancée et échoue chaque nuit
   depuis le 2026-09-04 ; cause probable, non prouvée : 3 noms de plus de 255 caractères, démasqués
   par la réécriture du scan (§ « Mesures de production du 2026-10-20 (soir) », P4).
   `echo "SELECT COUNT(*), MAX(CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.commercant')))), SUM(CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.commercant'))) > 255), SUM(CHAR_LENGTH(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.commercant'))) > 255 AND (raison_sociale IS NULL OR TRIM(raison_sociale) = '')) FROM bodacc_scan WHERE type_annonce = 'modification' AND date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH);" | $DB` ;
   `echo "SELECT character_maximum_length FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'vendeur_potentiels' AND column_name = 'raison_sociale';" | $DB`
   ```
   267207	401	1	0          (dev, 13:49)
   255
   ```
2. Population vendeur et signaux fondés sur une part des modifications : 21,3 % (2024), 21,5 %
   (2025) et 37,2 % (2026) des modifications publiées sont stockées (Q7). `nb_signaux`,
   `types_signaux`, l'intensité, la dissolution (+12 points) et la courbe des signaux en dépendent ;
   la courbe saute à partir d'août 2026 (supposé pour la prod : répartition mensuelle non mesurée,
   Q8-1) ; mêmes manques sur les signaux avant cession de la fiche cession.
3. Exclusion des « déjà cédés » à contresens : la reconstruction, le calcul des scores et le
   recalcul à la demande retirent les SIREN de cession 2024-2025, des acquéreurs (Q8-5), ignorent
   2022, 2023 et 2026, et ne retirent aucun cédant ; « acquéreurs » du Dashboard vendeur sur 2024 et
   2025 seulement (Q4).
4. Synthèse et tableau de bord Cessions : l'intersection compte les cibles en procédure qui ont
   acheté un fonds, pas celles qui ont vendu (Q4, Q8-5) ; le pourcentage affiché ne se calcule pas
   sur le nombre affiché (285 lignes contre 257 entreprises en dev 2025, Q4).
5. Le tableau de bord Cessions n'affiche ni modifications ni radiations (Q4) : les comptes faux de
   Q8-1 n'y apparaissent pas ; ils passent par la liste Entreprises et les fiches.
6. Trois totaux de cessions 2025 selon la page : Comparaison 45204 (toutes), Synthèse et tableau de
   bord 43972 (hors rectificatif et annulation), Analyse sectorielle 41754 (périmètre marché
   dédoublonné). Le « volume réel » de la Synthèse 2025 compte 32895 lignes avec prix pour 30129
   couples (siren, prix), dont 942 rectificatifs ou annulations pour 756413802 € sur 10654504665 €
   (7,1 %) ; hors rectificatif : 31953 lignes, 29972 couples (dev, 13:55 et 13:57).
   `echo "SELECT (SELECT COUNT(*) FROM bodacc_scan WHERE scan_year = 2025 AND type_annonce = 'cession_fonds'), (SELECT COUNT(*) FROM bodacc_scan WHERE scan_year = 2025 AND type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif','annulation')), (SELECT COUNT(*) FROM bodacc_scan b LEFT JOIN (SELECT siren AS d_siren, prix_cession AS d_prix, MIN(id) AS keep_id FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif','annulation') AND prix_cession > 0 GROUP BY siren, prix_cession) dedup ON dedup.d_siren = b.siren AND dedup.d_prix = b.prix_cession WHERE b.scan_year = 2025 AND b.type_annonce = 'cession_fonds' AND b.sous_type NOT IN ('rectificatif','annulation') AND (CONVERT(b.categorie_vente USING utf8) NOT LIKE 'Apport%' AND CONVERT(b.categorie_vente USING utf8) NOT LIKE 'Attribution%' OR b.categorie_vente IS NULL) AND (b.prix_cession IS NULL OR b.prix_cession = 0 OR b.id = dedup.keep_id));" | $DB` ;
   `echo "SELECT COUNT(*), SUM(prix_cession), SUM(sous_type IN ('rectificatif','annulation')), SUM(IF(sous_type IN ('rectificatif','annulation'), prix_cession, 0)), COUNT(DISTINCT siren, prix_cession) FROM bodacc_scan WHERE scan_year = 2025 AND type_annonce = 'cession_fonds' AND prix_cession > 0;" | $DB`
   ```
   45204	43972	41754
   32895	10654504665	942	756413802	30129
   ```
7. Répartition judiciaire et amiable sans les cessions 2026 (`unknown`, Q8-6) : le filtre
   `cession_type` de l'Analyse sectorielle les écarte et la fiche cession masque la nature `unknown`
   (Q4) (supposé pour la prod, Q8-6).
8. Cartes des cessions sans Corse ni outre-mer : 1238 cessions corses et 2291 d'outre-mer sur 208407
   (hors rectificatif et annulation, 2022-2026) n'y apparaissent pas ; le « département le plus
   actif » d'un secteur peut valoir `20` ou `97` (dev, 13:55 ; Q4).
   `echo "SELECT SUM(code_postal LIKE '20%'), SUM(code_postal LIKE '97%' OR code_postal LIKE '98%'), COUNT(*) FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif','annulation');" | $DB`
   ```
   1238	2291	208407
   ```
9. Affichages faux ou vides : « N° annonce » `A` ou `B` sur les fiches cession et vendeur (Q8-4) ;
   fonction du dirigeant en code (« 30 », « 73 ») sur les fiches, les listes, la carte d'accueil et
   les exports, `RoleDirigeant::label()` ne servant qu'aux `company_officers` (Q8-7) ; nom absent
   sur 202455 lignes 2022 et 203930 lignes 2023, et égal au texte `null` sur 62976 lignes dont
   53864 de 2025, que les pages rendent sans `cleanText()`, qui ne filtre pas ce texte (Q8-3 ;
   supposé : rendu, non vu dans un navigateur) ; recherche par nom sur la colonne seule, vide sur
   64,8 % des lignes de prod (Q7) ; section des signaux de la fiche cession sans numéro ni détail (Q4).
   `git grep -n -E "RoleDirigeant::label" -- app` ; `sed -n 142,146p resources/js/lib/utils.ts`
   ```
   app/Http/Controllers/CarteController.php:1330:            $r['dirigeant_role'] = RoleDirigeant::label($retenu['role'] ?? null);
   export function cleanText(v?: string | null): string | null { if (!v) return null; const t = v.trim();
       return t === '' || /^\[.*\]$/.test(t) ? null : t;
   ```
10. Page Entreprises (Q4) : 2026 absente des boutons d'année (seulement par l'URL), année par défaut
    2025 ; filtre de sous-type toujours vide, ses options (`vente`, `apport`, `dirigeant`…) ne
    correspondant à aucune valeur stockée (Q8-14) ; « N entreprises trouvées » compte des lignes :
    279573 lignes pour 262241 SIREN en 2025 (dev, 13:44) ; colonne Département à `97` pour tout
    l'outre-mer ; export sans prix, acquéreur ni date de naissance. Tri sans départage et export
    sans `LIMIT` (supposé : lignes répétées ou sautées d'une page à l'autre, export « toutes années »
    en échec mémoire ; non reproduit).
    `sed -n 113,134p resources/js/pages/ModuleCessions/Entreprises.tsx | grep -o -E "value: *'[a-z_]+'" | tr '\n' ' '` ;
    `echo "SELECT COUNT(*), COUNT(DISTINCT siren) FROM bodacc_scan WHERE scan_year = 2025;" | $DB`
    ```
    value: 'vente' value: 'apport' value: 'location_gerance' value: 'dirigeant' value: 'capital' value: 'activite' value: 'siege' value: 'statuts' value: 'dissolution' value: 'radiation' value: 'cessation_activite'
    279573	262241
    ```
11. Bouton « Enrichir SIRENE » de la fiche cession : annonce le succès sans rien faire sur une ligne
    déjà marquée, empoisonnée (Q8-3, cause 1) ou vidée (cause 2) (Q5).
12. Scores vendeur : ancienneté à 15 sur 15 « très mature » pour une création au 1900-01-01 (2287
    lignes, Q8-8) ; `listings:resolve-sirens` note sans `types_signaux` (0 sur 20, « Types de
    signaux inconnus ») et sans exclusion des cessions, jusqu'au recalcul du dimanche ; le recalcul
    à la demande classe les signaux sur tout le JSON : 72542 modifications 2026 de dev « direction »
    contre 59303 au calcul de nuit (+22,3 %) (code ; dev, 13:46).
    `sed -n 31,33p app/Services/Scoring/Criteria/Vendeur/AncienneteCriterion.php` ; `sed -n 20,21p app/Services/Scoring/Criteria/Vendeur/TypeSignauxCriterion.php` ;
    `echo "SELECT COUNT(*), SUM(LOWER(COALESCE(bodacc_raw,'')) LIKE '%dirigeant%' OR LOWER(COALESCE(bodacc_raw,'')) LIKE '%administrat%' OR LOWER(COALESCE(bodacc_raw,'')) LIKE '%gérant%'), SUM(LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.modificationsgenerales')),'')) LIKE '%dirigeant%' OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.modificationsgenerales')),'')) LIKE '%administrat%' OR LOWER(COALESCE(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.modificationsgenerales')),'')) LIKE '%gérant%') FROM bodacc_scan WHERE type_annonce = 'modification' AND scan_year = 2026;" | $DB`
    ```
            if ($age >= 20) { return ['score' => 15, 'max' => 15, 'details' => "Entreprise créée depuis {$age} ans — très mature, cession probable"];
            if (empty($types)) { return ['score' => 0, 'max' => 20, 'details' => 'Types de signaux inconnus'];
    121456	72542	59303
    ```
13. Famille NAF et drapeau patrimonial calculés sur des champs effacés : en dev, la table de 00:45
    du 2026-10-09 range 89692 SIREN sans NAF en `autres_non_classe`, dont 1358 avaient, sur une
    modification enrichie avant la reconstruction, une réponse SIRENE donnant un NAF valide
    (supposé : NAF effacé par la réécriture du scan, seul écrivain qui remet `code_naf` à NULL,
    Q3 et Q8-3) ; 256 SIREN non patrimoniaux n'ont que des
    modifications sans forme juridique alors que `sirene_raw` dit 6540 (SCI) (dev, 13:55). Prod :
    ampleur non mesurée.
    `echo "SELECT COUNT(*), SUM(EXISTS (SELECT 1 FROM bodacc_scan m WHERE m.siren = vp.siren AND m.type_annonce = 'modification' AND m.date_publication >= DATE_SUB(vp.rebuilt_at, INTERVAL 24 MONTH) AND m.created_at < vp.rebuilt_at AND m.enriched_at < vp.rebuilt_at AND JSON_UNQUOTE(JSON_EXTRACT(m.sirene_raw,'$.uniteLegale.periodesUniteLegale[0].activitePrincipaleUniteLegale')) REGEXP '^[0-9]{2}[.][0-9]{2}[A-Z]$')), GROUP_CONCAT(DISTINCT famille) FROM vendeur_potentiels vp WHERE vp.code_naf IS NULL;" | $DB` ;
    `echo "SELECT COUNT(*) FROM (SELECT vp.siren FROM vendeur_potentiels vp JOIN bodacc_scan m ON m.siren = vp.siren AND m.type_annonce = 'modification' AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH) WHERE vp.is_patrimonial = 0 GROUP BY vp.siren HAVING MAX(m.forme_juridique) IS NULL AND MAX(JSON_UNQUOTE(JSON_EXTRACT(m.sirene_raw, '$.uniteLegale.periodesUniteLegale[0].categorieJuridiqueUniteLegale'))) = '6540') t;" | $DB`
    ```
    89692	1358	autres_non_classe
    256
    ```
14. Page `/admin` (Q4) : NAF renseigné pour 2025 et 2024 seulement ; « Enrichi SIRENE » compte
    comme enrichis les SIREN des 406307 lignes à réponse 429 (dev, Q8-3) ; « Enrichi INPI »
    sous-estimé (Q8-11) ; liste de crons fausse (`--delay=300`, trois crons absents).
15. Lenteur : la vue d'ensemble du tableau de bord Cessions se recalcule dans la requête HTTP à
    chaque expiration de son cache de 600 s, jamais réchauffé ; le top acquéreurs de la Synthèse après
    une heure (Q4, Q5 ; supposé : ~12 s à froid, chiffre du commentaire de migration, non mesuré).
16. Synthèse par défaut (année 0) : tableau des acquéreurs toujours vide (`WHERE scan_year = 0`, 0
    ligne en dev, 13:44) et titre « Synthèse Marché 0 » ; sélecteur d'années limité à 2025 et 2024
    (Q4 ; supposé : rendu, non vu dans un navigateur).
    `echo "SELECT COUNT(*) FROM bodacc_scan WHERE scan_year = 0;" | $DB`
    ```
    0
    ```
17. Valeur par secteur de la Synthèse : une entreprise est comptée autant de fois qu'elle a de
    lignes de cession (123 lignes pour 119 entreprises en dev 2025), et une entreprise supprimée
    pourrait y entrer (0 en dev) (Q4).
18. Courbe « Procédures collectives détectées par mois » de l'Analyse vendeur : elle montre des
    modifications BODACC, tronquées comme en Q8-1 (Q4).
19. Analyse sectorielle : les filtres type d'acte et département ne s'appliquent pas à tous les
    panneaux, qui se contredisent alors sur une vue filtrée (Q4).
20. Réconciliation (points d'API de la Comparaison, sans appelant dans le front : sans effet visible
    hors appel direct de l'URL) : 2026 non sélectionnable ; « apport » par `LIKE '%pport%'` sur le JSON
    `acte` : 92490 cessions hors rectificatif sur 208407, contre 1438 de catégorie « Apport… » et
    61126 « Autre achat… » (dev, 13:46).
    `echo "SELECT SUM(JSON_UNQUOTE(JSON_EXTRACT(bodacc_raw,'$.fields.acte')) LIKE '%pport%'), SUM(CONVERT(categorie_vente USING utf8) LIKE 'Apport%'), SUM(CONVERT(categorie_vente USING utf8) LIKE 'Autre achat%'), COUNT(*) FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND sous_type NOT IN ('rectificatif','annulation');" | $DB`
    ```
    92490	1438	61126	208407
    ```
21. Supervision : `bodacc:scan-year` remonte un succès même quand l'API échoue ou refuse au-delà de
    10000 (Q3) : `cron_runs` et le récapitulatif ne peuvent signaler ni troncature ni panne.
22. Fiche cession : l'âge du dirigeant vient de `inpi_raw` (24994 lignes de dev) et non de la
    colonne (1011146 lignes) ; un avertissement est écrit au journal à chaque fiche dont `inpi_raw`
    n'a pas de clé `content` (11298 lignes de dev : 24994 moins 13696) (Q4 ; dev, 13:44 et 13:46).
23. À partir du 1er janvier 2027 : décembre 2026 n'est plus relu et les lignes 2026 non encore
    enrichies ne le sont plus par aucun cron (Q5 ; supposé : effet non observable avant).
24. Carte d'accueil : export CSV sans code postal pour les vendeurs, rôle du dirigeant en code, pas
    de département 98x (4 lignes en dev, Q8-15) (Q4).

## Mesures de production du 2026-10-20 (soir)

Prod : `database/audit/complement-bodacc-scan-prod.txt`, sortie de `database/audit/complement-bodacc-scan.sql`
lancée en lecture seule par l'utilisateur le 2026-10-20 au soir (fichier écrit à 21:41 Paris). Dev : la
même requête sur la base de dev le même soir (sortie écrite à 20:21 Paris, `complement-bodacc-scan-dev.txt`
du dossier de travail de #288, non versionné : ses valeurs sont recopiées ici). La mesure de prod a tourné
juste après le scan de 21:00 Paris (dernière réécriture lue : 2026-10-20 19:11:39 UTC, P3a) et avant
l'enrichissement de 23:30 : 1505616 lignes, 8592 de plus qu'au relevé du matin, dont 8618 non enrichies
(25 le matin) ; `cron_runs` s'arrête au passage du 2026-10-19 (P4a). Une mesure se relit par
`grep -P '^P2\t' database/audit/complement-bodacc-scan-prod.txt` (remplacer `P2` ; l'en-tête est la ligne
`mesure` qui la précède). Annonces publiées par mois en 2026 : `API <début> <fin> <famille>` (en-tête du
fichier), relevées le 2026-10-20 vers 13:32 UTC comme celles de 2025 (Q8-1). Couverture = lignes de P1
divisées par les annonces publiées.

### P1 — Lignes par mois et par type, 2025 et 2026

- 2025 : prod = dev sur les 36 cases (mois × type). Q8-1 est donc mesuré en prod pour 2025 : chaque mois
  de modifications garde de 9260 à 9910 lignes sur ses 4 à 6 derniers jours (premier jour du 22 au 26),
  chaque mois de radiations de 9485 à 10000 lignes sur 2 à 10 jours ; couverture de 18,0 à 24,5 % pour
  les modifications, de 15,8 à 42,8 % pour les radiations, de 92,9 à 96,5 % pour les cessions.
- 2026, janvier à juillet : plafonnés en prod comme en dev (modifications de 9673 à 9935 lignes par mois,
  18,9 à 21,9 % des publiées ; radiations de 9824 à 9995, 14,3 à 35,4 %). Prod et dev diffèrent de 1 à
  72 lignes sur 15 cases sur 21 : cause inconnue (supposé : passe intégrale de 2026 faite à part sur
  chaque base à partir du 2026-08-17, ex aequo du jour limite rendus dans un autre ordre par l'API).
- 2026, août à octobre : la prod dépasse le plafond, pas la dev.
  ```
  mois     type           prod   jours (1er-dern.)  dev    jours (1er-dern.)  API     couv. prod  couv. dev
  2026-07  modification    9930   5 (26-31)          9930   5 (26-31)        51619   19,2 %      19,2 %
  2026-08  modification   30325  17 (9-31)          17221  10 (9-21)         43933   69,0 %      39,2 %
  2026-09  modification   46858  21 (2-30)           9912   4 (25-30)        47303   99,1 %      21,0 %
  2026-10  modification   35013  14 (1-20)          25660  12 (1-18)         35491   98,7 %      72,3 %
  2026-07  radiation       9995   9 (21-31)          9995   9 (21-31)        33369   30,0 %      30,0 %
  2026-08  radiation      21371  18 (7-31)          12155  11 (7-21)         27335   78,2 %      44,5 %
  2026-09  radiation      52584  21 (2-30)          10195   1 (30)           62156   84,6 %      16,4 %
  2026-10  radiation      26445  14 (1-20)          22951  13 (1-18)         26463   99,9 %      86,7 %
  2026-08  cession_fonds   3304  22 (2-31)           2534  15 (2-21)          3514   94,0 %      72,1 %
  2026-09  cession_fonds   3000  21 (2-30)           3000  21 (2-30)          3101   96,7 %      96,7 %
  2026-10  cession_fonds   2451  14 (1-20)           2106  13 (1-18)          2558   95,8 %      82,3 %
  année 2026, prod : modifications 181042 / 472582 = 38,3 % ; radiations 169761 / 404319 = 42,0 % ; cessions 34598 / 36336 = 95,2 %
  ```
- Pourquoi (code) : chaque nuit à 21:00 Paris, `bodacc:scan-year 2026 --resume --refresh=2` repasse le
  mois courant et le précédent de l'année courante (`refreshMonths()`), et une passe d'un mois ne lit que
  les 10000 annonces les plus récentes de chaque type (tri `dateparution`, refus au-delà, W1 : les lignes
  gardées d'un mois clos sont celles de ses derniers jours, ci-dessus). Tant que le mois court, ces 10000
  plus récentes avancent d'une nuit à l'autre : l'union des passes couvre le mois depuis la première
  passe, tant que moins de 10000 annonces d'un type paraissent entre deux passes. La prod passe chaque nuit
  depuis le 2026-08-17 (première réécriture lue le 2026-08-17 à 19:00:28 UTC, P3a ; septembre couvre ses
  21 jours de publication pour les trois types) ; la dev ne passe que machine allumée (12 passages du
  2026-08-18 au 2026-10-19, Q5), d'où son septembre réduit à ses derniers jours.
  `sed -n 165,174p app/Console/Commands/BodaccScanYearCommand.php` ; `sed -n 252,255p bootstrap/app.php` ; `sed -n 39p app/Http/Integrations/Bodacc/GetBodaccScanPage.php`
  ```
      private function refreshMonths(int $year, int $count): array
          if ($year !== (int) date('Y')) { return []; }   $end = (int) date('n');   return range(max(1, $end - $count + 1), $end);
          $schedule->command('bodacc:scan-year '.date('Y').' --resume --refresh=2')   ->dailyAt('21:00')
              'sort'    => 'dateparution',
  ```
- Ce que ça change à la couverture : un mois clos ne se complète jamais (le rafraîchissement ne vise que
  l'année courante) : 2022 à 2025 et janvier à juillet 2026 restent tronqués ; août 2026 a perdu ce qui a
  paru avant la première passe (modifications du 1er au 8, radiations du 1er au 6) ; septembre et octobre
  sont presque complets, sauf quand plus de 10000 annonces d'un type paraissent entre deux passes : en dev,
  10195 radiations sont gardées pour le seul 2026-09-30, donc au moins 10195 ont paru ce jour-là, plus
  qu'une passe n'en lit ; les 9572 radiations de septembre qui manquent en prod sont probablement celles
  des jours chargés (supposé : l'API ne donne pas de compte par jour, sa réponse n'a que la facette
  `familleavis`). Une nuit sans passe (planificateur arrêté, déploiement) aurait le même effet au-delà de
  10000 annonces. Le total 2026 mêle des mois complets et des mois tronqués, et la courbe mensuelle des
  modifications est multipliée par 3,1 de juillet à août et par 4,7 de juillet à septembre.
- Cessions : même un mois complet perd de 3,3 à 6,0 % des ventes publiées (août à octobre 2026) : la perte
  de Q8-2 ne vient pas du plafond (cause toujours inconnue).
- Effet : Q8-1 (2026) confirmé et précisé (août depuis le 9, radiations de septembre à 84,6 %) ; Q9-2
  (saut de la courbe en août 2026) confirmé en prod ; Q8-2 confirmé.

### P2 — Colonnes par année

```
       lignes   non enr.  rép. valide  rép. 429  429 sans NAF  nom NULL  nom ''   '' + rép. valide  NAF vide  forme vide  vidées
prod
2022   281149        3       78116     202991      158208           0    241559        38526        158249     203033       7
2023   282612       14       77999     204577      163789           0    242033        37420        163820     204613       9
2024   276881        0      276612          0           0        2643       269            0           253        270       1
2025   279573        0      279203          0           0      278341         1            0           374       3261    2891
2026   385401     8601      376520          0           0      213664       370          264         43885     213770  205063
total 1505616     8618     1088450     407568      321997      494648    484232        76210        366581     624947  207971
dev
2022   281149       39       78701     202406      161643           0    241559        39111        161684     202448       7
2023   282612       25       78691     203885      166976           0    242033        38112        167008     203921       9
2024   276881        0      276612          0           0        2611       269            0           256        270       1
2025   279573        0      279203          0           0      276759         1            0           374       3135    2765
2026   269638   205230       64346          0           0      214886       120           63        199373     214943    9656
total 1389853   205294      777553     406291      328619      494256    483982        77286        528695     624717   12438

       nom affiché « null »  nom affiché absent  cessions unknown  fonction en code  dirigeant sans date INPI  cessions Corse  outre-mer
prod   2022 4147 | 2023 3540 | 2024 167 | 2025 53889 | 2026 42808 | total 104551
       2022 203033 | 2023 204613 | 2024 269 | 2025 370 | 2026 8881 | total 417166
       2026 34598, autres années 0 ;  fonction en code 769058 (2026 : 0) ;  dirigeant sans date INPI 976476 (2026 : 0) ;  Corse 1248, outre-mer 2304
dev    « null » 62976 (2026 : 1246) ; absent 612300 (2026 : 205292) ; unknown 33490 ; code 769075 ; sans date 976492 ; Corse 1238, outre-mer 2291
```

- Q8-3, cause 1 (réponses 429) : confirmé en prod : 407568 lignes 2022-2023 (27,1 % de la table ; dev
  406291), mêmes dates d'enrichissement (du 2026-04-28 10:21:29 au 2026-04-30 08:23:24), toutes en 429,
  aucune de 2024 à 2026 ; 321997 sans NAF (dev 328619). Le nom vide survit à une réponse valide sur 75946
  lignes 2022-2023 (dev 77223). Écart : la prod garde 1277 réponses d'erreur et 1582 noms 2025 manquants
  de plus que la dev, partie du même état le 2026-08-17. Cause inconnue (supposé : la passe D de
  `bodacc:fix-naf`, quotidienne en prod, donne à 06:00 un NAF aux cessions qui n'en ont pas sans les
  réenrichir, ce qui les retire de la sélection de `bodacc:reenrich-cession-naf` à 16:00 ; en dev, où
  `fix-naf` tourne moins, W4 les a réenrichies par SIRENE, réponse et nom compris, sur toutes les lignes
  du SIREN ; réponses d'erreur 2022-2023 qui ont un NAF : prod 44783 et 40788, dev 40763 et 36909).
- Q8-3, cause 2 (réécriture) : aggravé : 207971 lignes en prod, 12438 en dev (P3).
- Q8-3, cause 3 (2025 sans nom) : confirmé : 278341 lignes 2025 sur 279573 sans nom (99,6 % ; dev 276759).
- 2026 : `nom NULL` = `vidées` + `non enr.` exactement (213664 = 205063 + 8601) : toute ligne 2026 sans
  nom a été vidée par le scan ou n'est pas encore enrichie.
- Nom affiché (Q8-3 suite, Q9-9) : le texte `null` sur 104551 lignes en prod (dev 62976), dont 42808 en
  2026 (dev 1246), les lignes vidées retombant sur `sirene_raw`, où `denominationUniteLegale` vaut `null`
  pour une personne physique : aggravé ; nom absent sur 417166 lignes (dev 612300), dont 407646 en
  2022-2023 (réponses d'erreur) et 8881 en 2026 (pas encore enrichies) : moindre, la dev ayant 205230
  lignes 2026 jamais enrichies.
- Q8-6 : confirmé : les 34598 cessions 2026 sont toutes `unknown` (total des cessions 2026 de P1) ; aucune
  de 2022 à 2025.
- Q8-7 : confirmé : 769058 fonctions en code (dev 769075), aucune en 2026.
- Q8-11 : confirmé : 976476 lignes avec un dirigeant sans date INPI (dev 976492), aucune en 2026 :
  l'import n'a touché aucune ligne 2026.
- Q9-8 : confirmé : 1248 cessions corses et 2304 d'outre-mer, hors rectificatif et annulation (dev 1238
  et 2291).
- Q9-14 : la page Admin compte comme enrichis les SIREN des 407568 lignes à réponse d'erreur.
- Remplissage par année (lignes moins vides, sur lignes) : `raison_sociale` 2022 14,1 %, 2023 14,4 %,
  2024 98,9 %, 2025 0,4 %, 2026 44,5 %, total 35,0 % ; `code_naf` 43,7 %, 42,0 %, 99,9 %, 99,9 %,
  88,6 % ; `forme_juridique` 27,8 %, 27,6 %, 99,9 %, 98,8 %, 44,5 %.

### P3 — Lignes enrichies puis vidées par le scan

- Prod : 207954 lignes (`scan_year` 2025 et 2026) enrichies puis réécrites sans forme juridique (dev
  12421). 2891 de 2025, vidées par le scan initial des 3 et 4 mars 2026 (dev 2765 ; les 126 de moins ont
  sans doute été réenrichies en dev depuis, supposé par W4). 205063 de 2026 :
  ```
  mois     vidées  lignes du mois  part     sans NAF  dernière réécriture (UTC)
  2026-01       2              —             0       2026-08-17 19:00:28
  2026-07   20435          24344   83,9 %     7       2026-08-29 → 2026-08-31
  2026-08   35213          55000   64,0 %    15       2026-08-19 → 2026-09-30
  2026-09   94100         102442   91,9 %  21628      2026-09-07 → 2026-10-20
  2026-10   55313          63909   86,5 %  13525      2026-10-05 → 2026-10-20
  ```
  (lignes du mois : somme des trois types de P1 ; dev : 1544, 1112, 4903 et 2097 lignes vidées de
  juillet à octobre.) `date_creation_entreprise` manque sur toutes les lignes 2026 (`creation_vide` =
  205063), pas sur les 2891 de 2025 (`creation_vide` 0, prod et dev ; supposé : rendue depuis
  `sirene_raw` par `bodacc:backfill-fields`, W9, commande manuelle non datée). Le NAF
  est revenu sur 172779 des 172890 lignes vidées que le scan n'a pas repassées ce soir-là, et manque sur
  les 35064 réécrites le soir même (P3b), que `fix-naf` ne voit qu'à 06:00.
- Lecture de P3b : P3b date la dernière réécriture de chaque ligne vidée, pas le nombre de lignes vidées
  ce jour-là. Une ligne du mois courant est réécrite chaque nuit tant qu'elle reste parmi les 10000 plus
  récentes de son mois et de son type : elle ne compte qu'à sa dernière nuit. Les 35064 lignes du
  2026-10-20 sont toutes les lignes vidées encore dans les passes de ce soir (septembre et octobre),
  vidées pour la plupart les nuits précédentes ; les 20213 du 2026-08-31 et les 23057 du 2026-09-30 sont
  des lignes de juillet et d'août à leur dernière nuit de « mois précédent ». Le nombre de lignes vidées
  par nuit n'est pas mesuré ; il ne dépasse pas celui des lignes enrichies depuis leur passe précédente
  (P5b : de 6 à 10029 par jour).
- Pourquoi la prod en a 17 fois plus que la dev : la prod enrichit chaque nuit presque tout (8618 lignes
  non enrichies au soir, P2 ; 105998 lignes enrichies en 29 jours, P5b) et repasse chaque nuit les deux
  derniers mois : une annonce du mois courant est enrichie à 23:30, puis vidée au scan suivant, à 21:00 ;
  la dev a 205230 lignes 2026 jamais enrichies, donc peu à vider.
- Effet : Q8-3 cause 2 aggravé ; l'effet sur `vendeur_potentiels` supposé en Q9-13 est mesuré en P7.

### P4 — Reconstruction de `vendeur_potentiels`

- P4a : un passage par nuit du 2026-08-25 au 2026-10-19 (56 nuits) : succès du 2026-08-25 au 2026-09-03
  (10), échec chaque nuit du 2026-09-04 au 2026-10-19 (46). La tâche est lancée et échoue : l'hypothèse
  « sautée » de Q9-1 est infirmée (corrigée plus haut). Durée vide : `RecordCronRun` lit
  `$event->runtime`, que l'événement de fin d'une tâche de fond n'a pas. Dev : succès les 2026-10-03, 08
  et 09, aucun échec.
  `sed -n 46,52p app/Listeners/RecordCronRun.php` ; `grep -n "public Event" vendor/laravel/framework/src/Illuminate/Console/Events/ScheduledBackgroundTaskFinished.php`
  ```
              if ($event instanceof ScheduledTaskFailed) { $status = 'failed'; $runtimeMs = null;
              } else { $status = (($task->exitCode ?? 0) === 0) ? 'success' : 'failed';
                  $runtimeMs = isset($event->runtime) ? (int) round(((float) $event->runtime) * 1000) : null;
  15:        public Event $task,
  ```
- P4b : aucune insertion de la reconstruction en cours pendant la mesure (prod et dev : 0).
- P4c : prod, 326793 modifications dans la fenêtre de 24 mois, dont 3 au nom (expression de la
  reconstruction) de plus de 255 caractères, 401 au plus, la première créée le 2026-09-03 à 19:07:38 UTC
  (21:07 Paris, scan du soir) ; date de naissance de 7 caractères au plus et aucune dans le futur (autre
  valeur qui ferait échouer l'insertion, `date_naissance_dirigeant varchar(7)` : écartée). Dev : 267207
  modifications, 0, 239 au plus.
- Code : la reconstruction copie le nom `MAX(COALESCE(raison_sociale, commercant, denomination))` sans
  troncature dans `raison_sociale`, `varchar(255)` (`$table->string()`, aucun `defaultStringLength`) ; la
  connexion MySQL est en mode strict, où une valeur trop longue fait échouer l'instruction au lieu d'être
  tronquée, ce que le scan dit pour ses propres colonnes ; l'`INSERT … SELECT` n'a ni `try` ni `catch`, et
  `vendeur_potentiels_new` reste vide (relevé du matin, Q7).
  `sed -n 127,131p app/Console/Commands/RebuildVendeurPotentielsCommand.php` ; `sed -n 35p database/migrations/2026_06_01_000002_create_vendeur_potentiels_table.php` ; `git grep -c defaultStringLength -- app config bootstrap database` ; `sed -n 53p config/database.php` ; `sed -n 366,367p app/Services/BodaccScanService.php` ; `grep -c -E "\btry\b|catch \(" app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  ```
  MAX(COALESCE( NULLIF(TRIM(m.raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''), JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination')) )) AS raison_sociale,
              $table->string('raison_sociale')->nullable();
  (aucune ligne, code de sortie 1)
              'strict' => true,
              // ⚠️ `truncate` conservé PAR-DESSUS : `code_naf` est un `varchar(6)` et le mode strict
              //    rejette (ne tronque pas) une valeur plus longue. …
  0
  ```
- Reproduction en dev (20:18 UTC), même agrégation que la reconstruction (exclusion des cessions
  2024-2025, années 2024 à 2026, fenêtre de 24 mois, regroupement par SIREN) : sur 248956 SIREN, aucun
  nom au-delà de 255 caractères (239 au plus) ; sans `raison_sociale`, un SIREN passerait à 401
  caractères, celui de la modification du 2024-10-29 dont le `commercant` fait 401 caractères et la
  `raison_sociale` 117 (ligne jamais réécrite, 2024 n'étant pas repassée).
  `echo "SELECT COUNT(*), SUM(lg > 255), MAX(lg), SUM(lg_sans_raison > 255), MAX(lg_sans_raison) FROM (SELECT m.siren, CHAR_LENGTH(MAX(COALESCE(NULLIF(TRIM(m.raison_sociale), ''), NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''), JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))))) AS lg, CHAR_LENGTH(MAX(COALESCE(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''), JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))))) AS lg_sans_raison FROM bodacc_scan AS m LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025) AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren WHERE m.type_annonce = 'modification' AND m.scan_year IN (2024, 2025, 2026) AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH) AND m.siren IS NOT NULL AND m.siren != '' AND cessed.cs IS NULL GROUP BY m.siren) t;" | $DB`
  ```
  sirens_fenetre 248956 | sirens_nom_trop_long 0 | longueur_max 239 | sirens_trop_long_sans_raison 1 | longueur_max_sans_raison 401
  ```
- Chronologie (supposé, à confirmer par P8) : la première ligne au nom trop long, créée par le scan du
  2026-09-03 à 21:07 Paris avec un nom NULL, a sans doute été enrichie par le cron de 23:30 avant la
  reconstruction de 00:45 (nom masqué : succès), puis vidée par le scan du lendemain (P3 : toute ligne du
  mois courant est réécrite chaque nuit) et jamais réenrichie : nom de plus de 255 caractères à chaque
  reconstruction depuis le 2026-09-04.
- Statut : cause probable, non prouvée. Il manque : (a) le message d'erreur, qu'aucune requête ne peut
  lire : `cron_runs` n'a pas de colonne pour lui (`command`, `status`, `runtime_ms`, `ran_at`) et la
  sortie d'une tâche de fond part dans `/dev/null` ; l'exception est écrite par le noyau console de
  Laravel dans `storage/logs/laravel.log` (canal par défaut `stack` puis `single`, aucun `LOG_CHANNEL`
  dans `docker-compose.prod.yml`, volume `app_logs`) ; (b) la preuve que les 3 noms ne sont pas écartés
  par l'exclusion des cessions 2024-2025 et l'emportent dans le `MAX()` de leur SIREN. Autres valeurs
  qui feraient échouer l'insertion en mode strict, non mesurées en prod : `valuation_median
  decimal(15,2)` venu d'un `bigint`, `opportunity_score tinyint unsigned` d'un `int`, `opportunity_level
  varchar(20)` d'un `varchar(255)` (dev, `information_schema`).
  `sed -n 21,28p database/migrations/2026_06_01_000001_create_cron_runs_table.php` ; `sed -n 54,59p app/Listeners/RecordCronRun.php` ; `sed -n 59,60p vendor/laravel/framework/src/Illuminate/Console/Scheduling/CommandBuilder.php` ; `sed -n 199p vendor/laravel/framework/src/Illuminate/Foundation/Console/Kernel.php` ; `grep -c LOG_CHANNEL docker-compose.prod.yml` ; `sed -n 515,523p DEPLOY.md`
  ```
              $table->string('command')->index();  $table->string('status', 20);  $table->unsignedInteger('runtime_ms')->nullable();  $table->timestamp('ran_at')->index();
              CronRun::create([ 'command' => $command, 'status' => $status, 'runtime_ms' => $runtimeMs, 'ran_at' => now(), ]);
              '('.$event->command.$redirect.$output.' 2>&1 ; '.$finished.' "$?") > '  .ProcessUtils::escapeArgument($event->getDefaultOutput()).' 2>&1 &'
              $this->reportException($e);
  0
  Les tâches tournent en `runInBackground()` : leur sortie part dans `/dev/null` … Tout passe par le fichier de log, conservé entre les déploiements dans le volume `app_logs`
  ```
- Vérifications proposées pour #296, en lecture seule, à lancer par l'utilisateur (non lancées) :
  1. Le message de l'exception, dans le log de prod (sans valeur des données : le message SQL ne cite que
     la colonne) :
     `docker exec laravel-inertia-scheduler-prod sh -c 'grep -E "^\[2026-09-0[3-5] 2[23]:" storage/logs/laravel.log | cut -c1-220'`
     Attendu si la cause est la bonne : le 2026-09-03 `vendeur:rebuild-potentiels COMPLETED` ; les
     2026-09-04 et 05 `SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column
     'raison_sociale'`, puis `vendeur:rebuild-potentiels FAILED`.
  2. La requête P8, même agrégation que la reconstruction ; elle ne sort qu'une longueur, des dates et un
     compte ; coût de P4c ; hors de 00:30-01:00 et de 21:00-21:30 :
     ```sql
     SET SESSION TRANSACTION READ ONLY;
     SELECT 'P8' AS mesure, t.longueur_nom, t.creee_min, t.enrichie_max, t.reecrite_max, t.modifications
     FROM (
       SELECT m.siren,
              CHAR_LENGTH(MAX(COALESCE(NULLIF(TRIM(m.raison_sociale), ''),
                  NULLIF(JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.commercant')), ''),
                  JSON_UNQUOTE(JSON_EXTRACT(m.bodacc_raw, '$.fields.denomination'))))) AS longueur_nom,
              MIN(m.created_at) AS creee_min, MAX(m.enriched_at) AS enrichie_max,
              MAX(m.updated_at) AS reecrite_max, COUNT(*) AS modifications
       FROM bodacc_scan AS m
       LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan
                  WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025)
                    AND siren IS NOT NULL AND siren != '') cessed ON cessed.cs = m.siren
       WHERE m.type_annonce = 'modification'
         AND m.scan_year IN (2024, 2025, 2026)
         AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH)
         AND m.siren IS NOT NULL AND m.siren != ''
         AND cessed.cs IS NULL
       GROUP BY m.siren
       HAVING longueur_nom > 255
     ) t;
     ```
     Une ligne au moins prouve que l'`INSERT` reçoit un nom trop long ; une `enrichie_max` antérieure à
     `reecrite_max` appuie le nom démasqué par la réécriture. Aucune ligne : la cause est ailleurs (lire
     alors le log, point 1). Les années `(2024, 2025, 2026)` sont celles de `modificationScanYears()`
     jusqu'au 2026-12-31.
- Effet : Q9-1 : cause « inconnue » devenue « probable » (noms trop longs démasqués par la réécriture) ;
  rattachement #296, dont l'étape 1 lit ce log.

### P5 — Débit des enrichissements

- P5a (INPI, 30 derniers jours) : de 45 à 850 SIREN par jour, 5923 SIREN (6437 lignes) en 29 jours ; 45
  ou 46 SIREN les 2026-09-22, 10-04, 10-06, 10-11 et 10-13 seulement ; le compte mêle le cron et les
  boutons des fiches. La coupure « chaque jour vers 45 SIREN » supposée en W5 est infirmée (corrigée plus
  haut) : elle n'apparaît que 5 jours sur 29. Dev : 4 jours, de 57 à 88 SIREN. Stock de SIREN jamais
  enrichis par l'INPI : non mesuré en prod.
- P5b (SIRENE, 30 derniers jours) : 105998 lignes en 29 jours, de 6 à 10029 par jour (supposé : les jours
  presque vides suivent un scan sans nouvelle annonce). Dev : 59665 lignes en 13 jours. Confirme que la
  prod enrichit chaque nuit les lignes nouvelles (8618 non enrichies au soir, P2).

### P6 — Index

- Prod : 24 index, 42 couples (index, position, colonne, unicité), empreinte 91595904059 ; dev identique.
  Q1 « index de prod non mesurés (supposé : identiques) » : confirmé.

### P7 — Famille et drapeau patrimonial de `vendeur_potentiels` (table du 2026-09-03)

- P7a : prod, 14488 vendeurs sans NAF sur 236758 (6,1 %), tous dans la famille par défaut
  `autres_non_classe` (libellé « Autres / Non classé »), dont 8583 (59,2 %) avaient, sur une modification
  créée et enrichie avant la reconstruction, une réponse SIRENE au NAF valide. Dev (table du 2026-10-09) :
  89692 et 1358 : la dev a 6 fois plus de vendeurs sans NAF, ses 205230 lignes 2026 n'ayant jamais été
  enrichies (P2), mais 6 fois moins de NAF connus et perdus. Cause, déduite du code : la réécriture du
  scan à 21:00 Paris remet `code_naf` à NULL (seul écrivain qui le fait sur une ligne dont `sirene_raw`
  donne un NAF), et la reconstruction de 00:45 lit `MAX(code_naf)` avant que `fix-naf` ne le rende à
  06:00.
  `sed -n 616p app/Services/NafService.php` ; `git grep -n -E "'code_naf' +=>" -- app/Services/BodaccScanService.php app/Console/Commands/FixBodaccNafCommand.php`
  ```
          $lines    = ["WHEN {$column} IS NULL OR {$column} = '' THEN '{$catchAll}'"];
  BodaccScanService.php:370 (scan, champ absent du JSON BODACC) | :470 (enrichissement SIRENE) | FixBodaccNafCommand.php:137, 168, 192, 253 (valeurs non nulles)
  ```
- P7b : prod, 4579 SIREN non patrimoniaux dont toutes les modifications de la fenêtre ont une forme
  juridique vide alors que `sirene_raw` dit SCI (6540) ; dev 256. Le drapeau patrimonial ne voit une SCI
  que par la forme juridique ou le NAF, vidés par la réécriture : ces SCI sont comptées comme vendeurs
  (ADR-006). Majorant : la mesure ne vérifie ni l'effectif ni le chiffre d'affaires, que le drapeau exige
  nuls, et lit la forme juridique d'aujourd'hui, pas celle du 2026-09-03.
  `sed -n 74,79p app/Support/SocietePatrimoniale.php`
  ```
          $objet = "({$formeJuridique} IN ({$formes}) OR " . implode(' OR ', $testsNaf) . ')';
          return "CASE WHEN {$objet} AND COALESCE({$effectifs}, 0) = 0 AND COALESCE({$ca}, 0) = 0 THEN 1 ELSE 0 END";
  ```
- Effet : Q9-13 mesuré en prod (« ampleur non mesurée » : 8583 vendeurs mal classés, jusqu'à 4579 SCI
  comptées comme vendeurs).

### Mesure de dev complémentaire (2026-10-20, 20:08 UTC)

- L'exclusion des « déjà cédés » de la reconstruction retire en dev 7240 des 256196 SIREN modifiés sur 24
  mois : des acquéreurs de 2024-2025 (Q8-5, Q9-3). Prod : non mesuré.
  `echo "SELECT COUNT(DISTINCT m.siren), COUNT(DISTINCT IF(c.cs IS NOT NULL, m.siren, NULL)) FROM bodacc_scan m LEFT JOIN (SELECT DISTINCT siren AS cs FROM bodacc_scan WHERE type_annonce = 'cession_fonds' AND scan_year IN (2024, 2025) AND siren IS NOT NULL AND siren != '') c ON c.cs = m.siren WHERE m.type_annonce = 'modification' AND m.scan_year IN (2024, 2025, 2026) AND m.date_publication >= DATE_SUB(NOW(), INTERVAL 24 MONTH) AND m.siren IS NOT NULL AND m.siren != '';" | $DB`
  ```
  256196	7240
  ```

### Corrections apportées plus haut

- W5 : « coupé chaque jour vers 45 SIREN » infirmé (P5a).
- Q9-1 : « ou elle est sautée » infirmé (P4a) ; cause « inconnue » devenue « probable » (P4).
- Confirmés sans correction du texte : index identiques (Q1, P6), mêmes lignes 2025 par mois (Q7, P1),
  2026 hors plafond d'août à octobre (Q8-1, P1), causes 1 à 3 de Q8-3 (P2, P3), Q8-6, Q8-7, Q8-11, Q9-2,
  Q9-7, Q9-8 (P2).

## Vérification des défauts urgents (2026-10-22)

Requête `database/audit/verification-urgents.sql`, sortie `database/audit/verification-urgents-prod.txt`
(V1 à V5) : scan quotidien à 1 ou 2 mots-clés par passage (passages 258 à 267) ; entreprise id 7
au SIREN vide, nom « N/A », 102058 annonces ; 207571 lignes 2026 enrichies puis vidées sur 386985 ;
`vendeur:rebuild-potentiels` en échec les nuits du 2026-10-17 au 2026-10-21, `vendeur_potentiels`
reconstruite le 2026-09-03 22:45 UTC (236758 vendeurs) ; `enrich:legifrance` : 14 `failed` en
7 jours.

Cause de l'échec de la reconstruction (défaut (1)), lue dans le journal du conteneur scheduler de
prod, accord de l'utilisateur du 2026-10-22 :
```
ssh <serveur> "docker exec laravel-inertia-scheduler-prod grep -i -B1 -m 2 'INSERT INTO vendeur_potentiels_new' storage/logs/laravel.log" | cut -c1-400
[2026-10-21 22:45:56] production.ERROR: SQLSTATE[22001]: String data, right truncated: 1406 Data too long for column 'raison_sociale' at row 11652 (Connection: mysql, SQL:
            INSERT INTO vendeur_potentiels_new (
```
La cause « nom de plus de 255 caractères copié dans `raison_sociale` » passe de supposée à
prouvée. Reste supposé : que la ligne fautive soit l'une des 3 de P4c, démasquée par le vidage du
scan.
