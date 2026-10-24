# company_valuations

Preuves fusionnées des relevés A et B (#290, étape 3 de `database/audit/METHODE.md`), 2026-10-24.
Sources : relevé A (mesures de dev de 14:24 à 15:01 UTC) et relevé B (14:25 à 15:15 UTC), gardés
hors dépôt ; fusion : chaque écart tranché par une commande lancée de 15:24 à 16:05 UTC, heure
donnée avec chaque extrait. `$DB` = `{ echo 'SET SESSION TRANSACTION READ ONLY; SET time_zone = "+00:00"; SET SESSION information_schema_stats_expiry = 0;'; cat; } | docker compose exec -T db sh -c 'mysql --default-character-set=utf8mb4 -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'`
(base de dev, `SELECT`, `SHOW` et `information_schema` seulement) ; une requête s'écrit
`echo "…" | $DB`. Prod : `$R` = `database/audit/mesures-prod-2026-10-20.txt` (commit `a7d840b`, le
2026-10-20 à 08:16 UTC) ; `$P` = `database/audit/complement-scores-prod.txt` (M1 à M6, lancée vers
14:22 UTC le 2026-10-24) ; `$E` = `database/audit/complement-entreprises-prod.txt` (2026-10-24, de
09:52:55 à 09:54:47 UTC) ; `$ER` = `database/audit/complement-entreprises-relecture-prod.txt`
(2026-10-24, mesure VA1) ; `$Q` = `database/audit/complement-scores-fusion-prod.txt` (M7 à M15,
2026-10-24 de 16:38:31 à 16:42:45 UTC ; lecture : dernière section). Dev : `$D` = sortie de dev de `complement-scores.sql` (2026-10-24, 14:17
UTC) et `$F` = sortie de dev de `database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24
de 15:49:19 à 15:49:44 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application
tourne en UTC (`config/app.php`). Un chiffre de dev est marqué « dev ». La table de dev vient de la
restauration du 2026-08-17 (Q1), supposée copie de la prod (`bodacc_scan_jobs.md`, Q7) ; dernière
passe de valorisation en dev le 2026-10-22 à 23:00 (Q5). Commandes lancées depuis la racine du
dépôt.

## Q1 — Schéma

- 12 colonnes (dev, 15:39) : trois montants `bigint` obligatoires, `confidence` `varchar(255)`,
  `methods_used` json obligatoire, `explanation` text et `details` json facultatifs,
  `calculated_at` `timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`,
  `created_at`, `updated_at` nullables. Index `company_id` simple, sans unicité, `valuation_median`,
  `confidence` ; clé étrangère `company_id` → `companies` `ON DELETE CASCADE`.
  `echo "SELECT GROUP_CONCAT(CONCAT(column_name, ' ', column_type, IF(is_nullable = 'NO', ' NN', ''), IF(column_default IS NOT NULL, CONCAT(' =', column_default), ''), IF(extra <> '', CONCAT(' [', extra, ']'), '')) ORDER BY ordinal_position SEPARATOR ' | ') FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'company_valuations'; SELECT index_name, IF(non_unique = 0, 'unique', ''), GROUP_CONCAT(column_name ORDER BY seq_in_index) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'company_valuations' GROUP BY index_name, non_unique; SELECT constraint_name, delete_rule FROM information_schema.referential_constraints WHERE constraint_schema = DATABASE() AND table_name = 'company_valuations';" | $DB`
  ```
  id bigint unsigned NN [auto_increment] | company_id bigint unsigned NN | valuation_min bigint NN | valuation_median bigint NN | valuation_max bigint NN |
  confidence varchar(255) NN | methods_used json NN | explanation text | details json |
  calculated_at timestamp NN =CURRENT_TIMESTAMP [DEFAULT_GENERATED on update CURRENT_TIMESTAMP] | created_at timestamp | updated_at timestamp
  company_valuations_company_id_index company_id | company_valuations_confidence_index confidence | company_valuations_valuation_median_index valuation_median | PRIMARY unique id
  company_valuations_company_id_foreign	CASCADE
  ```
- Prod (M1) : même `calculated_at`, `ON UPDATE` compris ; index de prod non mesurés (M7). (Corrigé
  par la prod : index, clé étrangère et empreinte des colonnes identiques à la dev ; table de prod
  créée le 2026-03-12 à 22:40:44, après ses premières lignes du 2025-12-12, donc recréée par un
  import, supposé le dump d'`opportunity_scores` Q1 ; `$Q` l. 2-5, 39, 43 et 50 ; dernière section.)
  `sed -n '2,4p' $P`
  ```
  company_valuations	calculated_at	timestamp	0	CURRENT_TIMESTAMP	1
  company_valuations	created_at	timestamp	1	NULL	0
  company_valuations	updated_at	timestamp	1	NULL	0
  ```
- Une seule migration (`e92cc30`, 2025-12-12, lot 11 en dev), jamais modifiée ;
  `timestamp('calculated_at')` nu. `2026_03_06_000001_drop_valuation_inputs_table` ne fait que la
  nommer en commentaire. Cause supposée de l'`ON UPDATE` : celle d'`opportunity_scores` (table créée
  sous `mysql:5.7` en dev, schéma passé à la prod par un dump ; première ligne de prod du 2025-12-12
  17:58:20) (`opportunity_scores.md`, Q1).
  `git log --follow --format='%h %ad' --date=short -- database/migrations/2025_12_12_175308_create_company_valuations_table.php` ;
  `sed -n 29p database/migrations/2025_12_12_175308_create_company_valuations_table.php` ; `sed -n 15p database/migrations/2026_03_06_000001_drop_valuation_inputs_table.php` ;
  `grep '^company_valuations' $R | grep -o '"created_at":\[[^]]*\]'`
  ```
  e92cc30 2025-12-12
  $table->timestamp('calculated_at')->comment('Date du calcul');
  // Table supprimée car vestige remplacé par company_valuations — ne pas recréer
  "created_at":["2025-12-12 17:58:20","2026-10-19 23:02:29"]
  ```
- Compteur à 29539 pour 29509 lignes et un plus grand id de 29538 (dev) : 29 identifiants absents,
  tous isolés et du premier jour, le 2025-12-12 entre 17:58:20 et 18:00:22 (A seul ; précisé). Cause
  inconnue (supposé : entreprises supprimées pour de bon, par cascade, ou insertions en échec ce
  jour-là) ; sans effet. (Précisé par la prod : compteur 31830, plus grand id 31829, 31800 lignes,
  soit 29 identifiants absents aussi ; supposé les mêmes, la dev étant une copie de la prod, et
  aucun trou nouveau depuis ; `$Q` l. 50.)
  `echo "SELECT MIN(id), MAX(id), COUNT(*) FROM company_valuations; SELECT auto_increment FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'company_valuations';" | $DB` (15:34) ;
  `echo "SELECT id + 1, next_id - id - 1, created_at FROM (SELECT id, created_at, LEAD(id) OVER (ORDER BY id) AS next_id FROM company_valuations) t WHERE next_id > id + 1;" | $DB` (15:34)
  ```
  1	29538	29509
  29539
  16 1 2025-12-12 17:58:20 | 19 | 23 | 37 | 187 | 572 | 608 | … | 1477 1 2025-12-12 18:00:22 | 1481 1 2025-12-12 18:00:22   (29 trous d'un id)
  ```

## Q2 — Modèle

- `app/Models/CompanyValuation.php` : `$fillable` = 9 colonnes dont `calculated_at` ; `$casts` :
  montants en `integer`, `methods_used` et `details` en `array`, dates en `datetime` ; relation
  `company()` ; accesseurs `formatted_median`, `formatted_range`, `confidence_badge` et méthode
  `isRecent()`, appelés nulle part (le front a sa propre fonction `getConfidenceBadge`).
  `Company::valuation()` est un `hasOne` alors que `company_id` n'est pas unique : 0 doublon en dev
  (16:01) et en prod (M5).
  `sed -n '31,56p;99,102p' app/Models/CompanyValuation.php` ; `sed -n 145,148p app/Models/Company.php` ;
  `git grep -n -e 'isRecent' -e 'formatted_median' -e 'formatted_range' -e 'confidence_badge' -- app resources/js routes | grep -v 'function '` ;
  `echo "SELECT COUNT(*) - COUNT(DISTINCT company_id) FROM company_valuations;" | $DB` ; `sed -n 90p $P`
  ```
  (aucun appel ; seule la définition de chaque accesseur sort)
  return $this->hasOne(CompanyValuation::class);
  0
  company_valuations	31800	0	0	0
  ```
- Valeurs (dev, 16:01) : `confidence` `high` 6834 et `medium` 22675, jamais `low` : le calculateur ne
  rend `low` que sans méthode, cas que la commande saute par `canCalculate()` ; aucune médiane à 0,
  aucune borne inversée ; 22137 valorisations à une méthode, 7372 à deux.
  `grep -n -E "confidence: 'low'|return 'low'" app/Services/Valuation/ValuationCalculator.php` ;
  `echo "SELECT confidence, COUNT(*), SUM(valuation_median = 0), MIN(valuation_median), MAX(valuation_median), SUM(valuation_min > valuation_median OR valuation_median > valuation_max) FROM company_valuations GROUP BY confidence; SELECT JSON_LENGTH(methods_used), COUNT(*) FROM company_valuations GROUP BY 1;" | $DB`
  ```
  58: confidence: 'low',   (aucune méthode applicable)   131: return 'low';
  high 6834 0 3960 233934782 0 · medium 22675 0 375 302428033 0
  1 22137 · 2 7372
  ```

## Q3 — Écrivains

Inventaire : `git grep -n -e 'company_valuations' -e 'CompanyValuation\b' -e '->valuation\b' -- app routes bootstrap`
(seule écriture : `CalculateValuationsCommand.php:187`) ; aucune écriture SQL brute (même recherche
que Q3 d'`opportunity_scores`).

- W1 — `valuation:calculate --only-targets --force --no-interaction`, cron quotidien à 01:00 Paris,
  `withoutOverlapping(10)` : toutes les cibles (`--force` lève `doesntHave('valuation')`) ; `chunk(200)`
  sur une sélection qui ne change pas pendant le parcours, donc sans saut ; une cible que
  `canCalculate()` refuse (aucune méthode applicable : ni effectif dans les bornes, ni comptes
  exploitables) est sautée et garde sa valorisation d'avant ; sinon `updateOrCreate` sur
  `company_id` de `ValuationResult::toArray()`, qui pose `calculated_at = now()` ; purge des caches
  `ALL_SCORE_DEPENDENT`.
  `sed -n '112,122p' bootstrap/app.php` ; `sed -n '96,99p;113,116p;166p;178,190p' app/Console/Commands/CalculateValuationsCommand.php` ;
  `sed -n '180,190p' app/Services/Valuation/ValuationCalculator.php` ; `grep -n "'calculated_at'" app/Services/Valuation/DTOs/ValuationResult.php`
  ```
  $schedule->command('valuation:calculate --only-targets --force --no-interaction') ->dailyAt('01:00') … ->withoutOverlapping(10)
  if ($this->option('only-targets')) { $query->where('is_target', true); }   if (!$this->option('force')) { $query->doesntHave('valuation'); }
  $query->chunk(200, function ($companies) use (&$stats, $bar, $limit) {
  if (!$this->calculator->canCalculate($company)) { $stats['skipped']++; $bar->advance(); continue; }
  $company->valuation()->updateOrCreate( ['company_id' => $company->id], $result->toArray() );
  public function canCalculate(Company $company): bool { foreach ($this->strategies as $strategy) { if ($strategy->isApplicable($company)) { return true; } } return false; }
  'calculated_at' => now(),
  ```
- Aucun écrivain ne met la table à jour sans poser `calculated_at` : l'`ON UPDATE` ne se déclenche
  pas aujourd'hui (0 ligne à `calculated_at` après `updated_at`, prod et dev, M2).
  `sed -n 21p $P` ; `sed -n 22p $D`
  ```
  company_valuations	31800	31773	0	27	0	4688	315	142.4	0   (prod)
  company_valuations	29509	29494	0	15	0	4692	314	149.9	0   (dev)
  ```
- W2 — cascade de `companies:purge` (`opportunity_scores.md`, Q3 W4) ; W3 — `DevDataSeeder` et
  `CompanyValuationFactory` (`local`, `testing`). Aucun autre écrivain.
- Sans cron : trois consignes du code font lancer la commande à la main sans `--only-targets`, ce
  qui valorise toute entreprise sans valorisation, cible ou non : après le remplissage des effectifs
  (`452c458`, 2026-06-01), après l'import DECP, et dans une note de la page Admin (« relancer
  scoring:calculate + valuation:calculate »).
  `git grep -n -h -e "php artisan valuation:calculate" -e "relancer scoring:calcu" -- app | cut -c1-140` ;
  `git log --format='%h %ad %s' --date=short -S'php artisan valuation:calculate --no-interaction' -- app/Console/Commands/BackfillEffectifsFromBodaccCommand.php | cut -c1-26`
  ```
  102:        $this->line('    php artisan valuation:calculate --no-interaction');
  230:            $this->info('Import terminé. Lance maintenant : php artisan valuation:calculate --no-interaction');
  361:                'note'        => 'Import annuel. Après import : supprimer les CSV puis relancer scoring:calculate + valuation:calculate.',
  452c458 2026-06-01 feature
  ```
  (fichiers : `BackfillEffectifsFromBodaccCommand.php:102`, `ImportDecpContractsCommand.php:230`,
  `AdminStatusService.php:361`)

## Q4 — Lecteurs

Inventaire de Q3. Aucune page ne montre la date de calcul.

- L1 — Fiche entreprise : `GET /api/companies/{company}/enrichment` (`CompanyEnrichmentController.php:106,
  148`), appelé par `fetch` depuis `EntrepriseDetails.tsx`, rend la valorisation telle quelle, cible
  ou non → `ValuationCard` (médiane, fourchette, confiance, explication, détail par méthode).
- L2 — Liste Opportunités et son export : chargée avec chaque entreprise (`with(['opportunityScore',
  'valuation'])`), filtres `valuation_min`, `valuation_max`, `has_valuation`, tri par valorisation
  (`LEFT JOIN`, manquantes en fin, départage `siren`), export (min, médiane, max, confiance), KPI
  `with_valuation` (`CompanyRepository.php:248, 370-378, 456-464, 564` ;
  `OpportunitiesController.php:178-181`).
- L3 — Carte d'accueil : valeur des reprises (`CarteController.php:885`), des vendeurs (copie de
  `vendeur_potentiels`, `:942`) et des annonces (`getListings`, `MAX(valuation_median)`, `:999`,
  `VendeurRepository.php:1746`) ; export `/export.csv`.
- L4 — Toute entreprise, cible ou non : Mes données (`MesDonneesController.php:39, 245-247`),
  recherche `GET /api/lookup` (`CompanyLookupController.php:129, 242-244`).
- L5 — Tableau de bord Reprise : `total_valuations`, toute entreprise valorisée
  (`CompanyRepository.php:61`) ; Admin : « Valorisations calculées » = `COUNT(*)`, et couverture
  « Valorisation calculée » = lignes de la table rapportées au nombre de scores
  (`AdminStatusService.php:150, 194, 221`) ; `GET /api/module-cessions/stats` (`StatsController.php:191`).
- L6 — Module Cessions, Synthèse (`CessionsRepository.php:852-930`) : intersection cessions ×
  cibles valorisées, et top 5 des secteurs par valeur, qui somme une ligne par annonce de cession,
  sans filtre `companies.deleted_at` ; cache `module_cessions_synthese.v4.*` (93600 s,
  `cessions:warm-marche` à 11:50 Paris). Écart A/B tranché : B notait « cibles seulement », A « une
  ligne par annonce, sans filtre `deleted_at` » ; les deux sont vrais du même code.
  `sed -n '914,927p' app/Repository/CessionsRepository.php`
  ```
  $valeurQuery = DB::table('bodacc_scan') ->join('companies', 'bodacc_scan.siren', '=', 'companies.siren')
      ->join('company_valuations', 'companies.id', '=', 'company_valuations.company_id') ->where('bodacc_scan.type_annonce', 'cession_fonds')
      ->whereNotIn('bodacc_scan.sous_type', ['rectificatif', 'annulation']) ->where('companies.is_target', true)
      ->selectRaw($this->familleSqlJoin . ' AS famille, … SUM(company_valuations.valuation_median) AS valeur_median, … COUNT(*) AS nb_entreprises')
  ```
- L7 — Module Vendeur : `vendeur_potentiels.valuation_median` = `MAX(valuation_median)` de
  l'entreprise du SIREN, cible ou non, copiée à 00:45 Paris (`RebuildVendeurPotentielsCommand.php:167-170`) ;
  fiche vendeur en direct (`VendeurRepository.php:395, 543`).
- Tests : `ValuationGoldenTest` (calculateur) ; aucun test de la commande ni du saut de
  `canCalculate()`.
  `git grep -l -e 'company_valuations' -e 'CompanyValuation' -e 'valuation:calculate' -- tests`

## Q5 — Fraîcheur

- Chaque nuit à 01:00 Paris, toutes les cibles calculables sont refaites. Ne le sont jamais : les
  valorisations d'entreprises qui ne sont pas cibles, et celles de cibles que `canCalculate()`
  refuse désormais. Dev (15:37) : 4465 valorisations de non-cibles, calculées du 2025-12-12 au
  2026-06-01 ; 223 de cibles non refaites, du 2025-12-13 au 2026-10-09, aucune avec un effectif, 200
  avec des comptes inexploitables ; 24821 refaites le 2026-10-22 entre 23:00:00 et 23:01:40.
  `echo "SELECT c.is_target, (cv.calculated_at >= '2026-10-22 22:30:00'), COUNT(*), MIN(cv.calculated_at), MAX(cv.calculated_at), SUM(COALESCE(c.effectifs, 0) > 0), SUM(EXISTS (SELECT 1 FROM financial_data f WHERE f.company_id = c.id)) FROM company_valuations cv JOIN companies c ON c.id = cv.company_id GROUP BY 1, 2 ORDER BY 1, 2;" | $DB` (15:37)
  ```
  0	0	4465	2025-12-12 18:12:33	2026-06-01 11:03:06	2676	3046
  1	0	223	2025-12-13 11:43:24	2026-10-09 23:01:39	0	200
  1	1	24821	2026-10-22 23:00:00	2026-10-22 23:01:40	21357	10161
  ```
- Prod : la passe du 2026-10-24 à 01:00 Paris a écrit 26740 lignes (datées du 2026-10-23 en UTC) ;
  31800 − 26740 = 5060 ne l'ont pas été. VA1 (D1d) compte 4465 valorisations de non-cibles en prod,
  la plus récente du 2026-06-01 11:03:06, et 27335 de cibles : 5060 − 4465 = 595 valorisations de
  cibles non refaites (déduit), dont 367 refaites en octobre et 228 plus anciennes.
  `sed -n '24,29p;59,67p' $P` ; `sed -n '51,53p' $ER`
  ```
  company_valuations calcul 2025-12 554 · 2026-04 4032 · 2026-05 76 · 2026-06 4 · 2026-09 27 · 2026-10 27107
  company_valuations 2026-10-11 83 · 10-12 2 · 10-15 1 · 10-17 210 · 10-18 15 · 10-19 21 · 10-20 8 · 10-21 3 · 10-23 26740
  mesure	cible	valorisations	par_effectifs	par_effectifs_avec_comptes	plus_ancienne_maj	plus_recente_maj
  VA1	0	4465	2685	1267	2025-12-12 18:12:33	2026-06-01 11:03:06
  VA1	1	27335	23277	8304	2025-12-13 11:43:24	2026-10-23 23:02:27
  ```
  Écart A/B tranché : A comptait « au moins 1267 » valorisations de non-cibles en prod et 367 de
  cibles non refaites ; B, 4465 et 595. B a raison : dans VA1, 1267 est la colonne
  `par_effectifs_avec_comptes` des non-cibles, pas leur nombre (4465) ; 367 = 27107 calculées en
  octobre − 26740 de la dernière passe, et n'ajoute pas les 228 cibles calculées avant octobre
  (4693 lignes d'avant octobre, dont 4465 de non-cibles). Cause du saut en prod : supposée celle de
  la dev, M10b. (Corrigé par la prod : 595 valorisations de cibles non refaites par la passe du
  2026-10-23, 393 + 202, et 26740 refaites ; toutes les 595 sont sans effectif connu, 393 sans
  comptes, 202 avec des comptes que `canCalculate()` refuse (supposé : dernier exercice sans CA ni
  actif exploitable, non lu) ; la plus récente de ces valorisations date du 2026-10-21, une cible
  perdant son effectif garde donc la valorisation de sa dernière passe calculable ; M10b, `$Q`
  l. 94-99 ; effectifs lus pendant la mesure, voir la dernière section.)
- Ordre des crons : la reconstruction de `vendeur_potentiels` (00:45 Paris) précède la
  valorisation (01:00) : la table vendeur copie la valorisation de la veille.
  `grep -n -E "command\('(vendeur:rebuild-potentiels|valuation:calculate)" -A1 bootstrap/app.php`
  ```
  92: $schedule->command('vendeur:rebuild-potentiels')   93- ->dailyAt('00:45')
  112: $schedule->command('valuation:calculate --only-targets --force --no-interaction')   113- ->dailyAt('01:00')
  ```
- Caches qui portent la table : `module_cessions_synthese.v4.*` (93600 s, 11:50 Paris),
  `opportunities.stats` (1800 s), `dashboard.stats` (5400 s, toutes les 30 min),
  `admin.status.aggregates` (600 s), et la copie de `vendeur_potentiels`.

## Q6 — Historique

- 2025-12-12 (`e92cc30`) : commande créée avec `--only-targets`, `doesntHave` sans `--force` et lecture
  par `get()`. 2026-03-17 (`eccf77e`, après `41ab11d` dans `Kernel.php` la veille) : cron
  `valuation:calculate --only-targets`, sans `--force` : jusqu'au 2026-08-20, une valorisation
  existante n'était jamais refaite. 2026-04-09 (`78d130d`) : `--no-interaction` au cron. 2026-04-10
  (`3b8caf2`) : `chunk(200)` sur la sélection `doesntHave` : de là au 2026-08-20, une page sur deux
  des cibles nouvelles sautée par nuit (déduit du code, mécanisme d'`opportunity_scores` Q3).
  2026-08-20 (`35cc91d`) : `--force` au cron. Écart A/B tranché : A datait le cron de `3d63a08`, B
  d'`eccf77e` ; `eccf77e` l'ajoute à `bootstrap/app.php`, `3d63a08` retire `Kernel.php`
  (`opportunity_scores.md`, Q6).
  `git log -p --follow --format='COMMIT %h %ad' --date=short -- app/Console/Commands/CalculateValuationsCommand.php | grep -E '^COMMIT|^[-+].*(doesntHave|chunk\(|->get\(\))'` ;
  `git log -p --format='COMMIT %h %ad' --date=short -- bootstrap/app.php | grep -E "^COMMIT|^[-+].*command\('valuation:calculate" | grep -B1 -E '^[-+]' | grep -v '^--$'`
  ```
  COMMIT 3b8caf2 2026-04-10   -        $stats = $this->processCompanies($query->get());   +        $query->chunk(200, function ($companies) use (&$stats, $bar) {
  COMMIT e92cc30 2025-12-12   +            $query->doesntHave('valuation');   +        $stats = $this->processCompanies($query->get());
  COMMIT 35cc91d 2026-08-20   -        …('valuation:calculate --only-targets --no-interaction')   +        …('valuation:calculate --only-targets --force --no-interaction')
  COMMIT 78d130d 2026-04-09   -        …('valuation:calculate --only-targets')   +        …('valuation:calculate --only-targets --no-interaction')
  COMMIT eccf77e 2026-03-17   +        $schedule->command('valuation:calculate --only-targets')
  ```
- Les 4465 valorisations de non-cibles (mêmes bornes de dates en dev et en prod) datent surtout des
  2026-04-27 (2895) et 2026-04-29 (899), jours de l'import DataInfogreffe (FD2 de D1d : 8129 lignes
  le 2026-04-27), puis du 2025-12-12 (553). Supposé : la commande lancée à la main sans
  `--only-targets` (consignes de Q3) ; l'historique des `is_target` n'est pas tracé. Toutes sont
  antérieures au correctif du bonus marchés publics (`35cc91d`) et au passage des barèmes dans
  `config/naf.php` (`518b363`, 2026-08-18, sans changement de valeur, `DEPLOY.md`).
  `echo "SELECT DATE(cv.calculated_at), COUNT(*) FROM company_valuations cv JOIN companies c ON c.id = cv.company_id WHERE c.is_target = 0 GROUP BY 1 ORDER BY 2 DESC LIMIT 4;" | $DB` (15:37) ; `sed -n 113p $E`
  ```
  2026-04-27 2895 · 2026-04-29 899 · 2025-12-12 553 · 2026-05-01 64
  FD2	datainfogreffe	2026-04-27	8129	3942
  ```
- `calculated_at` est posé par l'écrivain depuis la création (`e92cc30`), et aucune règle de
  valorisation n'a changé depuis le 2026-08-20 (`opportunity_scores.md`, Q6).
  `git log --format='%h %ad' --date=short -S"'calculated_at' => now()" -- app/Services/Valuation/DTOs/ValuationResult.php`
  ```
  e92cc30 2025-12-12
  ```

## Q7 — Mesures de prod

- 2026-10-20 : 31718 lignes, 46,84 Mo, toutes les colonnes renseignées ; `calculated_at` du
  2025-12-12 18:12:33 au 2026-10-19 23:02:29. 2026-10-24 : 31800 lignes ; `calculated_at` égal à
  `updated_at` sur 31773, avant lui (1 à 2 s) sur 27, jamais après ; 4688 jamais refaites depuis
  leur création ; aucune ligne orpheline, d'entreprise retirée ni en double.
  `grep '^company_valuations' $R | cut -c1-90` ; `grep '^company_valuations' $R | grep -o '"dates":.*'` ; `sed -n '21p;90p' $P`
  ```
  13:company_valuations	{"lignes":31718,"taille_mo":46.84,"colonnes":{"id":31718,…
  "dates":{"calculated_at":["2025-12-12 18:12:33","2026-10-19 23:02:29"],"created_at":["2025-12-12 17:58:20","2026-10-19 23:02:29"],"updated_at":[…]}
  company_valuations	31800	31773	0	27	0	4688	315	142.4	0
  company_valuations	31800	0	0	0
  ```
- Mesures de D1d : 5676 cibles valorisées par un multiple d'un « CA » INPI qui est le total du
  passif (FD3, #193) ; malus de liquidité sur 8304 valorisations de cibles et 1267 de non-cibles
  (VA1, R39) ; 4465 valorisations de non-cibles, 27335 de cibles (VA1, Q5).
  `sed -n 118p $E` ; `sed -n '52,53p' $ER`
- Mesures de production qui manquent (numérotation commune aux six fichiers, à la suite de M1 à M6
  de `complement-scores.sql`, regroupées dans `database/audit/complement-scores-fusion.sql`, sortie
  de dev `$F`) :
  - **M7** — index, clés étrangères, empreinte des colonnes et compteur de la table : l'index
    `company_id` est-il sans unicité en prod, la clé `CASCADE` ? Dev : Q1. Faite : oui, comme la dev
    (dernière section).
  - **M10b** — valorisations de cibles non refaites par la dernière passe, rangées par effectif
    connu et comptes présents : les 595 de prod sont-elles celles que `canCalculate()` refuse ?
    Dev : 23 sans effectif ni comptes, 200 sans effectif avec des comptes. Faite : 595, toutes sans
    effectif (dernière section) ; reste non mesuré, M10b ne le lisant pas : pourquoi les comptes
    des 202 sont refusés (supposé : dernier exercice sans CA ni actif exploitable).
  - **M10c** — valorisations copiées dans `vendeur_potentiels` : combien viennent de non-cibles dans
    la table figée de prod, et diffèrent de la valorisation du jour ? Dev : 715 sur 1693, 0. Faite :
    715 sur 1650, 111 différentes (dernière section).
  - **M10d** — top secteurs de la Synthèse Cessions : combien de valorisations y sont comptées
    plusieurs fois, d'entreprises retirées, et de combien la somme gonfle-t-elle ? Dev : 1643 lignes
    pour 1420 entreprises, ×1,82. Faite : ×1,86 (dernière section).
  - **M12b** — passages et échecs de `valuation:calculate` sur 35 jours (`cron_runs`) : la passe
    tourne-t-elle chaque nuit ? Dev : 6 succès du 2026-10-03 au 2026-10-22. Faite : 35 succès en 35
    jours (dernière section).

## Q8 — Fiabilité

- (1) **Valorisations de non-cibles figées.** 4465 en prod comme en dev (14 %), la plus récente du
  2026-06-01, jamais refaites : calculées sous d'anciennes règles (avant le bonus marchés publics) et
  avec l'état de santé et les comptes d'alors (Q5, Q6). Cause : cron `--only-targets` ; aucun
  écrivain ne retire une valorisation devenue sans objet ; origine supposée : la commande lancée à la
  main sans `--only-targets` (Q3). Lues par la fiche, Mes données, la recherche, le tableau de bord,
  l'Admin et le module Vendeur (dev : 715 des 1693 valorisations de `vendeur_potentiels`, M10c sur
  dev ; prod : 715 des 1650 de la table figée, les mêmes bornes de dates, M10c, `$Q` l. 101).
  Rattachement : nouveau.
  `sed -n '/^M10c/p' $F`
  ```
  M10c	0	136803	715	0	2025-12-12 18:12:33	2026-06-01 10:56:49	0	0
  M10c	1	1645	978	0	2026-04-24 23:00:00	2026-10-22 23:01:40	1608	0
  ```
- (2) **Valorisation de cible devenue incalculable conservée.** Prod : 595 (déduit, Q5) ; dev : 223,
  calculées du 2025-12-13 au 2026-10-09, toutes sans effectif, 200 avec des comptes inexploitables
  (M10b sur dev). Cause : `canCalculate()` faux → cible sautée, l'ancienne valorisation reste (Q3).
  Prod : M10b. (Corrigé par la prod : 595 prouvées, toutes sans effectif, 393 sans comptes, 202 avec
  des comptes refusés, calculées du 2025-12-13 au 2026-10-21 ; M10b, `$Q` l. 94-95.) Rattachement :
  nouveau.
  `sed -n '/^M10b/p' $F`
  ```
  M10b	0	0	0	23	2025-12-13 11:43:24	2026-10-09 23:01:39
  M10b	0	0	1	200	2026-04-10 20:48:01	2026-05-01 08:50:00
  M10b	1	0	1	3464 … | 1 1 0 14660 … | 1 1 1 6697 …   (refaites le 2026-10-22 à 23:00)
  ```
- (3) **Date de calcul réécrite par MySQL** (`ON UPDATE`, Q1) : latent, 0 ligne en dev et en prod,
  aucun écrivain ne la déclenche aujourd'hui (Q3). Même cause qu'`opportunity_scores` (3).
  Rattachement : nouveau (même ligne d'`AMELIORATIONS.md`, à verser).
- (4) **Couverture de l'Admin surestimée.** « Valorisation calculée » rapporte toutes les lignes de
  la table au nombre de scores : prod 31800 / 48135 = 66,1 %, pour 27335 cibles valorisées sur 48506
  cibles, 56,4 % (VA1, CO3, Q4 L5). Rattachement : R16.
  `awk -F'\t' '$1=="CO3"{t+=$3} END{print t}' $E` ; `awk -F'\t' '$1=="VA1" && $2==1{print $3}' $ER`
  ```
  48506
  27335
  ```
- (5) **Top secteurs de la Synthèse Cessions gonflé.** La requête somme une ligne par annonce de
  cession : dev, toutes années, 1643 lignes pour 1420 cibles valorisées, 179 cibles à plusieurs
  annonces, somme des médianes multipliée par 1,82 ; aucune entreprise retirée n'y entre en dev, le
  filtre `deleted_at` manquant (R30). Déjà constaté par `bodacc_scan.md` (Q9-17 : 123 lignes pour
  119 entreprises en 2025), sans réparation listée. Prod : M10d. (Corrigé par la prod : toutes
  années, 1881 lignes pour 1611 cibles valorisées, 207 à plusieurs annonces, somme des médianes
  multipliée par 1,86, aucune entreprise retirée ; M10d, `$Q` l. 104.)
  `sed -n '/^M10d/p' $F`
  ```
  M10d	1643	1420	0	179	1.82
  ```
  Rattachement : R30 pour le filtre `deleted_at` ; double compte : nouveau.
- (6) **Montants faux à la source** : « CA » INPI qui est le total du passif (5676 cibles en prod,
  FD3, #193) ; malus de liquidité sur un ratio jamais écrit (8304 cibles et 1267 non-cibles, R39) ;
  effectif 0 qui rend la méthode par effectifs inapplicable (#195) ; −5 % par raison de difficulté,
  25 % au plus, si bien que la raison « insolvabilité » tirée de la seule procédure retire 5 % à la
  plupart des cibles (R7 ; dev : 37923 cibles sur 44822 l'ont, 34075 comme seule raison, 16:04) et
  que les raisons non écrites ne retirent rien (R4) ; coefficient d'état de santé de 20 %
  à 100 % (R19, R20) ; exercices en double (R38, effet sur la valorisation non mesuré).
  `sed -n 143,144p app/Services/Valuation/Strategies/EmployeeMultipleMethod.php` ; `git grep -n 'HealthCoefficients::for' -- app/Services/Valuation/Strategies` ;
  `echo "SELECT COUNT(*), SUM(EXISTS (SELECT 1 FROM difficulty_reasons r WHERE r.company_id = c.id)), SUM(EXISTS (SELECT 1 FROM difficulty_reasons r WHERE r.company_id = c.id AND r.reason = 'insolvency')), SUM((SELECT COUNT(*) FROM difficulty_reasons r WHERE r.company_id = c.id) = 1 AND EXISTS (SELECT 1 FROM difficulty_reasons r WHERE r.company_id = c.id AND r.reason = 'insolvency')) FROM companies c WHERE c.is_target = 1 AND c.deleted_at IS NULL;" | $DB` (16:04 ; même sortie que le relevé B, 15:15)
  ```
  // -5% par raison de difficulté identifiée (max -25%)   $penalty = min($reasonsCount * 0.05, 0.25);
  EmployeeMultipleMethod.php:127 · PatrimonialMethod.php:145 · RevenueMultipleMethod.php:147
  44822	40918	37923	34075   (cibles, avec une raison, avec « insolvency », « insolvency » seule)
  ```
  Rattachement : #193, R39, #195, R7, R4, R19, R20, R38.
- (7) **Pas d'unicité sur `company_id` pour une relation `hasOne`** : 0 doublon (Q2) ; latent.
  Rattachement : nouveau (interne).

## Q9 — Conséquences

- Fiche entreprise d'une non-cible : valorisation de décembre 2025 à juin 2026 montrée sans date,
  comme à jour ; fiche et liste vendeur, Mes données, recherche : valorisation de non-cible (dev :
  715 vendeurs ; prod : 715 vendeurs de la liste figée, M10c) (Q8 (1)).
- Fiche d'une cible devenue invalorisable : ancienne valorisation affichée (Q8 (2) ; prod : 595
  cibles, M10b).
- Admin et tableau de bord Reprise : couverture et total des valorisations gonflés par les
  non-cibles (Q8 (4)).
- Synthèse Cessions : top 5 des secteurs par valeur trop haut et mal classé (Q8 (5) ; prod :
  somme ×1,86 toutes années, M10d).
- Valorisations fausses pour 5676 cibles (#193), environ −5 % pour 8304 (R39) (Q8 (6)).
- Module Vendeur : valorisation de la veille, figée en prod au 2026-09-03 avec la table ; 111 des
  935 valorisations de cibles de la liste diffèrent de celle du jour (M10c ; `vendeur_potentiels.md`,
  Q8).

## Mesures de production du 2026-10-24

`database/audit/complement-scores-fusion.sql` (M7 à M15), lancée en prod en lecture seule, avec
l'accord de l'utilisateur, le 2026-10-24 (samedi) de 16:38:31 à 16:42:45 UTC (18:38 à 18:42 Paris) ;
sortie `$Q` = `database/audit/complement-scores-fusion-prod.txt` (187 lignes, numéros cités).
Lancée hors du créneau de son en-tête (un jour de semaine, 09:00 à 10:45 Paris) :
`enrich:annuaire` (12:00 Paris, verrou de 960 min, écrit les effectifs de `companies`) et
`bodacc:reenrich-cession-naf` (16:00 Paris, environ 3 h 45, réécrit NAF et forme juridique des
SIREN à cession) pouvaient tourner pendant la mesure (supposé, non vérifié). Seul chiffre de cette
table qui en dépende : la colonne `effectif_connu` de M10b. La passe de valorisation (01:00 Paris)
n'a pas tourné pendant la mesure. Mesures de cette table : M7, M10b, M10c, M10d, M12b.

- **M7, schéma.** Index (`company_id` sans unicité), clé étrangère `CASCADE` et empreinte des
  colonnes identiques à la dev (`opportunity_scores.md`, dernière section, pour la comparaison des
  six tables) ; table créée en prod le 2026-03-12 à 22:40:44, après ses premières lignes du
  2025-12-12 (recréée par un import, supposé) ; compteur 31830, plus grand id 31829, 31800 lignes :
  29 identifiants absents, comme en dev (Q1). Ferme la question M7 de Q7.
  `sed -n '2,5p;39p;43p;50p' $Q`
  ```
  M7a company_valuations company_valuations_company_id_index 0 company_id | …_confidence_index 0 | …_valuation_median_index 0 | PRIMARY 1 id
  M7b	company_valuations	company_valuations_company_id_foreign	companies	CASCADE
  M7c	company_valuations	12	440234184
  M7d	company_valuations	31830	2026-03-12 22:40:44	31829
  ```
- **M10b, cibles non refaites.** 595 valorisations de cibles non refaites par la passe du
  2026-10-23 (393 + 202), 26740 refaites (1 + 3857 + 14580 + 8302, le compte de M4) ; les 595 sont
  toutes sans effectif connu (`effectif_connu` = 0), 393 sans aucun compte, 202 avec des comptes ;
  `canCalculate()` les refuse. Une cible refaite le 2026-10-23 n'a plus ni effectif ni comptes : son
  effectif a changé depuis la passe (supposé : `enrich:annuaire`). Prouve le 595 déduit en Q5 et la
  cause de Q8 (2) ; ferme la question M10b de Q7.
  `sed -n '93,99p' $Q`
  ```
  mesure	refaite_derniere_passe	effectif_connu	avec_comptes	valorisations_de_cibles	calcul_min	calcul_max
  M10b	0	0	0	393	2025-12-13 11:43:24	2026-10-21 23:02:18
  M10b	0	0	1	202	2026-04-10 20:48:01	2026-10-18 23:02:41
  M10b	1	0	0	1	2026-10-23 23:02:21	2026-10-23 23:02:21
  M10b	1	0	1	3857	2026-10-23 23:00:01	2026-10-23 23:02:14
  M10b	1	1	0	14580	2026-10-23 23:00:00	2026-10-23 23:02:27
  M10b	1	1	1	8302	2026-10-23 23:00:01	2026-10-23 23:02:14
  ```
- **M10c, valorisations copiées dans la table vendeur figée.** 715 des 1650 valorisations de la
  liste viennent de non-cibles, calculées du 2025-12-12 au 2026-06-01, égales à celles du jour (une
  valorisation de non-cible n'est jamais refaite) ; parmi les 935 de cibles, 111 diffèrent de la
  valorisation du jour. Chiffre Q8 (1) et Q9 en prod ; ferme la question M10c de Q7.
  `sed -n '100,102p' $Q`
  ```
  mesure	is_target	vendeurs_avec_entreprise	valorises_dans_la_liste	valorisation_differente	calcul_min	calcul_max	score_reprise_dans_la_liste	score_reprise_different
  M10c	0	147272	715	0	2025-12-12 18:12:33	2026-06-01 10:56:49	0	0
  M10c	1	1662	935	111	2026-04-24 23:00:00	2026-10-23 23:02:15	1509	0
  ```
- **M10d, top secteurs de la Synthèse Cessions.** 1881 lignes sommées pour 1611 cibles valorisées,
  207 cibles à plusieurs annonces de cession, aucune entreprise retirée ; somme des médianes
  multipliée par 1,86, toutes années. Chiffre Q8 (5) en prod ; ferme la question M10d de Q7.
  `sed -n '103,104p' $Q`
  ```
  mesure	lignes_sommees	entreprises	lignes_entreprise_retiree	entreprises_a_plusieurs_annonces	facteur_de_gonflement
  M10d	1881	1611	0	207	1.86
  ```
- **M12b, passages de `valuation:calculate`.** 35 succès sur 35 jours, du 2026-09-19 23:02:04 au
  2026-10-23 23:02:27, aucun échec inscrit. Ferme la question M12b de Q7.
  `sed -n '131p;134p' $Q`
  ```
  mesure	command	status	passages	premier	dernier
  M12b	valuation:calculate	success	35	2026-09-19 23:02:04	2026-10-23 23:02:27
  ```
- Précisé dans le corps : Q1 (schéma et compteur de prod), Q5 (595 prouvées et leur cause), Q7
  (liste des mesures), Q8 (1), (2) et (5), Q9.
