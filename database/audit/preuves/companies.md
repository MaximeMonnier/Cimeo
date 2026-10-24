# companies

Preuves fusionnées des relevés A et B (#289, étape 3 de `database/audit/METHODE.md`), 2026-10-22.
`$DB` = `docker compose exec -T db sh -c 'mysql -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `EXPLAIN` seulement, en `SET SESSION TRANSACTION READ ONLY` ;
horloge en UTC). Prod = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, 2026-10-20
à 10:16 Paris). `$PV` = `database/audit/verification-urgents-prod.txt` ; `$PA` =
`database/audit/complement-annonces-prod.txt`. `$C` = sortie de dev de
`database/audit/complement-entreprises.sql` du 2026-10-22 à 14:51 UTC, gardée hors dépôt ; sa
colonne EN1 `egal_code_tranche` comptait aussi 1 et 12 (EN1 corrigée relancée à 15:55 UTC, Q7).
Les dates de la table sont en UTC (`grep -n "'timezone'" config/app.php` → `68: 'timezone' => 'UTC'`).
Relevés A (15:20 à 15:40 UTC) et B (14:50 à 15:10 UTC), mesures de la fusion de 15:42 à 17:45 UTC :
toutes postérieures à la dernière écriture datée de la table en dev
(`echo "SELECT MAX(updated_at) FROM companies;" | $DB` → `2026-10-22 09:03:45`). La base de dev a
été restaurée le 2026-08-17 (`bodacc_scan_jobs.md`, Q7) : un chiffre de dev n'est pas un chiffre
de prod.

## Q1 — Schéma

- 37 colonnes. `siren` `varchar(255) NOT NULL`, index unique sans `deleted_at` (il couvre les
  lignes retirées) ; `name` `NOT NULL` sans défaut ; `effectifs` `int NOT NULL DEFAULT 0` ;
  `health_status` ENUM de 6 valeurs, défaut `unknown` ; `source` ENUM de 4 valeurs, défaut
  `bodacc` ; `nb_etablissements` `smallint unsigned`, `nb_representants` `tinyint unsigned` ;
  `inpi_raw` JSON. Dix index secondaires, aucun sur `deleted_at`, que presque toutes les lectures
  filtrent (Q4). Écart A/B tranché : 37 colonnes, pas 36 (A).
  `echo "SHOW CREATE TABLE companies\G" | $DB` ;
  `echo "SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'companies'; SHOW INDEX FROM companies WHERE Column_name = 'deleted_at';" | $DB`
  ```
  `siren` varchar(255) … NOT NULL,   `name` varchar(255) … NOT NULL,   `effectifs` int NOT NULL DEFAULT '0',
  `status` varchar(255) … DEFAULT NULL,   `activity` varchar(255) … DEFAULT NULL,   `legal_form` varchar(255) … DEFAULT NULL,
  `health_status` enum('healthy','in_difficulty','collective_procedure','judicial_recovery','liquidation','unknown') … NOT NULL DEFAULT 'unknown',
  `is_target` tinyint(1) NOT NULL DEFAULT '0',
  `source` enum('bodacc','manual','bodacc_sync','bodacc_sync_cession') … NOT NULL DEFAULT 'bodacc',
  `nb_etablissements` smallint unsigned DEFAULT NULL,   `nb_representants` tinyint unsigned DEFAULT NULL,
  `inpi_raw` json DEFAULT NULL,   `deleted_at` timestamp NULL DEFAULT NULL,
  UNIQUE KEY `companies_siren_unique` (`siren`), KEY inpi_enriched_at, is_target, health_status, (is_target,health_status),
  naf_code, postal_code, source, (created_at,is_target), companies_listing_detected_idx (listing_detected_at)
  ) ENGINE=InnoDB AUTO_INCREMENT=355056
  37
  (vide)
  ```
- Dix tables filles pointent vers `companies (id)`, toutes `ON DELETE CASCADE` : une suppression
  définitive efface annonces, documents, dirigeants, valorisation, raisons, journal, favoris,
  comptes, score et chronologie. `vendeur_potentiels.company_id` n'a pas de clé étrangère. Écart
  A/B tranché : dix clés (B écrit « onze » et en liste dix).
  `echo "SELECT k.table_name, r.delete_rule FROM information_schema.key_column_usage k JOIN information_schema.referential_constraints r ON r.constraint_schema = k.constraint_schema AND r.constraint_name = k.constraint_name WHERE k.table_schema = DATABASE() AND k.referenced_table_name = 'companies'; SELECT COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND referenced_table_name = 'companies';" | $DB` ;
  `echo "SELECT c.table_name FROM information_schema.columns c WHERE c.table_schema = DATABASE() AND c.column_name = 'company_id' AND NOT EXISTS (SELECT 1 FROM information_schema.key_column_usage k WHERE k.table_schema = c.table_schema AND k.table_name = c.table_name AND k.column_name = c.column_name AND k.referenced_table_name = 'companies');" | $DB`
  ```
  bodacc_announcements · company_documents · company_officers · company_valuations · difficulty_reasons ·
  enrichment_logs · favorites · financial_data · opportunity_scores · procedure_timeline   (CASCADE pour les dix)
  10
  vendeur_potentiels
  ```
- Table recréée le 2026-08-20 à 09:01:29 UTC, jour de la migration de l'ENUM `source` (supposé :
  par son `ALTER … MODIFY`) ; compteur 355056 pour 240136 lignes, plus grand id 355055 (dev).
  (Corrigé par la prod : en prod, table recréée le 2026-08-20 à 10:29:54, heure du serveur, et
  5 versions de ligne laissées depuis par des `ALTER … INSTANT`, d'origine inconnue ; IX2 de la
  section « Mesures de production du 2026-10-24 (relecture) ».)
  `echo "SET SESSION information_schema_stats_expiry = 0; SELECT create_time, auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'companies'; SELECT COUNT(*), MAX(id) FROM companies;" | $DB`
  ```
  2026-08-20 09:01:29	355056
  240136	355055
  ```
- Quatorze migrations, toutes inscrites en dev (la recherche ramène aussi
  `2026_08_13_000001_add_ville_to_vendeur_potentiels`, qui ne fait que citer la table dans un
  commentaire). Écart A/B tranché : `add_inpi_columns_to_companies` est créée par `7d84cf6` (B) ;
  le `1d73b30` de A vient de `git log --follow`, qui la confond avec la migration de `bodacc_scan`
  que ce commit crée.
  `for f in $(git grep -l -E "Schema::(create|table)\('companies'|\`companies\`|table\('companies'\)" -- database/migrations | sort); do printf '%s | ' "$(basename $f .php)"; git log --format='%h %ad' --date=short -- "$f" | tr '\n' ' '; echo; done` ;
  `echo "SELECT migration, batch FROM migrations WHERE migration REGEXP 'compan|performance_indexes|missing_indexes|nb_etablissements|canonicalize_naf' ORDER BY id;" | $DB` ;
  `git show --stat=200 --format=%h 1d73b30 | grep add_inpi`
  ```
  2025_11_30_164001_companies                          dc61a2e 2025-11-30  (lot 1)  création : siren unique, name, activity, category, effectifs, creation_date, address, status, ape_label
  2025_12_04_210554_add_status_fields_to_companies     1682026 2025-12-04  (2)  health_status, procedure_date, procedure_type, is_target, last_synced_at
  2025_12_07_142506_add_enrichment_fields              4f5c592 2025-12-07  (5)  postal_code, city, naf_code, legal_form, capital, employees_count
  2026_03_06_100002_add_inpi_columns_to_companies      7d84cf6 2026-03-06  (16) forme_juridique_inpi, nb_etablissements, nb_representants, inpi_has_bilans_pdf, inpi_raw, inpi_enriched_at
  2026_03_06_000002_drop_employees_count               cf52bc7 2026-03-06  (17)
  2026_03_06_100003_add_performance_indexes            9c099d2 2026-03-06  (17)
  2026_03_10_130821_add_source_to_companies_table      c54ca29 2026-03-10  (18) source ENUM('bodacc','manual')
  2026_03_16_000000_add_missing_indexes                a61da44 2026-03-16  (19) (created_at, is_target)
  2026_03_16_000001_add_soft_deletes_to_companies      a61da44 2026-03-16  (19) deleted_at
  2026_03_16_162747_add_geocoding_to_companies_table   6c2dcc7 2026-03-16  (19) latitude, longitude
  2026_04_20_193834_fix_nb_etablissements_column_type  e52e3c0 2026-04-20  (24) tinyint → smallint unsigned
  2026_05_24_000002_add_listing_columns_to_companies   11de4dd 2026-05-24  (26) cinq listing_*
  2026_08_17_000001_canonicalize_naf_code_format       0c48bcd 2026-08-17, dbc56ed 2026-08-18 (30)
  2026_08_20_000001_widen_companies_source_enum        0ee6067 2026-08-20, 5d996dc 2026-09-22 (32)
  database/migrations/2026_03_06_100001_add_inpi_columns_to_bodacc_scan.php |  64 +++++++++++++++++++++
  ```
- Deux migrations de données. `canonicalize_naf_code_format` réécrit `naf_code` au format pointé.
  `widen_companies_source_enum` ajoute `bodacc_sync` et `bodacc_sync_cession` en fin d'ENUM, puis
  réécrit en `bodacc_sync` les lignes rangées `''` par l'`INSERT IGNORE` de `bodacc:sync-vendeurs`
  (Q3 W3) ; son commentaire en compte 182267 (base non dite). `5d996dc` ne change qu'un commentaire.
  `grep -n "'companies'" database/migrations/2026_08_17_000001_canonicalize_naf_code_format.php` ;
  `sed -n '7,10p;28p' database/migrations/2026_08_20_000001_widen_companies_source_enum.php`
  ```
  24:        'companies'          => 'naf_code',
   * `companies.source` n'acceptait que 'bodacc' et 'manual', alors que `bodacc:sync-vendeurs` y écrit
   * 'bodacc_sync' et 'bodacc_sync_cession'. Via `INSERT IGNORE`, MySQL range la VALEUR D'ERREUR `''`, …
   * 182 267 lignes que `source='bodacc_sync_cession'`.
  DB::statement("UPDATE `companies` SET `source` = 'bodacc_sync' WHERE `source` = ''");
  ```

## Q2 — Modèle

- `app/Models/Company.php` : pas de `$table` ; `SoftDeletes` ; `$fillable` de 28 colonnes, sans
  les cinq `listing_*` (écrites par `DB::table`, Q3 W12) ; `$casts` : `creation_date`,
  `procedure_date` en date, `is_target`, `inpi_has_bilans_pdf` en booléen, `last_synced_at`,
  `inpi_enriched_at` en datetime, `latitude`, `longitude` en float, `inpi_raw` en tableau. Aucun
  scope, aucun `$hidden`, `$visible` ni `$appends` : la sérialisation du modèle envoie toutes les
  colonnes, `inpi_raw` compris (Q4, Q9). Écart A/B tranché : 28 colonnes dans `$fillable` (B), pas
  27 (A).
  `sed -n '/protected \$fillable/,/\];/p' app/Models/Company.php | grep -c "^\s*'"` ;
  `grep -c -E 'hidden|appends|visible|scope[A-Z]' app/Models/Company.php` ;
  `grep -n -E "public function " app/Models/Company.php`
  ```
  28
  0
  84 financialData · 92 officers · 100 difficultyReasons · 108 procedureTimeline · 116 documents · 124 enrichmentLogs
  132 opportunityScore (hasOne) · 137 bodaccAnnouncements · 145 valuation (hasOne) · 153 favorites · 161 publicContracts (hasMany sur siren)
  ```
- `booted()` : la suppression douce retire aussi raisons et chronologie, la suppression définitive
  les efface, la restauration les rend. Dirigeants, comptes et annonces ne suivent pas la
  suppression douce (« garder pour audit ») ; les clés étrangères les effacent à la suppression
  définitive (Q1).
  `sed -n '16,33p' app/Models/Company.php`
  ```
  // Ne pas cascader : financialData, officers, bodaccAnnouncements (garder pour audit)
  if ($company->isForceDeleting()) { $company->difficultyReasons()->withTrashed()->forceDelete(); … procedureTimeline()…
  } else { $company->difficultyReasons()->delete(); $company->procedureTimeline()->delete(); }
  static::restoring(function (Company $company) { … ->withTrashed()->restore(); …
  ```
- Valeurs d'ENUM écrites par le code d'aujourd'hui, toutes dans l'ENUM : `health_status` `unknown`,
  `healthy` et les trois états de procédure (qualification, W2), `in_difficulty` (Pappers, W7),
  `healthy` ou `unknown` (W3), `unknown` (ajout manuel, W4) ; `source` `manual` (W4), `bodacc`
  (défaut, et retrait du suivi W5), `bodacc_sync`, `bodacc_sync_cession` (W3). Avant le
  2026-08-20, `bodacc_sync` était hors ENUM et rangé `''` (Q1).
  `git grep -n -E "health_status'? *(=>|=) *'|->health_status *= *'|'source' *=> *'" -- app/Services/Company/CompanyQualifier.php app/Services/PappersService.php app/Console/Commands/SyncVendeursToCompaniesCommand.php app/Http/Controllers/Company/CompanyLookupController.php app/Http/Controllers/MesDonneesController.php`
  ```
  CompanyQualifier.php:44: 'health_status' => 'unknown',   (51 : 'healthy' ; 88 : $detected)
  PappersService.php:199: $company->health_status = 'in_difficulty';
  SyncVendeursToCompaniesCommand.php:44: 'modification'  => ['health_status' => 'healthy', 'source' => 'bodacc_sync', …
  SyncVendeursToCompaniesCommand.php:45: 'cession_fonds' => ['health_status' => 'unknown', 'source' => 'bodacc_sync_cession', …
  CompanyLookupController.php:96: $existing->update(['source' => 'manual']);   109: 'source' => 'manual',   110: 'health_status' => 'unknown',
  MesDonneesController.php:199: $company->update(['source' => 'bodacc']);
  ```
- Correspondance INSEE (W1, `InseeDto::fromApi()`) : `activity` reçoit le nom de la nomenclature,
  `status` le statut de diffusion, `effectifs` le code de tranche converti en entier ; `siren` vaut
  `''` et `name` `'N/A'` si la réponse n'a pas d'unité légale. Adresse, code postal, ville et
  libellé APE sont lus sous des clés que la réponse `GET /siren/{siren}` ne porte pas : sur les
  20000 dernières réponses de la même requête gardées en dev (`bodacc_scan.sirene_raw`), aucune
  n'a l'adresse ni le libellé APE (dev, 2026-10-22 17:42 UTC).
  `sed -n '25,29p;44,55p' app/DTO/Insee/InseeDto.php` ; `grep -n "GetInseeSirene(" app/Services/BodaccScanService.php` ;
  `echo "SELECT COUNT(*), SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '\$.uniteLegale.siren')), SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '\$.uniteLegale.periodesUniteLegale[0].adresseEtablissement')), SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '\$.uniteLegale.periodesUniteLegale[0].labelActivitePrincipaleUniteLegale')), SUM(JSON_CONTAINS_PATH(sirene_raw, 'one', '\$.uniteLegale.trancheEffectifsUniteLegale')), SUM(JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '\$.uniteLegale.periodesUniteLegale[0].nomenclatureActivitePrincipaleUniteLegale')) = 'NAFRev2'), SUM(JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '\$.uniteLegale.statutDiffusionUniteLegale')) IN ('O', 'P')) FROM (SELECT sirene_raw FROM bodacc_scan WHERE sirene_raw IS NOT NULL AND JSON_VALID(sirene_raw) ORDER BY id DESC LIMIT 20000) t;" | $DB`
  ```
  27 $addressData = $periode['adresseEtablissement'] ?? [];   28 $status = $u['statutDiffusionUniteLegale'] ?? null;
  29 $apeLabel = $periode['labelActivitePrincipaleUniteLegale'] ?? null;
  44 siren: $u['siren'] ?? '',   45 name: … ?? 'N/A',   46 activity: $periode['nomenclatureActivitePrincipaleUniteLegale'] ?? null,
  47 effectifs: isset($u['trancheEffectifsUniteLegale']) ? (int) $u['trancheEffectifsUniteLegale'] : null,
  433:            $rawResponse = $this->inseeConnector->send(new GetInseeSirene($siren));
  réponses 20000 · unité légale 19959 · adresse 0 · libellé APE 0 · tranche 19959 · NAFRev2 19649 · statut O ou P 19959
  ```
- Colonnes à plusieurs sens selon l'écrivain (dev, 2026-10-22 15:54 UTC). `status` : `active` ou
  `closed` (Annuaire, Pappers), `O` ou `P` (statut de diffusion INSEE, W1). `activity` : nom de
  nomenclature (W1) ou code NAF (ancien Annuaire, Q6). `legal_form` : code INSEE (Annuaire, W3,
  INPI) ou libellé (Pappers). `ape_label` : 383 lignes, toutes de Pappers (W1 ne le reçoit
  jamais). Écart A/B tranché : le « nom de nomenclature » vaut 45609 en comptant `NAFRev2` seul
  (A), 45674 avec les quatre noms présents (B) ; les deux sont justes.
  `echo "SELECT status, COUNT(*) FROM companies WHERE deleted_at IS NULL GROUP BY status; SELECT activity, COUNT(*) FROM companies WHERE activity IN ('NAFRev1','NAF1993','NAFRev2','NAP','NAF2025') GROUP BY activity; SELECT CASE WHEN activity IS NULL THEN 'null' WHEN activity REGEXP '^[0-9]{2}[.]?[0-9]{2}[A-Z]\$' THEN 'code_naf' ELSE 'autre' END a, COUNT(*) FROM companies WHERE deleted_at IS NULL GROUP BY a; SELECT CASE WHEN legal_form REGEXP '^[0-9]{4}\$' THEN 'code_4_chiffres' WHEN legal_form IS NULL OR legal_form = '' THEN 'vide' ELSE 'libelle' END v, COUNT(*) FROM companies WHERE deleted_at IS NULL GROUP BY v; SELECT SUM(ape_label IS NOT NULL AND ape_label <> '') FROM companies WHERE deleted_at IS NULL;" | $DB`
  ```
  active 186194 · closed 53058 · O 851 · P 19 · NULL 14
  NAFRev2 45609 · NAFRev1 36 · NAF1993 15 · NAP 14
  code_naf 12507 · null 181938 · autre (nomenclatures comprises) 45691
  code_4_chiffres 239724 · libelle 383 · vide 29
  383
  ```
  Les 383 libellés APE viennent de Pappers : toutes ces lignes ont un succès Pappers au journal, et
  l'Annuaire n'a jamais écrit `ape_label` (dev, 17:44 UTC).
  `echo "SELECT COUNT(*), SUM(EXISTS (SELECT 1 FROM enrichment_logs l WHERE l.company_id = c.id AND l.source_type = 'pappers' AND l.status = 'success')) FROM companies c WHERE c.deleted_at IS NULL AND c.ape_label IS NOT NULL AND c.ape_label <> '';" | $DB` ;
  `git log --oneline -S'ape_label' -- app/Services/AnnuaireEntreprisesService.php` (vide)
  ```
  383	383
  ```

## Q3 — Écrivains

Recherche : `git grep -n -E "Company::(create|updateOrCreate|firstOrCreate|firstOrNew|upsert|insert|insertOrIgnore)|Company::withTrashed\(\)->(updateOrCreate|firstOrCreate|create)" -- app routes bootstrap database ':!database/audit'` ;
`git grep -n -i -E "(INSERT( IGNORE)? INTO|UPDATE|DELETE FROM|REPLACE INTO|TRUNCATE( TABLE)?|ALTER TABLE) +\`?companies\`?( |$)" -- app routes bootstrap database ':!database/audit'` ;
`git grep -n -E "DB::table\(['\"]companies['\"]\)" -- app routes bootstrap database ':!database/audit'`, puis pour chaque fichier qui nomme `Company`,
`grep -n -E '\$(company|existing)->(save|update|delete|forceDelete|restore|increment|decrement|touch)\('`. Écritures trouvées (les autres résultats sont des lectures, Q4) :
```
app/Http/Controllers/Company/CompanyLookupController.php:106: $company = Company::create([
app/Repository/CompanyRepository.php:602: $company = Company::withTrashed()->updateOrCreate(
app/Console/Commands/SyncVendeursToCompaniesCommand.php:147: INSERT IGNORE INTO companies
app/Console/Commands/BackfillEffectifsFromBodaccCommand.php:91: UPDATE companies c
app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php:279: DB::table('companies')
app/Console/Commands/ImportInpiFormalitesCommand.php:655: DB::table('companies')->where('id', $companyId)->update($update);
app/Repository/ListingRepository.php:163: DB::table('companies')
database/migrations/2026_08_20_000001_widen_companies_source_enum.php:18, 28, 47 (ALTER, UPDATE, down)
app/Console/Commands/PurgeDeletedCompaniesCommand.php:42: $company->forceDelete();
app/Http/Controllers/Company/CompanyLookupController.php:96: $existing->update(['source' => 'manual']);
app/Http/Controllers/MesDonneesController.php:199: $company->update(['source' => 'bodacc']);   201: $company->delete();
app/Repository/CompanyRepository.php:621: $company->restore();
app/Services/AnnuaireEntreprisesService.php:218 · BanGeocoderService.php:66 · InpiEnrichmentService.php:367, 399 · PappersService.php:213 : $company->save();
app/Services/Company/CompanyQualifier.php:197: $company->update([
```

- **W1 — Synchronisation INSEE puis BODACC** (`CompanySynchronizer::sync()` →
  `CompanyAggregator::fetch()` → `CompanyRepository::upsertFromDto()`). Par
  `withTrashed()->updateOrCreate` sur `siren`, écrit `name`, `activity`, `category`, `effectifs`,
  `creation_date`, `address`, `status`, `ape_label`, `postal_code`, `city`, `naf_code`, même nuls :
  `address`, `postal_code`, `city` et `ape_label` valent donc `NULL` à chaque passage (Q2), et ce
  que l'Annuaire y avait mis est effacé (Q8 (4)). Restaure une ligne retirée. Range ensuite les
  annonces de procédure, puis la qualification (W2) écrit `health_status`, `procedure_date`,
  `procedure_type`, `is_target` et `last_synced_at`. `effectifs` reçoit le code de tranche en
  entier, et 0 pour `NN`, `00` ou une tranche absente.
  `sed -n '17,23p' app/Services/Company/CompanyAggregator.php` ; `sed -n '602,622p' app/Repository/CompanyRepository.php` ;
  `sed -n '35p' app/DTO/Company/CompanyDto.php` ; `sed -n '197,203p' app/Services/Company/CompanyQualifier.php`
  ```
  19 $inseeDto = $this->insee->fetch($siren);   20 $bodaccDto = $this->bodacc->fetch($siren);
  602 $company = Company::withTrashed()->updateOrCreate( ['siren' => $dto->siren], [ 'name' => $dto->name, 'activity' => $dto->activity,
      'category' => $dto->category, 'effectifs' => $dto->effectifs, 'creation_date' => $dto->creationDate, 'address' => $dto->address,
      'status' => $dto->status, 'ape_label' => $dto->apeLabel, 'postal_code' => $dto->postalCode, 'city' => $dto->city, 'naf_code' => $dto->nafCode, ] );
  620 if ($company->trashed()) {   621 $company->restore();
  35 effectifs: $insee->effectifs ?? 0,
  197 $company->update([ 'health_status' => …, 'procedure_date' => …, 'procedure_type' => …, 'is_target' => …, 'last_synced_at' => now(), ]);
  ```
- W1 ne teste pas la réponse de l'INSEE. Saloon ne lève rien sur un 4xx ou un 5xx, et l'INSEE
  répond en JSON sans unité légale : `InseeDto` rend alors `siren ''` et `name 'N/A'`, et
  l'`updateOrCreate` réécrit l'entreprise au SIREN vide (id 7), qui reçoit les annonces du SIREN
  demandé (R1). Les réponses d'erreur gardées en dev pour la même requête sont des 429 (refus de
  débit), des 404 et des 403, toutes en JSON. Le test `IdentiteInseeTest` fige ce comportement
  sur un 404 (lu, non lancé à cette étape).
  `sed -n '16,24p' app/Services/Insee/InseeService.php` ;
  `git grep -n -E "AlwaysThrowOnErrors|->throw\(\)" -- app/Http/Integrations app/Services/Insee` (vide) ;
  `grep -n "HTTP_ERRORS" vendor/saloonphp/saloon/src/Http/Senders/GuzzleSender.php` (Guzzle lève, puis `send()` rattrape `RequestException` et rend la réponse, lignes 109 à 119) ;
  `echo "SELECT JSON_KEYS(sirene_raw), JSON_EXTRACT(sirene_raw, '\$.header.statut'), JSON_EXTRACT(sirene_raw, '\$.http_status_code'), COUNT(*) FROM bodacc_scan WHERE JSON_VALID(sirene_raw) AND JSON_EXTRACT(sirene_raw, '\$.uniteLegale') IS NULL GROUP BY 1, 2, 3;" | $DB` (dev, 17:39 UTC) ;
  `sed -n '76,84p' tests/Feature/IdentiteInseeTest.php`
  ```
  20 $response = $this->connector->send($request);   22 $data = $response->json();   24 return InseeDto::fromApi($data);
  84:            RequestOptions::HTTP_ERRORS => true,
  ["message", "http_status_code"]  NULL  429  406291
  ["header"]                       404   NULL  717
  ["header"]                       403   NULL  65
  78 $this->simulerApis(MockResponse::make(['message' => 'Not Found'], 404));   82 // Défaut corrigé par D5 (#192).
  83 $this->assertDatabaseHas('companies', ['siren' => '']);
  ```
- Le test du cas nominal simule une réponse INSEE qui porte `adresseEtablissement`, clé absente
  des 20000 réponses réelles (Q2) : il ne voit pas l'effacement de l'adresse.
  `sed -n '32p;43p' tests/Feature/IdentiteInseeTest.php` ; `sed -n '70,72p' tests/Feature/IdentiteInseeTest.php`
  ```
  /** Réponse `GET /siren/{siren}` de l'API SIRENE, réduite à une partie des clés que lit `InseeDto::fromApi()`. */
  'adresseEtablissement' => [
  $this->assertSame('12 RUE DES QUAIS, 13002, MARSEILLE', $company->address);
  ```
- Déclencheurs de W1 :
  - `bodacc:scan`, chaque jour à 11:00 Paris, pour les SIREN des annonces de procédure des 7
    derniers jours, un SIREN toutes les 500 ms ; `bootstrap/app.php` cite une limite INSEE de 30
    requêtes par minute (voir `bodacc_announcements.md`, Q8, pour le 429 comme cause probable).
    `sed -n '219,221p;152p;270p' bootstrap/app.php` ; `sed -n '114p;127p' app/Console/Commands/ScanBodaccCommand.php`
    ```
    219 $schedule->command('bodacc:scan')   220 ->dailyAt('11:00')   221 ->timezone('Europe/Paris')
    152 // delay 4500ms = 2 appels INSEE/SIREN sous la limite 30 req/min. ~3,75h.
    270 //      delay=500  → 300 SIREN : 239 rejets 429, 92 succès (1 926/h, 69 % de gaspillage)
    114 $company = $synchronizer->sync($siren);   127 usleep(500000); // 500ms — rate limit SIRENE
    ```
  - `GET /entreprise/{siren}` d'un SIREN absent (format de 9 chiffres vérifié) et
    `POST /companies/search` (format vérifié) ; les boutons Annuaire et Infogreffe de la fiche
    vendeur d'un SIREN absent ; `SyncCompanyJob`, lancé par `POST /api/lookup/add` (format vérifié,
    `throttle:60,1` et 10 ajouts par minute) et par `POST /companies/{siren}/sync`.
    `sed -n '74p;89p;146p;153p;131,135p' app/Http/Controllers/Company/CompanyController.php` ;
    `sed -n '86p;121p' app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ;
    `sed -n '74p;82p;115p' app/Http/Controllers/Company/CompanyLookupController.php`
    ```
    74 if (! preg_match('/^\d{9}$/', $siren)) {   89 $company = app(CompanySynchronizer::class)->sync($siren);
    146 if (!preg_match('/^\d{9}$/', $siren)) {   153 $company = $synchronizer->sync($siren);
    131 public function sync(string $siren)   133 dispatch(new SyncCompanyJob($siren));   134 return $this->apiSuccess([], 'Synchronisation lancée');
    86 / 121 $company = $sync->sync($siren);
    74 'siren' => ['required', 'string', 'regex:/^\d{9}$/'],   82 if (RateLimiter::tooManyAttempts($key, 10)) {   115 SyncCompanyJob::dispatch($siren);
    ```
  - `POST /companies/{siren}/sync` : aucune validation, aucune limite de débit, aucun appelant
    dans le front ; middlewares `web` (jeton CSRF vérifié, aucune exception déclarée) et `auth`
    (inscription désactivée : comptes créés à la main). Chaque appel met un job en file. La valeur
    part telle quelle dans le chemin de l'appel INSEE (`/siren/<valeur>`, hôte fixé par le
    connecteur) et dans la recherche BODACC `q=registre:<valeur>` (50 annonces au plus). Déjà
    décrit par #202, sans son effet : sur une réponse INSEE d'erreur, les annonces de procédure que
    rend la recherche vont à l'entreprise au SIREN vide. Supposé, non rejoué (il faudrait écrire
    et appeler les API) : l'INSEE répond en erreur à une valeur mal formée, et la syntaxe de
    recherche du BODACC laisse une valeur élargir la recherche.
    `docker compose exec -T app php artisan route:list --path=companies -v | grep -A3 'sync'` ;
    `sed -n '9p;12p;18p' routes/company.php` ; `sed -n '14p;68p' routes/web.php` ;
    `grep -n -A8 "'web' => array_values" vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php | grep Csrf` ;
    `grep -c -i csrf bootstrap/app.php` ; `grep -n -A2 "'features' =>" config/fortify.php` ;
    `git grep -n -E "/sync['\`\"]|companies/search" -- resources/js` (vide) ;
    `sed -n '17,20p' app/Http/Integrations/Insee/GetInseeSirene.php` ; `sed -n '19p' app/Services/Bodacc/BodaccService.php` ; `sed -n '29,30p' app/Http/Integrations/Bodacc/GetBodaccAnnouncements.php` ;
    `gh issue view 202 --json body --jq .body | grep -n 'sync'`
    ```
    POST companies/{siren}/sync … Company\CompanyController@sync   ⇂ web   ⇂ auth
    9 Route::post('/companies/{siren}/sync', [CompanyController::class, 'sync']);   12 Route::middleware('throttle:60,1')->group(function () {
    18 Route::post('/api/lookup/add', …   14 Route::middleware('auth')->group(function () {   68 require __DIR__.'/company.php';
    490-  \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
    0
    147 // Inscription désactivée — comptes créés manuellement via artisan   148 // Features::registration(),
    GetInseeSirene.php 19 return '/siren/' . $this->siren;   BodaccService.php 19 $search = "registre:{$siren}";
    GetBodaccAnnouncements.php 29 'q' => $this->search,   30 'rows' => $this->rows,
    12:- `POST /companies/{siren}/sync` et `GET /api/companies/{siren}` ne valident pas le SIREN ; `sync` n'a ni throttle ni écran qui l'appelle — …
    ```
- **W2 — Qualification** (`CompanyQualifier::qualifyFromBodacc()`, appelée par W1) : sans annonce,
  `healthy` et non cible ; sinon les annonces sont triées de la plus récente à la plus ancienne et
  la première dont le texte complet (type, famille, contenu JSON) contient en sous-chaîne
  `liquidation`, puis `redressement` ou `continuation`, puis `sauvegarde`, donne l'état et
  `is_target = true`, quelle que soit sa famille BODACC ; aucune correspondance : `unknown`, non
  cible. Règle en place depuis le 2026-04-08 (Q6).
  `sed -n '14,29p;50,53p;57,58p;74,92p' app/Services/Company/CompanyQualifier.php`
  ```
  14 LIQUIDATION_KEYWORDS = [ 'liquidation judiciaire', 'liquidation', 'clôture pour insuffisance d\'actif', ]
  20 JUDICIAL_RECOVERY_KEYWORDS = [ 'redressement judiciaire', 'redressement', 'continuation', ]   26 SAFEGUARD_KEYWORDS = [ 'sauvegarde', …
  50 if (empty($bodaccDto->announcements)) {   51 $qualification['health_status'] = 'healthy';
  57 $announcements = collect($bodaccDto->announcements) ->sortByDesc(function ($a) {
  74 $fullText = implode(' ', [$type, $typeLib, $famille, $familleLib, $content]);   77 if ($this->containsKeywords($fullText, self::LIQUIDATION_KEYWORDS)) {
  91 $qualification['is_target'] = true;   92 break;
  ```
- **W3 — `bodacc:sync-vendeurs`** (manuel, aucun cron) : `INSERT IGNORE … SELECT` depuis
  `bodacc_scan` des SIREN absents de `companies` : `siren`, `name` = `MAX(raison_sociale)`,
  `naf_code`, `legal_form` (code), `creation_date`, `address`, `postal_code`, `capital`,
  `health_status` (`healthy` ou `unknown`), `is_target = 0`, `source`, `last_synced_at = NOW()`.
  N'écrit ni `city`, ni `effectifs` (reste 0), ni `activity`, ni `category`. Dev : 182267 lignes
  créées le 2026-05-26 entre 13:35:11 et 13:35:49 UTC. Un `MAX(raison_sociale)` nul devient `''`
  sous `INSERT IGNORE` : en dev, 2 des 3 noms vides ont une raison sociale toujours nulle dans
  `bodacc_scan`, la troisième vaut `''`. Écart A/B tranché : `last_synced_at` est écrit (B ;
  absent du relevé A). (Corrigé par la prod : la passe des cessions a aussi tourné en prod, et
  pas en dev : 165646 lignes `bodacc_sync_cession` le 2026-10-24, dont 1926 au nom vide, à côté
  des mêmes 182267 lignes `bodacc_sync` ; EN2 et CO1 de la dernière section.)
  `sed -n '147,167p' app/Console/Commands/SyncVendeursToCompaniesCommand.php` ; `grep -n 'sync-vendeurs' bootstrap/app.php` (vide) ;
  `echo "SELECT source, MIN(created_at), MAX(created_at), COUNT(*) FROM companies WHERE source = 'bodacc_sync'; SELECT c.id, SUM(b.raison_sociale IS NULL), SUM(b.raison_sociale = ''), SUM(b.raison_sociale <> '') FROM companies c JOIN bodacc_scan b ON b.siren = c.siren WHERE c.name = '' GROUP BY c.id;" | $DB` (dev, 17:39 et 17:42 UTC)
  ```
  INSERT IGNORE INTO companies (siren, name, naf_code, legal_form, creation_date, address, postal_code,
       capital, health_status, is_target, source, last_synced_at, created_at, updated_at)
  SELECT b.siren, MAX(b.raison_sociale) AS name, … NOW() AS last_synced_at, NOW() AS created_at, NOW() AS updated_at
  bodacc_sync	2026-05-26 13:35:11	2026-05-26 13:35:49	182267
  91233  0 1 0 · 132245  2 NULL NULL · 303776  1 NULL NULL
  ```
- **W4 — Ajout manuel** (`CompanyLookupController::add`, `POST /api/lookup/add`, widget du tableau
  de bord) : SIREN présent hors lignes retirées → `source = 'manual'` ; sinon `Company::create`
  d'une ligne provisoire « SIREN … (synchronisation en cours…) », `manual`, `unknown`, non cible,
  puis W1 en file. Ré-ajouter un SIREN retiré heurte l'index unique : erreur 500, figée par un test
  (lu, non lancé). Dev : aucune ligne `manual`.
  `sed -n '91,112p' app/Http/Controllers/Company/CompanyLookupController.php` ; `sed -n '87,99p' tests/Feature/IdentiteInseeTest.php`
  ```
  92 $existing = Company::where('siren', $siren)->first();   96 $existing->update(['source' => 'manual']);
  106 $company = Company::create([ 'siren' => $siren, 'name' => 'SIREN ' . $siren . ' (synchronisation en cours…)', 'source' => 'manual', …
  96 $response->assertStatus(500);   97 $this->assertInstanceOf(UniqueConstraintViolationException::class, $response->exception);
  ```
- **W5 — Retrait du suivi** (`MesDonneesController::untrack`, `DELETE /api/companies/{siren}/untrack`,
  lignes `manual` seulement) : une cible repasse `source = 'bodacc'` (la source d'origine est
  perdue), sinon suppression douce. Seul chemin de retrait du code.
  `sed -n '194,202p' app/Http/Controllers/MesDonneesController.php`
  ```
  194 $company = Company::where('siren', $siren)->where('source', 'manual')->firstOrFail();
  197 if ($company->is_target) {   199 $company->update(['source' => 'bodacc']);   201 $company->delete();
  ```
- **W6 — Annuaire des entreprises** (`AnnuaireEntreprisesService::updateCompanyData`) : écrit si la
  clé est présente `address`, `postal_code`, `city`, `naf_code`, `name`, `creation_date`,
  `legal_form` (code `nature_juridique`), `status` (`active` ou `closed`), `effectifs` (valeur
  approchée de la tranche, 0 pour un non-employeur ou une tranche inconnue), `nb_etablissements`
  plafonné à 255 ; le commentaire dit la colonne `tinyint`, elle est `smallint` depuis le
  2026-04-20 (Q1). Cron `enrich:annuaire` chaque jour à 12:00 Paris, sur les entreprises sans
  aucun succès Annuaire ; `enrich:annuaire --missing-address --targets-only` le dimanche à 23:00
  Paris, sur les cibles sans adresse ; les deux si `SCHEDULE_ENABLE_ANNUAIRE_TASKS` (vrai par
  défaut en prod) ; boutons de la fiche et du module Vendeur. Écart A/B tranché : le plafond
  255 (B, absent de A) est dans le code.
  `sed -n '149,150p;192,193p;198,199p;211,213p' app/Services/AnnuaireEntreprisesService.php` ;
  `sed -n '59,62p;69,71p;81,82p' app/Console/Commands/EnrichFromAnnuaireCommand.php` ; `sed -n '377,379p;391,393p' bootstrap/app.php` ;
  `grep -n SCHEDULE_ENABLE_ANNUAIRE_TASKS docker-compose.prod.yml`
  ```
  149 if (isset($data['siege']['adresse'])) {   150 $company->address = $data['siege']['adresse'];
  192 if (isset($data['etat_administratif'])) {   193 $company->status = $data['etat_administratif'] === 'A' ? 'active' : 'closed';
  198 if (isset($data['tranche_effectif_salarie'])) {   199 $company->effectifs = $this->mapEffectifTranche($data['tranche_effectif_salarie']);
  211 // Nombre d'établissements ouverts (colonne unsignedTinyInteger, max 255)   213 $company->nb_etablissements = min(255, (int) $data['nombre_etablissements_ouverts']);
  59 } elseif ($this->option('missing-address')) {   62 $q->whereNull('address')->orWhere('address', '');
  69 $query->whereDoesntHave('enrichmentLogs', function ($q) {   70 $q->where('source_type', 'annuaire')   71 ->where('status', 'success');
  81 if ($this->option('targets-only')) {   82 $query->where('is_target', true);
  377 $schedule->command('enrich:annuaire') ->dailyAt('12:00') ->timezone('Europe/Paris')
  391 $schedule->command('enrich:annuaire --missing-address --targets-only') ->weeklyOn(0, '23:00') ->timezone('Europe/Paris')
  42:      SCHEDULE_ENABLE_ANNUAIRE_TASKS: ${SCHEDULE_ENABLE_ANNUAIRE_TASKS:-true}   (et 84)
  ```
- **W7 — Pappers** (`PappersService::updateCompanyData`) : `name`, `address`, `postal_code`, `city`,
  `naf_code`, `ape_label` (libellé), `legal_form` (libellé), `capital`, `creation_date`, `status`,
  `effectifs` (milieu de la fourchette, entier libre), et `health_status = 'in_difficulty'` avec
  date et type de procédure. Déclencheurs : `opportunities:enrich` (manuel) et
  `POST /api/companies/{siren}/enrich/pappers`.
  `sed -n '166p;171p;186p;191p;199p' app/Services/PappersService.php` ; `grep -n "opportunities:enrich" bootstrap/app.php` (vide) ; `sed -n 51p routes/web.php`
  ```
  166 $company->ape_label = $data['libelle_code_naf'];   171 $company->legal_form = $data['forme_juridique'];
  186 $company->status = strtolower($data['statut_rcs']) === 'inscrit' ? 'active' : 'closed';
  191 $company->effectifs = (int) round(($data['effectif_min'] + $data['effectif_max']) / 2);   199 $company->health_status = 'in_difficulty';
  51 Route::post('/api/companies/{siren}/enrich/pappers', …
  ```
- **W8 — INPI**. `InpiEnrichmentService::enrichCompany()` : `capital` si vide,
  `forme_juridique_inpi`, `legal_form` si vide, `nb_etablissements` (sans plafond),
  `nb_representants`, `inpi_has_bilans_pdf`, `inpi_raw` (contenu de la formalité), `inpi_enriched_at`
  (seul, si l'INPI ne trouve rien). Cron `companies:enrich-inpi` commenté ; boutons de la fiche et
  du module Vendeur. `inpi:import-formalites` (manuel) : `capital`, `forme_juridique_inpi`,
  `nb_etablissements` et `nb_representants` plafonnés à 255, seulement là où la colonne est nulle
  (sauf `--force`).
  `sed -n '364,367p;384,399p' app/Services/InpiEnrichmentService.php` ; `sed -n '190,191p' bootstrap/app.php` ;
  `sed -n '486,487p;649,650p' app/Console/Commands/ImportInpiFormalitesCommand.php`
  ```
  366 $company->inpi_enriched_at = now();   367 $company->save();
  384 if ($parsed['capital_social'] !== null && empty($company->capital)) {   394 $company->nb_etablissements = $parsed['nb_etablissements'];
  397 $company->inpi_raw = $this->extractContent($raw);   399 $company->save();
  190 // $schedule->command('companies:enrich-inpi --limit=5000')   191 //     ->dailyAt('05:00')
  486 'nb_etablissements' => $nbEtablissements !== null ? min(255, $nbEtablissements) : null,   487 'nb_representants' => … min(255, …
  649 if (! isset($row->$col) || $row->$col === null || $force) {   650 $update[$col] = $val;
  ```
- **W9 — `datainfogreffe:import-chiffres-cles --update-companies`** (manuel) : `naf_code` et
  `effectifs` = champ libre « Effectif 1 », écarté au-dessus de 10000 depuis `48687b8`
  (2026-08-19) ; par `DB::table`, sans `updated_at` ni `status`.
  `sed -n '210,226p;279,283p' app/Console/Commands/ImportDatainfogreffeChiffresClesCommand.php`
  ```
  213 // ⚠️ `Effectif 1` est un champ libre du CSV, pas une tranche INSEE : il a déjà écrit 250 001 salariés sur 24 sociétés, …
  216 $effectifs = $this->parseAmount($data['Effectif 1'] ?? '');   217 if ($effectifs !== null && $effectifs > TrancheEffectif::maxPlausible()) {
  224 'effectifs' => $effectifs,   279 DB::table('companies') ->where('id', $companyId) ->whereNull('deleted_at') ->update($fields);
  ```
- **W10 — `companies:backfill-effectifs`** (manuel) : `effectifs` = valeur approchée de la tranche
  de `bodacc_scan`, seulement là où `effectifs` vaut 0 ou `NULL`.
  `sed -n '90,96p' app/Console/Commands/BackfillEffectifsFromBodaccCommand.php`
  ```
  UPDATE companies c JOIN ({$subQuery}) src ON src.siren = c.siren SET c.effectifs = src.eff
  WHERE c.deleted_at IS NULL AND (c.effectifs IS NULL OR c.effectifs = 0)
  ```
- **W11 — Géocodage BAN** (`enrich:geocode --limit=500`, chaque jour à 04:00 Paris) : `latitude`,
  `longitude` des 500 premières entreprises, par `id`, qui ont adresse et code postal et pas de
  latitude. Un échec ne pose rien : l'entreprise reste en tête et repasse le lendemain. Dev : 117
  succès et 383 échecs le 2026-10-20, 121 et 379 le 2026-10-21 ; 385 entreprises en échec sur 30
  jours, dont 379 plusieurs fois, jusqu'à 5 (dev, 2026-10-22 17:42 UTC).
  `sed -n '166,168p' bootstrap/app.php` ; `sed -n '25,33p;53p' app/Console/Commands/EnrichGeocodeCommand.php` ; `sed -n '57,66p' app/Services/BanGeocoderService.php` ;
  `echo "SELECT DATE(created_at), SUM(status = 'success'), SUM(status = 'failed') FROM enrichment_logs WHERE source_type = 'ban' AND created_at >= '2026-10-15' GROUP BY 1; SELECT COUNT(*), SUM(n > 1), MAX(n) FROM (SELECT company_id, COUNT(*) n FROM enrichment_logs WHERE source_type = 'ban' AND status = 'failed' AND created_at >= NOW() - INTERVAL 30 DAY GROUP BY company_id) t;" | $DB`
  ```
  25 $query = Company::query() ->whereNotNull('address') ->where('address', '!=', '') ->whereNotNull('postal_code') …   32 $query->whereNull('latitude');
  53 $query->limit($limit)->chunk(100, function ($companies) use (…) {
  58 if (!$coords || count($coords) < 2) { … 'failed' … return false; }   64 $company->longitude = $coords[0];   65 $company->latitude = $coords[1];
  2026-10-20 117 383 · 2026-10-21 121 379
  385 379 5
  ```
- **W12 — Annonces de cession** (`ListingRepository::updateCompanyListing`, `listings:scrape` à 07:00
  et `listings:resolve-sirens` à 08:00 Paris) : les cinq `listing_*` et `updated_at`, par
  `DB::table`.
  `sed -n '163,172p' app/Repository/ListingRepository.php`
  ```
  DB::table('companies') ->where('siren', $siren) ->whereNull('deleted_at') ->update([ 'listing_source' => $dto->source, 'listing_url' => $dto->url,
      'listing_detected_at' => now(), 'listing_prix_demande' => $dto->prixDemande, 'listing_motif' => $dto->motifCession, 'updated_at' => now(), ]);
  ```
- **W13 — `companies:purge --days=90`**, le 1er du mois à 03:30 Paris : suppression définitive des
  lignes retirées depuis plus de 90 jours, avec la cascade de Q1.
  `sed -n '510,512p' bootstrap/app.php` ; `sed -n '28p;41,42p' app/Console/Commands/PurgeDeletedCompaniesCommand.php`
  ```
  510 $schedule->command('companies:purge --days=90') ->monthlyOn(1, '03:30') ->timezone('Europe/Paris')
  28 $query = Company::onlyTrashed()->where('deleted_at', '<', $threshold);   42 $company->forceDelete();
  ```
- **W14 — Migrations de données** (Q1) ; **W15 — seeders et fabriques** de dev
  (`DevDataSeeder`, `CompanyFactory`) : le déploiement ne lance que les migrations.
  `grep -n -E 'migrate|db:seed' deploy.sh`
  ```
  88:#    migration n'a pas encore créées : ouvrir le site avant `migrate` renvoie des 500 (`Unknown column`)
  132:docker exec laravel-inertia-app-prod php artisan migrate --force
  ```

## Q4 — Lecteurs

Recherche : `git grep -n -E "Company::|DB::table\('companies|(FROM|JOIN|from|join) +.?companies([^_a-z]|$)|join\('companies|->from\('companies|exists:companies" -- app ':!app/Models'`
(91 lignes), plus la liaison de route `Company $company` (`CompanyEnrichmentController.php:25`) ;
fonction englobante et débouché lus dans le code. Lecteurs par module, `fichier:ligne` de la lecture.

- **Reprise : fiche entreprise.**
  - `CompanyController.php:78` (`show`) → page `EntrepriseDetails`, prop `company` = le modèle
    entier, `inpi_raw` compris (`:118-121`) ; `CompanyInfoCard.tsx:41-95` affiche `activity`
    (« Activité »), `category`, `effectifs` (`company.effectifs || 0`), `status` (« Statut »),
    `creation_date`, `address`, `naf_code` et `ape_label`, sans `cleanText()` ;
    `HealthStatusCard.tsx:129-137` affiche `last_synced_at` (« Dernière synchronisation »).
  - `CompanyController.php:153-158` (`search`, `POST /companies/search`, sans appelant dans le
    front) rend aussi le modèle entier en JSON.
  - `CompanyEnrichmentController.php:25` (`GET /api/companies/{company}/enrichment`, liaison par
    `id`), appelée par `EntrepriseDetails.tsx:160` (relations : voir les fiches des tables filles).
  `sed -n '118,121p' app/Http/Controllers/Company/CompanyController.php` ;
  `grep -n -E "company\.(activity|effectifs|status)" resources/js/components/entreprise-details/CompanyInfoCard.tsx` ;
  `grep -c cleanText resources/js/components/entreprise-details/CompanyInfoCard.tsx` ; `git grep -n inpi_raw -- resources/js` (vide)
  ```
  118 return Inertia::render('EntrepriseDetails', [ 'company' => $company, 'isFavorite' => $isFavorite, ]);
  41 {company.activity && (   61 {company.effectifs || 0}   64 {company.status && (
  0
  ```
- **Reprise : listes, opportunités, tableau de bord.**
  - `CompanyRepository.php:162` (`getPaginatedCompanies`) → `GET /api/companies`
    (`CompanyController.php:45-54`, JSON brut des modèles, `inpi_raw` compris, 100 par page au
    plus), mode « Toutes les entreprises » de `/entreprise` (`Entreprises.tsx:96`). Recherche sur
    `name`, `siren`, `activity`, `ape_label`, `address`, `category`. Écart A/B tranché : six
    colonnes (B), pas trois (A). L'export de ce mode vise `/api/companies/export`
    (`Entreprises.tsx:245`), route qui n'existe pas et n'a jamais existé.
    `sed -n '162,173p' app/Repository/CompanyRepository.php` ; `sed -n '96p;245p' resources/js/pages/Entreprises.tsx` ;
    `docker compose exec -T app php artisan route:list --path=api/companies | grep -c export` ; `git log --oneline -S'companies/export' -- routes app` (vide)
    ```
    162 $query = Company::query();   167 $query->where(fn($q) => $q   168 ->where('name', 'LIKE', "%{$search}%") ->orWhere('siren', …) ->orWhere('activity', …) ->orWhere('ape_label', …) ->orWhere('address', …) ->orWhere('category', …)
    96 const endpoint = viewMode === 'all' ? '/api/companies' : '/api/opportunites';   245 return `/api/companies/export?${params}`;
    0
    ```
  - `CompanyRepository.php:247` (`buildOpportunityQuery`, `companies.*`) → `getPaginatedOpportunities`
    (`GET /api/opportunites` par `OpportunitiesController.php:56`, rendue en JSON à la l. 65 : des
    modèles entiers, `inpi_raw` compris, pour le mode « Opportunités » de `/entreprise` et la page
    `/opportunites`, qui listent les cibles ; ajouté après relecture, erreur 1 ; tableau des
    reprises de la carte `CarteController.php:859`, champs choisis), `countOpportunities` (compteur de la carte, `CarteController.php:625`),
    export CSV (`OpportunitiesController.php:136` : « Activité » = `ape_label`, « Effectifs » brut,
    « Données Pappers » = un compte de n'importe quelle source, « Date Création »). La carte masque
    une `legal_form` faite de chiffres (`CarteController.php:897-899`).
    `grep -n -E "'Activité'|'Effectifs'|'Données Pappers'|ape_label|->effectifs,|financial_data_count" app/Http/Controllers/OpportunitiesController.php` ;
    `sed -n '247,249p' app/Repository/CompanyRepository.php` ; `sed -n '897,899p' app/Http/Controllers/CarteController.php` ;
    `sed -n '56p;65p' app/Http/Controllers/OpportunitiesController.php` ; `grep -n -E "select\('companies\.\*'\)" app/Repository/CompanyRepository.php`
    ```
    144 'Activité',   145 'Effectifs',   151 'Données Pappers',   170 (string) ($company->ape_label ?? ''),   171 $company->effectifs,   177 $company->financial_data_count > 0 ? 'Oui' : 'Non',
    247 $query = Company::query() ->with(['opportunityScore', 'valuation']) ->withCount('financialData');
    897 'legal_form' => $c->legal_form !== null && ! ctype_digit(trim((string) $c->legal_form)) ? $c->legal_form : null,
    56 $companies = $this->repository->getPaginatedOpportunities(   65 return response()->json($companies);
    35 · 449 · 454 · 466 ->select('companies.*')   (449, 454, 466 : getPaginatedOpportunities ; les `transform()` rendent le modèle)
    ```
  - `CompanyRepository.php:562,578` (`getOpportunitiesStats`) → cache `opportunities.stats`
    (1800 s, sans réchauffage), props `stats` de `/opportunites` (`OpportunitiesController.php:195`)
    et `/entreprise` (`CompanyController.php:61`) ; « avec données financières » ne compte que les
    comptes `pappers` (`CompanyRepository.php:565`).
  - `CompanyRepository.php:141` (`getDistinctDepartments`, `SUBSTRING(postal_code, 1, 2)`) → props
    `departments` de `/opportunites` (`OpportunitiesController.php:34`) et `/entreprise`
    (`CompanyController.php:60`).
  - `CompanyRepository.php:59,71` (`getDashboardStats`) → `/tableau-de-bord`
    (`DashboardController.php:19`), cache `dashboard.stats` ; « total entreprises » ne compte que
    `source = 'bodacc'` (`:54`). `CompanyRepository.php:29` (`getTopOpportunities`) → caches
    `dashboard.top_opportunities_v2` (`:107`) et `analytics.top_opportunities_v2`
    (`AnalyticsRepository.php:74`), et tableau de fin de `scoring:calculate`
    (`CalculateOpportunityScoresCommand.php:163`).
  - `CompanyLookupController.php:128` (`searchBySiren`), `:160` (`searchByName`) → `GET /api/lookup`
    (widget du tableau de bord) ; `:92` (`add`).
  - `MesDonneesController.php:36` (`index`) → `/mes-donnees`, prop `favoris` (champs choisis par
    `formatCompany`, dont le badge « Annuaire » = ville non vide, `:235`) ; `:79,109,138,171`
    (boutons d'enrichissement) ; `:194` (`untrack`).
  - `OpportunitiesController.php:75,109` : règle `exists:companies,id,deleted_at,NULL` des favoris.
  `sed -n '54p;565p' app/Repository/CompanyRepository.php` ; `sed -n '235p' app/Http/Controllers/MesDonneesController.php`
  ```
  54 SUM(c.deleted_at IS NULL AND c.source = 'bodacc')                AS total_companies,
  565 LEFT JOIN (SELECT DISTINCT company_id FROM financial_data WHERE source = 'pappers') fd ON fd.company_id = c.id
  235 'annuaire'   => (bool) $company->city,
  ```
- **Carte d'accueil `/`.** `AnalyticsRepository.php:231` (`getCarteOpportunites`, cibles à code
  postal non vide, département sur 3 caractères pour 97 et 98) → `CarteController.php:208`, cache
  `carte.opportunites_dept_famille.v4` ; `AnalyticsRepository.php:271` (`getCarteOpportunitesMaxDate`)
  → `CarteController.php:232`, cache `carte.freshness_reprises.v1` ; `CompanyRepository.php:673`
  (`getCoordsBySirens`, `CarteController.php:1390`), `:711` (`getActiveOfficersBySirens`, `:1292`),
  `:743` (`getLatestFinancialsBySirens`, `:1370`) → tableau et `/export.csv` ;
  `AnalyticsRepository.php:357` (`getCompaniesMap`) → `GET /api/analytics/companies-map`
  (`AnalyticsController.php:88,95`, cache 3600 s sans réchauffage, points de la carte d'accueil et
  d'`/analytics`).
  `sed -n '222,224p;232,235p' app/Repository/AnalyticsRepository.php`
  ```
  222 $deptSql = "CASE WHEN SUBSTR(companies.postal_code, 1, 2) IN ('97', '98') THEN SUBSTR(companies.postal_code, 1, 3) ELSE SUBSTR(companies.postal_code, 1, 2) END";
  232 ->whereNull('companies.deleted_at') ->where('companies.is_target', true) ->whereNotNull('companies.postal_code') ->where('companies.postal_code', '!=', '')
  ```
- **Analytics `/analytics`.** `AnalyticsRepository.php:43` (`getAnalyticsIndexData`), `:139`
  (`getTopSectors`), `:158` (`getTopRegions`), `:177` (`getGeographicData`), ces deux dernières
  par `SUBSTRING(postal_code, 1, 2)` → cache `analytics.index` ; `:317` (`getTopNafCodes`) → cache
  `analytics.top_naf_codes.v4` de 3600 s. Écart A/B tranché : 3600 s (B), pas 5400 s (A) ; les
  deux sont réchauffés par `analytics:warm`.
  `sed -n '316p' app/Repository/AnalyticsRepository.php` ; `grep -n "TTL_MEDIUM =" app/Support/CacheKeys.php` ; `sed -n '31p;37p' app/Console/Commands/WarmAnalyticsCommand.php`
  ```
  316 return Cache::remember(CacheKeys::ANALYTICS_TOP_NAF_CODES, CacheKeys::TTL_MEDIUM, function () use ($limit) {
  247:    const TTL_MEDIUM = 3600;       // 1h
  31 Cache::forget(CacheKeys::ANALYTICS_TOP_NAF_CODES); // cache interne de getTopNafCodes   37 $repository->getAnalyticsIndexData(); // repeuple analytics.index (+ top_naf_codes)
  ```
- **Module Cessions.** `CessionsRepository.php:181` (`getSecteurs`, analyse sectorielle) ;
  `:835,843,859,877,916` (`getSyntheseStats`, cache `CessionsRepository.php:808`) → Synthèse
  (`SyntheseController.php:51`) et tableau de bord du module (`StatsController.php:144`) ;
  `:1609` (`attachOpportunityData`), `:1652` (`attachFinancialData`) → fiche cession
  (`CessionsDetailController.php:53`), liste et export Entreprises (`EntreprisesController.php:119-120,162-163`) ;
  `StatsController.php:176,238` (`buildVueEnsembleData`, cache 600 s, `:165`) ;
  `EntreprisesController.php:65,155` (filtre « Avec opportunité M&A »). Trois de ces lectures n'ont
  pas `companies.deleted_at IS NULL` : `CessionsRepository.php:916` (déjà relevé dans
  `bodacc_scan.md`) et `EntreprisesController.php:65,155`. `CessionsRepository.php:583`
  (`getSignaux`) et `:681` (`getAcquereurs`) n'ont aucun appelant. Écart A/B tranché : B les
  range en lecteurs ; aucun appel (A).
  `sed -n '916,922p' app/Repository/CessionsRepository.php | grep -c deleted_at` ; `sed -n '64,67p;154,157p' app/Http/Controllers/ModuleCessions/EntreprisesController.php` ;
  `git grep -n -E "getSignaux\b|getAcquereurs\b" -- app routes resources tests`
  ```
  0
  64 $oppSub = fn ($sub) => $sub->select('companies.siren')   65 ->from('companies')   66 ->join('opportunity_scores', …)   67 ->where('companies.is_target', true);
  154 $sub->select('companies.siren')   155 ->from('companies')   156 ->join('opportunity_scores', …)   157 ->where('companies.is_target', true);
  app/Repository/CessionsRepository.php:479:    public function getSignaux(array $filters): array
  app/Repository/CessionsRepository.php:606:    public function getAcquereurs(array $filters): array
  ```
- **Module Vendeur.** `VendeurRepository.php:388` (`getVendeurDetail`), `:539`
  (`buildFallbackDetail`) → fiche vendeur ; `:1216` (`getListingsMapItems`), `:1497`
  (`getVendeurCompaniesMap`, carte des vendeurs, cache `vendeur.companies_map.v3.*` de 3600 s,
  sans réchauffage ; ajouté après relecture, erreur 5), `:1674` (`buildAnnoncesBaseSet`, cache `vendeur.annonces_base.v2`),
  `:1770` (`getListings`) ; `RebuildVendeurPotentielsCommand.php:164` (00:45 Paris) recopie
  `c.postal_code` (repli), `c.city` (seule source de la ville), `c.id`, `c.health_status`,
  `c.effectifs` ; `CalculateVendeurScoresCommand.php:48` ; `VendeurScorer.php:44` ;
  `VendeurEnrichmentController.php:49,84,119,158`.
  `sed -n '133p;140p;151,153p' app/Console/Commands/RebuildVendeurPotentielsCommand.php`
  ```
  133 -- CP : modification BODACC en priorité, repli sur companies.postal_code (déjà joint)
  140 MAX(NULLIF(TRIM(c.city), '')) AS ville,   151 MAX(c.id) AS company_id,   152 MAX(c.health_status) AS health_status,   153 MAX(c.effectifs) AS effectifs,
  ```
- **Entreprises actives.** `CompanyRepository.php:787` (`getPlatformPresence`) →
  `EntreprisesActivesController.php:80`. Écart A/B tranché : lecteur présent (A), absent du relevé B.
- **Admin.** `AdminStatusService.php:87` (`fetchCompaniesAggregates`, cache `admin.status.aggregates`)
  : actives, retirées, cibles, avec adresse, avec INPI ; la tuile « Données financières
  (Pappers) » compte les cibles qui ont un compte de n'importe quelle source.
  `sed -n '85p;90p;225p' app/Services/AdminStatusService.php`
  ```
  85 SUM(c.deleted_at IS NULL AND c.is_target = 1 AND fd.company_id IS NOT NULL) AS with_pappers,
  90 LEFT JOIN (SELECT DISTINCT company_id FROM financial_data) fd ON fd.company_id = c.id
  225 ['label' => 'Données financières (Pappers)', 'value' => (int) $c->with_pappers, …
  ```
- **Score et valorisation.** `CalculateOpportunityScoresCommand.php:41` (`scoring:calculate`, 00:00
  Paris, cibles sans score seulement) → `SizeCriterion` (`effectifs` ; 0 = « Aucun employé », 5
  points ; seule une valeur négative atteint la branche « Effectifs inconnus », 10 points, et il
  n'y en a aucune en dev, EN1), `HealthCriterion`,
  `SectorCriterion`, `TimelineCriterion`, `DifficultyCriterion`. `CalculateValuationsCommand.php:94`
  (`valuation:calculate --only-targets --force`, 01:00 Paris) → `EmployeeMultipleMethod`
  (`effectifs` de 1 à 10000, valeur de base = `effectifs` × prix par salarié).
  `sed -n '46,48p;112,114p' bootstrap/app.php` ; `sed -n '55,57p' app/Console/Commands/CalculateOpportunityScoresCommand.php` ;
  `sed -n '16,28p' app/Services/Scoring/Criteria/SizeCriterion.php` ; `sed -n '37p;42p;61p' app/Services/Valuation/Strategies/EmployeeMultipleMethod.php`
  ```
  46 $schedule->command('scoring:calculate') ->dailyAt('00:00') ->timezone('Europe/Paris')
  112 $schedule->command('valuation:calculate --only-targets --force --no-interaction') ->dailyAt('01:00') ->timezone('Europe/Paris')
  55 if (!$this->option('force')) {   56 $query->doesntHave('opportunityScore');
  16 $effectifs = $company->effectifs ?? 0;   20 $effectifs === 0 => [5, 'Aucun employé'],   23 $effectifs >= 10 && $effectifs <= 20 => [20, 'Sweet spot (10-20) ⭐'],   28 default => [10, 'Effectifs inconnus'],
  37 if (!$company->effectifs || $company->effectifs < self::MIN_EMPLOYEES) {   42 if ($company->effectifs > self::MAX_EMPLOYEES) {   61 $baseValue = $company->effectifs * $pricePerEmployee;
  ```
- **Sélections des commandes** (SIREN connus ou filtre) : `EnrichFromAnnuaireCommand.php:41`,
  `EnrichFromBoampCommand.php:37`, `EnrichFromLegifranceCommand.php:37`,
  `EnrichFromInfogreffeCommand.php:27`, `EnrichGeocodeCommand.php:25`,
  `EnrichCompaniesInpiCommand.php:51`, `EnrichTopOpportunities.php:68,110` (`opportunities:enrich`),
  `ImportDecpContractsCommand.php:90`, `ImportInpiComptesCommand.php:49`,
  `ImportInpiFormalitesCommand.php:81`, `ImportDatainfogreffeChiffresClesCommand.php:48`,
  `ResolveListingSirensCommand.php:140`, `SyncVendeursToCompaniesCommand.php:78,87,131,195`,
  `BackfillEffectifsFromBodaccCommand.php:81`, `PurgeDeletedCompaniesCommand.php:28`,
  `ScanBodaccCommand.php:235-238` (statistiques de fin), `BanGeocoderService.php:93`,
  `InfogreffeService.php:144`, `LegifranceService.php:215` ; manuelles :
  `RecalculateScoresWithFinancials.php:29`, `AnalyzeFinancialPatterns.php:24`.
- Colonnes `listing_*` : aucun lecteur ; la `listing_url` du tableau de la carte vient de la table
  `listings`.
  `git grep -n -E "listing_(source|url|detected_at|prix_demande|motif)" -- resources/js app | grep -v ListingRepository.php` ; `sed -n '1004p' app/Http/Controllers/CarteController.php`
  ```
  CarteController.php:1004 'listing_url' => $r->url, · Carte.tsx:1814, 1817 row.listing_url · types/index.ts:328
  1004 'listing_url' => $r->url,   (ligne de `getListings`, table `listings`)
  ```
  La table `listings` porte les mêmes informations par annonce, avec le SIREN résolu (`source`,
  `url`, `prix_demande`, `motif_cession`, `siren`, `scraped_at`) ; que les cinq colonnes de
  `companies` n'en soient qu'une copie est supposé (contenus non comparés). Le test qui cite
  `listing_source` lit le vocabulaire des sources de `listings`, pas la colonne de `companies`
  (dev, 2026-10-24 10:07 UTC).
  `echo "SHOW COLUMNS FROM listings;" | $DB | cut -f1` ; `sed -n '219,222p' tests/Unit/Services/Scoring/CriteresVocabulaireTest.php`
  ```
  id source external_id url titre secteur_raw commune departement region ca_min ca_max prix_demande motif_cession date_publication
  siren siren_confidence siren_resolved_at latitude longitude geocoded_at is_active scraped_at created_at updated_at
  'health_status'     => SchemaEnum::values('companies', 'health_status'),   'listing_source'    => $this->sourcesDeListings(),
  ```
- `nb_etablissements`, `nb_representants`, `inpi_has_bilans_pdf` et `inpi_raw` de `companies`
  n'ont aucun lecteur SQL ni aucun lecteur du front ; seule la sérialisation du modèle entier les
  envoie (fiche, `GET /api/companies`, `GET /api/opportunites`, `POST /companies/search`).
  `inpi_has_bilans_pdf` ajouté après relecture (erreur 7) : ses lecteurs du module Cessions lisent
  `bodacc_scan`. Les `nb_etablissements` lus par le module Cessions viennent de
  `bodacc_scan` (`CessionsRepository.php:1455`, `CessionsDetailController.php:54`) (2026-10-24).
  La même classe INPI écrit aussi `bodacc_scan.inpi_raw`, autre colonne d'une autre table
  (`InpiEnrichmentService.php:314-317`, `DB::table('bodacc_scan')`).
  `git grep -n -E "(c|companies)\.(nb_etablissements|nb_representants|inpi_raw|listing_[a-z_]+)\b|company\.(nb_etablissements|nb_representants|inpi_raw)" -- app resources/js | wc -l` ;
  `git grep -n -E "nb_etablissements|nb_representants" -- resources/js app/Http app/Repository` ;
  `sed -n '1455p' app/Repository/CessionsRepository.php` ; `sed -n '53,54p' app/Http/Controllers/ModuleCessions/CessionsDetailController.php` ;
  `sed -n '314,317p' app/Services/InpiEnrichmentService.php` ;
  `git grep -n -E "inpi_has_bilans_pdf|nb_representants" -- app resources/js | grep -v -E "Models/(Company|BodaccScan2025)|InpiEnrichmentService|ImportInpiFormalites|EnrichCompaniesInpiCommand"`
  ```
  0
  CessionsDetailController.php:105 'nb_etablissements' => $primary->nb_etablissements · EntreprisesController.php:194 · CessionsRepository.php:1489, 1565 · CessionDetail.tsx · Entreprises.tsx (module Cessions)
  1455 $bodaccQuery = DB::table('bodacc_scan')
  53 $enriched = $this->repository->attachOpportunityData($rows);   54 $primary  = $enriched->first();
  314 DB::table('bodacc_scan')   316 ->update(array_merge($parsed, [   317 'inpi_raw' => json_encode($this->extractContent($raw)),
  CessionsDetailController.php:106 'inpi_has_bilans_pdf' => (bool) ($primary->inpi_has_bilans_pdf … · EntreprisesController.php:195 · CessionsRepository.php:1490, 1566 · CessionDetail.tsx:80, 439 · Entreprises.tsx:69, 1010   (module Cessions, lignes de bodacc_scan)
  ```
- Défauts de lecture déjà notés dans `AMELIORATIONS.md` (lignes 6, 10, 11, 12 : recherche par nom
  sans échappement du `LIKE` ni départage, compteur du widget, total de `bodacc:sync-vendeurs`
  lignes retirées comprises).
  `grep -n -E "searchByName|résultats dans votre base|DB::table\('companies'\)->count" AMELIORATIONS.md | cut -c1-60`
- Ligne 12 d'`AMELIORATIONS.md`, vérifiée le 2026-10-24 et versée ici : en fin de passe,
  `bodacc:sync-vendeurs` affiche « Total companies en base » par `DB::table('companies')->count()`,
  qui compte aussi les lignes retirées. Effet : un chiffre lu seulement par qui lance la commande,
  faux seulement s'il existe des lignes retirées (aucune en prod au relevé du 2026-10-20).
  `grep -n "DB::table('companies')->count()" app/Console/Commands/SyncVendeursToCompaniesCommand.php` ; `sed -n '203p' app/Console/Commands/SyncVendeursToCompaniesCommand.php`
  ```
  195:        $finalCount = DB::table('companies')->count();
  203                 ['Total companies en base',   number_format($finalCount)],
  ```

## Q5 — Fraîcheur

- Crons qui écrivent la table, tous `->timezone('Europe/Paris')` : `bodacc:scan` 11:00 (W1),
  `enrich:annuaire` 12:00 et dimanche 23:00 (W6), `enrich:geocode` 04:00 (W11), `listings:scrape`
  07:00 et `listings:resolve-sirens` 08:00 (W12), `companies:purge` le 1er à 03:30 (W13) ; heures
  de Paris.
  `grep -n -A2 -E "command\('(bodacc:scan|enrich:annuaire|enrich:geocode|listings:scrape|listings:resolve-sirens|companies:purge)" bootstrap/app.php | grep -E "command|timezone"`
  ```
  166 enrich:geocode --limit=500 · 168 timezone · 219 bodacc:scan · 221 timezone · 377 enrich:annuaire · 379 timezone
  391 enrich:annuaire --missing-address --targets-only · 393 timezone · 452 listings:scrape · 454 timezone
  465 listings:resolve-sirens · 467 timezone · 510 companies:purge --days=90 · 512 timezone
  ```
- Une cible n'est requalifiée que si son SIREN revient dans le scan quotidien (procédure des 7
  derniers jours) ou par une action manuelle : `POST /companies/search` ou
  `POST /companies/{siren}/sync`, qu'aucun écran n'appelle (Q3). Dev : au moins 31746 des 44822
  cibles ont leur dernière qualification avant l'arrivée de la règle « annonce la plus récente »
  sur `main` (2026-04-08 à 20:26 Paris, Q6) ; c'est un minimum, la date de mise en prod n'étant
  pas connue (relecture, erreur 13) ; 27109 cibles ne sont pas resynchronisées depuis 6 mois.
  `echo "SELECT health_status, COUNT(*), SUM(last_synced_at < '2026-04-08 18:26:34'), SUM(last_synced_at < NOW() - INTERVAL 6 MONTH) FROM companies WHERE is_target = 1 AND deleted_at IS NULL GROUP BY 1;" | $DB` (dev, 17:22 UTC ; mesure CO3)
  ```
  collective_procedure 1030 530 531 · judicial_recovery 14297 4391 5615 · liquidation 29495 26825 27109
  ```
- Annuaire : le cron quotidien ne reprend jamais une entreprise qui a un succès (W6). Une
  resynchronisation INSEE (W1) efface ensuite adresse, code postal et ville, et remet `status` et
  `effectifs` aux valeurs INSEE ; seule la passe du dimanche les rattrape, et pour les cibles
  seulement (Q8 (4)). En dev, cette passe a tourné le dimanche soir du 2026-06-28 au 2026-08-09
  (`cron_runs`, lignes d'avant la restauration du 2026-08-17), avec des journaux jusqu'au
  2026-08-16, et plus depuis. Écart A/B tranché : A écrit qu'elle n'a « jamais tourné » en dev ;
  elle n'a pas tourné depuis la restauration.
  `echo "SELECT ran_at FROM cron_runs WHERE command LIKE 'enrich:annuaire%' AND DAYOFWEEK(ran_at) = 1 AND HOUR(ran_at) >= 18; SELECT DATE(created_at), HOUR(created_at), status, COUNT(*) FROM enrichment_logs WHERE source_type = 'annuaire' AND DAYOFWEEK(created_at) = 1 AND HOUR(created_at) >= 20 GROUP BY 1, 2, 3;" | $DB` (heures UTC)
  ```
  2026-06-07 18:43:08 · 2026-06-28 21:01:28 · 2026-07-05 21:02:23 · 2026-07-12 22:03:25 · 2026-07-19 21:05:37 · 2026-07-26 22:40:20 · 2026-08-02 23:26:51 · 2026-08-09 23:51:17
  2026-06-28 21 success 252 · 2026-07-05 21 success 292 · 2026-07-19 21 success 803 · 2026-08-09 21 success 2 · 2026-08-16 22 failed 37 · 2026-08-16 23 failed 90
  ```
- Score reprise : `scoring:calculate` ne recalcule jamais un score existant (Q4) ; dev, 16007 des
  44360 scores sont antérieurs à la dernière synchronisation de leur entreprise (#196). La
  valorisation repasse chaque nuit sur toutes les cibles (`--force`).
  `echo "SELECT COUNT(*), SUM(o.calculated_at < c.last_synced_at) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id WHERE c.deleted_at IS NULL;" | $DB` (dev, 15:57 UTC)
  ```
  44360	16007
  ```
- Géocodage : les échecs restent en tête de la sélection et repassent chaque jour (W11).
- Caches qui portent des données de la table (clé, durée, réchauffage) : `dashboard.stats` et
  `dashboard.top_opportunities_v2` (5400 s, `dashboard:warm` toutes les 30 min) ;
  `analytics.index`, `analytics.top_opportunities_v2` (5400 s) et `analytics.top_naf_codes.v4`
  (3600 s), tous par `analytics:warm` toutes les 30 min ; `carte.opportunites_dept_famille.v4`,
  `carte.freshness_reprises.v1` (5400 s, `carte:warm` toutes les 30 min) ; `opportunities.stats`
  (1800 s, aucun) ; `admin.status.aggregates` (600 s, `admin:warm-status` toutes les 4 min) ;
  carte des entreprises d'Analytics (`analytics.companies_map.v2.*`, 3600 s, aucun) ; carte des
  vendeurs (`vendeur.companies_map.v3.*`, 3600 s, aucun ; ajoutée après relecture, erreur 5) ;
  synthèse Cessions et analyse sectorielle
  (93600 s, `cessions:warm-marche` 11:50 et `cessions:warm-analyse` 11:45 Paris) ; vue d'ensemble
  Cessions (600 s, aucun) ; `vendeur.annonces_base.v2` (1800 s, aucun). `vendeur_potentiels`,
  copie nocturne, date en prod du 2026-09-03 à 22:45 UTC (`$PV`, V4b). Le déploiement vide tout le
  cache puis lance chaque `*:warm`.
  `grep -n -E "const (DASHBOARD_TTL|ANALYTICS_TTL|CARTE_TTL|TTL_SHORT|TTL_MEDIUM) " app/Support/CacheKeys.php` ; `grep -n "AGGREGATES_TTL =" app/Services/AdminStatusService.php` ;
  `grep -n "CACHE_TTL = " app/Repository/CessionsRepository.php` ; `sed -n '165p' app/Http/Controllers/ModuleCessions/StatsController.php` ;
  `git grep -n -E "analyticsCompaniesMap|vendeurCompaniesMap|VENDEUR_ANNONCES_BASE|cessionsVueEnsemble" -- app` ;
  `sed -n '290,291p;305,306p;319,320p;334,335p;349,350p;364,365p' bootstrap/app.php` ; `grep -E '^V4b' $PV` ; `grep -n -E 'optimize:clear|warm' deploy.sh`
  ```
  245 TTL_SHORT = 1800 · 247 TTL_MEDIUM = 3600 · 249 DASHBOARD_TTL = 5400 · 251 ANALYTICS_TTL = 5400 · 253 CARTE_TTL = 5400
  19 const AGGREGATES_TTL = 600;
  36 ANALYSE_CACHE_TTL = 93600 · 744 MARCHE_CACHE_TTL = 93600
  165 return Cache::remember(CacheKeys::cessionsVueEnsemble($year), 600, function () use ($year) {
  AnalyticsController.php:92 · StatsController.php:165 · VendeurRepository.php:1556 (TTL_MEDIUM) et 1670 · CacheKeys.php:36, 117, 136, 225   (aucune commande *:warm)
  cessions:warm-analyse 11:45 · cessions:warm-marche 11:50 · admin:warm-status everyFourMinutes · dashboard:warm, analytics:warm, carte:warm everyThirtyMinutes
  V4b	2026-09-03 22:45:00	236758
  143:docker exec laravel-inertia-app-prod php artisan optimize:clear   180:WARMS=$(… grep -E ':warm(-|$)' …)
  ```

## Q6 — Historique

- Créations par mois et par source (dev) : `bodacc` dès le 2025-11-30 ; 182267 `bodacc_sync` le
  2026-05-26 (W3), rangées `''` jusqu'au 2026-08-20 (Q1) ; depuis, 1000 à 2600 `bodacc` par mois.
  `echo "SELECT DATE_FORMAT(created_at, '%Y-%m'), source, COUNT(*), SUM(is_target) FROM companies GROUP BY 1, 2 ORDER BY 1, 2;" | $DB` (dev, 15:54 UTC)
  ```
  2025-11 bodacc 2 0 · 2025-12 bodacc 14125 9946 · 2026-03 bodacc 24741 18613 · 2026-04 bodacc 7908 5797 · 2026-05 bodacc 2147 2138
  2026-05 bodacc_sync 182267 307 · 2026-06 bodacc 2372 2343 · 2026-07 bodacc 2561 2398 · 2026-08 bodacc 1849 1527 · 2026-09 bodacc 998 622 · 2026-10 bodacc 1166 1131
  ```
- `InseeDto` : `activity` = nomenclature, `effectifs` = code de tranche en entier et `siren` vide
  par défaut dès sa création (`cc037a5`, 2025-11-30) ; `postalCode`, `city` et `nafCode` arrivent
  le 2026-03-08 (`d3c0788`). Entre `d3c0788` et `eccf77e` (sur `main` du 2026-03-08 au
  2026-03-18), `address` recevait un tableau dans un paramètre `?string` : erreur de type à
  chaque synchronisation, aucune n'aboutissait (preuve : `scan_histories.md`, Q6). Dev : aucune
  dernière synchronisation entre le 2026-03-09 et le 2026-03-18.
  `git log -p --format='COMMIT %h %ad' --date=short --follow -- app/DTO/Insee/InseeDto.php | grep -E "^COMMIT|^[-+].*(siren:|activity:|effectifs:|address:|addressData =|nafCode:)"` ;
  `echo "SELECT DATE(last_synced_at), COUNT(*) FROM companies WHERE last_synced_at BETWEEN '2026-03-01' AND '2026-03-25' GROUP BY 1;" | $DB`
  ```
  COMMIT eccf77e 2026-03-17   -  address: $addressData,   +  address: $addressString,
  COMMIT d3c0788 2026-03-08   +  $addressData = $periode['adresseEtablissement'] ?? [];   +  address: $addressData,   +  nafCode: …
  COMMIT cc037a5 2025-11-30   +  siren: $u['siren'] ?? '',   +  activity: …nomenclature…   +  effectifs: … (int) …
  2026-03-04 1309 · 03-05 70 · 03-06 1572 · 03-07 1281 · 03-08 4595 · 03-19 1421 · 03-20 1275 · 03-22 1070 · 03-24 1683
  ```
- Code NAF dans `activity` : l'Annuaire écrivait `activity = activite_principale` du 2025-12-07
  (`4f5c592`) au 2026-03-10 (`de0ea84`, sur `main` le 2026-03-10 à 21:48 Paris). Les 12507 lignes
  de dev qui le portent ont été créées entre le 2025-11-30 et le 2026-03-08 et jamais
  resynchronisées depuis (12182 égales à `naf_code`). Écart A/B tranché : la cause est trouvée
  (B) ; A la disait inconnue, sa recherche (`'activity' =>`) ne voyait pas l'affectation
  `$company->activity =`.
  `git log --format='%h %ad %s' --date=short -S'$company->activity' -- app` ;
  `git show de0ea84 -- app/Services/AnnuaireEntreprisesService.php | grep -E "^[-+].*activity"` ;
  pour la date sur `main`, la première fusion de `git log --first-parent --reverse --format=%h origin/main` qui contient le commit (`git merge-base --is-ancestor`) ;
  `echo "SELECT COUNT(*), SUM(REPLACE(activity, '.', '') = REPLACE(naf_code, '.', '')), MIN(created_at), MAX(created_at), MAX(last_synced_at) FROM companies WHERE deleted_at IS NULL AND activity REGEXP '^[0-9]{2}[.]?[0-9]{2}[A-Z]\$';" | $DB`
  ```
  de0ea84 2026-03-10 ajout de la focntion mes favoris && correction des connecteur api
  4f5c592 2025-12-07 migration et services
  -            $company->activity = $data['activite_principale']; // Aussi pour compatibilité
  de0ea84 arrive sur main avec : 57be9d4 2026-03-10 21:48:46 +0100
  12507	12182	2025-11-30 20:44:41	2026-03-08 11:21:10	2026-03-08 11:21:10
  ```
- Règle de qualification : `1682026` (2025-12-04) garde la première annonce à `liquidation` ;
  `cf52bc7` (2026-03-06) garde l'état le plus grave de toutes les annonces ; `663fb60`
  (2026-04-01) puis `9cd6d3b` (2026-04-02) gardent l'annonce la plus récente qui correspond. Les
  deux derniers arrivent sur `main` le 2026-04-08 à 20:26 Paris. Une cible qualifiée avant porte
  l'état le plus grave jamais vu, pas le dernier (Q5 : 31746 cibles de dev). Écart A/B tranché : B
  datait le changement au 2026-04-01, date du commit.
  `git log -p --format='COMMIT %h %ad' --date=short -- app/Services/Company/CompanyQualifier.php | grep -E "^COMMIT|^[-+].*(PRIORITY\[|sortByDesc|break;)"` ; date sur `main` comme ci-dessus
  ```
  COMMIT 9cd6d3b 2026-04-02   - …->sortByDesc('date')->values();   + ->sortByDesc(function ($a) {
  COMMIT 663fb60 2026-04-01   + …->sortByDesc('date')->values();   - if (self::PRIORITY[$detected] > self::PRIORITY[$qualification['health_status']]) {   + break;
  COMMIT cf52bc7 2026-03-06   - break; // Liquidation = priorité max   + if (self::PRIORITY[$detected] > …
  COMMIT 1682026 2025-12-04   + break; // Liquidation = priorité max
  663fb60 arrive sur main avec : 565f676 2026-04-08 20:26:34 +0200   (9cd6d3b : même fusion)
  ```
- `bodacc:sync-vendeurs` est créée le 2026-05-22 (`e1a8640`) et arrive sur `main` le 2026-05-26 à
  15:29 Paris ; ses 182267 lignes de dev sont créées six minutes plus tard (13:35 UTC). Supposé :
  passe lancée en prod, la base de dev venant de la prod. (Corrigé par la prod : la prod a les
  mêmes 182267 lignes `bodacc_sync`, aux mêmes extrêmes de date de création (EN2), et en plus
  165646 lignes `bodacc_sync_cession` d'une passe des cessions absente de la dev. Déduit : cette
  passe a tourné après la restauration de la dev du 2026-08-17 et après l'ajout de la valeur à
  l'ENUM, sans quoi ses lignes rangées `''` seraient devenues `bodacc_sync` ; et avant le relevé
  du 2026-10-20, la table ne gagnant que 433 lignes entre les deux mesures. Dernière section.)
  `git log --format='%h %ad' --date=short -- app/Console/Commands/SyncVendeursToCompaniesCommand.php | tail -1` ; date sur `main` comme ci-dessus
  ```
  e1a8640 2026-05-22
  e1a8640 arrive sur main avec : 3fac133 2026-05-26 15:29:03 +0200
  ```
- Effectifs DataInfogreffe : plafond ajouté le 2026-08-19 (`48687b8`) après 24 sociétés à 250001
  salariés (commentaire de W9) ; dev : aucune ligne au-dessus de 10000 aujourd'hui (EN1, Q7).
  `TrancheEffectif` annonce « 240 lignes » au code converti (`d52e0a0`, 2026-08-14).
  `git log -1 --format='%h %ad %s' --date=short 48687b8` ; `sed -n '10,11p' app/Support/TrancheEffectif.php` ; `git log --format='%h %ad' --date=short -S'240 lignes' -- app/Support/TrancheEffectif.php`
  ```
  48687b8 2026-08-19 fix(effectifs): le plafond de plausibilite passe du seul affichage au tri et au filtre
   *    Ne jamais faire `(int) $tranche` — cf. `App\DTO\Insee\InseeDto` où ce cast
   *    subsiste (240 lignes de `companies` concernées, correctif traité à part).
  d52e0a0 2026-08-14
  ```
- Le ticket T23 (« Vérifier et purger `companies.activity` et `companies.status` ») apparaît dans
  `TICKETS.md` le 2026-03-07 (`adf92ce`) et en sort le 2026-03-10 (`de0ea84`) ; les deux colonnes
  sont toujours là (Q1).
  `git show 'adf92ce:TICKETS.md' | grep -n "## MOYEN — T23"` ; `git show de0ea84:TICKETS.md | grep -c T23` ;
  `git log --format='%h %ad' --date=short -S'T23' -- TICKETS.md`
  ```
  755:## MOYEN — T23 — Vérifier et purger `companies.activity` et `companies.status`
  0
  de0ea84 2026-03-10 · d3c0788 2026-03-08 · adf92ce 2026-03-07
  ```

## Q7 — Mesures de prod

- Relevé du 2026-10-20 : 411143 lignes, 260.28 Mo, aucune retirée. Renseignés (texte vide compté
  vide) : `siren` 411142, `name` 379726, `activity` 64081, `category` 52535, `creation_date`
  404951, `address` 408329, `postal_code` 408133, `city` 361812, `latitude` 36417, `status`
  364991, `procedure_date` 48043, `last_synced_at` 411142, `ape_label` 379, `naf_code` 407184,
  `legal_form` 403991, `forme_juridique_inpi` 46387, `nb_etablissements` 363119, `inpi_raw` 2468,
  `inpi_enriched_at` 34003, `listing_source` 28, `capital` 337627. `effectifs`, `NOT NULL DEFAULT
  0`, compte 411143 : le relevé ne sépare pas 0. `creation_date` du 1900-01-01 au 2026-12-15 ;
  `created_at` du 2025-11-30 20:44:41 au 2026-10-19 09:29:40 UTC.
  `grep -E '^companies\s' database/audit/mesures-prod-2026-10-20.txt | tr ',' '\n'`
  ```
  "lignes":411143 "taille_mo":260.28 "siren":411142 "name":379726 "activity":64081 "category":52535 "effectifs":411143 "creation_date":404951
  "address":408329 "postal_code":408133 "city":361812 "latitude":36417 "status":364991 "procedure_date":48043 "last_synced_at":411142
  "ape_label":379 "naf_code":407184 "legal_form":403991 "forme_juridique_inpi":46387 "nb_etablissements":363119 "inpi_raw":2468
  "inpi_enriched_at":34003 "listing_source":28 "capital":337627 "deleted_at":0
  "creation_date":["1900-01-01","2026-12-15"]   "created_at":["2025-11-30 20:44:41","2026-10-19 09:29:40"]
  ```
- Entreprise au SIREN vide : id 7, nom `N/A`, 102058 annonces (2026-10-22) ; 102033 annonces dont
  35115 procédures collectives et 8019 créées depuis le 2026-08-17 (2026-10-20) ; 7966 de ses
  procédures, qui ne sont que chez elle, citent 4412 SIREN absents de `companies`.
  `grep -E '^V2\s' $PV` ; `grep -E '^(PM1|AJ1)\s' $PA`
  ```
  V2	7		N/A	102058
  PM1	7	2025-12-04 21:18:48	2026-10-20 09:03:38	102033	35115	8019	…
  AJ1	entreprise_absente	7966	4412
  ```
- Dev, pour comparer (2026-10-22 15:54 UTC) : 240136 lignes, 57869 `bodacc` et 182267
  `bodacc_sync`, aucune `manual` ni `bodacc_sync_cession`, aucune retirée. (Corrigé par la prod :
  le 2026-10-24, 411576 lignes en prod, 63663 `bodacc`, 182267 `bodacc_sync` et 165646
  `bodacc_sync_cession`, aucune `manual` ; EN2 de la dernière section.)
  `echo "SELECT source, is_target, health_status, COUNT(*), SUM(deleted_at IS NOT NULL) FROM companies GROUP BY 1, 2, 3;" | $DB`
  ```
  bodacc 0 healthy 1 · 0 unknown 13353 · 1 collective_procedure 1006 · 1 judicial_recovery 14052 · 1 liquidation 29457
  bodacc_sync 0 healthy 181937 · 0 unknown 23 · 1 collective_procedure 24 · 1 judicial_recovery 245 · 1 liquidation 38   (retirées : 0 partout)
  ```
- `complement-entreprises.sql` n'a pas encore tourné en prod. Sorties de dev : EN1 (corrigée
  dans l'arbre de travail, relancée à 15:55 UTC), EN2 et EN3 (`$C`, 14:51 UTC). (Corrigé par la
  prod : lancée le 2026-10-24, la colonne d'EN1 y porte le nom `code_tranche_probable` ; dernière
  section.)
  `$DB < database/audit/complement-entreprises.sql | grep -E '^EN1'` ; `grep -E '^EN[23]\s' $C`
  ```
  EN1	0	195314	128990	94	29454	36691	0	0   (cible, lignes, 0, code_tranche_probable, ambigu_1_ou_12, valeur_approchee_seulement, > 10000, < 0)
  EN1	1	44822	23465	603	9853	10200	0	0
  EN2	bodacc	57869	5	96	96	1	1945-05-28	2026-11-01
  EN2	bodacc_sync	182267	1	737	737	0	1900-07-01	2026-04-06
  EN3	collective_procedure	1030	124	48	287
  EN3	judicial_recovery	14297	9	3	7981
  EN3	liquidation	29495	2660	883	5219
  ```
  Écart A/B tranché, pour la lecture de la prod : A et B tiennent les 697 valeurs 2, 3, 11, 21, 22,
  31, 32, 41, 42, 51, 52 et 53 pour des codes sans ambiguïté. Elles ne sont pas des valeurs approchées de l'Annuaire, mais
  peuvent être un nombre libre de DataInfogreffe (W9) ou de Pappers (W7). En dev, 262 portent le
  statut INSEE `O`/`P` (W1 a écrit en dernier, sauf passage de W9 qui ne touche pas `status`) ;
  225 des 435 autres ont des comptes DataInfogreffe. La colonne `code_tranche_probable` d'EN1
  compte donc des codes probables, pas certains (colonne renommée ainsi le 2026-10-22).
  `echo "SELECT c.status IN ('O','P'), COUNT(*), SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif = LPAD(c.effectifs, 2, '0'))), SUM(EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id AND f.source = 'datainfogreffe')), SUM(EXISTS (SELECT 1 FROM enrichment_logs l WHERE l.company_id = c.id AND l.source_type = 'pappers' AND l.status = 'success')) FROM companies c WHERE c.deleted_at IS NULL AND c.effectifs IN (2,3,11,21,22,31,32,41,42,51,52,53) GROUP BY 1;" | $DB` (dev, 15:56 UTC)
  ```
  statut O/P : 262 lignes, tranche du même code dans bodacc_scan 47, comptes DataInfogreffe 7, Pappers 2
  autre statut : 435 lignes, 10, 225, 79
  ```

## Q8 — Fiabilité

- (1) **Entreprise au SIREN vide** (id 7, `N/A`) : 102058 annonces en prod (Q7). Cause : W1 ne
  teste pas la réponse de l'INSEE (Q3) ; le 429 du scan est la cause probable (supposé,
  `bodacc_announcements.md`). En dev, elle est cible `collective_procedure`, avec un score de 70
  (`good`, 11959 scores au-dessus sur 44360), sans valorisation. Une fiche `/entreprise/{siren}`
  d'un SIREN bien formé mais inconnu de l'INSEE passe par W1, réécrit cette entreprise et l'affiche
  : la branche `abort(404)` ne joue pas, Saloon ne levant rien sur un 404 (code ; supposé, non
  rejoué : il faudrait écrire). Renvoi : R1, #192. (Corrigé par la prod : en prod le 2026-10-24,
  cible `judicial_recovery`, score 70 `good`, 11943 scores au-dessus sur 48135, ni valorisation
  ni favori, resynchronisée le jour même à 09:11:39 UTC (CO2) ; son état diffère de la dev, il
  suit, supposé, les annonces du dernier SIREN en échec. 15804 des 48506 cibles ont leur SIREN
  cité par une procédure rangée chez elle (EN3).)
  `echo "SELECT c.id, c.is_target, c.health_status, c.source, o.score, o.level, (SELECT COUNT(*) FROM opportunity_scores o2 WHERE o2.score > o.score), (SELECT COUNT(*) FROM opportunity_scores), (SELECT COUNT(*) FROM company_valuations v WHERE v.company_id = c.id), (SELECT COUNT(*) FROM bodacc_announcements a WHERE a.company_id = c.id) FROM companies c LEFT JOIN opportunity_scores o ON o.company_id = c.id WHERE c.siren = '' OR c.siren NOT REGEXP '^[0-9]{9}\$';" | $DB` (dev, 17:44 UTC) ;
  `sed -n '87,99p' app/Http/Controllers/Company/CompanyController.php`
  ```
  7	1	collective_procedure	bodacc	70	good	11959	44360	0	97769
  89 $company = app(CompanySynchronizer::class)->sync($siren);   94 } catch (RequestException|FatalRequestException $e) {   95 if ($e->getResponse()?->status() === 404) {   96 abort(404);
  ```
- (2) **Fausses cibles en liquidation.** Dev : 2660 des 29495 cibles en `liquidation` n'ont aucune
  annonce de la famille « Procédures collectives » (EN3) ; toutes ont des annonces. Leurs annonces
  rangées `liquidation` sont des modifications (2163 annonces, 2134 entreprises), des radiations
  (1191, 1152) et des dépôts des comptes (559, 412) ; 90 contiennent « liquidation amiable ».
  Cause : W2 cherche `liquidation` en sous-chaîne dans tout le texte, quelle que soit la famille.
  Cause mêlée : 883 des 2660 ont leur SIREN cité par une procédure rangée chez l'entreprise au
  SIREN vide (EN3), et 1982 ont été qualifiées avant la règle « annonce la plus récente » (3).
  Prod : EN3 et CO4. Écart A/B tranché : les 2163, 1301 et 860 de A comptent les entreprises qui
  ont au moins une annonce de la famille ; les chiffres de B, retenus ici, comptent les annonces
  rangées `liquidation` ; les deux sont justes. (Corrigé par la prod : 2881 des 31087 cibles en
  `liquidation` le 2026-10-24 ; 2314 d'entre elles ont au moins une annonce rangée `liquidation`
  de modification, 1234 de radiation, 440 de dépôt des comptes, une entreprise pouvant en avoir de
  plusieurs familles (3988 pour 2881) ; 95 ont une annonce, de toute catégorie, qui contient
  « liquidation amiable » ; 993 sont citées chez l'entreprise au SIREN vide, et 1963 ont été
  qualifiées avant la règle ; EN3, CO4 ; lecture précisée après relecture, erreur 3.)
  `echo "SELECT COUNT(*), SUM(NOT EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id)), SUM(EXISTS (… LOWER(a.content) LIKE '%liquidation amiable%')), SUM(EXISTS (… a.content LIKE '% | Modifications diverses | %')), SUM(EXISTS (… '% | Radiations | %')), SUM(EXISTS (… '% | D_p_ts des comptes | %')), SUM(c.last_synced_at < '2026-04-08 18:26:34') FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.health_status = 'liquidation' AND NOT EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.content LIKE '% | Proc_dures collectives | %');" | $DB` ;
  `echo "SELECT CASE WHEN a.content LIKE '% | D_p_ts des comptes | %' THEN 'depots_comptes' WHEN a.content LIKE '% | Modifications diverses | %' THEN 'modifications' WHEN a.content LIKE '% | Radiations | %' THEN 'radiations' ELSE 'autre' END f, a.category, COUNT(*), COUNT(DISTINCT a.company_id) FROM bodacc_announcements a JOIN companies c ON c.id = a.company_id AND c.is_target = 1 AND c.deleted_at IS NULL AND c.health_status = 'liquidation' AND NOT EXISTS (SELECT 1 FROM bodacc_announcements p WHERE p.company_id = c.id AND p.content LIKE '% | Proc_dures collectives | %') GROUP BY f, a.category;" | $DB` (dev, 15:56 UTC)
  ```
  2660	0	90	2163	1301	860	1982   (cibles, sans annonce, liquidation amiable, au moins une modification, une radiation, un dépôt, avant la règle)
  modifications liquidation 2163 2134 · radiations liquidation 1191 1152 · depots_comptes liquidation 559 412 · autre liquidation 2 2
  depots_comptes other 4855 622 · autre other 1033 800 · modifications other 843 507 · radiations other 166 155
  ```
- (3) **Qualification figée.** Au moins 31746 des 44822 cibles de dev portent un état calculé
  avant la règle « annonce la plus récente » (Q5, Q6 ; minimum, date de mise en prod inconnue) : l'état le plus grave de leurs annonces d'alors, pas le
  dernier ; combien en changeraient n'est pas mesuré. Dev : 2328 cibles en
  `liquidation` ont une procédure antérieure à 2024, 500 antérieure à 2020 ; 462 cibles n'ont pas
  de score. Cause : requalification seulement si le SIREN revient dans le scan, ou par deux routes
  qu'aucun écran n'appelle (Q5).
  `echo "SELECT health_status, COUNT(*), SUM(procedure_date < '2024-01-01'), SUM(procedure_date < '2020-01-01'), SUM(NOT EXISTS (SELECT 1 FROM opportunity_scores o WHERE o.company_id = companies.id)) FROM companies WHERE is_target = 1 AND deleted_at IS NULL GROUP BY 1;" | $DB` (dev, 17:22 UTC ; mesure CO3)
  ```
  collective_procedure 1030 38 18 44 · judicial_recovery 14297 154 81 304 · liquidation 29495 2328 500 114
  ```
- (4) **Adresse, code postal et ville effacés par W1.** Dev : 870 lignes au statut INSEE `O`/`P`
  (W1 a écrit en dernier), toutes sans adresse, code postal ni ville, dont 789 cibles ; 847
  avaient un succès Annuaire antérieur à leur dernière synchronisation, 23 n'en ont jamais eu.
  Les 239252 lignes au statut `active` ou `closed` ont toutes un succès Annuaire et aucune n'a
  d'adresse vide. Prod : 2814 lignes sans adresse, 3010 sans code postal, 49331 sans ville
  (relevé) ; part due à W1 non mesurée (CO1). Cause : W1 écrit ces colonnes à `NULL` (Q3) et
  l'Annuaire ne repasse pas (Q5). (Corrigé par la prod : le 2026-10-24, 1427 lignes au statut
  INSEE, toutes sans adresse, code postal ni ville, dont 729 cibles ; 949 au moins avaient un
  succès Annuaire antérieur à leur dernière synchronisation, minimum car `logs:purge` a pu en
  effacer la trace ; 1631 lignes sans code postal et 4562 sans ville en tout ; CO1.)
  Écart A/B tranché : 870 (A) compte toutes les lignes au statut INSEE ; 847 (B) celles qui
  avaient un succès Annuaire antérieur ; les 23 restantes n'ont jamais été enrichies.
  `echo "SELECT c.source, c.status IN ('O','P'), COUNT(*), SUM(c.is_target), SUM(c.address IS NULL OR c.address = ''), SUM(c.postal_code IS NULL OR c.postal_code = ''), SUM(c.city IS NULL OR c.city = ''), SUM(l.d IS NOT NULL), SUM(l.d < c.last_synced_at) FROM companies c LEFT JOIN (SELECT company_id, MAX(created_at) d FROM enrichment_logs WHERE source_type = 'annuaire' AND status = 'success' GROUP BY company_id) l ON l.company_id = c.id WHERE c.deleted_at IS NULL GROUP BY 1, 2;" | $DB` (dev, 15:54 UTC)
  ```
  bodacc      NULL     1   1   1   1   1     0  NULL
  bodacc      0    57103 43807 0  33  28 57103     0
  bodacc      1      765 707 765 765 765   742   742
  bodacc_sync NULL    13   0   2   2  13     8     0
  bodacc_sync 0   182149 225   0 153 300 182149    0
  bodacc_sync 1      105  82 105 105 105   105   105
  ```
- (5) **`effectifs = 0` mêle « aucun salarié » et « non renseigné ».** Dev : 152455 lignes sur
  240136 (EN1). (Titre corrigé après relecture, erreur 2 : l'ancien, « ne dit pas « aucun
  salarié » », contredisait les chiffres qui suivent.)
  Causes : colonne `NOT NULL DEFAULT 0` ; W3 ne l'écrit pas ; W1 rend 0 pour `NN`, `00` ou une
  tranche absente ; W6 rend 0 pour un non-employeur ou une tranche inconnue. Parmi les non-cibles
  à 0, 120447 ont la tranche `NN` ou `00` dans `bodacc_scan`, 108 une tranche salariée ; parmi
  les cibles à 0, 2047 et 50. Renvoi : #195.
  `echo "SELECT c.is_target, COUNT(*), SUM(EXISTS (SELECT 1 FROM enrichment_logs l WHERE l.company_id = c.id AND l.source_type = 'annuaire' AND l.status = 'success')), SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif IN ('NN', '00'))), SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif REGEXP '^(0[1-3]|[1-5][0-9])\$')) FROM companies c WHERE c.deleted_at IS NULL AND c.effectifs = 0 GROUP BY 1;" | $DB` (dev, 15:55 UTC)
  ```
  0	128990	128983	120447	108
  1	23465	23457	2047	50
  ```
  Nuance après relecture (erreur 2) : 0 mêle « aucun salarié » (tranche INSEE `NN`, unité non
  employeuse, ou `00`), que W1 et W6 écrivent, et « non renseigné » (défaut de la colonne, que W3
  n'écrit pas ; tranche inconnue de l'Annuaire). Sur les 20000 dernières réponses INSEE gardées en
  dev, 14985 (74.9 %) portent la tranche `NN` et 135 la tranche `00`. La ligne « Pièges » de
  `CLAUDE.md` dit que 0 « veut dire « non renseigné » … pas « aucun salarié » » : c'est vrai du
  défaut de la colonne, pas de toutes ses valeurs ; ces mesures la nuancent (décision de
  l'utilisateur du 2026-10-24 : la nuance va dans la fiche et ici, `CLAUDE.md` reste inchangé).
  (Corrigé par la prod : le 2026-10-24 à 13:17 Paris, sur 240568 lignes à 0, 193521 (80.4 %) ont
  une tranche SIRENE `NN` ou `00` dans `bodacc_scan`, 10676 (4.4 %) une tranche salariée, où 0 est
  faux, et 36385 (15.1 %) aucune tranche connue ; sur les 25414 cibles à 0 : 3419, 105 et 21890,
  soit un sens inconnu pour 86.1 % des cibles ; EF1 de la section « relecture ».)
  `echo "SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '\$.uniteLegale.trancheEffectifsUniteLegale')), '<absente>'), COUNT(*) FROM (SELECT sirene_raw FROM bodacc_scan WHERE sirene_raw IS NOT NULL AND JSON_VALID(sirene_raw) AND JSON_EXTRACT(sirene_raw, '\$.uniteLegale') IS NOT NULL ORDER BY id DESC LIMIT 20000) x GROUP BY 1 ORDER BY 2 DESC;" | $DB` (dev, 2026-10-24 11:22 UTC) ;
  `grep -n -A1 "effectifs = 0" CLAUDE.md`
  ```
  NN 14985 · 01 1104 · 02 785 · 12 774 · 11 706 · 03 614 · 21 352 · 22 246 · 00 135 · 32 115 · 41 66 · 31 53 · 42 41 · 51 19 · 53 3 · 52 2   (aucune absente)
  114:- `companies.effectifs = 0` veut dire « non renseigné » (colonne `NOT NULL DEFAULT 0`), pas « aucun
  115-  salarié ». Plafond de vraisemblance : `TrancheEffectif::maxPlausible()`.
  ```
  Un filtre « effectifs au plus » posé seul garde les lignes à 0, donc les effectifs inconnus,
  dans `getPaginatedCompanies` (`/entreprise`) et `buildOpportunityQuery` (Opportunités, carte) ;
  le plafond de 10000 qui suit n'écarte que les valeurs trop grandes, alors que le commentaire
  voisin dit qu'une borne exclut aussi les inconnues. Les tranches du filtre de la carte partent
  toutes de 1 ; la page Entreprises envoie deux bornes libres (A et B concordent, #195).
  `grep -n -A1 "'effectifs_max'))" app/Repository/CompanyRepository.php` ; `sed -n '322,323p;329,330p' app/Repository/CompanyRepository.php` ; `grep -n "min: 1, max: 9" resources/js/pages/Carte.tsx` ; `sed -n '105,106p' resources/js/pages/Entreprises.tsx`
  ```
  209: if ($this->hasValidNumericFilter($filters, 'effectifs_max')) {   210- $query->where('effectifs', '<=', $filters['effectifs_max']);
  319: (même chose dans buildOpportunityQuery)   320- $query->where('effectifs', '<=', $filters['effectifs_max']);
  322 // ⚠️ Plafond de plausibilité : une borne posée exclut aussi les valeurs corrompues, au même   323 //    titre que les inconnues (`0`).
  329 || $this->hasValidNumericFilter($filters, 'effectifs_max')) {   330 $query->where('effectifs', '<=', TrancheEffectif::maxPlausible());
  154:    { value: '1-9', label: '1 à 9 salariés', min: 1, max: 9 },
  105 effectifs_min: filters.effectifs_min || undefined,   106 effectifs_max: filters.effectifs_max || undefined,
  ```
- (6) **Code de tranche INSEE converti en entier** (W1). Dev : 12 vaut un code (« 20 à 49 ») ou la
  valeur approchée de « 10 à 19 » : sur 11328 lignes à 12, 9253 ont la tranche `11` dans
  `bodacc_scan`, 34 la tranche `12`. 1 vaut le code `01` ou sa valeur approchée, de même sens.
  697 lignes à 2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52 ou 53 : code probable, pas certain (Q7). Chez les 847 entreprises
  resynchronisées après l'Annuaire (4), aucune valeur approchée ne reste : W1 a réécrit 0, 1 ou
  12, ou un code (252). `TrancheEffectif` annonce 240 lignes (Q6). Renvoi : #195.
  `echo "SELECT c.effectifs, COUNT(*), SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif = '01')), SUM(EXISTS (… = '11')), SUM(EXISTS (… = '12')) FROM companies c WHERE c.deleted_at IS NULL AND c.effectifs IN (1, 12) GROUP BY 1;" | $DB` ;
  `echo "SELECT c.source, (c.last_synced_at > a.d), COUNT(*), SUM(c.effectifs IN (5,7,35,75,150,300,375,750,1500,3500,7500,10000)), SUM(c.effectifs IN (1, 12)), SUM(c.effectifs = 0), SUM(c.effectifs IN (2,3,11,21,22,31,32,41,42,51,52,53)) FROM companies c JOIN (SELECT company_id, MAX(created_at) d FROM enrichment_logs WHERE source_type = 'annuaire' AND status = 'success' GROUP BY company_id) a ON a.company_id = c.id WHERE c.deleted_at IS NULL GROUP BY 1, 2;" | $DB` (dev, 15:55 et 17:42 UTC)
  ```
  12	11328	2	9253	34
  1	27979	19241	1	0
  bodacc 0 57102 11031 11645 33206 435 · bodacc 1 742 0 148 382 212 · bodacc_sync 0 182157 35860 27482 118815 0 · bodacc_sync 1 105 0 28 37 40
  ```
- (7) **Colonnes hors de leur sens** (dev, Q2) : `activity` vaut un nom de nomenclature sur 45674
  lignes et un code NAF sur 12507 ; `status` vaut `O`/`P` sur 870 lignes ; `legal_form` est un
  code sur 239724 lignes, un libellé sur 383 ; `ape_label` n'est rempli que sur 383 (379 en prod).
  Causes : correspondance INSEE de W1, ancien Annuaire (Q6), Pappers seul pour les libellés.
- (8) **Noms vides** : 31417 en prod (relevé : `name` 379726 sur 411143), 3 en dev, toutes
  `bodacc_sync`. Cause prouvée en dev : `INSERT IGNORE` de W3 avec une raison sociale nulle ou
  vide (Q3). En prod, supposé : même cause, `raison_sociale` n'étant renseignée que sur 526736
  des 1497024 lignes de `bodacc_scan` ; répartition par source non mesurée (CO1). (Corrigé par
  la prod : le 2026-10-24, 1929 noms vides seulement, dont 1926 `bodacc_sync_cession` et 3
  `bodacc_sync`, aucun `bodacc` : la cause W3 est confirmée par la source. Les 31417 du
  2026-10-20 ont presque tous été remplis en quatre jours ; supposé : par l'Annuaire, qui écrit
  `name` et a tourné jusqu'au 2026-10-23 à 10:33 UTC ; CO1, JL1b, EN6 de la dernière section.)
  `grep -E '^bodacc_scan\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"(lignes|raison_sociale)":[0-9]+'`
  ```
  "lignes":1497024
  "raison_sociale":526736
  ```
- (9) **Valeurs non diffusibles de SIRENE stockées telles quelles** (dev) : 6149 codes postaux
  `[NON-DIFFUSIBLE]` et 29 `[ND]`, dont 379 cibles ; 6190 lignes dont le code postal ne commence
  pas par deux chiffres, soit 10 pseudo-départements ; 6178 adresses et 5137 noms non
  diffusibles. Écart A/B tranché : 6149 (A) compte `[NON-DIFFUSIBLE]` exact, 6228 (texte de B) les
  codes postaux hors 5 chiffres, 6190 (sortie de B) les préfixes non numériques.
  `echo "SELECT COUNT(*), SUM(postal_code = '[NON-DIFFUSIBLE]'), SUM(postal_code = '[ND]'), SUM(postal_code IS NOT NULL AND postal_code <> '' AND postal_code NOT REGEXP '^[0-9]{5}\$'), SUM(postal_code IS NOT NULL AND SUBSTRING(postal_code, 1, 2) NOT REGEXP '^[0-9]{2}\$'), COUNT(DISTINCT IF(postal_code IS NOT NULL AND SUBSTRING(postal_code, 1, 2) NOT REGEXP '^[0-9]{2}\$', SUBSTRING(postal_code, 1, 2), NULL)), SUM(address LIKE '%NON-DIFFUSIBLE%' OR address LIKE '%[ND]%'), SUM(name LIKE '%NON-DIFFUSIBLE%' OR name LIKE '%[ND]%'), SUM(postal_code = '[NON-DIFFUSIBLE]' AND is_target = 1), SUM(postal_code LIKE '97%' OR postal_code LIKE '98%'), SUM((postal_code LIKE '97%' OR postal_code LIKE '98%') AND is_target = 1), SUM(postal_code LIKE '20%') FROM companies WHERE deleted_at IS NULL;" | $DB` (dev, 15:57 UTC)
  ```
  240136	6149	29	6228	6190	10	6178	5137	379	8857	1334	1477
  ```
- (10) **Outre-mer** : 8857 lignes en 97 et 98, dont 1334 cibles, ramenées à deux départements
  par `getDistinctDepartments`, `getTopRegions` et `getGeographicData` (Q4) ; Corse (`20`) : 1477
  lignes (dev, sortie du (9)). Renvoi : #192.
- (11) **Dates de création** : dev, 833 lignes au 1900-01-01 (96 `bodacc`, 737 `bodacc_sync`) et 1
  dans le futur ; prod, du 1900-01-01 au 2026-12-15 (EN2, Q7). (Corrigé par la prod : le
  2026-10-24, 1154 lignes au 1900-01-01, dont 311 `bodacc_sync_cession`, 2 dans le futur et 456
  sans date ; EN2.) Écrites sans contrôle par W1, W3,
  W6 et W7. Supposé : valeur de SIRENE pour une date inconnue, ou date à venir ; les mêmes bornes
  sont dans `bodacc_scan.date_creation_entreprise` en prod.
  `grep -E '^bodacc_scan\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"date_creation_entreprise":\[[^]]*\]'`
  ```
  "date_creation_entreprise":["1900-01-01","2026-12-15"]
  ```
- (12) **`nb_etablissements` plafonné à 255** par W6 et `inpi:import-formalites` : 43 lignes à 255
  en dev, et une seule au-dessus (1470), que seul W8, sans plafond, peut écrire.
  `echo "SELECT SUM(nb_etablissements = 255), SUM(nb_etablissements > 255), MAX(nb_etablissements) FROM companies WHERE deleted_at IS NULL;" | $DB` (dev, 15:57 UTC)
  ```
  43	1	1470
  ```
- (13) **Score figé** : 16007 scores de dev antérieurs à la dernière synchronisation (Q5) ; 23010
  des 23254 entreprises scorées à `effectifs = 0` ont la note de taille de 5 points « Aucun
  employé ». Renvoi : #196, #195.
  `echo "SELECT c.effectifs = 0, COUNT(*), SUM(JSON_EXTRACT(o.criteria_details, '\$.\"Taille de l''entreprise\".score') = 5) FROM opportunity_scores o JOIN companies c ON c.id = o.company_id WHERE c.deleted_at IS NULL GROUP BY 1;" | $DB` (dev, 15:57 UTC)
  ```
  1	23254	23010
  0	21106	233
  ```
- (14) **Géocodage** : 36417 lignes géocodées sur 411143 en prod (8,9 %) ; 37552 sur 240136 en dev,
  201632 à géocoder. Cause : 500 entreprises par jour, dont les échecs, toujours en tête (W11).
  `echo "SELECT COUNT(*), SUM(latitude IS NOT NULL), SUM(latitude IS NULL AND address IS NOT NULL AND address <> '' AND postal_code IS NOT NULL AND postal_code <> '') FROM companies WHERE deleted_at IS NULL;" | $DB` (dev, 15:57 UTC)
  ```
  240136	37552	201632
  ```
  (Corrigé par la prod : le 2026-10-24, 25984 des 48506 cibles sont géocodées et 22522 (46.4 %)
  n'ont pas de point ; 1849 des 116424 vendeurs le sont (1.6 %) ; GE1, GE1b de la section
  « relecture ».) Les cartes ne placent que les cibles (carte d'accueil), les entreprises scorées
  (Analytics) et les vendeurs (module Vendeur) : ce sont ces parts qui comptent, pas les 91 % de
  toutes les lignes (relecture, erreur 4).
  `sed -n '376,387p' app/Repository/AnalyticsRepository.php` ; `sed -n '1497,1512p' app/Repository/VendeurRepository.php`
  ```
  $query->where('companies.is_target', true)   (carte d'accueil, couche Reprises)   …   $query->whereHas('opportunityScore');   (page Analytics)
  ->join('vendeur_potentiels AS vp', … ->where('vp.is_patrimonial', 0);   ->whereNotNull('c.latitude')   (carte des vendeurs)
  ```
- (15) **`last_synced_at` des lignes `bodacc_sync`** : W3 y écrit la date d'insertion. 181937 lignes
  n'ont jamais été synchronisées par W1 (`activity` nulle, dernière « synchronisation » au plus
  tard le 2026-05-26 à 13:35:49 UTC) ; la fiche l'affiche pourtant comme « Dernière
  synchronisation » (Q4). En prod, le même code écrit aussi la date d'insertion sur les 165646
  lignes `bodacc_sync_cession` (déduit du code, Q3 W3 ; non mesuré ; relecture, erreur 12).
  `echo "SELECT source, COUNT(*), MAX(last_synced_at) FROM companies WHERE deleted_at IS NULL AND activity IS NULL GROUP BY 1;" | $DB` (dev, 17:39 UTC)
  ```
  bodacc 1 2026-10-22 09:03:45 · bodacc_sync 181937 2026-05-26 13:35:49
  ```
- (16) **Défauts latents, sans effet tant qu'aucune ligne n'est retirée** (prod : 0) : ré-ajouter
  un SIREN retiré donne une erreur 500 (W4, #192) ; `companies:purge` effacerait ensuite, par
  cascade, annonces et comptes ; trois lectures n'excluent pas les lignes retirées (Q4), et le
  total que `bodacc:sync-vendeurs` affiche en fin de passe les compte (Q4 ; versé depuis
  `AMELIORATIONS.md` le 2026-10-24, puis retiré de ce fichier).
- (17) **Colonnes `listing_*`** : 28 lignes en prod, aucun lecteur (Q4).

## Q9 — Conséquences

- **Fiche `/entreprise/{siren}`** : « Activité » affiche `NAFRev2` (45609 lignes de dev) ou un code
  NAF ; « Statut » affiche `O`, `P`, `active` ou `closed` ; « Effectifs » affiche 0 pour un effectif
  inconnu et 12 pour une entreprise de 20 à 49 salariés ; l'adresse disparaît après une
  resynchronisation (Q8 (4)) ; la date de création peut être le 01/01/1900 ; nom et adresse non
  diffusibles s'affichent bruts ; « Dernière synchronisation » d'une ligne `bodacc_sync` est sa
  date d'insertion. Un SIREN inconnu de l'INSEE ouvre la fiche « N/A » (Q8 (1), supposé).
- **`inpi_raw` envoyé au navigateur** (défaut de sécurité) : la prop `company` de la fiche, chaque
  ligne de `GET /api/companies` (mode « Toutes les entreprises ») et de `GET /api/opportunites`
  (mode « Opportunités » de `/entreprise` et page `/opportunites`, la liste des cibles ; ajoutée
  après relecture, erreur 1), et la réponse de `POST /companies/search` portent `inpi_raw` entier, qu'aucun composant ne lit (Q2, Q4). Au premier
  affichage, les props sont écrites dans l'attribut `data-page` de la page HTML (pas de rendu
  serveur) ; ensuite, en JSON. Réservé aux comptes connectés (`auth`, inscription désactivée). En
  dev : 2882 lignes, dont 2483 cibles ; 12457 octets en moyenne, 6802591 au plus, 4 au-dessus de
  100 Ko ; 2645 portent des dates de naissance de personnes (dirigeants, représentants, repreneurs,
  entrepreneurs, conjoints) : 3579 dates, toutes au mois près (`AAAA-MM`) ; 2696 portent des noms
  de personnes, 2634 une commune de domicile. Prod : 2468 lignes (relevé) ; tailles et dates non
  mesurées (CO6). (Corrigé par la prod : le 2026-10-24, 2468 lignes, dont 2458 cibles ; 12913
  octets en moyenne, 6802591 au plus ; 2268 portent 3118 dates de naissance, toutes au mois
  près ; 2319 des noms de personnes, 2257 une commune de domicile ; CO6.) Les tailles sont celles du texte JSON rendu par MySQL ; la page les encode
  autrement (échappements de PHP, `&quot;` dans l'attribut), écart non mesuré.
  `echo "SELECT COUNT(*), SUM(is_target), ROUND(AVG(LENGTH(inpi_raw))), MAX(LENGTH(inpi_raw)), SUM(LENGTH(inpi_raw) > 100000), SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '\$**.dateDeNaissance') IS NOT NULL), SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '\$**.descriptionPersonne.nom') IS NOT NULL), SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '\$**.adresseDomicile.commune') IS NOT NULL) FROM companies WHERE inpi_raw IS NOT NULL AND deleted_at IS NULL;" | $DB` (mesure CO6, dev, 17:22 UTC) ;
  `echo "SELECT SUM(j.d REGEXP '^[0-9]{4}-[0-9]{2}\$'), SUM(j.d NOT REGEXP '^[0-9]{4}-[0-9]{2}\$') FROM companies c, JSON_TABLE(JSON_EXTRACT(c.inpi_raw, '\$**.dateDeNaissance'), '\$[*]' COLUMNS (d VARCHAR(40) PATH '\$')) j WHERE c.inpi_raw IS NOT NULL AND JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '\$**.dateDeNaissance') IS NOT NULL;" | $DB` (dev, 17:45 UTC) ;
  types de chemins : `JSON_TABLE(JSON_SEARCH(c.inpi_raw, 'all', '%', NULL, '\$**.dateDeNaissance'), …)`, indices remplacés par `[*]`, sans valeur (dev, 17:45 UTC) ;
  `sed -n '118,121p' app/Http/Controllers/Company/CompanyController.php` (Q4) ; `sed -n '158p' app/Http/Controllers/Company/CompanyController.php` ;
  `grep -n -E "@inertia\b" resources/views/app.blade.php` ; `grep -n "data-page" vendor/inertiajs/inertia-laravel/src/Directive.php` ; `grep -n "'enabled'" config/inertia.php`
  ```
  2882	2483	12457	6802591	4	2645	2696	2634
  3579	0
  $.personneMorale.composition.pouvoirs[*].individu.descriptionPersonne.dateDeNaissance
  $.personneMorale.composition.pouvoirs[*].representant.descriptionPersonne.dateDeNaissance
  $.personneMorale.detailCessationEntreprise.repreneurs[*].individu.descriptionPersonne.dateDeNaissance
  $.personnePhysique.identite.entrepreneur.descriptionPersonne.dateDeNaissance
  $.personnePhysique.identite.entrepreneur.conjoint.descriptionPersonne.dateDeNaissance
  $.personneMorale.composition.pouvoirs[*].individu.conjoint.descriptionPersonne.dateDeNaissance
  $.personnePhysique.composition.pouvoirs[*].individu.descriptionPersonne.dateDeNaissance
  158 return $this->apiSuccess(['data' => $company]);
  29:    @inertia
  27:                ?><div id="'.$id.'" data-page="{{ json_encode($page) }}"></div><?php
  19:        'enabled' => false,
  ```
- **`POST /companies/{siren}/sync`** (défaut de sécurité, déjà dans #202) : tout compte connecté
  peut mettre en file, sans limite, des synchronisations sur une valeur quelconque. Prouvé : ni
  validation, ni limite, CSRF et `auth` en place, chaque appel fait un appel INSEE et un appel
  BODACC (Q3). Supposé : effet d'une valeur mal formée (annonces rangées chez l'entreprise au
  SIREN vide) et consommation de la limite INSEE par adresse IP, partagée avec les crons
  (`CLAUDE.md`, Pièges).
- **Liste « Toutes les entreprises »** de `/entreprise` : son bouton d'export mène à une route
  absente (404) depuis le 2025-12-13 (`433f552`, Q4).
  `git log --format='%h %ad' --date=short -S'api/companies/export' -- resources/js`
  ```
  433f552 2025-12-13
  ```
- **Carte d'accueil** : les fausses cibles (Q8 (2)) et l'entreprise `N/A` sont comptées et listées ;
  une cible sans code postal sort des cercles (dev : 822 cibles, dont 789 au statut INSEE, et
  parmi elles 769 effacées par W1 après un succès Annuaire, sortie de CO1) et ne se géocode plus ; les codes postaux non diffusibles donnent un pseudo-département `[N`, que les
  cartes ignorent ; colonne « Forme juridique » vide presque partout (code masqué, 383 libellés en
  dev) ; filtre « Effectifs » : 0 n'entre dans aucune tranche, un code de tranche tombe dans la
  mauvaise (12, « 20 à 49 », dans « 10 à 19 » ; 21 à 42, 50 à 1999 salariés, dans « 20 à 49 » ;
  51 à 53, 2000 et plus, dans « 50 à 99 »).
  `sed -n '154,159p' resources/js/pages/Carte.tsx` ; `echo "SELECT SUM(is_target = 1 AND (postal_code IS NULL OR postal_code = '')), SUM(is_target = 1 AND (postal_code IS NULL OR postal_code = '') AND status IN ('O','P')) FROM companies WHERE deleted_at IS NULL;" | $DB` (dev, 17:39 UTC)
  ```
  154 '1-9' min 1 max 9 · 155 '10-19' · 156 '20-49' · 157 '50-99' · 158 '100-249' · 159 '250+' min 250 max null
  822	789
  ```
- **Opportunités et export CSV** : fausse cible listée et scorée ; `N/A` avec un score `good` ;
  « Activité » de l'export vide hors Pappers (383 lignes de dev, 379 en prod) ; « Effectifs » à 0
  ou au code ; « Données Pappers » à « Oui » pour un compte DataInfogreffe ou INPI ; « Date
  Création » au 1900-01-01.
- **Tableau de bord** : « total entreprises » ne compte que `source = 'bodacc'` (57869 des 240136
  lignes de dev). **Admin** : « Données financières (Pappers) » compte toutes les sources ;
  **Opportunités** : « avec données financières » ne compte que Pappers.
- **Score et valorisation** : un effectif inconnu est noté « Aucun employé » (5 points sur 20) ;
  le code 12 (20 à 49 salariés) est noté « Sweet spot (10-20) », 20 points ; la valorisation par
  effectif multiplie le code (53 pour « 10000 et plus ») par le prix par salarié ; le score ne suit
  ni une resynchronisation ni un changement d'effectif.
- **Analytics et filtres départementaux** : outre-mer regroupé, pseudo-départements non
  numériques (Q8 (9), (10)).
- **Module Vendeur** : `vendeur_potentiels` recopie la ville effacée (seule source de la ville) et
  les codes de tranche ; en prod, copie arrêtée au 2026-09-03 (Q5).
- **Mes données** : le badge « Annuaire » s'éteint quand W1 efface la ville.

## Mesures de prod manquantes

Toutes regroupées le 2026-10-22 dans `database/audit/complement-entreprises.sql`, lancée en prod
en une fois (sortie : `database/audit/complement-entreprises-prod.txt`). (Corrigé par la prod :
lancée le 2026-10-24 de 11:52:55 à 11:54:47 Paris ; lecture dans la section « Mesures de
production du 2026-10-24 ».)

Ni le relevé du 2026-10-20, ni `complement-entreprises.sql` (EN1 à EN3 pour cette table) ne les
donnent. Lecture seule, aucune valeur de texte des données en sortie : comptes, dates,
identifiants, et les codes fixés par l'application (`source`, `health_status`, `level`).
Testées sur dev le 2026-10-22 à 17:22 UTC (240136 entreprises, 447837 journaux, 44360 scores).
Durées de dev mesurées depuis le shell, lancement du client compris. En prod, mêmes créneaux que
`complement-entreprises.sql` : un jour de semaine autre que le lundi, entre 09:00 et 10:45 Paris.
Chaque requête est précédée de `SET SESSION TRANSACTION READ ONLY;`.

- **CO1 — une passe sur la table, par source et cible** (Q8 (4), (6) à (10), (12), Q9) : lignes au
  statut INSEE et sans adresse, code postal ou ville, et parmi elles celles qui avaient un succès
  Annuaire antérieur ; codes de tranche probables au statut INSEE ; noms vides, valeurs non
  diffusibles, outre-mer, `activity`, `legal_form` hors sens, plafond 255. Coût : lit toute la
  table (260 Mo en prod) ; le journal est lu par l'index `(company_id, source_type)`, pour les
  seules lignes au statut INSEE (supposé : MySQL arrête un `AND` au premier terme faux ; au pire,
  une lecture d'index par ligne). En prod, `logs:purge` ne garde au-delà de 30 jours que le dernier
  journal de chaque couple : un succès ancien suivi d'un échec n'y est plus, la colonne
  `statut_insee_annuaire_avant_synchro` peut sous-compter. Dev : 1,06 s.
  ```sql
  SELECT 'CO1' AS mesure, c.source, c.is_target, COUNT(*) AS lignes,
         SUM(c.status IN ('O', 'P')) AS statut_insee,
         SUM(c.status IN ('O', 'P') AND (c.address IS NULL OR c.address = '')) AS statut_insee_sans_adresse,
         SUM(c.status IN ('O', 'P') AND (c.postal_code IS NULL OR c.postal_code = '')) AS statut_insee_sans_cp,
         SUM(c.status IN ('O', 'P') AND (c.city IS NULL OR c.city = '')) AS statut_insee_sans_ville,
         SUM(c.status IN ('O', 'P') AND EXISTS (SELECT 1 FROM enrichment_logs l
                 WHERE l.company_id = c.id AND l.source_type = 'annuaire' AND l.status = 'success'
                   AND l.created_at < c.last_synced_at)) AS statut_insee_annuaire_avant_synchro,
         SUM(c.effectifs IN (2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52, 53) AND c.status IN ('O', 'P')) AS code_tranche_et_statut_insee,
         SUM(c.postal_code IS NULL OR c.postal_code = '') AS sans_cp,
         SUM(c.city IS NULL OR c.city = '') AS sans_ville,
         SUM(c.name = '') AS nom_vide,
         SUM(c.name LIKE '%NON-DIFFUSIBLE%' OR c.name LIKE '%[ND]%') AS nom_non_diffusible,
         SUM(c.postal_code = '[NON-DIFFUSIBLE]') AS cp_non_diffusible,
         SUM(c.postal_code IS NOT NULL AND SUBSTRING(c.postal_code, 1, 2) NOT REGEXP '^[0-9]{2}$') AS cp_prefixe_non_numerique,
         SUM(SUBSTRING(c.postal_code, 1, 2) IN ('97', '98')) AS outre_mer,
         SUM(c.activity IN ('NAFRev2', 'NAFRev1', 'NAF1993', 'NAP')) AS activite_nomenclature,
         SUM(c.activity REGEXP '^[0-9]{2}[.]?[0-9]{2}[A-Z]$') AS activite_code_naf,
         SUM(c.legal_form REGEXP '^[0-9]+$') AS forme_code,
         SUM(c.legal_form IS NOT NULL AND c.legal_form <> '' AND c.legal_form NOT REGEXP '^[0-9]+$') AS forme_libelle,
         SUM(c.nb_etablissements = 255) AS etablissements_255
  FROM companies c
  WHERE c.deleted_at IS NULL
  GROUP BY c.source, c.is_target
  ORDER BY c.source, c.is_target;
  ```
  ```
  CO1  bodacc       0   13354  58  58  58  58  55   7   59   58  0   36   51   52  205   9540  3812  13351    0   2
  CO1  bodacc       1   44515 707 707 707 707 687 215  740  736  0  367  378  407 1324  35804  8695  44111  383   1
  CO1  bodacc_sync  0  181960  23  23  23  23  23   4  178  336  3 4733 5719 5730 7318     23     0 181955    0  39
  CO1  bodacc_sync  1     307  82  82  82  82  82  36   82   82  0    1    1    1   10    307     0    307    0   1
  ```
- **CO2 — entreprise au SIREN vide** (Q8 (1), Q9) : cible, état, score, niveau, valorisation,
  favoris. Coût : lecture par l'index unique `siren`. Dev : 0,18 s.
  ```sql
  SELECT 'CO2' AS mesure, c.id, c.is_target, c.health_status, c.source, c.last_synced_at,
         o.score, o.level, o.calculated_at,
         (SELECT COUNT(*) FROM opportunity_scores o2 WHERE o2.score > o.score) AS scores_au_dessus,
         (SELECT COUNT(*) FROM opportunity_scores) AS scores,
         (SELECT COUNT(*) FROM company_valuations v WHERE v.company_id = c.id) AS valorisations,
         (SELECT COUNT(*) FROM favorites f WHERE f.company_id = c.id) AS favoris
  FROM companies c
  LEFT JOIN opportunity_scores o ON o.company_id = c.id
  WHERE c.siren = '' OR c.siren IS NULL;
  ```
  ```
  CO2  7  1  collective_procedure  bodacc  2026-10-22 09:03:45  70  good  2026-08-20 11:22:01  11959  44360  0  0
  ```
- **CO3 — fraîcheur des cibles** (Q5, Q8 (3)) : par état, cibles qualifiées avant la règle
  « annonce la plus récente » (2026-04-08 18:26:34 UTC), non resynchronisées depuis 6 mois,
  procédure antérieure à 2024 et à 2020, sans score. Coût : lit les cibles (nombre de prod non
  mesuré ; 48043 lignes ont une date de procédure au relevé), score par l'index unique
  `company_id`. Dev : 0,25 s.
  ```sql
  SELECT 'CO3' AS mesure, c.health_status, COUNT(*) AS cibles,
         SUM(c.last_synced_at < '2026-04-08 18:26:34') AS synchro_avant_regle_du_plus_recent,
         SUM(c.last_synced_at < NOW() - INTERVAL 6 MONTH) AS synchro_plus_de_6_mois,
         SUM(c.procedure_date < '2024-01-01') AS procedure_avant_2024,
         SUM(c.procedure_date < '2020-01-01') AS procedure_avant_2020,
         SUM(NOT EXISTS (SELECT 1 FROM opportunity_scores o WHERE o.company_id = c.id)) AS sans_score
  FROM companies c
  WHERE c.is_target = 1 AND c.deleted_at IS NULL
  GROUP BY c.health_status
  ORDER BY c.health_status;
  ```
  ```
  CO3  collective_procedure   1030   530   531   38   18   44
  CO3  judicial_recovery     14297  4391  5615  154   81  304
  CO3  liquidation           29495 26825 27109 2328  500  114
  ```
- **CO4 — cause des fausses cibles en liquidation** (Q8 (2)) : parmi les cibles en `liquidation`
  sans annonce de la famille « Procédures collectives » (le compte d'EN3), celles qui ont une
  annonce rangée `liquidation` de modification, de radiation ou de dépôt des comptes, celles qui
  citent « liquidation amiable », et celles qualifiées avant la règle. Coût : celui d'EN3 (annonces
  de chaque cible par l'index `company_id`, `LIKE` sur `content`). Dev : 0,51 s.
  ```sql
  SELECT 'CO4' AS mesure, COUNT(*) AS cibles_sans_procedure_collective,
         SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.category = 'liquidation'
                     AND a.content LIKE '% | Modifications diverses | %')) AS liquidation_par_modification,
         SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.category = 'liquidation'
                     AND a.content LIKE '% | Radiations | %')) AS liquidation_par_radiation,
         SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id AND a.category = 'liquidation'
                     AND a.content LIKE '% | D_p_ts des comptes | %')) AS liquidation_par_depot,
         SUM(EXISTS (SELECT 1 FROM bodacc_announcements a WHERE a.company_id = c.id
                     AND LOWER(a.content) LIKE '%liquidation amiable%')) AS liquidation_amiable,
         SUM(c.last_synced_at < '2026-04-08 18:26:34') AS synchro_avant_regle_du_plus_recent
  FROM companies c
  WHERE c.is_target = 1 AND c.deleted_at IS NULL AND c.health_status = 'liquidation'
    AND NOT EXISTS (SELECT 1 FROM bodacc_announcements a
                    WHERE a.company_id = c.id AND a.content LIKE '% | Proc_dures collectives | %');
  ```
  ```
  CO4  2660  2134  1152  412  90  1982
  ```
- **CO5 — effets sur le score reprise** (Q8 (13), Q9) : scores à `effectifs = 0`, note de taille
  de 5 points, scores antérieurs à la dernière synchronisation, niveaux `good` et `excellent`.
  Coût : les scores (48044 en prod) joints par clé primaire. `calculated_at` porte peut-être un
  `ON UPDATE CURRENT_TIMESTAMP` (`AMELIORATIONS.md`, `grep -n calculated_at AMELIORATIONS.md`) : il daterait alors la dernière
  mise à jour. Dev : 0,39 s.
  ```sql
  SELECT 'CO5' AS mesure, c.effectifs = 0 AS effectifs_0, COUNT(*) AS scores,
         SUM(JSON_EXTRACT(o.criteria_details, '$."Taille de l''entreprise".score') = 5) AS note_taille_5,
         SUM(o.calculated_at < c.last_synced_at) AS calcul_avant_derniere_synchro,
         SUM(o.level IN ('good', 'excellent')) AS bon_ou_excellent
  FROM opportunity_scores o
  JOIN companies c ON c.id = o.company_id
  WHERE c.deleted_at IS NULL
  GROUP BY effectifs_0
  ORDER BY effectifs_0;
  ```
  ```
  CO5  0  21106    233  8747  13023
  CO5  1  23254  23010  7260   6213
  ```
- **CO6 — `inpi_raw` envoyé au navigateur** (Q9, défaut de sécurité) : lignes, cibles, tailles,
  présence de dates de naissance, de noms de personnes et de communes de domicile, puis longueur
  des dates (7 = mois et année, 10 = date complète). Aucun chemin ni aucune valeur ne sort.
  Coût : les 2468 documents JSON de prod, de taille inconnue. Dev : 1,45 s et 0,58 s.
  ```sql
  SELECT 'CO6' AS mesure, COUNT(*) AS avec_inpi_raw, SUM(is_target) AS cibles,
         ROUND(AVG(LENGTH(inpi_raw))) AS octets_moyens, MAX(LENGTH(inpi_raw)) AS octets_max,
         SUM(LENGTH(inpi_raw) > 100000) AS plus_100_ko, SUM(LENGTH(inpi_raw) > 1000000) AS plus_1_mo,
         SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL) AS avec_date_naissance,
         SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '$**.descriptionPersonne.nom') IS NOT NULL) AS avec_nom_personne,
         SUM(JSON_SEARCH(inpi_raw, 'one', '%', NULL, '$**.adresseDomicile.commune') IS NOT NULL) AS avec_commune_domicile
  FROM companies
  WHERE inpi_raw IS NOT NULL AND deleted_at IS NULL;

  SELECT 'CO6b' AS mesure, CHAR_LENGTH(j.d) AS longueur_date, COUNT(*) AS dates, COUNT(DISTINCT c.id) AS entreprises
  FROM companies c,
       JSON_TABLE(JSON_EXTRACT(c.inpi_raw, '$**.dateDeNaissance'), '$[*]' COLUMNS (d VARCHAR(40) PATH '$')) j
  WHERE c.inpi_raw IS NOT NULL AND c.deleted_at IS NULL
    AND JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL
  GROUP BY longueur_date
  ORDER BY longueur_date;
  ```
  ```
  CO6   2882  2483  12457  6802591  4  1  2645  2696  2634
  CO6b  7  3579  2645
  ```

## Mesures de production du 2026-10-24

Mesures EN1 à EN3 et CO1 à CO6 de `database/audit/complement-entreprises.sql`, en lecture seule,
lancée en prod le 2026-10-24 (un samedi) de 11:52:55 à 11:54:47 Paris. Sortie :
`database/audit/complement-entreprises-prod.txt` (`$P`, commit `4f14114`). Les mesures CO y sont
celles de la section précédente, sans changement ; la colonne d'EN1 s'appelle
`code_tranche_probable`. Le scan BODACC de 11:00 Paris pouvait encore tourner : ses passages
durent jusqu'à 61 min depuis le 2026-08-18 (fiche `scan_histories`, M2), la mesure a commencé
52 min après son départ, un samedi, hors du créneau de son en-tête (jour de semaine, 09:00 à
10:45 Paris), et l'entreprise au SIREN vide a été resynchronisée à 11:11:39 Paris (CO2). Effet
borné aux quelques centaines d'entreprises d'un passage (supposé : 766 SIREN par passage en
moyenne en octobre, M3). Aucun autre cron n'écrivait la table. (Corrigé après relecture,
erreur 16 : « venait de finir » n'était pas établi.)
`sed -n '3,5p;16p' database/audit/complement-scan-prod.txt` ; `sed -n 28p database/audit/complement-entreprises.sql`
```
avant_restauration	lignes	debut_egal_maj	debut_apres_1_min	ecart_max_min
0	64	64	60	61
2026-10	20	20	0	19	1	0	0	766	0
-- La lancer un jour de semaine autre que le lundi, entre 09:00 et 10:45 (heure de Paris) : hors du
``` Dev : mesures de la fusion du 2026-10-22 (corps, Q7 et Q8).

- Volume : 411576 lignes non retirées le 2026-10-24, contre 411143 au relevé du 2026-10-20
  (433 de plus), dont 48506 cibles (11.8 %). Sources : 63663 `bodacc`, 182267 `bodacc_sync`,
  165646 `bodacc_sync_cession`, aucune `manual`. La dev n'a aucune `bodacc_sync_cession` : la
  passe des cessions de W3 n'a tourné qu'en prod (corrigé en Q3 et Q6). Les 182267 `bodacc_sync`
  ont en prod les mêmes agrégats qu'en dev (supposé : mêmes lignes, seuls les agrégats sont
  comparés).
  `awk -F'\t' '$1=="EN1"{s+=$3; if($2==1) c=$3} END{print s, c}' $P` ; `sed -n '4,7p' $P`
  ```
  411576 48506
  mesure	source	lignes	sans_date	au_1900_01_01	avant_1900_01_02	dans_le_futur	plus_ancienne_hors_1900	plus_recente
  EN2	bodacc	63663	5	106	106	1	1945-05-28	2026-11-01
  EN2	bodacc_sync	182267	1	737	737	0	1900-07-01	2026-04-06
  EN2	bodacc_sync_cession	165646	450	311	311	1	1900-01-02	2026-12-15
  ```
- EN1, effectifs : 241127 lignes à 0 (58.6 %), dont 25413 cibles (52.4 % des cibles) ; 3050 codes
  de tranche probables, dont 674 de cibles ; 73723 valeurs ambiguës 1 ou 12 ; 84525 valeurs
  approchées seulement ; aucune au-dessus de 10000, aucune négative. Dev : 152455 à 0 sur 240136
  (63.5 %), 697 codes probables. Les codes probables ne sont pas tous des codes (Q7) : CO1 en
  isole 283 au statut INSEE, donc écrits en dernier par W1.
  `sed -n '1,3p' $P`
  ```
  mesure	is_target	lignes	effectifs_0	code_tranche_probable	ambigu_1_ou_12	valeur_approchee_seulement	au_dessus_plafond	negatifs
  EN1	0	363070	215714	2376	63109	73669	0	0
  EN1	1	48506	25413	674	10614	10856	0	0
  ```
- EN2, dates de création : 1154 lignes au 1900-01-01 (106 `bodacc`, 737 `bodacc_sync`, 311
  `bodacc_sync_cession`) ; 2 dans le futur, au plus tard le 2026-11-01 (`bodacc`) et le
  2026-12-15 (`bodacc_sync_cession`) ; 456 sans date, dont 450 `bodacc_sync_cession`. Dev : 833
  au 1900-01-01, 1 dans le futur. Sortie ci-dessus.
- EN3, cibles sans procédure collective : 3038 des 48506 cibles (6.3 %) n'ont aucune annonce de la
  famille « Procédures collectives » : 2881 des 31087 en `liquidation` (9.3 %), 145
  `collective_procedure`, 12 `judicial_recovery`. 1051 d'entre elles ont leur SIREN cité par une
  procédure rangée chez l'entreprise au SIREN vide. En tout, 15804 cibles (32.6 %) ont leur SIREN
  cité par une telle procédure ; la procédure manque à la fiche quand elle n'est que chez
  l'entreprise au SIREN vide (331 SIREN de cibles, AJ1 du 2026-10-20 dans `$PA`). Dev : 2793 sans
  procédure, 13487 citées.
  `sed -n '8,11p' $P` ; `awk -F'\t' '$1=="EN3"{a+=$3; b+=$4; c+=$5; d+=$6} END{print a, b, c, d}' $P` ; `grep -E '^AJ1\s' $PA`
  ```
  mesure	health_status	cibles	sans_procedure_collective	dont_siren_cite_chez_siren_vide	siren_cite_chez_siren_vide
  EN3	collective_procedure	1230	145	55	356
  EN3	judicial_recovery	16189	12	3	9419
  EN3	liquidation	31087	2881	993	6029
  48506 3038 1051 15804
  AJ1	entreprise_presente_cible	359	331
  ```
- CO1, une passe sur la table (sommes par colonne, puis la part des cibles) :
  - 1427 lignes au statut INSEE `O`/`P`, toutes sans adresse, code postal ni ville, dont 729
    cibles (dev : 870 et 789). 949 avaient un succès Annuaire antérieur à leur dernière
    synchronisation, dont 280 cibles (dev : 847). C'est un minimum : `logs:purge` supprime les
    journaux de plus de 30 jours, sauf le dernier de chaque couple (entreprise, source) ; un
    succès ancien suivi d'un échec a donc pu disparaître. Les 478 autres n'ont pas de succès au
    journal : jamais enrichies, ou trace purgée, non départagé. 729 cibles restent effacées le
    samedi 2026-10-24, six jours après le créneau du dimanche 2026-10-18 à 23:00 Paris ; ce
    passage n'est pas vérifié (`enrich:annuaire` n'a fini en succès que 17 fois depuis le
    2026-08-17, JL1b), et ces cibles ont pu être resynchronisées depuis (non départagé).
  - 283 codes de tranche probables au statut INSEE, dont 232 de cibles.
  - 1631 lignes sans code postal, dont 762 cibles, absentes des cercles de la carte ; 4562 sans
    ville, dont 759 cibles.
  - 1929 noms vides : 1926 `bodacc_sync_cession`, 3 `bodacc_sync`, aucun `bodacc`, aucune cible.
    6301 noms non diffusibles, dont 406 de cibles.
  - 7619 codes postaux `[NON-DIFFUSIBLE]`, dont 428 de cibles ; 7660 codes postaux qui ne
    commencent pas par deux chiffres.
  - 10844 lignes en outre-mer (97 et 98), dont 1486 cibles.
  - `activity` : 52103 noms de nomenclature, 12436 codes NAF ; `legal_form` : 410312 codes, 377
    libellés, tous de cibles `bodacc`. `ape_label` n'est pas dans CO1 (379 au relevé).
  - 108 lignes à 255 établissements.
  `sed -n '84,90p' $P` ; `awk -F'\t' 'NR==84{for(i=1;i<=NF;i++) h[i]=$i} $1=="CO1"{for(i=4;i<=NF;i++){s[i]+=$i; if($3==1) c[i]+=$i}} END{for(i=4;i<=23;i++) print h[i], s[i], c[i]}' $P`
  ```
  CO1	bodacc	0	15870	550	550	550	550	522	30	551	550	0	43	59	60	209	12056	3812	15842	0	2
  CO1	bodacc	1	47793	652	652	652	652	205	201	684	681	0	402	424	453	1469	39153	8624	46968	377	1
  CO1	bodacc_sync	0	181836	135	135	135	135	135	18	290	442	3	4732	5723	5734	7313	135	0	181831	0	39
  CO1	bodacc_sync	1	431	47	47	47	47	47	20	47	47	0	3	3	3	16	431	0	431	0	1
  CO1	bodacc_sync_cession	0	165364	13	13	13	13	12	3	28	2811	1926	1120	1409	1409	1836	46	0	164958	0	65
  CO1	bodacc_sync_cession	1	282	30	30	30	30	28	11	31	31	0	1	1	1	1	282	0	282	0	0
  lignes 411576 48506 · statut_insee 1427 729 · …_annuaire_avant_synchro 949 280 · code_tranche_et_statut_insee 283 232
  sans_cp 1631 762 · sans_ville 4562 759 · nom_vide 1929 0 · nom_non_diffusible 6301 406 · cp_non_diffusible 7619 428
  cp_prefixe_non_numerique 7660 457 · outre_mer 10844 1486 · activite_nomenclature 52103 39866 · activite_code_naf 12436 8624
  forme_code 410312 47681 · forme_libelle 377 377 · etablissements_255 108 2
  ```
- CO2, entreprise au SIREN vide : id 7, cible `judicial_recovery` (dev : `collective_procedure`),
  score 70 `good`, 11943 scores au-dessus sur 48135, aucune valorisation, aucun favori ; dernière
  synchronisation le 2026-10-24 à 09:11:39 UTC, pendant le scan ; score calculé le 2026-08-20 à
  13:16:19 UTC. Son état change d'une base à l'autre : il suit, supposé, les annonces du dernier
  SIREN en échec (W1).
  `sed -n '91,92p' $P`
  ```
  mesure	id	is_target	health_status	source	last_synced_at	score	level	calculated_at	scores_au_dessus	scores	valorisations	favoris
  CO2	7	1	judicial_recovery	bodacc	2026-10-24 09:11:39	70	good	2026-08-20 13:16:19	11943	48135	0	0
  ```
- CO3, fraîcheur des cibles : au moins 31448 des 48506 cibles (64.8 %) ont leur dernière
  qualification avant la règle « annonce la plus récente », arrivée sur `main` le 2026-04-08 à
  18:26:34 UTC (minimum : date de mise en prod inconnue ; relecture, erreur 13) ; 33294 (68.6 %) ne sont pas
  resynchronisées depuis 6 mois ; 2513 ont une procédure antérieure à 2024, dont 2329 en
  `liquidation`, et 594 antérieure à 2020 ; 371 n'ont pas de score. Dev : 31746 sur 44822, 2328
  en `liquidation` avant 2024, 462 sans score.
  `sed -n '93,96p' $P` ; `awk -F'\t' '$1=="CO3"{a+=$3; b+=$4; c+=$5; d+=$6; e+=$7; f+=$8} END{print a, b, c, d, e, f}' $P`
  ```
  mesure	health_status	cibles	synchro_avant_regle_du_plus_recent	synchro_plus_de_6_mois	procedure_avant_2024	procedure_avant_2020	sans_score
  CO3	collective_procedure	1230	514	536	36	18	0
  CO3	judicial_recovery	16189	4288	5772	148	77	356
  CO3	liquidation	31087	26646	26986	2329	499	15
  48506 31448 33294 2513 594 371
  ```
- CO4, cause des fausses cibles en liquidation : sur les 2881, 2314 ont au moins une annonce rangée
  `liquidation` de modification, 1234 de radiation, 440 de dépôt des comptes, une entreprise
  pouvant en avoir de plusieurs familles (3988 pour 2881) ; 95 seulement ont une annonce, de toute
  catégorie, qui contient « liquidation amiable » (relecture, erreur 3) ; 1963 ont été qualifiées avant la règle. Dev :
  2660, 2134, 1152, 412, 90, 1982. Le mécanisme de la dev se retrouve en prod : la sous-chaîne
  `liquidation`, quelle que soit la famille de l'annonce.
  `sed -n '97,98p' $P`
  ```
  mesure	cibles_sans_procedure_collective	liquidation_par_modification	liquidation_par_radiation	liquidation_par_depot	liquidation_amiable	synchro_avant_regle_du_plus_recent
  CO4	2881	2314	1234	440	95	1963
  ```
- CO5, score reprise : 48135 scores, dont 25252 d'entreprises à `effectifs = 0` (52.5 %) ; 24812
  d'entre eux ont la note de taille de 5 points « Aucun employé ». 412 scores d'entreprises dont
  l'effectif n'est plus 0 gardent cette note : ils datent d'avant le changement d'effectif
  (déduit du code : `SizeCriterion` ne donne 5 points qu'à 0). 4321 scores (9.0 %) sont antérieurs
  à la dernière synchronisation de leur entreprise, contre 16007 sur 44360 en dev ; écart non
  expliqué, la table des scores relève de D1e (#290). 19835 scores `good` ou `excellent`, dont
  6219 d'entreprises à effectif 0.
  `sed -n '99,101p' $P`
  ```
  mesure	effectifs_0	scores	note_taille_5	calcul_avant_derniere_synchro	bon_ou_excellent
  CO5	0	22883	412	2339	13616
  CO5	1	25252	24812	1982	6219
  ```
- CO6, `inpi_raw` envoyé au navigateur : 2468 lignes, dont 2458 cibles ; 12913 octets en moyenne,
  soit environ 30 Mo en tout (moyenne × lignes, calcul) ; 6802591 au plus, même maximum qu'en
  dev ; 4 au-dessus de 100 Ko, 1 au-dessus de 1 Mo. 2268 lignes portent des dates de naissance de
  personnes : 3118 dates, toutes de 7 caractères, au mois près (`AAAA-MM`). 2319 portent des noms
  de personnes, 2257 une commune de domicile. Dev : 2882 lignes, 3579 dates.
  `sed -n '102,105p' $P`
  ```
  mesure	avec_inpi_raw	cibles	octets_moyens	octets_max	plus_100_ko	plus_1_mo	avec_date_naissance	avec_nom_personne	avec_commune_domicile
  CO6	2468	2458	12913	6802591	4	1	2268	2319	2257
  mesure	longueur_date	dates	entreprises
  CO6b	7	3118	2268
  ```
- Autres lignes de la même sortie qui touchent la table :
  - Géocodage. `enrich:geocode` passe chaque jour (69 passages en 69 jours depuis le
    2026-08-17), mais la BAN n'a rendu que 561 succès en octobre, pour 11439 échecs, et aucun en
    septembre (6290 échecs). Sur 30 jours, 14439 échecs touchent 639 entreprises, dont 509 sur 5
    jours ou plus. Les échecs restent en tête de la sélection par `id` (Q3, W11) et occupent donc
    presque tout le lot quotidien de 500 : le géocodage n'avance presque plus (déduit du code et
    des comptes). Cause des échecs non mesurée en prod. En dev, 237 des 388 entreprises en échec
    sur 30 jours ont un code postal hors 5 chiffres ou une adresse non diffusible (dev,
    2026-10-24 10:05 UTC).
    `grep -n -E '^EN7\s2026-(09|10)\sban' $P` ; `grep -E '^JL1b\senrich:geocode|^JL2\sban' $P` ;
    `echo "SELECT COUNT(*), SUM(c.postal_code NOT REGEXP '^[0-9]{5}\$' OR c.address LIKE '%NON-DIFFUSIBLE%' OR c.address LIKE '%[ND]%') FROM companies c WHERE c.deleted_at IS NULL AND c.latitude IS NULL AND EXISTS (SELECT 1 FROM enrichment_logs l WHERE l.company_id = c.id AND l.source_type = 'ban' AND l.status = 'failed' AND l.created_at >= NOW() - INTERVAL 30 DAY);" | $DB`
    ```
    62:EN7	2026-09	ban	failed	6290	6290
    70:EN7	2026-10	ban	success	561	0
    71:EN7	2026-10	ban	failed	11439	11439
    JL1b	enrich:geocode	success	69	69	2026-08-17 02:16:37	2026-10-24 02:51:31
    JL2	ban	success	561	561	0	1
    JL2	ban	failed	14439	639	509	30
    388	237   (dev)
    ```
  - Annuaire. `enrich:annuaire` n'a fini en succès que 17 fois, sur 14 jours, depuis le
    2026-08-17, la dernière le 2026-10-23 à 10:33:15 UTC. Sur 30 jours : 173620 succès pour
    173617 entreprises, et 458889 échecs pour 63395 entreprises, dont 32715 en échec 5 jours ou
    plus. Entre les deux mesures de prod, les noms vides passent de 31417 à 1929 et les villes
    vides de 49331 à 4562 ; les dirigeants de la source `annuaire`, mis à jour au plus tard le
    2026-10-23 à 10:33:11 UTC, portent `company_officers` de 576772 à 633503 lignes (EN6).
    Supposé : un passage de l'Annuaire, qui écrit nom et ville, les a remplis. Une entreprise en
    échec répété ne récupère ni adresse ni ville (supposé, non mesuré par entreprise).
    `grep -E '^JL1b\senrich:annuaire|^JL2\sannuaire|^EN6' $P` ; `grep -E '^company_officers\s' database/audit/mesures-prod-2026-10-20.txt | grep -o -E '"lignes":[0-9]+'`
    ```
    JL1b	enrich:annuaire	success	17	14	2026-08-17 00:21:57	2026-10-23 10:33:15
    JL2	annuaire	success	173620	173617	0	2
    JL2	annuaire	failed	458889	63395	32715	27
    EN6	annuaire	586905	353165	…	2026-10-23 10:33:11 · EN6	inpi	2306 · EN6	inpi_formalites	43597 · EN6	pappers	695   (somme 633503)
    "lignes":576772
    ```
- Corrigé dans le corps, avec la mention « Corrigé par la prod » : Q3 (W3, passe des cessions),
  Q6 (`bodacc:sync-vendeurs`), Q7 (volumes de dev, complément lancé), Q8 (1) entreprise au SIREN
  vide, (2) fausses liquidations, (4) adresses effacées, (8) noms vides, (11) dates de création,
  Q9 (`inpi_raw`) et la section « Mesures de prod manquantes ». Rien n'est infirmé ; les chiffres
  de dev restent ceux de la dev du 2026-10-22.

## Mesures de production du 2026-10-24 (relecture)

Mesures GE1, GE1b, EF1, IR1, LI1, IX1 et IX2 (lignes `companies`) de
`database/audit/complement-entreprises-relecture.sql`, en lecture seule, lancée en prod le
2026-10-24 de 13:17:51 à 13:19:15 Paris. Sortie :
`database/audit/complement-entreprises-relecture-prod.txt` (`$R`, commit `11c9673`).
`enrich:annuaire`, parti à 12:00 Paris, pouvait encore écrire `effectifs`, adresses et noms : EF1
compte 240568 lignes à 0, contre 241127 pour EN1 à 11:52 Paris. Dev : sortie de la même requête
le 2026-10-24 à 10:57 UTC, gardée hors dépôt (`scratchpad/complement-entreprises-relecture-dev.txt`),
recopiée en Q10 (`$M`).

- GE1, géocodage des cibles et des autres : 25984 des 48506 cibles sont géocodées (53.6 %) ; 22522
  (46.4 %) n'ont pas de point, dont 22013 qui ont adresse et code postal et attendent leur tour.
  Non-cibles : 10858 géocodées sur 363070 (3.0 %), 351361 à géocoder. En tout 36842 lignes
  géocodées (36417 au relevé du 2026-10-20). Dev : 26602 cibles géocodées sur 44822 (40.6 % sans
  point).
  `sed -n '1,3p' $R`
  ```
  mesure	is_target	lignes	geocodees	a_geocoder
  GE1	0	363070	10858	351361
  GE1	1	48506	25984	22013
  ```
- GE1b, vendeurs : 116424 vendeurs de la population (`vendeur_potentiels`, hors patrimoniaux) ont
  une ligne `companies` ; 1849 sont géocodés (1.6 %), 114270 attendent leur tour : la carte du
  module Vendeur ne place que 1.6 % des vendeurs (dev : 2048 sur 106948, 1.9 %). La liste des
  vendeurs est celle de la dernière reconstruction réussie, du 2026-09-03 à 22:45 UTC (`$PV`, V4b) ;
  les coordonnées sont celles de `companies` aujourd'hui.
  `sed -n '4,5p' $R`
  ```
  mesure	vendeurs_avec_entreprise	geocodes	a_geocoder
  GE1b	116424	1849	114270
  ```
- EF1, effectifs à 0 (13:17 Paris) : 240568 lignes. 193521 (80.4 %) ont une tranche SIRENE `NN`
  (unité non employeuse) ou `00` dans `bodacc_scan` : pour elles, 0 veut dire « aucun salarié »
  selon SIRENE. 10676 (4.4 %) ont une tranche salariée : 0 y est faux. 36385 (15.1 %) n'ont aucune
  tranche connue dans `bodacc_scan` : sens non départagé. Les deux premières colonnes se
  recoupent de 14 lignes (une entreprise peut avoir plusieurs annonces). Cibles et vendeurs
  s'opposent : sur 25414 cibles à 0, 3419 ont `NN` ou `00`, 105 une tranche salariée et 21890
  (86.1 %) aucune tranche connue ; sur 120197 lignes `bodacc_sync` à 0, 117881 ont `NN` ou `00` ;
  sur 82586 `bodacc_sync_cession` à 0, 68256 ont `NN` ou `00` et 8243 une tranche salariée. 809
  lignes à 0 sont au statut INSEE. Dev : 152455 lignes à 0 ; sur 118780 `bodacc_sync` non-cibles,
  118701 à `NN` ou `00`. Lecture : 0 mêle « aucun salarié » et « non renseigné » (Q8 (5)) ; la
  part inconnue domine chez les cibles, que montrent les pages Reprise.
  `sed -n '6,12p' $R` ; `awk -F'\t' '$1=="EF1"{a+=$4; b+=$5; c+=$6; d+=$7; e+=$8; if($3==1){ca+=$4; cb+=$5; cc+=$6; cd+=$7}} END{print a, b, c, d, e, ca, cb, cc, cd}' $R`
  ```
  mesure	source	is_target	effectifs_0	tranche_sirene_nn_ou_00	tranche_sirene_salariee	sans_tranche_sirene	ecrit_en_dernier_par_insee
  EF1	bodacc	0	12559	4120	45	8394	450
  EF1	bodacc	1	25226	3264	73	21889	228
  EF1	bodacc_sync	0	120081	117782	2298	13	97
  EF1	bodacc_sync	1	116	99	17	0	19
  EF1	bodacc_sync_cession	0	82514	68200	8228	6088	6
  EF1	bodacc_sync_cession	1	72	56	15	1	9
  240568 193521 10676 36385 809 25414 3419 105 21890
  ```
- IR1, ce qu'`inpi_raw` est seul à garder : 2468 lignes, 2458 cibles, 2268 avec des dates de
  naissance. 25 entreprises n'ont de date de naissance que là (aucun dirigeant daté dans
  `company_officers`), dont 20 cibles sans autre âge de dirigeant actif. 3384 pouvoirs (personnes
  qui dirigent ou représentent l'entreprise), 621 entreprises à plusieurs pouvoirs, pour 2306
  dirigeants `inpi` écrits dans `company_officers`. Dev : 402 et 44. La perte d'une suppression
  serait donc faible en prod pour les dates : 25 entreprises.
  `sed -n '13,14p' $R`
  ```
  mesure	avec_inpi_raw	cibles	avec_date_naissance	date_seulement_dans_inpi_raw	cibles_age_seulement_dans_inpi_raw	pouvoirs	plusieurs_pouvoirs	dirigeants_inpi
  IR1	2468	2458	2268	25	20	3384	621	2306
  ```
- LI1, colonnes `listing_*` : 31 lignes (28 au relevé du 2026-10-20), toutes copiées de `listings` :
  même SIREN, même URL, même source, même prix et même motif, annonce active ; détectées du
  2026-05-26 à 21:30:24 au 2026-10-23 à 05:02:12 UTC. Le supposé de la fiche (copie de `listings`)
  est levé pour la prod.
  `sed -n '15,16p' $R`
  ```
  mesure	avec_annonce	siren_dans_listings	memes_valeurs_hors_date	annonce_active	premiere_detection	derniere_detection
  LI1	31	31	31	31	2026-05-26 21:30:24	2026-10-23 05:02:12
  ```
- IX1, index de `companies` : la clé primaire, qui porte les lignes, fait 158.70 Mo ; les dix index
  secondaires 101.61 Mo en tout, dont `companies_siren_unique` 18.56, `companies_naf_code_index`
  15.34, `companies_postal_code_index` 14.38 et `companies_listing_detected_idx` 6.52 Mo ;
  statistiques du 2026-10-21 à 10:09:01, heure du serveur. Dev : clé primaire 85.59 Mo, index
  `companies_listing_detected_idx` 4.52 Mo.
  `grep -E '^IX1\scompanies' $R` ; `awk -F'\t' '$1=="IX1" && $2=="companies" && $3!="PRIMARY"{s+=$4} END{print s}' $R`
  ```
  IX1	companies	PRIMARY	158.70	2026-10-21 10:09:01
  IX1	companies	companies_created_at_is_target_index	9.47 · health_status 7.38 · inpi_enriched_at 7.52 · is_target_health_status 8.42 · is_target 7.52
  IX1	companies	companies_listing_detected_idx	6.52 · naf_code 15.34 · postal_code 14.38 · siren_unique 18.56 · source 6.50
  101.61
  ```
- IX2, `companies` : 158.70 Mo de données et 101.59 Mo d'index, soit 260.29 Mo, comme au relevé ;
  5.00 Mo libres dans le fichier ; table recréée le 2026-08-20 à 10:29:54, heure du serveur (dev :
  09:01:29 UTC). 5 versions de ligne sont déjà laissées par des `ALTER … INSTANT` (dev : 0), sous
  la limite de 64 ; aucune migration postérieure au 2026-08-20 ne touche la table : origine
  inconnue. `table_rows` est une estimation (401183 pour 411576 lignes comptées par EN1).
  `grep -E '^IX2\scompanies' $R` ; `ls database/migrations | awk -F_ '$1"_"$2"_"$3 > "2026_08_20"'`
  ```
  IX2	companies	401183	158.70	101.59	5.00	2026-08-20 10:29:54	5
  2026_10_08_000001_drop_backup_tables.php   (seule migration postérieure ; elle ne nomme pas `companies`)
  ```
- Corrigé dans le corps, avec la mention « Corrigé par la prod » : Q1 (recréation et versions en
  prod), Q8 (5) (part des zéros), Q8 (14) (géocodage par population), Q10 (dates seules dans
  `inpi_raw`, copie des `listing_*`, tailles et versions). Rien n'est infirmé.

## Q10 — Suppression des colonnes `inpi_raw` et des cinq `listing_*`

Relecture neutre du 2026-10-24, au commit `15743f0`. `$DB` = base de dev, en
`SET SESSION TRANSACTION READ ONLY` (`SELECT`, `SHOW`, `EXPLAIN` seulement), heures en UTC.
`$M` = sortie de dev de la requête de relecture (mesures GE1 à JL3 ; texte de celles de cette
table au dernier point, IX1 et IX2 dans la relecture d'`enrichment_logs`), lancée le 2026-10-24 de
10:57:09 à 10:57:19 UTC.

- Écrivain d'`inpi_raw` dans `companies` : une seule ligne, dans `InpiEnrichmentService::enrichCompany()`
  (`InpiEnrichmentService.php:397`) ; la ligne 317 écrit `bodacc_scan.inpi_raw`, autre table, hors
  chantier. Appelants : bouton « INPI » de la fiche entreprise (`MesDonneesController.php:139`,
  `POST /api/companies/{siren}/enrich/inpi`), bouton « INPI » de la fiche vendeur
  (`VendeurEnrichmentController.php:51`), `companies:enrich-inpi` à la main
  (`EnrichCompaniesInpiCommand.php:97`), dont le cron est commenté.
  `grep -n "inpi_raw" app/Services/InpiEnrichmentService.php` ; `sed -n '126p;139p' app/Http/Controllers/MesDonneesController.php` ;
  `sed -n '49,52p' app/Http/Controllers/ModuleVendeur/VendeurEnrichmentController.php` ;
  `grep -n "service->enrichCompany" app/Console/Commands/EnrichCompaniesInpiCommand.php` ; `sed -n 188,190p bootstrap/app.php`
  ```
  317:                    'inpi_raw'         => json_encode($this->extractContent($raw)),
  397:            $company->inpi_raw            = $this->extractContent($raw);
  public function enrichInpi(Request $request, string $siren, InpiEnrichmentService $service): JsonResponse
      $result  = $service->enrichCompany($company);
  $company = Company::where('siren', $siren)->whereNull('deleted_at')->first(); if ($company) { $service->enrichCompany($company, force: true); }
  97:                $result = $service->enrichCompany($company, $force, $dryRun);
  // DÉSACTIVÉ — Module Reprise INPI (quota basculé sur Module Cessions)
  // $schedule->command('companies:enrich-inpi --limit=5000')
  ```
- Aucun lecteur d'`inpi_raw` de `companies` : la passe C de `bodacc:fix-naf` lit celui de
  `bodacc_scan`, et la fiche cession aussi (`attachOpportunityData()` ne prend dans `companies` que
  le SIREN, l'id, le score et le niveau) ; aucun composant du front ne le nomme.
  `sed -n '180,182p' app/Console/Commands/FixBodaccNafCommand.php` ; `sed -n '1609,1619p' app/Repository/CessionsRepository.php` ;
  `git grep -n inpi_raw -- resources/js` (vide)
  ```
  $base = DB::table('bodacc_scan') ->where(fn ($q) => $q->whereNull('code_naf')->orWhere('code_naf', '')) ->whereNotNull('inpi_raw')
  $oppMap = DB::table('companies') … ->select([ 'companies.siren', 'companies.id as company_id',
      'opportunity_scores.score as opportunity_score', 'opportunity_scores.level as opportunity_level', ])
  ```
- Seule « lecture » : la sérialisation du modèle entier, que le modèle ne restreint pas (aucun
  `$hidden`, `$visible` ni `$appends`). Elle passe par quatre réponses, pas trois : la prop `company`
  de la fiche, `GET /api/companies` (« Toutes les entreprises »), `GET /api/opportunites` (mode
  « Opportunités » de `/entreprise` et page `/opportunites`, qui listent les cibles :
  `select('companies.*')` puis `response()->json()`) et `POST /companies/search`. Après la
  suppression, ces réponses perdent la clé, qu'aucun type du front ne déclare : rien ne casse à
  l'écran. Les caches qui gardent des entreprises (`dashboard.top_opportunities_v2`,
  `analytics.top_opportunities_v2`) n'en gardent que des champs choisis (`getDashboardTopOpportunities()`,
  `getTopOpportunitiesData()`, `->map(fn ($c) => [ 'id' => …`).
  `sed -n '54p;118,119p;158p' app/Http/Controllers/Company/CompanyController.php` ; `sed -n '56p;65p' app/Http/Controllers/OpportunitiesController.php` ;
  `grep -n -E "select\('companies\.\*'\)" app/Repository/CompanyRepository.php` ; `grep -n "api/opportunites'" routes/web.php` ;
  `sed -n 96p resources/js/pages/Entreprises.tsx` ; `grep -c -E 'hidden|appends|visible' app/Models/Company.php`
  ```
  54:        return response()->json($companies);                         (index, GET /api/companies)
  118:       return Inertia::render('EntrepriseDetails', [   119: 'company'    => $company,
  158:            return $this->apiSuccess(['data' => $company]);         (search, POST /companies/search)
  56:        $companies = $this->repository->getPaginatedOpportunities(
  65:        return response()->json($companies);
  449:                      ->select('companies.*');   454: … ;   466: ->select('companies.*');   (getPaginatedOpportunities)
  39:        Route::get('/api/opportunites', [OpportunitiesController::class, 'list'])->name('api.opportunites.list');
      const endpoint = viewMode === 'all' ? '/api/companies' : '/api/opportunites';
  0
  ```
- Donnée perdue sans retour : `inpi_raw` est la seule copie gardée des pouvoirs INPI au-delà du
  premier (l'API n'écrit qu'un dirigeant par entreprise dans `company_officers`) et de leurs dates
  de naissance, que #194 (D3) prévoit d'écrire dans `company_officers.birth_date`. Dev : 2882
  lignes, 2645 avec une date de naissance, dont 402 sans aucun dirigeant daté dans
  `company_officers`, et 44 cibles dont l'âge n'est connu que là ; 3910 pouvoirs pour 2680
  dirigeants `inpi` écrits, 710 entreprises à plusieurs pouvoirs. Prod : 2268 entreprises portent
  3118 dates (CO6, CO6b) ; la part qui n'existe que là n'est pas mesurée (IR1 plus bas). (Corrigé par
  la prod : 25 entreprises seulement n'ont de date de naissance que là, dont 20 cibles sans autre
  âge de dirigeant actif ; 3384 pouvoirs, 621 entreprises à plusieurs pouvoirs, 2306 dirigeants
  `inpi` écrits ; IR1 de la section « relecture ».)
  IR1 de `$M`
  ```
  mesure	avec_inpi_raw	cibles	avec_date_naissance	date_seulement_dans_inpi_raw	cibles_age_seulement_dans_inpi_raw	pouvoirs	plusieurs_pouvoirs	dirigeants_inpi
  IR1	2882	2483	2645	402	44	3910	710	2680
  ```
- Écrivain des `listing_*` : `ListingRepository::updateCompanyListing()`, privée, appelée par
  `upsertListingWithSiren()` et `tryResolveSiren()` (l. 72 et 114), elles-mêmes appelées par les
  trois services de `listings:scrape` (07:00 Paris : `GreffeScraperService`, `JalScraperService`,
  `RssWatcherService`) et par `listings:resolve-sirens` (08:00 Paris). Une colonne supprimée avant
  ce code fait échouer chaque `UPDATE`, même quand aucune ligne n'est visée (MySQL résout les
  colonnes avant de chercher les lignes). Les appels sont dans des `try … catch (\Throwable)` par
  annonce : les crons ne s'arrêteraient pas, mais chaque annonce rattachée à un SIREN serait
  comptée en échec, en silence, après l'écriture de `listings`, et `listings:resolve-sirens` ne
  recalculerait plus le score vendeur de ces SIREN (déduit du code, non rejoué).
  `git grep -n -e "upsertListingWithSiren" -e "tryResolveSiren" -e "updateCompanyListing" -- app` ; `sed -n '163,172p' app/Repository/ListingRepository.php` ;
  `grep -n -E "command\('listings:(scrape|resolve-sirens)" -A1 bootstrap/app.php` ; `sed -n '80,95p' app/Console/Commands/ResolveListingSirensCommand.php`
  ```
  app/Console/Commands/ResolveListingSirensCommand.php:81:  if ($repository->tryResolveSiren($dto)) {
  app/Repository/ListingRepository.php:72:  $this->updateCompanyListing($dto, $siren);   :114: $this->updateCompanyListing($dto, $result['siren']);   :161: private function updateCompanyListing(
  app/Services/GreffeScraperService.php:175, 185 · JalScraperService.php:159, 169 · RssWatcherService.php:98
  DB::table('companies') ->where('siren', $siren) ->whereNull('deleted_at') ->update([ 'listing_source' => $dto->source, 'listing_url' => $dto->url,
      'listing_detected_at' => now(), 'listing_prix_demande' => $dto->prixDemande, 'listing_motif' => $dto->motifCession, 'updated_at' => now(), ]);
  452:        $schedule->command('listings:scrape --source=all')   453-            ->dailyAt('07:00')
  465:        $schedule->command('listings:resolve-sirens --source=all --limit=200')   466-            ->dailyAt('08:00')
  try { if ($repository->tryResolveSiren($dto)) { $resolved++; … $resolvedSirens[] = $siren; … } else { $failed++; } } catch (\Throwable $e) { $failed++; }
  ```
- Aucun lecteur des `listing_*` : la `listing_url` du tableau de la carte vient de la table
  `listings`, et le test de vocabulaire qui cite `listing_source` lit la liste des sources de
  `ScrapeListingsCommand`, pas la colonne.
  `sed -n 1004p app/Http/Controllers/CarteController.php` ; `sed -n '228,237p' tests/Unit/Services/Scoring/CriteresVocabulaireTest.php`
  ```
  'listing_url' => $r->url,                (ligne de getListings, table listings)
  $code = file_get_contents(base_path('app/Console/Commands/ScrapeListingsCommand.php')); preg_match('/\$validSources\s*=\s*\[(.*?)\]/s', $code, $m);
  ```
- Copie vérifiée en dev, supposé de la fiche levé pour la dev : les 18 entreprises de dev qui
  portent des `listing_*` ont toutes, dans `listings`, une annonce active au même SIREN, de même
  URL, source, prix et motif. Prod : 28 lignes au relevé du 2026-10-20 ; LI1 à lancer. (Corrigé par
  la prod : 31 lignes le 2026-10-24, toutes copiées de `listings` aux mêmes valeurs, annonce active ;
  LI1 de la section « relecture ».)
  LI1 de `$M`
  ```
  mesure	avec_annonce	siren_dans_listings	memes_valeurs_hors_date	annonce_active	premiere_detection	derniere_detection
  LI1	18	18	18	18	2026-05-26 21:30:24	2026-10-04 05:02:15
  ```
- Tests que le chantier traverse sans nommer les colonnes : `InpiEnrichmentServiceTest` appelle
  `enrichCompany()`, qui écrit `inpi_raw` ; `VendeurScoresHorsScorerTest` lance
  `listings:resolve-sirens`, qui écrit les `listing_*`. Ils échoueraient si la migration partait
  sans le retrait des écritures : le premier sur l'erreur rendue par `enrichCompany()`, le second
  sur le score vendeur que la commande ne recalculerait plus (déduit du code, non rejoué). Ni
  fabrique ni seeder n'écrivent ces colonnes.
  `git grep -n -E "artisan\('listings:resolve-sirens'|service->enrichCompany\(\\\$company\)" -- tests` ;
  `git grep -n -E "inpi_raw|listing_(source|url|detected_at|prix_demande|motif)" -- database/factories database/seeders tests` (vide)
  ```
  tests/Feature/Scoring/VendeurScoresHorsScorerTest.php:81:        $this->artisan('listings:resolve-sirens', ['--source' => 'all'])->assertSuccessful();
  tests/Unit/Services/InpiEnrichmentServiceTest.php:250:        $result = $this->service->enrichCompany($company);
  ```
- Façon de faire et place disque. La prod tourne sous MySQL 8.4 ; en dev, aucune version laissée
  par un `ALTER … INSTANT` (modification de la seule description de la table, sans réécrire les
  lignes ; MySQL le refuse au-delà de 64). Supposé (documentation MySQL, non rejoué : il faudrait
  écrire) : une colonne indexée ne se supprime pas en INSTANT, si bien qu'une seule instruction qui
  retire aussi `listing_detected_at` et son index `companies_listing_detected_idx` reconstruirait
  toute la table (dev : 85.59 Mo de données et 61.16 Mo d'index ; prod : 260.28 Mo au relevé),
  site fermé pendant la reconstruction et autant de place libre sur le disque. Retirer d'abord
  l'index, puis les colonnes en INSTANT, évite la reconstruction ; mais les « environ 30 Mo »
  d'`inpi_raw` (longueur du texte JSON, CO6) restent alors dans le fichier de la table jusqu'à un
  `OPTIMIZE TABLE companies`, qui la reconstruit. Tailles et versions de prod : IX1, IX2 (texte
  dans la relecture d'`enrichment_logs`). (Corrigé par la prod : 158.70 Mo de données et 101.59 Mo
  d'index, dont 6.52 Mo pour `companies_listing_detected_idx`, et 5.00 Mo libres ; 5 versions de
  ligne déjà laissées par des `ALTER … INSTANT`, 59 avant la limite de 64 ; IX1, IX2 de la section
  « relecture ».)
  `grep -n "image: mysql" docker-compose.prod.yml` ; IX2 de `$M` (ligne `companies`) ; `grep -n "listing_detected" database/migrations/2026_05_24_000002_add_listing_columns_to_companies.php`
  ```
  116:    image: mysql:8.4
  IX2	companies	238834	85.59	61.16	5.00	2026-08-20 09:01:29	0
  14:            $table->timestamp('listing_detected_at')->nullable()->after('listing_url');
  15:            $table->unsignedBigInteger('listing_prix_demande')->nullable()->after('listing_detected_at');
  18:            $table->index('listing_detected_at', 'companies_listing_detected_idx');
  25:            $table->dropIndex('companies_listing_detected_idx');      (down() : l'index part avant les colonnes)
  29:                'listing_detected_at',
  ```
- Exécution. La migration part avec le merge vers `main` : la CI puis `deploy.yml` lancent
  `deploy.sh` sur le serveur, dans la foulée. `deploy.sh` arrête tous les conteneurs, `db`
  compris, relance `app` et `db`, migre, puis rouvre le site et relance `scheduler` et `queue` :
  aucune requête ne tourne pendant l'`ALTER`, donc aucune attente de verrou de métadonnées (verrou
  qu'un `ALTER` prend sur la table et qui attend les requêtes en cours). Mais `down` tue les tâches
  en cours, et avec `set -e` une migration en échec laisse le site fermé. Créneau du merge : le
  seul sans tâche planifiée qui écrive ces tables est de 09:00 à 10:45 Paris, un jour de semaine
  autre que le lundi (celui des requêtes d'audit), à condition qu'aucun passage d'`enrich:annuaire`
  (12:00 Paris, durée inconnue : 17 fins pour 77 départs depuis le 2026-08-17) ni des
  enrichissements SIRENE de la nuit (`--limit=10000 --delay=2000`, environ 6 h au débit de 1677
  SIREN par heure relevé en D1c, déduit) ne tourne encore. « Migrer hors de 07:00 et 08:00 Paris »
  ne suffit pas.
  `sed -n '5,9p;53,61p' .github/workflows/deploy.yml` ; `grep -n -E '^set -e|outils down|force-recreate app db|migrate --force|tue les tâches|no-deps --force-recreate' deploy.sh` ;
  `grep -E '^JL1b\senrich:annuaire' database/audit/complement-entreprises-prod.txt` ; `grep -n -E "limit=10000 --delay=2000" bootstrap/app.php` ; `grep -n "1677" database/audit/brouillons/relecture-fiches-d1c.md`
  ```
  on:   workflow_run:     workflows: [CI]     types: [completed]     branches: [main]
  command_timeout: 60m   script_stop: true   … git reset --hard ${{ github.event.workflow_run.head_sha }}   ./deploy.sh
  3:set -e
  73:docker compose -f docker-compose.prod.yml --env-file .env --profile outils down 2>/dev/null || true
  96:docker compose -f docker-compose.prod.yml --env-file .env up -d --force-recreate app db
  132:docker exec laravel-inertia-app-prod php artisan migrate --force
  151:# 1. `down` (étape 2) tue les tâches en cours sans qu'elles relâchent leur verrou
  168:docker compose -f docker-compose.prod.yml --env-file .env up -d --no-deps --force-recreate nginx scheduler queue
  JL1b	enrich:annuaire	success	17	14	2026-08-17 00:21:57	2026-10-23 10:33:15
  130: bodacc:enrich-sirene --year=2025 --limit=10000 --delay=2000 · 141: --year=2024 … · 276: --year='.date('Y').' …   (02:00, 03:00 et 23:30 Paris)
  329:     des crons (~1677 SIREN par heure, donc des semaines), …
  ```
- Aucune sauvegarde de la prod (#125 fermée) : `inpi_raw` ne se relirait qu'à l'API de l'INPI,
  entreprise par entreprise, sous un quota que le code dit déjà réservé au module Cessions
  (commentaire du cron désactivé, plus haut) ; les `listing_*` se relisent dans `listings` (LI1).
  `gh issue view 125 --json state,title --jq .`
  ```
  {"state":"CLOSED","title":"C0-1 — Écrire la procédure de sauvegarde et de restauration de la prod"}
  ```
- Requêtes d'audit versionnées : CO6 et CO6b de `complement-entreprises.sql` lisent `inpi_raw` et
  échoueraient à une relance ; `mesures-base.sql` construit sa requête depuis `information_schema` :
  les colonnes disparaissent seulement de son relevé.
  `grep -n -E "^SELECT 'CO6" database/audit/complement-entreprises.sql` ; `sed -n '7,8p' database/audit/mesures-base.sql`
  ```
  242:SELECT 'CO6' AS mesure, COUNT(*) AS avec_inpi_raw, SUM(is_target) AS cibles,
  251:SELECT 'CO6b' AS mesure, CHAR_LENGTH(j.d) AS longueur_date, COUNT(*) AS dates, COUNT(DISTINCT c.id) AS entreprises
  -- Chaque table n'est lue qu'une fois ; la requête est construite depuis information_schema, une
  -- table présente seulement en prod est donc mesurée aussi.
  ```
- Hors du chantier sans raison dite : trois autres colonnes de `companies` sont écrites mais lues
  par aucun écran ni aucune commande, `nb_etablissements`, `nb_representants` et
  `inpi_has_bilans_pdf` ; les lecteurs du module Cessions lisent celles de `bodacc_scan`. Les
  ajouter au chantier, ou les nommer dans « N'en fait pas partie » avec leur raison.
  `git grep -n -E "inpi_has_bilans_pdf|nb_representants" -- app resources/js | grep -v -E "Models/(Company|BodaccScan2025)|InpiEnrichmentService|ImportInpiFormalites|EnrichCompaniesInpiCommand"`
  ```
  app/Http/Controllers/ModuleCessions/CessionsDetailController.php:106: 'inpi_has_bilans_pdf' => (bool) ($primary->inpi_has_bilans_pdf ??   ($primary : ligne de bodacc_scan)
  app/Http/Controllers/ModuleCessions/EntreprisesController.php:195 · app/Repository/CessionsRepository.php:1490, 1566 · CessionDetail.tsx · Entreprises.tsx (module Cessions)
  ```
- Ordre : la réparation du défaut (15) vient avant, sur les quatre réponses ; un `$hidden` sur le
  modèle les couvre d'un coup (choix, pas une casse). Le retrait d'`inpi_raw` attend la décision de
  #194 sur les dates de naissance : les extraire d'abord vers `company_officers`, ou décider que
  #194 relira l'API.
- Mesures de prod qui manquent (lecture seule, aucune valeur de texte des données en sortie ;
  fichier complet `scratchpad/mesures-relecture-d1d.sql`, à verser dans `database/audit/` s'il est
  retenu). Testées sur dev le 2026-10-24 entre 10:51 et 10:57 UTC, 10 s pour l'ensemble, EF1 la
  plus lourde (trois `EXISTS` par ligne à 0 sur `bodacc_scan`). Créneau en prod : un jour de semaine
  autre que le lundi, entre 09:00 et 10:45 Paris. Pour cette table : GE1, GE1b (défaut (12)), EF1
  (défaut (5)), IR1 et LI1 (chantier), IX1 et IX2 (texte dans la relecture d'`enrichment_logs`).
  (Corrigé par la prod : versées dans `database/audit/complement-entreprises-relecture.sql` et
  lancées en prod le 2026-10-24 de 13:17:51 à 13:19:15 Paris ; lecture dans la section « Mesures
  de production du 2026-10-24 (relecture) ».)
  ```sql
  SET SESSION TRANSACTION READ ONLY;
  SELECT 'GE1' AS mesure, is_target, COUNT(*) AS lignes, SUM(latitude IS NOT NULL) AS geocodees,
         SUM(latitude IS NULL AND address IS NOT NULL AND address <> ''
             AND postal_code IS NOT NULL AND postal_code <> '') AS a_geocoder
  FROM companies WHERE deleted_at IS NULL GROUP BY is_target ORDER BY is_target;
  SELECT 'GE1b' AS mesure, COUNT(*) AS vendeurs_avec_entreprise, SUM(c.latitude IS NOT NULL) AS geocodes,
         SUM(c.latitude IS NULL AND c.address IS NOT NULL AND c.address <> ''
             AND c.postal_code IS NOT NULL AND c.postal_code <> '') AS a_geocoder
  FROM vendeur_potentiels vp JOIN companies c ON c.siren = vp.siren AND c.deleted_at IS NULL
  WHERE vp.is_patrimonial = 0;
  SELECT 'EF1' AS mesure, c.source, c.is_target, COUNT(*) AS effectifs_0,
         SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif IN ('NN', '00'))) AS tranche_sirene_nn_ou_00,
         SUM(EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif REGEXP '^(0[1-3]|[1-5][0-9])$')) AS tranche_sirene_salariee,
         SUM(NOT EXISTS (SELECT 1 FROM bodacc_scan b WHERE b.siren = c.siren AND b.tranche_effectif IS NOT NULL AND b.tranche_effectif <> '')) AS sans_tranche_sirene,
         SUM(c.status IN ('O', 'P')) AS ecrit_en_dernier_par_insee
  FROM companies c WHERE c.deleted_at IS NULL AND c.effectifs = 0
  GROUP BY c.source, c.is_target ORDER BY c.source, c.is_target;
  SELECT 'IR1' AS mesure, COUNT(*) AS avec_inpi_raw, SUM(c.is_target) AS cibles,
         SUM(JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL) AS avec_date_naissance,
         SUM(JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL
             AND NOT EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = c.id AND o.birth_date IS NOT NULL)) AS date_seulement_dans_inpi_raw,
         SUM(JSON_SEARCH(c.inpi_raw, 'one', '%', NULL, '$**.dateDeNaissance') IS NOT NULL AND c.is_target = 1
             AND NOT EXISTS (SELECT 1 FROM company_officers o WHERE o.company_id = c.id AND o.birth_date IS NOT NULL AND o.is_active = 1)) AS cibles_age_seulement_dans_inpi_raw,
         SUM(COALESCE(JSON_LENGTH(c.inpi_raw, '$.personneMorale.composition.pouvoirs'), 0)) AS pouvoirs,
         SUM(COALESCE(JSON_LENGTH(c.inpi_raw, '$.personneMorale.composition.pouvoirs'), 0) > 1) AS plusieurs_pouvoirs,
         (SELECT COUNT(*) FROM company_officers o JOIN companies c2 ON c2.id = o.company_id
           WHERE o.source = 'inpi' AND c2.inpi_raw IS NOT NULL AND c2.deleted_at IS NULL) AS dirigeants_inpi
  FROM companies c WHERE c.inpi_raw IS NOT NULL AND c.deleted_at IS NULL;
  SELECT 'LI1' AS mesure, COUNT(*) AS avec_annonce,
         SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = c.siren)) AS siren_dans_listings,
         SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = c.siren AND l.url = c.listing_url
                       AND l.source = c.listing_source AND l.prix_demande <=> c.listing_prix_demande
                       AND l.motif_cession <=> c.listing_motif)) AS memes_valeurs_hors_date,
         SUM(EXISTS (SELECT 1 FROM listings l WHERE l.siren = c.siren AND l.is_active = 1)) AS annonce_active,
         MIN(c.listing_detected_at) AS premiere_detection, MAX(c.listing_detected_at) AS derniere_detection
  FROM companies c WHERE c.deleted_at IS NULL AND c.listing_source IS NOT NULL;
  ```
  Sortie de dev (`$M`, 2026-10-24 10:57 UTC) :
  ```
  GE1	0	195314	11063	184032
  GE1	1	44822	26602	17510
  GE1b	106948	2048	104675
  EF1	bodacc	0	10210	1829	34	8347	46
  EF1	bodacc	1	23388	2016	48	21324	336
  EF1	bodacc_sync	0	118780	118701	75	12	14
  EF1	bodacc_sync	1	77	73	4	0	23
  IR1	2882	2483	2645	402	44	3910	710	2680
  LI1	18	18	18	18	2026-05-26 21:30:24	2026-10-04 05:02:15
  ```

## Relecture neutre du 2026-10-24

Fiche `companies` d'`audit-base.md` (lignes 131 à 141) relue contre `database/audit/preuves/companies.md`,
`database/audit/complement-entreprises-prod.txt`, `database/audit/mesures-prod-2026-10-20.txt` et le
code au commit `15743f0`. Aucun chiffre ne contredit sa sortie de prod ; les erreurs sont des
lectures trop larges, un chemin d'exposition manquant et un chantier incomplet.

1. **Défaut de sécurité (15) : un chemin d'exposition manque, le principal pour les cibles.**
   - Texte : « la fiche entreprise, la liste « Toutes les entreprises » et `POST /companies/search` envoient le modèle entier, `inpi_raw` compris »
   - Faux : la liste des Opportunités, `GET /api/opportunites` (mode « Opportunités » de `/entreprise` et page `/opportunites`), renvoie aussi les modèles entiers ; c'est la liste des cibles, et 2458 des 2468 lignes qui portent `inpi_raw` sont des cibles (CO6). Les preuves (Q4, Q9) l'omettent aussi.
   - Preuve : `sed -n '56p;65p' app/Http/Controllers/OpportunitiesController.php` → `getPaginatedOpportunities(` puis `return response()->json($companies);` ; `grep -n -E "select\('companies\.\*'\)" app/Repository/CompanyRepository.php` → l. 449, 454, 466 ; `sed -n 96p resources/js/pages/Entreprises.tsx` → `'/api/opportunites'` ; `grep -c -E 'hidden|appends|visible' app/Models/Company.php` → `0`.
   - Correction : « la fiche entreprise, les deux listes de `/entreprise` (« Toutes les entreprises », `GET /api/companies`, et « Opportunités », `GET /api/opportunites`, qui porte les cibles) et `POST /companies/search` envoient le modèle entier, `inpi_raw` compris » ; même ajout en Q4 (Opportunités) et Q9 des preuves, et dans la réparation du défaut.
   - → corrigé : preuves Q4 (Opportunités, colonnes sans lecteur) et Q9 ; fiche (15), Lue par et chantier ; renvoi « réparation nouvelle », sans correctif ni issue (décision de l'utilisateur du 2026-10-24).
2. **Défaut (5) et Couverture : 0 ne veut pas dire seulement « non renseigné ».**
   - Texte : « (5) Effectif inconnu enregistré 0 : 241127 lignes (58.6 %), dont 25413 cibles, ont `effectifs = 0`, qui veut dire « non renseigné » » ; « Le score reprise donne 5 points sur 20, « Aucun employé », à 24812 scores, la note des effectifs inconnus (10 points) n'étant jamais atteinte » ; en Couverture : « mais vaut 0, « non renseigné », sur 58.6 % des lignes ».
   - Faux : la fiche dit elle-même que « l'INSEE comme l'Annuaire rendent 0 pour un non-employeur » ; 0 mêle donc « aucun salarié » (tranche INSEE `NN`, unité non employeuse, ou `00`) et « non renseigné » (défaut de la colonne, jamais écrit par `bodacc:sync-vendeurs`, tranche inconnue de l'Annuaire). En dev, 118701 des 118780 zéros `bodacc_sync` ont la tranche `NN` ou `00` dans `bodacc_scan`, et 14985 des 20000 dernières réponses INSEE gardées (75 %) sont `NN`, que W1 convertit en 0. « Aucun employé » est alors juste ; seule la part inconnue, non mesurée, est fausse. Le titre de Q8 (5) des preuves, « ne dit pas « aucun salarié » », contredit ses propres chiffres (120447 des 128990 non-cibles à 0 ont `NN` ou `00`). `CLAUDE.md` (Pièges) porte la même lecture.
   - Preuve : EF1 de `$M` (Q10 plus haut) ; `echo "SELECT COALESCE(JSON_UNQUOTE(JSON_EXTRACT(sirene_raw, '\$.uniteLegale.trancheEffectifsUniteLegale')), '<absente>') AS tranche, COUNT(*) AS reponses FROM (SELECT sirene_raw FROM bodacc_scan WHERE sirene_raw IS NOT NULL AND JSON_VALID(sirene_raw) AND JSON_EXTRACT(sirene_raw, '\$.uniteLegale') IS NOT NULL ORDER BY id DESC LIMIT 20000) x GROUP BY tranche ORDER BY reponses DESC;" | $DB` (dev, 2026-10-24 11:02:08 UTC) → `NN 14985 · 01 1104 · 02 785 · 12 774 · 11 706 · 03 614 · 21 352 · 22 246 · 00 135 · 32 115 · 41 66 · 31 53 · 42 41 · 51 19 · 53 3 · 52 2` (aucune absente) ; `sed -n 47p app/DTO/Insee/InseeDto.php` → `effectifs: isset($u['trancheEffectifsUniteLegale']) ? (int) $u['trancheEffectifsUniteLegale'] : null,`.
   - Correction : « (5) Effectif à 0 ambigu : 241127 lignes (58.6 %), dont 25413 cibles, ont `effectifs = 0` (prod, 2026-10-24), valeur qui mêle « aucun salarié » (tranche INSEE `NN`, unité non employeuse, ou `00`) et « non renseigné » (défaut de la colonne, que `bodacc:sync-vendeurs` n'écrit pas ; tranche inconnue de l'Annuaire). Part de chacun non mesurée en prod (EF1) ; en dev, 118701 des 118780 zéros `bodacc_sync` sont des non-employeurs pour SIRENE, et la part des cibles ne se départage pas, la tranche INSEE n'étant pas gardée. La fiche affiche 0 salarié et le score note « Aucun employé » (5 points sur 20, 24812 scores) dans les deux cas : la note des effectifs inconnus (10 points) n'est jamais atteinte … » ; en Couverture : « mais vaut 0, « aucun salarié » ou « non renseigné » sans les distinguer, sur 58.6 % des lignes ». Signaler à l'arrêt la ligne de `CLAUDE.md` (Pièges), que ces mesures nuancent.
   - → corrigé : preuves Q8 (5) (titre, nuance, ligne « Pièges » de `CLAUDE.md`, EF1 de prod) ; fiche (5) et Couverture ; `CLAUDE.md` inchangé (décision du 2026-10-24). Prod : 193521 des 240568 zéros ont `NN` ou `00`, et 86.1 % des cibles à 0 n'ont aucune tranche connue (EF1, section « relecture »).
3. **Défaut (2) : « l'annonce retenue » n'est pas ce que mesure CO4.**
   - Texte : « L'annonce retenue est une modification (2314 entreprises), une radiation (1234) ou un dépôt des comptes (440) ; 95 seulement contiennent « liquidation amiable ». »
   - Faux : CO4 compte les entreprises qui ont au moins une annonce rangée `liquidation` de chaque famille, pas l'annonce que la qualification a retenue ; elles se recoupent (2314 + 1234 + 440 = 3988 pour 2881 entreprises). Les 95 sont les entreprises qui ont une annonce, de toute catégorie, contenant « liquidation amiable ».
   - Preuve : `sed -n '212,220p' database/audit/complement-entreprises.sql` (un `SUM(EXISTS (…))` par famille) ; `sed -n 98p database/audit/complement-entreprises-prod.txt` → `CO4	2881	2314	1234	440	95	1963`.
   - Correction : « Elles ont au moins une annonce rangée `liquidation` de modification (2314 entreprises), de radiation (1234) ou de dépôt des comptes (440), une entreprise pouvant en avoir de plusieurs familles ; 95 seulement ont une annonce qui contient « liquidation amiable ». »
   - → corrigé : preuves Q8 (2) et lecture de CO4 ; fiche (2).
4. **Défaut (12) : « 91 % des entreprises n'ont pas de point sur les cartes » ne dit pas ce que voit l'utilisateur.**
   - Texte : « 91 % des entreprises n'ont pas de point sur les cartes, et le retard ne se résorbe pas » ; plus haut « les 500 premières entreprises sans coordonnées, par `id` ».
   - Faux : la carte d'accueil ne place que les cibles, la page Analytics les entreprises scorées, et la carte du module Vendeur les vendeurs, aux coordonnées de leur entreprise. Les 91 % mêlent ces populations et celle des acquéreurs de fonds, que nulle carte ne montre. En dev, 40.6 % des cibles n'ont pas de point (26602 géocodées sur 44822), mais 98.1 % des vendeurs (2048 sur 106948) ; le géocodage prend les entreprises qui ont adresse et code postal, cibles ou non, par `id`. Prod non mesurée (GE1, GE1b).
   - Preuve : `sed -n '376,387p' app/Repository/AnalyticsRepository.php` → `$query->where('companies.is_target', true)` (« Carte d'accueil — couche Reprises ») sinon `whereHas('opportunityScore')` (« Page Analytics ») ; `sed -n '1490,1513p' app/Repository/VendeurRepository.php` (`whereNotNull('c.latitude')`) ; GE1 et GE1b de `$M`.
   - Correction : « 8.9 % des entreprises sont géocodées (prod, 2026-10-20). Les cartes ne placent que les cibles (accueil), les entreprises scorées (Analytics) et les vendeurs (module Vendeur) : en dev, 40.6 % des cibles et 98.1 % des vendeurs n'ont pas de point ; parts de prod non mesurées (GE1, GE1b). Le géocodage prend par `id` les entreprises qui ont adresse et code postal, cibles ou non, et le retard ne se résorbe pas. »
   - → corrigé : preuves Q8 (14), avec GE1 et GE1b de prod (46.4 % des cibles et 98.4 % des vendeurs sans point) ; fiche (12).
5. **Lue par : caches dits réchauffés qui ne le sont pas, caches oubliés.**
   - Texte : « caches `dashboard.*`, `analytics.*`, `carte.*`, `opportunities.stats` et `admin.status.aggregates`, réchauffés toutes les 30 min (toutes les 4 min pour l'Admin), sauf `opportunities.stats` »
   - Faux : `analytics.companies_map.v2.*` (points des cartes, 3600 s) n'est réchauffé par aucune commande ; la liste oublie les caches du module Cessions (synthèse et analyse sectorielle, 93600 s, réchauffées chaque jour à 11:50 et 11:45 Paris ; vue d'ensemble, 600 s, sans réchauffage) et ceux du module Vendeur qui lisent la table (`vendeur.annonces_base.v2`, 1800 s, et `vendeur.companies_map.v3.*`, 3600 s, sans réchauffage), que les preuves (Q5) citent en partie.
   - Preuve : `git grep -n -E "analyticsCompaniesMap|vendeurCompaniesMap|VENDEUR_ANNONCES_BASE|cessionsVueEnsemble" -- app` → seulement `AnalyticsController.php:92`, `StatsController.php:165`, `VendeurRepository.php:1556, 1670` et `CacheKeys.php` (aucune commande `*:warm`) ; `sed -n '94p' app/Http/Controllers/AnalyticsController.php` → `Cache::remember($cacheKey, CacheKeys::TTL_MEDIUM, …` ; preuves Q5.
   - Correction : « caches réchauffés toutes les 30 min (`dashboard.stats`, `dashboard.top_opportunities_v2`, `analytics.index`, `analytics.top_*`, `carte.*`), toutes les 4 min (`admin.status.aggregates`) et chaque jour (synthèse et analyse sectorielle Cessions, 11:50 et 11:45 Paris) ; sans réchauffage : `opportunities.stats` (1800 s), `analytics.companies_map.v2.*` (3600 s), vue d'ensemble Cessions (600 s), `vendeur.annonces_base.v2` (1800 s), `vendeur.companies_map.v3.*` (3600 s) ».
   - → corrigé : preuves Q4 (module Vendeur) et Q5 (caches, avec la commande) ; fiche, Lue par.
6. **Chantier B1 : « Touche » et « Préalables » incomplets (détail en Q10).**
   - Texte : « Touche : l'écriture d'`inpi_raw` par `InpiEnrichmentService::enrichCompany()` … le modèle `Company` … et la mesure CO6 … ; l'écriture des `listing_*` … ; la migration … Préalables : aucune sauvegarde de la prod (#125 fermée, abandonnée), donc `inpi_raw` ne se relirait qu'à l'API de l'INPI, entreprise par entreprise ; … migrer hors de 07:00 Paris et de 08:00 Paris ; adapter la mesure CO6. »
   - Faux : il manque (a) qu'`inpi_raw` est la seule copie gardée des dates de naissance INPI que #194 doit écrire (dev : 402 entreprises sans autre date, 44 cibles sans autre âge ; prod : 2268 entreprises à dates, part seule non mesurée), (b) la réponse `GET /api/opportunites`, (c) les deux tests qui traversent les écrivains, (d) que les 30 Mo ne reviennent au disque qu'avec une reconstruction de la table, et qu'une colonne indexée l'impose dans la même instruction (supposé, documentation), (e) que la migration part au merge vers `main` et que `deploy.sh` tue les tâches en cours : le créneau est 09:00 à 10:45 Paris en semaine hors lundi, pas seulement « hors de 07:00 et 08:00 ».
   - Preuve : Q10 plus haut (IR1, `OpportunitiesController.php:56,65`, `VendeurScoresHorsScorerTest.php:81`, `InpiEnrichmentServiceTest.php:250`, `deploy.yml:5-9`, `deploy.sh` l. 3, 73, 151).
   - Correction : compléter « Touche » par « la réponse `GET /api/opportunites` ; les tests `InpiEnrichmentServiceTest` et `VendeurScoresHorsScorerTest`, qui passent par les deux écritures » ; « Préalables » par « décider avec #194 si les dates de naissance d'`inpi_raw` sont versées dans `company_officers` avant la suppression ; supprimer l'index à part pour éviter la reconstruction, puis `OPTIMIZE TABLE` si l'on veut rendre la place ; merger vers `main` entre 09:00 et 10:45 Paris un jour de semaine autre que le lundi, sans passage d'`enrich:annuaire` en cours » ; remplacer « environ 30 Mo » par « environ 30 Mo de texte JSON, rendus au disque seulement par une reconstruction de la table ».
   - → corrigé : fiche, Chantier B1, complété depuis Q10 et les mesures de relecture (IR1 : 25 entreprises à dates seulement dans `inpi_raw` ; LI1 : copie prouvée ; IX1, IX2 : 6.52 Mo d'index, 5 versions INSTANT).
7. **Hors défaut et chantier : trois colonnes non lues oubliées.**
   - Texte : « colonnes lues par aucun écran ni aucune commande, `inpi_raw`, les cinq `listing_*` (28 lignes) et `nb_etablissements`, dont 108 lignes plafonnées à 255 »
   - Faux : `nb_representants` (que les preuves, Q4, rangent avec `nb_etablissements`) et `inpi_has_bilans_pdf` de `companies` n'ont pas non plus de lecteur ; et le chantier ne dit pas pourquoi `nb_etablissements`, `nb_representants` et `inpi_has_bilans_pdf` n'en font pas partie.
   - Preuve : `git grep -n -E "inpi_has_bilans_pdf|nb_representants" -- app resources/js` → hors écrivains et modèles, seuls `CessionsDetailController.php:106`, `EntreprisesController.php:195`, `CessionsRepository.php:1490, 1566` et deux pages du module Cessions, qui lisent `bodacc_scan`.
   - Correction : « colonnes lues par aucun écran ni aucune commande, `inpi_raw`, les cinq `listing_*` (28 lignes), `nb_etablissements` (dont 108 lignes à 255, plafond de l'Annuaire et de l'import RNE), `nb_representants` et `inpi_has_bilans_pdf` » ; et, dans « N'en fait pas partie », ces trois dernières avec leur raison, ou leur ajout au chantier.
   - → corrigé : preuves Q4 (colonnes sans lecteur, avec la commande) ; fiche, Hors défaut, et chantier (« N'en fait pas partie », avec la raison).
8. **Rôle : la cascade ne joue qu'à la suppression définitive.**
   - Texte : « table mère de dix tables par clé étrangère en cascade (supprimer une entreprise supprime ses lignes filles) »
   - Faux : la table est en suppression douce ; un retrait (`MesDonneesController::untrack`) garde les lignes filles, sauf raisons et chronologie que `booted()` retire ; seule la suppression définitive (`companies:purge`) déclenche la cascade.
   - Preuve : preuves Q2 (`sed -n '16,33p' app/Models/Company.php` → `// Ne pas cascader : financialData, officers, bodaccAnnouncements (garder pour audit)`) et Q3 W13.
   - Correction : « (supprimer définitivement une entreprise supprime ses lignes filles ; un retrait les garde, sauf raisons et chronologie) ».
   - → corrigé : fiche, Rôle.
9. **Défaut (6) : « sûrement écrits par l'INSEE » est trop fort.**
   - Texte : « dont 283 sûrement écrits par l'INSEE »
   - Faux : le statut INSEE dit que W1 a écrit `status` en dernier ; `datainfogreffe:import-chiffres-cles --update-companies` (W9) écrit ensuite `effectifs` sans toucher `status`. Les preuves (Q7) le disent : « W1 a écrit en dernier, sauf passage de W9 ».
   - Preuve : preuves Q3 W9 (`DB::table('companies') ->where('id', $companyId) ->whereNull('deleted_at') ->update($fields);`, sans `status`) et Q7.
   - Correction : « dont 283 au statut INSEE, donc écrits en dernier par l'INSEE, sauf import DataInfogreffe postérieur ».
   - → corrigé : fiche (6).
10. **Défaut (6), et preuves Q7 et Q8 (6) : la liste des codes.**
    - Texte : « 3050 lignes portent un code probable (2, 3, 11, 21 à 53) »
    - Faux : « 21 à 53 » englobe 23 à 30, 33 à 40… qui ne sont pas des codes ; EN1 ne compte que 2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52 et 53.
    - Preuve : `sed -n 45p database/audit/complement-entreprises.sql` → `SUM(effectifs IN (2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52, 53)) AS code_tranche_probable`.
    - Correction : « (2, 3, 11, 21, 22, 31, 32, 41, 42, 51, 52 et 53) ».
    - → corrigé : preuves Q7 et Q8 (6) ; fiche (6).
11. **Défaut (9) : #192 ne couvre pas le pseudo-département `[N`.**
    - Texte : « — #192 pour le département, réparation nouvelle pour l'affichage. »
    - Faux : #192 ne décrit que le regroupement des DOM sous « 97 », le SIREN vide et le ré-ajout d'un SIREN retiré ; rien sur les codes postaux non diffusibles. Même cas que la Corse en D1c (relecture D1c, E7).
    - Preuve : `gh issue view 192 --json body --jq .body | grep -n -i -E 'diffus|\[N|DOM'` → seulement les lignes 2, 9 et 12, sur les DOM.
    - Correction : « — #192 pour le département, le pseudo-département `[N` étant à ajouter à son cadrage ; réparation nouvelle pour l'affichage ».
    - → corrigé : fiche (9).
12. **Défaut (14) : les acquéreurs de fonds sont oubliés.**
    - Texte : « en dev, 181937 lignes `bodacc_sync` n'ont jamais été synchronisées (non mesuré en prod) »
    - Faux, par omission : la passe des cessions du même `bodacc:sync-vendeurs`, qui n'a tourné qu'en prod, écrit aussi `last_synced_at = NOW()` à l'insertion ; ses 165646 lignes `bodacc_sync_cession` portent le même défaut (déduit du code).
    - Preuve : preuves Q3 W3 (`… NOW() AS last_synced_at …`, même `INSERT IGNORE` pour `modification` et `cession_fonds`, `SyncVendeursToCompaniesCommand.php:44-45`) ; EN2 de prod (`bodacc_sync_cession	165646`).
    - Correction : « en dev, 181937 lignes `bodacc_sync` n'ont jamais été synchronisées ; en prod, s'y ajoutent par le même code les 165646 lignes `bodacc_sync_cession` (déduit ; non mesuré en prod) ».
    - → corrigé : preuves Q8 (15) ; fiche (14).
13. **Défaut (3) : une borne et une exception.**
    - Texte : « 31448 des 48506 cibles (64.8 %) gardent un état calculé avant l'arrivée sur `main`, le 2026-04-08 à 20:26 Paris, de la règle « annonce la plus récente » » ; « rien ne reprend les autres. »
    - Faux : la date de mise en prod de la règle n'est pas connue ; les cibles synchronisées entre l'arrivée sur `main` et le déploiement ont aussi l'ancienne règle : 31448 est un minimum (même réserve que le défaut (8) de `company_officers`). Et `POST /companies/{siren}/sync` resynchronise à la demande, sans écran (preuves Q5 : « ou par une action manuelle »).
    - Preuve : preuves Q6 (`663fb60 arrive sur main avec : 565f676 2026-04-08 20:26:34 +0200`) et Q5.
    - Correction : « au moins 31448 des 48506 cibles (64.8 %) gardent un état calculé avant l'arrivée sur `main` de la règle … (date de mise en prod inconnue) » ; « rien ne reprend les autres, hors `POST /companies/{siren}/sync`, qu'aucun écran n'appelle ».
    - → corrigé : preuves Q5, Q8 (3) et lecture de CO3 ; fiche (3), qui nomme aussi `POST /companies/search`, autre route sans écran qui resynchronise.
14. **Défaut (4) : la copie des vendeurs est figée.**
    - Texte : « la copie des vendeurs (`vendeur_potentiels`) perd la ville »
    - Faux, au présent : cette copie ne se reconstruit plus depuis la nuit du 3 au 4 septembre 2026 (#296) ; elle perdra la ville à sa prochaine reconstruction réussie. Les preuves (Q9) le disent.
    - Preuve : preuves Q5 (`V4b	2026-09-03 22:45:00	236758`, UTC) ; `gh issue view 296 --json state --jq .state` → `OPEN`.
    - Correction : « la copie des vendeurs (`vendeur_potentiels`) perdra la ville à sa prochaine reconstruction réussie (figée depuis le 2026-09-04 à 00:45 Paris, #296) ».
    - → corrigé : fiche (4).
15. **Défaut (7) : une sur-précision et un « jamais ».**
    - Texte : « `activity` porte le nom de la nomenclature des activités (52103 lignes, « NAFRev2 ») ou un code NAF (12436), jamais une activité »
    - Faux : 52103 compte les quatre noms de nomenclature (`NAFRev2`, `NAFRev1`, `NAF1993`, `NAP`), pas `NAFRev2` seul ; et « jamais » n'est pas mesuré en prod (en dev, 17 valeurs ne sont ni l'un ni l'autre : 45691 « autre » contre 45674 noms).
    - Preuve : `sed -n 176p database/audit/complement-entreprises.sql` → `SUM(c.activity IN ('NAFRev2', 'NAFRev1', 'NAF1993', 'NAP'))` ; preuves Q2.
    - Correction : « (52103 lignes, surtout « NAFRev2 ») ou un code NAF (12436), presque jamais une activité ».
    - → corrigé : fiche (7).
16. **Preuves, section de prod : « venait de finir » n'est pas établi.**
    - Texte : « Le scan BODACC de 11:00 Paris venait de finir, et aucun autre cron n'écrivait la table (supposé : durée réelle du scan non vérifiée ; … 11:11:39 Paris, CO2). »
    - Faux, en partie : un passage dure jusqu'à 61 min depuis le 2026-08-18 (fiche `scan_histories`, M2) ; la mesure a commencé 52 min après le départ, un samedi, hors du créneau de son en-tête (jour de semaine, 09:00 à 10:45 Paris). L'écart possible reste petit : quelques centaines d'entreprises par passage (766 SIREN en moyenne en octobre, M3).
    - Preuve : `sed -n '3,5p;16p' database/audit/complement-scan-prod.txt` → `0	64	64	60	61` (après la restauration, `ecart_max_min`) et `2026-10	20	20	0	19	1	0	0	766	0` ; `sed -n 28,31p database/audit/complement-entreprises.sql` (créneau de l'en-tête).
    - Correction : « Le scan BODACC de 11:00 Paris pouvait encore tourner (passages de 61 min au plus, M2 ; la mesure a commencé 52 min après son départ, un samedi, hors du créneau de son en-tête) ; effet borné aux quelques centaines d'entreprises d'un passage (supposé) ».
    - → corrigé : preuves, introduction de la section « Mesures de production du 2026-10-24 », avec sa commande.

Points vérifiés justes : volumes et sources (EN1, EN2), 15804 cibles citées chez l'entreprise au SIREN vide, 7966 et 4412, 359 et 331 (AJ1), état et score de l'id 7 (CO2) ; 2881 sur 31087 et la règle de W2 (`CompanyQualifier.php:74-92`) ; 31448 et 33294 (CO3) ; 1427, 729, 949, 762 (CO1) ; 241127, 25413, 24812 et 412 (EN1, CO5) ; 3050 et 283 ; 52103, 12436, 410312, 377, 379 ; 1929 et 1926, 31417 et 49331 (même définition de « vide » dans les deux relevés, `NULLIF(col, '')` contre `= ''`) ; 7619, 7660, 6301, 10844, 1486 ; 1154 et 2 (EN2) ; 561, 11439, 639 et 481 (EN7, JL2) ; 4321 sur 48135 ; 2468, 2458, 6802591, 2268, 3118, 2319, 2257 (CO6) ; route d'export absente et `433f552` ; route `sync` sans validation ni limite (#202 la couvre) ; lignes `CessionsRepository.php:916`, `EntreprisesController.php:65` et `:155` ; écrivains (`git grep` de la rubrique relancé) ; pourcentages de la Couverture ; renvois R1, R9, R18, #192 (SIREN vide, DOM, ré-ajout), #195, #196, #202 ; fuseaux et séparateurs de milliers.
