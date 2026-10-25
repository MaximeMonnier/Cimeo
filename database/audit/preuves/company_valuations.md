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
2026-10-24 de 16:38:31 à 16:42:45 UTC ; lecture : section « Mesures de production du 2026-10-24 », que désignent les renvois « dernière section ») ; `$T` = `database/audit/complement-scores-relecture-prod.txt` (M16 à M23, 2026-10-25 de 03:52:33 à 03:54:50 UTC ; lecture : section « Mesures de production du 2026-10-25 »). Dev : `$D` = sortie de dev de `complement-scores.sql` (2026-10-24, 14:17
UTC) et `$F` = sortie de dev de `database/audit/complement-scores-fusion.sql` (M7 à M15, 2026-10-24
de 15:49:19 à 15:49:44 UTC) et `$G` = sortie de dev de `database/audit/complement-scores-relecture.sql` (M16 à M23, 2026-10-24 à 20:01 UTC), gardées hors dépôt. Heures en UTC, sauf « Paris » ; l'application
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
  (Corrigé après relecture (1) : cette lecture est dans `buildVueEnsembleData()`, donnée
  `vue_ensemble` du tableau de bord Cessions et `GET /api/module-cessions/vue-ensemble`, cache de
  600 s, compte non affiché.)
- L6 — Module Cessions, Synthèse (`CessionsRepository.php:852-930`) : intersection cessions ×
  cibles valorisées, et top 5 des secteurs par valeur, qui somme une ligne par annonce de cession,
  sans filtre `companies.deleted_at` ; cache `module_cessions_synthese.v4.*` (93600 s,
  `cessions:warm-marche` à 11:50 Paris). Écart A/B tranché : B notait « cibles seulement », A « une
  ligne par annonce, sans filtre `deleted_at` » ; les deux sont vrais du même code. (Corrigé après
  relecture (2) : le tableau de bord Cessions lit le même `getSyntheseStats()`, même cache, et
  affiche « Valeur marché estimée », somme des médianes de l'intersection, et sa couverture.)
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
  `config/naf.php` (`518b363`, 2026-08-18, sans changement de valeur, `DEPLOY.md`). (Corrigé après
  relecture (4) : `35cc91d` ne change que `bootstrap/app.php`, où il ajoute `--force` à la passe des
  cibles ; ces valorisations gardent les règles et les données d'alors, marchés publics importés
  depuis exclus. Les heures de dev, 553 le 2025-12-12 à 18:12 UTC, 2895 le 2026-04-27 à 08:37 UTC
  et 899 le 2026-04-29 à 20:38 UTC, aucune à l'heure de la passe de nuit, sont celles de passes à la
  main, antérieures aux trois consignes de Q3, datées des 2026-05-04, 2026-05-21 et 2026-06-01.)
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
  Rattachement : nouveau. (Corrigé après relecture (4) : origine, des passes à la main antérieures
  aux consignes du code (Q6) ; règles et données d'alors, marchés publics importés depuis exclus.
  Corrigé par la prod : 717 sont de vendeurs de la population du jour, M19, section du
  2026-10-25.)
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
  Rattachement : nouveau (même ligne d'`AMELIORATIONS.md`, à verser). (Corrigé après relecture (5) :
  M2 ne verrait pas une mise à jour Eloquent sans date ; la conclusion tient parce que tout
  écrivain pose la date, Q3.)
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
  Rattachement : R30 pour le filtre `deleted_at` ; double compte : nouveau. (Corrigé après
  relecture (3) : l'infobulle du top 5 affiche « (N entreprises) », où N compte les annonces
  sommées, non les entreprises : 1881 pour 1611 cibles, toutes années, M10d.)
- (6) **Montants faux à la source** : « CA » INPI qui est le total du passif (5676 cibles en prod,
  FD3, #193) ; malus de liquidité sur un ratio jamais écrit (8304 cibles et 1267 non-cibles, R39) ;
  effectif 0 qui rend la méthode par effectifs inapplicable (#195) ; −5 % par raison de difficulté,
  25 % au plus, si bien que la raison « insolvabilité » tirée de la seule procédure retire 5 % à la
  plupart des cibles (R7 ; dev : 37923 cibles sur 44822 l'ont, 34075 comme seule raison, 16:04) et
  que les raisons non écrites ne retirent rien (R4) ; coefficient d'état de santé de 20 %
  à 100 % (R19, R20) ; exercices en double (R38, effet sur la valorisation non mesuré). (Corrigé
  après relecture (6) : effet supposé, sa mesure demandant de rejouer les méthodes de valorisation ;
  de même, l'ordre du top 5 par secteur reste supposé, sa mesure demandant de recopier en SQL
  l'expression des familles de `NafService::buildFamilleSQL()`.)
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


## Q10 — Aucun chantier B1

- « Aucun » tient : une ligne par entreprise (0 doublon, M5), colonnes toutes renseignées et lues,
  défauts tenant au calcul, à sa sélection et aux montants de ses sources. Trois changements que
  les défauts appellent sont traités ci-dessous.
  `sed -n 90p database/audit/complement-scores-prod.txt`
  ```
  company_valuations	31800	0	0	0
  ```

## Q10 — Retrait de l'`ON UPDATE` de `calculated_at` (défaut (3))

- Touche : `company_valuations.calculated_at`, même définition qu'`opportunity_scores` (M1) ; base
  de test sans `ON UPDATE` (migration, `->comment('Date du calcul')` seul).
- Casse : rien dans l'application, chaque écriture posant la date. Écrivain unique :
  `CalculateValuationsCommand.php:187-190` par `ValuationResult::toArray()`
  (`ValuationResult.php:30`, `'calculated_at' => now()`) ; fabrique `CompanyValuationFactory.php:28`.
  Lecteurs : `CalculateValuationsCommand.php:248` (`latest('calculated_at')`, échantillon affiché par
  la commande), `CompanyValuation.php:101` (`isRecent()`, jamais appelé), type
  `EntrepriseDetails.tsx:105` (jamais affiché) ; requêtes d'audit M1 à M3, VA1
  (`complement-entreprises-relecture.sql`).
  `git grep -n "calculated_at" -- app database/factories database/migrations resources/js | grep -i -e valuation -e EntrepriseDetails`
  ```
  CalculateValuationsCommand.php:248 · CompanyValuation.php:21, 40, 49, 101 · ValuationResult.php:30 · CompanyValuationFactory.php:28
  2025_12_12_175308_create_company_valuations_table.php:29 · EntrepriseDetails.tsx:105
  ```
- Préalables : aucune reprise (0 ligne réécrite en prod comme en dev, M2, et aucun écrivain sans
  date) ; dans la migration, répéter le commentaire, que `change()` effacerait sinon :
  `$table->timestamp('calculated_at')->useCurrent()->comment('Date du calcul')->change()`.
- Façon de le mener : celle d'`opportunity_scores`, dans la même migration (étape 5 de
  `deploy.sh`) ; 31800 lignes, 46.84 Mo.

## Q10 — Index unique sur `company_id` (défaut (7))

- Touche : `company_valuations_company_id_index`, simple, remplacé par un index unique ; la clé
  étrangère `company_valuations_company_id_foreign` (M7b) doit garder un index : créer l'unique
  avant de retirer l'ancien. (Précisé par la prod : l'index simple sert aussi les lectures, 30223056
  lignes lues en 2 j 6 h 37 min de service ; M18, `$T` l. 7.)
- Casse :
  - `CalculateValuationsCommand.php:187-190` : `updateOrCreate` lit puis écrit, sans verrou. Deux
    passes simultanées (verrou du cron borné à 10 min, `bootstrap/app.php:119` ; passe à la main
    sans `--only-targets` pendant le cron) écrivent aujourd'hui un doublon ; avec l'index, la
    seconde lèvera l'erreur 1062 (doublon refusé), attrapée cible par cible, affichée et non
    journalisée (`:196-199`) : la cible garde sa valorisation de la veille.
  - `DevDataSeeder.php:90, 97` : deux lots disjoints (liquidations, redressements), une
    valorisation par entreprise : sans conflit. Aucun test ne crée de valorisation
    (`git grep -l -e CompanyValuation -e company_valuations -- tests` : vide).
  - Lecteurs inchangés : `Company::valuation()` (`Company.php:147`, devient déterministe),
    `RebuildVendeurPotentielsCommand.php:167-170` et `VendeurRepository.php:395, 543, 1746`
    (`MAX … GROUP BY company_id`), `CompanyRepository.php:61, 564` (`DISTINCT`),
    `CessionsRepository.php:866, 885, 917` (le double compte de (5) vient des annonces, non des
    valorisations).
  - Audit : M5 (`lignes_en_double` reste 0), M7a (empreinte des index changée).
  `git grep -n -e 'company_valuations' -e 'CompanyValuation\b' -e '->valuation\b' -- app routes bootstrap config database/seeders database/factories | grep -v Services/Valuation | wc -l`
  ```
  41   (lignes ; aucune ne suppose plusieurs valorisations par entreprise)
  ```
- Préalables : recompter les doublons juste avant (`SELECT COUNT(*) - COUNT(DISTINCT company_id)
  FROM company_valuations`, 0 le 2026-10-24) ; c'est aussi le préalable de l'option B ci-dessous.
- Façon de le mener : migration à l'étape 5 de `deploy.sh` ; ajout d'un index unique secondaire
  sans recopie de la table (supposé : `ALGORITHM=INPLACE, LOCK=NONE` permis par MySQL pour un index
  secondaire) ; 31800 lignes, quelques secondes, verrou de métadonnées bref.

## Q10 — Sort des 4465 valorisations de non-cibles (défaut (1))

- Option A, retrait (suppression des 4465 lignes).
  - Casse :
    - fiche d'une non-cible (`CompanyEnrichmentController.php:106, 148` → `ValuationCard`), Mes
      données (`MesDonneesController.php:245-247`), recherche (`CompanyLookupController.php:242-244`) :
      plus de valorisation ;
    - module Vendeur : 715 vendeurs de la table figée portent une valorisation de non-cible
      (M10c) ; sur dev, les 715 valorisations de non-cibles de vendeurs de la population sont
      toutes dans `vendeur_potentiels` (M19 sur dev) (Corrigé par la prod : 717 valorisations de
      non-cibles sont de vendeurs de la population du jour, 715 de SIREN de la table figée,
      comptes non croisés ; aucune d'entreprise retirée ; M19, `$T` l. 31). La fiche vendeur la
      perd tout de suite
      (`VendeurRepository.php:395, 543`), la liste, son tri par valorisation (`:329`), la carte
      d'accueil et son export (`CarteController.php:942`) à la reconstruction suivante
      (`RebuildVendeurPotentielsCommand.php:159, 167-170`), les annonces de la carte d'accueil
      aussi (`VendeurRepository.php:1746`, `CarteController.php:999`) ;
    - comptes : tableau de bord Reprise `total_valuations` (`CompanyRepository.php:61`, cache de
      5400 s réchauffé toutes les 30 min) et Admin « Valorisations calculées » et couverture
      (`AdminStatusService.php:150, 194, 221`, cache de 600 s) baissent de 4465 ; vue d'ensemble
      Cessions (`StatsController.php:191`, non affichée) ;
    - sans effet : Opportunités (entreprises scorées, aucune non-cible scorée, M10a), Synthèse et
      tableau de bord Cessions (cibles seules, `CessionsRepository.php:866-886, 916-918`) ;
    - recréées par la commande lancée à la main sans `--only-targets`, que demandent trois
      consignes (`BackfillEffectifsFromBodaccCommand.php:102`, `ImportDecpContractsCommand.php:230`,
      `AdminStatusService.php:361`), et qui valoriserait alors toute non-cible calculable.
    M19 sur dev (19:30:18 UTC)
    ```
    P2	4465	715	715	0   (valorisations de non-cibles, de vendeurs de la population, dans la liste vendeur, d'entreprise retirée)
    ```
  - Préalables : décider si un vendeur, presque toujours non-cible, doit avoir une valorisation :
    le module Vendeur n'en affiche pas d'autre ; changer d'abord les trois consignes ; sans
    sauvegarde (#125 abandonnée), retrait définitif, recalculable seulement par une passe sans
    `--only-targets`, qui valoriserait toutes les non-cibles calculables, pas ces seules 4465.
  - Façon de le mener : liste des `id` calculée d'abord (`SELECT cv.id FROM company_valuations cv
    JOIN companies c ON c.id = cv.company_id WHERE c.is_target = 0`), suppression par lots d'`id`,
    hors de 00:45 à 01:05 Paris (reconstruction qui lit la table, passe de valorisation) ; pas de
    verrou de métadonnées, place libérée négligeable.
- Option B, recalcul de nuit des non-cibles : la commande n'a pas d'option « entreprises déjà
  valorisées » ; `--force` sans `--only-targets` parcourrait les 411143 entreprises (relevé du
  2026-10-20) et valoriserait toute entreprise calculable, dont environ 170575 à effectif connu
  (411143 − 240568 effectifs à 0, `reparations.md`, D1d), d'où une table plusieurs fois plus grosse
  et une passe d'environ 16 min au débit de la passe des cibles (1 min 40 pour 42944, commentaire
  de `bootstrap/app.php:107-108`, supposé proportionnel), au-delà du verrou de 10 min
  (`bootstrap/app.php:119`) : deux passes se recouvriraient, d'où l'index unique comme préalable.
- Option C, date à l'écran : front seulement (`ValuationCard`, Mes données, recherche, fiche
  vendeur), après le retrait de l'`ON UPDATE`, sans quoi la date affichée pourrait être celle d'une
  mise à jour.

## Relecture neutre du 2026-10-24

1. **Imprécise** — Lue par : « page Admin (…) et `GET /api/module-cessions/stats`, qu'aucun écran
   n'appelle ». `StatsController.php:191` est dans `buildVueEnsembleData()` : prop `vue_ensemble`
   du tableau de bord Cessions et `GET /api/module-cessions/vue-ensemble`, cache de 600 s, compte
   non affiché. Correction et preuve : relecture (1) d'`opportunity_scores` ; preuves Q4 L5 à
   corriger de même.
   Corrigée : fiche (Lue par) et preuves Q4 L5 ; même vérification que la relecture (1)
   d'`opportunity_scores` (`StatsController.php:191`, dans `buildVueEnsembleData()`).
2. **Imprécise** — Lue par : « Synthèse Cessions (cessions des cibles valorisées et top 5 des
   secteurs par valeur, cache de 93600 s réchauffé à 11:50 Paris par `cessions:warm-marche`) ». Le
   tableau de bord Cessions (`/module-cessions`) lit le même `getSyntheseStats()`, même cache, et
   affiche « Valeur marché estimée » (somme des médianes de l'intersection) et sa couverture.
   Correction : ajouter « et tableau de bord Cessions (« Valeur marché estimée », même cache) ».
   `sed -n 141,145p app/Http/Controllers/ModuleCessions/StatsController.php` ; `sed -n 803,805p app/Repository/CessionsRepository.php` ; `sed -n '260p;263p;281p' resources/js/pages/ModuleCessions/Dashboard.tsx`
   ```
   'synthese' => $repository->getSyntheseStats($year),
   * Lu par `SyntheseController` ET `StatsController::page()` — une seule clé pour les deux.
   Valeur marché estimée · {formatValeur(synthese.valeur_marche_median)} · Basé sur {synthese.nb_valorisees} entreprises valorisées …
   ```
   Corrigée : fiche (Lue par) et preuves Q4 L6. Vérifié le 2026-10-25 par
   `grep -n -E "Valeur marché estimée|synthese\.valeur_marche_median|synthese\.nb_valorisees" resources/js/pages/ModuleCessions/Dashboard.tsx`
   (l. 261, 264, 281) et `sed -n 141,145p app/Http/Controllers/ModuleCessions/StatsController.php`.
3. **Imprécise** — Fiabilité (5) : « Le top 5 des secteurs par valeur est trop haut, et son ordre
   peut en changer ». L'infobulle affiche aussi « (N entreprises) », où N compte les annonces, non
   les entreprises : 1881 pour 1611 cibles, toutes années (M10d). Correction : ajouter « et son
   infobulle compte des annonces sous le nom d'entreprises ».
   `sed -n 926p app/Repository/CessionsRepository.php` ; `sed -n 377p resources/js/pages/ModuleCessions/Synthese.tsx`
   ```
                       COUNT(*)                                 AS nb_entreprises'
                                           `${formatValeur(value)} (${entry.payload.nb_entreprises} entreprises)`,
   ```
   Corrigée : fiche (5) et preuves Q8 (5). Vérifié le 2026-10-25 par
   `sed -n 926p app/Repository/CessionsRepository.php` (`COUNT(*) AS nb_entreprises`) et
   `sed -n 377p resources/js/pages/ModuleCessions/Synthese.tsx`.
4. **Imprécise** — Fiabilité (1) : « Origine supposée : la commande lancée à la main sans
   `--only-targets`, comme le demandent les consignes du code » et « avant le correctif du bonus
   marchés publics (`35cc91d`, 2026-08-20) ». Les heures confirment des passes à la main (aucune à
   l'heure de la passe de nuit, dev), mais 4347 des 4465 valorisations précèdent les trois
   consignes, datées du 2026-05-04 (note de l'Admin), du 2026-05-21 (DECP) et du 2026-06-01
   (effectifs). Et `35cc91d` ajoute `--force` au cron des cibles : ce n'est pas un correctif du
   bonus, et il ne refait toujours pas les non-cibles. Correction : « Origine : passes lancées à la
   main sans `--only-targets` (dev : 553 le 2025-12-12 à 18:12 UTC, 2895 le 2026-04-27 à 08:37 UTC,
   899 le 2026-04-29 à 20:38 UTC), avant les consignes du code, qui en appellent d'autres ;
   calculées avec les règles et les données d'alors (marchés publics importés depuis compris), et
   jamais refaites, `35cc91d` n'ayant mis `--force` qu'à la passe des cibles ».
   `echo "SELECT DATE_FORMAT(cv.calculated_at, '%Y-%m-%d %H'), COUNT(*), MIN(cv.calculated_at), MAX(cv.calculated_at) FROM company_valuations cv JOIN companies c ON c.id = cv.company_id AND c.is_target = 0 GROUP BY 1 HAVING COUNT(*) >= 20 ORDER BY 1; SELECT SUM(HOUR(cv.calculated_at) IN (23, 0)) FROM company_valuations cv JOIN companies c ON c.id = cv.company_id AND c.is_target = 0;" | $DB` (dev, 19:48:54 UTC) ;
   `git log --format='%h %ad' --date=short -S'relancer scoring:calculate + valuation:calculate' -- app/Services/AdminStatusService.php | tail -1` ;
   `git log --format='%h %ad' --date=short -S'Lance maintenant : php artisan valuation:calculate' -- app/Console/Commands/ImportDecpContractsCommand.php | tail -1` ;
   `git show -s --format='%h %s' 35cc91d`
   ```
   2025-12-12 18 553 18:12:33 → 18:12:45 · 2026-04-27 08 2895 08:37:50 → 08:38:13 · 2026-04-29 20 899 20:38:32 → 20:38:47 · 2026-04-30 16 50 · 2026-05-01 08 62
   0   (aucune à 23:00 ou 00:00 UTC, heures de la passe de 01:00 Paris)
   93134e9 2026-05-04 · 73883c2 2026-05-21   (et 452c458 2026-06-01, preuves Q3)
   35cc91d fix(valorisation): le bonus marches publics n'atteignait aucune valorisation existante
   ```
   Corrigée : fiche (1) et preuves Q6, Q8 (1). Vérifié le 2026-10-25 par
   `git show --stat --format='%h %ad %s' --date=short 35cc91d` : seul `bootstrap/app.php` change. Les
   trois passes à la main citées comptent 553 + 2895 + 899 = 4347 valorisations ; toutes les heures à
   au moins 20 valorisations ci-dessus précèdent le 2026-05-04.
5. **Imprécise** — Fiabilité (3) : « 0 ligne touchée, aucune n'ayant `calculated_at` après
   `updated_at` ». Même limite de M2 qu'`opportunity_scores` (relecture (4)) ; la conclusion tient
   parce que tout écrivain pose la date (preuves Q3). Correction : ajouter « et aucun écrivain ne
   met la table à jour sans poser la date ».
   Corrigée : fiche (3) et preuves Q8 (3).
6. **Forme** — « (supposé : gonflement non mesuré par secteur) » ((5)) et « effet non mesuré »
   ((6), R38) : contraire à la décision du 2026-10-22. La mesure par secteur demande l'expression des
   familles de `NafService::buildFamilleSQL()`, trop longue pour être recopiée ici : à écrire depuis
   ce code si l'ordre du top 5 doit être tranché ; sinon garder « supposé » en citant cette raison.
   Corrigée : « supposé » gardé avec sa raison, dans la fiche ((5) et (6)) et dans les preuves
   Q8 (6) ; aucune mesure de prod de plus.

## Mesures de production du 2026-10-25

`database/audit/complement-scores-relecture.sql` (M16 à M23), demandée par la relecture neutre,
lancée en prod en lecture seule, avec l'accord de l'utilisateur, le 2026-10-25 (dimanche) de
03:52:33 à 03:54:50 UTC (04:52 à 04:54 Paris, heure d'hiver) ; sortie `$T` (49 lignes, numéros
cités), sortie de dev `$G` ; le sens de chaque colonne citée est vérifié contre la requête. Lancée
hors du créneau de son en-tête (09:15 à 10:45 Paris) ; les tâches qui pouvaient tourner
(enrichissements SIRENE de `bodacc_scan`, `enrich:geocode`, `enrich:annuaire` ;
`opportunity_scores.md`, même section) n'écrivent ni cette table, ni `is_target` (l'Annuaire ne
fait que le lire, `EnrichFromAnnuaireCommand.php:82`), ni la population des vendeurs que lit M19
(type, année, date et SIREN des annonces) : sans effet. La passe de valorisation (01:00 Paris) l'a
précédée ; compteurs de M18 sur 196621 s de service (2 j 6 h 37 min depuis le démarrage du serveur,
le 2026-10-22 vers 21:16 UTC, déduit). Mesures de cette table : M18, M19, M22b.

- **M19, valorisations de non-cibles lues par le module Vendeur** (Q10 « Sort des 4465
  valorisations de non-cibles », option A ; défaut (1)). 4465 valorisations de non-cibles, aucune
  d'entreprise retirée ; 717 sont de vendeurs de la population du jour, 715 de SIREN de la table
  vendeur figée (715 aussi en M10c). `de_vendeurs_de_la_population` compte celles dont le SIREN est
  dans la population, `dans_la_liste_vendeur` celles dont le SIREN est dans `vendeur_potentiels`,
  figée au 2026-09-03 ; la requête ne croise pas les deux. Dev : 715 et 715, table de dev
  reconstruite la veille. L'option A retirerait donc tout de suite la valorisation de la fiche
  vendeur de 717 vendeurs du jour, et celle de la liste, de la carte d'accueil et de son export
  pour les 715 de la table, à sa prochaine reconstruction réussie (#296).
  `sed -n '30,31p' $T`
  ```
  mesure	valorisations_de_non_cibles	de_vendeurs_de_la_population	dans_la_liste_vendeur	entreprise_retiree
  M19	4465	717	715	0
  ```
- **M18, usage des index** (Q10 « Index unique sur `company_id` »). Lignes lues depuis le
  démarrage du serveur : index simple `company_id` 30223056, clé primaire 80160, parcours de la
  table sans index 1017421 ; index `confidence` et `valuation_median` : aucune (dev : 88527 et 2,
  `$G`). L'index `company_id` porte donc les lectures des pages qui joignent la table, et pas
  seulement la clé étrangère : l'ordre de Q10, l'unique créé avant le retrait de l'ancien, les garde
  aussi. Hors question : les deux index sans lecture n'ont servi à rien un vendredi et un samedi,
  durée trop courte pour les dire inutiles (supposé : leur usage suit les filtres et les tris
  choisis dans Opportunités).
  `sed -n '6,10p' $T`
  ```
  M18	company_valuations	NULL	1017421	1017421
  M18	company_valuations	company_valuations_company_id_index	30223056	30223056
  M18	company_valuations	company_valuations_confidence_index	0	0
  M18	company_valuations	company_valuations_valuation_median_index	0	0
  M18	company_valuations	PRIMARY	80160	80160
  ```
- **M22b, réglages des verrous** (Q10 « Retrait de l'`ON UPDATE` », « Index unique sur
  `company_id` » et option A). `REPEATABLE-READ`, 50 s et 31536000 s, les valeurs de dev (`$T`
  l. 45, extrait dans `opportunity_scores.md`, même section). Les trois façons de mener tiennent :
  migrations site fermé, à l'étape 5 de `deploy.sh` ; suppression par lots d'`id` hors de 00:45 à
  01:05 Paris, où une attente de verrou de ligne échouerait après 50 s.
- Précisé dans le corps : Q10 (« Index unique sur `company_id` », « Sort des 4465 valorisations de
  non-cibles »).

## Écarts A/B tranchés par la fusion (2026-10-24)

Liste des écarts entre les relevés indépendants A et B (gardés hors dépôt) qui portent sur cette table : 7 des 34 de la fusion, numérotés comme elle. Chacun a été tranché par une commande, dont la sortie est à la question citée ; seuls certains y portent la mention « Écart A/B tranché ». Ajoutée le 2026-10-25 après la revue. Les mesures de production versées plus haut priment sur ce qu'elles corrigent (« Corrigé par la prod »).

14. company_valuations Q5 — non-cibles valorisées en prod : « au moins 1267 » (A) ou 4465 (B) : B (dans VA1, 1267 est la colonne `par_effectifs_avec_comptes`).
15. company_valuations Q8 (2) — cibles non refaites en prod : 367 (A) ou 595 (B) : B (367 = calculées en octobre seulement ; 228 plus anciennes s'y ajoutent).
16. company_valuations Q1 — 29 identifiants absents (A seul) : vérifié, tous du 2025-12-12 ; cause inconnue, sans effet.
17. company_valuations Q4 — top secteurs de la Synthèse « cibles seulement » (B) ou « une ligne par annonce, sans `deleted_at` » (A) : les deux ; dev 1643 lignes pour 1420 cibles, ×1,82.
18. company_valuations Q6 — entrée du cron : `3d63a08` (A) ou `eccf77e` (B) : `eccf77e` l'ajoute à `bootstrap/app.php`, `3d63a08` vide `Kernel.php` (comme 9).
19. company_valuations Q8 (6) — sources de montants faux : A (R38, R19, R20) et B (#195, R7, R4) : réunies ; effet de R38 non mesuré.
20. company_valuations Q6 — non-cibles valorisées par une commande lancée à la main sans `--only-targets` (B, supposé) : renforcé par trois consignes du code, reste supposé.
